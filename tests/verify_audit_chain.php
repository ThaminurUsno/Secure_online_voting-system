<?php
// tests/verify_audit_chain.php
// Standalone CLI verifier for the append-only audit trail.
// Loads the project's own Singleton + AuditLogger classes WITHOUT modifying any
// project file, then walks the SHA-256 hash chain exactly as Admin > Audit
// trail > "Verify integrity" does.
//
// Usage (from the project folder):
//   php tests/verify_audit_chain.php \
//       --host=localhost --user=root --pass= --db=cse327_voting \
//       --socket=/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock
//
// Exit codes: 0 = chain intact, 1 = chain broken / DB unreachable.

$opt = ['host' => 'localhost', 'user' => 'root', 'pass' => '', 'db' => 'cse327_voting', 'socket' => ''];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(host|user|pass|db|socket)=(.*)$/', $arg, $m)) {
        $opt[$m[1]] = $m[2];
    }
}

if ($opt['socket'] !== '') {
    ini_set('mysqli.default_socket', $opt['socket']);
}

if (!defined('DB_HOST')) define('DB_HOST', $opt['host']);
if (!defined('DB_USER')) define('DB_USER', $opt['user']);
if (!defined('DB_PASS')) define('DB_PASS', $opt['pass']);
if (!defined('DB_NAME')) define('DB_NAME', $opt['db']);

require __DIR__ . '/../classes/patterns/Database.php';
require __DIR__ . '/../classes/patterns/AuthProxy.php';        // defines ActionInterface
require __DIR__ . '/../classes/patterns/AuditDecorator.php';

try {
    $db = Database::getInstance();
} catch (Throwable $e) {
    fwrite(STDERR, "DB connect failed: {$e->getMessage()}\n");
    exit(1);
}

$count  = (int)$db->fetchValue("SELECT COUNT(*) FROM audit_logs");
$report = AuditLogger::verifyChain();

printf("audit_logs rows      : %d\n", $count);
printf("chain verification   : %s\n", $report['ok'] ? 'INTACT' : 'BROKEN');
printf("entries checked      : %d\n", (int)$report['checked']);
printf("chain head hash      : %s\n", $report['head'] ?? ($report['broken_at'] ? '-' : '-'));
if (!$report['ok']) {
    printf("FIRST TAMPERED ROW   : log_id %d\n", (int)$report['broken_at']);
    exit(1);
}
exit(0);
