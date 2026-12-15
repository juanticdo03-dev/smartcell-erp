/* Presentación financiera existente del equipo; integración NEXUS sin modificar cálculos del servidor. */
        const mesPorDefecto = document.getElementById('filtroMesDashboard')?.value || new Date().toISOString().slice(0, 7);
        let estadoFiltro = {
            categoria: 'ganancia',
            periodo: 'mes',
            mes: mesPorDefecto
        };
        let datosDashboardActual = {};
        let ultimaPeticionDashboard = 0;

        function formatoMoneda(valor) {
            return `S/ ${(Number(valor) || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }

        function escaparHtml(valor) {
            return String(valor ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
        }

        function mostrarErrorDashboard(mensaje) {
            document.dispatchEvent(new CustomEvent('smartcell:dashboard-state', {detail: 'error'}));
            const box = document.getElementById('alertaErrorDashboard');
            const txt = document.getElementById('textoErrorDashboard');
            if (box && txt) {
                txt.textContent = mensaje;
                box.classList.remove('hidden');
                const estado = document.getElementById('estadoMetricas');
                if (estado) estado.textContent = Object.keys(datosDashboardActual).length ? 'No se pudo actualizar; se conservan las últimas cifras confirmadas.' : 'Sin información confirmada; pulsa Reintentar.';
            }
        }

        function ocultarErrorDashboard() {
            const box = document.getElementById('alertaErrorDashboard');
            if (box) box.classList.add('hidden');
        }

        function cambiarCategoria(cat) {
            estadoFiltro.categoria = cat;
            document.querySelectorAll('.tab-cat').forEach(btn => {
                const activo = btn.dataset.cat === cat;
                btn.setAttribute('aria-pressed', String(activo));
                btn.className = activo
                    ? 'tab-cat px-4 py-2 rounded-lg text-xs font-bold transition-all bg-indigo-600 text-white shadow-xs cursor-pointer'
                    : 'tab-cat px-4 py-2 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-900 cursor-pointer';
            });
            actualizarCifraDestacada();
        }

        function cambiarPeriodo(periodo) {
            estadoFiltro.periodo = periodo;
            document.querySelectorAll('.tab-time').forEach(btn => {
                const activo = btn.dataset.time === periodo;
                btn.setAttribute('aria-pressed', String(activo));
                btn.className = activo
                    ? 'tab-time px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 text-white cursor-pointer'
                    : 'tab-time px-3 py-1.5 rounded-lg text-xs font-bold text-slate-500 hover:text-slate-900 cursor-pointer';
            });
            const inputMes = document.getElementById('filtroMesDashboard');
            if (inputMes) {
                inputMes.classList.remove('border-indigo-500');
                inputMes.classList.add('border-slate-200');
            }
            cargarMetricas();
        }

        function cambiarMes(mesValor) {
            if (!mesValor) return;
            estadoFiltro.periodo = 'mes';
            estadoFiltro.mes = mesValor;
            document.querySelectorAll('.tab-time').forEach(btn => {
                btn.className = 'tab-time px-3 py-1.5 rounded-lg text-xs font-bold text-slate-500 hover:text-slate-900 cursor-pointer';
            });
            const inputMes = document.getElementById('filtroMesDashboard');
            if (inputMes) {
                inputMes.classList.remove('border-slate-200');
                inputMes.classList.add('border-indigo-500');
            }
            cargarMetricas();
        }

        function actualizarCifraDestacada() {
            const d = datosDashboardActual;
            const ingRep = Number(d.ingresos_reparaciones || 0);
            const ganRep = Number(d.ganancia_reparaciones || 0);
            const ingVen = Number(d.ingresos_ventas ?? d.ventas_hoy ?? 0);
            const ganVen = Number(d.ganancia_ventas ?? d.ganancia_mes ?? 0);

            const mapa = {
                ganancia: {
                    titulo: 'Ganancia Neta Consolidada',
                    valor: ganRep + ganVen,
                    sub: 'Suma de utilidad neta en reparaciones y ventas'
                },
                reparaciones: {
                    titulo: 'Ingresos Totales en Reparaciones',
                    valor: ingRep,
                    sub: `Ganancia neta de taller: ${formatoMoneda(ganRep)}`
                },
                ventas: {
                    titulo: 'Ingresos Totales en Ventas',
                    valor: ingVen,
                    sub: `Ganancia neta comercial: ${formatoMoneda(ganVen)}`
                }
            };

            const info = mapa[estadoFiltro.categoria] || mapa.ganancia;
            document.getElementById('etiquetaCifraDestacada').textContent = info.titulo;
            document.getElementById('cifraDestacadaValor').textContent = formatoMoneda(info.valor);
            document.getElementById('subtextoCifraDestacada').textContent = info.sub;

            const etiquetasPeriodo = {
                hoy: 'Hoy',
                ayer: 'Ayer',
                antier: 'Antier',
                mes: d.mes || estadoFiltro.mes || mesPorDefecto
            };
            document.getElementById('textoPeriodoActivo').textContent = etiquetasPeriodo[d.periodo || estadoFiltro.periodo] || 'Mes';
        }

        function renderizarRanking(idContenedor, items, sufijo = 'casos') {
            const el = document.getElementById(idContenedor);
            if (!el) return;
            if (!Array.isArray(items) || items.length === 0) {
                el.innerHTML = `<p class="py-6 text-center text-slate-400">Sin registros en este periodo.</p>`;
                return;
            }
            el.innerHTML = items.map((item, idx) => `
            <div class="py-3 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="w-6 h-6 rounded-lg bg-slate-100 border border-slate-200 text-[11px] font-bold text-slate-500 flex items-center justify-center shrink-0">
                        ${idx + 1}
                    </span>
                    <span class="font-semibold text-slate-800 truncate">${escaparHtml(item.nombre)}</span>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-100 text-indigo-600 font-bold text-[11px] shrink-0">
                    ${Number(item.total || 0)} ${sufijo}
                </span>
            </div>
        `).join('');
        }

        function renderizarDemorados(items) {
            const tbody = document.getElementById('tablaEquiposDemorados');
            if (!tbody) return;
            if (!Array.isArray(items) || items.length === 0) {
                tbody.innerHTML = `<tr><td colspan="5" class="py-8 text-center text-slate-400">No hay equipos demorados en taller.</td></tr>`;
                return;
            }
            tbody.innerHTML = items.map(r => {
                const dias = Number(r.dias || 0);
                const badgeClase = dias >= 7
                    ? 'bg-rose-50 text-rose-600 border-rose-200'
                    : 'bg-amber-50 text-amber-600 border-amber-200';
                return `
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="p-4 font-mono font-bold text-indigo-600">${escaparHtml(r.repair_code)}</td>
                    <td class="p-4 font-semibold text-slate-900">${escaparHtml(r.client_name)}</td>
                    <td class="p-4 text-slate-600">${escaparHtml(r.device_description)}</td>
                    <td class="p-4">
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 capitalize">
                            ${escaparHtml(String(r.status || '').replaceAll('_', ' '))}
                        </span>
                    </td>
                    <td class="p-4 text-right whitespace-nowrap">
                        <span style="display:inline-block; width:auto;" class="px-3 py-1 rounded-full text-[11px] font-bold border ${badgeClase}">
                            ${dias} día(s)
                        </span>
                    </td>
                </tr>
            `;
            }).join('');
        }

        // =====================================================
        // GRÁFICOS ORDERFIX (DONA + BARRAS)
        // =====================================================
        let instDona = null;
        let instBar = null;

        function renderizarGraficosOrderfix(d) {
            const est = d.estados_ordenes || {};
            const porReparar = Number(est.por_reparar || 0);
            const enProceso = Number(est.en_proceso || 0);
            const completadas = Number(est.completadas || 0);
            const total = porReparar + enProceso + completadas;

            document.getElementById('totalDonaOrdenes').textContent = total;
            document.getElementById('lblPorReparar').textContent = porReparar;
            document.getElementById('lblEnProceso').textContent = enProceso;
            document.getElementById('lblCompletadas').textContent = completadas;

            // Donut
            const ctxDona = document.getElementById('chartDonaOrdenes');
            if (ctxDona) {
                if (instDona) instDona.destroy();
                instDona = new Chart(ctxDona, {
                    type: 'doughnut',
                    data: {
                        labels: ['Por Reparar', 'En Proceso', 'Completadas'],
                        datasets: [{
                            data: total > 0 ? [porReparar, enProceso, completadas] : [1],
                            backgroundColor: total > 0 ? ['#0ea5e9', '#fbbf24', '#10b981'] : ['#1e293b'],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '72%',
                        plugins: { legend: { display: false } }
                    }
                });
            }

            // Barras verticales ventas mensuales
            const ctxBar = document.getElementById('chartVentasMensuales');
            if (ctxBar) {
                if (instBar) instBar.destroy();
                const serieAnual = Array.isArray(d.ventas_anuales) && d.ventas_anuales.length === 12
                    ? d.ventas_anuales
                    : Array(12).fill(0);

                instBar = new Chart(ctxBar, {
                    type: 'bar',
                    data: {
                        labels: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
                        datasets: [{
                            label: 'Ventas (S/)',
                            data: serieAnual,
                            backgroundColor: 'rgba(99, 102, 241, 0.85)',
                            hoverBackgroundColor: '#10b981',
                            borderRadius: 6,
                            borderSkipped: false,
                            barPercentage: 0.55
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: ctx => ` S/ ${Number(ctx.raw || 0).toLocaleString('es-PE', { minimumFractionDigits: 2 })}`
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: { color: '#94a3b8', font: { size: 11, weight: '600' } }
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: 'rgba(148, 163, 184, 0.08)' },
                                ticks: {
                                    color: '#94a3b8',
                                    font: { size: 10 },
                                    callback: val => 'S/ ' + Number(val).toLocaleString('es-PE')
                                }
                            }
                        }
                    }
                });
            }
        }

        async function cargarMetricas() {
            const peticion = ++ultimaPeticionDashboard;
            const estado = document.getElementById('estadoMetricas');
            if (estado) estado.textContent = 'Consultando cifras del sistema…';
            try {
                const params = new URLSearchParams({
                    periodo: estadoFiltro.periodo,
                    mes: estadoFiltro.mes
                });
                const res = await fetch(`api/dashboard.php?${params.toString()}`, {
                    cache: 'no-store',
                    headers: { 'Accept': 'application/json' }
                });

                const rawText = await res.text();
                if (peticion !== ultimaPeticionDashboard) return;
                let json = null;
                try {
                    json = JSON.parse(rawText);
                } catch (parseErr) {
                    console.error('Respuesta no válida del dashboard.');
                    mostrarErrorDashboard('No se pudieron cargar las métricas del panel.');
                    return;
                }

                if (!res.ok || !json || json.status !== 'ok' || !json.data) {
                    mostrarErrorDashboard(json?.message || 'No se pudieron cargar las métricas del panel.');
                    return;
                }

                const campos = ['ingresos_reparaciones','ganancia_reparaciones','ingresos_ventas','ganancia_ventas','costo_repuestos_reparaciones','ventas_hoy','total_ventas'];
                if (campos.some(key => json.data[key] == null || json.data[key] === '' || !Number.isFinite(Number(json.data[key])))) throw new Error('Cifras incompletas');
                ocultarErrorDashboard();
                datosDashboardActual = json.data;
                document.dispatchEvent(new CustomEvent('smartcell:dashboard-data', {detail: datosDashboardActual}));
                document.getElementById('kpiVentasHoy').textContent = formatoMoneda(json.data.ventas_hoy);
                document.getElementById('kpiVentasMonto').textContent = formatoMoneda(json.data.total_ventas);
                document.getElementById('kpiVentasHoyCant').textContent = `${Number(json.data.cantidad_ventas_hoy || 0)} operaciones`;
                document.getElementById('kpiHoraServidor').textContent = json.data.server_now || 'Hora no disponible';
                if (estado) estado.textContent = 'Información actualizada · fuente: registros del sistema';

                document.getElementById('kpiOrdenesTotales').textContent = datosDashboardActual.ordenes_totales ?? datosDashboardActual.equipos_taller ?? 0;
                document.getElementById('kpiStockBajo').textContent = datosDashboardActual.productos_alerta ?? 0;

                document.getElementById('finIngresosReparaciones').textContent = formatoMoneda(datosDashboardActual.ingresos_reparaciones || 0);
                document.getElementById('finGananciaReparaciones').textContent = formatoMoneda(datosDashboardActual.ganancia_reparaciones || 0);
                document.getElementById('finIngresosVentas').textContent = formatoMoneda(datosDashboardActual.ingresos_ventas ?? datosDashboardActual.ventas_hoy ?? 0);
                document.getElementById('finGananciaVentas').textContent = formatoMoneda(datosDashboardActual.ganancia_ventas ?? datosDashboardActual.ganancia_mes ?? 0);

                const costoRep = Number(datosDashboardActual.costo_repuestos_reparaciones || 0);
                const notaRepEl = document.getElementById('finGananciaReparacionesNota');
                if (notaRepEl) {
                    notaRepEl.textContent = costoRep > 0
                        ? `Costo repuestos descontado: ${formatoMoneda(costoRep)}`
                        : 'Ingresos menos costo de repuestos';
                }

                const sinCosto = Number(datosDashboardActual.ventas_sin_costo_periodo || 0);
                const notaVentasEl = document.getElementById('finGananciaVentasNota');
                if (notaVentasEl) {
                    notaVentasEl.textContent = sinCosto > 0
                        ? `${sinCosto} venta(s) sin costo registrado omitida(s)`
                        : 'Utilidad neta sobre costo de compra';
                }

                actualizarCifraDestacada();

                renderizarRanking('listaFallasFrecuentes', datosDashboardActual.fallas_frecuentes || [], 'casos');
                renderizarRanking('listaEquiposReparados', datosDashboardActual.equipos_mas_reparados || [], 'veces');
                renderizarRanking('listaServiciosRequeridos', datosDashboardActual.servicios_requeridos || [], 'servicios');
                renderizarRanking('listaRepuestosUsados', datosDashboardActual.repuestos_usados || [], 'unid.');
                renderizarDemorados(datosDashboardActual.equipos_demorados || []);

                renderizarGraficosOrderfix(datosDashboardActual);
            } catch (e) {
                if (peticion !== ultimaPeticionDashboard) return;
                console.error('No se pudieron actualizar las métricas del dashboard.');
                mostrarErrorDashboard('Error de conexión con el servidor.');
            }
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }


document.addEventListener('DOMContentLoaded', cargarMetricas);
