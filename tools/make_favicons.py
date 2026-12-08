"""Build favicon candidates from the traced logo, then the final icon set.

The logo is a wide wordmark (621x435), which turns to mush at 16px. Two honest
options keep the real artwork: the whole mark on a navy tile, or just the leading
glyph cropped out of it. A typographic monogram is the third.

    python tools/make_favicons.py candidates   # previews for judging
    python tools/make_favicons.py build        # final icon set
"""

import json
import struct
import sys
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parent.parent
POLY = json.loads((ROOT / "storage/logo-polygons.json").read_text(encoding="utf-8"))
IMG = ROOT / "public/assets/img"

NAVY = (0, 20, 40, 255)
GOLD = (255, 200, 60, 255)
RED = (193, 18, 31, 255)

# logo.svg geometry, used to place the crop
W, H = 621.0, 435.0


def polygons():
    """[(colour, [(x, y), ...]), ...] from the trace (layers -> paths)."""
    out = []
    for layer in POLY.get("layers", []):
        colour = layer.get("colour") or layer.get("fill") or "#001428"
        rgb = tuple(int(colour.lstrip("#")[i:i + 2], 16) for i in (0, 2, 4)) + (255,)
        for path in layer.get("paths", []):
            out.append((rgb, [(float(p[0]), float(p[1])) for p in path]))
    return out


CREAM = (247, 243, 234, 255)


def render(size, crop=None, pad=0.06, bg=NAVY, radius=0.22, invert=False, mono=False):
    """Square icon: tile with the logo centred and scaled.

    invert  - the mark's navy becomes cream, for a dark tile.
    mono    - every shape drawn navy, for a light tile at tab size, where gold on
              cream is too faint to read.
    """
    ss = 4  # supersample, then downscale: cheap anti-aliasing
    n = size * ss
    img = Image.new("RGBA", (n, n), (0, 0, 0, 0))
    draw = ImageDraw.Draw(img)
    draw.rounded_rectangle([0, 0, n - 1, n - 1], radius=int(n * radius), fill=bg)

    x0, y0, x1, y1 = crop or (0.0, 0.0, W, H)
    # centre on the ink inside the crop, not on the crop box: the trace has
    # whitespace margins that would otherwise shove the glyph into a corner
    ink = [(x, y) for _, pts in polygons() for x, y in pts if x0 <= x <= x1 and y0 <= y <= y1]
    if ink:
        x0, x1 = min(p[0] for p in ink), max(p[0] for p in ink)
        y0, y1 = min(p[1] for p in ink), max(p[1] for p in ink)
    cw, ch = x1 - x0, y1 - y0
    inner = n * (1 - 2 * pad)
    scale = min(inner / cw, inner / ch)
    ox = (n - cw * scale) / 2 - x0 * scale
    oy = (n - ch * scale) / 2 - y0 * scale

    for rgb, pts in polygons():
        moved = [(ox + x * scale, oy + y * scale) for x, y in pts]
        # the mark's own navy would vanish into a navy tile: draw it in cream
        if mono:
            fill = (0, 20, 40, 255)
        elif invert and rgb[:3] == (0, 20, 40):
            fill = CREAM
        else:
            fill = rgb
        if len(moved) >= 3:
            draw.polygon(moved, fill=fill)

    return img.resize((size, size), Image.LANCZOS)


