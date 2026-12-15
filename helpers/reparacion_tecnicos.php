<?php
// helpers/reparacion_tecnicos.php
// Lógica de los técnicos asignados a una orden de reparación (feature/matias-tecnicosrep).
// Una orden puede tener varios técnicos; uno es el principal y device_repairs.technician_id
// siempre refleja a ese principal. Incluirlo no inicia sesión ni envía cabeceras:
// lo usan api/reparacion_tecnicos.php y tests/reparacion_tecnicos_test.php.

/** Error de negocio con el código HTTP que debe devolver el endpoint (mensaje seguro para el usuario). */
class TecnicoRepException extends RuntimeException
{
    private $codigoHttp;

    public function __construct(string $mensaje, int $codigoHttp = 422)
    {
        parent::__construct($mensaje);
        $this->codigoHttp = $codigoHttp;
    }

    public function codigoHttp(): int
    {
        return $this->codigoHttp;
    }
}

/** Máximo de técnicos por orden. */
const REP_TEC_MAX = 10;

/** En estos estados la orden está cerrada y no se le cambian los técnicos. */
const REP_TEC_ESTADOS_CERRADOS = ['entregado', 'anulado'];

function repTecTransaccion(PDO $pdo, callable $accion)
{
    $propia = !$pdo->inTransaction();
    if ($propia) {
        $pdo->beginTransaction();
    }
    try {
        $resultado = $accion();
        if ($propia) {
            $pdo->commit();
        }
        return $resultado;
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Orden existente y no eliminada, sin bloqueo (para consultar). */
function repTecBuscarReparacion(PDO $pdo, int $repairId): array
{
    $stmt = $pdo->prepare("SELECT id, repair_code, status, technician_id FROM device_repairs WHERE id = ? AND deleted_at IS NULL LIMIT 1");
    $stmt->execute([$repairId]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) {
        throw new TecnicoRepException('Reparación no encontrada.', 404);
    }
    return $fila;
}

/** Bloquea la orden mientras se cambian sus técnicos y rechaza las órdenes cerradas. */
function repTecBloquearReparacion(PDO $pdo, int $repairId): array
{
    $stmt = $pdo->prepare("SELECT id, repair_code, status, technician_id FROM device_repairs WHERE id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE");
    $stmt->execute([$repairId]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) {
        throw new TecnicoRepException('Reparación no encontrada.', 404);
    }
    if (in_array(strtolower((string) $fila['status']), REP_TEC_ESTADOS_CERRADOS, true)) {
        throw new TecnicoRepException('No se pueden cambiar los técnicos de una orden ya entregada o anulada.', 409);
    }
    return $fila;
}

/**
 * Órdenes creadas antes de esta función solo tienen device_repairs.technician_id. Si la orden no tiene
 * filas en repair_technicians, ese técnico se registra como principal antes de cambiar nada.
 */
function repTecRegularizarLegado(PDO $pdo, array $reparacion): void
{
    if (empty($reparacion['technician_id'])) {
        return;
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM repair_technicians WHERE repair_id = ?");
    $stmt->execute([(int) $reparacion['id']]);
    if ((int) $stmt->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO repair_technicians (repair_id, technician_id, is_primary) VALUES (?, ?, 1)")
            ->execute([(int) $reparacion['id'], (int) $reparacion['technician_id']]);
    }
}

/** Técnico existente, no eliminado y activo. */
function repTecValidarTecnico(PDO $pdo, int $technicianId): array
{
    $stmt = $pdo->prepare("SELECT id, name, status FROM technicians WHERE id = ? AND deleted_at IS NULL LIMIT 1");
    $stmt->execute([$technicianId]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) {
        throw new TecnicoRepException('Técnico no encontrado.', 404);
    }
    if ($fila['status'] !== 'activo') {
        throw new TecnicoRepException('El técnico está inactivo y no se puede asignar.', 422);
    }
    return $fila;
}

/**
 * Técnicos de la orden, el principal primero. Si la orden aún no tiene filas pero sí un
 * technician_id anterior, lo devuelve como principal (sin escribir nada).
 */
function repTecListar(PDO $pdo, int $repairId): array
{
    $stmt = $pdo->prepare(
        "SELECT t.id AS technician_id, t.name, t.specialty, rt.is_primary, rt.assigned_at
           FROM repair_technicians rt
           INNER JOIN technicians t ON t.id = rt.technician_id
          WHERE rt.repair_id = ?
          ORDER BY rt.is_primary DESC, rt.id ASC"
    );
    $stmt->execute([$repairId]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$filas) {
        $stmt = $pdo->prepare(
            "SELECT t.id AS technician_id, t.name, t.specialty, 1 AS is_primary, NULL AS assigned_at
               FROM device_repairs r
               INNER JOIN technicians t ON t.id = r.technician_id
              WHERE r.id = ? AND r.technician_id IS NOT NULL AND r.deleted_at IS NULL"
        );
        $stmt->execute([$repairId]);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    return array_map(static function ($f) {
        return [
            'technician_id' => (int) $f['technician_id'],
            'name'          => (string) $f['name'],
            'specialty'     => (string) $f['specialty'],
            'is_primary'    => (int) $f['is_primary'] === 1,
            'assigned_at'   => $f['assigned_at'],
        ];
    }, $filas);
}

/** Técnicos activos que todavía no están asignados a la orden. */
function repTecDisponibles(PDO $pdo, int $repairId): array
{
    $asignados = array_column(repTecListar($pdo, $repairId), 'technician_id');
    $stmt = $pdo->query("SELECT id, name, specialty FROM technicians WHERE deleted_at IS NULL AND status = 'activo' ORDER BY name ASC");

    $disponibles = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
        if (!in_array((int) $t['id'], $asignados, true)) {
            $disponibles[] = [
                'technician_id' => (int) $t['id'],
                'name'          => (string) $t['name'],
                'specialty'     => (string) $t['specialty'],
            ];
        }
    }
    return $disponibles;
}

/** Ficha completa para la pantalla: orden, técnicos asignados y técnicos disponibles. */
function repTecDetalle(PDO $pdo, int $repairId): array
{
    $reparacion = repTecBuscarReparacion($pdo, $repairId);
    return [
        'repair_id'   => (int) $reparacion['id'],
        'repair_code' => (string) $reparacion['repair_code'],
        'status'      => (string) $reparacion['status'],
        'cerrada'     => in_array(strtolower((string) $reparacion['status']), REP_TEC_ESTADOS_CERRADOS, true),
        'maximo'      => REP_TEC_MAX,
        'tecnicos'    => repTecListar($pdo, $repairId),
        'disponibles' => repTecDisponibles($pdo, $repairId),
    ];
}

/**
 * Deja un solo principal (si no hay ninguno, promueve al que se asignó primero) y copia ese
 * técnico a device_repairs.technician_id. No toca updated_at: esa fecha la ve el cliente como
 * "última actualización" y cambiar de técnico no es un avance de la reparación.
 */
function repTecSincronizar(PDO $pdo, int $repairId): void
{
    $stmt = $pdo->prepare("SELECT id, technician_id, is_primary FROM repair_technicians WHERE repair_id = ? ORDER BY is_primary DESC, id ASC");
    $stmt->execute([$repairId]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $principalId = null;
    if ($filas) {
        $principal = $filas[0];
        if ((int) $principal['is_primary'] !== 1) {
            $pdo->prepare("UPDATE repair_technicians SET is_primary = 1 WHERE id = ?")->execute([(int) $principal['id']]);
        }
        $principalId = (int) $principal['technician_id'];
    }

    $pdo->prepare("UPDATE device_repairs SET technician_id = ?, updated_at = updated_at WHERE id = ?")
        ->execute([$principalId, $repairId]);
}

/** Asigna un técnico a la orden. El primero es principal; también lo es el que se pida como principal. */
function repTecAsignar(PDO $pdo, int $repairId, int $technicianId, ?int $usuarioId = null, bool $comoPrincipal = false): array
{
    return repTecTransaccion($pdo, function () use ($pdo, $repairId, $technicianId, $usuarioId, $comoPrincipal) {
        $reparacion = repTecBloquearReparacion($pdo, $repairId);
        repTecRegularizarLegado($pdo, $reparacion);
        repTecValidarTecnico($pdo, $technicianId);

        $stmt = $pdo->prepare("SELECT technician_id FROM repair_technicians WHERE repair_id = ?");
        $stmt->execute([$repairId]);
        $actuales = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        if (in_array($technicianId, $actuales, true)) {
            throw new TecnicoRepException('El técnico ya está asignado a esta orden.', 409);
        }
        if (count($actuales) >= REP_TEC_MAX) {
            throw new TecnicoRepException('Una orden admite como máximo ' . REP_TEC_MAX . ' técnicos.', 422);
        }

        $esPrincipal = (count($actuales) === 0 || $comoPrincipal);
        if ($esPrincipal) {
            $pdo->prepare("UPDATE repair_technicians SET is_primary = 0 WHERE repair_id = ?")->execute([$repairId]);
        }
        $pdo->prepare("INSERT INTO repair_technicians (repair_id, technician_id, is_primary, assigned_by) VALUES (?, ?, ?, ?)")
            ->execute([$repairId, $technicianId, $esPrincipal ? 1 : 0, $usuarioId]);

        repTecSincronizar($pdo, $repairId);
        return repTecDetalle($pdo, $repairId);
    });
}

/** Quita un técnico de la orden. Si era el principal, pasa a serlo el que se asignó primero entre los demás. */
function repTecQuitar(PDO $pdo, int $repairId, int $technicianId): array
{
    return repTecTransaccion($pdo, function () use ($pdo, $repairId, $technicianId) {
        $reparacion = repTecBloquearReparacion($pdo, $repairId);
        repTecRegularizarLegado($pdo, $reparacion);

        $stmt = $pdo->prepare("DELETE FROM repair_technicians WHERE repair_id = ? AND technician_id = ?");
        $stmt->execute([$repairId, $technicianId]);
        if ($stmt->rowCount() === 0) {
            throw new TecnicoRepException('El técnico no está asignado a esta orden.', 404);
        }

        repTecSincronizar($pdo, $repairId);
        return repTecDetalle($pdo, $repairId);
    });
}

/** Cambia un técnico por otro en la misma orden; el nuevo conserva el lugar (principal o no) del anterior. */
function repTecReemplazar(PDO $pdo, int $repairId, int $tecnicoActualId, int $tecnicoNuevoId, ?int $usuarioId = null): array
{
    return repTecTransaccion($pdo, function () use ($pdo, $repairId, $tecnicoActualId, $tecnicoNuevoId, $usuarioId) {
        $reparacion = repTecBloquearReparacion($pdo, $repairId);
        repTecRegularizarLegado($pdo, $reparacion);

        if ($tecnicoActualId === $tecnicoNuevoId) {
            throw new TecnicoRepException('Elige un técnico distinto del actual.', 422);
        }

        $stmt = $pdo->prepare("SELECT technician_id FROM repair_technicians WHERE repair_id = ?");
        $stmt->execute([$repairId]);
        $actuales = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        if (!in_array($tecnicoActualId, $actuales, true)) {
            throw new TecnicoRepException('El técnico a cambiar no está asignado a esta orden.', 404);
        }
        repTecValidarTecnico($pdo, $tecnicoNuevoId);
        if (in_array($tecnicoNuevoId, $actuales, true)) {
            throw new TecnicoRepException('El técnico elegido ya está asignado a esta orden.', 409);
        }

        $pdo->prepare("UPDATE repair_technicians SET technician_id = ?, assigned_by = ?, assigned_at = NOW() WHERE repair_id = ? AND technician_id = ?")
            ->execute([$tecnicoNuevoId, $usuarioId, $repairId, $tecnicoActualId]);

        repTecSincronizar($pdo, $repairId);
        return repTecDetalle($pdo, $repairId);
    });
}

/** Marca a un técnico ya asignado como el principal de la orden. */
function repTecMarcarPrincipal(PDO $pdo, int $repairId, int $technicianId): array
{
    return repTecTransaccion($pdo, function () use ($pdo, $repairId, $technicianId) {
        $reparacion = repTecBloquearReparacion($pdo, $repairId);
        repTecRegularizarLegado($pdo, $reparacion);

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM repair_technicians WHERE repair_id = ? AND technician_id = ?");
        $stmt->execute([$repairId, $technicianId]);
        if ((int) $stmt->fetchColumn() === 0) {
            throw new TecnicoRepException('El técnico no está asignado a esta orden.', 404);
        }

        $pdo->prepare("UPDATE repair_technicians SET is_primary = 0 WHERE repair_id = ?")->execute([$repairId]);
        $pdo->prepare("UPDATE repair_technicians SET is_primary = 1 WHERE repair_id = ? AND technician_id = ?")
            ->execute([$repairId, $technicianId]);

        repTecSincronizar($pdo, $repairId);
        return repTecDetalle($pdo, $repairId);
    });
}

/**
 * Técnicos de todas las órdenes activas, para la columna "Técnico" de la lista.
 * Incluye las órdenes antiguas que solo tienen technician_id. Formato: [repair_id => [[id, name, principal], ...]].
 */
function repTecResumen(PDO $pdo): array
{
    $filas = $pdo->query(
        "SELECT rt.repair_id, rt.technician_id, rt.is_primary, t.name
           FROM repair_technicians rt
           INNER JOIN device_repairs r ON r.id = rt.repair_id AND r.deleted_at IS NULL
           INNER JOIN technicians t ON t.id = rt.technician_id
          ORDER BY rt.repair_id ASC, rt.is_primary DESC, rt.id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $legado = $pdo->query(
        "SELECT r.id AS repair_id, t.id AS technician_id, 1 AS is_primary, t.name
           FROM device_repairs r
           INNER JOIN technicians t ON t.id = r.technician_id
          WHERE r.deleted_at IS NULL AND r.technician_id IS NOT NULL
            AND NOT EXISTS (SELECT 1 FROM repair_technicians x WHERE x.repair_id = r.id)"
    )->fetchAll(PDO::FETCH_ASSOC);

    $mapa = [];
    foreach (array_merge($filas, $legado) as $f) {
        $mapa[(int) $f['repair_id']][] = [
            'id'        => (int) $f['technician_id'],
            'name'      => (string) $f['name'],
            'principal' => (int) $f['is_primary'] === 1,
        ];
    }
    return $mapa;
}
