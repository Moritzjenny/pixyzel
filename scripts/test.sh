#!/usr/bin/env bash
# Startet die Seite mit leerem Raster und prüft die wichtigsten Regeln.
set -euo pipefail
cd "$(dirname "$0")/.."
for f in public/*.php; do php -l "$f" >/dev/null; done

export PIXYZEL_DATA="$(mktemp -d)"
PORT=8391; URL="http://127.0.0.1:$PORT"
if curl -s -o /dev/null "$URL/"; then echo "Port $PORT ist schon belegt"; exit 1; fi
PHP_CLI_SERVER_WORKERS=8 php -S "127.0.0.1:$PORT" -t public >"$PIXYZEL_DATA/server.log" 2>&1 & PID=$!
# Auch die Kindprozesse beenden, sonst antworten sie beim nächsten Lauf mit
trap 'pkill -P $PID || true; kill $PID 2>/dev/null || true; wait $PID 2>/dev/null || true; rm -rf "$PIXYZEL_DATA"' EXIT
for _ in $(seq 50); do curl -fs "$URL/robots.txt" >/dev/null && break; sleep 0.1; done

check() { # Name, erwartet, erhalten
  [ "$2" = "$3" ] && echo "ok    $1" || { echo "FEHLER $1: erwartet '$2', erhalten '$3'"; cat "$PIXYZEL_DATA/server.log"; exit 1; }
}
post() { curl -s -o /dev/null -w '%{http_code}' "$@" "$URL/pixel.php"; }
color() { # Farbe eines Pixels aus dem ausgelieferten PNG
  curl -fs "$URL/canvas.php" -o "$PIXYZEL_DATA/c.png"
  php -r '$i=imagecreatefrompng($argv[1]); echo imagesx($i),"x",imagesy($i)," ",implode(",",array_slice(imagecolorsforindex($i,imagecolorat($i,(int)$argv[2],(int)$argv[3])),0,3));' "$PIXYZEL_DATA/c.png" "$1" "$2"
}
again() { rm -f "$PIXYZEL_DATA"/*/ip/*; } # Wartezeit zurücksetzen

check "leeres Raster ist weiss"   "320x160 255,255,255" "$(color 319 159)"
check "x zu gross"                400 "$(post -d 'x=320&y=0&color=1')"
check "Farbe ungültig"            400 "$(post -d 'x=0&y=0&color=16')"
check "Feld fehlt"                400 "$(post -d 'x=0&y=0')"
check "fremde Website"            403 "$(post -H 'Sec-Fetch-Site: cross-site' -d 'x=0&y=0&color=3')"
check "Pixel setzen"              200 "$(post -d 'x=319&y=159&color=5')"
check "zweiter Pixel gesperrt"    429 "$(post -d 'x=1&y=1&color=5')"
check "Pixel ist rot"             "320x160 229,0,0" "$(color 319 159)"
again
check "Nachbar setzen"            200 "$(post -d 'x=318&y=159&color=13')"
check "Nachbar ist blau"          "320x160 0,0,234" "$(color 318 159)"
check "erster bleibt rot"         "320x160 229,0,0" "$(color 319 159)"
check "Änderungen ab 1"           '2,[819181]' "$(curl -fs "$URL/pixel.php?since=1" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["count"],",",json_encode($d["pixels"]);')"
again
# Viele gleichzeitige Anfragen der gleichen IP: genau eine darf durchkommen
N=$(seq 20 | xargs -P 20 -I{} curl -s -o /dev/null -w '%{http_code}\n' -d 'x={}&y=5&color=3' "$URL/pixel.php" | grep -c 200 || true)
check "gleichzeitig nur ein Pixel" 1 "$N"
check "Anzahl im Titel"           1 "$(curl -fs "$URL/" | grep -c '<title>3 pixels')"

# Mal-Links und Statistik
G='Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'
M='Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/140.0 Safari/537.36'
title() { curl -s "$@" | grep -oE '<title>[^–]*' | sed 's/<title>//; s/ $//'; }
L="$URL/paint.php?x=7&y=8&color=10"
again
check "Link mit HEAD malt nicht"   200 "$(curl -sI -o /dev/null -w '%{http_code}' "$L")"
check "Link als Bild malt nicht"   "Nothing painted" "$(title -H 'Sec-Fetch-Dest: image' "$L")"
check "Vorausladen malt nicht"     "Nothing painted" "$(title -H 'Sec-Purpose: prefetch;prerender' "$L")"
check "Link ungültig"              "Not a pixel" "$(title "$URL/paint.php?x=7&y=8")"
check "Googlebot malt per Link"    "Pixel painted" "$(title -A "$G" "$L")"
check "Link-Pixel ist grün"        "320x160 2,190,1" "$(color 7 8)"
check "Link: warten mit Status 200" "Please wait 200" "$(title -A "$G" "$L") $(curl -s -o /dev/null -w '%{http_code}' "$L")"
again; title -A "$M" -H 'Sec-Fetch-Site: same-origin' "$L" >/dev/null
again; title -A "$M" "$L" >/dev/null
stat() { curl -fs "$URL/stats.php" | grep -oE "<td>$1</td><td>[0-9]+" | grep -oE '[0-9]+$'; }
check "Statistik Googlebot"        1 "$(stat Googlebot)"
check "Statistik Menschen"         1 "$(stat Humans)"
check "Statistik falscher Browser" 1 "$(stat 'Pretending to be a browser')"
check "Statistik Skripte (curl)"   3 "$(stat 'Other bots and scripts')"
check "Startseite hat Mal-Links"   3 "$(curl -fs "$URL/" | grep -c 'href="/paint.php?x=')"
