<?php
/**
 * Pruebas del QR de seguimiento (token público, URL pública, reparaciones eliminadas, datos sensibles).
 *
 * Requisitos: base de PRUEBAS bd_smartcell_test (nunca la real) con el esquema de database/bd_smartcell.sql
 * más la migración database/migrations/2026_11_17_reparacion_qr_token.sql.
 *
 * Desde Git Bash, en la raíz del repositorio:
 *     /c/xampp/php/php.exe tests/reparacion_qr_test.php
 *
 * Las filas de prueba usan el prefijo TSTQR y se borran al empezar y al terminar.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../helpers/reparacion_qr.php';

$pdo = testPdo();

function limpiarQrDePrueba(PDO $pdo): void
{
    $pdo->exec("DELETE FROM repair_public_tokens WHERE repair_id IN (SELECT id FROM device_repairs WHERE repair_code LIKE 'TSTQR%')");
    $pdo->exec("DELETE FROM device_repairs WHERE repair_code LIKE 'TSTQR%'");
    $pdo->exec("DELETE FROM clients WHERE dni LIKE 'TSTQR%'");
}

function crearClienteQr(PDO $pdo): int
{
    $pdo->prepare("INSERT INTO clients (dni, first_name, last_name, phone, created_at, updated_at) VALUES (?, 'Cliente', 'Prueba', '999000111', NOW(), NOW())")
        ->execute(['TSTQR' . bin2hex(random_bytes(4))]);
    return (int) $pdo->lastInsertId();
}

function crearReparacionQr(PDO $pdo, int $clienteId, array $o = []): int
{
    $d = array_merge([
        'repair_code'        => 'TSTQR' . strtoupper(bin2hex(random_bytes(4))),
        'device_type'        => 'Celular',
        'device_description' => 'Equipo de prueba',
        'fault_description'  => 'FALLA-PRIVADA-ABC',
        'status'             => 'en_reparacion',
        'total_amount'       => 987.65,
        'advance_amount'     => 123.45,
        'receipt_number'     => 'REC-SECRETO-77',
        'repair_notes'       => 'NOTA-INTERNA-XYZ',
        'device_lock'        => 'PATRON-1234-SECRETO',
        'tools_used'         => '["HERRAMIENTA-SECRETA"]',
    ], $o);

    $pdo->prepare(
        "INSERT INTO device_repairs
            (repair_code, client_id, device_type, device_lock, tools_used, device_description, fault_description,
             status, total_amount, advance_amount, receipt_number, repair_notes, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
    )->execute([
        $d['repair_code'], $clienteId, $d['device_type'], $d['device_lock'], $d['tools_used'],
        $d['device_description'], $d['fault_description'], $d['status'], $d['total_amount'],
        $d['advance_amount'], $d['receipt_number'], $d['repair_notes'],
    ]);
    return (int) $pdo->lastInsertId();
}

function contarTokens(PDO $pdo, int $repairId): int
{
    $s = $pdo->prepare("SELECT COUNT(*) FROM repair_public_tokens WHERE repair_id = ?");
    $s->execute([$repairId]);
    return (int) $s->fetchColumn();
}

limpiarQrDePrueba($pdo);

try {
    // ---------------------------------------------------------------- Formato de token
    echo "Formato del token\n";
    check('Acepta 48 hex en minúscula', qrTokenValido(str_repeat('a1', 24)));
    check('Rechaza vacío', !qrTokenValido(''));
    check('Rechaza token corto', !qrTokenValido(str_repeat('a', 47)));
    check('Rechaza token largo', !qrTokenValido(str_repeat('a', 49)));
    check('Rechaza caracteres no hex', !qrTokenValido(str_repeat('g', 48)));
    check('Rechaza mayúsculas', !qrTokenValido(str_repeat('A', 48)));
    check('Rechaza salto de línea final', !qrTokenValido(str_repeat('a', 48) . "\n"));
    check('Rechaza intento de inyección SQL', !qrTokenValido("' OR '1'='1"));
    check('Rechaza null', !qrTokenValido(null));
    $tokens = [];
    for ($i = 0; $i < 50; $i++) {
        $tokens[qrNuevoToken()] = true;
    }
    check('qrNuevoToken genera 50 tokens distintos y válidos', count($tokens) === 50 && qrTokenValido(array_key_first($tokens)));

    // ---------------------------------------------------------------- Tokens inválidos / inexistentes
    echo "\nTokens inválidos\n";
    check('Token con formato inválido -> null', qrBuscarReparacionPublica($pdo, 'abc') === null);
    check('Token válido pero inexistente -> null', qrBuscarReparacionPublica($pdo, str_repeat('0', 48)) === null);
    check('Reparación inexistente -> null (crear token)', qrObtenerOCrearToken($pdo, 999999999) === null);

    // ---------------------------------------------------------------- Creación y datos públicos
    echo "\nCreación del token y datos públicos\n";
    $cliente = crearClienteQr($pdo);
    $repId   = crearReparacionQr($pdo, $cliente);

    $a = qrObtenerOCrearToken($pdo, $repId);
    check('Crea token válido', $a !== null && qrTokenValido($a['token']));
    $b = qrObtenerOCrearToken($pdo, $repId);
    check('Segunda llamada devuelve el mismo token', $b !== null && $b['token'] === $a['token']);
    check('Queda una sola fila de token por orden', contarTokens($pdo, $repId) === 1);

    $pub = qrBuscarReparacionPublica($pdo, $a['token']);
    check('El token abre la reparación', $pub !== null && $pub['repair_code'] === $a['repair_code']);

    $claves = array_keys($pub ?? []);
    $esperadas = array_merge(QR_CAMPOS_PUBLICOS, ['public_evidences']);
    sort($claves);
    sort($esperadas);
    check('Solo expone los campos públicos permitidos', $claves === $esperadas, implode(',', $claves));

    $json = json_encode($pub);
    foreach (['FALLA-PRIVADA-ABC', 'NOTA-INTERNA-XYZ', 'PATRON-1234-SECRETO', 'REC-SECRETO-77',
              'HERRAMIENTA-SECRETA', '987.65', '123.45', '999000111'] as $secreto) {
        check("No expone el dato interno $secreto", strpos((string) $json, $secreto) === false);
    }

    $fuente = (string) file_get_contents(__DIR__ . '/../pages/seguimiento.php');
    foreach (['total_amount', 'advance_amount', 'repair_notes', 'device_lock', 'tools_used',
              'fault_description', 'receipt_number', 'phone', 'dni'] as $columna) {
        check("seguimiento.php no referencia la columna $columna", strpos($fuente, $columna) === false);
    }

    // ---------------------------------------------------------------- Regeneración
    echo "\nRegeneración\n";
    $nuevo = qrRegenerarToken($pdo, $repId);
    check('Regenerar devuelve un token válido y distinto', $nuevo !== null && qrTokenValido($nuevo['token']) && $nuevo['token'] !== $a['token']);
    check('El token anterior deja de funcionar', qrBuscarReparacionPublica($pdo, $a['token']) === null);
    check('El token nuevo funciona', qrBuscarReparacionPublica($pdo, $nuevo['token']) !== null);
    check('Sigue habiendo una sola fila por orden', contarTokens($pdo, $repId) === 1);
    $s = $pdo->prepare("SELECT regenerated_at FROM repair_public_tokens WHERE repair_id = ?");
    $s->execute([$repId]);
    check('Registra la fecha de regeneración', $s->fetchColumn() !== null);
    check('Regenerar una reparación inexistente -> null', qrRegenerarToken($pdo, 999999999) === null);

    // ---------------------------------------------------------------- Reparaciones eliminadas
    echo "\nReparaciones eliminadas\n";
    $pdo->prepare("UPDATE device_repairs SET deleted_at = NOW() WHERE id = ?")->execute([$repId]);
    check('Token de una reparación eliminada -> null (vista pública)', qrBuscarReparacionPublica($pdo, $nuevo['token']) === null);
    check('No crea token para una reparación eliminada', qrObtenerOCrearToken($pdo, $repId) === null);
    check('No regenera token de una reparación eliminada', qrRegenerarToken($pdo, $repId) === null);

    $repSinToken = crearReparacionQr($pdo, $cliente, ['status' => 'recibido']);
    check('Reparación activa sin token previo obtiene uno', qrObtenerOCrearToken($pdo, $repSinToken) !== null);

    // ---------------------------------------------------------------- URL pública
    echo "\nURL pública\n";
    $servidor = [
        'HTTP_HOST'   => 'sitio-falso.example',
        'SERVER_ADDR' => '192.168.1.50',
        'SERVER_PORT' => '80',
        'SCRIPT_NAME' => '/smartcell-almacen/api/reparacion_qr.php',
    ];

    check('Con URL configurada usa esa URL',
        qrUrlBasePublica(['public_base_url' => 'https://taller.example.com/erp'], $servidor, false, '') === 'https://taller.example.com/erp');
    check('Quita la barra final',
        qrUrlBasePublica([], $servidor, false, 'https://taller.example.com/erp/') === 'https://taller.example.com/erp');
    check('La variable de entorno tiene prioridad sobre secrets.php',
        qrUrlBasePublica(['public_base_url' => 'https://a.example.com'], $servidor, false, 'https://b.example.com') === 'https://b.example.com');
    check('Ignora HTTP_HOST aunque venga falsificado',
        strpos(qrUrlBasePublica(['public_base_url' => 'https://taller.example.com'], $servidor, false, ''), 'sitio-falso') === false);

    checkLanza('Producción sin URL configurada -> error claro',
        function () use ($servidor) { qrUrlBasePublica([], $servidor, false, ''); }, 'URL pública');
    checkLanza('Producción rechaza HTTP',
        function () use ($servidor) { qrUrlBasePublica([], $servidor, false, 'http://taller.example.com'); }, 'HTTPS');
    checkLanza('Rechaza esquemas peligrosos',
        function () use ($servidor) { qrUrlBasePublica([], $servidor, true, 'javascript:alert(1)'); }, 'URL pública');
    checkLanza('Rechaza usuario y contraseña en la URL',
        function () use ($servidor) { qrUrlBasePublica([], $servidor, false, 'https://usuario:clave@taller.example.com'); }, 'usuario');
    checkLanza('Rechaza parámetros en la URL',
        function () use ($servidor) { qrUrlBasePublica([], $servidor, false, 'https://taller.example.com/erp?x=1'); }, 'parámetros');
    checkLanza('Rechaza caracteres raros en la ruta',
        function () use ($servidor) { qrUrlBasePublica([], $servidor, false, 'https://taller.example.com/a b'); }, 'ruta');

    check('Local permite HTTP configurado',
        qrUrlBasePublica([], $servidor, true, 'http://192.168.1.50/smartcell-almacen') === 'http://192.168.1.50/smartcell-almacen');
    check('Local sin configurar usa SERVER_ADDR y no HTTP_HOST',
        qrUrlBasePublica([], $servidor, true, '') === 'http://192.168.1.50/smartcell-almacen');
    check('Local respeta puertos distintos de 80',
        qrUrlBasePublica([], array_merge($servidor, ['SERVER_PORT' => '8080']), true, '') === 'http://192.168.1.50:8080/smartcell-almacen');
    checkLanza('Local sin SERVER_ADDR válido -> error claro',
        function () use ($servidor) { qrUrlBasePublica([], array_merge($servidor, ['SERVER_ADDR' => '']), true, ''); }, 'servidor local');

    // ---------------------------------------------------------------- Código fuente
    echo "\nCódigo fuente\n";
    foreach (['helpers/reparacion_qr.php', 'api/reparacion_qr.php'] as $archivo) {
        $texto = (string) file_get_contents(__DIR__ . '/../' . $archivo);
        check("$archivo no usa INSERT IGNORE", stripos($texto, 'INSERT IGNORE') === false);
        check("$archivo no usa HTTP_HOST", strpos($texto, "['HTTP_HOST']") === false);
    }
} finally {
    limpiarQrDePrueba($pdo);
}

terminar();
