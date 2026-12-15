/**
 * Escáner de códigos de barras con la cámara (compartido).
 *
 * Uso:
 *   EscanerCodigos.abrir({
 *       titulo: 'Escanear comprobante',
 *       ayuda: 'Acerca el código de barras a la cámara.',
 *       alLeer: codigo => { ... }
 *   });
 *
 * - La lectura ocurre en el navegador (librería ZXing). No se envía ninguna imagen al servidor.
 * - Lee EAN-13, EAN-8, UPC-A, UPC-E (cajas de fábrica) y CODE-128, CODE-39
 *   (etiquetas PRD-xxxxx y comprobantes REP-xxxxxx que imprime el sistema).
 * - Sin HTTPS no hay cámara en vivo: queda "Leer desde una foto" (en el celular abre la cámara).
 * - Los lectores USB no necesitan esto: escriben el código como un teclado.
 */
(function () {
    'use strict';

    const URL_LIBRERIA_ZXING = 'https://cdn.jsdelivr.net/npm/@zxing/library@0.21.3/umd/index.min.js';
    const CLAVE_CAMARA = 'sc_camara_escaner'; // recuerda la cámara elegida en este navegador
    const MS_ENTRE_LECTURAS = 250;            // analiza un cuadro del video 4 veces por segundo

    const estado = {
        opciones: null, lector: null, pistas: null, lienzo: null,
        stream: null, temporizador: null, deviceId: null, leido: false
    };

    // ---------- Ventana (se crea la primera vez que se usa) ----------

    function crearVentana() {
        if (document.getElementById('modalEscanerCodigos')) return;
        const modal = document.createElement('div');
        modal.id = 'modalEscanerCodigos';
        modal.className = 'fixed inset-0 bg-slate-900/90 hidden items-center justify-center p-2 sm:p-6';
        // z-index con !important: los estilos globales fuerzan 1040 en las ventanas "fixed inset-0"
        // y app.js pone las alertas en 999999; el escáner debe quedar por encima.
        modal.style.cssText = 'z-index: 1000000 !important;';
        modal.innerHTML = `
            <div class="bg-white rounded-2xl w-full max-w-2xl max-h-full overflow-y-auto p-4 sm:p-5 shadow-2xl border border-slate-100 flex flex-col gap-3">
                <div class="flex justify-between items-start gap-3">
                    <div>
                        <h3 id="escanerTitulo" class="text-base font-bold text-slate-900">Escanear código de barras</h3>
                        <p id="escanerAyuda" class="text-[11px] text-slate-400"></p>
                    </div>
                    <button type="button" data-escaner="cerrar" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
                </div>
                <div style="position:relative;border-radius:12px;overflow:hidden;background:#000;">
                    <video id="escanerVideo" autoplay playsinline muted style="display:block;width:100%;max-height:60vh;object-fit:contain;background:#000;"></video>
                    <!-- Guía: dónde poner el código -->
                    <div style="position:absolute;left:12%;right:12%;top:35%;bottom:35%;border:2px solid rgba(255,255,255,.85);border-radius:10px;box-shadow:0 0 0 9999px rgba(0,0,0,.25);pointer-events:none;"></div>
                    <div style="position:absolute;left:14%;right:14%;top:50%;height:2px;background:#ef4444;box-shadow:0 0 8px #ef4444;pointer-events:none;"></div>
                </div>
                <p id="escanerEstado" class="text-xs text-slate-500">Iniciando cámara...</p>
                <div class="flex flex-wrap gap-2 justify-between items-center">
                    <label id="escanerSelectorCaja" class="hidden items-center gap-1.5 text-xs text-slate-500">
                        Cámara:
                        <select id="escanerSelector" class="p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none max-w-[220px]"></select>
                    </label>
                    <div class="flex gap-2 ml-auto">
                        <button type="button" data-escaner="foto" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">🖼️ Leer desde una foto</button>
                        <button type="button" data-escaner="cerrar" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-lg text-xs font-medium cursor-pointer">Cancelar</button>
                    </div>
                </div>
            </div>`;
        // Dentro de .app-main: ahí se aplican los estilos del tema (oscuro) y el de la X de cerrar
        (document.querySelector('.app-main') || document.body).appendChild(modal);
        modal.querySelectorAll('[data-escaner="cerrar"]').forEach(b => b.addEventListener('click', cerrar));
        modal.querySelector('[data-escaner="foto"]').addEventListener('click', leerDesdeFoto);
        modal.querySelector('#escanerSelector').addEventListener('change', e => elegirCamara(e.target.value));
    }

    function mostrarEstado(texto, error = false) {
        const p = document.getElementById('escanerEstado');
        p.textContent = texto;
        p.style.color = error ? '#dc2626' : '';
    }

    function teclado(evento) {
        if (evento.key !== 'Escape') return;
        evento.preventDefault();
        evento.stopImmediatePropagation(); // Esc cierra solo el escáner, no la ventana de atrás
        cerrar();
    }

    // ---------- Librería ----------

    function cargarLibreria() {
        if (window.ZXing) return Promise.resolve();
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = URL_LIBRERIA_ZXING;
            script.onload = () => window.ZXing ? resolve() : reject(new Error('Librería de lectura no disponible.'));
            script.onerror = () => reject(new Error('No se pudo cargar el lector de códigos. Revisa la conexión a internet.'));
            document.head.appendChild(script);
        });
    }

    function crearPistas() {
        const pistas = new Map();
        pistas.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [
            ZXing.BarcodeFormat.EAN_13, ZXing.BarcodeFormat.EAN_8,
            ZXing.BarcodeFormat.UPC_A, ZXing.BarcodeFormat.UPC_E,
            ZXing.BarcodeFormat.CODE_128, ZXing.BarcodeFormat.CODE_39
        ]);
        pistas.set(ZXing.DecodeHintType.TRY_HARDER, true);
        return pistas;
    }

    // ---------- Cámara en vivo ----------

    function leerCamaraGuardada() {
        try { return localStorage.getItem(CLAVE_CAMARA); } catch (e) { return null; }
    }

    function guardarCamara(id) {
        try { localStorage.setItem(CLAVE_CAMARA, id); } catch (e) { /* modo privado: no se recuerda */ }
    }

    async function iniciarEnVivo() {
        detener();
        const video = document.getElementById('escanerVideo');
        const restricciones = estado.deviceId
            ? { video: { deviceId: { exact: estado.deviceId } }, audio: false }
            : { video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false };

        try {
            estado.stream = await navigator.mediaDevices.getUserMedia(restricciones);
        } catch (e) {
            if (estado.deviceId && ['OverconstrainedError', 'NotFoundError', 'NotReadableError'].includes(e.name)) {
                estado.deviceId = null; // la cámara guardada ya no está conectada: se usa la predeterminada
                return iniciarEnVivo();
            }
            const mensaje = e.name === 'NotAllowedError'
                ? 'El navegador no tiene permiso para usar la cámara. Actívalo en el candado de la barra de direcciones.'
                : 'No se encontró una cámara disponible.';
            mostrarEstado('❌ ' + mensaje + ' También puedes usar "Leer desde una foto" o un lector USB.', true);
            return;
        }

        // Si se cerró mientras se pedía la cámara, se apaga enseguida
        if (document.getElementById('modalEscanerCodigos').classList.contains('hidden')) {
            detener();
            return;
        }

        video.srcObject = estado.stream;
        try { await video.play(); } catch (e) { /* autoplay ya lo inicia */ }
        estado.pistas = crearPistas();
        estado.lector = new ZXing.MultiFormatReader();
        mostrarEstado('Buscando un código de barras... Mantenlo quieto, dentro del recuadro y con buena luz.');
        actualizarCamaras();
        buscarEnVideo();
    }

    // Analiza un cuadro del video en un lienzo propio del tamaño actual del video.
    // (El lector de video de la librería guarda el tamaño del primer cuadro y deja de leer
    // si la cámara cambia de resolución al arrancar, algo habitual en webcams.)
    function leerCuadro(video) {
        const lienzo = estado.lienzo || (estado.lienzo = document.createElement('canvas'));
        if (lienzo.width !== video.videoWidth || lienzo.height !== video.videoHeight) {
            lienzo.width = video.videoWidth;
            lienzo.height = video.videoHeight;
        }
        lienzo.getContext('2d', { willReadFrequently: true }).drawImage(video, 0, 0, lienzo.width, lienzo.height);
        const imagen = new ZXing.BinaryBitmap(new ZXing.HybridBinarizer(new ZXing.HTMLCanvasElementLuminanceSource(lienzo)));
        return estado.lector.decode(imagen, estado.pistas); // lanza NotFoundException si no hay código
    }

    function buscarEnVideo() {
        if (!estado.lector || estado.leido) return;
        const video = document.getElementById('escanerVideo');
        if (video.readyState >= 2 && video.videoWidth > 0) {
            try {
                const resultado = leerCuadro(video);
                if (resultado) {
                    entregar(resultado.getText());
                    return;
                }
            } catch (e) {
                // Normal: en este cuadro no se encontró un código
            }
        }
        estado.temporizador = setTimeout(buscarEnVideo, MS_ENTRE_LECTURAS);
    }

    async function actualizarCamaras() {
        try {
            const camaras = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'videoinput');
            const caja = document.getElementById('escanerSelectorCaja');
            const selector = document.getElementById('escanerSelector');
            caja.classList.toggle('hidden', camaras.length < 2);
            caja.classList.toggle('flex', camaras.length >= 2);
            const actual = estado.stream?.getVideoTracks()[0]?.getSettings().deviceId;
            selector.replaceChildren(...camaras.map((c, i) => {
                const opcion = document.createElement('option');
                opcion.value = c.deviceId;
                opcion.textContent = c.label || `Cámara ${i + 1}`;
                opcion.selected = c.deviceId === actual;
                return opcion;
            }));
        } catch (e) { /* sin lista de cámaras: se usa la predeterminada */ }
    }

    function elegirCamara(id) {
        estado.deviceId = id;
        guardarCamara(id);
        iniciarEnVivo();
    }

    // ---------- Desde una foto (en el celular abre la cámara nativa) ----------

    function leerDesdeFoto() {
        const entrada = document.createElement('input');
        entrada.type = 'file';
        entrada.accept = 'image/*';
        entrada.setAttribute('capture', 'environment');
        entrada.addEventListener('change', async () => {
            const archivo = entrada.files[0];
            if (!archivo) return;
            mostrarEstado('Leyendo la foto...');
            const url = URL.createObjectURL(archivo);
            try {
                await cargarLibreria();
                const resultado = await new ZXing.BrowserMultiFormatReader(crearPistas()).decodeFromImageUrl(url);
                entregar(resultado.getText());
            } catch (e) {
                mostrarEstado('❌ No se encontró un código de barras en la foto. Tómala más cerca, recta y con buena luz.', true);
            } finally {
                URL.revokeObjectURL(url);
            }
        });
        entrada.click();
    }

    // ---------- Abrir / cerrar ----------

    function detener() {
        clearTimeout(estado.temporizador);
        estado.temporizador = null;
        estado.lector = null;
        if (estado.stream) {
            estado.stream.getTracks().forEach(pista => pista.stop()); // apaga la cámara
            estado.stream = null;
        }
        const video = document.getElementById('escanerVideo');
        if (video) video.srcObject = null;
    }

    function entregar(texto) {
        if (estado.leido) return;
        estado.leido = true;
        const alLeer = estado.opciones?.alLeer;
        cerrar();
        if (navigator.vibrate) navigator.vibrate(80);
        const codigo = String(texto || '').trim();
        if (codigo && typeof alLeer === 'function') alLeer(codigo);
    }

    async function abrir(opciones = {}) {
        crearVentana();
        estado.opciones = opciones;
        estado.leido = false;
        document.getElementById('escanerTitulo').textContent = opciones.titulo || 'Escanear código de barras';
        document.getElementById('escanerAyuda').textContent = opciones.ayuda || 'Acerca el código de barras a la cámara. Se lee solo, sin pulsar nada.';
        const modal = document.getElementById('modalEscanerCodigos');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.addEventListener('keydown', teclado, true);
        mostrarEstado('Iniciando cámara...');

        try {
            await cargarLibreria();
        } catch (e) {
            mostrarEstado('❌ ' + e.message, true);
            return;
        }

        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            mostrarEstado('La cámara en vivo necesita HTTPS. Usa "Leer desde una foto": en el celular abre la cámara.');
            return;
        }
        estado.deviceId = leerCamaraGuardada();
        iniciarEnVivo();
    }

    function cerrar() {
        detener();
        document.removeEventListener('keydown', teclado, true);
        const modal = document.getElementById('modalEscanerCodigos');
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }

    window.EscanerCodigos = { abrir, cerrar };
})();
