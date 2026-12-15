<?php
/**
 * helpers/sunat_api.php
 * Emisión de boletas y facturas electrónicas vía PSE/OSE (ambiente DEMO).
 * Credenciales SOLO por variables de entorno. Nunca en el repositorio.
 */

function sunatConfig(): array {
    $secrets = file_exists(__DIR__ . '/../secrets.php') ? include(__DIR__ . '/../secrets.php') : [];

    $entorno = getenv('SUNAT_ENV') ?: ($secrets['SUNAT_ENV'] ?? 'demo');
    $bloqueo_produccion = getenv('BLOQUEO_PRODUCCION') ?: ($secrets['BLOQUEO_PRODUCCION'] ?? true);

    // Candado de seguridad crítico
    if ($entorno === 'produccion' && $bloqueo_produccion) {
        throw new RuntimeException("BLOQUEO ACTIVO: No se pueden emitir comprobantes reales. Cambie BLOQUEO_PRODUCCION a false solo con autorización.");
    }

    return [
        'url'           => getenv('SUNAT_API_URL') ?: ($secrets['SUNAT_API_URL'] ?? ''),
        'token'         => getenv('SUNAT_API_TOKEN') ?: ($secrets['SUNAT_API_TOKEN'] ?? ''),
        'serie_factura' => getenv('SUNAT_SERIE_FACTURA') ?: ($secrets['SUNAT_SERIE_FACTURA'] ?? 'FFF1'),
        'serie_boleta'  => getenv('SUNAT_SERIE_BOLETA') ?: ($secrets['SUNAT_SERIE_BOLETA'] ?? 'BBB1'),
        'entorno'       => $entorno
    ];
}
/**
 * Emite un comprobante. NUNCA lanza excepciones por fallos del servicio:
 * siempre devuelve un arreglo con:
 *   ok      (bool)   true solo si el proveedor respondió sin error
 *   estado  (string) aceptado | pendiente | rechazado | error
 *   error   (mixed)  detalle si ok = false
 *   hash, pdf_url, raw (si hay respuesta)
 */
