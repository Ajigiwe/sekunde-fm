"""Raster exports from the traced polygons: a transparent PNG and an
apple-touch-icon on a navy tile. Uses the same geometry as logo.svg."""
import json
from PIL import Image, ImageDraw

poly = json.load(open("storage/logo-polygons.json", encoding="utf-8"))
W, H = poly["size"]
NAVY = (0x00, 0x14, 0x28, 255)


def poly_area(path):
    return abs(sum(path[i][0] * path[(i + 1) % len(path)][1] - path[(i + 1) % len(path)][0] * path[i][1]
                   for i in range(len(path)))) / 2.0


def inside(point, path):
    x, y = point
    hit = False
    n = len(path)
    for i in range(n):
        x1, y1 = path[i]
        x2, y2 = path[(i + 1) % n]
        if (y1 > y) != (y2 > y):
            xin = x1 + (y - y1) * (x2 - x1) / (y2 - y1)
            if x < xin:
                hit = not hit
    return hit


def render(target_w, background=None, pad=0.0, invert_navy=False):
    scale = (target_w * (1 - 2 * pad)) / W
    tw, th = int(round(W * scale)), int(round(H * scale))
    if background is None:
        canvas_w, canvas_h = tw, th
    else:
        canvas_w, canvas_h = int(round(tw * (1 + 2 * pad))), int(round(th * (1 + 2 * pad)))
    img = Image.new("RGBA", (canvas_w, canvas_h), background or (0, 0, 0, 0))
    ox, oy = (canvas_w - tw) // 2, (canvas_h - th) // 2

    for layer in poly["layers"]:
        hexcol = layer["colour"]
        if invert_navy and hexcol.upper() == "#001428":
            hexcol = "#FAF5F5"   # navy shapes would disappear into a navy tile
        colour = tuple(int(hexcol[i:i + 2], 16) for i in (1, 3, 5)) + (255,)
        paths = sorted(layer["paths"], key=lambda p: -poly_area(p))
        mask = Image.new("L", (canvas_w, canvas_h), 0)
        md = ImageDraw.Draw(mask)
        outers = []
        for path in paths:
            pts = [(ox + x * scale, oy + y * scale) for x, y in path]
            cx = sum(p[0] for p in pts) / len(pts)
            cy = sum(p[1] for p in pts) / len(pts)
            hole = sum(1 for o in outers if inside((cx, cy), o)) % 2 == 1
            md.polygon(pts, fill=0 if hole else 255)
            if not hole:
                outers.append(pts)
        img.paste(Image.new("RGBA", img.size, colour), (0, 0), mask)
    return img


def main():
    render(1024).save("public/assets/img/logo-1024.png", "PNG", optimize=True)

    # square app icon: navy tile, logo centred at ~72% of the width
    icon = Image.new("RGBA", (180, 180), NAVY)
    mark = render(int(180 * 0.72), invert_navy=True)
    icon.alpha_composite(mark, ((180 - mark.size[0]) // 2, (180 - mark.size[1]) // 2))
    icon.convert("RGB").save("public/assets/img/apple-touch-icon.png", "PNG", optimize=True)

    for path in ("public/assets/img/logo-1024.png", "public/assets/img/apple-touch-icon.png"):
        im = Image.open(path)
        alpha = list(im.convert("RGBA").split()[-1].getdata())
        inked = sum(1 for v in alpha if v > 32)
        print(f"  {path.split('/')[-1]:22} {im.size[0]}x{im.size[1]}  inked={inked * 100 / (im.size[0] * im.size[1]):.1f}%")


if __name__ == "__main__":
    main()
