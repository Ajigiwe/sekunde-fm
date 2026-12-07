"""Compose the 1200x630 share card from the traced logo (no type stand-in)."""
import sys
from PIL import Image, ImageDraw, ImageFont

sys.path.insert(0, "tools")
from export_logo_png import render  # noqa: E402  (same polygons as logo.svg)

W, H = 1200, 630
NAVY = (0x00, 0x14, 0x28)
VIOLET = (0x27, 0x07, 0xEB)
GOLD = (0xFF, 0xC8, 0x3C)
RED = (0xC1, 0x12, 0x1F)
CREAM = (0xFA, 0xF5, 0xF5)
MUTED = (0x8F, 0xA3, 0xB8)

card = Image.new("RGB", (W, H), NAVY)

# soft violet wash in the top-right corner
glow = Image.new("RGB", (W, H), NAVY)
gd = ImageDraw.Draw(glow)
for i in range(60):
    r = 470 - i * 6
    step = i / 60
    col = tuple(int(NAVY[c] + (VIOLET[c] - NAVY[c]) * (0.11 * (1 - step))) for c in range(3))
    gd.ellipse([W - 150 - r, -r + 130, W - 150 + r, r + 130], fill=col)
card = Image.blend(card, glow, 0.6)
d = ImageDraw.Draw(card)

# accent rule, gold over red, echoing the palette used on the site
d.rectangle([72, 74, 72 + 96, 74 + 8], fill=GOLD)
d.rectangle([72, 74, 72 + 30, 74 + 8], fill=RED)

# the real logo, with navy lifted to cream so it reads on the dark field
logo_w = 300
logo = render(logo_w, invert_navy=True)
card.paste(logo, (72, 118), logo)

# tagline + station line
tag = ImageFont.truetype(r"C:\Windows\Fonts\segoeuib.ttf", 42)
small = ImageFont.truetype(r"C:\Windows\Fonts\segoeui.ttf", 26)
d.text((74, 118 + logo.size[1] + 26), "Adze Papa Aba Fie", font=tag, fill=(0xD8, 0xDF, 0xE8))

# footer
d.rectangle([72, 520, 72 + 1056, 520 + 1], fill=(0x1E, 0x33, 0x4C))
d.text((72, 546), "News  ·  Politics  ·  Business  ·  Sport", font=small, fill=MUTED)
host = "sekundefm.com"
d.text((W - 72 - d.textlength(host, font=small), 546), host, font=small, fill=GOLD)

card.save("public/assets/img/og-default.jpg", "JPEG", quality=88, optimize=True, progressive=True)

# report what went in, so the result is checkable without seeing it
px = card.load()
non_navy = sum(1 for y in range(H) for x in range(W) if px[x, y] != NAVY)
logo_alpha = logo.split()[-1]
logo_ink = sum(1 for v in logo_alpha.getdata() if v > 32)
print(f"  card {W}x{H}, logo {logo.size[0]}x{logo.size[1]} placed at (72,118)")
print(f"  logo ink {logo_ink * 100 / (logo.size[0] * logo.size[1]):.1f}% of its box, "
      f"{non_navy * 100 / (W * H):.1f}% of the card is non-navy")
