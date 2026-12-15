<?php
/**
 * SmartCell ERP - Etiquetas de productos (interfaz interactiva)
 * No altera tablas, inventario, roles ni API de productos.
 */
require_once __DIR__ . '/../includes/header.php';

$rutaCss = __DIR__ . '/../assets/css/etiquetas.css';
$rutaJs  = __DIR__ . '/../assets/js/etiquetas.js';

$cssExiste = is_file($rutaCss);
$jsExiste  = is_file($rutaJs);

$urlCss = '../assets/css/etiquetas.css?v=' . ($cssExiste ? filemtime($rutaCss) : 1);
$urlJs  = '../assets/js/etiquetas.js?v=' . ($jsExiste ? filemtime($rutaJs) : 1);
// El precio de compra solo se ofrece al administrador (api/productos.php solo le envía cost_price a él).
$etEsAdmin = currentUserIsAdmin();
?>
<link rel="stylesheet" href="<?= htmlspecialchars($urlCss, ENT_QUOTES, 'UTF-8') ?>">

<?php if (!$cssExiste || !$jsExiste): ?>
<div role="alert" style="max-width:72rem;margin:0 auto 16px;padding:14px 16px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:12px;font:600 13px/1.5 system-ui,sans-serif;">
    <?php if (!$cssExiste): ?>
        No se encontró <code>assets/css/etiquetas.css</code>. Revisa el nombre exacto del archivo y su carpeta.<br>
    <?php endif; ?>
    <?php if (!$jsExiste): ?>
        No se encontró <code>assets/js/etiquetas.js</code>. Revisa el nombre exacto del archivo y su carpeta.
    <?php endif; ?>
</div>
<?php endif; ?>

