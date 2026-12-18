<?php

namespace App\Core\Billing\Http;

use App\Core\Audit\AuditLogger;
use App\Core\Billing\Models\BillingProfile;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ödeme ve fatura bilgileri: /odeme (yalnızca Sahip).
 * Fatura bilgisi ödeme öncesi bireysel ya da kurumsal olarak girilir.
 * Ödeme ve fatura kesme altyapısı (Paddle) hazır olduğunda bu sayfaya bağlanacak.
 */
class BillingController
{
    public function __construct(private CurrentOrganization $current, private AuditLogger $audit) {}

    public function edit(Request $request): View
    {
        Gate::forUser($request->user('web'))->authorize('billing.manage');

        return view('core.billing.edit', [
            'organization' => $this->current->getOrFail(),
            'profile' => BillingProfile::first() ?? new BillingProfile(['type' => BillingProfile::TYPE_CORPORATE, 'country' => 'Türkiye']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::forUser($request->user('web'))->authorize('billing.manage');

        $corporate = $request->input('type') === BillingProfile::TYPE_CORPORATE;
        $request->merge([
            'tax_number' => preg_replace('/\D/', '', (string) $request->input('tax_number')),
            'postal_code' => trim((string) $request->input('postal_code')),
        ]);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(BillingProfile::TYPE_LABELS))],
            // Bireysel
            'first_name' => [Rule::requiredIf(! $corporate), 'nullable', 'string', 'max:80'],
            'last_name' => [Rule::requiredIf(! $corporate), 'nullable', 'string', 'max:80'],
            'country' => [Rule::requiredIf(! $corporate), 'nullable', 'string', 'max:60'],
            // Kurumsal
            'company_title' => [Rule::requiredIf($corporate), 'nullable', 'string', 'max:200'],
            'tax_number' => [Rule::requiredIf($corporate), 'nullable', 'digits:10'],
            'tax_office' => [Rule::requiredIf($corporate), 'nullable', 'string', 'max:100'],
            // Ortak
            'city' => ['required', 'string', 'max:60'],
            'district' => ['required', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:500'],
            'postal_code' => ['required', 'regex:/^[0-9A-Za-z \-]{4,10}$/'],
            'email' => ['required', 'email', 'max:254'],
        ], [
            'tax_number.digits' => 'Vergi kimlik numarası (VKN) 10 haneli olmalıdır.',
            'postal_code.regex' => 'Posta kodu geçersiz.',
        ], [
            'type' => 'fatura türü', 'first_name' => 'ad', 'last_name' => 'soyad', 'country' => 'ülke',
            'company_title' => 'ticari unvan', 'tax_number' => 'vergi kimlik numarası', 'tax_office' => 'vergi dairesi',
            'city' => 'il', 'district' => 'ilçe', 'address' => 'açık adres', 'postal_code' => 'posta kodu', 'email' => 'e-posta adresi',
        ]);

        // Seçilmeyen türün alanları temizlenir
        $clear = $corporate
            ? ['first_name' => null, 'last_name' => null, 'country' => null]
            : ['company_title' => null, 'tax_number' => null, 'tax_office' => null];

        $profile = BillingProfile::first() ?? new BillingProfile;
        $profile->fill(array_merge($data, $clear))->save();

        $this->audit->tenant('billing.updated', 'Fatura bilgilerini güncelledi ('.BillingProfile::TYPE_LABELS[$profile->type].')', $profile);

        return back()->with('status', 'Fatura bilgileriniz kaydedildi.');
    }
}
