/**
 * assets/js/venta-rapida.js — Venta rápida (pages/pos.php)
 *
 * Flujo pensado para el mostrador:
 * - El foco vuelve siempre al buscador/escáner; Enter agrega el producto.
 * - Cliente genérico ("Público en General") preseleccionado.
 * - Efectivo por defecto, con "Paga con" y cálculo del vuelto.
 * - F2 cobra; Esc limpia la búsqueda. Tras cobrar, la pantalla queda lista
 *   para la siguiente venta.
 * Registra la venta con POST a api/ventas.php (app.js añade el X-CSRF-Token).
 */

let catalogo = [];
let carrito  = [];
let vale          = null;   // { code, discount, label } cuando hay un vale aplicado (UN solo vale por venta)
let valeReq       = 0;      // evita que una respuesta vieja pise a una nueva
let aplicandoVale = false;  // hay una petición "Aplicar" en curso
let valePendiente = false;  // el descuento se está recalculando (no se puede cobrar)
let cobrando      = false;  // evita cobrar dos veces (clic + F2)
let clienteGenericoId = ''; // id del cliente "Público en General" (DNI 00000000)

const DNI_GENERICO = '00000000';
const redondear = n => Math.round((n + Number.EPSILON) * 100) / 100;
const centavos  = n => Math.round((Number(n) || 0) * 100);

const porId = id => document.getElementById(id);

// ---------- Foco en el buscador ----------
function hayModalAbierto() {
    return !!(window.Swal && Swal.isVisible && Swal.isVisible());
}

function enfocarBuscador() {
    if (hayModalAbierto()) return;
    const input = porId('posBuscar');
    if (input && document.activeElement !== input) input.focus();
}

// Tras cerrar un SweetAlert: espera a que el modal desaparezca del todo
function enfocarTrasModal(idCampo = 'posBuscar', intentos = 20) {
    setTimeout(() => {
        if (hayModalAbierto()) {
            if (intentos > 0) enfocarTrasModal(idCampo, intentos - 1);
            return;
        }
        const campo = porId(idCampo);
        if (campo) campo.focus();
    }, 50);
}

// ---------- Carga inicial ----------
async function cargarCatalogo() {
    try {
        const res  = await fetch('../api/productos.php');
        const json = await res.json();
        catalogo = (json.data || []).map(p => ({
            id: parseInt(p.id),
            code: p.code || '',
            name: p.name || '',
            category: p.category || '',
            quantity: parseInt(p.quantity) || 0,
            sale_price: parseFloat(p.sale_price) || 0
        }));
        renderizarResultados();
    } catch (e) {
        console.error('Error al cargar productos:', e);
        porId('posResultados').innerHTML =
            '<p class="text-xs text-rose-500 col-span-full">No se pudieron cargar los productos.</p>';
    }
}

async function cargarClientes() {
    const select = porId('posCliente');
    try {
        const res  = await fetch('../api/clientes.php');
        const json = await res.json();
        const clientes = json.data || [];
        const generico = clientes.find(c => String(c.dni ?? '').trim() === DNI_GENERICO);
        clienteGenericoId = generico ? String(generico.id) : '';

        select.innerHTML =
            '<option value="">Seleccione un cliente</option>' +
            clientes.map(c =>
                `<option value="${escapeHtml(String(c.id))}">${escapeHtml(c.full_name)} (${escapeHtml(c.dni)})</option>`
            ).join('');
        select.value = clienteGenericoId;
    } catch (e) {
        console.error('Error al cargar clientes:', e);
        select.innerHTML = '<option value="">No se pudieron cargar los clientes</option>';
    }
}

// ---------- Búsqueda ----------
function buscarProductos(texto) {
    const q = texto.trim().toLowerCase();
    if (!q) return catalogo.slice(0, 20);
    return catalogo.filter(p =>
        p.name.toLowerCase().includes(q) || p.code.toLowerCase().includes(q)
    ).slice(0, 30);
}

