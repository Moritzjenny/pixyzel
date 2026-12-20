<?php
// Das ganze Raster als PNG (4 Bit, Palette). board.bin hat schon genau das Format der PNG-Zeilen.
declare(strict_types=1);
require __DIR__ . '/lib.php';

[$count, $board] = locked(LOCK_SH, fn(string $dir) => [
    pixelCount($dir),
    is_file("$dir/board.bin") ? file_get_contents("$dir/board.bin") : str_repeat("\0", W * H / 2),
]);

$chunk = fn(string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
$rows = "\0" . implode("\0", str_split($board, W / 2));

header('Content-Type: image/png');
header('Cache-Control: no-cache');
header("X-Pixel-Count: $count");
echo "\x89PNG\r\n\x1a\n"
    . $chunk('IHDR', pack('NNCCCCC', W, H, 4, 3, 0, 0, 0))
    . $chunk('PLTE', hex2bin(implode('', COLORS)))
    . $chunk('IDAT', gzcompress($rows, 3))
    . $chunk('IEND', '');
