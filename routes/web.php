<?php

use App\Admin\Http\Controllers\AdminLoginController;
use App\Admin\Http\Controllers\AuditLogController as AdminAuditLogController;
use App\Admin\Http\Controllers\PlanController;
use App\Admin\Http\Controllers\ProductController;
use App\Admin\Http\Controllers\InvitationController;
use App\Admin\Http\Controllers\MemberPasswordController;
use App\Admin\Http\Controllers\OrganizationController;
use App\Admin\Http\Controllers\SubscriptionController;
use App\Admin\Http\Middleware\AuthenticateAdmin;
use App\Core\Audit\Http\AuditLogController;
use App\Core\Authentication\Http\LoginController;
use App\Core\Billing\Http\BillingController;
use App\Core\Authentication\Http\PasswordResetController;
use App\Core\Authentication\Http\AvatarController;
use App\Core\Authentication\Http\ProfileController;
use App\Core\Http\WorkspaceHomeController;
use App\Core\Memberships\Http\AcceptInvitationController;
use App\Core\Files\Http\FileController;
use App\Core\Memberships\Http\MemberController;
use App\Core\Notifications\Http\NotificationController;
use App\Core\Organizations\Http\SettingsController;
use App\Core\Subscriptions\Http\SubscriptionOverviewController;
use App\Core\Tenancy\EnsureOrganizationMember;
use App\Core\Tenancy\ResolveOrganization;
use Illuminate\Support\Facades\Route;

$domain = config('platform.domain');

