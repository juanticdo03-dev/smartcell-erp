/**
 * SmartCell / BEATCELL ERP - Utilidades Globales y Eventos del Frontend
 * Archivo: assets/js/app.js
 */

// ==========================================
// 1. HELPER FUNCTIONS (UTILIDADES GLOBALES)
// ==========================================

/**
 * Sanitiza una cadena para prevenir XSS al interpolar en HTML.
 */
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

/**
 * Escapa cadenas para literales JS dentro de atributos inline.
 */
function escapeJsString(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/\\/g, '\\\\')
        .replace(/'/g, "\\'")
        .replace(/"/g, '&quot;')
        .replace(/\n/g, '\\n')
        .replace(/\r/g, '\\r');
}

/**
 * Formatea un monto numérico al estándar de moneda peruana (S/ 0.00).
 */
function formatCurrency(amount) {
    const num = parseFloat(amount);
    const valid = isNaN(num) ? 0 : num;
    return 'S/ ' + valid.toFixed(2);
}

/**
 * Bloquea/restaura un botón con spinner para evitar doble envío.
 */
function setButtonLoading(btn, isLoading, loadingText = 'Procesando...') {
    const button = typeof btn === 'string' ? document.querySelector(btn) : btn;
    if (!button) return;

    if (isLoading) {
        if (button.dataset.originalHtml === undefined) {
            button.dataset.originalHtml = button.innerHTML;
        }
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.classList.add('pointer-events-none', 'opacity-75', 'cursor-not-allowed');

        const spinner = `<svg class="animate-spin -ml-1 mr-2 h-4 w-4 inline-block text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>`;
        button.innerHTML = `${spinner}<span>${escapeHtml(loadingText)}</span>`;
    } else {
        button.disabled = false;
        button.removeAttribute('aria-busy');
        button.classList.remove('pointer-events-none', 'opacity-75', 'cursor-not-allowed');

        if (button.dataset.originalHtml !== undefined) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
    }
}

/**
 * Genera una clave única de idempotencia (UUID v4 o fallback).
 */
function generateIdempotencyKey() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
    }
    return 'idemp_' + Date.now().toString(36) + '_' + Math.random().toString(36).substring(2, 12);
}

// Exposición global
window.escapeHtml = escapeHtml;
window.escaparHtml = escapeHtml;
window.escapeJsString = escapeJsString;
window.formatCurrency = formatCurrency;
window.setButtonLoading = setButtonLoading;
window.generateIdempotencyKey = generateIdempotencyKey;

/**
 * Obtiene el token CSRF actual de la sesión desde la etiqueta meta.
 */
function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}
window.getCsrfToken = getCsrfToken;

// Interceptor global de fetch para inyectar X-CSRF-Token automáticamente en escrituras
(function setupCsrfFetchInterceptor() {
    if (window.__scCsrfInterceptorInstalled) return;
    window.__scCsrfInterceptorInstalled = true;

    const _originalFetch = window.fetch;
    window.fetch = function (resource, init = {}) {
        const method = (init.method || 'GET').toUpperCase();
        if (['POST', 'PUT', 'DELETE', 'PATCH'].includes(method)) {
            const token = getCsrfToken();
            if (token) {
                if (init.body instanceof FormData) {
                    if (!init.body.has('csrf_token')) {
                        init.body.append('csrf_token', token);
                    }
                }
                init.headers = init.headers || {};
                if (init.headers instanceof Headers) {
                    if (!init.headers.has('X-CSRF-Token')) {
                        init.headers.append('X-CSRF-Token', token);
                    }
                } else if (Array.isArray(init.headers)) {
                    init.headers.push(['X-CSRF-Token', token]);
                } else {
                    init.headers['X-CSRF-Token'] = init.headers['X-CSRF-Token'] || token;
                }
            }
        }
        return _originalFetch.call(this, resource, init);
    };
})();

// ==========================================
// 2. SISTEMA DE ALERTAS (MODAL OSCURO)
// ==========================================

/**
 * Muestra una alerta oscura elegante que siempre estará por encima de todo.
 * @param {string} mensaje - Texto de la alerta.
 * @param {string} titulo - Título de la alerta (por defecto 'Atención').
 */
function mostrarAlerta(mensaje, titulo = 'Atención') {
    // Eliminar alerta previa si existe
    const alertaPrevia = document.getElementById('modal-alerta-global');
    if (alertaPrevia) alertaPrevia.remove();

    const alertaHtml = `
        <div id="modal-alerta-global" class="fixed inset-0 flex items-center justify-center" style="z-index: 99999 !important;">
            <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="document.getElementById('modal-alerta-global').remove()"></div>
            
            <div class="relative bg-slate-800 text-white rounded-xl p-6 max-w-sm w-full mx-4 shadow-2xl flex flex-col items-center border border-slate-700">
                <div class="text-orange-400 mb-4">
                    <svg class="w-16 h-16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                </div>
                <h3 class="text-2xl font-bold mb-2 text-center">${escapeHtml(titulo)}</h3>
                <p class="text-slate-300 mb-6 text-center">${escapeHtml(mensaje)}</p>
                <button onclick="document.getElementById('modal-alerta-global').remove()" class="bg-indigo-500 hover:bg-indigo-600 text-white px-6 py-2 rounded-lg font-medium transition-colors cursor-pointer">
                    OK
                </button>
            </div>
        </div>
    `;

    // Inyectar DIRECTAMENTE en el body para evitar contextos de apilamiento (stacking context)
    document.body.insertAdjacentHTML('beforeend', alertaHtml);
}

