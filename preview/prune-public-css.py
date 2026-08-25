"""Remove the public-site CSS that the redesign superseded.

Surgical on purpose: only selectors belonging to the pages that were
rewritten are candidates. Everything else is left exactly as it was,
because many internal-portal classes (avatar-${tone}, status-${type},
metric-${color}) are built by template literals and a naive scan would
wrongly flag them as unused.

Verifies after editing that every class still referenced from JSX
survives in the stylesheet.
"""

import re
import glob
import sys

PATH = 'resources/css/app.css'

DEAD = {
    # superseded public tracking page
    'tracking-page', 'tracking-header', 'tracking-main', 'tracking-hero',
    'tracking-kicker', 'tracking-result', 'tracking-result-head', 'tracking-route',
    'tracking-content', 'tracking-aside', 'tracking-footer', 'tracking-alert',
    # superseded customer OTP screens
    'customer-auth-page', 'customer-auth-copy', 'customer-auth-card',
    'customer-phone-input', 'otp-input', 'otp-preview', 'auth-visual',
    # NOTE: `login-status` is deliberately NOT here — the staff/owner
    # login page (resources/js/Pages/Auth/Login.jsx) still uses it.
    'verification-help', 'staff-return',
    # superseded public tracking fragments
    'public-not-found', 'public-route-line', 'public-step', 'public-step-icon',
    'public-support', 'public-timeline', 'eta-card', 'package-facts',
    'problem-link', 'route-city-icon', 'current-label', 'section-kicker',
    # `destination` only ever existed as a modifier on .route-city-icon
    # (the old China/Ghana route visual) and is never a className in JSX.
    'destination',
}

removed = []


def is_dead(selector):
    return any(re.search(r'\.' + re.escape(name) + r'(?![\w-])', selector) for name in DEAD)


def split_selectors(selector):
    parts, depth, buf = [], 0, []
    for ch in selector:
        if ch == '(':
            depth += 1
        elif ch == ')':
            depth -= 1
        if ch == ',' and depth == 0:
            parts.append(''.join(buf))
            buf = []
        else:
            buf.append(ch)
    parts.append(''.join(buf))
    return [p for p in parts if p.strip()]


def process(body):
    out, i, n = [], 0, len(body)

    while i < n:
        # comment
        if body.startswith('/*', i):
            end = body.find('*/', i + 2)
            end = n if end == -1 else end + 2
            out.append(body[i:end])
            i = end
            continue

        # whitespace
        if body[i].isspace():
            j = i
            while j < n and body[j].isspace():
                j += 1
            out.append(body[i:j])
            i = j
            continue

        # at-rule
        if body[i] == '@':
            j = i
            handled = False
            while j < n:
                if body[j] == ';':
                    out.append(body[i:j + 1])
                    i = j + 1
                    handled = True
                    break
                if body[j] == '{':
                    depth, k = 1, j + 1
                    while k < n:
                        if body[k] == '{':
                            depth += 1
                        elif body[k] == '}':
                            depth -= 1
                            if depth == 0:
                                break
                        k += 1
                    inner = process(body[j + 1:k])
                    if inner.strip():
                        out.append(body[i:j] + '{' + inner + '}')
                    i = k + 1
                    handled = True
                    break
                j += 1
            if not handled:
                out.append(body[i:])
                i = n
            continue

        # style rule
        brace = body.find('{', i)
        if brace == -1:
            out.append(body[i:])
            break
        depth, k = 1, brace + 1
        while k < n:
            if body[k] == '{':
                depth += 1
            elif body[k] == '}':
                depth -= 1
                if depth == 0:
                    break
            k += 1

        selectors = split_selectors(body[i:brace])
        for sel in selectors:
            if is_dead(sel):
                removed.append(sel.strip())
        kept = [s for s in selectors if not is_dead(s)]

        if kept:
            out.append(','.join(kept) + '{' + body[brace + 1:k] + '}')
        i = k + 1

    return ''.join(out)


css = open(PATH, encoding='utf-8').read()
before_bytes = len(css)
cleaned = process(css)
open(PATH, 'w', encoding='utf-8').write(cleaned)

print(f'removed {len(removed)} selector fragments')
for sel in removed:
    print('  -', sel)
print(f'\napp.css: {before_bytes:,} -> {len(cleaned):,} bytes '
      f'({before_bytes - len(cleaned):,} bytes, '
      f'{100 * (before_bytes - len(cleaned)) / before_bytes:.1f}% smaller)')

# ── safety net ────────────────────────────────────────────────────────
# Compare selector sets before/after rather than "is this class defined
# anywhere": Tailwind utilities such as `pt-4` are generated at build time
# and were never in app.css, so they must not be treated as losses.
before_classes = set(re.findall(r'\.([a-z][a-zA-Z0-9_-]*)', css))
after_classes = set(re.findall(r'\.([a-z][a-zA-Z0-9_-]*)', cleaned))

lost = before_classes - after_classes
unexpected = sorted(name for name in lost if name not in DEAD)
if unexpected:
    print(f'\nFAIL — {len(unexpected)} selectors removed that were not on the target list:')
    for name in unexpected:
        print('  !', name)
    sys.exit(1)

jsx = ''
for path in glob.glob('resources/js/**/*.jsx', recursive=True):
    jsx += open(path, encoding='utf-8').read()

referenced = set()
for chunk in re.findall(r'(?:className|class)=["\'`]([^"\'`]+)', jsx):
    for token in re.split(r'[\s${}?\':]+', chunk):
        if re.fullmatch(r'[a-z][a-zA-Z0-9_-]*', token):
            referenced.add(token)

# Anything the JSX still asks for AND that app.css used to provide must
# still be there.
still_needed = sorted(c for c in referenced if c in before_classes and c not in after_classes)
if still_needed:
    print(f'\nFAIL — {len(still_needed)} classes still used by JSX were removed:')
    for name in still_needed:
        print('  !', name)
    sys.exit(1)

print(f'\nOK — {len(lost)} selectors removed, all of them on the target list.')
print(f'OK — none of the {len(referenced & before_classes)} classes JSX still uses were touched.')
