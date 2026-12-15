/* Mejoras progresivas de presentación. No modifica peticiones, permisos ni importes. */
(() => {
    'use strict';
    const moduleName = document.querySelector('.sc-page-title')?.textContent.trim() || 'SmartCell';
    const dialogs = new Map();
    let lastPageFocus = document.activeElement;
    const actions = [
        [/^(nuevo|nueva|registrar|crear|\+?\s*agregar)/i, 'plus'],
        [/^(guardar)/i, 'save'], [/^(editar)/i, 'pencil'],
        [/^(eliminar|borrar|anular)/i, 'trash-2'],
        [/^(imprimir|exportar pdf)/i, 'printer'], [/^(descargar)/i, 'download'],
        [/^(buscar|reniec)/i, 'search'], [/^(limpiar)/i, 'filter-x'],
        [/^(cancelar|cerrar)/i, 'x'], [/^(historial)/i, 'history'],
        [/^(ver|consultar)/i, 'eye'], [/^(confirmar|completar)/i, 'circle-check'],
        [/^(actualizar estado)/i, 'refresh-cw'], [/^(activar)/i, 'circle-check'],
        [/^(pausar|desactivar)/i, 'circle-pause'], [/^(cambiar clave)/i, 'key-round']
    ];
    function elements(root, selector) {
        return [...(root.matches?.(selector) ? [root] : []), ...root.querySelectorAll(selector)];
    }
    function prependIcon(element, name) {
        const icon = document.createElement('i');
        icon.dataset.lucide = name;
        icon.className = 'sc-action-icon';
        icon.setAttribute('aria-hidden', 'true');
        element.prepend(icon);
    }
    function enhance(root) {
        let iconsAdded = !!root.querySelector('i[data-lucide]');
        elements(root, 'button, a[class*="px-"]').forEach(button => {
            if (!button.textContent.trim() && !button.hasAttribute('aria-label')) {
                const name = button.title || (button.querySelector('[data-lucide="x"],.lucide-x') ? 'Cerrar ventana' : '');
                if (name) button.setAttribute('aria-label', name);
            }
            if (button.querySelector('svg, [data-lucide], .animate-spin')) return;
            const text = button.textContent.trim();
            if (/^[×✕]$/.test(text) && !button.hasAttribute('aria-label')) {
                button.setAttribute('aria-label', button.title || (button.classList.contains('sc-btn-cerrar') ? 'Cerrar ventana' : 'Quitar elemento'));
            }
            const action = actions.find(([pattern]) => pattern.test(text));
            if (action) {
                prependIcon(button, action[1]); iconsAdded = true;
                if (/^(nuevo|nueva|registrar|crear)\b/i.test(text)) button.classList.add('sc-primary');
            }
        });
        elements(root, 'table').forEach(table => {
            const container = table.parentElement;
            container.classList.add('sc-table-scroll');
            container.setAttribute('role', 'region');
            container.setAttribute('aria-label', `Tabla de ${moduleName}`);
            container.tabIndex = 0;
        });
        elements(root, 'label:not([for])').forEach(label => {
            const field = label.nextElementSibling;
            if (field?.matches('input[id],select[id],textarea[id]')) label.htmlFor = field.id;
        });
        elements(root, 'td[colspan]').forEach(cell => {
            if (!cell.querySelector('button,svg,[data-lucide]') && /no (se |hay)|vacío|sin registros/i.test(cell.textContent)) {
                prependIcon(cell, 'inbox'); iconsAdded = true;
            }
        });
        elements(root, '.fixed.inset-0[id]').forEach(modal => {
            if (dialogs.has(modal)) return;
            modal.setAttribute('role', 'dialog');
            modal.setAttribute('aria-modal', 'true');
            const heading = modal.querySelector('h2,h3');
            if (heading) {
                heading.id ||= modal.id + 'Titulo';
                modal.setAttribute('aria-labelledby', heading.id);
            } else modal.setAttribute('aria-label', 'Ventana de ' + moduleName);
            const observer = new MutationObserver(syncDialogs);
            observer.observe(modal, { attributes: true, attributeFilter: ['class','style'] });
            dialogs.set(modal, { visible: false, previous: null, observer });
        });
        document.querySelectorAll('.nav-link.is-active').forEach(link => link.setAttribute('aria-current', 'page'));
        if (iconsAdded && window.lucide) window.lucide.createIcons();
    }
    function syncDialogs() {
        dialogs.forEach((state, modal) => {
            if (!modal.isConnected) {
                state.observer.disconnect();
                dialogs.delete(modal);
                if (state.visible && state.previous?.isConnected) state.previous.focus();
                return;
            }
            const visible = !modal.classList.contains('hidden') && getComputedStyle(modal).display !== 'none';
            if (visible && !state.visible) {
                state.previous = lastPageFocus?.isConnected ? lastPageFocus : document.activeElement;
                const first = modal.querySelector('input:not([type="hidden"]),select,textarea,button');
                first?.focus();
            } else if (!visible && state.visible && state.previous?.isConnected) state.previous.focus();
            state.visible = visible;
        });
    }
    function init() {
        // Inicio gestiona estas mejoras; cada módulo conserva sus modales y eventos propios.
        if (!document.body.classList.contains('sc-dashboard')) return;
        enhance(document);
        if (document.querySelector('.sc-page-title')) document.title = moduleName + ' · SmartCell ERP';
        // Solo los nodos nuevos se procesan; no se recorre toda la página por cada fila o icono.
        const pending = new Set();
        let scheduled = false;
        const observer = new MutationObserver(records => {
            records.forEach(record => {
                record.addedNodes.forEach(node => {
                    if (node instanceof HTMLElement && !node.matches('i[data-lucide]')) pending.add(node);
                });
            });
            if (scheduled) return;
            scheduled = true;
            requestAnimationFrame(() => {
                pending.forEach(node => { if (node.isConnected) enhance(node); });
                pending.clear(); scheduled = false; syncDialogs();
            });
        });
        observer.observe(document.body, { childList: true, subtree: true });
        document.addEventListener('focusin', event => {
            if (!event.target.closest('[role="dialog"], .swal2-container')) lastPageFocus = event.target;
        });
        syncDialogs();
        document.addEventListener('keydown', event => {
            if (document.querySelector('.swal2-container')) return; // SweetAlert gestiona su propio foco.
            const opened = [...dialogs].filter(([,state]) => state.visible).at(-1)?.[0];
            if (!opened) return;
            if (event.key === 'Escape') {
                const close = [...opened.querySelectorAll('button')].find(b => /^(cancelar|cerrar)\b|^[×✕]$/i.test(b.textContent.trim() || b.getAttribute('aria-label') || ''));
                if (close) { event.preventDefault(); close.click(); }
            }
            if (event.key !== 'Tab') return;
            const focusable = [...opened.querySelectorAll('button,input,select,textarea,a[href],[tabindex="0"]')]
                .filter(el => !el.disabled && el.offsetParent !== null);
            const first = focusable[0], last = focusable.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
