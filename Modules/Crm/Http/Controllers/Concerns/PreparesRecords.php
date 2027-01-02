<?php

namespace Modules\Crm\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Modules\Crm\Models\CrmOption;
use Modules\Crm\Support\CrmAccess;

/** Şirket ve kişi formlarının ortak yardımcıları. */
trait PreparesRecords
{
    /** Seçilen liste değerinin (kategori/sektör) bu firmaya ait ve doğru türde olduğunu doğrular. */
    protected function optionId(Request $request, string $field, string $type): ?int
    {
        $id = $request->input($field);
        if ($id === null || $id === '') {
            return null;
        }
        abort_unless(CrmOption::where('type', $type)->whereKey((int) $id)->exists(), 422, 'Geçersiz seçim.');

        return (int) $id;
    }

    /** Sorumlu: yöneticiler seçer (boşsa kendisi); diğer kullanıcılar yalnızca kendileri olabilir. */
    protected function ownerId(Request $request, CrmAccess $access, ?int $current = null): ?int
    {
        if (! $access->isAdmin()) {
            return $current ?? $access->membershipId();
        }
        $id = $request->input('owner_membership_id');
        if ($id === null || $id === '') {
            return $current ?? $access->membershipId();
        }
        abort_unless($access->assignableMemberships()->contains('id', (int) $id), 422, 'Geçersiz sorumlu.');

        return (int) $id;
    }

    /** "a, b, c" → ['a','b','c'] (en çok 12 etiket). */
    protected function labels(Request $request): ?array
    {
        $list = collect(explode(',', (string) $request->input('labels')))
            ->map(fn ($l) => mb_substr(trim($l), 0, 40))->filter()->unique()->take(12)->values()->all();

        return $list ?: null;
    }

    protected function like(string $q): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
    }

    /** Boş olabilir; doluysa kullanıcının görebildiği bir şirket olmalıdır. */
    protected function visibleCompanyId(Request $request, string $field = 'company_id'): ?int
    {
        $id = $request->input($field);
        if ($id === null || $id === '') {
            return null;
        }
        $company = \Modules\Crm\Models\Company::find((int) $id);
        abort_unless($company !== null && $this->access->canSee($company), 422, 'Geçersiz şirket.');

        return (int) $id;
    }

    /** Boş olabilir; doluysa kullanıcının görebildiği bir kişi olmalıdır. */
    protected function visibleContactId(Request $request, string $field = 'contact_id'): ?int
    {
        $id = $request->input($field);
        if ($id === null || $id === '') {
            return null;
        }
        $contact = \Modules\Crm\Models\Contact::find((int) $id);
        abort_unless($contact !== null && $this->access->canSee($contact), 422, 'Geçersiz kişi.');

        return (int) $id;
    }
}
