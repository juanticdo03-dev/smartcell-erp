<?php
require_once '../includes/header.php';

if (currentUserIsWorker()) {
    http_response_code(403);
    exit('No tienes permisos para acceder a Reparaciones.');
}
?>

<div class="max-w-6xl mx-auto space-y-5">
    <!-- Encabezado -->
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">REPARACIONES</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Reparaciones de Dispositivos</h1>
            <p class="text-xs text-slate-500 mt-0.5">Registro de dispositivos en reparación y control de evidencias.</p>
        </div>
        <div class="flex gap-2">
            <button onclick="window.print()" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer">
                Exportar PDF
            </button>
            <button type="button" data-reparacion-rapida class="px-4 py-2.5 bg-white border border-indigo-200 text-indigo-700 rounded-xl text-xs font-bold hover:bg-indigo-50 transition-colors cursor-pointer">
                Reparación rápida
            </button>
            <button type="button" onclick="abrirModalReparacion()" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
                Nuevo servicio
            </button>
        </div>
    </div>

    <!-- Escanear comprobante: la pistola lectora escribe el código y presiona Enter -->
    <div class="bg-white rounded-2xl p-5 border border-slate-100 shadow-xs">
        <label for="escanerComprobante" class="block text-[11px] font-semibold text-slate-600 mb-1">Escanear comprobante</label>
        <div class="flex flex-col sm:flex-row gap-2">
            <input type="text" id="escanerComprobante" autocomplete="off" placeholder="Escanea el código de barras del comprobante o escribe el código (ej. REP-320834) y presiona Enter" class="flex-1 p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
            <button type="button" onclick="buscarOrdenPorCodigo(document.getElementById('escanerComprobante').value)" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer">
                Buscar orden
            </button>
            <button type="button" onclick="escanearComprobanteConCamara()" title="Leer el código de barras del comprobante con la cámara" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer whitespace-nowrap">
                📷 Escanear con cámara
            </button>
        </div>
        <p class="text-[10px] text-slate-400 mt-1">Muestra los datos del cliente y del equipo sin buscarlos en la lista. Sirve el comprobante del cliente o la etiqueta del técnico.</p>
        <!-- Escáner con la cámara: ventana y lógica compartidas con Productos -->
        <script src="../assets/js/escaner-codigos.js?v=20261113b"></script>
        <!-- Técnicos por orden: columna "Técnico" y ventana para asignar, cambiar y quitar -->
        <script src="../assets/js/reparacion_tecnicos.js?v=20261119"></script>
    </div>

    <!-- Barra de Filtros -->
    <div class="bg-white rounded-2xl p-5 border border-slate-100 shadow-xs space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Código de reparación</label>
                <input type="text" id="filtroRepCodigo" oninput="filtrarReparaciones()" placeholder="Buscar por código..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Estado</label>
                <select id="filtroRepEstado" onchange="filtrarReparaciones()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                    <option value="">Todos</option>
                    <option value="recibido">Recibido</option>
                    <option value="en_reparacion">En Reparación</option>
                    <option value="en_observacion">En Observación</option>
                    <option value="listo">Listo para entrega</option>
                    <option value="reparado">Reparado</option>
                    <option value="entregado">Entregado</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Desde</label>
                <input type="date" id="filtroRepDesde" onchange="filtrarReparaciones()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Hasta</label>
                <input type="date" id="filtroRepHasta" onchange="filtrarReparaciones()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Cliente (Nombre o DNI)</label>
                <input type="text" id="filtroRepCliente" oninput="filtrarReparaciones()" placeholder="Escribe el DNI o nombre del cliente..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
            </div>
        </div>
    </div>

    <!-- Métricas -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">REPARACIONES</span>
            <h3 id="resumenRepTotal" class="text-3xl font-extrabold text-slate-900 mt-1">0</h3>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">EN ESTA PÁGINA</span>
            <h3 id="resumenRepPagina" class="text-3xl font-extrabold text-indigo-600 mt-1">0</h3>
            <p class="text-[11px] text-slate-400 mt-0.5">Total global de registros</p>
        </div>
    </div>

    <!-- Tabla -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden">
        <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                <tr>
                    <th class="p-4">Código</th>
                    <th class="p-4">Cliente / DNI</th>
                    <th class="p-4">Equipo</th>
                    <th class="p-4">Estado</th>
                    <th class="p-4">Técnico</th>
                    <th class="p-4">Evidencias</th>
                    <th class="p-4 text-right">Total</th>
                    <th class="p-4 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody id="listaReparaciones" class="divide-y divide-slate-100 text-slate-700">
                <tr><td colspan="8" class="py-12 text-center text-slate-400">Cargando órdenes de reparación...</td></tr>
            </tbody>
        </table>

        <div class="p-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center text-[11px] text-slate-500 gap-2">
            <span id="infoPaginacionRep">Mostrando 0 de 0</span>
            <div class="flex items-center gap-1 font-semibold">
                <button class="px-2.5 py-1 rounded border border-slate-200 text-slate-400 cursor-not-allowed">Anterior</button>
                <span class="px-2 py-1 text-slate-700">Página 1/1</span>
                <button class="px-2.5 py-1 rounded border border-slate-200 text-slate-400 cursor-not-allowed">Siguiente</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Registrar Reparación -->
<div id="modalReparacion" class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-xl border border-slate-100 max-h-[92vh] overflow-y-auto">
        <div class="flex justify-between items-center pb-3 border-b border-slate-100 mb-4">
            <div>
                <h3 class="text-base font-bold text-slate-900">Ingreso de Dispositivo al Taller</h3>
                <p class="text-xs text-slate-400">Selecciona las fallas detectadas y agrega notas técnicas</p>
            </div>
            <button type="button" onclick="cerrarModalReparacion()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <form id="formCrearReparacion" class="space-y-4" enctype="multipart/form-data">
            <input type="hidden" id="repFailureTypeHidden" name="failure_type" value="Otro">

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Cliente *</label>
                <select id="repCliente" name="client_id" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none" required>
                    <option value="">Cargando clientes...</option>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tipo de Dispositivo</label>
                    <select id="repTipo" name="device_type" onchange="alCambiarTipoDispositivo(this.value)" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none font-semibold text-indigo-700">
                        <option value="Celular">📱 Celular (Smartphone)</option>
                        <option value="Tablet">📲 Tablet</option>
                        <option value="Laptop">💻 Laptop / Portátil</option>
                        <option value="Computadora">🖥️ Computadora (PC de Escritorio)</option>
                        <option value="Otros">🔌 Otros Equipos</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Técnico Responsable</label>
                    <select id="repTecnico" name="technician_id" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
                        <option value="">Sin asignar</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="relative">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Modelo / Dispositivo *</label>
                    <div class="relative">
                        <input type="text" id="repModelo" name="device_description" autocomplete="off"
                            class="w-full p-2.5 pr-8 border border-slate-200 rounded-xl text-xs outline-none focus:ring-2 focus:ring-indigo-500 bg-white"
                            placeholder="Buscar en catálogo o escribir libremente..." required>
                        <button type="button" id="btnToggleCatalogo" tabindex="-1"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 focus:outline-none">
                            <svg class="w-4 h-4 transition-transform duration-200" id="iconToggleCatalogo" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                    </div>
                    <!-- Desplegable flotante de catálogo de equipos -->
                    <div id="dropCatalogoModelos"
                        class="hidden absolute left-0 right-0 top-full mt-1 bg-white border border-slate-200 rounded-xl shadow-xl z-50 max-h-60 overflow-y-auto divide-y divide-slate-100">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Bloqueo del equipo</label>
                    <div class="flex gap-2">
                        <select id="repBloqueoTipo" onchange="cambiarTipoBloqueo()" class="shrink-0 w-[42%] p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
                            <option value="">Sin bloqueo</option>
                            <option value="PIN">PIN</option>
                            <option value="Patrón">Patrón</option>
                            <option value="Clave">Contraseña</option>
                        </select>
                        <input type="text" id="repBloqueoValor" oninput="actualizarBloqueo()" disabled class="flex-1 min-w-0 p-2.5 border border-slate-200 rounded-xl text-xs outline-none" placeholder="No necesita clave">
                    </div>
                    <!-- Patrón: se marcan los puntos en orden (1 arriba a la izquierda ... 9 abajo a la derecha) -->
                    <div id="repPatron" class="hidden items-center gap-3 mt-2">
                        <div id="repPatronPuntos" style="display:grid;grid-template-columns:repeat(3,30px);gap:6px;"></div>
                        <div class="text-[10px] text-slate-400 leading-relaxed">
                            Toca los puntos en el orden del patrón.<br>
                            <button type="button" onclick="borrarPatron()" class="mt-1 px-2 py-1 border border-slate-200 rounded-lg text-[10px] font-bold cursor-pointer">Borrar</button>
                        </div>
                    </div>
                    <!-- Valor que se guarda (mismo campo de siempre): "PIN: 1234", "Patrón: 1-5-9-6" o "Clave: ..." -->
                    <input type="hidden" id="repBloqueo" name="device_lock" value="">
                </div>
                <script>
// =====================================================
// BLOQUEO DEL EQUIPO: Sin bloqueo / PIN / Patrón / Contraseña
// Se guarda en el mismo campo device_lock como texto: "PIN: 1234", "Patrón: 1-5-9-6" o "Clave: ...".
// =====================================================

let patronBloqueo = [];

function cambiarTipoBloqueo() {
    const tipo = document.getElementById('repBloqueoTipo').value;
    const valor = document.getElementById('repBloqueoValor');
    const patron = document.getElementById('repPatron');
    const placeholders = { '': 'No necesita clave', 'PIN': 'Ej. 1234', 'Patrón': 'Marca los puntos abajo', 'Clave': 'Ej. clave de Windows o de la cuenta' };

    valor.value = '';
    valor.disabled = tipo === '' || tipo === 'Patrón';
    valor.readOnly = tipo === 'Patrón';
    valor.inputMode = tipo === 'PIN' ? 'numeric' : 'text';
    valor.placeholder = placeholders[tipo];
    patronBloqueo = [];
    patron.classList.toggle('hidden', tipo !== 'Patrón');
    patron.classList.toggle('flex', tipo === 'Patrón');
    if (tipo === 'Patrón') dibujarPuntosPatron();
    if (tipo === 'PIN' || tipo === 'Clave') valor.focus();
    actualizarBloqueo();
}

function actualizarBloqueo() {
    const tipo = document.getElementById('repBloqueoTipo').value;
    const campo = document.getElementById('repBloqueoValor');
    if (tipo === 'PIN') campo.value = campo.value.replace(/\D/g, '').slice(0, 16); // solo números
    if (tipo === 'Patrón') campo.value = patronBloqueo.join(' → ');
    const valor = tipo === 'Patrón' ? patronBloqueo.join('-') : campo.value.trim();
    document.getElementById('repBloqueo').value = tipo && valor ? `${tipo}: ${valor}` : '';
}

