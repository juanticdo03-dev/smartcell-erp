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
require_once '../includes/header.php'; ?>

<div class="max-w-6xl mx-auto space-y-5">
    <!-- Encabezado -->
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">TÉCNICOS</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Gestión de técnicos</h1>
            <p class="text-xs text-slate-500 mt-0.5">Administra técnicos, filtros y paginación con el mismo estilo de clientes.</p>
        </div>
        <button onclick="document.getElementById('modalTecnico').classList.remove('hidden')" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
            Nuevo técnico
        </button>
    </div>

    <!-- Caja de Filtros Flotante -->
    <div class="bg-white rounded-2xl p-5 border border-slate-100 shadow-xs grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nombre</label>
            <input type="text" id="filtroTecNombre" oninput="filtrarTecnicos()" placeholder="Buscar por nombre..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">DNI</label>
            <input type="text" id="filtroTecDni" oninput="filtrarTecnicos()" placeholder="Buscar por DNI..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Especialidad</label>
            <input type="text" id="filtroTecEsp" oninput="filtrarTecnicos()" placeholder="Buscar por especialidad..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Estado</label>
            <select id="filtroTecEstado" onchange="filtrarTecnicos()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todos</option>
                <option value="activo">Activo</option>
                <option value="inactivo">Inactivo</option>
            </select>
        </div>
    </div>

    <!-- Tabla Blanca Limpia -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden">
        <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                <tr>
                    <th class="p-4">Nombre</th>
                    <th class="p-4">DNI</th>
                    <th class="p-4">Especialidad</th>
                    <th class="p-4">Teléfono</th>
                    <th class="p-4">Estado</th>
                    <th class="p-4 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody id="listaTecnicos" class="divide-y divide-slate-100 text-slate-700">
                <tr><td colspan="6" class="py-12 text-center text-slate-400">Cargando personal técnico...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal para Crear Técnico -->
<div id="modalTecnico" class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-100">
        <h3 class="text-base font-bold text-slate-900 mb-4">Registrar Técnico</h3>
        <form id="formCrearTecnico" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Nombre Completo *</label>
                <input type="text" id="tecNombre" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="Ej. Carlos Ramos" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">DNI / Documento *</label>
                    <input type="text" id="tecDni" maxlength="8" inputmode="numeric" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="8 dígitos" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Teléfono</label>
                    <input type="text" id="tecTelefono" maxlength="9" inputmode="numeric" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="987654321">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Especialidad</label>
                <select id="tecEspecialidad" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none">
                    <option value="Reparación general">Reparación general</option>
                    <option value="Reparación de pantallas">Reparación de pantallas</option>
                    <option value="Reparación de baterías">Reparación de baterías</option>
                    <option value="Reparación de circuitos">Reparación de circuitos</option>
                    <option value="Diagnóstico">Diagnóstico</option>
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-4">
                <button type="button" onclick="document.getElementById('modalTecnico').classList.add('hidden')" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" class="px-4 py-2 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold cursor-pointer">Guardar Técnico</button>
            </div>
        </form>
    </div>
</div>

<script>
let catalogoTecnicos = [];

async function cargarTecnicos() {
    try {
        const res = await fetch('../api/tecnicos.php');
        const json = await res.json();
        catalogoTecnicos = json.data || [];
        renderizarTablaTec(catalogoTecnicos);
    } catch(e) {
        document.getElementById('listaTecnicos').innerHTML = `<tr><td colspan="6" class="p-6 text-center text-rose-500">Error al consultar técnicos.</td></tr>`;
    }
}

function renderizarTablaTec(datos) {
    const tbody = document.getElementById('listaTecnicos');
    if (datos.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" class="py-12 text-center text-slate-400">No se encontraron técnicos.</td></tr>`;
        return;
    }

    tbody.innerHTML = datos.map(t => {
        const esActivo = t.status === 'activo';
        return `
            <tr class="hover:bg-slate-50/60 transition-colors">
                <td class="p-4 font-bold text-slate-900">${escapeHtml(t.name)}</td>
                <td class="p-4 font-mono text-slate-500">${escapeHtml(t.dni || '-')}</td>
                <td class="p-4 text-slate-600">${escapeHtml(t.specialty)}</td>
                <td class="p-4 text-slate-500">${escapeHtml(t.phone || '-')}</td>
                <td class="p-4">
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold ${esActivo ? 'bg-emerald-50 text-emerald-600 border border-emerald-100' : 'bg-slate-100 text-slate-500 border border-slate-200'}">
                        ${esActivo ? 'Activo' : 'Inactivo'}
                    </span>
                </td>
                <td class="p-4 text-right space-x-1 whitespace-nowrap">
                    <button onclick="alternarEstadoTec(${t.id}, '${esActivo ? 'inactivo' : 'activo'}')" class="px-2 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg cursor-pointer transition-colors">${esActivo ? 'Pausar' : 'Activar'}</button>
                    <button onclick="eliminarTecnico(${t.id})" class="px-2 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 rounded-lg cursor-pointer transition-colors">Eliminar</button>
                </td>
            </tr>
        `;
    }).join('');
}

function filtrarTecnicos() {
    const nombre = document.getElementById('filtroTecNombre').value.toLowerCase().trim();
    const dni = document.getElementById('filtroTecDni').value.trim();
    const esp = document.getElementById('filtroTecEsp').value.toLowerCase().trim();
    const est = document.getElementById('filtroTecEstado').value;

    const filtrados = catalogoTecnicos.filter(t => {
        const cNom = (t.name || '').toLowerCase().includes(nombre);
        const cDni = (t.dni || '').includes(dni);
        const cEsp = (t.specialty || '').toLowerCase().includes(esp);
        const cEst = est === '' || t.status === est;
        return cNom && cDni && cEsp && cEst;
    });

    renderizarTablaTec(filtrados);
}

document.getElementById('formCrearTecnico').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
        name: document.getElementById('tecNombre').value,
        dni: document.getElementById('tecDni').value,
        phone: document.getElementById('tecTelefono').value,
        specialty: document.getElementById('tecEspecialidad').value
    };

    const res = await fetch('../api/tecnicos.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    });
    const result = await res.json();

    if (result.status === 'ok') {
        document.getElementById('modalTecnico').classList.add('hidden');
        document.getElementById('formCrearTecnico').reset();
        cargarTecnicos();
    } else {
        Swal.fire({ icon: 'error', title: 'Error', text: result.message });
    }
});

async function alternarEstadoTec(id, nuevoEstado) {
    await fetch('../api/tecnicos.php', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: id, status: nuevoEstado })
    });
    cargarTecnicos();
}

async function eliminarTecnico(id) {
    const confirm = await Swal.fire({
        title: '¿Eliminar técnico?',
        text: 'Se dará de baja del taller',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, borrar',
        cancelButtonText: 'Cancelar'
    });

    if (confirm.isConfirmed) {
        await fetch(`../api/tecnicos.php?id=${id}`, { method: 'DELETE' });
        cargarTecnicos();
    }
}

cargarTecnicos();
</script>

<?php require_once '../includes/footer.php'; ?>