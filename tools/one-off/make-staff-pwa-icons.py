#!/usr/bin/env python3
"""Make the staff portal's app icons from the tracking portal's.

The owner's words, 26 September 2026: *"when you download any of the apps, the
domain changes to the spanhaul or track domain."* Part of what he was looking at
is that every installed app was called **Spanhaul** with the **same icon** — the
tracking app, the staff app and the website's shortcut were indistinguishable on
a home screen, so the only way to tell which one you had opened was the address
bar you could not see.

Each portal now names its own app (PwaController) and this script gives the
staff one its own mark. The treatment is a straight palette swap of the existing
brand icon — the arrow stays, the navy and the amber trade places — which reads
as the same family at a glance and as a different app in a row of four.

    python3 tools/one-off/make-staff-pwa-icons.py        # from the repo root

Reads  public/images/{pwa-192,pwa-512,pwa-maskable-512,apple-touch-icon,
                       favicon-32x32,favicon-48x48,favicon}.{png,ico}
Writes public/images/staff-*.{png,ico}
"""

from pathlib import Path

try:
    from PIL import Image
except ImportError:  # pragma: no cover - the environment has Pillow
    raise SystemExit('Pillow is required: pip install pillow')

ROOT = Path(__file__).resolve().parents[2]
IMAGES = ROOT / 'public' / 'images'

# The brand pair. Anything within this distance of either is swapped; everything
# else (white pixels inside the arrow head, antialiased edges) is left alone, so
# the shape keeps its smooth corners.
NAVY = (11, 23, 40)      # #0B1728
AMBER = (242, 179, 61)   # #F2B33D
TOLERANCE = 60


def near(pixel, colour):
    return sum((int(pixel[i]) - colour[i]) ** 2 for i in range(3)) ** 0.5 <= TOLERANCE


def swap(image):
    image = image.convert('RGBA')
    pixels = image.load()
    for y in range(image.height):
        for x in range(image.width):
            r, g, b, a = pixels[x, y]
            if a == 0:
                continue
            if near((r, g, b), NAVY):
                pixels[x, y] = (*AMBER, a)
            elif near((r, g, b), AMBER):
                pixels[x, y] = (*NAVY, a)
    return image


SOURCES = [
    'pwa-192.png',
    'pwa-512.png',
    'pwa-maskable-512.png',
    'apple-touch-icon.png',
    'favicon-32x32.png',
    'favicon-48x48.png',
    'favicon.ico',
]


def main():
    written = []
    for name in SOURCES:
        source = IMAGES / name
        if not source.exists():
            print(f'  · {name}: not present, skipped')
            continue

        target = IMAGES / f'staff-{name}'
        image = Image.open(source)
        swap(image).save(target)
        written.append(target.name)

    print(f'  · wrote {len(written)} icon(s): {", ".join(written)}')


if __name__ == '__main__':
    main()
