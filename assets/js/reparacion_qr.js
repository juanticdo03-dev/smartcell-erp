// assets/js/reparacion_qr.js
// Dibuja el QR de seguimiento de una reparación. Requiere la librería qrcodejs (cdnjs) y
// el endpoint api/reparacion_qr.php. Uso:
//   mostrarQrReparacion(orden.id, 'tckQr', { envolturaId: 'tckQrWrap', enlaceId: 'tckQrLink' });
// Si algo falla (librería no cargada, servidor sin respuesta, sesión vencida...) muestra un mensaje
// claro en pantalla con un botón para reintentar. El mensaje no se imprime en el ticket.
(function () {
    'use strict';

    const TIEMPO_MAX_MS = 10000;

    function alternarExtras(envoltura, enlace, visible) {
        // Leyenda "Escanee..." y enlace "Abrir seguimiento": solo tienen sentido si el QR se dibujó
        if (envoltura) {
            envoltura.querySelectorAll('[data-qr-leyenda]').forEach(function (el) {
                el.classList.toggle('hidden', !visible);
            });
        }
        if (enlace) enlace.classList.toggle('hidden', !visible);
    }

    function mostrarError(contenedor, envoltura, enlace, mensaje, reintentar) {
        contenedor.replaceChildren();
        delete contenedor.dataset.url;

        const caja = document.createElement('div');
        caja.className = 'no-print text-left text-[10px] leading-tight text-red-700 bg-red-50 border border-red-200 rounded p-2';
        caja.setAttribute('role', 'alert');

        const texto = document.createElement('p');
        texto.className = 'font-semibold';
        texto.textContent = 'No se pudo generar el código QR';
        const detalle = document.createElement('p');
        detalle.textContent = mensaje;

        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'mt-1 underline font-semibold';
        boton.textContent = 'Reintentar';
        boton.addEventListener('click', reintentar);

        caja.append(texto, detalle, boton);
        contenedor.appendChild(caja);

        alternarExtras(envoltura, enlace, false);
        if (envoltura) envoltura.classList.remove('hidden');
    }

    async function mostrarQrReparacion(repairId, contenedorId, opciones) {
        const cfg = Object.assign({
            envolturaId: null,
            enlaceId: null,
            tamano: 112,
            endpoint: '../api/reparacion_qr.php'
        }, opciones || {});

        const contenedor = document.getElementById(contenedorId);
        if (!contenedor || !repairId) return null;

        const envoltura = cfg.envolturaId ? document.getElementById(cfg.envolturaId) : null;
        const enlace = cfg.enlaceId ? document.getElementById(cfg.enlaceId) : null;
        const reintentar = function () { mostrarQrReparacion(repairId, contenedorId, opciones); };
        const fallar = function (mensaje) {
            mostrarError(contenedor, envoltura, enlace, mensaje, reintentar);
            return null;
        };

        if (typeof QRCode === 'undefined') {
            console.error('No se cargó la librería de códigos QR.');
            return fallar('No se cargó la librería del código QR. Revise su conexión a internet y vuelva a intentarlo.');
        }

        const control = new AbortController();
        const reloj = setTimeout(function () { control.abort(); }, TIEMPO_MAX_MS);

        let res;
        try {
            res = await fetch(cfg.endpoint + '?id=' + encodeURIComponent(repairId), {
                cache: 'no-store',
                credentials: 'same-origin',
                signal: control.signal
            });
        } catch (e) {
            console.error('QR de reparación (red):', e);
            return fallar(e && e.name === 'AbortError'
                ? 'El servidor tardó demasiado en responder.'
                : 'No hay conexión con el servidor.');
        } finally {
            clearTimeout(reloj);
        }

        let json = null;
        try {
            json = await res.json();
        } catch (e) {
            console.error('QR de reparación (respuesta no válida):', e);
            return fallar('El servidor respondió algo inesperado (código ' + res.status + ').');
        }

        if (res.status === 401 || res.status === 403) {
            return fallar('Su sesión expiró o no tiene permiso. Inicie sesión de nuevo.');
        }
        if (!res.ok || !json || json.status !== 'ok' || !json.data || !json.data.url) {
            return fallar((json && json.message) || 'No se pudo obtener el enlace de seguimiento.');
        }

        const url = json.data.url;
        try {
            contenedor.replaceChildren();
            contenedor.dataset.url = url;
            new QRCode(contenedor, {
                text: url,
                width: cfg.tamano,
                height: cfg.tamano,
                colorDark: '#000000',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        } catch (e) {
            console.error('QR de reparación (dibujo):', e);
            return fallar('No se pudo dibujar el código QR.');
        }

        alternarExtras(envoltura, enlace, true);
        if (envoltura) envoltura.classList.remove('hidden');
        if (enlace) enlace.href = url;

        return url;
    }

    window.mostrarQrReparacion = mostrarQrReparacion;
})();
