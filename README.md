# Sekunde FM — site prototype

A static HTML/CSS/JS rebuild of the Sekunde FM (107.5 MHz, Sekondi-Takoradi) website.
No build step, no framework, no dependencies — open `index.html` or serve the folder.

## Pages

| File | Page |
| --- | --- |
| `index.html` | Home: lead story, latest rail, world/business, sport & showbiz, schedule, ways to listen |
| `news.html` | Archive with section filter chips and pagination |
| `article.html` | Story page: key points summary, byline, share, related stories |
| `programmes.html` | Schedule with day tabs |
| `about.html` | About the station |
| `contact.html` | Contact form, details, map block |

## Shared files

- `assets/css/main.css` — all styling, design tokens at the top
- `assets/js/main.js` — clock, nav drawer, search, filters, day tabs, persistent player, share, toasts
- `assets/img/` — station logo and story photography

## Running locally

```bash
python -m http.server 8000
```

Then open http://127.0.0.1:8000

## Notes

This is a design prototype. The contact and newsletter forms show a confirmation toast
instead of submitting, search routes to the archive without filtering, and the player
toggles its state without a real stream URL.
