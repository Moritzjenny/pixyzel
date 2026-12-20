<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Cache-Control: no-cache');
$stats = locked(LOCK_SH, readStats(...));
uasort($stats, fn(array $a, array $b) => $b['pixels'] <=> $a['pixels']);

pageHead('Who painted?');
if (!$stats) {
    echo '<p>Nobody yet.</p>';
} else {
    echo '<table><tr><th>Who</th><th>Pixels</th><th>Last one (UTC)</th></tr>';
    foreach ($stats as $who => $s) {
        echo '<tr><td>' . htmlspecialchars($who) . '</td><td>' . number_format($s['pixels']) . '</td><td>'
            . gmdate('Y-m-d H:i', $s['last']) . '</td></tr>';
    }
    echo '</table>';
}
echo "<p>Bots are recognized by the name they give themselves.</p><p><a href=\"/\">See the canvas</a></p></body></html>\n";