<section id="et-app" class="max-w-6xl mx-auto space-y-5" data-nx-module="etiquetas" data-et-admin="<?= $etEsAdmin ? '1' : '0' ?>">
    <header class="et-cabecera nx-page-header">
        <div class="et-hero-icon" aria-hidden="true"><i data-lucide="scan-line"></i></div>
        <div class="et-hero-contenido">
            <span class="et-sobretitulo"><span class="et-luz"></span> INVENTARIO · ETIQUETAS</span>
            <h1>Etiquetas de productos</h1>
            <p>Selecciona productos, ajusta las copias y revisa tus etiquetas QR y de código de barras antes de imprimir.</p>
            <span class="et-hero-nota"><i data-lucide="scan-line" aria-hidden="true"></i> Térmica 58 mm · Térmica 80 mm · Hoja A4 · A4 de 40</span>
        </div>
        <a class="et-enlace" href="inventario.php"><i data-lucide="arrow-left" aria-hidden="true"></i> Ver inventario</a>
    </header>

    <div class="et-pasos" aria-label="Progreso de generación de etiquetas">
        <div class="et-paso et-paso--activo" id="et-paso-1"><span class="et-paso-numero">1</span><span>Seleccionar productos</span></div>
        <div class="et-paso-linea" aria-hidden="true"></div>
        <div class="et-paso" id="et-paso-2"><span class="et-paso-numero">2</span><span>Configurar impresión</span></div>
        <div class="et-paso-linea" aria-hidden="true"></div>
        <div class="et-paso" id="et-paso-3"><span class="et-paso-numero">3</span><span>Vista previa</span></div>
        <div class="et-progreso" aria-hidden="true"><div id="et-progreso-barra"></div></div>
    </div>

    <div class="et-indicadores" aria-label="Resumen del inventario para etiquetas">
        <div class="et-indicador nx-card">
            <span class="et-indicador-icono et-indicador-icono--azul"><i data-lucide="package"></i></span>
            <div><span class="et-indicador-label">Productos disponibles</span><strong id="et-metrica-productos">—</strong></div>
        </div>
        <div class="et-indicador nx-card">
            <span class="et-indicador-icono et-indicador-icono--violeta"><i data-lucide="check-check"></i></span>
            <div><span class="et-indicador-label">Seleccionados</span><strong id="et-metrica-seleccionados">0</strong></div>
        </div>
        <div class="et-indicador nx-card">
            <span class="et-indicador-icono et-indicador-icono--verde"><i data-lucide="layers-3"></i></span>
            <div><span class="et-indicador-label">Etiquetas por imprimir</span><strong id="et-metrica-copias">0</strong></div>
        </div>
    </div>

    <section class="et-panel nx-card nx-section" aria-labelledby="et-seleccion-titulo">
        <div class="et-titulo-panel">
            <div><span class="et-fase">PASO 01</span><h2 id="et-seleccion-titulo">Selecciona los productos</h2><p>Busca por nombre o código, marca los artículos y ajusta las copias de cada uno.</p></div>
            <span id="et-resultados" class="et-chip-resultados" aria-live="polite">Cargando…</span>
        </div>
        <div class="et-filtros nx-filters">
            <label>
                Buscar por nombre o código
                <span class="et-campo-busqueda"><i data-lucide="search" aria-hidden="true"></i><input id="et-buscar" data-nx-search="native" name="et_buscar" type="search" autocomplete="off" placeholder="Nombre o código del producto…"></span>
                <span class="et-pista">Atajo: pulsa / para buscar</span>
            </label>
            <label>
                Categoría
                <select id="et-categoria" name="et_categoria"><option value="">Todas las categorías</option></select>
            </label>
            <label class="et-check-etiqueta"><input id="et-con-stock" name="et_con_stock" type="checkbox" checked><span>Solo productos con stock</span></label>
        </div>
        <div class="et-acciones-secundarias nx-actions">
            <button id="et-elegir-visibles" type="button" class="et-boton et-boton-claro"><i data-lucide="check-square"></i><span>Seleccionar visibles</span></button>
            <button id="et-limpiar" type="button" class="et-boton et-boton-claro"><i data-lucide="x-circle"></i><span>Limpiar selección</span></button>
            <button id="et-limpiar-filtros" type="button" class="et-boton et-boton-texto">Restablecer filtros</button>
            <span id="et-resumen" aria-live="polite">Cargando productos…</span>
        </div>
        <div class="et-tabla-contenedor">
            <table class="et-tabla" aria-label="Productos disponibles para preparar etiquetas">
                <thead><tr><th>Elegir</th><th>Producto</th><th>Código</th><th>Stock</th><th>Copias</th></tr></thead>
                <tbody id="et-productos"><tr><td colspan="5"><span class="et-cargando-texto">Cargando inventario…</span></td></tr></tbody>
            </table>
        </div>
    </section>

    <section class="et-panel nx-card nx-section" aria-labelledby="et-impresion-titulo">
        <div class="et-titulo-panel">
            <div><span class="et-fase">PASO 02</span><h2 id="et-impresion-titulo">Configura la impresión</h2><p>Elige el formato que corresponde a tu papel y decide si mostrarás el precio.</p></div>
        </div>
        <div class="et-formatos" aria-label="Selecciona un formato de papel">
            <button type="button" class="et-formato-tarjeta" data-et-formato="58" aria-pressed="false"><i data-lucide="receipt-text"></i><strong>Térmica 58 mm</strong><small>Etiqueta compacta</small><span class="et-formato-check" aria-hidden="true">✓</span></button>
            <button type="button" class="et-formato-tarjeta et-formato-tarjeta--activo" data-et-formato="80" aria-pressed="true"><i data-lucide="printer"></i><strong>Térmica 80 mm</strong><small>Etiqueta amplia</small><span class="et-formato-check" aria-hidden="true">✓</span></button>
            <button type="button" class="et-formato-tarjeta" data-et-formato="a4" aria-pressed="false"><i data-lucide="files"></i><strong>Hoja A4</strong><small>Varias etiquetas</small><span class="et-formato-check" aria-hidden="true">✓</span></button>
            <button type="button" class="et-formato-tarjeta" data-et-formato="a4-40" aria-pressed="false"><i data-lucide="layout-grid"></i><strong>A4 · 40</strong><small>52,5 × 29,7 mm · 4 × 10</small><span class="et-formato-check" aria-hidden="true">✓</span></button>
        </div>
        <div class="et-filtros et-opciones">
            <label>Formato seleccionado
                <select id="et-formato" name="et_formato">
                    <option value="58">Térmica 58 mm</option>
                    <option value="80" selected>Térmica 80 mm</option>
                    <option value="a4">Hoja A4 (varias etiquetas)</option>
                    <option value="a4-40">A4 · 40 por hoja (52,5 × 29,7 mm)</option>
                </select>
            </label>
            <label class="et-check-etiqueta"><input id="et-precio" name="et_precio" type="checkbox" checked><span>Mostrar precio de venta</span></label>
            <?php if ($etEsAdmin): ?>
            <label class="et-check-etiqueta" id="et-costo-opcion" hidden><input id="et-costo" name="et_costo" type="checkbox" checked><span>Mostrar precio de compra junto al código</span></label>
            <?php endif; ?>
        </div>
        <p class="et-ayuda"><i data-lucide="info" aria-hidden="true"></i> El QR y el código de barras identifican el mismo producto. Máximo 200 etiquetas por impresión. Imprime a escala 100 % sin encabezados ni pies de página.</p>
        <p class="et-ayuda" id="et-ayuda-a4-40" hidden><i data-lucide="layout-grid" aria-hidden="true"></i> A4 · 40: hoja adhesiva de 4 columnas × 10 filas (52,5 × 29,7 mm), sin márgenes. En el diálogo de impresión elige papel A4, márgenes «Ninguno» y escala 100 %. <?= $etEsAdmin ? 'Si lo marcas, el precio de compra se imprime junto al código, sin rótulo; no cambia lo que lee el escáner.' : '' ?></p>
        <div class="et-botones-principales nx-actions">
            <button id="et-vista-previa" type="button" class="et-boton et-boton-claro"><i data-lucide="eye"></i><span>Previsualizar etiquetas</span></button>
            <button id="et-imprimir" type="button" class="et-boton et-boton-primario"><i data-lucide="printer"></i><span>Imprimir selección</span></button>
        </div>
        <p id="et-mensaje" class="et-mensaje" role="status" aria-live="polite"></p>
    </section>

    <section class="et-panel et-panel-vista nx-card nx-section" id="et-vista-contenedor" aria-labelledby="et-previa-titulo">
        <div class="et-vista-cabecera"><div><span class="et-fase">PASO 03</span><h2 id="et-previa-titulo">Vista previa</h2></div><span id="et-total-etiquetas" class="et-chip-resultados">0 etiquetas</span></div>
        <p class="et-ayuda">Revisa los códigos antes de imprimir. Los tamaños físicos del papel se aplicarán al abrir el diálogo de impresión.</p>
    </section>
    <div id="et-sheet" class="et-sheet et-sheet--80" aria-label="Etiquetas preparadas para imprimir"></div>

    <div id="et-toast" class="et-toast" hidden role="status" aria-live="polite" aria-atomic="true">
        <span id="et-toast-icono" class="et-toast-icono" aria-hidden="true">✓</span>
        <span id="et-toast-texto"></span>
        <button id="et-toast-cerrar" type="button" aria-label="Cerrar aviso">×</button>
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="<?= htmlspecialchars($urlJs, ENT_QUOTES, 'UTF-8') ?>"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
