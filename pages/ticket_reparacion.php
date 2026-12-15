<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$id = intval($_GET['id'] ?? 0);

if ($id <= 0) {
    die('ID de reparación no válido.');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orden de Servicio - BEATCELL</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <!-- JsBarcode: la misma librería que usan las etiquetas de Productos -->
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <!-- QR de seguimiento (vista pública por token) -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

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

        #seccionEvidencias {
            display: none !important;
        }

        /* Copia del técnico: empieza en una nueva hoja para que la ticketera corte entre ambas */
        #ticketTecnico {
            break-before: page;
            page-break-before: always;
        }

        .separador-corte {
            display: none !important;
        }

        #ticketContainer,
        #ticketTecnico {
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
            type="button"
            onclick="window.print()"
            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer shadow-md"
        >
            🖨️ Imprimir (cliente + técnico)
        </button>

        <button
            type="button"
            onclick="descargarPDF()"
            class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-semibold cursor-pointer shadow-md"
        >
            ⬇️ Descargar PDF
        </button>

        <button
            type="button"
            onclick="compartirWhatsApp()"
            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold cursor-pointer shadow-md"
        >
            💬 WhatsApp
        </button>

        <button
            type="button"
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
        <!-- Encabezado Empresa Corregido a BEATCELL -->
        <div class="text-center pb-3 border-b border-dashed border-slate-300">
            <h1 class="text-base font-black tracking-wider text-slate-900">
                BEATCELL
            </h1>
            <p class="text-[10px] text-indigo-600 font-bold">
                SERVICIO TÉCNICO & REPUESTOS
            </p>
            <p class="text-[9px] text-slate-400">
                Ticket de Recepción de Taller
            </p>
            <p class="text-[9px] font-bold text-slate-500 tracking-widest mt-0.5">
                COPIA CLIENTE
            </p>
            <p id="tckCodigo" class="text-xs font-black text-indigo-600 mt-1">
                REP-000000
            </p>
            <!-- Código de barras de la orden: el técnico lo escanea en Reparaciones -->
            <img id="tckBarcode" alt="Código de barras de la orden" class="hidden mx-auto mt-1.5 h-11 max-w-full" style="image-rendering: pixelated;">
            <!-- QR de seguimiento: el cliente lo escanea para ver el estado de su equipo -->
            <div id="tckQrWrap" class="hidden mt-2 text-center">
                <div id="tckQr" class="inline-block bg-white p-1"></div>
                <p data-qr-leyenda class="text-[8px] text-slate-500 leading-tight">Escanee para ver el estado de su equipo</p>
                <a id="tckQrLink" href="#" target="_blank" rel="noopener" class="no-print text-[9px] text-indigo-600 underline">Abrir seguimiento</a>
            </div>
        </div>

        <!-- Datos de la Orden -->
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
                <span class="text-slate-400">ESTADO:</span>
                <span id="tckEstado" class="font-bold">-</span>
            </div>
        </div>

        <!-- Datos del Dispositivo -->
        <div class="py-2.5 border-b border-dashed border-slate-300 space-y-1.5 text-[10px]">
            <div>
                <span class="text-slate-400 block text-[9px]">DISPOSITIVO / MODELO:</span>
                <span id="tckEquipo" class="font-bold text-slate-900 block">-</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-400">TIPO:</span>
                <span id="tckTipo">-</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-400">BLOQUEO/PIN:</span>
                <span id="tckBloqueo">-</span>
            </div>
            <div>
                <span class="text-slate-400 block text-[9px]">MOTIVO / FALLA REPORTADA:</span>
                <p id="tckFalla" class="bg-slate-50 p-1.5 rounded-lg mt-0.5 text-[10px]">-</p>
            </div>
        </div>

        <!-- Evidencias Adjuntas -->
        <div id="seccionEvidencias" class="py-2.5 border-b border-dashed border-slate-300">
            <p class="text-slate-500 font-bold mb-1.5 text-[10px]">EVIDENCIAS:</p>
            <div id="tckEvidencias" class="grid grid-cols-2 gap-1.5">
                <p class="text-slate-400 text-[10px] col-span-2">Sin evidencias adjuntas.</p>
            </div>
        </div>

        <!-- Trabajo a Realizar y Observaciones -->
        <div class="py-2.5 border-b border-dashed border-slate-300 space-y-1.5 text-[10px]">
            <div>
                <span class="text-slate-400 block text-[9px]">TRABAJO A REALIZAR:</span>
                <span id="tckTrabajo" class="font-bold block text-indigo-700">Por definir</span>
            </div>
            <div>
                <span class="text-slate-400 block text-[9px]">OBSERVACIONES / NOTAS:</span>
                <p id="tckNotas" class="bg-slate-50 p-1.5 rounded-lg mt-0.5 text-[10px]">Pendiente.</p>
            </div>
        </div>

        <!-- Totales / Presupuesto -->
        <div class="py-2.5 border-b border-dashed border-slate-300 space-y-1 text-[10px]">
            <div class="flex justify-between">
                <span>PRESUPUESTO:</span>
                <span id="tckPresupuesto" class="font-bold">S/ 0.00</span>
            </div>
            <div class="flex justify-between">
                <span>ADELANTO:</span>
                <span id="tckAdelanto" class="font-semibold text-emerald-600">S/ 0.00</span>
            </div>
            <div class="flex justify-between text-xs font-black border-t border-slate-100 pt-1.5 mt-1">
                <span>SALDO PENDIENTE:</span>
                <span id="tckSaldo" class="text-indigo-700">S/ 0.00</span>
            </div>
        </div>

        <!-- Pie de Ticket -->
        <div class="pt-3 text-center text-[9px] text-slate-400 space-y-0.5">
            <p>Conserve este comprobante para retirar su equipo.</p>
            <p>¡Gracias por su preferencia en BEATCELL!</p>
        </div>
    </div>

    <!-- Línea de corte (solo en pantalla; al imprimir, la copia del técnico va en otra hoja) -->
    <div class="separador-corte w-full max-w-[80mm] my-4 flex items-center gap-2 text-[10px] text-slate-400 font-mono">
        <span>✂</span>
        <span class="flex-1 border-t border-dashed border-slate-300"></span>
        <span>etiqueta del técnico</span>
        <span class="flex-1 border-t border-dashed border-slate-300"></span>
    </div>

    <!-- ETIQUETA DEL TÉCNICO: compacta, va pegada o sujeta al equipo dentro del taller -->
    <div
        id="ticketTecnico"
        class="w-full max-w-[80mm] bg-white p-3 rounded-2xl border border-slate-200 shadow-lg font-mono text-xs leading-snug box-border"
    >
        <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-dashed border-slate-300">
            <span class="text-[11px] font-black tracking-wider text-slate-900">BEATCELL</span>
            <span class="text-[9px] font-bold tracking-widest text-white bg-slate-900 px-1.5 py-0.5 rounded">COPIA TÉCNICO</span>
        </div>

        <div class="text-center py-1.5">
            <p id="tecCodigo" class="text-sm font-black text-indigo-600">REP-000000</p>
            <img id="tecBarcode" alt="Código de barras de la orden" class="hidden mx-auto mt-1 h-10 max-w-full" style="image-rendering: pixelated;">
        </div>

        <div class="py-1.5 border-t border-dashed border-slate-300 space-y-0.5 text-[10px]">
            <div class="flex justify-between gap-2"><span class="text-slate-400">CLIENTE:</span><span id="tecCliente" class="font-bold text-right">-</span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-400">TELÉFONO:</span><span id="tecTelefono">-</span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-400">EQUIPO:</span><span id="tecEquipo" class="font-bold text-right">-</span></div>
        </div>

        <div class="border-2 border-slate-900 rounded-lg px-1.5 py-1 my-1">
            <span class="text-slate-500 block text-[9px] font-bold">PIN / PATRÓN / CLAVE:</span>
            <span id="tecBloqueo" class="block text-sm font-black text-slate-900 break-words">-</span>
        </div>

        <div class="py-1.5 border-t border-dashed border-slate-300 space-y-0.5 text-[10px]">
            <div class="flex justify-between gap-2"><span class="text-slate-400">FALLA:</span><span id="tecFallaTipo" class="font-bold text-right">-</span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-400">TRABAJO:</span><span id="tecTrabajo" class="font-bold text-right text-indigo-700">Por definir</span></div>
            <p id="tecFalla" class="text-[9px] text-slate-600 mt-0.5">-</p>
        </div>

        <div class="pt-1.5 border-t border-dashed border-slate-300 flex justify-between gap-2 text-[9px] text-slate-500">
            <span>INGRESO: <span id="tecFecha">-</span></span>
            <span>TÉC.: <span id="tecTecnico">-</span></span>
        </div>

        <p class="pt-1.5 text-center text-[9px] font-bold text-slate-900">RETIRAR ANTES DE ENTREGAR EL EQUIPO</p>
    </div>

