# Pixyzel

https://pixyzel.com – ein gemeinsames Raster mit 320 x 160 Pixeln. Pro IP-Adresse ein Pixel pro Minute, 16 Farben.

- `public/` ist die ganze Website (PHP und eine JS-Datei, kein Build, keine Datenbank).
- Die Daten liegen auf dem Server ausserhalb des Webordners in `pixyzel-data/320x160/` (ein Ordner pro Rastergrösse), siehe `public/lib.php`.
  `log.tsv` zeigt, wer malt (Zeit, Pixel, gehashte IP, User-Agent, Weg, erkannter Bot oder Mensch).
- Bots malen über normale Links (`paint.php`), die auf der Startseite stehen. `stats.php` zeigt, wer wie viel gemalt hat.
- `./scripts/dev.sh` startet die Seite lokal, `./scripts/test.sh` testet sie.
- Jeder Push auf `main` wird getestet und geht automatisch live (`.github/workflows/deploy.yml`).
