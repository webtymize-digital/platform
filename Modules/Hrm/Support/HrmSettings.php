<?php

namespace Modules\Hrm\Support;

use Modules\Hrm\Models\HrmSetting;

/**
 * Aktif firmanın İK ayarları (modül ve özellik anahtarları). İstek başına bir kez okunur.
 * Kapalı modülün kayıtları silinmez; yalnızca menüden ve yeni işlemlerden gizlenir.
 */
class HrmSettings
{
    private ?HrmSetting $row = null;

    public function row(): HrmSetting
    {
        return $this->row ??= HrmSetting::first() ?? HrmSetting::create([
            'modules' => array_fill_keys(Catalog::defaultEnabled(), true),
            'features' => [],
        ]);
    }

    public function forget(): void
    {
        $this->row = null;
    }

    public function moduleEnabled(string $module): bool
    {
        if (! array_key_exists($module, Catalog::modules())) {
            return false;
        }

        return (bool) ($this->row()->modules[$module] ?? false);
    }

    /** @return array<int,string> açık modüllerin anahtarları, katalog sırasıyla */
    public function enabledModules(): array
    {
        return array_values(array_filter(array_keys(Catalog::modules()), fn ($m) => $this->moduleEnabled($m)));
    }

    public function featureEnabled(string $module, string $feature): bool
    {
        return $this->moduleEnabled($module)
            && ($this->row()->features["{$module}.{$feature}"] ?? true) !== false;
    }

    public function personnelNumberMode(): string
    {
        return $this->row()->personnel_number_mode === 'manual' ? 'manual' : 'auto';
    }

    /**
     * Açık olması istenen modüller tutarlı mı? Her açık modülün bağımlılıkları da açık olmalı.
     * Dönen değer: Türkçe hata cümleleri (boşsa tutarlı).
     *
     * @param  array<int,string>  $wanted
     * @return array<int,string>
     */
    public static function dependencyProblems(array $wanted): array
    {
        $modules = Catalog::modules();
        $problems = [];

        foreach ($wanted as $key) {
            foreach ($modules[$key]['depends'] as $dep) {
                if (! in_array($dep, $wanted, true)) {
                    $problems[] = "“{$modules[$key]['name']}” modülü açık kalacaksa “{$modules[$dep]['name']}” modülü de açık olmalı.";
                }
            }
        }

        return $problems;
    }
}
