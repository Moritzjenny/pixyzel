#!/usr/bin/env bash
# Lokal ausprobieren: http://localhost:8390
cd "$(dirname "$0")/.."
PIXYZEL_DATA="$PWD/.data" php -S localhost:8390 -t public
