<?php

namespace App\Core\Memberships\Http;

use App\Core\Audit\AuditLogger;
use App\Core\Memberships\InvitationService;
use App\Core\Memberships\Models\Invitation;
use App\Core\Memberships\Models\Membership;
use App\Core\Notifications\Messages\ProductAccessChanged;
use App\Core\Notifications\Messages\RoleChanged;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Entitlements;
use App\Core\Tenancy\CurrentOrganization;
use App\Core\Tenancy\DatabaseContext;
use App\Core\Tenancy\OrganizationScope;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Firma içinde kullanıcı yönetimi: /kullanicilar
 * Tüm sorgular global scope + RLS ile yalnızca bu firmanın kayıtlarını görür; yetkiler MemberPolicy'de.
 */
class MemberController
{
    public function __construct(
        private CurrentOrganization $current,
        private InvitationService $invitations,
        private Entitlements $entitlements,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $gate = $this->gate($request);
        $gate->authorize('members.view');

        $organization = $this->current->getOrFail();
        $products = $this->entitlements->activeProducts($organization);

        $access = ProductAccess::whereIn('product_key', $products->pluck('key'))
            ->get(['membership_id', 'product_key', 'role'])
            ->groupBy('membership_id')
            ->map(fn ($rows) => $rows->pluck('role', 'product_key')->all());

        // Son giriş: işlem kayıtlarındaki "Giriş" olaylarından (bu firmada, kullanıcı başına en yeni)
        $lastLogins = \App\Core\Audit\Models\AuditLog::where('action', 'auth.login')->where('actor_type', 'user')
            ->selectRaw('actor_id, max(created_at) as last_at')->groupBy('actor_id')->pluck('last_at', 'actor_id');

        $members = Membership::with('user:id,name,email')
            ->orderByRaw("case role when 'owner' then 0 when 'admin' then 1 else 2 end")
            ->orderBy('id')
            ->get()
            ->each(function (Membership $m) use ($gate, $access, $lastLogins) {
                $m->setAttribute('last_login', ($t = $lastLogins->get($m->user_id)) ? \Illuminate\Support\Carbon::parse($t) : null);
                $m->setAttribute('can_manage', $gate->allows('members.manage', [$m]));
                $m->setAttribute('can_toggle', $gate->allows('members.toggleStatus', [$m]));
                $m->setAttribute('can_delete', $gate->allows('members.delete', [$m]));
                $m->setAttribute('can_products', $gate->allows('members.products', [$m]));
                $m->setAttribute('access', $access->get($m->id, []));
            });

        $pending = Invitation::whereNull('accepted_at')->where('expires_at', '>', now())->latest('id')->get();

        $roleOptions = array_filter(
            Membership::ROLE_LABELS,
            fn ($role) => $gate->allows('members.invite', [$role]),
            ARRAY_FILTER_USE_KEY,
        );

        return view('core.members.index', [
            'organization' => $organization,
            'products' => $products,
            'usedSeats' => $this->entitlements->usedSeats($organization),
            'hasSeatLimit' => $this->entitlements->hasSeatLimit($organization),
            'hrmHost' => $this->isHrmHost(),
            'me' => $this->current->membership(),
            'members' => $members,
            'pending' => $pending,
            'roleOptions' => $roleOptions,
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'role' => ['required', Rule::in(array_keys(Membership::ROLE_LABELS))],
        ], [], ['email' => 'e-posta', 'role' => 'rol']);

        $this->gate($request)->authorize('members.invite', [$data['role']]);

        $existing = User::where('email', $data['email'])->first();
        if ($existing && Membership::where('user_id', $existing->id)->where('status', Membership::STATUS_ACTIVE)->exists()) {
            throw ValidationException::withMessages(['email' => 'Bu kişi zaten çalışma alanının üyesi.']);
        }

        $invitation = $this->invitations->invite(
            $this->current->getOrFail(),
            $data['email'],
            $data['role'],
            ['invited_by_user_id' => $request->user('web')->id],
            $this->isHrmHost() ? 'hrm' : null,
        );
        $this->audit->tenant('invitation.sent', $data['email'].' adresine davet gönderdi ('.$invitation->roleLabel().')', $invitation, ['email' => $data['email'], 'role' => $data['role']]);

        return back()->with('status', $data['email'].' adresine davet gönderildi.');
    }

