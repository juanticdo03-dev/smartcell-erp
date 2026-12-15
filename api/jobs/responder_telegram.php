
<?php
/**
 * SmartCell ERP - Chatbot Telegram con menú interactivo.
 * Compatible con PHP 8.0 o superior.
 *
 * Utiliza el mismo bot y Chat ID autorizados.
 * No modifica las API del ERP ni el worker.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido');
}

date_default_timezone_set('America/Lima');

require_once __DIR__ . '/../../helpers/telegram.php';
require_once __DIR__ . '/telegram_db.php';


/**
 * Comunicación segura con la API de Telegram.
 */
function scChatApi(
    string $metodo,
    array $parametros = []
): array {

    $url = 'https://api.telegram.org/bot'
        . TELEGRAM_BOT_TOKEN
        . '/'
        . $metodo;

    $ch = curl_init($url);

    if ($ch === false) {
        return [
            'ok' => false,
            'http' => 0,
            'error' => 'CURL_NO_INICIADO'
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS =>
            http_build_query($parametros),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    $respuesta = curl_exec($ch);

    $http = (int) curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    $errorRed = curl_errno($ch) !== 0;

    unset($ch);

    $datos = is_string($respuesta)
        ? json_decode($respuesta, true)
        : null;

    if (
        $http === 200 &&
        is_array($datos) &&
        ($datos['ok'] ?? false) === true
    ) {
        return [
            'ok' => true,
            'http' => $http,
            'data' => $datos
        ];
    }

    $error = $errorRed
        ? 'ERROR_RED'
        : match ($http) {
            401, 403 => 'ACCESO_TELEGRAM_DENEGADO',
            409 => 'OTRO_GETUPDATES_O_WEBHOOK',
            429 => 'LIMITE_TELEGRAM',
            default => 'ERROR_API_TELEGRAM'
        };

    return [
        'ok' => false,
        'http' => $http,
        'error' => $error,
        'retry_after' => is_array($datos)
            ? (int) (
                $datos['parameters']['retry_after'] ?? 0
            )
            : 0
    ];
}


/**
 * Proteger el texto mostrado en Telegram.
 */
function scChatEsc(string $texto): string
{
    return htmlspecialchars(
        $texto,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/**
 * Botones del menú principal.
 */
function scChatTeclado(): string
{
    return (string) json_encode([
        'keyboard' => [
            [
                ['text' => '📦 Ver productos'],
                ['text' => '🔎 Buscar producto']
            ],
            [
                ['text' => '⚠️ Stock bajo'],
                ['text' => '📊 Resumen inventario']
            ],
            [
                ['text' => '📨 Notificaciones'],
                ['text' => '❓ Ayuda']
            ],
            [
                ['text' => '📋 Menú'],
                ['text' => '❌ Cancelar']
            ]
        ],
        'resize_keyboard' => true,
        'is_persistent' => true
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}


/**
 * Enviar mensajes junto con el teclado.
 */
function scChatEnviar(string $chatId, string $texto): array
{
    return scChatApi('sendMessage', [
        'chat_id' => $chatId,
        'text' => $texto,
        'parse_mode' => 'HTML',
        'disable_web_page_preview' => 'true',
        'reply_markup' => scChatTeclado()
    ]);
}


/**
 * Mensaje de bienvenida.
 */
function scChatMenu(): string
{
    return
        "👋 <b>SmartCell ERP — Bot de prueba</b>\n\n" .

        "Selecciona una opción del teclado:\n\n" .

        "📦 Ver productos\n" .
        "🔎 Buscar producto\n" .
        "⚠️ Stock bajo\n" .
        "📊 Resumen inventario\n" .
        "📨 Notificaciones\n" .
        "❓ Ayuda\n\n" .

        "También puedes escribir:\n" .
        "<code>producto CODIGO</code>";
}


/**
 * Menú de ayuda.
 */
function scChatAyuda(): string
{
    return
        "❓ <b>Ayuda de SmartCell</b>\n\n" .

        "<code>/start</code> — iniciar bot\n" .
        "<code>/menu</code> — mostrar menú\n" .
        "<code>/productos</code> — ver productos\n" .
        "<code>/buscar</code> — buscar producto\n" .
        "<code>producto CODIGO</code> — búsqueda directa\n" .
        "<code>/stock</code> — stock bajo\n" .
        "<code>/resumen</code> — resumen del inventario\n" .
        "<code>/notificaciones</code> — estado de envíos\n" .
        "<code>/cancelar</code> — cancelar búsqueda\n\n" .

        "🤖 Chatbot activo para consultas del inventario SmartCell.";
}


/**
 * Formatear resultados de inventario.
 */
function scChatListaProductos(
    array $productos,
    string $titulo
): string {

    if (!$productos) {
        return '📦 No hay productos para mostrar.';
    }

    $texto = '📦 <b>'
        . scChatEsc($titulo)
        . "</b>\n\n";

    foreach ($productos as $p) {

        $nombre = (string) ($p['name'] ?? '');

        $nombre = function_exists('mb_substr')
            ? mb_substr($nombre, 0, 90, 'UTF-8')
            : substr($nombre, 0, 90);

        $codigo = scChatEsc(
            (string) ($p['code'] ?? '')
        );

        $cantidad = (int) (
            $p['quantity'] ?? 0
        );

        $precio = number_format(
            (float) ($p['sale_price'] ?? 0),
            2,
            '.',
            ','
        );

        $texto .=
            '• <b>' . scChatEsc($nombre) . "</b>\n" .
            "  Código: <code>{$codigo}</code>\n" .
            "  Stock: {$cantidad}\n" .
            "  Precio: S/ {$precio}\n\n";
    }

    return trim($texto);
}


/**
 * Consultar productos.
 * Modos: listar, buscar, stock.
 */
function scChatConsultarProductos(
    PDO $pdo,
    string $modo,
    string $busqueda = ''
): string {

    try {

        if ($modo === 'stock') {

            $stmt = $pdo->query(
                "SELECT code, name, quantity, sale_price
                 FROM products
                 WHERE deleted_at IS NULL
                   AND quantity <= 5
                 ORDER BY quantity ASC, name ASC
                 LIMIT 10"
            );

            $titulo = 'Stock bajo — 5 unidades o menos';

        } elseif ($modo === 'buscar') {

            $busqueda = trim($busqueda);

            if ($busqueda === '') {
                return
                    "🔎 Escribe un nombre o código.\n" .
                    "Pulsa ❌ Cancelar para salir.";
            }

            $longitud = function_exists('mb_strlen')
                ? mb_strlen($busqueda, 'UTF-8')
                : strlen($busqueda);

            if ($longitud > 100) {
                return '⚠️ La búsqueda es demasiado larga.';
            }

            $stmt = $pdo->prepare(
                "SELECT code, name, quantity, sale_price
                 FROM products
                 WHERE deleted_at IS NULL
                   AND (
                       code = :codigo
                       OR LOCATE(:nombre, name) > 0
                   )
                 ORDER BY
                   CASE
                       WHEN code = :orden THEN 0
                       ELSE 1
                   END,
                   name ASC
                 LIMIT 8"
            );

            $stmt->execute([
                'codigo' => $busqueda,
                'nombre' => $busqueda,
                'orden' => $busqueda
            ]);

            $titulo = 'Resultados de búsqueda';

        } else {

            $stmt = $pdo->query(
                "SELECT code, name, quantity, sale_price
                 FROM products
                 WHERE deleted_at IS NULL
                 ORDER BY name ASC
                 LIMIT 10"
            );

            $titulo = 'Productos — primeros 10';
        }

        $productos = $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        if ($modo === 'buscar' && !$productos) {
            return
                '🔎 No se encontró: <b>'
                . scChatEsc($busqueda)
                . '</b>';
        }

        if ($modo === 'stock' && !$productos) {
            return
                '✅ No hay productos con stock ' .
                'de 5 unidades o menos.';
        }

        return scChatListaProductos(
            $productos,
            $titulo
        );

    } catch (Throwable $e) {

        telegramRegistrarError(
            'CHAT_PRODUCT_QUERY_FAILED',
            [
                'reason' => telegramRazonExcepcion($e),
                'error_class' => get_class($e)
            ]
        );

        return '❌ No se pudo consultar productos.';
    }
}


/**
 * Generar resumen del inventario.
 */
function scChatResumen(PDO $pdo): string
{
    try {

        $stmt = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(quantity), 0) AS unidades,
                COALESCE(
                    SUM(
                        CASE
                            WHEN quantity <= 5 THEN 1
                            ELSE 0
                        END
                    ),
                    0
                ) AS bajos
             FROM products
             WHERE deleted_at IS NULL"
        );

        $r = $stmt->fetch(PDO::FETCH_ASSOC);

        $total = (int) ($r['total'] ?? 0);
        $unidades = (int) ($r['unidades'] ?? 0);
        $bajos = (int) ($r['bajos'] ?? 0);

        return
            "📊 <b>Resumen del inventario</b>\n\n" .
            "Productos: {$total}\n" .
            "Unidades disponibles: {$unidades}\n" .
            "Productos con stock ≤ 5: {$bajos}";

    } catch (Throwable $e) {

        telegramRegistrarError(
            'CHAT_SUMMARY_FAILED',
            [
                'reason' => telegramRazonExcepcion($e)
            ]
        );

        return '❌ No se pudo generar el resumen.';
    }
}


/**
 * Consultar estado de las notificaciones.
 */
function scChatNotificaciones(PDO $pdo): string
{
    try {

        $totales = array_fill_keys(
            [
                'PENDING',
                'PROCESSING',
                'RETRY',
                'SUCCESS',
                'FAILED'
            ],
            0
        );

        $stmt = $pdo->query(
            "SELECT status, COUNT(*) AS total
             FROM telegram_outbox
             GROUP BY status"
        );

        foreach ($stmt as $fila) {

            $estado = (string) $fila['status'];

            if (array_key_exists($estado, $totales)) {
                $totales[$estado] = (int) $fila['total'];
            }
        }

        return
            "📨 <b>Estado de notificaciones</b>\n\n" .
            "⏳ Pendientes: {$totales['PENDING']}\n" .
            "🔄 Procesando: {$totales['PROCESSING']}\n" .
            "🔁 Reintentos: {$totales['RETRY']}\n" .
            "✅ Enviadas: {$totales['SUCCESS']}\n" .
            "❌ Fallidas: {$totales['FAILED']}\n\n" .
            "<i>Incluye los registros de prueba.</i>";

    } catch (Throwable $e) {

        telegramRegistrarError(
            'CHAT_STATUS_FAILED',
            [
                'reason' => telegramRazonExcepcion($e)
            ]
        );

        return
            '❌ No se pudo consultar el estado ' .
            'de las notificaciones.';
    }
}


/**
 * Interpretar mensajes y botones.
 *
 * Devuelve:
 * [respuesta, esperando_busqueda]
 */
function scChatResponder(
    PDO $pdo,
    string $entrada,
    bool $esperaBusqueda
): array {

    $entrada = trim($entrada);

    $normal = function_exists('mb_strtolower')
        ? mb_strtolower($entrada, 'UTF-8')
        : strtolower($entrada);

    // MENÚ
    if (in_array($normal, [
        '/start',
        '/menu',
        'hola',
        'menú',
        'menu',
        '📋 menú'
    ], true)) {
        return [scChatMenu(), false];
    }

    // AYUDA
    if (in_array($normal, [
        '/help',
        '/ayuda',
        'ayuda',
        '❓ ayuda'
    ], true)) {
        return [scChatAyuda(), false];
    }

    // CANCELAR
    if (in_array($normal, [
        '/cancelar',
        'cancelar',
        '❌ cancelar'
    ], true)) {
        return [
            '✅ Búsqueda cancelada. Selecciona otra opción.',
            false
        ];
    }

    // PRODUCTOS
    if (in_array($normal, [
        '/productos',
        '📦 ver productos'
    ], true)) {
        return [
            scChatConsultarProductos($pdo, 'listar'),
            false
        ];
    }

    // INICIAR BÚSQUEDA
    if (in_array($normal, [
        '/buscar',
        '/producto',
        'producto',
        '🔎 buscar producto'
    ], true)) {
        return [
            "🔎 <b>¿Qué producto buscas?</b>\n\n" .
            "Escribe su nombre o código.\n" .
            "Ejemplo: <code>PRD-01985</code>",
            true
        ];
    }

    // STOCK BAJO
    if (in_array($normal, [
        '/stock',
        '⚠️ stock bajo'
    ], true)) {
        return [
            scChatConsultarProductos($pdo, 'stock'),
            false
        ];
    }

    // RESUMEN
    if (in_array($normal, [
        '/resumen',
        '📊 resumen inventario'
    ], true)) {
        return [scChatResumen($pdo), false];
    }

    // NOTIFICACIONES
    if (in_array($normal, [
        '/notificaciones',
        '📨 notificaciones'
    ], true)) {
        return [scChatNotificaciones($pdo), false];
    }

    // BÚSQUEDA DIRECTA
    if (preg_match(
        '~^/?producto\s+(.+)$~iu',
        $entrada,
        $m
    )) {
        return [
            scChatConsultarProductos(
                $pdo,
                'buscar',
                $m[1]
            ),
            false
        ];
    }

    // BÚSQUEDA EN DOS PASOS
    if ($esperaBusqueda) {
        return [
            scChatConsultarProductos(
                $pdo,
                'buscar',
                $entrada
            ),
            false
        ];
    }

    return [
        "No reconocí esa opción.\n" .
        "Pulsa 📋 Menú o escribe <code>/ayuda</code>.",
        false
    ];
}


/**
 * Leer el estado guardado.
 */
function scChatLeerEstado(
    string $ruta,
    array $porDefecto
): array {

    if (!is_file($ruta)) {
        return $porDefecto;
    }

    $contenido = @file_get_contents($ruta);

    $datos = is_string($contenido)
        ? json_decode($contenido, true)
        : null;

    if (!is_array($datos)) {
        throw new RuntimeException(
            'ESTADO_CHAT_CORRUPTO'
        );
    }

    return $datos;
}


/**
 * Guardar el estado del bot.
 */
function scChatGuardarEstado(
    string $ruta,
    array $datos
): void {

    $json = json_encode(
        $datos,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    if (
        !is_string($json) ||
        @file_put_contents(
            $ruta,
            $json,
            LOCK_EX
        ) === false
    ) {
        throw new RuntimeException(
            'NO_SE_PUDO_GUARDAR_ESTADO_CHAT'
        );
    }
}


/**
 * PROCESO PRINCIPAL
 */
try {

    telegramExigirConfiguracion();

    if (!function_exists('curl_init')) {
        throw new RuntimeException(
            'CURL_NO_DISPONIBLE'
        );
    }

    $pdo = telegramConectarBD();

    $dir = telegramDirectorioLogs();

    // Impedir dos chatbots simultáneos.
    $candado = @fopen(
        $dir . DIRECTORY_SEPARATOR .
        'telegram_chatbot.lock',
        'c+'
    );

    if (
        !$candado ||
        !flock($candado, LOCK_EX | LOCK_NB)
    ) {
        throw new RuntimeException(
            'CHATBOT_DUPLICADO'
        );
    }

    $rutaCursor = $dir .
        DIRECTORY_SEPARATOR .
        'telegram_bot_offset.json';

    $rutaEstado = $dir .
        DIRECTORY_SEPARATOR .
        'telegram_chat_state.json';

    $cursor = scChatLeerEstado(
        $rutaCursor,
        []
    );

    $estado = scChatLeerEstado(
        $rutaEstado,
        ['esperando_busqueda' => false]
    );

    $espera = (bool) (
        $estado['esperando_busqueda'] ?? false
    );

    // Recuperar último mensaje leído.
    if (
        isset($cursor['offset']) &&
        is_int($cursor['offset']) &&
        $cursor['offset'] >= 0
    ) {
        $offset = $cursor['offset'];

    } elseif (!$cursor) {

        // Primer arranque: evitar respuestas al historial.
        $inicio = scChatApi(
            'getUpdates',
            [
                'offset' => -1,
                'timeout' => 0,
                'allowed_updates' => '["message"]'
            ]
        );

        if (!$inicio['ok']) {
            throw new RuntimeException(
                'NO_SE_PUDO_INICIALIZAR_GETUPDATES'
            );
        }

        $offset = 0;

        foreach (
            ($inicio['data']['result'] ?? []) as $u
        ) {
            $offset = max(
                $offset,
                (int) ($u['update_id'] ?? -1) + 1
            );
        }

        scChatGuardarEstado(
            $rutaCursor,
            ['offset' => $offset]
        );

    } else {
        throw new RuntimeException(
            'CURSOR_INVALIDO'
        );
    }

    echo "====================================\n";
    echo " SMARTCELL ERP - CHATBOT TELEGRAM\n";
    echo "====================================\n\n";

    echo "Chatbot con menú iniciado.\n";
    echo "Prueba /menu, Buscar producto y Stock bajo.\n";
    echo "Presiona Ctrl+C para detener.\n\n";

    $ultimoError = 0;

    while (true) {

        $consulta = scChatApi(
            'getUpdates',
            [
                'offset' => $offset,
                'timeout' => 15,
                'allowed_updates' => '["message"]'
            ]
        );

        if (!$consulta['ok']) {

            $http = (int) (
                $consulta['http'] ?? 0
            );

            if (time() - $ultimoError > 60) {

                telegramRegistrarError(
                    'CHAT_POLL_FAILED',
                    [
                        'reason' =>
                            $consulta['error'] ?? 'ERROR_API',
                        'http_code' => $http
                    ]
                );

                $ultimoError = time();
            }

            if (in_array(
                $http,
                [401, 403, 409],
                true
            )) {
                fwrite(
                    STDERR,
                    "Error Telegram HTTP {$http}.\n" .
                    "Revisa token, permisos o procesos duplicados.\n"
                );

                exit(1);
            }

            sleep(max(
                3,
                min(
                    30,
                    (int) ($consulta['retry_after'] ?? 3)
                )
            ));

            continue;
        }

        foreach (
            ($consulta['data']['result'] ?? []) as $actualizacion
        ) {

            $nuevoOffset = (int) (
                $actualizacion['update_id'] ?? -1
            ) + 1;

            if ($nuevoOffset <= $offset) {
                continue;
            }

            $mensaje = $actualizacion['message'] ?? [];

            $chatId = (string) (
                $mensaje['chat']['id'] ?? ''
            );

            $texto = trim(
                (string) ($mensaje['text'] ?? '')
            );

            $esperaNueva = $espera;

// Responder a cualquier usuario que escriba al bot.
            if (
                $chatId !== '' &&
                $texto !== ''
            ) {

                [
                    $respuesta,
                    $esperaNueva
                ] = scChatResponder(
                    $pdo,
                    $texto,
                    $espera
                );

                $enviado = scChatEnviar(
                    $chatId,
                    $respuesta
                );

                if (!$enviado['ok']) {

                    $http = (int) (
                        $enviado['http'] ?? 0
                    );

                    telegramRegistrarError(
                        'CHAT_REPLY_FAILED',
                        [
                            'reason' =>
                                $enviado['error'] ?? 'ERROR_ENVIO',
                            'http_code' => $http
                        ]
                    );

                    if (in_array(
                        $http,
                        [401, 403],
                        true
                    )) {
                        exit(1);
                    }

                    sleep(max(
                        3,
                        min(
                            30,
                            (int) ($enviado['retry_after'] ?? 3)
                        )
                    ));

                    // Reintentar este mensaje.
                    break;
                }

                // Guardar modo de búsqueda.
                scChatGuardarEstado(
                    $rutaEstado,
                    [
                        'esperando_busqueda' => $esperaNueva
                    ]
                );

                $espera = $esperaNueva;

                echo "Respuesta enviada y menú actualizado.\n";
            }

            // Guardar último mensaje procesado.
            $offset = $nuevoOffset;

            scChatGuardarEstado(
                $rutaCursor,
                ['offset' => $offset]
            );
        }
    }

} catch (Throwable $e) {

    telegramRegistrarError(
        'CHAT_FATAL',
        [
            'reason' => telegramRazonExcepcion($e),
            'error_class' => get_class($e)
        ]
    );

    fwrite(
        STDERR,
        "ERROR al ejecutar el chatbot.\n" .
        "Revisa MySQL, entorno y logs.\n"
    );

    exit(1);
}
