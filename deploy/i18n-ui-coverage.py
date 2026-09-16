#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Check that every tu('…') / tu("…") call site has a Chinese entry.

    python3 deploy/i18n-ui-coverage.py            # report
    python3 deploy/i18n-ui-coverage.py --stubs    # emit paste-ready MAP lines

Why this exists: staff screens were converted by wrapping their English copy in
tu(), which keys off a slug of that string (ui.welcome_back). Nothing at runtime
fails when a label is missing from lang/zh.json — the screen just keeps showing
English, which is exactly the bug the owner reported on 16 Sep. This walks the
call sites so "converted but untranslated" cannot hide.

The slug rule here MUST stay identical to uiSlug() in
resources/js/Hooks/useI18n.js and to the guard in preview/render-check.mjs.

Adding a language: copy lang/zh.json's `ui.*` block to lang/<code>.json and
translate the values; the English never needs entries because the component's
inline copy IS the English.
"""
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
SCAN = ['resources/js']
CALL = re.compile(r"""tu\(\s*'((?:[^'\\]|\\.)+)'|tu\(\s*"((?:[^"\\]|\\.)+)\"""")
# CJK ideographs (BMP + ext A). A value with no Han character here is either
# untranslated or an English copy-paste — either way the screen would lie.
HAN = re.compile(r'[\u3400-\u4dbf\u4e00-\u9fff\uf900-\ufaff]')


def slug(text: str) -> str:
    return re.sub(r'[^a-z0-9]+', '_', text.lower()).strip('_')[:56] or 'x'


def call_sites():
    for base in SCAN:
        for path in (ROOT / base).rglob('*.jsx'):
            for match in CALL.finditer(path.read_text(encoding='utf-8')):
                text = match.group(1) or match.group(2)
                yield path.relative_to(ROOT).as_posix(), text


def main() -> int:
    zh = json.loads((ROOT / 'lang/zh.json').read_text(encoding='utf-8'))
    en = json.loads((ROOT / 'lang/en.json').read_text(encoding='utf-8'))

    seen, missing, duplicated = {}, [], [k for k in en if k.startswith('ui.')]
    for source, text in call_sites():
        key = f'ui.{slug(text)}'
        seen.setdefault(key, text)
        value = zh.get(key)
        if not isinstance(value, str) or not HAN.search(value):
            missing.append((source, text, key))

    print(f'{len(seen)} ui keys referenced from {len(list(call_sites()))} call sites')
    if duplicated:
        print(f'  ! {len(duplicated)} ui.* keys duplicated in en.json (they only bloat the bundle)')
    for source, text, key in sorted(set((s, t, k) for s, t, k in missing)):
        print(f'  missing Chinese  {key}  <- {text!r}  ({source})')

    if '--stubs' in sys.argv:
        print('\n# paste into deploy/i18n-ui-map.py and translate:')
        for _, text, _ in sorted({(s, t, k) for s, t, k in missing}):
            print(f' {text!r}: "",')

    return 1 if (missing or duplicated) else 0


if __name__ == '__main__':
    raise SystemExit(main())
