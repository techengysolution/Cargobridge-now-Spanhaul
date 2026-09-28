<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PackingListParser;
use Tests\TestCase;

/**
 * The pasted list, as it actually arrives.
 *
 * Every case below is a shape this warehouse receives: a WeChat message copied
 * whole, a spreadsheet column dragged out of Excel, a Chinese supplier's list,
 * a notebook line. The numbers are the real ones off the owner's photographs
 * (73722750131996, 79026892298094, 8141301097411, SF5156109739137) and the
 * marks are the app's own printed forms (GT(JOSHUA-TESHIE-005),
 * DCL(AMA-ACCRA-021), C-0042) plus the routing codes printed beside them
 * (190-190-J03-009) which are NOT tracking numbers.
 *
 * The rule these tests exist to hold: a number the desk would trust must come
 * out, and a number that would file a package wrongly must not. A row the rules
 * are unsure of stays empty and is marked for a second look — it is never
 * invented.
 */
class PackingListParserTest extends TestCase
{
    private function parse(string $raw)
    {
        return (new PackingListParser())->parse($raw);
    }

    private function trackings(string $raw): array
    {
        return $this->parse($raw)->pluck('tracking')->all();
    }

    public function test_a_whatsapp_export_gives_the_numbers_and_not_the_timestamps(): void
    {
        $paste = <<<'TXT'
        [10:23, 28/09/2026] 张伟: 73722750131996
        [10:24, 28/09/2026] 张伟: 79026892298094
        ‎[10:25, 28/09/2026] 张伟: ‎image omitted
        [10:26, 28/09/2026] Sara: okay noted, sending tomorrow
        10:31 - 李明: SF5156109739137
        TXT;

        $this->assertSame(
            ['73722750131996', '79026892298094', 'SF5156109739137'],
            $this->trackings($paste)
        );
    }

    public function test_a_chinese_supplier_list_keeps_the_number_and_the_name(): void
    {
        $paste = <<<'TXT'
        圆通 73722750131996 张伟 13800138000 45×40×33 吊扇除尘
        韵达 79026892298094 李明
        TXT;

        $rows = $this->parse($paste);

        $this->assertSame(['73722750131996', '79026892298094'], $rows->pluck('tracking')->all());
        $this->assertStringContainsString('张伟', (string) $rows[0]['mark']);
        // The phone number and the handwritten size are not tracking numbers.
        $this->assertNotContains('13800138000', $rows->pluck('tracking')->all());
    }

    public function test_a_spreadsheet_copy_reads_whichever_column_holds_the_number(): void
    {
        $paste = "序号\t客户\t快递单号\t数量\n"
            ."1\tDCL(AMA-ACCRA-021)\t8141301097411\t2\n"
            ."2\tC-0042\t73722750131996\t1\n";

        $rows = $this->parse($paste);

        $this->assertSame(['8141301097411', '73722750131996'], $rows->pluck('tracking')->all());
        $this->assertSame('DCL(AMA-ACCRA-021)', $rows[0]['mark']);
        $this->assertSame('C-0042', $rows[1]['mark']);
        $this->assertSame(['high', 'high'], $rows->pluck('confidence')->all());
    }

    public function test_a_mark_written_before_the_number_is_read_as_the_mark(): void
    {
        $paste = "GT(JOSHUA-TESHIE-005) 73722750131996\n"
            ."DCL(AMA-ACCRA-021) 79026892298094\n";

        $rows = $this->parse($paste);

        $this->assertSame(['73722750131996', '79026892298094'], $rows->pluck('tracking')->all());
        $this->assertSame('GT(JOSHUA-TESHIE-005)', $rows[0]['mark']);
        $this->assertSame('DCL(AMA-ACCRA-021)', $rows[1]['mark']);
    }

    public function test_a_number_split_by_spaces_when_it_was_copied_is_put_back_together(): void
    {
        $paste = "7390 1234 5678 90\n"
            ."45 40 33\n"                                  // dimensions, not a number
            ."SF 5156 1097 3913 7\n";                     // split, with a prefix

        $rows = $this->parse($paste);

        $this->assertSame('73901234567890', $rows[0]['tracking']);
        $this->assertSame('medium', $rows[0]['confidence']);
        $this->assertSame('split-digits', $rows[0]['reason']);
        // The size line yields nothing at all, and no row invents 454033.
        $this->assertNotContains('454033', $rows->pluck('tracking')->all());
    }

