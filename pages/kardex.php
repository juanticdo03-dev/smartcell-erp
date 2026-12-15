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
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">INVENTARIO</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Movimientos de inventario</h1>
            <p class="text-xs text-slate-500 mt-0.5">Consulta entradas y salidas o registra un ajuste manual de existencias.</p>
        </div>
        <div class="nx-actions flex flex-wrap items-center gap-2">
            <button id="btnRecargarMovimientos" type="button" onclick="cargarMovimientos()" disabled class="px-4 py-2.5 border border-slate-200 rounded-xl text-xs font-bold cursor-pointer">Actualizar</button>
            <button type="button" onclick="abrirModalMovimiento()" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">Nuevo Movimiento</button>
        </div>
    </header>

    <section class="nx-card nx-filters bg-white rounded-2xl p-5 border border-slate-100 shadow-xs" aria-labelledby="tituloFiltrosMovimientos">
        <div class="mb-4">
            <h2 id="tituloFiltrosMovimientos" class="text-sm font-bold text-slate-900">Encuentra un movimiento</h2>
            <p class="text-xs text-slate-500 mt-1">Los filtros se aplican a los últimos 100 movimientos disponibles.</p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
            <label for="filtroTipo" class="block text-[11px] font-semibold text-slate-600 mb-1">Tipo de movimiento</label>
            <select id="filtroTipo" onchange="filtrarMovimientos()" disabled class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todas las entradas y salidas</option>
                <option value="entrada">Entrada</option>
                <option value="salida">Salida</option>
            </select>
        </div>
        <div>
            <label for="filtroMotivo" class="block text-[11px] font-semibold text-slate-600 mb-1">Motivo</label>
            <select id="filtroMotivo" onchange="filtrarMovimientos()" disabled class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todos</option>
                <option value="compra">Compra</option>
                <option value="venta">Venta</option>
                <option value="stock_inicial">Stock inicial</option>
            </select>
        </div>
        <div>
            <label for="filtroProducto" class="block text-[11px] font-semibold text-slate-600 mb-1">Producto o SKU</label>
            <input type="search" id="filtroProducto" data-nx-search oninput="filtrarMovimientos()" disabled placeholder="Escribe un nombre o SKU" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div class="flex items-end">
            <button id="btnLimpiarFiltrosMovimientos" type="button" onclick="limpiarFiltros()" disabled class="w-full p-2.5 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-bold transition-colors cursor-pointer">
                Limpiar Filtros
            </button>
        </div>
        </div>
    </section>

    <section class="nx-section grid grid-cols-1 sm:grid-cols-2 gap-4" aria-label="Resumen de la consulta">
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">MOVIMIENTOS CARGADOS</span>
            <h3 id="resumenMovimientos" class="text-3xl font-extrabold text-slate-900 mt-1">—</h3>
            <p class="text-xs text-slate-500 mt-1">Registro reciente disponible en esta consulta.</p>
        </div>
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">COINCIDENCIAS</span>
            <h3 id="resumenPagina" class="text-3xl font-extrabold text-indigo-600 mt-1">—</h3>
            <p class="text-xs text-slate-500 mt-1">Movimientos que cumplen los filtros actuales.</p>
        </div>
    </section>

    <section id="panelMovimientos" class="nx-card nx-section bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden" aria-labelledby="tituloRegistroMovimientos" aria-busy="true">
        <div class="p-5 border-b border-slate-100">
            <h2 id="tituloRegistroMovimientos" class="text-sm font-bold text-slate-900">Registro de entradas y salidas</h2>
            <p id="estadoMovimientos" class="text-xs text-slate-500 mt-1" role="status" aria-live="polite" data-state="loading">Consultando los movimientos de inventario…</p>
        </div>
        <div class="nx-table-scroll overflow-x-auto" role="region" aria-label="Tabla de movimientos de inventario" tabindex="0">
        <table data-nx-table data-nx-summary="off" class="w-full min-w-[700px] text-left border-collapse text-xs">
            <caption class="sr-only">Últimos movimientos disponibles. Filtra por tipo, motivo o producto.</caption>
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                <tr>
                    <th scope="col" class="p-4">Producto</th>
                    <th scope="col" class="p-4">SKU</th>
                    <th scope="col" class="p-4">Tipo</th>
                    <th scope="col" class="p-4">Cantidad</th>
                    <th scope="col" class="p-4">Motivo</th>
                    <th scope="col" class="p-4">Fecha / Hora</th>
                </tr>
            </thead>
            <tbody id="listaMovimientos" class="divide-y divide-slate-100 text-slate-700">
                <tr><td colspan="6" class="nx-empty py-12 text-center text-slate-400">Cargando movimientos…</td></tr>
            </tbody>
        </table>
        </div>
    </section>
