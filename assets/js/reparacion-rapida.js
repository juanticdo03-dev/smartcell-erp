/**
 * assets/js/reparacion-rapida.js — "Reparación rápida" en pages/reparaciones.php
 *
 * Modal corto para recibir un equipo en pocos segundos:
 *   cliente (buscar por DNI/celular, registrar uno nuevo o usar el genérico),
 *   tipo, modelo, falla, total y adelanto.
 * Guarda con el mismo POST de api/reparaciones.php que el modal completo
 * (FormData + X-CSRF-Token que añade app.js), ofrece el ticket y refresca la lista.
 *
 * La página solo necesita un botón con [data-reparacion-rapida] y este script:
 * el modal se construye aquí para no tocar el resto de reparaciones.php.
 */
(function () {
    'use strict';

    const API_REPARACIONES = '../api/reparaciones.php';
    const API_BUSCAR = '../api/clientes_buscar.php';
    const API_CLIENTES = '../api/clientes.php';
    const API_MODELOS = '../api/catalogo_equipos.php?resource=modelos&activos=1';
    const API_TECNICOS = '../api/tecnicos.php';
    const DNI_GENERICO = '00000000';

    let modal = null;
    let clienteSel = null;      // { id, dni, full_name, phone }
    let buscarTimer = null;
    let buscarReq = 0;
    let guardando = false;
    let modelosCargados = false;
    let tecnicosCargados = false;

    const esc = v => (window.escapeHtml ? window.escapeHtml(String(v ?? '')) : String(v ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;'));
    const money = n => (window.formatCurrency ? window.formatCurrency(n) : 'S/ ' + Number(n).toFixed(2));
    const q = sel => modal.querySelector(sel);

    const INPUT = 'w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none focus:ring-2 focus:ring-indigo-500';
    const LABEL = 'block text-xs font-semibold text-slate-600 mb-1';

    function construirModal() {
        if (modal) return modal;
        modal = document.createElement('div');
        modal.id = 'modalReparacionRapida';
        modal.className = 'fixed inset-0 bg-slate-900/40 backdrop-blur-xs items-center justify-center z-50 p-4';
        modal.style.display = 'none';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'rrTitulo');
        modal.innerHTML = `
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-slate-100 max-h-[92vh] overflow-y-auto">
                <div class="flex justify-between items-center pb-3 border-b border-slate-100 mb-4">
                    <div>
                        <h3 id="rrTitulo" class="text-base font-bold text-slate-900">Reparación rápida</h3>
                        <p class="text-xs text-slate-400">Solo lo necesario para recibir el equipo. Lo demás se completa después.</p>
                    </div>
                    <button type="button" data-rr-cerrar class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
                </div>

                <form id="rrForm" class="space-y-4" novalidate>
                    <!-- Cliente -->
                    <div>
                        <label for="rrBuscar" class="${LABEL}">Cliente * <span class="font-normal text-slate-400">(DNI/RUC, celular o nombre)</span></label>
                        <div id="rrClienteElegido" class="items-center justify-between gap-2 p-2.5 border border-emerald-200 bg-emerald-50 rounded-xl text-xs" style="display:none">
                            <span id="rrClienteTexto" class="font-semibold text-emerald-800"></span>
                            <button type="button" id="rrCambiarCliente" class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer">Cambiar</button>
                        </div>
                        <div id="rrClienteBusqueda">
                            <div class="flex gap-2">
                                <input type="text" id="rrBuscar" autocomplete="off" maxlength="60" class="${INPUT} flex-1" placeholder="Ej. 45678912 o 987654321">
                                <button type="button" id="rrGenerico" class="shrink-0 px-3 py-2.5 border border-slate-200 text-slate-600 rounded-xl text-[11px] font-bold hover:bg-slate-50 cursor-pointer" title="Usar Público en General">Público en general</button>
                            </div>
                            <div id="rrResultados" class="mt-1 border border-slate-200 rounded-xl divide-y divide-slate-100 bg-white max-h-48 overflow-y-auto" style="display:none"></div>
                            <p id="rrBuscarMsg" class="text-[11px] text-slate-400 mt-1 min-h-[1rem]"></p>

                            <!-- Registro mini de cliente nuevo -->
                            <div id="rrNuevo" class="p-3 bg-slate-50 border border-slate-200 rounded-xl space-y-2" style="display:none">
                                <p class="text-[11px] font-bold text-slate-700">Registrar cliente nuevo</p>
                                <div class="grid grid-cols-2 gap-2">
                                    <input type="text" id="rrNuevoDni" maxlength="11" inputmode="numeric" class="${INPUT}" placeholder="DNI (8) o RUC (11) *">
                                    <input type="text" id="rrNuevoTel" maxlength="9" inputmode="numeric" class="${INPUT}" placeholder="Celular (9 dígitos)">
                                    <input type="text" id="rrNuevoNombre" maxlength="120" class="${INPUT}" placeholder="Nombres / Razón social *">
                                    <input type="text" id="rrNuevoApellido" maxlength="120" class="${INPUT}" placeholder="Apellidos *">
                                </div>
                                <div class="flex justify-end">
                                    <button type="button" id="rrNuevoGuardar" class="px-3 py-2 bg-slate-900 hover:bg-slate-700 text-white rounded-xl text-[11px] font-bold cursor-pointer">Registrar y usar</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Equipo y técnico -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="rrTipo" class="${LABEL}">Tipo</label>
                            <select id="rrTipo" class="${INPUT}">
                                <option value="Celular">Celular</option>
                                <option value="Tablet">Tablet</option>
                                <option value="Laptop">Laptop</option>
                                <option value="Computadora">Computadora</option>
                                <option value="Otros">Otros</option>
                            </select>
                        </div>
                        <div>
                            <label for="rrTecnico" class="${LABEL}">Técnico <span class="font-normal text-slate-400">(opcional)</span></label>
                            <select id="rrTecnico" class="${INPUT}">
                                <option value="">Sin asignar</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="rrModelo" class="${LABEL}">Modelo *</label>
                        <input type="text" id="rrModelo" list="rrModelosLista" maxlength="150" autocomplete="off" class="${INPUT}" placeholder="Ej. Samsung A15">
                        <datalist id="rrModelosLista"></datalist>
                    </div>

                    <div>
                        <label for="rrFalla" class="${LABEL}">Falla *</label>
                        <textarea id="rrFalla" rows="2" maxlength="1000" class="${INPUT}" placeholder="Ej. Pantalla rota, no da imagen"></textarea>
                    </div>

                    <!-- Bloqueo: se guarda aparte (device_lock); el ticket del cliente solo muestra "Registrado" -->
                    <div>
                        <label for="rrBloqueoTipo" class="${LABEL}">Bloqueo <span class="font-normal text-slate-400">(opcional; no lo escribas en la falla)</span></label>
                        <div class="flex gap-2">
                            <select id="rrBloqueoTipo" class="${INPUT} shrink-0" style="width:42%">
                                <option value="">Sin bloqueo</option>
                                <option value="PIN">PIN</option>
                                <option value="Patrón">Patrón</option>
                                <option value="Clave">Contraseña</option>
                            </select>
                            <input type="text" id="rrBloqueoValor" maxlength="100" autocomplete="off" disabled class="${INPUT} flex-1 min-w-0" placeholder="No necesita clave">
                        </div>
                        <!-- Patrón: se tocan los puntos en orden (1 arriba a la izquierda ... 9 abajo a la derecha) -->
                        <div id="rrBloqueoAyuda" class="items-center gap-3 mt-2" style="display:none">
                            <div id="rrPatronPuntos" style="display:grid;grid-template-columns:repeat(3,34px);gap:8px;"></div>
                            <div class="text-[10px] text-slate-400 leading-relaxed">
                                Toca los puntos en el orden del patrón<br>(o escríbelos: 1-5-9-6).<br>
                                <button type="button" id="rrPatronBorrar" class="mt-1 px-2 py-1 border border-slate-200 rounded-lg text-[10px] font-bold cursor-pointer">Borrar</button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3 items-end">
                        <div>
                            <label for="rrTotal" class="${LABEL}">Total (S/)</label>
                            <input type="number" id="rrTotal" min="0" step="0.01" inputmode="decimal" class="${INPUT}" placeholder="0.00">
                        </div>
                        <div>
                            <label for="rrAdelanto" class="${LABEL}">Adelanto (S/)</label>
                            <input type="number" id="rrAdelanto" min="0" step="0.01" inputmode="decimal" class="${INPUT}" placeholder="0.00">
                        </div>
                        <div class="pb-2.5 text-xs">
                            <span class="block text-slate-500">Saldo</span>
                            <span id="rrSaldo" class="font-extrabold text-slate-900">S/ 0.00</span>
                        </div>
                    </div>
                    <p id="rrError" class="text-[11px] text-rose-600 font-semibold min-h-[1rem]" role="alert"></p>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" data-rr-cerrar class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                        <button type="submit" id="rrGuardar" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold cursor-pointer">Registrar reparación</button>
                    </div>
                </form>
            </div>`;
        // Dentro de .app-main para que reciba el mismo tema (claro u oscuro) que el resto de la página
        (document.querySelector('.app-main') || document.body).appendChild(modal);

        modal.addEventListener('click', ev => {
            if (ev.target === modal || ev.target.closest('[data-rr-cerrar]')) cerrar();
        });
        modal.addEventListener('keydown', ev => {
            if (ev.key === 'Escape' && !(window.Swal && Swal.isVisible())) cerrar();
        });
        q('#rrBuscar').addEventListener('input', () => programarBusqueda());
        q('#rrBuscar').addEventListener('keydown', ev => {
            if (ev.key !== 'Enter') return;
            ev.preventDefault();
            const primero = q('#rrResultados [data-rr-cliente]');
            if (primero) primero.click(); else buscarAhora();
        });
        q('#rrResultados').addEventListener('click', ev => {
            const item = ev.target.closest('[data-rr-cliente]');
            if (item) elegirCliente(JSON.parse(item.dataset.rrCliente));
        });
        q('#rrGenerico').addEventListener('click', usarGenerico);
        q('#rrCambiarCliente').addEventListener('click', () => quitarCliente(true));
        q('#rrNuevoGuardar').addEventListener('click', registrarClienteNuevo);
        q('#rrTipo').addEventListener('change', alCambiarTipo);
        q('#rrBloqueoTipo').addEventListener('change', cambiarTipoBloqueo);
        q('#rrBloqueoValor').addEventListener('input', () => {
            const tipo = q('#rrBloqueoTipo').value;
            if (tipo === 'PIN') {
                const campo = q('#rrBloqueoValor');
                campo.value = campo.value.replace(/\D/g, '').slice(0, 16); // solo números
            }
            if (tipo === 'Patrón') dibujarPatron();
        });
        q('#rrPatronBorrar').addEventListener('click', () => {
            q('#rrBloqueoValor').value = '';
            dibujarPatron();
        });
        q('#rrTotal').addEventListener('input', pintarSaldo);
        q('#rrAdelanto').addEventListener('input', pintarSaldo);
        q('#rrForm').addEventListener('submit', guardar);
        return modal;
    }

    // ---------------------------------------------------------------
    // Abrir / cerrar
    // ---------------------------------------------------------------
    function abrir() {
        construirModal();
        limpiar();
        modal.style.display = 'flex';
        actualizarSugerenciasModelos();
        cargarModelos();
        cargarTecnicos();
        setTimeout(() => q('#rrBuscar').focus(), 0);
    }

    function cerrar() {
        if (!modal || guardando) return;
        modal.style.display = 'none';
    }

    function limpiar() {
        q('#rrForm').reset();
        cambiarTipoBloqueo();
        q('#rrError').textContent = '';
        quitarCliente(false);
        pintarSaldo();
        actualizarSugerenciasModelos(); // el reset vuelve a "Celular"
    }

    // ---------------------------------------------------------------
    // Cliente
    // ---------------------------------------------------------------
    function mostrar(el, visible, display = 'block') {
        el.style.display = visible ? display : 'none';
    }

    function programarBusqueda() {
        clearTimeout(buscarTimer);
        buscarTimer = setTimeout(buscarAhora, 300);
    }

    async function buscarClientes(texto) {
        const res = await fetch(`${API_BUSCAR}?q=${encodeURIComponent(texto)}`, { headers: { Accept: 'application/json' } });
        let json = null;
        try { json = await res.json(); } catch (e) { /* no JSON */ }
        if (!res.ok || !json || json.status !== 'ok') {
            throw new Error((json && json.message) || 'No se pudo buscar el cliente.');
        }
        return json.data || [];
    }

    async function buscarAhora() {
        clearTimeout(buscarTimer);
        const texto = q('#rrBuscar').value.trim();
        const msg = q('#rrBuscarMsg');
        const lista = q('#rrResultados');
        mostrar(q('#rrNuevo'), false);

        if (texto.length < 3) {
            mostrar(lista, false);
            msg.textContent = texto ? 'Escribe al menos 3 caracteres.' : '';
            return;
        }

        const req = ++buscarReq;
        msg.textContent = 'Buscando...';
        try {
            const clientes = await buscarClientes(texto);
            if (req !== buscarReq) return;

            if (!clientes.length) {
                mostrar(lista, false);
                msg.textContent = 'No se encontró. Regístralo abajo o usa "Público en general".';
                prepararNuevo(texto);
                return;
            }
            msg.textContent = '';
            lista.innerHTML = clientes.map(c => `
                <button type="button" data-rr-cliente="${esc(JSON.stringify(c))}"
                    class="w-full text-left px-3 py-2 text-xs hover:bg-indigo-50 cursor-pointer">
                    <span class="font-bold text-slate-900">${esc(c.full_name)}</span>
                    <span class="text-slate-500"> · ${esc(c.dni)}${c.phone ? ' · ' + esc(c.phone) : ''}</span>
                </button>`).join('');
            mostrar(lista, true);
        } catch (e) {
            if (req !== buscarReq) return;
            mostrar(lista, false);
            msg.textContent = e.message;
        }
    }

    function prepararNuevo(texto) {
        const soloDigitos = /^\d+$/.test(texto);
        q('#rrNuevoDni').value = soloDigitos && (texto.length === 8 || texto.length === 11) ? texto : '';
        q('#rrNuevoTel').value = soloDigitos && texto.length === 9 ? texto : '';
        q('#rrNuevoNombre').value = soloDigitos ? '' : texto;
        q('#rrNuevoApellido').value = '';
        mostrar(q('#rrNuevo'), true);
    }

    function elegirCliente(c) {
        clienteSel = c;
        q('#rrClienteTexto').textContent = `${c.full_name} · ${c.dni}${c.phone ? ' · ' + c.phone : ''}`;
        mostrar(q('#rrClienteElegido'), true, 'flex');
        mostrar(q('#rrClienteBusqueda'), false);
        q('#rrError').textContent = '';
        q('#rrModelo').focus();
    }

    function quitarCliente(enfocar) {
        clienteSel = null;
        buscarReq++;
        mostrar(q('#rrClienteElegido'), false);
        mostrar(q('#rrClienteBusqueda'), true);
        mostrar(q('#rrResultados'), false);
        mostrar(q('#rrNuevo'), false);
        q('#rrBuscar').value = '';
        q('#rrBuscarMsg').textContent = '';
        if (enfocar) q('#rrBuscar').focus();
    }

    async function usarGenerico() {
        const msg = q('#rrBuscarMsg');
        try {
            const lista = await buscarClientes(DNI_GENERICO);
            const generico = lista.find(c => c.dni === DNI_GENERICO);
            if (!generico) throw new Error('No existe el cliente "Público en General" (DNI 00000000).');
            elegirCliente(generico);
        } catch (e) {
            msg.textContent = e.message;
        }
    }

    async function registrarClienteNuevo() {
        const dni = q('#rrNuevoDni').value.trim();
        const tel = q('#rrNuevoTel').value.trim();
        const nombre = q('#rrNuevoNombre').value.trim();
        const apellido = q('#rrNuevoApellido').value.trim();
        const msg = q('#rrBuscarMsg');
        const esRuc = dni.length === 11;

        if (!/^\d{8}$|^\d{11}$/.test(dni)) { msg.textContent = 'El documento debe tener 8 dígitos (DNI) u 11 (RUC).'; return; }
        if (dni === DNI_GENERICO) { msg.textContent = 'El DNI 00000000 es del cliente genérico: usa "Público en general".'; return; }
        if (!nombre || (!esRuc && !apellido)) { msg.textContent = esRuc ? 'La razón social es obligatoria.' : 'Nombres y apellidos son obligatorios.'; return; }
        if (tel && !/^\d{9}$/.test(tel)) { msg.textContent = 'El celular debe tener 9 dígitos.'; return; }

        const boton = q('#rrNuevoGuardar');
        boton.disabled = true;
        msg.textContent = 'Registrando cliente...';
        try {
            const res = await fetch(API_CLIENTES, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ dni, first_name: nombre, last_name: esRuc ? (apellido || '-') : apellido, phone: tel })
            });
            let json = null;
            try { json = await res.json(); } catch (e) { /* no JSON */ }
            // 409 = ya existía: igual lo buscamos y lo usamos
            if (!res.ok && res.status !== 409) {
                throw new Error((json && json.message) || 'No se pudo registrar el cliente.');
            }
            const lista = await buscarClientes(dni);
            const cliente = lista.find(c => c.dni === dni);
            if (!cliente) throw new Error('El cliente se registró, pero no se pudo seleccionar. Búscalo por su DNI.');
            elegirCliente(cliente);
        } catch (e) {
            msg.textContent = e.message;
        } finally {
            boton.disabled = false;
        }
    }

    // ---------------------------------------------------------------
    // Modelos (sugerencias del catálogo filtradas por Tipo, opcional:
    // siempre se puede escribir un modelo libre)
    // ---------------------------------------------------------------
    let modelosCatalogo = [];

    async function cargarModelos() {
        if (modelosCargados) {
            actualizarSugerenciasModelos();
            return;
        }
        try {
            const res = await fetch(API_MODELOS);
            const json = await res.json();
            modelosCatalogo = json.data || [];
            modelosCargados = true;
        } catch (e) {
            modelosCargados = false; // se reintenta la próxima vez
        }
        actualizarSugerenciasModelos();
    }

    /** Mismo criterio que la página; respaldo por categoría normalizada. */
    function modeloDelTipo(item, tipo) {
        if (typeof window.modeloCoincideConTipo === 'function') return window.modeloCoincideConTipo(item, tipo);
        const norm = v => String(v ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '');
        return norm(item && item.category) === norm(tipo);
    }

    /** El datalist solo muestra modelos del Tipo elegido; escribir libre sigue permitido. */
    function actualizarSugerenciasModelos() {
        const lista = q('#rrModelosLista');
        if (!lista) return;
        const tipo = q('#rrTipo').value;
        const nombres = [...new Set(modelosCatalogo
            .filter(m => modeloDelTipo(m, tipo))
            .map(m => [m.brand, m.name].filter(Boolean).join(' ')))];
        lista.innerHTML = nombres.map(n => `<option value="${esc(n)}"></option>`).join('');
    }

    /** Cambió el Tipo: si el modelo escrito es de otra categoría, se limpia. */
    function alCambiarTipo() {
        const tipo = q('#rrTipo').value;
        const input = q('#rrModelo');
        if (input.value.trim()
            && typeof window.limpiarModeloDeOtraCategoria === 'function'
            && window.limpiarModeloDeOtraCategoria(tipo, input, modelosCatalogo)) {
            input.focus();
        }
        actualizarSugerenciasModelos();
    }

    // ---------------------------------------------------------------
    // Técnicos (opcional; mismos que el modal completo: solo activos)
    // ---------------------------------------------------------------
    async function cargarTecnicos() {
        if (tecnicosCargados) return;
        tecnicosCargados = true;
        const select = q('#rrTecnico');
        try {
            const res = await fetch(API_TECNICOS);
            const json = await res.json();
            const activos = (json.data || []).filter(t => t.status === 'activo');
            select.innerHTML = '<option value="">Sin asignar</option>' + activos.map(t =>
                `<option value="${esc(t.id)}">${esc(t.name)}${t.specialty ? ' - ' + esc(t.specialty) : ''}</option>`
            ).join('');
        } catch (e) {
            tecnicosCargados = false; // se reintenta la próxima vez; se puede guardar "Sin asignar"
        }
    }

    // ---------------------------------------------------------------
    // Bloqueo (mismo formato que el modal completo: "PIN: 1234",
    // "Patrón: 1-5-9-6", "Clave: ...")
    // ---------------------------------------------------------------
    function cambiarTipoBloqueo() {
        const tipo = q('#rrBloqueoTipo').value;
        const campo = q('#rrBloqueoValor');
        const textos = { '': 'No necesita clave', 'PIN': 'Ej. 1234', 'Patrón': 'Ej. 1-5-9-6', 'Clave': 'Ej. clave de la cuenta' };
        campo.value = '';
        campo.disabled = tipo === '';
        campo.inputMode = tipo === 'PIN' ? 'numeric' : 'text';
        campo.placeholder = textos[tipo] ?? '';
        mostrar(q('#rrBloqueoAyuda'), tipo === 'Patrón', 'flex');
        if (tipo === 'Patrón') dibujarPatron();
        else if (tipo) campo.focus();
    }

    /** Puntos del patrón escritos en la cajita (1 a 9, sin repetir, en orden). */
    function puntosPatron() {
        const vistos = [];
        q('#rrBloqueoValor').value.replace(/[^1-9]/g, '').split('').map(Number)
            .forEach(n => { if (!vistos.includes(n)) vistos.push(n); });
        return vistos;
    }

    function dibujarPatron() {
        const cont = q('#rrPatronPuntos');
        const marcados = puntosPatron();
        cont.replaceChildren();
        for (let n = 1; n <= 9; n++) {
            const orden = marcados.indexOf(n) + 1;
            const punto = document.createElement('button');
            punto.type = 'button';
            punto.textContent = String(n);
            punto.title = orden ? `Punto ${n} (paso ${orden})` : `Punto ${n}`;
            punto.dataset.rrPunto = String(n);
            // Con !important: los estilos globales de los botones pisan el color de fondo
            const estilos = {
                width: '34px', height: '34px', 'min-height': '34px', padding: '0', 'border-radius': '999px',
                'font-size': '12px', 'font-weight': '800', cursor: 'pointer',
                background: orden ? '#4f46e5' : 'transparent',
                border: orden ? '2px solid #4f46e5' : '2px solid #64748b',
                color: orden ? '#ffffff' : '#94a3b8'
            };
            Object.entries(estilos).forEach(([prop, valor]) => punto.style.setProperty(prop, valor, 'important'));
            punto.addEventListener('click', () => {
                const actuales = puntosPatron();
                if (actuales.includes(n)) return; // un punto se usa una sola vez
                q('#rrBloqueoValor').value = [...actuales, n].join('-');
                dibujarPatron();
            });
            cont.appendChild(punto);
        }
    }

    /** Devuelve { valor } con el texto a guardar, o { error } si está incompleto. */
    function leerBloqueo() {
        const tipo = q('#rrBloqueoTipo').value;
        const texto = q('#rrBloqueoValor').value.trim();
        if (!tipo) return { valor: '' };
        if (!texto) return { error: 'Escribe el bloqueo o elige "Sin bloqueo".' };
        if (tipo === 'PIN') {
            if (!/^\d{3,16}$/.test(texto)) return { error: 'El PIN debe tener solo números (3 a 16).' };
            return { valor: `PIN: ${texto}` };
        }
        if (tipo === 'Patrón') {
            const puntos = texto.replace(/[^1-9]/g, '').split('').map(Number);
            if (puntos.length < 4 || new Set(puntos).size !== puntos.length) {
                return { error: 'El patrón son al menos 4 puntos distintos del 1 al 9, en orden. Ej. 1-5-9-6' };
            }
            return { valor: `Patrón: ${puntos.join('-')}` };
        }
        return { valor: `Clave: ${texto}` };
    }

    // ---------------------------------------------------------------
    // Montos
    // ---------------------------------------------------------------
    function leerMonto(id) {
        const texto = q(id).value.trim();
        if (texto === '') return 0;
        const n = Number(texto);
        return Number.isFinite(n) ? Math.round(n * 100) : NaN;
    }

    function pintarSaldo() {
        const total = leerMonto('#rrTotal');
        const adelanto = leerMonto('#rrAdelanto');
        const saldo = q('#rrSaldo');
        if (Number.isNaN(total) || Number.isNaN(adelanto)) { saldo.textContent = '—'; return; }
        const s = total - adelanto;
        saldo.textContent = money(s / 100);
        saldo.className = 'font-extrabold ' + (s < 0 ? 'text-rose-600' : 'text-slate-900');
    }

    function validar() {
        if (!clienteSel) return ['Elige un cliente (o usa "Público en general").', '#rrBuscar'];
        if (!q('#rrModelo').value.trim()) return ['Escribe el modelo del equipo.', '#rrModelo'];
        if (!q('#rrFalla').value.trim()) return ['Describe la falla.', '#rrFalla'];
        const bloqueo = leerBloqueo();
        if (bloqueo.error) return [bloqueo.error, '#rrBloqueoValor'];
        const total = leerMonto('#rrTotal');
        const adelanto = leerMonto('#rrAdelanto');
        if (Number.isNaN(total) || total < 0) return ['El total no es válido.', '#rrTotal'];
        if (Number.isNaN(adelanto) || adelanto < 0) return ['El adelanto no es válido.', '#rrAdelanto'];
        if (adelanto > total) return ['El adelanto no puede ser mayor que el total.', '#rrAdelanto'];
        return null;
    }

    // ---------------------------------------------------------------
    // Guardar
    // ---------------------------------------------------------------
    function tipoDeFalla(texto) {
        // Reutiliza el mapeo de la página si existe; si no, "Otro".
        try {
            if (typeof window.mapearFallaABackend === 'function') return window.mapearFallaABackend(texto) || 'Otro';
        } catch (e) { /* sin mapeo */ }
        return 'Otro';
    }

    async function guardar(ev) {
        ev.preventDefault();
        if (guardando) return;

        const error = validar();
        if (error) {
            q('#rrError').textContent = error[0];
            const campo = q(error[1]);
            if (campo && campo.offsetParent !== null) campo.focus();
            return;
        }
        q('#rrError').textContent = '';

        const falla = q('#rrFalla').value.trim();
        const fd = new FormData();
        fd.append('client_id', String(clienteSel.id));
        fd.append('device_type', q('#rrTipo').value);
        if (q('#rrTecnico').value) fd.append('technician_id', q('#rrTecnico').value);
        fd.append('device_description', q('#rrModelo').value.trim());
        fd.append('failure_type', tipoDeFalla(falla));
        fd.append('fault_description', falla);
        fd.append('device_lock', leerBloqueo().valor);
        fd.append('total_amount', (leerMonto('#rrTotal') / 100).toFixed(2));
        fd.append('advance_amount', (leerMonto('#rrAdelanto') / 100).toFixed(2));
        if (typeof window.generateIdempotencyKey === 'function') fd.append('idempotency_key', window.generateIdempotencyKey());

        const boton = q('#rrGuardar');
        guardando = true;
        if (window.setButtonLoading) window.setButtonLoading(boton, true, 'Registrando...'); else boton.disabled = true;

        try {
            const res = await fetch(API_REPARACIONES, {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            let json = null;
            try { json = await res.json(); } catch (e) { /* no JSON */ }
            if (!res.ok || !json || json.status !== 'ok') {
                throw new Error((json && json.message) || `Error del servidor (HTTP ${res.status}).`);
            }

            guardando = false;
            cerrar();
            if (typeof window.cargarReparaciones === 'function') window.cargarReparaciones();

            const idOrden = json.repair_id;
            const codigo = json.repair_code || '';
            Swal.fire({
                icon: 'success',
                title: 'Reparación registrada',
                html: `<p class="text-sm">Orden <b>${esc(codigo)}</b> para ${esc(clienteSel.full_name)}.</p>`,
                showCancelButton: !!idOrden,
                confirmButtonText: idOrden ? 'Imprimir ticket' : 'Entendido',
                cancelButtonText: 'Cerrar',
                confirmButtonColor: '#4f46e5'
            }).then(r => {
                if (r.isConfirmed && idOrden) {
                    window.open(`ticket_reparacion.php?id=${encodeURIComponent(idOrden)}`, '_blank', 'width=450,height=720');
                }
            });
        } catch (e) {
            q('#rrError').textContent = e.message;
        } finally {
            guardando = false;
            if (window.setButtonLoading) window.setButtonLoading(boton, false); else boton.disabled = false;
        }
    }

    document.addEventListener('click', ev => {
        if (ev.target.closest('[data-reparacion-rapida]')) {
            ev.preventDefault();
            abrir();
        }
    });
})();
