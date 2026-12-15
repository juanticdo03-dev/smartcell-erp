<?php
require_once __DIR__ . '/../api/config/auth_guard.php';
requireAuth();
requireAdmin();

if (!currentUserIsAdmin()) {
    header('Location: inventario.php');
    exit;
}

require_once '../includes/header.php';
?>
<!-- SheetJS 0.20.3: lectura del Excel en el navegador (versión con parches de seguridad) -->
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
<!-- JSZip 3.10.1: extrae las fotos pegadas dentro del Excel -->
<script src="https://cdn.jsdelivr.net/npm/jszip@3.10.1/dist/jszip.min.js"></script>

<div class="max-w-6xl mx-auto space-y-5" data-nx-module-panel="productos_importar">
    <!-- Encabezado -->
    <div class="nx-page-header flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 block">INVENTARIO</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Importar productos desde Excel</h1>
            <p class="text-xs text-slate-500 mt-0.5">Registra muchos productos a la vez con la plantilla y sus fotos.</p>
        </div>
        <div class="nx-actions flex flex-wrap gap-2">
            <a href="inventario.php" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors">
                Volver a productos
            </a>
            <button type="button" onclick="abrirInstruccionesIA()" class="px-5 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition-colors cursor-pointer inline-flex items-center gap-2">
                <i data-lucide="sparkles" class="w-4 h-4"></i>
                Instrucciones para IA
            </button>
            <button type="button" onclick="descargarPlantilla()" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer inline-flex items-center gap-2">
                <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                Descargar plantilla
            </button>
        </div>
    </div>

    <!-- Pasos -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="nx-card bg-white rounded-2xl p-5 border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-600">Paso 1</span>
            <h3 class="text-sm font-bold text-slate-900 mt-1">Llena la plantilla</h3>
            <p class="text-[11px] text-slate-500 mt-1">Una fila por producto, con los mismos campos de "Nuevo producto". Obligatorios: <strong>Nombre / Modelo</strong> y <strong>P. Venta</strong>. La foto se <strong>pega en la celda "Imagen del producto"</strong> (también se acepta el nombre del archivo o una URL).</p>
        </div>

        <div class="nx-card bg-white rounded-2xl p-5 border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-600">Paso 2</span>
            <h3 class="text-sm font-bold text-slate-900 mt-1">Sube el Excel</h3>
            <label for="archivoExcel" class="mt-3 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-indigo-500/30 bg-indigo-500/10 text-indigo-300 text-xs font-bold cursor-pointer hover:bg-indigo-500/20 transition-colors">
                <i data-lucide="upload" class="w-4 h-4"></i>
                Elegir archivo .xlsx
            </label>
            <input type="file" id="archivoExcel" accept=".xlsx,.xls,.csv" class="hidden">
            <p id="nombreExcel" class="text-[10px] text-slate-400 mt-2">Ningún archivo seleccionado</p>
        </div>

        <div class="nx-card bg-white rounded-2xl p-5 border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-600">Paso 3 (opcional)</span>
            <h3 class="text-sm font-bold text-slate-900 mt-1">Agrega las fotos</h3>
            <label for="archivosFotos" class="mt-3 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-indigo-500/30 bg-indigo-500/10 text-indigo-300 text-xs font-bold cursor-pointer hover:bg-indigo-500/20 transition-colors">
                <i data-lucide="images" class="w-4 h-4"></i>
                Elegir fotos
            </label>
            <input type="file" id="archivosFotos" accept="image/jpeg,image/png,image/webp" multiple class="hidden">
            <p id="resumenFotos" class="text-[10px] text-slate-400 mt-2">Solo si las fotos NO están pegadas en el Excel. Puedes seleccionar varias a la vez (JPG, PNG o WEBP).</p>
            <p id="resumenFotosExcel" class="hidden text-[10px] text-emerald-500 mt-1"></p>
        </div>
    </div>

    <!-- Resumen -->
    <div id="panelResumen" class="hidden grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Filas leídas</span>
            <h3 id="resTotal" class="text-3xl font-extrabold text-slate-900 mt-1">0</h3>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Listas para importar</span>
            <h3 id="resValidas" class="text-3xl font-extrabold text-emerald-500 mt-1">0</h3>
            <p id="resOmitidos" class="hidden text-[11px] text-slate-400 mt-0.5"></p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Con errores</span>
            <h3 id="resErrores" class="text-3xl font-extrabold text-rose-500 mt-1">0</h3>
            <p class="text-[11px] text-slate-400 mt-0.5">No se importarán</p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Con foto</span>
            <h3 id="resFotos" class="text-3xl font-extrabold text-indigo-500 mt-1">0</h3>
        </div>
    </div>

    <!-- Vista previa -->
    <div id="panelPrevia" class="hidden bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Vista previa</h3>
                <p class="text-[11px] text-slate-500">Revisa los datos antes de importar. Las filas en rojo deben corregirse en el Excel.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" id="btnDescargarErrores" onclick="descargarFilasConError()" class="hidden px-4 py-2.5 bg-white border border-rose-200 text-rose-600 rounded-xl text-xs font-bold hover:bg-rose-50 transition-colors cursor-pointer">
                    Descargar filas con error
                </button>
                <button type="button" id="btnImportar" onclick="iniciarImportacion()" class="px-5 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    Importar productos
                </button>
            </div>
        </div>

        <div id="barraProgreso" class="hidden px-5 pt-4">
            <div class="flex justify-between text-[11px] text-slate-500 mb-1">
                <span id="textoProgreso">Importando...</span>
                <span id="porcentajeProgreso">0%</span>
            </div>
            <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                <div id="rellenoProgreso" class="h-full bg-indigo-500 transition-all" style="width: 0%"></div>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table data-nx-table data-nx-summary="off" class="w-full text-left border-collapse text-xs">
                <thead class="bg-slate-50/60 text-slate-400 font-semibold uppercase text-[10px] border-b border-slate-100">
                    <tr>
                        <th class="p-3">Fila</th>
                        <th class="p-3">Foto</th>
                        <th class="p-3">Producto</th>
                        <th class="p-3">Categoría</th>
                        <th class="p-3 text-right">Costo</th>
                        <th class="p-3 text-right">Venta</th>
                        <th class="p-3 text-center">Cant.</th>
                        <th class="p-3">Código</th>
                        <th class="p-3">Estado</th>
                    </tr>
                </thead>
                <tbody id="tablaPrevia" class="divide-y divide-slate-100 text-slate-700"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Instrucciones para llenar la plantilla con una IA gratuita (ChatGPT, Gemini, Claude...).
     z-index con !important: los estilos globales fuerzan 1040 en las ventanas "fixed inset-0". -->
