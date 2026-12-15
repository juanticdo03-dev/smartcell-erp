/* Notificaciones y cierre de sesión existentes del equipo, reutilizados en Inicio. */
        // Notificaciones internas (Canal 2 ERP)
        function togglePanelNotificaciones() {
            const panel = document.getElementById('panelNotifDropdown');
            if (!panel) return;
            const estabaOculto = panel.classList.contains('hidden');
            panel.classList.toggle('hidden');
            if (estabaOculto) {
                cargarNotificacionesIndex();
            }
        }

        async function cargarNotificacionesIndex() {
            try {
                const res = await fetch('api/notificaciones.php', { cache: 'no-store' });
                if (!res.ok) return;
                const json = await res.json();
                if (json.status !== 'ok') return;

                const badge = document.getElementById('badgeNotifCount');
                const totalNoLeidas = Number(json.unread_count || 0);
                if (badge) {
                    badge.textContent = totalNoLeidas > 99 ? '99+' : String(totalNoLeidas);
                    badge.classList.toggle('hidden', totalNoLeidas === 0);
                }

                const contenedor = document.getElementById('listaNotifPanel');
                if (!contenedor) return;

                const items = json.data || [];
                if (items.length === 0) {
                    contenedor.innerHTML = '<div class="p-6 text-center text-xs text-slate-400">No hay notificaciones registradas.</div>';
                    return;
                }

                contenedor.innerHTML = items.map(n => {
                    const noLeida = Number(n.is_read) === 0;
                    const bgClase = noLeida ? 'bg-indigo-50/50' : 'bg-white';
                    const btnWa = n.whatsapp_url
                        ? `<a href="${escapeHtml(n.whatsapp_url)}" target="_blank" rel="noopener noreferrer" onclick="marcarNotifLeidaIndex(${Number(n.id)})" class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[10px] font-bold">📲 WhatsApp</a>`
                        : `<span class="text-[10px] text-slate-400">Sin teléfono</span>`;

                    const btnLeida = noLeida
                        ? `<button type="button" onclick="marcarNotifLeidaIndex(${Number(n.id)})" class="text-[10px] font-semibold text-indigo-600 hover:underline cursor-pointer">✓ Leída</button>`
                        : '';

                    return `
                        <div class="p-3.5 ${bgClase} hover:bg-slate-50 transition-colors space-y-1.5">
                            <div class="flex items-start justify-between gap-2">
                                <p class="text-xs font-bold text-slate-800 leading-snug">${escapeHtml(n.title || 'Actualización')}</p>
                                ${noLeida ? '<span class="w-2 h-2 rounded-full bg-indigo-600 shrink-0 mt-1"></span>' : ''}
                            </div>
                            <p class="text-[11px] text-slate-600 leading-relaxed">${escapeHtml(n.message || '')}</p>
                            <div class="flex items-center justify-between pt-1">
                                <span class="text-[10px] text-slate-400">${escapeHtml(n.created_at || '')}</span>
                                <div class="flex items-center gap-2">
                                    ${btnWa}
                                    ${btnLeida}
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            } catch (e) {
                console.warn('No se pudieron cargar las notificaciones:', e);
            }
        }

        async function marcarNotifLeidaIndex(id) {
            try {
                await fetch('api/notificaciones.php', {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id })
                });
                cargarNotificacionesIndex();
            } catch (e) { }
        }

        async function marcarTodasNotifLeidas() {
            try {
                await fetch('api/notificaciones.php', {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ mark_all: true })
                });
                cargarNotificacionesIndex();
            } catch (e) { }
        }

        document.addEventListener('click', (e) => {
            const wrapper = document.getElementById('scNotifWrapper');
            const panel = document.getElementById('panelNotifDropdown');
            if (wrapper && panel && !wrapper.contains(e.target)) {
                panel.classList.add('hidden');
            }
        });

        async function cerrarSesion() {
            await fetch('api/auth.php?action=logout');
            window.location.href = 'login.php';
        }

        document.addEventListener('DOMContentLoaded', () => {
            if (typeof lucide !== 'undefined') lucide.createIcons();
            cargarNotificacionesIndex();
            setInterval(cargarNotificacionesIndex, 30000);
            
        });