    public function updateRole(Request $request, int $membership): RedirectResponse
    {
        $target = Membership::findOrFail($membership);
        $role = $request->validate(['role' => ['required', Rule::in(array_keys(Membership::ROLE_LABELS))]])['role'];

        $this->gate($request)->authorize('members.updateRole', [$target, $role]);

        $oldLabel = $target->roleLabel();
        $target->update(['role' => $role]);
        if ($oldLabel !== $target->roleLabel()) {
            $target->user->notify(new RoleChanged($this->current->getOrFail(), $target->roleLabel(), $request->user('web')->name));
        }
        $this->audit->tenant('member.role_changed', $target->user->name.' rolü: '.$oldLabel.' → '.$target->roleLabel(), $target, ['user_id' => $target->user_id]);

        return back()->with('status', $target->user->name.' artık '.$target->roleLabel().'.');
    }

    public function toggleStatus(Request $request, int $membership): RedirectResponse
    {
        $target = Membership::findOrFail($membership);

        $this->gate($request)->authorize('members.toggleStatus', [$target]);

        DB::transaction(function () use ($target) {
            $organization = $this->lockOrganization();

            if (! $target->isActive()) {
                // Yeniden açılan üyenin ürün erişimi varsa kapasiteden yer tutacak
                $target->status = Membership::STATUS_ACTIVE;
                if ($this->entitlements->hasSeatLimit($organization) && $this->entitlements->occupiesSeat($target) && $this->entitlements->usedSeats($organization) >= $organization->user_capacity) {
                    throw ValidationException::withMessages(['capacity' => $this->capacityMessage($organization)]);
                }
                $target->save();

                return;
            }

            $target->update(['status' => Membership::STATUS_DISABLED]);
        });

        $this->audit->tenant(
            $target->isActive() ? 'member.enabled' : 'member.disabled',
            $target->user->name.($target->isActive() ? ' kullanıcısını yeniden açtı' : ' kullanıcısını kapattı'),
            $target,
            ['user_id' => $target->user_id],
        );

        return back()->with('status', $target->isActive()
            ? $target->user->name.' yeniden aktif.'
            : $target->user->name.' kapatıldı; bir sonraki işleminde oturumu sonlanacak.');
    }

    /** Üyenin ürün erişimlerini toplu günceller: access[ürün] = manager | staff | viewer | (boş = erişim yok) */
    public function updateProducts(Request $request, int $membership): RedirectResponse
    {
        $target = Membership::findOrFail($membership);
        $this->gate($request)->authorize('members.products', [$target]);

        $organization = $this->current->getOrFail();
        $productKeys = $this->entitlements->activeProductKeys($organization);

        $data = $request->validate([
            'access' => ['array'],
            'access.*' => ['nullable', Rule::in(array_keys(ProductAccess::ROLE_LABELS))],
            'only' => ['nullable', 'string', 'max:40'],
        ]);
        // Tek ürünün yetkisi değiştirilirken (ör. hrm adresinde) başka ürünlerin erişimi etkilenmez
        if (! empty($data['only'])) {
            $productKeys = array_values(array_intersect($productKeys, [$data['only']]));
        }
        // Yalnızca firmanın aktif ürünleri dikkate alınır; diğer anahtarlar yok sayılır
        $wanted = array_filter(array_intersect_key($data['access'] ?? [], array_flip($productKeys)));

        $before = array_intersect_key($this->entitlements->accessOf($target), array_flip($productKeys));

        DB::transaction(function () use ($target, $wanted, $productKeys) {
            $organization = $this->lockOrganization();

            if ($wanted !== [] && $target->isActive() && ! $this->entitlements->canTakeSeat($organization, $target)) {
                throw ValidationException::withMessages(['capacity' => $this->capacityMessage($organization)]);
            }

            foreach ($productKeys as $key) {
                if (isset($wanted[$key])) {
                    ProductAccess::updateOrCreate(
                        ['membership_id' => $target->id, 'product_key' => $key],
                        ['role' => $wanted[$key]],
                    );
                } else {
                    ProductAccess::where('membership_id', $target->id)->where('product_key', $key)->delete();
                }
            }
        });

        if ($before != $wanted) {
            $this->audit->tenant('member.products_changed', $target->user->name.' ürün erişimleri güncellendi', $target, ['before' => $before, 'after' => $wanted]);

            if ($target->user_id !== $request->user('web')->id) {
                $names = $this->entitlements->activeProducts($organization)->whereIn('key', array_keys($wanted))->pluck('name')->all();
                $target->user->notify(new ProductAccessChanged($organization, $names, $request->user('web')->name));
            }
        }

        return back()->with('status', $target->user->name.' için ürün erişimleri güncellendi.');
    }

