<?php 
require_once __DIR__ . '/../api/config/auth_guard.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userRole = strtolower((string)($_SESSION['user_role'] ?? 'user'));

$isAdmin = currentUserIsAdmin();

if (!$isAdmin) {
    header('Location: ../index.php');
    exit;
}

require_once '../includes/header.php'; ?>

<div class="max-w-6xl mx-auto space-y-5 nx-module-content">
    <header class="nx-page-header flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">INVENTARIO · ABASTECIMIENTO</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Compras</h1>
            <p class="text-xs text-slate-500 mt-0.5">Registra mercadería de proveedores y consulta las entradas que alimentan el inventario.</p>
        </div>
        <div class="nx-actions flex flex-wrap gap-2">
            <button type="button" onclick="cargarDatosIniciales()" class="px-4 py-2.5 border border-slate-200 rounded-xl text-xs font-bold cursor-pointer"><i data-lucide="refresh-cw" class="w-4 h-4" aria-hidden="true"></i>Actualizar</button>
            <button type="button" onclick="window.print()" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer">
                Exportar PDF
            </button>
            <button type="button" onclick="abrirModalCompra()" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
                Nueva compra
            </button>
        </div>
    </header>

    <section class="nx-card nx-filters bg-white rounded-2xl p-5 border border-slate-100 shadow-xs" aria-labelledby="tituloFiltrosCompras">
        <div class="mb-4"><h2 id="tituloFiltrosCompras" class="text-sm font-bold">Buscar en el historial</h2><p class="text-xs text-slate-500 mt-1">Combina código, proveedor y fechas para localizar una entrada.</p></div>
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div>
            <label for="filtroCompraCodigo" class="block text-[11px] font-semibold text-slate-600 mb-1">Código de compra</label>
            <input type="text" id="filtroCompraCodigo" data-nx-search oninput="filtrarCompras()" placeholder="Buscar por código..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label for="filtroCompraProveedor" class="block text-[11px] font-semibold text-slate-600 mb-1">Proveedor</label>
            <input type="text" id="filtroCompraProveedor" oninput="filtrarCompras()" placeholder="Buscar por proveedor..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label for="filtroCompraDesde" class="block text-[11px] font-semibold text-slate-600 mb-1">Desde</label>
            <input type="date" id="filtroCompraDesde" onchange="filtrarCompras()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
        </div>
        <div>
            <label for="filtroCompraHasta" class="block text-[11px] font-semibold text-slate-600 mb-1">Hasta</label>
            <input type="date" id="filtroCompraHasta" onchange="filtrarCompras()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
        </div>
        </div>
    </section>

    <!-- Tarjetas de Conteo Resumen -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">COMPRAS CARGADAS</span>
            <h3 id="resumenComprasTotal" class="text-3xl font-extrabold text-slate-900 mt-1">—</h3>
            <p class="text-[11px] text-slate-400 mt-0.5">Últimas entradas registradas</p>
        </div>
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">COINCIDENCIAS</span>
            <h3 id="resumenComprasPagina" class="text-3xl font-extrabold text-indigo-600 mt-1">—</h3>
            <p class="text-[11px] text-slate-400 mt-0.5">Según los filtros actuales</p>
        </div>
    </div>

    <section class="nx-card nx-section bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden" aria-labelledby="tituloHistorialCompras">
        <div class="p-5 border-b border-slate-100"><h2 id="tituloHistorialCompras" class="text-sm font-bold">Historial de compras</h2><p id="estadoCompras" class="text-xs text-slate-500 mt-1" role="status" aria-live="polite" data-state="loading">Cargando entradas registradas…</p></div>
        <div class="overflow-x-auto">
        <table data-nx-table data-nx-summary="off" class="w-full text-left border-collapse text-xs">
            <caption class="sr-only">Compras cargadas con sus códigos, proveedores, importes y acciones.</caption>
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                <tr>
                    <th class="p-4">Código</th>
                    <th class="p-4">Fecha / Hora</th>
                    <th class="p-4">Proveedor</th>
                    <th class="p-4 text-right">Total</th>
                    <th class="p-4 text-center">Registros</th>
                    <th class="p-4 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody id="listaCompras" class="divide-y divide-slate-100 text-slate-700">
                <tr><td colspan="6" class="nx-empty py-12 text-center text-slate-400">Cargando compras…</td></tr>
            </tbody>
        </table>
        </div>

        <!-- Paginación Inferior Beatcell -->
        <div class="p-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center text-[11px] text-slate-500 gap-2">
            <span id="infoPaginacionCompras">Esperando información del historial</span>
            <span>Consulta de compras recientes</span>
        </div>
    </section>
