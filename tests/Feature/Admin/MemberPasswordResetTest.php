<?php

namespace Tests\Feature\Admin;

use App\Admin\Models\AdminUser;
use App\Core\Authentication\Mail\PasswordResetMail;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MemberPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private Membership $member;
    private Membership $closed;
    private Membership $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(AdminUser::create(['name' => 'Y', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']), 'admin');

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);

        $u1 = User::create(['name' => 'Uye Bir', 'email' => 'uye1@test.com', 'password' => 'x']);
        $u2 = User::create(['name' => 'Uye Iki', 'email' => 'uye2@test.com', 'password' => 'x']);
        $u3 = User::create(['name' => 'Baska', 'email' => 'baska@test.com', 'password' => 'x']);
        $this->member = Membership::create(['organization_id' => $this->a->id, 'user_id' => $u1->id, 'role' => 'member']);
        $this->closed = Membership::create(['organization_id' => $this->a->id, 'user_id' => $u2->id, 'role' => 'member', 'status' => Membership::STATUS_DISABLED]);
        $this->other = Membership::create(['organization_id' => $this->b->id, 'user_id' => $u3->id, 'role' => 'member']);
    }

    private function url(Organization $org, Membership $m): string
    {
        return 'http://panel.'.config('platform.domain').'/firmalar/'.$org->id.'/uyeler/'.$m->id.'/sifre-sifirla';
    }

    public function test_uyeye_firma_adresiyle_sifirlama_baglantisi_gider(): void
    {
        Mail::fake();

        $this->post($this->url($this->a, $this->member))->assertSessionHasNoErrors()->assertSessionHas('status');

        Mail::assertSent(PasswordResetMail::class, fn ($mail) => $mail->hasTo('uye1@test.com') && str_contains($mail->url, 'firmaa.'.config('platform.domain').'/sifre-sifirla/'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.password_reset_sent', 'organization_id' => null]);
    }

    public function test_kapali_uyeye_ve_baska_firmanin_uyesine_gonderilmez(): void
    {
        Mail::fake();

        $this->post($this->url($this->a, $this->closed))->assertSessionHasErrors('reset');
        $this->post($this->url($this->a, $this->other))->assertNotFound();

        Mail::assertNothingSent();
    }

    public function test_art_arda_istek_dakikada_bir_ile_sinirlidir(): void
    {
        Mail::fake();

        $this->post($this->url($this->a, $this->member))->assertSessionHas('status');
        $this->post($this->url($this->a, $this->member))->assertSessionHasErrors('reset');

        Mail::assertSent(PasswordResetMail::class, 1);
    }

    public function test_firma_sayfasinda_buton_gorunur(): void
    {
        $this->get('http://panel.'.config('platform.domain').'/firmalar/'.$this->a->id)->assertOk()->assertSee('Şifre sıfırlama gönder');
    }
}