<div id="modalInstruccionesIA" class="fixed inset-0 bg-slate-900/80 hidden items-center justify-center p-2 sm:p-6" style="z-index: 100000 !important;">
    <div class="bg-white rounded-2xl w-full max-w-3xl max-h-full overflow-y-auto p-5 sm:p-6 shadow-2xl border border-slate-100 flex flex-col gap-4">
        <div class="flex justify-between items-start gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">Llenar la plantilla con una IA gratuita</h3>
                <p class="text-[11px] text-slate-400">Para registrar muchos productos a partir de fotos de la caja y del sticker de precio.</p>
            </div>
            <button type="button" onclick="cerrarInstruccionesIA()" class="sc-btn-cerrar" title="Cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>

        <ol class="text-xs text-slate-600 space-y-1.5 list-decimal pl-4" style="list-style: decimal !important;">
            <li>Pulsa <strong>"Copiar instrucciones"</strong> y pégalas en un <strong>chat nuevo</strong> de ChatGPT, Gemini o Claude (versión gratuita).</li>
            <li>En el mismo chat, sube las <strong>fotos de los productos</strong> (caja y sticker visibles). Envía pocas por mensaje, por ejemplo <strong>5 a 10</strong>.</li>
            <li>Selecciona la <strong>tabla</strong> de la respuesta con el mouse, cópiala y pégala en la plantilla de Excel, en la celda <strong>A2</strong> de la hoja "Productos". Repite con el siguiente grupo de fotos debajo de la última fila.</li>
            <li>Opcional: pega la foto de cada producto en su celda <strong>"Imagen del producto"</strong>. Completa la <strong>Cantidad Inicial</strong>.</li>
            <li>Guarda el Excel y súbelo en el <strong>Paso 2</strong>. Revisa la vista previa: lo marcado en rojo o amarillo se corrige antes de importar.</li>
        </ol>

        <div>
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <label for="textoInstruccionesIA" class="text-xs font-bold text-slate-700">Instrucciones (reglas de la tienda)</label>
                <span id="avisoCopiadoIA" class="hidden text-[11px] font-semibold text-emerald-500">✓ Copiado</span>
            </div>
            <textarea id="textoInstruccionesIA" readonly rows="14" class="w-full p-3 border border-slate-200 rounded-xl text-[11px] leading-relaxed font-mono bg-slate-50 text-slate-700 outline-none resize-y">Eres un asistente para registrar productos de la tienda SmartCell (accesorios y tecnología, Perú). Te enviaré fotos de productos: la caja y/o el sticker de precio de la tienda. Por cada producto, extrae los datos siguiendo estas reglas y responde con UNA TABLA de 7 columnas, con estos títulos exactos y en este orden:

Nombre / Modelo * | Código (Opcional) | Categoría | Cantidad Inicial | P. Venta (S/) * | Costo actual (S/) | Imagen del producto

REGLAS

1. Nombre / Modelo: marca + modelo + tipo de producto, en español y en una sola línea (máximo 80 caracteres). Ejemplo: "Xiaomi Redmi Buds 5 - Audífonos Bluetooth". Sin frases publicitarias. Si no se puede leer, deja la celda vacía.

2. Código (Opcional): los dígitos impresos debajo del código de barras de la caja (EAN o UPC, de 8 a 13 dígitos), sin espacios. Si no se ven con claridad, deja la celda vacía. No inventes ni completes dígitos.

3. Categoría: escribe solo una de estas cinco: Celulares, Computadoras/Laptops, Accesorios, Repuestos, Otros.
   - Accesorios: audífonos, cargadores, cables, fundas, micas, soportes, parlantes, power banks, memorias.
   - Computadoras/Laptops: laptops, mouse, teclados, hubs USB, monitores.
   - Repuestos: pantallas, baterías, flex y piezas para reparación.
   - Celulares: solo el equipo celular. Una funda o soporte "para celular" es Accesorios.

4. Cantidad Inicial: déjala vacía.

5. Precios (se leen del sticker de la tienda):
   - P. Venta (S/): el número de precio impreso con la letra MÁS GRANDE. Se decide por el tamaño de los dígitos, no por su valor.
   - Costo actual (S/): el otro número de precio, impreso con letra más pequeña.
   - Ignora las fechas (por ejemplo 12/11/26, 12-11-2026 o 2026) y todo número que no sea un precio: códigos, modelos, capacidades (20W, 5000mAh, 64GB), etc.
   - Escribe solo el número, con punto decimal y sin "S/". Ejemplo: 45.00
   - El costo nunca es mayor que el precio de venta. Si lo ves así, revisa de nuevo; si dudas, deja el costo vacío.
   - Si no hay sticker o el precio no se lee, deja la celda vacía. No inventes precios.

6. Imagen del producto: déjala vacía.

7. Una fila por producto. Si una foto muestra varios productos, haz una fila para cada uno. No repitas un producto que ya pusiste.

8. Responde solo con la tabla. Después de la tabla puedes agregar una lista corta titulada "Revisar:" con las filas en las que no estés seguro y el motivo.</textarea>
        </div>

        <p class="text-[10px] text-slate-400">Las versiones gratuitas tienen límites de fotos y mensajes por día. Revisa siempre la vista previa: la IA puede equivocarse con precios borrosos o escritos a mano. El sistema vuelve a validar categorías, precios y duplicados.</p>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" onclick="cerrarInstruccionesIA()" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-lg text-xs font-medium cursor-pointer">Cerrar</button>
            <button type="button" onclick="copiarInstruccionesIA()" class="px-4 py-2 bg-[#4f46e5] text-white rounded-lg text-xs font-bold cursor-pointer">📋 Copiar instrucciones</button>
        </div>
    </div>
</div>

<script>
// =====================================================
// CONFIGURACIÓN
// =====================================================

const IMPORT_CATEGORIAS = ['Celulares', 'Computadoras/Laptops', 'Accesorios', 'Repuestos', 'Otros'];
const IMPORT_MAX_FILAS = 500;
const IMPORT_TAMANO_LOTE = 10;
const IMPORT_LADO_MAX_FOTO = 800;
const IMPORT_FORMATOS_FOTO = ['image/jpeg', 'image/png', 'image/webp'];

// Mismos campos y orden que el formulario "Nuevo producto"
const ENCABEZADOS_PLANTILLA = [
    'Nombre / Modelo *',
    'Código (Opcional)',
    'Categoría',
    'Cantidad Inicial',
    'P. Venta (S/) *',
    'Costo actual (S/)',
    'Imagen del producto'
];

const RUTA_PLANTILLA = '../assets/plantillas/plantilla_productos_smartcell.xlsx';