</div>

<!-- Modal para Registrar Entrada / Compra (Lógica y consultas idénticas) -->
<div id="modalNuevaCompra" class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4" role="dialog" aria-modal="true" aria-labelledby="tituloNuevaCompra">
    <div class="nx-card bg-white rounded-2xl max-w-2xl w-full p-6 shadow-xl border border-slate-100 max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center pb-3 border-b border-slate-100 mb-4">
            <div><p class="text-xs text-slate-500">NUEVA COMPRA</p><h3 id="tituloNuevaCompra" class="text-base font-bold text-slate-900">Registrar entrada de mercadería</h3><p class="text-xs text-slate-500 mt-1">Completa el proveedor y agrega los productos al lote antes de procesar.</p></div>
            <button type="button" onclick="cerrarModalCompra()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <form id="formCompra" class="space-y-4">
            <div>
                <label for="compraProveedor" class="block text-xs font-semibold text-slate-600 mb-1">Proveedor *</label>
                <input type="text" id="compraProveedor" placeholder="Ej. Distribuidora Movistar / TechParts" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none" required>
            </div>

            <section class="nx-section p-4 bg-slate-50 rounded-xl border border-slate-200/60 space-y-3" aria-labelledby="tituloProductosCompra">
                <h4 id="tituloProductosCompra" class="text-sm font-bold">1. Agregar productos</h4>
                <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                    <div class="md:col-span-2">
                        <label for="compraProducto" class="block text-xs font-semibold text-slate-600 mb-1">Producto *</label>
                        <select id="compraProducto" class="w-full p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                            <option value="">Seleccione producto</option>
                        </select>
                    </div>
                    <div>
                        <label for="compraCosto" class="block text-xs font-semibold text-slate-600 mb-1">Costo unitario (S/)</label>
                        <input type="number" step="0.01" id="compraCosto" min="0.01" placeholder="0.00" class="w-full p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                    </div>
                    <div>
                        <label for="compraCantidad" class="block text-xs font-semibold text-slate-600 mb-1">Cantidad</label>
                        <input type="number" id="compraCantidad" min="1" value="10" class="w-full p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                    </div>
                    <div class="flex items-end">
                        <button type="button" id="btnAgregarCompra" onclick="agregarAlLote()" class="w-full p-2 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-lg text-xs font-bold transition-colors cursor-pointer">
                            + Añadir
                        </button>
                    </div>
                </div>
                <p id="estadoCatalogoCompra" class="text-xs text-slate-500" role="status" aria-live="polite">Cargando productos…</p>
                <button type="button" id="reintentarCatalogoCompra" onclick="cargarDatosIniciales()" class="text-xs font-semibold text-indigo-600" hidden>Reintentar carga de productos</button>
            </section>

            <section class="nx-section" aria-labelledby="tituloLoteCompra"><h4 id="tituloLoteCompra" class="text-sm font-bold mb-2">2. Revisar lote de compra</h4><div class="border border-slate-200/70 rounded-xl overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="bg-slate-50 text-slate-400 font-semibold uppercase text-[10px]">
                        <tr>
                            <th class="p-2.5">Producto</th>
                            <th class="p-2.5">Costo Unit.</th>
                            <th class="p-2.5">Cant.</th>
                            <th class="p-2.5">Subtotal</th>
                            <th class="p-2.5 text-right">Quitar</th>
                        </tr>
                    </thead>
                    <tbody id="loteCuerpo" class="divide-y divide-slate-100">
                        <tr><td colspan="5" class="nx-empty p-4 text-center text-slate-400">Agrega un producto para comenzar el lote de compra.</td></tr>
                    </tbody>
                </table>
            </div></section>

            <div class="flex justify-between items-center pt-2">
                <span class="text-xs font-semibold text-slate-600">Inversión Total:</span>
                <span id="totalInversion" class="text-xl font-extrabold text-slate-900">S/ 0.00</span>
            </div>

            <div class="nx-actions flex justify-end gap-2 pt-4 border-t border-slate-100">
                <button type="button" onclick="cerrarModalCompra()" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" id="btnSubmitCompra" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold transition-colors cursor-pointer">Procesar Entrada</button>
            </div>
        </form>
    </div>
