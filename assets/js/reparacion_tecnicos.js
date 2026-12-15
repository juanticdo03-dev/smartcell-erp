// assets/js/reparacion_tecnicos.js
// Técnicos de cada orden de reparación (feature/matias-tecnicosrep).
// Expone dos funciones que usa pages/reparaciones.php:
//   tecnicosCeldaHtml(orden)      -> HTML de la columna "Técnico" de la lista (principal + "+N")
//   abrirModalTecnicos(idOrden)   -> ventana para asignar, cambiar, quitar y elegir el técnico principal
// Todo se hace contra api/reparacion_tecnicos.php.
(function () {
    'use strict';

    const ENDPOINT = '../api/reparacion_tecnicos.php';

    // Técnicos por orden: { idOrden: [{id, name, principal}] }. null = todavía no se cargó.
    window.__tecPorOrden = null;

    function esc(valor) {
        return String(valor === null || valor === undefined ? '' : valor).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function refrescarLista() {
        try {
            if (typeof todasReparaciones !== 'undefined' && todasReparaciones.length && typeof filtrarReparaciones === 'function') {
                filtrarReparaciones();
            }
        } catch (e) {
            // la lista aún no existe: se dibujará sola cuando termine de cargar
        }
    }

    async function cargarResumen() {
        try {
            const res = await fetch(ENDPOINT + '?resumen=1', { cache: 'no-store', credentials: 'same-origin' });
            const json = await res.json();
            if (!res.ok || json.status !== 'ok') throw new Error(json.message || 'Respuesta no válida.');
            window.__tecPorOrden = Array.isArray(json.data) ? {} : (json.data || {});
            refrescarLista();
        } catch (e) {
            console.error('Técnicos de las órdenes:', e);
        }
    }

    window.tecnicosCeldaHtml = function (orden) {
        const mapa = window.__tecPorOrden;
        if (mapa === null) {
            // el resumen todavía no llegó: se muestra el técnico que trae la lista
            return (orden.technician_name && orden.technician_name !== 'Sin asignar') ? esc(orden.technician_name) : '—';
        }
        const lista = mapa[orden.id] || [];
        if (!lista.length) return '—';

        const principal = lista.find(function (t) { return t.principal; }) || lista[0];
        const extra = lista.length - 1;
        const titulo = lista.map(function (t) { return t.name + (t.principal ? ' (principal)' : ''); }).join(', ');
        const insignia = extra > 0
            ? ' <span class="ml-1 px-1.5 py-0.5 rounded-full bg-indigo-50 text-indigo-600 text-[10px] font-semibold">+' + extra + '</span>'
            : '';
        return '<span title="' + esc(titulo) + '">' + esc(principal.name) + insignia + '</span>';
    };

    function actualizarResumenLocal(detalle) {
        if (window.__tecPorOrden === null) {
            cargarResumen();
            return;
        }
        if (detalle.tecnicos.length) {
            window.__tecPorOrden[detalle.repair_id] = detalle.tecnicos.map(function (t) {
                return { id: t.technician_id, name: t.name, principal: t.is_primary };
            });
        } else {
            delete window.__tecPorOrden[detalle.repair_id];
        }
        refrescarLista();
    }

    async function confirmar(titulo, texto, textoBoton) {
        if (window.Swal) {
            const r = await Swal.fire({
                icon: 'question', title: titulo, text: texto, showCancelButton: true,
                confirmButtonText: textoBoton, cancelButtonText: 'Cancelar',
                didOpen: function (popup) {
                    if (popup.parentElement) popup.parentElement.style.setProperty('z-index', '1000001', 'important');
                }
            });
            return r.isConfirmed;
        }
        return window.confirm(texto);
    }

    window.abrirModalTecnicos = function (idOrden) {
        const previo = document.getElementById('modalTecnicosRep');
        if (previo) previo.remove();

        let detalle = null;       // respuesta de la API (null = cargando)
        let aviso = null;         // { tipo: 'ok' | 'error', texto }
        let cambiandoId = null;   // técnico cuyo selector de "Cambiar" está abierto
        let enCurso = false;      // hay una petición en marcha

        const overlay = document.createElement('div');
        overlay.id = 'modalTecnicosRep';
        overlay.className = 'fixed inset-0 bg-slate-900/40 flex items-center justify-center p-4';
        overlay.style.zIndex = '100000';
        overlay.innerHTML = '<div role="dialog" aria-modal="true" aria-labelledby="tecRepTitulo" tabindex="-1" ' +
            'class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90vh] overflow-y-auto p-5 outline-none"></div>';
        document.body.appendChild(overlay);
        const caja = overlay.firstChild;

        function cerrar() {
            document.removeEventListener('keydown', alTeclear);
            overlay.remove();
        }

        function alTeclear(e) {
            if (e.key === 'Escape' && !document.querySelector('.swal2-container')) cerrar();
        }

        function opciones(lista) {
            return lista.map(function (t) {
                return '<option value="' + t.technician_id + '">' + esc(t.name) + ' · ' + esc(t.specialty) + '</option>';
            }).join('');
        }

        function pintar() {
            const deshabilitado = enCurso ? ' disabled' : '';
            let html = '<div class="flex items-start justify-between gap-3 mb-3">' +
                '<div><h3 id="tecRepTitulo" class="text-base font-bold text-slate-900">Técnicos de la orden</h3>' +
                '<p class="text-xs font-mono text-slate-400">' + esc(detalle ? detalle.repair_code : '') + '</p></div>' +
                '<button type="button" data-accion="cerrar" aria-label="Cerrar" class="text-slate-400 hover:text-slate-700 text-xl leading-none cursor-pointer">&times;</button></div>';

            if (aviso) {
                const colores = aviso.tipo === 'ok'
                    ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                    : 'bg-rose-50 border-rose-200 text-rose-700';
                html += '<div role="alert" class="mb-3 text-xs border rounded-lg p-2 ' + colores + '">' + esc(aviso.texto) + '</div>';
            }

            if (!detalle) {
                html += aviso ? '' : '<p class="text-sm text-slate-400 py-6 text-center">Cargando…</p>';
                caja.innerHTML = html;
                return;
            }

            if (detalle.cerrada) {
                html += '<div class="mb-3 text-xs border rounded-lg p-2 bg-amber-50 border-amber-200 text-amber-700">' +
                    'La orden ya fue entregada o anulada: los técnicos no se pueden cambiar.</div>';
            }

            if (!detalle.tecnicos.length) {
                html += '<p class="text-sm text-slate-400 py-3">Esta orden no tiene técnicos asignados.</p>';
            } else {
                html += '<ul class="space-y-2 mb-4">';
                detalle.tecnicos.forEach(function (t) {
                    html += '<li class="border border-slate-200 rounded-xl p-3">' +
                        '<p class="text-sm font-semibold text-slate-900">' + esc(t.name) +
                        (t.is_primary ? ' <span class="ml-1 px-1.5 py-0.5 rounded-full bg-indigo-50 text-indigo-600 text-[10px] font-semibold">Principal</span>' : '') +
                        '</p><p class="text-[11px] text-slate-400">' + esc(t.specialty) + '</p>';

                    if (!detalle.cerrada) {
                        html += '<div class="mt-2 flex flex-wrap gap-1">';
                        if (!t.is_primary) {
                            html += '<button type="button"' + deshabilitado + ' data-accion="principal" data-id="' + t.technician_id + '" class="px-2 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 border border-indigo-200 rounded-lg cursor-pointer disabled:opacity-50">Hacer principal</button>';
                        }
                        html += '<button type="button"' + deshabilitado + ' data-accion="abrir-cambio" data-id="' + t.technician_id + '" class="px-2 py-1 text-[11px] font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg cursor-pointer disabled:opacity-50">Cambiar</button>' +
                            '<button type="button"' + deshabilitado + ' data-accion="quitar" data-id="' + t.technician_id + '" class="px-2 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 border border-rose-200 rounded-lg cursor-pointer disabled:opacity-50">Quitar</button></div>';

                        if (cambiandoId === t.technician_id) {
                            html += detalle.disponibles.length
                                ? '<div class="mt-2 flex gap-2"><select id="tecRepNuevo" class="flex-1 min-w-0 p-2 border border-slate-200 rounded-lg text-xs bg-white">' + opciones(detalle.disponibles) + '</select>' +
                                  '<button type="button"' + deshabilitado + ' data-accion="confirmar-cambio" data-id="' + t.technician_id + '" class="px-2 py-1 text-[11px] font-semibold text-white bg-indigo-600 rounded-lg cursor-pointer disabled:opacity-50">Guardar</button>' +
                                  '<button type="button" data-accion="cancelar-cambio" class="px-2 py-1 text-[11px] font-semibold text-slate-500 cursor-pointer">Cancelar</button></div>'
                                : '<p class="mt-2 text-[11px] text-slate-400">No hay otros técnicos activos disponibles.</p>';
                        }
                    }
                    html += '</li>';
                });
                html += '</ul>';
            }

            if (!detalle.cerrada) {
                if (detalle.tecnicos.length >= detalle.maximo) {
                    html += '<p class="text-[11px] text-slate-400">Se alcanzó el máximo de ' + detalle.maximo + ' técnicos por orden.</p>';
                } else if (!detalle.disponibles.length) {
                    html += '<p class="text-[11px] text-slate-400">No hay más técnicos activos para agregar.</p>';
                } else {
                    html += '<label for="tecRepAgregar" class="block text-xs font-semibold text-slate-600 mb-1">Agregar técnico</label>' +
                        '<div class="flex gap-2"><select id="tecRepAgregar" class="flex-1 min-w-0 p-2 border border-slate-200 rounded-lg text-xs bg-white">' + opciones(detalle.disponibles) + '</select>' +
                        '<button type="button"' + deshabilitado + ' data-accion="agregar" class="px-3 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg cursor-pointer disabled:opacity-50">Agregar</button></div>';
                }
            }

            html += '<div class="mt-4 text-right"><button type="button" data-accion="cerrar" class="px-3 py-2 text-xs font-semibold text-slate-600 border border-slate-200 rounded-lg cursor-pointer">Cerrar</button></div>';
            caja.innerHTML = html;
        }

        async function cargar() {
            try {
                const res = await fetch(ENDPOINT + '?repair_id=' + encodeURIComponent(idOrden), { cache: 'no-store', credentials: 'same-origin' });
                const json = await res.json();
                if (res.status === 401 || res.status === 403) throw new Error('Su sesión expiró o no tiene permiso. Inicie sesión de nuevo.');
                if (!res.ok || json.status !== 'ok') throw new Error(json.message || 'No se pudieron cargar los técnicos.');
                detalle = json.data;
            } catch (e) {
                aviso = { tipo: 'error', texto: e instanceof TypeError ? 'No hay conexión con el servidor.' : e.message };
            }
            pintar();
        }

        async function enviar(datos) {
            if (enCurso) return;
            enCurso = true;
            aviso = null;
            pintar();
            try {
                const cuerpo = new FormData();
                Object.keys(datos).forEach(function (k) { cuerpo.append(k, datos[k]); });
                cuerpo.append('repair_id', idOrden);

                const res = await fetch(ENDPOINT, { method: 'POST', body: cuerpo, credentials: 'same-origin' });
                let json = null;
                try {
                    json = await res.json();
                } catch (e) {
                    throw new Error('El servidor respondió algo inesperado (código ' + res.status + ').');
                }
                if (res.status === 401 || res.status === 403) throw new Error('Su sesión expiró o no tiene permiso. Inicie sesión de nuevo.');
                if (!res.ok || json.status !== 'ok') throw new Error(json.message || 'No se pudo guardar el cambio.');

                detalle = json.data;
                cambiandoId = null;
                aviso = { tipo: 'ok', texto: json.message };
                actualizarResumenLocal(detalle);
            } catch (e) {
                aviso = { tipo: 'error', texto: e instanceof TypeError ? 'No hay conexión con el servidor.' : e.message };
            } finally {
                enCurso = false;
                pintar();
            }
        }

        overlay.addEventListener('click', async function (e) {
            if (e.target === overlay) { cerrar(); return; }
            const boton = e.target.closest('[data-accion]');
            if (!boton || boton.disabled) return;

            const accion = boton.dataset.accion;
            const id = boton.dataset.id;

            if (accion === 'cerrar') return cerrar();
            if (accion === 'abrir-cambio') { cambiandoId = Number(id); aviso = null; return pintar(); }
            if (accion === 'cancelar-cambio') { cambiandoId = null; return pintar(); }
            if (accion === 'agregar') {
                return enviar({ action: 'asignar', technician_id: overlay.querySelector('#tecRepAgregar').value });
            }
            if (accion === 'confirmar-cambio') {
                return enviar({ action: 'reemplazar', technician_id: id, new_technician_id: overlay.querySelector('#tecRepNuevo').value });
            }
            if (accion === 'principal') return enviar({ action: 'principal', technician_id: id });
            if (accion === 'quitar') {
                const tecnico = detalle.tecnicos.find(function (t) { return String(t.technician_id) === id; });
                const ok = await confirmar('¿Quitar técnico?', 'Se quitará a ' + (tecnico ? tecnico.name : 'este técnico') + ' de la orden.', 'Quitar');
                if (ok) enviar({ action: 'quitar', technician_id: id });
            }
        });

        document.addEventListener('keydown', alTeclear);
        pintar();
        caja.focus();
        cargar();
    };

    cargarResumen();
})();
