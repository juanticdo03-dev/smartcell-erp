/* Inicio: consume Reportes y reutiliza los eventos del panel; no calcula importes. */
(() => {
    'use strict';
    const panel = document.getElementById('reporteDia');
    if (!panel) return; // PHP solo entrega este bloque al administrador.
    const date = panel.dataset.date;
    const status = document.getElementById('reporteDiaEstado');
    const retry = document.getElementById('reporteDiaActualizar');
    const money = new Intl.NumberFormat('es-PE', {style: 'currency', currency: 'PEN'});
    let requestId = 0, controller, confirmed = false;
    const number = value => {
        if ((typeof value !== 'number' && typeof value !== 'string') || String(value).trim() === '' || !Number.isFinite(Number(value))) throw new Error('Dato no disponible');
        return Number(value);
    };
    async function refresh() {
        const id = ++requestId;
        controller?.abort();
        const activeController = new AbortController();
        controller = activeController;
        const timer = setTimeout(() => activeController.abort(), 10000);
        retry.disabled = true;
        panel.setAttribute('aria-busy', 'true');
        status.dataset.state = 'loading';
        status.textContent = 'Consultando el reporte del día…';
        try {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(date || '')) throw new Error('Fecha no válida');
            const params = new URLSearchParams({periodo: 'dia', fecha: date, tipo: 'todos'});
            const response = await fetch('api/reportes.php?' + params, {cache: 'no-store', headers: {'Accept': 'application/json'}, signal: activeController.signal});
            const json = await response.json();
            if (id !== requestId) return;
            if (!response.ok || json.status !== 'ok' || !json.resumen) throw new Error('Reporte no disponible');
            const summary = json.resumen;
            const amounts = ['total_ventas', 'total_costos', 'ganancia_neta'].map(key => number(summary[key]));
            const count = number(summary.cantidad_operaciones ?? summary.cantidad_ventas);
            if (!Number.isSafeInteger(count) || count < 0) throw new Error('Cantidad no válida');
            ['reporteDiaIngresos', 'reporteDiaCostos', 'reporteDiaGanancia'].forEach((key, index) => document.getElementById(key).textContent = money.format(amounts[index]));
            document.getElementById('reporteDiaCantidad').textContent = new Intl.NumberFormat('es-PE').format(count);
            document.getElementById('reporteDiaAlcance').textContent = summary.desglose?.ventas && summary.desglose?.reparaciones ? 'Ventas y reparaciones · importes calculados por Reportes.' : 'Ventas registradas · la API disponible no ofrece desglose de reparaciones.';
            confirmed = true;
            status.dataset.state = 'ready';
            status.textContent = 'Reporte del día actualizado.';
        } catch {
            if (id !== requestId) return;
            status.dataset.state = 'error';
            status.textContent = confirmed ? 'No se pudo actualizar. Se conservan las últimas cifras confirmadas; pulsa Actualizar reporte para reintentar.' : 'Reporte no disponible. Pulsa Actualizar reporte para reintentar; no hay cifras confirmadas.';
        } finally {
            clearTimeout(timer);
            if (id === requestId) { retry.disabled = false; panel.setAttribute('aria-busy', 'false'); }
        }
    }
    retry.addEventListener('click', refresh);
    document.getElementById('actualizarDashboard')?.addEventListener('click', refresh);
    document.addEventListener('smartcell:dashboard-data', event => {
        const data = event.detail;
        const period = {hoy: 'Hoy', ayer: 'Ayer', antier: 'Antier', mes: data?.mes}[data?.periodo] || 'Período del panel';
        document.getElementById('nexusOpsPeriodo').textContent = period;
        for (const [node, key] of [['nexusOpsOrdenes', 'ordenes_totales'], ['nexusOpsStock', 'productos_alerta']]) {
            try { const value = number(data?.[key]); document.getElementById(node).textContent = Number.isSafeInteger(value) && value >= 0 ? String(value) : '—'; }
            catch { document.getElementById(node).textContent = '—'; }
        }
        document.getElementById('nexusOpsEstado').textContent = 'Información del panel actualizada.';
    });
    document.addEventListener('smartcell:dashboard-state', event => {
        if (event.detail === 'error') document.getElementById('nexusOpsEstado').textContent = 'El panel no pudo actualizarse. Las cifras anteriores pueden estar desactualizadas.';
    });
    refresh();
})();
