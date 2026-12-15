(() => {
    const form = document.getElementById('filtrosOperativos');
    const mensaje = document.getElementById('estadoOperativo');
    const resultado = document.getElementById('resultadoOperativo');
    const imprimir = document.getElementById('imprimirOperativo');
    const resumen = document.getElementById('resumenOperativo');
    const tabla = document.getElementById('ordenesOperativas');
    const zona = 'America/Lima';
    const fecha = new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium', timeZone: zona });
    const fechaHora = new Intl.DateTimeFormat('es-PE', {
        dateStyle: 'short', timeStyle: 'short', timeZone: zona,
    });
    const nombres = {
        recibido: 'Recibidas', en_reparacion: 'En reparación',
        reparado: 'Reparadas', entregado: 'Entregadas',
    };
    let solicitud;

    function indicador(etiqueta, cantidad) {
        const bloque = document.createElement('div');
        const titulo = document.createElement('dt');
        const valor = document.createElement('dd');
        titulo.textContent = etiqueta;
        valor.textContent = cantidad;
        bloque.append(titulo, valor);
        resumen.append(bloque);
    }

    function mostrar(data) {
        if (!Array.isArray(data.ordenes) || data.ordenes.some(orden =>
            !orden || !['codigo', 'equipo', 'tipo_equipo', 'estado', 'tecnico', 'ingreso']
                .every(campo => typeof orden[campo] === 'string')
            || !Number.isFinite(new Date(orden.ingreso).getTime()))
            || !data.estados || typeof data.estados !== 'object' || Array.isArray(data.estados)
            || Object.values(data.estados).some(cantidad => !Number.isInteger(cantidad) || cantidad < 0)
            || !Number.isInteger(data.total_ordenes) || data.total_ordenes !== data.ordenes.length
            || Object.values(data.estados).reduce((total, cantidad) => total + cantidad, 0) !== data.total_ordenes) {
            throw new Error('El reporte operativo recibió datos inválidos.');
        }

        const desde = new Date(data.desde + 'T12:00:00-05:00');
        const hasta = new Date(data.hasta + 'T12:00:00-05:00');
        document.getElementById('rangoOperativo').textContent = data.desde === data.hasta
            ? fecha.format(desde) : fecha.formatRange(desde, hasta);
        resumen.replaceChildren();
        tabla.replaceChildren();
        indicador('Órdenes ingresadas', data.total_ordenes);
        Object.entries(nombres).forEach(([estado, etiqueta]) => indicador(etiqueta, data.estados[estado] ?? 0));
        Object.entries(data.estados).filter(([estado]) => !Object.hasOwn(nombres, estado))
            .forEach(([estado, cantidad]) => indicador(estado, cantidad));

        data.ordenes.forEach(orden => {
            const fila = tabla.insertRow();
            [
                orden.codigo, orden.tipo_equipo + ' · ' + orden.equipo,
                nombres[orden.estado] ?? orden.estado, orden.tecnico,
                fechaHora.format(new Date(orden.ingreso)),
            ].forEach(valor => { fila.insertCell().textContent = valor; });
        });
        if (!data.ordenes.length) {
            const celda = tabla.insertRow().insertCell();
            celda.colSpan = 5;
            celda.textContent = 'No hay órdenes ingresadas para este período.';
        }
    }

    async function consultar(evento) {
        evento?.preventDefault();
        solicitud?.abort();
        solicitud = new AbortController();
        const { signal } = solicitud;
        resultado.hidden = true;
        imprimir.disabled = true;
        mensaje.textContent = 'Consultando órdenes…';
        try {
            const parametros = new URLSearchParams(new FormData(form));
            const respuesta = await fetch('../api/reportes_operativos.php?' + parametros, { signal });
            const data = await respuesta.json();
            if (signal.aborted) return;
            if (!respuesta.ok || !data || data.status !== 'ok') {
                mensaje.textContent = data?.message || 'No se pudo generar el reporte operativo.';
                return;
            }
            mostrar(data);
            mensaje.textContent = data.total_ordenes ? '' : 'No hay órdenes para el período seleccionado.';
            resultado.hidden = false;
            imprimir.disabled = false;
        } catch (error) {
            if (!signal.aborted) mensaje.textContent = 'No se pudo cargar el reporte. Verifica los filtros e intenta nuevamente.';
        }
    }

    const partes = new Intl.DateTimeFormat('en', {
        year: 'numeric', month: '2-digit', day: '2-digit', timeZone: zona,
    }).formatToParts();
    const valores = Object.fromEntries(partes.map(({ type, value }) => [type, value]));
    form.elements.fecha.value = valores.year + '-' + valores.month + '-' + valores.day;
    form.addEventListener('submit', consultar);
    imprimir.addEventListener('click', () => window.print());
    consultar();
})();
