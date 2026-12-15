<?php
/**
 * SmartCell ERP - Módulo de Idempotencia y Control de Concurrencia
 * Previene el doble envío de transacciones críticas (ventas, compras)
 * gestionando bloqueos atómicos y caché de respuestas previas
 * mediante las tablas del sistema 'cache' y 'cache_locks'.
 */

/**
 * Obtiene y valida la clave de idempotencia enviada por el cliente.
 * Inspecciona encabezados HTTP (X-Idempotency-Key) y parámetros en el payload.
 *
 * @param array $input Datos de la petición decodificados.
 * @return string|null Clave sanitizada o null si no se proporcionó o no es válida.
 */
function getIdempotencyKey(array $input = []): ?string {
    $rawKey = $_SERVER['HTTP_X_IDEMPOTENCY_KEY'] 
        ?? $input['idempotency_key'] 
        ?? $_POST['idempotency_key'] 
        ?? null;

    if (!is_string($rawKey)) {
        return null;
    }

    $trimmed = trim($rawKey);
    // Admitir UUID v4, cadenas alfanuméricas, guiones y dos puntos de hasta 100 caracteres
    if ($trimmed === '' || strlen($trimmed) > 100 || !preg_match('/^[a-zA-Z0-9_\-\.:]+$/', $trimmed)) {
        return null;
    }

    return $trimmed;
}

/**
 * Genera una huella digital determinista cuando el cliente no suministra clave explícita.
 * Previene dobles clics inmediatos en ráfaga basados en sesión y carga útil.
 *
 * @param string $scope Ámbito de la transacción (ej. 'venta', 'compra').
 * @param array $input Contenido de la petición.
 * @return string Identificador de huella digital.
 */
function generateRequestFingerprint(string $scope, array $input): string {
    $userId = $_SESSION['user_id'] ?? session_id() ?? 'guest';
    $sanitized = $input;
    unset($sanitized['idempotency_key'], $sanitized['_token']);
    $payloadHash = hash('sha256', json_encode($sanitized));
    return 'fp:' . substr(hash('sha256', $scope . ':' . $userId . ':' . $payloadHash), 0, 40);
}

/**
 * Recupera una respuesta previamente procesada y almacenada en 'cache' si aún no ha expirado.
 *
 * @param PDO $pdo Conexión PDO a base de datos.
 * @param string $scope Ámbito ('venta', 'compra').
 * @param string $key Clave de idempotencia.
 * @return array|null Respuesta JSON decodificada o null si no existe o expiró.
 */
function getIdempotencyCache(PDO $pdo, string $scope, string $key): ?array {
    try {
        $cacheKey = 'idemp:' . $scope . ':' . $key;
        $now = time();

        $stmt = $pdo->prepare("SELECT `value` FROM cache WHERE `key` = ? AND expiration > ? LIMIT 1");
        $stmt->execute([$cacheKey, $now]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row && !empty($row['value'])) {
            $data = json_decode($row['value'], true);
            if (is_array($data)) {
                return $data;
            }
        }
    } catch (Throwable $e) {
        error_log("Error al consultar cache de idempotencia: " . $e->getMessage());
    }
    return null;
}

/**
 * Intenta adquirir un bloqueo de concurrencia atómico en 'cache_locks'.
 *
 * @param PDO $pdo Conexión PDO a base de datos.
 * @param string $scope Ámbito ('venta', 'compra').
 * @param string $key Clave de idempotencia.
 * @param string $owner Identificador único del proceso solicitante.
 * @param int $ttlSeconds Tiempo de vigencia del bloqueo antes de auto-expirar.
 * @return bool True si el bloqueo fue otorgado; false si ya existe un proceso activo con la misma clave.
 */
function acquireIdempotencyLock(PDO $pdo, string $scope, string $key, string $owner, int $ttlSeconds = 30): bool {
    $lockKey = 'lock:idemp:' . $scope . ':' . $key;
    $now = time();
    $expiration = $now + $ttlSeconds;

    try {
        // Purgar bloqueo anterior si ya superó su tiempo de expiración
        $stmtClean = $pdo->prepare("DELETE FROM cache_locks WHERE `key` = ? AND expiration <= ?");
        $stmtClean->execute([$lockKey, $now]);

        // Insertar de manera atómica aprovechando la PRIMARY KEY en 'key'
        $stmtInsert = $pdo->prepare("INSERT INTO cache_locks (`key`, `owner`, `expiration`) VALUES (?, ?, ?)");
        $stmtInsert->execute([$lockKey, $owner, $expiration]);
        return true;
    } catch (PDOException $e) {
        // Código 23000 / 1062 indica Duplicate Entry (PRIMARY KEY), o sea, bloqueo tomado por otra petición
        if ($e->getCode() === '23000' || ($e->errorInfo[1] ?? 0) === 1062) {
            return false;
        }
        error_log("Error al insertar en cache_locks: " . $e->getMessage());
        return true; // En caso de fallo imprevisto de BD, no congelar la operación del ERP
    } catch (Throwable $t) {
        error_log("Error inesperado en acquireIdempotencyLock: " . $t->getMessage());
        return true;
    }
}

