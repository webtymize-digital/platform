<?php

namespace Modules\Hrm\Support;

use Modules\Hrm\Models\HrmRole;

/** Hazır rollerin firmada var olmasını sağlar (ilk kullanımda oluşturulur). */
class HrmRoles
{
    public static function ensureDefaults(): void
    {
        $existing = HrmRole::whereNotNull('system_key')->pluck('system_key')->all();

        foreach (Catalog::systemRoles() as $key => $def) {
            if (in_array($key, $existing, true)) {
                continue;
            }

            HrmRole::create([
                'system_key' => $key,
                'name' => $def['name'],
                'scope' => $def['scope'],
                'permissions' => array_values($def['permissions']),
            ]);
        }
    }
}