window.mostrarAlerta = mostrarAlerta;
(function initSwalModalInterceptor() {
    if (!window.Swal || window.__scSwalInterceptorInstalled) {
        return;
    }
    window.__scSwalInterceptorInstalled = true;

    const _originalFire = Swal.fire;

    Swal.fire = function (...args) {
        let options = (typeof args[0] === 'string')
            ? { title: args[0], text: args[1], icon: args[2] }
            : (args[0] || {});

        const prevDidOpen = options.didOpen;
        const prevDidClose = options.didClose;

        options.didOpen = function (popup) {
            const container = popup?.parentElement?.closest('.swal2-container')
                || document.querySelector('.swal2-container');

            if (container) {
                container.style.setProperty('z-index', '999999', 'important');
                container.style.setProperty('position', 'fixed', 'important');
                container.style.setProperty('inset', '0', 'important');
                container.style.setProperty('padding', '0', 'important');
            }

            if (typeof prevDidOpen === 'function') {
                prevDidOpen(popup);
            }
        };

        options.didClose = function (popup) {
            if (typeof prevDidClose === 'function') {
                prevDidClose(popup);
            }
        };

        return _originalFire.call(this, options);
    };
})();
// ==========================================
// 3. REGISTRO DE REPARACIONES Y TICKET
// ==========================================

/**
 * Envía el formulario de reparación y abre el ticket térmico.
 * Estrategia: abrir la pestaña ANTES del fetch para esquivar popup blockers.
 */
async function registrarReparacion(form, submitBtn, endpoint = '../api/reparaciones.php') {
    // 1) Abrir la pestaña dentro del gesto del usuario (evita popup blocker)
    const ticketWindow = window.open('about:blank', '_blank');

    // Mostrar título provisional mientras carga
    try {
        if (ticketWindow && ticketWindow.document) {
            ticketWindow.document.title = 'Generando ticket...';
            ticketWindow.document.body.innerHTML =
                '<p style="font-family:sans-serif;text-align:center;margin-top:40px;color:#555">Generando ticket...</p>';
        }
    } catch (_) { /* cross-origin o bloqueado: ignorar */ }

    setButtonLoading(submitBtn, true, 'Guardando orden...');

    try {
        const formData = new FormData(form);

        // Clave de idempotencia: evita duplicados si el usuario reintenta
        if (!formData.has('idempotency_key')) {
            formData.append('idempotency_key', generateIdempotencyKey());
        }

        const response = await fetch(endpoint, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
                // 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content
            }
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status} ${response.statusText}`);
        }

        const data = await response.json();

        // Validación estricta del ID devuelto
        const idOrden = Number(data.id_reparacion ?? data.id);
        const esExito = (data.success === true || data.status === 'success') &&
                        Number.isInteger(idOrden) && idOrden > 0;

        if (esExito) {
            const url = `../pages/ticket_reparacion.php?id=${encodeURIComponent(idOrden)}`;

            if (ticketWindow && !ticketWindow.closed) {
                ticketWindow.location.href = url;
                try { ticketWindow.focus(); } catch (_) {}
            } else {
                // Fallback si el navegador bloqueó el popup
                window.open(url, '_blank', 'width=400,height=650,scrollbars=yes');
            }

            form.reset();
            
            // Disparar evento por si necesitas actualizar la tabla en tiempo real
            form.dispatchEvent(new CustomEvent('reparacion:creada', {
                detail: { id: idOrden, data }
            }));

            return { ok: true, id: idOrden, data };

        } else {
            if (ticketWindow && !ticketWindow.closed) ticketWindow.close();
            const msg = data.message || 'Error al procesar la orden de reparación';
            mostrarAlerta(msg, 'Error al Registrar');
            return { ok: false, message: msg };
        }

    } catch (err) {
        if (ticketWindow && !ticketWindow.closed) ticketWindow.close();
        console.error('Error AJAX al registrar reparación:', err);
        mostrarAlerta('Ocurrió un problema de conexión al guardar. Intenta nuevamente.', 'Error de Red');
        return { ok: false, message: err.message };

    } finally {
        setButtonLoading(submitBtn, false);
    }
}

window.registrarReparacion = registrarReparacion;

// ==========================================
// 4. EVENTOS DOM (INICIALIZACIÓN)
// ==========================================

document.addEventListener('DOMContentLoaded', function () {
    // --- Manejo del formulario de Reparaciones ---
    const formReparaciones =
        document.getElementById('form-reparacion') ||
        document.querySelector('form[action*="reparaciones"]');

    if (formReparaciones) {
        formReparaciones.addEventListener('submit', function (e) {
            e.preventDefault();
            const btnSubmit = e.submitter || formReparaciones.querySelector('button[type="submit"]');
            registrarReparacion(formReparaciones, btnSubmit);
        });
    }
});