    public function resendInvitation(Request $request, int $invitation): RedirectResponse
    {
        $invitation = Invitation::whereNull('accepted_at')->findOrFail($invitation);
        $this->gate($request)->authorize('invitations.manage', [$invitation]);

        $this->invitations->resend($invitation, $this->isHrmHost() ? 'hrm' : null);
        $this->audit->tenant('invitation.resent', $invitation->email.' davetini yeniden gönderdi', $invitation);

        return back()->with('status', $invitation->email.' adresine davet yeniden gönderildi.');
    }

    public function cancelInvitation(Request $request, int $invitation): RedirectResponse
    {
        $invitation = Invitation::whereNull('accepted_at')->findOrFail($invitation);
        $this->gate($request)->authorize('invitations.manage', [$invitation]);

        $invitation->delete();
        $this->audit->tenant('invitation.cancelled', $invitation->email.' davetini iptal etti', $invitation);

        return back()->with('status', $invitation->email.' davetini iptal ettiniz; bağlantı artık çalışmaz.');
    }

    /**
     * Şirketin kendi ürün adresinde (hrm.<alan adı>) davet göndermeden kullanıcı oluşturma.
     * Şifreyi yönetici verir ya da sistem üretir; üretilen şifre yalnızca bu yanıtta bir kez gösterilir.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->isHrmHost(), 404);

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254'],
            'role' => ['required', Rule::in(array_keys(Membership::ROLE_LABELS))],
            'access' => ['nullable', Rule::in(array_keys(ProductAccess::ROLE_LABELS))],
            'password' => ['nullable', 'string', 'min:10', 'max:200'],
        ], [], ['name' => 'ad soyad', 'email' => 'e-posta', 'role' => 'rol', 'access' => 'yetki', 'password' => 'şifre']);

        $this->gate($request)->authorize('members.invite', [$data['role']]);

        if (User::where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages(['email' => 'Bu e-posta adresiyle zaten bir hesap var. Kişiye davet göndererek ekleyebilirsiniz.']);
        }

        $organization = $this->current->getOrFail();
        $plain = $data['password'] ?? null ?: Str::password(14, symbols: false);

        DB::transaction(function () use ($data, $plain, $organization, &$membership) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $plain]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $membership = Membership::create(['user_id' => $user->id, 'role' => $data['role'], 'status' => Membership::STATUS_ACTIVE]);

            if (! empty($data['access']) && $this->entitlements->hasProduct($organization, 'hrm')) {
                ProductAccess::create(['membership_id' => $membership->id, 'product_key' => 'hrm', 'role' => $data['access']]);
            }
        });

        $this->audit->tenant('member.created', $data['name'].' kullanıcısını oluşturdu ('.Membership::ROLE_LABELS[$data['role']].')', $membership, ['user_id' => $membership->user_id]);

        return back()->with('status', $data['name'].' için hesap oluşturuldu.')
            ->with('new_password', ['name' => $data['name'], 'email' => $data['email'], 'password' => $plain]);
    }

    /** Yönetici başka bir kullanıcının şifresini belirler (boşsa sistem üretir); şifre yalnızca bir kez gösterilir. */
    public function setPassword(Request $request, int $membership): RedirectResponse
    {
        abort_unless($this->isHrmHost(), 404);

        $target = Membership::with('user')->findOrFail($membership);
        $this->gate($request)->authorize('members.manage', [$target]);

        $data = $request->validate(['password' => ['nullable', 'string', 'min:10', 'max:200']], [], ['password' => 'şifre']);

        // Başka firmalarda da hesabı olan kişinin şifresi bu firmadan değiştirilemez
        if ($this->belongsToOtherFirms($target)) {
            throw ValidationException::withMessages(['password' => 'Bu kişinin başka bir firmada da hesabı var; şifresini yalnızca kendisi değiştirebilir ya da "Şifremi unuttum" ile sıfırlayabilir.']);
        }

        $plain = $data['password'] ?? null ?: Str::password(14, symbols: false);
        $target->user->forceFill(['password' => $plain, 'remember_token' => Str::random(60)])->save();

        $this->audit->tenant('member.password_set', $target->user->name.' kullanıcısının şifresini belirledi', $target, ['user_id' => $target->user_id]);

        return back()->with('status', $target->user->name.' için yeni şifre belirlendi.')
            ->with('new_password', ['name' => $target->user->name, 'email' => $target->user->email, 'password' => $plain]);
    }