/**
 * Libera un bloqueo en 'cache_locks' perteneciente al proceso propietario.
 *
 * @param PDO $pdo Conexión PDO a base de datos.
 * @param string $scope Ámbito ('venta', 'compra').
 * @param string $key Clave de idempotencia.
 * @param string $owner Identificador del propietario.
 * @return void
 */
function releaseIdempotencyLock(PDO $pdo, string $scope, string $key, string $owner): void {
    try {
        $lockKey = 'lock:idemp:' . $scope . ':' . $key;
        $stmt = $pdo->prepare("DELETE FROM cache_locks WHERE `key` = ? AND `owner` = ?");
        $stmt->execute([$lockKey, $owner]);
    } catch (Throwable $e) {
        error_log("Error al liberar bloqueo en cache_locks: " . $e->getMessage());
    }
}

/**
 * Almacena la respuesta exitosa en 'cache' y libera inmediatamente el bloqueo en 'cache_locks'.
 *
 * @param PDO $pdo Conexión PDO a base de datos.
 * @param string $scope Ámbito ('venta', 'compra').
 * @param string $key Clave de idempotencia.
 * @param array $response Datos de respuesta a cachear.
 * @param string $owner Identificador del propietario.
 * @param int $ttlSeconds Tiempo de vigencia en caché (por defecto 24 horas).
 * @return void
 */
function storeIdempotencyResponse(PDO $pdo, string $scope, string $key, array $response, string $owner, int $ttlSeconds = 86400): void {
    try {
        $cacheKey = 'idemp:' . $scope . ':' . $key;
        $expiration = time() + $ttlSeconds;
        $value = json_encode($response, JSON_UNESCAPED_UNICODE);

        $stmt = $pdo->prepare("INSERT INTO cache (`key`, `value`, `expiration`)
                               VALUES (?, ?, ?)
                               ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `expiration` = VALUES(`expiration`)");
        $stmt->execute([$cacheKey, $value, $expiration]);
    } catch (Throwable $e) {
        error_log("Error al registrar respuesta en cache de idempotencia: " . $e->getMessage());
    } finally {
        releaseIdempotencyLock($pdo, $scope, $key, $owner);
    }
}

/**
 * Punto de entrada para iniciar la validación de idempotencia en endpoints críticos.
 * - Si la petición ya fue procesada previamente: emite 200 OK con la respuesta previa y finaliza.
 * - Si una petición idéntica está en curso: emite 409 Conflict y finaliza.
 * - Si es nueva: asegura el bloqueo atómico y devuelve el contexto para su posterior almacenamiento.
 *
 * @param PDO $pdo Conexión PDO.
 * @param string $scope Ámbito ('venta', 'compra').
 * @param array $input Datos de la petición.
 * @param int $lockTtl Tiempo límite del bloqueo en segundos (default 30s).
 * @return array Metadatos de la operación: ['key' => ..., 'owner' => ..., 'is_auto' => ..., 'scope' => ...]
 */
function handleIdempotencyStart(PDO $pdo, string $scope, array $input, int $lockTtl = 30): array {
    $key = getIdempotencyKey($input);
    $isAuto = false;

    if (empty($key)) {
        $key = generateRequestFingerprint($scope, $input);
        $isAuto = true;
    }

    $owner = bin2hex(random_bytes(16));

    // 1. Verificar si la clave ya fue procesada exitosamente en el pasado
    $cached = getIdempotencyCache($pdo, $scope, $key);
    if ($cached !== null) {
        http_response_code(200);
        header('X-Idempotency-Cache: HIT');
        echo json_encode($cached);
        exit;
    }

    // 2. Intentar adquirir el bloqueo en vuelo
    $acquired = acquireIdempotencyLock($pdo, $scope, $key, $owner, $lockTtl);
    if (!$acquired) {
        // Verificar por carrera de hilos si concluyó justo en este instante
        $cached = getIdempotencyCache($pdo, $scope, $key);
        if ($cached !== null) {
            http_response_code(200);
            header('X-Idempotency-Cache: HIT');
            echo json_encode($cached);
            exit;
        }

        http_response_code(409);
        echo json_encode([
            "status" => "error",
            "message" => "Una operación idéntica de " . $scope . " ya se encuentra en proceso. Por favor, espere un momento."
        ]);
        exit;
    }

    // 3. Limpieza periódica oportunista (1% de ejecuciones) para purgar registros expirados
    if (mt_rand(1, 100) === 1) {
        try {
            $now = time();
            $pdo->prepare("DELETE FROM cache WHERE expiration <= ?")->execute([$now]);
            $pdo->prepare("DELETE FROM cache_locks WHERE expiration <= ?")->execute([$now]);
        } catch (Throwable $t) {
            // Silencioso para no interferir en el flujo principal
        }
    }

    return [
        'key'     => $key,
        'owner'   => $owner,
        'is_auto' => $isAuto,
        'scope'   => $scope
    ];
}
