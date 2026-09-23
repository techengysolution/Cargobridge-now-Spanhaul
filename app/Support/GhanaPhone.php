<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Ghana mobile numbers arrive in several shapes.
 *
 * An importer may type 0240000000 (local), 233240000000 (international),
 * "+233 24 000 0000" with spaces, or 00233... after copying it from a chat.
 * The portal previously compared the typed digits against the stored value
 * literally, so a number saved as +233… was not found when typed as 024… —
 * and the sign-in code was never generated or sent, with nothing shown to the
 * importer to explain why. This class gives the platform one canonical form
 * (233240000000) and every shape worth comparing against a stored column.
 */
class GhanaPhone
{
    /** Digits only, no plus sign, no spaces. */
    public static function digits(?string $value): string
    {
        return preg_replace('/\D+/', '', (string) $value) ?: '';
    }

    /**
     * Canonical 233XXXXXXXXX, or null when the value cannot be a Ghana mobile.
     *
     * A null return is meaningful: it means the number would never receive an
     * SMS, so callers should ask the person to re-enter it rather than store it.
     */
    public static function canonical(?string $value): ?string
    {
        $digits = self::digits($value);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2); // 00233… dialled through a switchboard
        }

        if (preg_match('/^233\d{9}$/', $digits) === 1) {
            return $digits;
        }

        if (preg_match('/^0\d{9}$/', $digits) === 1) {
            return '233'.substr($digits, 1);
        }

        if (preg_match('/^\d{9}$/', $digits) === 1) {
            return '233'.$digits; // typed without either prefix
        }

        return null;
    }

    public static function isValid(?string $value): bool
    {
        return self::canonical($value) !== null;
    }

    /**
     * Every shape a stored column might hold for this number.
     *
     * The raw digits are always included so a legacy or malformed value that
     * happens to match exactly still resolves; the canonical, local-prefixed
     * and bare forms make 024…, +233… and 233… interchangeable.
     *
     * @return list<string>
     */
    public static function variants(?string $value): array
    {
        $digits = self::digits($value);
        $canonical = self::canonical($value);

        $variants = [$digits];

        if ($canonical !== null) {
            $variants[] = $canonical;
            $variants[] = '0'.substr($canonical, 3);
            $variants[] = substr($canonical, 3);
        }

        return array_values(array_unique(array_filter($variants, fn (string $v): bool => $v !== '')));
    }

    /** Local form for humans: 024 000 0000. */
    public static function display(?string $value): string
    {
        $canonical = self::canonical($value);
        if ($canonical === null) {
            return (string) $value;
        }

        $local = '0'.substr($canonical, 3);

        return substr($local, 0, 3).' '.substr($local, 3, 3).' '.substr($local, 6);
    }
}
