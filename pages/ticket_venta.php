<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$id = intval($_GET['id'] ?? 0);

if ($id <= 0) {
    die('ID de comprobante inválido.');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket de Venta - SmartCell</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

    <style>
    @media print {
        @page {
            size: 80mm auto;
            margin: 0;
        }

        html, body {
            width: 80mm !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #ffffff !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .no-print {
            display: none !important;
        }

        #ticketContainer {
            width: 76mm !important;
            max-width: 76mm !important;
            margin: 0 auto !important;
            padding: 3mm 2mm !important;
            box-shadow: none !important;
            border: none !important;
            border-radius: 0 !important;
            box-sizing: border-box !important;
        }
    }
    </style>
</head>
<body class="bg-slate-100 min-h-screen py-8 px-4 flex flex-col items-center text-slate-800">

    <!-- Acciones -->
    <div class="no-print mb-4 flex flex-wrap justify-center gap-2">
        <button
            onclick="window.print()"
            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer shadow-md"
        >
            🖨️ Imprimir ticket
        </button>

        <button
            onclick="descargarPdf()"
            class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-semibold cursor-pointer shadow-md"
        >
            ⬇️ Descargar PDF
        </button>

        <button
            onclick="compartirWhatsApp()"
            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold cursor-pointer shadow-md"
        >
            💬 WhatsApp
        </button>

        <button
            onclick="window.close()"
            class="px-4 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-xs font-semibold cursor-pointer"
        >
            ✕ Cerrar
        </button>
    </div>

    <!-- Contenedor del Ticket (80mm) -->
    <div
        id="ticketContainer"
        class="w-full max-w-[80mm] bg-white p-4 rounded-2xl border border-slate-200 shadow-lg font-mono text-xs leading-relaxed box-border"
    >
        <!-- Encabezado Empresa -->
        <div class="text-center pb-3 border-b border-dashed border-slate-300">
            <h1 class="text-base font-black tracking-wider text-slate-900">
                SMARTCELL PERÚ
            </h1>
            <p class="text-[10px] text-indigo-600 font-bold">
                COMPROBANTE DE PAGO
            </p>
            <p class="text-[9px] text-slate-400">
                RUC: 20608549321 • Lima, Perú
            </p>
            <p id="tckCodigo" class="text-xs font-black text-indigo-600 mt-1">
                TKT-000000
            </p>
        </div>

        <!-- Datos de la Venta -->
        <div class="py-2.5 border-b border-dashed border-slate-300 space-y-1 text-[10px]">
            <div class="flex justify-between gap-2">
                <span class="text-slate-400">FECHA:</span>
                <span id="tckFecha">-</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-400">CLIENTE:</span>
                <span id="tckCliente" class="font-bold text-right truncate max-w-[170px]">-</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-400">DNI:</span>
                <span id="tckDni">-</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-400">TELÉFONO:</span>
                <span id="tckTelefono">-</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-400">PAGO:</span>
                <span id="tckPago" class="font-bold uppercase">-</span>
            </div>
        </div>

        <!-- Tabla de Productos -->
        <div class="py-2.5 border-b border-dashed border-slate-300">
            <table class="w-full text-[10px]">
                <thead>
                    <tr class="text-[8px] text-slate-400 uppercase border-b border-slate-100">
                        <th class="pb-1 text-left w-5">Cant.</th>
                        <th class="pb-1 text-left">Descrip.</th>
                        <th class="pb-1 text-right">P.U.</th>
                        <th class="pb-1 text-right">Total</th>
                    </tr>
                </thead>
                <tbody id="tckItems" class="divide-y divide-slate-100">
                    <tr>
                        <td colspan="4" class="py-3 text-center text-slate-400">Cargando productos...</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Subtotal y descuento (solo si hubo vale) -->
        <div id="tckResumen" class="hidden pt-2.5 space-y-1 text-[10px]">
            <div class="flex justify-between">
                <span class="text-slate-400">SUBTOTAL:</span>
                <span id="tckSubtotal">S/ 0.00</span>
            </div>
            <div class="flex justify-between font-bold text-emerald-700">
                <span id="tckValeEtiqueta">DESCUENTO:</span>
                <span id="tckDescuento">- S/ 0.00</span>
            </div>
        </div>

        <!-- Total de la Venta -->
        <div class="py-2.5">
            <div class="flex justify-between items-center bg-slate-50 px-2.5 py-2 rounded-xl">
                <span class="font-black text-slate-700 text-xs">TOTAL:</span>
                <span id="tckTotal" class="text-base font-black text-indigo-700">S/ 0.00</span>
            </div>
        </div>

        <!-- Pie de Ticket -->
        <div class="pt-2 text-center border-t border-dashed border-slate-200 text-[9px] text-slate-400 space-y-0.5">
            <p class="font-bold text-slate-700 text-[10px]">¡Gracias por su preferencia! 🙌</p>
            <p>SmartCell ERP • Ticket digital</p>
        </div>
    </div>

<script>
let ticketData = null;

