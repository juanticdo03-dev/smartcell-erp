<?php require_once '../includes/header.php'; ?>

<div class="max-w-6xl mx-auto space-y-5">

    <!-- Encabezado -->
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">PUNTO DE VENTA</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Venta rápida</h1>
            <p class="text-xs text-slate-500 mt-0.5">Escanea o busca el producto, presiona Enter para agregarlo y cobra con F2.</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="hidden md:inline text-[11px] text-slate-400">
                <kbd class="px-1.5 py-0.5 border border-slate-200 rounded bg-slate-50 font-mono">Enter</kbd> agregar ·
                <kbd class="px-1.5 py-0.5 border border-slate-200 rounded bg-slate-50 font-mono">F2</kbd> cobrar ·
                <kbd class="px-1.5 py-0.5 border border-slate-200 rounded bg-slate-50 font-mono">Esc</kbd> limpiar búsqueda
            </span>
            <a href="ventas.php"
               class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors">
                Volver a Ventas
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-5 gap-5">

        <!-- IZQUIERDA: buscador + resultados -->
        <section class="lg:col-span-3 bg-white rounded-2xl p-5 border border-slate-100 shadow-xs space-y-4">
            <div>
                <label for="posBuscar" class="block text-[11px] font-semibold text-slate-600 mb-1">Buscar producto (nombre o código)</label>
                <input type="text" id="posBuscar" autocomplete="off" autofocus
                       placeholder="Escribe o escanea un código y presiona Enter..."
                       class="w-full p-3 border border-slate-200 rounded-xl text-sm bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
            </div>

            <div id="posResultados" class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-[28rem] overflow-y-auto pr-1">
                <p class="text-xs text-slate-400 col-span-full">Cargando productos...</p>
            </div>
        </section>

        <!-- DERECHA: carrito + cobro -->
        <section class="lg:col-span-2 bg-white rounded-2xl p-5 border border-slate-100 shadow-xs space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-slate-900">Carrito <span id="posItems" class="text-slate-400 font-semibold">(0)</span></h2>
                <button type="button" onclick="vaciarCarrito()" class="text-[11px] font-bold text-rose-500 hover:text-rose-700 cursor-pointer">Vaciar</button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead>
                        <tr class="text-slate-500 border-b border-slate-100">
                            <th class="p-2 font-semibold">Producto</th>
                            <th class="p-2 font-semibold">Cant.</th>
                            <th class="p-2 font-semibold text-right">Subtotal</th>
                            <th class="p-2"></th>
                        </tr>
                    </thead>
                    <tbody id="posCarritoCuerpo">
                        <tr><td colspan="4" class="p-4 text-center text-slate-400">El carrito está vacío</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Cliente y método de pago -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="posCliente" class="block text-[11px] font-semibold text-slate-600 mb-1">Cliente</label>
                    <select id="posCliente" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
                        <option value="">Cargando clientes...</option>
                    </select>
                </div>
                <div>
                    <label for="posPago" class="block text-[11px] font-semibold text-slate-600 mb-1">Método de pago</label>
                    <select id="posPago" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
                        <option value="efectivo" selected>Efectivo</option>
                        <option value="plin">Plin</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="transferencia">Transferencia</option>
                    </select>
                </div>
            </div>

            <!-- Efectivo: paga con / vuelto -->
            <div id="posEfectivoBox" class="grid grid-cols-2 gap-3 p-3 bg-slate-50 rounded-xl border border-slate-200/70">
                <div>
                    <label for="posPagaCon" class="block text-[11px] font-semibold text-slate-600 mb-1">Paga con (S/)</label>
                    <input type="number" id="posPagaCon" min="0" step="0.10" inputmode="decimal" placeholder="Monto exacto"
                           class="w-full p-2.5 border border-slate-200 rounded-xl text-sm bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
                <div>
                    <span class="block text-[11px] font-semibold text-slate-600 mb-1">Vuelto</span>
                    <span id="posVuelto" class="block p-2.5 text-lg font-extrabold text-emerald-600">S/ 0.00</span>
                </div>
            </div>

            <!-- Otros métodos: número de operación (y QR de Plin) -->
            <div id="posOperacionBox" class="hidden p-3 bg-slate-50 rounded-xl border border-slate-200/70 space-y-2">
                <div id="posQrPlinBox" class="hidden text-center space-y-2">
                    <img id="posQrPlin" src="../assets/img/qr-plin.jpeg" alt="Código QR de Plin de Smartcell"
                         title="Toca para ampliar" onclick="ampliarQrPlin()"
                         class="w-40 max-w-full mx-auto rounded-xl border border-slate-200 p-1 bg-white cursor-zoom-in">
                    <button type="button" onclick="ampliarQrPlin()"
                            class="px-3 py-1.5 bg-white border border-indigo-200 text-indigo-700 rounded-lg text-[11px] font-bold hover:bg-indigo-50 cursor-pointer">
                        Ampliar QR
                    </button>
                </div>
                <label for="posOperacion" class="block text-[11px] font-semibold text-slate-600">Número de operación (opcional)</label>
                <input type="text" id="posOperacion" maxlength="100" autocomplete="off"
                       class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
            </div>

            <!-- Vale -->
            <div>
                <label for="posVale" class="block text-[11px] font-semibold text-slate-600 mb-1">Vale de descuento (opcional)</label>
                <div class="flex gap-2">
                    <input type="text" id="posVale" autocomplete="off" placeholder="Código del vale"
                           class="flex-1 p-2.5 border border-slate-200 rounded-xl text-xs uppercase bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
                    <button type="button" id="btnAplicarVale" onclick="aplicarVale()"
                            class="px-4 py-2.5 bg-slate-900 hover:bg-slate-700 text-white rounded-xl text-xs font-bold cursor-pointer transition-colors">
                        Aplicar
                    </button>
                    <button type="button" id="btnQuitarVale" onclick="quitarVale()"
                            class="hidden px-3 py-2.5 border border-slate-200 text-rose-500 rounded-xl text-xs font-bold hover:bg-rose-50 cursor-pointer">
                        Quitar
                    </button>
                </div>
                <p id="posValeMsg" class="text-[11px] mt-1 min-h-[1rem]"></p>
            </div>

            <!-- Totales -->
            <div class="border-t border-slate-100 pt-3 space-y-1">
                <div class="flex justify-between text-xs text-slate-500">
                    <span>Subtotal</span><span id="posSubtotal">S/ 0.00</span>
                </div>
                <div id="posDescuentoFila" class="hidden flex justify-between text-xs text-emerald-600 font-semibold">
                    <span>Descuento (vale)</span><span id="posDescuento">- S/ 0.00</span>
                </div>
                <div class="flex justify-between text-base font-extrabold text-slate-900">
                    <span>Total</span><span id="posTotal">S/ 0.00</span>
                </div>
            </div>

            <button type="button" id="btnCobrar" onclick="cobrar()"
                    class="w-full py-3 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-sm font-bold shadow-xs transition-colors cursor-pointer">
                Cobrar (F2)
            </button>
        </section>
    </div>
</div>

<script src="../assets/js/venta-rapida.js?v=20261201"></script>

<?php require_once '../includes/footer.php'; ?>
