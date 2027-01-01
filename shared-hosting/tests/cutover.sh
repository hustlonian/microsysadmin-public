# Source only inside the isolated Apache fixture. Never move the source files.
old="$d/before-site"
mkdir "$old"
if [[ -n ${MSA_RECOVERY_DIR:-} ]]; then
    cp "$MSA_RECOVERY_DIR/index.html" "$MSA_RECOVERY_DIR/.htaccess" "$old/"
else
    printf '%s\n' 'Existing public guide' > "$old/index.html"
    cat > "$old/.htaccess" <<'CONF'
Options -Indexes
<IfModule mime_module>
  AddHandler application/x-httpd-ea-php83 .php .php8 .phtml
</IfModule>
CONF
fi
chmod 644 "$old/index.html" "$old/.htaccess"
python3 prepare-routing.py "$old/.htaccess" "$d/candidate"
cp "$old/.htaccess" "$d/drift"
echo 'DirectoryIndex index.html' >> "$d/drift"
if python3 prepare-routing.py "$d/drift" "$d/unexpected" 2>/dev/null; then exit 1; fi
if python3 prepare-routing.py "$old/.htaccess" "$d/candidate" 2>/dev/null; then exit 1; fi
chmod 644 "$d/candidate"
mv "$d/candidate" "$d/site/public_html/.htaccess"

verify_rollback() {
    mv "$d/site/public_html" "$d/withdrawn"
    cp -Rp "$old" "$d/site/public_html"
    chmod 755 "$d/site/public_html"
    diff -qr "$old" "$d/site/public_html"
    local client=(curl -q --cacert "$d/cert" --noproxy '*' -sS)
    "${client[@]}" -f https://127.0.0.1:18763/ -o "$d/restored-guide"
    cmp "$old/index.html" "$d/restored-guide"
    for route in login dashboard index.php shared.css; do
        test "$("${client[@]}" -o /dev/null -w '%{http_code}' "https://127.0.0.1:18763/$route")" = 404
    done
    echo 'PASS isolated guide rollback, preserved handler and withdrawn application routes'
}
