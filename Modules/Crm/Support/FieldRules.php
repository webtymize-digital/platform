<?php

namespace Modules\Crm\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Crm\Models\FieldRule;

/**
 * Potansiyel ve fırsat alanlarının zorunlu/gizli durumu (Ayarlar > Alanlar).
 * Ad gibi temel alanlar her zaman zorunludur ve burada yönetilmez.
 */
class FieldRules
{
    public const FIELDS = [
        'lead' => [
            'last_name' => 'Soyad', 'company_name' => 'Şirket adı', 'email' => 'E-posta', 'phone' => 'Telefon', 'source_id' => 'Kaynak',
            'interest' => 'İlgilenilen ürün/hizmet', 'last_contact_on' => 'Son iletişim tarihi', 'next_follow_up_on' => 'Sonraki takip tarihi', 'notes' => 'Notlar',
        ],
        'opportunity' => [
            'company_id' => 'Şirket', 'contact_id' => 'Kişi', 'amount' => 'Tutar', 'expected_close_date' => 'Tahmini kapanış tarihi',
            'source_id' => 'Kaynak', 'probability' => 'Olasılık oranı', 'notes' => 'Notlar',
        ],
    ];

    public const ENTITIES = ['lead' => 'Potansiyeller', 'opportunity' => 'Fırsatlar'];

    private ?array $cache = null;

    private function rules(): array
    {
        if ($this->cache === null) {
            $this->cache = [];
            foreach (FieldRule::get() as $r) {
                $this->cache[$r->entity][$r->field] = $r;
            }
        }

        return $this->cache;
    }

    public function forget(): void
    {
        $this->cache = null;
    }

    public function hidden(string $entity, string $field): bool
    {
        return (bool) ($this->rules()[$entity][$field]->hidden ?? false);
    }

    public function show(string $entity, string $field): bool
    {
        return ! $this->hidden($entity, $field);
    }

    public function required(string $entity, string $field): bool
    {
        $r = $this->rules()[$entity][$field] ?? null;

        return $r !== null && $r->required && ! $r->hidden;
    }

    /** Zorunlu işaretli alanlar boşsa doğrulama hatası verir. */
    public function enforce(string $entity, Request $request): void
    {
        $errors = [];
        foreach (self::FIELDS[$entity] as $field => $label) {
            if ($this->required($entity, $field) && trim((string) $request->input($field)) === '') {
                $errors[$field] = "{$label} alanı zorunludur.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
