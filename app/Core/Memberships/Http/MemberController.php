<?php

namespace App\Core\Memberships\Http;

use App\Core\Audit\AuditLogger;
use App\Core\Authentication\Avatars;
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

        $members = Membership::with('user:id,name,email,avatar_path')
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

        if ($host = $this->productHost()) {
            return $this->productIndex($host, $members, $pending, $gate, $organization);
        }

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
        $host = $this->productHost();
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        if ($host) {
            $data = $request->validate([
                'email' => ['required', 'email', 'max:254'],
                'role' => ['required', Rule::in(array_keys(ProductAccess::HRM_LABELS))],
            ], [], ['email' => 'e-posta', 'role' => 'rol']);
            $panelRole = $data['role'];
            $data['role'] = Membership::ROLE_MEMBER;
        } else {
            $data = $request->validate([
                'email' => ['required', 'email', 'max:254'],
                'role' => ['required', Rule::in(array_keys(Membership::ROLE_LABELS))],
            ], [], ['email' => 'e-posta', 'role' => 'rol']);
        }

        $this->gate($request)->authorize('members.invite', [$data['role']]);

        $existing = User::where('email', $data['email'])->first();
        $existingMember = $existing ? Membership::where('user_id', $existing->id)->where('status', Membership::STATUS_ACTIVE)->first() : null;

        if ($existingMember) {
            // Başka panelde zaten üye olan kişiye bu panelin erişimi doğrudan verilir (davet gerekmez)
            if ($host && ! ProductAccess::where('membership_id', $existingMember->id)->where('product_key', $host)->exists()) {
                $this->applyPanelRole($existingMember, $host, $panelRole);
                $this->audit->tenant('member.access_granted', $existing->name.' kullanıcısına panel erişimi verdi ('.ProductAccess::HRM_LABELS[$panelRole].')', $existingMember, ['user_id' => $existing->id, 'product' => $host]);

                return back()->with('status', $existing->name.' zaten kayıtlı bir kullanıcı; bu panele '.ProductAccess::HRM_LABELS[$panelRole].' olarak eklendi.');
            }

            throw ValidationException::withMessages(['email' => 'Bu kişi zaten çalışma alanının üyesi.']);
        }

        $by = ['invited_by_user_id' => $request->user('web')->id];
        if ($host) {
            $by['product_access'] = [$host => $panelRole];
        }

        $invitation = $this->invitations->invite($this->current->getOrFail(), $data['email'], $data['role'], $by, $host);
        $this->audit->tenant('invitation.sent', $data['email'].' adresine davet gönderdi ('.($host ? ProductAccess::HRM_LABELS[$panelRole] : $invitation->roleLabel()).')', $invitation, ['email' => $data['email'], 'role' => $data['role']]);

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
        abort_if($target->isFixedAdmin(), 403);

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

        $this->invitations->resend($invitation, $this->productHost());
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
        $host = $this->productHost();
        abort_unless($host !== null, 404);

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254'],
            'role' => ['required', Rule::in(array_keys(ProductAccess::HRM_LABELS))],
            'password' => ['nullable', 'string', 'min:10', 'max:200'],
        ], [], ['name' => 'ad soyad', 'email' => 'e-posta', 'role' => 'rol', 'password' => 'şifre']);

        $this->gate($request)->authorize('members.invite', [Membership::ROLE_MEMBER]);

        $organization = $this->current->getOrFail();
        if (! $this->entitlements->hasProduct($organization, $host)) {
            throw ValidationException::withMessages(['email' => 'Bu ürün firmanızın aboneliğinde etkin değil.']);
        }

        $existing = User::where('email', $data['email'])->first();
        if ($existing) {
            $member = Membership::where('user_id', $existing->id)->where('status', Membership::STATUS_ACTIVE)->first();
            if ($member && ! ProductAccess::where('membership_id', $member->id)->where('product_key', $host)->exists()) {
                $this->applyPanelRole($member, $host, $data['role']);
                $this->audit->tenant('member.access_granted', $existing->name.' kullanıcısına panel erişimi verdi', $member, ['user_id' => $existing->id, 'product' => $host]);

                return back()->with('status', $existing->name.' zaten kayıtlı bir kullanıcı; bu panele '.ProductAccess::HRM_LABELS[$data['role']].' olarak eklendi (mevcut şifresi değişmedi).');
            }

            throw ValidationException::withMessages(['email' => 'Bu e-posta adresiyle zaten bir hesap var.']);
        }

        $plain = $data['password'] ?? null ?: Str::password(14, symbols: false);

        DB::transaction(function () use ($data, $plain, $host, &$membership) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $plain]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $membership = Membership::create(['user_id' => $user->id, 'role' => Membership::ROLE_MEMBER, 'status' => Membership::STATUS_ACTIVE]);
            ProductAccess::create(['membership_id' => $membership->id, 'product_key' => $host, 'role' => $data['role']]);
        });

        $this->audit->tenant('member.created', $data['name'].' kullanıcısını oluşturdu ('.ProductAccess::HRM_LABELS[$data['role']].')', $membership, ['user_id' => $membership->user_id, 'product' => $host]);

        return back()->with('status', $data['name'].' için hesap oluşturuldu.')
            ->with('new_password', ['name' => $data['name'], 'email' => $data['email'], 'password' => $plain]);
    }

    /** Yönetici başka bir kullanıcının şifresini belirler (boşsa sistem üretir); şifre yalnızca bir kez gösterilir. */
    public function setPassword(Request $request, int $membership): RedirectResponse
    {
        abort_unless($this->productHost() !== null, 404);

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
        abort_if($target->isFixedAdmin(), 403);

        $name = $target->user->name;
        $userId = $target->user_id;

        // Paneller bağımsızdır: kişinin başka bir panelde de erişimi varsa yalnızca bu panelden kaldırılır
        $host = $this->productHost();
        if ($host && ProductAccess::where('membership_id', $target->id)->where('product_key', '!=', $host)->exists()) {
            ProductAccess::where('membership_id', $target->id)->where('product_key', $host)->delete();
            if ($host === 'hrm' && Schema::hasTable('hrm_role_assignments')) {
                DB::table('hrm_role_assignments')->where('membership_id', $target->id)->delete();
            }
            $this->audit->tenant('member.access_removed', $name.' kullanıcısını bu panelden kaldırdı', $target, ['user_id' => $userId, 'product' => $host]);

            return back()->with('status', $name.' bu panelden kaldırıldı (diğer paneldeki erişimi duruyor).');
        }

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

    /** Ürün adresindeysek ürün anahtarı (hrm | projects), değilse null. */
    private function productHost(): ?string
    {
        $host = request()->attributes->get('product_host');

        return in_array($host, ['hrm', 'projects', 'crm'], true) ? $host : null;
    }

    /** Panelde görünen rol: firma sahibi/yöneticisi ya da bu ürünün Yöneticisi → manager, diğerleri → staff. */
    /** Panel rolü seçilebilir mi: sabit yönetici hariç herkes; firma sahibi satırını da firma sahibi/yöneticisi değiştirebilir. */
    private function canChangePanelRole(Membership $target): bool
    {
        if ($target->isFixedAdmin()) {
            return false;
        }

        $actor = $this->current->membership();

        if ($target->id === $actor?->id) {
            return true;
        }

        if ($target->role === Membership::ROLE_OWNER) {
            return in_array($actor?->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true);
        }

        return (bool) $target->can_manage;
    }

    private function panelRole(Membership $m, array $access, string $host): string
    {
        if ($m->role === Membership::ROLE_ADMIN || ($m->role === Membership::ROLE_OWNER && ($access[$host] ?? null) !== ProductAccess::ROLE_STAFF)) {
            return ProductAccess::ROLE_MANAGER;
        }

        return ($access[$host] ?? null) === ProductAccess::ROLE_MANAGER ? ProductAccess::ROLE_MANAGER : ProductAccess::ROLE_STAFF;
    }

    private function productIndex(string $host, $members, $pending, $gate, Organization $organization): View
    {
        // Her ürün bağımsızdır: yalnızca bu ürüne erişimi olanlar (ve firma yöneticileri) listelenir
        // Sabit yönetici (Gökhan Sürmeli) listenin en üstünde; diğerleri mevcut sırada
        $members = $members->filter(fn (Membership $m) => in_array($m->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true) || isset($m->access[$host]))
            ->sortBy(fn (Membership $m) => $m->isFixedAdmin() ? 0 : 1)->values();

        $logins = \App\Core\Audit\Models\AuditLog::where('action', 'auth.login')->where('actor_type', 'user')
            ->whereIn('actor_id', $members->pluck('user_id'))
            ->orderBy('actor_id')->orderByDesc('created_at')
            ->selectRaw('distinct on (actor_id) actor_id, created_at, ip, details')->get()->keyBy('actor_id');

        $members->each(function (Membership $m) use ($host, $logins) {
            $m->setAttribute('panel_role', $this->panelRole($m, $m->access, $host));
            $m->setAttribute('is_owner', $m->role === Membership::ROLE_OWNER);
            $m->setAttribute('is_fixed_admin', $m->isFixedAdmin());
            $m->setAttribute('can_panel_role', $this->canChangePanelRole($m));
            if ($m->isFixedAdmin()) {
                $m->setAttribute('can_toggle', false);
                $m->setAttribute('can_delete', false);
            }
            $log = $logins->get($m->user_id);
            $m->setAttribute('login_ip', $log?->ip);
            $m->setAttribute('login_device', $log ? $this->deviceLabel((string) (((array) $log->details)['ua'] ?? '')) : null);
            $m->setAttribute('avatar_url', $m->user->avatarUrl());
        });

        $pending = $pending->filter(fn (Invitation $i) => isset(($i->product_access ?? [])[$host]) || (($i->product_access ?? null) === null && $host === 'hrm'))->values();

        return view('core.members.product', [
            'organization' => $organization,
            'host' => $host,
            'hostName' => config('platform.product_names')[$host] ?? 'Webtymize',
            'me' => $this->current->membership(),
            'members' => $members,
            'pending' => $pending,
            'roleLabels' => ProductAccess::HRM_LABELS,
        ]);
    }

    /** Tarayıcı bilgisinden (User-Agent) okunur kısa cihaz özeti: "Chrome · Windows". */
    private function deviceLabel(string $ua): ?string
    {
        if ($ua === '') {
            return null;
        }
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Tarayıcı',
        };
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Bilinmeyen sistem',
        };

        return $browser.' · '.$os;
    }

    /** Panel rolü: Yönetici = bu ürünün yöneticisi, Kullanıcı = personel. Yalnızca bu ürünün erişimine dokunur; başka panelin rolü değişmez. */
    private function applyPanelRole(Membership $target, string $host, string $role): void
    {
        DB::transaction(function () use ($target, $host, $role) {
            $organization = $this->lockOrganization();
            $had = ProductAccess::where('membership_id', $target->id)->where('product_key', $host)->exists();

            if (! $had && $target->isActive() && ! $this->entitlements->canTakeSeat($organization, $target)) {
                throw ValidationException::withMessages(['capacity' => $this->capacityMessage($organization)]);
            }

            ProductAccess::updateOrCreate(['membership_id' => $target->id, 'product_key' => $host], ['role' => $role]);

            // Firma "Yöneticisi" her ürüne yönetici olarak girer; bu panelde Kullanıcı yapılıyorsa firma rolü de Üye'ye iner
            if ($role === ProductAccess::ROLE_STAFF && $target->role === Membership::ROLE_ADMIN) {
                // Diğer paneller bağımsız kalır: oradaki yönetici yetkisi ürün rolü olarak korunur
                foreach ($this->entitlements->activeProducts($organization)->pluck('key') as $other) {
                    if ($other !== $host) {
                        ProductAccess::updateOrCreate(['membership_id' => $target->id, 'product_key' => $other], ['role' => ProductAccess::ROLE_MANAGER]);
                    }
                }
                $target->update(['role' => Membership::ROLE_MEMBER]);
            }
        });
    }

    /** Panel adresinde rol değiştirme: Yönetici ↔ Kullanıcı. */
    public function updatePanelRole(Request $request, int $membership): RedirectResponse
    {
        $host = $this->productHost();
        abort_unless($host !== null, 404);

        $target = Membership::with('user')->findOrFail($membership);
        // Kendi panel rolünü de seçebilir (Sahip hariç); başkalarınınkini yönetebilen herkes değiştirebilir
        abort_if($target->isFixedAdmin(), 403);
        $self = $target->id === $this->current->membership()?->id;
        $ownerTarget = $target->role === Membership::ROLE_OWNER && ! $self;

        if ($ownerTarget) {
            // Firma sahibinin panel rolünü firma sahibi ya da firma yöneticisi değiştirebilir
            $this->gate($request)->authorize('members.view');
            abort_unless(in_array($this->current->membership()?->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true), 403);
        } else {
            $self ? $this->gate($request)->authorize('members.view') : $this->gate($request)->authorize('members.manage', [$target]);
        }

        $role = $request->validate(['role' => ['required', Rule::in(array_keys(ProductAccess::HRM_LABELS))]], [], ['role' => 'rol'])['role'];
        $this->applyPanelRole($target, $host, $role);

        $this->audit->tenant('member.role_changed', $target->user->name.' rolü: '.ProductAccess::HRM_LABELS[$role], $target, ['user_id' => $target->user_id, 'product' => $host]);

        return back()->with('status', $target->user->name.' artık '.ProductAccess::HRM_LABELS[$role].'.');
    }

    /** Kullanıcı penceresi: ad, e-posta, rol, şifre ve profil resmi. */
    public function update(Request $request, int $membership): RedirectResponse
    {
        $host = $this->productHost();
        abort_unless($host !== null, 404);

        $target = Membership::with('user')->findOrFail($membership);
        $this->gate($request)->authorize('members.manage', [$target]);
        abort_if($target->role === Membership::ROLE_OWNER, 403);

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')->ignore($target->user_id)],
            'role' => ['required', Rule::in(array_keys(ProductAccess::HRM_LABELS))],
            'password' => ['nullable', 'string', 'min:10', 'max:200'],
            'avatar' => ['nullable', 'file', 'max:4096'],
            'remove_avatar' => ['nullable', 'boolean'],
        ], [], ['name' => 'ad soyad', 'email' => 'e-posta', 'role' => 'rol', 'password' => 'şifre', 'avatar' => 'profil resmi']);

        // Sabit yönetici hesabının paneldeki rolü değiştirilemez
        if ($target->isFixedAdmin()) {
            $data['role'] = ProductAccess::ROLE_MANAGER;
        }

        $user = $target->user;
        $identityChanged = $data['name'] !== $user->name || $data['email'] !== $user->email || ! empty($data['password']);

        // Başka firmalarda da hesabı olan kişinin ad, e-posta ve şifresi bu firmadan değiştirilemez
        if ($identityChanged && $this->belongsToOtherFirms($target)) {
            throw ValidationException::withMessages(['name' => 'Bu kişinin başka bir firmada da hesabı var; ad, e-posta ve şifresini yalnızca kendisi değiştirebilir. Rol ve profil resmi değiştirilebilir.']);
        }

        $changes = [];
        if ($identityChanged) {
            $before = [$user->name, $user->email];
            $user->name = $data['name'];
            if ($data['email'] !== $user->email) {
                $user->email = $data['email'];
                $user->email_verified_at = now();
            }
            if (! empty($data['password'])) {
                $user->password = $data['password'];
                $user->remember_token = Str::random(60);
                $changes[] = 'şifre';
            }
            $user->save();
            if ($before !== [$user->name, $user->email]) {
                $changes[] = 'ad/e-posta';
            }
        }

        if (! empty($request->boolean('remove_avatar'))) {
            Avatars::delete($user);
            $changes[] = 'profil resmi kaldırıldı';
        } elseif ($request->hasFile('avatar')) {
            Avatars::store($user, $request->file('avatar'));
            $changes[] = 'profil resmi';
        }

        $current = $this->panelRole($target, ProductAccess::where('membership_id', $target->id)->pluck('role', 'product_key')->all(), $host);
        if ($current !== $data['role']) {
            $this->applyPanelRole($target, $host, $data['role']);
            $changes[] = 'rol: '.ProductAccess::HRM_LABELS[$data['role']];
        }

        if ($changes !== []) {
            $this->audit->tenant('member.updated', $user->name.' kullanıcısını güncelledi ('.implode(', ', $changes).')', $target, ['user_id' => $target->user_id]);
        }

        return back()->with('status', $user->name.' güncellendi.');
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
