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
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

        $members = Membership::with('user:id,name,email')
            ->orderByRaw("case role when 'owner' then 0 when 'admin' then 1 else 2 end")
            ->orderBy('id')
            ->get()
            ->each(function (Membership $m) use ($gate, $access) {
                $m->setAttribute('can_manage', $gate->allows('members.manage', [$m]));
                $m->setAttribute('can_toggle', $gate->allows('members.toggleStatus', [$m]));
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
                if ($this->entitlements->occupiesSeat($target) && $this->entitlements->usedSeats($organization) >= $organization->user_capacity) {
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
        ]);
        // Yalnızca firmanın aktif ürünleri dikkate alınır; diğer anahtarlar yok sayılır
        $wanted = array_filter(array_intersect_key($data['access'] ?? [], array_flip($productKeys)));

        $before = $this->entitlements->accessOf($target);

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

        $this->invitations->resend($invitation);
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
