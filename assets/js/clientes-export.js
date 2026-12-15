/**
 * assets/js/clientes-export.js — Exportar el directorio de clientes a Excel o PDF.
 *
 * - Pide los datos a api/clientes_export.php (solo admin) con los filtros
 *   que estén escritos en la pantalla; sin filtros exporta a todos.
 * - Excel: genera un .xlsx con SheetJS (se carga solo al usarlo).
 * - PDF: arma una vista limpia (título, fecha, filtros y tabla) y abre el
 *   diálogo de impresión, donde se elige "Guardar como PDF".
 */
(function () {
    'use strict';

    const ENDPOINT = '../api/clientes_export.php';
    const SHEETJS_URL = 'https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js';
    const PRINT_ID = 'clientesPrintArea';
    const PRINT_CLASS = 'clientes-imprimiendo';

    const FILTROS = [
        { id: 'filtroCliNombre', param: 'nombre', etiqueta: 'Nombre' },
        { id: 'filtroCliDni', param: 'dni', etiqueta: 'DNI / RUC' },
        { id: 'filtroCliTel', param: 'telefono', etiqueta: 'Teléfono' },
    ];

    function leerFiltros() {
        return FILTROS.map(f => {
            const input = document.getElementById(f.id);
            return { ...f, valor: input ? input.value.trim() : '' };
        });
    }

    function describirFiltros(filtros) {
        const activos = filtros.filter(f => f.valor !== '');
        return activos.length
            ? activos.map(f => `${f.etiqueta}: "${f.valor}"`).join(' · ')
            : 'Ninguno (todos los clientes)';
    }

    function avisar(icono, titulo, texto) {
        if (window.Swal) {
            Swal.fire({ icon: icono, title: titulo, text: texto, confirmButtonColor: '#4f46e5' });
        } else {
            alert(`${titulo}\n${texto}`);
        }
    }

    function bloquearBoton(boton, cargando) {
        if (!boton) return;
        boton.disabled = cargando;
        boton.classList.toggle('opacity-60', cargando);
        boton.setAttribute('aria-busy', cargando ? 'true' : 'false');
    }

    async function obtenerDatos(filtros) {
        const params = new URLSearchParams();
        filtros.forEach(f => { if (f.valor !== '') params.set(f.param, f.valor); });

        const res = await fetch(`${ENDPOINT}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        let json = null;
        try { json = await res.json(); } catch (e) { /* respuesta no JSON */ }

        if (!res.ok || !json || json.status !== 'ok') {
            throw new Error((json && json.message) || 'No se pudo obtener la lista de clientes.');
        }
        return json;
    }

    function cargarSheetJS() {
        if (window.XLSX) return Promise.resolve(window.XLSX);
        if (window.__scSheetJsPromise) return window.__scSheetJsPromise;

        window.__scSheetJsPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = SHEETJS_URL;
            script.async = true;
            script.onload = () => (window.XLSX ? resolve(window.XLSX) : reject(new Error('SheetJS no disponible.')));
            script.onerror = () => {
                window.__scSheetJsPromise = null;
                script.remove();
                reject(new Error('No se pudo cargar la librería de Excel. Revisa tu conexión a internet.'));
            };
            document.head.appendChild(script);
        });
        return window.__scSheetJsPromise;
    }

    function sufijoFecha() {
        const d = new Date();
        const p = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}_${p(d.getHours())}${p(d.getMinutes())}`;
    }

    // ------------------------------------------------------------------
    // EXCEL
    // ------------------------------------------------------------------
    async function exportarExcel(boton) {
        bloquearBoton(boton, true);
        try {
            const filtros = leerFiltros();
            const [json, XLSX] = await Promise.all([obtenerDatos(filtros), cargarSheetJS()]);

            if (!json.data.length) {
                avisar('info', 'Sin resultados', 'No hay clientes que coincidan con los filtros.');
                return;
            }

            const encabezado = ['N°', 'DNI / RUC', 'Tipo', 'Cliente', 'Teléfono', 'Fecha de registro'];
            const filas = [
                ['Directorio de clientes — SmartCell'],
                [`Generado: ${json.generado_en}`],
                [`Filtros: ${describirFiltros(filtros)}`],
                [`Total: ${json.total} cliente(s)`],
                [],
                encabezado,
                ...json.data.map((c, i) => [i + 1, c.documento, c.tipo_documento, c.cliente, c.telefono, c.registrado]),
            ];

            const hoja = XLSX.utils.aoa_to_sheet(filas);
            hoja['!cols'] = [{ wch: 6 }, { wch: 14 }, { wch: 6 }, { wch: 42 }, { wch: 13 }, { wch: 17 }];
            hoja['!merges'] = [0, 1, 2, 3].map(r => ({ s: { r, c: 0 }, e: { r, c: encabezado.length - 1 } }));
            const filaEncabezado = 5;
            hoja['!autofilter'] = {
                ref: XLSX.utils.encode_range({
                    s: { r: filaEncabezado, c: 0 },
                    e: { r: filaEncabezado + json.data.length, c: encabezado.length - 1 },
                }),
            };

            const libro = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(libro, hoja, 'Clientes');
            XLSX.writeFile(libro, `clientes_smartcell_${sufijoFecha()}.xlsx`);
        } catch (e) {
            avisar('error', 'No se pudo exportar', e.message);
        } finally {
            bloquearBoton(boton, false);
        }
    }

    // ------------------------------------------------------------------
    // PDF (impresión limpia)
    // ------------------------------------------------------------------
    function asegurarEstilosImpresion() {
        if (document.getElementById('clientesPrintStyles')) return;
        const style = document.createElement('style');
        style.id = 'clientesPrintStyles';
        style.textContent = `
            #${PRINT_ID} { display: none; }
            @media print {
                @page { size: A4 portrait; margin: 15mm 12mm; }
                /* El body de la app es "flex" (menú + contenido): al imprimir se pasa a bloque
                   para que la tabla use todo el ancho de la hoja y no quede en una esquina. */
                html, body.${PRINT_CLASS} { background: #fff !important; }
                body.${PRINT_CLASS} { display: block !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; }
                body.${PRINT_CLASS} > *:not(#${PRINT_ID}) { display: none !important; }
                body.${PRINT_CLASS} > #${PRINT_ID} { display: block !important; width: 100% !important; max-width: none !important; margin: 0 !important; }
                #${PRINT_ID} { box-sizing: border-box; padding: 0 1px; font-family: Arial, Helvetica, sans-serif; color: #111; font-size: 10.5pt; }
                #${PRINT_ID} h1 { font-size: 15pt; margin: 0 0 4pt; }
                #${PRINT_ID} .meta { font-size: 9pt; color: #444; margin: 0 0 2pt; }
                #${PRINT_ID} table { width: 100%; border-collapse: collapse; margin-top: 8pt; table-layout: fixed; }
                #${PRINT_ID} thead { display: table-header-group; }
                #${PRINT_ID} tr { page-break-inside: avoid; }
                #${PRINT_ID} th, #${PRINT_ID} td { border: 1px solid #bbb; padding: 3pt 5pt; text-align: left; vertical-align: top;
                                                    overflow-wrap: anywhere; word-break: break-word; }
                #${PRINT_ID} col.c-num { width: 7%; }  #${PRINT_ID} col.c-doc { width: 16%; }
                #${PRINT_ID} col.c-cli { width: 47%; } #${PRINT_ID} col.c-tel { width: 15%; }
                #${PRINT_ID} col.c-reg { width: 15%; }
                #${PRINT_ID} th { background: #eee !important; font-size: 9pt; text-transform: uppercase;
                                  -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                #${PRINT_ID} td.num { text-align: right; }
                #${PRINT_ID} td.doc { font-family: "Courier New", monospace; white-space: nowrap; }
            }
        `;
        document.head.appendChild(style);
    }

    function esc(valor) {
        return window.escapeHtml ? window.escapeHtml(String(valor ?? '')) : String(valor ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function limpiarImpresion() {
        document.body.classList.remove(PRINT_CLASS);
        const area = document.getElementById(PRINT_ID);
        if (area) area.remove();
    }

    async function exportarPdf(boton) {
        bloquearBoton(boton, true);
        try {
            const filtros = leerFiltros();
            const json = await obtenerDatos(filtros);

            if (!json.data.length) {
                avisar('info', 'Sin resultados', 'No hay clientes que coincidan con los filtros.');
                return;
            }

            asegurarEstilosImpresion();
            limpiarImpresion();

            const area = document.createElement('div');
            area.id = PRINT_ID;
            area.innerHTML = `
                <h1>Directorio de clientes — SmartCell</h1>
                <p class="meta">Generado: ${esc(json.generado_en)}</p>
                <p class="meta">Filtros: ${esc(describirFiltros(filtros))}</p>
                <p class="meta">Total: ${esc(json.total)} cliente(s)</p>
                <table>
                    <colgroup><col class="c-num"><col class="c-doc"><col class="c-cli"><col class="c-tel"><col class="c-reg"></colgroup>
                    <thead>
                        <tr><th>N°</th><th>DNI / RUC</th><th>Cliente</th><th>Teléfono</th><th>Registro</th></tr>
                    </thead>
                    <tbody>
                        ${json.data.map((c, i) => `
                            <tr>
                                <td class="num">${i + 1}</td>
                                <td class="doc">${esc(c.documento)}</td>
                                <td>${esc(c.cliente)}</td>
                                <td>${esc(c.telefono || '—')}</td>
                                <td>${esc(c.registrado)}</td>
                            </tr>`).join('')}
                    </tbody>
                </table>`;
            document.body.appendChild(area);
            document.body.classList.add(PRINT_CLASS);

            const titulo = document.title;
            document.title = `clientes_smartcell_${sufijoFecha()}`;
            window.addEventListener('afterprint', () => {
                document.title = titulo;
                limpiarImpresion();
            }, { once: true });
            window.print();
        } catch (e) {
            limpiarImpresion();
            avisar('error', 'No se pudo exportar', e.message);
        } finally {
            bloquearBoton(boton, false);
        }
    }

    document.addEventListener('click', ev => {
        const boton = ev.target.closest('[data-export-clientes]');
        if (!boton) return;
        ev.preventDefault();
        if (boton.disabled) return;
        if (boton.dataset.exportClientes === 'excel') exportarExcel(boton);
        if (boton.dataset.exportClientes === 'pdf') exportarPdf(boton);
    });
})();
