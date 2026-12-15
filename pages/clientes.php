<?php require_once '../includes/header.php'; ?>

<div class="max-w-6xl mx-auto space-y-5">
    <!-- Encabezado Beatcell -->
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">CLIENTES</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Directorio de Clientes</h1>
            <p class="text-xs text-slate-500 mt-0.5">Gestión de datos de contacto y emisión de comprobantes.</p>
        </div>
        <div class="flex gap-2">
            <?php if (currentUserIsAdmin()): ?>
            <button type="button" data-export-clientes="excel" title="Descargar Excel con los clientes filtrados (o todos)"
                class="px-4 py-2.5 bg-white border border-slate-200 text-emerald-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer">
                Excel
            </button>
            <button type="button" data-export-clientes="pdf" title="Imprimir o guardar como PDF los clientes filtrados (o todos)"
                class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer">
                PDF
            </button>
            <?php endif; ?>
            <button onclick="abrirModalCliente()"
                class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
                Nuevo cliente
            </button>
        </div>
    </div>

    <!-- Barra de Filtros Flotante -->
    <div class="bg-white rounded-2xl p-5 border border-slate-100 shadow-xs grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nombre o Apellido</label>
            <input type="text" id="filtroCliNombre" oninput="filtrarClientes()" placeholder="Buscar por nombre..."
                class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">DNI / RUC</label>
            <input type="text" id="filtroCliDni" oninput="filtrarClientes()" placeholder="Buscar por DNI o RUC..."
                class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Teléfono</label>
            <input type="text" id="filtroCliTel" oninput="filtrarClientes()" placeholder="Buscar por teléfono..."
                class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
    </div>

    <!-- Tarjetas de Conteo Resumen -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">CLIENTES REGISTRADOS</span>
            <h3 id="resumenCliTotal" class="text-3xl font-extrabold text-slate-900 mt-1">0</h3>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">EN ESTA PÁGINA</span>
            <h3 id="resumenCliPagina" class="text-3xl font-extrabold text-indigo-600 mt-1">0</h3>
            <p class="text-[11px] text-slate-400 mt-0.5">Total global en la primera tarjeta</p>
        </div>
    </div>

    <!-- Tabla Blanca Limpia -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden">
        <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                <tr>
                    <th class="p-4">DNI / RUC</th>
                    <th class="p-4">Cliente</th>
                    <th class="p-4">Teléfono</th>
                    <th class="p-4 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody id="listaClientes" class="divide-y divide-slate-100 text-slate-700">
                <tr>
                    <td colspan="4" class="py-12 text-center text-slate-400">Cargando directorio de clientes...</td>
                </tr>
            </tbody>
        </table>

        <!-- Paginación Inferior Beatcell -->
        <div
            class="p-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center text-[11px] text-slate-500 gap-2">
            <span id="infoPaginacionClientes">Mostrando 0 de 0</span>
            <div class="flex items-center gap-1 font-semibold">
                <button
                    class="px-2.5 py-1 rounded border border-slate-200 text-slate-400 cursor-not-allowed">Anterior</button>
                <span class="px-2 py-1 text-slate-700">Página 1/1</span>
                <button
                    class="px-2.5 py-1 rounded border border-slate-200 text-slate-400 cursor-not-allowed">Siguiente</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal para Crear Cliente con Consulta RENIEC -->
