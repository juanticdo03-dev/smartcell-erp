<?php require_once '../includes/header.php'; ?>

<div class="max-w-6xl mx-auto space-y-5 nx-module-content">

    <!-- Encabezado -->
    <header class="nx-page-header flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">INVENTARIO · ESPACIOS DE TRABAJO</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Ubicaciones</h1>
            <p class="text-xs text-slate-500 mt-0.5">Consulta almacenes, tiendas y talleres para ubicar la mercadería y mantener sus datos al día.</p>
        </div>
        <div class="nx-actions flex flex-wrap gap-2">
        <button type="button" onclick="cargarUbicaciones()" class="px-4 py-2.5 border border-slate-200 rounded-xl text-xs font-bold cursor-pointer"><i data-lucide="refresh-cw" class="w-4 h-4" aria-hidden="true"></i>Actualizar</button>
        <?php if ($isAdmin): ?>
        <button type="button" onclick="abrirModalUbicacion()" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
            Nueva ubicación
        </button>
        <?php endif; ?>
        </div>
    </header>

    <!-- Filtros -->
    <section class="nx-card nx-filters bg-white rounded-2xl p-5 border border-slate-100 shadow-xs" aria-labelledby="tituloFiltrosUbicaciones">
        <div class="mb-4"><h2 id="tituloFiltrosUbicaciones" class="text-sm font-bold">Encuentra una ubicación</h2><p class="text-xs text-slate-500 mt-1">Busca por nombre o dirección y elige si quieres consultar ubicaciones activas o inactivas.</p></div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="sm:col-span-2">
            <label for="filtroTexto" class="block text-[11px] font-semibold text-slate-600 mb-1">Nombre, dirección o referencia</label>
            <input type="text" id="filtroTexto" data-nx-search oninput="filtrarUbicaciones()" placeholder="Escribe para buscar una ubicación…" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label for="filtroEstadoUb" class="block text-[11px] font-semibold text-slate-600 mb-1">Estado</label>
            <select id="filtroEstadoUb" onchange="filtrarUbicaciones()" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none cursor-pointer">
                <option value="">Todas</option>
                <option value="1" selected>Activas</option>
                <option value="0">Inactivas</option>
            </select>
        </div>
        </div>
    </section>

    <!-- Resumen -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">REGISTRADAS</span>
            <h3 id="resTotal" class="text-3xl font-extrabold text-slate-900 mt-1">—</h3>
        </div>
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">ACTIVAS</span>
            <h3 id="resActivas" class="text-3xl font-extrabold text-emerald-600 mt-1">—</h3>
        </div>
        <div class="nx-card bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">INACTIVAS</span>
            <h3 id="resInactivas" class="text-3xl font-extrabold text-slate-400 mt-1">—</h3>
        </div>
    </div>

    <!-- Tabla -->
    <section class="nx-card nx-section bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden" aria-labelledby="tituloListaUbicaciones">
        <div class="p-5 border-b border-slate-100"><h2 id="tituloListaUbicaciones" class="text-sm font-bold">Directorio de ubicaciones</h2><p id="estadoUbicaciones" class="text-xs text-slate-500 mt-1" role="status" aria-live="polite" data-state="loading">Cargando ubicaciones…</p></div>
        <div class="overflow-x-auto">
        <table data-nx-table data-nx-summary="off" class="w-full text-left border-collapse text-xs">
            <caption class="sr-only">Ubicaciones registradas. Selecciona una fila para consultar sus datos.</caption>
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                <tr>
                    <th class="p-4">Nombre</th>
                    <th class="p-4">Dirección</th>
                    <th class="p-4">Referencia</th>
                    <th class="p-4">Contacto</th>
                    <th class="p-4">Estado</th>
                    <th class="p-4 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody id="listaUbicaciones" class="divide-y divide-slate-100 text-slate-700">
                <tr><td colspan="6" class="nx-empty py-12 text-center text-slate-400">Cargando ubicaciones…</td></tr>
            </tbody>
        </table>
        </div>
        <div class="p-4 border-t border-slate-100 text-xs text-slate-500"><p id="infoUbicaciones">Esperando información del directorio</p><p class="mt-1">Las ubicaciones inactivas conservan sus movimientos anteriores.</p></div>
    </section>
