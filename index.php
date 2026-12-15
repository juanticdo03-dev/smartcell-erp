<?php
require_once __DIR__ . '/api/config/auth_guard.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userName = htmlspecialchars($_SESSION['user_name'] ?? 'Usuario');
$userEmail = htmlspecialchars($_SESSION['user_email'] ?? '');
$userInitial = strtoupper(substr($userName, 0, 1));
$userRole = strtolower($_SESSION['user_role'] ?? 'user');
$isAdmin = currentUserIsAdmin();
$indexToday = new DateTimeImmutable('now', new DateTimeZone('America/Lima'));
$isWorker = currentUserIsWorker();
$canRepair = $isAdmin || currentUserIsTechnicianSeller();
$userRoleLabel = ['admin' => 'Administrador', 'tecnico_vendedor' => 'Técnico / vendedor', 'worker' => 'Trabajador'][currentUserRole()] ?? 'Usuario';

$currentPage = basename(
    parse_url(
        $_SERVER['REQUEST_URI'] ?? 'index.php',
        PHP_URL_PATH
    )
);
if ($currentPage === '' || $currentPage === 'smartcell-almacen') {
    $currentPage = 'index.php';
}

function smartcellIndexNavClass(string $page, string $currentPage): string
{
    return 'nav-link' . ($page === $currentPage ? ' is-active' : '');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php require_once __DIR__ . '/helpers/security.php'; echo generateCSRFToken(); ?>">
    <title>SmartCell NEXUS — Centro de operaciones</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/style.css?v=20261117-notif">
    <script src="https://unpkg.com/lucide@latest"></script>
    <?php if ($isAdmin): ?><script src="https://cdn.jsdelivr.net/npm/chart.js" defer></script><?php endif; ?>
    <script src="assets/js/app.js?v=20261112-2"></script>
<link rel="stylesheet" href="assets/css/ui.css?v=20261123"><link rel="stylesheet" href="assets/css/dashboard.css?v=20261123"><link rel="stylesheet" href="assets/css/dashboard-nexus.css?v=20261123"><script src="assets/js/ui.js?v=20261123-r2" defer></script><script src="assets/js/dashboard-nexus.js?v=20261123-r2" defer></script><?php if ($isAdmin): ?><script src="assets/js/dashboard-finance.js?v=20261202" defer></script><?php endif; ?><script src="assets/js/dashboard-notifications.js?v=20261123" defer></script><link rel="stylesheet" href="assets/css/controls.css?v=20261202">
<?php if ($isAdmin): ?><script src="assets/js/dashboard-daily-report.js?v=20261202" defer></script><?php endif; ?>
</head>
<body class="sc-workspace sc-dashboard sc-nexus dashboard-neotech min-h-screen flex antialiased">
<a href="#contenido" class="sc-skip-link">Saltar al contenido</a>
<aside
        class="
            app-sidebar
            text-slate-300
            flex
            flex-col
            shrink-0
            min-h-screen
            sticky
            top-0
            h-screen
            overflow-y-auto
        "
    >

        <div class="sidebar-brand h-20 flex items-center px-5 gap-3 border-b border-white/5">

            <div class="brand-mark">
                <div class="brand-mark-core">
                    <i data-lucide="cpu" class="w-5 h-5"></i>
                </div>
                <span class="brand-status"></span>
            </div>

            <div>
                <h1 class="text-sm font-extrabold text-white tracking-tight">
                    SmartCell ERP
                </h1>
                <p class="text-[9px] text-slate-500 mt-0.5">
                    Tecnología & soporte
                </p>
            </div>

        </div>


        <nav class="flex-1 px-3 py-5 space-y-5 text-xs font-medium" aria-label="Módulos de SmartCell">
<div><span class="nav-group-title">General</span><a href="index.php" class="nav-link is-active" aria-current="page"><i data-lucide="layout-dashboard" class="nav-icon" aria-hidden="true"></i><span>Inicio</span></a></div>
<div><span class="nav-group-title">Soporte técnico</span><div class="space-y-1">
<?php if ($canRepair): ?><a href="pages/reparaciones.php" class="nav-link"><i data-lucide="wrench" class="nav-icon" aria-hidden="true"></i><span>Reparaciones</span></a><?php endif; ?><a href="pages/garantias.php" class="nav-link"><i data-lucide="shield-check" class="nav-icon" aria-hidden="true"></i><span>Garantías</span></a><a href="pages/catalogo_equipos.php" class="nav-link"><i data-lucide="smartphone" class="nav-icon" aria-hidden="true"></i><span>Catálogo de equipos</span></a><?php if ($isAdmin): ?><a href="pages/tecnicos.php" class="nav-link"><i data-lucide="user-cog" class="nav-icon" aria-hidden="true"></i><span>Técnicos</span></a><?php endif; ?></div></div>
<div><span class="nav-group-title">Comercial</span><div class="space-y-1"><a href="pages/ventas.php" class="nav-link"><i data-lucide="badge-dollar-sign" class="nav-icon" aria-hidden="true"></i><span>Ventas</span></a><a href="pages/clientes.php" class="nav-link"><i data-lucide="users" class="nav-icon" aria-hidden="true"></i><span>Clientes</span></a></div></div>
<div><span class="nav-group-title">Inventario</span><div class="space-y-1"><a href="pages/inventario.php" class="nav-link"><i data-lucide="package-open" class="nav-icon" aria-hidden="true"></i><span>Productos</span></a><?php if ($canRepair): ?><a href="pages/repuestos.php" class="nav-link"><i data-lucide="cog" class="nav-icon" aria-hidden="true"></i><span>Repuestos</span></a><?php endif; ?><a href="pages/etiquetas.php" class="nav-link"><i data-lucide="qr-code" class="nav-icon" aria-hidden="true"></i><span>Etiquetas de productos</span></a><?php if ($isAdmin): ?><a href="pages/kardex.php" class="nav-link"><i data-lucide="arrow-left-right" class="nav-icon" aria-hidden="true"></i><span>Movimientos</span></a><a href="pages/compras.php" class="nav-link"><i data-lucide="shopping-cart" class="nav-icon" aria-hidden="true"></i><span>Compras</span></a><a href="pages/ubicaciones.php" class="nav-link"><i data-lucide="map-pin" class="nav-icon" aria-hidden="true"></i><span>Ubicaciones</span></a><?php endif; ?></div></div>
<?php if ($isAdmin): ?><div><span class="nav-group-title">Auditoría</span><a href="pages/reportes.php" class="nav-link"><i data-lucide="bar-chart-3" class="nav-icon" aria-hidden="true"></i><span>Reportes</span></a></div><div><span class="nav-group-title">Administración</span><a href="pages/usuarios.php" class="nav-link"><i data-lucide="shield-check" class="nav-icon" aria-hidden="true"></i><span>Usuarios</span></a></div><?php endif; ?></nav>

        <div class="sidebar-user p-3 m-3 rounded-2xl">

            <div class="flex items-center gap-3 mb-2.5">

                <div class="sidebar-avatar w-8 h-8 rounded-xl text-white font-bold flex items-center justify-center text-xs">
                    <?php echo $userInitial; ?>
                </div>

                <div class="text-xs truncate min-w-0">

                    <p id="sidebarUserName" class="font-bold text-white truncate">
                        <?php echo $userName; ?>
                    </p>

                    <p id="sidebarUserRole" class="nx-profile-role"><?php echo $userRoleLabel; ?></p>

                    <p class="text-[9px] text-slate-500 truncate">
                        <?php echo $userEmail ?: 'Sesión activa'; ?>
                    </p>

                </div>

            </div>


            <button
                onclick="cerrarSesion()"
                class="w-full flex items-center gap-2 px-2 py-1.5 rounded-lg text-[10px] font-semibold text-slate-500 hover:text-rose-300 hover:bg-white/5 cursor-pointer"
            >
                <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                <span>Cerrar sesión</span>
            </button>

        </div>

    </aside>
<main id="contenido" tabindex="-1" class="app-main dash-main nx-main">
<header class="dash-toolbar nx-toolbar">
            <div><p class="nx-eyebrow">SMARTCELL / NEXUS</p><h1>Centro de operaciones</h1></div>
            <div class="dash-toolbar-actions">
                <p class="dash-update">Hora del sistema<strong id="kpiHoraServidor" data-dashboard-value><?php echo date('d/m/Y H:i'); ?></strong></p>
                <button id="nexusEffects" class="dash-button nx-effects" type="button" aria-pressed="true"><i data-lucide="sparkles" aria-hidden="true"></i><span>Efectos visuales</span></button>
                <?php if ($isAdmin): ?><button type="button" onclick="cargarMetricas()" class="dash-button nx-refresh" id="actualizarDashboard"><i data-lucide="refresh-cw" aria-hidden="true"></i><span id="actualizarDashboardTexto">Actualizar</span></button><?php endif; ?>
            </div>
        </header><div class="nx-subnav"><nav aria-label="Zonas del centro de operaciones"><a href="#nexusAccess">Accesos</a><a href="#nexusHero">Resumen</a><?php if ($isAdmin): ?><a href="#reporteDia">Reporte del día</a><a href="#resumenFinanciero">Finanzas</a><a href="#analisisOperativo">Estadísticas</a><a href="#prioridadesActuales">Alertas</a><?php endif; ?></nav><p id="estadoMetricas" class="dash-status" role="status" aria-live="polite"><?php if ($isAdmin): ?>Consultando cifras del sistema…<?php else: ?>Vista operativa · información financiera reservada a administración<?php endif; ?></p></div><div class="flex justify-end relative" id="scNotifWrapper">
            <button type="button" id="btnCampanaNotif" onclick="togglePanelNotificaciones()"
                class="relative inline-flex items-center gap-2 px-3.5 py-2 bg-white border border-slate-200 hover:border-indigo-300 text-slate-700 rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer"
                title="Notificaciones de reparaciones">
                <i data-lucide="bell" class="w-4 h-4 text-indigo-600"></i>
                <span>Notificaciones</span>
                <span id="badgeNotifCount"
                    class="hidden px-1.5 py-0.5 text-[10px] font-extrabold rounded-full bg-rose-500 text-white leading-none">0</span>
            </button>

            <div id="panelNotifDropdown"
                class="hidden absolute right-0 top-11 w-96 max-w-[92vw] bg-white rounded-2xl border border-slate-200 shadow-xl z-50 overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h4 class="text-xs font-extrabold text-slate-800">Notificaciones de Taller</h4>
                        <p class="text-[10px] text-slate-400">Cambios de estado y envíos WhatsApp</p>
                    </div>
                    <button type="button" onclick="marcarTodasNotifLeidas()"
                        class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer">
                        Marcar leídas
                    </button>
                </div>

                <div id="listaNotifPanel" class="max-h-80 overflow-y-auto divide-y divide-slate-100">
                    <div class="p-6 text-center text-xs text-slate-400">Cargando notificaciones...</div>
                </div>
            </div>
        </div>
<?php if ($isAdmin): ?>
<section id="reporteDia" class="nx-day-report" data-date="<?= $indexToday->format('Y-m-d') ?>" aria-labelledby="reporteDiaTitulo" aria-busy="true">
    <div class="nx-day-heading"><div><p class="nx-eyebrow">RESUMEN DE HOY · LIMA</p><h2 id="reporteDiaTitulo">Reporte del día <time datetime="<?= $indexToday->format('Y-m-d') ?>"><?= $indexToday->format('d/m/Y') ?></time></h2></div>
        <div class="dash-toolbar-actions"><a class="dash-button" href="pages/reportes.php">Abrir Reportes</a><button type="button" id="reporteDiaActualizar" class="dash-button dash-button-primary">Actualizar reporte</button></div>
    </div>
    <div class="nx-day-grid">
        <div><span>Ingresos registrados</span><strong id="reporteDiaIngresos">—</strong></div>
        <div><span>Costos registrados</span><strong id="reporteDiaCostos">—</strong></div>
        <div><span>Ganancia según Reportes</span><strong id="reporteDiaGanancia">—</strong></div>
        <div><span>Operaciones del día</span><strong id="reporteDiaCantidad">—</strong></div>
    </div>
    <p id="reporteDiaAlcance">Fuente: módulo Reportes · esperando información confirmada.</p>
    <p id="reporteDiaEstado" class="dash-status" role="status" aria-live="polite">Consultando el reporte del día…</p>
    <div class="nx-ops-inline" aria-label="Resumen operativo">
        <p>Órdenes del período <strong id="nexusOpsOrdenes">—</strong><small id="nexusOpsPeriodo">Período del panel</small></p>
        <p>Productos con stock bajo <strong id="nexusOpsStock">—</strong><small>Inventario informado por el panel</small></p>
    </div>
    <p id="nexusOpsEstado" class="dash-status" role="status">Esperando el resumen operativo.</p>
</section>
<?php endif; ?>
<section id="nexusAccess" class="nx-operational-shortcuts" aria-labelledby="nexusAccessTitle">
    <h2 id="nexusAccessTitle">Accesos de trabajo</h2><p>Ventas, atención e inventario desde un solo lugar, según tu rol.</p>
    <div class="dash-quick-grid">
        <a href="pages/pos.php" class="nav-link"><i data-lucide="scan-line" aria-hidden="true"></i><span>Venta rápida</span></a>
        <a href="pages/ventas.php" class="nav-link"><i data-lucide="badge-dollar-sign" aria-hidden="true"></i><span>Ventas</span></a>
        <a href="pages/clientes.php" class="nav-link"><i data-lucide="users" aria-hidden="true"></i><span>Clientes</span></a>
        <a href="pages/inventario.php" class="nav-link"><i data-lucide="package" aria-hidden="true"></i><span>Productos</span></a>
        <a href="pages/garantias.php" class="nav-link"><i data-lucide="shield-check" aria-hidden="true"></i><span>Garantías</span></a>
        <a href="pages/catalogo_equipos.php" class="nav-link"><i data-lucide="smartphone" aria-hidden="true"></i><span>Catálogo de equipos</span></a>
        <?php if ($canRepair): ?>
        <a href="pages/reparaciones.php" class="nav-link"><i data-lucide="wrench" aria-hidden="true"></i><span>Reparaciones</span></a>
        <a href="pages/repuestos.php" class="nav-link"><i data-lucide="cog" aria-hidden="true"></i><span>Repuestos</span></a>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
        <a href="pages/caja.php" class="nav-link"><i data-lucide="wallet" aria-hidden="true"></i><span>Caja diaria</span></a>
        <a href="pages/reportes.php" class="nav-link"><i data-lucide="chart-no-axes-combined" aria-hidden="true"></i><span>Reportes</span></a>
        <?php endif; ?>
    </div>
</section>
<section id="nexusHero" class="nx-hero nx-reveal" aria-labelledby="nexusTitle">
            <div class="nx-circuit-backdrop" aria-hidden="true">
                <svg viewBox="0 0 1200 440" preserveAspectRatio="xMidYMid slice"><defs><pattern id="nxGrid" width="32" height="32" patternUnits="userSpaceOnUse"><path d="M32 0H0V32" fill="none" stroke="currentColor" stroke-width=".4"/></pattern></defs><rect width="1200" height="440" fill="url(#nxGrid)"/><g fill="none" stroke="currentColor" stroke-width="1"><path d="M550 30h110l36 36h120l42 42h270M600 80h70l30 30h80l40 40h300M590 360h70l40-40h140l50-50h240M700 440V390l40-40h90l30-30h230M940 0v45l35 35h150M1080 170h-75l-32 32h-95M1180 380h-100l-40-40h-110"/><circle cx="660" cy="30" r="4"/><circle cx="550" cy="30" r="3"/><circle cx="590" cy="360" r="4"/><circle cx="878" cy="202" r="4"/><circle cx="940" cy="45" r="4"/></g></svg>
                <span class="nx-signal nx-signal-one"></span><span class="nx-signal nx-signal-two"></span>
            </div>
            <div class="nx-hero-copy" id="nexusExecutive">
                <span class="nx-kicker"><i data-lucide="cpu" aria-hidden="true"></i> CENTRO DE OPERACIONES INTELIGENTE</span>
                <h2 id="nexusTitle">Tu operación.<br><span>Conectada.</span></h2>
                <p class="nx-hero-description">Bienvenido al centro de operaciones SmartCell, <span id="nexusUserName"><?php echo $userName; ?></span>.</p>
                <p id="nexusUserRole" class="nx-user-context">Sesión: <?php echo $userRoleLabel; ?> · Ventas, taller e inventario.</p>
                <?php if ($isAdmin): ?><div class="nx-executive-metrics" aria-label="Resumen ejecutivo de ventas">
                    <div class="nx-sales-today"><span>Ventas de hoy</span><strong id="kpiVentasHoy" data-dashboard-value>—</strong><small id="kpiVentasHoyCant">Esperando registros</small></div>
                    <div class="nx-sales-month"><span>Ventas de este mes</span><strong id="kpiVentasMonto" data-dashboard-value>—</strong><small>Acumulado · mes en curso</small></div>
                </div><?php endif; ?>
                <div class="nx-hero-actions"><a class="dash-button dash-button-primary" href="pages/ventas.php"><i data-lucide="scan-line" aria-hidden="true"></i>Registrar venta</a><a class="nx-text-link" href="pages/ventas.php">Consultar ventas<i data-lucide="arrow-up-right" aria-hidden="true"></i></a></div>
            </div>
            <figure class="nx-hero-visual" aria-labelledby="nexusDeviceCaption">
                <div id="nexusDeviceStage" class="nx-device-stage">
                    <div class="nx-device-floor" aria-hidden="true"></div>
                    <div id="nexusDevice" class="nx-device" aria-hidden="true">
                        <div class="nx-phone-layer nx-phone-back" style="--layer:0"><span class="nx-case-mark">SC</span></div>
                        <div class="nx-phone-layer nx-phone-board" style="--layer:1">
                            <svg viewBox="0 0 180 310"><g fill="none" stroke="#63d9ce" stroke-width="1.2"><path d="M15 20h35v45l22 22v70h55v70h40M10 270h40v-80l25-25M155 10v55h-35v55M170 145h-25v-40H95V25M20 115h30l20 20v45M85 295v-50h35v-35M155 290v-35h-20M12 85h20V35"/><path d="M25 290v-55h30M170 200h-25v-35h-30V65M100 300v-45h25" opacity=".5"/></g><g fill="#172e3e" stroke="#74b8b7"><rect x="65" y="90" width="52" height="58" rx="6"/><rect x="18" y="155" width="26" height="48" rx="3"/><rect x="128" y="35" width="25" height="30" rx="3"/></g><g fill="#8df4e7"><circle cx="15" cy="20" r="3"/><circle cx="167" cy="227" r="3"/><circle cx="25" cy="290" r="3"/><circle cx="155" cy="10" r="3"/></g><text x="91" y="123" text-anchor="middle" fill="#acfff0" font-size="11" font-family="monospace">NEXUS</text></svg>
                        </div>
                        <div class="nx-phone-layer nx-phone-battery" style="--layer:2"><div><i data-lucide="battery-charging"></i><span>ENERGY</span><small>Li-ion</small></div></div>
                        <div class="nx-phone-layer nx-phone-modules" style="--layer:3"><div class="nx-camera-module"><b></b><b></b><span></span></div><div class="nx-chip-module"><i data-lucide="cpu"></i></div></div>
                        <div class="nx-phone-layer nx-phone-frame" style="--layer:4"><span></span></div>
                        <div class="nx-phone-layer nx-phone-screen" style="--layer:5"><div class="nx-phone-speaker"></div><div class="nx-phone-ui"><span>SMARTCELL</span><strong>N<span>✦</span></strong><p>NEXUS</p><div class="nx-phone-ui-grid"><i data-lucide="wrench"></i><i data-lucide="package"></i><i data-lucide="scan-line"></i></div><div class="nx-phone-ui-line"></div></div></div>
                    </div>
                    <span class="nx-component-label nx-label-screen" aria-hidden="true">PANTALLA <b>OLED</b></span><span class="nx-component-label nx-label-board" aria-hidden="true">PLACA <b>CONTROL</b></span><span class="nx-component-label nx-label-battery" aria-hidden="true">BATERÍA <b>ENERGÍA</b></span>
                </div>
                <figcaption id="nexusDeviceCaption">Arquitectura móvil · ilustración interactiva</figcaption>
                <button id="nexusExplode" class="nx-explore" type="button" aria-pressed="false" aria-describedby="nexusDeviceStatus"><i data-lucide="layers-3" aria-hidden="true"></i><span>Explorar componentes</span></button><span id="nexusDeviceStatus" class="nx-device-status" aria-live="polite">Vista ilustrativa: pantalla, placa, batería y módulos.</span>
            </figure>
        </section>
<?php if ($isAdmin): ?>


            <!-- Alerta de diagnóstico si api/dashboard.php falla -->
            <div id="alertaErrorDashboard"
                class="hidden p-4 rounded-2xl bg-rose-500/10 border border-rose-500/30 text-rose-200 text-xs flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="alert-circle" class="w-4 h-4 text-rose-400 shrink-0"></i>
                    <span id="textoErrorDashboard">No se pudieron cargar las métricas del panel.</span>
                </div>
                <button type="button" onclick="cargarMetricas()"
                    class="px-3 py-1 rounded-lg bg-rose-500/20 hover:bg-rose-500/30 text-white font-bold text-[11px] cursor-pointer shrink-0">
                    Reintentar
                </button>
            </div>

            <!-- FILA 1: Control de Ganancias + Contadores -->
            <section id="resumenFinanciero" class="grid grid-cols-1 xl:grid-cols-12 gap-5" aria-label="Resumen financiero y filtros">
                <div class="xl:col-span-8 neo-card p-6 rounded-2xl flex flex-col justify-between gap-6">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div class="inline-flex p-1 rounded-xl bg-slate-100 border border-slate-200" id="tabsCategoria">
                            <button type="button" data-cat="ganancia" onclick="cambiarCategoria('ganancia')"
                                class="tab-cat px-4 py-2 rounded-lg text-xs font-bold transition-all bg-indigo-600 text-white shadow-xs cursor-pointer">
                                Ganancia
                            </button>
                            <button type="button" data-cat="reparaciones" onclick="cambiarCategoria('reparaciones')"
                                class="tab-cat px-4 py-2 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-900 cursor-pointer">
                                Reparaciones
                            </button>
                            <button type="button" data-cat="ventas" onclick="cambiarCategoria('ventas')"
                                class="tab-cat px-4 py-2 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-900 cursor-pointer">
                                Ventas
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="inline-flex p-1 rounded-xl bg-slate-100 border border-slate-200" id="tabsTiempo">
                                <button type="button" data-time="hoy" onclick="cambiarPeriodo('hoy')"
                                    class="tab-time px-3 py-1.5 rounded-lg text-xs font-bold text-slate-500 hover:text-slate-900 cursor-pointer">
                                    Hoy
                                </button>
                                <button type="button" data-time="ayer" onclick="cambiarPeriodo('ayer')"
                                    class="tab-time px-3 py-1.5 rounded-lg text-xs font-bold text-slate-500 hover:text-slate-900 cursor-pointer">
                                    Ayer
                                </button>
                                <button type="button" data-time="antier" onclick="cambiarPeriodo('antier')"
                                    class="tab-time px-3 py-1.5 rounded-lg text-xs font-bold text-slate-500 hover:text-slate-900 cursor-pointer">
                                    Antier
                                </button>
                            </div>
                            <input type="month" id="filtroMesDashboard" onchange="cambiarMes(this.value)"
                                value="<?php echo date('Y-m'); ?>"
                                class="px-3 py-1.5 rounded-xl bg-white border border-indigo-500 text-xs font-semibold text-slate-700 outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <div
                        class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pt-2 border-t border-slate-100">
                        <div>
                            <span id="etiquetaCifraDestacada"
                                class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                                Ganancia Neta Consolidada
                            </span>
                            <div class="flex items-baseline gap-3 mt-1">
                                <h2 id="cifraDestacadaValor"
                                    class="text-4xl lg:text-5xl font-black text-slate-900 tracking-tight">—</h2>
                                <span id="badgeCifraDestacada"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-200">
                                    <i data-lucide="trending-up" class="w-3.5 h-3.5"></i>
                                    <span id="textoPeriodoActivo">
                                        <?php echo date('Y-m'); ?>
                                    </span>
                                </span>
                            </div>
                        </div>
                        <p id="subtextoCifraDestacada" class="text-xs text-slate-400">
                            Ingresos menos costos de repuestos e inventario
                        </p>
                    </div>
                </div>

                <div class="xl:col-span-4 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-1 gap-5">
                    <div class="neo-card p-5 rounded-2xl flex items-center justify-between">
                        <div>
                            <span class="text-xs font-semibold text-slate-500">Órdenes Totales</span>
                            <div class="flex items-baseline gap-2.5 mt-1">
                                <h3 id="kpiOrdenesTotales" class="text-3xl font-extrabold text-slate-900">—</h3>
                                <span class="text-[11px] font-medium text-indigo-600">En taller / periodo</span>
                            </div>
                        </div>
                        <div class="w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                            <i data-lucide="clipboard-list" class="w-6 h-6"></i>
                        </div>
                    </div>

                    <a href="pages/inventario.php"
                        class="neo-card p-5 rounded-2xl flex items-center justify-between hover:border-amber-300 transition-colors">
                        <div>
                            <span class="text-xs font-semibold text-slate-500">Stock Bajo</span>
                            <div class="flex items-baseline gap-2.5 mt-1">
                                <h3 id="kpiStockBajo" class="text-3xl font-extrabold text-amber-600">—</h3>
                                <span class="text-[11px] font-semibold text-amber-500">Alerta de inventario</span>
                            </div>
                        </div>
                        <div class="w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center">
                            <i data-lucide="alert-triangle" class="w-6 h-6"></i>
                        </div>
                    </a>
                </div>
            </section>

            <!-- FILA 2: Métricas Financieras -->
            <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
                <div class="neo-card p-5 rounded-2xl space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500">Ingresos por Reparaciones</span>
                        <div class="w-9 h-9 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center">
                            <i data-lucide="wrench" class="w-4 h-4"></i>
                        </div>
                    </div>
                    <h3 id="finIngresosReparaciones" class="text-2xl font-extrabold text-slate-900 tracking-tight">—</h3>
                    <p class="text-[11px] text-slate-400">Facturación bruta de servicio técnico</p>
                </div>

                <div class="neo-card p-5 rounded-2xl space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500">Ganancia por Reparaciones</span>
                        <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                            <i data-lucide="trending-up" class="w-4 h-4"></i>
                        </div>
                    </div>
                    <h3 id="finGananciaReparaciones" class="text-2xl font-extrabold text-emerald-600 tracking-tight">—</h3>
                    <p id="finGananciaReparacionesNota" class="text-[11px] text-slate-400">Ingresos menos costo de repuestos
                    </p>
                </div>

                <div class="neo-card p-5 rounded-2xl space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500">Ingresos por Ventas</span>
                        <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                            <i data-lucide="shopping-bag" class="w-4 h-4"></i>
                        </div>
                    </div>
                    <h3 id="finIngresosVentas" class="text-2xl font-extrabold text-slate-900 tracking-tight">—</h3>
                    <p class="text-[11px] text-slate-400">Total cobrado en mostrador / POS</p>
                </div>

                <div class="neo-card p-5 rounded-2xl space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500">Ganancia por Ventas</span>
                        <div class="w-9 h-9 rounded-xl bg-violet-50 text-violet-600 flex items-center justify-center">
                            <i data-lucide="coins" class="w-4 h-4"></i>
                        </div>
                    </div>
                    <h3 id="finGananciaVentas" class="text-2xl font-extrabold text-violet-600 tracking-tight">—</h3>
                    <p id="finGananciaVentasNota" class="text-[11px] text-slate-400">Utilidad neta sobre costo de compra</p>
                </div>
            </section>

            <!-- FILA 2.5: Gráficos Visuales -->
            <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <!-- Gráfico de Dona: Información de órdenes -->
                <div class="lg:col-span-5 neo-card p-6 rounded-2xl flex flex-col justify-between">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2">
                            <i data-lucide="pie-chart" class="w-4 h-4 text-indigo-400"></i>
                            <h3 class="text-sm font-bold text-white">Información de órdenes</h3>
                        </div>
                        <a href="pages/reparaciones.php"
                            class="text-[11px] font-bold text-indigo-400 hover:text-indigo-300">Ver todas &rarr;</a>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 items-center gap-4 my-auto">
                        <div class="relative h-44 flex items-center justify-center">
                            <canvas id="chartDonaOrdenes"></canvas>
                            <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                                <span id="totalDonaOrdenes" class="text-2xl font-black text-white">—</span>
                                <span class="text-[10px] text-slate-400 uppercase font-bold">Total</span>
                            </div>
                        </div>
                        <div class="space-y-3 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="flex items-center gap-2 text-slate-300"><span
                                        class="w-2.5 h-2.5 rounded-full bg-sky-500"></span>Por Reparar</span>
                                <strong id="lblPorReparar" class="text-white">—</strong>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="flex items-center gap-2 text-slate-300"><span
                                        class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>En Proceso</span>
                                <strong id="lblEnProceso" class="text-white">—</strong>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="flex items-center gap-2 text-slate-300"><span
                                        class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>Completadas</span>
                                <strong id="lblCompletadas" class="text-white">—</strong>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Gráfico de Barras: Total ventas mensuales -->
                <div class="lg:col-span-7 neo-card p-6 rounded-2xl flex flex-col justify-between">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2">
                            <i data-lucide="bar-chart-3" class="w-4 h-4 text-emerald-400"></i>
                            <h3 class="text-sm font-bold text-white">Total ventas mensuales</h3>
                        </div>
                        <a href="pages/reportes.php" class="text-[11px] font-bold text-indigo-400 hover:text-indigo-300">Ver
                            reporte &rarr;</a>
                    </div>
                    <div class="h-48">
                        <canvas id="chartVentasMensuales"></canvas>
                    </div>
                </div>
            </section>

            <!-- FILA 3: Analíticas -->
            <section id="analisisOperativo" class="grid grid-cols-1 lg:grid-cols-2 gap-5" aria-label="Analíticas del taller">
                <div class="neo-card p-5 rounded-2xl">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Fallas Frecuentes</h3>
                            <p class="text-[11px] text-slate-400">Últimos 6 meses</p>
                        </div>
                        <span
                            class="px-2.5 py-1 rounded-lg bg-slate-100 text-[10px] font-bold text-slate-600">Diagnóstico</span>
                    </div>
                    <div id="listaFallasFrecuentes" class="divide-y divide-slate-100 text-xs">
                        <p class="py-6 text-center text-slate-400">Cargando estadísticas de fallas...</p>
                    </div>
                </div>

                <div class="neo-card p-5 rounded-2xl">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Equipos Más Reparados</h3>
                            <p class="text-[11px] text-slate-400">Últimos 6 meses por marca y modelo</p>
                        </div>
                        <span
                            class="px-2.5 py-1 rounded-lg bg-slate-100 text-[10px] font-bold text-slate-600">Modelos</span>
                    </div>
                    <div id="listaEquiposReparados" class="divide-y divide-slate-100 text-xs">
                        <p class="py-6 text-center text-slate-400">Cargando modelos frecuentes...</p>
                    </div>
                </div>

                <div class="neo-card p-5 rounded-2xl">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Servicios Más Requeridos</h3>
                            <p class="text-[11px] text-slate-400">Trabajos técnicos con mayor demanda</p>
                        </div>
                        <i data-lucide="hammer" class="w-4 h-4 text-slate-400"></i>
                    </div>
                    <div id="listaServiciosRequeridos" class="divide-y divide-slate-100 text-xs">
                        <p class="py-6 text-center text-slate-400">Cargando servicios...</p>
                    </div>
                </div>

                <div class="neo-card p-5 rounded-2xl">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Repuestos Más Usados / Vendidos</h3>
                            <p class="text-[11px] text-slate-400">Rotación de inventario y taller</p>
                        </div>
                        <i data-lucide="cpu" class="w-4 h-4 text-slate-400"></i>
                    </div>
                    <div id="listaRepuestosUsados" class="divide-y divide-slate-100 text-xs">
                        <p class="py-6 text-center text-slate-400">Cargando rotación de repuestos...</p>
                    </div>
                </div>
            </section>

            <!-- FILA 4: Alertas de Equipos Demorados -->
            <section id="prioridadesActuales" class="neo-card rounded-2xl overflow-hidden" aria-label="Equipos demorados">
                <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center">
                            <i data-lucide="clock-alert" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Alertas de Equipos Demorados</h3>
                            <p class="text-[11px] text-slate-400">Órdenes abiertas con mayor tiempo de permanencia en taller
                            </p>
                        </div>
                    </div>
                    <a href="pages/reparaciones.php" class="text-xs font-bold text-indigo-600 hover:text-indigo-500">
                        Ver todas las órdenes &rarr;
                    </a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="bg-slate-50 text-slate-500 font-bold uppercase text-[10px] border-b border-slate-100">
                            <tr>
                                <th class="p-4">Orden</th>
                                <th class="p-4">Cliente</th>
                                <th class="p-4">Equipo / Modelo</th>
                                <th class="p-4">Estado</th>
                                <th class="p-4 text-right">Tiempo en Taller</th>
                            </tr>
                        </thead>
                        <tbody id="tablaEquiposDemorados" class="divide-y divide-slate-100 text-slate-700">
                            <tr>
                                <td colspan="5" class="py-8 text-center text-slate-400">Verificando tiempos de entrega...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>


    <!-- Finanzas y notificaciones se inicializan una sola vez desde sus controladores compartidos. -->
<?php endif; ?>
</main>
</body>
</html>
