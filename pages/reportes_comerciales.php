<?php
require_once __DIR__ . '/../api/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/reportes_comerciales.css?v=20261116">

<section class="reporte-comercial" id="reporteComercial">
    <a class="controles-comerciales" href="reportes.php">← Reporte financiero</a>
    <a class="controles-comerciales" href="reportes_operativos.php">Ver reportes operativos →</a>
    <p class="etiqueta-comercial">SmartCell ERP · Ventas</p>
    <h1>Reportes comerciales</h1>
    <p>Consulta las ventas por día o semana y revisa qué productos se vendieron más.</p>

    <form id="filtrosComerciales" class="controles-comerciales">
        <label>Período
            <select name="periodo">
                <option value="dia">Diario</option>
                <option value="semana">Semanal (lunes a domingo)</option>
            </select>
        </label>
        <label>Fecha de referencia
            <input name="fecha" type="date" required>
        </label>
        <button type="submit">Consultar</button>
        <button type="button" id="imprimirComercial" disabled>Imprimir / Guardar PDF</button>
    </form>
    <p id="estadoComercial" role="status"></p>

    <div id="resultadoComercial" hidden>
        <h2 id="rangoComercial"></h2>
        <dl class="totales-comerciales">
            <div><dt>Comprobantes vigentes</dt><dd id="ventasComerciales"></dd></div>
            <div><dt>Ventas netas en comprobantes</dt><dd id="totalComprobantes"></dd></div>
            <div><dt>Importe neto por productos</dt><dd id="totalLineas"></dd></div>
            <div><dt>Descuento por devoluciones</dt><dd id="ajusteDevoluciones"></dd></div>
        </dl>
        <p class="nota-comercial">Se excluyen los comprobantes y líneas anulados. Cada devolución se descuenta en la fecha de la venta original. Los ajustes del comprobante se distribuyen entre sus productos para conservar el total neto.</p>

        <h2>Los 5 productos más vendidos</h2>
        <ol id="graficoComercial" class="grafico-comercial"></ol>

        <h2>Ranking completo</h2>
        <div class="tabla-comercial">
            <table>
                <thead><tr><th scope="col">Puesto</th><th scope="col">Producto</th><th scope="col">Unidades netas</th><th scope="col">Importe neto</th></tr></thead>
                <tbody id="rankingComercial"></tbody>
            </table>
        </div>
    </div>
</section>
</main>
<script src="../assets/js/reportes_comerciales.js?v=20261112"></script>
</body>
</html>
