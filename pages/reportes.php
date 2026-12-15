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

require_once '../includes/header.php';
?>

<!-- Header de la sección (Estilo Beatcell) -->
<div class="mb-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <span class="text-xs font-bold text-indigo-600 uppercase tracking-wider block mb-1">Métricas</span>
            <h1 class="text-2xl font-bold text-slate-800 tracking-tight">Reporte Financiero y Ganancias</h1>
            <p class="text-xs text-slate-500 mt-1">Consolidado de ingresos, costos y utilidad neta de Ventas y Reparaciones.</p>
            <?php if ($isAdmin): ?>
                <a href="reportes_comerciales.php" class="inline-block mt-3 text-sm font-semibold text-indigo-600 hover:underline print:hidden">Ver reportes comerciales →</a>
            <?php endif; ?>
        </div>

        <div class="flex flex-wrap items-center gap-3 print:hidden">
            <!-- Filtro rápido por tipo de operación -->
            <div class="inline-flex bg-slate-100 p-1 rounded-2xl border border-slate-200/80">
                <button onclick="cambiarTipoOperacion('todos')" id="btn-tipo-todos" class="px-3.5 py-2 text-xs font-semibold rounded-xl bg-slate-800 text-white shadow-sm transition-all cursor-pointer">
                    Todos
                </button>
                <button onclick="cambiarTipoOperacion('ventas')" id="btn-tipo-ventas" class="px-3.5 py-2 text-xs font-semibold rounded-xl text-slate-600 hover:text-slate-900 transition-all cursor-pointer">
                    Solo Ventas
                </button>
                <button onclick="cambiarTipoOperacion('reparaciones')" id="btn-tipo-reparaciones" class="px-3.5 py-2 text-xs font-semibold rounded-xl text-slate-600 hover:text-slate-900 transition-all cursor-pointer">
                    Solo Reparaciones
                </button>
            </div>

            <!-- Filtros de Período Rápido -->
            <div class="inline-flex bg-slate-100 p-1 rounded-2xl border border-slate-200/80">
                <button onclick="cambiarModo('dia')" id="btn-dia" class="px-4 py-2 text-xs font-semibold rounded-xl bg-indigo-600 text-white shadow-sm transition-all cursor-pointer">
                    Hoy
                </button>
                <button onclick="cambiarModo('calendario')" id="btn-calendario" class="px-4 py-2 text-xs font-semibold rounded-xl text-slate-600 hover:text-slate-900 transition-all cursor-pointer">
                    📅 Calendario Mensual
                </button>
                <button onclick="cambiarModo('todos')" id="btn-todos" class="px-4 py-2 text-xs font-semibold rounded-xl text-slate-600 hover:text-slate-900 transition-all cursor-pointer">
                    Histórico
                </button>
            </div>

            <!-- Imprimir / Exportar PDF -->
            <button onclick="window.print()" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer inline-flex items-center gap-1.5">
                <i data-lucide="printer" class="w-4 h-4"></i>
                Exportar PDF
            </button>
        </div>
    </div>
</div>

<!-- Panel Interactivo de Calendario Mensual (Se muestra al activar modo Calendario) -->
<div id="panelCalendario" class="bg-white p-5 rounded-2xl border border-slate-100 shadow-sm mb-6 hidden space-y-4 print:hidden">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100">
        <div>
            <h3 class="text-sm font-bold text-slate-800">Seleccionar Mes y Día a Auditar</h3>
            <p class="text-[11px] text-slate-400">Escoge el mes para generar los días y haz clic en el día deseado.</p>
        </div>
        <div class="flex items-center gap-2">
            <label class="text-xs font-bold text-slate-600">Mes:</label>
            <input type="month" id="inputMesCalendario" onchange="cambiarMesCalendario()" class="p-2 border border-slate-200 rounded-xl text-xs font-bold text-indigo-600 bg-slate-50 outline-none cursor-pointer">
            <button onclick="seleccionarTodoElMes()" class="px-3 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 border border-indigo-200 rounded-xl text-xs font-bold transition cursor-pointer">
                Ver Todo el Mes
            </button>
        </div>
    </div>

    <!-- Cuadrícula de botones con los días del mes -->
    <div>
        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-2">DÍAS DEL MES:</span>
        <div id="gridDiasMes" class="grid grid-cols-7 sm:grid-cols-10 md:grid-cols-16 gap-1.5 text-center">
            <!-- Se puebla con JS -->
        </div>
    </div>
</div>

