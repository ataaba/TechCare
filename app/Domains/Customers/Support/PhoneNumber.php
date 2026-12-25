<?php

namespace App\Domains\Customers\Support;

class PhoneNumber
{
    /** Saisie libre acceptée : de 7 à 15 chiffres, avec séparateurs usuels. */
    public const INPUT_PATTERN = '/^(?=(?:\D*\d){7,15}\D*$)\+?[\d\s().-]+$/';

    /** Forme normalisée, telle qu'enregistrée. */
    public const PATTERN = '/^\+\d{7,15}$/';

    /** Forme unique pour comparer : « 77 123 45 67 » et « +221771234567 » désignent le même numéro. */
    public static function normalize(string $input): string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        // Numéro sénégalais saisi sans indicatif.
        if (preg_match('/^[37]\d{8}$/', $digits)) {
            $digits = '221'.$digits;
        }

        return '+'.$digits;
    }
}
