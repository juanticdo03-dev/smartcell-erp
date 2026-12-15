<?php
// helpers/reparacion_qr.php
// Lógica del QR de seguimiento de reparaciones (token público, URL pública y consulta de solo lectura).
// Incluirlo no inicia sesión ni envía cabeceras: lo usan api/reparacion_qr.php,
// pages/seguimiento.php y tests/reparacion_qr_test.php.

/** Error de configuración de la URL pública (mensaje seguro para mostrar al usuario). */
class QrConfigException extends RuntimeException
{
}

/** Un token público son exactamente 48 caracteres hexadecimales (D evita aceptar un "\n" final). */
const QR_TOKEN_REGEX = '/^[a-f0-9]{48}$/D';

/**
 * Únicas columnas de device_repairs que la vista pública puede leer.
 * Todo lo que no esté aquí (montos, notas, bloqueo, DNI, teléfono, falla...) es dato interno.
 */
const QR_CAMPOS_PUBLICOS = [
    'repair_code', 'device_type', 'device_description', 'status',
    'created_at', 'updated_at', 'delivered_at',
];

function qrTokenValido($token): bool
{
    return is_string($token) && preg_match(QR_TOKEN_REGEX, $token) === 1;
}

function qrNuevoToken(): string
{
    return bin2hex(random_bytes(24)); // 192 bits
}

/**
 * Valida una URL base pública y la devuelve normalizada (sin "/" final).
 * Exige HTTPS; HTTP solo se acepta en entorno local ($permitirHttp).
 */
function qrValidarUrlBase(string $url, bool $permitirHttp): string
{
    $partes = parse_url(trim($url));
    if ($partes === false || empty($partes['scheme']) || empty($partes['host'])) {
        throw new QrConfigException('La URL pública configurada no es válida.');
    }

    $esquema = strtolower($partes['scheme']);
    if ($esquema !== 'https' && !($permitirHttp && $esquema === 'http')) {
        throw new QrConfigException('La URL pública debe usar HTTPS.');
    }

    if (isset($partes['user']) || isset($partes['pass']) || isset($partes['query']) || isset($partes['fragment'])) {
        throw new QrConfigException('La URL pública no debe incluir usuario, contraseña, parámetros ni fragmento.');
    }

    $host = $partes['host'];
    $hostSinCorchetes = trim($host, '[]');
    $hostValido = filter_var($hostSinCorchetes, FILTER_VALIDATE_IP) !== false
        || preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/Di', $host) === 1;
    if (!$hostValido) {
        throw new QrConfigException('El dominio de la URL pública no es válido.');
    }

    $ruta = rtrim($partes['path'] ?? '', '/');
    if ($ruta !== '' && preg_match('#^(/[A-Za-z0-9._~-]+)+$#D', $ruta) !== 1) {
        throw new QrConfigException('La ruta de la URL pública contiene caracteres no permitidos.');
    }

    return $esquema . '://' . $host . (isset($partes['port']) ? ':' . $partes['port'] : '') . $ruta;
}

/**
 * URL base pública del sistema (sin "/" final). NO usa la cabecera HTTP_HOST, que el cliente puede falsificar.
 *  - Con URL configurada (SMARTCELL_PUBLIC_URL o public_base_url en secrets.php): se valida y se usa.
 *  - Sin configurar en producción: error claro.
 *  - Sin configurar en entorno local (XAMPP): se usa SERVER_ADDR, que lo define el servidor y no el cliente.
 *
 * @param array       $secrets  contenido de secrets.php
 * @param array       $server   normalmente $_SERVER
 * @param bool        $esLocal  $isLocal definido en api/config/db.php
 * @param string|null $envUrl   valor de SMARTCELL_PUBLIC_URL; null = leerlo con getenv()
 */
