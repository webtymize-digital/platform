<?php

namespace Modules\Hrm\Support;

use Modules\Hrm\Models\HrmProcess;
use Modules\Hrm\Models\HrmProcessTemplate;

/** İşe başlama / ayrılma modülü ilk açıldığında hazır görev şablonlarını bir kez oluşturur. */
final class ProcessDefaults
{
    public const ONBOARDING = [
        ['İş sözleşmesini hazırla', 'İnsan Kaynakları', 0],
        ['Personel bilgilerini tamamla', 'İnsan Kaynakları', 3],
        ['Bilgisayarını hazırla', 'Bilgi İşlem', 0],
        ['E-posta hesabını oluştur', 'Bilgi İşlem', 0],
        ['Departman tanışmasını gerçekleştir', 'Departman Yöneticisi', 2],
    ];

    public const OFFBOARDING = [
        ['Ayrılış belgelerini hazırla', 'İnsan Kaynakları', 0],
        ['Zimmetleri teslim al', 'İnsan Kaynakları', 0],
        ['Erişimleri kapat (e-posta, sistemler)', 'Bilgi İşlem', 0],
        ['İş devrini tamamla', 'Departman Yöneticisi', -3],
        ['Çıkış görüşmesini yap', 'İnsan Kaynakları', -1],
    ];

    public static function ensure(HrmSettings $settings): void
    {
        if (! $settings->moduleEnabled('surecler')) {
            return;
        }

        $row = $settings->row();
        if ($row->process_defaults_seeded) {
            return;
        }

        foreach ([[HrmProcess::ONBOARDING, 'Yeni personel işe başlama', self::ONBOARDING], [HrmProcess::OFFBOARDING, 'Personel işten ayrılma', self::OFFBOARDING]] as [$kind, $name, $items]) {
            $template = HrmProcessTemplate::firstOrCreate(['kind' => $kind, 'name' => $name], ['is_active' => true]);
            foreach ($items as $i => [$title, $responsible, $days]) {
                $template->items()->create(['title' => $title, 'responsible' => $responsible, 'due_days' => $days, 'sort' => $i]);
            }
        }

        $row->forceFill(['process_defaults_seeded' => true])->save();
    }
}