function dibujarPuntosPatron() {
    const contenedor = document.getElementById('repPatronPuntos');
    contenedor.replaceChildren();
    for (let n = 1; n <= 9; n++) {
        const marcado = patronBloqueo.includes(n);
        const punto = document.createElement('button');
        punto.type = 'button';
        punto.textContent = String(n); // número de posición, el mismo que se guarda: 1 arriba a la izquierda ... 9 abajo a la derecha
        punto.title = `Punto ${n}`;
        // Con !important: los estilos globales de los botones pisan el color de fondo
        const estilos = {
            width: '30px', height: '30px', 'min-height': '30px', padding: '0', 'border-radius': '999px',
            'font-size': '11px', 'font-weight': '800', cursor: 'pointer',
            background: marcado ? '#4f46e5' : 'transparent',
            border: marcado ? '2px solid #4f46e5' : '2px solid #64748b',
            color: marcado ? '#ffffff' : '#94a3b8'
        };
        Object.entries(estilos).forEach(([prop, valor]) => punto.style.setProperty(prop, valor, 'important'));
        punto.addEventListener('click', () => {
            if (patronBloqueo.includes(n)) return; // un punto se usa una sola vez
            patronBloqueo.push(n);
            dibujarPuntosPatron();
            actualizarBloqueo();
        });
        contenedor.appendChild(punto);
    }
}

function borrarPatron() {
    patronBloqueo = [];
    dibujarPuntosPatron();
    actualizarBloqueo();
}

// Al cerrar o guardar el formulario, el bloqueo vuelve a "Sin bloqueo"
document.getElementById('formCrearReparacion')?.addEventListener('reset', () => setTimeout(cambiarTipoBloqueo, 0));
                </script>
            </div>

            <!-- Checkboxes Dinámicos de Fallas -->
            <div class="bg-slate-50/90 p-4 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-bold text-slate-800">
                        Diagnóstico Inicial — Marque las fallas detectadas
                    </label>
                    <span id="labelTipoDispositivo" class="text-[10px] font-bold text-indigo-600 uppercase bg-indigo-50 px-2 py-0.5 rounded-md">Celular</span>
                </div>

                <div id="gridFallasDispositivo" class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs"></div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Observación adicional o detalles del cliente *</label>
                    <textarea id="repFalla" name="fault_description" rows="2" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500" placeholder="Añade golpes específicos, si ingresa sin cargador, si viene con chip, etc..." required></textarea>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tipo de trabajo</label>
                    <select id="repTrabajo" name="work_type" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
                        <option value="">Por definir</option>
                        <option value="Diagnostico">🔎 Diagnóstico</option>
                        <option value="Cambio de pantalla">📱 Cambio de pantalla</option>
                        <option value="Cambio de bateria">🔋 Cambio de batería</option>
                        <option value="Cambio de conector de carga">🔌 Cambio de conector de carga</option>
                        <option value="Reparacion de placa">🧩 Reparación de placa</option>
                        <option value="Software / Formateo">💻 Software / Formateo</option>
                        <option value="Limpieza / Mantenimiento">🧹 Limpieza / Mantenimiento</option>
                        <option value="Recuperacion de datos">💾 Recuperación de datos</option>
                        <option value="Otro">🛠️ Otro</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Detalle del trabajo</label>
                    <textarea id="repNotas" name="repair_notes" rows="2" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs outline-none" placeholder="Ej. Se reemplazó módulo y se realizaron pruebas..."></textarea>
                </div>
            </div>

            <!-- Evidencias Multimedia -->
            <div class="p-3.5 bg-slate-50 border border-slate-200/80 rounded-xl space-y-1.5">
                <label class="block text-xs font-bold text-slate-700">Evidencias Multimedia (Fotos / Videos)</label>
                <input type="file" id="repEvidencias" name="evidencias[]" multiple accept="image/*,video/*" class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer">
                <p class="text-[10px] text-slate-400">Formatos permitidos: JPG, PNG, WEBP, MP4, WEBM.</p>
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <button type="button" onclick="tomarFotosAntes()" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">
                        📷 Tomar foto con la cámara
                    </button>
                    <button type="button" onclick="fotosAntesCelular()" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">
                        📱 Usar celular
                    </button>
                    <span class="text-[10px] text-slate-400">Se guardan como evidencia de <strong>Antes</strong> (equipo recibido).</span>
                </div>
                <div id="repFotosCamara" class="flex flex-wrap gap-2"></div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Presupuesto Acordado (S/)</label>
                    <input type="number" step="0.01" id="repTotal" name="total_amount" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs outline-none font-bold" value="0.00">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Adelanto (S/)</label>
                    <input type="number" step="0.01" id="repAdelanto" name="advance_amount" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs outline-none text-emerald-600 font-bold" value="0.00">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
                <button type="button" onclick="cerrarModalReparacion()" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" id="btnSubmitReparacion" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold transition-colors cursor-pointer">Registrar Orden</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Galería -->
<div id="modalGaleria" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-3xl w-full p-6 shadow-2xl border border-slate-100 max-h-[85vh] overflow-y-auto">
        <div class="flex justify-between items-center pb-3 border-b border-slate-100 mb-4">
            <h3 class="text-base font-bold text-slate-900">Evidencias Adjuntas</h3>
            <button type="button" onclick="document.getElementById('modalGaleria').classList.add('hidden')" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>
        <div id="galeriaContenido" class="grid grid-cols-1 sm:grid-cols-2 gap-4"></div>
    </div>
</div>

<!-- Ventana de cámara: fotos de evidencia con la cámara del equipo (webcam, celular o tablet) -->
<!-- Ventana de cámara: fotos de evidencia con la cámara del equipo (webcam, celular o tablet).
     z-index con !important: los estilos globales fuerzan 1040 en las ventanas y app.js pone las alertas
     (como "Actualizar servicio") en 999999, así que la cámara debe ir por encima de ese valor. -->
<div id="modalCamara" class="fixed inset-0 bg-slate-900/90 hidden items-center justify-center p-2 sm:p-6" style="z-index: 1000000 !important;">
    <div class="bg-white rounded-2xl w-full max-w-5xl max-h-full overflow-y-auto p-3 sm:p-5 shadow-2xl border border-slate-100 flex flex-col gap-3">
        <div class="flex justify-between items-start gap-3">
            <div>
                <h3 id="camaraTitulo" class="text-base font-bold text-slate-900">Tomar foto</h3>
                <p class="text-[11px] text-slate-400">Atajos: <strong>Espacio</strong> toma la foto · <strong>Esc</strong> cierra</p>
            </div>
            <button type="button" onclick="cerrarCamara()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <!-- El visor se mueve a la ventana flotante y vuelve aquí al cerrarla -->
        <div id="camaraHuecoVisor">
            <div id="camaraVisor" style="position:relative;border-radius:12px;overflow:hidden;background:#000;">
                <video id="camaraVideo" autoplay playsinline muted style="display:block;width:100%;max-height:68vh;object-fit:contain;background:#000;"></video>
                <div id="camaraFlash" style="position:absolute;inset:0;background:#fff;opacity:0;pointer-events:none;transition:opacity .15s;"></div>
                <div id="camaraCuenta" style="position:absolute;inset:0;display:none;align-items:center;justify-content:center;font:800 120px/1 system-ui,sans-serif;color:#fff;text-shadow:0 4px 24px rgba(0,0,0,.7);pointer-events:none;"></div>
            </div>
            <div id="camaraAvisoFlotante" class="hidden rounded-xl border border-dashed border-slate-300 p-8 text-center text-xs text-slate-500">
                La cámara se está mostrando en la <strong>ventana flotante</strong>. Puedes tomar las fotos desde ahí o con los botones de abajo.
            </div>
        </div>

        <p id="camaraEstado" class="text-xs text-slate-500">Iniciando cámara...</p>

        <div class="flex flex-wrap gap-2 justify-center items-center">
            <label id="camaraSelectorCaja" class="hidden items-center gap-1.5 text-xs text-slate-500">
                Cámara:
                <select id="camaraSelector" onchange="elegirCamara(this.value)" class="p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none max-w-[220px]"></select>
            </label>
            <button type="button" id="btnCambiarCamara" onclick="cambiarCamara()" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">🔄 Cambiar cámara</button>
            <button type="button" id="btnTemporizador" onclick="alternarTemporizador()" aria-pressed="false" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">⏱ Temporizador: no</button>
            <button type="button" id="btnVentanaFlotante" onclick="abrirVentanaFlotante()" class="hidden px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">🗗 Ventana flotante</button>
            <button type="button" id="btnDisparar" onclick="pedirFoto()" class="bg-[#4f46e5] text-white rounded-xl font-bold cursor-pointer" style="font-size:15px !important;padding:14px 32px !important;min-height:50px !important;background:#4f46e5 !important;border-color:#6366f1 !important;color:#fff !important;">📸 Tomar foto</button>
        </div>

        <div id="camaraMiniaturas" class="flex flex-wrap gap-2"></div>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" onclick="cerrarCamara()" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-lg text-xs font-medium cursor-pointer">Cancelar</button>
            <button type="button" id="btnCamaraListo" onclick="terminarCamara()" class="px-4 py-2 bg-[#4f46e5] text-white rounded-lg text-xs font-bold cursor-pointer">Usar fotos (0)</button>
        </div>
    </div>
</div>

<!-- Ventana "Usar celular": QR para enviar fotos desde el celular del taller.
     z-index por encima de 999999, que es el que app.js pone a las alertas como "Actualizar servicio". -->
<div id="modalCelular" class="fixed inset-0 bg-slate-900/90 hidden items-center justify-center p-2 sm:p-6" style="z-index: 1000000 !important;">
    <div class="bg-white rounded-2xl w-full max-w-3xl max-h-full overflow-y-auto p-4 sm:p-6 shadow-2xl border border-slate-100 flex flex-col gap-4">
        <div class="flex justify-between items-start gap-3">
            <div>
                <h3 id="celularTitulo" class="text-base font-bold text-slate-900">Usar celular</h3>
                <p class="text-[11px] text-slate-400">Escanea el código con la cámara del celular. Las fotos aparecen aquí en unos segundos.</p>
            </div>
            <button type="button" onclick="cerrarCelular()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <!-- Colores fijos: el tema oscuro aclara el texto y lo dejaba ilegible sobre el fondo amarillo -->
        <div id="celularAvisoLocal" class="hidden rounded-xl border p-3 text-xs leading-relaxed" style="background:#fef3c7 !important;border-color:#f59e0b !important;color:#78350f !important;"></div>

        <div class="flex flex-col sm:flex-row gap-5 items-center sm:items-start">
            <div class="flex flex-col items-center gap-2 shrink-0">
                <div id="celularQr" class="w-[240px] h-[240px] rounded-xl border border-slate-200 bg-white flex items-center justify-center text-xs text-slate-400">Generando código...</div>
                <span id="celularTiempo" class="text-[11px] text-slate-500"></span>
                <button type="button" id="btnNuevoQr" onclick="generarQrCelular()" style="display:none !important;" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">🔄 Generar nuevo QR</button>
            </div>
            <div class="flex-1 min-w-0 w-full space-y-3">
                <ol class="text-xs text-slate-600 space-y-1.5 list-decimal pl-4">
                    <li>Abre la <strong>cámara del celular</strong> y apunta al código.</li>
                    <li>Toca el enlace que aparece y pulsa <strong>"📸 Tomar foto"</strong>.</li>
                    <li>Cuando estén todas, pulsa <strong>"Usar fotos"</strong> aquí.</li>
                </ol>
                <p class="text-[11px] text-slate-400 break-all">Enlace: <span id="celularEnlace"></span></p>
                <p id="celularEstado" class="text-xs font-semibold text-slate-600">Esperando fotos del celular...</p>
                <div id="celularMiniaturas" class="flex flex-wrap gap-2"></div>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" onclick="cerrarCelular()" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-lg text-xs font-medium cursor-pointer">Cancelar</button>
            <button type="button" id="btnCelularListo" onclick="terminarCelular()" class="px-4 py-2 bg-[#4f46e5] text-white rounded-lg text-xs font-bold cursor-pointer">Usar fotos (0)</button>
        </div>
    </div>
