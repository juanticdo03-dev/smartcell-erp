<?php
// pages/seguimiento.php?t=TOKEN
// Vista PÚBLICA y de solo lectura del estado de una reparación (se abre al escanear el QR del ticket).
// No exige sesión. Solo muestra datos aptos para el cliente: nunca costos, adelantos, notas
// internas, claves de desbloqueo ni datos personales.

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../api/config/db.php';
require_once __DIR__ . '/../helpers/reparacion_qr.php';

$marca = 'BEATCELL';

// Flujo de seguimiento visible para el cliente (en orden)
$pasos = ['Recibido', 'En reparación', 'En observación', 'Listo para entrega'];

// Estado de la BD -> posición en el flujo (tolera los estados nuevos que se agreguen después)
$posiciones = [
    'recibido'           => 0,
    'en_reparacion'      => 1,
    'en_observacion'     => 2,
    'reparado'           => 3,
    'listo_entrega'      => 3,
    'listo_para_entrega' => 3,
    'entregado'          => 3,
];

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fechaLegible($valor): string
{
    $ts = $valor ? strtotime((string) $valor) : false;
    return $ts ? date('d/m/Y H:i', $ts) : '-';
}

$token = strtolower(trim((string) ($_GET['t'] ?? '')));
$orden = null;
$falloServicio = false;

if (qrTokenValido($token)) {
    try {
        // Solo lee las columnas de QR_CAMPOS_PUBLICOS (ver helpers/reparacion_qr.php)
        $orden = qrBuscarReparacionPublica($pdo, $token);
    } catch (Throwable $e) {
        error_log('seguimiento: ' . $e->getMessage());
        $falloServicio = true;
    }
}

if ($falloServicio) {
    http_response_code(503);
} elseif ($orden === null) {
    http_response_code(404);
}

$estado    = strtolower((string) ($orden['status'] ?? ''));
$posicion  = $posiciones[$estado] ?? -1;
$entregado = ($estado === 'entregado');

if ($entregado) {
    $etiquetaEstado = 'Entregado';
} elseif ($posicion >= 0) {
    $etiquetaEstado = $pasos[$posicion];
} else {
    $etiquetaEstado = ucfirst(str_replace('_', ' ', $estado));
}

$equipo = $orden ? trim(($orden['device_type'] ?? '') . ' ' . ($orden['device_description'] ?? '')) : '';
$evidencias = $orden['public_evidences'] ?? [];

$evidenciasAntes = array_values(array_filter(
    $evidencias,
    static fn($foto) => ($foto['stage'] ?? '') === 'antes'
));

$evidenciasDespues = array_values(array_filter(
    $evidencias,
    static fn($foto) => ($foto['stage'] ?? '') === 'despues'
));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Estado de tu equipo - <?= e($marca) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 min-h-screen text-slate-800 flex flex-col items-center px-4 py-8">

    <main class="w-full max-w-md">
        <header class="text-center mb-5">
            <h1 class="text-xl font-black tracking-wider text-slate-900"><?= e($marca) ?></h1>
            <p class="text-xs font-semibold text-indigo-600">Servicio técnico &amp; repuestos</p>
        </header>

<?php if ($falloServicio): ?>
        <section class="bg-white rounded-2xl border border-slate-200 shadow-lg p-6 text-center">
            <p class="text-4xl mb-2" aria-hidden="true">⚠️</p>
            <h2 class="text-base font-bold text-slate-900">Servicio no disponible</h2>
            <p class="text-sm text-slate-500 mt-1">
                No pudimos consultar el estado de tu equipo en este momento. Intenta de nuevo en unos minutos
                o consulta en tienda.
            </p>
        </section>
<?php elseif ($orden === null): ?>
        <section class="bg-white rounded-2xl border border-slate-200 shadow-lg p-6 text-center">
            <p class="text-4xl mb-2" aria-hidden="true">🔍</p>
            <h2 class="text-base font-bold text-slate-900">Enlace no válido</h2>
            <p class="text-sm text-slate-500 mt-1">
                No encontramos ninguna orden con este código. Verifica que escaneaste el QR de tu comprobante
                o consulta en tienda.
            </p>
        </section>
