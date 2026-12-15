<?php
require_once __DIR__ . '/../api/config/auth_guard.php';

if (currentUserIsWorker()) {
    http_response_code(403);
    exit('No tienes permisos para acceder a Repuestos.');
}
require_once '../includes/header.php';
?>
<!-- Gestión de repuestos (feature/jhon-repuestos-stock): stock, entradas/salidas y consumo en reparaciones.
     Repuestos, Fundas y Micas comparten este flujo. Usa ../api/reparacion_repuestos.php -->

<div class="max-w-6xl mx-auto space-y-5" data-nx-module="repuestos">

    <!-- Encabezado -->
    <header class="nx-page-header flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">INVENTARIO</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Repuestos</h1>
            <p class="text-xs text-slate-500 mt-0.5">Controla existencias de repuestos, fundas y micas, registra su uso en reparaciones y consulta cada movimiento.</p>
        </div>
        <?php if ($isAdmin): ?>
        <div class="nx-actions flex gap-2 flex-wrap">
            <button type="button" onclick="abrirMovimientoStock()" class="px-5 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold shadow-xs cursor-pointer">Entrada / salida</button>
            <button type="button" onclick="abrirNuevoRepuesto()" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">Nuevo repuesto</button>
        </div>
        <?php endif; ?>
    </header>

    <!-- Resumen -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4" role="group" aria-label="Resumen de existencias de repuestos">
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">REPUESTOS</span>
            <h3 id="resRepuestos" class="text-3xl font-extrabold text-slate-900 mt-1">—</h3>
        </div>
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">UNIDADES</span>
            <h3 id="resUnidades" class="text-3xl font-extrabold text-slate-900 mt-1">—</h3>
        </div>
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">STOCK BAJO</span>
            <h3 id="resBajo" class="text-3xl font-extrabold text-amber-500 mt-1">—</h3>
        </div>
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">SIN STOCK</span>
            <h3 id="resSinStock" class="text-3xl font-extrabold text-rose-500 mt-1">—</h3>
        </div>
    </div>

    <!-- Usar repuestos en una reparación -->
    <section class="nx-card nx-section bg-white rounded-2xl p-5 border border-slate-100 shadow-xs space-y-4" aria-labelledby="repuestosOrdenTitulo">
        <div>
            <h2 id="repuestosOrdenTitulo" class="text-sm font-bold text-slate-900">Usar repuestos en una reparación</h2>
            <p class="text-xs text-slate-500 mt-1">Selecciona una orden o busca su código. Al agregar un repuesto se descuenta del stock; al quitarlo, vuelve al stock.</p>
        </div>
        <div class="nx-filters grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <div class="sm:col-span-2">
                <label for="selOrden" class="block text-[11px] font-semibold text-slate-600 mb-1">Orden de reparación</label>
                <select id="selOrden" onchange="cargarOrden(this.value)" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                    <option value="">Cargando órdenes...</option>
                </select>
            </div>
            <div>
                <label for="codigoOrden" class="block text-[11px] font-semibold text-slate-600 mb-1">Código del comprobante</label>
                <div class="flex gap-2">
                    <input type="text" id="codigoOrden" placeholder="REP-000000" autocomplete="off" class="w-full min-w-0 p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none uppercase">
                    <button type="button" onclick="escanearOrden()" title="Escanear con cámara" aria-label="Escanear comprobante con la cámara" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer">📷</button>
                </div>
            </div>
        </div>

        <div id="panelOrden" class="hidden space-y-4">
            <div id="infoOrden" class="rounded-xl border border-slate-100 p-3 text-xs text-slate-600"></div>

            <div id="formUsar" class="grid grid-cols-1 sm:grid-cols-6 gap-3 items-end">
                <div class="sm:col-span-4">
                    <label for="selRepuesto" class="block text-[11px] font-semibold text-slate-600 mb-1">Repuesto</label>
                    <select id="selRepuesto" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer"></select>
                </div>
                <div>
                    <label for="cantUsar" class="block text-[11px] font-semibold text-slate-600 mb-1">Cantidad</label>
                    <input type="number" id="cantUsar" min="1" value="1" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
                <button type="button" id="btnUsar" onclick="usarRepuesto()" class="px-4 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold cursor-pointer">Agregar</button>
            </div>
            <p id="avisoEntregada" class="hidden text-xs font-semibold text-amber-600" role="status">Esta orden ya fue entregada o anulada: sus repuestos no se pueden cambiar.</p>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                        <tr>
                            <th class="p-3">Repuesto</th>
                            <th class="p-3 text-right">Cant.</th>
                            <th class="p-3 text-right">P. unit.</th>
                            <th class="p-3 text-right">Subtotal</th>
                            <th class="p-3">Agregado por</th>
                            <th class="p-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="listaUsados" class="divide-y divide-slate-100 text-slate-700"></tbody>
                    <tfoot>
                        <tr class="border-t border-slate-100">
                            <td colspan="3" class="p-3 text-right font-semibold text-slate-500">Repuestos de esta orden</td>
                            <td id="subtotalOrden" class="p-3 text-right font-extrabold text-slate-900">S/ 0.00</td>
                            <td colspan="2" class="p-3 text-[11px] text-slate-400">Referencia: el total de la orden no cambia.</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p id="avisoSubtotal" class="hidden text-xs font-semibold text-amber-600" role="status"></p>
            <div id="bloqueQuitados" class="hidden">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">Quitados de esta orden</p>
                <ul id="listaQuitados" class="space-y-1 text-xs text-slate-500"></ul>
            </div>
        </div>
    </section>

    <?php if ($isAdmin): ?>
    <!-- Repuestos que siguen descontados en órdenes eliminadas (solo administrador) -->
    <div id="bloqueHuerfanos" class="nx-card nx-section hidden bg-white rounded-2xl p-5 border border-amber-200 shadow-xs space-y-3">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Repuestos en órdenes eliminadas</h2>
            <p class="text-xs text-slate-500">Estas órdenes se eliminaron con repuestos todavía descontados. Si las piezas no se usaron, devuélvelas al stock.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                    <tr>
                        <th class="p-3">Orden</th>
                        <th class="p-3">Repuesto</th>
                        <th class="p-3 text-right">Cant.</th>
                        <th class="p-3">Eliminada</th>
                        <th class="p-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody id="listaHuerfanos" class="divide-y divide-slate-100 text-slate-700"></tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Filtros -->
    <section class="nx-card nx-section bg-white rounded-2xl p-5 border border-slate-100 shadow-xs" aria-labelledby="repuestosExistenciasTitulo">
        <div class="mb-4">
            <h2 id="repuestosExistenciasTitulo" class="text-sm font-bold text-slate-900">Existencias de repuestos</h2>
            <p class="text-xs text-slate-500 mt-1">Busca una pieza, revisa su stock mínimo o abre su historial de entradas y salidas.</p>
        </div>
    <div class="nx-filters grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="sm:col-span-2">
            <label for="filtroTexto" class="block text-[11px] font-semibold text-slate-600 mb-1">Buscar repuesto</label>
            <input type="text" id="filtroTexto" data-nx-search oninput="pintarRepuestos()" placeholder="Nombre o código..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label for="filtroCategoria" class="block text-[11px] font-semibold text-slate-600 mb-1">Categoría</label>
            <select id="filtroCategoria" onchange="pintarRepuestos()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todas</option>
                <option value="Repuestos">Repuestos</option>
                <option value="Fundas">Fundas</option>
                <option value="Micas">Micas</option>
            </select>
        </div>
        <div>
            <label for="filtroEstado" class="block text-[11px] font-semibold text-slate-600 mb-1">Estado de stock</label>
            <select id="filtroEstado" onchange="pintarRepuestos()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todos</option>
                <option value="bajo">Stock bajo</option>
                <option value="sin">Sin stock</option>
            </select>
        </div>
    </div>
    </section>

    <!-- Tabla de repuestos -->
    <div class="nx-card bg-white rounded-2xl border border-slate-100 shadow-xs overflow-x-auto">
        <table data-nx-table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                <tr>
                    <th class="p-4">Código</th>
                    <th class="p-4">Repuesto</th>
                    <th class="p-4 text-right">Stock</th>
                    <th class="p-4 text-right">Mínimo</th>
                    <?php if ($isAdmin): ?><th class="p-4 text-right">Costo</th><?php endif; ?>
                    <th class="p-4 text-right">P. venta</th>
                    <th class="p-4">Estado</th>
                    <th class="p-4 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody id="listaRepuestos" class="divide-y divide-slate-100 text-slate-700">
                <tr><td colspan="<?= $isAdmin ? 8 : 7 ?>" class="py-12 text-center text-slate-400">Cargando repuestos...</td></tr>
            </tbody>
        </table>
    </div>

    <!-- Movimientos de repuestos -->
    <section class="nx-card nx-section bg-white rounded-2xl p-5 border border-slate-100 shadow-xs space-y-3" aria-labelledby="repuestosMovimientosTitulo">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
            <div>
                <h2 id="repuestosMovimientosTitulo" class="text-sm font-bold text-slate-900">Historial de movimientos</h2>
                <p class="text-xs text-slate-500 mt-1">Últimas 200 entradas, salidas y consumos en reparaciones. Filtra por pieza para seguir su recorrido.</p>
            </div>
            <div>
            <label for="filtroMovRepuesto" class="block text-[11px] font-semibold text-slate-600 mb-1">Repuesto del historial</label>
            <select id="filtroMovRepuesto" onchange="cargarMovimientos()" class="p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer sm:w-72">
                <option value="">Todos los repuestos</option>
            </select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                    <tr>
                        <th class="p-3">Fecha</th>
                        <th class="p-3">Repuesto</th>
                        <th class="p-3">Tipo</th>
                        <th class="p-3 text-right">Cant.</th>
                        <th class="p-3 text-right">Stock final</th>
                        <th class="p-3">Motivo</th>
                    </tr>
                </thead>
                <tbody id="listaMovimientos" class="divide-y divide-slate-100 text-slate-700">
                    <tr><td colspan="6" class="py-8 text-center text-slate-400">Cargando movimientos...</td></tr>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script src="../assets/js/escaner-codigos.js?v=20261113b"></script>
