<?php

namespace Modules\Crm\Support;

use Illuminate\Database\Eloquent\Model;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;

/** Görev, aktivite ve e-postanın bağlanabildiği kayıt türleri (şirket, kişi, potansiyel, fırsat). */
class Related
{
    public const TYPES = [
        'company' => ['label' => 'Şirket', 'model' => Company::class, 'route' => 'crm.companies.show'],
        'contact' => ['label' => 'Kişi', 'model' => Contact::class, 'route' => 'crm.contacts.show'],
        'lead' => ['label' => 'Potansiyel', 'model' => Lead::class, 'route' => 'crm.leads.show'],
        'opportunity' => ['label' => 'Fırsat', 'model' => Opportunity::class, 'route' => 'crm.opportunities.show'],
    ];

    /** Aktivite sorgusunu kullanıcının görebildiği kayıtlarla sınırlar (yönetici hepsini görür). */
    public static function visibleActivities(\Illuminate\Database\Eloquent\Builder $query, CrmAccess $access): \Illuminate\Database\Eloquent\Builder
    {
        if ($access->isAdmin()) {
            return $query;
        }

        return $query->where(function (\Illuminate\Database\Eloquent\Builder $w) use ($access) {
            foreach (self::TYPES as $type => $def) {
                $w->orWhere(fn (\Illuminate\Database\Eloquent\Builder $y) => $y->where('related_type', $type)
                    ->whereIn('related_id', $access->scope($def['model']::query())->select('id')));
            }
        });
    }

    public static function valid(?string $type): bool
    {
        return $type !== null && isset(self::TYPES[$type]);
    }

    /** Kaydı bulur; yoksa ya da kullanıcı göremiyorsa null döner. */
    public static function find(?string $type, $id, CrmAccess $access): ?Model
    {
        if (! self::valid($type) || $id === null || $id === '') {
            return null;
        }
        $record = (self::TYPES[$type]['model'])::find((int) $id);

        return $record !== null && $access->canSee($record) ? $record : null;
    }

    public static function name(string $type, Model $record): string
    {
        return match ($type) {
            'company' => $record->name,
            'contact', 'lead' => $record->fullName(),
            'opportunity' => $record->name,
        };
    }

    public static function url(string $type, int $id): string
    {
        return route(self::TYPES[$type]['route'], $id);
    }

    public static function label(string $type): string
    {
        return self::TYPES[$type]['label'] ?? $type;
    }

    /** Birden çok kaydın adlarını tek seferde getirir: [type][id] => ['name' =>, 'url' =>] (görünmeyenler atlanır). */
    public static function labelsFor(iterable $items, CrmAccess $access): array
    {
        $ids = [];
        foreach ($items as $i) {
            if (self::valid($i->related_type) && $i->related_id) {
                $ids[$i->related_type][(int) $i->related_id] = true;
            }
        }
        $out = [];
        foreach ($ids as $type => $list) {
            $rows = (self::TYPES[$type]['model'])::whereIn('id', array_keys($list))->get();
            foreach ($rows as $r) {
                if ($access->canSee($r)) {
                    $out[$type][$r->id] = ['name' => self::name($type, $r), 'url' => self::url($type, $r->id)];
                }
            }
        }

        return $out;
    }
}
