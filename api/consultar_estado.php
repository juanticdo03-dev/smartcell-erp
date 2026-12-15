<?php
// api/consultar_estado.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/../helpers/sunat_api.php';

if (!function_exists('consultarComprobante')) {
    function consultarComprobante(string $serie, string $numero, string $document_type) {
        $candidatos = ['SunatAPI', 'SunatApi'];

        foreach ($candidatos as $clase) {
            if (class_exists($clase) && method_exists($clase, 'consultarComprobante')) {
                $api = new $clase();
                return $api->consultarComprobante($serie, $numero, $document_type);
            }
        }

        return [
            'ok' => false,
            'estado' => 'error',
            'mensaje' => 'La función consultarComprobante no está disponible.'
        ];
    }
}

try {
    $stmt = $pdo->prepare(
        "SELECT id, serie, numero, document_type FROM sales
         WHERE sunat_status = 'pendiente' AND serie IS NOT NULL AND numero IS NOT NULL"
    );
    $stmt->execute();
    $pendientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $respuestas = [];
    foreach ($pendientes as $venta) {
        $resultado = consultarComprobante(
            (string) $venta['serie'],
            (string) $venta['numero'],
            (string) $venta['document_type']
        );

        if ($resultado['ok'] && $resultado['estado'] === 'aceptado') {
            $upd = $pdo->prepare(
                "UPDATE sales
                 SET sunat_status = 'aceptado', hash_cpe = ?, pdf_sunat_url = ?, updated_at = NOW()
                 WHERE id = ?"
            );
            $upd->execute([$resultado['hash'] ?? null, $resultado['pdf_url'] ?? null, $venta['id']]);
            $respuestas[] = "Venta ID {$venta['id']} actualizada a aceptado.";
        } else {
            $respuestas[] = "Venta ID {$venta['id']}: " . ($resultado['mensaje'] ?? $resultado['estado'] ?? 'sin respuesta');
        }
    }

    echo json_encode(["status" => "ok", "procesados" => count($pendientes), "detalle" => $respuestas]);

} catch (Throwable $e) {
    error_log("Error en api/consultar_estado.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Error interno al consultar estado SUNAT."]);
}
