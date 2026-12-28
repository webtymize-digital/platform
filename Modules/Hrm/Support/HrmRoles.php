<?php

namespace Modules\Hrm\Support;

use Modules\Hrm\Models\HrmRole;

/** Hazır rollerin firmada var olmasını sağlar (ilk kullanımda oluşturulur). */
class HrmRoles
{
    public static function ensureDefaults(): void
    {
        $roles = HrmRole::whereNotNull('system_key')->get();
        $existing = $roles->pluck('system_key')->all();

        // Daha önce oluşmuş "İK yöneticisi" rolünden, personel kaydı güncelleme yetkisini kaldırır.
        $ik = $roles->firstWhere('system_key', 'ik_yoneticisi');
        if ($ik && array_intersect(Catalog::IK_YONETICISI_YASAK, $ik->permissions ?? [])) {
            $ik->permissions = array_values(array_diff($ik->permissions, Catalog::IK_YONETICISI_YASAK));
            $ik->save();
        }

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
