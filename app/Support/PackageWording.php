<?php

namespace App\Support;

/**
 * The word for the end of a package's journey.
 *
 * The owner was asked which ending this business actually has — do importers
 * collect from you, or do you sometimes deliver? — and answered in one word:
 * "Collect" (26 September 2026). So a package's last state reads "Collected"
 * wherever a person reads it: the importer portal, the public tracking page,
 * the staff screens, and the text messages sent to the importer.
 *
 * The stored value does NOT change. Every record keeps `delivered`, because the
 * archive rules, the dashboard counts and the message log all key on it, and the
 * owner's records are not rewritten on the strength of one word. This is the
 * word on the screen, and only that.
 *
 * `statuses.delivered` itself is left alone on purpose: the same word describes
 * a MESSAGE reaching a phone (the notification log's delivery status), where
 * "Delivered" is exactly right. Two sentences, two words — goods are collected,
 * messages are delivered — and the difference is kept here rather than in the
 * shared dictionary so the two can never be swapped by accident.
 *
 * The JavaScript twin of this file is resources/js/lib/packageEnding.js; the
 * wording tests hold the two together.
 */
final class PackageWording
{
    /** status => the dictionary key its word really lives in */
    private const ENDINGS = [
        'delivered' => 'statuses.collected',
    ];

    /**
     * The dictionary key to read a package status from — normally
     * `statuses.{status}`, and that same key for anything unknown, so callers
     * keep their existing fallbacks.
     */
    public static function statusKey(string $status): string
    {
        return self::ENDINGS[strtolower($status)] ?? "statuses.{$status}";
    }
}
