#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Build the Chinese interface's own typeface, out of the Chinese copy that ships in it.

    python3 tools/one-off/make-cjk-font.py --source /tmp/NotoSansSC-VF.ttf
    python3 tools/one-off/make-cjk-font.py --check          # verify, write nothing

Writes:

    resources/fonts/SpanhaulCJK-400.woff2     the regular face
    resources/fonts/SpanhaulCJK-700.woff2     the bold face
    resources/fonts/spanhaul-cjk-charset.txt  every character those two files cover
    public/fonts/OFL-NotoSansSC.txt           the licence, beside the other shipped fonts

They live in resources/ (not public/) so Vite fingerprints them: regenerating the font
changes the URL, and a phone that cached the old file is given the new one. The trade is
that only the app's own stylesheet can reference them — app.css is loaded on every page of
every host, so that is enough. A static surface outside this build should copy the pair, and
the licence is already where it would look for it.

WHY THIS EXISTS
---------------
`lang/zh.json` is a complete translation (3,460 keys) and the Chinese interface is the
one the Guangzhou warehouse team reads all day. Until now the Chinese was drawn in
whatever face the device happened to pick: the self-hosted IBM Plex files carry Latin
only, so every Han character fell through to the system font — a different typeface on
every phone, at a weight nobody chose, sitting beside Plex's Latin in the same sentence
(a tracking number in a Chinese line is the everyday case).

WHY IT IS A SUBSET AND NOT "JUST ADD NOTO SANS SC"
--------------------------------------------------
The full font is **17.7 MB per weight**. This product's Chinese copy uses **931 distinct
characters** — the whole vocabulary of the interface — and those 931 characters are
about 2% of the font. Subsetting is what makes self-hosting possible at all: the two
files below are ~150 KB together, and `unicode-range` means a browser only fetches them
when Chinese text is actually on the page. An English-only visitor downloads nothing.

Characters that are NOT in the subset (a company's own name in Chinese, a description
typed by a supplier) still render — the browser falls through to the system font for
those glyphs, exactly as it does today. The subset makes the *interface* consistent; it
never hides anybody's data.

DRIFT — THE ONE THING TO KNOW
-----------------------------
Chinese copy grows. When a new string introduces a character this subset has never seen,
that glyph would silently fall back to the system font. `tests/Feature/ChineseFontTest.php`
walks every value in `lang/zh.json` against `spanhaul-cjk-charset.txt` and fails with the
missing characters; the fix is to re-run this script and rebuild. That test is the reason
the charset file is committed next to the fonts instead of being computed on the fly:
the check must work on a machine with no network and no Python font libraries.

