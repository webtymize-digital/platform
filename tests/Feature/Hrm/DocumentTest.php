<?php

namespace Tests\Feature\Hrm;

use App\Core\Audit\Models\AuditLog;
use App\Core\Authentication\Http\LoginController;
use App\Core\Files\FileStorage;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Hrm\Models\HrmDocument;
use Modules\Hrm\Models\HrmDocumentAccess;
use Modules\Hrm\Models\HrmDocumentCategory;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Modül 7 - Belge Yönetimi: yükleme, sürüm, hassas belge, indirme kaydı, geçerlilik ve A/B izolasyonu. */
class DocumentTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 10]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 10]);

        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
            app(CurrentOrganization::class)->set($org);
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'belge' => true], 'features' => []]);
        }

        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ik' => [$this->a, 'member', 'manager'],
            'gorevli' => [$this->a, 'member', 'staff'],   // özel rol: belge görür/yükler, hassas yetkisi yok
            'personel' => [$this->a, 'member', 'staff'],  // Personel rolü: kendi kapsamı
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        $this->as('sahip')->get($this->url('/ik/belge'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/belge', 'firmab'))->assertOk();
    }

    private function url(string $path, string $sub = 'firmaa'): string
    {
        return "http://{$sub}.".config('platform.domain').$path;
    }

    private function as(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->m[$key]->organization_id]);
    }

    private function inA(): void
    {
        app(CurrentOrganization::class)->set($this->a);
    }

    private function inB(): void
    {
        app(CurrentOrganization::class)->set($this->b);
    }

    private function emp(string $first = 'Ayşe', string $last = 'Kaya'): HrmEmployee
    {
        static $n = 0;
        $n++;

        return HrmEmployee::create(['employee_number' => 'D'.$n, 'first_name' => $first, 'last_name' => $last]);
    }

    private function cat(string $name): int
    {
        return (int) HrmDocumentCategory::where('name', $name)->value('id');
    }

    private function giveRole(string $user, string $scope, array $permissions): void
    {
        $this->inA();
        $role = HrmRole::create(['name' => 'Özel '.$user, 'scope' => $scope, 'permissions' => $permissions]);
        HrmRoleAssignment::create(['membership_id' => $this->m[$user]->id, 'hrm_role_id' => $role->id]);
    }

    private function pdf(string $name = 'belge.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 20, 'application/pdf');
    }

    private function upload(string $user, int $employeeId, int $categoryId, string $title = 'Sözleşme', array $extra = [], string $sub = 'firmaa')
    {
        return $this->as($user)->post($this->url('/ik/belge', $sub), ['employee_id' => $employeeId, 'category_id' => $categoryId, 'title' => $title, 'files' => [$this->pdf()]] + $extra);
    }

    private function doc(int $employeeId, int $categoryId, string $title = 'Gizli sözleşme', array $extra = []): HrmDocument
    {
        $stored = app(FileStorage::class)->store($this->pdf());

        return HrmDocument::create(['employee_id' => $employeeId, 'category_id' => $categoryId, 'title' => $title, 'file_id' => $stored->id] + $extra);
    }

    // ── Personel düzenleme sayfasından belge (İş Bilgileri altı) ──

    public function test_personel_duzenlemeden_belge_yuklenir_kisinin_sayfasinda_gorunur_ve_silinir(): void
    {
        $this->inA();
        $e = $this->emp('Deniz', 'Aydin');

        $this->as('sahip')->get($this->url('/ik/personel/'.$e->id.'/duzenle'))->assertOk()->assertSee('doc_category', false);

        $this->as('sahip')->put($this->url('/ik/personel/'.$e->id), [
            'first_name' => 'Deniz', 'last_name' => 'Aydin',
            'doc_name' => 'Is sozlesmesi', 'doc_category' => 'Yeni Serbest Kategori', 'doc_file' => $this->pdf(),
        ])->assertRedirect();

        $this->inA();
        $doc = HrmDocument::where('employee_id', $e->id)->first();
        $this->assertNotNull($doc);
        $this->assertSame('Is sozlesmesi', $doc->title);
        $this->assertSame('Yeni Serbest Kategori', HrmDocumentCategory::find($doc->category_id)->name);

        $this->as('sahip')->get($this->url('/ik/personel/'.$e->id))->assertOk()->assertSee('Is sozlesmesi')->assertSee('Yeni Serbest Kategori')
            ->assertSeeInOrder(['<h2>Belgeler</h2>', '<th>İsim</th>', '<th>Kategori</th>', 'İşlemler', 'İndir'], false);

        // Düzenleme sayfasında Belgeler ayrı kutu: İş Bilgileri ile Kullanıcı Hesabı arasında, tablo sütunlarıyla; kategori düz metin alanı
        $this->as('sahip')->get($this->url('/ik/personel/'.$e->id.'/duzenle'))->assertOk()
            ->assertSeeInOrder(['<h2>İş Bilgileri</h2>', '<h2>Belgeler</h2>', '<th>İsim</th>', '<th>Kategori</th>', 'İşlemler', 'İndir', 'Sil', '<h2>Kullanıcı Hesabı</h2>'], false)
            ->assertDontSee('<datalist', false);

        // Aynı kategori adı tekrar kullanılınca yeni kategori açılmaz
        $count = HrmDocumentCategory::count();
        $this->as('sahip')->put($this->url('/ik/personel/'.$e->id), [
            'first_name' => 'Deniz', 'last_name' => 'Aydin', 'doc_name' => 'Ikinci', 'doc_category' => 'yeni serbest kategori', 'doc_file' => $this->pdf(),
        ])->assertRedirect();
        $this->inA();
        $this->assertSame($count, HrmDocumentCategory::count());

        $this->as('sahip')->delete($this->url('/ik/personel/'.$e->id.'/belge/'.$doc->id))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmDocument::find($doc->id));
    }

    public function test_belge_adi_ve_kategori_bos_olamaz_ve_personel_kaydi_degismez(): void
    {
        $this->inA();
        $e = $this->emp('Ece', 'Yildiz');

        $this->as('sahip')->put($this->url('/ik/personel/'.$e->id), ['first_name' => 'Degisti', 'last_name' => 'Yildiz', 'doc_file' => $this->pdf()])
            ->assertSessionHasErrors(['doc_name', 'doc_category']);

        $this->inA();
        $this->assertSame('Ece', $e->fresh()->first_name);
        $this->assertSame(0, HrmDocument::where('employee_id', $e->id)->count());
    }

    public function test_belge_yonetimi_menude_yok(): void
    {
        $this->as('sahip')->get($this->url('/ik/personel'))->assertOk()->assertDontSee('Belge Yönetimi');
    }

    // ── Hazır kategoriler, yükleme, indirme ──


    public function test_hazir_kategoriler_bir_kez_olusur(): void
    {
        $this->inA();
        $this->assertSame(6, HrmDocumentCategory::count());
        $this->assertTrue((bool) HrmDocumentCategory::where('name', 'Kimlik belgesi')->value('is_sensitive'));

        HrmDocumentCategory::where('name', 'Diğer')->delete();
        $this->as('sahip')->get($this->url('/ik/belge'))->assertOk();
        $this->inA();
        $this->assertSame(5, HrmDocumentCategory::count());
    }

    public function test_belge_yukle_indir_ve_erisim_kaydi(): void
    {
        $this->inA();
        $e = $this->emp();
        $cat = $this->cat('Diploma ve sertifika');

        $this->upload('ik', $e->id, $cat, 'Lisans diploması', ['expires_at' => now()->addDays(10)->toDateString()])->assertRedirect();

        $this->inA();
        $doc = HrmDocument::where('title', 'Lisans diploması')->firstOrFail();
        $this->assertTrue($doc->is_current);
        $this->assertSame($e->id, $doc->employee_id);

        $this->as('ik')->get($this->url("/ik/belge/{$doc->id}/indir"))->assertOk();
        $this->as('ik')->get($this->url('/ik/belge'))->assertSee('Lisans diploması')->assertSee('Yakında doluyor');

        $this->inA();
        $this->assertSame(['upload', 'download'], HrmDocumentAccess::orderBy('id')->pluck('action')->all());
        $this->assertTrue(AuditLog::where('action', 'hrm.document_changed')->exists());
    }

    public function test_dosya_core_indirme_adresinden_verilmez(): void
    {
        $rule = FileStorage::ownerRule((new HrmEmployee)->getMorphClass());
        $this->assertNotNull($rule);
        $this->assertFalse($rule($this->u['personel'], new \App\Core\Files\Models\StoredFile));
    }

    public function test_dosya_gerekli_ve_yetkisiz_kullanici_yukleyemez(): void
    {
        $this->inA();
        $e = $this->emp();
        $cat = $this->cat('Diğer');

        $this->as('ik')->post($this->url('/ik/belge'), ['employee_id' => $e->id, 'category_id' => $cat, 'title' => 'x'])->assertSessionHasErrors('files');

        // Personel rolünde belge yetkisi yok
        $this->as('personel')->get($this->url('/ik/belge'))->assertForbidden();
        $this->upload('personel', $e->id, $cat)->assertForbidden();
    }

    // ── Hassas belge ──

    public function test_hassas_belge_yetkisiz_gorunmez_ve_indirilemez(): void
    {
        $this->inA();
        $e = $this->emp('Hassas', 'Kişi');
        $sensitive = $this->doc($e->id, $this->cat('Kimlik belgesi'), 'Nüfus cüzdanı');
        $normal = $this->doc($e->id, $this->cat('Diğer'), 'Genel evrak');

        $this->giveRole('gorevli', 'all', ['belge.view', 'belge.create', 'belge.update', 'personel.view']);

        $this->as('gorevli')->get($this->url('/ik/belge'))->assertOk()->assertSee('Genel evrak')->assertDontSee('Nüfus cüzdanı');
        $this->as('gorevli')->get($this->url("/ik/belge/{$sensitive->id}"))->assertNotFound();
        $this->as('gorevli')->get($this->url("/ik/belge/{$sensitive->id}/indir"))->assertNotFound();
        $this->as('gorevli')->get($this->url("/ik/belge/{$normal->id}/indir"))->assertOk();

        // hassas kategoriye yükleme de yapılamaz
        $this->upload('gorevli', $e->id, $this->cat('Kimlik belgesi'), 'Kaçak')->assertSessionHasErrors('category_id');

        // yetkili görür
        $this->as('sahip')->get($this->url("/ik/belge/{$sensitive->id}"))->assertOk()->assertSee('Nüfus cüzdanı');
    }

    public function test_hassaslik_ayari_yalniz_hassas_yetkisiyle_degisir(): void
    {
        $this->giveRole('gorevli', 'all', ['belge.view', 'belge.create', 'belge.update', 'belge.delete']);
        $this->inA();
        $id = $this->cat('Diğer');
        $sensitiveId = $this->cat('Kimlik belgesi');

        $this->as('gorevli')->post($this->url('/ik/belge/kategoriler'), ['name' => 'Gizli yeni', 'is_sensitive' => 1])->assertSessionHasErrors('is_sensitive');
        $this->as('gorevli')->put($this->url("/ik/belge/kategoriler/{$sensitiveId}"), ['name' => 'Kimlik belgesi'])->assertSessionHasErrors('is_sensitive');
        $this->as('sahip')->post($this->url('/ik/belge/kategoriler'), ['name' => 'Gizli yeni', 'is_sensitive' => 1])->assertRedirect();

        $this->inA();
        $this->assertTrue((bool) HrmDocumentCategory::where('name', 'Gizli yeni')->value('is_sensitive'));
        $this->assertNotNull($id);
    }

    public function test_belgesi_olan_kategori_silinemez(): void
    {
        $this->inA();
        $e = $this->emp();
        $cat = $this->cat('Diğer');
        $this->doc($e->id, $cat, 'Evrak');

        $this->as('sahip')->delete($this->url("/ik/belge/kategoriler/{$cat}"))->assertSessionHasErrors('name');
        $this->inA();
        $this->assertTrue(HrmDocumentCategory::whereKey($cat)->exists());
    }

    // ── Kapsam ──

    public function test_kapsam_disi_personelin_belgesi_404(): void
    {
        $this->inA();
        $mine = $this->emp('Kendi', 'Belgem');
        $other = $this->emp('Başka', 'Kişi');
        HrmEmployee::whereKey($mine->id)->update(['membership_id' => $this->m['personel']->id]);
        $cat = $this->cat('Diğer');
        $d1 = $this->doc($mine->id, $cat, 'Benim evrakım');
        $d2 = $this->doc($other->id, $cat, 'Başkasının evrakı');

        $this->giveRole('personel', 'self', ['belge.view']);

        $this->as('personel')->get($this->url("/ik/belge/{$d1->id}"))->assertOk();
        $this->as('personel')->get($this->url("/ik/belge/{$d2->id}"))->assertNotFound();
        $this->as('personel')->get($this->url("/ik/belge/{$d2->id}/indir"))->assertNotFound();
    }

    // ── Sürüm, geçerlilik, silme ──

    public function test_yeni_surum_eskisini_gecmise_atar_ve_silince_geri_doner(): void
    {
        $this->inA();
        $e = $this->emp();
        $old = $this->doc($e->id, $this->cat('Diğer'), 'Ehliyet', ['expires_at' => now()->addDays(5)->toDateString()]);

        $this->as('ik')->post($this->url("/ik/belge/{$old->id}/surum"), ['file' => $this->pdf('yeni.pdf'), 'expires_at' => now()->addYear()->toDateString()])->assertRedirect();

        $this->inA();
        $new = HrmDocument::where('replaces_id', $old->id)->firstOrFail();
        $this->assertFalse($old->fresh()->is_current);
        $this->assertTrue($new->is_current);

        // Güncel listede yalnız yeni sürüm
        $this->as('ik')->get($this->url('/ik/belge'))->assertSee('Ehliyet')->assertDontSee('belge/'.$old->id.'"', false);

        $this->as('sahip')->delete($this->url("/ik/belge/{$new->id}"))->assertRedirect();
        $this->inA();
        $this->assertTrue($old->fresh()->is_current);
        $this->assertContains('delete', HrmDocumentAccess::pluck('action')->all());
    }

    public function test_suresi_dolan_belge_filtrelenir(): void
    {
        $this->inA();
        $e = $this->emp();
        $cat = $this->cat('Diğer');
        $this->doc($e->id, $cat, 'Süresi bitmiş', ['expires_at' => now()->subDays(3)->toDateString()]);
        $this->doc($e->id, $cat, 'Uzun vadeli', ['expires_at' => now()->addYear()->toDateString()]);

        $this->as('ik')->get($this->url('/ik/belge?durum=expired'))->assertSee('Süresi bitmiş')->assertDontSee('Uzun vadeli');
    }

    public function test_gecerlilik_ozelligi_kapaliyken_tarih_alani_yok(): void
    {
        $this->setFeature($this->a, 'belge.gecerlilik', false);
        $this->as('ik')->get($this->url('/ik/belge/yeni'))->assertOk()->assertDontSee('Geçerlilik bitişi');
    }

    public function test_erisim_gecmisi_ozelligi_kapaliyken_kayit_tutulmaz(): void
    {
        $this->setFeature($this->a, 'belge.erisim_gecmisi', false);
        $this->inA();
        $e = $this->emp();
        $this->upload('ik', $e->id, $this->cat('Diğer'), 'Sessiz')->assertRedirect();
        $this->inA();
        $this->assertSame(0, HrmDocumentAccess::count());
        $this->as('ik')->get($this->url('/ik/belge/erisim-gecmisi'))->assertNotFound();
    }

    public function test_belge_modulu_kapaliyken_404(): void
    {
        $this->inA();
        HrmSetting::first()->update(['modules' => ['personel' => true, 'belge' => false]]);
        $this->as('sahip')->get($this->url('/ik/belge'))->assertNotFound();
    }

    // ── A/B izolasyonu ──

    public function test_firma_b_belgesi_ve_personeli_firma_a_dan_erisilemez(): void
    {
        $this->inB();
        $be = $this->emp('Gizli', 'BPersonel');
        $bdoc = $this->doc($be->id, $this->cat('Diğer'), 'B firması evrakı');

        $this->inA();
        $ae = $this->emp('Ayşe', 'A');

        $this->as('sahip')->get($this->url("/ik/belge/{$bdoc->id}"))->assertNotFound();
        $this->as('sahip')->get($this->url("/ik/belge/{$bdoc->id}/indir"))->assertNotFound();
        $this->as('sahip')->delete($this->url("/ik/belge/{$bdoc->id}"))->assertNotFound();
        $this->as('sahip')->get($this->url('/ik/belge'))->assertSee('Kayıt bulunamadı.');

        // B personeline A'dan belge yüklenemez
        $this->upload('sahip', $be->id, $this->cat('Diğer'), 'Sızıntı')->assertSessionHasErrors('employee_id');

        // A kullanıcısı B'nin kategorisini kullanamaz
        $this->inB();
        $bcat = HrmDocumentCategory::create(['name' => 'Sadece B', 'is_sensitive' => false, 'is_active' => true]);
        $this->upload('sahip', $ae->id, $bcat->id, 'Yanlış kategori')->assertSessionHasErrors('category_id');

        $this->inB();
        $this->assertSame(1, HrmDocument::count());
        $this->inA();
        $this->assertSame(0, HrmDocument::count());
    }

    private function setFeature(Organization $org, string $key, bool $on): void
    {
        app(CurrentOrganization::class)->set($org);
        $row = HrmSetting::first();
        $row->update(['features' => array_merge($row->features ?? [], [$key => $on])]);
    }
}