function renderizarResultados() {
    const cont  = porId('posResultados');
    const lista = buscarProductos(porId('posBuscar').value);

    if (lista.length === 0) {
        cont.innerHTML = '<p class="text-xs text-slate-400 col-span-full">No se encontraron productos.</p>';
        return;
    }

    cont.innerHTML = lista.map(p => {
        const sinStock = p.quantity <= 0;
        return `
            <button type="button" ${sinStock ? 'disabled' : ''} onclick="agregarProducto(${p.id}, 1)"
                class="text-left p-3 rounded-xl border ${sinStock ? 'border-slate-100 bg-slate-50 opacity-60 cursor-not-allowed' : 'border-slate-200 hover:border-indigo-400 hover:bg-indigo-50/40 cursor-pointer'} transition-colors">
                <span class="block text-xs font-bold text-slate-900">${escapeHtml(p.name)}</span>
                <span class="block text-[11px] text-slate-400">${escapeHtml(p.code)}</span>
                <span class="flex justify-between items-center mt-2">
                    <span class="text-sm font-extrabold text-indigo-600">${formatCurrency(p.sale_price)}</span>
                    <span class="text-[11px] font-semibold ${sinStock ? 'text-rose-500' : 'text-slate-500'}">
                        ${sinStock ? 'Sin stock' : 'Stock: ' + p.quantity}
                    </span>
                </span>
            </button>`;
    }).join('');
}

porId('posBuscar').addEventListener('input', renderizarResultados);
porId('posBuscar').addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        e.preventDefault();
        this.value = '';
        renderizarResultados();
        return;
    }
    if (e.key !== 'Enter') return;
    e.preventDefault();

    const texto = this.value.trim().toLowerCase();
    if (!texto) return;

    let producto = catalogo.find(p => p.code.toLowerCase() === texto);
    if (!producto) {
        const lista = buscarProductos(texto);
        if (lista.length === 1) producto = lista[0];
    }

    if (!producto) {
        Swal.fire({ icon: 'info', title: 'Sin coincidencia exacta', text: 'Elige el producto de la lista.', timer: 1500, showConfirmButton: false });
        return;
    }

    if (agregarProducto(producto.id, 1)) {
        this.value = '';
        renderizarResultados();
    }
});

// ---------- Carrito ----------
function agregarProducto(id, qty) {
    const producto = catalogo.find(p => p.id === id);
    if (!producto) return false;

    if (!Number.isInteger(qty) || qty <= 0) {
        Swal.fire({ icon: 'warning', title: 'Cantidad inválida', text: 'La cantidad debe ser un número entero mayor a 0.' });
        return false;
    }

    const item   = carrito.find(i => i.product_id === id);
    const actual = item ? item.quantity : 0;

    if (actual + qty > producto.quantity) {
        Swal.fire({ icon: 'error', title: 'Stock insuficiente', text: `Solo hay ${producto.quantity} unidades disponibles de "${producto.name}".` });
        return false;
    }

    if (item) {
        item.quantity += qty;
    } else {
        carrito.push({
            product_id: producto.id,
            name: producto.name,
            unit_price: producto.sale_price,
            quantity: qty
        });
    }
    renderizarCarrito();
    enfocarBuscador();
    return true;
}

function cambiarCantidad(idx, delta) {
    const item = carrito[idx];
    if (!item) return;
    const nueva = item.quantity + delta;

    if (nueva <= 0) { quitarDelCarrito(idx); return; }
    setCantidad(idx, nueva);
}

function setCantidad(idx, valor) {
    const item     = carrito[idx];
    const producto = item ? catalogo.find(p => p.id === item.product_id) : null;
    if (!item || !producto) return;

    const texto = String(valor).trim();
    const n     = Number(texto);

    if (texto === '' || !Number.isInteger(n) || n <= 0) {
        Swal.fire({ icon: 'warning', title: 'Cantidad inválida', text: 'Usa un número entero mayor a 0.' });
        renderizarCarrito();
        return;
    }
    if (n > producto.quantity) {
        Swal.fire({ icon: 'error', title: 'Stock insuficiente', text: `Solo hay ${producto.quantity} unidades disponibles.` });
        renderizarCarrito();
        return;
    }

    item.quantity = n;
    renderizarCarrito();
}

