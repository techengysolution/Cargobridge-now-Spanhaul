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

# Copy that stays English on purpose (brand names, keyboard keys, sample data).
# The file records the reason for every line; see its header.
KEEP_FILE = ROOT / 'deploy' / 'i18n-keep-english.txt'

# "Translated" written into the value, e.g. `Send bill（已翻译）` — an entry that
# has Chinese in it and still shows English to the reader.
PLACEHOLDER = re.compile(r'（已翻译）|（待译）|TODO|FIXME')


def english_remains(value: str, english: str) -> bool:
    """True when the value still carries the English sentence it translates,
    allowing for the punctuation and length differences of a real translation."""
    stripped = value.strip()
    if stripped == english.strip():
        return True
    # a run of five or more English words straight from the source is a leak,
    # not a loanword ("Paystack" or "Spanhaul" alone is fine)
    words = [w for w in re.findall(r"[A-Za-z][A-Za-z'’.-]*", english) if len(w) > 2]
    if len(words) < 5:
        return False
    runs = re.findall(r"[A-Za-z][A-Za-z'’.,-]*(?:\s+[A-Za-z][A-Za-z'’.,-]*){4,}", stripped)
    return any(run.strip(' .,') in english for run in runs)


def kept_in_english() -> set:
    if not KEEP_FILE.exists():
        return set()
    lines = KEEP_FILE.read_text(encoding='utf-8').splitlines()
    return {line.split('#')[0].strip() for line in lines if line.split('#')[0].strip()}


def slug(text: str) -> str:
    return re.sub(r'[^a-z0-9]+', '_', text.lower()).strip('_')[:56] or 'x'


def call_sites():
    for base in SCAN:
        for path in (ROOT / base).rglob('*.jsx'):
            for match in CALL.finditer(path.read_text(encoding='utf-8')):
                text = match.group(1) or match.group(2)
                yield path.relative_to(ROOT).as_posix(), text


def keyed_sites():
    """t('dotted.key', params, 'English fallback') across the front-end."""
    zh = json.loads((ROOT / 'lang/zh.json').read_text(encoding='utf-8'))
    keep = kept_in_english()
    pattern = re.compile(
        r"\b(?:t|tu|trans)\(\s*'([a-z][A-Za-z0-9_.]*\.[A-Za-z0-9_.]+)'"
        r"\s*(?:,\s*[^,()]*)?"
        r"(?:,\s*(?:'((?:[^'\\]|\\.)*)'|\"((?:[^\"\\]|\\.)*)\"))?"
    )
    found, missing = {}, []
    for path in sorted((ROOT / 'resources/js').rglob('*.jsx')):
        source = path.relative_to(ROOT / 'resources/js').as_posix()
        for match in pattern.finditer(path.read_text(encoding='utf-8')):
            key = match.group(1)
            english = (match.group(2) or match.group(3) or '').replace("\\'", "'").replace('\\"', '"')
            found.setdefault(key, english)
            if english.strip() and english.strip() in keep:
                continue
            value = zh.get(key)
            if (not isinstance(value, str) or not HAN.search(value)
                    or PLACEHOLDER.search(value) or english_remains(value, english)):
                missing.append((key, english, source))
    return found, sorted(set(missing))


def main() -> int:
    zh = json.loads((ROOT / 'lang/zh.json').read_text(encoding='utf-8'))
    en = json.loads((ROOT / 'lang/en.json').read_text(encoding='utf-8'))

    keep = kept_in_english()
    seen, missing, duplicated, kept = {}, [], [k for k in en if k.startswith('ui.')], []
    for source, text in call_sites():
        key = f'ui.{slug(text)}'
        seen.setdefault(key, text)
        if text.strip() in keep:
            kept.append((source, text, key))
            continue
        value = zh.get(key)
        # Three ways a key fails to be translated: no entry, an entry with no
        # Chinese at all, or an entry that is a placeholder / the English back
        # again. The last two were shipped once — the page looked translated in
        # the dictionary and rendered English to the reader.
        if (not isinstance(value, str) or not HAN.search(value)
                or PLACEHOLDER.search(value) or english_remains(value, text)):
            missing.append((source, text, key))

    print(f'{len(seen)} ui keys referenced from {len(list(call_sites()))} call sites')
    if duplicated:
        print(f'  ! {len(duplicated)} ui.* keys duplicated in en.json (they only bloat the bundle)')
    for source, text, key in sorted(set((s, t, k) for s, t, k in missing)):
        print(f'  missing Chinese  {key}  <- {text!r}  ({source})')
    # Keyed copy — t('tracking.submit', null, 'Track package') — carries its
    # English in the fallback and its translation under the dotted key itself.
    # The ui.* pass above cannot see it, and 113 of these were missing.
    keyed, keyed_missing = keyed_sites()
    for key, english, source in keyed_missing:
        print(f'  missing Chinese  {key}  <- {english!r}  ({source})')
    if keyed:
        print(f'{len(keyed)} keyed strings referenced by name '
              f'({"all translated" if not keyed_missing else f"{len(keyed_missing)} untranslated"})')

    if kept:
        across = sorted({t.strip() for _, t, _ in kept})
        print(f'  kept in English by policy: {len(across)} — ' + ' · '.join(across))

    if '--stubs' in sys.argv:
        print('\n# paste into deploy/i18n-ui-map.py and translate:')
        for _, text, _ in sorted({(s, t, k) for s, t, k in missing}):
            print(f' {text!r}: "",')

    return 1 if (missing or duplicated) else 0


if __name__ == '__main__':
    raise SystemExit(main())
