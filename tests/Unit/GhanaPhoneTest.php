<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\GhanaPhone;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * One canonical phone form, every shape of it accepted.
 *
 * The portal used to compare a typed number against the stored value
 * literally, so an importer who joined as "+233 24 000 8001" could not sign in
 * as "024 000 8001" — the account was never found, no code was generated, and
 * nothing on screen explained the silence.
 */
class GhanaPhoneTest extends TestCase
{
    public static function canonicalNumbers(): array
    {
        return [
            'local ten digits' => ['0240008001', '233240008001'],
            'local with spaces' => ['024 000 8001', '233240008001'],
            'local with dashes' => ['024-000-8001', '233240008001'],
            'international without plus' => ['233240008001', '233240008001'],
            'international with plus' => ['+233240008001', '233240008001'],
            'international spaced' => ['+233 24 000 8001', '233240008001'],
            'international dialled 00' => ['00233240008001', '233240008001'],
            'nine digits only' => ['240008001', '233240008001'],
        ];
    }

    #[DataProvider('canonicalNumbers')]
    public function test_every_shape_of_a_ghana_number_canonicalises(string $typed, string $expected): void
    {
        $this->assertSame($expected, GhanaPhone::canonical($typed));
    }

    public static function invalidNumbers(): array
    {
        return [
            'too short' => ['+233 24 000 800'],
            'too long' => ['0240008001123'],
            'letters' => ['not a number'],
            'empty' => [''],
            'eight digits' => ['02400080'],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_numbers_that_could_never_receive_an_sms_are_rejected(string $typed): void
    {
        $this->assertNull(GhanaPhone::canonical($typed));
        $this->assertFalse(GhanaPhone::isValid($typed));
    }

    public function test_variants_cover_the_shapes_a_stored_column_might_hold(): void
    {
        $variants = GhanaPhone::variants('0240008001');

        $this->assertContains('0240008001', $variants, 'local form');
        $this->assertContains('233240008001', $variants, 'canonical form');
        $this->assertContains('240008001', $variants, 'bare nine digits');
    }

    public function test_a_malformed_stored_value_still_matches_itself(): void
    {
        // Nothing can rescue a truncated number, but it must not throw either:
        // the raw digits stay in the comparison set.
        $variants = GhanaPhone::variants('2332400080');

        $this->assertContains('2332400080', $variants);
    }

    public function test_display_is_friendly_for_the_portal(): void
    {
        $this->assertSame('024 000 8001', GhanaPhone::display('+233 24 000 8001'));
        $this->assertSame('024 000 8001', GhanaPhone::display('233240008001'));
    }
}
