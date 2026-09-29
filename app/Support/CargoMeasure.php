<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Which measure leads, and what it is called.
 *
 * The owner, 29 September 2026, looking at a SEA shipment's card that showed
 * only "10.00 kg": *"prioritize cbm if the package is sea, and prioritize weight
 * of the package is air, also in the documents."*
 *
 * He is describing how the trade actually charges. Sea freight is bought by
 * volume — a container is filled, and the bill is CBM × rate — so the volume is
 * the figure a person needs in front of them; the weight is context. Air freight
 * is bought by weight — chargeable weight × rate — so the weight leads and the
 * volume is context.
 *
 * This class exists so that rule is written ONCE. The screens, the printed
 * documents and the PDFs all read it from here, so a sea manifest and the sea
 * shipment card cannot disagree about which number matters. Nothing here changes
 * any arithmetic: it orders and labels figures that are already being computed
 * somewhere else.
 */
final class CargoMeasure
{
    /** The figure that leads for this method: 'cbm' for sea, 'weight' otherwise. */
    public static function primary(?string $method): string
    {
        return strtolower((string) $method) === 'sea' ? 'cbm' : 'weight';
    }

    /** Human label for the leading figure, to put beside the number. */
    public static function primaryLabel(?string $method): string
    {
        return self::primary($method) === 'cbm' ? 'Volume (CBM)' : 'Weight (kg)';
    }

    /**
     * The two measures in the order this cargo should read them.
     *
     * `$weight` in kilograms, `$cbm` in cubic metres — the units the package
     * records already hold. Each entry carries its own label and unit so a view
     * can print it without knowing the rule.
     *
     * @return array<int, array{key: string, label: string, value: float, unit: string, primary: bool}>
     */
    public static function ordered(?string $method, float $weight, float $cbm): array
    {
        $figures = [
            'cbm' => ['key' => 'cbm', 'label' => 'Volume', 'value' => round($cbm, 3), 'unit' => 'CBM', 'primary' => false],
            'weight' => ['key' => 'weight', 'label' => 'Weight', 'value' => round($weight, 2), 'unit' => 'kg', 'primary' => false],
        ];

        $first = self::primary($method);
        $figures[$first]['primary'] = true;

        return $first === 'cbm'
            ? [$figures['cbm'], $figures['weight']]
            : [$figures['weight'], $figures['cbm']];
    }

    /**
     * What this cargo is charged on, in a sentence a document can print.
     *
     * Deliberately plain and true for both: sea is billed on volume, air on
     * weight. Where a shipment has no method recorded, the sentence is omitted
     * rather than guessed at.
     */
    public static function chargeBasis(?string $method): ?string
    {
        return match (strtolower((string) $method)) {
            'sea' => 'Freight on this movement is charged by volume, so the CBM figure is the one that counts.',
            'air' => 'Freight on this movement is charged by weight, so the kilogram figure is the one that counts.',
            default => null,
        };
    }

    /** 'Sea' or 'Air', for a heading. Null when the method is not recorded. */
    public static function methodLabel(?string $method): ?string
    {
        return match (strtolower((string) $method)) {
            'sea' => 'Sea',
            'air' => 'Air',
            default => null,
        };
    }
}