    /** Üyeyi firmadan siler. Kişi başka firmada da üyeyse yalnızca bu firmadaki üyelik kalkar; personel kaydı silinmez. */
    public function destroy(Request $request, int $membership): RedirectResponse
    {
        $target = Membership::with('user')->findOrFail($membership);
        $this->gate($request)->authorize('members.delete', [$target]);

        $name = $target->user->name;
        $userId = $target->user_id;
        $alsoElsewhere = $this->belongsToOtherFirms($target);

        DB::transaction(function () use ($target) {
            $target->delete();
        });

        if (! $alsoElsewhere) {
            // Başka hiçbir firmada üyeliği yoksa hesap da kaldırılır
            User::whereKey($userId)->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }
        }

        $this->audit->tenant('member.deleted', $name.' kullanıcısını sildi', null, ['user_id' => $userId]);

        return back()->with('status', $name.' silindi.');
    }

    /** Kişinin bu firma dışında da üyeliği var mı? RLS başka firmaların satırlarını gizlediği için kısa süreliğine bağlam dışına çıkılır. */
    private function belongsToOtherFirms(Membership $target): bool
    {
        $organizationId = $this->current->id();
        $database = app(DatabaseContext::class);

        $database->leave();
        try {
            return Membership::withoutGlobalScope(OrganizationScope::class)
                ->where('user_id', $target->user_id)
                ->where('organization_id', '!=', $organizationId)
                ->exists();
        } finally {
            $database->enter($organizationId);
        }
    }

    private function isHrmHost(): bool
    {
        return request()->attributes->get('product_host') === 'hrm';
    }

    /** Kapasite kontrolü sırasında aynı anda iki işlemin kapasiteyi aşmaması için firma satırını kilitler. */
    private function lockOrganization(): Organization
    {
        return Organization::whereKey($this->current->id())->lockForUpdate()->firstOrFail();
    }

    private function capacityMessage(Organization $organization): string
    {
        return 'Kullanıcı kapasitesi dolu ('.$this->entitlements->usedSeats($organization).' / '.$organization->user_capacity
            .'). Bu kişiye ürün erişimi verebilmek için kapasiteyi artırmanız ya da başka bir kullanıcının erişimini kaldırmanız gerekir.';
    }

    private function gate(Request $request)
    {
        return Gate::forUser($request->user('web'));
    }
}
