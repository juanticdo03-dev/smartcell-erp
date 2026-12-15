<?php
require_once __DIR__ . '/../api/config/auth_guard.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$userName    = htmlspecialchars($_SESSION['user_name'] ?? 'Administrador');
$userEmail   = htmlspecialchars($_SESSION['user_email'] ?? '');
$userInitial = strtoupper(substr($userName, 0, 1));
$userRole    = strtolower($_SESSION['user_role'] ?? 'user');

$isAdmin   = currentUserIsAdmin();
$isWorker  = currentUserIsWorker();
$canRepair = $isAdmin || currentUserIsTechnicianSeller();
$userRoleLabel = ['admin' => 'Administrador', 'tecnico_vendedor' => 'Técnico / vendedor', 'worker' => 'Trabajador'][currentUserRole()] ?? 'Usuario';

$currentPage = basename(
    parse_url(
        $_SERVER['REQUEST_URI'] ?? '',
        PHP_URL_PATH
    )
);

// Entrega 1: el tema compartido se limita a Inventario y sus subpantallas.
$nexusModuleViews = [
    'inventario.php' => ['inventario', 'Productos'],
    'repuestos.php' => ['repuestos', 'Repuestos'],
    'etiquetas.php' => ['etiquetas', 'Etiquetas de productos'],
    'kardex.php' => ['kardex', 'Movimientos de inventario'],
    'compras.php' => ['compras', 'Compras'],
    'ubicaciones.php' => ['ubicaciones', 'Ubicaciones'],
    'productos_importar.php' => ['productos_importar', 'Importación de productos'],
];
$nexusModuleView = $nexusModuleViews[$currentPage] ?? null;

function smartcellNavClass(string $page, string $currentPage): string
{
    return 'nav-link'
        . ($page === $currentPage ? ' is-active' : '');
}
?>
<!DOCTYPE html>

