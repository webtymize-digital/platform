# Ürün modülleri

Her ürün (Proje Yönetimi, CRM, İK) bu klasörde bağımsız bir modüldür ve Core'un servislerini kullanır.

## Yapı

```
Modules/Crm/
  CrmServiceProvider.php   ürün anahtarı ve adres öneki (ModuleServiceProvider'dan türer)
  routes.php               modülün rotaları (korumalar otomatik)
  Http/                    controller'lar
  Models/                  modeller
  Policies/                yetki kuralları
  database/migrations/     modülün tabloları
  resources/views/         görünümler  →  view('crm::...')
```

Yeni modül: klasörü oluştur, ServiceProvider'ı `bootstrap/providers.php` dosyasına ekle,
ürünü `products` tablosuna ekle.

## Kurallar (zorunlu)

1. **Tablolar** modül önekiyle adlandırılır: `crm_*`, `projects_*`, `hrm_*`.
2. Her tabloda zorunlu `organization_id` (foreign key, cascade) bulunur.
3. Her tablonun migration'ında RLS açılır:
   `if (DB::getDriverName() === 'pgsql') DatabaseContext::enableRowLevelSecurity('crm_contacts');`
4. Her model `BelongsToOrganization` trait'ini kullanır (global scope + organization_id otomatik).
5. Kayıt işlemleri Policy'den geçer; ürün rolü `$request->attributes->get('product_role')` ile gelir
   (manager | staff | viewer).
6. Bir modül başka bir modülün tablolarına doğrudan yazmaz; ortak ihtiyaçlar Core servisleriyle karşılanır:
   - Dosyalar: `App\Core\Files\FileStorage` (+ `FileStorage::authorizeOwnerUsing()` ile modül kuralı)
   - Bildirimler: `App\Core\Notifications\OrganizationNotification` sınıfından türet
   - İşlem kayıtları: `App\Core\Audit\AuditLogger::tenant()`
7. Kuyruk işleri `App\Core\Tenancy\Jobs\OrganizationJob` trait'ini kullanır ve oluşturulurken
   `$this->captureOrganization()` çağırır.
8. Zamanlanmış görevler `App\Core\Tenancy\OrganizationRunner::forEachActive()` ile firma firma çalışır.
9. Arama, filtreleme ve CSV içe/dışa aktarma da yalnızca Eloquent modelleri (global scope) üzerinden yapılır;
   ham SQL gerekiyorsa RLS yine korur ama `organization_id` koşulu ayrıca yazılır.
10. Her yeni özellik için A/B izolasyon testi yazılır: A firmasının kullanıcısı B'nin kaydını
    listeleyemez, açamaz, düzenleyemez, silemez, dosyasını indiremez, aramada ve CSV'de göremez.
