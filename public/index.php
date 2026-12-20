<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
$count = number_format(locked(LOCK_SH, pixelCount(...)));
$description = 'A shared canvas of 1000 x 500 pixels. Anyone can paint one pixel every 5 minutes. No account, 16 colors.';
header('Cache-Control: no-cache');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $count ?> pixels – Pixyzel</title>
<meta name="description" content="<?= $description ?>">
<link rel="canonical" href="https://pixyzel.com/">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<meta property="og:type" content="website">
<meta property="og:url" content="https://pixyzel.com/">
<meta property="og:title" content="Pixyzel – paint one pixel every 5 minutes">
<meta property="og:description" content="<?= $description ?>">
<meta property="og:image" content="https://pixyzel.com/canvas.php">
<meta property="og:image:width" content="1000">
<meta property="og:image:height" content="500">
<meta name="twitter:card" content="summary_large_image">
<link rel="stylesheet" href="/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header>
<h1><span id="count"><?= $count ?></span> pixels</h1>
<p id="status" role="status">One pixel every 5 minutes.</p>
<p id="coords"></p>
</header>
<main><canvas id="view" aria-label="Shared canvas, 1000 x 500 pixels"></canvas></main>
<div id="palette" hidden>
<?php $i = 0; foreach (COLORS as $name => $hex): ?>
<button type="button" data-color="<?= $i++ ?>" style="background:#<?= $hex ?>" title="<?= $name ?>" aria-label="<?= $name ?>"></button>
<?php endforeach ?>
</div>
<noscript>
<img src="/canvas.php" alt="The shared canvas" width="1000" height="500">
<form method="post" action="/pixel.php">
<label>x (0-999) <input type="number" name="x" min="0" max="999" required></label>
<label>y (0-499) <input type="number" name="y" min="0" max="499" required></label>
<label>color <select name="color">
<?php $i = 0; foreach (COLORS as $name => $hex): ?>
<option value="<?= $i++ ?>"><?= $name ?></option>
<?php endforeach ?>
</select></label>
<button>Paint pixel</button>
</form>
</noscript>
<script src="/app.js?v=<?= filemtime(__DIR__ . '/app.js') ?>"></script>
</body>
</html>
