<?php
// pages/captura_movil.php
// Página que abre el celular al escanear el QR de "Usar celular" en Reparaciones.
// No requiere iniciar sesión: el token del QR solo permite subir fotos a esa sesión de captura.

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../api/config/db.php';

$token  = (string)($_GET['t'] ?? '');
$valido = false;
$etapa  = 'antes';
$restan = 0;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare("SELECT value, expiration FROM cache WHERE `key` = ?");
    $stmt->execute(['captura_movil:' . hash('sha256', $token)]);
    $fila = $stmt->fetch();
    if ($fila && (int)$fila['expiration'] >= time()) {
        $datos  = json_decode($fila['value'], true) ?: [];
        $valido = true;
        $etapa  = ($datos['s'] ?? '') === 'despues' ? 'despues' : 'antes';
        $restan = (int)$fila['expiration'] - time();
    }
}
$titulo = $etapa === 'despues' ? 'Fotos de después · equipo reparado' : 'Fotos de antes · equipo recibido';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>SmartCell · Cámara del celular</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #e2e8f0; min-height: 100vh; }
        .contenedor { max-width: 480px; margin: 0 auto; padding: 20px 16px 40px; }
        .marca { font-size: 11px; font-weight: 800; letter-spacing: .12em; color: #818cf8; text-transform: uppercase; }
        h1 { font-size: 20px; margin: 4px 0 2px; color: #fff; }
        .sub { font-size: 13px; color: #94a3b8; margin: 0 0 18px; }
        .boton { display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; border: 0; border-radius: 16px; font-weight: 800; cursor: pointer; }
        .boton-principal { background: #4f46e5; color: #fff; font-size: 20px; padding: 26px 16px; box-shadow: 0 10px 30px rgba(79, 70, 229, .35); }
        .boton-principal:active { transform: scale(.98); }
        .boton-secundario { background: transparent; color: #c7d2fe; font-size: 14px; padding: 14px; margin-top: 10px; border: 1px solid #334155; }
        .boton[disabled] { opacity: .5; }
        .estado { margin-top: 16px; padding: 12px 14px; border-radius: 12px; background: #1e293b; font-size: 14px; line-height: 1.4; }
        .estado.ok { background: #064e3b; color: #d1fae5; }
        .estado.error { background: #7f1d1d; color: #fee2e2; }
        .contador { display: flex; justify-content: space-between; font-size: 12px; color: #94a3b8; margin-top: 14px; }
        .miniaturas { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 12px; }
        .miniaturas div { position: relative; aspect-ratio: 1; border-radius: 10px; overflow: hidden; background: #1e293b; }
        .miniaturas img { width: 100%; height: 100%; object-fit: cover; }
        .miniaturas span { position: absolute; right: 4px; bottom: 4px; font-size: 11px; background: rgba(15, 23, 42, .8); border-radius: 999px; padding: 1px 6px; }
        .caducado { text-align: center; padding-top: 60px; }
        .caducado .icono { font-size: 54px; }
        input[type=file] { display: none; }
    </style>
</head>
<body>
<div class="contenedor">
<?php if (!$valido): ?>
    <div class="caducado">
        <div class="icono">⌛</div>
        <h1>Enlace caducado</h1>
        <p class="sub">Este código QR ya no funciona. En la PC, pulsa otra vez <strong>"📱 Usar celular"</strong> y escanea el nuevo código.</p>
    </div>
<?php else: ?>
    <div class="marca">SmartCell · Reparaciones</div>
    <h1><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="sub">Las fotos aparecen en la PC en unos segundos.</p>

    <button type="button" class="boton boton-principal" id="btnFoto">📸 Tomar foto</button>
    <button type="button" class="boton boton-secundario" id="btnGaleria">🖼️ Elegir de la galería</button>
    <input type="file" id="entradaCamara" accept="image/*" capture="environment">
    <input type="file" id="entradaGaleria" accept="image/*" multiple>

    <div class="estado" id="estado">Encuadra el equipo con buena luz y toma las fotos que necesites.</div>
    <div class="contador">
        <span id="contador">0 de 20 fotos enviadas</span>
        <span id="tiempo"></span>
    </div>
    <div class="miniaturas" id="miniaturas"></div>

    <script>
        const TOKEN = <?= json_encode($token) ?>;
        const URL_API = '../api/captura_movil.php?action=subir&t=' + encodeURIComponent(TOKEN);
        const LADO_MAX_FOTO = 1280;
        let restan = <?= (int)$restan ?>;
        let enviadas = 0;
        let maximo = 20;
        let cerrado = false;

        const $ = id => document.getElementById(id);

        function mostrarEstado(texto, tipo = '') {
            const caja = $('estado');
            caja.textContent = texto;
            caja.className = 'estado' + (tipo ? ' ' + tipo : '');
        }

        function bloquear(texto) {
            cerrado = true;
            $('btnFoto').disabled = true;
            $('btnGaleria').disabled = true;
            mostrarEstado(texto, 'error');
        }

        // Cuenta regresiva del enlace (15 minutos)
        function actualizarTiempo() {
            if (restan <= 0) {
                $('tiempo').textContent = '';
                if (!cerrado) bloquear('El enlace caducó. Genera un nuevo QR en la PC.');
                return;
            }
            const m = Math.floor(restan / 60), s = restan % 60;
            $('tiempo').textContent = `Caduca en ${m}:${String(s).padStart(2, '0')}`;
            restan--;
        }
        actualizarTiempo();
        setInterval(actualizarTiempo, 1000);

        // Reduce la foto a máx. 1280 px por lado y la convierte a JPG (más rápida de enviar por datos móviles)
        function comprimirImagen(archivo) {
            return new Promise((resolve, reject) => {
                const url = URL.createObjectURL(archivo);
                const img = new Image();
                img.onload = () => {
                    URL.revokeObjectURL(url);
                    const escala = Math.min(1, LADO_MAX_FOTO / Math.max(img.width, img.height));
                    const lienzo = document.createElement('canvas');
                    lienzo.width = Math.max(1, Math.round(img.width * escala));
                    lienzo.height = Math.max(1, Math.round(img.height * escala));
                    const ctx = lienzo.getContext('2d');
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, lienzo.width, lienzo.height);
                    ctx.drawImage(img, 0, 0, lienzo.width, lienzo.height);
                    lienzo.toBlob(blob => blob ? resolve(blob) : reject(new Error('No se pudo procesar la foto.')), 'image/jpeg', 0.85);
                };
                img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Formato de imagen no soportado.')); };
                img.src = url;
            });
        }

        function agregarMiniatura(blob, numero) {
            const caja = document.createElement('div');
            const img = document.createElement('img');
            img.src = URL.createObjectURL(blob);
            img.alt = `Foto ${numero}`;
            const etiqueta = document.createElement('span');
            etiqueta.textContent = '✓ ' + numero;
            caja.append(img, etiqueta);
            $('miniaturas').prepend(caja);
        }

        async function enviarFotos(archivos) {
            for (const archivo of archivos) {
                if (cerrado) return;
                if (enviadas >= maximo) { mostrarEstado(`Se alcanzó el máximo de ${maximo} fotos.`, 'error'); return; }
                mostrarEstado('Enviando foto...');
                try {
                    const blob = await comprimirImagen(archivo);
                    const datos = new FormData();
                    datos.append('foto', blob, 'foto.jpg');
                    const respuesta = await fetch(URL_API, { method: 'POST', body: datos });
                    const json = await respuesta.json().catch(() => ({}));
                    if (respuesta.status === 410 || respuesta.status === 404) {
                        bloquear(json.message || 'El enlace ya no es válido.');
                        return;
                    }
                    if (!respuesta.ok || json.status !== 'ok') throw new Error(json.message || 'No se pudo enviar la foto.');
                    enviadas = json.total;
                    maximo = json.maximo || maximo;
                    agregarMiniatura(blob, enviadas);
                    $('contador').textContent = `${enviadas} de ${maximo} fotos enviadas`;
                    mostrarEstado(`✅ Foto ${enviadas} enviada. Revísala en la PC o toma otra.`, 'ok');
                    if (navigator.vibrate) navigator.vibrate(60);
                } catch (e) {
                    mostrarEstado('❌ ' + (e.message || 'No se pudo enviar la foto.') + ' Revisa la conexión e inténtalo de nuevo.', 'error');
                }
            }
        }

        $('btnFoto').addEventListener('click', () => $('entradaCamara').click());
        $('btnGaleria').addEventListener('click', () => $('entradaGaleria').click());
        for (const id of ['entradaCamara', 'entradaGaleria']) {
            $(id).addEventListener('change', async evento => {
                const archivos = [...evento.target.files];
                evento.target.value = '';
                await enviarFotos(archivos);
            });
        }
    </script>
<?php endif; ?>
</div>
</body>
</html>
