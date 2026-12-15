
<?php
/**
 * SmartCell ERP - Diagnostico de arranque.
 * Ejecutar solamente en local desde terminal.
 * No muestra el token ni el Chat ID.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido');
}

require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/telegram_db.php';

echo PHP_EOL;
echo "====================================\n";
echo " SMARTCELL - DIAGNOSTICO TELEGRAM\n";
echo "====================================\n\n";

// 1. Entorno
$entorno = getenv('APP_ENV') ?: 'NO DEFINIDO';

echo "APP_ENV: {$entorno}\n";

// 2. Credenciales
echo "TOKEN: " .
    (getenv('TELEGRAM_BOT_TOKEN') ? 'PRESENTE' : 'FALTANTE') .
    PHP_EOL;

echo "CHAT ID: " .
    (getenv('TELEGRAM_CHAT_ID') ? 'PRESENTE' : 'FALTANTE') .
    PHP_EOL;

// 3. Validar configuración de Telegram
try {
    telegramExigirConfiguracion();
    echo "CONFIGURACION TELEGRAM: OK\n";
} catch (Throwable $e) {
    echo "CONFIGURACION TELEGRAM: ERROR\n";
    echo "Motivo: Credenciales ausentes o formato invalido.\n";
}

// 4. Extensiones PHP
echo "PDO MYSQL: " .
    (extension_loaded('pdo_mysql') ? 'OK' : 'ERROR') .
    PHP_EOL;

echo "CURL: " .
    (extension_loaded('curl') ? 'OK' : 'ERROR') .
    PHP_EOL;

// 5. Conexion MySQL
try {
    $pdo = telegramConectarBD();

    echo "CONEXION MYSQL: OK\n";

    $nombreBD = $pdo->query(
        "SELECT DATABASE()"
    )->fetchColumn();

    echo "BASE DE DATOS: {$nombreBD}\n";

    // 6. Verificar tablas
    foreach (['telegram_outbox', 'telegram_logs'] as $tabla) {
        try {
            $cantidad = $pdo->query(
                "SELECT COUNT(*) FROM `{$tabla}`"
            )->fetchColumn();

            echo "{$tabla}: OK ({$cantidad} registros)\n";
        } catch (Throwable $e) {
            echo "{$tabla}: ERROR\n";
            echo "Motivo: " . $e->getMessage() . PHP_EOL;
        }
    }

} catch (Throwable $e) {
    echo "CONEXION MYSQL: ERROR\n";
    echo "Tipo: " . get_class($e) . PHP_EOL;
    echo "Motivo: " . $e->getMessage() . PHP_EOL;
}

echo "\nDIAGNOSTICO FINALIZADO.\n";