<script>
const ES_ADMIN = <?php echo $isAdmin ? 'true' : 'false'; ?>;
const API_REP = '../api/reparacion_repuestos.php';
const SWAL_Z = { container: 'z-[99999]' };
let repuestos = [];
let ordenActual = null;
let repuestosConfirmados = false;
let errorCargaRepuestos = false;

const estadosOrden = { recibido: 'Recibido', en_reparacion: 'En reparación', reparado: 'Reparado', entregado: 'Entregado' };
const motivos = {
    uso_tecnico: 'Usado en reparación',
    stock_inicial: 'Stock inicial',
    ajuste_positivo: 'Ajuste (+)',
    ajuste_negativo: 'Ajuste (−) / merma',
    compra: 'Compra',
    venta: 'Venta',
    'devolución': 'Devolución de venta',
    'anulación': 'Anulación'
};

function esc(valor) {
    return String(valor ?? '')
        .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}
const soles = n => 'S/ ' + Number(n || 0).toFixed(2);

async function api(url, opciones = {}) {
    const res = await fetch(url, { cache: 'no-store', ...opciones });
    let json = {};
    try { json = await res.json(); } catch (_) {}
    if (!res.ok || json.status !== 'ok') throw new Error(json.message || 'No se pudo completar la operación.');
    return json;
}
const enviar = datos => api(API_REP, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(datos) });

