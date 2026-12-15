<?php
require_once __DIR__ . '/../api/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/reportes_comerciales.css?v=20261116">
<section class="reporte-comercial" id="reporteOperativo">
    <a class="controles-comerciales" href="reportes_comerciales.php">← Reportes comerciales</a>
    <p class="etiqueta-comercial">SmartCell ERP · Taller</p>
    <h1>Reportes operativos</h1>
    <p>Consulta las órdenes ingresadas por día o semana y su estado actual.</p>
    <form id="filtrosOperativos" class="controles-comerciales filtros-reportes">
        <label>Período
            <select name="periodo">
                <option value="dia">Diario</option>
                <option value="semana">Semanal (lunes a domingo)</option>
            </select>
        </label>
        <label>Fecha de ingreso
            <input name="fecha" type="date" required>
        </label>
        <button type="submit">Consultar</button>
        <button type="button" id="imprimirOperativo" disabled>Imprimir / Guardar PDF</button>
    </form>
    <p id="estadoOperativo" role="status"></p>
    <div id="resultadoOperativo" hidden>
        <h2 id="rangoOperativo"></h2>
        <p class="nota-comercial">Se incluyen órdenes vigentes según su fecha de ingreso. Los estados y técnicos corresponden al momento de consultar, incluso si cambiaron después del período elegido.</p>
        <dl class="totales-comerciales" id="resumenOperativo"></dl>
        <h2>Detalle de órdenes</h2>
        <div class="tabla-comercial">
            <table>
                <thead><tr><th scope="col">Código</th><th scope="col">Equipo</th><th scope="col">Estado actual</th><th scope="col">Técnico</th><th scope="col">Ingreso</th></tr></thead>
                <tbody id="ordenesOperativas"></tbody>
            </table>
        </div>
    </div>
</section>
</main>
<script src="../assets/js/reportes_operativos.js?v=20261116"></script>
</body>
</html>
