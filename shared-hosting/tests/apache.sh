# Sourced by run.sh in a disposable Linux environment.
# TLS stays on loopback. Supply the production Host to the application only.
webuser=$(id -un)
webgroup=$(id -gn)
if [[ $EUID == 0 ]]; then
    webuser=www-data
    webgroup=www-data
    setfacl -m u:www-data:x "$d" "$d/site"
    setfacl -m u:www-data:rx "$d/site/msa-private"
    setfacl -m u:www-data:r "$d/site/msa-private/"*.php
    setfacl -m u:www-data:rwx "$d/site/msa-private/sessions"
    setfacl -m u:www-data:rw "$d/db.sock"
fi
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=127.0.0.1 \
    -addext subjectAltName=IP:127.0.0.1 -keyout "$d/key" -out "$d/cert" 2>"$d/key.log"
cat > "$d/fpm.conf" <<CONF
[global]
error_log = $d/fpm.log
[fixture]
user = $webuser
group = $webgroup
listen = $d/php.sock
listen.owner = $webuser
pm = static
pm.max_children = 2
php_admin_value[open_basedir] = $d/site
php_admin_value[disable_functions] = exec,system,passthru,shell_exec,proc_open,popen,pcntl_exec,putenv
CONF
php-fpm8.3 -F -y "$d/fpm.conf" &
fpmpid=$!
cat > "$d/httpd.conf" <<CONF
ServerRoot "$d"
ServerName localhost
DefaultRuntimeDir "$d"
PidFile "$d/httpd.pid"
Listen 127.0.0.1:18763
ErrorLog "$d/apache.log"
User $webuser
Group $webgroup
CONF
for mod in mpm_event authz_core dir rewrite mime ssl proxy proxy_fcgi headers; do
    echo "LoadModule ${mod}_module /usr/lib/apache2/modules/mod_${mod}.so" >> "$d/httpd.conf"
done
cat >> "$d/httpd.conf" <<CONF
TypesConfig /etc/mime.types
DirectoryIndex index.html
SSLEngine on
SSLCertificateFile "$d/cert"
SSLCertificateKeyFile "$d/key"
RequestHeader set Host microsysadmin.com
DocumentRoot "$d/site/public_html"
<Directory "$d/site/public_html">
    Options FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
<FilesMatch "\\.php$">
    SetHandler "proxy:unix:$d/php.sock|fcgi://localhost/"
</FilesMatch>
CONF
apache2 -f "$d/httpd.conf" -DFOREGROUND &
webpid=$!
for i in {1..50}; do
    [[ -S "$d/php.sock" && -f "$d/httpd.pid" ]] && break
    sleep .1
done
kill -0 "$fpmpid" "$webpid"
echo 'Testing packaged Apache rewrites over loopback TLS with PHP 8.3 FPM'
