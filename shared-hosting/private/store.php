<?php
declare(strict_types=1);

function connection(array $config): PDO
{
    if (!str_starts_with($config['dsn'], 'mysql:')) {
        throw new RuntimeException('MySQL required');
    }
    return new PDO($config['dsn'], $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
    ]);
}

function audit(PDO $db, string $event): void
{
    $db->prepare('INSERT INTO msa_events (action, occurred) VALUES (?,UTC_TIMESTAMP())')->execute([$event]);
}

// A single row serializes concurrent attempts across sessions for this single-owner edition.
function verifyFactor(PDO $db, array $config, bool $second): bool
{
    $db->beginTransaction();
    $row = $db->query('SELECT *, UNIX_TIMESTAMP() AS now_s FROM msa_owner WHERE id=1 FOR UPDATE')->fetch();
    if (!$row || $row['locked_until'] > $row['now_s']) {
        $db->rollBack();
        return false;
    }
    $code = $_POST['mfa_code'] ?? '';
    if ($second) {
        $step = intdiv(time(), 30);
        $ok = is_string($code) && preg_match('/^[0-9]{6}$/D', $code)
            && (new SysAdmin\TotpService())->verify($config['totp'], $code, 0)
            && $step === intdiv(time(), 30) && $step > $row['last_step'];
    } else {
        $password = $_POST['password'] ?? '';
        $ok = is_string($password) && strlen($password) <= 72
            && password_verify($password, $config['hash'])
            && ($_POST['username'] ?? null) === $config['owner'];
    }
    if (!$ok) {
        $failures = $row['failures'] + 1;
        $db->prepare('UPDATE msa_owner SET failures=?, locked_until=? WHERE id=1')
            ->execute([$failures % 5, $failures >= 5 ? $row['now_s'] + 900 : 0]);
        audit($db, 'Sign-in declined');
    } elseif ($second) {
        $db->prepare('UPDATE msa_owner SET failures=0, locked_until=0, last_step=? WHERE id=1')
            ->execute([$step]);
        audit($db, 'Owner signed in');
    }
    $db->commit();
    return $ok;
}
