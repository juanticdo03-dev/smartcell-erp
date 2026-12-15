(() => {
    const form = document.getElementById('filtrosComerciales');
    const estado = document.getElementById('estadoComercial');
    const resultado = document.getElementById('resultadoComercial');
    const imprimir = document.getElementById('imprimirComercial');
    const grafico = document.getElementById('graficoComercial');
    const ranking = document.getElementById('rankingComercial');
    const moneda = new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN' });
    const zonaHoraria = 'America/Lima';
    const fecha = new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium', timeZone: zonaHoraria });
    let solicitud;

    function texto(id, valor) {
        document.getElementById(id).textContent = valor;
    }

    function numeroValido(valor) {
        return (typeof valor === 'number' || (typeof valor === 'string' && valor.trim() !== ''))
            && Number.isFinite(Number(valor));
    }

    function mostrar(data) {
        const productos = data.productos;
        if (!Array.isArray(productos) || productos.some(item =>
            !item || typeof item.producto !== 'string'
            || !numeroValido(item.cantidad) || !Number.isInteger(Number(item.cantidad)) || Number(item.cantidad) < 0
            || !numeroValido(item.importe))) {
            estado.textContent = 'El reporte recibió productos con un formato inválido. Vuelve a consultar.';
            return false;
        }

        // Anclar el día al mediodía evita desplazamientos al formatear fechas sin hora.
        const desde = new Date(data.desde + 'T12:00:00-05:00');
        const hasta = new Date(data.hasta + 'T12:00:00-05:00');
        texto('rangoComercial', data.desde === data.hasta
            ? fecha.format(desde)
            : fecha.formatRange(desde, hasta));
        texto('ventasComerciales', data.ventas);
        texto('totalComprobantes', moneda.format(data.total_comprobantes));
        texto('totalLineas', moneda.format(data.total_lineas));
        texto('ajusteDevoluciones', moneda.format(data.ajuste_devoluciones));

        grafico.replaceChildren();
        ranking.replaceChildren();
        productos.forEach((item, indice) => {
            const fila = ranking.insertRow();
            [indice + 1, item.producto, item.cantidad, moneda.format(item.importe)].forEach(valor => {
                fila.insertCell().textContent = valor;
            });

            if (indice < 5) {
                const li = document.createElement('li');
                const etiqueta = document.createElement('span');
                etiqueta.textContent = `${item.producto} · ${item.cantidad} unidades`;
                const barra = document.createElement('progress');
                barra.max = Math.max(1, Number(productos[0].cantidad));
                barra.value = Number(item.cantidad);
                barra.setAttribute('aria-label', etiqueta.textContent);
                li.append(etiqueta, barra);
                grafico.append(li);
            }
        });

        if (!productos.length) {
            const celda = ranking.insertRow().insertCell();
            celda.colSpan = 4;
            celda.textContent = 'No hay unidades netas vendidas para este período.';
        }
        return true;
    }

    async function consultar(evento) {
        evento?.preventDefault();
        solicitud?.abort();
        solicitud = new AbortController();
        const { signal } = solicitud;
        resultado.hidden = true;
        imprimir.disabled = true;
        estado.textContent = 'Cargando reporte…';
        try {
            const parametros = new URLSearchParams(new FormData(form));
            const respuesta = await fetch(`../api/reportes_comerciales.php?${parametros}`, { signal });
            const data = await respuesta.json();
            if (signal.aborted) return;
            if (!respuesta.ok || data.status !== 'ok') {
                estado.textContent = data.message || 'No se pudo generar el reporte.';
                return;
            }
            if (!mostrar(data)) return;
            estado.textContent = data.productos.length
                ? '' : 'No hay productos para el período seleccionado.';
            resultado.hidden = false;
            imprimir.disabled = false;
        } catch (error) {
            if (!signal.aborted) estado.textContent = 'No se pudo cargar el reporte. Intenta nuevamente.';
        }
    }

    const partes = new Intl.DateTimeFormat('en', {
        year: 'numeric', month: '2-digit', day: '2-digit', timeZone: zonaHoraria
    }).formatToParts();
    const valores = Object.fromEntries(partes.map(({ type, value }) => [type, value]));
    form.elements.fecha.value = `${valores.year}-${valores.month}-${valores.day}`;
    form.addEventListener('submit', consultar);
    imprimir.addEventListener('click', () => window.print());
    consultar();
})();