</div>

<script>
let todasCompras = [];
let catalogoProductos = [];
let loteCompras = [];
let comprasCargadas = false;

function escCompra(valor) {
    return String(valor ?? '').replace(/[&<>"']/g, caracter => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[caracter]));
}

async function cargarDatosIniciales() {
    const historial = cargarHistorialCompras();
    const selector = document.getElementById('compraProducto');
    const estado = document.getElementById('estadoCatalogoCompra');
    selector.disabled = true;
    document.getElementById('btnAgregarCompra').disabled = true;
    document.getElementById('reintentarCatalogoCompra').hidden = true;
    estado.textContent = 'Cargando productos disponibles…';
    try {
        const resProd = await fetch('../api/productos.php');
        const jsonProd = await resProd.json();
        if (!resProd.ok || jsonProd.status !== 'ok' || !Array.isArray(jsonProd.data)) throw new Error('Catálogo no disponible.');
        catalogoProductos = jsonProd.data;
        selector.innerHTML = '<option value="">Seleccione producto</option>' +
            catalogoProductos.map(p => `<option value="${Number(p.id)}">${escCompra(p.name)} (Stock actual: ${escCompra(p.quantity)})</option>`).join('');
        selector.disabled = catalogoProductos.length === 0;
        document.getElementById('btnAgregarCompra').disabled = catalogoProductos.length === 0;
        estado.textContent = catalogoProductos.length ? 'Selecciona un producto y completa costo y cantidad.' : 'No hay productos disponibles para agregar. Revisa el inventario.';
    } catch (e) {
        catalogoProductos = [];
        selector.innerHTML = '<option value="">No se pudo cargar el catálogo</option>';
        estado.textContent = 'No se pudieron cargar los productos. Reintenta antes de agregar al lote.';
        document.getElementById('reintentarCatalogoCompra').hidden = false;
        console.error('Error cargando catálogo:', e);
    } finally {
        await historial;
    }
}

async function cargarHistorialCompras() {
    comprasCargadas = false;
    const estado = document.getElementById('estadoCompras');
    estado.dataset.state = 'loading';
    estado.textContent = 'Consultando el historial de compras…';
    document.getElementById('resumenComprasTotal').textContent = '—';
    document.getElementById('resumenComprasPagina').textContent = '—';
    document.getElementById('infoPaginacionCompras').textContent = 'Cargando historial…';
    document.getElementById('listaCompras').innerHTML = '<tr><td colspan="6" class="nx-empty py-12 text-center">Cargando compras…</td></tr>';
    try {
        const res = await fetch('../api/compras.php');
        const json = await res.json();
        if (!res.ok || json.status !== 'ok' || !Array.isArray(json.data)) throw new Error('Historial no disponible.');
        todasCompras = json.data;
        comprasCargadas = true;
        document.getElementById('resumenComprasTotal').textContent = todasCompras.length;
        estado.dataset.state = 'ready';
        estado.textContent = 'Historial actualizado. Los filtros se aplican a las compras cargadas.';
        filtrarCompras();
    } catch (e) {
        estado.dataset.state = 'error';
        estado.textContent = 'No se pudo consultar el historial. Las cifras no están disponibles.';
        document.getElementById('resumenComprasTotal').textContent = '—';
        document.getElementById('resumenComprasPagina').textContent = '—';
        document.getElementById('infoPaginacionCompras').textContent = 'Sin información confirmada';
        document.getElementById('listaCompras').innerHTML = '<tr><td colspan="6" class="nx-empty p-6 text-center"><p>No se pudieron cargar las compras.</p><button type="button" onclick="cargarHistorialCompras()" class="mt-3 text-indigo-600 font-semibold">Reintentar historial</button></td></tr>';
    }
}

function formatearFechaHora(fechaHora, fechaFallback = '') {
    const raw = String(fechaHora || '').trim();

    if (raw) {
        const partes = raw.split(' ');
        const fecha = partes[0] || '';
        const hora = partes[1] || '';

        const f = fecha.split('-');

        if (f.length === 3) {
            return `${f[2]}/${f[1]}/${f[0]}${hora ? ' ' + hora.slice(0, 8) : ''}`;
        }
    }

    const fallback = String(fechaFallback || '').trim();

    if (fallback) {
        const f = fallback.split('-');

        if (f.length === 3) {
            return `${f[2]}/${f[1]}/${f[0]}`;
        }
    }

    return '-';
}
function renderizarTablaCompras(datos) {
    const tbody = document.getElementById('listaCompras');
    if (datos.length === 0) {
        const mensaje = todasCompras.length ? 'No hay compras que coincidan con los filtros. Revisa el código, proveedor o fechas.' : 'No hay compras registradas en el historial cargado. Usa Nueva compra para registrar una entrada.';
        tbody.innerHTML = `<tr><td colspan="6" class="nx-empty py-12 text-center text-slate-400">${mensaje}</td></tr>`;
        return;
    }

    tbody.innerHTML = datos.map(c => `
        <tr class="hover:bg-slate-50/60 transition-colors">
            <td class="p-4 font-mono font-medium text-slate-500">${escCompra(c.purchase_code)}</td>
            <td class="p-4 text-slate-500">${escCompra(formatearFechaHora(c.created_at, c.purchase_date))}</td>
            <td class="p-4 font-bold text-slate-900">${escCompra(c.supplier_name)}</td>
            <td class="p-4 text-right font-semibold text-slate-900">S/ ${parseFloat(c.total_amount).toFixed(2)}</td>
            <td class="p-4 text-center text-slate-600">${c.total_items}</td>
            <td class="p-4 text-right space-x-1 whitespace-nowrap">
                <button type="button" data-code="${escCompra(c.purchase_code)}" onclick="verDetalleAviso(this.dataset.code)" class="px-2 py-1 text-[11px] font-semibold text-slate-600 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer">Ver</button>
                <button onclick="editarCompraAviso()" class="px-2 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg cursor-pointer">Editar</button>
                <button onclick="eliminarCompra(${c.id})" class="px-2 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg cursor-pointer">Eliminar</button>
            </td>
        </tr>
    `).join('');
}

function filtrarCompras() {
    if (!comprasCargadas) return;
    const cod = document.getElementById('filtroCompraCodigo').value.toLowerCase().trim();
    const prov = document.getElementById('filtroCompraProveedor').value.toLowerCase().trim();
    const desde = document.getElementById('filtroCompraDesde').value;
    const hasta = document.getElementById('filtroCompraHasta').value;

    const filtradas = todasCompras.filter(c => {
        const cCod = (c.purchase_code || '').toLowerCase().includes(cod);
        const cProv = (c.supplier_name || '').toLowerCase().includes(prov);
        const fecha = c.purchase_date || '';
        const cDesde = !desde || fecha >= desde;
        const cHasta = !hasta || fecha <= hasta;
        return cCod && cProv && cDesde && cHasta;
    });

    document.getElementById('resumenComprasPagina').textContent = filtradas.length;
    document.getElementById('infoPaginacionCompras').textContent = `${filtradas.length} resultado(s) de ${todasCompras.length} compras cargadas`;
    renderizarTablaCompras(filtradas);
}

function abrirModalCompra() {
    document.getElementById('modalNuevaCompra').classList.remove('hidden');
}

function cerrarModalCompra() {
    document.getElementById('modalNuevaCompra').classList.add('hidden');
    loteCompras = [];
    renderizarLote();
    document.getElementById('formCompra').reset();
}

function verDetalleAviso(code) {
    Swal.fire({ icon: 'info', title: 'Orden ' + code, text: 'Entrada procesada y reflejada en el Kardex.' });
}

function editarCompraAviso() {
    Swal.fire({ icon: 'info', title: 'Registro Contable', text: 'Las compras ya procesadas en Kardex no pueden modificarse directamente.' });
}

async function eliminarCompra(id) {
    const confirm = await Swal.fire({
        title: '¿Eliminar registro?',
        text: 'Se dará de baja la compra del historial.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, borrar',
        cancelButtonText: 'Cancelar'
    });

    if (confirm.isConfirmed) {
        try {
            const res = await fetch(`../api/compras.php?id=${id}`, { method: 'DELETE' });
            const result = await res.json();
            if (!res.ok || result.status !== 'ok') throw new Error(result.message || 'No se pudo dar de baja la compra.');
            cargarHistorialCompras();
        } catch (error) {
            Swal.fire({ icon: 'error', title: 'No se pudo eliminar', text: error.message || 'Reintenta la operación.' });
        }
    }
}

function agregarAlLote() {
    const prodId = parseInt(document.getElementById('compraProducto').value);
    const costo = parseFloat(document.getElementById('compraCosto').value);
    const qty = parseInt(document.getElementById('compraCantidad').value);

    if (!prodId || isNaN(costo) || costo <= 0 || isNaN(qty) || qty <= 0) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Selecciona producto, costo y cantidad válidos.' });
        return;
    }

    const producto = catalogoProductos.find(p => p.id == prodId);
    if (!producto) return;

    loteCompras.push({
        product_id: producto.id,
        name: producto.name,
        unit_price: costo,
        quantity: qty
    });

    renderizarLote();
    document.getElementById('compraCosto').value = '';
    document.getElementById('compraCantidad').value = 10;
}

function eliminarDelLote(index) {
    loteCompras.splice(index, 1);
    renderizarLote();
}

function renderizarLote() {
    const tbody = document.getElementById('loteCuerpo');
    if (loteCompras.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" class="nx-empty p-4 text-center text-slate-400">Agrega un producto para comenzar el lote de compra.</td></tr>`;
        document.getElementById('totalInversion').textContent = "S/ 0.00";
        return;
    }

    let total = 0;
    tbody.innerHTML = loteCompras.map((item, idx) => {
        const subtotal = item.quantity * item.unit_price;
        total += subtotal;
        return `
            <tr>
                <td class="p-2.5 font-bold text-slate-900">${escCompra(item.name)}</td>
                <td class="p-2.5">S/ ${item.unit_price.toFixed(2)}</td>
                <td class="p-2.5">${item.quantity}</td>
                <td class="p-2.5 font-semibold text-slate-900">S/ ${subtotal.toFixed(2)}</td>
                <td class="p-2.5 text-right">
                    <button type="button" onclick="eliminarDelLote(${idx})" class="text-rose-500 font-bold hover:text-rose-700 cursor-pointer">&times;</button>
                </td>
            </tr>
        `;
    }).join('');

    document.getElementById('totalInversion').textContent = `S/ ${total.toFixed(2)}`;
}

document.getElementById('formCompra').addEventListener('submit', async (e) => {
    e.preventDefault();

    if (loteCompras.length === 0) {
        Swal.fire({ icon: 'warning', title: 'Lote Vacío', text: 'Agrega al menos un producto a la compra.' });
        return;
    }

    const btnSubmit = document.getElementById('btnSubmitCompra');
    const idempKey = generateIdempotencyKey();

    const payload = {
        idempotency_key: idempKey,
        supplier_name: document.getElementById('compraProveedor').value,
        items: loteCompras
    };

    setButtonLoading(btnSubmit, true, 'Procesando ingreso...');

    try {
        const res = await fetch('../api/compras.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Idempotency-Key': idempKey
            },
            body: JSON.stringify(payload)
        });
        const result = await res.json();

        if (result.status === 'ok') {
            cerrarModalCompra();
            Swal.fire({ icon: 'success', title: 'Entrada Exitosa', text: result.message, timer: 1500, showConfirmButton: false });
            cargarDatosIniciales();
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: result.message || 'No se pudo procesar la compra.' });
        }
    } catch (error) {
        console.error('Error al registrar compra:', error);
        Swal.fire({ icon: 'error', title: 'Error', text: 'Ocurrió un error al procesar la solicitud.' });
    } finally {
        setButtonLoading(btnSubmit, false);
    }
});

cargarDatosIniciales();
</script>

<?php require_once '../includes/footer.php'; ?>
