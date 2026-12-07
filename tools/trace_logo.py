"""Trace the flat-colour logo raster into an SVG of polygons.

Pipeline: nearest-palette classification -> mask per colour -> boundary walk
(Moore neighbourhood, 8-connected) -> Ramer-Douglas-Peucker simplify -> path list.
Each mask is re-rasterised and compared with the source mask (IoU) so the trace
is checked, not assumed.
"""
import math
import json
import pathlib
import pathlib
from PIL import Image, ImageDraw

SRC = "docs/brand/logo-225.png"
CROP = (10, 43, 217, 188)          # measured content box
PALETTE = {
    "red":  (0xC1, 0x12, 0x1F),
    "gold": (0xFF, 0xC8, 0x3C),
    "navy": (0x00, 0x14, 0x28),
}
BG = (0xFA, 0xF5, 0xF5)            # cream field in the source; dropped in the SVG
UPSCALE = 3


def classify_hsv(h, s, v):
    """Hue-family split: the source is a photo of a logo, so the fills are gradients.
    Measured bands: red hue wraps 0/360, gold 41-52 deg, navy value <= 70."""
    deg = h * 360.0 / 255.0
    if v < 90 and s > 60:
        return "navy"
    if s > 120 and (deg >= 330 or deg <= 18):
        return "red"
    if s > 90 and 32 <= deg <= 62:
        return "gold"
    return None


def masks(img):
    from PIL import ImageFilter
    w, h = img.size
    smooth = img.filter(ImageFilter.MedianFilter(3))
    hp = smooth.convert("HSV").load()
    out = {}
    for name in PALETTE:
        m = Image.new("L", (w, h), 0)
        d = ImageDraw.Draw(m)
        for y in range(h):
            for x in range(w):
                hh, ss, vv = hp[x, y]
                if classify_hsv(hh, ss, vv) == name:
                    d.point((x, y), 255)
        # close pinholes and bridge a one-pixel split before tracing
        m = m.filter(ImageFilter.MaxFilter(3)).filter(ImageFilter.MinFilter(3))
        out[name] = m
    return out


def trace(mask):
    """Return lists of (x, y) contours in image coordinates, 8-connected walk."""
    w, h = mask.size
    px = mask.load()
    seen = [[False] * w for _ in range(h)]
    contours = []

    def on(x, y):
        return 0 <= x < w and 0 <= y < h and px[x, y] > 127

    for y0 in range(h):
        for x0 in range(w):
            if not on(x0, y0) or seen[y0][x0]:
                continue
            # start only on a boundary pixel
            if on(x0 - 1, y0) and on(x0 + 1, y0) and on(x0, y0 - 1) and on(x0, y0 + 1):
                continue
            contour = []
            x, y = x0, y0
            d = 0  # 0=E 1=SE 2=S 3=SW 4=W 5=NW 6=N 7=NE
            steps = 0
            start = (x, y)
            while True:
                if not seen[y][x]:
                    seen[y][x] = True
                    contour.append((x, y))
                # find next boundary neighbour, preferring to turn right (keeps holes)
                moved = False
                for k in range(8):
                    nd = (d + 6 + k) % 8          # right-hand search
                    dx = [1, 1, 0, -1, -1, -1, 0, 1][nd]
                    dy = [0, 1, 1, 1, 0, -1, -1, -1][nd]
                    nx, ny = x + dx, y + dy
                    if on(nx, ny):
                        x, y, d = nx, ny, nd
                        moved = True
                        break
                if not moved:
                    break
                steps += 1
                if (x, y) == start or steps > w * h * 8:
                    break
            if len(contour) > 3:
                contours.append(contour)
    return contours


def rdp(points, eps):
    if len(points) < 3:
        return points
    x1, y1 = points[0]
    x2, y2 = points[-1]
    dx, dy = x2 - x1, y2 - y1
    norm = math.hypot(dx, dy) or 1e-9
    worst, idx = -1.0, 0
    for i in range(1, len(points) - 1):
        px_, py_ = points[i]
        dist = abs(dy * (px_ - x1) - dx * (py_ - y1)) / norm
        if dist > worst:
            worst, idx = dist, i
    if worst > eps:
        return rdp(points[: idx + 1], eps)[:-1] + rdp(points[idx:], eps)
    return [points[0], points[-1]]


