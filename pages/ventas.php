<?php
require_once '../includes/header.php';
require_once __DIR__ . '/../api/config/auth_guard.php';
requireAuth();
?>


<div class="max-w-6xl mx-auto space-y-5">
    <!-- Encabezado Beatcell -->
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">VENTAS</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Ventas</h1>
            <p class="text-xs text-slate-500 mt-0.5">Registro de ventas con detalle de la venta.</p>
        </div>
        <div class="flex gap-2">
            <button onclick="window.print()"
                class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer">
                Exportar PDF
            </button>
            <a href="pos.php" title="Venta rápida con escáner (POS)"
                class="px-4 py-2.5 bg-white border border-indigo-200 text-indigo-700 rounded-xl text-xs font-bold hover:bg-indigo-50 transition-colors">
                Venta rápida
            </a>
            <button onclick="abrirModalVenta()"
                class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
                Nueva venta
            </button>
        </div>
    </div>

    <!-- Barra de Filtros Flotante -->
    <div class="bg-white rounded-2xl p-5 border border-slate-100 shadow-xs grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Código de venta</label>
            <input type="text" id="filtroVentaCodigo" oninput="filtrarVentas()" placeholder="Buscar por código..."
                class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Desde</label>
            <input type="date" id="filtroVentaDesde" onchange="filtrarVentas()"
                class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Hasta</label>
            <input type="date" id="filtroVentaHasta" onchange="filtrarVentas()"
                class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Cliente</label>
            <input type="text" id="filtroVentaCliente" oninput="filtrarVentas()"
                placeholder="Buscar por nombre o DNI..."
                class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
    </div>

    <!-- Tarjetas de Conteo Resumen -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">VENTAS</span>
            <h3 id="resumenVentasTotal" class="text-3xl font-extrabold text-slate-900 mt-1">0</h3>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">EN ESTA PÁGINA</span>
            <h3 id="resumenVentasPagina" class="text-3xl font-extrabold text-indigo-600 mt-1">0</h3>
            <p class="text-[11px] text-slate-400 mt-0.5">Total global en la primera tarjeta</p>
        </div>
    </div>

    <!-- Tabla Blanca Limpia -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden">
        <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                <tr>
                    <th class="p-4">Código</th>
                    <th class="p-4">Fecha / Hora</th>
                    <th class="p-4">Cliente</th>
                    <th class="p-4 text-right">Total</th>
                    <th class="p-4 text-center">Registros</th>
                    <th class="p-4 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody id="listaVentas" class="divide-y divide-slate-100 text-slate-700">
                <tr>
                    <td colspan="6" class="py-12 text-center text-slate-400">Cargando ventas...</td>
                </tr>
            </tbody>
        </table>

        <!-- Paginación Inferior Beatcell -->
        <div
            class="p-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center text-[11px] text-slate-500 gap-2">
            <span id="infoPaginacionVentas">Mostrando 0 de 0</span>
            <div class="flex items-center gap-1 font-semibold">
                <button
                    class="px-2.5 py-1 rounded border border-slate-200 text-slate-400 cursor-not-allowed">Anterior</button>
                <span class="px-2 py-1 text-slate-700">Página 1/1</span>
                <button
                    class="px-2.5 py-1 rounded border border-slate-200 text-slate-400 cursor-not-allowed">Siguiente</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal para Registrar Venta -->