<!-- Tarjetas KPI Resumen -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
    <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Ingreso Total</p>
        <h3 id="cardVentas" class="text-2xl font-black text-slate-800 mt-2">S/ 0.00</h3>
        <span id="desgloseIngresos" class="text-[11px] text-slate-400 mt-1 block">Ventas: S/ 0.00 · Taller: S/ 0.00</span>
    </div>

    <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Costo Total</p>
        <h3 id="cardCostos" class="text-2xl font-black text-amber-500 mt-2">S/ 0.00</h3>
        <span id="desgloseCostos" class="text-[11px] text-slate-400 mt-1 block">Mercadería: S/ 0.00 · Repuestos: S/ 0.00</span>
    </div>

    <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Ganancia Neta</p>
        <h3 id="cardGanancia" class="text-2xl font-black text-emerald-600 mt-2">S/ 0.00</h3>
        <span id="desgloseGanancia" class="text-[11px] text-slate-400 mt-1 block">Ventas: S/ 0.00 · Taller: S/ 0.00</span>
    </div>

    <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Transacciones</p>
        <h3 id="cardCantidad" class="text-2xl font-black text-indigo-600 mt-2">0</h3>
        <span id="desgloseCantidad" class="text-[11px] text-slate-400 mt-1 block">0 ventas · 0 reparaciones</span>
    </div>
</div>

<!-- Tabla de Movimientos / Reportes -->
<div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-bold text-slate-800">Detalle de Operaciones</h3>
        <div class="flex items-center gap-2">
            <span id="badgeTipo" class="px-2.5 py-1 text-[11px] font-semibold rounded-full bg-slate-100 text-slate-700 border border-slate-200">
                Tipo: Todos
            </span>
            <span id="badgePeriodo" class="px-2.5 py-1 text-[11px] font-semibold rounded-full bg-indigo-50 text-indigo-600 border border-indigo-100">
                Período: Hoy
            </span>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-slate-400 uppercase font-bold text-[10px] tracking-wider border-b border-slate-100">
                <tr>
                    <th class="py-3.5 px-4">Tipo</th>
                    <th class="py-3.5 px-4">Código</th>
                    <th class="py-3.5 px-4">Fecha y Hora</th>
                    <th class="py-3.5 px-4">Cliente</th>
                    <th class="py-3.5 px-4">Detalle</th>
                    <th class="py-3.5 px-4 text-right">Costo</th>
                    <th class="py-3.5 px-4 text-right">Total</th>
                    <th class="py-3.5 px-4 text-right">Utilidad</th>
                    <th class="py-3.5 px-4 text-center print:hidden">Acciones</th>
                </tr>
            </thead>
            <tbody id="tbodyReportes" class="divide-y divide-slate-100 text-slate-600">
                <tr>
                    <td colspan="9" class="text-center py-10 text-slate-400">Cargando métricas del sistema...</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

</main>

<script>
let modoActual = 'dia';
let tipoActual = 'todos';
let diaSeleccionado = null;

function escHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function fmtMoneda(val) {
    const n = parseFloat(val || 0);
    return `S/ ${n.toFixed(2)}`;
}

/* ============================================================
   UTILIDAD: Devuelve el mes actual en formato YYYY-MM
   ============================================================ */
function obtenerMesActualStr() {
    const ahora = new Date();
    return `${ahora.getFullYear()}-${String(ahora.getMonth() + 1).padStart(2, '0')}`;
}

/* ============================================================
   CAMBIO DE TIPO DE OPERACIÓN (Todos / Solo Ventas / Solo Reparaciones)
   ============================================================ */
function cambiarTipoOperacion(tipo) {
    tipoActual = tipo;

    ['todos', 'ventas', 'reparaciones'].forEach(t => {
        const btn = document.getElementById('btn-tipo-' + t);
        if (!btn) return;
        if (t === tipo) {
            btn.className = 'px-3.5 py-2 text-xs font-semibold rounded-xl bg-slate-800 text-white shadow-sm transition-all cursor-pointer';
        } else {
            btn.className = 'px-3.5 py-2 text-xs font-semibold rounded-xl text-slate-600 hover:text-slate-900 transition-all cursor-pointer';
        }
    });

    const labelsTipo = {
        todos: 'Tipo: Todos',
        ventas: 'Tipo: Solo Ventas',
        reparaciones: 'Tipo: Solo Reparaciones'
    };
    document.getElementById('badgeTipo').textContent = labelsTipo[tipo] || 'Tipo: Todos';

    recargarReporteActual();
}

