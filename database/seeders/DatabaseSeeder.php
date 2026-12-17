<?php

namespace Database\Seeders;

use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Yalnızca yerel geliştirme verisi. Şifreler: "password" */
    public function run(): void
    {
        $webtymize = Organization::updateOrCreate(['subdomain' => 'webtymize'], ['name' => 'Webtymize Digital', 'status' => 'active', 'user_capacity' => 25]);
        $deneme = Organization::updateOrCreate(['subdomain' => 'deneme'], ['name' => 'Deneme Firması', 'status' => 'active', 'user_capacity' => 5]);
        Organization::updateOrCreate(['subdomain' => 'askida'], ['name' => 'Askıdaki Firma', 'status' => 'suspended', 'user_capacity' => 5]);

        $fatma = User::updateOrCreate(['email' => 'fatma@webtymize.test'], ['name' => 'Fatma Yıldız', 'password' => 'password']);
        $ali = User::updateOrCreate(['email' => 'ali@deneme.test'], ['name' => 'Ali Deneme', 'password' => 'password']);

        // Fatma: Webtymize'de sahip, Deneme'de üye (bir kullanıcı birden fazla firmada olabilir)
        Membership::updateOrCreate(['organization_id' => $webtymize->id, 'user_id' => $fatma->id], ['role' => 'owner']);
        Membership::updateOrCreate(['organization_id' => $deneme->id, 'user_id' => $fatma->id], ['role' => 'member']);
        // Ali: yalnızca Deneme'de sahip
        Membership::updateOrCreate(['organization_id' => $deneme->id, 'user_id' => $ali->id], ['role' => 'owner']);
    }
}