    public function test_the_numbers_that_are_not_tracking_numbers_are_refused(): void
    {
        $paste = <<<'TXT'
        190-190-J03-009 101-K6 A007
        手机 13800138000 17372386035
        +233 24 000 8001
        2026-08-22 10:23
        45×40×33 12.5kg 3件
        ¥1,280.00 合计 1280元
        TXT;

        $this->assertSame([], $this->trackings($paste));
    }

    public function test_a_number_that_appears_twice_is_one_package_and_is_counted(): void
    {
        $paste = <<<'TXT'
        73722750131996 张伟
        79026892298094 李明
        73722750131996 张伟
        TXT;

        $rows = $this->parse($paste);

        $this->assertSame(['73722750131996', '79026892298094'], $rows->pluck('tracking')->all());
        $this->assertSame(1, $rows[0]['duplicate_count']);
        $this->assertSame(0, $rows[1]['duplicate_count']);
    }

    public function test_a_heading_row_is_not_a_package(): void
    {
        $paste = "快递单号 客户 数量\n"
            ."Tracking Number\tCustomer\tQty\n"
            ."73722750131996 张伟\n";

        $this->assertSame(['73722750131996'], $this->trackings($paste));
    }

    public function test_full_width_digits_from_a_chinese_keyboard_are_read(): void
    {
        $paste = "单号：７３７２２７５０１３１９９６ 张伟\n";

        $rows = $this->parse($paste);

        $this->assertSame(['73722750131996'], $rows->pluck('tracking')->all());
    }

    public function test_a_line_carrying_a_number_we_cannot_place_is_set_aside_for_a_look(): void
    {
        // Nineteen digits: longer than any waybill shape we know, so it is not
        // read — and not thrown away either. Somebody should look at this line.
        $paste = "菜鸟 6212345678901234567 张伟\n";

        $rows = $this->parse($paste);

        $this->assertCount(1, $rows);
        $this->assertSame('', $rows[0]['tracking']);
        $this->assertSame('low', $rows[0]['confidence']);
        $this->assertTrue($rows[0]['needs_model']);
        $this->assertFalse($rows[0]['is_valid_tracking']);
    }

    public function test_chat_with_a_quantity_in_it_is_not_a_row_to_check(): void
    {
        // "roughly 5 cartons" is a sentence, not a package. A preview full of
        // these is a preview nobody reads.
        $this->assertSame([], $this->trackings("小王 说他明天把货送过来 大概5箱\n"));
    }

    public function test_a_confident_row_is_never_sent_anywhere_else(): void
    {
        $paste = "73722750131996 张伟\n"
            ."SF5156109739137 DCL(AMA-ACCRA-021)\n";

        $rows = $this->parse($paste);

        $this->assertSame([false, false], $rows->pluck('needs_model')->all());
        $this->assertSame(['high', 'high'], $rows->pluck('confidence')->all());
    }

    public function test_the_routing_code_on_a_carton_is_not_filed_as_a_tracking_number(): void
    {
        // Both of these are printed on the owner's cartons, beside the waybill.
        $paste = "101-K6 A007 8141301097411\n"
            ."190-190-J03-009 SF5156109739137\n";

        $this->assertSame(['8141301097411', 'SF5156109739137'], $this->trackings($paste));
    }

    public function test_a_realistic_mix_comes_out_clean(): void
    {
        $paste = <<<'TXT'
        [09:15, 27/09/2026] 阿彪: 以下今天发
        [09:15, 27/09/2026] 阿彪: 1. 73722750131996 张伟 2件
        [09:16, 27/09/2026] 阿彪: 2. 79026892298094 李明 1件
        [09:16, 27/09/2026] 阿彪: 3. 8141301097411 王芳 3件
        序号	客户	快递单号
        GT(JOSHUA-TESHIE-005)	73722750131996
        合计 6件
        TXT;

        $rows = $this->parse($paste);

        $this->assertSame(['73722750131996', '79026892298094', '8141301097411'], $rows->pluck('tracking')->all());
        $this->assertSame(['high', 'high', 'high'], $rows->pluck('confidence')->all());
        // The heading row and the total are gone; the repeat is counted, not repeated.
        $this->assertSame(1, $rows[0]['duplicate_count']);
        $this->assertSame(0, $rows->where('needs_model', true)->count());
    }
}
