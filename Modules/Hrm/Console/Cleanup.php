<?php

namespace Modules\Hrm\Console;

use App\Core\Tenancy\OrganizationRunner;
use Illuminate\Console\Command;
use Modules\Hrm\Models\HrmImport;
use Modules\Hrm\Models\HrmWebhookDelivery;

/**
 * Eski teknik kayıtları temizler (personel verisine dokunmaz):
 *  - 30 günden eski webhook teslim kayıtları
 *  - 90 günden eski, sonuçlanmış içe aktarma oturumları (özet dahil)
 *  - 7 gündür uygulanmayan içe aktarma dosyaları: kişisel veri içerdiğinden içerik silinir, oturum "vazgeçildi" olur
 *
 *   php artisan hrm:temizlik
 */
class Cleanup extends Command
{
    protected $signature = 'hrm:temizlik';

    protected $description = 'Eski webhook teslim kayıtlarını ve yarım kalan içe aktarma dosyalarını temizler';

    public function handle(OrganizationRunner $runner): int
    {
        $deliveries = 0;
        $imports = 0;
        $abandoned = 0;

        $runner->forEachActive(function () use (&$deliveries, &$imports, &$abandoned) {
            $deliveries += HrmWebhookDelivery::where('created_at', '<', now()->subDays(30))->delete();
            $imports += HrmImport::whereIn('status', ['done', 'discarded'])->where('created_at', '<', now()->subDays(90))->delete();
            $abandoned += HrmImport::where('status', 'uploaded')->where('created_at', '<', now()->subDays(7))->update(['status' => 'discarded', 'rows' => null]);
        });

        $this->info("Silinen teslim kaydı: {$deliveries}, silinen içe aktarma kaydı: {$imports}, yarım kalıp temizlenen dosya: {$abandoned}");

        return self::SUCCESS;
    }
}