// ── Webtymize yönetim paneli: panel.<domain> (ayrı hesaplar, "admin" guard'ı) ──
Route::domain(config('platform.panel_subdomain').'.'.$domain)->group(function () {
    Route::get('/giris', [AdminLoginController::class, 'show'])->name('panel.login');
    Route::post('/giris', [AdminLoginController::class, 'store'])->name('panel.login.store');
    Route::post('/cikis', [AdminLoginController::class, 'destroy'])->name('panel.logout');

    Route::middleware(AuthenticateAdmin::class)->group(function () {
        Route::get('/', fn () => redirect()->route('panel.organizations.index'))->name('panel.home');

        Route::get('/firmalar', [OrganizationController::class, 'index'])->name('panel.organizations.index');
        Route::get('/islem-kayitlari', AdminAuditLogController::class)->name('panel.audit.index');

        Route::get('/paketler', [PlanController::class, 'index'])->name('panel.plans.index');
        Route::put('/paketler/fiyatlar', [PlanController::class, 'updatePrices'])->name('panel.plans.prices');
        Route::post('/paketler/birlikte-alim', [PlanController::class, 'storeBundle'])->name('panel.plans.bundles.store');
        Route::put('/paketler/birlikte-alim', [PlanController::class, 'updateBundles'])->name('panel.plans.bundles.update');
        Route::delete('/paketler/birlikte-alim', [PlanController::class, 'destroyBundle'])->name('panel.plans.bundles.destroy');
        Route::put('/paketler/{plan}', [PlanController::class, 'updatePlan'])->whereNumber('plan')->name('panel.plans.update');

        Route::get('/urunler', [ProductController::class, 'index'])->name('panel.products.index');
        Route::post('/urunler', [ProductController::class, 'store'])->name('panel.products.store');
        Route::put('/urunler/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('panel.products.update');
        Route::get('/firmalar/yeni', [OrganizationController::class, 'create'])->name('panel.organizations.create');
        Route::post('/firmalar', [OrganizationController::class, 'store'])->name('panel.organizations.store');
        Route::get('/firmalar/{organization}', [OrganizationController::class, 'edit'])->whereNumber('organization')->name('panel.organizations.edit');
        Route::put('/firmalar/{organization}', [OrganizationController::class, 'update'])->whereNumber('organization')->name('panel.organizations.update');
        Route::delete('/firmalar/{organization}', [OrganizationController::class, 'destroy'])->whereNumber('organization')->name('panel.organizations.destroy');

        Route::get('/firmalar/{organization}/abonelik', [SubscriptionController::class, 'edit'])->whereNumber('organization')->name('panel.subscriptions.edit');
        Route::put('/firmalar/{organization}/abonelik', [SubscriptionController::class, 'update'])->whereNumber('organization')->name('panel.subscriptions.update');

        Route::post('/firmalar/{organization}/uyeler/{membership}/sifre-sifirla', [MemberPasswordController::class, 'send'])
            ->whereNumber(['organization', 'membership'])->name('panel.members.password-reset');
        Route::post('/firmalar/{organization}/davetler', [InvitationController::class, 'store'])->whereNumber('organization')->name('panel.invitations.store');
        Route::post('/firmalar/{organization}/davetler/{invitation}/yeniden-gonder', [InvitationController::class, 'resend'])
            ->whereNumber(['organization', 'invitation'])->name('panel.invitations.resend');
    });
});

// ── Müşteri çalışma alanı: <firma>.<domain> ("web" guard'ı) ──
Route::domain('{organization}.'.$domain)
    ->middleware(ResolveOrganization::class)
    ->group(function () {
        // Giriş / çıkış
        Route::get('/giris', [LoginController::class, 'show'])->name('login');
        Route::post('/giris', [LoginController::class, 'store'])->name('login.store');
        Route::post('/cikis', [LoginController::class, 'destroy'])->name('logout');

        // Şifremi unuttum / yeni şifre (giriş gerektirmez)
        Route::get('/sifremi-unuttum', [PasswordResetController::class, 'request'])->name('password.request');
        Route::post('/sifremi-unuttum', [PasswordResetController::class, 'send'])->name('password.email');
        Route::get('/sifre-sifirla/{token}', [PasswordResetController::class, 'edit'])->where('token', '[A-Za-z0-9]{20,128}')->name('password.reset');
        Route::post('/sifre-sifirla', [PasswordResetController::class, 'update'])->name('password.update');

        // Firma logosu (giriş sayfasında da görünür; yalnızca bu firmanın logosu)
        Route::get('/marka/logo', [SettingsController::class, 'logo'])->name('branding.logo');

        // Davet kabulü (giriş gerektirmez; kod tek kullanımlık ve süreli)
        Route::get('/davet/{token}', [AcceptInvitationController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->name('invitation.show');
        Route::post('/davet/{token}', [AcceptInvitationController::class, 'accept'])->where('token', '[A-Za-z0-9]{64}')->name('invitation.accept');

        // Giriş gerektiren sayfalar: yalnızca bu firmanın aktif üyeleri
        Route::middleware(['auth:web', EnsureOrganizationMember::class])->group(function () {
            Route::get('/', WorkspaceHomeController::class)->name('workspace.home');

            // Kullanıcı yönetimi (Sahip ve Yönetici; yetkiler MemberPolicy'de)
            Route::get('/kullanicilar', [MemberController::class, 'index'])->name('members.index');
            Route::post('/kullanicilar/davet', [MemberController::class, 'invite'])->name('members.invite');
            Route::post('/kullanicilar', [MemberController::class, 'store'])->name('members.store');
            Route::put('/kullanicilar/{membership}/sifre', [MemberController::class, 'setPassword'])->whereNumber('membership')->name('members.password');
            Route::delete('/kullanicilar/{membership}', [MemberController::class, 'destroy'])->whereNumber('membership')->name('members.destroy');
            Route::put('/kullanicilar/{membership}/rol', [MemberController::class, 'updateRole'])->whereNumber('membership')->name('members.role');
            Route::put('/kullanicilar/{membership}/panel-rol', [MemberController::class, 'updatePanelRole'])->whereNumber('membership')->name('members.panelrole');
            Route::put('/kullanicilar/{membership}', [MemberController::class, 'update'])->whereNumber('membership')->name('members.update');
            Route::put('/kullanicilar/{membership}/urunler', [MemberController::class, 'updateProducts'])->whereNumber('membership')->name('members.products');
            Route::post('/kullanicilar/{membership}/durum', [MemberController::class, 'toggleStatus'])->whereNumber('membership')->name('members.status');
            Route::post('/kullanicilar/davetler/{invitation}/yeniden-gonder', [MemberController::class, 'resendInvitation'])->whereNumber('invitation')->name('members.invitations.resend');
            // Ayarlar ve tema (Sahip ve Yönetici; firma adı yalnızca Sahip)
            Route::get('/ayarlar', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/ayarlar', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('/ayarlar/logo', [SettingsController::class, 'uploadLogo'])->name('settings.logo.upload');
            Route::delete('/ayarlar/logo', [SettingsController::class, 'removeLogo'])->name('settings.logo.remove');

            // Profil ve hesap (herkes, yalnızca kendi hesabı)
            Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
            Route::put('/profil', [ProfileController::class, 'updateName'])->name('profile.update');
            Route::put('/profil/sifre', [ProfileController::class, 'updatePassword'])->name('profile.password');
            Route::post('/profil/resim', [ProfileController::class, 'updateAvatar'])->name('profile.avatar');
            Route::delete('/profil/resim', [ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove');
            Route::get('/profil-resmi/{user}', [AvatarController::class, 'show'])->whereNumber('user')->name('avatar.show');

            // Bildirimler (her kullanıcı yalnızca kendi bildirimlerini, yalnızca bu firmada görür)
            Route::get('/bildirimler', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('/bildirimler/okundu', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::get('/bildirimler/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');

            // Ortak dosyalar (ürün modülleri yükler; indirme/silme her zaman yetki kontrolünden geçer)
            Route::get('/dosyalar/{file}/indir', [FileController::class, 'download'])->whereNumber('file')->name('files.download');
            Route::delete('/dosyalar/{file}', [FileController::class, 'destroy'])->whereNumber('file')->name('files.destroy');

            // Abonelik ve paket (yalnızca Sahip)
            Route::get('/abonelik', SubscriptionOverviewController::class)->name('subscription.show');

            // Ödeme ve fatura bilgileri (yalnızca Sahip)
            Route::get('/odeme', [BillingController::class, 'edit'])->name('billing.edit');
            Route::put('/odeme', [BillingController::class, 'update'])->name('billing.update');

            // İşlem kayıtları (Sahip ve Yönetici)
            Route::get('/islem-kayitlari', AuditLogController::class)->name('audit.index');

            Route::delete('/kullanicilar/davetler/{invitation}', [MemberController::class, 'cancelInvitation'])->whereNumber('invitation')->name('members.invitations.cancel');
        });
    });

// ── Ana alan adı: şirket sitesine yönlendir ──
Route::domain($domain)->get('/', fn () => redirect()->away('https://webtymize.com'));