function recargarReporteActual() {
    if (modoActual === 'calendario') {
        if (diaSeleccionado) {
            document.getElementById('badgePeriodo').textContent = `Día Seleccionado: ${diaSeleccionado}`;
            consultarApi(`../api/reportes.php?fecha=${encodeURIComponent(diaSeleccionado)}&tipo=${encodeURIComponent(tipoActual)}`);
        } else {
            const inputMes = document.getElementById('inputMesCalendario');
            if (!inputMes.value) inputMes.value = obtenerMesActualStr();
            document.getElementById('badgePeriodo').textContent = `Mes Completo: ${inputMes.value}`;
            consultarApi(`../api/reportes.php?mes=${encodeURIComponent(inputMes.value)}&tipo=${encodeURIComponent(tipoActual)}`);
        }
    } else if (modoActual === 'todos') {
        document.getElementById('badgePeriodo').textContent = 'Período: Histórico Global';
        consultarApi(`../api/reportes.php?periodo=todos&tipo=${encodeURIComponent(tipoActual)}`);
    } else {
        document.getElementById('badgePeriodo').textContent = 'Período: Hoy';
        consultarApi(`../api/reportes.php?periodo=dia&tipo=${encodeURIComponent(tipoActual)}`);
    }
}

/* ============================================================
   CAMBIO DE MODO (Hoy / Calendario / Histórico)
   ============================================================ */
function cambiarModo(modo) {
    modoActual = modo;

    ['dia', 'calendario', 'todos'].forEach(m => {
        const btn = document.getElementById('btn-' + m);
        if (m === modo) {
            btn.className = 'px-4 py-2 text-xs font-semibold rounded-xl bg-indigo-600 text-white shadow-sm transition-all cursor-pointer';
        } else {
            btn.className = 'px-4 py-2 text-xs font-semibold rounded-xl text-slate-600 hover:text-slate-900 transition-all cursor-pointer';
        }
    });

    const panelCal = document.getElementById('panelCalendario');

    if (modo === 'calendario') {
        panelCal.classList.remove('hidden');

        if (diaSeleccionado) {
            generarDiasMes();
            recargarReporteActual();
        } else {
            seleccionarTodoElMes();
        }
    } else {
        panelCal.classList.add('hidden');
        recargarReporteActual();
    }
}

/* ============================================================
   GENERAR LA CUADRÍCULA DE DÍAS DEL MES
   ============================================================ */
function generarDiasMes() {
    const inputMes = document.getElementById('inputMesCalendario');
    if (!inputMes.value) {
        inputMes.value = obtenerMesActualStr();
    }

    const [anioStr, mesStr] = inputMes.value.split('-');
    const anio = parseInt(anioStr);
    const mes = parseInt(mesStr);

    const totalDias = new Date(anio, mes, 0).getDate();
    const contenedor = document.getElementById('gridDiasMes');

    let html = '';
    for (let d = 1; d <= totalDias; d++) {
        const dStr = String(d).padStart(2, '0');
        const fechaComp = `${anioStr}-${mesStr}-${dStr}`;
        const esActivo = diaSeleccionado === fechaComp;
        const claseBtn = esActivo
            ? 'bg-indigo-600 text-white font-bold'
            : 'bg-slate-50 hover:bg-indigo-50 text-slate-700 hover:text-indigo-600 border border-slate-200';

        html += `
            <button onclick="seleccionarDia('${fechaComp}')" class="py-2 rounded-lg text-xs transition cursor-pointer ${claseBtn}">
                ${d}
            </button>
        `;
    }
    contenedor.innerHTML = html;
}

/* ============================================================
   SELECCIÓN DE DÍA INDIVIDUAL
   ============================================================ */
function seleccionarDia(fecha) {
    diaSeleccionado = fecha;
    generarDiasMes();
    recargarReporteActual();
}

/* ============================================================
   SELECCIÓN DE MES COMPLETO
   ============================================================ */
function seleccionarTodoElMes() {
    diaSeleccionado = null;

    const inputMes = document.getElementById('inputMesCalendario');
    if (!inputMes.value) {
        inputMes.value = obtenerMesActualStr();
    }

    generarDiasMes();
    recargarReporteActual();
}

/* ============================================================
   CAMBIO DE MES DESDE EL INPUT
   ============================================================ */
function cambiarMesCalendario() {
    diaSeleccionado = null;

    const inputMes = document.getElementById('inputMesCalendario');
    if (!inputMes.value) {
        inputMes.value = obtenerMesActualStr();
    }

    generarDiasMes();
    recargarReporteActual();
}

/* ============================================================
   CONSULTA A LA API
   ============================================================ */