<script src="../assets/js/reparacion_qr.js"></script>
<script>
const estados = {
    recibido: 'Recibido',
    en_reparacion: 'En reparación',
    reparado: 'Reparado',
    entregado: 'Entregado'
};

function formatearFecha(fechaHora) {
    const raw = String(fechaHora || '');
    if (!raw) return '-';
    const partes = raw.split(' ');
    const fecha = partes[0] || '';
    const hora = partes[1] || '';
    const f = fecha.split('-');
    if (f.length !== 3) return raw;
    return `${f[2]}/${f[1]}/${f[0]} ${hora.slice(0, 5)}`;
}

// Dibuja el código de la orden en formato CODE128 (lo leen todas las pistolas lectoras).
// Si la librería no cargó, el comprobante se imprime igual, solo sin código de barras.
function dibujarCodigoBarras(codigo, idImagen = 'tckBarcode') {
    const img = document.getElementById(idImagen);
    if (!img || !codigo || typeof JsBarcode === 'undefined') return;

    try {
        JsBarcode(img, codigo, {
            format: 'CODE128',
            width: 2,
            height: 60,
            margin: 0,
            displayValue: false,
            background: '#ffffff',
            lineColor: '#000000'
        });
        img.classList.remove('hidden');
    } catch (e) {
        console.error('No se pudo generar el código de barras:', e);
    }
}

