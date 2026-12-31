<?php
declare(strict_types=1);

// Run only on a private workstation. Never upload this tool or its input.
if (PHP_SAPI !== 'cli' || $argc !== 2 || !stream_isatty(STDIN) || !stream_isatty(STDOUT)) {
    exit(1);
}
require __DIR__ . '/../classes/TotpService.php';
umask(0077);
function ask(string $label, bool $private = false): string
{
    echo $label . ' ';
    if ($private) {
        system('stty -echo', $status);
        if ($status !== 0) {
            throw new RuntimeException('Private input unavailable');
        }
    }
    try {
        $answer = rtrim((string) fgets(STDIN), "\r\n");
    } finally {
        if ($private) {
            system('stty echo');
            echo PHP_EOL;
        }
    }
    if ($answer === '') {
        throw new RuntimeException('Empty input');
    }
    return $answer;
}

$path = $argv[1] . '/config.php';
if (!is_dir($argv[1]) || file_exists($path) || (fileperms($argv[1]) & 0077)) {
    throw new RuntimeException("Choose a new private directory with permissions 0700.");
}
$name = ask('New cPanel database name');
if (!preg_match('/^[A-Za-z0-9_]+$/D', $name)) {
    throw new RuntimeException('Invalid database name');
}
$config = ['dsn' => "mysql:host=localhost;dbname=$name;charset=utf8mb4",
    'user' => ask('Dedicated database user'), 'password' => ask('Database password', true),
    'owner' => trim(ask('Owner username'))];
$password = ask('New unique owner password (16–72 bytes)', true);
if (strlen($password) < 16 || strlen($password) > 72 || $config['owner'] === ''
    || !hash_equals($password, ask('Repeat owner password', true))) {
    throw new RuntimeException('Invalid credentials or mismatch');
}
$config['hash'] = password_hash($password, PASSWORD_DEFAULT);
$auth = new SysAdmin\TotpService();
$config['totp'] = $auth->generateSecret();
echo "Enter this setup key in your private authenticator for MicroSysAdmin, then store it securely offline.\n",
    $config['totp'], PHP_EOL;
if (!$auth->verify($config['totp'], ask('Current authenticator code', true), 0)) {
    throw new RuntimeException('Invalid code. Discard this enrollment.');
}
$handle = fopen($path, 'xb');
$data = "<?php\nreturn " . var_export($config, true) . ";\n";
if (!$handle || fwrite($handle, $data) !== strlen($data) || !fclose($handle)) {
    throw new RuntimeException('Private configuration could not be saved');
}
echo "Enrollment verified. Store config.php outside the document root.\n";
