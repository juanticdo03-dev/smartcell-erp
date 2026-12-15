<?php
require_once '../includes/header.php';
require_once __DIR__ . '/../api/config/auth_guard.php';
requireAuth();
$isAdmin = currentUserIsAdmin();
?>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<?php if ($isAdmin): ?>
<script src="../assets/js/productos-precios.js?v=20261120"></script>
<?php endif; ?>

<div class="max-w-6xl mx-auto space-y-5" data-nx-module="inventario">
    <!-- Encabezado -->
    <header class="nx-page-header flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">INVENTARIO</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Productos</h1>
            <p class="text-xs text-slate-500 mt-0.5">Consulta existencias, precios y alertas de reposición. Abre un producto para ver su detalle.</p>
        </div>

        <div class="nx-actions flex flex-wrap gap-2">
            <a href="etiquetas.php" class="px-5 py-2.5 bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 rounded-xl text-xs font-bold inline-flex items-center gap-2">
                <i data-lucide="scan-line" class="w-4 h-4" aria-hidden="true"></i>
                Etiquetas
            </a>
            <?php if ($isAdmin): ?>
            <a href="productos_importar.php" class="px-5 py-2.5 bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 rounded-xl text-xs font-bold shadow-xs transition-colors inline-flex items-center gap-2">
                <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                Importar Excel
            </a>
            <button onclick="document.getElementById('modalProducto').classList.remove('hidden')" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
                Nuevo producto
            </button>
            <?php endif; ?>
        </div>
    </header>

    <!-- Caja de Filtros Flotante -->
    <section class="nx-card nx-section bg-white rounded-2xl p-5 border border-slate-100 shadow-xs" aria-labelledby="inventarioBuscarTitulo">
        <div class="mb-4">
            <h2 id="inventarioBuscarTitulo" class="text-sm font-bold text-slate-900">Encuentra un producto</h2>
            <p class="text-xs text-slate-500 mt-1">Combina los filtros para consultar una categoría o detectar qué productos necesitan reposición.</p>
        </div>
    <div class="nx-filters grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div>
            <label for="filtroNombre" class="block text-[11px] font-semibold text-slate-600 mb-1">Nombre</label>
            <input type="text" id="filtroNombre" data-nx-search oninput="filtrarProductos()" placeholder="Buscar por nombre..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label for="filtroCodigo" class="block text-[11px] font-semibold text-slate-600 mb-1">Código</label>
            <input type="text" id="filtroCodigo" oninput="filtrarProductos()" placeholder="Buscar por código..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label for="filtroCategoria" class="block text-[11px] font-semibold text-slate-600 mb-1">Categoría</label>
            <select id="filtroCategoria"
        onchange="filtrarProductos()"
        class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none cursor-pointer">
    <option value="">Todas</option>
    <option value="Celulares">📱 Celulares</option>
    <option value="Computadoras/Laptops">💻 Computadoras / Laptops</option>
    <option value="Accesorios">🎧 Accesorios</option>
    <option value="Repuestos">🔧 Repuestos</option>
    <option value="Fundas">📲 Fundas</option>
    <option value="Micas">🛡️ Micas</option>
    <option value="Otros">📦 Otros</option>
</select>
        </div>
        <div>
            <label for="filtroEstado" class="block text-[11px] font-semibold text-slate-600 mb-1">Estado de stock</label>
            <select id="filtroEstado" onchange="filtrarProductos()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todos</option>
                <option value="CON_STOCK">Con stock</option>
                <option value="STOCK_BAJO">Stock bajo</option>
                <option value="SIN_STOCK">Sin stock</option>
                <option value="REPONER">Requieren reposición</option>
            </select>
        </div>
    </div>
    </section>


    <!-- =====================================================
         SMARTCELL CATEGORY NAV v1
    ====================================================== -->

    <div class="smartcell-category-nav" role="group" aria-label="Filtrar por categoría">

        <button
            type="button"
            class="smartcell-category-card active"
            data-category=""
            onclick="seleccionarCategoriaRapida('')"
        >
            <span class="smartcell-category-icon">📦</span>

            <span class="smartcell-category-info">
                <strong>Todos</strong>
                <small id="catCountTodos">—</small>
            </span>
        </button>


        <button
            type="button"
            class="smartcell-category-card"
            data-category="Celulares"
            onclick="seleccionarCategoriaRapida('Celulares')"
        >
            <span class="smartcell-category-icon">📱</span>

            <span class="smartcell-category-info">
                <strong>Celulares</strong>
                <small id="catCountCelulares">—</small>
            </span>
        </button>


        <button
            type="button"
            class="smartcell-category-card"
            data-category="Computadoras/Laptops"
            onclick="seleccionarCategoriaRapida('Computadoras/Laptops')"
        >
            <span class="smartcell-category-icon">💻</span>

            <span class="smartcell-category-info">
                <strong>Computadoras / Laptops</strong>
                <small id="catCountComputadoras">—</small>
            </span>
        </button>


        <button
            type="button"
            class="smartcell-category-card"
            data-category="Accesorios"
            onclick="seleccionarCategoriaRapida('Accesorios')"
        >
            <span class="smartcell-category-icon">🎧</span>

            <span class="smartcell-category-info">
                <strong>Accesorios</strong>
                <small id="catCountAccesorios">—</small>
            </span>
        </button>


        <button
            type="button"
            class="smartcell-category-card"
            data-category="Repuestos"
            onclick="seleccionarCategoriaRapida('Repuestos')"
        >
            <span class="smartcell-category-icon">🔧</span>

            <span class="smartcell-category-info">
                <strong>Repuestos</strong>
                <small id="catCountRepuestos">—</small>
            </span>
        </button>


        <button type="button" class="smartcell-category-card" data-category="Fundas" onclick="seleccionarCategoriaRapida('Fundas')">
            <span class="smartcell-category-icon">📲</span>
            <span class="smartcell-category-info"><strong>Fundas</strong><small id="catCountFundas">—</small></span>
        </button>

        <button type="button" class="smartcell-category-card" data-category="Micas" onclick="seleccionarCategoriaRapida('Micas')">
            <span class="smartcell-category-icon">🛡️</span>
            <span class="smartcell-category-info"><strong>Micas</strong><small id="catCountMicas">—</small></span>
        </button>

        <button
            type="button"
            class="smartcell-category-card"
            data-category="Otros"
            onclick="seleccionarCategoriaRapida('Otros')"
        >
            <span class="smartcell-category-icon">🧩</span>

            <span class="smartcell-category-info">
                <strong>Otros</strong>
                <small id="catCountOtros">—</small>
            </span>
        </button>

    </div>
