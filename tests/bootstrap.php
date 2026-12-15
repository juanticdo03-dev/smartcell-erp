<?php
/**
 * Mini arnés de pruebas SIN dependencias (no necesita Composer ni PHPUnit).
 * Guardar en: tests/bootstrap.php
 *
 * Usa una base de datos de PRUEBAS (por defecto: bd_smartcell_test), nunca la real.
 * Variables de entorno opcionales: SMARTCELL_TEST_DB, SMARTCELL_DB_HOST,
 * SMARTCELL_DB_USER, SMARTCELL_DB_PASS.
 */
error_reporting(E_ALL);

function testPdo(): PDO
{
    $name = getenv('SMARTCELL_TEST_DB') ?: 'bd_smartcell_test';

    // Seguro anti-desastres: las pruebas insertan y borran filas.
    if ($name === 'bd_smartcell') {
        fwrite(STDERR, "Las pruebas no pueden usar la base real 'bd_smartcell'. Usa bd_smartcell_test.\n");
        exit(2);
    }

    $host = getenv('SMARTCELL_DB_HOST') ?: '127.0.0.1';
    $user = getenv('SMARTCELL_DB_USER') ?: 'root';
    $pass = getenv('SMARTCELL_DB_PASS') ?: '';

    return new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

$GLOBALS['__pruebas'] = ['ok' => 0, 'fail' => 0];

function check(string $nombre, bool $condicion, string $detalle = ''): void
{
    if ($condicion) {
        $GLOBALS['__pruebas']['ok']++;
        echo "  [OK]    $nombre\n";
    } else {
        $GLOBALS['__pruebas']['fail']++;
        echo "  [FALLA] $nombre" . ($detalle !== '' ? "  ->  $detalle" : '') . "\n";
    }
}

function iguales(float $a, float $b): bool
{
    return abs($a - $b) < 0.005;
}

/** Comprueba que $fn lance RuntimeException cuyo mensaje contenga $fragmento. */
function checkLanza(string $nombre, callable $fn, string $fragmento): void
{
    try {
        $fn();
        check($nombre, false, 'no lanzó ninguna excepción');
    } catch (RuntimeException $e) {
        check($nombre, strpos($e->getMessage(), $fragmento) !== false, 'mensaje: ' . $e->getMessage());
    }
}

function terminar(): void
{
    $t = $GLOBALS['__pruebas'];
    echo "\nResultado: {$t['ok']} correctas, {$t['fail']} con falla\n";
    exit($t['fail'] > 0 ? 1 : 0);
}

/** Crea un vale de prueba (código TST...) y devuelve ['id' => ..., 'code' => ...]. */
function crearVale(PDO $pdo, array $o = []): array
{
    $d = array_merge([
        'discount_type'  => 'porcentaje',
        'discount_value' => 10,
        'min_purchase'   => 0,
        'valid_from'     => null,
        'valid_until'    => null,
        'max_uses'       => null,
        'used_count'     => 0,
        'is_active'      => 1,
    ], $o);

    $code = $d['code'] ?? ('TST' . strtoupper(bin2hex(random_bytes(4))));

    $pdo->prepare(
        "INSERT INTO vouchers
            (code, description, discount_type, discount_value, min_purchase, valid_from, valid_until,
             max_uses, used_count, is_active, created_at, updated_at)
         VALUES (?, 'vale de prueba', ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
    )->execute([
        $code, $d['discount_type'], $d['discount_value'], $d['min_purchase'],
        $d['valid_from'], $d['valid_until'], $d['max_uses'], $d['used_count'], $d['is_active'],
    ]);

    return ['id' => (int) $pdo->lastInsertId(), 'code' => $code];
}

function usosDe(PDO $pdo, int $id): int
{
    $s = $pdo->prepare("SELECT used_count FROM vouchers WHERE id = ?");
    $s->execute([$id]);
    return (int) $s->fetchColumn();
}

function limpiarValesDePrueba(PDO $pdo): void
{
    $pdo->exec("DELETE FROM vouchers WHERE code LIKE 'TST%'");
}
