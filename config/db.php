<?php
declare(strict_types=1);

// Local XAMPP defaults. Set UNITRADE_DB_* environment variables for other installations.
$host = '127.0.0.1';
$port = '3306';
$dbname = 'unitrade_integrated';
$dbuser = 'root';
$dbpass = '';

try {
    if (getenv('UNITRADE_ENV') === 'production'
        && ($dbuser === false || $dbuser === '' || $dbuser === 'root' || $dbpass === false || $dbpass === '')) {
        throw new RuntimeException('Production database credentials are missing.');
    }

    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $dbuser === false ? 'root' : $dbuser,
        $dbpass === false ? '' : $dbpass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException | RuntimeException $exception) {
    error_log('UniTrade database: ' . $exception->getMessage());
    http_response_code(503);
    exit('Database unavailable. Check the UniTrade configuration and MySQL service.');
}
