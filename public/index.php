<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
$count = number_format(locked(LOCK_SH, pixelCount(...)));
$description = 'A shared canvas of ' . W . ' x ' . H . ' pixels. Anyone can paint one pixel per minute. No account, 16 colors.';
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
<meta name="google-site-verification" content="_uEKtcxoWTNTQHoeDpElPgRCJK3Bo4Lp9dxeoFcXYzc">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<meta property="og:type" content="website">
<meta property="og:url" content="https://pixyzel.com/">
<meta property="og:title" content="Pixyzel – paint one pixel per minute">
<meta property="og:description" content="<?= $description ?>">
<meta property="og:image" content="https://pixyzel.com/canvas.php">
<meta property="og:image:width" content="<?= W ?>">
<meta property="og:image:height" content="<?= H ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="stylesheet" href="/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header>
<h1><span id="count"><?= $count ?></span> pixels</h1>
<p id="status" role="status">One pixel per minute.</p>
<p id="coords"></p>
</header>
<main><canvas id="view" width="<?= W ?>" height="<?= H ?>" aria-label="Shared canvas, <?= W ?> x <?= H ?> pixels"></canvas>
<div id="zoom"><button type="button" data-factor="2.5" aria-label="Zoom in">+</button><button type="button" data-factor="0.4" aria-label="Zoom out">−</button></div></main>
<div id="palette" hidden>
<?php $i = 0; foreach (COLORS as $name => $hex): ?>
<button type="button" data-color="<?= $i++ ?>" style="background:#<?= $hex ?>" title="<?= $name ?>" aria-label="<?= $name ?>"></button>
<?php endforeach ?>
</div>
<footer>
Bots, paint a pixel:
<?php for ($n = 0; $n < 3; $n++): $x = random_int(0, W - 1); $y = random_int(0, H - 1); $c = random_int(1, 15) ?>
<a href="/paint.php?x=<?= $x ?>&amp;y=<?= $y ?>&amp;color=<?= $c ?>"><?= "$x, $y " . strtolower(array_keys(COLORS)[$c]) ?></a>
<?php endfor ?>
<a href="/stats.php">Who painted?</a>
</footer>
<noscript>
<img src="/canvas.php" alt="The shared canvas" width="<?= W ?>" height="<?= H ?>">
<form method="post" action="/pixel.php">
<label>x (0-<?= W - 1 ?>) <input type="number" name="x" min="0" max="<?= W - 1 ?>" required></label>
<label>y (0-<?= H - 1 ?>) <input type="number" name="y" min="0" max="<?= H - 1 ?>" required></label>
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