function qrUrlBasePublica(array $secrets, array $server, bool $esLocal, $envUrl = null): string
{
    if ($envUrl === null) {
        $envUrl = getenv('SMARTCELL_PUBLIC_URL');
    }
    $configurada = is_string($envUrl) && $envUrl !== '' ? $envUrl : (string) ($secrets['public_base_url'] ?? '');

    if ($configurada !== '') {
        return qrValidarUrlBase($configurada, $esLocal);
    }

    if (!$esLocal) {
        throw new QrConfigException(
            'Falta configurar la URL pública del sistema (SMARTCELL_PUBLIC_URL o public_base_url en secrets.php).'
        );
    }

    $ip = (string) ($server['SERVER_ADDR'] ?? '');
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        throw new QrConfigException(
            'No se pudo determinar la dirección del servidor local. Configure public_base_url en secrets.php.'
        );
    }

    $https  = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off')
        || strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || strtolower((string) ($server['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on';
    $puerto = (int) ($server['SERVER_PORT'] ?? ($https ? 443 : 80));
    $sufijo = ($puerto === ($https ? 443 : 80)) ? '' : ':' . $puerto;
    $host   = strpos($ip, ':') !== false ? '[' . $ip . ']' : $ip;
    $raiz   = rtrim(str_replace('\\', '/', dirname(dirname((string) ($server['SCRIPT_NAME'] ?? '')))), '/');

    return qrValidarUrlBase(($https ? 'https' : 'http') . '://' . $host . $sufijo . $raiz, true);
}

/** Reparación existente y no eliminada, o null. */
function qrBuscarReparacionActiva(PDO $pdo, int $repairId): ?array
{
    $stmt = $pdo->prepare("SELECT id, repair_code FROM device_repairs WHERE id = ? AND deleted_at IS NULL LIMIT 1");
    $stmt->execute([$repairId]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila ?: null;
}

function qrTokenDe(PDO $pdo, int $repairId): string
{
    $stmt = $pdo->prepare("SELECT token FROM repair_public_tokens WHERE repair_id = ? LIMIT 1");
    $stmt->execute([$repairId]);
    return (string) $stmt->fetchColumn();
}

/**
 * Token actual de la reparación; lo crea si no existe. Devuelve null si la reparación no existe o está eliminada.
 * Los errores reales de la base de datos se propagan como excepción (nada se ignora en silencio).
 *
 * @return array{repair_id:int, repair_code:string, token:string}|null
 */
function qrObtenerOCrearToken(PDO $pdo, int $repairId): ?array
{
    $reparacion = qrBuscarReparacionActiva($pdo, $repairId);
    if ($reparacion === null) {
        return null;
    }

    // Si la orden ya tiene token, la cláusula ON DUPLICATE KEY no cambia nada.
    $pdo->prepare(
        "INSERT INTO repair_public_tokens (repair_id, token) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE repair_id = repair_id"
    )->execute([$repairId, qrNuevoToken()]);

    $token = qrTokenDe($pdo, $repairId);
    if (!qrTokenValido($token)) {
        throw new RuntimeException('No se pudo obtener el token de la reparación.');
    }

    return [
        'repair_id'   => (int) $reparacion['id'],
        'repair_code' => (string) $reparacion['repair_code'],
        'token'       => $token,
    ];
}

/**
 * Reemplaza el token de la reparación; el anterior deja de funcionar al instante.
 *
 * @return array{repair_id:int, repair_code:string, token:string}|null
 */
function qrRegenerarToken(PDO $pdo, int $repairId): ?array
{
    $reparacion = qrBuscarReparacionActiva($pdo, $repairId);
    if ($reparacion === null) {
        return null;
    }

    $nuevo = qrNuevoToken();
    $pdo->prepare(
        "INSERT INTO repair_public_tokens (repair_id, token) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE token = ?, regenerated_at = NOW()"
    )->execute([$repairId, $nuevo, $nuevo]);

    if (qrTokenDe($pdo, $repairId) !== $nuevo) {
        throw new RuntimeException('No se pudo regenerar el token de la reparación.');
    }

    return [
        'repair_id'   => (int) $reparacion['id'],
        'repair_code' => (string) $reparacion['repair_code'],
        'token'       => $nuevo,
    ];
}

/**
 * Devuelve únicamente fotografías válidas de una reparación.
 * No confía en las rutas guardadas en la base de datos.
 */
function qrEvidenciasPublicas($json): array
{
    if (!is_string($json) || trim($json) === '') {
        return [];
    }

    $archivos = json_decode($json, true);

    if (!is_array($archivos)) {
        return [];
    }

    $directorio = realpath(__DIR__ . '/../uploads/repairs');

    if ($directorio === false) {
        return [];
    }

    $base = rtrim($directorio, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $permitidos = ['image/jpeg', 'image/png', 'image/webp'];
    $resultado = [];

    foreach ($archivos as $archivo) {
        if (is_string($archivo)) {
            $nombre = $archivo;
            $etapa = 'antes';
        } elseif (is_array($archivo)) {
            $nombre = $archivo['name'] ?? '';
            $etapa = ($archivo['stage'] ?? '') === 'despues'
                ? 'despues'
                : 'antes';
        } else {
            continue;
        }

        if (
            !is_string($nombre)
            || $nombre === ''
            || basename($nombre) !== $nombre
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.(jpg|jpeg|png|webp)$/iD', $nombre) !== 1
        ) {
            continue;
        }

        $ruta = realpath($directorio . DIRECTORY_SEPARATOR . $nombre);

        if (
            $ruta === false
            || strpos($ruta, $base) !== 0
            || !is_file($ruta)
        ) {
            continue;
        }

        $mime = $finfo->file($ruta);

        if (!in_array($mime, $permitidos, true)) {
            continue;
        }

        $resultado[] = [
            'url' => '../uploads/repairs/' . rawurlencode($nombre),
            'stage' => $etapa,
        ];
    }

    return $resultado;
}
/**
 * Datos públicos de la reparación asociada a un token (solo QR_CAMPOS_PUBLICOS), o null si el token
 * es inválido, no existe o la reparación fue eliminada.
 */
function qrBuscarReparacionPublica(PDO $pdo, string $token): ?array
{
    if (!qrTokenValido($token)) {
        return null;
    }

    $columnas = implode(', ', array_map(static function ($c) {
        return 'r.' . $c;
    }, QR_CAMPOS_PUBLICOS)); // lista fija definida arriba, nunca entrada del usuario

    $stmt = $pdo->prepare(
        "SELECT $columnas, r.images AS _evidencias_json
           FROM repair_public_tokens t
           INNER JOIN device_repairs r ON r.id = t.repair_id
          WHERE t.token = ? AND r.deleted_at IS NULL
          LIMIT 1"
    );
    $stmt->execute([$token]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$fila) {
        return null;
    }

    $evidenciasJson = $fila['_evidencias_json'] ?? null;
    unset($fila['_evidencias_json']);
    $fila['public_evidences'] = qrEvidenciasPublicas($evidenciasJson);

    return $fila ?: null;
}