<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token" content="<?php require_once __DIR__ . '/../helpers/security.php'; echo generateCSRFToken(); ?>">

    <title><?php echo $nexusModuleView ? htmlspecialchars($nexusModuleView[1], ENT_QUOTES, 'UTF-8') . ' · SmartCell NEXUS' : 'SmartCell ERP'; ?></title>

    <script src="https://cdn.tailwindcss.com"></script>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <link rel="stylesheet" href="../assets/css/style.css?v=20261117-notif">

    <script src="https://unpkg.com/lucide@latest"></script>
    <script src="../assets/js/app.js?v=20261112-2"></script>
    <style>
        body.app-shell .app-sidebar {
            width: 256px;
            min-width: 256px;
            background: #090f1e;
            border-right: 1px solid #263650;
            color: #b5c4da;
            box-sizing: border-box;
        }
        body.app-shell .app-sidebar .sidebar-brand {
            min-height: 72px;
            padding: 12px 20px;
            border-bottom: 1px solid #293a55;
        }
        body.app-shell .app-sidebar .brand-mark-core {
            animation: none;
        }
        body.app-shell .app-sidebar nav {
            padding: 18px 12px;
            font-size: 12px;
            font-weight: 500;
        }
        body.app-shell .app-sidebar .nav-group-title {
            color: #9aaac4;
            font-size: 10px;
            font-weight: 750;
            letter-spacing: .14em;
            padding: 0 12px;
            margin-bottom: 8px;
        }
        body.app-shell .app-sidebar .nav-link {
            border-radius: 12px;
            min-height: 44px;
            padding: 10px 12px;
            gap: 11px;
            color: #b5c4da;
        }
        body.app-shell .app-sidebar .nav-link:hover {
            background: #192640;
            color: #fff;
            transform: none;
        }
        body.app-shell .app-sidebar .nav-link.is-active {
            color: #eeeaff;
            background: linear-gradient(100deg, #7560d534, #6252a414);
            border: 1px solid #8c78dc6e;
            box-shadow: inset 3px 0 #b2a0ff;
        }
        body.app-shell .app-sidebar .nav-icon {
            width: 16px;
            height: 16px;
            color: #8a9fbd;
            flex-shrink: 0;
        }
        body.app-shell .app-sidebar .nav-link.is-active .nav-icon {
            color: #a5b4fc;
        }
        body.app-shell .app-sidebar .sidebar-user {
            background: linear-gradient(145deg, #1a263d, #101b2f);
            border: 1px solid #33435c;
        }
        body.app-shell .app-sidebar .sidebar-user .nx-profile-role {
            color: #b5c6df;
            font-size: 10px;
            margin-top: 3px;
        }
    </style>

    <?php if ($nexusModuleView): ?>
    <link rel="stylesheet" href="../assets/css/nexus-modules.css?v=entrega1">
    <script src="../assets/js/nexus-modules.js?v=20261202-pr54" defer></script>
    <?php endif; ?>
    <link rel="stylesheet" href="../assets/css/controls.css?v=20261202">
</head>


<body class="app-shell min-h-screen flex antialiased<?php echo $nexusModuleView ? ' nexus-module' : ''; ?>"<?php if ($nexusModuleView): ?> data-nx-module="<?php echo htmlspecialchars($nexusModuleView[0], ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?>>

    <aside class="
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
        ">

        <div class="
                sidebar-brand
                h-20
                flex
                items-center
                px-5
                gap-3
                border-b
                border-white/5
            ">

            <div class="brand-mark">

                <div class="brand-mark-core">
                    <i data-lucide="cpu" class="w-5 h-5"></i>
                </div>

                <span class="brand-status"></span>

            </div>


            <div class="min-w-0">

                <h1 class="
                        text-sm
                        font-extrabold
                        text-white
                        tracking-tight
                    ">
                    SmartCell ERP
                </h1>

                <p class="text-[9px] text-slate-500 mt-0.5">
                    Tecnología & soporte
                </p>

            </div>

        </div>


        <nav class="flex-1 px-3 py-5 space-y-5 text-xs font-medium" aria-label="Módulos de SmartCell">

            <!-- GENERAL -->
            <div>
                <span class="nav-group-title">General</span>
                <a href="../index.php" class="<?php echo smartcellNavClass('index.php', $currentPage); ?>">
                    <i data-lucide="layout-dashboard" class="nav-icon" aria-hidden="true"></i>
                    <span>Inicio</span>
                </a>
            </div>

            <!-- SOPORTE TÉCNICO -->
            <div>
                <span class="nav-group-title">Soporte técnico</span>
                <div class="space-y-1">
                    <?php if ($canRepair): ?>
                    <a href="reparaciones.php" class="<?php echo smartcellNavClass('reparaciones.php', $currentPage); ?>">
                        <i data-lucide="wrench" class="nav-icon" aria-hidden="true"></i>
                        <span>Reparaciones</span>
                    </a>
                    <?php endif; ?>
                    <a href="garantias.php" class="<?php echo smartcellNavClass('garantias.php', $currentPage); ?>">
                        <i data-lucide="shield-check" class="nav-icon" aria-hidden="true"></i>
                        <span>Garantías</span>
                    </a>
                    <a href="catalogo_equipos.php" class="<?php echo smartcellNavClass('catalogo_equipos.php', $currentPage); ?>">
                        <i data-lucide="smartphone" class="nav-icon" aria-hidden="true"></i>
                        <span>Catálogo de equipos</span>
                    </a>
                    <?php if ($isAdmin): ?>
                    <a href="tecnicos.php" class="<?php echo smartcellNavClass('tecnicos.php', $currentPage); ?>">
                        <i data-lucide="user-cog" class="nav-icon" aria-hidden="true"></i>
                        <span>Técnicos</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- COMERCIAL -->
            <div>
                <span class="nav-group-title">Comercial</span>
                <div class="space-y-1">
                    <a href="ventas.php" class="<?php echo smartcellNavClass('ventas.php', $currentPage); ?>">
                        <i data-lucide="badge-dollar-sign" class="nav-icon" aria-hidden="true"></i>
                        <span>Ventas</span>
                    </a>
                    <a href="clientes.php" class="<?php echo smartcellNavClass('clientes.php', $currentPage); ?>">
                        <i data-lucide="users" class="nav-icon" aria-hidden="true"></i>
                        <span>Clientes</span>
                    </a>
                   <?php if (function_exists('currentUserIsAdmin') && currentUserIsAdmin()): ?>
                    <a href="caja.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-[13px] font-medium transition <?= basename($_SERVER['PHP_SELF']) === 'caja.php' ? 'bg-indigo-600/20 text-indigo-400 border border-indigo-500/30' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' ?>">
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="6" width="20" height="12" rx="2" />
                    <circle cx="12" cy="12" r="2.5" />
                    <path d="M6 12h.01M18 12h.01" />
                    </svg>
                    <span>Caja diaria</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- INVENTARIO -->
            <div>
                <span class="nav-group-title">Inventario</span>
                <div class="space-y-1">
                    <a href="inventario.php" class="<?php echo smartcellNavClass('inventario.php', $currentPage); ?>">
                        <i data-lucide="package-open" class="nav-icon" aria-hidden="true"></i>
                        <span>Productos</span>
                    </a>
                    <?php if ($canRepair): ?>
                    <a href="repuestos.php" class="<?php echo smartcellNavClass('repuestos.php', $currentPage); ?>">
                        <i data-lucide="cog" class="nav-icon" aria-hidden="true"></i>
                        <span>Repuestos</span>
                    </a>
                    <?php endif; ?>
                    <a href="etiquetas.php" class="<?php echo smartcellNavClass('etiquetas.php', $currentPage); ?>">
                        <i data-lucide="qr-code" class="nav-icon" aria-hidden="true"></i>
                        <span>Etiquetas de productos</span>
                    </a>
                    <?php if ($isAdmin): ?>
                    <a href="kardex.php" class="<?php echo smartcellNavClass('kardex.php', $currentPage); ?>">
                        <i data-lucide="arrow-left-right" class="nav-icon" aria-hidden="true"></i>
                        <span>Movimientos</span>
                    </a>
                    <a href="compras.php" class="<?php echo smartcellNavClass('compras.php', $currentPage); ?>">
                        <i data-lucide="shopping-cart" class="nav-icon" aria-hidden="true"></i>
                        <span>Compras</span>
                    </a>
                    <a href="ubicaciones.php" class="<?php echo smartcellNavClass('ubicaciones.php', $currentPage); ?>">
                        <i data-lucide="map-pin" class="nav-icon" aria-hidden="true"></i>
                        <span>Ubicaciones</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- AUDITORÍA Y ADMINISTRACIÓN -->
            <?php if ($isAdmin): ?>
            <div>
                <span class="nav-group-title">Auditoría</span>
                <a href="reportes.php" class="<?php echo smartcellNavClass('reportes.php', $currentPage); ?>">
                    <i data-lucide="bar-chart-3" class="nav-icon" aria-hidden="true"></i>
                    <span>Reportes</span>
                </a>
            </div>
            <div>
                <span class="nav-group-title">Administración</span>
                <a href="usuarios.php" class="<?php echo smartcellNavClass('usuarios.php', $currentPage); ?>">
                    <i data-lucide="shield-check" class="nav-icon" aria-hidden="true"></i>
                    <span>Usuarios</span>
                </a>
            </div>
            <?php endif; ?>

        </nav>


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


            <button onclick="cerrarSesionHeader()" class="
                    w-full
                    flex
                    items-center
                    gap-2
                    px-2
                    py-1.5
                    rounded-lg
                    text-[10px]
                    font-semibold
                    text-slate-500
                    hover:text-rose-300
                    hover:bg-white/5
                    cursor-pointer
                ">
                <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                <span>Cerrar sesión</span>
            </button>

        </div>

    </aside>


    <main class="app-main flex-1 p-6 lg:p-8 overflow-y-auto">

        <!-- Barra superior de Notificaciones Internas (Canal 2 ERP) -->
        <div class="max-w-6xl mx-auto mb-4 flex justify-end relative" id="scNotifWrapper">
            <button type="button" id="btnCampanaNotif" onclick="togglePanelNotificaciones()"
                class="relative inline-flex items-center gap-2 px-3.5 py-2 bg-white border border-slate-200 hover:border-indigo-300 text-slate-700 rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer"
                title="Notificaciones de reparaciones">
                <i data-lucide="bell" class="w-4 h-4 text-indigo-600"></i>
                <span>Notificaciones</span>
                <span id="badgeNotifCount"
                    class="hidden px-1.5 py-0.5 text-[10px] font-extrabold rounded-full bg-rose-500 text-white leading-none">0</span>
            </button>

            <!-- Dropdown Panel -->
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


        <script>
            async function cerrarSesionHeader() {
                await fetch('../api/auth.php?action=logout');
                window.location.href = '../login.php';
            }

            function togglePanelNotificaciones() {
                const panel = document.getElementById('panelNotifDropdown');
                if (!panel) return;
                const estabaOculto = panel.classList.contains('hidden');
                panel.classList.toggle('hidden');
                if (estabaOculto) {
                    cargarNotificacionesHeader();
                }
            }

            async function cargarNotificacionesHeader() {
                try {
                    const res = await fetch('../api/notificaciones.php', { cache: 'no-store' });
                    if (!res.ok) return;
                    const json = await res.json();
                    if (json.status !== 'ok') return;

                    const badge = document.getElementById('badgeNotifCount');
                    const totalNoLeidas = Number(json.unread_count || 0);
                    if (badge) {
                        badge.textContent = totalNoLeidas > 99 ? '99+' : String(totalNoLeidas);
                        badge.classList.toggle('hidden', totalNoLeidas === 0);
                    }

                    const contenedor = document.getElementById('listaNotifPanel');
                    if (!contenedor) return;

                    const items = json.data || [];
                    if (items.length === 0) {
                        contenedor.innerHTML = '<div class="p-6 text-center text-xs text-slate-400">No hay notificaciones registradas.</div>';
                        return;
                    }

                    contenedor.innerHTML = items.map(n => {
                        const noLeida = Number(n.is_read) === 0;
                        const bgClase = noLeida ? 'bg-indigo-50/50' : 'bg-white';
                        const btnWa = n.whatsapp_url
                            ? `<a href="${n.whatsapp_url}" target="_blank" rel="noopener noreferrer" onclick="marcarNotifLeida(${n.id})" class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[10px] font-bold">📲 WhatsApp</a>`
                            : `<span class="text-[10px] text-slate-400">Sin teléfono</span>`;

                        const btnLeida = noLeida
                            ? `<button type="button" onclick="marcarNotifLeida(${n.id})" class="text-[10px] font-semibold text-indigo-600 hover:underline cursor-pointer">✓ Leída</button>`
                            : '';

                        return `
                <div class="p-3.5 ${bgClase} hover:bg-slate-50 transition-colors space-y-1.5">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-xs font-bold text-slate-800 leading-snug">${escapeHtmlHeader(n.title || 'Actualización')}</p>
                        ${noLeida ? '<span class="w-2 h-2 rounded-full bg-indigo-600 shrink-0 mt-1"></span>' : ''}
                    </div>
                    <p class="text-[11px] text-slate-600 leading-relaxed">${escapeHtmlHeader(n.message || '')}</p>
                    <div class="flex items-center justify-between pt-1">
                        <span class="text-[10px] text-slate-400">${escapeHtmlHeader(n.created_at || '')}</span>
                        <div class="flex items-center gap-2">
                            ${btnWa}
                            ${btnLeida}
                        </div>
                    </div>
                </div>
            `;
                    }).join('');
                } catch (e) {
                    console.warn('No se pudieron cargar las notificaciones:', e);
                }
            }

            async function marcarNotifLeida(id) {
                try {
                    await fetch('../api/notificaciones.php', {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id })
                    });
                    cargarNotificacionesHeader();
                } catch (e) { }
            }

            async function marcarTodasNotifLeidas() {
                try {
                    await fetch('../api/notificaciones.php', {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ mark_all: true })
                    });
                    cargarNotificacionesHeader();
                } catch (e) { }
            }

            function escapeHtmlHeader(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            document.addEventListener('click', (e) => {
                const wrapper = document.getElementById('scNotifWrapper');
                const panel = document.getElementById('panelNotifDropdown');
                if (wrapper && panel && !wrapper.contains(e.target)) {
                    panel.classList.add('hidden');
                }
            });

            document.addEventListener('DOMContentLoaded', () => {
                lucide.createIcons();
                cargarNotificacionesHeader();
                setInterval(cargarNotificacionesHeader, 30000);
            });
        </script>
