# MicroSysAdmin shared hosting edition

This independent build supports one platform owner on a dedicated cPanel account with PHP 8.3, PDO MySQL, private file sessions, Apache rewrite rules and a PHP CLI cron entry. The regular server installer and bootstrap are never invoked. The edition reuses the login template, CSRF and authenticator implementation. It has its own owner identity, dashboard, database, activity history and single scheduled check. It has no customer login, terminal, remote agent, installer route, general task runner or server privilege.

The cPanel link opens a separate authenticated console. The health check confirms database connectivity and readability of required files. It does not attest to host health, backups or uptime. No provider credentials, provisioning, outgoing CEIL traffic, billing or WHM calls are part of the build.

## Prepare privately

1. From the repository root run `sh shared-hosting/build.sh /absolute/new/directory`. The destination must be outside the checkout and outside any served tree. Only the contents of the resulting public_html directory are web files. Keep the private directory at mode 0700. Check the PHP worker runs as this account. Do not loosen private permissions.
2. On a disposable target, create a fresh dedicated database and import shared-hosting/schema.sql.template as the database administrator. Use a separate local database user. Grant SELECT and UPDATE on msa_owner, SELECT and INSERT on msa_events, or the corresponding three privileges on this database only. Verify that the user cannot access unrelated databases. The schema creates fresh tables and must never be imported over existing data.
3. From a private Linux terminal on the owner's workstation, run `php shared-hosting/enroll.php /absolute/private/directory` with a fresh 0700 directory. Use a unique owner password and a time-synchronized authenticator. Keep an encrypted offline recovery copy of the setup key and private configuration. Transfer config.php privately into msa-private with mode 0600. Never upload the enrollment tool. Recovery requires trusted account access, replacement configuration, revocation of existing sessions and re-enrollment. No password reset route exists.
4. Check secure HTTPS detection at the origin, the exact host microsysadmin.com, PDO MySQL, the private session directory and PHP access to the sibling folder. Verify cPanel's current PHP 8.3 CLI path. Schedule that binary with the absolute path to msa-private/worker.php once per minute. Only a signed-in owner can request the fixed check. Duplicate requests coalesce. Review cron errors privately. Synchronize time for TOTP. Five failed attempts lock the single account for 15 minutes. Idle sessions expire after 15 minutes.

## Release and recovery

- Lock the release. Inventory the actual document root including hidden files, existing index precedence, redirects, PHP handlers, sibling data, cron and database grants. Capture a labeled private copy of every affected file and database, verify digests and restore in isolation. Preserve the existing guide and review folders. A clean development restore is insufficient for hosted recovery.
- Stage privately. Merge the rewrite rules with existing cPanel directives, retaining PHP handlers and security settings. Confirm index.php precedence, denial of private files, HTTPS and an uncached login. Exclude sessions, credentials and tools from the web root. Do not expose development services. Switch only after isolated testing and verified recovery.
- Verify GET / redirects to login, sign-in with both factors, owner dashboard, health check, logout, inactive session rejection, static files and blocked routes at desktop and mobile widths. Bypass dynamic page caching, clear stale guide caches and confirm the public response.
- On failure stop the new cron entry, restore the exact earlier document root and routing settings, clear caches and verify the prior guide. Preserve new database activity and private evidence. Restore affected data only from a verified recovery copy after reconciling newer writes. Never drop an account database during rollback.

## Isolated checks

Run `bash shared-hosting/tests/run.sh` with a disposable XAMPP MariaDB distribution under MYSQL_BASE, PHP 8.3, Python 3, Node, Playwright and Chrome. The test initializes a separate socket-only database, limits the application grants, simulates a restricted PHP host on loopback, checks browser workflows and compares a database export with a clean restore. It retains private synthetic test directories for diagnostics. It does not exercise live Apache rewrites, production TLS, actual cron scheduling or host backups.

For the Apache integration test run `bash shared-hosting/tests/run.sh apache` in a disposable Debian or Ubuntu environment with Apache 2.4, PHP 8.3 FPM, OpenSSL and the dependencies above. When running as root, install the ACL tools for the www-data workers. Run the two suites sequentially since both use loopback port 18763.

The Apache test loads the packaged .htaccess, generates a temporary TLS certificate and supplies the expected Host header locally. Chrome accepts the fixture certificate in its test context. The final curl check trusts that certificate explicitly. This verifies rewrite rules, FPM dispatch and secure cookies in isolation. Production DNS, certificate trust, virtual host selection, account permissions and recovery require independent verification.

For the shared edition, preserve the cPanel PHP handler. Run `python3 shared-hosting/prepare-routing.py /private/snapshot/.htaccess /private/new-candidate` on a private copy. Inspect the result before deployment. The helper rejects changed directives and existing output files. The original guide must be withdrawn privately before the switch. Keep unrelated hosting content intact. Recheck the snapshot and target under the release lock.

The Apache suite exercises this merge and restores a disposable guide after the application checks. Set MSA_RECOVERY_DIR to a private absolute directory containing only a trusted index.html and .htaccess snapshot to rehearse with those copies. The test uses a local FPM handler and cannot verify the production PHP selector. Keep backup files out of source control.

### Database preflight

On the database host run `php shared-hosting/check-database.php /private/path/database.json` outside the web root. The settings file must have mode 0600 in a private directory and contain the database, user and password fields. Never pass the password as a command argument. The checker uses the local MySQL socket and a read-only transaction. It requires one database-scoped grant for SELECT, INSERT and UPDATE, a localhost account and the two application tables. Table-specific grants or alternate server grant formats need separate verification. It never reads the owner password or MFA setup key.

A cPanel login confirms hosting access only. The owner setup guide cannot create an application account by itself. Check for an existing private config.php before enrollment. A row with id 1 in msa_owner stores lockout and scheduling state. It cannot authenticate anyone by itself. Verify owner access through the deployed HTTPS login with both factors.
