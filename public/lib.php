<?php
// Gemeinsame Funktionen. Alle Daten liegen ausserhalb des Webordners in pixyzel-data/<Breite>x<Höhe>/.
// Eine neue Rastergrösse startet also leer, das alte Bild bleibt in seinem Ordner erhalten.
//   board.bin    das Raster, 4 Bit pro Pixel (W x H / 2 Bytes), 0 = weiss
//   changes.bin  jeder gesetzte Pixel als 4-Byte-Zahl: (y * W + x) * 16 + Farbe
//   log.tsv      Zeit, x, y, Farbe, anonymisierte IP, User-Agent (um Bots zu erkennen)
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
