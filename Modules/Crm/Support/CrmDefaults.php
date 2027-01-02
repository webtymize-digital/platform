<?php

namespace Modules\Crm\Support;

use Modules\Crm\Models\CrmOption;
use Modules\Crm\Models\Pipeline;
use Modules\Crm\Models\Stage;

/** Yeni firmada boş gelen liste ve satış hattı için varsayılanlar; ilk kullanımda bir kez oluşturulur. */
class CrmDefaults
{
    public static function ensure(): void
    {
        $orgId = app(\App\Core\Tenancy\CurrentOrganization::class)->id();
        if ($orgId === null) {
            return;
        }

        if (! CrmOption::where('type', CrmOption::TYPE_LEAD_STATUS)->exists()) {
            foreach ([['Yeni', null], ['Atanmış', null], ['İşlemde', null], ['Çevrildi', CrmOption::FLAG_CONVERTED], ['Ölü', CrmOption::FLAG_DEAD]] as $i => [$name, $flag]) {
                CrmOption::firstOrCreate(['type' => CrmOption::TYPE_LEAD_STATUS, 'name' => $name], ['flag' => $flag, 'position' => $i + 1]);
            }
        }
        if (! CrmOption::where('type', CrmOption::TYPE_LEAD_SOURCE)->exists()) {
            foreach (['Web sitesi', 'Telefon', 'Referans', 'Etkinlik', 'Diğer'] as $i => $name) {
                CrmOption::firstOrCreate(['type' => CrmOption::TYPE_LEAD_SOURCE, 'name' => $name], ['position' => $i + 1]);
            }
        }
        if (! Pipeline::exists()) {
            $pipeline = Pipeline::create(['name' => 'Satış', 'is_default' => true, 'position' => 1]);
            foreach ([['Görüşme', Stage::KIND_OPEN], ['Teklif', Stage::KIND_OPEN], ['Kazanç', Stage::KIND_WON], ['Kayıp', Stage::KIND_LOST]] as $i => [$name, $kind]) {
                Stage::create(['pipeline_id' => $pipeline->id, 'name' => $name, 'kind' => $kind, 'position' => $i + 1]);
            }
        }
    }
}
