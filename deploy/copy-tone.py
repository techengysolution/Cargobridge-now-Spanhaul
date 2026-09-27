#!/usr/bin/env python3
"""copy-tone.py — the house voice, held to.

    python3 deploy/copy-tone.py              # audit: every candidate string
    python3 deploy/copy-tone.py --rules      # only strings breaking a rule
    python3 deploy/copy-tone.py --json       # machine-readable
    python3 deploy/copy-tone.py --fix-list   # just the file:line of each hit

The owner, 27 September 2026:

    "I need you to keep the tone and language across all portals and public
     site, more professional and less casual.
     Clear → confident → operational → simple → professional."

Those five words are the ladder, in that order: a sentence that is not clear
comes out, whatever else it has; then it must sound sure of itself; then it must
be about the work (who does what, what happens next) rather than about us; then
it must be short; and only then is it allowed to be polished.

This script finds the copy and names what breaks the ladder. It is deliberately
conservative: it flags a string only when the fix is unambiguous, so a clean run
means something. Judgement calls ("punchy but professional") are recorded in
docs/copy-standard.md with worked examples rather than encoded here.
"""

import argparse
import collections
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent

# ─── Where the words live ───────────────────────────────────────────────────
# Every one of these produces text a customer, an importer, a warehouse clerk or
# a director reads. Anything not listed here is not user-facing copy.

BLADE_DIRS = ['resources/views']
JSON_LANGS = ['lang/en.json', 'lang/zh.json']
CONFIG_COPY = ['config/customs.php', 'config/notifications.php', 'config/site.php']
PHP_COPY = ['app/Notifications', 'app/Mail', 'app/Services', 'app/Support']

# ─── The rules ──────────────────────────────────────────────────────────────
# Each rule: name, why, pattern, and (optionally) what to write instead.

RULES = [
    {
        'name': 'contraction',
        'why': 'written English in a professional register does not contract '
               '(“cannot”, not “can’t”)',
        'pattern': re.compile(
            r"\b(?:can['’]t|cannot['’]ve|don['’]t|won['’]t|isn['’]t|it['’]s|"
            r"you['’]re|we['’]re|we['’]ll|you['’]ll|that['’]s|there['’]s|"
            r"let['’]s|didn['’]t|doesn['’]t|hasn['’]t|aren['’]t|wasn['’]t|"
            r"couldn['’]t|shouldn['’]t|wouldn['’]t|I['’]m|I['’]ve|he['’]s|"
            r"she['’]s|they['’]re|they['’]ve|we['’]ve|you['’]ve)\b"),
    },
    {
        'name': 'exclamation',
        'why': 'an exclamation mark reads as enthusiasm; the work speaks for itself',
        'pattern': re.compile(r'!'),
    },
    {
        'name': 'emoji',
        'why': 'no pictorial characters in operational text',
        'pattern': re.compile('[\U0001F300-\U0001FAFF\u2600-\u27BF\u2B00-\u2BFF]'),
    },
    {
        'name': 'casual-word',
        'why': 'informal words where a plain one exists',
        'pattern': re.compile(
            r"\b(?:oops|hey|yay|awesome|cool|super|stuff|folks|grab|snag|"
            r"no worries|don't worry|hang on|all set|up and running|"
            r"reach out|ping|happy to|feel free|let you know|"
            r"we've got|you've got|got it|give it|make sure|just|simply|"
            r"basically|obviously|literally|a bit|a little|kind of|sort of|"
            r"loads of|lots of|plenty of|keep an eye|take a look|check out)\b",
            re.I),
    },
    {
        'name': 'chatty-opener',
        'why': 'the product does not greet, introduce itself, or thank anyone; '
               'it states facts',
        'pattern': re.compile(r'^\s*(?:hi|hello|hey|greetings)\b[\s,!—-]', re.I),
    },
    {
        'name': 'first-person-product',
        'why': 'the product is not a person: no “I”, no “we are happy to”',
        'pattern': re.compile(
            r"\b(?:I am|I'm|I can|I will|I'll|we are happy|we are glad|"
            r"we're happy|we're glad|our team|we apologise|we apologize|"
            r"we appreciate)\b", re.I),
    },
    {
        'name': 'hedge',
        'why': 'hedging sounds unsure; say what is true or say nothing',
        'pattern': re.compile(
            r"\b(?:might want to|you may want to|perhaps|maybe|possibly|"
            r"it seems|hopefully|try to|should be able|if possible)\b", re.I),
    },
    {
        'name': 'zh-casual',
        'why': 'Chinese operational text does not use ！ or the friendly particles '
               '(哦/啦/呀/哈/嗨/亲们) — a formal register states the fact',
        'pattern': re.compile(r'[！]|(?:哦|啦|喔|呀|哈(?!希)|嗨|亲们)'),
    },
    {
        'name': 'thanks',
        'why': 'operational messages do not thank the reader for their patience, '
               'their business or for waiting; the message is the service',
        'pattern': re.compile(
            r"\b(?:thank you|thanks|we thank|much appreciated)\b", re.I),
    },
]

# Strings that are allowed to break a rule, with the reason. Keep this list
# short and honest — every entry is a place where the rule is wrong, not where
# the copy is.
ALLOWED = [
    # (substring, rule, reason)
    ('Thank you', 'thanks', 'the post-collection receipt is a formal courtesy '
                            'on a customer document — under review with the owner'),
]

# Strings that are code, not copy: operators, variables, paths, selectors.
CODE_MARKERS = re.compile(
    r'(?:!==|===|!=|->|::|=>|\$[a-zA-Z_]|<\?|\?>|&&|\|\||\?\?|%[sd]|\{\{|\}\}|'
    r'^[!#>.]?[\w-]*[.#][\w-]+$|\\u|\bpx\b|\bnull\b|\btrue\b|\bfalse\b)'
)

