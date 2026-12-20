<?php
// Gemeinsame Funktionen. Alle Daten liegen ausserhalb des Webordners in pixyzel-data/<Breite>x<Höhe>/.
// Eine neue Rastergrösse startet also leer, das alte Bild bleibt in seinem Ordner erhalten.
//   board.bin    das Raster, 4 Bit pro Pixel (W x H / 2 Bytes), 0 = weiss
//   changes.bin  jeder gesetzte Pixel als 4-Byte-Zahl: (y * W + x) * 16 + Farbe
//   log.tsv      Zeit, x, y, Farbe, anonymisierte IP, User-Agent, Weg (app, post, link), wer
//   stats.json   pro «wer»: Anzahl Pixel und Zeit des letzten
//   ip/          eine leere Datei pro IP (gehasht), Änderungszeit = letzter Pixel
declare(strict_types=1);

const W = 320;
const H = 160;
// Sekunden zwischen zwei Pixeln. Nur scripts/dev.sh setzt die Variable (auf 0), auf dem Server gilt immer 60.
define('COOLDOWN', getenv('PIXYZEL_COOLDOWN') === false ? 60 : (int) getenv('PIXYZEL_COOLDOWN'));
const COLORS = [
    'White' => 'ffffff', 'Light gray' => 'c8c8c8', 'Gray' => '808080', 'Black' => '000000',
    'Pink' => 'ffa7d1', 'Red' => 'e50000', 'Orange' => 'e59500', 'Brown' => 'a06a42',
    'Yellow' => 'e5d900', 'Light green' => '94e044', 'Green' => '02be01', 'Cyan' => '00d3dd',
    'Light blue' => '0083c7', 'Blue' => '0000ea', 'Violet' => 'cf6ee4', 'Purple' => '820080',
];

// Dateifehler nie verschlucken
set_error_handler(function (int $no, string $msg, string $file, int $line) {
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($msg, 0, $no, $file, $line);
});

function dataDir(): string
{
    // Auf dem Server: /home/<konto>/www/pixyzel.com -> /home/<konto>/pixyzel-data
    $dir = (getenv('PIXYZEL_DATA') ?: dirname(__DIR__, 2) . '/pixyzel-data') . '/' . W . 'x' . H;
    if (!is_dir("$dir/ip")) @mkdir("$dir/ip", 0700, true);
    return $dir;
}

/** Führt $fn aus, während die Daten gesperrt sind (LOCK_SH lesen, LOCK_EX schreiben). */
function locked(int $mode, callable $fn): mixed
{
    $dir = dataDir();
    $lock = fopen("$dir/lock", 'c');
    flock($lock, $mode);
    try {
        return $fn($dir);
    } finally {
        fclose($lock);
    }
}

function pixelCount(string $dir): int
{
    clearstatcache();
    return is_file("$dir/changes.bin") ? intdiv(filesize("$dir/changes.bin"), 4) : 0;
}

/** Datei der IP. Bei IPv6 zählt das /64-Netz, sonst hätte ein Anschluss unzählige Adressen. */
function ipHash(string $dir): string
{
    $salt = @file_get_contents("$dir/salt");
    if (!$salt) {
        // 'x' legt nur an, falls es die Datei noch nicht gibt (gleichzeitige Anfragen)
        $f = @fopen("$dir/salt", 'x');
        if ($f) {
            fwrite($f, random_bytes(32));
            fclose($f);
        }
        $salt = file_get_contents("$dir/salt");
    }
    $ip = inet_pton($_SERVER['REMOTE_ADDR']);
    if (strlen($ip) === 16) {
        $mapped = str_starts_with($ip, str_repeat("\0", 10) . "\xff\xff");
        $ip = $mapped ? substr($ip, 12) : substr($ip, 0, 8);
    }
    return substr(hash_hmac('sha256', $ip, $salt), 0, 24);
}

/** Sekunden, bis diese IP wieder malen darf. */
function waitSeconds(string $dir, string $hash): int
{
    $last = @filemtime("$dir/ip/$hash");
    return $last ? max(0, $last + COOLDOWN - time()) : 0;
}

