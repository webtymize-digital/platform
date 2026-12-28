<?php

namespace Modules\Hrm\Support;

/**
 * İK ürününün modül, özellik ve yetki kataloğu.
 *
 * Modüller (1-13, 15) firma tarafından açılıp kapatılabilir. Modül 14 (Yetkilendirme ve Güvenlik)
 * her zaman açıktır; rol, yetki ve ayar ekranları buradadır ("yonetim" anahtarı).
 * Yeni modül ya da özellik eklemek için yalnızca bu dosyaya satır eklemek yeterlidir.
 */
final class Catalog
{
    /** Ürün sürümü: Hakkında sayfasında ve alt bilgide gösterilir. Her yayında güncellenir. */
    public const VERSION = '1.0.0';

    public const ADMIN_ROLE = 'yonetici';

    /** "İK yöneticisi" hazır rolünde bulunmayan yetkiler. */
    public const IK_YONETICISI_YASAK = ['personel.update'];

    /** Yetki eylemleri */
    public const ACTION_LABELS = [
        'view' => 'Görüntüleme',
        'create' => 'Oluşturma',
        'update' => 'Düzenleme',
        'delete' => 'Silme',
        'approve' => 'Onaylama',
        'export' => 'Dışa aktarma',
    ];

    /**
     * @return array<string, array{no:int,name:string,desc:string,depends:array<int,string>,actions:array<int,string>,features:array<string,string>,ready:bool}>
     */
    public static function modules(): array
    {
        $std = ['view', 'create', 'update', 'delete', 'export'];
        $std_approve = ['view', 'create', 'update', 'delete', 'approve', 'export'];

        return [
            'personel' => [
                'no' => 1, 'name' => 'Personel', 'ready' => true,
                'desc' => 'Personel kayıtları, profil, özel alanlar ve değişiklik geçmişi.',
                'depends' => [], 'actions' => $std,
                'features' => [
                    'ozel_alanlar' => 'Özel personel alanları',
                    'toplu_islemler' => 'Toplu ekleme ve güncelleme (Excel/CSV)',
                    'gecmis' => 'Personel geçmişi (departman, pozisyon, ücret)',
                    'arsiv' => 'Arşiv ve yeniden işe alma',
                    'fotograf' => 'Personel fotoğrafı',
                ],
            ],
            'organizasyon' => [
                'no' => 2, 'name' => 'Organizasyon', 'ready' => true,
                'desc' => 'Departman, pozisyon, iş unvanı, şube ve organizasyon şeması.',
                'depends' => [], 'actions' => $std,
                'features' => [
                    'sema' => 'Organizasyon şeması',
                    'sube' => 'Şube ve lokasyon yönetimi',
                    'gecmis' => 'Organizasyon değişiklik geçmişi',
                ],
            ],
            'izin' => [
                'no' => 3, 'name' => 'İzin ve Devamsızlık', 'ready' => true,
                'desc' => 'İzin türleri, bakiyeler, talepler, onay süreçleri ve izin takvimi.',
                'depends' => ['personel'], 'actions' => $std_approve,
                'features' => [
                    'saatlik' => 'Saatlik ve yarım günlük izin',
                    'devamsizlik' => 'Devamsızlık kayıtları',
                    'cok_asamali_onay' => 'Çok aşamalı onay',
                    'devir' => 'İzin devri',
                    'takvim' => 'İzin takvimi',
                    'politika' => 'İzin politikaları',
                ],
            ],
            'devam' => [
                'no' => 4, 'name' => 'Devam Takibi', 'ready' => true,
                'desc' => 'Giriş/çıkış kayıtları, mesai, vardiya, fazla mesai ve puantaj.',
                'depends' => ['personel'], 'actions' => $std_approve,
                'features' => [
                    'vardiya' => 'Vardiya planlama (yakında)',
                    'fazla_mesai' => 'Fazla mesai talebi ve onayı',
                    'mobil' => 'Mobil uygulama ile giriş/çıkış (yakında)',
                    'puantaj' => 'Puantaj raporları',
                ],
            ],
            'ise_alim' => [
                'no' => 5, 'name' => 'İşe Alım ve Aday Takibi', 'ready' => true,
                'desc' => 'İş ilanları, adaylar, başvuru takibi ve aday havuzu.',
                'depends' => [], 'actions' => $std,
                'features' => [
                    'aday_havuzu' => 'Aday havuzu',
                    'gorusme' => 'Görüşme planlama ve hatırlatma',
                    'personele_donustur' => 'Adayı personele dönüştürme',
                    'raporlar' => 'İşe alım raporları',
                ],
            ],
            'surecler' => [
                'no' => 6, 'name' => 'İşe Başlama ve İşten Ayrılma', 'ready' => true,
                'desc' => 'Onboarding ve offboarding kontrol listeleri, görevler ve zimmet.',
                'depends' => ['personel'], 'actions' => $std,
                'features' => [
                    'isebaslama' => 'İşe başlama (onboarding)',
                    'ayrilma' => 'İşten ayrılma (offboarding)',
                ],
            ],
            'belge' => [
                'no' => 7, 'name' => 'Belge Yönetimi', 'ready' => true,
                'desc' => 'Personel belgeleri, geçerlilik takibi ve erişim kayıtları.',
                'depends' => ['personel'], 'actions' => $std,
                'features' => [
                    'gecerlilik' => 'Geçerlilik ve yenileme takibi',
                    'toplu_yukleme' => 'Toplu belge yükleme',
                    'erisim_gecmisi' => 'Belge erişim geçmişi',
                ],
            ],
            'performans' => [
                'no' => 8, 'name' => 'Performans Yönetimi', 'ready' => true,
                'desc' => 'Hedefler, değerlendirme dönemleri, geri bildirim ve 360 derece.',
                'depends' => ['personel'], 'actions' => $std_approve,
                'features' => [
                    'hedef' => 'Hedef yönetimi',
                    'degerlendirme' => 'Performans değerlendirme',
                    'geri_bildirim' => 'Geri bildirim',
                    'derece_360' => '360 derece değerlendirme',
                ],
            ],
            'egitim' => [
                'no' => 9, 'name' => 'Eğitim', 'ready' => true,
                'desc' => 'Eğitimler, katılım, sertifikalar ve eğitim geçmişi.',
                'depends' => ['personel'], 'actions' => $std,
                'features' => [
                    'sertifika' => 'Sertifika kayıtları ve yenileme',
                    'anket' => 'Eğitim değerlendirme anketi',
                ],
            ],
            'ucret' => [
                'no' => 10, 'name' => 'Ücret ve Yan Haklar', 'ready' => true,
                'desc' => 'Ücret geçmişi, değişiklik onayı, yan haklar ve ücret planlama.',
                'depends' => ['personel'], 'actions' => $std_approve,
                'features' => [
                    'yan_haklar' => 'Yan hak yönetimi',
                    'planlama' => 'Ücret planlama ve bütçe',
                    'degisiklik_onayi' => 'Ücret değişikliği onayı',
                ],
            ],
            'self_servis' => [
                'no' => 11, 'name' => 'Benim Sayfam', 'ready' => true,
                'desc' => 'Çalışanın kendi bilgileri, izin talepleri ve yöneticinin ekip ekranı.',
                'depends' => ['personel'], 'actions' => ['view', 'update'],
                'features' => [
                    'bilgi_guncelleme' => 'Çalışanın bilgi güncellemesi',
                    'yonetici' => 'Yönetici self servisi',
                ],
            ],
            'rapor' => [
                'no' => 12, 'name' => 'Raporlama ve Analitik', 'ready' => true,
                'desc' => 'Standart ve özel raporlar, grafikler, Excel/PDF çıktısı.',
                'depends' => [], 'actions' => ['view', 'create', 'export'],
                'features' => [
                    'ozel_rapor' => 'Özel rapor oluşturma',
                    'otomatik_gonderim' => 'Otomatik rapor gönderimi',
                ],
            ],
            'bildirim' => [
                'no' => 13, 'name' => 'Duyuru', 'ready' => true,
                'desc' => 'Duyurular, hedef kitle ve zamanlama, okundu bilgisi ve otomatik hatırlatmalar.',
                'depends' => [], 'actions' => ['view', 'create', 'update', 'delete'],
                'features' => [
                    'duyuru' => 'Duyuru yönetimi',
                    'eposta' => 'E-posta bildirimi',
                    'otomasyon' => 'Doğum günü ve yıl dönümü hatırlatmaları',
                ],
            ],
            'entegrasyon' => [
                'no' => 15, 'name' => 'Entegrasyon ve Veri', 'ready' => true,
                'desc' => 'CSV ile toplu içe aktarma, veri dışa aktarma, salt-okunur API ve webhook.',
                'depends' => ['personel'], 'actions' => $std,
                'features' => [
                    'ice_aktar' => 'Toplu personel içe aktarma (CSV)',
                    'disa_aktar' => 'Veri dışa aktarma',
                    'api' => 'API anahtarları ve webhook',
                ],
            ],
        ];
    }

