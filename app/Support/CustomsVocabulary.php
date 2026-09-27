<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CustomsClearance;

/**
 * The customs vocabulary, in the reader's language.
 *
 * The stages and the risk colours live in `config/customs.php` because they are
 * written the way the port talks and every screen, model and message resolves them
 * from there. What they never did was pass through the translator — so a screen in
 * Chinese showed "Duty assessed", "Yellow — documentary check" and the stage names on
 * the importer's own timeline in English, sitting between Chinese sentences.
 *
 * The pattern is the one the rest of the product uses for keyed copy: the config
 * string is the English, the key is `customs.stages` / `customs.risk`, and the
 * dictionaries carry the Chinese. `trans()` falls back to the config value when a
 * locale has no entry, so a new stage is never blank — it is just still English until
 * it is translated, which is what `LocalizationTest` then reports.
 *
 * (Found by looking at a real screen: preview/cjk-font/shots/customs-worklist.png.)
 */
final class CustomsVocabulary
{
    /**
     * One keyed string through the translator, falling back to the English the
     * config already carries. `trans()` hands back the key itself when a locale has
     * no entry, which is the signal to fall back rather than print a dotted key.
     */
    private static function resolve(string $key, string $english): string
    {
        $translated = (string) trans($key);

        return $translated === $key ? $english : $translated;
    }

    /** The label of one stage, in the active locale. */
    public static function stage(string $key): string
    {
        return self::resolve(
            'customs.stages.'.$key,
            (string) config('customs.stages.'.$key, str_replace('_', ' ', $key)),
        );
    }

    /** The label of one risk colour, in the active locale. */
    public static function risk(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        return self::resolve(
            'customs.risk.'.$key,
            (string) config('customs.risk_channels.'.$key, str_replace('_', ' ', $key)),
        );
    }

    /**
     * Every stage in order, ready for the worklist's dropdown and the importer's
     * timeline: the key the database stores, the label the reader sees, and whether
     * the stage texts the importer.
     *
     * @return list<array{key: string, label: string, texts_importer: bool}>
     */
    public static function stages(): array
    {
        $out = [];

        foreach (array_keys((array) config('customs.stages', [])) as $key) {
            $out[] = [
                'key' => $key,
                'label' => self::stage($key),
                'texts_importer' => in_array('sms', (array) config('customs.channels.'.$key, []), true),
            ];
        }

        return $out;
    }

    /**
     * Every risk colour, ready for a dropdown: `['green' => 'Green — no examination']`,
     * in the reader's language.
     *
     * @return array<string, string>
     */
    public static function risks(): array
    {
        $out = [];

        foreach (array_keys((array) config('customs.risk_channels', [])) as $key) {
            $out[$key] = (string) self::risk($key);
        }

        return $out;
    }

    /** The label of a stage recorded on a clearance, from the record itself. */
    public static function of(CustomsClearance $clearance): string
    {
        return self::stage((string) $clearance->stage);
    }
}