// Nombres de columna aceptados (ya normalizados: sin tildes, minúsculas, "_" en vez de espacios)
const ALIAS_COLUMNAS = {
    name:       ['nombre', 'nombre_del_producto', 'nombre_producto', 'nombre_modelo', 'producto', 'modelo'],
    category:   ['categoria', 'tipo'],
    cost_price: ['costo', 'costo_compra', 'costo_actual', 'precio_de_compra', 'precio_compra', 'compra'],
    sale_price: ['precio_venta', 'precio_de_venta', 'precio', 'venta', 'p_venta', 'pvp'],
    quantity:   ['cantidad', 'cantidad_inicial', 'stock'],
    code:       ['codigo_de_barras', 'codigo', 'codigo_barras', 'sku'],
    image:      ['imagen_del_producto', 'imagen', 'imagen_producto', 'foto', 'imagen_archivo']
    // Cualquier otra columna (Color, Fecha, Observaciones, N°...) se ignora
};

// Cuando la categoría es una descripción ("Audífonos inalámbricos..."), se asigna por palabras clave.
// Se revisa en este orden; la primera que coincide gana.
const PALABRAS_CATEGORIA = [
    ['Repuestos', ['repuesto', 'pantalla_para', 'display', 'flex', 'pin_de_carga', 'bateria_para', 'tapa_trasera', 'modulo']],
    ['Computadoras/Laptops', ['laptop', 'computadora', 'notebook', 'mouse', 'teclado', 'hub_usb', 'monitor', 'cpu']],
    ['Accesorios', ['audifono', 'auricular', 'earbud', 'earphone', 'handsfree', 'parlante', 'cable', 'cargador', 'adaptador',
                    'power_bank', 'powerbank', 'soporte', 'memoria', 'microsd', 'lector', 'mica', 'funda', 'case', 'protector',
                    'selfie', 'tripode', 'transmisor', 'radio', 'joystick', 'control', 'pila', 'bateria', 'limpieza', 'hdmi',
                    'otg', 'conector', 'fuente', 'reloj', 'smartwatch', 'usb']],
    // Va al final: "Soporte de celular" o "Funda para celular" son accesorios, no celulares
    ['Celulares', ['celular', 'smartphone', 'telefono_movil', 'equipo_movil']]
];

const ALIAS_CATEGORIAS = {
    celular: 'Celulares', celulares: 'Celulares', telefono: 'Celulares', telefonos: 'Celulares',
    computadora: 'Computadoras/Laptops', computadoras: 'Computadoras/Laptops', laptop: 'Computadoras/Laptops',
    laptops: 'Computadoras/Laptops', computadoras_laptops: 'Computadoras/Laptops', pc: 'Computadoras/Laptops',
    accesorio: 'Accesorios', accesorios: 'Accesorios',
    repuesto: 'Repuestos', repuestos: 'Repuestos',
    otro: 'Otros', otros: 'Otros'
};

let filasImport = [];
let fotosPorNombre = new Map();
let codigosExistentes = new Set();
let nombresExistentes = new Set();
let importando = false;
let nombreArchivoExcel = '';
let fotosExcelUrls = []; // object URLs de las fotos extraídas del Excel, para liberarlas al cargar otro archivo

// =====================================================
// UTILIDADES
// =====================================================

function escaparImport(valor) {
    return String(valor ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function normalizarTexto(valor) {
    return String(valor ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/\(.*?\)/g, '')
        .replace(/\*/g, '')
        .trim()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');
}

function parsearNumero(valor) {
    if (valor === null || valor === undefined || String(valor).trim() === '') return null;
    if (typeof valor === 'number') return valor;

    let texto = String(valor).replace(/s\/\.?/gi, '').replace(/\s/g, '');
    if (texto.includes(',') && texto.includes('.')) {
        texto = texto.replace(/,/g, '');           // 1,250.50 -> 1250.50
    } else {
        texto = texto.replace(',', '.');           // 30,50 -> 30.50
    }

    const numero = Number(texto);
    return Number.isFinite(numero) ? numero : NaN;
}

function formatearSoles(valor) {
    return (valor === null || Number.isNaN(valor)) ? '-' : `S/ ${Number(valor).toFixed(2)}`;
}

function generarClaveLote() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return 'imp-' + window.crypto.randomUUID();
    }
    return 'imp-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
}

// =====================================================
// PLANTILLA
// =====================================================

function descargarPlantilla() {
    // Plantilla fija en assets/plantillas: incluye lista desplegable de categorías,
    // validación de precios y filas altas para pegar la foto (SheetJS no puede generar eso).
    const enlace = document.createElement('a');
    enlace.href = RUTA_PLANTILLA;
    enlace.download = 'plantilla_productos_smartcell.xlsx';
    document.body.appendChild(enlace);
    enlace.click();
    enlace.remove();
}

// =====================================================
// LECTURA DEL EXCEL
// =====================================================

document.getElementById('archivoExcel').addEventListener('change', async (evento) => {
    const archivo = evento.target.files?.[0];
    if (!archivo) return;

    if (importando) {
        evento.target.value = '';
        return;
    }

    nombreArchivoExcel = archivo.name;
    document.getElementById('nombreExcel').textContent = archivo.name;

    try {
        const datos = await archivo.arrayBuffer();
        const libro = XLSX.read(datos, { type: 'array' });
        const indiceHoja = Math.max(0, libro.SheetNames.findIndex(n => normalizarTexto(n) === 'productos'));
        const nombreHoja = libro.SheetNames[indiceHoja];
        const matriz = XLSX.utils.sheet_to_json(libro.Sheets[nombreHoja], { header: 1, raw: true, defval: '' });

        let fotosIncrustadas = new Map();
        try {
            fotosIncrustadas = await extraerFotosIncrustadas(datos, indiceHoja);
        } catch (e) {
            console.warn('No se pudieron leer las fotos pegadas en el Excel:', e);
        }

        await cargarCodigosExistentes();
        procesarMatriz(matriz, fotosIncrustadas);
    } catch (error) {
        console.error(error);
        Swal.fire({ icon: 'error', title: 'No se pudo leer el archivo', text: error.message || 'Verifica que sea un Excel válido.' });
    } finally {
        evento.target.value = '';
    }
});

// =====================================================
// FOTOS PEGADAS DENTRO DEL EXCEL
// Un .xlsx es un ZIP: la hoja apunta a un "drawing" que dice en qué fila
// está cada imagen (xdr:from/xdr:row) y qué archivo de xl/media/ usa.
// =====================================================

function resolverRutaZip(base, destino) {
    if (destino.startsWith('/')) return destino.slice(1);
    const partes = base.split('/').slice(0, -1);
    for (const parte of destino.split('/')) {
        if (parte === '..') partes.pop();
        else if (parte !== '.') partes.push(parte);
    }
    return partes.join('/');
}

async function leerXmlZip(zip, ruta) {
    const archivo = zip.file(ruta);
    if (!archivo) return null;
    return new DOMParser().parseFromString(await archivo.async('string'), 'application/xml');
}