function escaparHtml(valor) {
    return String(valor ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function moneda(valor) {
    return Number(valor || 0).toFixed(2);
}

async function cargarTicket() {
    const container = document.getElementById('ticketContainer');
    try {
        const res = await fetch(`../api/ventas.php?id=<?php echo $id; ?>`, {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const data = await res.json();

        if (!res.ok || data.status !== 'ok') {
            throw new Error(data.message || 'No se pudo obtener la venta.');
        }

        ticketData = data;
        const venta = data.venta || {};
        const items = data.items || [];

        document.getElementById('tckCodigo').textContent = venta.sale_code || '-';
        document.getElementById('tckFecha').textContent = `${venta.sale_date || ''} ${venta.created_at ? venta.created_at.slice(11, 16) : ''}`.trim();
        document.getElementById('tckCliente').textContent = venta.client_name || 'Consumidor final';
        document.getElementById('tckDni').textContent = venta.client_dni || '-';
        document.getElementById('tckTelefono').textContent = venta.client_phone || '-';
        document.getElementById('tckTotal').textContent = `S/ ${moneda(venta.total_amount)}`;
        document.getElementById('tckPago').textContent = venta.payment_method || '-';

        const descuento = Number(venta.discount_amount || 0);
        if (descuento > 0) {
            document.getElementById('tckResumen').classList.remove('hidden');
            document.getElementById('tckSubtotal').textContent = `S/ ${moneda(venta.subtotal_amount)}`;
            document.getElementById('tckDescuento').textContent = `- S/ ${moneda(descuento)}`;
            document.getElementById('tckValeEtiqueta').textContent =
                venta.voucher_code ? `DESCUENTO (${venta.voucher_code}):` : 'DESCUENTO:';
        }

        const tbody = document.getElementById('tckItems');
        if (!items.length) {
            tbody.innerHTML = `<tr><td colspan="4" class="py-3 text-center text-slate-400">Sin productos</td></tr>`;
            return;
        }

        tbody.innerHTML = items.map(item => `
            <tr class="text-[9px]">
                <td class="py-1.5 align-top">${Number(item.quantity || 0)}</td>
                <td class="py-1.5 pr-1 align-top font-semibold text-slate-700">${escaparHtml(item.product_name)}</td>
                <td class="py-1.5 align-top text-right whitespace-nowrap">${moneda(item.unit_price)}</td>
                <td class="py-1.5 align-top text-right font-bold whitespace-nowrap">${moneda(item.line_total)}</td>
            </tr>
        `).join('');

    } catch (error) {
        console.error(error);
        container.innerHTML = `<div class="p-4 text-center text-rose-600 font-semibold">No se pudo cargar el ticket.</div>`;
    }
}

async function descargarPdf() {
    const ticket = document.getElementById('ticketContainer');
    const codigo = document.getElementById('tckCodigo').textContent.trim();

    if (!ticket || codigo === 'TKT-000000') {
        alert('Espera a que cargue el ticket.');
        return;
    }

    try {
        const canvas = await html2canvas(ticket, {
            scale: 2,
            useCORS: true,
            backgroundColor: '#ffffff'
        });

        const { jsPDF } = window.jspdf;
        const pdf = new jsPDF('p', 'mm', [80, (canvas.height * 80) / canvas.width + 10]);
        const imgData = canvas.toDataURL('image/jpeg', 0.98);
        const imgWidth = 76;
        const imgHeight = (canvas.height * imgWidth) / canvas.width;

        pdf.addImage(imgData, 'JPEG', 2, 5, imgWidth, imgHeight);
        pdf.save(`Ticket_${codigo}.pdf`);
    } catch (e) {
        console.error(e);
        alert('Error al generar el PDF.');
    }
}

function compartirWhatsApp() {
    if (!ticketData) {
        alert('El ticket todavía está cargando.');
        return;
    }

    const venta = ticketData.venta || {};
    const items = ticketData.items || [];
    const telefono = String(venta.client_phone || '').replace(/\D/g, '');

    const productos = items.map(i => `• ${i.quantity}x ${i.product_name} - S/ ${moneda(i.line_total)}`).join('\n');
    const mensaje = `Hola ${venta.client_name || ''}, te enviamos el comprobante de tu compra en SmartCell Perú.\n\n` +
                    `*Ticket:* ${venta.sale_code || '-'}\n` +
                    `*Fecha:* ${venta.sale_date || '-'}\n\n` +
                    `${productos}\n\n` +
                    (Number(venta.discount_amount || 0) > 0
                        ? `*Descuento${venta.voucher_code ? ' (' + venta.voucher_code + ')' : ''}:* - S/ ${moneda(venta.discount_amount)}\n`
                        : '') +
                    `*Método de pago:* ${venta.payment_method || '-'}\n` +
                    `*Total pagado:* S/ ${moneda(venta.total_amount)}\n\n` +
                    `¡Gracias por tu compra!`;

    const numero = telefono.startsWith('51') ? telefono : '51' + telefono;
    window.open(`https://wa.me/${numero}?text=${encodeURIComponent(mensaje)}`, '_blank');
}

cargarTicket();
</script>
</body>
</html>