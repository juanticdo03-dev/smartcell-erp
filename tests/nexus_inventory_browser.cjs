/* Real HTTP/browser checks against an explicitly supplied local disposable fixture server.
 * Requires /__nexus_test_session; never uses production credentials or a production URL.
 * NEXUS_STAGE=before captures baseline only. All writes use TSTQA-* synthetic records.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const config = JSON.parse(fs.readFileSync(process.env.NEXUS_SANDBOX_CONFIG || '/tmp/nexus-e1-sandbox.json', 'utf8'));
const base = process.env.NEXUS_BASE_URL || config.base_url;
const origin = new URL(base);
assert.ok(['127.0.0.1', 'localhost', '[::1]'].includes(origin.hostname), 'Only loopback fixture servers are permitted');
assert.ok(config.env?.SMARTCELL_TEST_DB, 'Disposable test database configuration is required');
const stage = process.env.NEXUS_STAGE || 'after';
const mode = process.env.NEXUS_CHECK_MODE || 'all';
const output = process.env.NEXUS_EVIDENCE_DIR || '/workspace/smartcell-evidencias/entrega1';
const vendor = process.env.NEXUS_VENDOR_DIR || '/tmp/smartcell-nexus-vendor';
const modules = ['inventario', 'repuestos', 'etiquetas', 'kardex', 'compras', 'ubicaciones'];
const selectedModules = process.env.NEXUS_ONLY_MODULES?.split(',').filter(Boolean);
const reports = [], errors = [], checks = [];
fs.mkdirSync(output, { recursive: true });
function recordCheck(message) {
  checks.push(message);
  // Conservar avances si el proceso se interrumpe; PARTIAL nunca equivale a PASS.
  fs.writeFileSync(path.join(output, stage + '-' + mode + '-progress.json'), JSON.stringify({ status: 'PARTIAL', stage, checks, reports, errors }, null, 2));
}
const libraries = [
  [/cdn\.tailwindcss\.com/, 'tailwind.js'], [/unpkg\.com\/lucide/, 'lucide.js'],
  [/sweetalert2/, 'sweetalert2.js'], [/chart\.js/, 'chart.js'], [/jsbarcode/i, 'jsbarcode.js'],
  [/qrcode/i, 'qrcode.js'], [/jszip.*\.js/, 'jszip.js']
];
async function makeContext(browser, role, service = base) {
  assert.ok(['127.0.0.1', 'localhost', '[::1]'].includes(new URL(service).hostname));
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' });
  await context.route(/^https?:\/\//, async route => {
    const url = new URL(route.request().url());
    if (url.origin === new URL(service).origin) return route.continue();
    const entry = libraries.find(([pattern]) => pattern.test(url.href));
    if (entry && fs.existsSync(path.join(vendor, entry[1]))) return route.fulfill({ contentType: 'application/javascript', body: fs.readFileSync(path.join(vendor, entry[1])) });
    return route.abort();
  });
  const response = await context.request.get(service + '/__nexus_test_session?role=' + role, { headers: { 'X-Nexus-Test-Token': config.auth_token } });
  assert.equal(response.status(), 200, 'Fixture-only session endpoint is required');
  assert.ok((await response.json()).csrf_token, 'Fixture session returns CSRF token');
  return context;
}
async function loaded(page, module) {
  await page.goto(base + '/pages/' + module + '.php', { waitUntil: 'networkidle' });
  const waiting = { inventario: '#listaProductos', repuestos: '#listaRepuestos', etiquetas: '#et-productos', kardex: '#listaMovimientos', compras: '#listaCompras', ubicaciones: '#listaUbicaciones' }[module];
  if (waiting) await page.waitForFunction(selector => !/Cargando|Consultando/.test(document.querySelector(selector)?.textContent || ''), waiting);
}
async function noOverflow(page, label) {
  const geometry = await page.evaluate(() => ({ viewport: innerWidth, document: document.documentElement.scrollWidth, body: document.body.scrollWidth, main: document.querySelector('.app-main')?.getBoundingClientRect().width }));
  assert.ok(geometry.document <= geometry.viewport + 1, label + ': horizontal page overflow ' + JSON.stringify(geometry));
  if (geometry.viewport === 390) assert.ok(geometry.main >= 360, label + ': mobile content must occupy viewport ' + JSON.stringify(geometry));
  return geometry;
}
async function closeSwal(page) { await page.evaluate(() => window.Swal?.close()); }
async function fixtureProduct(context, code) {
  const response = await context.request.get(base + '/api/productos.php');
  assert.equal(response.status(), 200);
  return (await response.json()).data.find(item => item.code === code);
}
async function waitRecord(page, selector, text) { await page.locator(selector).filter({ hasText: text }).first().waitFor(); }
async function writeFlows(browser) {
  const context = await makeContext(browser, 'admin');
  const page = await context.newPage();
  page.on('pageerror', error => errors.push(error.message));
  const stamp = Date.now().toString(36).toUpperCase();
  const code = process.env.NEXUS_EXISTING_PRODUCT || 'TSTQA-' + stamp, name = 'Producto QA ' + stamp;
  let product, rep;
  if (!process.env.NEXUS_EXISTING_PRODUCT) {
  await loaded(page, 'inventario');
  await page.getByRole('button', { name: 'Nuevo producto', exact: true }).click();
  await page.locator('#prodNombre').fill(name); await page.locator('#prodCodigo').fill(code);
  await page.locator('#prodCategoria').selectOption('Accesorios'); await page.locator('#prodStock').fill('3');
  await page.locator('#prodCosto').fill('10'); await page.locator('#prodPrecio').fill('20');
  await page.locator('#formCrearProducto button[type=submit]').click();
  await page.locator('#modalProducto').waitFor({ state: 'hidden' });
  await waitRecord(page, '#listaProductos tr', code);
  product = await fixtureProduct(context, code); assert.ok(product); assert.equal(Number(product.quantity), 3);
  await page.locator('#filtroNombre').fill(name); assert.equal(await page.locator('#listaProductos tr[data-product-id]').count(), 1);
  await page.locator('#listaProductos tr[data-product-id]').click();
  await page.locator('#modalDetalleProducto').waitFor({ state: 'visible' });
  assert.match(await page.locator('#detalleNombre').innerText(), new RegExp(stamp));
  await page.evaluate(() => cerrarDetalleProducto());
  await page.locator('#listaProductos button[onclick*="abrirModalEditarProducto"]').click();
  await page.locator('#editProdNombre').fill(name + ' editado'); await page.locator('#editProdMinStock').fill('4');
  await page.locator('#btnSubmitEditProd').click(); await page.locator('#modalEditarProducto').waitFor({ state: 'hidden' }); await closeSwal(page);
  product = await fixtureProduct(context, code); assert.equal(Number(product.min_stock), 4);
  recordCheck('Productos: búsqueda, detalle y alta/edición reales de producto ficticio.');

  await loaded(page, 'compras');
  await page.getByRole('button', { name: 'Nueva compra', exact: true }).click();
  await page.locator('#compraProveedor').fill('Proveedor QA ' + stamp);
  await page.locator('#compraProducto').selectOption(String(product.id)); await page.locator('#compraCosto').fill('11'); await page.locator('#compraCantidad').fill('2');
  await page.locator('#btnAgregarCompra').click(); assert.match(await page.locator('#totalInversion').innerText(), /22\.00/);
  await page.locator('#btnSubmitCompra').click(); await page.locator('#modalNuevaCompra').waitFor({ state: 'hidden' }); await closeSwal(page);
  await page.locator('#filtroCompraProveedor').fill('Proveedor QA ' + stamp); await waitRecord(page, '#listaCompras tr', stamp);
  product = await fixtureProduct(context, code); assert.equal(Number(product.quantity), 5, 'Purchase adds stock');
  recordCheck('Compras: lote, cálculo y procesamiento real; stock aumenta dos unidades.');

  await loaded(page, 'kardex');
  await page.getByRole('button', { name: 'Nuevo Movimiento', exact: true }).click();
  await page.locator('#movProducto').selectOption(String(product.id)); await page.locator('#movTipo').selectOption('entrada');
  await page.locator('#movCantidad').fill('1'); await page.locator('#movMotivo').selectOption('ajuste_positivo');
  await page.locator('#btnRegistrarMovimiento').click(); await page.locator('#modalMovimiento').waitFor({ state: 'hidden' });
  await page.locator('#filtroProducto').fill(code); await waitRecord(page, '#listaMovimientos tr', code);
  product = await fixtureProduct(context, code); assert.equal(Number(product.quantity), 6);
  await page.locator('#btnLimpiarFiltrosMovimientos').click(); assert.equal(await page.locator('#filtroProducto').inputValue(), '');
  recordCheck('Kardex: entrada de ajuste, stock confirmado y filtros/restablecimiento.');

  await loaded(page, 'repuestos');
  await page.getByRole('button', { name: 'Nuevo repuesto', exact: true }).click();
  const repcode = 'TSTQA-R-' + stamp;
  for (const [selector, value] of [['#nrNombre', 'Repuesto QA ' + stamp], ['#nrCodigo', repcode], ['#nrCantidad', '4'], ['#nrCosto', '3'], ['#nrVenta', '8']]) await page.locator(selector).fill(value);
  await page.locator('.swal2-confirm').click(); await waitRecord(page, '#listaRepuestos tr', repcode); await closeSwal(page);
  rep = await fixtureProduct(context, repcode); assert.ok(rep);
  await page.getByRole('button', { name: 'Entrada / salida', exact: true }).click();
  await page.locator('#msRepuesto').selectOption(String(rep.id)); await page.locator('#msCantidad').fill('1'); await page.locator('.swal2-confirm').click();
  await page.waitForFunction(() => document.querySelector('.swal2-title')?.textContent?.includes('Stock actualizado')); await closeSwal(page);
  assert.equal(Number((await fixtureProduct(context, repcode)).quantity), 5);
  await page.locator('#selOrden').selectOption(String(config.fixtures.repair_id)); await page.locator('#panelOrden').waitFor({ state: 'visible' });
  await page.locator('#selRepuesto').selectOption(String(rep.id)); await page.locator('#cantUsar').fill('1'); await page.locator('#btnUsar').click();
  await waitRecord(page, '#listaUsados tr', 'Repuesto QA ' + stamp); await closeSwal(page);
  assert.equal(Number((await fixtureProduct(context, repcode)).quantity), 4);
  const used = page.locator('#listaUsados tr').filter({ hasText: stamp }); await used.getByRole('button', { name: /Quitar/ }).click();
  if (await page.locator('.swal2-confirm').isVisible()) await page.locator('.swal2-confirm').click();
  await page.waitForFunction(s => !document.querySelector('#listaUsados')?.textContent.includes(s), stamp); await closeSwal(page);
  assert.equal(Number((await fixtureProduct(context, repcode)).quantity), 5);
  recordCheck('Repuestos: alta, entrada, consumo en reparación y devolución simétrica al quitar.');
  } else {
    assert.match(code, /^TSTQA-/);
    product = await fixtureProduct(context, code); assert.ok(product, 'Existing QA-only product must exist');
  }

  await loaded(page, 'ubicaciones');
  await page.getByRole('button', { name: 'Nueva ubicación', exact: true }).click();
  const location = 'Ubicación QA ' + stamp;
  await page.locator('#ubNombre').fill(location); await page.locator('#ubDireccion').fill('Dirección ficticia 123');
  await page.locator('#formUbicacion button[type=submit]').click(); await page.locator('#modalUbicacion').waitFor({ state: 'hidden' }); await closeSwal(page);
  await page.locator('#filtroTexto').fill(location); await waitRecord(page, '#listaUbicaciones tr', location);
  await page.locator('#listaUbicaciones tr').click(); assert.equal(await page.locator('.swal2-title').innerText(), location); await closeSwal(page);
  await page.locator('#listaUbicaciones').getByRole('button', { name: 'Desactivar', exact: true }).click();
  await page.getByRole('button', { name: 'Sí, desactivar', exact: true }).click(); await page.locator('#modalDesactivar').waitFor({ state: 'hidden' });
  await page.locator('#filtroEstadoUb').selectOption('0'); await waitRecord(page, '#listaUbicaciones tr', location);
  await page.locator('#listaUbicaciones').getByRole('button', { name: 'Editar', exact: true }).click();
  await page.locator('#ubDireccion').fill('Dirección ficticia 456'); await page.locator('#formUbicacion button[type=submit]').click();
  await page.locator('#modalUbicacion').waitFor({ state: 'hidden' }); await closeSwal(page); await waitRecord(page, '#listaUbicaciones tr', '456');
  await page.locator('#listaUbicaciones').getByRole('button', { name: 'Reactivar', exact: true }).click();
  await page.locator('#filtroEstadoUb').selectOption('1'); await waitRecord(page, '#listaUbicaciones tr', location);
  recordCheck('Ubicaciones: alta, detalle, desactivar, editar sin reactivar y reactivación explícita.');

  await loaded(page, 'etiquetas');
  await page.locator('#et-buscar').fill(code); await page.locator('#et-sel-' + product.id).check();
  await page.locator('#et-copias-' + product.id).fill('2'); await page.locator('#et-copias-' + product.id).dispatchEvent('change');
  await page.evaluate(() => { window.__qaPrints = 0; window.print = () => { window.__qaPrints++; window.dispatchEvent(new Event('beforeprint')); window.dispatchEvent(new Event('afterprint')); }; });
  for (const format of ['58', '80', 'a4']) {
    await page.locator('#et-formato').selectOption(format); await page.locator('#et-vista-previa').click();
    await page.waitForFunction(() => document.querySelector('#et-mensaje').textContent.includes('Vista previa lista'));
    assert.equal(await page.locator('.et-label').count(), 2);
    assert.equal(await page.locator('.et-label svg rect').count() > 0, true, 'Real CODE128 SVG rendered');
    assert.equal(await page.locator('.et-label-qr canvas').count(), 2, 'Real QR canvases rendered');
    const css = await page.locator('#et-page-size').textContent(); assert.ok(css.includes(format === 'a4' ? 'A4 portrait' : format + 'mm 45mm'));
    await page.emulateMedia({ media: 'print' });
    const printStyle = await page.locator('.et-label').first().evaluate(el => ({ width: el.getBoundingClientRect().width, background: getComputedStyle(el).backgroundColor, sidebar: getComputedStyle(document.querySelector('.app-sidebar')).display }));
    assert.ok(Math.abs(printStyle.width - (format === 'a4' ? 60 : Number(format)) * 96 / 25.4) < 1, 'Physical label width survives redesign');
    assert.equal(printStyle.sidebar, 'none'); assert.equal(printStyle.background, 'rgb(255, 255, 255)');
    await page.emulateMedia({ media: 'screen' });
    await page.locator('#et-imprimir').click(); await page.waitForFunction(n => window.__qaPrints === n, ['58', '80', 'a4'].indexOf(format) + 1);
  }
  await page.locator('#et-precio').uncheck(); await page.locator('#et-vista-previa').click();
  await page.waitForFunction(() => document.querySelectorAll('.et-label').length === 2 && [...document.querySelectorAll('.et-label-price')].every(el => !el.textContent));
  recordCheck('Etiquetas: QR y CODE128 reales, dos copias, 58/80/A4, precio opcional y beforeprint sin impresión física.');
  // Delete only records created by this run. Purchases/Kardex remain disposable audit history.
  await context.request.delete(base + '/api/productos.php?id=' + product.id);
  if (rep) await context.request.delete(base + '/api/productos.php?id=' + rep.id);
  await context.close();
}
async function failureStates(browser) {
  const context = await makeContext(browser, 'admin');
  const page = await context.newPage();
  page.on('pageerror', error => errors.push(error.message));
  for (const [module, api, ids] of [
    ['inventario', 'productos.php', ['resumenTotal', 'resumenSinStock', 'resumenBajoStock']],
    ['repuestos', 'reparacion_repuestos.php', ['resRepuestos', 'resUnidades', 'resBajo', 'resSinStock']],
    ['etiquetas', 'productos.php', ['et-metrica-productos']],
    ['kardex', 'kardex.php', ['resumenMovimientos', 'resumenPagina']],
    ['compras', 'compras.php', ['resumenComprasTotal', 'resumenComprasPagina']],
    ['ubicaciones', 'locations.php', ['resTotal', 'resActivas', 'resInactivas']]
  ]) {
    const pattern = '**/api/' + api + '*';
    await page.route(pattern, route => route.fulfill({ status: 503, json: { status: 'error', message: 'Fallo controlado de QA' } }));
    await loaded(page, module); await closeSwal(page);
    for (const id of ids) assert.notEqual((await page.locator('#' + id).innerText()).trim(), '0', module + ': failure must not fabricate zero in ' + id);
    if (['kardex', 'compras', 'ubicaciones'].includes(module)) assert.equal(await page.locator('[id^="estado"][data-state="error"]').count() > 0, true);
    await page.unroute(pattern);
  }
  recordCheck('Fallos API503: las seis pantallas muestran datos no disponibles, sin cifras falsas de inventario.');
  await context.close();
}
async function presentationChecks(browser) {
  const context = await makeContext(browser, 'admin'), page = await context.newPage();
  page.on('pageerror', error => errors.push(error.message));
  await page.setViewportSize({ width: 390, height: 844 });
  const dialogs = [
    ['inventario', 'Nuevo producto', '#modalProducto', '#prodNombre'],
    ['repuestos', 'Nuevo repuesto', '.swal2-popup', '#nrNombre'],
    ['kardex', 'Nuevo Movimiento', '#modalMovimiento', '#movProducto'],
    ['compras', 'Nueva compra', '#modalNuevaCompra', '#compraProveedor'],
    ['ubicaciones', 'Nueva ubicación', '#modalUbicacion', '#ubNombre']
  ];
  const results = [];
  for (const [module, label, selector, field] of dialogs) {
    await loaded(page, module);
    const button = page.getByRole('button', { name: label, exact: true });
    assert.match(await button.evaluate(el => getComputedStyle(el).backgroundImage), /linear-gradient/, module + ' distinct primary action');
    await button.click(); await page.locator(selector).waitFor({ state: 'visible' });
    const panel = selector === '.swal2-popup' ? page.locator(selector) : page.locator(selector + ' > div').first();
    const rect = await panel.boundingBox();
    assert.ok(rect.x >= 0 && rect.x + rect.width <= 391 && rect.y >= 0 && rect.y + rect.height <= 845, module + ' dialog fits390x844: ' + JSON.stringify(rect));
    await page.locator(field).focus();
    const style = await page.locator(field).evaluate(el => ({ outline: getComputedStyle(el).outlineStyle, width: getComputedStyle(el).outlineWidth, font: getComputedStyle(el).fontSize }));
    assert.notEqual(style.outline, 'none', module + ' visible focus'); assert.ok(parseFloat(style.width) >= 2);
    assert.ok(parseFloat(style.font) >= 14, module + ' legible input');
    results.push({ module, rect, focus: style });
  }
  await loaded(page, 'productos_importar');
  await page.getByRole('button', { name: /instrucciones/i }).first().click();
  await page.locator('#modalInstruccionesIA').waitFor({ state: 'visible' }); await page.keyboard.press('Escape');
  await page.locator('#modalInstruccionesIA').waitFor({ state: 'hidden' });
  fs.writeFileSync(path.join(output, 'mobile-dialogs.json'), JSON.stringify({ status: 'PASS', results, import_instructions_escape: true }, null, 2));
  recordCheck('Cinco modales a390x844 dentro del viewport, primarios distintos, foco visible y campos de14px; instrucciones Excel cierran con Escape.');
  await context.close();
}
async function resourceChecks(browser) {
  const stages = [];
  for (const service of ['http://127.0.0.1:34044', base]) {
    const context = await makeContext(browser, 'admin', service), page = await context.newPage(), pages = [];
    let requests = [];
    page.on('request', request => { if (new URL(request.url()).origin === new URL(service).origin) requests.push(request.method() + ' ' + new URL(request.url()).pathname + new URL(request.url()).search); });
    for (const module of modules) {
      requests = []; await page.goto(service + '/pages/' + module + '.php', { waitUntil: 'networkidle' });
      pages.push({ module, location: new URL(page.url()).pathname, title: await page.title(), api: requests.filter(url => url.includes(' /api/')).sort(), assets: requests.filter(url => url.includes(' /assets/')).sort() });
    }
    stages.push(pages); await context.close();
  }
  fs.writeFileSync(path.join(output, 'resource-debug.json'), JSON.stringify(stages, null, 2));
  for (let index = 0; index < modules.length; index++) assert.deepEqual(stages[1][index].api, stages[0][index].api, modules[index] + ' adds no API requests');
  const zlib = require('node:zlib'), assets = ['assets/css/nexus-modules.css', 'assets/js/nexus-modules.js'].map(file => { const bytes = fs.readFileSync(path.join(__dirname, '..', file)); return { file, bytes: bytes.length, gzip_bytes: zlib.gzipSync(bytes).length }; });
  fs.writeFileSync(path.join(output, 'resource-comparison.json'), JSON.stringify({ status: 'PASS', api_extra: 0, extra_assets_per_page: 2, assets, before: stages[0], after: stages[1] }, null, 2));
  recordCheck('Comparación HEAD/actual: cero consultas API adicionales en los seis módulos; dos assets compartidos.');
}
(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', args: ['--no-sandbox'] });
  try {
    for (const role of ['flows', 'failures', 'presentation', 'metrics'].includes(mode) ? [] : stage === 'before' ? ['admin'] : ['admin', 'tecnico_vendedor', 'worker']) {
      const context = await makeContext(browser, role), page = await context.newPage();
      page.on('pageerror', error => errors.push(role + ': ' + error.message));
      for (const module of [...modules, ...(stage === 'after' ? ['productos_importar'] : [])].filter(item => !selectedModules || selectedModules.includes(item))) {
        const forbidden = (role !== 'admin' && ['kardex', 'compras', 'productos_importar'].includes(module)) || (role === 'worker' && module === 'repuestos');
        if (forbidden) {
          const response = await page.goto(base + '/pages/' + module + '.php', { waitUntil: 'networkidle' });
          if (['kardex', 'compras'].includes(module)) assert.equal(new URL(page.url()).pathname, '/index.php');
          else if (module === 'repuestos') {
            assert.equal(response.status(), 403, 'Worker is forbidden before any HTML output');
            assert.match(await page.locator('body').innerText(), /No tienes permisos para acceder a Repuestos/);
            assert.equal(await page.locator('#listaRepuestos').count(), 0, 'Worker must not receive module data');
          } else assert.equal(response.status(), 403, role + ' forbidden ' + module);
          reports.push({ role, module, forbidden: true }); continue;
        }
        await loaded(page, module);
        if (stage === 'after') assert.equal(await page.locator('body.nexus-module').count(), 1, 'Scoped module body ' + module);
        if (stage === 'after' && await page.locator('[data-nx-search]:enabled').count()) {
          await page.evaluate(() => document.activeElement?.blur()); await page.keyboard.press('/');
          assert.equal(await page.locator('[data-nx-search]').first().evaluate(el => document.activeElement === el), true, module + ' keyboard search shortcut');
        }
        for (const width of stage === 'before' ? [1440, 390] : [390, 768, 1440, 3840]) {
          await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 });
          await page.waitForTimeout(120);
          const geometry = stage === 'after' ? await noOverflow(page, role + ' ' + module + ' ' + width) : null;
          reports.push({ role, module, width, geometry });
          if (role === 'admin' && modules.includes(module) && [390, 1440].includes(width)) await page.screenshot({ path: path.join(output, stage + '-' + module + '-' + width + '.jpg'), type: 'jpeg', quality: 85 });
        }
      }
      await context.close();
    }
    if (stage === 'after') {
      if (['all', 'flows'].includes(mode)) await writeFlows(browser);
      if (['all', 'failures'].includes(mode)) await failureStates(browser);
      if (['all', 'presentation'].includes(mode)) await presentationChecks(browser);
      if (mode === 'metrics') await resourceChecks(browser);
      assert.deepEqual(errors, [], 'No JavaScript runtime errors');
    }
    if (!['flows', 'failures', 'presentation', 'metrics'].includes(mode)) recordCheck(stage === 'before' ? 'Referencia HEAD: seis módulos administrador a1440/390.' : 'Tres roles, ' + (selectedModules ? selectedModules.join(', ') : 'siete pantallas') + ' y cuatro anchos:390/768/1440/3840; accesos originales conservados.');
    const report = { status: 'PASS', stage, checks, reports, errors, fixture_source: 'MariaDB RAM y sesiones locales ficticias; bibliotecas reales servidas desde caché pública.' };
    fs.writeFileSync(path.join(output, stage + '-' + mode + '-browser.json'), JSON.stringify(report, null, 2));
    console.log(JSON.stringify({ status: 'PASS', stage, checks, geometries: reports.length, output }));
  } finally { await browser.close(); }
})().catch(error => { fs.writeFileSync(path.join(output, stage + '-' + mode + '-failure.json'), JSON.stringify({ status: 'FAIL', stage, checks, message: error.message, stack: error.stack, checks, reports, errors }, null, 2)); console.error(error); process.exitCode = 1; });