// "Sin clave", "sin bloqueo", "ninguno" o vacío = el equipo no tiene bloqueo
function tieneBloqueo(valor) {
    const texto = String(valor || '').trim();
    if (!texto) return false;
    return !/^(sin\s*(clave|bloqueo|pin|patr[oó]n|contrase[nñ]a)?|ninguno|ninguna|no\s*tiene|n\/a|-)$/i.test(texto);
}

function llenarCopiaTecnico(orden) {
    const poner = (id, valor) => { const el = document.getElementById(id); if (el) el.textContent = valor; };
    const codigo = orden.repair_code || `REP-${String(orden.id || 0).padStart(6, '0')}`;
    const bloqueo = orden.device_lock || orden.bloqueo;
    const equipo = [orden.device_type, orden.device_description || orden.equipo || orden.dispositivo].filter(Boolean).join(' ');
    const detalle = String(orden.fault_description || orden.falla || '').trim();

    poner('tecCodigo', codigo);
    dibujarCodigoBarras(orden.repair_code, 'tecBarcode');
    poner('tecCliente', orden.client_name || orden.cliente_nombre || '-');
    poner('tecTelefono', orden.client_phone || orden.cliente_telefono || '-');
    poner('tecEquipo', equipo || '-');
    poner('tecBloqueo', tieneBloqueo(bloqueo) ? String(bloqueo).trim() : 'Sin bloqueo');
    poner('tecFallaTipo', orden.failure_type || '-');
    poner('tecTrabajo', orden.work_requested || orden.work_type || orden.trabajo_realizar || 'Por definir');
    // Detalle resumido: la etiqueta es corta; el detalle completo se ve escaneando el código
    poner('tecFalla', detalle.length > 110 ? detalle.slice(0, 107).trimEnd() + '…' : (detalle || ''));
    poner('tecFecha', formatearFecha(orden.created_at || orden.fecha_ingreso));
    poner('tecTecnico', orden.technician_name || orden.tecnico_nombre || 'Sin asignar');
}

