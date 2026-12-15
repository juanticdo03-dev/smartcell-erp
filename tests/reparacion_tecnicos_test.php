<?php
/**
 * Pruebas de los técnicos por orden de reparación (asignar, cambiar, quitar, principal, varios técnicos).
 *
 * Requisitos: base de PRUEBAS bd_smartcell_test (nunca la real) con el esquema de database/bd_smartcell.sql
 * más la migración database/migrations/2026_11_19_reparacion_tecnicos.sql.
 *
 * Desde Git Bash, en la raíz del repositorio:
 *     /c/xampp/php/php.exe tests/reparacion_tecnicos_test.php
 *
 * Las filas de prueba usan el prefijo TSTTEC y se borran al empezar y al terminar.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../helpers/reparacion_tecnicos.php';

$pdo = testPdo();

function limpiarTecnicosDePrueba(PDO $pdo): void
{
    $pdo->exec("DELETE FROM repair_technicians WHERE repair_id IN (SELECT id FROM device_repairs WHERE repair_code LIKE 'TSTTEC%')");
    $pdo->exec("DELETE FROM device_repairs WHERE repair_code LIKE 'TSTTEC%'");
    $pdo->exec("DELETE FROM technicians WHERE name LIKE 'TSTTEC%'");
    $pdo->exec("DELETE FROM clients WHERE dni LIKE 'TSTTEC%'");
}

function crearClienteTec(PDO $pdo): int
{
    $pdo->prepare("INSERT INTO clients (dni, first_name, last_name, phone, created_at, updated_at) VALUES (?, 'Cliente', 'Prueba', '999000111', NOW(), NOW())")
        ->execute(['TSTTEC' . bin2hex(random_bytes(4))]);
    return (int) $pdo->lastInsertId();
}

function crearTecnicoPrueba(PDO $pdo, string $nombre, string $estado = 'activo', bool $eliminado = false): int
{
    $pdo->prepare("INSERT INTO technicians (name, specialty, status, created_at, updated_at, deleted_at) VALUES (?, 'Celulares', ?, NOW(), NOW(), ?)")
        ->execute(['TSTTEC ' . $nombre, $estado, $eliminado ? date('Y-m-d H:i:s') : null]);
    return (int) $pdo->lastInsertId();
}

function crearOrdenTec(PDO $pdo, int $clienteId, array $o = []): int
{
    $d = array_merge([
        'repair_code' => 'TSTTEC' . strtoupper(bin2hex(random_bytes(4))),
        'status'      => 'en_reparacion',
        'technician'  => null,
        'deleted_at'  => null,
        'updated_at'  => '2026-01-01 08:00:00',
    ], $o);

    $pdo->prepare(
        "INSERT INTO device_repairs (repair_code, client_id, technician_id, device_type, device_description,
                                     fault_description, status, created_at, updated_at, deleted_at)
         VALUES (?, ?, ?, 'Celular', 'Equipo de prueba', 'Falla de prueba', ?, NOW(), ?, ?)"
    )->execute([$d['repair_code'], $clienteId, $d['technician'], $d['status'], $d['updated_at'], $d['deleted_at']]);
    return (int) $pdo->lastInsertId();
}

function idsDe(array $detalle): array
{
    return array_column($detalle['tecnicos'], 'technician_id');
}

function principalDe(array $detalle): ?int
{
    foreach ($detalle['tecnicos'] as $t) {
        if ($t['is_primary']) {
            return $t['technician_id'];
        }
    }
    return null;
}

function tecnicoDeLaOrden(PDO $pdo, int $repairId): ?int
{
    $s = $pdo->prepare("SELECT technician_id FROM device_repairs WHERE id = ?");
    $s->execute([$repairId]);
    $v = $s->fetchColumn();
    return $v === null || $v === false ? null : (int) $v;
}

function codigoDelError(callable $fn): ?int
{
    try {
        $fn();
        return null;
    } catch (TecnicoRepException $e) {
        return $e->codigoHttp();
    }
}

function contarPrincipales(PDO $pdo, int $repairId): int
{
    $s = $pdo->prepare("SELECT COUNT(*) FROM repair_technicians WHERE repair_id = ? AND is_primary = 1");
    $s->execute([$repairId]);
    return (int) $s->fetchColumn();
}

limpiarTecnicosDePrueba($pdo);

try {
    $cliente = crearClienteTec($pdo);
    $ana     = crearTecnicoPrueba($pdo, 'Ana');
    $beto    = crearTecnicoPrueba($pdo, 'Beto');
    $carla   = crearTecnicoPrueba($pdo, 'Carla');
    $dario   = crearTecnicoPrueba($pdo, 'Dario');

    // ---------------------------------------------------------------- Asignar
    echo "Asignar\n";
    $orden = crearOrdenTec($pdo, $cliente);

    $d = repTecAsignar($pdo, $orden, $ana);
    check('El primer técnico queda como principal', principalDe($d) === $ana && count($d['tecnicos']) === 1);
    check('device_repairs.technician_id refleja al principal', tecnicoDeLaOrden($pdo, $orden) === $ana);

    $d = repTecAsignar($pdo, $orden, $beto);
    check('Se permite un segundo técnico', count($d['tecnicos']) === 2 && idsDe($d) === [$ana, $beto]);
    check('El segundo no es principal', principalDe($d) === $ana);
    check('technician_id sigue siendo el principal', tecnicoDeLaOrden($pdo, $orden) === $ana);
    check('Beto ya no aparece como disponible', !in_array($beto, array_column($d['disponibles'], 'technician_id'), true));
    check('Carla sí aparece como disponible', in_array($carla, array_column($d['disponibles'], 'technician_id'), true));

    $d = repTecAsignar($pdo, $orden, $carla, 1, true);
    check('Asignar como principal desplaza al anterior', principalDe($d) === $carla && contarPrincipales($pdo, $orden) === 1);
    check('technician_id pasa a Carla', tecnicoDeLaOrden($pdo, $orden) === $carla);

    echo "\nValidaciones al asignar\n";
    check('Técnico repetido -> 409', codigoDelError(function () use ($pdo, $orden, $ana) { repTecAsignar($pdo, $orden, $ana); }) === 409);
    check('Técnico inexistente -> 404', codigoDelError(function () use ($pdo, $orden) { repTecAsignar($pdo, $orden, 999999999); }) === 404);

    $eliminado = crearTecnicoPrueba($pdo, 'Eliminado', 'activo', true);
    check('Técnico eliminado -> 404', codigoDelError(function () use ($pdo, $orden, $eliminado) { repTecAsignar($pdo, $orden, $eliminado); }) === 404);

    $inactivo = crearTecnicoPrueba($pdo, 'Inactivo', 'inactivo');
    check('Técnico inactivo -> 422', codigoDelError(function () use ($pdo, $orden, $inactivo) { repTecAsignar($pdo, $orden, $inactivo); }) === 422);
    check('Técnico inactivo no aparece como disponible', !in_array($inactivo, array_column(repTecDetalle($pdo, $orden)['disponibles'], 'technician_id'), true));

    check('Orden inexistente -> 404', codigoDelError(function () use ($pdo, $dario) { repTecAsignar($pdo, 999999999, $dario); }) === 404);
    $eliminada = crearOrdenTec($pdo, $cliente, ['deleted_at' => date('Y-m-d H:i:s')]);
    check('Orden eliminada -> 404', codigoDelError(function () use ($pdo, $eliminada, $dario) { repTecAsignar($pdo, $eliminada, $dario); }) === 404);

    $entregada = crearOrdenTec($pdo, $cliente, ['status' => 'entregado']);
    check('Orden entregada no admite asignar -> 409', codigoDelError(function () use ($pdo, $entregada, $dario) { repTecAsignar($pdo, $entregada, $dario); }) === 409);
    check('Orden entregada se puede consultar', repTecDetalle($pdo, $entregada)['cerrada'] === true);

    $anulada = crearOrdenTec($pdo, $cliente, ['status' => 'anulado']);
    check('Orden anulada no admite asignar -> 409', codigoDelError(function () use ($pdo, $anulada, $dario) { repTecAsignar($pdo, $anulada, $dario); }) === 409);
    check('Orden anulada se puede consultar', repTecDetalle($pdo, $anulada)['cerrada'] === true);

    $llena = crearOrdenTec($pdo, $cliente);
    for ($i = 1; $i <= REP_TEC_MAX; $i++) {
        repTecAsignar($pdo, $llena, crearTecnicoPrueba($pdo, "Masivo $i"));
    }
    check('Se llega al máximo de técnicos por orden', count(repTecDetalle($pdo, $llena)['tecnicos']) === REP_TEC_MAX);
    check('Pasar del máximo -> 422', codigoDelError(function () use ($pdo, $llena, $dario) { repTecAsignar($pdo, $llena, $dario); }) === 422);

    // ---------------------------------------------------------------- Principal
    echo "\nTécnico principal\n";
    $d = repTecMarcarPrincipal($pdo, $orden, $ana);
    check('Marcar principal cambia el principal', principalDe($d) === $ana && contarPrincipales($pdo, $orden) === 1);
    check('technician_id sigue al nuevo principal', tecnicoDeLaOrden($pdo, $orden) === $ana);
    check('Marcar principal a quien no está asignado -> 404', codigoDelError(function () use ($pdo, $orden, $dario) { repTecMarcarPrincipal($pdo, $orden, $dario); }) === 404);

    // ---------------------------------------------------------------- Reemplazar
    echo "\nCambiar un técnico por otro\n";
    $d = repTecReemplazar($pdo, $orden, $ana, $dario, 1);
    check('El nuevo técnico entra y el anterior sale', in_array($dario, idsDe($d), true) && !in_array($ana, idsDe($d), true));
    check('El nuevo conserva el lugar de principal', principalDe($d) === $dario && tecnicoDeLaOrden($pdo, $orden) === $dario);
    check('La cantidad de técnicos no cambia', count($d['tecnicos']) === 3);
    check('Cambiar por el mismo técnico -> 422', codigoDelError(function () use ($pdo, $orden, $dario) { repTecReemplazar($pdo, $orden, $dario, $dario); }) === 422);
    check('Cambiar por uno ya asignado -> 409', codigoDelError(function () use ($pdo, $orden, $dario, $beto) { repTecReemplazar($pdo, $orden, $dario, $beto); }) === 409);
    check('Cambiar a quien no está asignado -> 404', codigoDelError(function () use ($pdo, $orden, $ana, $dario) { repTecReemplazar($pdo, $orden, $ana, $dario); }) === 404);
    check('Cambiar por un técnico inactivo -> 422', codigoDelError(function () use ($pdo, $orden, $dario, $inactivo) { repTecReemplazar($pdo, $orden, $dario, $inactivo); }) === 422);

    // ---------------------------------------------------------------- Quitar
    echo "\nQuitar técnicos\n";
    $d = repTecQuitar($pdo, $orden, $beto);
    check('Quitar un técnico no principal', !in_array($beto, idsDe($d), true) && principalDe($d) === $dario);

    $d = repTecQuitar($pdo, $orden, $dario);
    check('Al quitar al principal, otro pasa a serlo', count($d['tecnicos']) === 1 && principalDe($d) === $carla);
    check('technician_id sigue al nuevo principal', tecnicoDeLaOrden($pdo, $orden) === $carla);
    check('Sigue habiendo un solo principal', contarPrincipales($pdo, $orden) === 1);

    $d = repTecQuitar($pdo, $orden, $carla);
    check('Quitar al último deja la orden sin técnicos', $d['tecnicos'] === [] && tecnicoDeLaOrden($pdo, $orden) === null);
    check('Quitar a quien no está asignado -> 404', codigoDelError(function () use ($pdo, $orden, $carla) { repTecQuitar($pdo, $orden, $carla); }) === 404);
    check('Orden entregada no admite quitar -> 409', codigoDelError(function () use ($pdo, $entregada, $carla) { repTecQuitar($pdo, $entregada, $carla); }) === 409);

    // ---------------------------------------------------------------- Órdenes antiguas
    echo "\nÓrdenes con técnico anterior (solo technician_id)\n";
    $antigua = crearOrdenTec($pdo, $cliente, ['technician' => $ana]);
    $d = repTecDetalle($pdo, $antigua);
    check('Se muestra el técnico anterior como principal', idsDe($d) === [$ana] && principalDe($d) === $ana);
    check('Consultar no escribe en repair_technicians', (int) $pdo->query("SELECT COUNT(*) FROM repair_technicians WHERE repair_id = $antigua")->fetchColumn() === 0);

    $d = repTecAsignar($pdo, $antigua, $beto);
    check('Al asignar otro, el técnico anterior se conserva como principal', idsDe($d) === [$ana, $beto] && principalDe($d) === $ana);

    // ---------------------------------------------------------------- Fecha de actualización
    echo "\nNo altera la fecha de actualización\n";
    $s = $pdo->prepare("SELECT updated_at FROM device_repairs WHERE id = ?");
    $s->execute([$orden]);
    check('updated_at queda igual tras cambiar técnicos', $s->fetchColumn() === '2026-01-01 08:00:00');

    // ---------------------------------------------------------------- Resumen para la lista
    echo "\nResumen para la lista de reparaciones\n";
    repTecAsignar($pdo, $orden, $ana);
    repTecAsignar($pdo, $orden, $beto);
    $resumen = repTecResumen($pdo);
    check('Incluye a todos los técnicos de una orden', isset($resumen[$orden]) && count($resumen[$orden]) === 2);
    check('El principal va primero', $resumen[$orden][0]['principal'] === true && $resumen[$orden][0]['id'] === $ana);
    check('Incluye órdenes antiguas con solo technician_id', isset($resumen[$antigua]));
    check('No incluye órdenes eliminadas', !isset($resumen[$eliminada]));

    // ---------------------------------------------------------------- Código fuente
    echo "\nCódigo fuente\n";
    foreach (['helpers/reparacion_tecnicos.php', 'api/reparacion_tecnicos.php'] as $archivo) {
        $texto = (string) file_get_contents(__DIR__ . '/../' . $archivo);
        check("$archivo no usa INSERT IGNORE", stripos($texto, 'INSERT IGNORE') === false);
    }
} finally {
    limpiarTecnicosDePrueba($pdo);
}

terminar();