async function leerRelaciones(zip, rutaArchivo) {
    const partes = rutaArchivo.split('/');
    const nombre = partes.pop();
    const rutaRels = [...partes, '_rels', nombre + '.rels'].join('/');
    const xml = await leerXmlZip(zip, rutaRels);
    const relaciones = new Map();
    if (!xml) return relaciones;
    for (const rel of xml.getElementsByTagNameNS('*', 'Relationship')) {
        relaciones.set(rel.getAttribute('Id'), resolverRutaZip(rutaArchivo, rel.getAttribute('Target')));
    }
    return relaciones;
}

async function extraerFotosIncrustadas(datos, indiceHoja) {
    const fotos = new Map(); // número de fila de Excel -> { file, previewUrl }
    if (typeof JSZip === 'undefined') return fotos;

    const zip = await JSZip.loadAsync(datos);
    const libroXml = await leerXmlZip(zip, 'xl/workbook.xml');
    if (!libroXml) return fotos; // .xls antiguo o .csv: no tienen fotos que leer

    const hojas = libroXml.getElementsByTagNameNS('*', 'sheet');
    const hoja = hojas[indiceHoja];
    if (!hoja) return fotos;

    const idHoja = hoja.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')
        || hoja.getAttribute('r:id');
    const relLibro = await leerRelaciones(zip, 'xl/workbook.xml');
    const rutaHoja = relLibro.get(idHoja);
    if (!rutaHoja) return fotos;

    const relHoja = await leerRelaciones(zip, rutaHoja);
    const rutasDibujo = [...relHoja.values()].filter(r => /drawings\/drawing\d+\.xml$/.test(r));
    const tipos = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif' };

    async function agregarFoto(filaExcel, rutaImagen) {
        const extension = (rutaImagen || '').split('.').pop().toLowerCase();
        if (!rutaImagen || !tipos[extension] || !zip.file(rutaImagen)) return;
        if (fotos.has(filaExcel)) return; // si hay varias fotos en la fila, se usa la primera

        const contenido = await zip.file(rutaImagen).async('arraybuffer');
        const blob = new Blob([contenido], { type: tipos[extension] });
        const previewUrl = URL.createObjectURL(blob);
        fotosExcelUrls.push(previewUrl);
        fotos.set(filaExcel, { file: blob, previewUrl, incrustada: true });
    }

    // 1) Fotos pegadas "sobre las celdas" (Insertar → Imágenes, o Ctrl + V)

    for (const rutaDibujo of rutasDibujo) {
        const dibujo = await leerXmlZip(zip, rutaDibujo);
        if (!dibujo) continue;
        const relDibujo = await leerRelaciones(zip, rutaDibujo);

        const anclas = [
            ...dibujo.getElementsByTagNameNS('*', 'twoCellAnchor'),
            ...dibujo.getElementsByTagNameNS('*', 'oneCellAnchor')
        ];

        for (const ancla of anclas) {
            const desde = ancla.getElementsByTagNameNS('*', 'from')[0];
            const filaXml = desde?.getElementsByTagNameNS('*', 'row')[0];
            const blip = ancla.getElementsByTagNameNS('*', 'blip')[0];
            if (!filaXml || !blip) continue;

            const idImagen = blip.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed')
                || blip.getAttribute('r:embed');
            const filaExcel = parseInt(filaXml.textContent, 10) + 1; // en el XML las filas empiezan en 0
            await agregarFoto(filaExcel, relDibujo.get(idImagen));
        }
    }

    // 2) Fotos "colocadas en la celda" (Excel 365). La celda lleva vm="N" y la imagen se
    //    encuentra así: metadata.xml (vm -> valor enriquecido) -> richData/rdrichvalue.xml
    //    (valor -> índice de imagen) -> richData/richValueRel.xml (índice -> archivo de xl/media/)
    try {
        await extraerFotosEnCelda(zip, rutaHoja, agregarFoto);
    } catch (e) {
        console.warn('No se pudieron leer las fotos colocadas en celda:', e);
    }

    return fotos;
}

async function extraerFotosEnCelda(zip, rutaHoja, agregarFoto) {
    const hojaXml = await leerXmlZip(zip, rutaHoja);
    const celdasConValor = hojaXml ? [...hojaXml.getElementsByTagNameNS('*', 'c')].filter(c => c.hasAttribute('vm')) : [];
    if (!celdasConValor.length) return;

    const relValores = await leerXmlZip(zip, 'xl/richData/richValueRel.xml');
    const valores = await leerXmlZip(zip, 'xl/richData/rdrichvalue.xml');
    if (!relValores || !valores) return;

    // Índice de imagen -> ruta del archivo en xl/media/
    const relaciones = await leerRelaciones(zip, 'xl/richData/richValueRel.xml');
    const rutasImagen = [...relValores.getElementsByTagNameNS('*', 'rel')].map(rel =>
        relaciones.get(rel.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')
            || rel.getAttribute('r:id')));

    // En qué posición de cada valor enriquecido está el índice de la imagen (según su estructura)
    const estructuras = await leerXmlZip(zip, 'xl/richData/rdrichvaluestructure.xml');
    const posicionImagen = estructuras
        ? [...estructuras.getElementsByTagNameNS('*', 's')].map(s =>
            Math.max(0, [...s.getElementsByTagNameNS('*', 'k')].findIndex(k => k.getAttribute('n') === '_rvRel:LocalImageIdentifier')))
        : [];
    const imagenDeValor = [...valores.getElementsByTagNameNS('*', 'rv')].map(rv => {
        const posicion = posicionImagen[parseInt(rv.getAttribute('s') || '0', 10)] ?? 0;
        const v = rv.getElementsByTagNameNS('*', 'v')[posicion];
        return v ? parseInt(v.textContent, 10) : null;
    });

    // vm (empieza en 1) -> índice del valor enriquecido, leído de metadata.xml
    const valorDeVm = [];
    const metadata = await leerXmlZip(zip, 'xl/metadata.xml');
    if (metadata) {
        const futuro = [...metadata.getElementsByTagNameNS('*', 'futureMetadata')].find(f => f.getAttribute('name') === 'XLRICHVALUE');
        const valoresFuturos = futuro
            ? [...futuro.getElementsByTagNameNS('*', 'bk')].map(bk => {
                const rvb = bk.getElementsByTagNameNS('*', 'rvb')[0];
                return rvb ? parseInt(rvb.getAttribute('i'), 10) : null;
            })
            : [];
        const valueMetadata = metadata.getElementsByTagNameNS('*', 'valueMetadata')[0];
        if (valueMetadata) {
            for (const bk of valueMetadata.getElementsByTagNameNS('*', 'bk')) {
                const rc = bk.getElementsByTagNameNS('*', 'rc')[0];
                valorDeVm.push(rc ? (valoresFuturos[parseInt(rc.getAttribute('v'), 10)] ?? null) : null);
            }
        }
    }

    for (const celda of celdasConValor) {
        const vm = parseInt(celda.getAttribute('vm'), 10);
        const indiceValor = valorDeVm[vm - 1] ?? (vm - 1); // sin metadata: suele coincidir con vm - 1
        const indiceImagen = imagenDeValor[indiceValor];
        const filaExcel = parseInt((celda.getAttribute('r') || '').replace(/^[A-Z]+/i, ''), 10);
        if (indiceImagen === null || indiceImagen === undefined || !filaExcel) continue;
        await agregarFoto(filaExcel, rutasImagen[indiceImagen]);
    }
}

