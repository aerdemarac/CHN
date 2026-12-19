<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/backend/env.php';
loadChnEnv();

$host = (string) (getenv('DB_HOST') ?: '127.0.0.1');
$port = (string) (getenv('DB_PORT') ?: '3306');
$dbName = (string) (getenv('DB_NAME') ?: 'chn_db');
$user = (string) (getenv('DB_USER') ?: 'root');
$pass = getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '';
$charset = (string) (getenv('DB_CHARSET') ?: 'utf8mb4');

if (preg_match('/^[A-Za-z0-9_]+$/', $dbName) !== 1) {
    fwrite(STDERR, "Invalid DB_NAME: {$dbName}\n");
    exit(1);
}

$schemaPath = __DIR__ . DIRECTORY_SEPARATOR . 'schema.sql';
$seedPath = __DIR__ . DIRECTORY_SEPARATOR . 'seed.sql';

foreach ([$schemaPath, $seedPath] as $sqlFile) {
    if (!is_file($sqlFile) || !is_readable($sqlFile)) {
        fwrite(STDERR, "Missing or unreadable SQL file: {$sqlFile}\n");
        exit(1);
    }
}

/**
 * Locate the mysql CLI binary on Windows XAMPP or macOS XAMPP.
 */
function findMysqlBinary(): ?string
{
    $isWindows = PHP_OS_FAMILY === 'Windows';
    $candidates = $isWindows
        ? [
            'C:\\xampp\\mysql\\bin\\mysql.exe',
            'D:\\xampp\\mysql\\bin\\mysql.exe',
        ]
        : [
            '/Applications/XAMPP/xamppfiles/bin/mysql',
            '/Applications/XAMPP/bin/mysql',
            '/opt/homebrew/bin/mysql',
            '/usr/local/bin/mysql',
        ];

    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }

    $whichCmd = $isWindows ? 'where mysql.exe 2>NUL' : 'command -v mysql 2>/dev/null';
    $found = trim((string) shell_exec($whichCmd));
    if ($found !== '') {
        $firstLine = trim(strtok($found, "\r\n") ?: '');
        if ($firstLine !== '' && is_file($firstLine)) {
            return $firstLine;
        }
    }

    return null;
}

/**
 * Execute SQL text through the mysql CLI binary.
 */
function runMysqlSql(string $mysqlBin, array $args, string $sql, string $password): int
{
    $cmd = array_merge([$mysqlBin], $args);
    $env = getenv();
    if ($password !== '') {
        $env['MYSQL_PWD'] = $password;
    } else {
        unset($env['MYSQL_PWD']);
    }

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => STDOUT,
        2 => STDERR,
    ];

    $process = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__), $env);
    if (!is_resource($process)) {
        fwrite(STDERR, "Failed to start mysql process.\n");
        return 1;
    }

    fwrite($pipes[0], $sql);
    fclose($pipes[0]);

    return proc_close($process);
}

$mysqlBin = findMysqlBinary();
if ($mysqlBin === null) {
    fwrite(STDERR, "Could not find XAMPP mysql binary.\n");
    fwrite(STDERR, "Expected C:\\xampp\\mysql\\bin\\mysql.exe (Windows) or /Applications/XAMPP/xamppfiles/bin/mysql (macOS).\n");
    exit(1);
}

$connArgs = [
    '--host=' . $host,
    '--port=' . $port,
    '--user=' . $user,
    '--default-character-set=' . $charset,
];

echo "Using mysql: {$mysqlBin}\n";
echo "Target: {$user}@{$host}:{$port} / {$dbName}\n";

echo "1/3 Dropping database `{$dbName}` if it exists...\n";
if (runMysqlSql($mysqlBin, $connArgs, "DROP DATABASE IF EXISTS `{$dbName}`;\n", $pass) !== 0) {
    fwrite(STDERR, "Failed to drop database `{$dbName}`.\n");
    exit(1);
}

echo "2/3 Importing schema.sql...\n";
$schemaSql = (string) file_get_contents($schemaPath);
if (runMysqlSql($mysqlBin, $connArgs, $schemaSql, $pass) !== 0) {
    fwrite(STDERR, "Failed to import schema.sql.\n");
    exit(1);
}

echo "3/3 Importing seed.sql...\n";
$seedSql = (string) file_get_contents($seedPath);
if (runMysqlSql($mysqlBin, $connArgs, $seedSql, $pass) !== 0) {
    fwrite(STDERR, "Failed to import seed.sql.\n");
    exit(1);
}

echo "Done! `{$dbName}` has been reset and seeded.\n";
exit(0);
