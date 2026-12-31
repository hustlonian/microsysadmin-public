#!/bin/sh
set -eu
cd "$(dirname "$0")"
out=${1:?Provide a new absolute directory outside the checkout}
case "$out" in /*) ;; *) exit 2 ;; esac
umask 077
mkdir "$out"
mkdir "$out/msa-private" "$out/msa-private/sessions" "$out/public_html"
cp ../classes/Csrf.php ../classes/TotpService.php ../views/login.php private/app.php private/dashboard.php private/worker.php private/store.php "$out/msa-private/"
cp public/.htaccess public/index.php public/shared.css "$out/public_html/"
chmod 755 "$out/public_html"
chmod 644 "$out/public_html/"* "$out/public_html/.htaccess"