async function cargarCodigosExistentes() {
    try {
        const res = await fetch('../api/productos.php', { cache: 'no-store' });
        const json = await res.json();
        codigosExistentes = new Set((json.data || []).map(p => String(p.code).toLowerCase()));
        nombresExistentes = new Set((json.data || []).map(p => normalizarTexto(p.name)));
    } catch (e) {
        codigosExistentes = new Set(); // El servidor vuelve a validar al importar
        nombresExistentes = new Set();
    }
}

function procesarMatriz(matriz, fotosIncrustadas = new Map()) {
    // Buscar la fila de encabezados en las primeras 10 filas
    let indiceEncabezado = -1;
    let mapaColumnas = {};

    for (let i = 0; i < Math.min(matriz.length, 10); i++) {
        const normalizados = (matriz[i] || []).map(normalizarTexto);
        const mapa = {};

        for (const [campo, alias] of Object.entries(ALIAS_COLUMNAS)) {
            const indice = normalizados.findIndex(h => alias.includes(h));
            if (indice !== -1) mapa[campo] = indice;
        }

        if (mapa.name !== undefined && mapa.sale_price !== undefined) {
            indiceEncabezado = i;
            mapaColumnas = mapa;
            break;
        }
    }

    if (indiceEncabezado === -1) {
        Swal.fire({
            icon: 'warning',
            title: 'Formato no reconocido',
            text: 'No se encontraron las columnas "Nombre" y "Precio venta". Usa la plantilla descargada desde esta página.'
        });
        return;
    }

    const celda = (fila, campo) => mapaColumnas[campo] === undefined ? '' : (fila[mapaColumnas[campo]] ?? '');

    // Liberar las fotos del archivo anterior que ya no se usan
    const urlsUsadas = new Set([...fotosIncrustadas.values()].map(f => f.previewUrl));
    fotosExcelUrls = fotosExcelUrls.filter(url => {
        if (urlsUsadas.has(url)) return true;
        URL.revokeObjectURL(url);
        return false;
    });

    const vacio = v => String(v ?? '').trim() === '';
    const nuevas = [];
    let filasNota = 0;

    for (let i = indiceEncabezado + 1; i < matriz.length; i++) {
        const fila = matriz[i] || [];
        const numeroFila = i + 1;
        if (fila.every(vacio) && !fotosIncrustadas.has(numeroFila)) continue; // fila vacía

        // Filas de notas o títulos al final de la hoja: solo texto, sin precios, cantidad, código ni foto
        const sinDatos = ['cost_price', 'sale_price', 'quantity', 'code', 'image'].every(c => vacio(celda(fila, c)));
        if (sinDatos && !fotosIncrustadas.has(numeroFila)) {
            filasNota++;
            continue;
        }

        nuevas.push({
            fotoIncrustada: fotosIncrustadas.get(numeroFila) || null,
            row: numeroFila, // número de fila tal como se ve en Excel
            nameRaw: String(celda(fila, 'name')).trim(),
            categoryRaw: String(celda(fila, 'category')).trim(),
            costRaw: celda(fila, 'cost_price'),
            priceRaw: celda(fila, 'sale_price'),
            qtyRaw: celda(fila, 'quantity'),
            codeRaw: celda(fila, 'code'),
            imageRef: String(celda(fila, 'image')).trim(),
            estado: 'pendiente',
            mensaje: '',
            codigoAsignado: ''
        });
    }

    if (nuevas.length === 0) {
        Swal.fire({ icon: 'info', title: 'Sin productos', text: 'La hoja no tiene filas con datos debajo de los encabezados.' });
        return;
    }

    if (nuevas.length > IMPORT_MAX_FILAS) {
        Swal.fire({ icon: 'warning', title: 'Archivo muy grande', text: `El archivo tiene ${nuevas.length} productos. El máximo es ${IMPORT_MAX_FILAS}; divídelo en varios archivos.` });
        return;
    }

    filasImport = nuevas;

    const conFotoPegada = nuevas.filter(f => f.fotoIncrustada).length;
    const avisoFotos = document.getElementById('resumenFotosExcel');
    avisoFotos.textContent = conFotoPegada ? `${conFotoPegada} foto(s) encontradas dentro del Excel.` : '';
    avisoFotos.classList.toggle('hidden', conFotoPegada === 0);

    validarFilas();
    renderizarPrevia();

    if (filasNota > 0) {
        console.info(`${filasNota} fila(s) sin precios ni cantidad se ignoraron (notas o títulos).`);
    }
}


// =====================================================
// FOTOS
// =====================================================

document.getElementById('archivosFotos').addEventListener('change', (evento) => {
    if (importando) {
        evento.target.value = '';
        return;
    }

    for (const archivo of evento.target.files) {
        const clave = archivo.name.toLowerCase();
        const anterior = fotosPorNombre.get(clave);
        if (anterior?.previewUrl) URL.revokeObjectURL(anterior.previewUrl);
        fotosPorNombre.set(clave, { file: archivo, previewUrl: URL.createObjectURL(archivo) });
    }

    document.getElementById('resumenFotos').textContent = `${fotosPorNombre.size} foto(s) seleccionada(s).`;
    evento.target.value = '';

    if (filasImport.length) {
        validarFilas();
        renderizarPrevia();
    }
});

function buscarFoto(referencia) {
    const clave = referencia.toLowerCase();
    if (fotosPorNombre.has(clave)) return fotosPorNombre.get(clave);

    // Permitir escribir el nombre sin extensión: "audifonos-realtek" -> audifonos-realtek.jpg
    for (const [nombre, foto] of fotosPorNombre) {
        if (nombre.replace(/\.[^.]+$/, '') === clave) return foto;
    }
    return null;
}

function cargarImagen(archivo) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(archivo);
        const img = new Image();
        img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('No se pudo leer la imagen.')); };
        img.src = url;
    });
}

function canvasABlob(canvas, tipo, calidad) {
    return new Promise(resolve => canvas.toBlob(resolve, tipo, calidad));
}

