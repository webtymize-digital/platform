<?php

namespace App\Core\Audit\Models;

use Illuminate\Database\Eloquent\Model;

/** Tek bir işlem kaydı. Yalnızca eklenir; güncellenmez, silinmez. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public const ACTION_LABELS = [
        'auth.login' => 'Giriş',
        'auth.failed' => 'Hatalı giriş denemesi',
        'auth.logout' => 'Çıkış',
        'auth.password_reset_requested' => 'Şifre sıfırlama istendi',
        'auth.password_reset' => 'Şifre sıfırlandı',
        'profile.updated' => 'Profil güncellendi',
        'profile.password_changed' => 'Şifre değiştirildi',
        'invitation.sent' => 'Davet gönderildi',
        'invitation.resent' => 'Davet yeniden gönderildi',
        'invitation.cancelled' => 'Davet iptal edildi',
        'invitation.accepted' => 'Davet kabul edildi',
        'member.role_changed' => 'Rol değişti',
        'member.disabled' => 'Kullanıcı kapatıldı',
        'member.enabled' => 'Kullanıcı açıldı',
        'member.products_changed' => 'Ürün erişimi değişti',
        'member.created' => 'Kullanıcı oluşturuldu',
        'member.password_set' => 'Kullanıcı şifresi belirlendi',
        'member.deleted' => 'Kullanıcı silindi',
        'settings.updated' => 'Ayarlar güncellendi',
        'settings.logo_updated' => 'Logo güncellendi',
        'settings.logo_removed' => 'Logo kaldırıldı',
        'file.deleted' => 'Dosya silindi',
        'admin.login' => 'Panel girişi',
        'organization.created' => 'Firma oluşturuldu',
        'organization.updated' => 'Firma güncellendi',
        'subscription.updated' => 'Abonelik güncellendi',
        'capacity_tier.created' => 'Kapasite paketi eklendi',
        'capacity_tier.updated' => 'Kapasite paketi güncellendi',
        'product.updated' => 'Ürün güncellendi',
        'plan.updated' => 'Paket güncellendi',
        'pricing.updated' => 'Fiyatlar güncellendi',
        'billing.updated' => 'Fatura bilgileri güncellendi',
        'hrm.settings_updated' => 'İK modül ayarları güncellendi',
        'hrm.role_created' => 'İK rolü oluşturuldu',
        'hrm.role_updated' => 'İK rolü güncellendi',
        'hrm.role_deleted' => 'İK rolü silindi',
        'hrm.roles_assigned' => 'İK rolleri atandı',
        'hrm.org_changed' => 'İK organizasyon değişikliği',
        'hrm.employee_changed' => 'İK personel kaydı değişti',
        'hrm.employee_exported' => 'İK personel listesi dışa aktarıldı',
        'hrm.leave_changed' => 'İK izin kaydı değişti',
        'hrm.document_changed' => 'İK belge kaydı değişti',
        'hrm.salary_changed' => 'İK ücret kaydı değişti',
        'hrm.announcement_changed' => 'İK duyurusu değişti',
        'hrm.salary_exported' => 'İK ücret listesi dışa aktarıldı',
    ];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }

    public function save(array $options = []): bool
    {
        // Var olan kayıt değiştirilemez (veritabanında da UPDATE yetkisi yok)
        if ($this->exists) {
            throw new \LogicException('İşlem kayıtları değiştirilemez.');
        }

        return parent::save($options);
    }
}
