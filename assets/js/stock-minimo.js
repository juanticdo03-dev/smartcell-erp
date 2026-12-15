// Control de stock mínimo en Inventario (feature/control-stock-minimo).
// Lo usa pages/inventario.php. Cada producto avisa con el mínimo que tenga configurado (products.min_stock);
// si no tiene, se usa MINIMO_POR_DEFECTO (5, la misma regla de antes). Con 0 unidades siempre es "Sin stock".
// Solo cambia lo que se muestra en Inventario: la columna products.status la siguen calculando
// ventas, compras y kardex como antes.
// El mínimo se cambia en el modal "Editar producto" (PUT en api/productos.php); aquí solo se lee y se muestra.
// Necesita de la página: filtrarProductos() y el select #filtroEstado.
(function () {
    const API = '../api/producto_stock_minimo.php';
    const MINIMO_POR_DEFECTO = 5;

    function tieneMinimoPropio(p) {
        return p.min_stock !== null && p.min_stock !== undefined && p.min_stock !== '';
    }

    function minimo(p) {
        return tieneMinimoPropio(p) ? Number(p.min_stock) : MINIMO_POR_DEFECTO;
    }

    function estado(p) {
        const cantidad = Number(p.quantity || 0);
        if (cantidad <= 0) return 'SIN_STOCK';
        if (cantidad <= minimo(p)) return 'STOCK_BAJO';
        return 'CON_STOCK';
    }

    // Recalcula el estado que muestra Inventario con el mínimo de cada producto
    function aplicar(lista) {
        lista.forEach(p => { p.status = estado(p); });
    }

    // Carga los mínimos y los junta con el catálogo. Si falla, Inventario sigue con la regla de 5.
    async function cargar(lista) {
        try {
            const res = await fetch(API, { cache: 'no-store' });
            const json = await res.json();
            if (res.ok && json.status === 'ok') {
                const minimos = json.data || {};
                lista.forEach(p => {
                    const valor = minimos[Number(p.id)];
                    p.min_stock = valor === undefined ? null : valor;
                });
            }
        } catch (e) {
            console.warn('No se pudieron cargar los stocks mínimos', e);
        }
        aplicar(lista);
    }

    // Texto bajo la cantidad en la tabla: "mín. 3" (o "mín. 5" en gris si es el de por defecto)
    function celda(p) {
        const est = estado(p);
        const color = est === 'SIN_STOCK' ? 'text-rose-600' : est === 'STOCK_BAJO' ? 'text-amber-600' : 'text-slate-700';
        const icono = est === 'CON_STOCK' ? '' : '<span title="Requiere reposición">⚠</span> ';
        const detalle = tieneMinimoPropio(p)
            ? `<span class="block text-[10px] font-semibold text-slate-500">mín. ${minimo(p)}</span>`
            : `<span class="block text-[10px] font-normal text-slate-400" title="Sin mínimo configurado: se usa ${MINIMO_POR_DEFECTO}">mín. ${MINIMO_POR_DEFECTO}*</span>`;
        return `<span class="${color}">${icono}${Number(p.quantity || 0)}</span>${detalle}`;
    }

    // Línea del detalle del producto: "Stock mínimo: 3" o "Stock mínimo: 5 (por defecto)"
    function pintarDetalle(p) {
        const caja = document.getElementById('detalleStockMinimo');
        if (!caja || !p) return;
        caja.textContent = tieneMinimoPropio(p)
            ? `Mínimo: ${minimo(p)}`
            : `Mínimo: ${MINIMO_POR_DEFECTO} (por defecto)`;
    }

    // Filtro rápido desde las tarjetas de resumen
    function filtrar(valorEstado) {
        const select = document.getElementById('filtroEstado');
        if (!select) return;
        select.value = select.value === valorEstado ? '' : valorEstado;
        if (typeof filtrarProductos === 'function') filtrarProductos();
    }

    // "Requieren reposición" = stock bajo + sin stock
    function cumpleFiltro(p, valorEstado) {
        if (valorEstado === 'REPONER') return p.status === 'STOCK_BAJO' || p.status === 'SIN_STOCK';
        return p.status === valorEstado;
    }

    window.StockMinimo = { cargar, estado, minimo, celda, pintarDetalle, filtrar, cumpleFiltro, MINIMO_POR_DEFECTO };
})();
