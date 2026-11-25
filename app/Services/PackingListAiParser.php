<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * AI Packing List Parser — prototype for intelligent packing list extraction.
 *
 * Phase 1 (no external API): smart regex + heuristics that handle messy real-world pastes:
 * - Photos OCR text, WeChat screenshots, Chinese supplier lists, Excel with extra columns
 * - Two-column pastes: tracking + mark separated by tab, comma, multiple spaces
 * - Tracking numbers buried in sentences: "你的快递 YT123... 已到"
 *
 * Phase 2 (future, behind AI_ENABLED flag): call LLM Vision API for images/PDFs.
 *
 * Returns rows: [
 *   tracking: string,
 *   mark: string|null,
 *   suggested_customer: {id, name, code}|null,
 *   confidence: 'high'|'medium'|'low',
 *   is_valid_tracking: bool,
 *   original_line: string,
 * ]
 */
class PackingListAiParser
{
    // Common Chinese courier tracking patterns
    private const TRACKING_PATTERNS = [
        '/\bYT\d{10,16}\b/i',           // YTO
        '/\bSF\d{10,15}\b/i',           // SF Express
        '/\bJT\d{10,16}\b/i',           // J&T
        '/\bYD\d{10,15}\b/i',           // Yunda
        '/\bSTO\d{10,15}\b/i',          // STO
        '/\bZTO\d{10,15}\b/i',          // ZTO
        '/\b(CN)?\d{8,20}\b/',          // Generic CN + numbers
        '/\b[A-Z]{2}\d{9,14}[A-Z]{0,2}\b/i', // International like YT123...
        '/\b\d{12,20}\b/',              // Pure numeric long
        '/\b[A-Z0-9]{10,30}\b/i',       // Fallback alphanumeric
    ];

