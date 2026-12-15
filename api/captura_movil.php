<?php
// api/captura_movil.php
// Fotos de evidencia tomadas con un celular conectado por código QR.
//
// Flujo:
//   1. La PC (con sesión iniciada) crea una sesión de captura  -> POST action=crear
//   2. El celular abre pages/captura_movil.php?t=TOKEN y sube  -> POST action=subir&t=TOKEN (sin login)
//   3. La PC consulta cada pocos segundos                       -> GET  action=estado&t=TOKEN
//      y descarga cada foto                                     -> GET  action=foto&t=TOKEN&f=NOMBRE
//   4. Al cerrar la ventana del QR se borra todo                -> POST action=cerrar&t=TOKEN
//
// El token solo permite SUBIR fotos a esa sesión. Ver o descargar fotos exige la sesión del mismo usuario.
// No hay cambios en la base de datos: la sesión temporal se guarda en la tabla `cache` existente.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const CAPTURA_DURACION   = 15 * 60;          // 15 minutos
const CAPTURA_MAX_FOTOS  = 20;
const CAPTURA_MAX_BYTES  = 5 * 1024 * 1024;  // 5 MB por foto
const CAPTURA_PREFIJO    = 'captura_movil:';

require_once __DIR__ . '/config/db.php';

function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos);
    exit;
}

// En la BD y en el disco se usa el hash del token, nunca el token en sí
function idDeToken(string $token): ?string
{
    return preg_match('/^[a-f0-9]{64}$/', $token) ? hash('sha256', $token) : null;
}

function carpetaCapturas(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'capturas';
}

function carpetaSesion(string $id): string
{
    return carpetaCapturas() . DIRECTORY_SEPARATOR . $id;
}

function borrarCarpeta(string $ruta): void
{
    if (!is_dir($ruta)) return;
    foreach (glob($ruta . DIRECTORY_SEPARATOR . '*') ?: [] as $archivo) {
        if (is_file($archivo)) @unlink($archivo);
    }
    @rmdir($ruta);
}

function fotosDeSesion(string $id): array
{
    $archivos = glob(carpetaSesion($id) . DIRECTORY_SEPARATOR . '*.jpg') ?: [];
    $nombres = array_map('basename', $archivos);
    sort($nombres, SORT_NATURAL);
    return $nombres;
}

// Lee una sesión vigente (o null si no existe / caducó)
function leerSesion(PDO $pdo, string $id, bool $bloquear = false): ?array
{
    $sql = "SELECT value, expiration FROM cache WHERE `key` = ?" . ($bloquear ? " FOR UPDATE" : "");
    $stmt = $pdo->prepare($sql);
    $stmt->execute([CAPTURA_PREFIJO . $id]);
    $fila = $stmt->fetch();
    if (!$fila || (int)$fila['expiration'] < time()) return null;
    $datos = json_decode($fila['value'], true);
    if (!is_array($datos)) return null;
    $datos['expira'] = (int)$fila['expiration'];
    return $datos;
}

// Limpieza oportunista: borra las sesiones caducadas y sus fotos
function limpiarCaducadas(PDO $pdo): void
{
    $stmt = $pdo->prepare("SELECT `key` FROM cache WHERE `key` LIKE ? AND expiration < ?");
    $stmt->execute([CAPTURA_PREFIJO . '%', time()]);
    $borrar = $pdo->prepare("DELETE FROM cache WHERE `key` = ?");
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $clave) {
        $id = substr($clave, strlen(CAPTURA_PREFIJO));
        if (preg_match('/^[a-f0-9]{64}$/', $id)) borrarCarpeta(carpetaSesion($id));
        $borrar->execute([$clave]);
    }
    // Carpetas sin sesión (por ejemplo, si se borró la fila a mano) y con más de 1 hora
    foreach (glob(carpetaCapturas() . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $carpeta) {
        if (filemtime($carpeta) < time() - 3600 && !leerSesion($pdo, basename($carpeta))) {
            borrarCarpeta($carpeta);
        }
    }
}

// Sesión de la PC: solo el usuario que creó la captura puede verla o cerrarla
function sesionDelUsuario(PDO $pdo, string $token): array
{
    $id = idDeToken($token);
    $sesion = $id ? leerSesion($pdo, $id) : null;
    if (!$sesion || (int)$sesion['u'] !== (int)$_SESSION['user_id']) {
        responder(404, ['status' => 'error', 'message' => 'La sesión de captura no existe o caducó.']);
    }
    $sesion['id'] = $id;
    return $sesion;
}

$accion = $_GET['action'] ?? $_POST['action'] ?? '';
$token  = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$metodo = $_SERVER['REQUEST_METHOD'];

