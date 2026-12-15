<?php
require_once __DIR__ . '/../api/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/../helpers/security.php';
$csrf = generateCSRFToken();
require_once __DIR__ . '/../includes/header.php';
?>

<div id="moduloCaja" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" class="max-w-7xl mx-auto px-4 sm:px-6 py-6 space-y-6">

    <!-- Cabecera -->
    <div class="bg-gradient-to-r from-indigo-600/20 via-slate-900 to-slate-900 border border-indigo-500/20 rounded-2xl p-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <span class="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-indigo-400 mb-1">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>
                </svg>
                Comercial · Control de Caja y Arqueo
            </span>
            <h1 class="text-2xl sm:text-3xl font-bold text-white">Caja diaria y cuadre de turno</h1>
            <p class="text-sm text-slate-400 mt-1">
                Control de apertura, ingresos de ventas y taller, movimientos menores y cierre por Efectivo y Plin.
            </p>
        </div>
        <div class="flex items-center gap-3">
            <span id="badgeEstadoTurno" class="px-3 py-1.5 rounded-full text-xs font-semibold bg-slate-800 text-slate-300 border border-slate-700">
                Verificando...
            </span>
            <button type="button" id="actualizarCaja"
                class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold border border-slate-700 transition inline-flex items-center gap-2 cursor-pointer">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/>
                </svg>
                Actualizar
            </button>
        </div>
    </div>

    <!-- Alerta de estado -->
    <div id="cajaAlerta" class="hidden rounded-xl px-4 py-3 text-xs font-medium border"></div>

    <!-- Formulario de apertura -->
    <div id="abrirCajaBox" class="hidden max-w-xl mx-auto bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-xl">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-indigo-500/15 border border-indigo-500/30 flex items-center justify-center text-indigo-400">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>
                </svg>
            </div>
            <div>
                <h2 class="text-lg font-bold text-white">Abrir turno de caja</h2>
                <p class="text-xs text-slate-400">Ingresa el efectivo físico inicial en gaveta para iniciar operaciones.</p>
            </div>
        </div>
        <form id="abrirCaja" class="space-y-4">
            <div>
                <label for="openingAmount" class="block text-xs font-semibold text-slate-300 mb-1.5">
                    Fondo inicial en efectivo (S/) *
                </label>
                <input id="openingAmount" name="opening_amount" type="number" min="0" max="999999999999.99" step="0.01" required
                    placeholder="0.00"
                    class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white text-sm focus:border-indigo-500 outline-none">
            </div>
            <button type="submit"
                class="w-full py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition inline-flex items-center justify-center gap-2 cursor-pointer">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                </svg>
                Iniciar turno de caja
            </button>
        </form>
    </div>

    <!-- Panel principal cuando existe turno abierto -->
    <div id="turnoCaja" class="hidden space-y-6">

        <!-- Info rápida del turno -->
        <div class="bg-slate-900/70 border border-slate-800 rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-300">
            <div id="datosTurno" class="font-medium"></div>
            <div class="text-slate-400">Los cobros de Ventas y Adelantos de Taller se sincronizan automáticamente.</div>
        </div>

        <!-- Tarjetas KPI -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5">
                <div class="flex items-center justify-between text-xs text-slate-400 mb-2">
                    <span>Fondo inicial</span>
                    <svg class="w-4 h-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/>
                    </svg>
                </div>
                <div id="kpiFondo" class="text-2xl font-bold text-white">S/ 0.00</div>
                <p class="text-[11px] text-slate-500 mt-1">Base de apertura en efectivo</p>
            </div>

            <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5">
                <div class="flex items-center justify-between text-xs text-slate-400 mb-2">
                    <span>Ingresos del turno</span>
                    <svg class="w-4 h-4 text-emerald-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>
                    </svg>
                </div>
                <div id="kpiIngresos" class="text-2xl font-bold text-emerald-400">S/ 0.00</div>
                <p id="kpiIngresosDetalle" class="text-[11px] text-slate-400 mt-1">Ventas, taller y manuales</p>
            </div>

            <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5">
                <div class="flex items-center justify-between text-xs text-slate-400 mb-2">
                    <span>Egresos del turno</span>
                    <svg class="w-4 h-4 text-rose-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="22 17 13.5 8.5 8.5 13.5 2 7"/><polyline points="16 17 22 17 22 11"/>
                    </svg>
                </div>
                <div id="kpiEgresos" class="text-2xl font-bold text-rose-400">S/ 0.00</div>
                <p class="text-[11px] text-slate-500 mt-1">Gastos operativos registrados</p>
            </div>

            <div class="bg-indigo-950/40 border border-indigo-500/30 rounded-2xl p-5">
                <div class="flex items-center justify-between text-xs text-indigo-300 mb-2">
                    <span>Efectivo esperado en caja</span>
                    <svg class="w-4 h-4 text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/><path d="M7 6h1v4"/><path d="m16.71 13.88.7.71-2.82 2.82"/>
                    </svg>
                </div>
                <div id="kpiEfectivoEsperado" class="text-2xl font-bold text-white">S/ 0.00</div>
                <p id="kpiDigitales" class="text-[11px] text-indigo-300/80 mt-1">Plin esperado: S/ 0.00</p>
            </div>
        </div>

        <!-- Desglose por método de pago (Efectivo y Plin) -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="bg-slate-900/80 border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                <div>
                    <span class="text-xs font-semibold text-emerald-400 uppercase">Efectivo esperado</span>
                    <p id="desgloseEfectivo" class="text-lg font-bold text-white mt-0.5">S/ 0.00</p>
                    <p id="subEfectivo" class="text-[11px] text-slate-400">Ventas: S/ 0.00 · Taller: S/ 0.00</p>
                </div>
                <span class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>
                    </svg>
                </span>
            </div>

            <div class="bg-slate-900/80 border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                <div>
                    <span class="text-xs font-semibold text-cyan-400 uppercase">Plin esperado</span>
                    <p id="desglosePlin" class="text-lg font-bold text-white mt-0.5">S/ 0.00</p>
                    <p id="subPlin" class="text-[11px] text-slate-400">Ventas: S/ 0.00 · Taller: S/ 0.00</p>
                </div>
                <span class="w-10 h-10 rounded-xl bg-cyan-500/10 border border-cyan-500/20 flex items-center justify-center text-cyan-400">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v3h-3M14 20h7"/>
                    </svg>
                </span>
            </div>
        </div>

        <!-- Zona operativa: Movimientos (2 cols) + Arqueo y Cierre (1 col) -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- Columna izquierda: Registro y tablas -->
            <div class="lg:col-span-2 space-y-6">

                <!-- Formulario de movimiento manual -->
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5">
                    <h2 class="text-sm font-bold text-white mb-4 flex items-center gap-2">
                        <svg class="w-4 h-4 text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/>
                        </svg>
                        Registrar ingreso o egreso manual
                    </h2>
                    <form id="movimientoCaja" class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                        <fieldset class="contents">
                            <div class="sm:col-span-3">
                                <label class="block text-[11px] font-semibold text-slate-400 mb-1">Tipo *</label>
                                <select name="movement_type" required
                                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white outline-none focus:border-indigo-500">
                                    <option value="expense">Egreso (-)</option>
                                    <option value="income">Ingreso (+)</option>
                                </select>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-[11px] font-semibold text-slate-400 mb-1">Método *</label>
                                <select name="payment_method" required
                                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white outline-none focus:border-indigo-500">
                                    <option value="efectivo">Efectivo</option>
                                    <option value="plin">Plin</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-semibold text-slate-400 mb-1">Monto (S/) *</label>
                                <input name="amount" type="number" min="0.01" max="999999999999.99" step="0.01" required
                                    placeholder="0.00"
                                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white outline-none focus:border-indigo-500">
                            </div>
                            <div class="sm:col-span-4">
                                <label class="block text-[11px] font-semibold text-slate-400 mb-1">Motivo / Concepto *</label>
                                <input name="description" type="text" maxlength="255" required
                                    placeholder="Ej. Compra de repuesto menor"
                                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white outline-none focus:border-indigo-500">
                            </div>
                        </fieldset>
                        <div class="sm:col-span-12 flex justify-end pt-1">
                            <button type="submit" id="btnGuardarMovimiento"
                                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition cursor-pointer">
                                Guardar movimiento
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Tabla de movimientos manuales del turno -->
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                        <h3 class="text-sm font-bold text-white">Movimientos manuales de caja</h3>
                        <span id="contadorMovimientos" class="text-xs text-slate-400">0 registros</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-800 text-[11px] uppercase text-slate-400 bg-slate-950/50">
                                    <th class="py-3 px-4">Hora</th>
                                    <th class="py-3 px-4">Tipo</th>
                                    <th class="py-3 px-4">Motivo</th>
                                    <th class="py-3 px-4">Método</th>
                                    <th class="py-3 px-4 text-right">Importe</th>
                                </tr>
                            </thead>
                            <tbody id="movimientosCaja" class="divide-y divide-slate-800/70 text-xs text-slate-200"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Tabla de ingresos sincronizados de Ventas y Taller -->
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                        <h3 class="text-sm font-bold text-white">Cobros integrados de Ventas y Taller</h3>
                        <span id="contadorIngresosSistema" class="text-xs text-slate-400">0 operaciones</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-800 text-[11px] uppercase text-slate-400 bg-slate-950/50">
                                    <th class="py-3 px-4">Origen</th>
                                    <th class="py-3 px-4">Referencia</th>
                                    <th class="py-3 px-4">Método</th>
                                    <th class="py-3 px-4">Fecha/Hora</th>
                                    <th class="py-3 px-4 text-right">Monto</th>
                                </tr>
                            </thead>
                            <tbody id="ingresosSistemaCaja" class="divide-y divide-slate-800/70 text-xs text-slate-200"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Columna derecha: Arqueo y cierre definitivo -->
            <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 h-fit space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <svg class="w-4 h-4 text-emerald-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="8" y1="10" x2="8.01" y2="10"/><line x1="12" y1="10" x2="12.01" y2="10"/><line x1="16" y1="10" x2="16.01" y2="10"/><line x1="8" y1="14" x2="8.01" y2="14"/><line x1="12" y1="14" x2="12.01" y2="14"/><line x1="16" y1="14" x2="16.01" y2="14"/><line x1="8" y1="18" x2="12" y2="18"/><line x1="16" y1="18" x2="16.01" y2="18"/>
                        </svg>
                        Arqueo y cierre de turno
                    </h2>
                    <button type="button" id="btnAutocompletar"
                        class="text-[11px] text-indigo-400 hover:text-indigo-300 underline cursor-pointer">
                        Copiar esperados
                    </button>
                </div>

                <p class="text-xs text-slate-400">
                    Ingresa los montos reales contados al cierre del turno para calcular diferencias y cerrar la caja.
                </p>

                <form id="cerrarCajaForm" class="space-y-3.5">
                    <div>
                        <div class="flex justify-between text-[11px] mb-1">
                            <label for="countedCash" class="font-semibold text-slate-300">Efectivo contado (S/) *</label>
                            <span id="diffCashBadge" class="text-slate-400">Dif: S/ 0.00</span>
                        </div>
                        <input id="countedCash" name="counted_cash" type="number" min="0" max="999999999999.99" step="0.01" required
                            placeholder="0.00"
                            class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white outline-none focus:border-emerald-500">
                    </div>

                    <div>
                        <div class="flex justify-between text-[11px] mb-1">
                            <label for="countedPlin" class="font-semibold text-slate-300">Plin verificado (S/) *</label>
                            <span id="diffPlinBadge" class="text-slate-400">Dif: S/ 0.00</span>
                        </div>
                        <input id="countedPlin" name="counted_plin" type="number" min="0" max="999999999999.99" step="0.01" required
                            placeholder="0.00"
                            class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white outline-none focus:border-cyan-500">
                    </div>

                    <div class="p-3 rounded-xl bg-slate-950 border border-slate-800 flex items-center justify-between text-xs">
                        <span class="text-slate-400 font-medium">Diferencia neta total:</span>
                        <span id="diffTotalTexto" class="font-bold text-slate-200">S/ 0.00</span>
                    </div>

                    <div>
                        <label for="closingNotes" class="block text-[11px] font-semibold text-slate-300 mb-1">
                            Observaciones de cierre (opcional)
                        </label>
                        <textarea id="closingNotes" name="closing_notes" rows="2" maxlength="500"
                            placeholder="Ej. Cuadre conforme sin novedades"
                            class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white outline-none focus:border-indigo-500"></textarea>
                    </div>

                    <button type="submit" id="btnCerrarCaja"
                        class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition inline-flex items-center justify-center gap-2 cursor-pointer">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                        </svg>
                        Cerrar y cuadrar caja
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Historial de turnos cerrados -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
            <h2 class="text-sm font-bold text-white flex items-center gap-2">
                <svg class="w-4 h-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                </svg>
                Historial de turnos cerrados
            </h2>
            <span class="text-xs text-slate-400">Últimos 10 cierres</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-800 text-[11px] uppercase text-slate-400 bg-slate-950/50">
                        <th class="py-3 px-4">Turno</th>
                        <th class="py-3 px-4">Fecha</th>
                        <th class="py-3 px-4">Responsable</th>
                        <th class="py-3 px-4 text-right">Fondo</th>
                        <th class="py-3 px-4 text-right">Esperado Total</th>
                        <th class="py-3 px-4 text-right">Contado Total</th>
                        <th class="py-3 px-4 text-right">Diferencia</th>
                        <th class="py-3 px-4">Notas</th>
                    </tr>
                </thead>
                <tbody id="historialCaja" class="divide-y divide-slate-800/70 text-xs text-slate-200"></tbody>
            </table>
        </div>
    </div>
</div>

<script src="../assets/js/caja.js?v=3"></script>
<?php
if (file_exists(__DIR__ . '/../includes/footer.php')) {
    require_once __DIR__ . '/../includes/footer.php';
} else {
    echo '</main></body></html>';
}