function quitarDelCarrito(idx) {
    carrito.splice(idx, 1);
    renderizarCarrito();
    enfocarBuscador();
}

function vaciarCarrito() {
    carrito = [];
    renderizarCarrito();
    enfocarBuscador();
}

function calcularSubtotal() {
    return redondear(carrito.reduce((s, i) => s + i.quantity * i.unit_price, 0));
}

// Total que ve el usuario (subtotal - descuento del servidor)
function totalMostrado() {
    return redondear(calcularSubtotal() - (vale ? vale.discount : 0));
}

function pintarTotales() {
    const subtotal = calcularSubtotal();
    porId('posSubtotal').textContent = formatCurrency(subtotal);
    porId('posDescuentoFila').classList.toggle('hidden', !vale);

    // Mientras se recalcula el descuento NO mostramos un total que podría ser incorrecto
    if (valePendiente) {
        porId('posDescuento').textContent = 'Recalculando...';
        porId('posTotal').textContent     = '...';
        pintarVuelto();
        return;
    }

    // El descuento ya viene limitado por el servidor (vales.php -> validarVale); aquí solo se resta
    const descuento = vale ? vale.discount : 0;
    porId('posDescuento').textContent = '- ' + formatCurrency(descuento);
    porId('posTotal').textContent     = formatCurrency(totalMostrado());
    pintarVuelto();
}

function renderizarCarrito() {
    const tbody = porId('posCarritoCuerpo');

    if (carrito.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="p-4 text-center text-slate-400">El carrito está vacío</td></tr>';
    } else {
        tbody.innerHTML = carrito.map((item, idx) => `
            <tr class="border-b border-slate-50">
                <td class="p-2">
                    <span class="block font-bold text-slate-900">${escapeHtml(item.name)}</span>
                    <span class="text-[11px] text-slate-400">${formatCurrency(item.unit_price)} c/u</span>
                </td>
                <td class="p-2">
                    <div class="flex items-center gap-1">
                        <button type="button" onclick="cambiarCantidad(${idx}, -1)" class="w-6 h-6 rounded-lg border border-slate-200 font-bold hover:bg-slate-50 cursor-pointer">−</button>
                        <input type="number" min="1" step="1" value="${item.quantity}"
                               onchange="setCantidad(${idx}, this.value)"
                               class="w-12 p-1 text-center border border-slate-200 rounded-lg text-xs outline-none focus:ring-2 focus:ring-indigo-500">
                        <button type="button" onclick="cambiarCantidad(${idx}, 1)" class="w-6 h-6 rounded-lg border border-slate-200 font-bold hover:bg-slate-50 cursor-pointer">+</button>
                    </div>
                </td>
                <td class="p-2 text-right font-semibold text-slate-900">${formatCurrency(redondear(item.quantity * item.unit_price))}</td>
                <td class="p-2 text-right">
                    <button type="button" onclick="quitarDelCarrito(${idx})" class="text-rose-500 font-bold hover:text-rose-700 cursor-pointer" title="Quitar">&times;</button>
                </td>
            </tr>`).join('');
    }

    porId('posItems').textContent = '(' + carrito.reduce((s, i) => s + i.quantity, 0) + ')';

    // Si el subtotal cambió, hay que volver a validar el vale con el nuevo monto.
    // revalidarVale() marca el descuento como pendiente de inmediato, antes de pintar.
    if (vale) {
        if (carrito.length === 0) {
            limpiarVale('');
        } else {
            revalidarVale();
        }
    }

    pintarTotales();
}

// ---------- Método de pago, efectivo y vuelto ----------
function esEfectivo() {
    return porId('posPago').value === 'efectivo';
}

function actualizarCamposPago() {
    const metodo = porId('posPago').value;
    porId('posEfectivoBox').classList.toggle('hidden', metodo !== 'efectivo');
    porId('posOperacionBox').classList.toggle('hidden', metodo === 'efectivo');
    porId('posQrPlinBox').classList.toggle('hidden', metodo !== 'plin');
    if (metodo === 'efectivo') porId('posOperacion').value = '';
    else porId('posPagaCon').value = '';
    pintarVuelto();
}