try {
    // ---------------------------------------------------------------
    // CELULAR (sin login): subir una foto con el token del QR
    // ---------------------------------------------------------------
    if ($accion === 'subir') {
        if ($metodo !== 'POST') responder(405, ['status' => 'error', 'message' => 'Método no permitido.']);

        $id = idDeToken($token);
        if (!$id) responder(404, ['status' => 'error', 'message' => 'Enlace no válido. Escanea de nuevo el código QR.']);

        $archivo = $_FILES['foto'] ?? null;
        if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            responder(422, ['status' => 'error', 'message' => 'No se recibió la foto.']);
        }
        if (($archivo['size'] ?? 0) > CAPTURA_MAX_BYTES) {
            responder(422, ['status' => 'error', 'message' => 'La foto supera los 5 MB.']);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            responder(422, ['status' => 'error', 'message' => 'Solo se aceptan fotos (JPG, PNG o WEBP).']);
        }

        $pdo->beginTransaction();
        $sesion = leerSesion($pdo, $id, true); // bloquea la fila: dos fotos a la vez no superan el límite
        if (!$sesion) {
            $pdo->rollBack();
            responder(410, ['status' => 'error', 'message' => 'El enlace caducó o ya se cerró. Genera un nuevo QR en la PC.']);
        }

        $fotos = fotosDeSesion($id);
        if (count($fotos) >= CAPTURA_MAX_FOTOS) {
            $pdo->rollBack();
            responder(422, ['status' => 'error', 'message' => 'Se alcanzó el máximo de ' . CAPTURA_MAX_FOTOS . ' fotos.']);
        }

        $carpeta = carpetaSesion($id);
        if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true) && !is_dir($carpeta)) {
            $pdo->rollBack();
            throw new RuntimeException('No se pudo crear la carpeta de capturas.');
        }

        $numero = count($fotos) + 1;
        $nombre = sprintf('%02d_%s.jpg', $numero, bin2hex(random_bytes(4)));
        if (!move_uploaded_file($archivo['tmp_name'], $carpeta . DIRECTORY_SEPARATOR . $nombre)) {
            $pdo->rollBack();
            throw new RuntimeException('No se pudo guardar la foto.');
        }
        $pdo->commit();

        responder(200, ['status' => 'ok', 'total' => $numero, 'maximo' => CAPTURA_MAX_FOTOS]);
    }

    // ---------------------------------------------------------------
    // PC (con sesión iniciada)
    // ---------------------------------------------------------------
    require_once __DIR__ . '/config/auth_guard.php';
    requireAuth();
    session_write_close(); // no bloquear otras peticiones de la PC mientras se consulta el estado

    if ($accion === 'crear' && $metodo === 'POST') {
        $etapa = ($_POST['stage'] ?? '') === 'despues' ? 'despues' : 'antes';
        limpiarCaducadas($pdo);

        $nuevoToken = bin2hex(random_bytes(32));
        $expira     = time() + CAPTURA_DURACION;
        $stmt = $pdo->prepare("INSERT INTO cache (`key`, value, expiration) VALUES (?, ?, ?)");
        $stmt->execute([
            CAPTURA_PREFIJO . hash('sha256', $nuevoToken),
            json_encode(['u' => (int)$_SESSION['user_id'], 's' => $etapa]),
            $expira,
        ]);

        responder(200, [
            'status'     => 'ok',
            'token'      => $nuevoToken,
            'expira_en'  => CAPTURA_DURACION,
            'max_fotos'  => CAPTURA_MAX_FOTOS,
        ]);
    }

    if ($accion === 'estado' && $metodo === 'GET') {
        $sesion = sesionDelUsuario($pdo, $token);
        responder(200, [
            'status'    => 'ok',
            'fotos'     => fotosDeSesion($sesion['id']),
            'expira_en' => max(0, $sesion['expira'] - time()),
        ]);
    }

    if ($accion === 'foto' && $metodo === 'GET') {
        $sesion = sesionDelUsuario($pdo, $token);
        $nombre = (string)($_GET['f'] ?? '');
        $ruta   = carpetaSesion($sesion['id']) . DIRECTORY_SEPARATOR . $nombre;
        if (!preg_match('/^\d{2}_[a-f0-9]{8}\.jpg$/', $nombre) || !is_file($ruta)) {
            responder(404, ['status' => 'error', 'message' => 'Foto no encontrada.']);
        }
        header('Content-Type: ' . ((new finfo(FILEINFO_MIME_TYPE))->file($ruta) ?: 'image/jpeg'));
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    if ($accion === 'cerrar' && $metodo === 'POST') {
        $id = idDeToken($token);
        if ($id) {
            $sesion = leerSesion($pdo, $id);
            if (!$sesion || (int)$sesion['u'] === (int)$_SESSION['user_id']) {
                borrarCarpeta(carpetaSesion($id));
                $pdo->prepare("DELETE FROM cache WHERE `key` = ?")->execute([CAPTURA_PREFIJO . $id]);
            }
        }
        responder(200, ['status' => 'ok']);
    }

    responder(400, ['status' => 'error', 'message' => 'Acción no válida.']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Error en captura_movil: ' . $e->getMessage());
    responder(500, ['status' => 'error', 'message' => 'Ocurrió un error interno en el servidor.']);
}
