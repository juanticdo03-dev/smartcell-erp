<?php
/** Rango civil del reporte en Lima; el límite exclusivo sirve para columnas timestamp. */
function fechasReportes(array $parametros): array
{
    $zona = new DateTimeZone('America/Lima');
    $periodo = $parametros['periodo'] ?? 'dia';
    $fecha = $parametros['fecha'] ?? (new DateTimeImmutable('today', $zona))->format('Y-m-d');
    if (!in_array($periodo, ['dia', 'semana'], true) || !is_string($fecha)
        || !preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $fecha)) {
        throw new InvalidArgumentException('Selecciona un período y una fecha válidos.');
    }
    $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, $zona);
    if (!$inicio || $inicio->format('Y-m-d') !== $fecha) {
        throw new InvalidArgumentException('Selecciona un período y una fecha válidos.');
    }
    if ($periodo === 'semana') {
        $inicio = $inicio->modify('monday this week');
    }
    $fin = $inicio->modify($periodo === 'semana' ? '+6 days' : '+0 days');
    return [
        'desde' => $inicio->format('Y-m-d'),
        'hasta' => $fin->format('Y-m-d'),
        'hasta_exclusiva' => $fin->modify('+1 day')->format('Y-m-d'),
    ];
}
