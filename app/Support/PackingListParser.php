<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Turning a pasted list into rows of packages — by rules, on our own server.
 *
 * The lists arrive the way a supplier sends them: a WeChat message copied whole
 * (timestamps, sender names, 表情, "图片已省略"), a spreadsheet column dragged
 * out of Excel, a Chinese supplier's packing list, or somebody's notebook line.
 * The old parser read the first thing on a line that looked like a number, so a
 * chat timestamp, a phone number or a date could be filed as a tracking number —
 * and a real list in Chinese failed on its first row.
 *
 * This is the rule set, and it is deliberately conservative in one direction:
 *
 *   **A row it is not sure about is not filled in. It is set aside.**
 *
 * A package filed under the wrong number is worse than a row the desk has to
 * look at, so every rule here either recognises a shape we actually receive or
 * refuses to guess. `needs_model` marks the rows that are genuinely unclear;
 * only those are ever sent anywhere else (and only if the owner turns the model
 * on). Everything else is read here, for nothing.
 *
 * The taxonomy below came from the real material: the courier waybills on the
 * China warehouse's cartons (ZTO, Yunda, SF, STO, J&T), our own carton marks
 * (`GT(JOSHUA-TESHIE-005)`, `DCL(AMA-ACCRA-021)`, `C-0042`), and the numbers on
 * a label that are NOT trackings (routing codes like `190-190-J03-009`,
 * printed phone numbers, dates, handwritten sizes such as `45×40×33`).
 */
class PackingListParser
{
    /** Courier numbers, by the shape each courier actually prints. */
    private const COURIER_PATTERNS = [
        'SF'  => '/^SF\d{12,15}$/',        // SF Express
        'YUNDA' => '/^YD\d{10,15}$/',
        'YT'  => '/^YT\d{12,15}$/',        // Yunda (web form)
        'JT'  => '/^JT\d{10,15}$/',        // J&T
        'ZTO' => '/^ZTO\d{10,15}$/',
        'STO' => '/^STO\d{10,15}$/',       // Shentong
        'EMS' => '/^E[A-Z]\d{9}CN$/',
        'CHINAPOST' => '/^\d{9,13}CN$/',   // China Post international
        'JD'  => '/^JD[A-Z]{0,3}\d{10,15}$/',
    ];

    /** Our own marks, in every form the app prints or the desk writes. */
    private const MARK_PATTERNS = [
        '/^[A-Z]{1,5}\([A-Z0-9]+-[A-Z0-9]+-\d{2,4}\)$/i',   // GT(JOSHUA-TESHIE-005), DCL(AMA-ACCRA-021)
        '/^[A-Z]{1,5}-\d{3,5}$/i',                           // C-0042
        '/^[A-Z]{2,5}[0-9]{2,4}$/i',                         // AMA001
    ];

    /**
     * Anything matching one of these is never a tracking number.
     *
     * Note what is deliberately NOT here: a rule for "11–13 digits is a phone".
     * ZTO and Shentong print 12–15 digits, so a generic length rule of that
     * shape refuses real waybills — one was caught by the test corpus the day
     * this was written. Phones are recognised by their own shapes instead: a
     * Chinese mobile (11 digits beginning 1, with or without 86) and a Ghanaian
     * number (233 + 9, or 0 + 9).
     */
    private const REJECT_PATTERNS = [
        'china-mobile'   => '/^(86)?1[3-9]\d{9}$/',
        'ghana-phone'    => '/^(233|0)\d{9}$/',
        'date'           => '/^(\d{4}[-\/.]\d{1,2}[-\/.]\d{1,2}|\d{1,2}[-\/.]\d{1,2}[-\/.]\d{2,4})$/',
        'time'           => '/^\d{1,2}:\d{2}(:\d{2})?$/',
        'dimensions'     => '/^\d+(\.\d+)?([x×*]\d+(\.\d+)?){1,2}$/i',
        'weight'         => '/^\d+(\.\d+)?(kg|kgs|g|吨|千克|公斤|斤)$/u',
        'quantity'       => '/^\d+(件|个|套|箱|包|双|条|台|只|张|支|pcs|cartons?)$/iu',
        'money'          => '/^[¥$€]\d+(\.\d{1,2})?$|^\d+(\.\d{1,2})?(元|块|usd|ghs)$/iu',
        // The courier's routing code, printed beside the waybill on these
        // cartons: 190-190-J03-009 and 101-K6. Both were named in this rule
        // before the pattern actually matched them, and the test corpus caught
        // it: a routing code that is not refused becomes a package.
        'routing-code'   => '/^\d{2,3}-\d{1,3}-[A-Z]\d{1,3}-\d{2,4}$/',
        'by-sea-group'   => '/^\d{2,3}-[A-Z]\d{1,2}$/'
    ];