    /** Modül 14: her zaman açık, kapatılamaz. */
    public static function management(): array
    {
        return [
            'ayarlar.manage' => 'Modül ve özellik ayarlarını değiştirme',
            'roller.manage' => 'Rol oluşturma, düzenleme ve kullanıcılara rol atama',
            'denetim.view' => 'Denetim kaydını (işlem geçmişi) görüntüleme',
        ];
    }

    /** Hassas alanlara erişim yetkileri (alan bazlı yetkilendirme). */
    public static function sensitive(): array
    {
        return [
            'alan.iletisim' => 'İletişim bilgilerini görme',
            'alan.kimlik' => 'Kimlik bilgilerini görme',
            'alan.ucret' => 'Ücret bilgilerini görme',
            'alan.hassas_belge' => 'Hassas belgeleri görme',
        ];
    }

    /** Kayıt kapsamı: rolün hangi personel kayıtlarını görebileceği. */
    public const SCOPE_LABELS = [
        'all' => 'Tüm personel',
        'department' => 'Yalnızca kendi departmanı',
        'self' => 'Yalnızca kendi kaydı',
    ];

    /** Bütün geçerli yetki anahtarları ve Türkçe karşılıkları. */
    public static function permissions(): array
    {
        $all = [];

        foreach (self::modules() as $key => $module) {
            foreach ($module['actions'] as $action) {
                $all["{$key}.{$action}"] = $module['name'].': '.self::ACTION_LABELS[$action];
            }
        }

        foreach (self::sensitive() as $key => $label) {
            $all[$key] = $label;
        }

        return $all + self::management();
    }