</div>


<!-- =====================================================
     MODAL NUEVO MOVIMIENTO
====================================================== -->

<div
    id="modalMovimiento"
    class="fixed inset-0 bg-slate-950/70 backdrop-blur-sm hidden flex z-50 p-4"
    onclick="if(event.target === this) cerrarModalMovimiento()"
>
    <div
        class="nx-card bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 m-auto"
        onclick="event.stopPropagation()"
    >

        <div class="flex items-center justify-between mb-5">

            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-500">
                    INVENTARIO
                </span>

                <h3 class="text-lg font-extrabold text-slate-900">
                    Nuevo Movimiento
                </h3>

                <p class="text-[11px] text-slate-400 mt-1">
                    Ajusta manualmente el stock de un producto.
                </p>
            </div>

            <button type="button" onclick="cerrarModalMovimiento()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>

        </div>


        <form id="formMovimiento" class="space-y-4">

            <div>

                <label for="movProducto" class="block text-xs font-semibold text-slate-600 mb-1">
                    Producto *
                </label>

                <select
                    id="movProducto"
                    required
                    disabled
                    aria-describedby="movStockActual estadoProductosMovimiento"
                    class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none"
                >
                    <option value="">
                        Selecciona un producto
                    </option>
                </select>

                <p
                    id="movStockActual"
                    class="text-[10px] text-slate-400 mt-1"
                >
                    Stock actual: -
                </p>
                <p id="estadoProductosMovimiento" class="text-xs text-slate-500 mt-2" role="status" aria-live="polite"></p>
                <button id="reintentarProductosMovimiento" type="button" onclick="cargarProductosMovimiento()" class="hidden mt-2 px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold cursor-pointer">Reintentar carga de productos</button>

            </div>


            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                <div>

                    <label for="movTipo" class="block text-xs font-semibold text-slate-600 mb-1">
                        Tipo *
                    </label>

                    <select
                        id="movTipo"
                        required
                        class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none"
                    >
                        <option value="entrada">
                            Entrada
                        </option>

                        <option value="salida">
                            Salida
                        </option>
                    </select>

                </div>


                <div>

                    <label for="movCantidad" class="block text-xs font-semibold text-slate-600 mb-1">
                        Cantidad *
                    </label>

                    <input
                        id="movCantidad"
                        type="number"
                        min="1"
                        value="1"
                        required
                        class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none"
                    >

                </div>

            </div>


            <div>

                <label for="movMotivo" class="block text-xs font-semibold text-slate-600 mb-1">
                    Motivo *
                </label>

                <select
                    id="movMotivo"
                    required
                    class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none"
                >
                </select>

            </div>


            <div class="rounded-xl border border-amber-500/20 bg-amber-500/5 p-3">

                <p class="text-[10px] text-amber-300 leading-relaxed">

                    Los movimientos de Compra y Venta se generan automáticamente
                    desde sus módulos. Esta ventana es solo para ajustes manuales,
                    stock inicial o uso técnico.

                </p>

            </div>


            <div class="nx-actions flex justify-end gap-2 pt-3">

                <button
                    type="button"
                    onclick="cerrarModalMovimiento()"
                    class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold cursor-pointer"
                >
                    Cancelar
                </button>

                <button
                    id="btnRegistrarMovimiento"
                    type="submit"
                    disabled
                    class="px-4 py-2.5 rounded-xl bg-[#4f46e5] hover:bg-[#4338ca] text-white text-xs font-bold cursor-pointer"
                >
                    Registrar Movimiento
                </button>

            </div>

        </form>

    </div>
