/* Real Chromium + project styles/vendors; isolated DOM fixtures, no PHP/API/DB.
 * Run: node tests/new/controls_browser.cjs
 * Optional: NEXUS_VENDOR_DIR, CHROMIUM_PATH, CONTROLS_REPORT (JSON output path).
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '../..');
const vendor = process.env.NEXUS_VENDOR_DIR || '/tmp/smartcell-nexus-vendor';
const styles = ['style', 'ui', 'dashboard', 'dashboard-nexus', 'nexus-modules', 'etiquetas'];
const themes = {
  legacy: 'app-shell',
  inventory: 'app-shell nexus-module',
  dashboard: 'sc-workspace sc-dashboard sc-nexus dashboard-neotech',
};
const markup = body => `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body class="${body}">
<aside class="app-sidebar" style="width:100%;min-width:0"><nav class="flex gap-2 overflow-x-auto">
  <a id="nav" class="nav-link" href="#">Inventario</a>
  <a id="cashNav" class="flex items-center gap-3 px-3 py-2 rounded-xl text-[13px]" href="#">Caja diaria</a>
</nav><div class="sidebar-user"><button id="logout">Cerrar sesión</button></div></aside>
<main class="app-main" style="width:100%;min-width:0">
  <div class="flex flex-wrap gap-2">
    <button id="primary" class="px-5 py-2.5 bg-indigo-600 rounded-xl text-xs">Nuevo producto</button>
    <a id="actionLink" class="px-4 py-2.5 bg-white rounded-xl text-xs" href="#">Importar Excel</a>
    <a id="dashboardLink" class="dash-button dash-button-primary" href="#">Registrar venta</a>
    <button id="effects" class="dash-button nx-effects">Efectos visuales</button>
    <button id="disabled" disabled class="px-3 py-1 text-[11px]">Guardar</button>
    <input id="submit" type="submit" value="Confirmar">
  </div>
  <p><a id="inline" class="underline" href="#">Consultar documento PDF</a>
    <a id="textLink" class="nx-text-link" href="#">Consultar ventas</a></p>
  <div class="grid grid-cols-2 gap-2">
    <button id="category" class="smartcell-category-card"><span>Accesorios</span></button>
    <button id="summary" class="nx-card p-5 rounded-2xl"><span>Stock bajo</span></button>
  </div>
  <div class="nx-lab"><ol><li><button id="lab"><span>1</span><strong>Pantalla</strong></button></li></ol></div>
  <div class="overflow-x-auto nx-table-region" id="tableRegion">
    <table data-nx-table style="min-width:640px"><tbody><tr><td>Producto ficticio</td><td><div class="flex gap-2">
      <button id="rowIcon" class="px-2 py-1 rounded-lg" aria-label="Editar"><svg width="16" height="16"></svg></button>
      <button id="rowText" class="px-2.5 py-1 text-[11px] rounded-lg">Eliminar</button>
      <a id="ticketIcon" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-100" href="#" aria-label="Ver ticket"><svg width="16" height="16"></svg></a>
    </div></td></tr></tbody></table>
  </div>
  <section id="sampleModal" class="bg-white rounded-2xl w-full max-w-sm p-6 mt-4">
    <header class="flex items-center justify-between gap-2"><h2>Producto ficticio</h2>
      <button id="close" class="sc-btn-cerrar" aria-label="Cerrar"><svg width="18" height="18"></svg></button></header>
    <footer id="modalActions" class="flex justify-end gap-2 mt-4">
      <button id="cancel" class="px-4 py-2 border border-slate-200 rounded-xl text-xs">Cancelar</button>
      <button id="save" class="px-4 py-2 bg-indigo-600 rounded-xl text-xs">Actualizar Producto</button>
    </footer>
  </section>
  <div id="et-app"><button id="labelAction" class="et-btn">Generar etiquetas</button></div>
</main>
<div class="outside"><button id="outside" style="min-width:20px;min-height:20px;font-size:11px">Fuera</button></div>
<style>body{margin:0;display:block!important}.outside{padding:8px}</style>
</body></html>`;
const ids = ['nav', 'cashNav', 'logout', 'primary', 'actionLink', 'dashboardLink', 'effects', 'disabled',
  'submit', 'rowIcon', 'rowText', 'ticketIcon', 'close', 'cancel', 'save', 'labelAction'];
const preserved = ['inline', 'textLink', 'category', 'summary', 'lab', 'outside'];
async function snapshot(page, selected) {
  return page.evaluate(list => Object.fromEntries(list.map(id => {
    const el = document.getElementById(id), rect = el.getBoundingClientRect(), css = getComputedStyle(el);
    return [id, {width:rect.width, height:rect.height, font:css.fontSize, padding:css.padding,
      background:css.backgroundImage, color:css.color, border:css.borderColor, radius:css.borderRadius}];
  })), selected);
}
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.CHROMIUM_PATH || '/usr/bin/chromium', args:['--no-sandbox']});
  const results = [];
  try {
    for (const [theme, classes] of Object.entries(themes)) for (const width of [1440, 390]) {
      const context = await browser.newContext({viewport:{width, height:1000}, isMobile:width === 390, hasTouch:width === 390, reducedMotion:'reduce'});
      await context.route('**/*', route => route.abort()); // Local vendors only; no external requests.
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.setContent(markup(classes));
      await page.addScriptTag({path:path.join(vendor, 'tailwind.js')});
      await page.addScriptTag({path:path.join(vendor, 'sweetalert2.js')});
      // Optional remote font imports do not participate in control sizing; keep CSS checks offline.
      for (const name of styles) await page.addStyleTag({content:fs.readFileSync(path.join(root, 'assets/css', name + '.css'), 'utf8').replace(/^@import[^\r\n]+$/gm, '')});
      await page.waitForFunction(() => getComputedStyle(document.getElementById('sampleModal')).paddingTop === '24px');
      await page.mouse.move(width - 1, 999);
      await page.waitForTimeout(200); // Let existing color transitions settle before comparing themes.
      const before = await snapshot(page, [...ids, ...preserved]);
      await page.emulateMedia({media:'print'});
      await page.waitForTimeout(200);
      const printBefore = await snapshot(page, [...ids, ...preserved]);
      await page.emulateMedia({media:'screen'});
      await page.addStyleTag({path:path.join(root, 'assets/css/controls.css')});
      await page.waitForTimeout(200);
      const after = await snapshot(page, [...ids, ...preserved]);
      for (const id of ids) {
        assert.ok(after[id].width >= 43.9 && after[id].height >= 43.9, `${theme}/${width}/${id}: target below44 ${JSON.stringify(after[id])}`);
        assert.equal(after[id].font, '14px', `${theme}/${width}/${id}: legacy font won`);
        for (const key of ['background', 'color', 'border', 'radius']) assert.equal(after[id][key], before[id][key], `${id}: theme ${key} changed`);
      }
      for (const id of preserved) assert.deepEqual(after[id], before[id], `${theme}/${width}/${id}: unrelated card/text/layout changed`);
      assert.equal(after.close.width, 44);
      assert.equal(after.close.height, 44);
      assert.equal(after.close.padding, '0px');
      const layout = await page.evaluate(() => {
        const modal = document.getElementById('sampleModal'), footer = document.getElementById('modalActions');
        const table = document.getElementById('tableRegion');
        return {viewport:innerWidth, document:document.documentElement.scrollWidth,
          modalWidth:modal.clientWidth, modalScroll:modal.scrollWidth,
          footerWidth:footer.clientWidth, footerScroll:footer.scrollWidth,
          tableWidth:table.clientWidth, tableScroll:table.scrollWidth};
      });
      assert.ok(layout.document <= width + 1, `${theme}/${width}: page overflow ${JSON.stringify(layout)}`);
      assert.ok(layout.modalScroll <= layout.modalWidth + 1, `${theme}/${width}: modal overflow`);
      assert.ok(layout.footerScroll <= layout.footerWidth + 1, `${theme}/${width}: footer overflow`);
      if (width === 390) assert.ok(layout.tableScroll > layout.tableWidth, 'Table should preserve its local horizontal scroll');
      await page.keyboard.press('Tab');
      await page.locator('#primary').focus();
      assert.deepEqual(await page.locator('#primary').evaluate(el => [getComputedStyle(el).outlineStyle, getComputedStyle(el).outlineWidth]), ['solid', '2px']);
      await page.emulateMedia({media:'print'});
      await page.waitForTimeout(200);
      assert.deepEqual(await snapshot(page, [...ids, ...preserved]), printBefore, `${theme}/${width}: print changed`);
      await page.emulateMedia({media:'screen'});
      await page.evaluate(() => { Swal.fire({title:'Confirmar cambio', html:'Datos ficticios', showCancelButton:true,
        showCloseButton:true, confirmButtonText:'Guardar cambios', cancelButtonText:'Cancelar'}); });
      await page.locator('.swal2-popup').waitFor({state:'visible'});
      const swal = await page.locator('.swal2-popup').evaluate(el => ({
        width:el.getBoundingClientRect().width,
        controls:[...el.querySelectorAll('.swal2-confirm,.swal2-cancel,.swal2-close')].map(button => {
          const rect = button.getBoundingClientRect();
          return {type:button.className, width:rect.width, height:rect.height, font:getComputedStyle(button).fontSize};
        }),
      }));
      assert.ok(swal.width <= width, 'SweetAlert overflows viewport');
      for (const control of swal.controls) {
        assert.ok(control.width >= 43.9 && control.height >= 43.9, `SweetAlert target below44 ${JSON.stringify(control)}`);
        assert.equal(control.font, control.type.includes('swal2-close') ? '28px' : '14px');
      }
      assert.deepEqual(errors, []);
      results.push({theme, viewport:width, controls:ids.length, minimumHeight:Math.min(...ids.map(id => after[id].height)),
        minimumWidth:Math.min(...ids.map(id => after[id].width)), close:after.close, layout, swal, preservedCardsTextAndPrint:true});
      await context.close();
    }
    const report = {status:'PASS', results};
    if (process.env.CONTROLS_REPORT) fs.writeFileSync(process.env.CONTROLS_REPORT, JSON.stringify(report, null, 2));
    console.log(JSON.stringify(report));
  } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode = 1;});
