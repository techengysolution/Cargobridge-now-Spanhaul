<?php

namespace App\Support;

/**
 * Serves the build-time prerendered HTML for the public marketing pages.
 *
 * The HTML is the same content the React page renders, so crawlers and visitors
 * with slow or blocked JavaScript read the real text. The React app still loads
 * and replaces it, so behaviour is unchanged. Only guests in English get it:
 * signed-in users and other languages get the normal shell, and the files were
 * generated from English props.
 */
final class Prerender
{
    private const COMPONENTS = [
        'Welcome',
        'Sales/Companies',
        'Sales/Pricing',
        'Sales/Contact',
        'Sales/Faq',
        'Sales/HowItWorks',
        'Sales/CostEstimator',
        'Sales/Schedule',
        'Legal/Privacy',
        'Legal/Terms',
    ];

    public static function for(?string $component): ?string
    {
        if ($component === null || ! in_array($component, self::COMPONENTS, true)) {
            return null;
        }

        if (! auth()->guest() || app()->getLocale() !== 'en') {
            return null;
        }

        $file = base_path('bootstrap/prerendered/'.str_replace('/', '-', $component).'.html');

        return is_file($file) ? file_get_contents($file) : null;
    }
}