/** Devuelve { vacio, pagaCon, vueltoCents, faltaCents } según el "Paga con" escrito. */
function estadoVuelto() {
    const texto = porId('posPagaCon').value.trim();
    const totalCents = centavos(totalMostrado());
    if (texto === '') return { vacio: true, vueltoCents: 0, faltaCents: 0 };
    const pagaCents = centavos(texto);
    return {
        vacio: false,
        pagaCon: pagaCents / 100,
        vueltoCents: Math.max(pagaCents - totalCents, 0),
        faltaCents: Math.max(totalCents - pagaCents, 0),
    };
}

function pintarVuelto() {
    const el = porId('posVuelto');
    if (!el) return;
    if (valePendiente) { el.textContent = '...'; return; }
    const st = estadoVuelto();
    if (!st.vacio && st.faltaCents > 0) {
        el.textContent = 'Falta ' + formatCurrency(st.faltaCents / 100);
        el.className = 'block p-2.5 text-lg font-extrabold text-rose-600';
    } else {
        el.textContent = formatCurrency(st.vueltoCents / 100);
        el.className = 'block p-2.5 text-lg font-extrabold text-emerald-600';
    }
}

// QR de Plin en grande, para que el cliente lo escanee desde el otro lado del mostrador
function ampliarQrPlin() {
    const lado = Math.max(220, Math.min(window.innerWidth * 0.85, window.innerHeight - 340, 560));
    const total = valePendiente ? '' : `<p style="font-size:1.6rem;font-weight:800;margin:0">Total: ${formatCurrency(totalMostrado())}</p>`;
    Swal.fire({
        title: 'Paga con Plin',
        html: total + '<p style="font-size:.85rem;color:#64748b;margin:.4rem 0 0">Escanea el código con tu app de Plin</p>',
        imageUrl: porId('posQrPlin').src,
        imageWidth: Math.round(lado),
        imageAlt: 'Código QR de Plin de Smartcell',
        width: Math.round(lado + 64),
        confirmButtonText: 'Listo',
        confirmButtonColor: '#4f46e5',
        returnFocus: false
    }).then(() => enfocarTrasModal('posOperacion'));
}

porId('posPago').addEventListener('change', actualizarCamposPago);
porId('posPagaCon').addEventListener('input', pintarVuelto);
porId('posPagaCon').addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); cobrar(); }
});

// ---------- Vales ----------
function mensajeVale(texto, ok) {
    const el = porId('posValeMsg');
    el.textContent = texto;
    el.className = 'text-[11px] mt-1 min-h-[1rem] ' + (ok ? 'text-emerald-600 font-semibold' : 'text-rose-500');
}

// Bloquea "Cobrar" mientras se aplica o recalcula un vale (evita cobrar con un descuento viejo)
function actualizarBotonCobrar() {
    const btn = porId('btnCobrar');
    const bloqueado = valePendiente || aplicandoVale || cobrando;
    btn.disabled = bloqueado;
    btn.classList.toggle('opacity-60', bloqueado);
    btn.classList.toggle('cursor-not-allowed', bloqueado);
}

function limpiarVale(mensaje) {
    vale = null;
    valePendiente = false;
    valeReq++;                       // invalida cualquier respuesta que todavía viaje
    const input = porId('posVale');
    input.value = '';
    input.disabled = false;
    porId('btnAplicarVale').classList.remove('hidden');
    porId('btnQuitarVale').classList.add('hidden');
    mensajeVale(mensaje || '', false);
    actualizarBotonCobrar();
    pintarTotales();
}

async function consultarVale(code, subtotal) {
    const res  = await fetch(`../api/vales.php?code=${encodeURIComponent(code)}&subtotal=${subtotal}`);
    const json = await res.json();
    if (!res.ok || json.status !== 'ok') {
        throw new Error(json.message || 'No se pudo validar el vale.');
    }
    return json;
}