function avisoError(error) {
    Swal.fire({ icon: 'error', title: 'No se pudo', text: error.message, customClass: SWAL_Z });
}
function avisoOk(texto) {
    Swal.fire({ icon: 'success', title: texto, timer: 1400, showConfirmButton: false, customClass: SWAL_Z });
}

// ---------- Repuestos ----------
async function cargarRepuestos() {
    try {
        const { data } = await api(`${API_REP}?action=repuestos`);
        if (!Array.isArray(data)) throw new Error('La respuesta de repuestos no es válida.');
        repuestos = data;
        repuestosConfirmados = true;
        errorCargaRepuestos = false;
    } catch (error) {
        errorCargaRepuestos = true;
        document.getElementById('listaRepuestos').innerHTML = `<tr><td colspan="${ES_ADMIN ? 8 : 7}" data-nx-error class="nx-empty py-12 text-center text-rose-500"><strong class="block">No se pudieron cargar los repuestos</strong><span class="block mt-1">${esc(error.message)} ${repuestosConfirmados ? 'Se conservan las últimas cifras confirmadas. ' : ''}Vuelve a cargar la página para reintentar.</span></td></tr>`;
        return;
    }
    pintarResumen();
    pintarRepuestos();
    pintarSelectRepuestos();
}

function pintarResumen() {
    document.getElementById('resRepuestos').textContent = repuestos.length;
    document.getElementById('resUnidades').textContent = repuestos.reduce((s, r) => s + Number(r.quantity), 0);
    document.getElementById('resBajo').textContent = repuestos.filter(r => r.bajo && Number(r.quantity) > 0).length;
    document.getElementById('resSinStock').textContent = repuestos.filter(r => Number(r.quantity) <= 0).length;
}

function etiquetaEstado(r) {
    if (Number(r.quantity) <= 0) return '<span class="px-2 py-1 rounded-lg bg-rose-50 text-rose-600 font-bold text-[10px] whitespace-nowrap">SIN STOCK</span>';
    if (r.bajo) return '<span class="px-2 py-1 rounded-lg bg-amber-50 text-amber-600 font-bold text-[10px] whitespace-nowrap">STOCK BAJO</span>';
    return '<span class="px-2 py-1 rounded-lg bg-emerald-50 text-emerald-600 font-bold text-[10px]">OK</span>';
}