</div>
<script>
let todosMovimientos = [];
let estadoMovimientos = 'idle';

function establecerEstadoMovimientos(estado, mensaje) {
    estadoMovimientos = estado;
    const indicador = document.getElementById('estadoMovimientos');
    indicador.dataset.state = estado;
    indicador.textContent = mensaje;
    document.getElementById('panelMovimientos').setAttribute('aria-busy', estado === 'loading' ? 'true' : 'false');
    ['filtroTipo', 'filtroMotivo', 'filtroProducto', 'btnLimpiarFiltrosMovimientos'].forEach(id => {
        document.getElementById(id).disabled = estado !== 'ready';
    });
}

async function cargarMovimientos() {
    if (estadoMovimientos === 'loading') return;
    establecerEstadoMovimientos('loading', 'Consultando los movimientos de inventario…');
    document.getElementById('btnRecargarMovimientos').disabled = true;
    document.getElementById('resumenMovimientos').textContent = '—';
    document.getElementById('resumenPagina').textContent = '—';
    document.getElementById('listaMovimientos').innerHTML = '<tr><td colspan="6" class="nx-empty py-12 text-center text-slate-400">Cargando movimientos…</td></tr>';
    try {
        const res = await fetch('../api/kardex.php');
        const json = await res.json();
        if (!res.ok || json.status !== 'ok' || !Array.isArray(json.data)) {
            throw new Error('No se pudieron consultar los movimientos.');
        }
        todosMovimientos = json.data;
        document.getElementById('resumenMovimientos').textContent = todosMovimientos.length;
        establecerEstadoMovimientos('ready', 'Consulta actualizada.');
        filtrarMovimientos();
    } catch(e) {
        todosMovimientos = [];
        document.getElementById('resumenMovimientos').textContent = '—';
        document.getElementById('resumenPagina').textContent = '—';
        establecerEstadoMovimientos('error', 'No se pudieron cargar los movimientos. Reintenta la consulta.');
        document.getElementById('listaMovimientos').innerHTML = '<tr><td colspan="6" class="nx-empty py-12 text-center"><p class="text-sm font-semibold text-rose-500">El registro no está disponible.</p><p class="text-xs text-slate-500 mt-2">No se pueden confirmar los movimientos de inventario en este momento.</p><button type="button" onclick="cargarMovimientos()" class="mt-4 px-4 py-2.5 border border-slate-200 rounded-xl text-xs font-bold cursor-pointer">Reintentar consulta</button></td></tr>';
    } finally {
        document.getElementById('btnRecargarMovimientos').disabled = false;
    }
}