</div>

<script>
let todasReparaciones = [];
let mapaClientesDni = {};

const catalogoFallas = {
    'Celular': [
        '📱 Pantalla rota / Sin imagen / Táctil dañado',
        '🔌 Pin de carga sulfatado o roto / No carga',
        '🔋 Batería no retiene carga o hinchada',
        '💧 Daño por humedad / Mojado',
        '🔊 Altavoz sin audio / Micrófono sordo',
        '📷 Cámara rota / Sin enfoque / Vidrio roto',
        '⚙️ En bucle (Bootloop) / Bloqueo de cuenta',
        '📶 Sin señal / No lee SIM / Falla de baseband'
    ],
    'Tablet': [
        '📲 Pantalla / Vidrio táctil trizado',
        '🔌 Entrada de carga con falso contacto',
        '🔋 Se apaga repentinamente / Batería baja rápido',
        '💧 Equipo con sulfato por líquidos',
        '🔊 No se escucha audio o multimedia',
        '⚙️ Bloqueada por cuenta Google / FRP / Lenta',
        '🔘 Botón Power o Volumen hundido'
    ],
    'Laptop': [
        '💻 Pantalla rota / Líneas en pantalla / Parpadeo',
        '🔌 Conector Jack de carga roto / No enciende',
        '⌨️ Teclado descompuesto / Teclas que se repiten',
        '🔋 Batería no retiene carga sin cargador',
        '🧊 Sobrecalentamiento / Ventilador ruidoso (Pasta térmica)',
        '💾 Disco dañado / Lenta / Pantallazos azules (BSOD)',
        '🌐 Tarjeta Wi-Fi no conecta / Bluetooth inoperativo',
        '⚙️ Formateo y reinstalación de Windows / Antivirus'
    ],
    'Computadora': [
        '🖥️ Enciende pero no da video en monitor',
        '🔌 Fuente de poder dañada / No enciende',
        '🧊 Mantenimiento preventivo / Limpieza y pasta térmica',
        '💾 Error de disco duro / Sistema no arranca',
        '🎮 Falla en tarjeta de video dedicada / Gráficos con rayas',
        '🔊 Salida de audio frontal o posterior inoperativa',
        '⚙️ Optimización, formateo y activación de sistema'
    ],
    'Otros': [
        '🔌 No enciende / Cortocircuito de placa',
        '💧 Daño por sulfatación / Entrada de agua',
        '🔊 Problema de sonido o altavoz',
        '⚙️ Revisión y diagnóstico general'
    ]
};

const statusLabels = {
    'recibido': 'Recibido',
    'en_reparacion': 'En Reparación',
    'en_observacion': 'En Observación',
    'listo': 'Listo para entrega',
    'reparado': 'Reparado',
    'entregado': 'Entregado'
};

function abrirModalReparacion() {
    document.getElementById('modalReparacion').classList.remove('hidden');
    // Sugerencias de modelo limitadas al Tipo elegido (y limpieza si quedó un modelo de otra categoría)
    alCambiarTipoDispositivo(document.getElementById('repTipo').value);
}

function cerrarModalReparacion() {
    document.getElementById('modalReparacion').classList.add('hidden');
    document.getElementById('formCrearReparacion').reset();
    document.getElementById('repFailureTypeHidden').value = 'Otro';
    renderizarFallasPorDispositivo('Celular');
    ocultarDesplegableCatalogo();
    fotosAntes = [];
    renderMiniaturasFotos('repFotosCamara', fotosAntes);
}

function mapearFallaABackend(textoFalla) {
    if (!textoFalla) return 'Otro';
    const t = textoFalla.toLowerCase();
    if (t.includes('enciende')) return 'No enciende';
    if (t.includes('pantalla') || t.includes('vidrio') || t.includes('táctil')) return 'Pantalla rota';
    if (t.includes('carga') || t.includes('pin') || t.includes('jack')) return 'No carga';
    if (t.includes('batería') || t.includes('bateria')) return 'Bateria';
    if (t.includes('cámara') || t.includes('camara')) return 'Camara';
    if (t.includes('audio') || t.includes('altavoz') || t.includes('micrófono') || t.includes('microfono') || t.includes('sonido')) return 'Audio / Microfono';
    if (t.includes('software') || t.includes('bloqueo') || t.includes('bucle') || t.includes('formateo') || t.includes('windows')) return 'Software';
    if (t.includes('sobrecalentamiento') || t.includes('térmica') || t.includes('termica') || t.includes('ventilador')) return 'Sobrecalentamiento';
    if (t.includes('red') || t.includes('wi-fi') || t.includes('wifi') || t.includes('señal') || t.includes('sim')) return 'Problema de red';
    if (t.includes('humedad') || t.includes('mojado') || t.includes('sulfato') || t.includes('líquido') || t.includes('liquido') || t.includes('agua')) return 'Humedad / Liquido';
    return 'Otro';
}

function renderizarFallasPorDispositivo(tipo) {
    const contenedor = document.getElementById('gridFallasDispositivo');
    const labelTipo = document.getElementById('labelTipoDispositivo');
    labelTipo.textContent = tipo;

    const lista = catalogoFallas[tipo] || catalogoFallas['Otros'];

    contenedor.innerHTML = lista.map(falla => `
        <label class="flex items-center gap-2 p-2 rounded-xl bg-white border border-slate-200/70 hover:border-indigo-400 cursor-pointer transition select-none">
            <input type="checkbox" value="${falla}" onchange="actualizarTextoFalla()" class="chk-falla rounded text-indigo-600 focus:ring-indigo-500 w-4 h-4 cursor-pointer">
            <span class="text-[11px] text-slate-700 font-medium leading-tight">${falla}</span>
        </label>
    `).join('');

    actualizarTextoFalla();
    filtrarYMostrarCatalogoModelos(document.getElementById('repModelo')?.value || '');
}

function actualizarTextoFalla() {
    const checks = Array.from(document.querySelectorAll('.chk-falla:checked')).map(c => c.value);
    const textarea = document.getElementById('repFalla');
    const hiddenFailure = document.getElementById('repFailureTypeHidden');

    let contenidoPrevio = textarea.value;
    const splitIndex = contenidoPrevio.indexOf(' | Detalle: ');
    let notasManuales = '';

    if (splitIndex !== -1) {
        notasManuales = contenidoPrevio.substring(splitIndex + 12);
    } else if (!checks.some(f => contenidoPrevio.includes(f))) {
        notasManuales = contenidoPrevio;
    }

    if (checks.length > 0) {
        textarea.value = checks.join(', ') + (notasManuales.trim() ? ` | Detalle: ${notasManuales.trim()}` : '');
        hiddenFailure.value = mapearFallaABackend(checks[0]);
    } else {
        textarea.value = notasManuales.trim();
        hiddenFailure.value = 'Otro';
    }
}

// =====================================================
// CATÁLOGO DE EQUIPOS (COMBOBOX BUSCABLE)
// =====================================================
let catalogoEquiposGlobal = [];

async function cargarCatalogoEquipos() {
    try {
        const res = await fetch('../api/catalogo_equipos.php?resource=modelos&activos=1');
        const json = await res.json();
        if (json.status === 'ok') {
            catalogoEquiposGlobal = json.data || [];
        }
    } catch (e) {
        console.warn('No se pudo cargar el catálogo de equipos:', e);
    }
}