function pintarRepuestos() {
    if (!repuestosConfirmados || errorCargaRepuestos) return;
    const texto = document.getElementById('filtroTexto').value.trim().toLowerCase();
    const estado = document.getElementById('filtroEstado').value;
    const categoria = document.getElementById('filtroCategoria').value;
    const lista = repuestos.filter(r => {
        if (texto && !`${r.name} ${r.code}`.toLowerCase().includes(texto)) return false;
        if (categoria && r.category !== categoria) return false;
        if (estado === 'sin' && Number(r.quantity) > 0) return false;
        if (estado === 'bajo' && !(r.bajo && Number(r.quantity) > 0)) return false;
        return true;
    });
    const cuerpo = document.getElementById('listaRepuestos');
    if (!lista.length) {
        cuerpo.innerHTML = `<tr><td colspan="${ES_ADMIN ? 8 : 7}" class="nx-empty py-12 text-center text-slate-400"><strong class="block text-slate-700">${repuestos.length ? 'Ningún repuesto coincide con los filtros' : 'Aún no hay repuestos, fundas o micas registrados'}</strong><span class="block mt-1">${repuestos.length ? 'Prueba otro nombre o código, o selecciona todas las categorías y estados.' : (ES_ADMIN ? 'Usa «Nuevo repuesto» o registra un producto en la categoría Repuestos, Fundas o Micas.' : 'Las piezas registradas en el inventario aparecerán aquí.')}</span></td></tr>`;
        return;
    }
    cuerpo.innerHTML = lista.map(r => `
        <tr>
            <td class="p-4 font-mono text-[11px] whitespace-nowrap">${esc(r.code)}</td>
            <td class="p-4 font-semibold">${esc(r.name)} <span class="ml-1 text-[10px] font-bold text-slate-400 uppercase">${esc(r.category || '')}</span></td>
            <td class="p-4 text-right font-bold">${Number(r.quantity)}</td>
            <td class="p-4 text-right">${r.min_stock === null ? '<span class="text-slate-400">—</span>' : Number(r.min_stock)}</td>
            ${ES_ADMIN ? `<td class="p-4 text-right whitespace-nowrap">${soles(r.cost_price)}</td>` : ''}
            <td class="p-4 text-right whitespace-nowrap">${soles(r.sale_price)}</td>
            <td class="p-4">${etiquetaEstado(r)}</td>
            <td class="p-4 text-right whitespace-nowrap">
                ${ES_ADMIN ? `
                <button type="button" onclick="abrirMovimientoStock(${r.id}, 'entrada')" class="px-2 py-1 border border-slate-200 rounded-lg text-[11px] font-bold cursor-pointer" title="Entrada">+ Entrada</button>
                <button type="button" onclick="abrirMovimientoStock(${r.id}, 'salida')" class="px-2 py-1 border border-slate-200 rounded-lg text-[11px] font-bold cursor-pointer" title="Salida">− Salida</button>
                <button type="button" onclick="editarMinimo(${r.id})" class="px-2 py-1 border border-slate-200 rounded-lg text-[11px] font-bold cursor-pointer" title="Stock mínimo">Mínimo</button>` : ''}
                <button type="button" onclick="verMovimientos(${r.id})" class="px-2 py-1 border border-slate-200 rounded-lg text-[11px] font-bold cursor-pointer" title="Movimientos">Historial</button>
            </td>
        </tr>`).join('');
}

function pintarSelectRepuestos() {
    const conStock = repuestos.filter(r => Number(r.quantity) > 0);
    document.getElementById('selRepuesto').innerHTML = conStock.length
        ? conStock.map(r => `<option value="${r.id}">[${esc(r.category || 'Repuestos')}] ${esc(r.name)} — ${esc(r.code)} (stock ${Number(r.quantity)} · ${soles(r.sale_price)})</option>`).join('')
        : '<option value="">No hay repuestos con stock</option>';

    const filtro = document.getElementById('filtroMovRepuesto');
    const elegido = filtro.value;
    filtro.innerHTML = '<option value="">Todos los repuestos</option>' +
        repuestos.map(r => `<option value="${r.id}">${esc(r.name)} — ${esc(r.code)}</option>`).join('');
    filtro.value = elegido;
}

