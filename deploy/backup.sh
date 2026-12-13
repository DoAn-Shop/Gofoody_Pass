#!/bin/bash
# Backup hằng ngày CSDL production: dump nhất quán → gzip → mã hóa bằng khóa CÔNG KHAI của Owner.
# VPS không giữ khóa bí mật nên không tự giải mã được.
set -euo pipefail
umask 077

PROD_DIR=${PROD_DIR:-/opt/gofoody/production}
OUT=${BACKUP_DIR:-/opt/gofoody/backups/daily}
RECIPIENT=${RECIPIENT_FILE:-/opt/gofoody/backup-recipient.asc}

# Pin bản public đã đối chiếu fingerprint với Owner. File .sha256 do người triển khai cấp.
[[ -s "$RECIPIENT" && -s "$RECIPIENT.sha256" ]] || { echo "Thiếu public key hoặc SHA-256" >&2; exit 1; }
key_hash=$(sha256sum "$RECIPIENT")
[[ "$(<"$RECIPIENT.sha256")" == "${key_hash%% *}  ${RECIPIENT##*/}" ]] || { echo "Sai SHA-256 public key" >&2; exit 1; }

cd "$PROD_DIR"
sql() { docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -N -u"$MARIADB_USER" "$MARIADB_DATABASE" -e "$1"' sh "$1" </dev/null; }

# Đúng CSDL production trước khi dump.
db=$(docker compose ps -q db)
[ "$(docker inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$db")" = gofoody-prod ]
[ "$(docker inspect -f '{{.Name}}' "$db")" = /gofoody-prod-db-1 ]
[ "$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/lib/mysql"}}{{.Name}}{{end}}{{end}}' "$db")" = gofoody-prod_db-data ]
[ "$(sql 'select database()')" = gofoody ]
[ "$(sql 'select count(*) from migrations')" -ge 43 ]
[ "$(sql 'select count(*) from users')" -ge 1 ]
[ "$(sql "select count(*) from information_schema.tables where table_schema=database() and table_type='BASE TABLE' and engine <> 'InnoDB'")" = 0 ]

mkdir -p "$OUT/weekly"
exec 9<"$OUT"
flock -n 9 || { echo "Backup đang chạy" >&2; exit 1; }
# Dự phòng 2 GiB ngoài tối đa 512 MiB cho mỗi bản ngày và tuần.
[ "$(df --output=avail -k "$OUT" | tail -1)" -gt 3145728 ] || { echo "Còn dưới 3 GiB trống, dừng." >&2; exit 1; }
stamp=$(TZ=Asia/Ho_Chi_Minh date +%Y%m%d-%H%M%S-%u)
name="gofoody-a6-${stamp%-*}.sql.gz.gpg"
tmp=$(mktemp -d "$OUT/.partial.XXXXXXXX")
trap 'rm -f -- "$tmp/$name" "$tmp/$name.sha256"; rmdir -- "$tmp"' EXIT
docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb-dump --single-transaction --quick --routines --triggers --events --hex-blob --default-character-set=utf8mb4 -u"$MARIADB_USER" "$MARIADB_DATABASE"' </dev/null \
  | gzip -9 \
  | (ulimit -f 524288; exec gpg --no-options --batch --trust-model always --recipient-file "$RECIPIENT" --encrypt --output -) > "$tmp/$name"
test -s "$tmp/$name"
(cd "$tmp" && sha256sum "$name" > "$name.sha256")
# Hard link cùng filesystem để không ghi đè. Xác minh trước khi xoay vòng.
publish() {
  ln -T "$tmp/$name" "$1/$name"
  ln -T "$tmp/$name.sha256" "$1/$name.sha256"
  (cd "$1" && sha256sum --check --status "$name.sha256")
}
publish "$OUT"
if [[ ${stamp##*-} == 7 ]]; then publish "$OUT/weekly"; fi

# Chỉ xoay vòng file A6. Thư mục tuần trống là bình thường.
shopt -s nullglob
export LC_ALL=C
retain() {
  local files=("$1"/gofoody-a6-????????-??????.sql.gz.gpg) i
  for ((i=0; i<${#files[@]}-$2; i++)); do
    [[ ${files[i]##*/} =~ ^gofoody-a6-[0-9]{8}-[0-9]{6}\.sql\.gz\.gpg$ ]] || continue
    rm -f -- "${files[i]}" "${files[i]}.sha256"
  done
}
retain "$OUT" 7
retain "$OUT/weekly" 4
echo "OK $name $(stat -c %s "$OUT/$name") bytes"
