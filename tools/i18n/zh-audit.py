#!/usr/bin/env python3
"""Audit lang/zh.json for values that are not really Chinese.

The 25 Sep translation sweep found 207 `ui.*` values that were the English copy
with "（已翻译）" appended — the character test in every other guard passed because
the marker itself contains Han characters, so the pages looked "covered" while
still rendering English. This audit is the gate that catches that class:

  1. marker text (已翻译 / 待翻译 / TODO / translated) anywhere in a value
  2. no Han character at all, outside the brand/identifier allowlist
  3. Han present but the value is still English-dominant (few Han, many Latin words)
  4. value identical to the English dictionary entry for the same key

Run from the repo root:  python3 tools/i18n/zh-audit.py
Exit code 1 when anything is reported, so it can gate a deploy.
"""

import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parents[2]
ZH = ROOT / 'lang' / 'zh.json'
EN = ROOT / 'lang' / 'en.json'

HAN = re.compile(r'[\u3400-\u4dbf\u4e00-\u9fff\uf900-\ufaff]')
MARKER = re.compile(r'已翻译|待翻译|translated|TODO|TBD|FIXME', re.I)
LATIN_WORD = re.compile(r'[A-Za-z]{3,}')

# Copy that is deliberately left as written: brand names, technical field names
# and sample identifiers. Keep in step with the same list in tools/i18n/scan.mjs
# and deploy/i18n-ui-coverage.py.
KEEP_AS_IS = {
    'ui.2026_spanhaul',
    'ui.techengy_solutions',
    'ui.dcl', 'ui.dcl_ama_accra_021', 'ui.cons',
    'ui.cgh_260831_001', 'ui.cn000', 'ui.cn000000000893472502',
    'ui.sph_ak_1042', 'ui.yt1234567890123', 'ui.yt7939342259138', 'ui.yt893472501cn',
    'ui.ctrl_k', 'ui.ai',
    # Latin words that are the product name itself in the Chinese interface.
    'ui.whatsapp', 'ui.sms', 'ui.sms_enabled', 'ui.whatsapp_enabled',
    'ui.whatsapp_cloud_api',        # the product's own name
    'ui.title_spanhaul',            # a page-title template: ":title｜Spanhaul"

    'tracking.share_whatsapp', 'login.copyright', 'portal.copyright',
    # A server path with one Chinese conjunction; nothing to translate.
    'ui.home_user_backups_or_backup',
}

# Product, carrier and place names that legitimately appear inside translated
# copy; they are not evidence that a value is untranslated English.
ALLOWED_LATIN = re.compile(
    r'^(spanhaul|techengy|paystack|whatsapp|sms|icums|cbm|usd|ghs|pin|otp|api|eta|'
    r'csv|pdf|https?|meta|waba|graph|dcl|cgh|excel|yunda|accra|ghana|china|tema|'
    r'kumasi|guangzhou|yiwu|shenzhen|cons|sph|id|ids|status|mode|test|live|draft|'
    r'air|sea|fj|wch|wdh|o2o|b2b|no|op|sms)$', re.I)


def main() -> int:
    zh = json.loads(ZH.read_text(encoding='utf-8'))
    en = json.loads(EN.read_text(encoding='utf-8')) if EN.exists() else {}
    findings = []

    for key, value in zh.items():
        if not isinstance(value, str):
            findings.append((key, 'not a string', repr(value)))
            continue
        if MARKER.search(value):
            findings.append((key, 'carries a translation marker', value[:70]))
            continue
        if key in KEEP_AS_IS:
            continue
        han = len(HAN.findall(value))
        if han == 0:
            findings.append((key, 'no Chinese characters', value[:70]))
            continue
        # ":value1" and ":count" are parameters, not English words.
        stripped = re.sub(r':[A-Za-z_][A-Za-z0-9_]*', ' ', value)
        words = [w for w in LATIN_WORD.findall(stripped) if not ALLOWED_LATIN.match(w)]
        if han < 3 and len(words) >= 4:
            findings.append((key, 'English-dominant', value[:70]))
            continue
        if key in en and en[key] == value:
            findings.append((key, 'identical to the English value', value[:70]))

    print(f'{ZH.name}: {len(zh)} keys checked')
    if not findings:
        print('  no untranslated or placeholder values')
        return 0

    print(f'  {len(findings)} value(s) need attention:')
    width = max(len(k) for k, _, _ in findings)
    for key, why, sample in sorted(findings):
        print(f'    {key:<{width}}  {why:<28} {sample!r}')
    return 1


if __name__ == '__main__':
    sys.exit(main())