function normalizarTextoBusqueda(str) {
    return String(str || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

// -----------------------------------------------------
// TIPO DE EQUIPO -> CATEGORÍA DEL CATÁLOGO
// Se comparan sin mayúsculas, tildes, espacios ni signos, y se aceptan los
// nombres habituales de cada tipo (Tablet/Tableta, Laptop/Portátil/Notebook...).
// -----------------------------------------------------
const GRUPOS_CATEGORIA_EQUIPO = {
    celular: ['celular', 'celulares', 'smartphone', 'smartphones', 'telefono', 'telefonos', 'movil', 'moviles'],
    tablet: ['tablet', 'tablets', 'tableta', 'tabletas'],
    laptop: ['laptop', 'laptops', 'portatil', 'portatiles', 'notebook', 'notebooks'],
    computadora: ['computadora', 'computadoras', 'computador', 'pc', 'pcs', 'desktop', 'escritorio'],
    otros: ['otros', 'otro', 'otras', 'otra', 'accesorio', 'accesorios']
};

function normalizarCategoriaEquipo(valor) {
    return String(valor ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '');
}

/** Grupo del tipo elegido (o de la categoría del catálogo). Vacío si no hay texto. */
function grupoCategoriaEquipo(valor) {
    const normalizado = normalizarCategoriaEquipo(valor);
    if (!normalizado) return '';
    for (const [grupo, alias] of Object.entries(GRUPOS_CATEGORIA_EQUIPO)) {
        if (alias.includes(normalizado)) return grupo;
        if (normalizado.length >= 3 && alias.some(a => normalizado.startsWith(a) || a.startsWith(normalizado))) {
            return grupo;
        }
    }
    return 'otros'; // categorías nuevas sin tipo propio se agrupan con "Otros"
}

/** ¿El modelo del catálogo pertenece al tipo de equipo elegido? */
function modeloCoincideConTipo(item, tipo) {
    const grupoTipo = grupoCategoriaEquipo(tipo);
    if (!grupoTipo) return true;
    return grupoCategoriaEquipo(item?.category || '') === grupoTipo;
}

/** Textos normalizados con los que se reconoce un modelo del catálogo. */
function valoresModeloEquipo(item) {
    const marca = normalizarTextoBusqueda(item?.brand || '');
    const modelo = normalizarTextoBusqueda(item?.name || '');
    return [modelo, `${marca} ${modelo}`.trim()].filter(Boolean);
}

/**
 * Si el texto del campo Modelo es un modelo del catálogo de OTRA categoría, se limpia
 * para no mezclar equipos (ej. cambiar de Celular a Laptop). El texto libre que no
 * está en el catálogo se conserva, porque puede ser un equipo nuevo sin registrar.
 */
function limpiarModeloDeOtraCategoria(tipo, input, catalogo) {
    if (!input) return false;
    const valor = normalizarTextoBusqueda(input.value);
    if (!valor) return false;

    const coincidencias = (catalogo || []).filter(item => valoresModeloEquipo(item).includes(valor));
    if (!coincidencias.length) return false;
    if (coincidencias.some(item => modeloCoincideConTipo(item, tipo))) return false;

    input.value = '';
    return true;
}

/** El selector Tipo cambió: fallas, limpieza del modelo de otra categoría y sugerencias. */
function alCambiarTipoDispositivo(tipo) {
    renderizarFallasPorDispositivo(tipo);
    const input = document.getElementById('repModelo');
    if (limpiarModeloDeOtraCategoria(tipo, input, catalogoEquiposGlobal)) {
        input.focus();
    }
    filtrarYMostrarCatalogoModelos(input?.value || '');
}

function filtrarYMostrarCatalogoModelos(filtroTexto = '') {
    const inputModelo = document.getElementById('repModelo');
    const dropdown = document.getElementById('dropCatalogoModelos');
    const selectTipo = document.getElementById('repTipo');
    if (!dropdown || !inputModelo) return;

    const tipoSeleccionado = selectTipo?.value || '';
    const termino = normalizarTextoBusqueda(filtroTexto);

    // 1) Solo los modelos de la categoría del tipo elegido
    const delTipo = catalogoEquiposGlobal.filter(item => modeloCoincideConTipo(item, tipoSeleccionado));

    // 2) Búsqueda por marca o modelo dentro de esa categoría
    let lista = delTipo;
    if (termino) {
        lista = delTipo.filter(item => {
            const nombre = normalizarTextoBusqueda(item.name || '');
            const completo = normalizarTextoBusqueda(`${item.brand || ''} ${item.name || ''}`);
            return nombre.includes(termino) || completo.includes(termino);
        });
    }

    if (lista.length === 0) {
        const sinModelosDelTipo = delTipo.length === 0;
        dropdown.innerHTML = `
            <div class="p-3 text-center text-xs text-slate-500 bg-slate-50">
                <span class="block font-medium text-slate-600">${sinModelosDelTipo
                    ? `Sin modelos de ${escapeHtml(tipoSeleccionado || 'este tipo')} en el catálogo`
                    : 'Sin coincidencias en catálogo'}</span>
                <span class="text-[11px] text-slate-400 italic">Puedes escribir el modelo libremente: se guardará el texto ingresado</span>
            </div>
        `;
    } else {
        dropdown.innerHTML = lista.slice(0, 50).map(item => {
            const marca = escapeHtml(item.brand || '');
            const modelo = escapeHtml(item.name || '');
            const categoria = escapeHtml(item.category || '');
            const valorCompleto = `${item.brand || ''} ${item.name || ''}`.trim();
            return `
                <div class="item-catalogo-equipo p-2.5 hover:bg-indigo-50/70 cursor-pointer flex items-center justify-between transition-colors select-none"
                     data-valor="${escapeHtml(valorCompleto)}">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-100 text-indigo-700 shrink-0">
                            ${marca}
                        </span>
                        <span class="text-xs font-semibold text-slate-800 truncate">
                            ${modelo}
                        </span>
                    </div>
                    <span class="text-[10px] text-slate-400 font-medium ml-2 shrink-0">
                        ${categoria}
                    </span>
                </div>
            `;
        }).join('');
    }

    dropdown.classList.remove('hidden');
    document.getElementById('iconToggleCatalogo')?.classList.add('rotate-180');
}

function ocultarDesplegableCatalogo() {
    const dropdown = document.getElementById('dropCatalogoModelos');
    if (dropdown) dropdown.classList.add('hidden');
    document.getElementById('iconToggleCatalogo')?.classList.remove('rotate-180');
}

function inicializarComboboxCatalogo() {
    const input = document.getElementById('repModelo');
    const dropdown = document.getElementById('dropCatalogoModelos');
    const btnToggle = document.getElementById('btnToggleCatalogo');
    if (!input || !dropdown) return;

    input.addEventListener('focus', () => {
        filtrarYMostrarCatalogoModelos(input.value);
    });

    input.addEventListener('input', () => {
        filtrarYMostrarCatalogoModelos(input.value);
    });

    btnToggle?.addEventListener('click', (e) => {
        e.stopPropagation();
        if (dropdown.classList.contains('hidden')) {
            input.focus();
            filtrarYMostrarCatalogoModelos(input.value);
        } else {
            ocultarDesplegableCatalogo();
        }
    });

    dropdown.addEventListener('click', (e) => {
        const item = e.target.closest('.item-catalogo-equipo');
        if (item) {
            const valor = item.getAttribute('data-valor');
            if (valor) {
                input.value = valor;
                ocultarDesplegableCatalogo();
                input.focus();
            }
        }
    });

    document.addEventListener('click', (e) => {
        if (!input.contains(e.target) && !dropdown.contains(e.target) && (!btnToggle || !btnToggle.contains(e.target))) {
            ocultarDesplegableCatalogo();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            ocultarDesplegableCatalogo();
        }
    });
}

async function cargarDatosIniciales() {
    try {
        const resCli = await fetch('../api/clientes.php');
        const jsonCli = await resCli.json();

        mapaClientesDni = {};
        (jsonCli.data || []).forEach(c => {
            const dniVal = c.dni || c.document_number || '';
            mapaClientesDni[c.id] = dniVal;
        });

        document.getElementById('repCliente').innerHTML = '<option value="">Seleccione un cliente</option>' +
            (jsonCli.data || []).map(c => {
                const dni = c.dni || c.document_number || 'Sin DNI';
                return `<option value="${c.id}">${c.full_name} (DNI: ${dni})</option>`;
            }).join('');

        const resTec = await fetch('../api/tecnicos.php');
        const jsonTec = await resTec.json();
        document.getElementById('repTecnico').innerHTML = '<option value="">Sin asignar</option>' +
            (jsonTec.data || []).filter(t => t.status === 'activo').map(t => `<option value="${t.id}">${t.name} - ${t.specialty}</option>`).join('');

        await cargarCatalogoEquipos();
        inicializarComboboxCatalogo();

        renderizarFallasPorDispositivo('Celular');
        cargarReparaciones();
    } catch (e) {
        console.error('Error cargando catálogos:', e);
    }
}

async function cargarReparaciones() {
    try {
        const res = await fetch('../api/reparaciones.php');
        const json = await res.json();
        todasReparaciones = json.data || [];
        document.getElementById('resumenRepTotal').textContent = todasReparaciones.length;
        document.getElementById('resumenRepPagina').textContent = todasReparaciones.length;
        document.getElementById('infoPaginacionRep').textContent = `Mostrando 1-${todasReparaciones.length} de ${todasReparaciones.length}`;
        renderizarTablaRep(todasReparaciones);
    } catch(e) {
        document.getElementById('listaReparaciones').innerHTML = `<tr><td colspan="8" class="p-6 text-center text-rose-500">Error al cargar reparaciones.</td></tr>`;
    }
}

function renderizarTablaRep(datos) {
    const tbody = document.getElementById('listaReparaciones');
    if (datos.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8" class="py-12 text-center text-slate-400">No se encontraron órdenes coincidentes con la búsqueda.</td></tr>`;
        return;
    }

    tbody.innerHTML = datos.map(r => {
        let btnEvidencias = `<span class="text-slate-400 text-[11px]">Sin archivos</span>`;

        if (r.images) {
            try {
                const archivos = Array.isArray(r.images) ? r.images : JSON.parse(r.images);
                if (Array.isArray(archivos) && archivos.length > 0) {
                    btnEvidencias = `
                        <button onclick="abrirGaleria(${r.id})"
                            class="px-2 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-semibold rounded-lg text-[11px] cursor-pointer inline-flex items-center gap-1 transition-colors">
                            📁 ${archivos.length} archivo(s)
                        </button>`;
                }
            } catch (e) {
                console.error('Error al leer evidencias:', e);
            }
        }

        const dniCliente = r.client_dni || r.dni || r.document_number || mapaClientesDni[r.client_id] || 'S/D';

        return `
            <tr class="hover:bg-slate-50/60 transition-colors">
                <td class="p-4 font-mono font-medium text-slate-500">${escapeHtml(r.repair_code)}</td>
                <td class="p-4">
                    <p class="font-bold text-slate-900">${escapeHtml(r.client_name)}</p>
                    <span class="text-[10px] text-indigo-600 font-mono font-semibold">DNI: ${escapeHtml(dniCliente)}</span>
                </td>
                <td class="p-4">
                    <p class="font-semibold text-slate-800">${escapeHtml(r.device_type || 'Dispositivo')}</p>
                    <span class="text-[11px] text-slate-400 truncate max-w-[130px] block">${escapeHtml(r.device_description || '')}</span>
                </td>
                <td class="p-4">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                        ${escapeHtml(statusLabels[r.status] || r.status)}
                    </span>
                </td>
                <td class="p-4 text-slate-500">${window.tecnicosCeldaHtml ? window.tecnicosCeldaHtml(r) : escapeHtml(r.technician_name === 'Sin asignar' ? '—' : r.technician_name)}</td>
                <td class="p-4">${btnEvidencias}</td>
                <td class="p-4 text-right font-semibold text-slate-900">${formatCurrency(r.total_amount)}</td>
                <td class="p-4 text-right space-x-1 whitespace-nowrap">
                    <button onclick="window.open('ticket_reparacion.php?id=${r.id}', '_blank', 'width=450,height=720')" class="px-2 py-1 text-[11px] font-semibold text-slate-600 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer">Ver</button>
                    <button onclick="abrirModalTecnicos(${r.id})" class="px-2 py-1 text-[11px] font-semibold text-slate-600 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer">Técnicos</button>
                    <button onclick="cambiarEstadoModal(${r.id})" class="px-2 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg cursor-pointer">Editar</button>
                    <button onclick="eliminarReparacion(${r.id})" class="px-2 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg cursor-pointer">Eliminar</button>
                </td>
            </tr>
        `;
    }).join('');
}

function filtrarReparaciones() {
    const cod = document.getElementById('filtroRepCodigo').value.toLowerCase().trim();
    const est = document.getElementById('filtroRepEstado').value;
    const termCliente = document.getElementById('filtroRepCliente').value.toLowerCase().trim();
    const desde = document.getElementById('filtroRepDesde').value;
    const hasta = document.getElementById('filtroRepHasta').value;

    const filtradas = todasReparaciones.filter(r => {
        const cCod = (r.repair_code || '').toLowerCase().includes(cod);
        const cEst = est === '' || r.status === est;

        const nombreCli = (r.client_name || '').toLowerCase();
        const dniCli = (r.client_dni || r.dni || r.document_number || mapaClientesDni[r.client_id] || '').toLowerCase();
        const cCli = termCliente === '' || nombreCli.includes(termCliente) || dniCli.includes(termCliente);

        const fecha = r.created_at ? r.created_at.slice(0, 10) : '';
        const cDesde = !desde || fecha >= desde;
        const cHasta = !hasta || fecha <= hasta;
        return cCod && cEst && cCli && cDesde && cHasta;
    });

    document.getElementById('resumenRepPagina').textContent = filtradas.length;
    document.getElementById('infoPaginacionRep').textContent = `Mostrando 1-${filtradas.length} de ${filtradas.length}`;
    renderizarTablaRep(filtradas);
}

function abrirGaleria(origen) {
    let archivos = [];
    if (typeof origen === 'number' || (typeof origen === 'string' && !isNaN(origen))) {
        const rep = (typeof todasReparaciones !== 'undefined' ? todasReparaciones : []).find(x => Number(x.id) === Number(origen));
        if (rep && rep.images) {
            try {
                archivos = Array.isArray(rep.images) ? rep.images : JSON.parse(rep.images);
            } catch (e) {
                archivos = [];
            }
        }
    } else if (Array.isArray(origen)) {
        archivos = origen;
    }
    const contenedor = document.getElementById('galeriaContenido');

    const tarjeta = archivo => {
        const nombre = typeof archivo === 'string' ? archivo : (archivo.name || '');
        const ruta = typeof archivo === 'object' && archivo !== null
            ? (archivo.url || (archivo.path ? '../' + archivo.path.replace(/^\/+/, '') : '../uploads/repairs/' + nombre))
            : '../uploads/repairs/' + nombre;

        const tipo = typeof archivo === 'object' && archivo !== null ? (archivo.type || '') : '';
        const esVideo = tipo === 'video' || /\.(mp4|webm|ogg)$/i.test(nombre || ruta);

        if (esVideo) {
            return `
                <div class="rounded-xl overflow-hidden border border-slate-200 bg-black">
                    <video src="${escapeHtml(ruta)}" controls class="w-full h-52 object-cover"></video>
                </div>`;
        }

        return `
            <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-50">
                <a href="${escapeHtml(ruta)}" target="_blank" rel="noopener noreferrer">
                    <img src="${escapeHtml(ruta)}" alt="Evidencia del equipo" class="w-full h-52 object-contain" onerror="this.alt='No se pudo cargar la imagen';">
                </a>
            </div>`;
    };

    // Las evidencias antiguas no tienen etapa: se consideran "Antes"
    const despues = archivos.filter(a => a && typeof a === 'object' && a.stage === 'despues');
    const antes = archivos.filter(a => !despues.includes(a));
    const titulo = texto => `<p class="sm:col-span-2 text-[11px] font-bold uppercase tracking-wider text-slate-500 mt-1">${texto}</p>`;

    contenedor.innerHTML = despues.length
        ? titulo(`Antes · equipo recibido (${antes.length})`) + (antes.map(tarjeta).join('') || '<p class="sm:col-span-2 text-xs text-slate-400">Sin fotos.</p>')
          + titulo(`Después · equipo reparado (${despues.length})`) + despues.map(tarjeta).join('')
        : antes.map(tarjeta).join('');

    document.getElementById('modalGaleria').classList.remove('hidden');
}

async function cambiarEstadoModal(id, estadoActual) {
    let orden = null;

    try {
        const res = await fetch(`../api/reparaciones.php?id=${id}`, { cache: 'no-store' });
        const json = await res.json();

        if (json.status !== 'ok' || !json.data) {
            throw new Error(json.message || 'No se pudo cargar la orden.');
        }

        orden = json.data;
    } catch (error) {
        Swal.fire({ icon: 'error', title: 'Error', text: error.message, customClass: { container: 'z-[99999]' } });
        return;
    }

    const opcionesTrabajo = [
        '',
        'Diagnostico',
        'Cambio de pantalla',
        'Cambio de bateria',
        'Cambio de conector de carga',
        'Reparacion de placa',
        'Software / Formateo',
        'Limpieza / Mantenimiento',
        'Recuperacion de datos',
        'Otro'
    ];

    const htmlOpciones = opcionesTrabajo.map(valor => {
        const texto = valor || 'Por definir';
        const seleccionado = valor === (orden.work_type || '') ? 'selected' : '';
        return `<option value="${valor}" ${seleccionado}>${texto}</option>`;
    }).join('');

    const fotosDespues = [];

    const { value: datos } = await Swal.fire({
        title: 'Actualizar servicio',
        width: 600,
        html: `
            <div class="text-left space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Estado</label>
                    <select id="swalEstado" class="swal2-select" style="width:100%;margin:0">
                        <option value="recibido" ${orden.status === 'recibido' ? 'selected' : ''}>Recibido</option>
                        <option value="en_reparacion" ${orden.status === 'en_reparacion' ? 'selected' : ''}>En reparación</option>
                        <option value="en_observacion" ${orden.status === 'en_observacion' ? 'selected' : ''}>En observación</option>
                        <option value="listo" ${orden.status === 'listo' ? 'selected' : ''}>Listo para entrega</option>
                        <option value="entregado" ${orden.status === 'entregado' ? 'selected' : ''}>Entregado</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Tipo de trabajo</label>
                    <select id="swalTrabajo" class="swal2-select" style="width:100%;margin:0">
                        ${htmlOpciones}
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Detalle del trabajo realizado</label>
                    <textarea id="swalNotas" class="swal2-textarea" style="width:100%;margin:0;height:110px" placeholder="Trabajo realizado, pruebas, observaciones..."></textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Fotos de después (equipo reparado)</label>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <button type="button" id="swalBtnCamara" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">📷 Tomar foto</button>
                        <button type="button" id="swalBtnCelular" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">📱 Usar celular</button>
                        <label class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-bold cursor-pointer">
                            📁 Elegir archivo
                            <input type="file" id="swalArchivosDespues" accept="image/jpeg,image/png,image/webp" multiple style="display:none">
                        </label>
                    </div>
                    <div id="swalFotosDespues" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px"></div>
                </div>
            </div>
        `,
        didOpen: () => {
            document.getElementById('swalNotas').value = orden.repair_notes || '';

            document.getElementById('swalBtnCamara').addEventListener('click', () => {
                abrirCamara('Fotos de después', fotos => {
                    fotosDespues.push(...fotos);
                    renderMiniaturasFotos('swalFotosDespues', fotosDespues);
                });
            });

            document.getElementById('swalBtnCelular').addEventListener('click', () => {
                abrirCelular('Fotos de después desde el celular', 'despues', fotos => {
                    fotosDespues.push(...fotos);
                    renderMiniaturasFotos('swalFotosDespues', fotosDespues);
                });
            });

            document.getElementById('swalArchivosDespues').addEventListener('change', async (evento) => {
                for (const archivo of evento.target.files) {
                    try {
                        const blob = await comprimirImagen(archivo);
                        fotosDespues.push({ blob, url: URL.createObjectURL(blob) });
                    } catch (e) {
                        console.warn('No se pudo leer la imagen', archivo.name, e);
                    }
                }
                evento.target.value = '';
                renderMiniaturasFotos('swalFotosDespues', fotosDespues);
            });
        },
        showCancelButton: true,
        confirmButtonText: 'Guardar cambios',
        cancelButtonText: 'Cancelar',
        customClass: { container: 'z-[99999]' },
        preConfirm: () => {
            return {
                status: document.getElementById('swalEstado').value,
                work_type: document.getElementById('swalTrabajo').value,
                repair_notes: document.getElementById('swalNotas').value.trim()
            };
        }
    });

    if (!datos) return;

    const res = await fetch('../api/reparaciones.php', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            id: id,
            status: datos.status,
            work_type: datos.work_type,
            repair_notes: datos.repair_notes
        })
    });

    const result = await res.json();

    if (result.status === 'ok') {
        // Fotos de después: se suben a la misma orden
        let avisoFotos = '';
        if (fotosDespues.length) {
            try {
                const formFotos = new FormData();
                formFotos.append('action', 'agregar_evidencias');
                formFotos.append('id', id);
                formFotos.append('stage', 'despues');
                fotosDespues.forEach((foto, i) => formFotos.append('evidencias[]', foto.blob, `camara_despues_${i + 1}.jpg`));
                const resFotos = await fetch('../api/reparaciones.php', { method: 'POST', body: formFotos });
                const jsonFotos = await resFotos.json();
                if (!resFotos.ok || jsonFotos.status !== 'ok') throw new Error(jsonFotos.message || 'No se pudieron guardar las fotos.');
                avisoFotos = `${jsonFotos.agregadas} foto(s) de después guardada(s).`;
            } catch (error) {
                Swal.fire({ icon: 'warning', title: 'Servicio actualizado, pero sin fotos', text: error.message, customClass: { container: 'z-[99999]' } });
                cargarReparaciones();
                return;
            }
        }
        const notif = result.notificacion || null;
        const waUrl = notif && notif.whatsapp_url ? notif.whatsapp_url : null;

        await Swal.fire({
            icon: 'success',
            title: 'Servicio actualizado',
            html: `
                <p class="text-xs text-slate-600">${avisoFotos || 'El estado se actualizó y se notificó en el sistema.'}</p>
                ${waUrl
                    ? `<div class="mt-4">
                        <a href="${waUrl}" target="_blank" rel="noopener noreferrer"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs">
                        Notificar al cliente por WhatsApp
                        </a>
                        </div>`
                    : `<p class="mt-2 text-[11px] text-amber-600">El cliente no tiene teléfono registrado para WhatsApp.</p>`
                }
            `,
            confirmButtonText: 'Listo',
            confirmButtonColor: '#4f46e5',
            customClass: { container: 'z-[99999]' }
        });
        cargarReparaciones();
        if (typeof cargarNotificacionesHeader === 'function') cargarNotificacionesHeader();
            const waUrlNueva = result.notificacion && result.notificacion.whatsapp_url ? result.notificacion.whatsapp_url : null;
    } else {
        Swal.fire({ icon: 'error', title: 'Error', text: result.message, customClass: { container: 'z-[99999]' } });
    }
}

