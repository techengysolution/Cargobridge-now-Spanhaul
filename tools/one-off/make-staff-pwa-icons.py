#!/usr/bin/env python3
"""Draw the staff portal's app icon: a carton, not an arrow.

History, because the second version is the interesting one:

The owner's words, 26 September 2026: *"when you download any of the apps, the
domain changes to the spanhaul or track domain."* Part of what he was looking at
was that every installed app was called **Spanhaul** with the **same icon**.

So each portal got its own name and the staff icon became a palette swap of the
tracking arrow — the same hand, a different app. Then he sent his home screen:

    "Still after installing the freight app it opens the track domain instead"

and the screenshot answered it. Two icons sat two rows apart, both **arrows**,
one navy-on-amber and one amber-on-navy. On a phone that is not a difference;
it is the same app twice. A person cannot be expected to read a color swap the
way a designer reads it — the shape has to be different.

So the staff app is now a **carton** — the thing the staff app is actually for
(receiving, verifying, handing over packages) — on the amber field, while the
tracking app keeps the arrow on navy and the console keeps the S. Three
silhouettes, three apps, no reading required:

    tracking   navy field   amber arrow
    staff      amber field  navy carton
    control    navy field   amber S

    python3 tools/one-off/make-staff-pwa-icons.py        # from the repo root

Writes public/images/staff-{pwa-192,pwa-512,pwa-maskable-512,apple-touch-icon,
favicon-32x32,favicon-48x48}.{png,ico}

No source images are read: the carton is drawn here, so the recipe is the file.
"""

from pathlib import Path

try:
    from PIL import Image, ImageDraw
except ImportError:  # pragma: no cover - the environment has Pillow
    raise SystemExit('Pillow is required: pip install pillow')

ROOT = Path(__file__).resolve().parents[2]
IMAGES = ROOT / 'public' / 'images'

AMBER = (242, 179, 61, 255)     # #F2B33D — the field
NAVY = (11, 23, 40, 255)        # #0B1728 — the carton
NAVY_MID = (28, 48, 74, 255)    # the top face, a shade lighter than the front
NAVY_DEEP = (6, 14, 26, 255)    # the side face, a shade deeper


def rounded_field(size, radius_ratio=0.22, pad_ratio=0.0):
    """The coloured field. `pad_ratio` insets the field for maskable icons."""
    canvas = Image.new('RGBA', (size, size), (0, 0, 0, 0))
    pad = int(size * pad_ratio)
    draw = ImageDraw.Draw(canvas)
    draw.rounded_rectangle(
        [pad, pad, size - 1 - pad, size - 1 - pad],
        radius=int((size - 2 * pad) * radius_ratio),
        fill=AMBER,
    )
    return canvas


def carton(size, scale=1.0):
    """A shipping carton in isometric view: lid, two faces, a tape seam.

    Proper isometric geometry rather than a guessed parallelogram — the first
    attempt at this drew a lid that leaned off the box, which reads as a broken
    shape at 512px and as a blob at 48px. Here the lid is a true diamond around
    the box's top corner, and the two faces hang from its left and right points.

    Everything is a fraction of `size`, so 32px and 512px are the same drawing.
    """
    layer = Image.new('RGBA', (size, size), (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)

    cx = size / 2
    w = size * 0.30 * scale                  # half the box's width
    h = w * 0.52                             # isometric: the lid's half-height
    depth = size * 0.30 * scale              # how tall the vertical faces are
    cy = size * 0.30 * scale + size * (1 - scale) / 2 + h   # the lid's front corner

    lid = [(cx, cy - 2 * h), (cx + w, cy - h), (cx, cy), (cx - w, cy - h)]
    left_face = [(cx - w, cy - h), (cx, cy), (cx, cy + depth), (cx - w, cy - h + depth)]
    right_face = [(cx + w, cy - h), (cx, cy), (cx, cy + depth), (cx + w, cy - h + depth)]

    draw.polygon(lid, fill=NAVY_MID)
    draw.polygon(left_face, fill=NAVY)
    draw.polygon(right_face, fill=NAVY_DEEP)

    # The tape seam: down the front corner and over the lid. Half of what makes
    # the silhouette read as "carton" and not "cube" once it is a small icon.
    tape = max(2, int(size * 0.024 * scale))
    draw.line([(cx, cy - 2 * h), (cx, cy)], fill=AMBER, width=tape)
    draw.line([(cx, cy), (cx, cy + depth)], fill=AMBER, width=tape)

    return layer


def draw_icon(size, maskable=False):
    field = rounded_field(size, radius_ratio=0.5 if maskable else 0.22)
    # Maskable icons are cropped to a circle by some launchers, so the carton
    # keeps well inside the safe zone.
    layer = carton(size, scale=0.78 if maskable else 1.0)
    field.alpha_composite(layer)
    return field


def main():
    written = []

    for size, name, maskable in [
        (192, 'staff-pwa-192.png', False),
        (512, 'staff-pwa-512.png', False),
        (512, 'staff-pwa-maskable-512.png', True),
        (180, 'staff-apple-touch-icon.png', False),
        (32, 'staff-favicon-32x32.png', False),
        (48, 'staff-favicon-48x48.png', False),
    ]:
        target = IMAGES / name
        draw_icon(size, maskable=maskable).save(target)
        written.append(name)

    # A multi-size .ico, so a browser tab picks the right one for its density.
    ico = IMAGES / 'staff-favicon.ico'
    draw_icon(64).save(ico, sizes=[(16, 16), (32, 32), (48, 48), (64, 64)])
    written.append('staff-favicon.ico')

    for name in written:
        path = IMAGES / name
        print(f'  {name:34s} {path.stat().st_size:>7,} bytes')


if __name__ == '__main__':
    print('staff app icons — a carton on amber:')
    main()
