<?php
require_once __DIR__ . '/../api/config/auth_guard.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cualquier usuario con sesión puede ver el catálogo; solo el admin lo edita.
if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
$puedeEditar = currentUserIsAdmin();

require_once '../includes/header.php'; ?>

<div class="max-w-6xl mx-auto space-y-5">

    <!-- Encabezado -->
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">SOPORTE TÉCNICO</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Catálogo de equipos</h1>
            <p class="text-xs text-slate-500 mt-0.5">Categorías, marcas comunes y modelos de celulares, laptops y computadoras.</p>
        </div>
        <?php if ($puedeEditar): ?>
        <button id="btnNuevo" onclick="nuevoRegistro()" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
            Nuevo
        </button>
        <?php endif; ?>
    </div>

    <!-- Pestañas -->
    <div class="flex gap-2 border-b border-slate-100 text-xs font-semibold overflow-x-auto">
        <button data-tab="modelos"    onclick="cambiarTab('modelos')"    class="tab-btn px-4 py-2.5 whitespace-nowrap cursor-pointer">Modelos</button>
        <button data-tab="marcas"     onclick="cambiarTab('marcas')"     class="tab-btn px-4 py-2.5 whitespace-nowrap cursor-pointer">Marcas</button>
        <button data-tab="categorias" onclick="cambiarTab('categorias')" class="tab-btn px-4 py-2.5 whitespace-nowrap cursor-pointer">Categorías</button>
    </div>

    <!-- Filtros -->
    <div id="filtrosModelos" class="bg-white rounded-2xl p-5 border border-slate-100 shadow-xs grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Categoría</label>
            <select id="filtroCategoria" onchange="renderizar()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todas</option>
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Marca</label>
            <select id="filtroMarca" onchange="renderizar()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todas</option>
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Buscar</label>
            <input type="text" id="filtroTexto" oninput="renderizar()" placeholder="Nombre del modelo o marca..." class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
    </div>

    <div id="filtrosSimple" class="bg-white rounded-2xl p-5 border border-slate-100 shadow-xs hidden">
        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Buscar</label>
        <input type="text" id="filtroTextoSimple" oninput="renderizar()" placeholder="Buscar por nombre..." class="w-full sm:max-w-sm p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
    </div>

    <!-- Tabla -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead id="theadCatalogo" class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100"></thead>
                <tbody id="tbodyCatalogo" class="divide-y divide-slate-100 text-slate-700">
                    <tr><td class="py-12 text-center text-slate-400">Cargando catálogo...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    .tab-btn { color: #94a3b8; border-bottom: 2px solid transparent; }
    .tab-btn.is-active { color: #4f46e5; border-bottom-color: #4f46e5; }
</style>

<script>
const PUEDE_EDITAR = <?php echo $puedeEditar ? 'true' : 'false'; ?>;
const API = '../api/catalogo_equipos.php';

let tabActual = 'modelos';
let categorias = [];
let marcas = [];
let modelos = [];

const cfg = {
    modelos:    { singular: 'modelo',    titulo: 'Nuevo modelo' },
    marcas:     { singular: 'marca',     titulo: 'Nueva marca' },
    categorias: { singular: 'categoría', titulo: 'Nueva categoría' }
};

async function api(resource, opciones = {}, query = '') {
    const res = await fetch(`${API}?resource=${resource}${query}`, {
        headers: { 'Content-Type': 'application/json' },
        ...opciones
    });
    return res.json();
}

async function cargarTodo() {
    try {
        const [c, b, m] = await Promise.all([api('categorias'), api('marcas'), api('modelos')]);
        categorias = c.data || [];
        marcas = b.data || [];
        modelos = m.data || [];
        llenarFiltros();
        renderizar();
    } catch (e) {
        document.getElementById('tbodyCatalogo').innerHTML =
            `<tr><td class="p-6 text-center text-rose-500">Error al consultar el catálogo.</td></tr>`;
    }
}

function llenarFiltros() {
    const fc = document.getElementById('filtroCategoria');
    const fm = document.getElementById('filtroMarca');
    const vc = fc.value, vm = fm.value;
    fc.innerHTML = '<option value="">Todas</option>' +
        categorias.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
    fm.innerHTML = '<option value="">Todas</option>' +
        marcas.map(b => `<option value="${b.id}">${escapeHtml(b.name)}</option>`).join('');
    fc.value = vc;
    fm.value = vm;
}

function cambiarTab(tab) {
    tabActual = tab;
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.toggle('is-active', b.dataset.tab === tab));
    document.getElementById('filtrosModelos').classList.toggle('hidden', tab !== 'modelos');
    document.getElementById('filtrosSimple').classList.toggle('hidden', tab === 'modelos');
    const btn = document.getElementById('btnNuevo');
    if (btn) btn.textContent = cfg[tab].titulo;
    renderizar();
}

function badgeEstado(activo) {
    return `<span class="px-2.5 py-1 rounded-full text-[10px] font-bold ${activo ? 'bg-emerald-50 text-emerald-600 border border-emerald-100' : 'bg-slate-100 text-slate-500 border border-slate-200'}">${activo ? 'Activo' : 'Inactivo'}</span>`;
}

function botonesAccion(id, activo) {
    if (!PUEDE_EDITAR) return '';
    return `
        <button onclick="editarRegistro(${id})" class="px-2 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg cursor-pointer transition-colors">Editar</button>
        <button onclick="alternarEstado(${id}, ${activo ? 0 : 1})" class="px-2 py-1 text-[11px] font-semibold text-amber-600 bg-amber-50 hover:bg-amber-100 rounded-lg cursor-pointer transition-colors">${activo ? 'Pausar' : 'Activar'}</button>
        <button onclick="eliminarRegistro(${id})" class="px-2 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 rounded-lg cursor-pointer transition-colors">Eliminar</button>`;
}

function renderizar() {
    const thead = document.getElementById('theadCatalogo');
    const tbody = document.getElementById('tbodyCatalogo');
    const colAcc = PUEDE_EDITAR ? '<th class="p-4 text-right">Acciones</th>' : '';
    let filas = [];

    if (tabActual === 'modelos') {
        const cat = document.getElementById('filtroCategoria').value;
        const mar = document.getElementById('filtroMarca').value;
        const txt = document.getElementById('filtroTexto').value.toLowerCase().trim();
        thead.innerHTML = `<tr><th class="p-4">Modelo</th><th class="p-4">Marca</th><th class="p-4">Categoría</th><th class="p-4">Estado</th>${colAcc}</tr>`;
        filas = modelos
            .filter(m => (!cat || String(m.category_id) === cat) &&
                         (!mar || String(m.brand_id) === mar) &&
                         (!txt || m.name.toLowerCase().includes(txt) || m.brand.toLowerCase().includes(txt)))
            .map(m => `<tr class="hover:bg-slate-50/60 transition-colors">
                <td class="p-4 font-bold text-slate-900">${escapeHtml(m.name)}</td>
                <td class="p-4 text-slate-600">${escapeHtml(m.brand)}</td>
                <td class="p-4 text-slate-600">${escapeHtml(m.category)}</td>
                <td class="p-4">${badgeEstado(+m.is_active === 1)}</td>
                ${PUEDE_EDITAR ? `<td class="p-4 text-right space-x-1 whitespace-nowrap">${botonesAccion(m.id, +m.is_active === 1)}</td>` : ''}
            </tr>`);
    } else {
        const lista = tabActual === 'marcas' ? marcas : categorias;
        const txt = document.getElementById('filtroTextoSimple').value.toLowerCase().trim();
        thead.innerHTML = `<tr><th class="p-4">Nombre</th><th class="p-4">Modelos</th><th class="p-4">Estado</th>${colAcc}</tr>`;
        filas = lista
            .filter(x => !txt || x.name.toLowerCase().includes(txt))
            .map(x => `<tr class="hover:bg-slate-50/60 transition-colors">
                <td class="p-4 font-bold text-slate-900">${escapeHtml(x.name)}</td>
                <td class="p-4 text-slate-500">${+x.models_count}</td>
                <td class="p-4">${badgeEstado(+x.is_active === 1)}</td>
                ${PUEDE_EDITAR ? `<td class="p-4 text-right space-x-1 whitespace-nowrap">${botonesAccion(x.id, +x.is_active === 1)}</td>` : ''}
            </tr>`);
    }

    const colspan = tabActual === 'modelos' ? 5 : 4;
    tbody.innerHTML = filas.length
        ? filas.join('')
        : `<tr><td colspan="${colspan}" class="py-12 text-center text-slate-400">No se encontraron registros.</td></tr>`;
}

// ---------- Formularios (SweetAlert2) ----------
const claseInput = 'w-full p-2.5 border border-slate-200 rounded-xl text-xs outline-none';

function opciones(lista, seleccionado) {
    return lista
        .filter(x => +x.is_active === 1 || String(x.id) === String(seleccionado))
        .map(x => `<option value="${x.id}" ${String(x.id) === String(seleccionado) ? 'selected' : ''}>${escapeHtml(x.name)}</option>`)
        .join('');
}

async function formulario(tab, registro) {
    const esModelo = tab === 'modelos';
    const html = `
        <div class="text-left space-y-3">
            ${esModelo ? `
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Categoría *</label>
                <select id="fCategoria" class="${claseInput}">${opciones(categorias, registro?.category_id)}</select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Marca *</label>
                <select id="fMarca" class="${claseInput}">${opciones(marcas, registro?.brand_id)}</select>
            </div>` : ''}
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Nombre *</label>
                <input id="fNombre" maxlength="${esModelo ? 120 : 80}" class="${claseInput}" value="${escapeHtml(registro?.name || '')}"
                       placeholder="${esModelo ? 'Ej. Galaxy A34' : (tab === 'marcas' ? 'Ej. Samsung' : 'Ej. Celular')}">
            </div>
        </div>`;

    const r = await Swal.fire({
        title: registro ? `Editar ${cfg[tab].singular}` : cfg[tab].titulo,
        html,
        showCancelButton: true,
        confirmButtonText: 'Guardar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#4f46e5',
        preConfirm: () => {
            const name = document.getElementById('fNombre').value.trim();
            if (!name) { Swal.showValidationMessage('El nombre es obligatorio.'); return false; }
            const data = { name };
            if (esModelo) {
                data.category_id = +document.getElementById('fCategoria').value;
                data.brand_id = +document.getElementById('fMarca').value;
                if (!data.category_id || !data.brand_id) {
                    Swal.showValidationMessage('Selecciona categoría y marca.');
                    return false;
                }
            }
            return data;
        }
    });
    return r.isConfirmed ? r.value : null;
}

async function guardar(metodo, data, query = '') {
    const json = await api(tabActual, { method: metodo, body: JSON.stringify(data) }, query);
    if (json.status === 'ok') {
        await cargarTodo();
        Swal.fire({ icon: 'success', title: json.message, timer: 1400, showConfirmButton: false });
    } else {
        Swal.fire({ icon: 'error', title: 'Error', text: json.message || 'No se pudo completar la acción.' });
    }
}

function listaActual() {
    return tabActual === 'modelos' ? modelos : (tabActual === 'marcas' ? marcas : categorias);
}

async function nuevoRegistro() {
    const data = await formulario(tabActual, null);
    if (data) guardar('POST', data);
}

async function editarRegistro(id) {
    const reg = listaActual().find(x => +x.id === +id);
    if (!reg) return;
    const data = await formulario(tabActual, reg);
    if (data) guardar('PUT', { id, ...data });
}

function alternarEstado(id, nuevo) {
    guardar('PUT', { id, is_active: nuevo });
}

async function eliminarRegistro(id) {
    const r = await Swal.fire({
        icon: 'warning',
        title: `¿Eliminar ${cfg[tabActual].singular}?`,
        text: 'Esta acción lo quita del catálogo.',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#e11d48'
    });
    if (r.isConfirmed) guardar('DELETE', undefined, `&id=${id}`);
}

document.addEventListener('DOMContentLoaded', () => {
    cambiarTab('modelos');
    cargarTodo();
});
</script>

<?php require_once '../includes/footer.php'; ?>
