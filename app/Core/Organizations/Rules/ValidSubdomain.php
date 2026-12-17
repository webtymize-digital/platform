<?php

namespace App\Core\Organizations\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Alt alan adı kuralı: 3-30 karakter, küçük harf, rakam ve tire; tireyle başlayıp bitemez;
 * yasaklı listedeki isimler (panel, interview, portal...) alınamaz.
 */
class ValidSubdomain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;

        if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{1,28})[a-z0-9]$/', $value) || str_contains($value, '--')) {
            $fail('Alt alan adı 3-30 karakter olmalı; yalnızca küçük harf, rakam ve tire içerebilir, tireyle başlayıp bitemez.');

            return;
        }

        if (in_array($value, config('platform.reserved_subdomains', []), true)) {
            $fail('Bu alt alan adı kullanılamaz.');
        }
    }
}