Font: Noto Sans SC (Google Fonts), SIL Open Font License 1.1 — licence text alongside the
files in `public/fonts/OFL-NotoSansSC.txt`, the same licence family as the Plex faces.
"""

from __future__ import annotations

import argparse
import collections
import pathlib
import re
import sys
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parents[2]

SOURCE_URL = 'https://github.com/google/fonts/raw/main/ofl/notosanssc/NotoSansSC%5Bwght%5D.ttf'
LICENCE_URL = 'https://raw.githubusercontent.com/google/fonts/main/ofl/notosanssc/OFL.txt'

WEIGHTS = (400, 700)

# Han (all planes a name or a sentence can use) plus the CJK punctuation and fullwidth
# forms block — a Chinese sentence's 。，、《》 are not Latin and not in Plex either.
HAN = re.compile(r'[\u3400-\u4dbf\u4e00-\u9fff\uf900-\ufaff]')
CJK_PUNCT = re.compile(r'[\u3000-\u303f\uff00-\uffef]')

# Where Chinese can appear in the product. zh.json is the dictionary; the rest is the
# handful of strings written straight into a template (the noscript notice) or a config.
SCAN = [
    'lang/zh.json',
    'resources/views/**/*.blade.php',
    'resources/js/**/*.jsx',
    'resources/js/**/*.js',
    'resources/css/*.css',
    'config/*.php',
    'lang/*.php',
]

CHARSET_FILE = ROOT / 'resources/fonts/spanhaul-cjk-charset.txt'
FONT_DIR = ROOT / 'resources/fonts'
LICENCE_DIR = ROOT / 'public/fonts'


def collect_characters() -> tuple[collections.Counter, dict[str, list[str]]]:
    """Every CJK character the product can render, with the files that carry it."""
    found: collections.Counter = collections.Counter()
    where: dict[str, list[str]] = {}

    for pattern in SCAN:
        for path in sorted(ROOT.glob(pattern)):
            try:
                text = path.read_text(encoding='utf-8')
            except (UnicodeDecodeError, OSError):
                continue
            for char in text:
                if HAN.match(char) or CJK_PUNCT.match(char):
                    found[char] += 1
                    where.setdefault(char, []).append(path.relative_to(ROOT).as_posix())

    return found, where


def download(url: str, target: pathlib.Path) -> pathlib.Path:
    if target.exists() and target.stat().st_size > 1_000_000:
        print(f'  source already here: {target} ({target.stat().st_size:,} bytes)')
        return target
    print(f'  downloading {url}')
    with urllib.request.urlopen(url, timeout=240) as response:  # noqa: S310 — a fixed URL
        target.write_bytes(response.read())
    print(f'  wrote {target} ({target.stat().st_size:,} bytes)')
    return target


def build(source: pathlib.Path, characters: str, check_only: bool) -> int:
    try:
        from fontTools.ttLib import TTFont
        from fontTools.subset import Options, Subsetter
        from fontTools.varLib.instancer import instantiateVariableFont
    except ImportError:  # pragma: no cover — developer machine only
        print('fontTools is required: pip install fonttools brotli', file=sys.stderr)
        return 2

    problems = 0
    coverage: set[str] = set()

    for weight in WEIGHTS:
        font = TTFont(source)
        instantiateVariableFont(font, {'wght': weight}, inplace=True, updateFontNames=True)

        options = Options()
        options.layout_features = ['*']          # keep kerning and the CJK alternates
        options.name_IDs = ['*']
        options.notdef_outline = True
        options.recalc_bounds = True
        options.drop_tables += ['BASE', 'JSTF', 'DSIG']

        subsetter = Subsetter(options=options)
        subsetter.populate(text=characters)
        subsetter.subset(font)

        # What the file will actually contain — the whole promise of the subset.
        cmap = set(font.getBestCmap().keys())
        missing = sorted({ord(c) for c in characters} - cmap)
        if missing:
            print(f'  ! weight {weight}: {len(missing)} character(s) not in the source font: '
                  + ' '.join(f'U+{code:04X}' for code in missing[:10]))
            problems += 1

        coverage |= {chr(code) for code in cmap if HAN.match(chr(code)) or CJK_PUNCT.match(chr(code))}

        target = FONT_DIR / f'SpanhaulCJK-{weight}.woff2'
        if check_only:
            print(f'  weight {weight}: {len(cmap):,} glyphs would be written to {target.name}')
            continue

        FONT_DIR.mkdir(parents=True, exist_ok=True)
        # The flavour lives on the FONT, not on the subsetter's options: set it on
        # the Options object (as this script first did) and `save()` writes a plain
        # TTF under a .woff2 name — a 254 KB file the browser refuses. The test in
        # ChineseFontTest reads the first four bytes for exactly that mistake.
        font.flavor = 'woff2'
        font.save(target)

        # Verify the artefact, not the intention: read the signature back off the
        # disk. The first run of this script set the flavour on the subsetter's
        # options instead of the font and wrote a plain TTF under a .woff2 name —
        # a file no browser would load, and one that only a byte check catches.
        signature = target.read_bytes()[:4]
        if signature != b'wOF2':
            print(f'  ! weight {weight}: {target.name} is not WOFF2 (starts {signature!r})')
            problems += 1

        print(f'  weight {weight}: {target.name} — {target.stat().st_size:,} bytes '
              f'({len(cmap):,} glyphs)')
        font.close()

    return problems, coverage


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('--source', default='/tmp/NotoSansSC-VF.ttf',
                        help='NotoSansSC[wght].ttf (downloaded if absent)')
    parser.add_argument('--check', action='store_true', help='verify coverage, write nothing')
    parser.add_argument('--licence', default=str(LICENCE_DIR / 'OFL-NotoSansSC.txt'))
    args = parser.parse_args()

    found, where = collect_characters()
    ordered = ''.join(sorted(found))
    print(f'Chinese copy: {sum(found.values()):,} characters used, {len(ordered):,} distinct')

    source = pathlib.Path(args.source)
    if not args.check:
        download(SOURCE_URL, source)

    problems, coverage = build(source, ordered, args.check)

    # The files must cover everything the copy can print — not almost.
    uncovered = sorted(set(ordered) - coverage)
    if uncovered:
        print(f'  ! {len(uncovered)} character(s) in the copy are NOT in the built font: '
              + ' '.join(uncovered[:20]))
        problems += len(uncovered)

    if not args.check:
        # The committed promise: the check on the bed reads this file.
        header = (
            '# Every CJK character SpanhaulCJK-400/700.woff2 can draw — generated by\n'
            '# tools/one-off/make-cjk-font.py from the copy in lang/zh.json and the templates.\n'
            f'# {len(coverage):,} characters. tests/Feature/ChineseFontTest.php fails when the copy\n'
            '# grows past this file; re-run the script and rebuild to extend it.\n'
        )
        CHARSET_FILE.write_text(header + ''.join(sorted(coverage)) + '\n', encoding='utf-8')
        print(f'  charset manifest: {CHARSET_FILE.relative_to(ROOT)} ({len(coverage):,} characters)')

        licence = pathlib.Path(args.licence)
        if not licence.exists():
            LICENCE_DIR.mkdir(parents=True, exist_ok=True)
            print('  fetching the OFL licence text for the shipped font')
            with urllib.request.urlopen(LICENCE_URL, timeout=60) as response:  # noqa: S310
                licence.write_bytes(response.read())
        print(f'  licence: {licence.relative_to(ROOT)} ({licence.stat().st_size:,} bytes)')

    print('OK — re-run `npm run build`, then the bed: ChineseFontTest holds the promise.'
          if problems == 0 else f'{problems} problem(s) above')
    return 0 if problems == 0 else 1


if __name__ == '__main__':
    raise SystemExit(main())