</div>

<!-- Modal crear / editar -->
<div id="modalUbicacion" class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4" role="dialog" aria-modal="true" aria-labelledby="modalUbTitulo">
    <div class="nx-card bg-white rounded-2xl max-w-xl w-full p-6 shadow-xl border border-slate-100 max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-start gap-3 mb-4"><div><p class="text-xs text-slate-500">DIRECTORIO DE INVENTARIO</p><h3 id="modalUbTitulo" class="text-base font-bold text-slate-900">Nueva ubicación</h3><p class="text-xs text-slate-500 mt-1">El nombre identifica el espacio. Completa su dirección y contacto para facilitar la coordinación.</p></div><button type="button" onclick="cerrarModalUbicacion()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i></button></div>
        <form id="formUbicacion" class="space-y-4">
            <input type="hidden" id="ubId">
            <section class="nx-section space-y-4" aria-labelledby="tituloDatosUbicacion"><h4 id="tituloDatosUbicacion" class="text-sm font-bold">Datos del espacio</h4>
            <div>
                <label for="ubNombre" class="block text-xs font-semibold text-slate-600 mb-1">Nombre *</label>
                <input type="text" id="ubNombre" maxlength="120" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="Ej. Almacén Central" required>
            </div>
            <div>
                <label for="ubDireccion" class="block text-xs font-semibold text-slate-600 mb-1">Dirección</label>
                <input type="text" id="ubDireccion" maxlength="255" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="Av. Principal 123, Lima">
            </div>
            <div>
                <label for="ubReferencia" class="block text-xs font-semibold text-slate-600 mb-1">Referencia</label>
                <input type="text" id="ubReferencia" maxlength="255" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="Frente al grifo">
            </div>
            </section>
            <section class="nx-section space-y-3" aria-labelledby="tituloContactoUbicacion"><h4 id="tituloContactoUbicacion" class="text-sm font-bold">Contacto de referencia</h4>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="ubContacto" class="block text-xs font-semibold text-slate-600 mb-1">Contacto</label>
                    <input type="text" id="ubContacto" maxlength="120" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="Nombre">
                </div>
                <div>
                    <label for="ubTelefono" class="block text-xs font-semibold text-slate-600 mb-1">Teléfono</label>
                    <input type="text" id="ubTelefono" maxlength="30" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="999 999 999">
                </div>
                <div>
                    <label for="ubCorreo" class="block text-xs font-semibold text-slate-600 mb-1">Correo</label>
                    <input type="email" id="ubCorreo" maxlength="150" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="correo@empresa.com">
                </div>
            </div>
            </section>
            <div class="nx-actions flex justify-end gap-2 pt-4 border-t border-slate-100">
                <button type="button" onclick="cerrarModalUbicacion()" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" class="px-4 py-2 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold cursor-pointer">Guardar</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal confirmar desactivación -->
<div id="modalDesactivar" class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4" role="dialog" aria-modal="true" aria-labelledby="tituloDesactivarUbicacion">
    <div class="nx-card bg-white rounded-2xl max-w-sm w-full p-6 shadow-xl border border-slate-100 text-center">
        <div class="flex justify-center mb-3" aria-hidden="true"><i data-lucide="map-pin-off" class="w-8 h-8 text-amber-500"></i></div>
        <h3 id="tituloDesactivarUbicacion" class="text-base font-bold text-slate-900 mb-2">¿Desactivar ubicación?</h3>
        <p id="desactivarTexto" class="text-xs text-slate-500 mb-3"></p>
        <p id="desactivarError" class="text-xs text-rose-500 font-semibold mb-3 hidden"></p>
        <input type="hidden" id="desactivarId">
        <div class="nx-actions flex justify-center gap-2 pt-2">
            <button type="button" onclick="cerrarModalDesactivar()" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
            <button type="button" onclick="confirmarDesactivar()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold cursor-pointer">Sí, desactivar</button>
        </div>
    </div>
</div>

