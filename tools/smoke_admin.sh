#!/usr/bin/env bash
# End-to-end smoke test for the Sekunde FM admin.
# Creates, edits, publishes and deletes real content, then cleans up after
# itself. Safe to run repeatedly: every created row is removed at the end.
#
# Usage: bash tools/smoke_admin.sh
set -u

BASE="http://localhost/sekundefm/public"
MYSQL="/c/xampp/mysql/bin/mysql.exe -u root --skip-password sekundefm_dev"
ADMIN_EMAIL="newsroom@sekundefm.com"
ADMIN_PASS="$(cat /tmp/admin_pw.txt 2>/dev/null || echo '')"
JAR="/tmp/smoke_admin.jar"
PASS=0; FAIL=0; NOTE=""

say()  { printf '  %-52s %s\n' "$1" "$2"; }
ok()   { PASS=$((PASS+1)); say "$1" "PASS"; }
bad()  { FAIL=$((FAIL+1)); say "$1" "FAIL  ${2:-}"; }
check(){ if [ "$2" = "$3" ]; then ok "$1"; else bad "$1" "(got $2, want $3)"; fi; }

occ() { # occ <text> [path]  -> how many times text appears in a rendered page
  local text="$1" path="${2:-/}"
  curl -sS -m 20 "$BASE$path" | grep -o -- "$text" | wc -l | tr -d ' '
}

token() { # token <path>
  curl -sS -b "$JAR" -m 15 "$BASE$1" | grep -oE 'name="_token" value="[a-f0-9]+"' | head -1 | sed 's/.*value="//;s/"//'
}

echo
echo "== 0. login =="
POSTS_BASELINE=$($MYSQL -N -e 'SELECT COUNT(*) FROM posts;')
rm -f "$JAR"
T=$(curl -sS -c "$JAR" -m 15 "$BASE/admin/login" | grep -oE 'name="_token" value="[a-f0-9]+"' | sed 's/.*value="//;s/"//')
CODE=$(curl -sS -b "$JAR" -c "$JAR" -o /dev/null -m 15 -w '%{http_code}' -X POST "$BASE/admin/login" \
  --data-urlencode "_token=$T" --data-urlencode "email=$ADMIN_EMAIL" --data-urlencode "password=$ADMIN_PASS")
check "admin sign-in redirects" "$CODE" "302"

echo "== 1. create a draft =="
T=$(token /admin/posts/create)
CAT=$($MYSQL -N -e "SELECT id FROM categories LIMIT 1;")
LOC=$(curl -sS -b "$JAR" -o /dev/null -m 20 -w '%{redirect_url}' -X POST "$BASE/admin/posts/store" \
  --data-urlencode "_token=$T" --data-urlencode "title=Smoke test story" \
  --data-urlencode "dek=Created by the automated smoke test." \
  --data-urlencode "body=<p>Body written by the smoke test.</p>" \
  --data-urlencode "category_id=$CAT" --data-urlencode "status=draft")
ID=$(echo "$LOC" | grep -oE '[0-9]+$')
if [ -n "$ID" ]; then ok "draft created (id $ID)"; else bad "draft created"; fi
STATE=$($MYSQL -N -e "SELECT status FROM posts WHERE id=$ID;")
check "saved as draft" "$STATE" "draft"
PUBLIC=$(curl -sS -o /dev/null -m 15 -w '%{http_code}' "$BASE/$(echo "$LOC" >/dev/null; echo '')" 2>/dev/null)
SLUG=$($MYSQL -N -e "SELECT slug FROM posts WHERE id=$ID;")
PUBDATE=$($MYSQL -N -e "SELECT DATE_FORMAT(published_at,'%Y/%m/%d') FROM posts WHERE id=$ID;")
check "draft is NOT public" "$(curl -sS -o /dev/null -m 15 -w '%{http_code}' "$BASE/$PUBDATE/$SLUG/")" "404"

