<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class ValidImei implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{15}$/D', $value) !== 1) {
            return;
        }

        $sum = 0;
        foreach (str_split($value) as $index => $digit) {
            $number = (int) $digit;
            if ($index % 2 === 1) {
                $number *= 2;
                if ($number > 9) {
                    $number -= 9;
                }
            }

            $sum += $number;
        }

        if ($sum % 10 !== 0) {
            $fail('Le champ :attribute doit contenir un checksum IMEI valide.');
        }
    }
}
