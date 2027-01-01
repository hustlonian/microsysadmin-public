#!/bin/bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
[[ $# == 0 || ( $# == 1 && $1 == apache ) ]] || exit 2
d=$(mktemp -d)
echo "Disposable test directory: $d"
base=${MYSQL_BASE:-/opt/lampp}
sh build.sh "$d/site"
"$base/bin/mysql_install_db" --no-defaults --basedir="$base" --datadir="$d/db" >"$d/init.log" 2>&1
"$base/sbin/mysqld" --no-defaults --user="$(id -un)" --basedir="$base" --datadir="$d/db" --skip-networking --socket="$d/db.sock" --pid-file="$d/pid" --log-error="$d/db.log" &
dbpid=$!
cleanup() {
    for pid in "${webpid:-}" "${fpmpid:-}" "$dbpid"; do
        if [[ -n $pid ]]; then kill "$pid" 2>/dev/null || true; fi
    done
    wait || true
}
trap cleanup EXIT
sql=("$base/bin/mysql" --no-defaults --socket="$d/db.sock" -u root)
for i in {1..50}; do [[ -S "$d/db.sock" ]] && break; sleep .2; done
python3 - "$d" <<'PY'
import base64,json,pathlib,secrets,sys
p=pathlib.Path(sys.argv[1])
secret=secrets.token_bytes(20)
(p/'test.json').write_text(json.dumps(dict(hex=secret.hex(),totp=base64.b32encode(secret).decode(),password=secrets.token_hex(20),dbpass=secrets.token_hex(20))))
PY
php -r '
$d=$argv[1];
$f=json_decode(file_get_contents("$d/test.json"),true);
$c=["dsn"=>"mysql:unix_socket=$d/db.sock;dbname=fixture;charset=utf8mb4","user"=>"limited","password"=>$f["dbpass"],
"owner"=>"fixture","hash"=>password_hash($f["password"],PASSWORD_DEFAULT),"totp"=>$f["totp"]];
file_put_contents("$d/site/msa-private/config.php","<?php return ".var_export($c,true).";");
' "$d"
pass=$(python3 -c 'import sys,json;print(json.load(open(sys.argv[1]))["dbpass"])' "$d/test.json")
"${sql[@]}" <<SQL
CREATE DATABASE fixture;
CREATE DATABASE restored;
CREATE USER 'limited'@'localhost' IDENTIFIED BY '$pass';
GRANT SELECT, UPDATE, INSERT ON fixture.* TO 'limited'@'localhost';
SQL
"${sql[@]}" fixture < schema.sql.template
php -r '
$d=$argv[1];
$c=require "$d/site/msa-private/config.php";
file_put_contents("$d/database.json",json_encode(["database"=>"fixture","user"=>$c["user"],"password"=>$c["password"]]));
' "$d"
check_db=(php -d "pdo_mysql.default_socket=$d/db.sock" check-database.php "$d/database.json")
"${check_db[@]}"
"${sql[@]}" -e "GRANT DELETE ON fixture.* TO 'limited'@'localhost'"
if "${check_db[@]}" 2>"$d/grant-error"; then exit 1; fi
grep -q 'restricted database grants' "$d/grant-error"
"${sql[@]}" -e "REVOKE DELETE ON fixture.* FROM 'limited'@'localhost'"
"${check_db[@]}"
scheme=http
curl_args=()
if [[ ${1:-} == apache ]]; then
    scheme=https
    source tests/cutover.sh
    source tests/apache.sh
    curl_args=(--cacert "$d/cert")
else
cat > "$d/router.php" <<'PHP'
<?php
if ($_SERVER['REQUEST_URI'] === '/shared.css') return false;
require __DIR__.'/site/public_html/index.php';
PHP
php -d disable_functions=exec,system,passthru,shell_exec,proc_open,popen,pcntl_exec,putenv -d open_basedir="$d" -S 127.0.0.1:18763 -t "$d/site/public_html" "$d/router.php" >"$d/web.log" 2>&1 &
webpid=$!
sleep .5
kill -0 "$webpid"
fi
node tests/browser.cjs "$d" "$scheme"
"$base/bin/mysqldump" --no-defaults --socket="$d/db.sock" -u root --single-transaction fixture > "$d/export.sql"
"${sql[@]}" restored < "$d/export.sql"
for table in msa_owner msa_events; do
    "${sql[@]}" fixture -e "SELECT * FROM $table ORDER BY id" > "$d/before"
    "${sql[@]}" restored -e "SELECT * FROM $table ORDER BY id" > "$d/after"
    cmp "$d/before" "$d/after"
done
echo 'PASS isolated database restore'
mv "$d/site/msa-private/config.php" "$d/withheld.php"
test "$(curl -q "${curl_args[@]}" --noproxy '*' -sS -o "$d/failure" -w '%{http_code}' "$scheme://127.0.0.1:18763/login")" = 503
grep -Fxq 'Request unavailable.' "$d/failure"
echo 'PASS missing configuration fails closed'
if [[ $scheme == https ]]; then verify_rollback; fi