    public static function permissionKeys(): array
    {
        return array_keys(self::permissions());
    }

    /** Yetki anahtarının ait olduğu modül (modül dışı yetkiler için null). */
    public static function moduleOf(string $permission): ?string
    {
        $head = explode('.', $permission, 2)[0];

        return array_key_exists($head, self::modules()) ? $head : null;
    }

    /** Yeni firmada varsayılan olarak açık gelen modüller. */
    public static function defaultEnabled(): array
    {
        return ['personel', 'organizasyon'];
    }

    /** Hazır roller. Yönetici rolü her zaman tüm yetkilere sahiptir. */
    public static function systemRoles(): array
    {
        $viewAll = array_values(array_filter(self::permissionKeys(), fn ($p) => str_ends_with($p, '.view') && $p !== 'denetim.view'));
        $noManage = array_values(array_filter(self::permissionKeys(), fn ($p) => ! in_array($p, ['ayarlar.manage', 'roller.manage'], true)));

        return [
            self::ADMIN_ROLE => [
                'name' => 'İşletme yöneticisi', 'scope' => 'all', 'permissions' => self::permissionKeys(),
            ],
            // HRM'de "Yönetici" seçilen kullanıcı (ör. İK sorumlusu): her şeyi görür ve onaylar,
            // ancak personel kayıtlarını güncelleyemez; kayıt düzenleme yalnızca firma sahibi/yöneticisindedir.
            'ik_yoneticisi' => [
                'name' => 'İK yöneticisi', 'scope' => 'all',
                'permissions' => array_values(array_diff($noManage, self::IK_YONETICISI_YASAK)),
            ],
            'ik_personeli' => [
                'name' => 'İK personeli', 'scope' => 'all',
                'permissions' => array_merge(
                    array_values(array_filter($viewAll, fn ($p) => ! in_array($p, ['ucret.view'], true))),
                    ['personel.create', 'personel.update', 'organizasyon.create', 'organizasyon.update', 'izin.create', 'izin.update', 'belge.create', 'devam.create', 'devam.update', 'ise_alim.create', 'ise_alim.update', 'performans.create', 'egitim.create', 'egitim.update', 'alan.iletisim'],
                ),
            ],
            'departman_yoneticisi' => [
                'name' => 'Departman yöneticisi', 'scope' => 'department',
                'permissions' => ['personel.view', 'organizasyon.view', 'izin.view', 'izin.approve', 'surecler.view', 'surecler.update', 'devam.view', 'devam.create', 'devam.update', 'devam.approve', 'performans.view', 'performans.create', 'performans.update', 'performans.approve', 'egitim.view', 'egitim.create', 'egitim.update', 'self_servis.view', 'self_servis.update', 'rapor.view', 'bildirim.view', 'alan.iletisim'],
            ],
            'personel' => [
                'name' => 'Personel', 'scope' => 'self',
                'permissions' => ['self_servis.view', 'self_servis.update', 'izin.view', 'izin.create', 'devam.view', 'devam.create', 'performans.view', 'performans.create', 'egitim.view', 'bildirim.view'],
            ],
        ];
    }
}
