<?php
// GET paint.php?x=..&y=..&color=..  Ein normaler Link, der einen Pixel setzt. So malen auch Bots, die nur Links folgen.
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$param = fn(string $name, int $max) =>
    filter_var($_GET[$name] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);
$x = $param('x', W - 1);
$y = $param('y', H - 1);
$color = $param('color', 15);

// Nur wer die Seite wirklich öffnet, malt: keine Vorschau-Ladevorgänge, keine als Bild eingebetteten Links
$opened = $_SERVER['REQUEST_METHOD'] === 'GET'
    && !str_contains($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? '', 'prefetch')
    && in_array($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document', ['document', 'empty'], true);

if ($x === false || $y === false || $color === false) {
    http_response_code(400);
    $title = 'Not a pixel';
    $text = 'x goes from 0 to ' . (W - 1) . ', y from 0 to ' . (H - 1) . ', color from 0 to 15.';
} elseif (!$opened) {
    $title = 'Nothing painted';
    $text = 'Open this link to paint the pixel.';
} else {
    [$status, $data] = placePixel($x, $y, $color, 'link');
    // Auch beim Warten Status 200: auf 429 hin würden Suchmaschinen die ganze Website seltener besuchen
    $title = $status === 200 ? 'Pixel painted' : 'Please wait';
    $text = $status === 200
        ? "Pixel $x, $y is now " . strtolower(array_keys(COLORS)[$color]) . '.'
        : "One pixel per minute. Try again in {$data['wait']} seconds.";
}
pageHead($title);
echo "<p>$text</p><p><a href=\"/\">See the canvas</a></p></body></html>\n";
