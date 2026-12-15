<?php
function reporteOperativo(PDO $pdo, array $rango): array
{
    // Cohorte ingresada en el período; estado y técnico corresponden a la consulta.
    $sql = <<<'SQL'
        SELECT r.repair_code AS codigo, r.device_type AS tipo_equipo,
               r.device_description AS equipo, r.status AS estado,
               r.technician_id,
               COALESCE(t.name, 'Sin técnico asignado') AS tecnico,
               DATE_FORMAT(r.created_at, '%Y-%m-%dT%H:%i:%s-05:00') AS ingreso
        FROM device_repairs r
        LEFT JOIN technicians t ON t.id = r.technician_id
        WHERE r.deleted_at IS NULL AND r.created_at >= ? AND r.created_at < ?
        ORDER BY r.created_at DESC, r.id DESC
        SQL;
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$rango['desde'], $rango['hasta_exclusiva']]);
    $ordenes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $estados = [];
    foreach ($ordenes as $orden) {
        $estados[$orden['estado']] = ($estados[$orden['estado']] ?? 0) + 1;
    }
    return [
        'desde' => $rango['desde'],
        'hasta' => $rango['hasta'],
        'total_ordenes' => count($ordenes),
        'estados' => (object) $estados,
        'ordenes' => $ordenes,
    ];
}
