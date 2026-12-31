<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/store.php';
$db = connection(require __DIR__ . '/config.php');
$db->beginTransaction();
$pending = $db->query('SELECT requested FROM msa_owner WHERE id=1 FOR UPDATE')->fetchColumn();
if ($pending) {
    foreach (['app.php', 'dashboard.php', 'login.php', 'Csrf.php', 'TotpService.php'] as $file) {
        if (!is_readable(__DIR__ . '/' . $file)) {
            throw new RuntimeException('Private application file unavailable');
        }
    }
    $db->exec('UPDATE msa_owner SET checked=UTC_TIMESTAMP(), requested=NULL WHERE id=1');
    audit($db, 'Database and application file check passed');
}
$db->commit();