// ---------- Nuevo repuesto (admin) ----------
// previo: datos ya escritos, para volver al formulario sin perderlos
async function abrirNuevoRepuesto(previo = null) {
    const campo = (id, etiqueta, extra = '') => `
        <label style="display:block;text-align:left;font-size:12px;font-weight:700;margin:10px 0 4px">${etiqueta}</label>
        <input id="${id}" class="swal2-input" style="width:100%;margin:0" ${extra}>`;
    const { value: datos } = await Swal.fire({
        title: 'Nuevo producto (repuesto, funda o mica)',
        html: '<label for="nrCategoria" style="display:block;text-align:left;font-size:12px;font-weight:700;margin:10px 0 4px">Categoría *</label>' +
              '<select id="nrCategoria" class="swal2-select" style="width:100%;margin:0"><option>Repuestos</option><option>Fundas</option><option>Micas</option></select>' +
              campo('nrNombre', 'Nombre *', 'maxlength="255" placeholder="Ej. Pantalla Samsung A10"') +
              campo('nrCodigo', 'Código (vacío = PRD automático)', 'maxlength="64" placeholder="Código de barras o interno"') +
              '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">' +
              '<div>' + campo('nrCantidad', 'Stock inicial', 'type="number" min="0" value="0"') + '</div>' +
              '<div>' + campo('nrMinimo', 'Stock mínimo', 'type="number" min="0" placeholder="Ej. 2"') + '</div>' +
              '<div>' + campo('nrCosto', 'Costo (S/)', 'type="number" min="0" step="0.01" value="0"') + '</div>' +
              '<div>' + campo('nrVenta', 'Precio de venta (S/) *', 'type="number" min="0.01" step="0.01"') + '</div>' +
              '</div>',
        showCancelButton: true,
        confirmButtonText: 'Guardar',
        cancelButtonText: 'Cancelar',
        customClass: SWAL_Z,
        focusConfirm: false,
        didOpen: () => {
            if (!previo) return;
            const poner = (id, valor) => { document.getElementById(id).value = valor ?? ''; };
            poner('nrCategoria', previo.category); poner('nrNombre', previo.name); poner('nrCodigo', previo.code);
            poner('nrCantidad', previo.quantity); poner('nrMinimo', previo.min_stock);
            poner('nrCosto', previo.cost_price); poner('nrVenta', previo.sale_price);
        },
        preConfirm: () => {
            const v = id => document.getElementById(id).value.trim();
            if (!v('nrNombre')) return Swal.showValidationMessage('Escribe el nombre del repuesto.');
            if (/[<>]/.test(v('nrNombre') + v('nrCodigo'))) return Swal.showValidationMessage('El nombre y el código no pueden contener los signos < o >.');
            if (!(Number(v('nrVenta')) > 0)) return Swal.showValidationMessage('El precio de venta debe ser mayor que 0.');
            return {
                action: 'crear', category: document.getElementById('nrCategoria').value, name: v('nrNombre'), code: v('nrCodigo'),
                quantity: Number(v('nrCantidad') || 0), min_stock: v('nrMinimo'),
                cost_price: Number(v('nrCosto') || 0), sale_price: Number(v('nrVenta'))
            };
        }
    });
    if (!datos) return;

    // Aviso: costo mayor que el precio de venta (suele ser un error de tipeo, como un cero de más)
    if (datos.cost_price > datos.sale_price) {
        const aviso = await Swal.fire({
            icon: 'warning',
            title: 'El costo es mayor que el precio de venta',
            html: `Costo <b>${soles(datos.cost_price)}</b> y precio de venta <b>${soles(datos.sale_price)}</b>: se vendería con pérdida.<br>¿Lo guardas igual o lo corriges?`,
            showDenyButton: true,
            confirmButtonText: 'Corregir',
            denyButtonText: 'Guardar igual',
            denyButtonColor: '#475569',
            customClass: SWAL_Z
        });
        if (aviso.isConfirmed) return abrirNuevoRepuesto(datos);
        if (!aviso.isDenied) return;
    }

    try {
        const r = await enviar(datos);
        avisoOk(`Repuesto ${r.code} registrado`);
        await cargarRepuestos();
        cargarMovimientos();
    } catch (error) { avisoError(error); }
}

// ---------- Entrada / salida manual (admin) ----------
async function abrirMovimientoStock(productId = '', tipo = 'entrada') {
    if (!repuestos.length) return avisoError(new Error('Primero registra un repuesto.'));
    const opciones = repuestos.map(r => `<option value="${r.id}" ${String(r.id) === String(productId) ? 'selected' : ''}>${esc(r.name)} — stock ${Number(r.quantity)}</option>`).join('');
    const { value: datos } = await Swal.fire({
        title: 'Entrada / salida de stock',
        html: `
            <div style="text-align:left;font-size:12px">
                <label style="display:block;font-weight:700;margin:6px 0 4px">Repuesto</label>
                <select id="msRepuesto" class="swal2-select" style="width:100%;margin:0">${opciones}</select>
                <label style="display:block;font-weight:700;margin:10px 0 4px">Movimiento</label>
                <select id="msMotivo" class="swal2-select" style="width:100%;margin:0">
                    <option value="entrada|ajuste_positivo" ${tipo === 'entrada' ? 'selected' : ''}>Entrada · llegó mercadería / ajuste (+)</option>
                    <option value="entrada|stock_inicial">Entrada · stock inicial</option>
                    <option value="salida|ajuste_negativo" ${tipo === 'salida' ? 'selected' : ''}>Salida · merma, dañado o ajuste (−)</option>
                </select>
                <label style="display:block;font-weight:700;margin:10px 0 4px">Cantidad</label>
                <input id="msCantidad" type="number" min="1" value="1" class="swal2-input" style="width:100%;margin:0">
                <p style="margin-top:10px;opacity:.7">Las compras a proveedores se registran en <b>Compras</b>. El uso en reparaciones se registra arriba, en la orden.</p>
            </div>`,
        showCancelButton: true,
        confirmButtonText: 'Guardar',
        cancelButtonText: 'Cancelar',
        customClass: SWAL_Z,
        focusConfirm: false,
        preConfirm: () => {
            const [accion, motivo] = document.getElementById('msMotivo').value.split('|');
            const cantidad = Number(document.getElementById('msCantidad').value);
            if (!(cantidad > 0) || !Number.isInteger(cantidad)) return Swal.showValidationMessage('La cantidad debe ser un número entero mayor que 0.');
            return { action: accion, reason: motivo, quantity: cantidad, product_id: Number(document.getElementById('msRepuesto').value) };
        }
    });
    if (!datos) return;
    try {
        const r = await enviar(datos);
        avisoOk(`Stock actualizado: ${r.stock}`);
        await cargarRepuestos();
        cargarMovimientos();
    } catch (error) { avisoError(error); }
}

