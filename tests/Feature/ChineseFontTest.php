<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Chinese interface has its own typeface, and it covers the Chinese copy.
 *
 * The owner's standing priority is that this product looks right on a phone; the
 * Guangzhou warehouse team reads the Chinese interface all day, and until September
 * 2026 that interface was drawn in whatever font the device happened to have. Plex
 * carries Latin only, so every Han character fell through to the system font: a
 * different typeface per phone, at a weight nobody chose, beside Plex's Latin in the
 * same sentence.
 *
 * The faces are subsets — 931 characters, 0.25 MB each, built by
 * tools/one-off/make-cjk-font.py — because the full font is 17.7 MB per weight. A
 * subset is only a fix while it covers the copy, so this file holds that promise in
 * two halves:
 *
 *   1. the files exist, are real fonts, and carry the weights the stylesheet asks for;
 *   2. every CJK character in `lang/zh.json` and in the Chinese written into templates
 *      is in the subset — and if a new string outgrows it, this fails with the exact
 *      characters, which is the signal to re-run the generator and rebuild.
 *
 * The charset manifest is committed (`resources/fonts/spanhaul-cjk-charset.txt`) rather
 * than computed on the fly, so this check runs on a machine with no network and no
 * Python font libraries — the verification bed, for one.
 */
class ChineseFontTest extends TestCase
{
    use RefreshDatabase;

    /** Han (all three planes a sentence can reach) plus CJK punctuation and fullwidth forms. */
    private const CJK = '/[\x{3000}-\x{303F}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}\x{FF00}-\x{FFEF}]/u';

    private function charset(): array
    {
        $path = resource_path('fonts/spanhaul-cjk-charset.txt');
        $this->assertFileExists($path, 'the CJK charset manifest is missing — run tools/one-off/make-cjk-font.py');

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $characters = [];
        foreach ($lines as $line) {
            if (str_starts_with($line, '#')) {
                continue;
            }
            foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) as $character) {
                $characters[$character] = true;
            }
        }

        return $characters;
    }

    public function test_the_subsetted_chinese_faces_are_real_fonts_of_the_right_weights(): void
    {
        foreach (['400', '700'] as $weight) {
            $path = resource_path("fonts/SpanhaulCJK-{$weight}.woff2");

            $this->assertFileExists($path, "the {$weight} Chinese face is missing");
            $this->assertGreaterThan(100_000, filesize($path), "the {$weight} face looks truncated");

            // A WOFF2 begins with the signature 'wOF2'. Not a full parse — the
            // parse is `npm run build`, which fails if the file is not a font.
            $this->assertSame('wOF2', substr((string) file_get_contents($path, false, null, 0, 4), 0, 4),
                "the {$weight} face is not a WOFF2 font");
        }

        // One font, two weights: the bold face must be a different file, or a page
        // would render Chinese bold and regular identically.
        $this->assertNotSame(
            md5_file(resource_path('fonts/SpanhaulCJK-400.woff2')),
            md5_file(resource_path('fonts/SpanhaulCJK-700.woff2')),
            'the two Chinese faces are the same file',
        );
    }

    public function test_the_stylesheet_asks_for_the_chinese_face_and_only_fetches_it_for_chinese(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString("font-family: 'PlexCJK'", $css, 'the Chinese face is not declared');
        $this->assertSame(2, substr_count($css, "font-family: 'PlexCJK'"), 'there must be one face per weight');

        // unicode-range is what keeps an English-only visitor from downloading
        // 0.25 MB of Han glyphs they will never see.
        $this->assertSame(2, substr_count($css, 'unicode-range:'), 'both faces must be scoped by unicode-range');

        // …and it has to be in the stack, or the file is downloaded and unused.
        $this->assertMatchesRegularExpression(
            "/font-family:\s*'Plex',\s*'PlexCJK'/",
            $css,
            'the CJK face must sit immediately after Plex: Latin from Plex, Han from the subset',
        );
        $this->assertStringContainsString("--sans: 'Plex', 'PlexCJK'", $css, 'the shared --sans token must carry it too');

        // Declared once. The same family under two URLs on one page is the classic
        // way to fetch the same font twice; app.css is loaded on every host.
        $publicCss = (string) file_get_contents(resource_path('css/public-site.css'));
        $this->assertStringNotContainsString("font-family: 'PlexCJK'", $publicCss,
            'the face is declared in app.css only — declaring it again would double the download');
        $this->assertStringContainsString("'PlexCJK'", $publicCss,
            'the public stylesheet must still ask for the face in its font stacks');
    }

    public function test_the_faces_cover_every_chinese_character_the_product_can_print(): void
    {
        $covered = $this->charset();
        $this->assertGreaterThan(800, count($covered), 'the subset looks too small to be the interface');

        $missing = [];

        // 1. The dictionary: every value the Chinese interface can put on a screen.
        $zh = json_decode((string) file_get_contents(base_path('lang/zh.json')), true);
        $this->assertIsArray($zh);

        foreach ($zh as $key => $value) {
            if (! is_string($value)) {
                continue;
            }
            preg_match_all(self::CJK, $value, $matches);
            foreach ($matches[0] as $character) {
                if (! isset($covered[$character])) {
                    $missing["{$character}"] = "lang/zh.json → {$key}";
                }
            }
        }

        // 2. Chinese written straight into a template (the noscript notices) or a
        //    config, which no dictionary lookup would catch.
        $sources = array_merge(
            glob(resource_path('views/{,*/,*/*/}*.blade.php'), GLOB_BRACE) ?: [],
            glob(resource_path('js/{,*/,*/*/,*/*/*/}*.{js,jsx}'), GLOB_BRACE) ?: [],
            glob(config_path('*.php')) ?: [],
            glob(base_path('lang/*.php')) ?: [],
        );

        foreach ($sources as $file) {
            $contents = (string) file_get_contents($file);
            if (! preg_match(self::CJK, $contents)) {
                continue;
            }
            preg_match_all(self::CJK, $contents, $matches);
            foreach ($matches[0] as $character) {
                if (! isset($covered[$character])) {
                    $missing[$character] = str_replace(base_path().'/', '', $file);
                }
            }
        }

        $this->assertEmpty($missing, sprintf(
            "the Chinese face is missing %d character(s) the product can print: %s\n"
            ."Run: python3 tools/one-off/make-cjk-font.py && npm run build",
            count($missing),
            implode(' · ', array_map(
                fn (string $character, string $where) => "{$character} ({$where})",
                array_keys($missing),
                array_values($missing),
            )),
        ));
    }

    private function customerHost(): string
    {
        return 'http://'.config('portals.customer_domain');
    }

    public function test_a_chinese_page_is_served_with_the_face_available(): void
    {
        $this->seed(DatabaseSeeder::class);

        // The public tracking page in Chinese: the served stylesheet must point at the
        // built, fingerprinted faces — a font in the repository that the bundle does
        // not reference is not a fix, it is a file.
        $package = \App\Models\Package::withoutGlobalScopes()->firstOrFail();

        $html = $this->get($this->customerHost().'/track/'.$package->secure_token.'?lang=zh')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('lang="zh-CN"', $html);
        $this->assertMatchesRegularExpression('#/build/assets/app-[A-Za-z0-9_-]+\.css#', $html);
    }
}