SKIP_PATTERNS = [
    re.compile(r'^\s*$'),
    re.compile(r'^[\W\d_]+$'),                 # punctuation and digits only
    re.compile(r'^(?:https?://|mailto:|tel:)'),  # addresses, not sentences
    re.compile(r'^[a-z0-9_.-]+$'),              # identifiers, keys, classes
]


def is_copy(text):
    if not isinstance(text, str):
        return False
    if any(p.search(text) for p in SKIP_PATTERNS):
        return False
    if CODE_MARKERS.search(text):
        return False
    if not re.search(r'[A-Za-z\u4e00-\u9fff]{2}', text):
        return False
    # A sentence: several words, and it ends like one.
    words = [w for w in re.split(r'\s+', text.strip()) if w]
    ends_like_sentence = bool(re.search(r'[.!?:;”"\u3002\uff01\uff1f]$', text.strip()))
    return len(words) >= 3 or (len(words) >= 1 and ends_like_sentence and len(text) > 12)


def from_lang_json(path):
    out = []
    try:
        data = json.loads(pathlib.Path(path).read_text(encoding='utf-8'))
    except (OSError, json.JSONDecodeError):
        return out
    for key, value in data.items():
        if isinstance(value, str) and is_copy(value):
            out.append((f'{path}:{key}', value))
    return out


INLINE_PATTERNS = [
    # t('key', null, 'English')  /  tu("English")  /  t("key", null, "English")
    re.compile(r"""t\(\s*['"][^'"]+['"]\s*,\s*(?:null|'[a-z_]*'|"[a-z_]*")\s*,\s*(['"])((?:[^'"\\]|\\.)*)\1"""),
    re.compile(r"""tu\(\s*(['"])((?:[^'"\\]|\\.)*)\1"""),
]


def from_jsx():
    out = []
    for base in ('resources/js',):
        for path in sorted(pathlib.Path(base).rglob('*')):
            if path.suffix not in ('.jsx', '.js', '.ts', '.tsx'):
                continue
            text = path.read_text(encoding='utf-8', errors='ignore')
            for pattern in INLINE_PATTERNS:
                for match in pattern.finditer(text):
                    value = match.group(2)
                    line = text[:match.start()].count('\n') + 1
                    if is_copy(value):
                        out.append((f'{path}:{line}', value))
    return out


def from_files(patterns, suffixes):
    out = []
    for pattern in patterns:
        for path in sorted(pathlib.Path(ROOT).glob(pattern)):
            if path.is_dir():
                files = [p for p in path.rglob('*') if p.suffix in suffixes]
            else:
                files = [path]
            for file in files:
                text = file.read_text(encoding='utf-8', errors='ignore')
                if file.suffix == '.php':
                    # Comments are not copy. A quoted phrase inside /* … */ is
                    # the author talking to the next developer, not the reader.
                    text = re.sub(r'/\*[\s\S]*?\*/', lambda m: '\n' * m.group(0).count('\n'), text)
                    text = re.sub(r'(?m)(?<!:)//[^\n]*', '', text)
                for line_no, line in enumerate(text.splitlines(), 1):
                    for chunk in re.findall(r"""['"]((?:[^'"\\]|\\.){6,})['"]""", line):
                        if is_copy(chunk):
                            rel = file.relative_to(ROOT)
                            out.append((f'{rel}:{line_no}', chunk))
    return out


def collect():
    items = []
    for lang in JSON_LANGS:
        items += from_lang_json(lang)
    items += from_jsx()
    items += from_files(BLADE_DIRS + PHP_COPY, {'.php'})
    items += from_files(CONFIG_COPY, {'.php'})
    return items


def allowed(text, rule):
    return any(sub in text and r == rule for sub, r, _ in ALLOWED)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--rules', action='store_true', help='only rule-breakers')
    parser.add_argument('--json', action='store_true')
    parser.add_argument('--fix-list', action='store_true')
    parser.add_argument('--limit', type=int, default=0)
    args = parser.parse_args()

    items = collect()
    hits = collections.defaultdict(list)
    for where, text in items:
        for rule in RULES:
            if rule['pattern'].search(text) and not allowed(text, rule['name']):
                hits[rule['name']].append((where, text))

    total_hits = sum(len(v) for v in hits.values())

    if args.json:
        print(json.dumps({
            'strings_scanned': len(items),
            'hits': total_hits,
            'by_rule': {name: len(v) for name, v in hits.items()},
            'details': {name: [{'where': w, 'text': t} for w, t in v] for name, v in hits.items()},
        }, ensure_ascii=False, indent=2))
        return 0 if total_hits == 0 else 1

    if args.fix_list:
        for name, v in hits.items():
            for where, _ in v:
                print(f'{name}\t{where}')
        return 0

    print(f'\ncopy-tone — {len(items)} user-facing strings scanned\n')

    if not args.rules:
        print('rule            hits   what it means')
        for rule in RULES:
            n = len(hits[rule['name']])
            mark = '·' if n == 0 else '✗'
            print(f"{mark} {rule['name']:<15} {n:>4}   {rule['why']}")
        print()

    shown = 0
    for rule in RULES:
        v = hits[rule['name']]
        if not v:
            continue
        print(f"── {rule['name']} ({len(v)})")
        for where, text in v:
            if args.limit and shown >= args.limit:
                break
            print(f'   {where}\n     “{text[:150]}”')
            shown += 1
        print()

    if total_hits:
        print(f'{total_hits} strings break the house voice.')
    else:
        print('every string holds the house voice.')
    return 0 if total_hits == 0 else 1


if __name__ == '__main__':
    sys.exit(main())