<script>
const ES_ADMIN = <?php echo $isAdmin ? 'true' : 'false'; ?>;
const API_UB = '../api/locations.php';
let ubicaciones = [];
let ubicacionesCargadas = false;

function escUb(valor) {
    return String(valor ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

async function cargarUbicaciones() {
    ubicacionesCargadas = false;
    const estado = document.getElementById('estadoUbicaciones');
    estado.dataset.state = 'loading';
    estado.textContent = 'Consultando ubicaciones registradas…';
    ['resTotal', 'resActivas', 'resInactivas'].forEach(id => document.getElementById(id).textContent = '—');
    document.getElementById('infoUbicaciones').textContent = 'Cargando directorio…';
    document.getElementById('listaUbicaciones').innerHTML = '<tr><td colspan="6" class="nx-empty py-12 text-center">Cargando ubicaciones…</td></tr>';
    try {
        const res  = await fetch(API_UB + '?all=1');
        const json = await res.json();
        if (!res.ok || json.status !== 'ok' || !Array.isArray(json.data)) throw new Error('Directorio no disponible.');
        ubicaciones = json.data;
        ubicacionesCargadas = true;
        estado.dataset.state = 'ready';
        estado.textContent = 'Directorio actualizado. Selecciona una fila para consultar su detalle.';
        filtrarUbicaciones();
    } catch (e) {
        estado.dataset.state = 'error';
        estado.textContent = 'No se pudo consultar el directorio. Las cifras no están disponibles.';
        ['resTotal', 'resActivas', 'resInactivas'].forEach(id => document.getElementById(id).textContent = '—');
        document.getElementById('infoUbicaciones').textContent = 'Sin información confirmada';
        document.getElementById('listaUbicaciones').innerHTML =
            '<tr><td colspan="6" class="nx-empty p-6 text-center"><p>No se pudieron cargar las ubicaciones.</p><button type="button" onclick="cargarUbicaciones()" class="mt-3 text-indigo-600 font-semibold">Reintentar directorio</button></td></tr>';
    }
}

function filtrarUbicaciones() {
    if (!ubicacionesCargadas) return;
    const texto  = document.getElementById('filtroTexto').value.toLowerCase().trim();
    const estado = document.getElementById('filtroEstadoUb').value;

    const filtradas = ubicaciones.filter(u => {
        const coincideTexto =
            (u.name || '').toLowerCase().includes(texto) ||
            (u.address || '').toLowerCase().includes(texto) ||
            (u.reference || '').toLowerCase().includes(texto);
        const coincideEstado = estado === '' || String(u.is_active) === estado;
        return coincideTexto && coincideEstado;
    });

    document.getElementById('resTotal').textContent     = ubicaciones.length;
    document.getElementById('resActivas').textContent   = ubicaciones.filter(u => Number(u.is_active) === 1).length;
    document.getElementById('resInactivas').textContent = ubicaciones.filter(u => Number(u.is_active) === 0).length;
    document.getElementById('infoUbicaciones').textContent = `${filtradas.length} resultado(s) de ${ubicaciones.length} ubicaciones registradas`;

    renderizarUbicaciones(filtradas);
}

function renderizarUbicaciones(datos) {
    const tbody = document.getElementById('listaUbicaciones');

    if (datos.length === 0) {
        const mensaje = ubicaciones.length ? 'No hay ubicaciones que coincidan. Revisa el texto o cambia el estado del filtro.' : 'Todavía no hay ubicaciones registradas.';
        tbody.innerHTML = `<tr><td colspan="6" class="nx-empty py-12 text-center text-slate-400">${mensaje}</td></tr>`;
        return;
    }

    tbody.innerHTML = datos.map(u => {
        const activa = Number(u.is_active) === 1;
        const contacto = [u.contact_name, u.contact_phone].filter(Boolean).map(escUb).join(' · ') || '<span class="text-slate-300">—</span>';

        const botonesAdmin = ES_ADMIN ? `
            <button onclick="event.stopPropagation(); abrirModalUbicacion(${Number(u.id)})"
                class="px-2.5 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-100 rounded-lg cursor-pointer transition-colors">
                Editar
            </button>
            ${activa ? `
            <button onclick="event.stopPropagation(); desactivarUbicacion(${Number(u.id)})"
                class="px-2.5 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-100 rounded-lg cursor-pointer transition-colors">
                Desactivar
            </button>` : `
            <button onclick="event.stopPropagation(); reactivarUbicacion(${Number(u.id)})"
                class="px-2.5 py-1 text-[11px] font-semibold text-emerald-600 bg-emerald-50 hover:bg-emerald-100 border border-emerald-100 rounded-lg cursor-pointer transition-colors">
                Reactivar
            </button>`}
        ` : '';

        return `
        <tr class="hover:bg-slate-50/60 transition-colors ${activa ? '' : 'opacity-60'}" style="cursor:pointer" onclick="verUbicacion(${Number(u.id)})" title="Ver detalle">
            <td class="p-4 font-bold text-slate-900 min-w-[160px]">${escUb(u.name)}</td>
            <td class="p-4 text-slate-600">${escUb(u.address) || '<span class="text-slate-300">—</span>'}</td>
            <td class="p-4 text-slate-500">${escUb(u.reference) || '<span class="text-slate-300">—</span>'}</td>
            <td class="p-4 text-slate-600 whitespace-nowrap">${contacto}</td>
            <td class="p-4 whitespace-nowrap">
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold ${activa
                    ? 'bg-emerald-50 text-emerald-600 border border-emerald-100'
                    : 'bg-slate-100 text-slate-500 border border-slate-200'}">
                    ${activa ? 'Activa' : 'Inactiva'}
                </span>
            </td>
            <td class="p-4 text-right space-x-1 whitespace-nowrap">${botonesAdmin}</td>
        </tr>`;
    }).join('');
}

/* ---------- Consultar detalle ---------- */
async function verUbicacion(id) {
    try {
        const u = ubicacionesCargadas ? ubicaciones.find(item => Number(item.id) === Number(id)) : null;
        if (!u) throw new Error('Actualiza el directorio para consultar esta ubicación.');

        const fila = (etq, val) => `
            <div class="flex justify-between gap-4 py-2 border-b border-slate-100 text-left text-xs">
                <span class="text-slate-400 font-semibold">${etq}</span>
                <span class="text-slate-800 text-right">${escUb(val) || '—'}</span>
            </div>`;

        Swal.fire({
            title: escUb(u.name),
            html: `
                ${fila('Dirección', u.address)}
                ${fila('Referencia', u.reference)}
                ${fila('Contacto', u.contact_name)}
                ${fila('Teléfono', u.contact_phone)}
                ${fila('Correo', u.contact_email)}
                ${fila('Estado', Number(u.is_active) === 1 ? 'Activa' : 'Inactiva')}
                ${u.movements_count !== undefined ? fila('Movimientos registrados', u.movements_count) : ''}
            `,
            confirmButtonText: 'Cerrar'
        });
    } catch (e) {
        Swal.fire({ icon: 'error', title: 'Error', text: e.message || 'No se pudo cargar la ubicación.' });
    }
}

/* ---------- Registrar / Editar ---------- */
function abrirModalUbicacion(id = null) {
    const u = id && ubicacionesCargadas ? ubicaciones.find(x => Number(x.id) === Number(id)) : null;
    if (id && (!u || ![0, 1, '0', '1'].includes(u.is_active))) {
        Swal.fire({ icon: 'error', title: 'Actualiza el directorio', text: 'No hay datos confirmados de esta ubicación para editarla.' });
        return;
    }
    const form = document.getElementById('formUbicacion');
    form.reset();
    document.getElementById('ubId').value = '';
    document.getElementById('modalUbTitulo').textContent = 'Nueva ubicación';

    if (id) {
        document.getElementById('modalUbTitulo').textContent = 'Editar ubicación';
        document.getElementById('ubId').value         = u.id;
        document.getElementById('ubNombre').value     = u.name || '';
        document.getElementById('ubDireccion').value  = u.address || '';
        document.getElementById('ubReferencia').value = u.reference || '';
        document.getElementById('ubContacto').value   = u.contact_name || '';
        document.getElementById('ubTelefono').value   = u.contact_phone || '';
        document.getElementById('ubCorreo').value     = u.contact_email || '';
    }

    document.getElementById('modalUbicacion').classList.remove('hidden');
}

function cerrarModalUbicacion() {
    document.getElementById('modalUbicacion').classList.add('hidden');
}

document.getElementById('formUbicacion').addEventListener('submit', async (e) => {
    e.preventDefault();

    const id = document.getElementById('ubId').value;
    const data = {
        name:          document.getElementById('ubNombre').value.trim(),
        address:       document.getElementById('ubDireccion').value.trim(),
        reference:     document.getElementById('ubReferencia').value.trim(),
        contact_name:  document.getElementById('ubContacto').value.trim(),
        contact_phone: document.getElementById('ubTelefono').value.trim(),
        contact_email: document.getElementById('ubCorreo').value.trim()
    };
    if (id) {
        const actual = ubicacionesCargadas ? ubicaciones.find(u => Number(u.id) === Number(id)) : null;
        if (!actual || ![0, 1, '0', '1'].includes(actual.is_active)) {
            Swal.fire({ icon: 'error', title: 'Actualiza el directorio', text: 'No hay datos confirmados de esta ubicación para guardar los cambios.' });
            return;
        }
        data.id = Number(id);
        data.is_active = Number(actual.is_active);
    }

    try {
        const res = await fetch(API_UB, {
            method: id ? 'PUT' : 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        const result = await res.json();

        if (result.status === 'ok') {
            cerrarModalUbicacion();
            cargarUbicaciones();
            Swal.fire({ icon: 'success', title: result.message, timer: 1500, showConfirmButton: false });
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: result.message });
        }
    } catch (err) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.' });
    }
});

/* ---------- Desactivar / Reactivar ---------- */
function desactivarUbicacion(id) {
    const u = ubicaciones.find(x => Number(x.id) === Number(id));
    if (!u) return;

    document.getElementById('desactivarId').value = u.id;
    document.getElementById('desactivarTexto').textContent =
        `"${u.name}" ya no podrá elegirse en nuevos traslados. Los movimientos anteriores se conservan.`;
    document.getElementById('desactivarError').classList.add('hidden');
    document.getElementById('modalDesactivar').classList.remove('hidden');
}

function cerrarModalDesactivar() {
    document.getElementById('modalDesactivar').classList.add('hidden');
}

async function confirmarDesactivar() {
    const id  = document.getElementById('desactivarId').value;
    const err = document.getElementById('desactivarError');
    err.classList.add('hidden');

    try {
        const res = await fetch(API_UB, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: Number(id), is_active: 0 })
        });
        const texto = await res.text();

        let result;
        try {
            result = JSON.parse(texto);
        } catch (e) {
            console.error('Respuesta del servidor:', texto);
            throw new Error('El servidor devolvió una respuesta no válida.');
        }

        if (result.status === 'ok') {
            cerrarModalDesactivar();
            cargarUbicaciones();
        } else {
            err.textContent = result.message || 'No se pudo desactivar la ubicación.';
            err.classList.remove('hidden');
        }
    } catch (e) {
        err.textContent = e.message;
        err.classList.remove('hidden');
    }
}

async function reactivarUbicacion(id) {
    const u = ubicaciones.find(x => Number(x.id) === Number(id));
    if (!u) return;

    try {
    const res = await fetch(API_UB, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            id: u.id,
            name: u.name,
            address: u.address || '',
            reference: u.reference || '',
            contact_name: u.contact_name || '',
            contact_phone: u.contact_phone || '',
            contact_email: u.contact_email || '',
            is_active: 1
        })
    });
    const result = await res.json();

    if (res.ok && result.status === 'ok') {
        cargarUbicaciones();
    } else {
        Swal.fire({ icon: 'error', title: 'No se pudo reactivar', text: result.message || 'Reintenta la operación.' });
    }
    } catch (error) {
        Swal.fire({ icon: 'error', title: 'No se pudo reactivar', text: 'No se pudo conectar con el servidor. Reintenta la operación.' });
    }
}

cargarUbicaciones();
</script>

<?php require_once '../includes/footer.php'; ?>
