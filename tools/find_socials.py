"""Find every social-media link the old WordPress site mentioned.

Reads the REST-API backup (posts, pages, media captions, site settings) plus any
theme/plugin files that came down with it, and prints the distinct profile URLs.
"""

import collections
import json
import re
import zipfile

ARCHIVE = "storage/backups/wordpress-2026-12-07-0057.zip"

HOSTS = (
    "facebook", "fb.com", "twitter", "x.com", "instagram", "youtube",
    "tiktok", "whatsapp", "wa.me", "linkedin", "threads", "telegram",
    "snapchat", "t.me",
)

URL_RE = re.compile(
    r"https?://(?:www\.)?(?:%s)\.[a-z.]{2,6}/[^\"'<>\s)\\]*" % "|".join(HOSTS),
    re.IGNORECASE,
)

# Social profile URLs that only ever appear as leftover markup, not as a link.
NOISE = ("/sharer", "/share?", "platform.twitter.com", "/intent/tweet", "/plugins/")


def clean(url: str) -> str:
    url = url.rstrip(".,;:/")
    url = url.replace("\\/", "/")
    return url


def main() -> None:
    z = zipfile.ZipFile(ARCHIVE)
    names = z.namelist()
    print(f"  archive: {len(names)} entries")

    buckets = collections.defaultdict(collections.Counter)
    for name in names:
        if not name.lower().endswith((".json", ".php", ".html", ".txt")):
            continue
        try:
            text = z.read(name).decode("utf-8", "ignore")
        except Exception:
            continue
        for m in URL_RE.finditer(text):
            url = clean(m.group(0))
            if any(n in url.lower() for n in NOISE):
                continue
            # which piece of content mentioned it
            kind = "post/page content"
            low = name.lower()
            if "theme" in low or low.endswith(".php"):
                kind = "theme files"
            elif "settings" in low or "site" in low:
                kind = "site settings"
            buckets[kind][url] += 1

    total = sum(sum(c.values()) for c in buckets.values())
    print(f"  {total} link mentions\n")
    if not total:
        print("  nothing found")
        return
    for kind, counter in buckets.items():
        print(f"  [{kind}]")
        for url, count in counter.most_common(20):
            print(f"    {count:3}x  {url[:100]}")
        print()


if __name__ == "__main__":
    main()
