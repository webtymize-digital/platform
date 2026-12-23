<?php

namespace Modules\Hrm\Support;

use Modules\Hrm\Models\HrmBenefitType;
use Modules\Hrm\Models\HrmDocumentCategory;

/** Belge ve Ücret modülleri ilk açıldığında hazır kategori ve yan hak türlerini bir kez oluşturur. */
final class BelgeUcretDefaults
{
    public static function ensure(HrmSettings $settings): void
    {
        $row = $settings->row();

        if ($settings->moduleEnabled('belge') && ! $row->document_defaults_seeded) {
            foreach ([
                ['Kimlik belgesi', true], ['İş sözleşmesi', true], ['Sağlık raporu', true],
                ['Diploma ve sertifika', false], ['Özlük belgesi', false], ['Diğer', false],
            ] as [$name, $sensitive]) {
                HrmDocumentCategory::firstOrCreate(['name' => $name], ['is_sensitive' => $sensitive, 'is_active' => true]);
            }
            $row->forceFill(['document_defaults_seeded' => true])->save();
        }

        if ($settings->moduleEnabled('ucret') && ! $row->salary_defaults_seeded) {
            foreach (['Yemek yardımı', 'Yol yardımı', 'Özel sağlık sigortası', 'Prim', 'Performans bonusu', 'Diğer'] as $name) {
                HrmBenefitType::firstOrCreate(['name' => $name], ['is_active' => true]);
            }
            $row->forceFill(['salary_defaults_seeded' => true])->save();
        }
    }
}
