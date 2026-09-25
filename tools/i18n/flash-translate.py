#!/usr/bin/env python3
"""Put the controllers' flash messages through Laravel's translator.

Every screen is rendered in the reader's language by ConfigurableLocale, but the
flash banner a controller returns was a plain English string — so a Chinese user
pressing "Confirm" on the receiving desk got an English success message on an
otherwise Chinese page. That was the last English left on the pages.

Mechanism: `__()` resolves through lang/<locale>.json, which is the same flat
file the screens use, so the Chinese lives beside everything else. The English
sentence is the key; a string that no dictionary has renders as itself, so an
existing English flash can never become a blank.

This script does the mechanical part (a plain literal) and keeps an explicit
table for the ones that interpolate a value, where `:name` placeholders have to
be placed by a human who can see the sentence.
"""
import json
import pathlib
import re
import sys

ROOT = pathlib.Path('/home/user/spanhaul-code')
APP = ROOT / 'app'

# Launched only by hand: this rewrites PHP, and a wrong rewrite is a white
# screen. Run with --apply once, then lint on the server.
PLAIN = re.compile(r"->with\('(success|error|status)', '((?:[^'\\]|\\.)*)'\)")

# Status codes are values, not copy: the sign-in screen maps them itself.
NOT_COPY = {'verification-link-sent'}

# Strings that put a value inside the sentence. Placeholders are named after
# what they carry so the translator can move them in Chinese word order.
INTERPOLATED = [
    ('app/Http/Controllers/CargoDetailController.php',
     """->with('success', "{$package->internal_package_id} details saved.")""",
     """->with('success', __(':package details saved.', ['package' => $package->internal_package_id]))"""),
    ('app/Http/Controllers/ConsolidationController.php',
     """->with('success', "{$packages->count()} packages grouped as {$consolidation->reference}.")""",
     """->with('success', __(':count packages grouped as :reference.', ['count' => $packages->count(), 'reference' => $consolidation->reference]))"""),
    ('app/Http/Controllers/CustomerController.php',
     """->with('success', "New PIN saved for {$customer->name}. Tell them securely — it signs them in.")""",
     """->with('success', __('New PIN saved for :name. Tell them securely — it signs them in.', ['name' => $customer->name]))"""),
    ('app/Http/Controllers/CustomerPortalController.php',
     """->with('status', "{$company->name} linked to your account.")""",
     """->with('status', __(':company linked to your account.', ['company' => $company->name]))"""),
    ('app/Http/Controllers/CustomerPortalController.php',
     """->with('status', "{$company->name} verified your number. Sign in with your PIN.")""",
     """->with('status', __(':company verified your number. Sign in with your PIN.', ['company' => $company->name]))"""),
    ('app/Http/Controllers/LoadingScheduleController.php',
     """->with('success', "Schedule published. {$count} customer notification(s) generated.")""",
     """->with('success', __('Schedule published. :count customer notification(s) generated.', ['count' => $count]))"""),
    ('app/Http/Controllers/Owner/OwnerWhatsAppController.php',
     """->with('success', "Meta accepted the basic hello_world test. Message ID: {$id}")""",
     """->with('success', __('Meta accepted the basic hello_world test. Message ID: :id', ['id' => $id]))"""),
    ('app/Http/Controllers/WarehouseReceiveController.php',
     """->with('success', "{$package->internal_package_id} received and verified. Customer updates were queued.")""",
     """->with('success', __(':package received and verified. Customer updates were queued.', ['package' => $package->internal_package_id]))"""),
    ('app/Http/Controllers/WarehouseReceiveController.php',
     """->with('success', "Unidentified package {$package->internal_package_id} saved to the exceptions queue.")""",
     """->with('success', __('Unidentified package :package saved to the exceptions queue.', ['package' => $package->internal_package_id]))"""),
    ('app/Http/Controllers/WarehouseReceiveController.php',
     """->with('success', "Corrected {$originalTracking} → {$scanned} and received as {$package->internal_package_id}. Customer updates queued.")""",
     """->with('success', __('Corrected :original → :scanned and received as :package. Customer updates queued.', ['original' => $originalTracking, 'scanned' => $scanned, 'package' => $package->internal_package_id]))"""),
]

# The escaped apostrophe inside a single-quoted PHP string, kept as a value.
APOSTROPHE = [
    ('app/Http/Controllers/ConsolidationController.php',
     r"""->with('success', 'Volume recomputed from the packages\' dimensions.')""",
     """->with('success', __('Volume recomputed from the packages\\' dimensions.'))"""),
]


def main() -> int:
    # Writes by default: the tool exists to apply, and the diff is reviewable.
    # --dry reports what it would change.
    dry = '--dry' in sys.argv
    wrapped, english = 0, {}

    for path in sorted(APP.rglob('*.php')):
        text = path.read_text(encoding='utf-8')
        original = text

        for match in list(PLAIN.finditer(text)):
            body = match.group(2)
            if body in NOT_COPY or body.startswith('__('):
                continue
            english[body] = None

        # Run the interpolation table first: those literals are double-quoted
        # and the plain pattern would not match them anyway, but keep the order
        # explicit so a future edit cannot reorder the passes by accident.
        for rel, old, new in INTERPOLATED + APOSTROPHE:
            if path.as_posix().endswith(rel):
                if old in text:
                    text = text.replace(old, new)
                    wrapped += 1
                    for key in re.findall(r"__\('([^']+)'", new):
                        english[key] = None
                elif new not in text:
                    print(f'  not found in {rel}: {old[:60]}')

        def repl(match):
            nonlocal wrapped
            kind, body = match.group(1), match.group(2)
            if body in NOT_COPY or body.startswith('__('):
                return match.group(0)
            wrapped += 1

            return f"->with('{kind}', __('{body}'))"

        text = PLAIN.sub(repl, text)
        if text != original and not dry:
            path.write_text(text, encoding='utf-8')

    for rel, old, new in INTERPOLATED + APOSTROPHE:
        for key in re.findall(r"__\('([^']+)'", new):
            english.setdefault(key, None)

    print(f'{wrapped} flash calls now go through __()')
    keys = sorted(english)
    out = ROOT / 'tools' / 'i18n' / 'flash-keys.json'
    out.write_text(json.dumps(keys, ensure_ascii=False, indent=1), encoding='utf-8')
    print(f'{len(keys)} English keys written to tools/i18n/flash-keys.json')

    return 0


if __name__ == '__main__':
    sys.exit(main())