function formatearFechaHora(fechaHora) {
    const raw = String(fechaHora || '').trim();

    if (!raw) {
        return '-';
    }

    const partes = raw.split(' ');
    const fecha = partes[0] || '';
    const hora = partes[1] || '';

    const f = fecha.split('-');

    if (f.length !== 3) {
        return raw;
    }

    return `${f[2]}/${f[1]}/${f[0]}${hora ? ' ' + hora.slice(0, 8) : ''}`;
}
function renderizarTablaMov(datos) {
    const tbody = document.getElementById('listaMovimientos');
    if (datos.length === 0) {
        const hayFiltros = ['filtroTipo', 'filtroMotivo', 'filtroProducto'].some(id => document.getElementById(id).value.trim() !== '');
        tbody.innerHTML = `<tr><td colspan="6" class="nx-empty py-12 text-center"><p class="text-sm font-semibold text-slate-700">${hayFiltros ? 'No hay coincidencias con estos filtros.' : 'Todavía no hay movimientos registrados.'}</p><p class="text-xs text-slate-500 mt-2">${hayFiltros ? 'Prueba otro tipo, motivo o producto.' : 'Las entradas, salidas y ajustes aparecerán aquí cuando se registren.'}</p>${hayFiltros ? '<button type="button" onclick="limpiarFiltros()" class="mt-4 px-4 py-2.5 border border-slate-200 rounded-xl text-xs font-bold cursor-pointer">Limpiar filtros</button>' : ''}</td></tr>`;
        return;
    }

    tbody.innerHTML = datos.map(m => {
        const esEntrada = m.type === 'entrada';
        return `
            <tr class="hover:bg-slate-50/60 transition-colors">
                <td class="p-4 font-bold text-slate-900">${escaparMov(m.product_name)}</td>
                <td class="p-4 font-mono text-slate-500">${escaparMov(m.product_code)}</td>
                <td class="p-4">
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold ${esEntrada ? 'bg-emerald-50 text-emerald-600 border border-emerald-100' : 'bg-rose-50 text-rose-600 border border-rose-100'}">
                        ${esEntrada ? 'Entrada' : 'Salida'}
                    </span>
                </td>
                <td class="p-4 font-medium text-slate-700">${escaparMov(m.quantity)}</td>
                <td class="p-4 text-slate-500 capitalize">${escaparMov(String(m.reason ?? '').replaceAll('_', ' '))}</td>
                <td class="p-4 text-slate-400 font-mono">${escaparMov(formatearFechaHora(m.created_at))}</td>
            </tr>
        `;
    }).join('');
}

function filtrarMovimientos() {
    if (estadoMovimientos !== 'ready') return;
    const tipo = document.getElementById('filtroTipo').value;
    const motivo = document.getElementById('filtroMotivo').value;
    const prod = document.getElementById('filtroProducto').value.toLowerCase().trim();

    const filtrados = todosMovimientos.filter(m => {
        const cTipo = tipo === '' || m.type === tipo;
        const cMot = motivo === '' || m.reason === motivo;
        const cProd = (m.product_name || '').toLowerCase().includes(prod) || (m.product_code || '').toLowerCase().includes(prod);
        return cTipo && cMot && cProd;
    });

    document.getElementById('resumenPagina').textContent = filtrados.length;
    document.getElementById('estadoMovimientos').textContent = `${filtrados.length} de ${todosMovimientos.length} movimientos coinciden con los filtros. Consulta limitada a los últimos 100 registros.`;
    renderizarTablaMov(filtrados);
}

function limpiarFiltros() {
    document.getElementById('filtroTipo').value = '';
    document.getElementById('filtroMotivo').value = '';
    document.getElementById('filtroProducto').value = '';
    filtrarMovimientos();
}


/* =========================================================
   SMARTCELL MOVIMIENTO MANUAL v1
   ========================================================= */

let productosMovimiento = [];
let cargandoProductosMovimiento = false;


async function cargarProductosMovimiento() {
    if (cargandoProductosMovimiento) return;
    cargandoProductosMovimiento = true;
    productosMovimiento = [];
    const select = document.getElementById('movProducto');
    const indicador = document.getElementById('estadoProductosMovimiento');
    const reintentar = document.getElementById('reintentarProductosMovimiento');
    select.disabled = true;
    select.innerHTML = '<option value="">Cargando productos…</option>';
    document.getElementById('btnRegistrarMovimiento').disabled = true;
    document.getElementById('movStockActual').textContent = 'Stock actual: —';
    indicador.dataset.state = 'loading';
    indicador.textContent = 'Consultando los productos disponibles…';
    reintentar.classList.add('hidden');
    try {
        const res = await fetch('../api/productos.php');
        const json = await res.json();
        if (!res.ok || json.status !== 'ok' || !Array.isArray(json.data)) {
            throw new Error('No se pudieron consultar los productos.');
        }
        productosMovimiento = json.data;
        select.innerHTML =
            '<option value="">Selecciona un producto</option>' +
            productosMovimiento.map(p => `
                <option value="${Number(p.id)}">
                    ${escaparMov(p.code)} - ${escaparMov(p.name)}
                </option>
            `).join('');
        select.disabled = productosMovimiento.length === 0;
        document.getElementById('btnRegistrarMovimiento').disabled = productosMovimiento.length === 0;
        indicador.dataset.state = 'ready';
        indicador.textContent = productosMovimiento.length
            ? 'Selecciona un producto para consultar su stock actual.'
            : 'No hay productos disponibles para registrar un movimiento.';
    }
    catch (error) {
        productosMovimiento = [];
        select.innerHTML = '<option value="">Productos no disponibles</option>';
        indicador.dataset.state = 'error';
        indicador.textContent = 'No se pudo cargar el catálogo. Reintenta antes de registrar el movimiento.';
        reintentar.classList.remove('hidden');
    } finally {
        cargandoProductosMovimiento = false;
    }
}


