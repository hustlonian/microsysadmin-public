<?php
declare(strict_types=1);

// Local CLI only. This check never writes to the database or loads the owner credential.
if (PHP_SAPI !== 'cli' || $argc !== 2) {
    exit(1);
}
ini_set('display_errors', '0');
require __DIR__ . '/private/store.php';

function ensure(bool $condition): void
{
    if (!$condition) {
        throw new RuntimeException();
    }
}

$stage = 'private settings';
try {
    $file = $argv[1];
    ensure(is_file($file) && !is_link($file) && (fileperms($file) & 0777) === 0600);
    ensure((fileperms(dirname($file)) & 0077) === 0 && filesize($file) <= 8192);
    $config = json_decode(file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
    foreach (['database', 'user', 'password'] as $field) {
        ensure(is_string($config[$field] ?? null) && $config[$field] !== '');
    }
    $name = $config['database'];
    ensure((bool) preg_match('/^[A-Za-z0-9_]+$/D', $name));
    ensure((bool) preg_match('/^[A-Za-z0-9_]+$/D', $config['user']));
    $stage = 'local connection';
    $config['dsn'] = "mysql:host=localhost;dbname=$name;charset=utf8mb4";
    $db = connection($config);
    $db->exec('START TRANSACTION READ ONLY');
    $stage = 'account binding';
    [$database, $account] = $db->query('SELECT DATABASE(), CURRENT_USER()')->fetch(PDO::FETCH_NUM);
    ensure($database === $name && $account === $config['user'] . '@localhost');

    $stage = 'restricted database grants';
    $matched = false;
    foreach ($db->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
        if (str_starts_with($grant, 'GRANT USAGE ON *.* TO ') && !str_contains($grant, 'WITH GRANT OPTION')) {
            continue;
        }
        ensure(!$matched && !str_contains($grant, 'WITH GRANT OPTION'));
        ensure(preg_match('/^GRANT ([A-Z, ]+) ON `([^`]+)`\.\* TO /', $grant, $parts) === 1);
        // An unescaped underscore in a schema grant is a wildcard.
        ensure($parts[2] === str_replace('_', '\\_', $name));
        $privileges = array_map('trim', explode(',', $parts[1]));
        sort($privileges);
        ensure($privileges === ['INSERT', 'SELECT', 'UPDATE']);
        $matched = true;
    }
    ensure($matched);
    $stage = 'schema';
    $tables = $db->query('SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE="BASE TABLE" AND ENGINE="InnoDB"
        ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_COLUMN);
    ensure($tables === ['msa_events', 'msa_owner']);
    ensure((int) $db->query('SELECT COUNT(*) FROM msa_owner')->fetchColumn() === 1);
    ensure((bool) $db->query('SELECT id, failures, locked_until, last_step, requested, checked
        FROM msa_owner WHERE id=1')->fetch());
    $db->query('SELECT id, action, occurred FROM msa_events LIMIT 0');
    $db->rollBack();
    echo "PASS dedicated database, account, grants and application tables\n";
} catch (Throwable) {
    fwrite(STDERR, "Check failed at $stage. No database changes requested.\n");
    exit(1);
}