// =====================================================
// CÁMARA: FOTOS DE EVIDENCIA (ANTES / DESPUÉS)
// =====================================================

let fotosAntes = [];
const camara = {
    stream: null, frontal: false, fotos: [], alTerminar: null,
    temporizador: false, cuentaActiva: false, ventana: null,
    deviceId: null, dispositivos: [],
    video: null, flash: null, cuenta: null // se guardan aquí porque el visor puede moverse a la ventana flotante
};
const SEGUNDOS_TEMPORIZADOR = 3;
const CLAVE_CAMARA_GUARDADA = 'sc_camara_evidencias'; // recuerda la cámara elegida en este navegador

function leerCamaraGuardada() {
    try { return localStorage.getItem(CLAVE_CAMARA_GUARDADA); } catch (e) { return null; }
}

function guardarCamaraElegida(id) {
    try { localStorage.setItem(CLAVE_CAMARA_GUARDADA, id); } catch (e) { /* modo privado: no se recuerda */ }
}
const LADO_MAX_FOTO = 1280; // px: suficiente como evidencia y liviano para el hosting

function tomarFotosAntes() {
    abrirCamara('Fotos de antes (equipo recibido)', fotos => {
        fotosAntes.push(...fotos);
        renderMiniaturasFotos('repFotosCamara', fotosAntes);
    });
}

function fotosAntesCelular() {
    abrirCelular('Fotos de antes desde el celular', 'antes', fotos => {
        fotosAntes.push(...fotos);
        renderMiniaturasFotos('repFotosCamara', fotosAntes);
    });
}

// Miniaturas con botón para quitar cada foto antes de guardar
function renderMiniaturasFotos(idContenedor, lista, alCambiar) {
    const contenedor = document.getElementById(idContenedor);
    if (!contenedor) return;
    contenedor.replaceChildren();
    lista.forEach((foto, i) => {
        const caja = document.createElement('div');
        caja.style.cssText = 'position:relative;width:64px;height:64px;border-radius:8px;overflow:hidden;border:1px solid rgba(148,163,184,.4)';
        const img = document.createElement('img');
        img.src = foto.url;
        img.alt = `Foto ${i + 1}`;
        img.style.cssText = 'width:100%;height:100%;object-fit:cover';
        const quitar = document.createElement('span');
        quitar.textContent = '✕';
        quitar.title = 'Quitar foto';
        quitar.setAttribute('role', 'button');
        quitar.style.cssText = 'position:absolute;top:2px;right:2px;width:20px;height:20px;border-radius:999px;background:rgba(15,23,42,.8);color:#fff;font-size:11px;display:flex;align-items:center;justify-content:center;cursor:pointer';
        quitar.addEventListener('click', () => {
            URL.revokeObjectURL(foto.url);
            lista.splice(i, 1);
            renderMiniaturasFotos(idContenedor, lista, alCambiar);
            if (idContenedor === 'camaraMiniaturas') actualizarBotonListo();
            if (typeof alCambiar === 'function') alCambiar();
        });
        caja.append(img, quitar);
        contenedor.appendChild(caja);
    });
}