async function aplicarVale() {
    if (aplicandoVale) return;                       // doble clic / doble Enter: se ignora

    const code = porId('posVale').value.trim().toUpperCase();

    // Un solo vale por venta: no se puede aplicar otro encima ni repetir el mismo
    if (vale) {
        mensajeVale(code === vale.code
            ? 'Ese vale ya está aplicado.'
            : 'Ya hay un vale aplicado. Quítalo para usar otro.', false);
        return;
    }
    if (!code) { mensajeVale('Ingresa el código del vale.', false); return; }
    if (carrito.length === 0) { mensajeVale('Agrega productos antes de aplicar un vale.', false); return; }

    aplicandoVale = true;
    porId('btnAplicarVale').disabled = true;
    actualizarBotonCobrar();

    const req = ++valeReq;
    const subtotalEnviado = calcularSubtotal();
    try {
        const r = await consultarVale(code, subtotalEnviado);
        if (req !== valeReq) return;                 // respuesta vieja: se descarta

        vale = { code: r.voucher.code, discount: r.discount, label: r.voucher.description || r.voucher.code };
        const input = porId('posVale');
        input.value = vale.code;
        input.disabled = true;
        porId('btnAplicarVale').classList.add('hidden');
        porId('btnQuitarVale').classList.remove('hidden');
        mensajeVale('Vale aplicado: ' + vale.label, true);
        pintarTotales();

        // Si el carrito cambió mientras esperábamos, el descuento recibido ya no sirve
        if (calcularSubtotal() !== subtotalEnviado) revalidarVale();
    } catch (e) {
        if (req !== valeReq) return;
        mensajeVale(e.message, false);
    } finally {
        aplicandoVale = false;
        porId('btnAplicarVale').disabled = false;
        actualizarBotonCobrar();
    }
}

async function revalidarVale() {
    if (!vale) return;

    const req = ++valeReq;
    valePendiente = true;                            // síncrono: el total no se pinta con el descuento viejo
    actualizarBotonCobrar();
    mensajeVale('Recalculando descuento...', true);

    try {
        const r = await consultarVale(vale.code, calcularSubtotal());
        if (req !== valeReq || !vale) return;
        vale.discount = r.discount;
        mensajeVale('Vale aplicado: ' + vale.label, true);
    } catch (e) {
        if (req !== valeReq) return;
        limpiarVale('Se quitó el vale: ' + e.message);   // ya no cumple (o no se pudo validar)
    } finally {
        // Solo la petición más reciente puede desbloquear el cobro
        if (req === valeReq) {
            valePendiente = false;
            actualizarBotonCobrar();
            pintarTotales();
        }
    }
}

function quitarVale() {
    limpiarVale('');
    enfocarBuscador();
}

porId('posVale').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); aplicarVale(); }
});

// ---------- Cobrar ----------
function imprimirTicket(id) {
    window.open(`ticket_venta.php?id=${encodeURIComponent(id)}`, '_blank', 'width=450,height=680');
}

function prepararSiguienteVenta() {
    carrito = [];
    limpiarVale('');
    porId('posCliente').value = clienteGenericoId;
    porId('posPago').value = 'efectivo';
    porId('posPagaCon').value = '';
    porId('posOperacion').value = '';
    porId('posBuscar').value = '';
    actualizarCamposPago();
    renderizarCarrito();
}