    public function parse(string $raw, Collection $customers, Company $company): Collection
    {
        /* Rules first. The owner's rule set (App\Support\PackingListParser)
           reads the shapes this warehouse actually receives — pasted spreadsheet
           columns, WeChat copy-outs, Chinese supplier lists, notebook lines —
           and marks every row with a confidence. Nothing leaves the server for a
           row the rules are sure of, which is the large majority of a real list,
           and that is where the cost saving is.

           The model is then asked about the lines the rules could NOT place, and
           nothing else: a Chinese sentence with a number in it we do not
           recognise, or a number whose shape we do not know. If the model is off
           or fails, those lines simply stay unread and are handed to the desk —
           a row nobody could read is not a row to guess at. */
        $rules = new \App\Support\PackingListParser();
        $parsed = $rules->parse($raw, $customers, $company);

        $unread = $parsed->filter(fn ($row) => ($row['needs_model'] ?? false) === true);
        $read = $parsed->reject(fn ($row) => ($row['needs_model'] ?? false) === true)->values();

        if ($unread->isEmpty()) {
            return $read;
        }

        $modelRows = collect();
        if (config('ai.enabled') && config('ai.api_key') && config('ai.provider') === 'gemini') {
            $text = $unread->pluck('original_line')->filter()->unique()->implode("\n");
            if (trim($text) !== '') {
                try {
                    $aiRows = $this->parseWithGemini($text, $customers, $company);
                    if ($aiRows) {
                        $modelRows = $aiRows
                            ->filter(fn ($row) => ! empty($row['tracking']))
                            ->map(function ($row) {
                                $row['read_by'] = 'model';
                                return $row;
                            });
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::channel('csp')->warning('Model read of unread lines failed; the lines go to the desk', [
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        // The lines nobody could read still travel with the answer, so the desk
        // sees what to type by hand instead of wondering what was lost.
        $this->unreadLines = $unread->pluck('original_line')->filter()->values()->all();

        return $read
            ->concat($modelRows)
            ->unique('tracking')
            ->values();
    }

    /** Lines the rules could not read and the model did not recover. */
    public array $unreadLines = [];

    /**
     * Use Gemini Flash to intelligently extract tracking numbers + marks
     * from messy real-world text (Chinese, WeChat, Excel, OCR).
     * Tries primary model then fallbacks if model retired / overloaded.
     */
    private function parseWithGemini(string $raw, Collection $customers, Company $company): ?Collection
    {
        $apiKey = config('ai.api_key');
        $primaryModel = config('ai.model', 'gemini-3.5-flash-lite');
        $fallbackModels = ['gemini-3.5-flash-lite', 'gemini-flash-lite-latest', 'gemini-3.1-flash-lite', 'gemini-flash-latest'];

        // Ensure primary is first, then unique fallbacks
        $modelsToTry = array_values(array_unique(array_merge([$primaryModel], $fallbackModels)));

        $prompt = <<<PROMPT
You are a China-Ghana cargo warehouse assistant. Extract tracking numbers and shipping marks from this messy packing list.

Rules:
- Tracking number is primary: YT, SF, JT, YD, STO, ZTO, or 10-20 digit/alphanumeric, e.g. YT893472501CN, CN000000000893472502, SF1234567890
- Shipping mark is importer code on carton: e.g. C-0042, C-0007, DCL(AMA-ACCRA-021), AMA-001. It's usually after tracking, separated by tab, comma, space, or Chinese.
- Ignore noise: "单号:", "快递单号:", emojis, Chinese sentences.
- Return ONLY JSON array, no explanation: [{"tracking":"YT...","mark":"C-0042"},...]
- Deduplicate, max 500 rows.
- If no mark, use null.

Packing list text:
---
{$raw}
---
JSON only:
PROMPT;

        $lastError = null;
        foreach ($modelsToTry as $model) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(15)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => [
                            'temperature' => 0.1,
                            'maxOutputTokens' => 4000,
                        ],
                    ]
                );

                if (! $response->successful()) {
                    $lastError = 'Gemini '.$model.' error: '.$response->body();
                    // Try next model if NOT_FOUND or UNAVAILABLE
                    if (str_contains($response->body(), 'NOT_FOUND') || str_contains($response->body(), 'UNAVAILABLE') || in_array($response->status(), [404, 429, 503], true)) {
                        continue;
                    }
                    throw new \RuntimeException($lastError);
                }

                $text = $response->json('candidates.0.content.parts.0.text');
                if (! $text) {
                    $lastError = 'Gemini '.$model.' empty response';
                    continue;
                }

                $json = $this->extractJsonArray($text);
                if (! $json) {
                    $lastError = 'Gemini '.$model.' no JSON found: '.substr($text, 0, 200);
                    continue;
                }

                $data = json_decode($json, true);
                if (! is_array($data)) {
                    $lastError = 'Gemini '.$model.' invalid JSON';
                    continue;
                }

                $rows = collect();
                $seen = [];
                foreach ($data as $item) {
                    $tracking = strtoupper(trim($item['tracking'] ?? ''));
                    if ($tracking === '' || isset($seen[$tracking])) {
                        continue;
                    }
                    if (! $this->isValidTracking($tracking)) {
                        continue;
                    }
                    $seen[$tracking] = true;
                    $mark = isset($item['mark']) && $item['mark'] ? $this->cleanMark($item['mark']) : null;
                    $suggestion = $mark ? $this->matchCustomer($customers, $mark, $company) : null;

                    $rows->push([
                        'tracking' => $tracking,
                        'mark' => $mark,
                        'suggested_customer' => $suggestion ? [
                            'id' => $suggestion->id,
                            'name' => $suggestion->name,
                            'code' => $suggestion->customer_code,
                            'shipping_mark' => $suggestion->currentShippingMark($company),
                        ] : null,
                        'confidence' => $suggestion ? 'high' : ($mark ? 'medium' : 'low'),
                        'is_valid_tracking' => true,
                        'original_line' => $tracking.($mark ? " {$mark}" : ''),
                        'ai_source' => 'gemini',
                        'ai_model' => $model,
                    ]);

                    if ($rows->count() >= 500) {
                        break;
                    }
                }

                if ($rows->isNotEmpty()) {
                    return $rows;
                }
                $lastError = 'Gemini '.$model.' returned 0 valid rows';
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                \Illuminate\Support\Facades\Log::channel('csp')->warning('Gemini parse attempt failed', ['model' => $model, 'error' => $lastError]);
                continue;
            }
        }

        throw new \RuntimeException('All Gemini models failed. Last: '.$lastError);
    }

    private function extractJsonArray(string $text): ?string
    {
        // Try to find [...] JSON
        if (preg_match('/\[.*\]/s', $text, $m)) {
            return $m[0];
        }
        return null;
    }

    /**
     * Rows the VISION reader took off a photograph of a page.
     *
     * The owner, 29 September 2026: *"When I use take photo instead during
     * scanning, I will take a photo of a packing list and then I use the ai to
     * analyze the photo of that note book and then give me a proper rendering
     * of the packing list."*
     *
     * A photographed page and a pasted list must mean the same thing, so a row
     * read from a photograph is put through the SAME judgement as a line read
     * from a paste: the mark is matched against the importers' own marks, the
     * number is checked for the shape a courier number has, and the confidence
     * is scored by the same rule. The page reader adds what only a page carries
     * — the goods described on the line, how many cartons, the weight — and
     * keeps the line as it was written, so the desk can check the rendering
     * against the photograph.
     *
     * Rows with no number are NOT rows: they are returned as unread, by name,
     * because a rendering that quietly drops a line is worse than one that
     * admits it could not read it.
     *
     * @param  array<int, array<string, mixed>>  $rows  as read by the model
     * @return array{rows: Collection, unread: array<int, string>}
     */
    public function rowsFromPage(array $rows, Collection $customers, Company $company): array
    {
        $out = collect();
        $unread = [];
        $seen = [];

        foreach ($rows as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $line = trim((string) ($raw['note'] ?? $raw['line'] ?? ''));
            $tracking = $this->cleanPageNumber((string) ($raw['tracking'] ?? ''));
            $mark = trim((string) ($raw['mark'] ?? ''));
            $description = trim((string) ($raw['description'] ?? ''));

            if ($tracking === '') {
                $unread[] = $line !== '' ? $line : $description;

                continue;
            }

            /* A number written twice on one page is one carton. The second
               mention is reported rather than silently dropped. */
            $key = mb_strtoupper($tracking);
            if (isset($seen[$key])) {
                $unread[] = ($line !== '' ? $line.' — ' : '').'listed twice; taken once.';

                continue;
            }
            $seen[$key] = true;

            /* Where the model read no mark but the line had one, give the line
               a second chance through the same mark rule the paste path uses. */
            if ($mark === '' && $line !== '') {
                $mark = (string) $this->extractMark($this->cleanLine($line), $tracking);
            }

            $suggestion = $mark !== '' ? $this->matchCustomer($customers, $mark, $company) : null;

            $out->push([
                'tracking' => $tracking,
                'mark' => $mark !== '' ? $mark : null,
                /* Only a page has these; the paste path leaves them null. */
                'description' => $description !== '' ? $description : null,
                'cartons' => max(0, (int) ($raw['cartons'] ?? 0)),
                'weight_kg' => ($weight = (float) ($raw['weight_kg'] ?? 0)) > 0 ? round($weight, 2) : null,
                'suggested_customer' => $suggestion ? [
                    'id' => $suggestion->id,
                    'name' => $suggestion->name,
                    'code' => $suggestion->customer_code,
                    'shipping_mark' => $suggestion->currentShippingMark($company),
                ] : null,
                'confidence' => $this->scoreConfidence($tracking, $mark !== '' ? $mark : null, $suggestion, $line),
                'is_valid_tracking' => $this->isValidTracking($tracking),
                'original_line' => $line !== '' ? $line : $tracking,
            ]);
        }

        return ['rows' => $out, 'unread' => array_values(array_filter($unread, fn ($l) => trim((string) $l) !== ''))];
    }

    /**
     * A number read off a page, cleaned the way a number pasted would be.
     *
     * Handwriting is read with spaces and stray punctuation — "JT001 7898832423",
     * "YT-893472501CN" — and a number with a space in it is not a number to any
     * door in this system. Spaces inside are removed; everything else is folded
     * to upper case, which is how the door compares numbers (the MySQL unique
     * index is case-insensitive, the app's own comparison is not).
     */
    private function cleanPageNumber(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/\s+/u', '', $value) ?? '';
        $value = trim($value, ".,;:\"'()[]");

        return mb_strtoupper($value);
    }

    private function parseLine(string $line, Collection $customers, Company $company): ?array
    {
        $original = $line;

        // Clean up common noise: Chinese punctuation, emojis, extra spaces
        $clean = $this->cleanLine($line);

        // Try to extract tracking number with patterns
        $tracking = $this->extractTracking($clean);
        if (! $tracking) {
            return null;
        }

        // Extract mark: everything after tracking, or second column if tab/comma
        $mark = $this->extractMark($clean, $tracking);

        // Try to suggest customer from mark
        $suggestion = $mark ? $this->matchCustomer($customers, $mark, $company) : null;

        // Confidence scoring
        $confidence = $this->scoreConfidence($tracking, $mark, $suggestion, $original);

        // Validate tracking format
        $isValid = $this->isValidTracking($tracking);

        return [
            'tracking' => $tracking,
            'mark' => $mark,
            'suggested_customer' => $suggestion ? [
                'id' => $suggestion->id,
                'name' => $suggestion->name,
                'code' => $suggestion->customer_code,
                'shipping_mark' => $suggestion->currentShippingMark($company),
            ] : null,
            'confidence' => $confidence,
            'is_valid_tracking' => $isValid,
            'original_line' => $original,
        ];
    }

    private function cleanLine(string $line): string
    {
        // Remove common Chinese prefixes: "单号:", "快递单号", "运单号", etc.
        $line = preg_replace('/^(单号|快递单号|运单号|物流单号|追踪号|Tracking)[:：\s]*/iu', '', $line);
        // Remove emojis and special chars but keep letters, numbers, -, _, (), /
        $line = preg_replace('/[^\p{L}\p{N}\s\-_()\/,;\t\.]/u', ' ', $line);
        // Normalize whitespace
        $line = preg_replace('/\s+/', ' ', $line);
        return trim($line);
    }

    private function extractTracking(string $line): ?string
    {
        // Try each pattern in order
        foreach (self::TRACKING_PATTERNS as $pattern) {
            if (preg_match($pattern, $line, $m)) {
                return $m[0];
            }
        }

        // Fallback: first token that looks like tracking (8+ alphanumeric)
        $tokens = preg_split('/[\s,;\t]+/', $line);
        foreach ($tokens as $token) {
            $token = trim($token);
            if (mb_strlen($token) >= 8 && preg_match('/[A-Z0-9]/i', $token) && preg_match('/[0-9]/', $token)) {
                // Must contain at least one digit and one letter or be long numeric
                return $token;
            }
        }

        return null;
    }

    private function extractMark(string $line, string $tracking): ?string
    {
        // If line contains tab, second column is mark
        if (str_contains($line, "\t")) {
            $parts = explode("\t", $line, 2);
            if (count($parts) === 2) {
                $candidate = trim($parts[1]);
                if ($candidate !== '' && $candidate !== $tracking) {
                    return $this->cleanMark($candidate);
                }
            }
        }

        // Remove tracking from line, remainder is potential mark
        $pos = stripos($line, $tracking);
        if ($pos !== false) {
            $after = trim(substr($line, $pos + strlen($tracking)));
            // Remove leading separators
            $after = ltrim($after, " \t,;:-");
            if ($after !== '') {
                return $this->cleanMark($after);
            }

            // Try before tracking as well (some sheets have mark first)
            $before = trim(substr($line, 0, $pos));
            $before = rtrim($before, " \t,;:-");
            if ($before !== '' && mb_strlen($before) >= 2 && mb_strlen($before) <= 30) {
                return $this->cleanMark($before);
            }
        }

        return null;
    }

    private function cleanMark(?string $mark): ?string
    {
        if (! $mark) {
            return null;
        }
        $mark = trim($mark);
        // Take first 2-3 tokens as mark, ignore long descriptions
        $tokens = preg_split('/\s+/', $mark);
        $mark = implode(' ', array_slice($tokens, 0, 3));
        $mark = Str::limit($mark, 50, '');
        return $mark !== '' ? $mark : null;
    }

    private function matchCustomer(Collection $customers, string $mark, Company $company): ?Customer
    {
        $mark = trim($mark);
        if ($mark === '') {
            return null;
        }

        return $customers->first(fn (Customer $c) =>
            $c->matchesShippingMark($mark, $company)
            || strcasecmp((string) $c->customer_code, $mark) === 0
            || strcasecmp((string) $c->name, $mark) === 0
            || Str::contains(Str::lower($c->name), Str::lower($mark))
            || Str::contains(Str::lower($mark), Str::lower($c->customer_code))
        );
    }

    private function scoreConfidence(string $tracking, ?string $mark, ?Customer $customer, string $original): string
    {
        $score = 0;

        // Tracking looks valid
        if ($this->isValidTracking($tracking)) {
            $score += 2;
        }

        // Has mark
        if ($mark) {
            $score += 1;
        }

        // Has customer match
        if ($customer) {
            $score += 2;
        }

        // Original line was clean (not too noisy)
        if (mb_strlen($original) < 50) {
            $score += 1;
        }

        if ($score >= 4) {
            return 'high';
        }
        if ($score >= 2) {
            return 'medium';
        }
        return 'low';
    }

    private function isValidTracking(string $tracking): bool
    {
        $len = mb_strlen($tracking);
        if ($len < 8 || $len > 35) {
            return false;
        }
        // Must have at least 4 digits
        if (preg_match_all('/\d/', $tracking) < 4) {
            return false;
        }
        return true;
    }
}