function actualizarBotonListo() {
    document.getElementById('btnCamaraListo').textContent = `Usar fotos (${camara.fotos.length})`;
    const contadorFlotante = camara.ventana?.document.getElementById('flotanteContador');
    if (contadorFlotante) contadorFlotante.textContent = `${camara.fotos.length} foto(s)`;
}

async function abrirCamara(titulo, alTerminar) {
    camara.alTerminar = alTerminar;
    camara.fotos = [];

    // Sin HTTPS o sin soporte: se usa la cámara del sistema (en celulares abre la cámara directamente)
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        usarCapturaNativa(alTerminar);
        return;
    }

    camara.deviceId = camara.deviceId || leerCamaraGuardada();
    camara.video = document.getElementById('camaraVideo');
    camara.flash = document.getElementById('camaraFlash');
    camara.cuenta = document.getElementById('camaraCuenta');
    document.getElementById('btnVentanaFlotante').classList.toggle('hidden', !ventanaFlotanteDisponible());
    document.getElementById('camaraTitulo').textContent = titulo;
    renderMiniaturasFotos('camaraMiniaturas', camara.fotos);
    actualizarBotonListo();
    const modal = document.getElementById('modalCamara');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.addEventListener('keydown', tecladoCamara, true);
    await iniciarCamara();
}

async function iniciarCamara() {
    detenerCamara();
    const estado = document.getElementById('camaraEstado');
    const disparar = document.getElementById('btnDisparar');
    estado.textContent = 'Iniciando cámara...';
    disparar.disabled = true;

    const tamano = { width: { ideal: 1920 }, height: { ideal: 1080 } };
    const porDispositivo = camara.deviceId ? { deviceId: { exact: camara.deviceId }, ...tamano } : null;
    const porOrientacion = { facingMode: { ideal: camara.frontal ? 'user' : 'environment' }, ...tamano };

    try {
        try {
            camara.stream = await navigator.mediaDevices.getUserMedia({ video: porDispositivo || porOrientacion, audio: false });
        } catch (error) {
            // La cámara guardada se desconectó: se usa la que esté disponible
            if (!porDispositivo || !['OverconstrainedError', 'NotFoundError', 'NotReadableError'].includes(error.name)) throw error;
            camara.deviceId = null;
            camara.stream = await navigator.mediaDevices.getUserMedia({ video: porOrientacion, audio: false });
        }
        await actualizarListaCamaras();
        camara.video.srcObject = camara.stream;
        await camara.video.play().catch(() => {});
        estado.textContent = 'Encuadra el equipo y pulsa "Tomar foto" (o la tecla Espacio). Puedes tomar varias.';
        disparar.disabled = false;
    } catch (error) {
        const sinPermiso = error && (error.name === 'NotAllowedError' || error.name === 'SecurityError');
        estado.innerHTML = sinPermiso
            ? 'No se dio permiso para usar la cámara. Actívalo en el candado de la barra de direcciones, o <a href="#" id="camaraUsarArchivo" class="underline">elige una foto guardada</a>.'
            : 'No se encontró una cámara en este equipo. <a href="#" id="camaraUsarArchivo" class="underline">Elige una foto guardada</a>.';
        document.getElementById('camaraUsarArchivo')?.addEventListener('click', (e) => {
            e.preventDefault();
            const alTerminar = camara.alTerminar;
            cerrarCamara();
            usarCapturaNativa(alTerminar);
        });
    }
}

function detenerCamara() {
    if (camara.stream) {
        camara.stream.getTracks().forEach(pista => pista.stop());
        camara.stream = null;
    }
}

// Lista de cámaras conectadas (integrada, webcam USB, DroidCam...). Los nombres solo se conocen tras dar permiso.
async function actualizarListaCamaras() {
    const actual = camara.stream?.getVideoTracks()[0]?.getSettings().deviceId || null;
    if (actual) camara.deviceId = actual;

    try {
        camara.dispositivos = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'videoinput');
    } catch (e) {
        camara.dispositivos = [];
    }

    const selector = document.getElementById('camaraSelector');
    selector.replaceChildren(...camara.dispositivos.map((d, i) => {
        const opcion = document.createElement('option');
        opcion.value = d.deviceId;
        opcion.textContent = d.label || `Cámara ${i + 1}`;
        opcion.selected = d.deviceId === actual;
        return opcion;
    }));
    const caja = document.getElementById('camaraSelectorCaja');
    caja.classList.toggle('hidden', camara.dispositivos.length < 2);
    caja.classList.toggle('flex', camara.dispositivos.length >= 2);
}

function elegirCamara(id) {
    if (!id) return;
    camara.deviceId = id;
    guardarCamaraElegida(id);
    iniciarCamara();
}

// Pasa a la siguiente cámara de la lista (PC con varias cámaras); en celulares alterna frontal y trasera
function cambiarCamara() {
    if (camara.dispositivos.length >= 2) {
        const posicion = camara.dispositivos.findIndex(d => d.deviceId === camara.deviceId);
        elegirCamara(camara.dispositivos[(posicion + 1) % camara.dispositivos.length].deviceId);
        return;
    }
    camara.frontal = !camara.frontal;
    camara.deviceId = null;
    iniciarCamara();
}

// Tomar foto: al instante o con cuenta regresiva si el temporizador está activo
function pedirFoto() {
    if (camara.cuentaActiva || !camara.video?.videoWidth) return;
    if (!camara.temporizador) {
        dispararFoto();
        return;
    }

    camara.cuentaActiva = true;
    let restante = SEGUNDOS_TEMPORIZADOR;
    camara.cuenta.style.display = 'flex';
    camara.cuenta.textContent = restante;
    const intervalo = setInterval(() => {
        restante--;
        if (restante > 0) {
            camara.cuenta.textContent = restante;
            return;
        }
        clearInterval(intervalo);
        camara.cuenta.style.display = 'none';
        camara.cuentaActiva = false;
        dispararFoto();
    }, 1000);
}

function alternarTemporizador() {
    camara.temporizador = !camara.temporizador;
    const texto = `⏱ Temporizador: ${camara.temporizador ? SEGUNDOS_TEMPORIZADOR + ' s' : 'no'}`;
    const boton = document.getElementById('btnTemporizador');
    boton.textContent = texto;
    boton.setAttribute('aria-pressed', String(camara.temporizador));
    const botonFlotante = camara.ventana?.document.getElementById('flotanteTemporizador');
    if (botonFlotante) botonFlotante.textContent = texto;
}

// Espacio o Enter toman la foto; Esc cierra. Se captura antes que "Actualizar servicio" para que no lo cierre.
function tecladoCamara(evento) {
    const etiqueta = evento.target?.tagName;
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(etiqueta)) return;
    if (evento.key === ' ' || evento.key === 'Enter') {
        evento.preventDefault();
        evento.stopImmediatePropagation();
        pedirFoto();
    } else if (evento.key === 'Escape') {
        evento.preventDefault();
        evento.stopImmediatePropagation();
        cerrarCamara();
    }
}

// =====================================================
// VENTANA FLOTANTE (siempre encima, movible y redimensionable)
// Chrome, Edge y Brave: ventana con la imagen y sus propios botones.
// Otros navegadores con Picture-in-Picture: solo la imagen flotante.
// =====================================================

function ventanaFlotanteDisponible() {
    return 'documentPictureInPicture' in window || !!document.pictureInPictureEnabled;
}

async function abrirVentanaFlotante() {
    if (camara.ventana) {
        camara.ventana.focus();
        return;
    }

    if (!('documentPictureInPicture' in window)) {
        try { await camara.video.requestPictureInPicture(); } catch (e) { console.warn(e); }
        return;
    }

    try {
        const ventana = await documentPictureInPicture.requestWindow({ width: 560, height: 480 });
        camara.ventana = ventana;
        const doc = ventana.document;
        doc.title = 'Cámara · SmartCell';
        doc.body.style.cssText = 'margin:0;background:#0b1220;color:#e2e8f0;font:13px system-ui,sans-serif;display:flex;flex-direction:column;height:100vh;';

        const visor = document.getElementById('camaraVisor');
        visor.style.flex = '1';
        visor.style.borderRadius = '0';
        camara.video.style.maxHeight = 'none';
        camara.video.style.height = '100%';
        doc.body.appendChild(visor);
        camara.video.play().catch(() => {}); // al mover el video de ventana se pausa

        const barra = doc.createElement('div');
        barra.style.cssText = 'display:flex;gap:8px;align-items:center;justify-content:center;padding:10px;flex-wrap:wrap;';
        const boton = (id, texto, estilo, accion) => {
            const b = doc.createElement('button');
            b.id = id;
            b.textContent = texto;
            b.style.cssText = 'border:1px solid rgba(148,163,184,.4);background:#1e293b;color:#f1f5f9;border-radius:10px;padding:10px 14px;font:700 13px system-ui,sans-serif;cursor:pointer;' + estilo;
            b.addEventListener('click', accion);
            return b;
        };
        const contador = doc.createElement('span');
        contador.id = 'flotanteContador';
        contador.style.cssText = 'opacity:.75;font-size:12px;';
        barra.append(
            boton('flotanteTemporizador', document.getElementById('btnTemporizador').textContent, '', alternarTemporizador),
            boton('flotanteDisparar', '📸 Tomar foto', 'background:#4f46e5;border-color:#4f46e5;padding:12px 26px;font-size:15px;', pedirFoto),
            contador
        );
        doc.body.appendChild(barra);
        doc.addEventListener('keydown', tecladoCamara, true);

        document.getElementById('camaraAvisoFlotante').classList.remove('hidden');
        actualizarBotonListo();

        // Al cerrar la ventana flotante, el visor vuelve a la ventana principal
        ventana.addEventListener('pagehide', devolverVisor);
    } catch (e) {
        console.warn('No se pudo abrir la ventana flotante:', e);
        camara.ventana = null;
    }
}

function devolverVisor() {
    const visor = document.getElementById('camaraVisor') || camara.ventana?.document.getElementById('camaraVisor');
    const hueco = document.getElementById('camaraHuecoVisor');
    if (visor && hueco && visor.parentNode !== hueco) {
        visor.style.flex = '';
        visor.style.borderRadius = '12px';
        camara.video.style.maxHeight = '68vh';
        camara.video.style.height = '';
        hueco.prepend(visor);
        camara.video.play().catch(() => {});
    }
    document.getElementById('camaraAvisoFlotante').classList.add('hidden');
    camara.ventana = null;
}

function cerrarVentanaFlotante() {
    if (camara.ventana) {
        const ventana = camara.ventana;
        devolverVisor();
        ventana.close();
    }
    if (document.pictureInPictureElement) {
        document.exitPictureInPicture().catch(() => {});
    }
}

function dispararFoto() {
    const video = camara.video;
    if (!video || !video.videoWidth) return;

    const escala = Math.min(1, LADO_MAX_FOTO / Math.max(video.videoWidth, video.videoHeight));
    const lienzo = document.createElement('canvas');
    lienzo.width = Math.round(video.videoWidth * escala);
    lienzo.height = Math.round(video.videoHeight * escala);
    lienzo.getContext('2d').drawImage(video, 0, 0, lienzo.width, lienzo.height);

    lienzo.toBlob(blob => {
        if (!blob) return;
        camara.fotos.push({ blob, url: URL.createObjectURL(blob) });
        renderMiniaturasFotos('camaraMiniaturas', camara.fotos);
        actualizarBotonListo();
        camara.flash.style.opacity = '0.7';
        setTimeout(() => { camara.flash.style.opacity = '0'; }, 120);
    }, 'image/jpeg', 0.85);
}

