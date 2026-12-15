<?php
/**
 * Conexión de base de datos exclusiva para jobs CLI.
 * No modifica api/config/db.php.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido');
}

function telegramConectarBD(): PDO
{
    $entorno = strtolower(
        trim((string) (getenv('APP_ENV') ?: ''))
    );

    if (!in_array(
        $entorno,
        ['local', 'production'],
        true
    )) {
        throw new RuntimeException(
            'Configura APP_ENV=local o APP_ENV=production.'
        );
    }

    $archivo = __DIR__ . '/../config/secrets.php';

    $privado = is_file($archivo)
        ? require $archivo
        : [];

    $privado = is_array($privado)
        ? $privado
        : [];

    $local = $entorno === 'local';

    $claveBD = $local ? 'db_local' : 'db_prod';

    $p = is_array($privado[$claveBD] ?? null)
        ? $privado[$claveBD]
        : [];

    $prefijo = $local ? 'DB_LOCAL_' : 'DB_';

    $get = static function (
        string $clave,
        string $respaldo = ''
    ) use ($prefijo, $p): string {
        $valor = getenv($prefijo . $clave);

        if ($valor !== false) {
            return (string) $valor;
        }

        $campo = [
            'HOST' => 'host',
            'NAME' => 'db',
            'USER' => 'user',
            'PASS' => 'password',
            'PORT' => 'port',
        ][$clave];

        return (string) ($p[$campo] ?? $respaldo);
    };

    $host = $get(
        'HOST',
        $local ? '127.0.0.1' : ''
    );

    $db = $get(
        'NAME',
        $local ? 'bd_smartcell' : ''
    );

    $user = $get(
        'USER',
        $local ? 'root' : ''
    );

    $pass = $get('PASS', '');
    $port = $get('PORT', '3306');

    if (
        $host === '' ||
        $db === '' ||
        $user === '' ||
        !ctype_digit($port)
    ) {
        throw new RuntimeException(
            'Configuración de base de datos incompleta.'
        );
    }

    $dsn = "mysql:host={$host};port={$port};" .
           "dbname={$db};charset=utf8mb4";

    $pdo = new PDO(
        $dsn,
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false,
        ]
    );

    $pdo->exec("SET time_zone = '-05:00'");

    return $pdo;
}