function emitirComprobante(array $v): array {
    $cfg = sunatConfig();
    if (!$cfg['url'] || !$cfg['token']) {
        return ['ok' => false, 'estado' => 'error', 'error' => 'Integración no configurada'];
    }
    if (empty($v['items']) || !is_array($v['items'])) {
        return ['ok' => false, 'estado' => 'error', 'error' => 'El comprobante no tiene ítems'];
    }

    $esFactura = ($v['tipo'] ?? '') === 'factura';
    $items = [];
    $totalGravada = 0.0; $totalIgv = 0.0; $totalGeneral = 0.0;

    foreach ($v['items'] as $it) {
        $cant      = (float) $it['cantidad'];
        $pu        = round((float) $it['precio_con_igv'], 2);   // precio final con IGV
        $lineTotal = round($pu * $cant, 2);                     // total de la línea (con IGV)
        $sub       = round($lineTotal / 1.18, 2);               // base imponible
        $igvIt     = round($lineTotal - $sub, 2);               // IGV = total - base (evita descuadres)

        $totalGravada += $sub;
        $totalIgv     += $igvIt;
        $totalGeneral += $lineTotal;

        $items[] = [
            'unidad_de_medida' => 'NIU',
            'codigo'           => (string) $it['codigo'],
            'descripcion'      => $it['nombre'],
            'cantidad'         => $cant,
            'valor_unitario'   => round($pu / 1.18, 10),
            'precio_unitario'  => $pu,
            'subtotal'         => $sub,
            'tipo_de_igv'      => 1,          // gravado - operación onerosa
            'igv'              => $igvIt,
            'total'            => $lineTotal,
            'anticipo_regularizacion' => false,
        ];
    }

    $docCliente = trim($v['cliente_doc'] ?? '');
    // Boleta: solo se envía documento si es un DNI válido (8 dígitos); si no, cliente genérico
    $dniValido  = !$esFactura && preg_match('/^\d{8}$/', $docCliente) === 1;
    if (!$esFactura && !$dniValido) $docCliente = '';
    $payload = [
        'operacion'                   => 'generar_comprobante',
        'tipo_de_comprobante'         => $esFactura ? 1 : 2,
        'serie'                       => $v['serie'],
        'numero'                      => $v['numero'],
        'sunat_transaction'           => 1,
        'cliente_tipo_de_documento'   => $esFactura ? 6 : ($dniValido ? 1 : '-'),
        'cliente_numero_de_documento' => $docCliente ?: '-',
        'cliente_denominacion'        => (!$esFactura && !$dniValido) ? 'CLIENTES VARIOS' : (($v['cliente_nombre'] ?? '') ?: 'CLIENTES VARIOS'),
        'cliente_direccion'           => $v['cliente_direccion'] ?? '',
        // Fecha en hora de Perú (evita que el servidor en UTC envíe la fecha de mañana)
        'fecha_de_emision'            => (new DateTime('now', new DateTimeZone('America/Lima')))->format('d-m-Y'),
        'moneda'                      => 1,
        'porcentaje_de_igv'           => 18.00,
        'total_gravada'               => round($totalGravada, 2),
        'total_igv'                   => round($totalIgv, 2),
        'total'                       => round($totalGeneral, 2),
        'enviar_automaticamente_a_la_sunat' => true,
        'items'                       => $items,
    ];

    $ch = curl_init($cfg['url']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Token token="' . $cfg['token'] . '"',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $raw  = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    // Sin respuesta (red caída / timeout): pudo haber llegado o no → pendiente, reintentar luego
    if ($raw === false) {
        return ['ok' => false, 'estado' => 'pendiente', 'error' => $err ?: 'Sin respuesta del proveedor'];
    }

    $r = json_decode($raw, true);
    if (!is_array($r)) $r = [];

    // Error del servidor del proveedor (5xx): estado incierto → pendiente
    if ($http >= 500) {
        return ['ok' => false, 'estado' => 'pendiente', 'error' => "HTTP $http", 'raw' => $raw];
    }
    // Rechazo explícito (4xx o campo errors)
    if ($http >= 400 || isset($r['errors'])) {
        return ['ok' => false, 'estado' => 'rechazado', 'error' => $r['errors'] ?? "HTTP $http", 'raw' => $raw];
    }

    return [
        'ok'      => true,
        'estado'  => !empty($r['aceptada_por_sunat']) ? 'aceptado' : 'pendiente',
        'hash'    => $r['codigo_hash']    ?? null,
        'pdf_url' => $r['enlace_del_pdf'] ?? null,
        'raw'     => $raw,
    ];
}

function guardarArchivosLocales(string $serie, int $numero, array $enlaces): array {
    $anio = date('Y');
    $mes  = date('m');
    $directorioBase = __DIR__ . "/../storage/sunat/{$anio}/{$mes}";

    // Crear carpetas recursivamente si no existen
    if (!is_dir($directorioBase)) {
        mkdir($directorioBase, 0755, true);
    }

    $numeroFormateado = str_pad((string)$numero, 8, '0', STR_PAD_LEFT);
    $nombreBase = "{$serie}-{$numeroFormateado}";
    $rutasGuardadas = [];

    // Mapeo de tipos de archivo a descargar
    $archivos = [
        'pdf' => ['url' => $enlaces['pdf_url'] ?? '', 'ext' => 'pdf'],
        'xml' => ['url' => $enlaces['xml_url'] ?? '', 'ext' => 'xml'],
        'cdr' => ['url' => $enlaces['cdr_url'] ?? '', 'ext' => 'zip'], // SUNAT devuelve el CDR en .zip
    ];

    foreach ($archivos as $tipo => $info) {
        if (empty($info['url'])) continue;

        $rutaLocal = "{$directorioBase}/{$nombreBase}.{$info['ext']}";
        $rutaRelativa = "storage/sunat/{$anio}/{$mes}/{$nombreBase}.{$info['ext']}";

        $ch = curl_init($info['url']);
        $fp = fopen($rutaLocal, 'wb');
        curl_setopt($ch, CURLOPT_FILE, $fp);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($httpCode === 200 && filesize($rutaLocal) > 0) {
            $rutasGuardadas[$tipo] = $rutaRelativa;
        } else {
            @unlink($rutaLocal); // Eliminar archivo corrupto o vacío
        }
    }

    return $rutasGuardadas;
}