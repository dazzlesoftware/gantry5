<?php
/**
 * Runs SQL against the Joomla test database using the credentials of configuration.php.
 * Usage: php joomla-sql.php "SQL" [--scalar]
 * "#__" is replaced by the table prefix. TEST ENVIRONMENT ONLY.
 */

declare(strict_types=1);

require '/var/www/html/configuration.php';

$config = new JConfig();
$pdo = new PDO(
    "mysql:host={$config->host};dbname={$config->db};charset=utf8mb4",
    $config->user,
    $config->password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$sql = str_replace('#__', $config->dbprefix, $argv[1] ?? '');
$statement = $pdo->query($sql);

if (in_array('--scalar', $argv, true)) {
    echo (string) $statement->fetchColumn();
} elseif ($statement->columnCount() > 0) {
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        echo json_encode($row), "\n";
    }
}