    /** Words that mark a line as a column heading rather than a package. */
    private const HEADER_WORDS = [
        'tracking', 'tracking number', 'waybill', 'awb', 'no.', 'number', 'mark', 'customer',
        'customer name', 'name', 'qty', 'quantity', 'weight', 'cbm', 'remark', 'remarks',
        '序号', '单号', '快递单号', '运单号', '物流单号', '客户', '客户名称', '收件人', '寄件人',
        '数量', '重量', '体积', '备注', '名称', '电话', '手机', '地址', '日期',
    ];

    /** Chat scaffolding that carries no package information. */
    private const NOISE_FRAGMENTS = [
        'image omitted', 'media omitted', 'video omitted', 'sticker omitted', 'file attached',
        'messages and calls are end-to-end encrypted', 'this message was deleted',
        'you deleted this message', 'joined using this group', 'added you', 'left',
        '图片已省略', '视频已省略', '撤回了一条消息', '加入了群聊', '群公告', '聊天记录',
    ];

    /**
     * Parse a paste into rows.
     *
     * @param  string          $raw       whatever was pasted, in any of the shapes above
     * @param  Collection|null $customers the company's customers, for matching a mark
     * @param  object|null     $company   the company (needed only for mark matching)
     * @return Collection<int, array{
     *     tracking: string, mark: ?string, confidence: string, reason: string,
     *     needs_model: bool, is_valid_tracking: bool, original_line: string,
     *     suggested_customer: ?array, duplicate_count: int
     * }>
     */
    public function parse(string $raw, ?Collection $customers = null, $company = null): Collection
    {
        $rows = collect();
        $seen = [];

        foreach ($this->lines($raw) as $index => $rawLine) {
            $line = $this->stripScaffolding($rawLine);
            if ($line === '' || $this->isNoise($line) || $this->isHeader($line)) {
                continue;
            }

            $parsed = $this->parseLine($line, $rawLine, $customers, $company);
            if ($parsed === null) {
                continue;
            }

            $tracking = $parsed['tracking'];

            // The same number pasted twice is one package: count it, keep one row.
            if (isset($seen[$tracking])) {
                $index = $seen[$tracking];
                $existing = $rows->get($index);
                $existing['duplicate_count'] = ($existing['duplicate_count'] ?? 0) + 1;
                $rows->put($index, $existing);
                continue;
            }

            $parsed['duplicate_count'] = 0;
            $parsed['original_line'] = trim($rawLine);
            $seen[$tracking] = $rows->count();
            $rows->push($parsed);

            if ($rows->count() >= 500) {
                break;
            }
        }

        return $rows;
    }

    /** Lines of a paste, with the line endings and stray whitespace sorted out. */
    private function lines(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}"], "\n", $raw);

