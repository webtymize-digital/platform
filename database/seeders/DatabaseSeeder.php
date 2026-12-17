<?php

namespace Database\Seeders;

use App\Core\Organizations\Models\Organization;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Yerel geliştirme için iki firma: izolasyon testlerinde "A" ve "B" olarak da kullanılır
        Organization::updateOrCreate(['subdomain' => 'webtymize'], ['name' => 'Webtymize Digital', 'status' => 'active', 'user_capacity' => 25]);
        Organization::updateOrCreate(['subdomain' => 'deneme'], ['name' => 'Deneme Firması', 'status' => 'active', 'user_capacity' => 5]);
        Organization::updateOrCreate(['subdomain' => 'askida'], ['name' => 'Askıdaki Firma', 'status' => 'suspended', 'user_capacity' => 5]);
    }
}