def closed_rdp(points, eps):
    """RDP on a closed ring: split at the point farthest from the first."""
    if len(points) < 4:
        return points
    x0, y0 = points[0]
    far, fi = -1.0, 0
    for i, (x, y) in enumerate(points):
        d = (x - x0) ** 2 + (y - y0) ** 2
        if d > far:
            far, fi = d, i
    a = rdp(points[: fi + 1], eps)
    b = rdp(points[fi:] + [points[0]], eps)
    return a[:-1] + b[:-1]


def area(poly):
    s = 0.0
    for i in range(len(poly)):
        x1, y1 = poly[i]
        x2, y2 = poly[(i + 1) % len(poly)]
        s += x1 * y2 - x2 * y1
    return abs(s) / 2.0


def main():
    img = Image.open(SRC).convert("RGB").crop(CROP)
    w, h = img.size
    img = img.resize((w * UPSCALE, h * UPSCALE), Image.LANCZOS)
    ms = masks(img)

    layers = []
    for name, mask in ms.items():
        contours = trace(mask)
        keep, paths, total = [], [], 0
        for c in contours:
            if len(c) < 12:
                continue
            simp = closed_rdp(c, 1.4)
            if len(simp) < 3 or area(simp) < 60.0:
                continue
            paths.append(simp)
            total += area(simp)
        if not paths:
            continue
        # re-rasterise and compare with the mask to prove the trace is faithful
        check = Image.new("L", mask.size, 0)
        cd = ImageDraw.Draw(check)
        for p in paths:
            cd.polygon(p, fill=255)
        inter = union = 0
        mp, cp = mask.load(), check.load()
        for y in range(0, mask.size[1]):
            for x in range(0, mask.size[0]):
                a, b = mp[x, y] > 127, cp[x, y] > 127
                if a or b:
                    union += 1
                    if a and b:
                        inter += 1
        iou = inter / union if union else 0
        layers.append((name, paths, total, iou))

    layers.sort(key=lambda t: -t[2])

    vb_w, vb_h = w * UPSCALE, h * UPSCALE
    out = [
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {vb_w} {vb_h}" '
        f'width="{vb_w}" height="{vb_h}" role="img" aria-label="Sekunde FM">'
    ]
    for name, paths, total, iou in layers:
        col = "#%02X%02X%02X" % PALETTE[name]
        d = []
        for p in paths:
            d.append("M" + " L".join(f"{x},{y}" for x, y in p) + " Z")
        out.append(f'  <path fill="{col}" fill-rule="evenodd" d="{" ".join(d)}"/>')
    out.append("</svg>")
    svg = "\n".join(out)
    with open("public/assets/img/logo.svg", "w", encoding="utf-8") as fh:
        fh.write(svg)

    # inverse variant for navy surfaces: red and gold stay, navy is lifted to cream
    with open("public/assets/img/logo-inverse.svg", "w", encoding="utf-8") as fh:
        fh.write(svg.replace("#001428", "#FAF5F5"))

    # keep the geometry so PNG exports use the same polygons rather than re-traced art
    payload = {
        "size": [vb_w, vb_h],
        "layers": [{"name": n, "colour": "#%02X%02X%02X" % PALETTE[n], "paths": pp}
                   for n, pp, _t, _i in layers],
    }
    pathlib.Path("storage/logo-polygons.json").write_text(json.dumps(payload), encoding="utf-8")

    print(f"source {w}x{h} -> trace {vb_w}x{vb_h}")
    for name, paths, total, iou in layers:
        print(f"  {name:5} contours={len(paths):3}  area={total:8.0f}  IoU={iou:.3f}")
    print(f"  svg bytes: {len(svg)}  paths: {sum(len(p) for _, p, _, _ in layers)}")


main()