// Reduce la foto a máx. 800 px por lado y la convierte a WEBP (o JPG si el navegador no soporta WEBP)
async function comprimirFoto(archivo) {
    const img = await cargarImagen(archivo);
    const escala = Math.min(1, IMPORT_LADO_MAX_FOTO / Math.max(img.width, img.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(img.width * escala));
    canvas.height = Math.max(1, Math.round(img.height * escala));

    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff'; // fondo blanco para PNG con transparencia
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

    let blob = await canvasABlob(canvas, 'image/webp', 0.82);
    if (!blob || blob.type !== 'image/webp') {
        blob = await canvasABlob(canvas, 'image/jpeg', 0.85);
    }
    if (!blob) throw new Error('No se pudo comprimir la imagen.');
    return blob;
}

// =====================================================
// VALIDACIÓN
// =====================================================

function resolverCategoria(texto, nombre = '') {
    if (texto === '') return { valor: 'Accesorios', aviso: '' }; // igual que el valor por defecto del formulario
    const exacta = IMPORT_CATEGORIAS.find(c => c.toLowerCase() === texto.toLowerCase());
    if (exacta) return { valor: exacta, aviso: '' };
    const alias = ALIAS_CATEGORIAS[normalizarTexto(texto)];
    if (alias) return { valor: alias, aviso: '' };

    // Categoría descriptiva: buscar palabras clave en la categoría y, si no hay, en el nombre
    for (const fuente of [texto, nombre]) {
        const normalizado = '_' + normalizarTexto(fuente) + '_';
        for (const [categoria, palabras] of PALABRAS_CATEGORIA) {
            if (palabras.some(p => normalizado.includes(p))) {
                return { valor: categoria, aviso: '' };
            }
        }
    }
    return { valor: 'Otros', aviso: `Categoría "${texto}" no reconocida: se usará Otros.` };
}

function resolverCodigo(valor) {
    if (valor === null || valor === undefined) return '';
    if (typeof valor === 'number') {
        // Excel guardó el código como número: evitar notación científica
        return Number.isInteger(valor) ? valor.toLocaleString('fullwide', { useGrouping: false }) : String(valor);
    }
    return String(valor).replace(/\s+/g, '').replace(/^'/, '');
}

function validarFilas() {
    const conteoCodigos = new Map();
    const primeraFilaNombre = new Map(); // nombre -> primera fila del archivo donde aparece

    for (const fila of filasImport) {
        if (fila.estado !== 'importado') fila.name = fila.nameRaw;
        const codigo = resolverCodigo(fila.codeRaw);
        if (codigo) conteoCodigos.set(codigo.toLowerCase(), (conteoCodigos.get(codigo.toLowerCase()) || 0) + 1);
        const nombre = normalizarTexto(fila.name);
        if (nombre && !primeraFilaNombre.has(nombre)) primeraFilaNombre.set(nombre, fila.row);
    }

    for (const fila of filasImport) {
        if (fila.estado === 'importado') continue;

        const errores = [];
        const avisos = [];

        if (!fila.name) errores.push('Falta el nombre.');
        else if (fila.name.length > 255) errores.push('El nombre supera 255 caracteres.');

        // Evitar duplicados: un producto cuyo nombre ya existe no se vuelve a importar
        const nombreNormalizado = normalizarTexto(fila.name);
        let motivoOmision = '';
        if (nombreNormalizado && nombresExistentes.has(nombreNormalizado)) {
            motivoOmision = 'Ya está registrado en el inventario: no se vuelve a importar.';
        } else if (nombreNormalizado && primeraFilaNombre.get(nombreNormalizado) !== fila.row) {
            motivoOmision = `Repetido en el archivo (igual a la fila ${primeraFilaNombre.get(nombreNormalizado)}): se omite.`;
        }

        const categoria = resolverCategoria(fila.categoryRaw, fila.nameRaw);
        fila.category = categoria.valor;
        if (categoria.aviso) avisos.push(categoria.aviso);

        const costo = parsearNumero(fila.costRaw);
        fila.cost_price = costo === null ? 0 : costo;
        if (Number.isNaN(costo)) errores.push('El costo no es un número.');
        else if (fila.cost_price < 0) errores.push('El costo no puede ser negativo.');
        else if (costo === null) avisos.push('Falta el precio de compra: se registrará 0 y la ganancia saldrá igual al precio de venta.');

        const precio = parsearNumero(fila.priceRaw);
        fila.sale_price = precio;
        if (precio === null) errores.push('Falta el precio de venta.');
        else if (Number.isNaN(precio)) errores.push('El precio de venta no es un número.');
        else if (precio < 0.1) errores.push('El precio de venta debe ser de al menos S/ 0.10.');

        const cantidad = parsearNumero(fila.qtyRaw);
        fila.quantity = cantidad === null ? 0 : cantidad;
        if (Number.isNaN(cantidad) || !Number.isInteger(fila.quantity) || fila.quantity < 0) {
            errores.push('La cantidad debe ser un número entero de 0 o más.');
        }

        // Regla de la tienda: el número mayor siempre es el precio de venta.
        // Si vienen al revés (costo mayor que venta), se intercambian.
        if (typeof precio === 'number' && typeof costo === 'number' && !Number.isNaN(precio) && !Number.isNaN(costo)
            && precio >= 0 && costo > precio && costo >= 0.1) {
            fila.sale_price = costo;
            fila.cost_price = precio;
            const sinErrorPrecio = errores.filter(e => !e.startsWith('El precio de venta debe'));
            errores.length = 0;
            errores.push(...sinErrorPrecio);
            avisos.push(`Costo y venta estaban al revés: se usará venta S/ ${costo.toFixed(2)} y costo S/ ${precio.toFixed(2)} (el mayor es el precio de venta).`);
        }

        fila.code = resolverCodigo(fila.codeRaw);
        if (fila.code) {
            if (!/^[A-Za-z0-9._-]{3,64}$/.test(fila.code)) {
                errores.push('Código no válido (3 a 64 letras, números, guion, guion bajo o punto).');
            } else if (conteoCodigos.get(fila.code.toLowerCase()) > 1) {
                errores.push('El código está repetido en el archivo.');
            } else if (codigosExistentes.has(fila.code.toLowerCase())) {
                errores.push('El código ya está registrado en otro producto.');
            }
        }

        fila.image_url = '';
        fila.foto = null;
        if (fila.fotoIncrustada) {
            fila.foto = fila.fotoIncrustada; // foto pegada en la celda del Excel
        } else if (fila.imageRef) {
            if (/^https?:\/\//i.test(fila.imageRef)) {
                fila.image_url = fila.imageRef;
                if (fila.imageRef.length > 255) errores.push('La URL de la imagen es demasiado larga.');
            } else {
                const foto = buscarFoto(fila.imageRef);
                if (!foto) {
                    avisos.push(`No se seleccionó la foto "${fila.imageRef}": se importará sin foto.`);
                } else if (!IMPORT_FORMATOS_FOTO.includes(foto.file.type)) {
                    avisos.push(`La foto "${fila.imageRef}" no es JPG, PNG o WEBP: se importará sin foto.`);
                } else {
                    fila.foto = foto;
                }
            }
        }

        fila.errores = errores;
        fila.avisos = avisos;
        fila.estado = motivoOmision ? 'omitido' : (errores.length ? 'error' : 'pendiente');
        fila.mensaje = motivoOmision;
    }
}

// =====================================================
// VISTA PREVIA
// =====================================================

function miniaturaFila(fila) {
    const src = fila.foto ? fila.foto.previewUrl : (fila.image_url || '');
    if (!src) {
        return `<div class="w-10 h-10 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-base">📦</div>`;
    }
    return `
        <div class="w-10 h-10 rounded-lg bg-white border border-slate-200 overflow-hidden flex items-center justify-center text-base">
            <img src="${escaparImport(src)}" alt="" class="w-full h-full object-cover" loading="lazy"
                 onerror="this.parentElement.textContent='📦'">
        </div>`;
}

function estadoFila(fila) {
    const lista = (items, clase) => items.map(t => `<li class="${clase}">${escaparImport(t)}</li>`).join('');

    if (fila.estado === 'importado') {
        return `<span class="px-2 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-100">Importado</span>
                <div class="text-[10px] text-slate-400 mt-1">${escaparImport(fila.codigoAsignado)}</div>
                ${fila.avisos.length ? `<ul class="text-[10px] mt-1 space-y-0.5">${lista(fila.avisos, 'text-amber-500')}</ul>` : ''}`;
    }
    if (fila.estado === 'omitido') {
        return `<span class="px-2 py-1 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500 border border-slate-200">Ya registrado</span>
                <ul class="text-[10px] mt-1">${lista([fila.mensaje], 'text-slate-400')}</ul>`;
    }
    if (fila.estado === 'fallido') {
        return `<span class="px-2 py-1 rounded-full text-[10px] font-bold bg-rose-50 text-rose-600 border border-rose-100">No importado</span>
                <ul class="text-[10px] mt-1">${lista([fila.mensaje], 'text-rose-500')}</ul>`;
    }
    if (fila.estado === 'error') {
        return `<span class="px-2 py-1 rounded-full text-[10px] font-bold bg-rose-50 text-rose-600 border border-rose-100">Corregir</span>
                <ul class="text-[10px] mt-1 space-y-0.5">${lista(fila.errores, 'text-rose-500')}${lista(fila.avisos, 'text-amber-500')}</ul>`;
    }
    return `<span class="px-2 py-1 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-600 border border-indigo-100">Lista</span>
            ${fila.avisos.length ? `<ul class="text-[10px] mt-1 space-y-0.5">${lista(fila.avisos, 'text-amber-500')}</ul>` : ''}`;
}

function renderizarPrevia() {
    document.getElementById('panelResumen').classList.remove('hidden');
    document.getElementById('panelPrevia').classList.remove('hidden');

    const pendientes = filasImport.filter(f => f.estado === 'pendiente').length;
    const conError = filasImport.filter(f => f.estado === 'error' || f.estado === 'fallido').length;

    document.getElementById('resTotal').textContent = filasImport.length;
    document.getElementById('resValidas').textContent = pendientes;
    const omitidos = filasImport.filter(f => f.estado === 'omitido').length;
    const textoOmitidos = document.getElementById('resOmitidos');
    textoOmitidos.textContent = `${omitidos} ya registrado(s): se omiten`;
    textoOmitidos.classList.toggle('hidden', omitidos === 0);
    document.getElementById('resErrores').textContent = conError;
    document.getElementById('resFotos').textContent = filasImport.filter(f => f.foto || f.image_url).length;

    const btnImportar = document.getElementById('btnImportar');
    btnImportar.disabled = importando || pendientes === 0;
    btnImportar.textContent = importando ? 'Importando...' : `Importar ${pendientes} producto(s)`;

    document.getElementById('btnDescargarErrores').classList.toggle('hidden', conError === 0 || importando);

    document.getElementById('tablaPrevia').innerHTML = filasImport.map(f => {
        // Fondo rojo translúcido: se lee bien tanto en el tema oscuro como en el claro
        const fondo = (f.estado === 'error' || f.estado === 'fallido')
            ? 'style="background: rgba(244, 63, 94, 0.08); box-shadow: inset 3px 0 0 rgba(244, 63, 94, 0.7);"'
            : (f.estado === 'omitido' ? 'style="opacity: 0.55;"' : '');
        const codigo = f.estado === 'importado'
            ? f.codigoAsignado
            : (f.code || '<span class="text-slate-400">Automático</span>');
        return `
            <tr ${fondo}>
                <td class="p-3 text-slate-400">${f.row}</td>
                <td class="p-3">${miniaturaFila(f)}</td>
                <td class="p-3 font-semibold text-slate-900 max-w-[220px]">${escaparImport(f.name) || '<span class="text-rose-500">(vacío)</span>'}</td>
                <td class="p-3">
                    ${escaparImport(f.category)}
                    ${f.categoryRaw && f.categoryRaw !== f.category
                        ? `<div class="text-[10px] text-slate-400 max-w-[180px] truncate" title="${escaparImport(f.categoryRaw)}">${escaparImport(f.categoryRaw)}</div>`
                        : ''}
                </td>
                <td class="p-3 text-right whitespace-nowrap">${formatearSoles(f.cost_price)}</td>
                <td class="p-3 text-right font-bold whitespace-nowrap">${formatearSoles(f.sale_price)}</td>
                <td class="p-3 text-center">${Number.isNaN(f.quantity) ? '-' : escaparImport(f.quantity)}</td>
                <td class="p-3 text-[11px]">${f.estado === 'importado' || !f.code ? codigo : escaparImport(codigo)}</td>
                <td class="p-3 min-w-[200px]">${estadoFila(f)}</td>
            </tr>`;
    }).join('');
}

// =====================================================
// IMPORTACIÓN POR LOTES
// =====================================================

async function enviarLote(lote, clave) {
    const formulario = new FormData();
    const filas = [];

    for (const fila of lote) {
        const datos = {
            row: fila.row,
            name: fila.name,
            category: fila.category,
            cost_price: fila.cost_price,
            sale_price: fila.sale_price,
            quantity: fila.quantity,
            code: fila.code,
            image_url: fila.image_url,
            image_field: ''
        };

        if (fila.foto) {
            try {
                if (!fila.fotoComprimida) fila.fotoComprimida = await comprimirFoto(fila.foto.file);
                const extension = fila.fotoComprimida.type === 'image/webp' ? 'webp' : 'jpg';
                datos.image_field = `img_${fila.row}`;
                formulario.append(datos.image_field, fila.fotoComprimida, `img_${fila.row}.${extension}`);
            } catch (e) {
                fila.avisos.push('No se pudo procesar la foto: se importó sin foto.');
            }
        }

        filas.push(datos);
    }

    formulario.append('payload', JSON.stringify({ idempotency_key: clave, rows: filas }));

    // Reintentar con la misma clave ante cortes de red: el servidor no duplica el lote
    for (let intento = 1; intento <= 3; intento++) {
        try {
            const res = await fetch('../api/productos_import.php', { method: 'POST', body: formulario });
            const json = await res.json();
            if (res.status === 409 && intento < 3) {
                await new Promise(r => setTimeout(r, 2000 * intento)); // lote aún en proceso
                continue;
            }
            if (!res.ok || json.status !== 'ok') throw new Error(json.message || 'Error del servidor.');
            return json.results || [];
        } catch (error) {
            if (intento === 3) throw error;
            await new Promise(r => setTimeout(r, 2000 * intento));
        }
    }
    return [];
}

function actualizarProgreso(hechos, total) {
    const porcentaje = total ? Math.round((hechos / total) * 100) : 0;
    document.getElementById('textoProgreso').textContent = `Importando ${hechos} de ${total}...`;
    document.getElementById('porcentajeProgreso').textContent = `${porcentaje}%`;
    document.getElementById('rellenoProgreso').style.width = `${porcentaje}%`;
}

async function iniciarImportacion() {
    if (importando) return;

    const pendientes = filasImport.filter(f => f.estado === 'pendiente');
    if (!pendientes.length) return;

    const conAvisos = pendientes.filter(f => f.avisos.length).length;
    const confirmacion = await Swal.fire({
        icon: 'question',
        title: `¿Importar ${pendientes.length} producto(s)?`,
        text: conAvisos
            ? `${conAvisos} fila(s) tienen advertencias (en amarillo). Se importarán igual.`
            : 'Los productos quedarán registrados en el inventario.',
        showCancelButton: true,
        confirmButtonText: 'Sí, importar',
        cancelButtonText: 'Cancelar'
    });
    if (!confirmacion.isConfirmed) return;

    importando = true;
    document.getElementById('barraProgreso').classList.remove('hidden');
    renderizarPrevia();

    let hechos = 0;
    actualizarProgreso(0, pendientes.length);

    for (let i = 0; i < pendientes.length; i += IMPORT_TAMANO_LOTE) {
        const lote = pendientes.slice(i, i + IMPORT_TAMANO_LOTE);
        const clave = generarClaveLote();

        try {
            const resultados = await enviarLote(lote, clave);
            const porFila = new Map(resultados.map(r => [r.row, r]));

            for (const fila of lote) {
                const r = porFila.get(fila.row);
                if (r && r.skipped) {
                    // El servidor encontró el mismo nombre (por ejemplo, otra persona lo importó hace un momento)
                    fila.estado = 'omitido';
                    fila.mensaje = r.message;
                } else if (r && r.ok) {
                    fila.estado = 'importado';
                    fila.codigoAsignado = r.code;
                    codigosExistentes.add(String(r.code).toLowerCase());
                    nombresExistentes.add(normalizarTexto(fila.name));
                } else {
                    fila.estado = 'fallido';
                    fila.mensaje = r?.message || 'Sin respuesta del servidor.';
                }
            }
        } catch (error) {
            for (const fila of lote) {
                fila.estado = 'fallido';
                fila.mensaje = `No se pudo enviar: ${error.message}`;
            }
        }

        hechos += lote.length;
        actualizarProgreso(hechos, pendientes.length);
        renderizarPrevia();
    }

    importando = false;
    renderizarPrevia();

    const importados = filasImport.filter(f => f.estado === 'importado').length;
    const fallidos = filasImport.filter(f => f.estado === 'fallido' || f.estado === 'error').length;
    const omitidosFinal = filasImport.filter(f => f.estado === 'omitido').length;

    Swal.fire({
        icon: fallidos ? 'warning' : 'success',
        title: 'Importación terminada',
        html: `<p>${importados} producto(s) registrados.</p>` +
              (omitidosFinal ? `<p class="mt-1">${omitidosFinal} ya estaban registrados y se omitieron.</p>` : '') +
              (fallidos ? `<p class="mt-1">${fallidos} fila(s) no se importaron. Usa "Descargar filas con error" para corregirlas y volver a subirlas.</p>` : ''),
        confirmButtonText: 'Entendido'
    });
}

// =====================================================
// EXPORTAR FILAS CON ERROR
// =====================================================

function descargarFilasConError() {
    const conError = filasImport.filter(f => f.estado === 'error' || f.estado === 'fallido');
    if (!conError.length) return;

    const filas = conError.map(f => [
        f.name,
        resolverCodigo(f.codeRaw),
        f.category,
        f.qtyRaw,
        f.priceRaw,
        f.costRaw,
        f.imageRef,
        `Fila ${f.row}: ` + (f.estado === 'fallido' ? f.mensaje : f.errores.join(' '))
    ]);

    const hoja = XLSX.utils.aoa_to_sheet([[...ENCABEZADOS_PLANTILLA, 'Error a corregir'], ...filas]);
    hoja['!cols'] = [{ wch: 40 }, { wch: 22 }, { wch: 22 }, { wch: 14 }, { wch: 14 }, { wch: 16 }, { wch: 24 }, { wch: 60 }];

    const libro = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(libro, hoja, 'Productos');

    const base = (nombreArchivoExcel || 'productos').replace(/\.[^.]+$/, '');
    XLSX.writeFile(libro, `${base}_errores.xlsx`);
}

window.addEventListener('beforeunload', (evento) => {
    if (importando) {
        evento.preventDefault();
        evento.returnValue = '';
    }
});

// =====================================================
// INSTRUCCIONES PARA LLENAR LA PLANTILLA CON UNA IA GRATUITA
// =====================================================

function teclaInstruccionesIA(evento) {
    if (evento.key === 'Escape') cerrarInstruccionesIA();
}

function abrirInstruccionesIA() {
    const modal = document.getElementById('modalInstruccionesIA');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.getElementById('avisoCopiadoIA').classList.add('hidden');
    document.addEventListener('keydown', teclaInstruccionesIA);
}

function cerrarInstruccionesIA() {
    const modal = document.getElementById('modalInstruccionesIA');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.removeEventListener('keydown', teclaInstruccionesIA);
}

async function copiarInstruccionesIA() {
    const campo = document.getElementById('textoInstruccionesIA');
    let copiado = false;
    try {
        // Solo funciona en HTTPS o localhost
        await navigator.clipboard.writeText(campo.value);
        copiado = true;
    } catch (e) {
        // Alternativa para HTTP (por ejemplo, al entrar por la IP de la PC)
        campo.focus();
        campo.select();
        try { copiado = document.execCommand('copy'); } catch (e2) { copiado = false; }
    }
    const aviso = document.getElementById('avisoCopiadoIA');
    aviso.textContent = copiado ? '✓ Copiado' : 'Selecciona el texto y cópialo con Ctrl + C';
    aviso.classList.toggle('text-emerald-500', copiado);
    aviso.classList.toggle('text-amber-500', !copiado);
    aviso.classList.remove('hidden');
    if (!copiado) { campo.focus(); campo.select(); }
}
</script>

<?php require_once '../includes/footer.php'; ?>
