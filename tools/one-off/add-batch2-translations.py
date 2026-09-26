#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Add the Importer portal Batch 2 + 3 translations (owner's items D–I, 26 Sep 2026).

    python3 tools/one-off/add-batch2-translations.py

Why a script rather than editing lang/zh.json by hand: the file is 3,300+ keys
of hand-formatted JSON (four-space indent, one key per line). Re-serialising it
with json.dump would rewrite every line of the file and bury the change, so this
appends the new entries as text just before the closing brace, exactly the shape
the rest of the file already has.

Idempotent: a key that is already present is left alone, so running it twice
changes nothing. English (lang/en.json) only takes the keys the PHP
notification service reads through the translator — every other string's English
lives in the component that shows it.
"""
import json
import pathlib
import re

ROOT = pathlib.Path(__file__).resolve().parents[2]

# ── what the importer sees, keyed the way useI18n keys a tu('…') call site ──
UI = {
    # Customer/Documents.jsx — statements, receipts and the supplier card (item D + H)
    'ui.documents_receipts': '单据与收据',
    'ui.your_account_with_each_shipping_company_and_every_piece_': '您与每家货运公司的往来账目，以及配套的每一份单据。选好时间段后打印或下载即可——不必再向办公室索取。',
    'ui.choose_a_period': '选择时间段',
    'ui.leave_both_fields_empty_for_the_whole_history_anything_t': '两个日期都留空即为全部历史。早于所选期间的款项会作为上期结转余额显示，对账单依然能对上。',
    'ui.from': '从',
    'ui.show_this_period': '显示这段时间',
    'ui.last_month': '上个月',
    'ui.last_3_months': '最近 3 个月',
    'ui.last_12_months': '最近 12 个月',
    'ui.everything': '全部',
    'ui.which_shipping_company': '选择哪家货运公司',
    'ui.print_or_download': '打印或下载',
    'ui.a_printable_page_opens_in_a_new_tab_use_your_browser_s_p': '打印页面会在新标签页打开——用浏览器的打印功能即可保存为 PDF。',
    'ui.account_statement_print': '对账单（打印）',
    'ui.account_statement_spreadsheet': '对账单（表格文件）',
    'ui.every_bill_and_payment_in_this_period_with_the_running_b': '本期间内的每一笔账单与付款，附逐笔余额。',
    'ui.the_same_lines_as_a_csv_file_your_accountant_can_open': '同样的明细，导出为会计可打开的 CSV 文件。',
    'ui.payment_receipts_print': '付款收据（打印）',
    'ui.payment_receipts_spreadsheet': '付款收据（表格文件）',
    'ui.every_payment_in_this_period_on_one_sheet_in_date_order': '本期间内的全部付款按日期列在一页上。',
    'ui.the_same_payments_as_a_csv_file': '同样的付款明细，导出为 CSV 文件。',
    'ui.card_for_your_supplier': '给供应商的卡片',
    'ui.your_shipping_mark_the_china_address_and_the_phone_numbe': '您的唛头、中国仓库地址和电话，都在一页上。',
    'ui.statement': '对账单',
    'ui.the_whole_history_on_this_account': '本账户的全部历史记录。',
    'ui.nothing_in_this_period': '本期间没有记录',
    'ui.try_a_wider_period_or_leave_the_dates_empty_to_see_every': '换一个更长的时间段，或把日期留空查看全部。',
    'ui.balance_brought_forward': '上期结转余额',
    'ui.everything_before_this_period': '本期间之前的全部记录',
    'ui.closing_balance': '期末余额',
    'ui.payments_in_this_period': '本期间的付款',
    'ui.each_payment_keeps_the_reference_its_own_receipt_carries': '每笔付款都保留各自收据上的编号，所以这里的每一行和那张收据是同一份记录。',
    'ui.no_payments_in_this_period': '本期间没有付款',
    'ui.payments_appear_here_once_they_have_settled': '款项到账后才会出现在这里。',
    'ui.payment_on_account': '账户付款',

    # Customer/Estimates.jsx — the duty-and-fee estimate (item G)
    'ui.what_it_will_cost_to_land': '到岸要花多少钱',
    'ui.work_out_the_freight_and_the_duties_on_a_carton_before_y': '买货之前先算清一个纸箱的运费和关税。所有数字都来自货运公司公布的费率，这里没有任何猜测。',
    'ui.your_carton': '您的纸箱',
    'ui.fill_in_what_you_know_volume_in_cubic_metres_cbm_weight_': '填入您已知的信息：体积（立方米 CBM）、重量（公斤），以及货物的货款。',
    'ui.sea_freight_per_cbm': '海运运费，每立方米',
    'ui.air_freight_per_kg': '空运运费，每公斤',
    'ui.a_cubic_metre_is_about_35_cubic_feet': '一立方米约等于 35 立方英尺。',
    'ui.leave_empty_if_you_only_know_the_size': '只知道体积可以留空。',
    'ui.what_the_goods_cost': '货款金额',
    'ui.the_supplier_s_price_before_shipping': '供应商的报价，不含运费。',
    'ui.in_which_currency': '使用哪种货币',
    'ui.ghana_cedis_ghs': '加纳塞地（GHS）',
    'ui.us_dollars_usd': '美元（USD）',
    'ui.what_to_plan_for': '需要准备的费用',
    'ui.freight_is_charged_on_the_higher_of_the_volume_weight_an': '运费按体积重量与实际重量中较高者计算。关税按货值加运费的总额乘以百分比，与海关的计征方式一致。',
    'ui.plan_for': '需准备',
    'ui.freight': '运费',
    'ui.duties_and_levies': '关税与税费',
    'ui.not_enough_published_rates_yet': '公布的费率还不够',
    'ui.ask_your_shipping_company_to_publish_the_missing_rates_i': '请让货运公司在设置里补上缺少的费率，这项估算就会自动算出结果。我们不会替您猜一个费率。',
    'ui.charged_on': '按此计费',
    'ui.the_volume': '体积',
    'ui.the_weight': '重量',
    'ui.rate_not_published_yet': '费率尚未公布',
    'ui.not_charged_on_sea_is_priced_by_volume': '不计入计费——海运按体积计费',
    'ui.percentages_not_published_yet': '百分比尚未公布',
    'ui.value_the_duties_are_worked_out_on': '计征关税的货值',
    'ui.plan_for_in_cedis': '预计需准备（塞地）',
    'ui.rates_missing': '缺少费率',
    'ui.cedi_rate_used': '使用的汇率：',
    'ui.rates_published': '费率发布于',
    'ui.print_or_save_this_estimate': '打印或保存这份估算',
    'ui.something_look_wrong_ask_the_office': '哪里不对？问一下办公室',
    'ui.this_is_a_planning_figure_not_a_bill_customs_assesses_du': '这是预算参考，不是账单。海关在港口按其自身核定的价值计征关税，最终以货运公司开具的账单为准。',

    # Customer/Problems.jsx — the thread, and how we reach them (items E + F)
    'ui.help_replies': '求助与回复',
    'ui.everything_you_have_reported_to_your_shipping_company_wi': '您向货运公司反映过的每一件事，答复都放在同一处。可以直接在这里回复，内容会留在这条报告里。',
    'ui.nothing_reported_yet': '还没有提交过报告',
    'ui.when_something_is_wrong_with_a_carton_a_bill_or_a_delive': '纸箱、账单或提货出了问题时，提交报告，办公室会在这里答复您。',
    'ui.go_to_my_shipments': '回到我的货件',
    'ui.read_the_conversation': '查看对话',
    'ui.office': '办公室',
    'ui.closed': '已关闭',
    'ui.add_to_this_report': '补充这条报告',
    'ui.still_not_right_reply_and_it_reopens': '还有问题？回复后报告会重新打开',
    'ui.send': '发送',
    'ui.this_is_sorted_thank_you': '已经解决了，谢谢',
    'ui.how_we_reach_you': '我们如何联系您',
    'ui.choose_per_kind_of_message_a_text_message_a_message_insi': '按消息类别选择：短信、站内消息，或两者都要。某一类保持不动，就沿用货运公司的设置。',
    'ui.your_choice': '您的选择',
    'ui.following_your_shipping_company': '沿用货运公司的设置：',
    'ui.save_my_choices': '保存我的选择',

    # Problems/Index.jsx — the office's queue (item E, office side)
    'ui.importer_questions': '客户问题',
    'ui.problems_importers_reported_with_the_answer_in_the_same_': '客户提交的问题，答复就在同一条记录里。答复后客户会立刻收到通知——短信、站内消息或两者，按他们自己的选择。',
    'ui.waiting_on_us': '等待我们处理',
    'ui.answered': '已答复',
    'ui.nothing_here_when_an_importer_reports_a_problem_it_lands': '这里还没有内容。客户提交问题后会出现在此列表，全公司都能看到。',
    'ui.newer': '更新',
    'ui.older': '更早',
    'ui.reopen': '重新打开',
    'ui.answer_the_importer': '答复客户',
    'ui.answer_and_close_it_this_resolves_the_report': '答复并关闭——视为该问题已解决',
    'ui.send_answer': '发送答复',
    'ui.close_without_a_message': '不留言直接关闭',
}

# ── keys the portal chrome reads by name (t('portal.…')) ───────────────────
PORTAL = {
    'portal.help_replies': '求助与回复',
    'portal.documents': '单据与收据',
    'portal.estimates': '到岸费用估算',
    'portal.report_problem': '报告问题',
    'staff.nav.problems': '客户问题',
}

# ── messages the notification service sends (read by PHP, en + zh) ────────
NOTIFICATIONS_EN = {
    'notifications.problem.reply': 'Hello :name, your shipping team has answered your report ":subject". Read the whole conversation here: :link',
    'notifications.problem.sms_reply': 'Your shipping team answered your report ":subject": :snippet Reply in your portal: :link',
}
NOTIFICATIONS_ZH = {
    'notifications.problem.reply': '您好 :name，货运公司已答复您的问题「:subject」。完整对话请查看：:link',
    'notifications.problem.sms_reply': '货运公司已答复「:subject」：:snippet 在门户中回复：:link',
}


def append_entries(path: pathlib.Path, entries: dict) -> int:
    """Insert entries before the file's final brace, keeping its formatting."""
    raw = path.read_text(encoding='utf-8')
    existing = json.loads(raw)
    added = {key: value for key, value in entries.items() if key not in existing}
    if not added:
        return 0

    lines = []
    for key, value in added.items():
        # json.dumps for the value only: it escapes exactly what JSON needs
        # (quotes, backslashes) and leaves the Chinese characters as themselves,
        # which is how the rest of this file is written.
        lines.append('    %s: %s' % (json.dumps(key, ensure_ascii=False), json.dumps(value, ensure_ascii=False)))

    body = raw.rstrip()
    assert body.endswith('}'), f'{path} does not end in a brace'
    body = body[:-1].rstrip()
    # The previous last entry has no trailing comma; give it one, then append.
    payload = ',\n' + ',\n'.join(lines) + '\n}\n'
    path.write_text(body + payload, encoding='utf-8')

    re_check = json.loads(path.read_text(encoding='utf-8'))
    assert all(key in re_check for key in added), 'append lost an entry'
    return len(added)


def main() -> None:
    zh = ROOT / 'lang/zh.json'
    en = ROOT / 'lang/en.json'
    added_zh = append_entries(zh, {**UI, **PORTAL, **NOTIFICATIONS_ZH})
    added_en = append_entries(en, NOTIFICATIONS_EN)
    print(f'{added_zh} Chinese entries added to {zh.relative_to(ROOT)}')
    print(f'{added_en} English entries added to {en.relative_to(ROOT)} (notification copy PHP reads)')


if __name__ == '__main__':
    main()