def glyph_tile(size, crop, pad=0.12, radius=0.22, bg=NAVY):
    """Navy tile holding one glyph, cut from a rendered bitmap.

    The trace merges every letter of a colour into a single path, so clipping
    polygons by hand would drag neighbouring letters in. Rasterising the whole
    mark once and cropping the pixels is exact.
    """
    big_w = 2048
    big_h = int(round(big_w * H / W))
    layer = Image.new("RGBA", (big_w, big_h), (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    k = big_w / W
    for rgb, pts in polygons():
        d.polygon([(x * k, y * k) for x, y in pts], fill=rgb)

    x0, y0, x1, y1 = [v * k for v in crop]
    ink = layer.crop((int(x0), int(y0), int(x1), int(y1))).getbbox()
    if ink is None:
        return Image.new("RGBA", (size, size), bg)
    glyph = layer.crop((int(x0) + ink[0], int(y0) + ink[1], int(x0) + ink[2], int(y0) + ink[3]))

    n = size * 4
    tile = Image.new("RGBA", (n, n), (0, 0, 0, 0))
    ImageDraw.Draw(tile).rounded_rectangle([0, 0, n - 1, n - 1], radius=int(n * radius), fill=bg)
    inner = int(n * (1 - 2 * pad))
    ratio = min(inner / glyph.width, inner / glyph.height)
    g = glyph.resize((max(1, int(glyph.width * ratio)), max(1, int(glyph.height * ratio))), Image.LANCZOS)
    tile.alpha_composite(g, ((n - g.width) // 2, (n - g.height) // 2))
    return tile.resize((size, size), Image.LANCZOS)


def monogram(size, font_path, text="S", pad=0.02):
    """Typographic fallback: gold letter on the navy tile."""
    ss = 4
    n = size * ss
    img = Image.new("RGBA", (n, n), (0, 0, 0, 0))
    draw = ImageDraw.Draw(img)
    draw.rounded_rectangle([0, 0, n - 1, n - 1], radius=int(n * 0.22), fill=NAVY)
    font = ImageFont.truetype(str(font_path), int(n * 0.74))
    box = draw.textbbox((0, 0), text, font=font)
    draw.text(
        ((n - (box[2] - box[0])) / 2 - box[0], (n - (box[3] - box[1])) / 2 - box[1] - n * 0.03),
        text, font=font, fill=GOLD,
    )
    return img.resize((size, size), Image.LANCZOS)


def ico(images, path):
    """Multi-resolution .ico with classic BMP (DIB) entries.

    PNG-compressed ICO entries are legal but a few parsers reject them, which
    shows up as a generic icon in the tab. DIB entries are accepted everywhere,
    so this writes them by hand: 40-byte BITMAPINFOHEADER, bottom-up BGRA pixels,
    then a 1-bit AND mask.
    """
    entries, blobs = [], []
    for im in sorted(images, key=lambda i: i.width):
        im = im.convert("RGBA")
        n = im.width
        pixels = im.load()

        header = struct.pack(
            "<IiiHHIIiiII", 40, n, n * 2, 1, 32, 0, n * n * 4, 0, 0, 0, 0
        )
        xor = bytearray()
        for y in range(n - 1, -1, -1):            # bottom-up rows
            for x in range(n):
                r, g, b, a = pixels[x, y]
                xor += bytes((b, g, r, a))
        mask_row = ((n + 31) // 32) * 4            # 1bpp, padded to 4 bytes
        and_mask = bytes(mask_row * n)

        blob = header + bytes(xor) + and_mask
        blobs.append(blob)
        entries.append(struct.pack(
            "<BBBBHHII",
            0 if n >= 256 else n,
            0 if n >= 256 else n,
            0, 0, 1, 32, len(blob), 0,     # offset patched below
        ))

    offset = 6 + 16 * len(entries)
    directory = b""
    for entry, blob in zip(entries, blobs):
        directory += entry[:12] + struct.pack("<I", offset) + entry[16:]
        offset += len(blob)

    path.write_bytes(struct.pack("<HHH", 0, 1, len(entries)) + directory + b"".join(blobs))


def candidates():
    out = ROOT / "storage/favicon-candidates"
    out.mkdir(parents=True, exist_ok=True)
    fonts = [
        Path("C:/Windows/Fonts/segoeuib.ttf"),
        Path("C:/Windows/Fonts/arialbd.ttf"),
    ]
    font = next((f for f in fonts if f.is_file()), None)

    # the leading glyph of the wordmark sits in the first ~150 units
    variants = {
        "a-whole-logo": lambda s: render(s, pad=0.08),
        "b-leading-glyph": lambda s: glyph_tile(s, (4, 60, 175, 435), pad=0.10),
        "c-monogram": (lambda s: monogram(s, font)) if font else None,
    }
    for name, fn in variants.items():
        if fn is None:
            continue
        for size in (32, 64, 180):
            fn(size).save(out / f"{name}-{size}.png")
        print(f"  {name}: 32/64/180 written")
    print(f"  -> {out}")


def build():
    """The icon set the site actually uses: the real logo on the brand navy.

    The wordmark is wide, so it is scaled to fit with a little padding rather than
    cropped; at tab size it reads as a logo rather than as letters.
    """
    # A cream tile reads in a light tab bar and in a dark one; a navy tile only
    # reads in one of them. 16px goes monochrome because gold on cream vanishes.
    small = {
        "favicon-16.png": render(16, pad=0.06, bg=CREAM, mono=True),
        "favicon-32.png": render(32, pad=0.07, bg=CREAM),
        "favicon-48.png": render(48, pad=0.07, bg=CREAM),
    }
    large = {
        "apple-touch-icon.png": render(180, pad=0.12, radius=0.20, bg=CREAM),
        "icon-192.png": render(192, pad=0.12, radius=0.20, bg=CREAM),
        "icon-512.png": render(512, pad=0.12, radius=0.20, bg=CREAM),
    }
    for name, im in {**small, **large}.items():
        im.save(IMG / name)
        print(f"  {name:22} {im.width}x{im.height}  {(IMG / name).stat().st_size:,} bytes")

    ico([small["favicon-16.png"], small["favicon-32.png"], small["favicon-48.png"]],
        IMG / "favicon.ico")
    print(f"  {'favicon.ico':22} 16+32+48  {(IMG / 'favicon.ico').stat().st_size:,} bytes")
    (IMG / "favicon-2026.ico").write_bytes((IMG / "favicon.ico").read_bytes())
    print(f"  {'favicon-2026.ico':22} copy     {(IMG / 'favicon-2026.ico').stat().st_size:,} bytes")

    # Vector icon: the traced paths themselves, not a bitmap, so it stays sharp.
    parts = [
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" role="img" aria-label="Sekunde FM">',
        '<rect width="128" height="128" rx="26" fill="#F7F3EA"/>',
    ]
    pad = 0.07 * 128
    scale = (128 - 2 * pad) / max(W, H)
    ox = (128 - W * scale) / 2
    oy = (128 - H * scale) / 2
    for rgb, pts in polygons():
        d = "M" + " L".join(f"{ox + x * scale:.1f},{oy + y * scale:.1f}" for x, y in pts) + " Z"
        colour = f"{rgb[0]:02X}{rgb[1]:02X}{rgb[2]:02X}"
        parts.append(f'<path fill="#{colour}" d="{d}"/>')
    parts.append("</svg>")
    (IMG / "favicon.svg").write_text(chr(10).join(parts) + chr(10), encoding="utf-8")
    print(f"  {'favicon.svg':22} 128x128  {(IMG / 'favicon.svg').stat().st_size:,} bytes  (vector)")

    # Browsers, feed readers and search crawlers ask for /favicon.ico directly.
    (ROOT / "public/favicon.ico").write_bytes((IMG / "favicon.ico").read_bytes())
    (ROOT / "public/favicon-2026.ico").write_bytes((IMG / "favicon.ico").read_bytes())
    print(f"  {'public/favicon-2026.ico':22} root copy  {(ROOT / 'public/favicon-2026.ico').stat().st_size:,} bytes")



if __name__ == "__main__":
    mode = sys.argv[1] if len(sys.argv) > 1 else "candidates"
    candidates() if mode == "candidates" else build()
