<?php
// api/config/db.php

// Forzar zona horaria de Perú en PHP
date_default_timezone_set('America/Lima');

$hostName   = $_SERVER['HTTP_HOST'] ?? '';
$serverAddr = $_SERVER['SERVER_ADDR'] ?? '';
$isCli      = (php_sapi_name() === 'cli');

$isLocal = $isCli ||
           in_array($hostName, ['localhost', '127.0.0.1', '::1', '[::1]'], true) ||
           str_starts_with($hostName, 'localhost:') ||
           str_starts_with($hostName, '127.0.0.1:') ||
           str_starts_with($hostName, '[::1]:') ||
           str_starts_with($hostName, '192.168.') ||
           str_starts_with($hostName, '10.') ||
           in_array($serverAddr, ['127.0.0.1', '::1'], true) ||
           str_starts_with($serverAddr, '192.168.') ||
           str_starts_with($serverAddr, '10.');

// Cargar archivo de credenciales privadas si existe
$secretsFile = __DIR__ . '/secrets.php';
$secrets = is_file($secretsFile) ? require $secretsFile : [];

if ($isLocal) {
    // Entorno Local (XAMPP por defecto o configuración personalizada en secrets.php)
    $host     = getenv('DB_LOCAL_HOST') ?: ($secrets['db_local']['host'] ?? '127.0.0.1');
    $db       = getenv('DB_LOCAL_NAME') ?: ($secrets['db_local']['db'] ?? 'bd_smartcell');
    $user     = getenv('DB_LOCAL_USER') ?: ($secrets['db_local']['user'] ?? 'root');
    $password = getenv('DB_LOCAL_PASS') !== false ? getenv('DB_LOCAL_PASS') : ($secrets['db_local']['password'] ?? '');
    $port     = getenv('DB_LOCAL_PORT') ?: ($secrets['db_local']['port'] ?? '3306');
} else {
    // Entorno Remoto / Producción (Cargado desde secrets.php o variables de entorno)
    $host     = getenv('DB_HOST') ?: ($secrets['db_prod']['host'] ?? 'sqlXXX.infinityfree.com');
    $db       = getenv('DB_NAME') ?: ($secrets['db_prod']['db'] ?? 'if0_xxxxxxxx_smartcell');
    $user     = getenv('DB_USER') ?: ($secrets['db_prod']['user'] ?? 'if0_xxxxxxxx');
    $password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($secrets['db_prod']['password'] ?? '');
    $port     = getenv('DB_PORT') ?: ($secrets['db_prod']['port'] ?? '3306');
}

$charset = 'utf8mb4';
$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $password, $options);

    // Forzar zona horaria de Perú en MySQL/MariaDB
    $pdo->exec("SET time_zone = '-05:00';");

} catch (PDOException $e) {
    error_log("Error de conexión BD: " . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "status"  => "error",
        "message" => "Error de conexión a la base de datos."
    ]);
    exit;
}