        return array_values(array_filter(
            array_map(fn ($line) => rtrim($line, " \t"),
                explode("\n", $raw)),
            fn ($line) => trim($line) !== ''
        ));
    }

    /**
     * Take the chat off a line and the full-width out of the characters.
     *
     * What is left is the part a person would have copied by hand: the numbers
     * and the words around them.
     */
    private function stripScaffolding(string $line): string
    {
        // Zero-width and direction marks — invisible, and they break matching.
        $line = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}]/u', '', $line) ?? $line;

        // A chat line arrives as "[10:23, 28/09/2026] Name: 73722750131996" or
        // "10:23 - Name: 73722750131996". The timestamp and the sender are not
        // package data; the timestamp in particular used to be read as one.
        $line = preg_replace('/^\s*\[\d{1,2}[:.]\d{2}([:,]\s*\d{1,2}[-\/.]\d{1,2}[-\/.]\d{2,4})?\]\s*/u', '', $line) ?? $line;
        $line = preg_replace('/^\s*\d{1,2}[:.]\d{2}(\s*[APap]\.?[Mm]\.?)?\s*[-–]\s*/u', '', $line) ?? $line;
        $line = preg_replace('/^\s*(今日|昨天|前天)\s*/u', '', $line) ?? $line;

        // Full-width forms (１２３, ＳＦ, ：) are what a Chinese keyboard produces.
        $line = mb_convert_kana($line, 'as', 'UTF-8');

        return trim($line);
    }

    /** A line that carries no package: chat housekeeping, totals, separators. */
    private function isNoise(string $line): bool
    {
        $lower = mb_strtolower($line);
        foreach (self::NOISE_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        // Separator lines, bullets, and "共 12 件" style totals.
        if (preg_match('/^[-=_*·•\s]{2,}$/u', $line)) {
            return true;
        }
        if (preg_match('/^(合计|共计|总计|总共|小计|以上|共).*$/u', $line)) {
            return true;
        }
        if (preg_match('/^(总共|合计|共计)?\s*\d+\s*(件|个|箱|票|条)$/u', $line)) {
            return true;
        }

        return false;
    }

    /** A heading row: "快递单号 客户 数量" and the like. */
    private function isHeader(string $line): bool
    {
        $cells = $this->cells($line);
        if (! $cells) {
            return false;
        }

        $words = 0;
        foreach ($cells as $cell) {
            $needle = mb_strtolower(trim($cell, " \t:：,，"));
            if ($needle === '') {
                continue;
            }
            if (in_array($needle, self::HEADER_WORDS, true)) {
                $words++;
            }
        }

        // Headings are words, not data: a row of only heading words has no digits.
        return $words > 0 && ! preg_match('/\d/', $line);
    }

    /**
     * Cells of a line.
     *
     * A spreadsheet copy arrives tab-separated; a chat copy often keeps runs of
     * spaces where the columns were. Either is a column boundary; anything else
     * is one cell.
     */
    private function cells(string $line): array
    {
        if (str_contains($line, "\t")) {
            return array_values(array_filter(
                array_map('trim', explode("\t", $line)),
                fn ($cell) => $cell !== ''
            ));
        }

        if (preg_match('/\S {2,}\S/u', $line)) {
            $parts = preg_split('/ {2,}/u', $line) ?: [];
            return array_values(array_filter(array_map('trim', $parts), fn ($cell) => $cell !== ''));
        }

        return [trim($line)];
    }

    /** One line into one row, or null when the line holds no tracking number. */
    private function parseLine(string $line, string $rawLine, ?Collection $customers, $company): ?array
    {
        $cells = $this->cells($line);

        $tracking = null;
        $trackingCell = null;
        $confidence = null;
        $reason = null;

        // ── 1. A courier number in a cell, in the order the shapes are known.
        foreach ($cells as $index => $cell) {
            $found = $this->courierInCell($cell);
            if ($found !== null) {
                $tracking = $found['tracking'];
                $trackingCell = $index;
                $confidence = 'high';
                $reason = $found['reason'];
                break;
            }
        }

        // ── 2. Any other token in a cell that is shaped like a waybill number.
        if ($tracking === null) {
            foreach ($cells as $index => $cell) {
                $found = $this->looseTrackingInCell($cell);
                if ($found !== null) {
                    $tracking = $found['tracking'];
                    $trackingCell = $index;
                    $confidence = $found['confidence'];
                    $reason = $found['reason'];
                    break;
                }
            }
        }

        // ── 3. Nothing in the cells: a number that was split by spaces when it
        //      was copied ("7372 2750 1319 96" is one number, not four).
        if ($tracking === null) {
            $joined = $this->joinedDigits($line);
            if ($joined !== null) {
                $tracking = $joined;
                $confidence = 'medium';
                $reason = 'split-digits';
            }
        }

        if ($tracking === null) {
            /* No number found. The line is only set aside when it carries
               something that COULD be one — a long run of letters and digits we
               could not place. A line of chat with a quantity in it ("大概5箱")
               is not a row to check; a nineteen-digit number we do not know is. */
            $wantsModel = $this->hasUnplacedNumber($line);

            return $wantsModel ? [
                'tracking' => '',
                'mark' => $this->markFrom($line, '', $cells, null),
                'suggested_customer' => null,
                'confidence' => 'low',
                'reason' => 'no-number-found',
                'needs_model' => true,
                'is_valid_tracking' => false,
            ] : null;
        }

        // ── The mark: the same line's other half.
        $mark = $this->markFrom($line, $tracking, $cells, $trackingCell);

        $suggestion = ($mark && $customers) ? $this->matchCustomer($customers, $mark, $company) : null;

        $isValid = $this->isPlausibleTracking($tracking);

        // A candidate the rules are not sure of is a candidate the desk checks.
        if ($confidence === 'medium' && $suggestion) {
            $confidence = 'high';
            $reason .= '+mark-matched';
        }
        if ($confidence === 'high' && ! $isValid) {
            $confidence = 'low';
            $reason = 'implausible';
        }

        return [
            'tracking' => $tracking,
            'mark' => $mark,
            'suggested_customer' => $suggestion ? [
                'id' => $suggestion->id,
                'name' => $suggestion->name,
                'code' => $suggestion->customer_code,
                'shipping_mark' => method_exists($suggestion, 'currentShippingMark')
                    ? $suggestion->currentShippingMark($company)
                    : null,
            ] : null,
            'confidence' => $confidence,
            'reason' => $reason,
            'needs_model' => $confidence === 'low',
            'is_valid_tracking' => $isValid,
        ];
    }

    /**
     * A courier number in this text, if there is one — for callers outside this
     * class that need the same judgement.
     *
     * The receiving desk's bulk door reads its own, plainer way (the desk pastes
     * numbers IT recorded), and on 29 September 2026 that plainness cost the
     * owner a batch: a list pasted as "Adams<TAB>JT0017898832423" — the importer
     * first, the waybill second, which is how a warehouse writes a list — was
     * read first-token-first, so the package was filed under "Adams" with the
     * waybill as its mark, and the batch died on the duplicate. The bulk door
     * now asks THIS method before trusting a word as a number, so the two doors
     * cannot disagree about what a courier number looks like.
     */
    public static function courierNumberIn(string $text): ?string
    {
        return (new self())->courierInCell($text)['tracking'] ?? null;
    }

    /** A courier number in this cell, if the cell is exactly one. */
    private function courierInCell(string $cell): ?array
    {
        foreach ($this->runs($cell) as $token) {
            $upper = strtoupper($token);
            foreach (self::COURIER_PATTERNS as $courier => $pattern) {
                if (preg_match($pattern, $upper)) {
                    return ['tracking' => $upper, 'reason' => 'courier:'.$courier];
                }
            }
        }

        return null;
    }

    /**
     * A number that is not a known courier's shape, but is still shaped like a
     * waybill: a long run of digits (ZTO, Yunda and Shentong all print 12–16),
     * or letters with a long run of digits in them.
     */
    private function looseTrackingInCell(string $cell): ?array
    {
        foreach ($this->runs($cell) as $token) {
            $upper = strtoupper($token);

            if ($this->isRejected($upper)) {
                continue;
            }

            // 12–16 digits on their own. (17+ is a container or an order number;
            // under 12 is a phone number, a price or a quantity.)
            if (preg_match('/^\d{12,16}$/', $upper)) {
                return ['tracking' => $upper, 'confidence' => 'high', 'reason' => 'numeric-12-16'];
            }

            // Letters and digits together, mostly digits: YT/SF shapes the
            // courier list does not know yet, or our own future labels.
            if (preg_match('/^[A-Z]{1,4}\d{9,16}$/', $upper) && ! $this->isRejected($upper)) {
                return ['tracking' => $upper, 'confidence' => 'high', 'reason' => 'prefixed-alnum'];
            }

            // A mixed internal code: a dozen digits with letters around them.
            $digits = preg_replace('/\D/', '', $upper) ?? '';
            $letters = preg_replace('/[^A-Z]/', '', $upper) ?? '';
            if (strlen($digits) >= 12 && strlen($letters) >= 2 && preg_match('/^[A-Z0-9][A-Z0-9\/\-]{11,}$/', $upper)) {
                return ['tracking' => $upper, 'confidence' => 'medium', 'reason' => 'mixed-code'];
            }
        }

        return null;
    }

    /**
     * Alphanumeric runs in a cell — the shapes a waybill number can wear.
     *
     * A supplier writes "单号：73722750131996" with no space, and a label prints
     * "SF5156109739137" against Chinese text. Splitting on whitespace alone
     * misses both, so the candidate pass reads runs of letters, digits and the
     * punctuation a number may legitimately carry.
     */
    private function runs(string $cell): array
    {
        preg_match_all('/[A-Za-z0-9][A-Za-z0-9\-\/()]*/', $cell, $matches);

        return array_values(array_filter(
            array_map(fn ($r) => trim($r, "-\/()"), $matches[0] ?? []),
            fn ($r) => $r !== ''
        ));
    }

    /** Tokens in a cell: whitespace, commas and semicolons separate them. */
    private function tokens(string $cell): array
    {
        $parts = preg_split('/[\s,;，；、|]+/u', $cell) ?: [];

        return array_values(array_filter(array_map(
            fn ($t) => $this->trimToken($t),
            $parts
        ), fn ($t) => $t !== ''));
    }

    /**
     * Trim a token without breaking a Chinese character.
     *
     * PHP's trim() removes BYTES, so a mask containing multi-byte punctuation
     * ("，", "：", "“") strips bytes out of the middle of a neighbouring
     * character: a supplier's name came back as "圆\u{FFFD}" the first time this
     * ran. ASCII is trimmed by byte; multi-byte punctuation is stripped by a
     * UTF-8-aware pattern. Brackets are deliberately kept — they are part of our
     * own mark form (GT(JOSHUA-TESHIE-005), DCL(AMA-ACCRA-021)).
     */
    private function trimToken(string $token): string
    {
        $token = trim($token, " \t\n\r:.,;-_[]{}\"'");

        return preg_replace(
            '/^[\s\x{3000}\x{FF0C}\x{3002}\x{FF1A}\x{FF1B}\x{FF01}\x{FF1F}\x{2026}\x{201C}\x{201D}\x{2018}\x{2019}\x{300A}\x{300B}]+'
            .'|[\s\x{3000}\x{FF0C}\x{3002}\x{FF1A}\x{FF1B}\x{FF01}\x{FF1F}\x{2026}\x{201C}\x{201D}\x{2018}\x{2019}\x{300A}\x{300B}]+$/u',
            '',
            $token
        ) ?? $token;
    }

    /** Something a person wrote that is emphatically not a tracking number. */
    private function isRejected(string $token): bool
    {
        foreach (self::REJECT_PATTERNS as $pattern) {
            if (preg_match($pattern, $token)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A number split by spaces as it was copied.
     *
     * Only accepts a run of 4–6 digit groups (the last may be shorter) that adds
     * up to a waybill-length number, so the dimensions 45×40×33 in the same line
     * cannot be joined into one.
     */
    /**
     * Does this line carry a number-shaped thing we could not place?
     *
     * Long enough to be a waybill, containing digits, and not one of the shapes
     * we already know to refuse (a phone, a date, a size, a price). This is what
     * makes a line worth a second look — and only this.
     */
    private function hasUnplacedNumber(string $line): bool
    {
        preg_match_all('/[A-Za-z0-9][A-Za-z0-9\-\/()]*/', $line, $matches);

        foreach ($matches[0] ?? [] as $run) {
            if (mb_strlen($run) < 8 || ! preg_match('/\d/', $run)) {
                continue;
            }
            if ($this->isRejected($run)) {
                continue;
            }

            return true;
        }

        return false;
    }

    private function joinedDigits(string $line): ?string
    {
        /* A date and a time are not a number that was split: "2026-08-22 10:23"
           joined into "202608221023" the first time this ran, which is twelve
           digits and looks exactly like a waybill. Take the date and the time
           out of the line before looking for a split number. */
        $line = preg_replace('/\d{4}[-\/.年]\d{1,2}[-\/.月]\d{1,2}日?/u', ' ', $line) ?? $line;
        $line = preg_replace('/\b(19|20)\d{6}\b/', ' ', $line) ?? $line;
        $line = preg_replace('/\d{1,2}:\d{2}(:\d{2})?/', ' ', $line) ?? $line;

        preg_match_all('/\d+/', $line, $matches);
        $groups = $matches[0] ?? [];
        if (count($groups) < 3) {
            return null;
        }

        for ($start = 0; $start < count($groups); $start++) {
            // A run starts on a group long enough to begin a waybill number.
            if (strlen($groups[$start]) < 4 || strlen($groups[$start]) > 6) {
                continue;
            }

            $joined = '';
            for ($i = $start; $i < count($groups); $i++) {
                $length = strlen($groups[$i]);
                $isFirst = $i === $start;

                // Leading groups are 4–6 digits; the run may end on a short
                // group, because a copy breaks wherever it breaks.
                if (! $isFirst && ! (($length >= 2 && $length <= 6))) {
                    break;
                }
                if (strlen($joined) + $length > 16) {
                    break;
                }

                $joined .= $groups[$i];
            }

            if (strlen($joined) >= 12 && ! $this->isRejected($joined)) {
                return $joined;
            }
        }

        return null;
    }

    /**
     * The mark for a row: our own mark shape, a customer code, or the words the
     * line carries beside the number.
     */
    private function markFrom(string $line, string $tracking, array $cells, ?int $trackingCell): ?string
    {
        // Gather the words this line offers, in reading order, leaving out the
        // column that held the number.
        $words = [];
        if (count($cells) > 1) {
            foreach ($cells as $index => $cell) {
                if ($index === $trackingCell) {
                    continue;
                }
                foreach ($this->tokens($cell) as $token) {
                    $words[] = $token;
                }
            }
        } else {
            $without = $tracking !== '' ? str_replace($tracking, ' ', $line) : $line;
            foreach ($this->tokens($without) as $token) {
                $words[] = $token;
            }
        }

        foreach ($words as $word) {
            if (strtoupper($word) === strtoupper($tracking) || $word === '') {
                continue;
            }
            if ($this->isNotAMark($word)) {
                continue;
            }

            $mark = $word;

            // A person's name can arrive split across two words ("John Doe",
            // "张 伟"). Join it only when the next word is another plain word.
            $next = $words[array_search($word, $words, true) + 1] ?? null;
            if ($next !== null
                && preg_match('/^[\p{L}][\p{L}\']*$/u', $word)
                && preg_match('/^[\p{L}][\p{L}\']*$/u', $next)
                && mb_strlen($mark.' '.$next) <= 30) {
                $mark = $mark.' '.$next;
            }

            return \Illuminate\Support\Str::limit($mark, 50, '');
        }

        return null;
    }

    /** Words that are on the line but are not the carton's mark. */
    private function isNotAMark(string $word): bool
    {
        // A sequence number, a quantity, a size, a phone, a price.
        if (preg_match('/^\d{1,6}$/', $word)) {
            return true;
        }
        if ($this->isRejected($word)) {
            return true;
        }
        // Another waybill number on the same line.
        if (preg_match('/^[A-Z]{0,4}\d{9,16}$/i', $word)) {
            return true;
        }
        // The courier's own name, written before the number on Chinese lists.
        $couriers = ['圆通', '中通', '申通', '韵达', '顺丰', '极兔', '邮政', '百世', '天天', '德邦', '京东',
            'yto', 'zto', 'sto', 'sf', 'yunda', 'j&t', 'jt', 'ems', 'jd'];
        if (in_array(mb_strtolower($word), $couriers, true)) {
            return true;
        }
        // Column headings that survived the header check.
        if (in_array(mb_strtolower($word), self::HEADER_WORDS, true)) {
            return true;
        }

        return false;
    }

    private function matchCustomer(Collection $customers, string $mark, $company)
    {
        $mark = trim($mark);
        if ($mark === '') {
            return null;
        }

        return $customers->first(fn ($customer) =>
            (method_exists($customer, 'matchesShippingMark') && $customer->matchesShippingMark($mark, $company))
            || strcasecmp((string) $customer->customer_code, $mark) === 0
            || strcasecmp((string) $customer->name, $mark) === 0
            || \Illuminate\Support\Str::contains(\Illuminate\Support\Str::lower((string) $customer->name), \Illuminate\Support\Str::lower($mark))
        );
    }

    /** Would a receiving desk accept this as a waybill number? */
    private function isPlausibleTracking(string $tracking): bool
    {
        if ($tracking === '') {
            return false;
        }

        $length = mb_strlen($tracking);
        if ($length < 8 || $length > 35) {
            return false;
        }
        if ($this->isRejected($tracking)) {
            return false;
        }
        if (preg_match_all('/\d/', $tracking) < 6) {
            return false;
        }

        return true;
    }
}
