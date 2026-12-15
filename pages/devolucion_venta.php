<?php
require_once __DIR__ . '/../api/config/auth_guard.php';
if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
requireAdmin();
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../api/config/db.php';
require_once __DIR__ . '/../api/config/devoluciones.php';

$ventaId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$ventaId) {
    header('Location: ventas.php');
    exit;
}

$error = '';
$venta = null;
$lineas = [];
$csrf = generateCSRFToken();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($csrf, $token)) {
        http_response_code(403);
        exit('Token de seguridad inválido. Vuelve a abrir la página de devolución.');
    }
    $detalleId = filter_input(INPUT_POST, 'detalle_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $cantidad = filter_input(INPUT_POST, 'cantidad', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $clave = $_POST['request_key'] ?? '';

    try {
        if (!$detalleId || !$cantidad || !is_string($clave)) {
            throw new DomainException('Selecciona un producto y una cantidad válida.');
        }
        registrarDevolucion($pdo, $ventaId, $detalleId, $cantidad, $clave);
        $_SESSION['devolucion_registrada'] = $ventaId;
        header('Location: devolucion_venta.php?id=' . $ventaId, true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof DomainException) {
            $error = $e->getMessage();
        } else {
            error_log('Error en devolución de venta: ' . $e->getMessage());
            $error = 'No se pudo registrar la devolución. Intenta nuevamente.';
        }
    }
}

try {
    $stmt = $pdo->prepare('SELECT sale_code, sale_date FROM sales WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$ventaId]);
    $venta = $stmt->fetch();
    if ($venta) {
        $stmt = $pdo->prepare('
            SELECT d.id, p.name, d.quantity, d.quantity - COALESCE(SUM(r.quantity), 0) AS disponibles
            FROM sale_details d
            JOIN products p ON p.id = d.product_id
            LEFT JOIN sale_returns r ON r.sale_detail_id = d.id
            WHERE d.sale_id = ? AND d.deleted_at IS NULL
            GROUP BY d.id, p.name, d.quantity
            ORDER BY d.id');
        $stmt->execute([$ventaId]);
        $lineas = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Error al consultar devoluciones: ' . $e->getMessage());
    $error = $e->getCode() === '42S02'
        ? 'Importa la migración de devoluciones antes de usar esta pantalla.'
        : 'No se pudo cargar el detalle de la venta.';
}

$confirmada = ($_SESSION['devolucion_registrada'] ?? null) === $ventaId;
if ($confirmada) {
    unset($_SESSION['devolucion_registrada']);
}
$disponibles = array_filter($lineas, static fn($linea) => $linea['disponibles'] > 0);
require_once __DIR__ . '/../includes/header.php';
?>
<section class="max-w-2xl mx-auto space-y-4">
    <a href="ventas.php" class="text-indigo-700">← Volver a ventas</a>
    <h1 class="text-2xl font-bold">Registrar devolución</h1>
    <?php if ($error): ?>
        <p role="alert" class="text-rose-700"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>
    <?php if ($confirmada): ?>
        <p role="status" class="text-emerald-700">Devolución registrada. Se actualizó el stock y el reporte comercial.</p>
    <?php endif; ?>
    <?php if (!$venta && !$error): ?>
        <p>La venta no existe o fue anulada.</p>
    <?php endif; ?>
    <?php if ($venta): ?>
        <p>Comprobante <?= htmlspecialchars($venta['sale_code']) ?> · <?= htmlspecialchars($venta['sale_date']) ?></p>
    <?php endif; ?>
    <?php if ($disponibles): ?>
        <form method="post" class="grid gap-4 rounded-xl border bg-white p-5">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="request_key" value="<?= bin2hex(random_bytes(16)) ?>">
            <label class="grid gap-1">Producto
                <select class="rounded border p-2" name="detalle_id" required>
                    <option value="">Selecciona un producto</option>
                    <?php foreach ($disponibles as $linea): ?>
                        <option value="<?= (int) $linea['id'] ?>"><?= htmlspecialchars($linea['name']) ?> · <?= (int) $linea['disponibles'] ?> por devolver</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="grid gap-1">Unidades a devolver
                <input class="rounded border p-2" type="number" name="cantidad" min="1" step="1" required>
            </label>
            <button type="submit" class="justify-self-start rounded bg-indigo-700 px-4 py-2 text-white">Registrar devolución</button>
        </form>
    <?php elseif ($venta && !$error): ?>
        <p>El comprobante no tiene unidades pendientes de devolución.</p>
    <?php endif; ?>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
