<?php

/** SmartCell ERP - Centro de garantías */
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/reparacion_garantias.css?v=9-estado">
<section id="moduloGarantias" class="gar-wrap" aria-label="Centro de garantías">
    <header class="gar-header">
        <div><span class="gar-eyebrow">SMARTCELL ERP · SOPORTE TÉCNICO</span>
            <h1>Centro de garantías</h1>
            <p>Busca al cliente, selecciona su equipo y atiende su garantía.</p>
        </div>
        <a class="gar-link" href="reparaciones.php">Volver a reparaciones</a>
    </header>
    <div class="gar-resumen gar-tabs" aria-label="Filtros rápidos">
        <button type="button" class="gar-panel gar-stat" data-filter="retornos" aria-pressed="false"><span>Retornos prioritarios</span><strong id="garRetornos">—</strong><small>Atención preferente</small></button>
        <button type="button" class="gar-panel gar-stat" data-filter="vigente" aria-pressed="false"><span>Garantías vigentes</span><strong id="garVigentes">—</strong><small>Con cobertura activa</small></button>
        <button type="button" class="gar-panel gar-stat" data-filter="por_vencer" aria-pressed="false"><span>Próximas a vencer</span><strong id="garPorVencer">—</strong><small>En los próximos 7 días</small></button>
        <button type="button" class="gar-panel gar-stat" data-filter="vencida" aria-pressed="false"><span>Vencidas</span><strong id="garVencidas">—</strong><small>Sin cobertura vigente</small></button>
    </div>
    <div id="garAviso" class="gar-aviso" role="status" aria-live="polite" hidden></div>
    <section id="garPanelForm" class="gar-panel gar-editor" aria-labelledby="garTituloForm" hidden>
        <div class="gar-linea">
            <div><span class="gar-eyebrow">ORDEN SELECCIONADA</span>
                <h2 id="garTituloForm">Atender garantía</h2>
            </div><button class="gar-link" id="garCerrar" type="button">Cerrar</button>
        </div>
        <div id="garSeleccion" class="gar-selected"></div>
        <div id="garSugerencias" class="gar-sugerencias" hidden>
            <h3>Posibles garantías anteriores</h3>
            <p>Confirma físicamente el mismo equipo (IMEI o serie) y cliente antes de vincularlo.</p>
            <div id="garSugerenciasResultado" role="status" aria-live="polite"></div>
            <button type="button" id="garNueva" class="gar-link" hidden>Crear garantía independiente</button>
        </div>
        <form id="garForm" class="gar-form" hidden>
            <div id="garCobertura" class="gar-coverage" hidden></div>
            <label>Tipo de garantía<select id="garTipo" required>
                    <option value="reparacion">Garantía de reparación</option>
                    <option value="fabrica">Garantía de fábrica</option>
                    <option value="tienda">Garantía de tienda</option>
                </select></label>
            <label id="garDuracionWrap">Duración<select id="garDuracion">
                    <option value="15">15 días</option>
                    <option value="30" selected>30 días</option>
                    <option value="60">60 días</option>
                    <option value="90">90 días</option>
                    <option value="custom">Personalizada</option>
                </select></label>
            <label>Inicio<input id="garInicio" type="date" min="1000-01-01" max="9999-12-31" required></label>
            <label>Vencimiento<input id="garFin" type="date" min="1000-01-01" max="9999-12-31" required></label>
            <label class="gar-wide">Observaciones (opcional)<textarea id="garNotas" rows="2" maxlength="500" placeholder="Ej.: cambio de pantalla"></textarea></label>
            <label id="garConfirmWrap" class="gar-confirm" hidden><input type="checkbox" id="garConfirmar"><span>Confirmo que verifiqué que es el mismo dispositivo y cliente.</span></label>
            <div id="garFormAviso" class="gar-aviso gar-wide" role="status" hidden></div>
            <div class="gar-form-actions"><button id="garGuardar" class="gar-btn" type="submit">Guardar garantía</button><small id="garAyuda">La garantía se vinculará a la orden seleccionada.</small></div>
        </form>
    </section>
    <section class="gar-panel" aria-labelledby="garListadoTitulo">
        <div class="gar-linea">
            <div>
                <h2 id="garListadoTitulo">Encuentra una reparación</h2>
                <p>Los retornos vigentes de órdenes abiertas aparecen primero. Puedes cambiar el estado desde cada garantía.</p>
            </div><button type="button" class="gar-link" id="garActualizar">Actualizar</button>
        </div>
        <form id="garBuscarForm" class="gar-filtros" role="search">
            <label class="gar-filtro-buscar">Buscar cliente, equipo o código<input type="search" id="garBuscar" maxlength="80" autocomplete="off" placeholder="Ej.: nombre del cliente o REP-495231"></label>
            <label>Mostrar<select id="garFiltro">
                    <option value="todos">Todas las reparaciones</option>
                    <option value="retornos">Retornos prioritarios</option>
                    <option value="vigente">Vigentes</option>
                    <option value="por_vencer">Próximas a vencer</option>
                    <option value="vencida">Vencidas</option>
                    <option value="sin_garantia">Sin garantía</option>
                    <option value="pendiente">Por iniciar</option>
                    <option value="anulada">Anuladas</option>
                </select></label>
            <label>Tipo de garantía<select id="garFiltroTipo">
                    <option value="todos">Todos los tipos</option>
                    <option value="fabrica">Fábrica</option>
                    <option value="reparacion">Reparación</option>
                    <option value="tienda">Tienda</option>
                </select></label>
            <button type="submit" class="gar-btn">Buscar</button>
        </form>
        <div id="garTabla" class="gar-records" aria-live="polite">Cargando reparaciones…</div>
        <nav class="gar-paginacion" aria-label="Paginación"><button id="garAnterior" class="gar-link" type="button" disabled>Anterior</button><span id="garPaginaInfo">Página 1</span><button id="garSiguiente" class="gar-link" type="button" disabled>Siguiente</button></nav>
    </section>
</section>
<script src="../assets/js/reparacion_garantias.js?v=9-estado" defer></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>