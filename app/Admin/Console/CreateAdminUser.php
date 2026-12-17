<?php

namespace App\Admin\Console;

use App\Admin\Models\AdminUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Panel hesabı oluşturur. Şifre ekranda görünmez ve hiçbir yere yazılmaz. */
class CreateAdminUser extends Command
{
    protected $signature = 'panel:yonetici-olustur';

    protected $description = 'Yönetim paneli (panel.webtymize.com) için yeni bir yönetici hesabı oluşturur';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Ad soyad'));
        $email = Str::lower(trim((string) $this->ask('E-posta')));
        $password = (string) $this->secret('Şifre (en az 12 karakter)');
        $confirm = (string) $this->secret('Şifre (tekrar)');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirm],
            [
                'name' => ['required', 'max:120'],
                'email' => ['required', 'email', 'max:254', 'unique:admin_users,email'],
                'password' => ['required', 'min:12', 'confirmed'],
            ],
            [],
            ['name' => 'ad soyad', 'email' => 'e-posta', 'password' => 'şifre'],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        AdminUser::create(['name' => $name, 'email' => $email, 'password' => $password]);
        $this->info("Yönetici oluşturuldu: {$email}");

        return self::SUCCESS;
    }
}
