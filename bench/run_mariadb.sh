#!/usr/bin/env bash
# Start a throwaway MariaDB in a scratch directory, run bench/db_bench.php
# against it, then shut it down and delete its data directory.
#
#   bash bench/run_mariadb.sh <mariadb-unzipped-dir> <php.exe> <php.ini> [iterations] [out.json] [script, default db_bench.php]
#
# Nothing is installed: the server runs from the unzipped Windows archive
# (mariadb-<ver>-winx64.zip) on 127.0.0.1:33961 with root and no password,
# bound to localhost only. Only the PID started here is stopped.
set -euo pipefail

MDB="$1"; PHP="$2"; INI="$3"; ITER="${4:-10000}"; OUT="${5:-bench/db-results.json}"; SCRIPT="${6:-db_bench.php}"
PORT=33961
DATA="$MDB/../mdb-data"
HERE="$(cd "$(dirname "$0")" && (pwd -W 2>/dev/null || pwd))"  # native path for php.exe

rm -rf "$DATA"
"$MDB/bin/mariadb-install-db.exe" --datadir="$DATA" --port=$PORT --password= > /dev/null
cat > "$DATA/bench.ini" <<EOF
[mysqld]
datadir=$DATA
port=$PORT
bind-address=127.0.0.1
innodb_buffer_pool_size=1G
innodb_log_file_size=256M
skip-name-resolve
EOF

"$MDB/bin/mariadbd.exe" --defaults-file="$DATA/bench.ini" --console > "$DATA/server.log" 2>&1 &
PID=$!
echo "mariadbd pid $PID"
cleanup() {
  "$MDB/bin/mariadb-admin.exe" -h127.0.0.1 -P$PORT -uroot shutdown 2>/dev/null || kill $PID 2>/dev/null || true
  wait $PID 2>/dev/null || true
  rm -rf "$DATA"
  echo "server stopped, data removed"
}
trap cleanup EXIT

for i in $(seq 1 60); do
  "$MDB/bin/mariadb-admin.exe" -h127.0.0.1 -P$PORT -uroot ping > /dev/null 2>&1 && break
  sleep 1
done

"$PHP" -c "$INI" "$HERE/$SCRIPT" $PORT "$ITER" "$OUT"