<div id="modalCliente"
    class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-100">
        <div class="flex justify-between items-center pb-2 border-b border-slate-100 mb-4">
            <h3 class="text-base font-bold text-slate-900">Registrar Nuevo Cliente</h3>
            <button type="button" onclick="cerrarModalCliente()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <form id="formCrearCliente" class="space-y-4">
            <div>
                <!-- Soporte para DNI (8) o RUC (11) -->
                <label class="block text-xs font-semibold text-slate-600 mb-1">DNI / RUC *</label>
                <div class="flex gap-2">
                    <input type="text" id="cliDni" maxlength="11" inputmode="numeric"
                        class="flex-1 p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500"
                        placeholder="8 dígitos (DNI) o 11 (RUC)" required>
                    <button type="button" id="btnBuscarDni" onclick="consultarDniReniec()"
                        class="px-3.5 py-2.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 border border-indigo-200 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-colors cursor-pointer"
                        title="Buscar en RENIEC">
                        <i data-lucide="search" class="w-4 h-4"></i>
                        <span id="btnBuscarDniText">RENIEC</span>
                    </button>
                </div>
                <p id="dniFeedback" class="text-[10px] text-slate-400 mt-1 hidden"></p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label id="labelCliNombre" class="block text-xs font-semibold text-slate-600 mb-1">Nombres *</label>
                    <input type="text" id="cliNombre"
                        class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500"
                        placeholder="Nombres" required>
                </div>
                <div id="wrapperCliApellido">
                    <label id="labelCliApellido" class="block text-xs font-semibold text-slate-600 mb-1">Apellidos
                        *</label>
                    <input type="text" id="cliApellido"
                        class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500"
                        placeholder="Apellidos" required>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Teléfono</label>
                <input type="text" id="cliTelefono" maxlength="9" inputmode="numeric"
                    class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500"
                    placeholder="Ej. 987654321 (Opcional)">
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
                <button type="button" onclick="cerrarModalCliente()"
                    class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" id="btnSubmitCrearCliente"
                    class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold transition-colors cursor-pointer">Guardar</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal para editar cliente -->
<div id="modalEditarCliente"
    class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-100">
        <div class="flex justify-between items-center pb-2 border-b border-slate-100 mb-4">
            <h3 class="text-base font-bold text-slate-900">Editar Cliente</h3>
            <button type="button" onclick="cerrarModalEditarCliente()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <form id="formEditarCliente" class="space-y-4">
            <input type="hidden" id="editCliId">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">DNI / RUC *</label>
                <input type="text" id="editCliDni" maxlength="11" inputmode="numeric"
                    class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500"
                    placeholder="Ingrese documento" required>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label id="labelEditCliNombre" class="block text-xs font-semibold text-slate-600 mb-1">Nombres
                        *</label>
                    <input type="text" id="editCliNombre"
                        class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500"
                        placeholder="Nombres" required>
                </div>
                <div id="wrapperEditCliApellido">
                    <label id="labelEditCliApellido" class="block text-xs font-semibold text-slate-600 mb-1">Apellidos
                        *</label>
                    <input type="text" id="editCliApellido"
                        class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500"
                        placeholder="Apellidos" required>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Teléfono</label>
                <input type="text" id="editCliTelefono" maxlength="9" inputmode="numeric"
                    class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500"
                    placeholder="Ej. 987654321 (Opcional)">
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
                <button type="button" onclick="cerrarModalEditarCliente()"
                    class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" id="btnSubmitEditarCliente"
                    class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold transition-colors cursor-pointer">Guardar
                    Cambios</button>
            </div>
        </form>
    </div>
</div>