async function cobrar() {
    if (cobrando) return;
    if (valePendiente || aplicandoVale) {
        Swal.fire({ icon: 'info', title: 'Un momento', text: 'Estamos recalculando el descuento del vale.' });
        return;
    }
    if (carrito.length === 0) {
        Swal.fire({ icon: 'warning', title: 'Carrito vacío', text: 'Agrega al menos un producto.', returnFocus: false })
            .then(() => enfocarTrasModal());
        return;
    }

    const clienteId = porId('posCliente').value;
    if (!clienteId) {
        Swal.fire({ icon: 'warning', title: 'Falta el cliente', text: 'Selecciona un cliente para registrar la venta.' });
        return;
    }

    const metodo = porId('posPago').value;
    const pago   = esEfectivo() ? estadoVuelto() : null;
    if (pago && !pago.vacio && pago.faltaCents > 0) {
        Swal.fire({
            icon: 'warning',
            title: 'Monto insuficiente',
            text: `El cliente paga ${formatCurrency(pago.pagaCon)} y el total es ${formatCurrency(totalMostrado())}. Faltan ${formatCurrency(pago.faltaCents / 100)}.`,
            returnFocus: false
        }).then(() => enfocarTrasModal('posPagaCon'));
        return;
    }

    const btn = porId('btnCobrar');
    const idempKey = generateIdempotencyKey();
    const totalEnPantalla = totalMostrado();   // lo que el usuario vio antes de cobrar
    const payload = {
        idempotency_key: idempKey,
        client_id: clienteId,
        payment_method: metodo,
        operation_number: esEfectivo() ? '' : porId('posOperacion').value.trim(),
        voucher_code: vale ? vale.code : '',
        items: carrito.map(i => ({ product_id: i.product_id, quantity: i.quantity }))
    };

    cobrando = true;
    setButtonLoading(btn, true, 'Registrando venta...');

    try {
        const res = await fetch('../api/ventas.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Idempotency-Key': idempKey },
            body: JSON.stringify(payload)
        });

        const texto = await res.text();
        let result;
        try {
            result = JSON.parse(texto);
        } catch (err) {
            throw new Error('El servidor no devolvió JSON válido. Revisa la consola (F12).');
        }

        if (!res.ok || result.status !== 'ok') {
            throw new Error(result.message || `Error del servidor: HTTP ${res.status}`);
        }

        const idVenta = result.sale_id;

        // El servidor es la fuente de verdad: si su total difiere del mostrado, se avisa
        const totalServidor = Number(result.total);
        const totalFinal = Number.isFinite(totalServidor) ? totalServidor : totalEnPantalla;
        const difiere = Math.abs(totalFinal - totalEnPantalla) > 0.009;

        // Vuelto calculado con el total real cobrado
        let lineaVuelto = '';
        if (pago && !pago.vacio) {
            const vuelto = Math.max(centavos(pago.pagaCon) - centavos(totalFinal), 0) / 100;
            lineaVuelto = `<p class="mt-2 text-sm">Paga con ${formatCurrency(pago.pagaCon)} → <b>Vuelto: ${formatCurrency(vuelto)}</b></p>`;
        }

        prepararSiguienteVenta();
        cargarCatalogo();   // refresca el stock

        Swal.fire({
            icon: difiere ? 'warning' : 'success',
            title: 'Venta registrada',
            html: (difiere
                ? `<p>El total cobrado fue <b>${formatCurrency(totalFinal)}</b>, distinto al mostrado en pantalla (${formatCurrency(totalEnPantalla)}), porque los precios o el vale cambiaron. Revisa el ticket.</p>`
                : `<p>Total cobrado: <b>${formatCurrency(totalFinal)}</b></p>`) + lineaVuelto,
            showCancelButton: true,
            confirmButtonText: 'Imprimir ticket',
            cancelButtonText: 'Nueva venta',
            returnFocus: false
        }).then(choice => {
            if (choice.isConfirmed && idVenta) imprimirTicket(idVenta);
            enfocarTrasModal();
        });

    } catch (error) {
        console.error('Error al registrar la venta:', error);
        Swal.fire({
            icon: 'error',
            title: 'No se pudo completar la venta',
            text: error.message || 'Ocurrió un error inesperado.',
            returnFocus: false
        }).then(() => enfocarTrasModal());
        cargarCatalogo();   // por si el stock cambió
    } finally {
        cobrando = false;
        setButtonLoading(btn, false);
        actualizarBotonCobrar();
    }
}

// ---------- Atajos de teclado ----------
document.addEventListener('keydown', e => {
    if (hayModalAbierto()) return;

    if (e.key === 'F2') {
        e.preventDefault();
        cobrar();
        return;
    }

    // Si se escribe o escanea con el foco fuera de un campo, el texto va al buscador
    const activo = document.activeElement;
    const enCampo = activo && (activo.matches('input, select, textarea') || activo.isContentEditable);
    if (!enCampo && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
        enfocarBuscador();
    }
});

actualizarCamposPago();
cargarCatalogo();
cargarClientes();
enfocarBuscador();