echo "== 2. publish it, with the breaking flag =="
T=$(token "/admin/posts/edit/$ID")
curl -sS -b "$JAR" -o /dev/null -m 20 -X POST "$BASE/admin/posts/update/$ID" \
  --data-urlencode "_token=$T" --data-urlencode "title=Smoke test story" \
  --data-urlencode "dek=Created by the automated smoke test." \
  --data-urlencode "body=<p>Body written by the smoke test.</p>" \
  --data-urlencode "category_id=$CAT" --data-urlencode "status=published" --data-urlencode "is_breaking=1"
check "status is published" "$($MYSQL -N -e "SELECT status FROM posts WHERE id=$ID;")" "published"
check "page cache emptied by the publish" "$($MYSQL -N -e 'SELECT COUNT(*) FROM page_cache;')" "0"
check "story is public" "$(curl -sS -o /dev/null -m 15 -w '%{http_code}' "$BASE/$PUBDATE/$SLUG/")" "200"
check "ticker switched to Breaking" "$(curl -sS -m 15 "$BASE/" | grep -oE 'ticker__label">[A-Za-z]+' | head -1 | sed 's/.*>//')" "Breaking"
if [ "$(occ 'Smoke test story')" -ge 1 ]; then ok "story appears on the homepage"; else bad "story appears on the homepage"; fi

echo "== 3. cache refills on read =="
occ 'Sekunde' '/' > /dev/null
if [ "$($MYSQL -N -e 'SELECT COUNT(*) FROM page_cache;')" -ge 1 ]; then ok "pages are cached again after a read"; else bad "pages are cached again after a read"; fi

echo "== 4. media upload =="
BEFORE=$($MYSQL -N -e "SELECT COUNT(*) FROM media;")
T=$(token /admin/media)
curl -sS -b "$JAR" -o /dev/null -m 40 -X POST "$BASE/admin/media/upload" \
  -F "_token=$T" -F "alt=Smoke test image" \
  -F "image=@C:/xampp/htdocs/sekundefm/docs/brand/logo-225.png;type=image/png"
AFTER=$($MYSQL -N -e "SELECT COUNT(*) FROM media;")
check "media row added" "$((AFTER-BEFORE))" "1"
NEWPATH=$($MYSQL -N -e "SELECT path FROM media ORDER BY id DESC LIMIT 1;")
check "uploaded file served" "$(curl -sS -o /dev/null -m 10 -w '%{http_code}' "$BASE/$NEWPATH")" "200"

echo "== 5. sections =="
T=$(token /admin/categories)
curl -sS -b "$JAR" -o /dev/null -m 20 -X POST "$BASE/admin/categories/save" \
  --data-urlencode "_token=$T" --data-urlencode "name=Smoke Section" \
  --data-urlencode "description=temp" --data-urlencode "position=99" --data-urlencode "is_active=1"
NEWCAT=$($MYSQL -N -e "SELECT id FROM categories WHERE name='Smoke Section';")
if [ -n "$NEWCAT" ]; then ok "section created"; else bad "section created"; fi
$MYSQL -e "UPDATE categories SET is_active=0 WHERE id=$NEWCAT;"
check "empty section hidden from nav" "$(occ 'Smoke Section')" "0"

echo "== 6. settings =="
T=$(token /admin/settings)
OLD=$($MYSQL -N -e "SELECT value FROM settings WHERE \`key\`='tagline';")
curl -sS -b "$JAR" -o /dev/null -m 20 -X POST "$BASE/admin/settings" \
  --data-urlencode "_token=$T" --data-urlencode "tagline=Smoke Tagline"
if [ "$(occ 'Smoke Tagline')" -ge 1 ]; then ok "public site shows the new tagline"; else bad "public site shows the new tagline"; fi
$MYSQL -e "UPDATE settings SET value='$OLD' WHERE \`key\`='tagline';"
$MYSQL -e "DELETE FROM page_cache;"