async function consultarApi(url) {
    try {
        const res = await fetch(url);
        const json = await res.json();

        if (json.status === 'ok') {
            const resumen = json.resumen || {};
            const desglose = resumen.desglose || {};
            const dv = desglose.ventas || { cantidad: 0, ingresos: 0, costos: 0, ganancia: 0 };
            const dr = desglose.reparaciones || { cantidad: 0, ingresos: 0, costos: 0, ganancia: 0 };

            document.getElementById('cardVentas').textContent = fmtMoneda(resumen.total_ingresos ?? resumen.total_ventas);
            document.getElementById('cardCostos').textContent = fmtMoneda(resumen.total_costos);
            document.getElementById('cardGanancia').textContent = fmtMoneda(resumen.ganancia_neta);
            document.getElementById('cardCantidad').textContent = resumen.cantidad_operaciones ?? resumen.cantidad_ventas ?? 0;

            document.getElementById('desgloseIngresos').textContent = `Ventas: ${fmtMoneda(dv.ingresos)} · Taller: ${fmtMoneda(dr.ingresos)}`;
            document.getElementById('desgloseCostos').textContent   = `Mercadería: ${fmtMoneda(dv.costos)} · Repuestos: ${fmtMoneda(dr.costos)}`;
            document.getElementById('desgloseGanancia').textContent = `Ventas: ${fmtMoneda(dv.ganancia)} · Taller: ${fmtMoneda(dr.ganancia)}`;
            document.getElementById('desgloseCantidad').textContent = `${dv.cantidad || 0} ventas · ${dr.cantidad || 0} reparaciones`;

            const tbody = document.getElementById('tbodyReportes');
            if (!json.data || json.data.length === 0) {
                tbody.innerHTML = `<tr><td colspan="9" class="text-center py-10 text-slate-400">No hay operaciones registradas en este período.</td></tr>`;
                return;
            }

            tbody.innerHTML = json.data.map(op => {
                const esReparacion = op.tipo === 'reparacion';
                const badgeTipo = esReparacion
                    ? `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Reparación</span>`
                    : `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">Venta</span>`;

                const utilidad = parseFloat(op.ganancia_total || 0);
                const utilidadClass = utilidad >= 0
                    ? 'bg-emerald-50 text-emerald-600 border-emerald-100'
                    : 'bg-rose-50 text-rose-600 border-rose-100';
                const utilidadSigno = utilidad >= 0 ? '+' : '-';

                const ticketUrl = esReparacion
                    ? `ticket_reparacion.php?id=${encodeURIComponent(op.id)}`
                    : `ticket_venta.php?id=${encodeURIComponent(op.id)}`;
                const ticketTitle = esReparacion ? 'Ver Orden de Servicio' : 'Ver Ticket de Venta';

                return `
                    <tr class="hover:bg-slate-50/70 transition-colors">
                        <td class="py-4 px-4 whitespace-nowrap">${badgeTipo}</td>
                        <td class="py-4 px-4 font-mono font-bold text-indigo-600 whitespace-nowrap">${escHtml(op.codigo || op.sale_code)}</td>
                        <td class="py-4 px-4 text-slate-500 font-mono text-[11px] whitespace-nowrap">${escHtml(op.fecha_hora)}</td>
                        <td class="py-4 px-4 font-medium text-slate-800">${escHtml(op.cliente || 'Público en General')}</td>
                        <td class="py-4 px-4 text-slate-500 max-w-xs truncate" title="${escHtml(op.detalle || '')}">${escHtml(op.detalle || '—')}</td>
                        <td class="py-4 px-4 text-right text-slate-600 font-mono whitespace-nowrap">${fmtMoneda(op.total_costo)}</td>
                        <td class="py-4 px-4 text-right font-bold text-slate-800 font-mono whitespace-nowrap">${fmtMoneda(op.total_venta)}</td>
                        <td class="py-4 px-4 text-right font-mono whitespace-nowrap">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold border ${utilidadClass}">
                                ${utilidadSigno}S/ ${Math.abs(utilidad).toFixed(2)}
                            </span>
                        </td>
                        <td class="py-4 px-4 text-center print:hidden">
                            <a href="${ticketUrl}" target="_blank" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-100 hover:bg-indigo-50 hover:text-indigo-600 text-slate-500 transition-colors" title="${ticketTitle}">
                                <i data-lucide="printer" class="w-4 h-4"></i>
                            </a>
                        </td>
                    </tr>
                `;
            }).join('');

            if (window.lucide) {
                lucide.createIcons();
            }
        }
    } catch (err) {
        console.error('Error al cargar reporte:', err);
    }
}

/* ============================================================
   ARRANQUE
   ============================================================ */
document.addEventListener("DOMContentLoaded", () => {
    const inputMes = document.getElementById('inputMesCalendario');
    if (inputMes && !inputMes.value) {
        inputMes.value = obtenerMesActualStr();
    }

    cambiarModo('dia');
});
</script>
</body>
</html>