<!-- Tarjetas de Conteo Resumen -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4" role="group" aria-label="Resumen de existencias">
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">REFERENCIAS</span>
            <h3 id="resumenTotal" class="text-3xl font-extrabold text-slate-900 mt-1">—</h3>
        </div>
        <button type="button" onclick="StockMinimo.filtrar('SIN_STOCK')" title="Filtrar productos sin stock" class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs cursor-pointer hover:border-rose-200 transition-colors text-left">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">SIN STOCK</span>
            <strong id="resumenSinStock" class="block text-3xl font-extrabold text-rose-600 mt-1">—</strong>
            <span class="block text-[11px] text-slate-400 mt-0.5">Ver productos sin existencias</span>
        </button>
        <button type="button" onclick="StockMinimo.filtrar('STOCK_BAJO')" title="Filtrar productos con stock bajo" class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs cursor-pointer hover:border-amber-200 transition-colors text-left">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">STOCK BAJO (&le; MÍNIMO)</span>
            <strong id="resumenBajoStock" class="block text-3xl font-extrabold text-amber-500 mt-1">—</strong>
            <span class="block text-[11px] text-slate-400 mt-0.5">Ver productos en su mínimo o por debajo</span>
        </button>
    </div>

    <!-- Tabla Blanca Limpia -->
    <section class="nx-card bg-white rounded-2xl border border-slate-100 shadow-xs" aria-labelledby="inventarioListadoTitulo">
        <div class="nx-section p-5 border-b border-slate-100">
            <h2 id="inventarioListadoTitulo" class="text-sm font-bold text-slate-900">Listado de productos</h2>
            <p class="text-xs text-slate-500 mt-1">Consulta el stock y el precio de venta. Selecciona una fila para abrir el detalle.</p>
        </div>
    <div class="overflow-x-auto">
        <table data-nx-table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
    <tr>
        <th class="p-4">Imagen</th>
        <th class="p-4">Código</th>
        <th class="p-4">Producto</th>
        <th class="p-4">Categoría</th>
        <th class="p-4">Stock</th>
        <?php if ($isAdmin): ?>
        <th class="p-4">Costo</th>
        <?php endif; ?>
        <th class="p-4">Venta</th>
        <?php if ($isAdmin): ?>
        <th class="p-4">Ganancia</th>
        <?php endif; ?>
        <th class="p-4">Estado</th>
        <th class="p-4 text-right">Acciones</th>
    </tr>
</thead>
<tbody id="listaProductos" class="divide-y divide-slate-100 text-slate-700">
                <tr><td colspan="<?= $isAdmin ? 10 : 8 ?>" class="py-12 text-center text-slate-400">Cargando inventario...</td></tr>
            </tbody>
        </table>
    </div>
    </section>
</div>

<!-- Modal para Crear Producto -->
 <?php if ($isAdmin): ?>
<div id="modalProducto" class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-xl border border-slate-100">
        <h3 class="text-base font-bold text-slate-900 mb-1">Nuevo producto</h3>
        <p class="text-xs text-slate-500 mb-4">Registra el producto, sus existencias iniciales y su precio de venta.</p>
        <form id="formCrearProducto" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Nombre / Modelo *</label>
                <input type="text" id="prodNombre" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="Ej. Audífonos Bluetooth" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Código (Opcional)</label>
                    <div class="flex gap-2">
                        <input type="text" id="prodCodigo" title="Escribe el código, dispara aquí un lector USB o usa la cámara" class="w-full min-w-0 p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="Auto si se deja vacío">
                        <button type="button" onclick="abrirEscanerCodigo()" title="Leer el código de barras de la caja con la cámara" class="shrink-0 px-3 py-2 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer whitespace-nowrap">📷 Escanear</button>
                    </div>
                    <p id="prodCodigoAviso" class="hidden text-[10px] text-emerald-600 mt-1"></p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Categoría</label>
                    <select id="prodCategoria"
        class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none bg-white">
    <option value="Celulares">📱 Celulares</option>
    <option value="Computadoras/Laptops">💻 Computadoras / Laptops</option>
    <option value="Accesorios" selected>🎧 Accesorios</option>
    <option value="Repuestos">🔧 Repuestos</option>
    <option value="Fundas">📲 Fundas</option>
    <option value="Micas">🛡️ Micas</option>
    <option value="Otros">📦 Otros</option>
</select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Cantidad Inicial</label>
                    <input type="number" id="prodStock" min="0" value="10" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">P. Venta (S/)</label>
                    <input type="number" step="0.01" id="prodPrecio" min="0.10" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="0.00" required>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">
                        Costo actual (S/)
                    </label>

                    <input type="number"
                           step="0.01"
                           min="0"
                           value="0"
                           id="prodCosto"
                           class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none"
                           placeholder="0.00">

                    <p class="text-[9px] text-slate-400 mt-1">
                        Se actualizará automáticamente al registrar compras.
                    </p>
                </div>
            </div>
                        <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">
                    Imagen del producto
                </label>

                <div class="flex items-center gap-3">
                    <div class="w-28 h-28 shrink-0 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center overflow-hidden"
                         id="previewImagenProducto">
                        <span class="text-xl">📷</span>
                    </div>

                    <div class="flex-1">
                        <input
    type="file"
    id="prodArchivoImagen"
    accept="image/png,image/jpeg,image/webp"
    class="hidden"
>

<div class="mb-3">

    <label
        for="prodArchivoImagen"
        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-indigo-500/30 bg-indigo-500/10 text-indigo-300 text-xs font-bold cursor-pointer hover:bg-indigo-500/20 transition-colors"
    >
        <span>📁</span>
        Elegir imagen
    </label>

    <span
        id="prodArchivoNombre"
        class="ml-2 text-[10px] text-slate-400"
    >
        Ningún archivo seleccionado
    </span>

</div>

<input type="url"
                               id="prodImagen"
                               class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none"
                               placeholder="https://.../producto.jpg">

                        <p class="text-[9px] text-slate-400 mt-1">
                            URL de imagen almacenada en la nube. No ocupa espacio en el servidor.
                        </p>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-4">
                <button type="button" onclick="document.getElementById('modalProducto').classList.add('hidden')" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" class="px-4 py-2 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold cursor-pointer">Guardar</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal para Editar Producto -->
