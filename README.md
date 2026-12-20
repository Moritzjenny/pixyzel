# Pixyzel

https://pixyzel.com – ein gemeinsames Raster mit 2000 x 1000 Pixeln. Pro IP-Adresse ein Pixel alle 5 Minuten, 16 Farben.

- `public/` ist die ganze Website (PHP und eine JS-Datei, kein Build, keine Datenbank).
- Die Daten liegen auf dem Server ausserhalb des Webordners in `pixyzel-data/`, siehe `public/lib.php`.
  `log.tsv` zeigt, wer malt (Zeit, Pixel, gehashte IP, User-Agent).
- `./scripts/dev.sh` startet die Seite lokal, `./scripts/test.sh` testet sie.
- Jeder Push auf `main` wird getestet und geht automatisch live (`.github/workflows/deploy.yml`).
