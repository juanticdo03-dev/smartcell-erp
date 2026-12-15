(() => {
    'use strict';

    const MAX_ETIQUETAS = 200;
    const MAX_COPIAS = 50;
    // A4 · 40: hoja adhesiva de 4 columnas × 10 filas (52,5 × 29,7 mm).
    const POR_HOJA_A4_40 = 40;
    const FORMATOS = ['58', '80', 'a4', 'a4-40'];
    const $ = id => document.getElementById(id);
    const productos = [];
    const seleccionados = new Set();
    const copias = new Map();
    let visibles = [];
    let datosCargados = false;
    let preparando = false;
    let vistaLista = false;
    let temporizadorToast = null;
    // El precio de compra solo llega al administrador (api/productos.php) y solo se ofrece en A4 · 40,
    // impreso junto al código (fuera de las barras, así que no cambia lo que lee el escáner).
    const esAdmin = document.getElementById('et-app')?.dataset.etAdmin === '1';
    const reducirMovimiento = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function animarContador(elemento, nuevo) {
        if (!elemento || elemento.textContent === String(nuevo)) return;
        elemento.textContent = String(nuevo);
        elemento.classList.remove('et-pulso');
        // Reiniciar una animación corta cuando cambia la selección.
        void elemento.offsetWidth;
        if (!reducirMovimiento) elemento.classList.add('et-pulso');
    }

    function actualizarPasos() {
        const paso = vistaLista ? 3 : seleccionados.size ? 2 : 1;
        for (let i = 1; i <= 3; i++) {
            const nodo = $(`et-paso-${i}`);
            if (!nodo) continue;
            nodo.classList.toggle('et-paso--activo', paso === i);
            nodo.classList.toggle('et-paso--completo', paso > i);
            if (paso === i) nodo.setAttribute('aria-current', 'step');
            else nodo.removeAttribute('aria-current');
        }
        const barra = $('et-progreso-barra');
        if (barra) barra.style.width = paso === 1 ? '12%' : paso === 2 ? '56%' : '100%';
    }

    function mostrarToast(mensaje, error = false) {
        const toast = $('et-toast');
        if (!toast) return;
        clearTimeout(temporizadorToast);
        $('et-toast-texto').textContent = mensaje;
        $('et-toast-icono').textContent = error ? '!' : '✓';
        toast.dataset.error = error ? '1' : '0';
        toast.hidden = false;
        toast.classList.remove('et-toast--visible');
        void toast.offsetWidth;
        toast.classList.add('et-toast--visible');
        temporizadorToast = setTimeout(() => {
            toast.classList.remove('et-toast--visible');
            toast.hidden = true;
        }, error ? 6000 : 4000);
    }

    // Precio de compra sin ceros sobrantes: 3.00 -> "3"; si tiene céntimos se conservan: 512.40 -> "512.40".
    function costoCorto(valor) {
        const fijo = valor.toFixed(2);
        return fijo.endsWith('.00') ? fijo.slice(0, -3) : fijo;
    }

    function nombreFormato(formato) {
        if (formato === 'a4') return 'A4';
        if (formato === 'a4-40') return 'A4 · 40';
        return `${formato} mm`;
    }

    function crear(tag, clase = '', texto) {
        const el = document.createElement(tag);
        if (clase) el.className = clase;
        if (texto !== undefined) el.textContent = String(texto);
        return el;
    }

    function avisar(mensaje, error = false, desplazar = false, notificar = false) {
        const el = $('et-mensaje');
        if (!el) return;
        el.textContent = mensaje;
        el.dataset.error = error ? '1' : '0';
        el.classList.remove('et-mensaje--nuevo');
        void el.offsetWidth;
        if (!reducirMovimiento) el.classList.add('et-mensaje--nuevo');
        if (desplazar) el.scrollIntoView({ behavior: reducirMovimiento ? 'auto' : 'smooth', block: 'center' });
        if (error || notificar) mostrarToast(mensaje, error);
        if (error) console.warn('[SmartCell Etiquetas]', mensaje);
    }

    function mostrarVacio() {
        const hoja = $('et-sheet');
        const vacio = crear('div', 'et-empty');
        const icono = crear('div', 'et-empty-icon', '▧');
        const titulo = crear('strong', '', 'Tu vista previa aparecerá aquí');
        const texto = crear('span', '', 'Selecciona productos, elige el formato y pulsa «Previsualizar etiquetas».');
        vacio.append(icono, titulo, texto);
        hoja.replaceChildren(vacio);
        $('et-total-etiquetas').textContent = '0 etiquetas';
        vistaLista = false;
        actualizarPasos();
    }

    function invalidarVistaPrevia() {
        mostrarVacio();
    }

    function cantidadTotal() {
        return [...seleccionados].reduce((total, id) => total + (copias.get(id) || 1), 0);
    }

    function actualizarResumen() {
        const total = cantidadTotal();
        const elegidos = seleccionados.size;
        $('et-resumen').textContent = `${elegidos} producto${elegidos === 1 ? '' : 's'} seleccionado${elegidos === 1 ? '' : 's'} · ${total} etiqueta${total === 1 ? '' : 's'}`;
        const todos = visibles.length > 0 && visibles.every(p => seleccionados.has(p.id));
        $('et-elegir-visibles').querySelector('span').textContent = todos
            ? 'Deseleccionar visibles' : 'Seleccionar visibles';
        animarContador($('et-metrica-productos'), datosCargados ? productos.length : '—');
        animarContador($('et-metrica-seleccionados'), elegidos);
        animarContador($('et-metrica-copias'), total);
        const resultados = $('et-resultados');
        if (resultados) resultados.textContent = `${visibles.length} resultado${visibles.length === 1 ? '' : 's'}`;
        actualizarPasos();
    }

    function filtrar() {
        const consulta = $('et-buscar').value.trim().toLocaleLowerCase('es');
        const categoria = $('et-categoria').value;
        const soloStock = $('et-con-stock').checked;
        visibles = productos.filter(p =>
            (!consulta || `${p.code} ${p.name}`.toLocaleLowerCase('es').includes(consulta)) &&
            (!categoria || p.category === categoria) &&
            (!soloStock || p.quantity > 0)
        );
        dibujarTabla();
    }

    function dibujarTabla() {
        const cuerpo = $('et-productos');
        cuerpo.replaceChildren();
        if (!visibles.length) {
            const fila = crear('tr');
            const celda = crear('td');
            celda.colSpan = 5;
            const vacio = crear('div', 'et-sin-resultados');
            vacio.append(
                crear('strong', '', datosCargados ? 'No hay coincidencias' : 'Cargando inventario…'),
                crear('span', '', datosCargados ? 'Prueba otro término de búsqueda o restablece los filtros.' : 'Consultando los productos registrados.')
            );
            celda.append(vacio);
            fila.append(celda);
            cuerpo.append(fila);
        }
        const fragmento = document.createDocumentFragment();
        for (const p of visibles) {
            const fila = crear('tr', 'et-fila');
            fila.classList.toggle('et-fila--seleccionada', seleccionados.has(p.id));
            const tdElegir = crear('td');
            const casilla = crear('input');
            casilla.type = 'checkbox';
            casilla.id = `et-sel-${p.id}`;
            casilla.name = `et_sel_${p.id}`;
            casilla.checked = seleccionados.has(p.id);
            casilla.setAttribute('aria-label', `Seleccionar ${p.name}`);
            casilla.addEventListener('change', () => {
                if (casilla.checked) seleccionados.add(p.id);
                else seleccionados.delete(p.id);
                fila.classList.toggle('et-fila--seleccionada', casilla.checked);
                invalidarVistaPrevia();
                actualizarResumen();
            });
            tdElegir.append(casilla);

            const tdNombre = crear('td');
            tdNombre.append(
                crear('div', 'et-producto-nombre', p.name),
                crear('div', 'et-producto-categoria', p.category)
            );
            const tdCodigo = crear('td');
            tdCodigo.append(crear('code', 'et-codigo', p.code || 'Sin código'));
            const tdStock = crear('td');
            const stock = crear('span', `et-stock ${p.quantity > 0 ? 'et-stock--disponible' : 'et-stock--agotado'}`, p.quantity > 0 ? `${p.quantity} disponibles` : 'Agotado');
            tdStock.append(stock);
            const tdCopias = crear('td');
            const campo = crear('input');
            campo.type = 'number';
            campo.id = `et-copias-${p.id}`;
            campo.name = `et_copias_${p.id}`;
            campo.min = '1';
            campo.max = String(MAX_COPIAS);
            campo.step = '1';
            campo.value = String(copias.get(p.id) || 1);
            campo.setAttribute('aria-label', `Copias de ${p.name}`);
            campo.addEventListener('change', () => {
                const n = Number(campo.value);
                if (!Number.isInteger(n) || n < 1 || n > MAX_COPIAS) {
                    campo.value = String(copias.get(p.id) || 1);
                    avisar(`Las copias deben estar entre 1 y ${MAX_COPIAS}.`, true);
                    return;
                }
                copias.set(p.id, n);
                invalidarVistaPrevia();
                actualizarResumen();
            });
            tdCopias.append(campo);
            fila.append(tdElegir, tdNombre, tdCodigo, tdStock, tdCopias);
            fila.addEventListener('click', (evento) => {
                // Permitir seleccionar pulsando cualquier lugar de la fila salvo controles.
                if (evento.target.closest('input, button, a, label')) return;
                casilla.click();
            });
            fragmento.append(fila);
        }
        cuerpo.append(fragmento);
        actualizarResumen();
    }

    async function cargarProductos() {
        try {
            const respuesta = await fetch('../api/productos.php', {
                credentials: 'same-origin', cache: 'no-store'
            });
            if (!respuesta.ok) throw new Error(`El inventario respondió con HTTP ${respuesta.status}. Comprueba tu sesión.`);
            const json = await respuesta.json();
            if (json.status !== 'ok' || !Array.isArray(json.data)) {
                throw new Error(json.message || 'La API de productos no devolvió una lista válida.');
            }
            productos.length = 0;
            for (const item of json.data) {
                const id = String(item.id ?? '');
                if (!id) continue;
                productos.push({
                    id,
                    code: String(item.code ?? '').trim(),
                    name: String(item.name ?? ''),
                    category: String(item.category ?? 'Sin categoría'),
                    quantity: Number(item.quantity) || 0,
                    sale_price: Number(item.sale_price) || 0,
                    cost_price: esAdmin && item.cost_price !== undefined && item.cost_price !== null
                        ? Number(item.cost_price) || 0
                        : null
                });
            }
            const categorias = [...new Set(productos.map(p => p.category))]
                .sort((a, b) => a.localeCompare(b, 'es'));
            $('et-categoria').replaceChildren(new Option('Todas las categorías', ''));
            categorias.forEach(c => $('et-categoria').add(new Option(c, c)));
            datosCargados = true;
            filtrar();
            avisar(`${productos.length} productos disponibles para etiquetar.`);
        } catch (error) {
            datosCargados = true;
            $('et-productos').replaceChildren();
            const fila = crear('tr');
            const celda = crear('td', '', 'No fue posible cargar los productos. Verifica tu sesión y conexión.');
            celda.colSpan = 5;
            fila.append(celda);
            $('et-productos').append(fila);
            avisar(error.message || 'Error al cargar productos.', true, true);
        }
    }

    // Si la CDN principal no respondió, prueba otra CDN sin modificar el ERP.
    function cargarScript(url) {
        return new Promise(resolve => {
            const script = document.createElement('script');
            script.src = url;
            script.async = true;
            let terminado = false;
            const terminar = ok => {
                if (terminado) return;
                terminado = true;
                clearTimeout(temporizador);
                if (!ok) script.remove();
                resolve(ok);
            };
            const temporizador = setTimeout(() => terminar(false), 7000);
            script.onload = () => terminar(true);
            script.onerror = () => terminar(false);
            document.head.append(script);
        });
    }

    async function asegurarLibreria(global, direcciones) {
        if (typeof window[global] === 'function') return true;
        for (const url of direcciones) {
            await cargarScript(url);
            if (typeof window[global] === 'function') return true;
        }
        return false;
    }

    async function asegurarGeneradores() {
        const qr = await asegurarLibreria('QRCode', [
            'https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js',
            'https://unpkg.com/qrcodejs@1.0.0/qrcode.min.js'
        ]);
        const barras = await asegurarLibreria('JsBarcode', [
            'https://cdnjs.cloudflare.com/ajax/libs/jsbarcode/3.11.6/JsBarcode.all.min.js',
            'https://unpkg.com/jsbarcode@3.11.6/dist/JsBarcode.all.min.js'
        ]);
        if (!qr || !barras) {
            throw new Error('No se cargó la librería de ' + (!qr ? 'QR' : 'código de barras') + '. Comprueba tu conexión a internet y recarga la página.');
        }
    }

    function codigoValido(producto) {
        return /^[\x20-\x7E]{1,64}$/.test(producto.code);
    }

    // Primero insertamos todas las etiquetas en el DOM y DESPUÉS dibujamos
    // los QR y las barras. Esto evita renderizar sobre nodos desconectados.
    function baseEtiqueta(producto, mostrarPrecio, compacta = false, mostrarCosto = false) {
        const etiqueta = crear('article', compacta ? 'et-label et-label--40' : 'et-label');
        etiqueta.append(crear('div', 'et-label-name', producto.name));
        const fila = crear('div', 'et-label-codes');
        const qr = crear('div', 'et-label-qr');
        qr.setAttribute('aria-label', `Código QR ${producto.code}`);
        const barra = crear('div', 'et-label-barcode');
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        barra.append(svg);
        if (compacta) {
            // En A4 · 40 el texto bajo las barras lo pone la etiqueta: el código y, separado
            // por un espacio y sin rótulo, el precio de compra (solo admin). Las barras solo codifican el código.
            const texto = crear('div', 'et-label-codigo');
            texto.append(crear('span', '', producto.code));
            // Si el producto no tiene precio de compra registrado (0), solo se imprime el código.
            if (mostrarCosto && producto.cost_price !== null && producto.cost_price > 0) {
                texto.append(crear('span', 'et-label-costo', costoCorto(producto.cost_price)));
            }
            barra.append(texto);
        }
        fila.append(qr, barra);
        etiqueta.append(fila);
        etiqueta.append(crear('div', 'et-label-price', mostrarPrecio ? `S/ ${producto.sale_price.toFixed(2)}` : ''));
        return { etiqueta, qr, svg, producto };
    }

    function actualizarTamanoPagina(formato) {
        let estilo = $('et-page-size');
        if (!estilo) {
            estilo = document.createElement('style');
            estilo.id = 'et-page-size';
            document.head.append(estilo);
        }
        const size = formato === '58' ? '58mm 45mm' : formato === '80' ? '80mm 45mm' : 'A4 portrait';
        // A4 · 40 ocupa la hoja completa: sin márgenes de página.
        const margin = formato === 'a4' ? '8mm' : '0';
        estilo.textContent = `@media print { @page { size: ${size}; margin: ${margin}; } }`;
    }

    async function esperarImagenesQR() {
        // QRCode.js puede convertir el canvas a imagen luego de dibujar el código.
        await new Promise(resolve => requestAnimationFrame(() => resolve()));
        const imagenes = [...$('et-sheet').querySelectorAll('.et-label-qr img')];
        await Promise.all(imagenes.map(img => new Promise(resolve => {
            if (img.complete) { resolve(); return; }
            const fin = () => { clearTimeout(t); resolve(); };
            const t = setTimeout(fin, 2000);
            img.addEventListener('load', fin, { once: true });
            img.addEventListener('error', fin, { once: true });
        })));
    }

    function bloqueoBotones(estado) {
        preparando = estado;
        $('et-vista-previa').disabled = estado;
        $('et-imprimir').disabled = estado;
        $('et-vista-previa').classList.toggle('et-boton--cargando', estado);
        $('et-imprimir').classList.toggle('et-boton--cargando', estado);
        $('et-vista-previa').querySelector('span').textContent = estado ? 'Generando…' : 'Previsualizar etiquetas';
        $('et-imprimir').querySelector('span').textContent = estado ? 'Preparando…' : 'Imprimir selección';
        $('et-vista-contenedor').setAttribute('aria-busy', estado ? 'true' : 'false');
    }

    async function preparar() {
        if (preparando) return false;
        const total = cantidadTotal();
        if (!total) {
            avisar('Selecciona al menos un producto antes de generar la vista previa.', true, true);
            mostrarVacio();
            return false;
        }
        if (total > MAX_ETIQUETAS) {
            avisar(`El máximo es de ${MAX_ETIQUETAS} etiquetas por impresión; seleccionaste ${total}.`, true, true);
            return false;
        }
        const elegidos = productos.filter(p => seleccionados.has(p.id));
        const invalido = elegidos.find(p => !codigoValido(p));
        if (invalido) {
            avisar(`«${invalido.name}» no tiene un código compatible con CODE128. Revísalo en Inventario.`, true, true);
            return false;
        }
        const formato = $('et-formato').value;
        if (!FORMATOS.includes(formato)) {
            avisar('Formato de impresión no válido.', true, true);
            return false;
        }
        const mostrarPrecio = $('et-precio').checked;
        const compacta = formato === 'a4-40';
        const mostrarCosto = compacta && esAdmin && Boolean($('et-costo')?.checked);
        const hoja = $('et-sheet');
        bloqueoBotones(true);
        avisar('Generando vista previa de las etiquetas…');
        try {
            await asegurarGeneradores();
            const etiquetas = [];
            const fragmento = document.createDocumentFragment();
            for (const p of elegidos) {
                const n = copias.get(p.id) || 1;
                for (let i = 0; i < n; i++) {
                    const item = baseEtiqueta(p, mostrarPrecio, compacta, mostrarCosto);
                    etiquetas.push(item);
                }
            }
            if (compacta) {
                // Una página A4 por cada 40 etiquetas para que nunca se corran entre hojas.
                for (let i = 0; i < etiquetas.length; i += POR_HOJA_A4_40) {
                    const pagina = crear('div', 'et-pagina-40');
                    etiquetas.slice(i, i + POR_HOJA_A4_40).forEach(item => pagina.append(item.etiqueta));
                    fragmento.append(pagina);
                }
            } else {
                etiquetas.forEach(item => fragmento.append(item.etiqueta));
            }
            hoja.className = `et-sheet et-sheet--${formato}`;
            hoja.replaceChildren(fragmento);
            hoja.querySelectorAll('.et-label').forEach((etiqueta, indice) => {
                etiqueta.style.setProperty('--et-indice', String(Math.min(indice, 12)));
            });
            actualizarTamanoPagina(formato);

            // En A4 · 40 el QR se dibuja más grande y el CSS lo reduce a su tamaño físico (más nítido).
            const qrAncho = formato === '80' ? 84 : formato === '58' ? 65 : compacta ? 96 : 57;
            for (const item of etiquetas) {
                new window.QRCode(item.qr, {
                    text: item.producto.code,
                    width: qrAncho,
                    height: qrAncho,
                    colorDark: '#000000',
                    colorLight: '#ffffff',
                    correctLevel: window.QRCode.CorrectLevel.M
                });
                window.JsBarcode(item.svg, item.producto.code, {
                    format: 'CODE128',
                    lineColor: '#000000',
                    background: '#ffffff',
                    width: compacta ? 1 : 1.35,
                    height: compacta ? 30 : 34,
                    margin: 0,
                    displayValue: !compacta,
                    fontSize: 11,
                    textMargin: 2
                });
                if (compacta) {
                    // Que las barras escalen dentro de su caja (también al imprimir) y no se monten
                    // sobre el código de abajo. Escalar en horizontal mantiene la proporción entre barras.
                    const ancho = parseFloat(item.svg.getAttribute('width')) || 0;
                    const alto = parseFloat(item.svg.getAttribute('height')) || 0;
                    if (ancho && alto && !item.svg.getAttribute('viewBox')) {
                        item.svg.setAttribute('viewBox', `0 0 ${ancho} ${alto}`);
                    }
                    item.svg.setAttribute('preserveAspectRatio', 'none');
                    item.svg.removeAttribute('width');
                    item.svg.removeAttribute('height');
                }
            }
            await esperarImagenesQR();
            if (hoja.querySelectorAll('.et-label').length !== total) {
                throw new Error('El número de etiquetas generado no coincide con la selección.');
            }
            $('et-total-etiquetas').textContent = `${total} etiqueta${total === 1 ? '' : 's'}`;
            vistaLista = true;
            actualizarPasos();
            avisar(`Vista previa lista: ${total} etiqueta${total === 1 ? '' : 's'} (${nombreFormato(formato)}).`, false, false, true);
            $('et-vista-contenedor').scrollIntoView({ behavior: reducirMovimiento ? 'auto' : 'smooth', block: 'start' });
            return true;
        } catch (error) {
            mostrarVacio();
            avisar(`No fue posible generar la vista previa: ${error.message}`, true, true);
            console.error('[SmartCell Etiquetas]', error);
            return false;
        } finally {
            bloqueoBotones(false);
        }
    }

    async function imprimir() {
        if (await preparar()) {
            // El QR y el SVG ya están dibujados en elementos insertados en la página.
            window.print();
        }
    }

    function sincronizarTarjetasFormato() {
        const elegido = $('et-formato').value;
        document.querySelectorAll('#et-app [data-et-formato]').forEach(boton => {
            const activo = boton.dataset.etFormato === elegido;
            boton.classList.toggle('et-formato-tarjeta--activo', activo);
            boton.setAttribute('aria-pressed', String(activo));
        });
    }

    // La casilla del precio de compra (solo admin) y la ayuda solo aplican a A4 · 40.
    function sincronizarOpcionesFormato() {
        const compacta = $('et-formato').value === 'a4-40';
        const opcionCosto = $('et-costo-opcion');
        if (opcionCosto) opcionCosto.hidden = !compacta;
        const ayuda = $('et-ayuda-a4-40');
        if (ayuda) ayuda.hidden = !compacta;
    }

    function restablecerFiltros() {
        $('et-buscar').value = '';
        $('et-categoria').value = '';
        $('et-con-stock').checked = true;
        filtrar();
        avisar('Filtros restablecidos.', false, false, true);
    }

    function iniciar() {
        const requeridos = [
            'et-productos', 'et-sheet', 'et-mensaje', 'et-buscar', 'et-categoria',
            'et-con-stock', 'et-resumen', 'et-total-etiquetas', 'et-elegir-visibles',
            'et-limpiar', 'et-formato', 'et-precio', 'et-vista-previa',
            'et-imprimir', 'et-vista-contenedor', 'et-limpiar-filtros',
            'et-metrica-productos', 'et-metrica-seleccionados', 'et-metrica-copias',
            'et-toast', 'et-toast-texto', 'et-toast-cerrar', 'et-toast-icono'
        ];
        const faltantes = requeridos.filter(id => !$(id));
        if (faltantes.length) {
            console.error('[SmartCell Etiquetas] Faltan elementos HTML:', faltantes.join(', '));
            return;
        }
        mostrarVacio();
        $('et-buscar').addEventListener('input', filtrar);
        $('et-categoria').addEventListener('change', filtrar);
        $('et-con-stock').addEventListener('change', filtrar);
        $('et-formato').addEventListener('change', () => {
            sincronizarTarjetasFormato();
            sincronizarOpcionesFormato();
            invalidarVistaPrevia();
        });
        document.querySelectorAll('#et-app [data-et-formato]').forEach(boton => {
            boton.addEventListener('click', () => {
                if ($('et-formato').value === boton.dataset.etFormato) return;
                $('et-formato').value = boton.dataset.etFormato;
                $('et-formato').dispatchEvent(new Event('change'));
                mostrarToast(`Formato ${nombreFormato(boton.dataset.etFormato)} seleccionado.`);
            });
        });
        $('et-precio').addEventListener('change', invalidarVistaPrevia);
        $('et-costo')?.addEventListener('change', invalidarVistaPrevia);
        $('et-limpiar-filtros').addEventListener('click', restablecerFiltros);
        $('et-toast-cerrar').addEventListener('click', () => {
            clearTimeout(temporizadorToast);
            $('et-toast').hidden = true;
        });
        document.addEventListener('keydown', evento => {
            if (evento.key === '/' && !evento.ctrlKey && !evento.metaKey && !evento.altKey &&
                !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName) &&
                !document.activeElement?.isContentEditable) {
                evento.preventDefault();
                $('et-buscar').focus();
            }
            if (evento.key === 'Escape' && document.activeElement === $('et-buscar')) {
                $('et-buscar').value = '';
                filtrar();
                $('et-buscar').blur();
            }
        });
        sincronizarTarjetasFormato();
        sincronizarOpcionesFormato();
        $('et-elegir-visibles').addEventListener('click', () => {
            const todos = visibles.length > 0 && visibles.every(p => seleccionados.has(p.id));
            for (const p of visibles) {
                if (todos) seleccionados.delete(p.id);
                else seleccionados.add(p.id);
            }
            invalidarVistaPrevia();
            dibujarTabla();
        });
        $('et-limpiar').addEventListener('click', () => {
            seleccionados.clear();
            copias.clear();
            invalidarVistaPrevia();
            dibujarTabla();
            avisar('Selección limpiada.', false, false, true);
        });
        $('et-vista-previa').addEventListener('click', preparar);
        $('et-imprimir').addEventListener('click', imprimir);
        cargarProductos();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar, { once: true });
    } else {
        iniciar();
    }
})();