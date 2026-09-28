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

    /**
     * The same symbol, as markup a PDF renderer embeds.
     *
     * mPDF cannot read a `.woff2` and does not render inline `<svg>` markup, but
     * it does read an SVG image, so the generator's output is handed over as a
     * base64 data URI. `labelPdf()` in the labels template is where this is
     * used; if a future engine stops accepting SVG, the fix lives here and
     * nowhere else.
     */
    public static function forPdf(?string $value, float $widthFactor = 1.2, int $height = 28): string
    {
        $svg = self::svg($value, $widthFactor, $height);

        if ($svg === '') {
            return '';
        }

        return '<img src="data:image/svg+xml;base64,'.base64_encode($svg).'" style="height: '.$height.'pt">';
    }
}
