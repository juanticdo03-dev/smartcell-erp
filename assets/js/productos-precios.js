// Historial de cambios de costo y precio de venta (feature/productos-editar-precio).
// Lo usa pages/inventario.php en el detalle del producto. Solo se carga para el administrador.
// El precio se edita en el modal "Editar producto" (PUT en api/productos.php), que registra el historial.
(function () {
    const API = '../api/producto_precios.php';

    function esc(valor) {
        return String(valor ?? '')
            .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
    }
    const soles = n => 'S/ ' + Number(n || 0).toFixed(2);

    async function cargarHistorial(productId) {
        const caja = document.getElementById('detalleHistorialPrecios');
        if (!caja) return;
        caja.innerHTML = '<p class="text-[11px] text-slate-400">Cargando historial de precios...</p>';
        try {
            const res = await fetch(`${API}?product_id=${encodeURIComponent(productId)}`, { cache: 'no-store' });
            let json = {};
            try { json = await res.json(); } catch (_) {}
            if (!res.ok || json.status !== 'ok') throw new Error(json.message || 'No se pudo cargar el historial de precios.');

            const filas = json.data || [];
            if (!filas.length) {
                caja.innerHTML = '<p class="text-[11px] text-slate-400">Sin cambios de precio registrados.</p>';
                return;
            }
            const cambio = (antes, despues) => Number(antes) === Number(despues)
                ? soles(despues)
                : `${soles(antes)} → <b>${soles(despues)}</b>`;
            caja.innerHTML = filas.map(h => `
                <div class="flex flex-wrap justify-between gap-x-3 gap-y-0.5 py-1.5 border-b border-slate-100 text-[11px]">
                    <span class="text-slate-500 whitespace-nowrap">${esc(String(h.created_at || '').slice(0, 16))} · ${esc(h.user_name || '—')}</span>
                    <span>Venta ${cambio(h.old_sale, h.new_sale)} · Costo ${cambio(h.old_cost, h.new_cost)}</span>
                </div>`).join('');
        } catch (error) {
            caja.innerHTML = `<p class="text-[11px] text-rose-500">${esc(error.message)}</p>`;
        }
    }

    window.PreciosProducto = { cargarHistorial };
})();
