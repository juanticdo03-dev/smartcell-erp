(() => {
    'use strict';

    const root = document.getElementById('moduloCaja');
    if (!root) return;

    const alerta = document.getElementById('cajaAlerta');
    const badgeEstado = document.getElementById('badgeEstadoTurno');
    const abrirCajaBox = document.getElementById('abrirCajaBox');
    const openingForm = document.getElementById('abrirCaja');
    const turnoCaja = document.getElementById('turnoCaja');
    const movForm = document.getElementById('movimientoCaja');
    const cerrarForm = document.getElementById('cerrarCajaForm');
    const refreshBtn = document.getElementById('actualizarCaja');
    const autoBtn = document.getElementById('btnAutocompletar');

    const rowsMov = document.getElementById('movimientosCaja');
    const rowsSys = document.getElementById('ingresosSistemaCaja');
    const rowsHist = document.getElementById('historialCaja');

    const countedCashInput = document.getElementById('countedCash');
    const countedPlinInput = document.getElementById('countedPlin');

    const endpoint = '../api/caja.php';
    let registerId = null;
    let busy = false;
    let pendingMovement = null;
    let esperados = { efectivo: 0, plin: 0 };

    function mostrarAlerta(texto, tipo = 'info') {
        if (!texto) {
            alerta.classList.add('hidden');
            return;
        }
        alerta.textContent = texto;
        alerta.className = 'rounded-xl px-4 py-3 text-xs font-medium border ';
        if (tipo === 'error') {
            alerta.className += 'bg-rose-950/60 border-rose-500/40 text-rose-200';
        } else if (tipo === 'success') {
            alerta.className += 'bg-emerald-950/60 border-emerald-500/40 text-emerald-200';
        } else {
            alerta.className += 'bg-slate-900 border-slate-700 text-slate-200';
        }
        alerta.classList.remove('hidden');
    }

    function setBusy(state) {
        busy = state;
        refreshBtn.disabled = state;
        openingForm.querySelector('button').disabled = state;
        document.getElementById('btnGuardarMovimiento').disabled = state;
        document.getElementById('btnCerrarCaja').disabled = state;
        movForm.querySelector('fieldset').disabled = state || pendingMovement !== null;
    }

    async function request(options = {}) {
        const response = await fetch(endpoint, {
            ...options,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                ...(options.headers || {})
            }
        });
        const data = await response.json();
        if (!data || typeof data !== 'object') {
            throw new Error('Respuesta no válida del servidor.');
        }
        if (!response.ok || data.status !== 'ok') {
            throw new Error(data.message || 'No se pudo completar la operación.');
        }
        return data;
    }

    function post(body) {
        return request({
            method: 'POST',
            headers: { 'X-CSRF-Token': root.dataset.csrf },
            body
        });
    }

    function td(row, text, alignRight = false, extraClass = '') {
        const cell = document.createElement('td');
        cell.className = `py-3 px-4 ${alignRight ? 'text-right' : ''} ${extraClass}`.trim();
        cell.textContent = String(text ?? '');
        row.appendChild(cell);
        return cell;
    }

    function formatoSoles(num) {
        const val = Number.isFinite(num) ? num : 0;
        const sign = val < 0 ? '-' : '';
        return `${sign}S/ ${Math.abs(val).toFixed(2)}`;
    }

    function actualizarDiferencias() {
        const cCash = parseFloat(countedCashInput.value);
        const cPlin = parseFloat(countedPlinInput.value);

        const dCash = Number.isFinite(cCash) ? cCash - esperados.efectivo : 0;
        const dPlin = Number.isFinite(cPlin) ? cPlin - esperados.plin : 0;
        const dTotal = dCash + dPlin;

        const pintarBadge = (el, diff) => {
            el.textContent = `Dif: ${formatoSoles(diff)}`;
            el.className = Math.abs(diff) < 0.005
                ? 'text-emerald-400 font-semibold'
                : (diff > 0 ? 'text-amber-400 font-semibold' : 'text-rose-400 font-semibold');
        };

        pintarBadge(document.getElementById('diffCashBadge'), dCash);
        pintarBadge(document.getElementById('diffPlinBadge'), dPlin);

        const totalEl = document.getElementById('diffTotalTexto');
        totalEl.textContent = formatoSoles(dTotal);
        totalEl.className = Math.abs(dTotal) < 0.005
            ? 'font-bold text-emerald-400'
            : (dTotal > 0 ? 'font-bold text-amber-400' : 'font-bold text-rose-400');
    }

    function renderHistorial(historial) {
        rowsHist.replaceChildren();
        if (!Array.isArray(historial) || historial.length === 0) {
            const tr = document.createElement('tr');
            const cell = td(tr, 'Aún no hay turnos cerrados registrados.');
            cell.colSpan = 8;
            cell.className = 'py-6 px-4 text-center text-slate-500';
            rowsHist.appendChild(tr);
            return;
        }

        for (const h of historial) {
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-slate-800/40';
            const expTotal = parseFloat(h.expected_cash || 0) + parseFloat(h.expected_plin || 0);
            const cntTotal = parseFloat(h.counted_cash || 0) + parseFloat(h.counted_plin || 0);
            const diffTotal = parseFloat(h.difference_cash || 0) + parseFloat(h.difference_plin || 0);

            td(tr, `#${h.id}`, false, 'font-semibold text-indigo-400');
            td(tr, h.business_date);
            td(tr, h.closed_by_name || h.opened_by_name || 'Admin');
            td(tr, `S/ ${parseFloat(h.opening_amount || 0).toFixed(2)}`, true);
            td(tr, `S/ ${expTotal.toFixed(2)}`, true);
            td(tr, `S/ ${cntTotal.toFixed(2)}`, true, 'font-semibold');
            const diffColor = Math.abs(diffTotal) < 0.005
                ? 'text-emerald-400 font-semibold'
                : (diffTotal > 0 ? 'text-amber-400 font-semibold' : 'text-rose-400 font-semibold');
            td(tr, formatoSoles(diffTotal), true, diffColor);
            td(tr, h.closing_notes || '—', false, 'text-slate-400 max-w-xs truncate');
            rowsHist.appendChild(tr);
        }
    }

    async function load() {
        const data = await request();
        renderHistorial(data.historial || []);

        rowsMov.replaceChildren();
        rowsSys.replaceChildren();
        abrirCajaBox.classList.add('hidden');
        turnoCaja.classList.add('hidden');
        registerId = null;

        if (!data.caja) {
            badgeEstado.textContent = 'Turno cerrado';
            badgeEstado.className = 'px-3 py-1.5 rounded-full text-xs font-semibold bg-amber-500/10 text-amber-300 border border-amber-500/30';
            if (pendingMovement) {
                throw new Error('Hay un movimiento pendiente de confirmar; verifica con el administrador.');
            }
            abrirCajaBox.classList.remove('hidden');
            return;
        }

        registerId = String(data.caja.id);
        badgeEstado.textContent = `Turno #${registerId} activo`;
        badgeEstado.className = 'px-3 py-1.5 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-300 border border-emerald-500/30';
        turnoCaja.classList.remove('hidden');

        const r = data.resumen;
        esperados = {
            efectivo: parseFloat(r.esperado_efectivo || 0),
            plin: parseFloat(r.esperado_plin || 0)
        };

        document.getElementById('datosTurno').textContent =
            `Turno #${registerId} · Fecha contable: ${data.caja.business_date} · Apertura: ${data.caja.opened_at}`;

        document.getElementById('kpiFondo').textContent = `S/ ${r.fondo_inicial}`;
        document.getElementById('kpiIngresos').textContent = `S/ ${r.ingresos_totales}`;
        document.getElementById('kpiIngresosDetalle').textContent =
            `Manuales: S/ ${r.ingresos_manuales} · Otros medios: S/ ${r.ventas_otros}`;
        document.getElementById('kpiEgresos').textContent = `S/ ${r.egresos_totales}`;
        document.getElementById('kpiEfectivoEsperado').textContent = `S/ ${r.esperado_efectivo}`;
        document.getElementById('kpiDigitales').textContent = `Plin esperado: S/ ${r.esperado_plin}`;

        document.getElementById('desgloseEfectivo').textContent = `S/ ${r.esperado_efectivo}`;
        document.getElementById('subEfectivo').textContent =
            `Ventas: S/ ${r.ventas_efectivo} · Taller: S/ ${r.adelantos_efectivo}`;

        document.getElementById('desglosePlin').textContent = `S/ ${r.esperado_plin}`;
        document.getElementById('subPlin').textContent =
            `Ventas: S/ ${r.ventas_plin} · Taller: S/ ${r.adelantos_plin}`;

        const movimientos = Array.isArray(data.movimientos) ? data.movimientos : [];
        document.getElementById('contadorMovimientos').textContent = `${movimientos.length} registros`;

        if (movimientos.length === 0) {
            const tr = document.createElement('tr');
            const cell = td(tr, 'Sin movimientos manuales registrados en este turno.');
            cell.colSpan = 5;
            cell.className = 'py-5 px-4 text-center text-slate-500';
            rowsMov.appendChild(tr);
        } else {
            for (const mov of movimientos) {
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-slate-800/40';
                const esIngreso = mov.movement_type === 'income';
                td(tr, mov.created_at);
                td(
                    tr,
                    esIngreso ? 'Ingreso' : 'Egreso',
                    false,
                    esIngreso ? 'text-emerald-400 font-semibold' : 'text-rose-400 font-semibold'
                );
                td(tr, mov.description);
                td(tr, mov.payment_method.toUpperCase());
                td(
                    tr,
                    `${esIngreso ? '+' : '-'} S/ ${parseFloat(mov.amount).toFixed(2)}`,
                    true,
                    esIngreso ? 'text-emerald-400 font-semibold' : 'text-rose-400 font-semibold'
                );
                rowsMov.appendChild(tr);
            }
        }

        const ingresosSys = Array.isArray(data.ingresos_sistema) ? data.ingresos_sistema : [];
        document.getElementById('contadorIngresosSistema').textContent = `${ingresosSys.length} operaciones`;

        if (ingresosSys.length === 0) {
            const tr = document.createElement('tr');
            const cell = td(tr, 'No se registran ventas ni adelantos de taller en este turno.');
            cell.colSpan = 5;
            cell.className = 'py-5 px-4 text-center text-slate-500';
            rowsSys.appendChild(tr);
        } else {
            for (const item of ingresosSys) {
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-slate-800/40';
                td(tr, item.origen, false, 'font-semibold text-indigo-300');
                td(tr, item.referencia);
                td(tr, String(item.metodo || '').toUpperCase());
                td(tr, item.fecha);
                td(tr, `S/ ${parseFloat(item.monto).toFixed(2)}`, true, 'text-emerald-400 font-semibold');
                rowsSys.appendChild(tr);
            }
        }

        actualizarDiferencias();
    }

    openingForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (busy || !openingForm.reportValidity()) return;
        const body = new FormData(openingForm);
        body.set('action', 'abrir');
        setBusy(true);
        try {
            const res = await post(body);
            openingForm.reset();
            await load();
            mostrarAlerta(res.message, 'success');
        } catch (err) {
            mostrarAlerta(err.message, 'error');
        } finally {
            setBusy(false);
        }
    });

    movForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (busy) return;
        if (!pendingMovement) {
            if (!registerId || !movForm.reportValidity()) return;
            const desc = movForm.elements.description.value.trim();
            if (!desc) {
                mostrarAlerta('Escribe el motivo del movimiento.', 'error');
                return;
            }
            const bytes = new Uint8Array(16);
            crypto.getRandomValues(bytes);
            const key = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');

            pendingMovement = new FormData(movForm);
            pendingMovement.set('action', 'movimiento');
            pendingMovement.set('cash_register_id', registerId);
            pendingMovement.set('description', desc);
            pendingMovement.set('request_key', key);
        }

        setBusy(true);
        try {
            const res = await post(pendingMovement);
            pendingMovement = null;
            movForm.reset();
            document.getElementById('btnGuardarMovimiento').textContent = 'Guardar movimiento';
            await load();
            mostrarAlerta(res.message, 'success');
        } catch (err) {
            if (pendingMovement) {
                document.getElementById('btnGuardarMovimiento').textContent = 'Reintentar movimiento';
            }
            mostrarAlerta(err.message, 'error');
        } finally {
            setBusy(false);
        }
    });

    autoBtn.addEventListener('click', () => {
        countedCashInput.value = esperados.efectivo.toFixed(2);
        countedPlinInput.value = esperados.plin.toFixed(2);
        actualizarDiferencias();
    });

    [countedCashInput, countedPlinInput].forEach((input) => {
        input.addEventListener('input', actualizarDiferencias);
    });

    cerrarForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (busy || !registerId || !cerrarForm.reportValidity()) return;
        if (!window.confirm('¿Confirmas el cierre definitivo de este turno de caja?')) return;

        const body = new FormData(cerrarForm);
        body.set('action', 'cerrar');
        body.set('cash_register_id', registerId);

        setBusy(true);
        try {
            const res = await post(body);
            cerrarForm.reset();
            await load();
            mostrarAlerta(res.message, 'success');
        } catch (err) {
            mostrarAlerta(err.message, 'error');
        } finally {
            setBusy(false);
        }
    });

    refreshBtn.addEventListener('click', async () => {
        if (busy) return;
        setBusy(true);
        try {
            await load();
            mostrarAlerta('Datos de caja actualizados.', 'info');
        } catch (err) {
            mostrarAlerta(err.message, 'error');
        } finally {
            setBusy(false);
        }
    });

    setBusy(true);
    load()
        .catch((err) => mostrarAlerta(err.message, 'error'))
        .finally(() => setBusy(false));
})();