function terminarCamara() {
    const fotos = camara.fotos.slice();
    const alTerminar = camara.alTerminar;
    camara.fotos = [];
    cerrarCamara();
    if (fotos.length && typeof alTerminar === 'function') alTerminar(fotos);
}

function cerrarCamara() {
    cerrarVentanaFlotante();
    document.removeEventListener('keydown', tecladoCamara, true);
    if (camara.cuenta) camara.cuenta.style.display = 'none';
    camara.cuentaActiva = false;
    detenerCamara();
    camara.fotos.forEach(foto => URL.revokeObjectURL(foto.url));
    camara.fotos = [];
    const modal = document.getElementById('modalCamara');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

// Alternativa sin vista en vivo: abre la cámara del celular o el selector de archivos del sistema
function usarCapturaNativa(alTerminar) {
    const entrada = document.createElement('input');
    entrada.type = 'file';
    entrada.accept = 'image/*';
    entrada.multiple = true;
    entrada.setAttribute('capture', 'environment');
    entrada.addEventListener('change', async () => {
        const fotos = [];
        for (const archivo of entrada.files) {
            try {
                const blob = await comprimirImagen(archivo);
                fotos.push({ blob, url: URL.createObjectURL(blob) });
            } catch (e) {
                console.warn('No se pudo leer la imagen', archivo.name, e);
            }
        }
        if (fotos.length) alTerminar(fotos);
    });
    entrada.click();
}

// Reduce una imagen a máx. 1280 px por lado y la convierte a JPG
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
            lienzo.toBlob(blob => blob ? resolve(blob) : reject(new Error('No se pudo comprimir.')), 'image/jpeg', 0.85);
        };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Formato de imagen no soportado.')); };
        img.src = url;
    });
}

// =====================================================
// USAR CELULAR: fotos enviadas desde el celular por código QR
// =====================================================

const URL_LIBRERIA_QR = 'https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js';
const SEGUNDOS_SONDEO_CELULAR = 3;
const celular = {
    token: null, etapa: 'antes', alTerminar: null,
    sondeo: null, reloj: null, restan: 0, consultando: false,
    fotos: [], conocidas: new Set()
};

function cargarLibreriaQr() {
    if (window.qrcode) return Promise.resolve();
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = URL_LIBRERIA_QR;
        script.onload = () => window.qrcode ? resolve() : reject(new Error('Librería QR no disponible.'));
        script.onerror = () => reject(new Error('No se pudo cargar la librería del código QR. Revisa la conexión a internet.'));
        document.head.appendChild(script);
    });
}

// El celular no puede abrir "localhost": hay que entrar a la PC por su IP de la red
function avisoDireccionLocal() {
    const host = location.hostname;
    if (host === 'localhost' || host === '127.0.0.1' || host === '[::1]') {
        const fuerte = texto => '<strong style="color:#78350f !important">' + texto + '</strong>';
        return '⚠️ Estás usando el sistema como ' + fuerte(escaparRep(location.host)) + ' y el celular no puede abrir esa dirección. ' +
            'Abre el sistema en esta PC con su IP de la red wifi (por ejemplo ' + fuerte('http://192.168.1.50:8000') + ') y pulsa "Usar celular" de nuevo. ' +
            'El celular debe estar conectado al mismo wifi.';
    }
    return '';
}

function tecladoCelular(evento) {
    if (evento.key !== 'Escape') return;
    // Evita que Esc cierre también "Actualizar servicio" que está detrás
    evento.preventDefault();
    evento.stopImmediatePropagation();
    cerrarCelular();
}

function abrirCelular(titulo, etapa, alTerminar) {
    celular.etapa = etapa === 'despues' ? 'despues' : 'antes';
    celular.alTerminar = alTerminar;
    document.getElementById('celularTitulo').textContent = titulo;

    const aviso = avisoDireccionLocal();
    const cajaAviso = document.getElementById('celularAvisoLocal');
    cajaAviso.innerHTML = aviso;
    cajaAviso.classList.toggle('hidden', !aviso);

    const modal = document.getElementById('modalCelular');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.addEventListener('keydown', tecladoCelular, true);
    generarQrCelular();
}

async function generarQrCelular() {
    await finalizarSesionCelular(false); // si había un QR anterior, se invalida
    celular.fotos = [];
    celular.conocidas = new Set();
    renderFotosCelular();

    const cajaQr = document.getElementById('celularQr');
    cajaQr.textContent = 'Generando código...';
    document.getElementById('celularEnlace').textContent = '';
    document.getElementById('celularTiempo').textContent = '';
    mostrarBotonNuevoQr(false);
    estadoCelular('Esperando fotos del celular...');

    try {
        const datos = new FormData();
        datos.append('action', 'crear');
        datos.append('stage', celular.etapa);
        const [respuesta] = await Promise.all([
            fetch('../api/captura_movil.php', { method: 'POST', body: datos }),
            cargarLibreriaQr()
        ]);
        const json = await respuesta.json();
        if (!respuesta.ok || json.status !== 'ok') throw new Error(json.message || 'No se pudo generar el código.');
        if (document.getElementById('modalCelular').classList.contains('hidden')) {
            // Se cerró la ventana mientras se generaba
            celular.token = json.token;
            await finalizarSesionCelular(false);
            return;
        }

        celular.token = json.token;
        celular.restan = json.expira_en;
        const enlace = new URL('captura_movil.php?t=' + json.token, location.href).href;

        const qr = qrcode(0, 'M');
        qr.addData(enlace);
        qr.make();
        const img = document.createElement('img');
        img.src = qr.createDataURL(6, 2);
        img.alt = 'Código QR para enviar fotos desde el celular';
        img.style.cssText = 'width:100%;height:100%;image-rendering:pixelated';
        cajaQr.replaceChildren(img);
        document.getElementById('celularEnlace').textContent = enlace;

        actualizarTiempoCelular();
        celular.reloj = setInterval(actualizarTiempoCelular, 1000);
        celular.sondeo = setInterval(consultarFotosCelular, SEGUNDOS_SONDEO_CELULAR * 1000);
    } catch (e) {
        cajaQr.textContent = 'Sin código';
        estadoCelular('❌ ' + e.message, true);
        mostrarBotonNuevoQr(true);
    }
}

// Con setProperty + important: los estilos globales fuerzan display en los botones y anulan la clase "hidden"
function mostrarBotonNuevoQr(visible) {
    document.getElementById('btnNuevoQr').style.setProperty('display', visible ? 'inline-flex' : 'none', 'important');
}

function estadoCelular(texto, error = false) {
    const p = document.getElementById('celularEstado');
    p.textContent = texto;
    p.style.color = error ? '#dc2626' : '';
}

function actualizarTiempoCelular() {
    const etiqueta = document.getElementById('celularTiempo');
    if (celular.restan <= 0) {
        etiqueta.textContent = 'Código caducado';
        caducarQrCelular();
        return;
    }
    const m = Math.floor(celular.restan / 60), s = celular.restan % 60;
    etiqueta.textContent = `El código caduca en ${m}:${String(s).padStart(2, '0')}`;
    celular.restan--;
}

// El QR deja de funcionar, pero las fotos ya recibidas se pueden seguir usando
function caducarQrCelular() {
    clearInterval(celular.reloj);
    clearInterval(celular.sondeo);
    celular.reloj = celular.sondeo = null;
    const cajaQr = document.getElementById('celularQr');
    cajaQr.replaceChildren();
    cajaQr.textContent = 'Código caducado';
    document.getElementById('celularTiempo').textContent = '';
    mostrarBotonNuevoQr(true);
    estadoCelular(celular.fotos.length
        ? 'El código caducó. Puedes usar las fotos recibidas o generar un nuevo QR.'
        : 'El código caducó. Genera uno nuevo para seguir.', !celular.fotos.length);
}

async function consultarFotosCelular() {
    if (!celular.token || celular.consultando) return;
    celular.consultando = true;
    const token = celular.token;
    try {
        const respuesta = await fetch('../api/captura_movil.php?action=estado&t=' + encodeURIComponent(token));
        if (respuesta.status === 404) { if (token === celular.token) { celular.restan = 0; caducarQrCelular(); } return; }
        const json = await respuesta.json();
        if (!respuesta.ok || json.status !== 'ok' || token !== celular.token) return;
        celular.restan = json.expira_en; // corrige el reloj con la hora del servidor

        for (const nombre of json.fotos) {
            if (celular.conocidas.has(nombre)) continue;
            const foto = await fetch('../api/captura_movil.php?action=foto&t=' + encodeURIComponent(token) + '&f=' + encodeURIComponent(nombre));
            if (!foto.ok || token !== celular.token) continue;
            const blob = await foto.blob();
            celular.conocidas.add(nombre);
            celular.fotos.push({ blob, url: URL.createObjectURL(blob) });
        }
        renderFotosCelular();
    } catch (e) {
        console.warn('No se pudo consultar las fotos del celular', e);
    } finally {
        celular.consultando = false;
    }
}

function renderFotosCelular() {
    renderMiniaturasFotos('celularMiniaturas', celular.fotos, renderFotosCelular);
    document.getElementById('btnCelularListo').textContent = `Usar fotos (${celular.fotos.length})`;
    if (celular.fotos.length && celular.sondeo) {
        estadoCelular(`✅ ${celular.fotos.length} foto(s) recibida(s). Puedes seguir tomando más.`);
    }
}

// Borra la sesión en el servidor (el QR deja de funcionar y se eliminan las fotos temporales)
async function finalizarSesionCelular(liberarFotos = true) {
    clearInterval(celular.reloj);
    clearInterval(celular.sondeo);
    celular.reloj = celular.sondeo = null;
    if (liberarFotos) celular.fotos.forEach(foto => URL.revokeObjectURL(foto.url));
    const token = celular.token;
    celular.token = null;
    if (!token) return;
    const datos = new FormData();
    datos.append('action', 'cerrar');
    datos.append('t', token);
    try { await fetch('../api/captura_movil.php', { method: 'POST', body: datos }); } catch (e) { /* caduca solo en 15 min */ }
}

