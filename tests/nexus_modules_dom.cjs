/* Focused DOM regression. Real helper, browser and SweetAlert2; local synthetic GETs only.
 * Run: node tests/nexus_modules_dom.cjs
 * NEXUS_EVIDENCE_DIR / NEXUS_VENDOR_DIR / CHROMIUM_PATH may override local defaults.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const output = process.env.NEXUS_EVIDENCE_DIR || '/workspace/smartcell-evidencias/cierre-pr54';
const vendor = process.env.NEXUS_VENDOR_DIR || '/tmp/smartcell-nexus-vendor';
const checks = [], errors = [], requests = [];
const styles = '.hidden,[hidden]{display:none!important}.fixed.inset-0{position:fixed;inset:0}.editor{min-height:24px}';
const shell = (markup, enhanced = true, module = true) => '<!doctype html><html><head><meta charset="utf-8"><title>DOM QA</title><style>' + styles + '</style></head><body class="' + (module ? 'nexus-module' : '') + '"><button id="outside">Fuera del editor</button><main class="app-main"><header class="nx-page-header"><h1>Prueba DOM</h1></header>' + markup + '</main><script src="/vendor/sweetalert2.js"></script>' + (enhanced ? '<script src="/assets/js/nexus-modules.js"></script>' : '') + '</body></html>';
const table = (rows = '<tr><td colspan="2">Cargando…</td></tr>') => '<table data-nx-table aria-describedby="existing-help"><thead><tr><th>Nombre</th><th>Código</th></tr></thead><tbody>' + rows + '</tbody></table>';
const rows = names => names.map(name => '<tr><td>' + name + '</td><td>QA</td></tr>').join('');
function purchases(enhanced) {
  // Keep the actual page markup, oninput/onchange handlers and inline script. No PHP executes.
  const markup = fs.readFileSync(path.join(root, 'pages/compras.php'), 'utf8')
    .replace(/<\?[\s\S]*?\?>/g, '').replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*><\/script>/gi, '');
  return shell(markup, enhanced);
}
const server = http.createServer((req, res) => {
  const url = new URL(req.url, 'http://localhost');
  if (url.pathname === '/fixture') { res.setHeader('Content-Type', 'text/html; charset=utf-8'); return res.end(shell(url.searchParams.has('empty') ? '' : '<div id="search-wrap"><label>Buscar</label><input id="search" data-nx-search></div><span id="existing-help">Ayuda existente</span><section id="region">' + table() + '</section><section id="other-region"></section>', true, !url.searchParams.has('unscoped'))); }
  if (url.pathname === '/pages/compras.php') { res.setHeader('Content-Type', 'text/html; charset=utf-8'); return res.end(purchases(url.searchParams.has('helper'))); }
  const files = {'/assets/js/nexus-modules.js': path.join(root, 'assets/js/nexus-modules.js'), '/vendor/sweetalert2.js': path.join(vendor, 'sweetalert2.js')};
  if (files[url.pathname]) { res.setHeader('Content-Type', 'application/javascript'); return res.end(fs.readFileSync(files[url.pathname])); }
  res.writeHead(404); res.end('Unexpected test route');
});
async function summary(page, text) {
  await page.waitForFunction(expected => document.querySelector('#region .nx-live-summary')?.textContent === expected, text);
}
async function resetFocus(page) { await page.locator('#outside').focus(); }
async function shortcut(page, target) {
  await page.keyboard.press('/');
  assert.equal(await page.evaluate(() => document.activeElement.id), target);
}
async function fixtureChecks(page, base) {
  await page.goto(base + '/fixture'); await summary(page, 'Consultando información…');
  await page.evaluate(markup => document.querySelector('tbody').innerHTML = markup, rows(['Uno', 'Dos', 'Tres']));
  await summary(page, '3 filas en esta vista');
  await page.evaluate(() => { const next = document.createElement('tbody'); next.innerHTML = '<tr><td>Nuevo</td></tr>'; document.querySelector('tbody').replaceWith(next); });
  await summary(page, '1 fila en esta vista');
  await page.evaluate(() => document.querySelector('tbody').insertAdjacentHTML('beforeend', '<tr><td>Después</td></tr>'));
  await summary(page, '2 filas en esta vista');
  await page.evaluate(() => document.querySelector('tbody tr').hidden = true); await summary(page, '1 fila en esta vista');
  await page.evaluate(() => { document.querySelector('tbody').innerHTML = '<tr><td colspan="2" data-nx-error>Servicio no disponible</td></tr>'; });
  await page.waitForFunction(() => document.querySelector('.nx-live-summary').dataset.state === 'error');
  await page.evaluate(markup => document.querySelector('#region table').outerHTML = markup, table(rows(['Reemplazo'])));
  await summary(page, '1 fila en esta vista');
  assert.equal(await page.locator('#region .nx-live-summary').count(), 1, 'Replacing a table must remove its previous summary');
  const ids = await page.locator('#region table').getAttribute('aria-describedby');
  assert.ok(ids.split(/\s+/).includes('existing-help'));
  assert.equal(await page.evaluate(value => value.split(/\s+/).every(id => document.getElementById(id)), ids), true);
  await page.evaluate(() => document.querySelector('#other-region').append(document.querySelector('#region table')));
  await page.waitForFunction(() => document.querySelector('#other-region .nx-live-summary')?.textContent === '1 fila en esta vista');
  assert.equal(await page.locator('#region .nx-live-summary').count(), 0);
  await page.evaluate(() => { const node = document.querySelector('#other-region table'); node.replaceChildren(); const body = document.createElement('tbody'); body.innerHTML = '<tr><td>Tardío</td></tr><tr><td>Otro</td></tr>'; node.append(body); });
  await page.waitForFunction(() => document.querySelector('#other-region .nx-live-summary')?.textContent === '2 filas en esta vista');
  checks.push('Tabla poblada después de cargar, tbody reemplazado y modificado, filas ocultas, error, tabla reemplazada/movida y tbody tardío.');

  await resetFocus(page); await shortcut(page, 'search');
  await page.evaluate(() => { const next = document.createElement('input'); next.id = 'replacement-search'; next.dataset.nxSearch = ''; document.querySelector('#search').replaceWith(next); });
  await resetFocus(page); await shortcut(page, 'replacement-search');
  await page.waitForFunction(() => document.querySelectorAll('#search-wrap .nx-search-hint').length === 1);
  assert.equal(await page.evaluate(() => window.__helperKeydowns), 1, 'Dynamic changes must not register multiple keyboard listeners');
  await page.evaluate(() => document.querySelector('#replacement-search').disabled = true);
  await resetFocus(page); await shortcut(page, 'outside');
  await page.evaluate(() => document.querySelector('#replacement-search').disabled = false);

  for (const markup of ['<input id="editor">', '<textarea id="editor"></textarea>', '<select id="editor"><option>Uno</option></select>', '<div id="editor" class="editor" contenteditable="true"></div>', '<div id="editor" class="editor" contenteditable=""></div>', '<div id="editor" class="editor" contenteditable="plaintext-only"></div>', '<div contenteditable=""><span id="editor" tabindex="0">Heredado</span></div>']) {
    await page.evaluate(html => { document.querySelector('#editor-wrap')?.remove(); const wrap = document.createElement('section'); wrap.id = 'editor-wrap'; wrap.innerHTML = html; document.querySelector('main').append(wrap); }, markup);
    await page.locator('#editor').focus(); await page.keyboard.press('/');
    assert.notEqual(await page.evaluate(() => document.activeElement.id), 'replacement-search', markup + ' must retain editing focus');
  }
  await page.evaluate(() => { const host = document.createElement('editor-host'); host.attachShadow({mode:'open'}).innerHTML = '<input id="shadow-editor">'; document.querySelector('main').append(host); });
  await page.locator('editor-host input').focus(); await page.keyboard.press('/');
  assert.equal(await page.locator('editor-host input').inputValue(), '/');
  for (const options of [{isComposing:true}, {ctrlKey:true}, {altKey:true}, {metaKey:true}, {prevented:true}]) {
    await resetFocus(page);
    const prevented = await page.evaluate(options => { const event = new KeyboardEvent('keydown', {key:'/', bubbles:true, cancelable:true, ...options}); if(options.prevented)event.preventDefault(); document.activeElement.dispatchEvent(event); return event.defaultPrevented; }, options);
    assert.equal(await page.evaluate(() => document.activeElement.id), 'outside');
    assert.equal(prevented, !!options.prevented);
  }
  checks.push('/ respeta input, textarea, select, contenteditable true/vacío/plaintext-only/heredado, Shadow DOM, composición IME, modificadores y defaultPrevented.');

  for (const markup of ['<dialog open><button id="modal-button">Diálogo</button></dialog>', '<div role="dialog" aria-modal="true"><button id="modal-button">ARIA</button></div>', '<div class="fixed inset-0"><button id="modal-button">Personalizado</button></div>', '<div role="alertdialog"><button id="modal-button">Alerta</button></div>']) {
    await page.evaluate(html => { const wrap = document.createElement('div'); wrap.id = 'modal-wrap'; wrap.innerHTML = html; document.body.append(wrap); }, markup);
    await page.locator('#modal-button').focus(); await shortcut(page, 'modal-button');
    await page.evaluate(() => document.querySelector('#modal-wrap').remove());
  }
  await page.evaluate(() => { const dialog = document.createElement('dialog'); dialog.id = 'native-dialog'; dialog.innerHTML = '<button id="native-button">Nativo</button>'; document.body.append(dialog); dialog.showModal(); });
  await page.locator('#native-button').focus(); await shortcut(page, 'native-button');
  await page.evaluate(() => { document.querySelector('#native-dialog').close(); document.querySelector('#native-dialog').remove(); });
  await page.evaluate(() => { Swal.fire({title:'Modal ficticio',input:'text',showCancelButton:true}); });
  await page.locator('.swal2-confirm').focus(); await page.keyboard.press('/');
  assert.equal(await page.locator('.swal2-confirm').evaluate(el => document.activeElement === el), true);
  await page.evaluate(() => Swal.close()); await page.locator('.swal2-container').waitFor({state:'detached'});
  await page.evaluate(() => { document.body.insertAdjacentHTML('beforeend','<dialog></dialog><div class="hidden" aria-modal="true"></div>'); });
  await resetFocus(page); await shortcut(page, 'replacement-search');
  checks.push('/ no roba foco con dialog open/showModal, ARIA, modal personalizado o SweetAlert2 real; modales ocultos/cerrados permiten buscar.');

  await page.goto(base + '/fixture?empty');
  assert.equal(await page.evaluate(() => window.__helperKeydowns || 0), 0);
  await page.evaluate(() => document.querySelector('main').insertAdjacentHTML('beforeend', '<label id="implicit">Implícita<input id="nested"></label><input id="neighbor"><div id="native-wrap"><input id="native-search" data-nx-search="native"><span class="et-pista">Atajo nativo</span></div>'));
  await page.waitForTimeout(80);
  assert.equal(await page.locator('#implicit').getAttribute('for'), null, 'Preserve implicit labels');
  assert.equal(await page.locator('.nx-search-hint').count(), 0); assert.equal(await page.evaluate(() => window.__helperKeydowns || 0), 0);
  await page.evaluate(() => document.querySelector('main').insertAdjacentHTML('beforeend', '<div id="late-wrap"><label>Campo tardío</label><input id="late-search" data-nx-search></div>'));
  await page.waitForFunction(() => document.querySelector('#late-wrap .nx-search-hint'));
  await resetFocus(page); await shortcut(page, 'late-search');
  assert.equal(await page.locator('#late-wrap label').getAttribute('for'), 'late-search');
  await page.evaluate(() => document.querySelector('#late-search').dataset.nxSearch = 'native');
  await page.waitForFunction(() => !document.querySelector('.nx-search-hint'));
  await resetFocus(page); await shortcut(page, 'outside');
  assert.equal(await page.evaluate(() => window.__helperKeydowns), 1);
  await page.goto(base + '/fixture?unscoped');
  await page.waitForTimeout(50); assert.equal(await page.locator('[data-nx-enhancement]').count(), 0);
  checks.push('Búsqueda añadida dinámicamente, un listener/una ayuda, sustitución, disabled y native; etiquetas implícitas y páginas fuera del alcance conservadas.');
}
async function nativeFilterCheck(browser, base) {
  const snapshots = [], apiSets = [];
  for (const enhanced of [false, true]) {
    const context = await browser.newContext(), page = await context.newPage(), api = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/api/**', async route => {
      const req = route.request(), url = new URL(req.url()); assert.equal(req.method(), 'GET');
      api.push(req.method() + ' ' + url.pathname);
      const data = url.pathname.endsWith('/productos.php') ? [{id:1,name:'Producto sintético',quantity:5}] : [
        {id:1,purchase_code:'CMP-UNO',supplier_name:'Proveedor Alfa',total_amount:15,total_items:1,purchase_date:'2026-12-01',created_at:'2026-12-01 10:00:00'},
        {id:2,purchase_code:'CMP-DOS',supplier_name:'Proveedor Beta',total_amount:25,total_items:2,purchase_date:'2026-12-02',created_at:'2026-12-02 11:00:00'}
      ];
      assert.ok(['/api/productos.php','/api/compras.php'].includes(url.pathname));
      return route.fulfill({json:{status:'ok',data}});
    });
    await page.goto(base + '/pages/compras.php' + (enhanced ? '?helper' : ''), {waitUntil:'networkidle'});
    await page.waitForFunction(() => document.querySelector('#estadoCompras').dataset.state === 'ready');
    const states = [], capture = async () => states.push(await page.locator('#listaCompras').innerText());
    await capture(); await page.locator('#filtroCompraCodigo').fill('DOS'); await capture();
    await page.locator('#filtroCompraCodigo').fill(''); await page.locator('#filtroCompraProveedor').fill('Alfa'); await capture();
    await page.locator('#filtroCompraProveedor').fill(''); await page.locator('#filtroCompraDesde').fill('2026-12-02'); await capture();
    await page.locator('#filtroCompraHasta').fill('2026-12-01'); await capture();
    await page.locator('#filtroCompraDesde').fill(''); await page.locator('#filtroCompraHasta').fill(''); await capture();
    assert.match(states[1], /CMP-DOS/); assert.doesNotMatch(states[1], /CMP-UNO/);
    assert.match(states[4], /No hay compras que coincidan/); snapshots.push(states); apiSets.push(api.sort());
    await context.close();
  }
  assert.deepEqual(snapshots[1], snapshots[0], 'Existing purchase filters must keep their actual rendering');
  assert.deepEqual(apiSets[1], apiSets[0]); assert.equal(apiSets[1].length, 2);
  checks.push('Compras: markup/handlers originales y GET ficticios; código, proveedor, fechas, vacío y restauración idénticos con/sin helper; cero peticiones extra.');
  return {states:snapshots[1].length,api_requests:apiSets[1]};
}
(async () => {
  fs.mkdirSync(output, {recursive:true});
  await new Promise((resolve, reject) => { server.once('error', reject); server.listen(0, '127.0.0.1', resolve); });
  const base = 'http://127.0.0.1:' + server.address().port;
  const browser = await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_PATH || '/usr/bin/chromium',args:['--no-sandbox']});
  try {
    const context = await browser.newContext(), page = await context.newPage();
    await context.addInitScript(() => { const add = EventTarget.prototype.addEventListener; EventTarget.prototype.addEventListener = function(type, callback, options) { if(this === document && type === 'keydown' && callback?.name === 'shortcut')window.__helperKeydowns=(window.__helperKeydowns||0)+1; return add.call(this,type,callback,options); }; });
    page.on('pageerror', error => errors.push(error.message));
    page.on('request', request => requests.push(new URL(request.url()).pathname));
    await fixtureChecks(page, base); await context.close();
    assert.equal(requests.some(url => url.startsWith('/api/')), false, 'Helper adds no API calls');
    const native = await nativeFilterCheck(browser, base);
    assert.deepEqual(errors, []);
    const result = {status:'PASS',checks,native_filter:native,javascript_errors:errors,helper_api_requests:0,source:'DOM real en Chromium; fixture local, helper y SweetAlert2 reales; Compras usa su markup/JS original y respuestas API ficticias interceptadas; sin PHP/BD.'};
    fs.writeFileSync(path.join(output,'nexus-modules-dom.json'),JSON.stringify(result,null,2));
    console.log(JSON.stringify(result));
  } finally { await browser.close(); await new Promise(resolve => server.close(resolve)); }
})().catch(error => { fs.mkdirSync(output,{recursive:true}); fs.writeFileSync(path.join(output,'nexus-modules-dom-failure.json'),JSON.stringify({status:'FAIL',message:error.message,stack:error.stack,checks,errors},null,2)); console.error(error); server.close(); process.exitCode=1; });
