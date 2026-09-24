<?php

declare(strict_types=1);

namespace App\Support;

use Picqer\Barcode\BarcodeGeneratorSVG;
use Throwable;

/**
 * Barcodes for carton labels.
 *
 * Code 128 is the format every handheld warehouse scanner reads by default, so
 * a carton label produced here can be scanned straight into the receiving
 * screen instead of being typed.
 *
 * A label must never break a print run because one record holds a character
 * the symbology cannot represent, so a failure returns an empty string and the
 * label still prints with its human-readable reference.
 */
class Barcode
{
    public static function svg(?string $value, float $widthFactor = 1.6, int $height = 46): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        try {
            return (new BarcodeGeneratorSVG)->getBarcode(
                $value,
                BarcodeGeneratorSVG::TYPE_CODE_128,
                $widthFactor,
                $height
            );
        } catch (Throwable) {
            return '';
        }
    }
}
