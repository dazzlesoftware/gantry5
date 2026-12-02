<?php
/**
 * Runs SQL against the phpBB test database using the credentials of config.php.
 * Usage: php phpbb-sql.php "SQL" [--scalar]
 * "phpbb_" at the start of a table name is replaced by the table prefix. TEST ENVIRONMENT ONLY.
 */

declare(strict_types=1);

$dbhost = $dbport = $dbname = $dbuser = $dbpasswd = $table_prefix = '';
require '/var/www/html/config.php';

$pdo = new PDO(
    "mysql:host={$dbhost};" . ($dbport ? "port={$dbport};" : '') . "dbname={$dbname};charset=utf8mb4",
    $dbuser,
    $dbpasswd,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$sql = preg_replace('/\bphpbb_/', $table_prefix, $argv[1] ?? '');
$statement = $pdo->query($sql);

if (in_array('--scalar', $argv, true)) {
    echo (string) $statement->fetchColumn();
} elseif ($statement->columnCount() > 0) {
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        echo json_encode($row), "\n";
    }
}