function escaparMov(valor) {

    return String(valor ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}


function actualizarMotivosMovimiento() {

    const tipo =
        document.getElementById('movTipo').value;

    const motivo =
        document.getElementById('movMotivo');


    if (tipo === 'entrada') {

        motivo.innerHTML = `
            <option value="ajuste_positivo">
                Ajuste positivo
            </option>

            <option value="stock_inicial">
                Stock inicial
            </option>
        `;

    } else {

        motivo.innerHTML = `
            <option value="ajuste_negativo">
                Ajuste negativo
            </option>

            <option value="uso_tecnico">
                Uso técnico
            </option>
        `;
    }
}


function actualizarStockMovimiento() {

    const id =
        Number(
            document.getElementById('movProducto').value
        );


    const producto =
        productosMovimiento.find(
            p => Number(p.id) === id
        );


    document.getElementById('movStockActual').textContent =
        producto
            ? `Stock actual: ${Number(producto.quantity || 0)} unidades`
            : 'Stock actual: -';
}


async function abrirModalMovimiento() {
    actualizarMotivosMovimiento();


    document
        .getElementById('modalMovimiento')
        .classList.remove('hidden');


    document.body.style.overflow =
        'hidden';


    if (window.lucide) {
        lucide.createIcons();
    }
    if (productosMovimiento.length === 0) {
        await cargarProductosMovimiento();
    }
    actualizarStockMovimiento();
}


function cerrarModalMovimiento() {

    document
        .getElementById('modalMovimiento')
        .classList.add('hidden');


    document.body.style.overflow =
        '';
}


document
    .getElementById('movTipo')
    .addEventListener(
        'change',
        actualizarMotivosMovimiento
    );


document
    .getElementById('movProducto')
    .addEventListener(
        'change',
        actualizarStockMovimiento
    );


document
    .getElementById('formMovimiento')
    .addEventListener(
        'submit',
        async (event) => {

            event.preventDefault();


            const data = {

                product_id:
                    Number(
                        document.getElementById('movProducto').value
                    ),

                type:
                    document.getElementById('movTipo').value,

                quantity:
                    Number(
                        document.getElementById('movCantidad').value
                    ),

                reason:
                    document.getElementById('movMotivo').value
            };


            try {

                const res =
                    await fetch(
                        '../api/kardex.php',
                        {
                            method: 'POST',

                            headers: {
                                'Content-Type': 'application/json'
                            },

                            body:
                                JSON.stringify(data)
                        }
                    );


                const json =
                    await res.json();


                if (!res.ok || json.status !== 'ok') {

                    throw new Error(
                        json.message ||
                        'No se pudo registrar el movimiento.'
                    );
                }


                await Swal.fire({

                    icon: 'success',

                    title: 'Movimiento registrado',

                    text:
                        `Nuevo stock: ${json.new_stock}`,

                    timer: 1600,

                    showConfirmButton: false
                });


                cerrarModalMovimiento();


                document
                    .getElementById('formMovimiento')
                    .reset();


                actualizarMotivosMovimiento();


                await cargarProductosMovimiento();

                await cargarMovimientos();

            }
            catch (error) {

                Swal.fire({

                    icon: 'error',

                    title: 'No se pudo registrar',

                    text:
                        error.message
                });
            }
        }
    );


actualizarMotivosMovimiento();
cargarMovimientos();
</script>

<?php require_once '../includes/footer.php'; ?>
