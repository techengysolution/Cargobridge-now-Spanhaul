#!/usr/bin/env python3
"""Add or fix entries in lang/zh.json without disturbing the file.

The file is one flat "key": "value" pair per line, each line (except the last)
ending in a comma. Two ways of breaking it have bitten us: joining lines with
",\\n" when they already end in a comma (which doubles every comma and makes the
file invalid JSON), and re-serialising it with json.dump (a 3,000-line diff that
hides the real change). This tool appends to the text instead of rebuilding it,
then proves the result parses.

Usage:
    python3 tools/zh-add.py key "译文" [key "译文" ...]
    python3 tools/zh-add.py --update --file pairs.json   # rewrite existing values
    python3 tools/zh-add.py --file pairs.json            # {"key": "译文", ...}
    python3 tools/zh-add.py --file pairs.json --target en # the same for en.json
    python3 tools/i18n/zh-add.py --check

--ui exists because the key for a tu('English copy') string is derived, not
chosen: tools/i18n/scan.mjs slugs the English text (lowercase, runs of
non-alphanumerics to "_", trimmed, truncated to 56 characters) and looks for
"ui." + that. Deriving it here with the same rule means the two cannot drift.
Getting it wrong is how a screen stays in English with the translation sitting
in zh.json under a key nobody would ever look up.
"""
import json
import pathlib
import re
import sys

# Run from the repository root: the file it edits is lang/<target>.json there.
#
# This tool ships with the repository because it is the only safe way to write
# lang/zh.json: one flat "key": "value" pair per line, edited in place and
# re-parsed before the write counts. Hand-editing or re-serialising the file has
# broken it before.
TARGET = 'zh'
PATH = pathlib.Path.cwd() / 'lang' / f'{TARGET}.json'


def load_keys(text: str) -> set[str]:
    keys = set()
    lines = text.rstrip('\n').split('\n')
    if lines[0].strip() != '{' or lines[-1].strip() != '}':
        raise SystemExit('zh.json does not look like the expected flat object')
    for number, line in enumerate(lines[1:-1], start=2):
        stripped = line.strip().rstrip(',')
        if not stripped.strip():
            continue
        # Most lines carry the file's two-space indent; a few were appended
        # without it. Both are left exactly as they are — this tool adds keys,
        # it does not reformat somebody else's lines.
        if not stripped.startswith('"'):
            raise SystemExit(f'line {number} does not start with a quoted key: {line[:60]!r}')
        try:
            json.loads('{' + stripped + '}')
        except json.JSONDecodeError as error:
            raise SystemExit(f'line {number} is not a single key/value pair: {line[:60]!r} ({error})')
        keys.add(next(iter(json.loads('{' + stripped + '}'))))
    return keys


def check() -> int:
    text = PATH.read_text(encoding='utf-8')
    keys = load_keys(text)
    json.loads(text)                      # the whole file, comma discipline included
    print(f'  {PATH.name} is valid: {len(keys)} keys')
    return 0


def ui_key(english: str) -> str:
    """The key scan.mjs expects for a tu('English copy') string.

    Keep in step with uiSlug() in tools/i18n/scan.mjs — that function is the
    authority, because it is what the guard scans with.
    """
    slug = re.sub(r'[^a-z0-9]+', '_', english.strip().lower()).strip('_')[:56]

    return 'ui.' + (slug or 'x')


def update(pairs: list[str]) -> int:
    """Rewrite the value of keys that are already present, line by line.

    Needed when a first pass leaves a value as English (technical labels like
    "WABA ID") and the decision later changes. Only the matched lines move;
    the file is never re-serialised."""
    text = PATH.read_text(encoding='utf-8')
    json.loads(text)
    wanted = {pairs[i]: pairs[i + 1] for i in range(0, len(pairs), 2)}
    lines = text.rstrip('\n').split('\n')
    changed = []
    for index, line in enumerate(lines):
        stripped = line.strip().rstrip(',').strip()
        if not stripped.startswith('"'):
            continue
        try:
            key = next(iter(json.loads('{' + stripped + '}')))
        except json.JSONDecodeError:
            continue
        if key in wanted:
            lines[index] = '  ' + json.dumps(key, ensure_ascii=False) + ': ' + json.dumps(wanted[key], ensure_ascii=False) + ','
            changed.append(key)
    PATH.write_text('\n'.join(lines) + '\n', encoding='utf-8')
    parsed = json.loads(PATH.read_text(encoding='utf-8'))
    not_found = [k for k in wanted if k not in changed]
    print(f'  updated {len(changed)} in {PATH.name}: {", ".join(changed) if changed else "nothing"}')
    if not_found:
        print(f'  not present (use --file to add): {", ".join(not_found)}')
    print(f'  {PATH.name} now has {len(parsed)} keys and parses')
    return 0


def add(pairs: list[str]) -> int:
    text = PATH.read_text(encoding='utf-8')
    keys = load_keys(text)
    json.loads(text)

    body = text.rstrip('\n')
    assert body.endswith('}')
    body = body[:-1].rstrip()             # drop the closing brace
    if not body.endswith(','):
        body += ','                       # the last pair needs its comma back

    added = []
    for index in range(0, len(pairs), 2):
        key, value = pairs[index], pairs[index + 1]
        if key in keys:
            print(f'  {key} already present — left alone')
            continue
        body += '\n  ' + json.dumps(key, ensure_ascii=False) + ': ' + json.dumps(value, ensure_ascii=False) + ','
        added.append(key)

    PATH.write_text(body.rstrip().rstrip(',') + '\n}\n', encoding='utf-8')
    result = PATH.read_text(encoding='utf-8')
    parsed = json.loads(result)           # fail loudly rather than ship a broken file
    print(f'  added {len(added)}: {", ".join(added) if added else "nothing"}')
    print(f'  {PATH.name} now has {len(parsed)} keys and parses')
    return 0


if __name__ == '__main__':
    args = sys.argv[1:]
    if args and args[0] == '--target':
        TARGET = args[1]
        PATH = pathlib.Path.cwd() / 'lang' / f'{TARGET}.json'
        args = args[2:]
    if not args or args[0] == '--check':
        sys.exit(check())
    if args[0] == '--ui':
        # --ui "English copy" "译文" [more pairs...] — the key is derived, not typed.
        rest = args[1:]
        if len(rest) < 2:
            raise SystemExit('usage: zh-add.py --ui "English copy" "译文" [more pairs...]')
        pairs = []
        derived = []
        for index in range(0, len(rest) - 1, 2):
            key = ui_key(rest[index])
            pairs.extend([key, rest[index + 1]])
            derived.append(key)
        print('  derived: ' + ', '.join(derived))
        sys.exit(add(pairs))
    if args[0] == '--update':
        args = args[1:]
        if args[0] != '--file':
            raise SystemExit('--update takes --file pairs.json')
        import json as _json
        mapping = _json.loads(pathlib.Path(args[1]).read_text(encoding='utf-8'))
        flat = []
        for key, value in mapping.items():
            flat.extend([key, value])
        sys.exit(update(flat))
    if args[0] == '--file':
        # A whole map at once, so a page-by-page translation sweep does not have
        # to pass a thousand arguments through the shell.
        import json as _json
        mapping = _json.loads(pathlib.Path(args[1]).read_text(encoding='utf-8'))
        flat = []
        for key, value in mapping.items():
            flat.extend([key, value])
        print(f'  {TARGET}.json: {len(mapping)} entries from {args[1]}')
        sys.exit(add(flat))
    if len(args) % 2 != 0:
        raise SystemExit('pairs of key and value, please')
    sys.exit(add(args))
