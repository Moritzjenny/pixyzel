<?php
// GET  pixel.php?since=N       alle Pixel ab Nummer N
// POST pixel.php  x, y, color  einen Pixel setzen
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

function out(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function intParam(string $name, int $max): int
{
    $v = filter_var($_POST[$name] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);
    if ($v === false) out(400, ['error' => "$name must be an integer from 0 to $max"]);
    return $v;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $since = max(0, (int) ($_GET['since'] ?? 0));
    out(200, locked(LOCK_SH, function (string $dir) use ($since) {
        $count = pixelCount($dir);
        $bytes = $since < $count ? file_get_contents("$dir/changes.bin", false, null, $since * 4, 80000) : '';
        return [
            'count' => $count,
            'wait' => waitSeconds($dir, ipHash($dir)),
            'pixels' => $bytes === '' ? [] : array_values(unpack('N*', $bytes)),
        ];
    }));
}

// Fremde Websites sollen nicht im Namen ihrer Besucher malen
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') out(403, ['error' => 'cross-site request']);

$x = intParam('x', W - 1);
$y = intParam('y', H - 1);
$color = intParam('color', 15);

[$status, $data] = locked(LOCK_EX, function (string $dir) use ($x, $y, $color) {
    $hash = ipHash($dir);
    clearstatcache();
    if ($wait = waitSeconds($dir, $hash)) {
        return [429, ['error' => "one pixel every 5 minutes, wait $wait seconds", 'wait' => $wait]];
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
    $agent = substr(preg_replace('/[^\x20-\x7e]/', ' ', $_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);
    file_put_contents("$dir/log.tsv", implode("\t", [date('c'), $x, $y, $color, $hash, $agent]) . "\n", FILE_APPEND);
    touch("$dir/ip/$hash");

    // Ab und zu abgelaufene IP-Dateien löschen
    if (random_int(1, 100) === 1) {
        foreach (glob("$dir/ip/*") as $old) {
            if (filemtime($old) < time() - COOLDOWN) unlink($old);
        }
    }
    return [200, ['count' => pixelCount($dir), 'wait' => COOLDOWN]];
});
if ($status === 429) header('Retry-After: ' . $data['wait']);
out($status, $data);