// Teil des User-Agents => Name in der Statistik. Bots nennen sich selbst so, geprüft wird das nicht.
const BOTS = [
    'Googlebot' => 'Googlebot', 'GoogleOther' => 'GoogleOther', 'Google-' => 'Google (other)', 'bingbot' => 'Bingbot',
    'GPTBot' => 'GPTBot', 'OAI-SearchBot' => 'OAI-SearchBot', 'ChatGPT-User' => 'ChatGPT', 'ClaudeBot' => 'ClaudeBot',
    'Claude-' => 'Claude', 'PerplexityBot' => 'PerplexityBot', 'Perplexity-User' => 'Perplexity', 'CCBot' => 'CCBot',
    'Bytespider' => 'Bytespider', 'Amazonbot' => 'Amazonbot', 'Applebot' => 'Applebot', 'meta-external' => 'Meta',
    'facebookexternalhit' => 'Meta', 'YandexBot' => 'YandexBot', 'Baiduspider' => 'Baiduspider',
    'DuckDuckBot' => 'DuckDuckBot', 'AhrefsBot' => 'AhrefsBot', 'SemrushBot' => 'SemrushBot', 'MJ12bot' => 'MJ12bot',
    'DotBot' => 'DotBot', 'PetalBot' => 'PetalBot', 'Twitterbot' => 'Twitterbot', 'Discordbot' => 'Discordbot',
    'TelegramBot' => 'TelegramBot', 'WhatsApp' => 'WhatsApp', 'Slackbot' => 'Slackbot', 'redditbot' => 'redditbot',
];

/** Wer malt? Ein bekannter Bot, ein Skript, ein Mensch oder etwas, das sich nur als Browser ausgibt. */
function visitorName(): string
{
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    foreach (BOTS as $part => $name) {
        if (stripos($agent, $part) !== false) return $name;
    }
    if (!str_starts_with($agent, 'Mozilla/') || preg_match('/bot|crawl|spider|headless|compatible;/i', $agent)) {
        return 'Other bots and scripts';
    }
    // Echte Browser schicken diese Angabe immer mit, einfache Bots mit gefälschtem User-Agent nicht
    return isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? 'Humans' : 'Pretending to be a browser';
}

/** Setzt einen Pixel, falls die IP schon wieder darf. Antwort: [HTTP-Status, Daten]. */
function placePixel(int $x, int $y, int $color, string $via): array
{
    return locked(LOCK_EX, function (string $dir) use ($x, $y, $color, $via) {
        $hash = ipHash($dir);
        clearstatcache();
        if ($wait = waitSeconds($dir, $hash)) {
            return [429, ['error' => "one pixel per minute, wait $wait seconds", 'wait' => $wait]];
        }

        $pos = $y * W + $x;
        $f = fopen("$dir/board.bin", 'c+b');
        if (fstat($f)['size'] < W * H / 2) ftruncate($f, W * H / 2);
        fseek($f, $pos >> 1);
        $byte = ord(fread($f, 1));
        $byte = $pos & 1 ? ($byte & 0xF0) | $color : ($byte & 0x0F) | ($color << 4);
        fseek($f, $pos >> 1);
        fwrite($f, chr($byte));
        fclose($f);

        file_put_contents("$dir/changes.bin", pack('N', $pos * 16 + $color), FILE_APPEND);
        $who = visitorName();
        $agent = substr(preg_replace('/[^\x20-\x7e]/', ' ', $_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);
        file_put_contents("$dir/log.tsv", implode("\t", [date('c'), $x, $y, $color, $hash, $agent, $via, $who]) . "\n", FILE_APPEND);
        $stats = readStats($dir);
        $stats[$who] = ['pixels' => ($stats[$who]['pixels'] ?? 0) + 1, 'last' => time()];
        file_put_contents("$dir/stats.json", json_encode($stats));
        touch("$dir/ip/$hash");

        // Ab und zu abgelaufene IP-Dateien löschen
        if (random_int(1, 100) === 1) {
            foreach (glob("$dir/ip/*") as $old) {
                if (filemtime($old) < time() - COOLDOWN) unlink($old);
            }
        }
        return [200, ['count' => pixelCount($dir), 'wait' => COOLDOWN]];
    });
}

function readStats(string $dir): array
{
    return is_file("$dir/stats.json") ? json_decode(file_get_contents("$dir/stats.json"), true) ?? [] : [];
}

/** Kopf der kleinen Textseiten (paint.php, stats.php). */
function pageHead(string $title): void
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . "<title>$title – Pixyzel</title>"
        . '<link rel="icon" href="/favicon.svg" type="image/svg+xml">'
        . '<link rel="stylesheet" href="/style.css?v=' . filemtime(__DIR__ . '/style.css') . '"></head>'
        . "<body class=\"text\"><h1>$title</h1>";
}
