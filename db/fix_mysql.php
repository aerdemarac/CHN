<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

if (PHP_OS_FAMILY !== 'Windows') {
    fwrite(STDERR, "This recovery script is for Windows XAMPP (mysql\\backup -> mysql\\data).\n");
    exit(1);
}

/**
 * Locate the Windows XAMPP MySQL directory containing bin\mysqld.exe and backup\.
 */
function findXamppMysqlDir(): ?string
{
    $candidates = [
        dirname(__DIR__, 3) . '\\mysql',
        'C:\\xampp\\mysql',
        'D:\\xampp\\mysql',
    ];

    foreach ($candidates as $dir) {
        if (is_dir($dir . '\\backup') && is_file($dir . '\\bin\\mysqld.exe')) {
            return $dir;
        }
    }

    return null;
}

/**
 * Recursively copy a directory.
 */
function copyDirectory(string $source, string $destination): void
{
    if (!is_dir($destination) && !mkdir($destination, 0777, true) && !is_dir($destination)) {
        throw new RuntimeException("Failed to create directory: {$destination}");
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        $targetPath = $destination . DIRECTORY_SEPARATOR . $iterator->getSubPathName();
        if ($item->isDir()) {
            if (!is_dir($targetPath) && !mkdir($targetPath, 0777, true) && !is_dir($targetPath)) {
                throw new RuntimeException("Failed to create directory: {$targetPath}");
            }
        } elseif (!copy($item->getPathname(), $targetPath)) {
            throw new RuntimeException("Failed to copy file to: {$targetPath}");
        }
    }
}

/**
 * Wait until TCP 127.0.0.1:3306 accepts connections.
 */
function waitForMysqlPort(string $host = '127.0.0.1', int $port = 3306, int $timeoutSeconds = 15): bool
{
    $deadline = microtime(true) + $timeoutSeconds;
    while (microtime(true) < $deadline) {
        $conn = @fsockopen($host, $port, $errno, $errstr, 1);
        if (is_resource($conn)) {
            fclose($conn);
            return true;
        }
        usleep(300000);
    }
    return false;
}

$mysqlDir = findXamppMysqlDir();
if ($mysqlDir === null) {
    fwrite(STDERR, "Could not locate XAMPP mysql directory with backup\\ and bin\\mysqld.exe.\n");
    exit(1);
}

$dataDir = $mysqlDir . '\\data';
$backupDir = $mysqlDir . '\\backup';
$mysqldExe = $mysqlDir . '\\bin\\mysqld.exe';
$myIni = $mysqlDir . '\\bin\\my.ini';
$resetScript = __DIR__ . '\\reset_db.php';

if (!is_file($resetScript)) {
    fwrite(STDERR, "Missing db\\reset_db.php.\n");
    exit(1);
}

echo "XAMPP MySQL directory: {$mysqlDir}\n";

echo "1/6 Stopping any running mysqld.exe processes...\n";
exec('taskkill /F /IM mysqld.exe 2>NUL');
usleep(500000);

if (is_dir($dataDir)) {
    $archiveDir = $mysqlDir . '\\data_old_' . date('Ymd_His');
    echo "2/6 Backing up corrupted data\\ to " . basename($archiveDir) . "...\n";
    if (!@rename($dataDir, $archiveDir)) {
        fwrite(STDERR, "Failed to rename {$dataDir}. Close XAMPP / MySQL locks and retry.\n");
        exit(1);
    }
} else {
    echo "2/6 No existing data\\ directory found; creating fresh one...\n";
}

echo "3/6 Restoring clean data\\ from backup\\...\n";
try {
    copyDirectory($backupDir, $dataDir);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

echo "4/6 Starting mysqld.exe...\n";
$args = is_file($myIni) ? "--defaults-file=\\\"{$myIni}\\\"" : '';
$psCmd = sprintf(
    'powershell -NoProfile -Command "Start-Process -FilePath \'%s\' %s -WindowStyle Hidden"',
    str_replace("'", "''", $mysqldExe),
    $args !== '' ? "-ArgumentList '{$args}'" : ''
);
exec($psCmd, $out, $startCode);

require_once dirname(__DIR__) . '/backend/env.php';
loadChnEnv();
$host = (string) (getenv('DB_HOST') ?: '127.0.0.1');
$port = (int) (getenv('DB_PORT') ?: 3306);
$dbUser = (string) (getenv('DB_USER') ?: 'root');
$dbPass = getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '';

if (!waitForMysqlPort($host, $port, 15)) {
    fwrite(STDERR, "MySQL did not open {$host}:{$port} within 15s. Check {$dataDir}\\mysql_error.log.\n");
    exit(1);
}

echo "5/6 Applying .env MySQL credentials for `root`...\n";
try {
    $bootstrapPdo = new PDO(
        "mysql:host={$host};port={$port};charset=utf8mb4",
        'root',
        '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $quotedPass = $bootstrapPdo->quote($dbPass);
    foreach (['localhost', '127.0.0.1', '::1'] as $h) {
        $bootstrapPdo->exec("ALTER USER IF EXISTS 'root'@'{$h}' IDENTIFIED BY {$quotedPass}");
    }
    if ($dbUser !== '' && $dbUser !== 'root' && preg_match('/^[A-Za-z0-9_]+$/', $dbUser) === 1) {
        foreach (['localhost', '127.0.0.1'] as $h) {
            $bootstrapPdo->exec("CREATE USER IF NOT EXISTS '{$dbUser}'@'{$h}' IDENTIFIED BY {$quotedPass}");
            $bootstrapPdo->exec("GRANT ALL PRIVILEGES ON *.* TO '{$dbUser}'@'{$h}' WITH GRANT OPTION");
        }
    }
    $bootstrapPdo->exec('FLUSH PRIVILEGES');
} catch (Throwable $e) {
    fwrite(STDERR, "Failed to apply .env credentials: " . $e->getMessage() . "\n");
    exit(1);
}

echo "6/6 Running db\\reset_db.php to import schema.sql and seed.sql...\n\n";
$phpBin = PHP_BINARY;
$cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($resetScript);
passthru($cmd, $resetExit);

if ($resetExit !== 0) {
    fwrite(STDERR, "db\\reset_db.php exited with code {$resetExit}.\n");
    exit($resetExit);
}

echo "\nAll done! MySQL recovered and CHN database is ready.\n";
exit(0);
