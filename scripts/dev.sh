#!/usr/bin/env bash
# Lokal ausprobieren, ohne Wartezeit: http://localhost:8390
cd "$(dirname "$0")/.."
PIXYZEL_COOLDOWN=0 PIXYZEL_DATA="$PWD/.data" exec php -S localhost:8390 -t public