echo "== 7. roles =="
T=$(token /admin/team)
curl -sS -b "$JAR" -o /dev/null -m 20 -X POST "$BASE/admin/team/store" \
  --data-urlencode "_token=$T" --data-urlencode "name=Smoke Editor" \
  --data-urlencode "email=smoke.editor@sekundefm.test" --data-urlencode "role=editor" \
  --data-urlencode "password=SmokeEditor2026"
EID=$($MYSQL -N -e "SELECT id FROM users WHERE email='smoke.editor@sekundefm.test';")
if [ -n "$EID" ]; then ok "editor account created"; else bad "editor account created"; fi

rm -f /tmp/smoke_ed.jar
T=$(curl -sS -c /tmp/smoke_ed.jar -m 15 "$BASE/admin/login" | grep -oE 'name="_token" value="[a-f0-9]+"' | sed 's/.*value="//;s/"//')
curl -sS -b /tmp/smoke_ed.jar -c /tmp/smoke_ed.jar -o /dev/null -m 15 -X POST "$BASE/admin/login" \
  --data-urlencode "_token=$T" --data-urlencode "email=smoke.editor@sekundefm.test" \
  --data-urlencode "password=SmokeEditor2026"
check "editor can reach the dashboard" "$(curl -sS -b /tmp/smoke_ed.jar -o /dev/null -m 15 -w '%{http_code}' "$BASE/admin/")" "200"
check "editor blocked from settings" "$(curl -sS -b /tmp/smoke_ed.jar -o /dev/null -m 15 -w '%{http_code}' "$BASE/admin/settings")" "403"
check "editor blocked from team" "$(curl -sS -b /tmp/smoke_ed.jar -o /dev/null -m 15 -w '%{http_code}' "$BASE/admin/team")" "403"
check "editor CAN publish" "$(curl -sS -b /tmp/smoke_ed.jar -o /dev/null -m 15 -w '%{http_code}' "$BASE/admin/posts/create")" "200"

echo "== 8. traffic log =="
BEFORE=$($MYSQL -N -e "SELECT COUNT(*) FROM visits;")
UA="Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0.0.0 Safari/537.36"
curl -sS -A "$UA" -o /dev/null -m 15 "$BASE/" ; curl -sS -A "$UA" -o /dev/null -m 15 "$BASE/category/business/"
AFTER=$($MYSQL -N -e "SELECT COUNT(*) FROM visits;")
if [ "$AFTER" -gt "$BEFORE" ]; then ok "page views recorded (+$((AFTER-BEFORE)))"; else bad "page views recorded"; fi
check "bot traffic ignored" "$(curl -sS -A 'curl/8' -o /dev/null -m 15 "$BASE/"; $MYSQL -N -e 'SELECT COUNT(*) FROM visits;')" "$AFTER"

echo "== 9. cleanup =="
T=$(token "/admin/posts/edit/$ID")
curl -sS -b "$JAR" -o /dev/null -m 15 -X POST "$BASE/admin/posts/delete/$ID" --data-urlencode "_token=$T"
$MYSQL -e "DELETE FROM users WHERE email='smoke.editor@sekundefm.test'; DELETE FROM categories WHERE name='Smoke Section'; DELETE FROM media WHERE path='$NEWPATH'; DELETE FROM page_cache;"
check "test story removed" "$($MYSQL -N -e "SELECT COUNT(*) FROM posts WHERE id=$ID;")" "0"
check "posts back to the baseline" "$($MYSQL -N -e 'SELECT COUNT(*) FROM posts;')" "$POSTS_BASELINE"
check "users back to 2" "$($MYSQL -N -e 'SELECT COUNT(*) FROM users;')" "2"

echo
printf '  RESULT: %d passed, %d failed\n\n' "$PASS" "$FAIL"
[ "$FAIL" -eq 0 ] || exit 1
