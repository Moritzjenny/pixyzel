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

[$status, $data] = placePixel($x, $y, $color, isset($_POST['app']) ? 'app' : 'post');
if ($status === 429) header('Retry-After: ' . $data['wait']);
out($status, $data);