<div id="modalNuevaVenta"
    class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center hidden z-50 p-4">
    <div
        class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-xl border border-slate-100 max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center pb-3 border-b border-slate-100 mb-4">
            <h3 class="text-base font-bold text-slate-900">Registrar Venta</h3>
            <button type="button" onclick="cerrarModalVenta()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <form id="formVenta" class="space-y-4">
            <!-- Cliente con botón de alta rápida -->
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Cliente *</label>
                <div class="flex gap-2">
                    <select id="ventasCliente"
                        class="flex-1 p-2.5 border border-slate-200 rounded-xl text-xs bg-white outline-none" required>
                        <option value="">Cargando clientes...</option>
                    </select>
                    <button type="button" onclick="abrirModalClienteRapido()"
                        class="px-3 py-2.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 border border-indigo-200 rounded-xl text-xs font-bold transition-colors cursor-pointer"
                        title="Registrar cliente al vuelo">
                        + Nuevo
                    </button>
                </div>
            </div>

            <!-- Tipo de Comprobante y Datos de Facturación (SUNAT) -->
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/70 space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Comprobante *</label>
                        <select id="ventasDocType" class="w-full p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                            <option value="nota_venta">Nota de Venta (Interna)</option>
                            <option value="boleta">Boleta Electrónica (BBB1)</option>
                            <option value="factura">Factura Electrónica (FFF1)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Doc. Cliente (DNI/RUC)</label>
                        <input type="text" id="ventasCustomerDoc" placeholder="DNI o RUC" maxlength="11"
                            class="w-full p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Nombre / Razón Social</label>
                        <input type="text" id="ventasCustomerName" placeholder="Nombre completo o Empresa"
                            class="w-full p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                    </div>
                </div>
            </div>

            <!-- Input Escáner de Pistola (Lógica SaleFormModal.tsx) -->
            <div class="p-3 bg-indigo-50/50 rounded-xl border border-indigo-100 flex items-center gap-3">
                <div class="text-indigo-600">
                    <i data-lucide="scan" class="w-5 h-5"></i>
                </div>
                <div class="flex-1">
                    <input type="text" id="scanInput" placeholder="Escanear con pistola o escribir código (Enter)..."
                        class="w-full p-2 bg-white border border-indigo-200 rounded-lg text-xs font-medium text-slate-800 outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>
            <!-- Fotografías de la venta -->
            <div class="p-4 bg-white rounded-xl border border-slate-200 space-y-3">
                <div>
                    <label for="ventasFotos" class="block text-sm font-bold text-slate-700">
                        Fotografías de la venta
                    </label>
                    <p class="text-xs text-slate-500 mt-1">
                        Puedes tomar fotos con tu celular o seleccionar imágenes de tu dispositivo.
                    </p>
                </div>

                <input type="file" id="ventasFotos" accept="image/*" capture="environment" multiple
                    class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-semibold">

                <div id="ventasFotosVista" class="grid grid-cols-2 md:grid-cols-4 gap-3"></div>
            </div>

            <div class="p-4 bg-slate-50 rounded-xl border border-slate-200/60 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Selección Manual</label>
                        <select id="ventasProducto"
                            class="w-full p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                            <option value="">Seleccione un producto</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Cantidad</label>
                        <input type="number" id="ventasCantidad" min="1" value="1"
                            class="w-full p-2 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                    </div>
                    <div class="flex items-end">
                        <button type="button" onclick="agregarAlCarritoManual()"
                            class="w-full p-2 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-lg text-xs font-bold transition-colors cursor-pointer">
                            + Agregar
                        </button>
                    </div>
                </div>
            </div>

            <div class="border border-slate-200/70 rounded-xl overflow-hidden">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="bg-slate-50 text-slate-400 font-semibold uppercase text-[10px]">
                        <tr>
                            <th class="p-2.5">Producto</th>
                            <th class="p-2.5">P. Unit.</th>
                            <th class="p-2.5">Cant.</th>
                            <th class="p-2.5">Subtotal</th>
                            <th class="p-2.5 text-right">Quitar</th>
                        </tr>
                    </thead>
                    <tbody id="carritoCuerpo" class="divide-y divide-slate-100">
                        <tr>
                            <td colspan="5" class="p-4 text-center text-slate-400">El carrito está vacío</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex justify-between items-center pt-2">
                <span class="text-xs font-semibold text-slate-600">Total a Pagar:</span>
                <span id="totalPagar" class="text-xl font-extrabold text-slate-900">S/ 0.00</span>
            </div>

            <!-- Metodo de pago y número de operación -->
             <div class="p-4 bg-slate-50 rounded-xl border border-slate-200/70 space-y-3">
                <div>
                    <label for="ventasPaymentMethod" class="block text-xs font-semibold text-slate-600 mb-1">
                        Método de Pago *
                    </label>
                    <select id="ventasPaymentMethod"
                        class="w-full p-2.5 border border-slate-200 rounded-lg text-xs bg-white outline-none"
                        required>
                        <option value="efectivo">Efectivo</option>
                        <option value="plin">Plin</option>
                    </select>
                </div>

                <!-- QR DE PAGO PLIN -->

                <div id="ventasQrPlinContainer" class="hidden text-center space-y-2">
                    <p class="text-sm font-semibold text-gray-700">
                        Escanea el QR para pagar con Plin
                    </p>
                    <img
                        src="../assets/img/qr-plin.jpeg"
                        alt="Código QR de Plin de Smartcell"
                        class="w-56 max-w-full mx-auto rounded-xl border border-gray-200 p-2 bg-white"
                    >
                    <p class="text-xs text-gray-500">
                        Verifica que el monto y el destinatario sean correctos antes de confirmar el pago.
                    </p>
                </div>

                <div id="ventasOperacionContainer" class="hidden">
                    <label for="ventasOperationNumber" class="block text-xs font-semibold text-slate-600 mb-1">
                        Numero de Operación (opcional)
                    </label>
                    <input type="text" id="ventasOperationNumber" maxlength="100"
                        placeholder="Ingrese el número de operación (si aplica)"
                        class="w-full p-2.5 border border-slate-200 rounded-lg text-xs bg-white outline-none">
                </div>
             </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
                <button type="button" onclick="cerrarModalVenta()"
                    class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-medium hover:bg-slate-50 cursor-pointer">Cancelar</button>
                <button type="submit" id="btnSubmitVenta"
                    class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold transition-colors cursor-pointer">Completar
                    Venta</button>
            </div>
        </form>
    </div>