async function cargarTicket() {
    try {
        const res = await fetch(`../api/reparaciones.php?id=<?php echo $id; ?>`, {
            cache: 'no-store',
            credentials: 'same-origin'
        });
        const json = await res.json();

        if (!res.ok || json.status !== 'ok' || !json.data) {
            throw new Error(json.message || 'No se pudo cargar la orden.');
        }

        const orden = json.data;

        document.getElementById('tckCodigo').textContent = orden.repair_code || `REP-${String(orden.id || 0).padStart(6, '0')}`;
        dibujarCodigoBarras(orden.repair_code);
        mostrarQrReparacion(orden.id, 'tckQr', { envolturaId: 'tckQrWrap', enlaceId: 'tckQrLink' });
        document.getElementById('tckFecha').textContent = formatearFecha(orden.created_at || orden.fecha_ingreso);
        document.getElementById('tckCliente').textContent = orden.client_name || orden.cliente_nombre || '-';
        document.getElementById('tckDni').textContent = orden.client_dni || orden.dni || '-';
        document.getElementById('tckTelefono').textContent = orden.client_phone || orden.cliente_telefono || '-';
        document.getElementById('tckEstado').textContent = estados[orden.status] || orden.status || '-';
        document.getElementById('tckEquipo').textContent = orden.device_description || orden.equipo || orden.dispositivo || '-';
        document.getElementById('tckTipo').textContent = orden.device_type || orden.modelo || '-';
        // La clave de desbloqueo solo se imprime en la copia del técnico
        document.getElementById('tckBloqueo').textContent = tieneBloqueo(orden.device_lock || orden.bloqueo) ? 'Registrado' : 'Sin bloqueo';
        document.getElementById('tckFalla').textContent = orden.fault_description || orden.falla || '-';

        const contenedorEvidencias = document.getElementById('tckEvidencias');
        if (contenedorEvidencias) {
            contenedorEvidencias.replaceChildren();
            const evidencias = Array.isArray(orden.images) ? orden.images : [];
            if (evidencias.length === 0) {
                const mensaje = document.createElement('p');
                mensaje.className = 'text-slate-400 text-[10px] col-span-2';
                mensaje.textContent = 'Sin evidencias adjuntas.';
                contenedorEvidencias.appendChild(mensaje);
            } else {
                evidencias.forEach((evidencia) => {
                    if (!evidencia || !evidencia.url) return;
                    if (evidencia.type === 'image') {
                        const imagen = document.createElement('img');
                        imagen.src = evidencia.url;
                        imagen.alt = 'Evidencia';
                        imagen.className = 'w-full rounded border border-slate-200 object-contain';
                        imagen.style.maxHeight = '140px';
                        contenedorEvidencias.appendChild(imagen);
                    } else if (evidencia.type === 'video') {
                        const video = document.createElement('video');
                        video.src = evidencia.url;
                        video.controls = true;
                        video.className = 'w-full rounded border border-slate-200';
                        video.style.maxHeight = '140px';
                        contenedorEvidencias.appendChild(video);
                    }
                });
            }
        }

        // Mapeo de Trabajo a Realizar y Observaciones/Notas
        document.getElementById('tckTrabajo').textContent = orden.work_requested || orden.work_type || orden.trabajo_realizar || 'Por definir';
        document.getElementById('tckNotas').textContent = orden.observations || orden.repair_notes || orden.observaciones || 'Sin observaciones.';

        const total = Number(orden.total_amount || orden.presupuesto || 0);
        const adelanto = Number(orden.advance_amount || orden.adelanto || 0);
        const saldo = Math.max(0, total - adelanto);

        document.getElementById('tckPresupuesto').textContent = `S/ ${total.toFixed(2)}`;
        document.getElementById('tckAdelanto').textContent = `S/ ${adelanto.toFixed(2)}`;
        document.getElementById('tckSaldo').textContent = `S/ ${saldo.toFixed(2)}`;

        llenarCopiaTecnico(orden);

        // IMPRESIÓN AUTOMÁTICA: imprime ambas copias (cliente y técnico) una tras otra
        setTimeout(() => {
            window.print();
        }, 500);

    } catch (error) {
        console.error(error);
        document.getElementById('ticketContainer').innerHTML = `
            <p class="text-rose-500 text-center py-4">Error al cargar los datos de la orden.</p>
        `;
    }
}

