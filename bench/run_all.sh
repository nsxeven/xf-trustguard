#!/usr/bin/env bash
# Re-run the whole benchmark: tests, engine (PHP 8.3 and 7.4), breakdown,
# MariaDB, prune lock probe, size count, projection and chart.
#
#   bash bench/run_all.sh <dir>
#
# <dir> holds the unpacked official zips, nothing installed:
#   <dir>/php-native/83/php.exe + php.ini, <dir>/php-native/74/php.exe + php.ini
#   <dir>/mariadb/mariadb-11.4.14-winx64/
# Each php.ini uses extension_dir = "ext"; the full path is passed here.
# The MariaDB runs start and stop their own server (bench/run_mariadb.sh).
set -euo pipefail
cd "$(dirname "$0")/.."
S="$1"
PHP83=$S/php-native/83/php.exe
PHP74=$S/php-native/74/php.exe
INI83=$S/php-native/83/php.ini
INI74=$S/php-native/74/php.ini
MDB=$S/mariadb/mariadb-11.4.14-winx64
run83() { "$PHP83" -c "$INI83" -d extension_dir="$S/php-native/83/ext" "$@"; }
run74() { "$PHP74" -c "$INI74" -d extension_dir="$S/php-native/74/ext" -d memory_limit=3G "$@"; }

echo "== commit $(git rev-parse --short HEAD)"
echo "== tests"; run83 tests/run.php | tail -1; run74 tests/run.php | tail -1
echo "== engine 8.3"; run83 bench/bench.php 10000 bench/raw/engine-php83.json | tail -12
echo "== engine 7.4"; run74 bench/bench.php 10000 bench/raw/engine-php74.json | tail -12
echo "== breakdown"
run83 bench/breakdown.php > bench/raw/breakdown-php83.json
run74 bench/breakdown.php > bench/raw/breakdown-php74.json
# run_mariadb.sh calls php.exe with -c only, so give it an ini with an absolute extension_dir.
INIABS=$S/php83-abs.ini
sed "s#^extension_dir *= *\"ext\"#extension_dir = \"$S/php-native/83/ext\"#" "$INI83" > "$INIABS"
echo "== mariadb"; bash bench/run_mariadb.sh "$MDB" "$PHP83" "$INIABS" 10000 bench/raw/db-mariadb.json
echo "== lock probe"; bash bench/run_mariadb.sh "$MDB" "$PHP83" "$INIABS" 0 bench/raw/lock-probe.json lock_probe.php
echo "== size, projection, chart"
uv run python bench/loc.py > bench/raw/loc.json
uv run python bench/project.py > "$S/bench-project.md"
uv run --with matplotlib python bench/chart.py
echo "== done"