<script>
    // ============================================================
    // VALIDADOR OFICIAL DE RUC SUNAT (Módulo 11)
    // ============================================================
    function validarRucSunat(ruc) {
        if (!/^\d{11}$/.test(ruc)) return false;

        // Prefijos válidos en Perú (10: persona con negocio, 15/16/17: especiales, 20: jurídica)
        const prefijosValidos = ['10', '15', '16', '17', '20'];
        if (!prefijosValidos.includes(ruc.substring(0, 2))) return false;

        const factores = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        let suma = 0;

        for (let i = 0; i < 10; i++) {
            suma += parseInt(ruc.charAt(i), 10) * factores[i];
        }

        const residuo = suma % 11;
        let digitoEsperado = 11 - residuo;

        if (digitoEsperado === 10) digitoEsperado = 0;
        else if (digitoEsperado === 11) digitoEsperado = 1;

        return digitoEsperado === parseInt(ruc.charAt(10), 10);
    }

    let listaCompletaClientes = [];

    // ============================================================
    // HELPERS DE UI: Modo DNI vs RUC (aplicable a crear y editar)
    // ============================================================
    function aplicarModoDocumento(prefix, valorDocumento) {
        // prefix = 'cli' (crear)  |  'editCli' (editar)
        const esRuc = String(valorDocumento || '').trim().length === 11;

        const labelNombre = document.getElementById(prefix === 'cli' ? 'labelCliNombre' : 'labelEditCliNombre');
        const wrapperApell = document.getElementById(prefix === 'cli' ? 'wrapperCliApellido' : 'wrapperEditCliApellido');
        const inputApellido = document.getElementById(prefix === 'cli' ? 'cliApellido' : 'editCliApellido');
        const inputNombre = document.getElementById(prefix === 'cli' ? 'cliNombre' : 'editCliNombre');

        if (esRuc) {
            // Modo RUC (Persona Jurídica / Empresa)
            if (labelNombre) labelNombre.textContent = 'Razón Social *';
            if (wrapperApell) wrapperApell.classList.add('hidden');
            if (inputNombre) inputNombre.placeholder = 'Razón Social';
            if (inputApellido) {
                inputApellido.required = false;
                inputApellido.value = '-';
            }
        } else {
            // Modo DNI (Persona Natural)
            if (labelNombre) labelNombre.textContent = 'Nombres *';
            if (wrapperApell) wrapperApell.classList.remove('hidden');
            if (inputNombre) inputNombre.placeholder = 'Nombres';
            if (inputApellido) {
                inputApellido.required = true;
                if (inputApellido.value === '-') inputApellido.value = '';
            }
        }
    }

    // ============================================================
    // Detección dinámica DNI vs RUC en el modal de CREAR
    // ============================================================
    const inputDniCrear = document.getElementById('cliDni');
    const btnReniec = document.getElementById('btnBuscarDni');

    inputDniCrear.setAttribute('maxlength', '11');
    inputDniCrear.addEventListener('input', () => {
        const val = inputDniCrear.value.trim();

        // Adaptar UI según DNI (8) / RUC (11)
        aplicarModoDocumento('cli', val);

        // Deshabilitar RENIEC si es RUC (11 dígitos)
        if (val.length === 11) {
            btnReniec.disabled = true;
            btnReniec.classList.add('opacity-50', 'cursor-not-allowed');
            btnReniec.title = 'Consulta RENIEC disponible solo para DNI (8 dígitos)';
        } else {
            btnReniec.disabled = false;
            btnReniec.classList.remove('opacity-50', 'cursor-not-allowed');
            btnReniec.title = 'Buscar en RENIEC';
        }

        // Limpieza de datos al cambiar el documento (comportamiento previo)
        document.getElementById('cliNombre').value = '';
        if (val.length !== 11) {
            document.getElementById('cliApellido').value = '';
        }
        document.getElementById('cliTelefono').value = '';

        const feedback = document.getElementById('dniFeedback');
        feedback.textContent = '';
        feedback.classList.add('hidden');
    });

    // ============================================================
    // Detección dinámica DNI vs RUC en el modal de EDITAR
    // ============================================================
    const inputDniEditar = document.getElementById('editCliDni');
    inputDniEditar.addEventListener('input', () => {
        aplicarModoDocumento('editCli', inputDniEditar.value.trim());
    });

    // ============================================================
    // CARGA INICIAL
    // ============================================================
    async function cargarClientes() {
        try {
            const res = await fetch('../api/clientes.php');
            const json = await res.json();
            listaCompletaClientes = json.data || [];
            document.getElementById('resumenCliTotal').textContent = listaCompletaClientes.length;
            document.getElementById('resumenCliPagina').textContent = listaCompletaClientes.length;
            document.getElementById('infoPaginacionClientes').textContent = `Mostrando 1-${listaCompletaClientes.length} de ${listaCompletaClientes.length}`;
            renderizarTablaClientes(listaCompletaClientes);
        } catch (e) {
            document.getElementById('listaClientes').innerHTML = `<tr><td colspan="4" class="p-6 text-center text-rose-500">Error al cargar clientes.</td></tr>`;
        }
    }

    // ============================================================
    // TABLA: Proteger al cliente comodín '00000000'
    // ============================================================
    function renderizarTablaClientes(datos) {
        const tbody = document.getElementById('listaClientes');
        if (datos.length === 0) {
            tbody.innerHTML = `<tr><td colspan="4" class="py-12 text-center text-slate-400">No se encontraron clientes coincidentes.</td></tr>`;
            return;
        }

        tbody.innerHTML = datos.map(c => {
            // Proteger al cliente genérico por DNI '00000000' o nombre 'Público en General'
            const dniLimpio = String(c.dni ?? '').trim();
            const nombreLimpio = String(c.full_name ?? '').trim().toLowerCase();
            const esGenerico = dniLimpio === '00000000' || nombreLimpio === 'público en general' || nombreLimpio === 'publico en general';

            const botonesAccion = esGenerico
                ? `<span class="text-[10px] text-slate-400 font-semibold px-2 select-none" title="Cliente protegido del sistema">Bloqueado por sistema 🔒</span>`
                : `<button onclick="editarClienteAviso(${c.id})" class="px-2 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg cursor-pointer">Editar</button>
                   <button onclick="eliminarCliente(${c.id})" class="px-2 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg cursor-pointer">Eliminar</button>`;

            return `
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="p-4 font-mono font-medium text-slate-500">${escapeHtml(c.dni)}</td>
                    <td class="p-4 font-bold text-slate-900">${escapeHtml(c.full_name)}</td>
                    <td class="p-4 text-slate-500">${escapeHtml(c.phone || '—')}</td>
                    <td class="p-4 text-right space-x-1 whitespace-nowrap">
                        <button onclick="verHistorialCliente(${c.id})" class="px-2 py-1 text-[11px] font-semibold text-slate-600 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer">Ver</button>
                        ${botonesAccion}
                    </td>
                </tr>
            `;
        }).join('');

        if (window.lucide) {
            lucide.createIcons();
        }
    }

    function filtrarClientes() {
        const nombre = document.getElementById('filtroCliNombre').value.toLowerCase().trim();
        const dni = document.getElementById('filtroCliDni').value.trim();
        const tel = document.getElementById('filtroCliTel').value.trim();

        const filtrados = listaCompletaClientes.filter(c => {
            const cNom = (c.full_name || '').toLowerCase().includes(nombre);
            const cDni = (c.dni || '').includes(dni);
            const cTel = (c.phone || '').includes(tel);
            return cNom && cDni && cTel;
        });

        document.getElementById('resumenCliPagina').textContent = filtrados.length;
        document.getElementById('infoPaginacionClientes').textContent = `Mostrando 1-${filtrados.length} de ${filtrados.length}`;
        renderizarTablaClientes(filtrados);
    }

    // ============================================================
    // MODAL CREAR: abrir / cerrar
    // ============================================================
    function abrirModalCliente() {
        document.getElementById('modalCliente').classList.remove('hidden');
        document.getElementById('cliDni').focus();
        if (window.lucide) lucide.createIcons();
    }

    function cerrarModalCliente() {
        document.getElementById('modalCliente').classList.add('hidden');
        document.getElementById('formCrearCliente').reset();
        document.getElementById('dniFeedback').classList.add('hidden');

        // Restaurar estado visual por defecto (modo DNI)
        aplicarModoDocumento('cli', '');
        if (btnReniec) {
            btnReniec.disabled = false;
            btnReniec.classList.remove('opacity-50', 'cursor-not-allowed');
            btnReniec.title = 'Buscar en RENIEC';
        }
    }

    // ----------------------------------------------------
    // CONSULTA ASÍNCRONA RENIEC (Decolecta)
    // ----------------------------------------------------
    async function consultarDniReniec() {
        const dniInput = document.getElementById('cliDni');
        const dni = dniInput.value.trim();

        const btnText = document.getElementById('btnBuscarDniText');
        const feedback = document.getElementById('dniFeedback');

        const inputNom = document.getElementById('cliNombre');
        const inputApe = document.getElementById('cliApellido');
        const inputTel = document.getElementById('cliTelefono');

        // Nunca conservar datos pertenecientes a una consulta anterior.
        inputNom.value = '';
        inputApe.value = '';
        inputTel.value = '';

        if (!/^\d{8}$/.test(dni)) {
            feedback.className = 'text-[10px] text-rose-500 font-semibold mt-1 block';
            feedback.textContent = 'El DNI debe tener exactamente 8 números.';

            Swal.fire({
                icon: 'warning',
                title: 'DNI Inválido',
                text: 'La consulta RENIEC solo funciona con DNI de 8 dígitos.',
                timer: 1500,
                showConfirmButton: false
            });

            dniInput.focus();
            return;
        }

        try {
            btnText.textContent = 'Buscando...';

            feedback.className = 'text-[10px] text-indigo-500 mt-1 block';
            feedback.textContent = 'Consultando en RENIEC...';

            const res = await fetch(`../api/reniec.php?dni=${encodeURIComponent(dni)}`);
            const json = await res.json();

            // Si el usuario cambió el DNI mientras esperaba la respuesta,
            // ignoramos la respuesta anterior.
            if (dniInput.value.trim() !== dni) return;

            if (json.status === 'ok' && json.data) {
                const data = json.data;

                const nombres = data.nombres || '';
                const apellidos = [
                    data.apellido_paterno,
                    data.apellido_materno
                ].filter(Boolean).join(' ');

                if (nombres || apellidos) {
                    inputNom.value = nombres;
                    inputApe.value = apellidos;
                } else if (data.nombre_completo) {
                    const partes = data.nombre_completo.trim().split(/\s+/);

                    if (partes.length >= 2) {
                        inputNom.value = partes.slice(0, -2).join(' ') || partes[0];
                        inputApe.value = partes.slice(-2).join(' ') || partes.slice(1).join(' ');
                    } else {
                        inputNom.value = data.nombre_completo;
                        inputApe.value = '';
                    }
                }

                if (json.source === 'local' && data.phone) {
                    inputTel.value = data.phone;
                }

                feedback.className = 'text-[10px] text-emerald-600 font-semibold mt-1 block';
                feedback.textContent = json.source === 'local'
                    ? '✓ Cliente encontrado en la base de datos local.'
                    : '✓ Datos obtenidos correctamente de RENIEC.';

                inputTel.focus();

            } else {
                inputNom.value = '';
                inputApe.value = '';
                inputTel.value = '';

                feedback.className = 'text-[10px] text-rose-500 font-semibold mt-1 block';
                feedback.textContent = json.message || 'No se encontraron datos en RENIEC.';

                inputNom.focus();
            }

        } catch (err) {
            inputNom.value = '';
            inputApe.value = '';
            inputTel.value = '';

            feedback.className = 'text-[10px] text-rose-500 font-semibold mt-1 block';
            feedback.textContent = 'Error al conectar con el servicio RENIEC.';

        } finally {
            btnText.textContent = 'RENIEC';
        }
    }

    // Listener para disparar la consulta al presionar Enter en el input DNI
    document.getElementById('cliDni').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            // Solo consultar RENIEC si tiene 8 dígitos
            if (/^\d{8}$/.test(e.target.value.trim())) {
                consultarDniReniec();
            }
        }
    });

    // ============================================================
    // HISTORIAL DE REPARACIONES
    // ============================================================
    async function verHistorialCliente(id, nombreParam) {
        const clienteMem = (typeof listaCompletaClientes !== 'undefined' ? listaCompletaClientes : []).find(x => Number(x.id) === Number(id));
        const nombre = nombreParam || (clienteMem ? clienteMem.full_name : 'Cliente');
        Swal.fire({
            title: 'Cargando historial...',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });
        try {
            const response = await fetch(
                `../api/clientes.php?action=historial&client_id=${id}`
            );
            const resultado = await response.json();
            if (!response.ok || resultado.status !== 'ok') {
                throw new Error(resultado.message || 'Error al obtener historial.');
            }
            const historial = resultado.data || [];

            if (historial.length === 0) {
                Swal.fire({
                    icon: 'info',
                    title: nombre,
                    text: 'Este cliente aún no tiene reparaciones registradas.',
                    confirmButtonText: 'Cerrar'
                });
                return;
            }
            const filas = historial.map(r => `
            <tr>
            <td>${escapeHtml(r.repair_code || '-')}</td>
            <td>${escapeHtml(r.device_type || '-')}</td>
            <td>${escapeHtml(r.device_description || '-')}</td>
            <td>${escapeHtml(r.status || '-')}</td>
            <td>${formatCurrency(r.total_amount)}</td>
            <td>${escapeHtml(r.created_at || '-')}</td>
            </tr>
        `).join('');

            Swal.fire({
                title: `Historial de Reparaciones de ${escapeHtml(nombre)}`,
                width: '800px',
                html: `
                <div style="max-height:400px; overflow-y:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:12px;">
                    <thead style="background-color:#f3f4f6; font-weight:bold;">
                        <tr>
                            <th style="padding:8px; border:1px solid #e5e7eb;">Código</th>
                            <th style="padding:8px; border:1px solid #e5e7eb;">Equipo</th>
                            <th style="padding:8px; border:1px solid #e5e7eb;">Descripción</th>
                            <th style="padding:8px; border:1px solid #e5e7eb;">Estado</th>
                            <th style="padding:8px; border:1px solid #e5e7eb;">Total</th>
                            <th style="padding:8px; border:1px solid #e5e7eb;">Fecha</th>
                        </tr>
                    </thead>
                    <tbody>${filas}</tbody>
                </table>
                </div>
            `,
                confirmButtonText: 'Cerrar'
            });
        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: error.message || 'Ocurrió un error al obtener el historial.',
            });
        }
    }

    // ============================================================
    // CREAR CLIENTE  (orden: reset estado → cerrar → alerta → recargar)
    // ============================================================
    document.getElementById('formCrearCliente').addEventListener('submit', async function (e) {
        e.preventDefault();

        const dni = document.getElementById('cliDni').value.trim();
        const firstName = document.getElementById('cliNombre').value.trim();
        let lastName = document.getElementById('cliApellido').value.trim();
        const phone = document.getElementById('cliTelefono').value.trim();

        const esDni = /^\d{8}$/.test(dni);
        const esRuc = /^\d{11}$/.test(dni);

        // Validación de documento
        if (!esDni && !esRuc) {
            Swal.fire({
                icon: 'warning',
                title: 'Documento inválido',
                text: 'El documento debe ser un DNI (8 dígitos) o un RUC (11 dígitos).'
            });
            return;
        }

        // ✅ Validación matemática de RUC (SUNAT Módulo 11)
        if (esRuc && !validarRucSunat(dni)) {
            Swal.fire({
                icon: 'warning',
                title: 'RUC inválido',
                text: 'El RUC ingresado no es válido según SUNAT (dígito verificador incorrecto).'
            });
            return;
        }

        // Normalizar apellido en modo RUC
        if (esRuc) {
            if (!lastName || lastName === '-') lastName = '-';
        }

        // Validación de nombres / razón social
        if (!firstName) {
            Swal.fire({
                icon: 'warning',
                title: 'Datos incompletos',
                text: esRuc ? 'Ingresa la Razón Social.' : 'Ingresa los nombres.'
            });
            return;
        }

        // Validación de apellidos solo para DNI
        if (esDni && !lastName) {
            Swal.fire({
                icon: 'warning',
                title: 'Datos incompletos',
                text: 'Ingresa los apellidos del cliente.'
            });
            return;
        }

        // Validar teléfono
        if (phone !== '' && !/^\d{9}$/.test(phone)) {
            Swal.fire({
                icon: 'warning',
                title: 'Teléfono inválido',
                text: 'El teléfono debe tener 9 dígitos.'
            });
            return;
        }

        const btnSubmit = document.getElementById('btnSubmitCrearCliente') || e.target.querySelector('button[type="submit"]');
        setButtonLoading(btnSubmit, true, 'Guardando...');

        try {
            const response = await fetch('../api/clientes.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    dni: dni,
                    first_name: firstName,
                    last_name: lastName,
                    phone: phone
                })
            });

            const resultado = await response.json();

            if (!response.ok || resultado.status !== 'ok') {
                throw new Error(resultado.message || 'No se pudo registrar el cliente.');
            }

            // 1) Restaurar botón y cerrar modal ANTES de la alerta
            setButtonLoading(btnSubmit, false);
            cerrarModalCliente();

            // 2) Alerta de éxito
            await Swal.fire({
                icon: 'success',
                title: 'Cliente registrado',
                text: resultado.message || 'El cliente se guardó correctamente.',
                confirmButtonText: 'Aceptar'
            });

            // 3) Recargar tabla
            await cargarClientes();

        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: 'Error al registrar',
                text: error.message || 'Ocurrió un error al guardar el cliente.'
            });
        } finally {
            setButtonLoading(btnSubmit, false);
        }
    });

    // ============================================================
    // EDITAR: abrir / cerrar
    // ============================================================
    function editarClienteAviso(id) {
        const cliente = listaCompletaClientes.find(c => Number(c.id) === Number(id));
        if (!cliente) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'Cliente no encontrado.' });
            return;
        }

        document.getElementById('editCliId').value = cliente.id;
        document.getElementById('editCliDni').value = cliente.dni;
        document.getElementById('editCliNombre').value = cliente.first_name;
        document.getElementById('editCliApellido').value = cliente.last_name;
        document.getElementById('editCliTelefono').value = cliente.phone;

        // Adaptar UI según el documento cargado
        aplicarModoDocumento('editCli', cliente.dni);

        document.getElementById('modalEditarCliente').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function cerrarModalEditarCliente() {
        document.getElementById('modalEditarCliente').classList.add('hidden');
        document.getElementById('formEditarCliente').reset();
        // Restaurar modo DNI por defecto
        aplicarModoDocumento('editCli', '');
    }

    // ============================================================
    // EDITAR CLIENTE
    // ============================================================
    document.getElementById('formEditarCliente').addEventListener('submit', async function (e) {
        e.preventDefault();

        const id = document.getElementById('editCliId').value;
        const dni = document.getElementById('editCliDni').value.trim();
        const firstName = document.getElementById('editCliNombre').value.trim();
        let lastName = document.getElementById('editCliApellido').value.trim();
        const phone = document.getElementById('editCliTelefono').value.trim();

        const esDni = /^\d{8}$/.test(dni);
        const esRuc = /^\d{11}$/.test(dni);

        // Validación de documento
        if (!esDni && !esRuc) {
            Swal.fire({
                icon: 'warning',
                title: 'Documento inválido',
                text: 'El documento debe ser un DNI (8 dígitos) o un RUC (11 dígitos).'
            });
            return;
        }

        // ✅ Validación matemática de RUC (SUNAT Módulo 11)
        if (esRuc && !validarRucSunat(dni)) {
            Swal.fire({
                icon: 'warning',
                title: 'RUC inválido',
                text: 'El RUC ingresado no es válido según SUNAT (dígito verificador incorrecto).'
            });
            return;
        }

        // Normalizar apellido en modo RUC
        if (esRuc) {
            if (!lastName || lastName === '-') lastName = '-';
        }

        // Validación de nombres / razón social
        if (!firstName) {
            Swal.fire({
                icon: 'warning',
                title: 'Datos incompletos',
                text: esRuc ? 'Ingresa la Razón Social.' : 'Ingresa los nombres.'
            });
            return;
        }

        // Validación de apellidos solo para DNI
        if (esDni && !lastName) {
            Swal.fire({
                icon: 'warning',
                title: 'Datos incompletos',
                text: 'Ingresa los apellidos del cliente.'
            });
            return;
        }

        // Validar teléfono
        if (phone !== '' && !/^\d{9}$/.test(phone)) {
            Swal.fire({
                icon: 'warning',
                title: 'Teléfono inválido',
                text: 'El teléfono debe tener 9 dígitos.'
            });
            return;
        }

        const btnSubmit = document.getElementById('btnSubmitEditarCliente') || e.target.querySelector('button[type="submit"]');
        setButtonLoading(btnSubmit, true, 'Guardando cambios...');

        try {
            const response = await fetch('../api/clientes.php', {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id: id,
                    dni: dni,
                    first_name: firstName,
                    last_name: lastName,
                    phone: phone
                })
            });
            const resultado = await response.json();
            if (!response.ok || resultado.status !== 'ok') {
                throw new Error(resultado.message || 'Error al actualizar cliente.');
            }

            setButtonLoading(btnSubmit, false);
            cerrarModalEditarCliente();

            await Swal.fire({
                icon: 'success',
                title: 'Cliente actualizado',
                text: resultado.message || 'El cliente ha sido actualizado correctamente.',
                confirmButtonText: 'Aceptar'
            });

            await cargarClientes();
        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: error.message || 'Ocurrió un error al actualizar el cliente.',
            });
        } finally {
            setButtonLoading(btnSubmit, false);
        }
    });

    // ============================================================
    // ELIMINAR CLIENTE
    // ============================================================
    async function eliminarCliente(id) {
        const confirm = await Swal.fire({
            title: '¿Eliminar cliente?',
            text: 'Se dará de baja en el directorio',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, borrar',
            cancelButtonText: 'Cancelar'
        });

        if (confirm.isConfirmed) {
            try {
                const res = await fetch(`../api/clientes.php?id=${id}`, { method: 'DELETE' });
                const result = await res.json();
                if (!res.ok || result.status !== 'ok') {
                    throw new Error(result.message || 'No se pudo eliminar el cliente.');
                }
                await cargarClientes();
                Swal.fire({ icon: 'success', title: 'Eliminado', timer: 1200, showConfirmButton: false });
            } catch (error) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error al eliminar',
                    text: error.message || 'Ocurrió un error al eliminar el cliente.'
                });
            }
        }
    }

    cargarClientes();
</script>

<?php if (currentUserIsAdmin()): ?>
<script src="../assets/js/clientes-export.js?v=20261201"></script>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>