async function descargarPDF() {
    const ticket = document.getElementById('ticketContainer');
    const codigo = document.getElementById('tckCodigo').textContent.trim();

    if (!ticket || codigo === 'REP-000000') {
        alert('Espera a que cargue la orden.');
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
        pdf.save(`Orden_${codigo}.pdf`);
    } catch (e) {
        console.error(e);
        alert('Error al generar el PDF.');
    }
}

async function compartirWhatsApp() {
    const telefono = document.getElementById('tckTelefono').textContent.trim().replace(/\D/g, '');
    const codigo = document.getElementById('tckCodigo').textContent.trim();
    const cliente = document.getElementById('tckCliente').textContent.trim();
    const equipo = document.getElementById('tckEquipo').textContent.trim();
    const tipo = document.getElementById('tckTipo').textContent.trim();
    const falla = document.getElementById('tckFalla').textContent.trim();
    const estado = document.getElementById('tckEstado').textContent.trim();
    const total = document.getElementById('tckPresupuesto').textContent.trim();
    const adelanto = document.getElementById('tckAdelanto').textContent.trim();
    const saldo = document.getElementById('tckSaldo').textContent.trim();

    if (!telefono || telefono === '-') {
        alert('Esta orden no tiene teléfono registrado.');
        return;
    }

    const qrEl = document.getElementById('tckQr');
    const qrLinkEl = document.getElementById('tckQrLink');
    let urlSeguimiento = (qrEl && qrEl.dataset && qrEl.dataset.url) ? qrEl.dataset.url : '';
    if (!urlSeguimiento && qrLinkEl && qrLinkEl.href && qrLinkEl.href.includes('seguimiento.php?t=')) {
        urlSeguimiento = qrLinkEl.href;
    }
    if (!urlSeguimiento) {
        try {
            const resQr = await fetch('../api/reparacion_qr.php?id=' + encodeURIComponent(<?php echo $id; ?>), {
                cache: 'no-store',
                credentials: 'same-origin'
            });
            const jsonQr = await resQr.json();
            if (resQr.ok && jsonQr && jsonQr.status === 'ok' && jsonQr.data && jsonQr.data.url) {
                urlSeguimiento = jsonQr.data.url;
            }
        } catch (e) {
            console.warn('No se pudo obtener el enlace de seguimiento para WhatsApp:', e);
        }
    }

    const numero = telefono.startsWith('51') ? telefono : '51' + telefono;
    const dispositivoTexto = (tipo && tipo !== '-' && !equipo.toLowerCase().startsWith(tipo.toLowerCase()))
        ? `${tipo} ${equipo}`.trim()
        : equipo;
    const mensaje = `Hola ${cliente}, te saludamos de SmartCell.\n\n` +
                    `Te brindamos los detalles de tu servicio técnico:\n\n` +
                    `*Orden:* ${codigo}\n` +
                    `*Dispositivo:* ${dispositivoTexto}\n` +
                    `*Motivo de reparación:* ${falla}\n` +
                    `*Estado actual:* ${estado}\n` +
                    `*Total:* ${total}\n` +
                    `*Adelanto:* ${adelanto}\n` +
                    `*Saldo pendiente:* ${saldo}\n` +
                    (urlSeguimiento ? `\n📲 *Sigue el estado y evidencias de tu equipo aquí:*\n${urlSeguimiento}\n` : '') +
                    `\nTe mantendremos informado sobre el avance de tu reparación.\n\n` +
                    `¡Gracias por confiar en nosotros!`;

    window.open(`https://wa.me/${numero}?text=${encodeURIComponent(mensaje)}`, '_blank');
}

cargarTicket();
</script>
</body>
</html>