<?php else: ?>
        <section class="bg-white rounded-2xl border border-slate-200 shadow-lg p-5">
            <p class="text-[11px] uppercase tracking-widest text-slate-400">Orden de servicio</p>
            <p class="text-lg font-black text-indigo-600"><?= e($orden['repair_code']) ?></p>

            <p class="mt-3 text-[11px] uppercase tracking-widest text-slate-400">Equipo</p>
            <p class="text-sm font-semibold text-slate-900"><?= e($equipo !== '' ? $equipo : '-') ?></p>

            <div class="mt-4 rounded-xl px-3 py-2 text-center <?= $entregado ? 'bg-slate-100 text-slate-700' : 'bg-indigo-50 text-indigo-700' ?>">
                <p class="text-[11px] uppercase tracking-widest opacity-70">Estado actual</p>
                <p class="text-base font-black"><?= e($etiquetaEstado) ?></p>
            </div>

<?php if ($posicion >= 0): ?>
            <ol class="mt-5 space-y-0">
<?php foreach ($pasos as $i => $nombre):
        $hecho  = $entregado || $i < $posicion;
        $actual = !$entregado && $i === $posicion;
        $ultimo = ($i === count($pasos) - 1);
?>
                <li class="flex gap-3">
                    <div class="flex flex-col items-center">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold
                            <?= $hecho ? 'bg-emerald-500 text-white' : ($actual ? 'bg-indigo-600 text-white ring-4 ring-indigo-100' : 'bg-slate-200 text-slate-400') ?>">
                            <?= $hecho ? '✓' : ($i + 1) ?>
                        </span>
<?php if (!$ultimo): ?>
                        <span class="w-0.5 flex-1 min-h-[1.5rem] <?= $hecho ? 'bg-emerald-400' : 'bg-slate-200' ?>"></span>
<?php endif; ?>
                    </div>
                    <p class="pb-4 text-sm <?= $actual ? 'font-bold text-slate-900' : ($hecho ? 'text-slate-600' : 'text-slate-400') ?>">
                        <?= e($nombre) ?>
                    </p>
                </li>
<?php endforeach; ?>
            </ol>
<?php endif; ?>
        <?php if (!empty($evidenciasAntes) || !empty($evidenciasDespues)): ?>
            <div class="mt-5 pt-4 border-t border-slate-200">
                <h2 class="text-sm font-bold text-slate-900 mb-3">
                    Evidencias fotográficas
                </h2>

<?php foreach ([
    'antes' => [
        'titulo' => 'Antes - equipo recibido',
        'fotos' => $evidenciasAntes,
    ],
    'despues' => [
        'titulo' => 'Después - equipo reparado',
        'fotos' => $evidenciasDespues,
    ],
] as $grupo): ?>
<?php if (!empty($grupo['fotos'])): ?>
                <div class="mb-4">
                    <h3 class="text-xs font-semibold text-slate-600 mb-2">
                        <?= e($grupo['titulo']) ?>
                    </h3>

                    <div class="grid grid-cols-2 gap-3">
<?php foreach ($grupo['fotos'] as $foto): ?>
                        <a
                            href="<?= e($foto['url']) ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="block overflow-hidden rounded-xl border border-slate-200 bg-slate-50"
                        >
                            <img
                                src="<?= e($foto['url']) ?>"
                                alt="Fotografía de evidencia del equipo"
                                loading="lazy"
                                class="w-full h-36 object-cover"
                            >
                        </a>
<?php endforeach; ?>
                    </div>
                </div>
<?php endif; ?>
<?php endforeach; ?>
            </div>
<?php endif; ?>
            <dl class="mt-2 pt-3 border-t border-dashed border-slate-300 text-xs space-y-1">
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-400">Ingreso</dt>
                    <dd><?= e(fechaLegible($orden['created_at'])) ?></dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-400">Última actualización</dt>
                    <dd><?= e(fechaLegible($orden['updated_at'] ?: $orden['created_at'])) ?></dd>
                </div>
<?php if ($entregado && !empty($orden['delivered_at'])): ?>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-400">Entrega</dt>
                    <dd><?= e(fechaLegible($orden['delivered_at'])) ?></dd>
                </div>
<?php endif; ?>
            </dl>
        </section>
<?php endif; ?>

        <p class="text-center text-[11px] text-slate-400 mt-5">
            Esta página es solo informativa. Para recoger tu equipo presenta tu comprobante.
        </p>
    </main>

</body>
</html>