<div id="modalEditarProducto" class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-xl border border-slate-100">
        <h3 class="text-base font-bold text-slate-900 mb-4">Editar Producto</h3>
        <form id="formEditarProducto" class="space-y-4">
            <input type="hidden" id="editProdId">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Nombre / Modelo *</label>
                <input type="text" id="editProdNombre" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Código</label>
                    <input type="text" id="editProdCodigo" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-slate-100 text-slate-500 outline-none" readonly>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Categoría</label>
                    <select id="editProdCategoria" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none bg-white">
                        <option value="Celulares">📱 Celulares</option>
                        <option value="Computadoras/Laptops">💻 Computadoras / Laptops</option>
                        <option value="Accesorios">🎧 Accesorios</option>
                        <option value="Repuestos">🔧 Repuestos</option>
                        <option value="Fundas">📲 Fundas</option>
                        <option value="Micas">🛡️ Micas</option>
                        <option value="Otros">📦 Otros</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Costo (S/)</label>
                    <input type="number" step="0.01" min="0" id="editProdCosto" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">P. Venta (S/)</label>
                    <input type="number" step="0.01" min="0" id="editProdPrecio" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Stock Mínimo</label>
                    <input type="number" min="0" id="editProdMinStock" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="5 (por defecto)" title="Vacío: se usa el mínimo por defecto (5). Con 0 solo avisa cuando se agote.">
                </div>
            </div>
            <p class="text-[10px] text-slate-400">
                * Para modificar las existencias de stock, utiliza los módulos de Compras, Ventas o Ajuste de Kardex para garantizar la integridad contable.
            </p>
            <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
                <button type="button" onclick="cerrarModalEditarProducto()" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" id="btnSubmitEditProd" class="px-4 py-2 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold cursor-pointer">Actualizar Producto</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- =====================================================
     MODAL DETALLE DE PRODUCTO
====================================================== -->
<div
    id="modalDetalleProducto"
    class="fixed inset-0 bg-slate-950/70 backdrop-blur-sm z-[60] p-4 items-start justify-center" style="display:none; overflow-y:auto;"
    onclick="if(event.target === this) cerrarDetalleProducto()"
>
    <div
        class="bg-white rounded-3xl w-full max-w-4xl my-4 border border-slate-200 shadow-2xl" style="max-height:calc(100vh - 2rem); overflow-y:auto;"
        onclick="event.stopPropagation()"
    >

        <!-- CABECERA -->
        <div class="flex items-center justify-between px-6 py-5 border-b border-slate-200">

            <div>
                <div class="flex items-center gap-2 mb-1">

                    <span
                        id="detalleCategoria"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold border border-indigo-200 text-indigo-600 bg-indigo-50">
                        Producto
                    </span>

                    <span
                        id="detalleEstado"
                        class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold">
                        -
                    </span>

                </div>

                <h2
                    id="detalleNombre"
                    class="text-xl font-extrabold text-slate-900">
                    Producto
                </h2>

                <p
                    id="detalleCodigo"
                    class="text-xs text-slate-400 mt-1 font-mono">
                    PRD-00000
                </p>
            </div>

            <button type="button" onclick="cerrarDetalleProducto()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>

        </div>

        <!-- CUERPO -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-6">

            <!-- IMAGEN GRANDE -->
            <div>

                <div
                    id="detalleImagen"
                    class="relative w-full aspect-square max-h-[420px] overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 flex items-center justify-center"
                >
                    <span class="text-7xl">📦</span>
                </div>

                <p class="text-[10px] text-slate-400 mt-2 text-center">
                    Imagen principal del producto
                </p>

            </div>

            <!-- INFORMACION -->
            <div class="flex flex-col">

                <div class="mb-5">

                    <p class="text-[10px] uppercase tracking-[0.15em] text-slate-400 font-bold mb-2">
                        Información del inventario
                    </p>

                    <div class="grid grid-cols-2 gap-3">

                        <div class="rounded-2xl border border-slate-200 p-4">
                            <p class="text-[10px] text-slate-400 uppercase font-bold">
                                Stock actual
                            </p>

                            <p
                                id="detalleStock"
                                class="text-2xl font-extrabold text-slate-900 mt-1">
                                0
                            </p>

                            <p class="text-[10px] text-slate-400 mt-1">
                                unidades
                            </p>

                            <!-- Stock mínimo (assets/js/stock-minimo.js). Se cambia desde "Editar producto". -->
                            <p id="detalleStockMinimo" class="text-[10px] text-slate-400 mt-1"></p>
                        </div>

                        <div class="rounded-2xl border border-slate-200 p-4">
                            <p class="text-[10px] text-slate-400 uppercase font-bold">
                                Categoría
                            </p>

                            <p
                                id="detalleCategoriaTexto"
                                class="text-sm font-bold text-slate-900 mt-2">
                                -
                            </p>
                        </div>

                    </div>

                </div>


                <p class="text-[10px] uppercase tracking-[0.15em] text-slate-400 font-bold mb-2">
                    Información comercial
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <?php if ($isAdmin): ?>
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-[10px] text-slate-400 uppercase font-bold">
                            Costo
                        </p>

                        <p
                            id="detalleCosto"
                            class="text-lg font-bold text-slate-200 mt-1">
                            S/ 0.00
                        </p>
                    </div>
                <?php endif; ?>

                    <div class="rounded-2xl border border-indigo-500/30 p-4">
                        <p class="text-[10px] text-slate-400 uppercase font-bold">
                            Precio venta
                        </p>

                        <p
                            id="detalleVenta"
                            class="text-lg font-extrabold text-indigo-400 mt-1">
                            S/ 0.00
                        </p>
                    </div>

                        <?php if ($isAdmin): ?>
                    <div class="rounded-2xl border border-emerald-500/30 p-4">
                        <p class="text-[10px] text-slate-400 uppercase font-bold">
                            Ganancia
                        </p>

                        <p
                            id="detalleGanancia"
                            class="text-lg font-extrabold text-emerald-400 mt-1">
                            S/ 0.00
                        </p>
                    </div>
                <?php endif; ?>
                </div>


                <!-- INFORMACION RAPIDA -->
                <div class="mt-5 rounded-2xl border border-slate-200 p-4">

                    <div class="flex items-center gap-3">

                        <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-indigo-500/10 border border-indigo-500/20">
                            <i data-lucide="package-search" class="w-5 h-5 text-indigo-400"></i>
                        </div>

                        <div>
                            <p class="text-xs font-bold text-slate-200">
                                Producto registrado en SmartCell
                            </p>

                            <p class="text-[10px] text-slate-400 mt-0.5">
                                Consulta rápida de stock, costo, venta e imagen.
                            </p>
                        </div>

                    </div>

                </div>


                <?php if ($isAdmin): ?>
                <!-- HISTORIAL DE PRECIOS (assets/js/productos-precios.js). Se registra al guardar en "Editar producto". -->
                <div class="mt-5 rounded-2xl border border-slate-200 p-4">
                    <p class="text-[10px] text-slate-400 uppercase font-bold mb-2">Historial de precios</p>
                    <div id="detalleHistorialPrecios" class="max-h-40 overflow-y-auto"></div>
                </div>
                <?php endif; ?>

                <!-- BOTONES -->
                <div class="mt-auto pt-6 flex flex-wrap justify-end gap-2">

                    <button
                        type="button"
                        onclick="abrirBarcodeDesdeDetalle()"
                        class="px-4 py-2.5 border border-indigo-400/30 rounded-xl text-xs font-bold cursor-pointer"
                    >
                        <i data-lucide="barcode" class="w-4 h-4"></i>
                        Código de barras
                    </button>

                    <button
                        type="button"
                        onclick="cerrarDetalleProducto()"
                        class="px-4 py-2.5 border border-slate-300 rounded-xl text-xs font-bold cursor-pointer"
                    >
                        Cerrar
                    </button>

                </div>

            </div>

        </div>

    </div>
