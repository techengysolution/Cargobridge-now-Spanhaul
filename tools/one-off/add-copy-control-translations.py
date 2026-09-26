#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Add the Chinese for the row copy control (owner's clipboard fix, 26 Sep 2026).

    python3 tools/one-off/add-copy-control-translations.py

Three strings the importer's own package list gained when each row was given a
one-tap copy for its tracking number — the same three strings the coverage
check (deploy/i18n-ui-coverage.py) reports as missing until this runs.

Written the same way as tools/one-off/add-batch2-translations.py and for the
same reason: lang/zh.json is hand-formatted, so the entries are appended before
the closing brace rather than re-serialised. Idempotent.
"""
import json
import pathlib

ROOT = pathlib.Path(__file__).resolve().parents[2]

UI = {
    'ui.copy_tracking_number': '复制运单号',
    'ui.copy_tracking_number_value1': '复制运单号 :value1',
    'ui.tracking_number_copied': '运单号已复制',
}


def append_entries(path: pathlib.Path, entries: dict) -> int:
    raw = path.read_text(encoding='utf-8')
    current = json.loads(raw)
    added = {key: value for key, value in entries.items() if key not in current}
    if not added:
        return 0

    lines = []
    for key, value in added.items():
        lines.append('    %s: %s' % (json.dumps(key, ensure_ascii=False), json.dumps(value, ensure_ascii=False)))

    body = raw.rstrip()
    assert body.endswith('}'), f'{path} does not end in a brace'
    body = body[:-1].rstrip()
    path.write_text(body + ',\n' + ',\n'.join(lines) + '\n}\n', encoding='utf-8')

    re_check = json.loads(path.read_text(encoding='utf-8'))
    assert all(key in re_check for key in added), 'append lost an entry'
    return len(added)


def main() -> None:
    zh = ROOT / 'lang/zh.json'
    print(f'{append_entries(zh, UI)} Chinese entries added to {zh.relative_to(ROOT)}')


if __name__ == '__main__':
    main()