</div>

<script>
        // MOSTRAR U OCULTAR NÚMERO DE OPERACIÓN SEGÚN EL MÉTODO DE PAGO

        const metodoPagoVenta= document.getElementById('ventasPaymentMethod');
        const contenedorOperacion = document.getElementById('ventasOperacionContainer');
        const campoOperacion = document.getElementById('ventasOperationNumber');
        const contenedorQrPlin = document.getElementById('ventasQrPlinContainer');

        function actualizarCamposPagoVenta() {
            const requiereOperacion = metodoPagoVenta?.value === 'plin';

            contenedorOperacion?.classList.toggle('hidden', !requiereOperacion);
            contenedorQrPlin?.classList.toggle('hidden', !requiereOperacion);

            if (!requiereOperacion && campoOperacion) {
                campoOperacion.value = '';
            }
        }

        metodoPagoVenta?.addEventListener('change', actualizarCamposPagoVenta);

        //Estado inicial del formulario
        actualizarCamposPagoVenta();
    // VALIDADOR OFICIAL DE RUC SUNAT (Módulo 11)
  
    function validarRucSunat(ruc) {
        if (!/^\d{11}$/.test(ruc)) return false;

        // Prefijos válidos en Perú (10: persona con negocio, 15/16/17: especiales, 20: jurídica)
        const prefijosValidos = ['10', '15', '16', '17', '20'];
        if (!prefijosValidos.includes(ruc.substring(0, 2))) return false;

        const factores = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        let suma = 0;

        for (let i = 0; i < 10; i++) {
            suma += parseInt(ruc.charAt(i), 10) * factores[i];
        }

        const residuo = suma % 11;
        let digitoEsperado = 11 - residuo;

        if (digitoEsperado === 10) digitoEsperado = 0;
        else if (digitoEsperado === 11) digitoEsperado = 1;

        return digitoEsperado === parseInt(ruc.charAt(10), 10);
    }

    let listaCompletaClientes = [];

  
    // ALTA RÁPIDA DE CLIENTE (SweetAlert2)
  
  
    async function abrirModalClienteRapido() {
        const { value: formValues } = await Swal.fire({
            title: 'Alta rápida de cliente',
            html: `
                <div class="text-left space-y-3">
                    <div>
                        <label class="text-xs font-bold text-slate-700">DNI (8) o RUC (11) *</label>
                        <input id="swalDni" class="swal2-input !m-0 !w-full !text-xs" maxlength="11" placeholder="Ej. 72345678 o 20608549321">
                    </div>
                    <div>
                        <label class="text-xs font-bold text-slate-700">Nombres / Razón Social *</label>
                        <input id="swalNombre" class="swal2-input !m-0 !w-full !text-xs" placeholder="Nombres o Empresa">
                    </div>
                    <div id="swalApeContainer">
                        <label class="text-xs font-bold text-slate-700">Apellidos (solo personas)</label>
                        <input id="swalApellido" class="swal2-input !m-0 !w-full !text-xs" placeholder="Apellidos">
                    </div>
                    <div>
                        <label class="text-xs font-bold text-slate-700">Teléfono (opcional)</label>
                        <input id="swalTel" class="swal2-input !m-0 !w-full !text-xs" maxlength="9" placeholder="987654321">
                    </div>
                </div>
            `,
            focusConfirm: false,
            showCancelButton: true,
            confirmButtonText: 'Guardar y Seleccionar',
            cancelButtonText: 'Cancelar',
            didOpen: () => {
                const inputDoc = document.getElementById('swalDni');
                const apeCont = document.getElementById('swalApeContainer');
                const labelNombre = document.querySelector('#swalNombre')?.previousElementSibling;
                inputDoc.addEventListener('input', () => {
                    const val = inputDoc.value.trim();
                    if (val.length === 11) {
                        // Modo RUC
                        apeCont.style.display = 'none';
                        if (labelNombre) labelNombre.textContent = 'Razón Social *';
                    } else {
                        // Modo DNI
                        apeCont.style.display = 'block';
                        if (labelNombre) labelNombre.textContent = 'Nombres *';
                    }
                });
            },
            preConfirm: () => {
                const dni = document.getElementById('swalDni').value.trim();
                const nombre = document.getElementById('swalNombre').value.trim();
                const apellido = document.getElementById('swalApellido').value.trim();
                const phone = document.getElementById('swalTel').value.trim();

                // Validación de documento
                const esDni = /^\d{8}$/.test(dni);
                const esRuc = /^\d{11}$/.test(dni);

                if (!esDni && !esRuc) {
                    Swal.showValidationMessage('Ingrese un DNI (8 dígitos) o RUC (11 dígitos)');
                    return false;
                }

                // Validación matemática de RUC (SUNAT)
                if (esRuc && !validarRucSunat(dni)) {
                    Swal.showValidationMessage('El RUC ingresado no es válido según SUNAT (dígito verificador incorrecto).');
                    return false;
                }

                if (!nombre || (esDni && !apellido)) {
                    Swal.showValidationMessage(esRuc ? 'La Razón Social es requerida' : 'Nombres y Apellidos requeridos');
                    return false;
                }

                if (phone !== '' && !/^\d{9}$/.test(phone)) {
                    Swal.showValidationMessage('El teléfono debe tener 9 dígitos');
                    return false;
                }

                return { dni, first_name: nombre, last_name: apellido || '-', phone };
            }
        });

        if (!formValues) return;

        try {
            const res = await fetch('../api/clientes.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(formValues)
            });
            const json = await res.json();
            if (json.status !== 'ok') throw new Error(json.message || 'No se pudo crear el cliente.');

            // Recargar clientes y auto-seleccionar el nuevo
            const resCli = await fetch('../api/clientes.php');
            const dataCli = await resCli.json();
            const select = document.getElementById('ventasCliente');

            select.innerHTML = '<option value="">Seleccione un cliente</option>' +
                (dataCli.data || []).map(c => `<option value="${c.id}">${c.full_name} (${c.dni})</option>`).join('');

            // Dejar seleccionado el recién creado
            const nuevo = (dataCli.data || []).find(c => String(c.dni).trim() === formValues.dni);
            select.value = json.client_id || nuevo?.id || '';

            Swal.fire({ icon: 'success', title: 'Cliente agregado', timer: 1200, showConfirmButton: false });
        } catch (err) {
            Swal.fire({ icon: 'error', title: 'Error', text: err.message });
        }
    }

    // FOTOGRAFÍAS
   
    const inputFotos = document.getElementById('ventasFotos');
    const contenedorFotos = document.getElementById('ventasFotosVista');
    const MAX_FOTOS = 10;

    // Conserva las fotografías seleccionadas entre distintas selecciones.
    let fotosSeleccionadas = [];

    inputFotos.addEventListener('change', function () {
        const nuevasFotos = Array.from(inputFotos.files || []);

        nuevasFotos.forEach(function (archivo) {
            if (!archivo.type.startsWith('image/')) {
                return;
            }

            if (fotosSeleccionadas.length >= MAX_FOTOS) {
                return;
            }

            fotosSeleccionadas.push(archivo);
        });
        inputFotos.value = '';

        if (fotosSeleccionadas.length >= MAX_FOTOS && nuevasFotos.length > 0) {
            Swal.fire({
                icon: 'warning',
                title: 'Límite de fotografías',
                text: 'Puedes agregar hasta 10 fotografías por venta.'
            });
        }
        mostrarFotografias();
    });
    function mostrarFotografias() {
        contenedorFotos.innerHTML = '';

        fotosSeleccionadas.forEach(function (archivo, indice) {
            const tarjeta = document.createElement('div');
            tarjeta.className = 'relative';
            const imagen = document.createElement('img');
            imagen.src = URL.createObjectURL(archivo);
            imagen.alt = 'Fotografía de la venta';
            imagen.className =
                'w-full h-28 object-cover rounded-lg border border-slate-200';
            const botonEliminar = document.createElement('button');
            botonEliminar.type = 'button';
            botonEliminar.textContent = '✕';
            botonEliminar.title = 'Eliminar fotografía';
            botonEliminar.className =
                'absolute top-1 right-1 bg-red-600 text-white rounded-full w-7 h-7 font-bold';
            botonEliminar.addEventListener('click', function () {
                fotosSeleccionadas.splice(indice, 1);
                mostrarFotografias();
            });
            tarjeta.appendChild(imagen);
            tarjeta.appendChild(botonEliminar);
            contenedorFotos.appendChild(tarjeta);
        });
    }
    let todasVentas = [];
    let catalogoProductos = [];
    let carrito = [];

    async function cargarDatosIniciales() {
        try {
            // 1. Cargar Clientes
            const resCli = await fetch('../api/clientes.php');
            const jsonCli = await resCli.json();
            const selectCliente = document.getElementById('ventasCliente');

            selectCliente.innerHTML = '<option value="">Seleccione un cliente</option>' +
                (jsonCli.data || []).map(c => `<option value="${c.id}">${c.full_name} (${c.dni})</option>`).join('');

            // ============================================================
            // SELECCIÓN SEGURA DEL CLIENTE COMODÍN
            // Busca por DNI ('00000000' o '0') o por nombre
            // ("público en general"), tolerando número o string.
            // ============================================================
            const clienteGenerico = (jsonCli.data || []).find(c => {
                const dniLimpio = String(c.dni ?? '').trim();
                const nombre = (c.full_name || '').toLowerCase();
                return dniLimpio === '00000000' || dniLimpio === '0' || nombre.includes('público en general');
            });

            if (clienteGenerico) {
                selectCliente.value = clienteGenerico.id;
            }
         

            // 2. Cargar Productos
            const resProd = await fetch('../api/productos.php');
            const jsonProd = await resProd.json();
            catalogoProductos = jsonProd.data || [];
            document.getElementById('ventasProducto').innerHTML = '<option value="">Seleccione un producto</option>' +
                catalogoProductos.map(p => `
                <option value="${p.id}" ${p.quantity <= 0 ? 'disabled' : ''}>
                    ${p.name} - S/ ${parseFloat(p.sale_price).toFixed(2)} (Stock: ${p.quantity})
                </option>
            `).join('');

            // 3. Cargar Historial
            cargarHistorialVentas();

        } catch (e) {
            console.error('Error al inicializar datos:', e);
        }
    }

    async function cargarHistorialVentas() {
        try {
            const res = await fetch('../api/ventas.php');
            const json = await res.json();
            todasVentas = json.data || [];
            document.getElementById('resumenVentasTotal').textContent = todasVentas.length;
            document.getElementById('resumenVentasPagina').textContent = todasVentas.length;
            document.getElementById('infoPaginacionVentas').textContent = `Mostrando 1-${todasVentas.length} de ${todasVentas.length}`;
            renderizarTablaVentas(todasVentas);
        } catch (e) {
            document.getElementById('listaVentas').innerHTML = `<tr><td colspan="6" class="p-6 text-center text-rose-500">Error al cargar ventas.</td></tr>`;
        }
    }

    function formatearFechaHora(fechaHora, fechaFallback = '') {
        const raw = String(fechaHora || '').trim();

        if (raw) {
            const partes = raw.split(' ');
            const fecha = partes[0] || '';
            const hora = partes[1] || '';

            const f = fecha.split('-');

            if (f.length === 3) {
                return `${f[2]}/${f[1]}/${f[0]}${hora ? ' ' + hora.slice(0, 8) : ''}`;
            }
        }

        const fallback = String(fechaFallback || '').trim();

        if (fallback) {
            const f = fallback.split('-');

            if (f.length === 3) {
                return `${f[2]}/${f[1]}/${f[0]}`;
            }
        }

        return '-';
    }
    function renderizarTablaVentas(datos) {
        const tbody = document.getElementById('listaVentas');
        if (datos.length === 0) {
            tbody.innerHTML = `<tr><td colspan="6" class="py-12 text-center text-slate-400">No se encontraron ventas coincidentes.</td></tr>`;
            return;
        }

   tbody.innerHTML = datos.map(v => `
        <tr class="hover:bg-slate-50/60 transition-colors">
            <td class="p-4 font-mono font-medium text-slate-500">${escapeHtml(v.sale_code)}</td>
            <td class="p-4 text-slate-500">${escapeHtml(formatearFechaHora(v.created_at, v.sale_date))}</td>
            <td class="p-4 font-bold text-slate-900">${escapeHtml(v.client_name || 'Consumidor Final')}</td>
            <td class="p-4 text-right font-semibold text-slate-900">${formatCurrency(v.total_amount)}</td>
            <td class="p-4 text-center text-slate-600">${escapeHtml(v.total_items)}</td>
            <td class="p-4 text-right space-x-1 whitespace-nowrap">
                <button onclick="imprimirTicket(${v.id})" class="px-2 py-1 text-[11px] font-semibold text-slate-600 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer">Ver</button>
                <button onclick="editarVentaAviso()" class="px-2 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg cursor-pointer">Editar</button>
                <?php if (currentUserIsAdmin()): ?>
                <a href="devolucion_venta.php?id=${Number(v.id)}" class="px-2 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg">Devolver</a>
                <button onclick="eliminarVenta(${v.id})" class="px-2 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg cursor-pointer">Anular</button>
                <?php endif; ?>
            </td>
        </tr>
    `).join('');
    }

  function filtrarVentas() {
        const cod = document.getElementById('filtroVentaCodigo').value.toLowerCase().trim();
        const cli = document.getElementById('filtroVentaCliente').value.toLowerCase().trim();
        const desde = document.getElementById('filtroVentaDesde').value;
        const hasta = document.getElementById('filtroVentaHasta').value;

        const filtradas = todasVentas.filter(v => {
            const cCod = (v.sale_code || '').toLowerCase().includes(cod);
            const cCli = (v.client_name || '').toLowerCase().includes(cli) || (v.client_dni || '').includes(cli);
            const fecha = v.sale_date || '';
            const cDesde = !desde || fecha >= desde;
            const cHasta = !hasta || fecha <= hasta;
            return cCod && cCli && cDesde && cHasta;
        });

        document.getElementById('resumenVentasPagina').textContent = filtradas.length;
        document.getElementById('infoPaginacionVentas').textContent = `Mostrando 1-${filtradas.length} de ${filtradas.length}`;
        renderizarTablaVentas(filtradas);
    }

    function abrirModalVenta() {
        document.getElementById('modalNuevaVenta').classList.remove('hidden');
        setTimeout(() => {
            const scan = document.getElementById('scanInput');
            scan?.focus();
        }, 200);
    }

    function cerrarModalVenta() {
        document.getElementById('modalNuevaVenta').classList.add('hidden');
        carrito = [];
        fotosSeleccionadas = [];
        mostrarFotografias();
        renderizarCarrito();
        document.getElementById('formVenta').reset();
    }

    function imprimirTicket(id) {
        window.open(`ticket_venta.php?id=${id}`, '_blank', 'noopener,noreferrer,width=450,height=680');
    }

    function editarVentaAviso() {
        Swal.fire({ icon: 'info', title: 'Comprobante Cerrado', text: 'Por integridad contable y de stock, los comprobantes emitidos no se pueden modificar.' });
    }

    async function eliminarVenta(id) {
        const confirm = await Swal.fire({
            title: '¿Anular venta?',
            text: 'Esta acción removerá el comprobante del registro activo.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, anular',
            cancelButtonText: 'Cancelar'
        });

        if (!confirm.isConfirmed) return;

        try {
            const res = await fetch(`../api/ventas.php?id=${id}`, {
                method: 'DELETE'
            });

            const data = await res.json();

            if (!res.ok || data.status !== 'ok') {
                await Swal.fire({
                    icon: 'error',
                    title: 'No se pudo anular la venta',
                    text: data.message || `Error del servidor (${res.status}).`
                });
                return;
            }

            await cargarHistorialVentas();

            Swal.fire({
                icon: 'success',
                title: 'Venta anulada',
                text: data.message || 'La venta fue anulada correctamente.'
            });

        } catch (error) {
            console.error('Error al anular venta:', error);
            Swal.fire({
                icon: 'error',
                title: 'Error de conexión',
                text: 'No se pudo completar la solicitud de anulación.'
            });
        }
    }

    // ----------------------------------------------------
    // LÓGICA DEL ESCÁNER DE PISTOLA (SaleFormModal.tsx)
    // ----------------------------------------------------
    const scanInput = document.getElementById('scanInput');

    scanInput?.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();

        // Normalización de comilla por guion (teclados ES)
        const raw = scanInput.value.trim().replace(/'/g, '-');
        if (!raw) return;

        // Buscar en el catálogo precargado
        const prod = catalogoProductos.find(p => p.code.toLowerCase() === raw.toLowerCase());

        if (!prod) {
            Swal.fire({
                icon: 'warning',
                title: 'No encontrado',
                text: `No existe el código: ${raw}`,
                timer: 1500,
                showConfirmButton: false
            });
            scanInput.value = '';
            setTimeout(() => scanInput.focus(), 60);
            return;
        }

        if (prod.quantity <= 0) {
            Swal.fire({
                icon: 'error',
                title: 'Sin Stock',
                text: `El producto "${prod.name}" no tiene unidades disponibles.`,
                timer: 1500,
                showConfirmButton: false
            });
            scanInput.value = '';
            setTimeout(() => scanInput.focus(), 60);
            return;
        }

        // Agregar o incrementar +1
        const itemExistente = carrito.find(i => i.product_id == prod.id);
        if (itemExistente) {
            if (itemExistente.quantity + 1 > prod.quantity) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Límite alcanzado',
                    text: `Solo quedan ${prod.quantity} unidades de "${prod.name}".`,
                    timer: 1500,
                    showConfirmButton: false
                });
            } else {
                itemExistente.quantity += 1;
                renderizarCarrito();
            }
        } else {
            carrito.push({
                product_id: prod.id,
                name: prod.name,
                unit_price: parseFloat(prod.sale_price),
                quantity: 1
            });
            renderizarCarrito();
        }

        // Limpieza y re-foco a 60ms para escaneos continuos
        scanInput.value = '';
        setTimeout(() => scanInput.focus(), 60);
    });

    // Selección manual
    function agregarAlCarritoManual() {
        const prodId = parseInt(document.getElementById('ventasProducto').value);
        const qty = parseInt(document.getElementById('ventasCantidad').value);

        if (!prodId || isNaN(qty) || qty <= 0) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: 'Selecciona un producto y cantidad válida.' });
            return;
        }

        const producto = catalogoProductos.find(p => p.id == prodId);
        if (!producto) return;

        if (qty > producto.quantity) {
            Swal.fire({ icon: 'error', title: 'Stock Insuficiente', text: `Solo quedan ${producto.quantity} unidades en almacén.` });
            return;
        }

        const itemExistente = carrito.find(i => i.product_id == prodId);
        if (itemExistente) {
            if (itemExistente.quantity + qty > producto.quantity) {
                Swal.fire({ icon: 'error', title: 'Stock Excedido', text: `Supera el total disponible en almacén (${producto.quantity}).` });
                return;
            }
            itemExistente.quantity += qty;
        } else {
            carrito.push({
                product_id: producto.id,
                name: producto.name,
                unit_price: parseFloat(producto.sale_price),
                quantity: qty
            });
        }

        renderizarCarrito();
        document.getElementById('ventasCantidad').value = 1;
    }

    function eliminarDelCarrito(index) {
        carrito.splice(index, 1);
        renderizarCarrito();
    }

    function renderizarCarrito() {
        const tbody = document.getElementById('carritoCuerpo');
        if (carrito.length === 0) {
            tbody.innerHTML = `<tr><td colspan="5" class="p-4 text-center text-slate-400">El carrito está vacío</td></tr>`;
            document.getElementById('totalPagar').textContent = "S/ 0.00";
            return;
        }

        let total = 0;
        tbody.innerHTML = carrito.map((item, idx) => {
            const subtotal = item.quantity * item.unit_price;
            total += subtotal;
            return `
            <tr>
                <td class="p-2.5 font-bold text-slate-900">${escapeHtml(item.name)}</td>
                <td class="p-2.5">${formatCurrency(item.unit_price)}</td>
                <td class="p-2.5">${item.quantity}</td>
                <td class="p-2.5 font-semibold text-slate-900">${formatCurrency(subtotal)}</td>
                <td class="p-2.5 text-right">
                    <button type="button" onclick="eliminarDelCarrito(${idx})" class="text-rose-500 font-bold hover:text-rose-700 cursor-pointer">&times;</button>
                </td>
            </tr>
        `;
        }).join('');

        document.getElementById('totalPagar').textContent = formatCurrency(total);
    }

    document.getElementById('formVenta').addEventListener('submit', async (e) => {
        e.preventDefault();

        if (carrito.length === 0) {
            Swal.fire({ icon: 'warning', title: 'Carrito Vacío', text: 'Agrega al menos un producto a la orden.' });
            return;
        }

        const btnSubmit = document.getElementById('btnSubmitVenta');
        const idempKey = generateIdempotencyKey();
        const payload = {
            idempotency_key:  idempKey,
            client_id:        document.getElementById('ventasCliente').value,
            items:            carrito,
            document_type:    document.getElementById('ventasDocType')?.value  || 'nota_venta',
            customer_doc:     document.getElementById('ventasCustomerDoc')?.value?.trim()  || '',
            customer_name:    document.getElementById('ventasCustomerName')?.value?.trim() || '',
            payment_method:   document.getElementById('ventasPaymentMethod')?.value,
            operation_number: document.getElementById('ventasOperationNumber')?.value?.trim() || ''
        };

        const formData = new FormData();
        formData.append('payload', JSON.stringify(payload));
        formData.append('idempotency_key', idempKey);
        setButtonLoading(btnSubmit, true, 'Registrando venta...');
        //Adjuntar fotos seleccionadas a la venta
        fotosSeleccionadas.forEach(function (archivo) {
            formData.append('fotos[]', archivo);
        });

        try {
            const res = await fetch('../api/ventas.php', {
                method: 'POST',
                headers: { 'X-Idempotency-Key': idempKey },
                body: formData
            });

            const textoRespuesta = await res.text();
            console.log('Respuesta de ventas.php:', textoRespuesta);

            let result;

            try {
                result = JSON.parse(textoRespuesta);
            } catch (error) {
                throw new Error(
                    'El servidor no devolvió JSON válido. Revisa la consola (F12).'
                );
            }

            if (!res.ok || result.status !== 'ok') {
                throw new Error(
                    result.message || `Error del servidor: HTTP ${res.status}`
                );
            }

            const idVenta = result.sale_id;

            cerrarModalVenta();

            Swal.fire({
                icon: 'success',
                title: 'Venta Registrada',
                text: result.message || 'La venta se registró correctamente.',
                showCancelButton: true,
                confirmButtonText: '🖨️ Imprimir Ticket',
                cancelButtonText: 'Cerrar'
            }).then((choice) => {
                if (choice.isConfirmed && idVenta) {
                    imprimirTicket(idVenta);
                }
            });

            cargarDatosIniciales();

        } catch (error) {
            console.error('Error al guardar la venta:', error);

            Swal.fire({
                icon: 'error',
                title: 'No se pudo completar la venta',
                text: error.message || 'Ocurrió un error inesperado.'
            });
        } finally {
            setButtonLoading(btnSubmit, false);
        }
    });

    cargarDatosIniciales();
</script>

<?php require_once '../includes/footer.php'; ?>