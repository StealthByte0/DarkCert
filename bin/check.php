<?php

declare(strict_types=1);

/**
 * Checks that this machine has everything DarkCert needs.
 *   php bin/check.php        exit code 0 = ready, 1 = something required is missing
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
$ok = true;
$row = static function (string $what, bool $good, string $detail, bool $required = true) use (&$ok): void {
    if (!$good && $required) {
        $ok = false;
    }
    $mark = $good ? "\033[32mOK  \033[0m" : ($required ? "\033[31mFAIL\033[0m" : "\033[33mWARN\033[0m");
    printf("  %s %-22s %s\n", $mark, $what, $detail);
};
$run = static function (array $cmd): ?string {
    $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) {
        return null;
    }
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    return proc_close($p) === 0 ? trim((string) $out) : null;
};

echo "DarkCert - requirements\n\n";

$row('PHP >= 8.1', PHP_VERSION_ID >= 80100, PHP_VERSION);
$hints = ['pdo_sqlite' => 'php-sqlite3', 'zip' => 'php-zip', 'mbstring' => 'php-mbstring', 'openssl' => 'php (built in)', 'sodium' => 'php (built in) / php-sodium'];
foreach ($hints as $ext => $pkg) {
    $row("ext-$ext", extension_loaded($ext), extension_loaded($ext) ? 'loaded' : "missing -> install $pkg");
}

$openssl = getenv('DARKCERT_OPENSSL') ?: 'openssl';
$ver = $run([$openssl, 'version']);
$row('openssl (CLI)', $ver !== null && preg_match('/OpenSSL 3\./', $ver) === 1, $ver ?? 'not found -> apt install openssl');
$pq = $ver !== null && str_contains((string) $run([$openssl, 'list', '-signature-algorithms']), 'ML-DSA');
$row('ML-DSA (OpenSSL 3.5+)', $pq, $pq ? 'post-quantum enabled' : 'optional: only the post-quantum option needs it', false);

$keytool = getenv('DARKCERT_KEYTOOL') ?: 'keytool';
$kt = $run([$keytool, '-help']) !== null || $run(['sh', '-c', 'command -v ' . escapeshellarg($keytool)]) !== null;
$row('keytool (Java)', $kt, $kt ? 'found' : 'optional: apt install default-jre-headless', false);

$storage = getenv('DARKCERT_STORAGE') ?: $root . '/storage';
$row('storage/ writable', is_dir($storage) && is_writable($storage), $storage . (is_writable($storage) ? '' : ' -> chown -R www-data storage && chmod -R 700 storage'));

echo $ok ? "\nReady.\n" : "\nInstall what is marked FAIL and run this again.\n";
exit($ok ? 0 : 1);