</div>
<!-- Modal Código de Barras (Idéntico a BarcodeModal.tsx) -->
<div id="modalBarcode" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-3xl p-6 w-full max-w-sm border border-slate-100 shadow-2xl space-y-4">
        <div class="flex justify-between items-center pb-2 border-b border-slate-100">
            <div>
                <h3 class="text-sm font-bold text-slate-900" id="barcodeModalTitle">Etiqueta de Producto</h3>
                <p class="text-[11px] text-slate-400" id="barcodeModalSub"></p>
            </div>
            <button type="button" onclick="cerrarModalBarcode()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <div class="bg-slate-50 p-4 rounded-2xl border border-slate-200/60 flex flex-col items-center justify-center text-center">
            <p id="barcodeProductName" class="text-[11px] font-bold text-slate-800 uppercase max-w-[240px] truncate mb-2"></p>
            <svg id="barcodeSvg" class="max-w-full"></svg>
            <p id="barcodeProductPrice" class="text-sm font-extrabold text-slate-900 mt-2"></p>
        </div>

        <div class="flex items-center justify-between text-xs text-slate-600 px-1">
            <label class="font-semibold">Cantidad de etiquetas:</label>
            <input type="number" id="barcodeCopies" value="1" min="1" max="50" class="w-16 p-2 text-center border border-slate-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
        </div>

        <div class="flex gap-2 pt-2">
            <button onclick="cerrarModalBarcode()" class="flex-1 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer">
                Cerrar
            </button>
            <button onclick="imprimirEtiquetas80mm()" class="flex-1 py-2.5 rounded-xl bg-[#4f46e5] hover:bg-[#4338ca] text-white text-xs font-bold flex items-center justify-center gap-2 shadow-xs transition-colors cursor-pointer">
                <i data-lucide="printer" class="w-4 h-4"></i>
                <span>Imprimir 80mm</span>
            </button>
        </div>
    </div>
</div>

<!-- Escáner con la cámara: ventana y lógica compartidas con Reparaciones -->
<script src="../assets/js/escaner-codigos.js?v=20261113b"></script>
<!-- Control de stock mínimo -->
<script src="../assets/js/stock-minimo.js?v=20261124"></script>

<script>
let catalogoCompleto = [];
window.productosGlobal = catalogoCompleto;
let productoBarcodeActual = null;
let inventarioConfirmado = false;
let errorCargaInventario = false;

const statusBadges = {
    'CON_STOCK': 'bg-emerald-50 text-emerald-600 border border-emerald-100',
    'STOCK_BAJO': 'bg-amber-50 text-amber-600 border border-amber-100',
    'SIN_STOCK': 'bg-rose-50 text-rose-600 border border-rose-100'
};

const statusText = {
    'CON_STOCK': 'Con stock',
    'STOCK_BAJO': 'Stock bajo',
    'SIN_STOCK': 'Sin stock'
};

async function cargarInventario() {
    try {
        const res = await fetch('../api/productos.php');
        const json = await res.json();
        if (!res.ok || json.status !== 'ok' || !Array.isArray(json.data)) {
            throw new Error('No se pudo consultar el inventario.');
        }
        catalogoCompleto = json.data;
        window.productosGlobal = catalogoCompleto;
        await StockMinimo.cargar(catalogoCompleto);
        inventarioConfirmado = true;
        errorCargaInventario = false;
        actualizarConteosCategorias();
        actualizarContadores(catalogoCompleto);
        renderizarTabla(catalogoCompleto);
    } catch (e) {
        errorCargaInventario = true;
        document.getElementById('listaProductos').innerHTML = `<tr><td colspan="<?= $isAdmin ? 10 : 8 ?>" data-nx-error class="nx-empty p-6 text-center text-rose-500"><strong class="block">No se pudo cargar el inventario</strong><span class="block mt-1">${inventarioConfirmado ? 'Se conservan las últimas cifras confirmadas. ' : ''}Revisa tu conexión y vuelve a cargar la página.</span></td></tr>`;
    }
}


function normalizarCategoriaInventario(categoria) {

    const oficiales = [
        'Celulares',
        'Computadoras/Laptops',
        'Accesorios',
        'Repuestos',
        'Fundas',
        'Micas',
        'Otros'
    ];

    return oficiales.includes(categoria)
        ? categoria
        : 'Otros';
}


function seleccionarCategoriaRapida(categoria) {

    const select =
        document.getElementById('filtroCategoria');

    select.value =
        categoria;

    filtrarProductos();
}


function actualizarCategoriaActiva() {

    const categoria =
        document.getElementById('filtroCategoria').value;


    document
        .querySelectorAll('.smartcell-category-card')
        .forEach(btn => {

            const activa =
                btn.dataset.category === categoria;

            btn.classList.toggle(
                'active',
                activa
            );
        });
}