async function editarMinimo(productId) {
    const r = repuestos.find(x => Number(x.id) === Number(productId));
    if (!r) return;
    const { value: minimo, isConfirmed } = await Swal.fire({
        title: 'Stock mínimo',
        text: `${r.name}: avisar cuando queden esta cantidad o menos. Déjalo vacío para no avisar.`,
        input: 'number',
        inputValue: r.min_stock ?? '',
        inputAttributes: { min: 0, step: 1 },
        showCancelButton: true,
        confirmButtonText: 'Guardar',
        cancelButtonText: 'Cancelar',
        customClass: SWAL_Z
    });
    if (!isConfirmed) return;
    try {
        await enviar({ action: 'minimo', product_id: r.id, min_stock: minimo === '' ? null : Number(minimo) });
        avisoOk('Stock mínimo guardado');
        cargarRepuestos();
    } catch (error) { avisoError(error); }
}

// ---------- Movimientos ----------
function verMovimientos(productId) {
    document.getElementById('filtroMovRepuesto').value = String(productId);
    cargarMovimientos();
    document.getElementById('listaMovimientos').closest('.rounded-2xl').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

async function cargarMovimientos() {
    const productId = document.getElementById('filtroMovRepuesto').value;
    const cuerpo = document.getElementById('listaMovimientos');
    try {
        const filas = (await api(`${API_REP}?action=movimientos${productId ? `&product_id=${productId}` : ''}`)).data;
        if (!filas.length) {
            cuerpo.innerHTML = '<tr><td colspan="6" class="nx-empty py-8 text-center text-slate-400"><strong class="block text-slate-700">No hay movimientos para mostrar</strong><span class="block mt-1">Las entradas, salidas y consumos de los repuestos aparecerán aquí.</span></td></tr>';
            return;
        }
        cuerpo.innerHTML = filas.map(m => {
            let motivo = motivos[m.reason] || m.reason;
            if (m.repair_code) motivo = m.reason === 'uso_tecnico' ? `Usado en ${m.repair_code}` : `Devuelto de ${m.repair_code}`;
            const entrada = m.type === 'entrada';
            return `
                <tr>
                    <td class="p-3 whitespace-nowrap">${esc(String(m.created_at || '').slice(0, 16))}</td>
                    <td class="p-3">${esc(m.name)} <span class="font-mono text-[10px] text-slate-400">${esc(m.code)}</span></td>
                    <td class="p-3 font-bold ${entrada ? 'text-emerald-600' : 'text-rose-600'}">${entrada ? 'Entrada' : 'Salida'}</td>
                    <td class="p-3 text-right font-bold">${entrada ? '+' : '−'}${Number(m.quantity)}</td>
                    <td class="p-3 text-right">${m.stock_resultante ?? '—'}</td>
                    <td class="p-3">${esc(motivo)}</td>
                </tr>`;
        }).join('');
    } catch (error) {
        cuerpo.innerHTML = `<tr><td colspan="6" class="py-8 text-center text-rose-500">${esc(error.message)}</td></tr>`;
    }
}

// ---------- Repuestos en una orden ----------
async function cargarOrdenes() {
    const sel = document.getElementById('selOrden');
    try {
        const ordenes = (await api(`${API_REP}?action=ordenes`)).data;
        sel.innerHTML = '<option value="">— Elige una orden —</option>' + ordenes.map(o =>
            `<option value="${o.id}">${esc(o.repair_code)} · ${esc(o.client_name || 'Sin cliente')} · ${esc(`${o.device_type || ''} ${o.device_description || ''}`.trim())} · ${esc(estadosOrden[o.status] || o.status)}</option>`
        ).join('');
    } catch (error) {
        sel.innerHTML = `<option value="">${esc(error.message)}</option>`;
    }
}

// Cada carga lleva un número; si llega la respuesta de una carga anterior, se ignora
let cargaOrdenActual = 0;

function limpiarOrden() {
    ordenActual = null;
    document.getElementById('panelOrden').classList.add('hidden');
    document.getElementById('selOrden').value = '';
}

async function cargarOrden(id, codigo = '') {
    const panel = document.getElementById('panelOrden');
    const carga = ++cargaOrdenActual;
    // Recargar la misma orden (tras agregar o quitar) no oculta el panel
    const mismaOrden = !codigo && ordenActual && String(ordenActual.id) === String(id);
    if (!mismaOrden) {
        // Otra orden: se oculta el panel y se olvida la anterior antes de consultar,
        // para que "Agregar" nunca apunte a la orden equivocada
        ordenActual = null;
        panel.classList.add('hidden');
    }
    if (!id && !codigo) { limpiarOrden(); return; }
    try {
        const params = codigo ? `code=${encodeURIComponent(codigo)}` : `repair_id=${encodeURIComponent(id)}`;
        const { data } = await api(`${API_REP}?action=orden&${params}`);
        if (carga !== cargaOrdenActual) return;
        ordenActual = data.orden;
        pintarOrden(data);
        panel.classList.remove('hidden');
        const sel = document.getElementById('selOrden');
        sel.value = [...sel.options].some(o => o.value === String(ordenActual.id)) ? String(ordenActual.id) : '';
    } catch (error) {
        if (carga !== cargaOrdenActual) return;
        limpiarOrden();
        avisoError(error);
    }
}

let usadosActuales = [];
function pintarOrden({ orden, repuestos: usados, subtotal, quitados = [] }) {
    usadosActuales = usados;
    const entregada = ['entregado', 'anulado'].includes(orden.status);
    document.getElementById('infoOrden').innerHTML = `
        <div class="flex flex-wrap gap-x-6 gap-y-1">
            <span><b>${esc(orden.repair_code)}</b></span>
            <span>Cliente: <b>${esc(orden.client_name || '—')}</b></span>
            <span>Equipo: <b>${esc(`${orden.device_type || ''} ${orden.device_description || ''}`.trim() || '—')}</b></span>
            <span>Técnico: <b>${esc(orden.technician_name || 'Sin asignar')}</b></span>
            <span>Estado: <b>${esc(estadosOrden[orden.status] || orden.status)}</b></span>
            <span>Total de la orden: <b>${soles(orden.total_amount)}</b></span>
        </div>`;
    document.getElementById('formUsar').classList.toggle('hidden', entregada);
    document.getElementById('avisoEntregada').classList.toggle('hidden', !entregada);
    document.getElementById('subtotalOrden').textContent = soles(subtotal);

    // Aviso: los repuestos superan lo que se cobra por la orden (solo referencia, no cambia el total)
    const aviso = document.getElementById('avisoSubtotal');
    const total = Number(orden.total_amount || 0);
    const supera = Number(subtotal) > total;
    aviso.classList.toggle('hidden', !supera);
    if (supera) aviso.textContent = `Los repuestos (${soles(subtotal)}) superan el total de la orden (${soles(total)}). Revisa el precio cobrado en Reparaciones.`;

    // Auditoría: quién agregó y quién quitó cada repuesto quitado
    document.getElementById('bloqueQuitados').classList.toggle('hidden', !quitados.length);
    document.getElementById('listaQuitados').innerHTML = quitados.map(q => `
        <li>${esc(q.name)} × ${Number(q.quantity)} — agregado por ${esc(q.user_name || '—')} (${esc(String(q.created_at || '').slice(0, 16))}),
            quitado por <b>${esc(q.removed_by_name || 'sin registro')}</b> (${esc(String(q.deleted_at || '').slice(0, 16))})</li>`).join('');
    document.getElementById('listaUsados').innerHTML = usados.length ? usados.map(u => `
        <tr>
            <td class="p-3">${esc(u.name)} <span class="font-mono text-[10px] text-slate-400">${esc(u.code)}</span></td>
            <td class="p-3 text-right font-bold">${Number(u.quantity)}</td>
            <td class="p-3 text-right">${soles(u.unit_price)}</td>
            <td class="p-3 text-right font-bold">${soles(Number(u.quantity) * Number(u.unit_price))}</td>
            <td class="p-3 text-slate-500">${esc(u.user_name || '—')} · ${esc(String(u.created_at || '').slice(0, 16))}</td>
            <td class="p-3 text-right">${entregada ? '' : `<button type="button" onclick="quitarRepuesto(${u.id})" class="px-2 py-1 border border-slate-200 rounded-lg text-[11px] font-bold text-rose-600 cursor-pointer">Quitar</button>`}</td>
        </tr>`).join('')
        : '<tr><td colspan="6" class="nx-empty py-6 text-center text-slate-400">Esta orden aún no tiene repuestos registrados.</td></tr>';
}

async function usarRepuesto() {
    if (!ordenActual) return;
    const productId = Number(document.getElementById('selRepuesto').value);
    const cantidad = Number(document.getElementById('cantUsar').value);
    if (!productId) return avisoError(new Error('No hay repuestos con stock para agregar.'));
    if (!(cantidad > 0) || !Number.isInteger(cantidad)) return avisoError(new Error('La cantidad debe ser un número entero mayor que 0.'));
    const boton = document.getElementById('btnUsar');
    boton.disabled = true;
    try {
        await enviar({ action: 'usar', repair_id: ordenActual.id, product_id: productId, quantity: cantidad });
        document.getElementById('cantUsar').value = 1;
        await Promise.all([cargarOrden(ordenActual.id), cargarRepuestos()]);
        cargarMovimientos();
    } catch (error) {
        avisoError(error);
    } finally {
        boton.disabled = false;
    }
}

async function quitarRepuesto(partId) {
    const nombre = usadosActuales.find(u => Number(u.id) === Number(partId))?.name || 'El repuesto';
    const confirmar = await Swal.fire({
        icon: 'question',
        title: '¿Quitar repuesto?',
        text: `${nombre} se quitará de la orden y volverá al stock.`,
        showCancelButton: true,
        confirmButtonText: 'Sí, quitar',
        cancelButtonText: 'Cancelar',
        customClass: SWAL_Z
    });
    if (!confirmar.isConfirmed) return;
    try {
        await enviar({ action: 'quitar', part_id: partId });
        await Promise.all([cargarOrden(ordenActual.id), cargarRepuestos()]);
        cargarMovimientos();
    } catch (error) { avisoError(error); }
}

// ---------- Repuestos en órdenes eliminadas (solo administrador) ----------
async function cargarHuerfanos() {
    if (!ES_ADMIN) return;
    try {
        const filas = (await api(`${API_REP}?action=huerfanos`)).data;
        document.getElementById('bloqueHuerfanos').classList.toggle('hidden', !filas.length);
        document.getElementById('listaHuerfanos').innerHTML = filas.map(f => `
            <tr>
                <td class="p-3 font-bold">${esc(f.repair_code)} <span class="text-[10px] text-slate-400">${esc(estadosOrden[f.status] || f.status)}</span></td>
                <td class="p-3">${esc(f.name)} <span class="font-mono text-[10px] text-slate-400">${esc(f.code)}</span></td>
                <td class="p-3 text-right font-bold">${Number(f.quantity)}</td>
                <td class="p-3 whitespace-nowrap">${esc(String(f.orden_eliminada || '').slice(0, 16))}</td>
                <td class="p-3 text-right"><button type="button" onclick="devolverHuerfano(${f.id}, ${Number(f.quantity)})" class="px-2 py-1 border border-slate-200 rounded-lg text-[11px] font-bold cursor-pointer whitespace-nowrap">Devolver al stock</button></td>
            </tr>`).join('');
    } catch (error) {
        console.warn('No se pudieron cargar los repuestos de órdenes eliminadas', error);
    }
}

async function devolverHuerfano(partId, cantidad) {
    const confirmar = await Swal.fire({
        icon: 'question',
        title: '¿Devolver al stock?',
        text: `Se sumarán ${cantidad} unidad(es) al stock. Hazlo solo si las piezas no se usaron.`,
        showCancelButton: true,
        confirmButtonText: 'Sí, devolver',
        cancelButtonText: 'Cancelar',
        customClass: SWAL_Z
    });
    if (!confirmar.isConfirmed) return;
    try {
        await enviar({ action: 'quitar', part_id: partId });
        await Promise.all([cargarHuerfanos(), cargarRepuestos()]);
        cargarMovimientos();
    } catch (error) { avisoError(error); }
}

// Código del comprobante: lector USB (Enter) o cámara
const campoCodigo = document.getElementById('codigoOrden');
campoCodigo.addEventListener('keydown', evento => {
    if (evento.key !== 'Enter') return;
    evento.preventDefault();
    const codigo = campoCodigo.value.trim().toUpperCase().replace(/\s+/g, '');
    if (codigo) cargarOrden('', codigo).then(() => { campoCodigo.value = ''; });
});

function escanearOrden() {
    EscanerCodigos.abrir({
        titulo: 'Escanear comprobante',
        ayuda: 'Acerca el código de barras del comprobante o de la etiqueta del técnico. Se lee solo.',
        alLeer: codigo => cargarOrden('', String(codigo).trim().toUpperCase())
    });
}

(async () => {
    await Promise.all([cargarRepuestos(), cargarOrdenes()]);
    cargarMovimientos();
    cargarHuerfanos();
    // repuestos.php?orden=ID abre directamente esa orden
    const ordenUrl = new URLSearchParams(location.search).get('orden');
    if (ordenUrl) cargarOrden(ordenUrl);
})();
</script>

<?php require_once '../includes/footer.php'; ?>