function ocultarModalCelular() {
    document.removeEventListener('keydown', tecladoCelular, true);
    const modal = document.getElementById('modalCelular');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

async function terminarCelular() {
    await consultarFotosCelular(); // por si llegó una foto en los últimos segundos
    const fotos = celular.fotos.slice();
    const alTerminar = celular.alTerminar;
    celular.fotos = [];
    ocultarModalCelular();
    finalizarSesionCelular(false);
    if (fotos.length && typeof alTerminar === 'function') alTerminar(fotos);
}

function cerrarCelular() {
    ocultarModalCelular();
    finalizarSesionCelular(true);
    celular.fotos = [];
}

// Si se cierra o recarga la página con el QR abierto, se invalida igual
window.addEventListener('pagehide', () => {
    if (!celular.token) return;
    const datos = new FormData();
    datos.append('action', 'cerrar');
    datos.append('t', celular.token);
    navigator.sendBeacon('../api/captura_movil.php', datos);
});

// =====================================================
// ESCANEAR COMPROBANTE (código de barras de la orden)
// =====================================================

function escaparRep(valor) {
    return String(valor ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

const campoEscaner = document.getElementById('escanerComprobante');
campoEscaner?.addEventListener('keydown', (evento) => {
    if (evento.key === 'Enter') {
        evento.preventDefault();
        buscarOrdenPorCodigo(campoEscaner.value);
    }
});

// Mismo flujo que el lector USB: el código leído va al campo y se busca la orden
function escanearComprobanteConCamara() {
    EscanerCodigos.abrir({
        titulo: 'Escanear comprobante',
        ayuda: 'Acerca el código de barras del comprobante del cliente o de la etiqueta del técnico. Se lee solo.',
        alLeer: codigo => {
            campoEscaner.value = codigo;
            buscarOrdenPorCodigo(codigo);
        }
    });
}

async function buscarOrdenPorCodigo(valor) {
    const codigo = String(valor || '').trim().toUpperCase().replace(/\s+/g, '');
    if (!codigo) return;

    // 1) En la lista ya cargada (órdenes recientes)
    let orden = todasReparaciones.find(r => String(r.repair_code || '').toUpperCase() === codigo);

    // 2) Si no está en la lista, se consulta al servidor por código
    if (!orden) {
        try {
            const res = await fetch(`../api/reparaciones.php?code=${encodeURIComponent(codigo)}`, { cache: 'no-store' });
            const json = await res.json();
            if (res.ok && json.status === 'ok' && json.data) orden = json.data;
        } catch (e) {
            console.error(e);
        }
    }

    if (!orden) {
        await Swal.fire({
            icon: 'warning',
            title: 'Orden no encontrada',
            text: `No hay ninguna orden activa con el código ${codigo}.`,
            customClass: { container: 'z-[99999]' }
        });
        reiniciarEscaner();
        return;
    }

    await mostrarFichaOrden(orden.id);
}

async function mostrarFichaOrden(id) {
    let orden;
    try {
        const res = await fetch(`../api/reparaciones.php?id=${id}`, { cache: 'no-store' });
        const json = await res.json();
        if (!res.ok || json.status !== 'ok' || !json.data) throw new Error(json.message || 'No se pudo cargar la orden.');
        orden = json.data;
    } catch (error) {
        await Swal.fire({ icon: 'error', title: 'Error', text: error.message, customClass: { container: 'z-[99999]' } });
        reiniciarEscaner();
        return;
    }

    const total = Number(orden.total_amount || 0);
    const adelanto = Number(orden.advance_amount || 0);
    const fotos = Array.isArray(orden.images) ? orden.images.length : 0;
    const fila = (etiqueta, valor) => `
        <div style="display:flex;justify-content:space-between;gap:12px;padding:5px 0;border-bottom:1px solid rgba(148,163,184,.15)">
            <span style="opacity:.65;white-space:nowrap;flex-shrink:0">${etiqueta}</span>
            <span style="font-weight:600;text-align:right;min-width:0;overflow-wrap:anywhere">${escaparRep(valor)}</span>
        </div>`;

    const resultado = await Swal.fire({
        title: escaparRep(orden.repair_code || 'Orden'),
        width: 560,
        html: `
            <div style="text-align:left;font-size:13px">
                <p style="font-size:11px;font-weight:700;letter-spacing:.08em;opacity:.6;margin:4px 0">CLIENTE</p>
                ${fila('Nombre', orden.client_name || '-')}
                ${fila('DNI', orden.client_dni || '-')}
                ${fila('Teléfono', orden.client_phone || '-')}
                <p style="font-size:11px;font-weight:700;letter-spacing:.08em;opacity:.6;margin:14px 0 4px">EQUIPO</p>
                ${fila('Dispositivo', `${orden.device_type || ''} ${orden.device_description || ''}`.trim() || '-')}
                ${fila('Falla', orden.failure_type || '-')}
                ${fila('Detalle', orden.fault_description || '-')}
                ${fila('Trabajo', orden.work_type || 'Por definir')}
                ${fila('Técnico', orden.technician_name || 'Sin asignar')}
                ${fila('Estado', statusLabels[orden.status] || orden.status || '-')}
                ${fila('Evidencias', fotos ? `${fotos} archivo(s)` : 'Sin archivos')}
                <p style="font-size:11px;font-weight:700;letter-spacing:.08em;opacity:.6;margin:14px 0 4px">PAGO</p>
                ${fila('Total', `S/ ${total.toFixed(2)}`)}
                ${fila('Adelanto', `S/ ${adelanto.toFixed(2)}`)}
                ${fila('Saldo pendiente', `S/ ${(total - adelanto).toFixed(2)}`)}
            </div>`,
        showConfirmButton: true,
        confirmButtonText: 'Actualizar servicio',
        showDenyButton: true,
        denyButtonText: 'Ver comprobante',
        denyButtonColor: '#475569', // gris: es una acción normal, no de borrado
        showCancelButton: true,
        cancelButtonText: 'Cerrar',
        customClass: { container: 'z-[99999]' }
    });

    reiniciarEscaner();

    if (resultado.isConfirmed) {
        cambiarEstadoModal(orden.id);
    } else if (resultado.isDenied) {
        window.open(`ticket_reparacion.php?id=${orden.id}`, '_blank', 'width=450,height=720');
    }
}

// Deja el campo vacío y listo para el siguiente escaneo
function reiniciarEscaner() {
    if (!campoEscaner) return;
    campoEscaner.value = '';
    campoEscaner.focus();
}

async function eliminarReparacion(id) {
    const confirm = await Swal.fire({
        title: '¿Eliminar orden?',
        text: 'Se removerá del listado activo.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, borrar',
        cancelButtonText: 'Cancelar',
        customClass: { container: 'z-[99999]' }
    });

    if (confirm.isConfirmed) {
        await fetch(`../api/reparaciones.php?id=${id}`, { method: 'DELETE' });
        cargarReparaciones();
    }
}

// =========================================================================
// LÓGICA MEJORADA: CREACIÓN DE ORDEN + IDEMPOTENCIA + FIX DE POPUP BLOCKER
// =========================================================================

document.getElementById('formCrearReparacion').addEventListener('submit', async (e) => {
    e.preventDefault();

    const form = document.getElementById('formCrearReparacion');
    const btnSubmit = document.getElementById('btnSubmitReparacion') || e.target.querySelector('button[type="submit"]');

    const hiddenFailure = document.getElementById('repFailureTypeHidden');
    if (!hiddenFailure.value || hiddenFailure.value.trim() === '') {
        const checks = Array.from(document.querySelectorAll('.chk-falla:checked')).map(c => c.value);
        hiddenFailure.value = checks.length > 0 ? mapearFallaABackend(checks[0]) : 'Otro';
    }

    // 1. Abrir pestaña en blanco DENTRO del gesto del usuario (Evita bloqueo de popups)
    const ticketWindow = window.open('about:blank', '_blank');
    try {
        if (ticketWindow && ticketWindow.document) {
            ticketWindow.document.title = 'Cargando ticket...';
            ticketWindow.document.body.innerHTML = '<p style="font-family:sans-serif;text-align:center;margin-top:40px;color:#555">Generando orden...</p>';
        }
    } catch (_) {}

    const formData = new FormData(form);

    // Fotos tomadas con la cámara: se suben junto con las demás evidencias (etapa "antes")
    fotosAntes.forEach((foto, i) => formData.append('evidencias[]', foto.blob, `camara_antes_${i + 1}.jpg`));

    // 2. Agregar clave de idempotencia (evita duplicados por doble clic)
    if (typeof generateIdempotencyKey === 'function' && !formData.has('idempotency_key')) {
        formData.append('idempotency_key', generateIdempotencyKey());
    }

    setButtonLoading(btnSubmit, true, 'Registrando orden...');

    try {
        const res = await fetch('../api/reparaciones.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        if (!res.ok) {
            throw new Error(`HTTP Error ${res.status}`);
        }

        const result = await res.json();
        
        // --- IMPRIMIR EN CONSOLA PARA DEPURAR ---
        console.log("Respuesta del servidor (reparaciones):", result); 

        if (result.status === 'ok' || result.success) {
            const idOrden = result.repair_id || result.id_reparacion || result.id || (result.data ? result.data.id : null);
            const codigoOrden = result.repair_code || (result.data ? result.data.repair_code : 'la orden');
            const waUrlNueva = (result.notificacion && result.notificacion.whatsapp_url) ? result.notificacion.whatsapp_url : null;

            cerrarModalReparacion();
            cargarReparaciones();

            // 3. SI HAY ID, REDIRIGIR LA PESTAÑA INMEDIATAMENTE AL TICKET
            if (idOrden && ticketWindow && !ticketWindow.closed) {
                ticketWindow.location.href = `ticket_reparacion.php?id=${idOrden}`;
            } else if (!idOrden) {
                if (ticketWindow && !ticketWindow.closed) ticketWindow.close();
                console.warn("El backend no devolvió el ID de la orden. Revisa api/reparaciones.php");
            }

         // 4. Mostrar alerta de confirmación independiente (sin congelar la pestaña)
            Swal.fire({
                title: '¡Orden Creada!',
                html: `
                    <p class="text-xs text-slate-600">Se registró correctamente <strong>${codigoOrden}</strong>.</p>
                    ${waUrlNueva
                        ? `<div class="mt-3">
                            <a href="${waUrlNueva}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                                📲 Enviar comprobante por WhatsApp
                            </a>
                        </div>`
                        : ''
                    }
                `,
                icon: 'success',
                showCloseButton: true,
                showCancelButton: !!idOrden,
                confirmButtonText: idOrden ? '🖨️ Ver / Imprimir Ticket' : 'Entendido',
                cancelButtonText: 'Cerrar',
                confirmButtonColor: '#4f46e5',
                cancelButtonColor: '#1e293b',
                didOpen: (popup) => {
                    if (popup.parentElement) {
                        popup.parentElement.style.setProperty('z-index', '1000001', 'important');
                    }
                }
            }).then((alertResult) => {
                if (alertResult.isConfirmed && idOrden) {
                    // Al abrirse dentro del clic del usuario con noopener, Chrome NO bloquea ni congela la ventana principal
                    window.open(`ticket_reparacion.php?id=${idOrden}`, '_blank', 'noopener,noreferrer,width=450,height=720');
                }
            });
        } else {
            // Error reportado por el servidor
            if (ticketWindow && !ticketWindow.closed) ticketWindow.close();
            Swal.fire({ 
                icon: 'error', 
                title: 'Error al registrar', 
                text: result.message || 'No se pudo crear la orden',
                didOpen: (popup) => {
                    if (popup.parentElement) popup.parentElement.style.setProperty('z-index', '1000001', 'important');
                }
            });
        }
    } catch (error) {
        // Error de red o fallo en el parseo
        if (ticketWindow && !ticketWindow.closed) ticketWindow.close();
        console.error('Error al registrar orden de reparación:', error);
        Swal.fire({ 
            icon: 'error', 
            title: 'Error de conexión', 
            text: 'Ocurrió un error inesperado al procesar la orden.',
            didOpen: (popup) => {
                if (popup.parentElement) popup.parentElement.style.setProperty('z-index', '1000001', 'important');
            }
        });
    } finally {
        setButtonLoading(btnSubmit, false);
    }
});

cargarDatosIniciales();
</script>

<script src="../assets/js/reparacion-rapida.js?v=20261214"></script>

<?php require_once '../includes/footer.php'; ?>