function actualizarConteosCategorias() {

    const conteos = {
        Celulares: 0,
        'Computadoras/Laptops': 0,
        Accesorios: 0,
        Repuestos: 0,
        Fundas: 0,
        Micas: 0,
        Otros: 0
    };


    catalogoCompleto.forEach(producto => {

        const categoria =
            normalizarCategoriaInventario(
                producto.category || ''
            );

        conteos[categoria]++;
    });


    document.getElementById('catCountTodos').textContent =
        `${catalogoCompleto.length} productos`;

    document.getElementById('catCountCelulares').textContent =
        `${conteos.Celulares} productos`;

    document.getElementById('catCountComputadoras').textContent =
        `${conteos['Computadoras/Laptops']} productos`;

    document.getElementById('catCountAccesorios').textContent =
        `${conteos.Accesorios} productos`;

    document.getElementById('catCountRepuestos').textContent =
        `${conteos.Repuestos} productos`;

    document.getElementById('catCountFundas').textContent =
        `${conteos.Fundas} productos`;

    document.getElementById('catCountMicas').textContent =
        `${conteos.Micas} productos`;

    document.getElementById('catCountOtros').textContent =
        `${conteos.Otros} productos`;
}

function actualizarContadores(items) {
    document.getElementById('resumenTotal').textContent = items.length;
    document.getElementById('resumenSinStock').textContent = items.filter(p => p.status === 'SIN_STOCK').length;
    document.getElementById('resumenBajoStock').textContent = items.filter(p => p.status === 'STOCK_BAJO').length;
}

// Las fotos importadas se guardan en el servidor como "uploads/productos/archivo.webp".
// Esta página está dentro de /pages, así que esas rutas necesitan "../" delante.
function urlImagenProducto(url) {
    const valor = String(url ?? '').trim();
    if (valor === '' || /^https?:\/\//i.test(valor)) return valor;
    return '../' + valor.replace(/^\/+/, '');
}

function escaparInventario(valor) {
    return String(valor ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function iconoCategoria(categoria) {
    const iconos = {
        'Celulares': '📱',
        'Computadoras/Laptops': '💻',
        'Accesorios': '🎧',
        'Repuestos': '🔧',
        'Fundas': '📲',
        'Micas': '🛡️',
        'Otros': '📦'
    };

    return iconos[categoria] || '📦';
}

function imagenProducto(p) {
    if (!p.image_url) {
        return `
            <div class="w-12 h-12 rounded-xl bg-slate-100 border border-slate-200 flex items-center justify-center text-xl">
                ${iconoCategoria(p.category)}
            </div>
        `;
    }

    return `
        <div class="w-12 h-12 rounded-xl bg-white border border-slate-200 overflow-hidden flex items-center justify-center">
            <img
                src="${escaparInventario(urlImagenProducto(p.image_url))}"
                alt="${escaparInventario(p.name)}"
                loading="lazy"
                class="w-full h-full object-cover"
                onerror="this.style.display='none'; this.parentElement.innerHTML='<span class=&quot;text-xl&quot;>📦</span>'"
            >
        </div>
    `;
}

function renderizarTabla(datos) {
    const tbody = document.getElementById('listaProductos');
    const columnas = <?= $isAdmin ? 10 : 8 ?>;

    if (datos.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="${columnas}" class="nx-empty py-12 text-center text-slate-400">
                    <strong class="block text-slate-700">No hay productos para mostrar</strong>
                    <span class="block mt-1">Prueba otro nombre o código, o selecciona todas las categorías y estados.</span>
                </td>
            </tr>
        `;
        return;
    }

    tbody.innerHTML = datos.map(p => {
        const costo = Number(p.cost_price || 0);
        const venta = Number(p.sale_price || 0);
        const ganancia = venta - costo;

        const claseGanancia =
            ganancia > 0
                ? 'text-emerald-600'
                : ganancia < 0
                    ? 'text-rose-600'
                    : 'text-slate-400';

        return `
            <tr data-product-id="${Number(p.id)}" style="cursor:pointer" title="Ver detalle del producto" class="product-row hover:bg-slate-50/60 transition-colors">

                <td class="p-4">
                    ${imagenProducto(p)}
                </td>

                <td class="p-4 font-mono font-medium text-slate-500 whitespace-nowrap">
                    ${escaparInventario(p.code)}
                </td>

                <td class="p-4 min-w-[180px]">
                    <div class="font-bold text-slate-900">
                        ${escaparInventario(p.name)}
                    </div>
                </td>

                <td class="p-4 whitespace-nowrap">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 font-semibold">
                        ${iconoCategoria(p.category)}
                        ${escaparInventario(p.category)}
                    </span>
                </td>

                <td class="p-4 font-bold text-slate-700 text-center whitespace-nowrap">
                    ${StockMinimo.celda(p)}
                </td>

                <?php if ($isAdmin): ?>
                <td class="p-4 whitespace-nowrap text-slate-500">
                    S/ ${costo.toFixed(2)}
                </td>
                <?php endif; ?>

                <td class="p-4 whitespace-nowrap font-bold text-slate-900">
                    S/ ${venta.toFixed(2)}
                </td>

                <?php if ($isAdmin): ?>
                <td class="p-4 whitespace-nowrap font-bold ${claseGanancia}">
                    ${ganancia >= 0 ? '+' : ''}S/ ${ganancia.toFixed(2)}
                </td>
                <?php endif; ?>

                <td class="p-4 whitespace-nowrap">
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold ${statusBadges[p.status] || 'bg-slate-100 text-slate-600'}">
                        ${statusText[p.status] || escaparInventario(p.status)}
                    </span>
                </td>

                <td class="p-4 text-right space-x-1 whitespace-nowrap">

                    <button
                        onclick='event.stopPropagation(); abrirModalBarcode(${JSON.stringify(p)})'
                        class="p-1.5 text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 border border-slate-200 rounded-lg transition-colors cursor-pointer"
                        title="Código de barras">

                        <i data-lucide="barcode" class="w-4 h-4"></i>
                    </button>

                    <?php if ($isAdmin): ?>
                    <button
                        onclick="event.stopPropagation(); abrirModalEditarProducto(${Number(p.id)})"
                        class="px-2.5 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-100 rounded-lg cursor-pointer transition-colors"
                        title="Editar producto">
                        Editar
                    </button>
                    <button
                        onclick="event.stopPropagation(); eliminarProducto(${Number(p.id)})"
                        class="px-2.5 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-100 rounded-lg cursor-pointer transition-colors">

                        Eliminar
                    </button>
                    <?php endif; ?>

                </td>

            </tr>
        `;
    }).join('');

    lucide.createIcons();
}

let productoDetalleActual = null;

function abrirDetalleProductoPorId(id) {

    const producto = catalogoCompleto.find(
        p => Number(p.id) === Number(id)
    );

    if (!producto) {
        return;
    }

    abrirDetalleProducto(producto);
}


function abrirDetalleProducto(prod) {

    productoDetalleActual = prod;

    const costo =
        Number(prod.cost_price || 0);

    const venta =
        Number(prod.sale_price || 0);

    const ganancia =
        venta - costo;


    document.getElementById('detalleNombre').textContent =
        prod.name || 'Producto';


    document.getElementById('detalleCodigo').textContent =
        prod.code || '-';


    document.getElementById('detalleStock').textContent =
        Number(prod.quantity || 0);

    StockMinimo.pintarDetalle(prod);


    document.getElementById('detalleCategoriaTexto').textContent =
        prod.category || 'Otros';


    document.getElementById('detalleCategoria').innerHTML =
        `${iconoCategoria(prod.category)} ${escaparInventario(prod.category || 'Otros')}`;


    const costoElemento =
        document.getElementById('detalleCosto');
        if(costoElemento) {
            costoElemento.textContent =
        `S/ ${costo.toFixed(2)}`;
        }

    document.getElementById('detalleVenta').textContent =
        `S/ ${venta.toFixed(2)}`;


    const gananciaElemento =
        document.getElementById('detalleGanancia');
        if(gananciaElemento) {

    gananciaElemento.textContent =
        `${ganancia >= 0 ? '+' : '-'} S/ ${Math.abs(ganancia).toFixed(2)}`;


    gananciaElemento.className =
        ganancia > 0
            ? 'text-lg font-extrabold text-emerald-400 mt-1'
            : ganancia < 0
                ? 'text-lg font-extrabold text-rose-400 mt-1'
                : 'text-lg font-extrabold text-slate-400 mt-1';
 }

    const estado =
        String(prod.status || '').toUpperCase();


    const estadoElemento =
        document.getElementById('detalleEstado');


    if (estado === 'CON_STOCK') {

        estadoElemento.textContent =
            'Con stock';

        estadoElemento.className =
            'inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold border border-emerald-500/30 bg-emerald-500/10 text-emerald-300';

    }
    else if (estado === 'STOCK_BAJO') {

        estadoElemento.textContent =
            'Stock bajo';

        estadoElemento.className =
            'inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold border border-amber-500/30 bg-amber-500/10 text-amber-300';

    }
    else {

        estadoElemento.textContent =
            'Sin stock';

        estadoElemento.className =
            'inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold border border-rose-500/30 bg-rose-500/10 text-rose-300';
    }


    const imagen =
        document.getElementById('detalleImagen');


    if (prod.image_url) {

        imagen.innerHTML = `
            <img
                src="${escaparInventario(urlImagenProducto(prod.image_url))}"
                alt="${escaparInventario(prod.name || 'Producto')}"
                class="w-full h-full object-contain p-3"
                onerror="
                    this.parentElement.innerHTML =
                    '<div class=&quot;flex flex-col items-center gap-3 text-slate-400&quot;><span class=&quot;text-7xl&quot;>${iconoCategoria(prod.category)}</span><span class=&quot;text-xs&quot;>Imagen no disponible</span></div>'
                "
            >
        `;

    }
    else {

        imagen.innerHTML = `
            <div class="flex flex-col items-center justify-center gap-3 text-slate-400">

                <div class="text-7xl">
                    ${iconoCategoria(prod.category)}
                </div>

                <div class="text-center">
                    <p class="text-xs font-bold">
                        Sin imagen
                    </p>

                    <p class="text-[10px] mt-1">
                        Agrega una imagen del producto para visualizarla aquí.
                    </p>
                </div>

            </div>
        `;
    }


    const modalDetalle =
        document.getElementById('modalDetalleProducto');

    modalDetalle.classList.remove('hidden');
    modalDetalle.style.display = 'flex';

    if (window.PreciosProducto && document.getElementById('detalleHistorialPrecios')) {
        PreciosProducto.cargarHistorial(prod.id);
    }

    document.body.style.overflow = 'hidden';


    if (window.lucide) {
        lucide.createIcons();
    }
}


function cerrarDetalleProducto() {

    const modalDetalle =
        document.getElementById('modalDetalleProducto');

    modalDetalle.style.display = 'none';
    modalDetalle.classList.add('hidden');

    document.body.style.overflow = '';

    productoDetalleActual = null;
}


function abrirBarcodeDesdeDetalle() {

    if (!productoDetalleActual) {
        return;
    }

    const producto =
        productoDetalleActual;

    cerrarDetalleProducto();

    abrirModalBarcode(producto);
}


/* Cerrar detalle con ESC */

document.addEventListener('keydown', (e) => {

    if (e.key === 'Escape') {

        const modal =
            document.getElementById('modalDetalleProducto');

        if (modal && !modal.classList.contains('hidden')) {

            cerrarDetalleProducto();
        }
    }
});

function abrirModalBarcode(prod) {
    productoBarcodeActual = prod;
    document.getElementById('barcodeModalTitle').textContent = prod.code;
    document.getElementById('barcodeModalSub').textContent = prod.name;
    document.getElementById('barcodeProductName').textContent = prod.name;
    document.getElementById('barcodeProductPrice').textContent = `S/ ${parseFloat(prod.sale_price).toFixed(2)}`;
    document.getElementById('barcodeCopies').value = 1;

    // Configuración exacta de BarcodeModal.tsx
    JsBarcode("#barcodeSvg", prod.code, {
        format: 'CODE128',
        width: 2,
        height: 60,
        displayValue: true,
        fontSize: 13,
        margin: 8,
        background: '#ffffff',
        lineColor: '#000000',
        font: 'Courier New'
    });

    document.getElementById('modalBarcode').classList.remove('hidden');
    lucide.createIcons();
}

function cerrarModalBarcode() {
    document.getElementById('modalBarcode').classList.add('hidden');
}

function imprimirEtiquetas80mm() {
    if (!productoBarcodeActual) return;
    const copies = parseInt(document.getElementById('barcodeCopies').value) || 1;

    const svgElement = document.getElementById('barcodeSvg');
    const svgString = new XMLSerializer().serializeToString(svgElement);
    const svgBase64 = 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(svgString)));

    const printWin = window.open('', '_blank', 'width=400,height=600');

    let htmlContent = `
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="utf-8">
        <title>Etiquetas - ${productoBarcodeActual.code}</title>
        <style>
            @media print {
                @page { size: 80mm auto; margin: 0; }
                html, body { width: 80mm; margin: 0; padding: 0; }
            }
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #fff; color: #000; margin: 0; padding: 0; }
            .label-item { width: 80mm; padding: 4mm 3mm; border-bottom: 1px dashed #ccc; text-align: center; page-break-after: always; box-sizing: border-box; }
            .name { font-size: 11px; font-weight: bold; text-transform: uppercase; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .barcode-img { width: 100%; max-width: 70mm; height: auto; display: block; margin: 2mm auto; }
            .price { font-size: 13px; font-weight: bold; }
        </style>
    </head>
    <body>
    `;

    for (let i = 0; i < copies; i++) {
        htmlContent += `
        <div class="label-item">
            <div class="name">${productoBarcodeActual.name}</div>
            <img class="barcode-img" src="${svgBase64}" />
            <div class="price">S/ ${parseFloat(productoBarcodeActual.sale_price).toFixed(2)}</div>
        </div>
        `;
    }

    htmlContent += `
        <script>
            window.onload = function() {
                window.print();
                window.onafterprint = function() { window.close(); };
            };
        <\/script>
    </body>
    </html>
    `;

    printWin.document.open();
    printWin.document.write(htmlContent);
    printWin.document.close();
}

function filtrarProductos() {
    if (!inventarioConfirmado || errorCargaInventario) return;

    const nombre =
        document
            .getElementById('filtroNombre')
            .value
            .toLowerCase()
            .trim();

    const codigo =
        document
            .getElementById('filtroCodigo')
            .value
            .toLowerCase()
            .trim();

    const categoria =
        document
            .getElementById('filtroCategoria')
            .value;

    const estado =
        document
            .getElementById('filtroEstado')
            .value;


    const filtrados =
        catalogoCompleto.filter(p => {

            const cNom =
                (p.name || '')
                    .toLowerCase()
                    .includes(nombre);

            const cCod =
                (p.code || '')
                    .toLowerCase()
                    .includes(codigo);

            const categoriaNormalizada =
                normalizarCategoriaInventario(
                    p.category || ''
                );

            const cCat =
                categoria === '' ||
                categoriaNormalizada === categoria;

            const cEst =
                estado === '' ||
                StockMinimo.cumpleFiltro(p, estado);

            return (
                cNom &&
                cCod &&
                cCat &&
                cEst
            );
        });


    actualizarContadores(filtrados);

    actualizarCategoriaActiva();

    renderizarTabla(filtrados);
}


/* =========================================================
   SMARTCELL PRODUCT ROW LISTENER v1
   ========================================================= */

document.getElementById('listaProductos').addEventListener('click', (event) => {

    if (event.target.closest('button, a, input, select, textarea, label')) {
        return;
    }

    const fila = event.target.closest('tr[data-product-id]');

    if (!fila) {
        return;
    }

    const id = Number(fila.dataset.productId);

    if (!id) {
        return;
    }

    abrirDetalleProductoPorId(id);
});
<?php if ($isAdmin): ?>
let smartcellPreviewObjectUrl = null;


function mostrarPreviewProducto(src) {

    const preview =
        document.getElementById('previewImagenProducto');

    preview.innerHTML = `
        <img
            src="${src}"
            class="w-full h-full object-contain p-2"
            alt="Vista previa del producto"
            onerror="
                this.parentElement.innerHTML =
                '<div class=&quot;text-center&quot;><span class=&quot;text-3xl&quot;>⚠️</span><p class=&quot;text-[9px] text-slate-400 mt-1&quot;>No se pudo cargar</p></div>'
            "
        >
    `;
}


function limpiarPreviewProducto() {

    const preview =
        document.getElementById('previewImagenProducto');

    preview.innerHTML = `
        <div class="text-center">
            <span class="text-3xl">📷</span>
            <p class="text-[9px] text-slate-400 mt-1">
                Sin imagen
            </p>
        </div>
    `;
}


document
    .getElementById('prodArchivoImagen')
    .addEventListener('change', (event) => {

        const archivo =
            event.target.files?.[0];

        const nombre =
            document.getElementById('prodArchivoNombre');


        if (!archivo) {

            nombre.textContent =
                'Ningún archivo seleccionado';

            limpiarPreviewProducto();

            return;
        }


        const formatosPermitidos = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];


        if (!formatosPermitidos.includes(archivo.type)) {

            Swal.fire({
                icon: 'warning',
                title: 'Formato no permitido',
                text: 'Selecciona una imagen JPG, PNG o WEBP.'
            });

            event.target.value = '';

            nombre.textContent =
                'Ningún archivo seleccionado';

            limpiarPreviewProducto();

            return;
        }


        const maximo =
            8 * 1024 * 1024;


        if (archivo.size > maximo) {

            Swal.fire({
                icon: 'warning',
                title: 'Imagen demasiado grande',
                text: 'Selecciona una imagen menor de 8 MB.'
            });

            event.target.value = '';

            nombre.textContent =
                'Ningún archivo seleccionado';

            limpiarPreviewProducto();

            return;
        }


        if (smartcellPreviewObjectUrl) {

            URL.revokeObjectURL(
                smartcellPreviewObjectUrl
            );
        }


        smartcellPreviewObjectUrl =
            URL.createObjectURL(archivo);


        nombre.textContent =
            archivo.name;


        mostrarPreviewProducto(
            smartcellPreviewObjectUrl
        );
    });

document
    .getElementById('prodImagen')
    .addEventListener('input', (event) => {

        const url =
            event.target.value.trim();


        if (!url) {

            const archivo =
                document
                    .getElementById('prodArchivoImagen')
                    .files?.[0];

            if (!archivo) {
                limpiarPreviewProducto();
            }

            return;
        }


        mostrarPreviewProducto(
            escaparInventario(url)
        );
    });

document.getElementById('formCrearProducto').addEventListener('submit', async (e) => {
    e.preventDefault();
    const data = {
        name: document.getElementById('prodNombre').value.trim(),
        code: document.getElementById('prodCodigo').value.trim(),
        category: document.getElementById('prodCategoria').value,
        quantity: document.getElementById('prodStock').value,
        cost_price: document.getElementById('prodCosto').value,
        sale_price: document.getElementById('prodPrecio').value,
        image_url: document.getElementById('prodImagen').value.trim()
    };

    const res = await fetch('../api/productos.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });
    const result = await res.json();

    if (result.status === 'ok') {
        document.getElementById('modalProducto').classList.add('hidden');
        document.getElementById('formCrearProducto').reset();
        document.getElementById('previewImagenProducto').innerHTML = '<span class="text-xl">📷</span>';
        cargarInventario();
    } else {
        Swal.fire({ icon: 'error', title: 'Error', text: result.message });
    }
});
    <?php endif; ?>

async function eliminarProducto(id) {
    const confirm = await Swal.fire({
        title: '¿Eliminar producto?',
        text: 'Se removerá de inventario',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, borrar',
        cancelButtonText: 'Cancelar'
    });

    if (confirm.isConfirmed) {
        await fetch(`../api/productos.php?id=${id}`, { method: 'DELETE' });
        cargarInventario();
    }
}

function abrirModalEditarProducto(id) {
    const lista = (typeof catalogoCompleto !== 'undefined' && Array.isArray(catalogoCompleto))
        ? catalogoCompleto
        : (window.productosGlobal || []);
    const prod = lista.find(p => Number(p.id) === Number(id));
    if (!prod) {
        Swal.fire({ icon: 'warning', title: 'No encontrado', text: 'No se encontró la información del producto.' });
        return;
    }

    document.getElementById('editProdId').value = prod.id;
    document.getElementById('editProdNombre').value = prod.name || '';
    document.getElementById('editProdCodigo').value = prod.code || '';
    document.getElementById('editProdCategoria').value = prod.category || 'Accesorios';
    document.getElementById('editProdCosto').value = Number(prod.cost_price || 0).toFixed(2);
    document.getElementById('editProdPrecio').value = Number(prod.sale_price || 0).toFixed(2);
    document.getElementById('editProdMinStock').value = prod.min_stock !== null && prod.min_stock !== undefined ? prod.min_stock : '';

    document.getElementById('modalEditarProducto').classList.remove('hidden');
}

function cerrarModalEditarProducto() {
    const modal = document.getElementById('modalEditarProducto');
    if (modal) modal.classList.add('hidden');
}

document.getElementById('formEditarProducto')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitEditProd');
    const id = document.getElementById('editProdId').value;
    const data = {
        id: id,
        name: document.getElementById('editProdNombre').value.trim(),
        category: document.getElementById('editProdCategoria').value,
        cost_price: parseFloat(document.getElementById('editProdCosto').value),
        sale_price: parseFloat(document.getElementById('editProdPrecio').value),
        min_stock: document.getElementById('editProdMinStock').value !== ''
            ? parseInt(document.getElementById('editProdMinStock').value)
            : null
    };

    setButtonLoading(btn, true, 'Actualizando...');

    try {
        const res = await fetch('../api/productos.php', {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        const result = await res.json();

        if (!res.ok || result.status !== 'ok') {
            throw new Error(result.message || 'Error al actualizar el producto');
        }

        cerrarModalEditarProducto();
        Swal.fire({ icon: 'success', title: 'Actualizado', text: result.message || 'Producto actualizado con éxito.' });
        cargarInventario();
    } catch (err) {
        Swal.fire({ icon: 'error', title: 'Error', text: err.message });
    } finally {
        setButtonLoading(btn, false);
    }
});

// =====================================================
// CÓDIGO DE BARRAS EN "NUEVO PRODUCTO" (lector USB, cámara o escrito a mano)
// Si el código ya está registrado lo avisa; si es nuevo, lo deja en el campo.
// =====================================================

function abrirEscanerCodigo() {
    EscanerCodigos.abrir({
        titulo: 'Escanear código de barras',
        ayuda: 'Acerca el código de la caja a la cámara. Se lee solo, sin pulsar nada.',
        alLeer: codigo => revisarCodigoProducto(codigo, 'camara')
    });
}

// Revisa un código leído con la cámara, con un lector USB o escrito a mano:
// si ya está registrado lo avisa (para no duplicar el producto); si es nuevo, lo deja en el campo.
let ultimoCodigoRevisado = '';
async function revisarCodigoProducto(texto, origen) {
    const codigo = String(texto || '').trim();
    const campo = document.getElementById('prodCodigo');
    const aviso = document.getElementById('prodCodigoAviso');
    if (!codigo) return;
    ultimoCodigoRevisado = codigo.toUpperCase();

    const existente = catalogoCompleto.find(p => String(p.code || '').trim().toUpperCase() === codigo.toUpperCase());
    if (existente) {
        const respuesta = await Swal.fire({
            icon: 'info',
            title: 'Este producto ya está registrado',
            html: `<p style="margin:0 0 6px"><strong>${escaparInventario(existente.name)}</strong></p>
                   <p style="margin:0;font-size:13px">Código ${escaparInventario(existente.code)} · Stock: ${escaparInventario(existente.quantity)} · S/ ${parseFloat(existente.sale_price || 0).toFixed(2)}</p>`,
            showCancelButton: true,
            confirmButtonText: 'Ver producto',
            cancelButtonText: 'Volver al formulario'
        });
        // El código ya está en uso: se quita del campo para no intentar guardarlo dos veces
        campo.value = '';
        aviso.classList.add('hidden');
        ultimoCodigoRevisado = '';
        if (respuesta.isConfirmed) {
            document.getElementById('modalProducto').classList.add('hidden');
            abrirDetalleProducto(existente);
        } else {
            campo.focus();
        }
        return;
    }

    if (origen === 'manual') return; // escrito a mano y nuevo: no hace falta avisar

    campo.value = codigo;
    campo.classList.add('ring-2', 'ring-emerald-500');
    setTimeout(() => campo.classList.remove('ring-2', 'ring-emerald-500'), 2500);
    aviso.textContent = `✓ Código ${codigo} leído. Es un producto nuevo: completa el nombre y los precios.`;
    aviso.classList.remove('hidden');
    document.getElementById('prodNombre').focus();
}

// Solo existe para el administrador (formulario Nuevo producto): con ?. el vendedor no rompe la carga del inventario.
// Lector de código de barras USB: escribe el código como un teclado y termina con Enter.
// El Enter no debe guardar el formulario (todavía faltan el nombre y los precios): se usa para revisar el código.
document.getElementById('prodCodigo')?.addEventListener('keydown', (evento) => {
    if (evento.key !== 'Enter') return;
    evento.preventDefault();
    revisarCodigoProducto(evento.target.value, 'lector');
});

// Código escrito a mano: se revisa al salir del campo (solo avisa si ya está registrado)
document.getElementById('prodCodigo')?.addEventListener('change', (evento) => {
    const codigo = evento.target.value.trim().toUpperCase();
    if (codigo && codigo !== ultimoCodigoRevisado) revisarCodigoProducto(evento.target.value, 'manual');
});

// Al cerrar o guardar el formulario se oculta el aviso del código leído
document.getElementById('formCrearProducto')?.addEventListener('reset', () => {
    document.getElementById('prodCodigoAviso').classList.add('hidden');
    ultimoCodigoRevisado = '';
});
document.getElementById('prodCodigo')?.addEventListener('input', () => {
    document.getElementById('prodCodigoAviso').classList.add('hidden');
});

cargarInventario();
</script>

<?php require_once '../includes/footer.php'; ?>
