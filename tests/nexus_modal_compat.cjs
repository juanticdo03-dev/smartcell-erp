/* Browser regression: real module markup/handlers, synthetic API replies only.
 * Run: NEXUS_SWAL_JS=/path/to/sweetalert2.js node tests/nexus_modal_compat.cjs
 * Optional: NEXUS_MODULE_HTML_DIR points to PHP-rendered {module}-admin.html files.
 * APIs stay synthetic in both modes; integrated mode keeps the real shared header. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const moduleHtmlDir = process.env.NEXUS_MODULE_HTML_DIR;
const vendorDir = process.env.NEXUS_VENDOR_DIR || '/tmp/smartcell-nexus-vendor';
const swalPath = process.env.NEXUS_SWAL_JS || path.join(vendorDir,'sweetalert2.js');
assert.ok(fs.existsSync(swalPath), 'Provide the actual SweetAlert2 vendor through NEXUS_SWAL_JS');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
function markup(module) {
  if (module === 'reparaciones') {
    const match = read('pages/reparaciones.php').match(/<button onclick="abrirModalTecnicos\(\$\{r\.id\}\)"[^>]*>Técnicos<\/button>/);
    assert.ok(match, 'Use the actual Reparaciones table action');
    return '<table><tbody><tr><td>' + match[0].replace('${r.id}', '71') + '</td></tr></tbody></table><script src="../assets/js/reparacion_tecnicos.js"></script>';
  }
  return read('pages/' + module + '.php')
    .replace(/<\?php echo \$puedeEditar \? 'true' : 'false'; \?>/g, 'true')
    .replace(/<\?[\s\S]*?\?>/g, ''); // Test-only admin rendering; no PHP or database access.
}
const server = http.createServer((req, res) => {
  const u = new URL(req.url, 'http://localhost');
  const match = u.pathname.match(/^\/pages\/(reparaciones|catalogo_equipos|garantias)\.php$/);
  if (match) {
    res.setHeader('Content-Type', 'text/html; charset=utf-8');
    if (moduleHtmlDir) {
      const htmlFile=path.join(moduleHtmlDir,match[1]+'-admin.html');
      if (!fs.existsSync(htmlFile)) {res.writeHead(404);return res.end('Missing PHP-rendered test HTML: '+htmlFile);}
      const html=fs.readFileSync(htmlFile,'utf8');
      assert.ok(!/<script[^>]+src=["'][^"']*\/ui\.js/.test(html),'Integrated baseline must not already include ui.js');
      return res.end(u.searchParams.has('ui')?html.replace('</body>','<script src="../assets/js/ui.js"></script></body>'):html);
    }
    return res.end('<!doctype html><html><head><style>.hidden,[hidden]{display:none!important}.fixed.inset-0{position:fixed;inset:0;display:flex;align-items:center;justify-content:center}body{font-family:sans-serif}</style><script src="/vendor/sweetalert2.js"></script><script>function escapeHtml(s){return String(s??" ").replace(/[&<>"\x27]/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;","\\\"":"&quot;","\x27":"&#39;"}[c]||c));}</script></head><body>' + markup(match[1]) + (u.searchParams.has('ui') ? '<script src="../assets/js/ui.js"></script>' : '') + '</body></html>');
  }
  const file = u.pathname === '/vendor/sweetalert2.js' ? swalPath : path.resolve(root, '.' + u.pathname);
  if (!(file === swalPath || file.startsWith(root + '/assets/')) || !fs.existsSync(file)) { res.writeHead(404); return res.end(); }
  res.setHeader('Content-Type', file.endsWith('.css') ? 'text/css' : 'application/javascript');
  res.end(fs.readFileSync(file));
});
const tech = {repair_id:71,repair_code:'REP-TEST',cerrada:false,maximo:4,tecnicos:[{technician_id:1,name:'Técnico Uno',specialty:'Pantallas',is_primary:true},{technician_id:2,name:'Técnico Dos',specialty:'Placas',is_primary:false}],disponibles:[{technician_id:3,name:'Técnico Tres',specialty:'Equipos'}]};
const warranty = {repair_id:71,repair_code:'REP-TEST',client_name:'Cliente sintético',device_description:'Equipo sintético',repair_status:'recibido',warranty_id:41,warranty_type:'reparacion',warranty_status:'vigente',starts_on:'2026-11-01',ends_on:'2026-12-01',manual_status:null,is_void:0};
const repair = {id:71,repair_code:'REP-TEST',client_id:9,client_name:'Cliente sintético',client_dni:'00000000',device_type:'Celular',device_description:'Equipo sintético',status:'recibido',technician_name:'Sin asignar',total_amount:80,created_at:'2026-11-23 10:00:00',images:[]};
async function snapshot(page) {
  await page.waitForTimeout(80); // Allow the optional ui.js MutationObserver to process additions.
  return page.evaluate(() => ({
    focus:[document.activeElement.tagName,document.activeElement.id,document.activeElement.textContent.trim().slice(0,40)],
    dialogs:[...document.querySelectorAll('[role="dialog"],[aria-modal]')].map(el=>[el.id,el.getAttribute('role'),el.getAttribute('aria-modal'),el.getAttribute('tabindex')]),
    tables:[...document.querySelectorAll('table')].map(el=>[el.parentElement.getAttribute('role'),el.parentElement.getAttribute('tabindex'),el.parentElement.classList.contains('sc-table-scroll')]),
    icons:document.querySelectorAll('.sc-action-icon').length
  }));
}
async function exercise(browser, base, module, injected) {
  const context = await browser.newContext({reducedMotion:'reduce'}), page = await context.newPage();
  const errors = [], requests = [], states = [];
  page.on('pageerror', error => errors.push(error.message));
  page.on('console',message=>{if(message.type()==='error')errors.push(message.text());});
  page.on('dialog', dialog => dialog.accept());
  await page.route('**/*', async route => {
    const req = route.request(), url = new URL(req.url());
    // Optional Google typography is outside the modal behavior assertions; keep this run offline.
    if(url.hostname==='fonts.googleapis.com')return route.fulfill({contentType:'text/css',body:'/* external font omitted in offline compatibility test */'});
    const vendors=new Map([
      ['https://cdn.tailwindcss.com/','tailwind.js'],
      ['https://cdn.tailwindcss.com','tailwind.js'],
      ['https://unpkg.com/lucide@latest','lucide.js'],
      ['https://cdn.jsdelivr.net/npm/sweetalert2@11',null]
    ]);
    if(vendors.has(url.href))return route.fulfill({contentType:'application/javascript',body:fs.readFileSync(vendors.get(url.href)?path.join(vendorDir,vendors.get(url.href)):swalPath)});
    if (!url.href.startsWith(base + '/')) throw new Error('Unexpected external request: ' + url.href);
    if (!url.pathname.startsWith('/api/')) return route.continue();
    let body = req.postData() || '';
    if (req.headers()['content-type']?.includes('multipart/form-data')) body = Object.fromEntries([...body.matchAll(/name="([^"]+)"\r\n\r\n([^\r]*)/g)].map(m=>[m[1],m[2]]));
    else if (body) body = JSON.parse(body);
    requests.push({path:url.pathname,query:url.search,method:req.method(),body});
    let json;
    if (url.pathname.endsWith('/notificaciones.php')) json={status:'ok',data:[],unread_count:0};
    else if (url.pathname.endsWith('/clientes.php')||url.pathname.endsWith('/tecnicos.php')) json={status:'ok',data:[]};
    else if (url.pathname.endsWith('/reparaciones.php')) json={status:'ok',data:[repair]};
    else if (url.pathname.endsWith('/reparacion_tecnicos.php')) json = {status:'ok',data:url.searchParams.has('resumen')?{}:tech,message:'Cambio sintético guardado'};
    else if (url.pathname.endsWith('/catalogo_equipos.php')) {
      const resource=url.searchParams.get('resource');
      const data=resource==='modelos'?[{id:11,name:'Modelo sintético',brand:'Marca sintética',category:'Celular',category_id:1,brand_id:2,is_active:1}]:[{id:resource==='marcas'?2:1,name:resource==='marcas'?'Marca sintética':'Celular',is_active:1,models_count:1}];
      json={status:'ok',data,message:'Cambio sintético guardado'};
    } else if (url.pathname.endsWith('/reparacion_garantias.php')) json={status:'ok',data:url.searchParams.get('action')==='suggestions'?[]:[warranty],can_edit:true,csrf_token:'synthetic-test-token',meta:{hoy:'2026-11-23',pagina:1,paginas:1,total_filtrado:1,totales:{vigente:1}},message:'Garantía sintética guardada'};
    else throw new Error('Unexpected API: '+url.pathname);
    return route.fulfill({json});
  });
  const capture=async()=>states.push(await snapshot(page));
  const dismissed=async()=>{
    await page.locator('.swal2-container').waitFor({state:'detached'});
    await page.waitForTimeout(180); // SweetAlert restores focus after its closing transition.
  };
  try {
    await page.goto(base+'/pages/'+module+'.php'+(injected?'?ui=1':''),{waitUntil:'networkidle'});
    assert.equal(await page.locator('body.sc-dashboard').count(),0);
    if(moduleHtmlDir){assert.equal(await page.locator('body.app-shell').count(),1);assert.equal(await page.locator('.app-sidebar').count(),1);assert.equal(await page.locator('main.app-main').count(),1);}
    if(module==='reparaciones') {
      const open=async()=>{await page.getByRole('button',{name:'Técnicos',exact:true}).click();await page.locator('#tecRepAgregar').waitFor();};
      await open(); await capture();
      assert.equal(await page.locator('#modalTecnicosRep').getAttribute('role'),null,'Module owns the inner dialog; no outer duplicate role');
      await page.locator('[data-accion="abrir-cambio"]').first().click(); await page.locator('#tecRepNuevo').waitFor(); await capture();
      await page.locator('[data-accion="cancelar-cambio"]').click();
      await page.locator('[data-accion="principal"]').click(); await page.getByRole('alert').waitFor();
      await page.locator('[data-accion="agregar"]').click(); await page.getByRole('alert').waitFor();
      await page.locator('[data-accion="quitar"]').first().click(); await page.locator('.swal2-confirm').click(); await dismissed();
      await page.keyboard.press('Escape'); await page.locator('#modalTecnicosRep').waitFor({state:'detached'});
      await open(); await page.locator('#modalTecnicosRep').click({position:{x:2,y:2}}); await page.locator('#modalTecnicosRep').waitFor({state:'detached'});
      await open(); await page.locator('[data-accion="cerrar"]').last().click(); await page.locator('#modalTecnicosRep').waitFor({state:'detached'}); await capture();
      assert.ok(requests.some(r=>r.body.action==='principal'));assert.ok(requests.some(r=>r.body.action==='asignar'));assert.ok(requests.some(r=>r.body.action==='quitar'));
    } else if(module==='catalogo_equipos') {
      await page.locator('#tbodyCatalogo tr button').first().waitFor(); await capture();
      await page.locator('#btnNuevo').click(); await page.locator('#fNombre').waitFor(); await capture();
      await page.locator('.swal2-cancel').click(); await dismissed();
      await page.getByRole('button',{name:'Editar',exact:true}).click();await page.locator('#fNombre').fill('Modelo cambiado');await page.locator('.swal2-confirm').click();
      await page.waitForFunction(()=>document.querySelector('.swal2-title')?.textContent==='Cambio sintético guardado'); await page.evaluate(()=>Swal.close()); await dismissed();
      await page.getByRole('button',{name:'Pausar',exact:true}).click();await page.waitForFunction(()=>document.querySelector('.swal2-title')?.textContent==='Cambio sintético guardado');await page.evaluate(()=>Swal.close());await dismissed();
      await page.getByRole('button',{name:'Eliminar',exact:true}).click(); await page.locator('.swal2-confirm').click();await page.waitForFunction(()=>document.querySelector('.swal2-title')?.textContent==='Cambio sintético guardado');await page.evaluate(()=>Swal.close());await dismissed();
      await page.locator('[data-tab="marcas"]').click(); await capture();
      assert.ok(requests.some(r=>r.method==='PUT'&&r.body.name==='Modelo cambiado'));assert.ok(requests.some(r=>r.method==='PUT'&&r.body.is_active===0));assert.ok(requests.some(r=>r.method==='DELETE'));
    } else {
      await page.locator('.gar-record-actions button').waitFor();await capture();
      await page.getByRole('button',{name:'Editar',exact:true}).click();await page.locator('#garForm').waitFor({state:'visible'});await capture();
      await page.locator('#garCerrar').click();await page.locator('#garPanelForm').waitFor({state:'hidden'});
      await page.getByRole('button',{name:'Editar',exact:true}).click();await page.locator('#garNotas').fill('Nota sintética');await page.locator('#garGuardar').click();await page.locator('#garPanelForm').waitFor({state:'hidden'});
      await page.getByRole('combobox',{name:'Cambiar estado de REP-TEST'}).selectOption('vencida');await page.waitForFunction(()=>document.querySelector('#garAviso').textContent==='Garantía sintética guardada');
      await page.locator('#garActualizar').click();await page.locator('#garTabla[aria-busy]').waitFor({state:'detached'});await capture();
      assert.ok(requests.some(r=>r.method==='PUT'&&r.body.action==='update'));assert.ok(requests.some(r=>r.method==='PUT'&&r.body.action==='set_status'));
    }
    assert.deepEqual(errors,[],'No browser errors');
    // Independent startup GETs can complete in either order; compare the request multiset.
    requests.sort((a,b)=>JSON.stringify(a).localeCompare(JSON.stringify(b)));
    return {states,requests};
  } finally {await context.close();}
}
(async()=>{
  await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
  const base='http://127.0.0.1:'+server.address().port;
  const browser=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
  try {
    const results=[];
    for(const module of ['reparaciones','catalogo_equipos','garantias']) {
      const normal=await exercise(browser,base,module,false),injected=await exercise(browser,base,module,true);
      assert.deepEqual(injected,normal,module+': ui.js preserves roles, focus, table actions and API requests');
      results.push({module,status:'PASS',...normal});
      console.log('PASS '+module+': baseline equals forced ui.js outside Inicio');
    }
    if(moduleHtmlDir)fs.writeFileSync(path.join(moduleHtmlDir,'modal-compat-report.json'),JSON.stringify({status:'PASS',mode:'complete PHP-rendered admin modules',variants:['baseline','forced-ui-outside-dashboard'],limits:['Synthetic intercepted APIs; no DB or production','Optional external Google font omitted in offline browser'],results},null,2));
    console.log(moduleHtmlDir?'PASS: complete PHP-rendered admin pages with real shared header/assets and actual SweetAlert2/Tailwind/Lucide; synthetic intercepted APIs; Google font omitted offline; no DB or production.':'PASS: isolated real module handlers + actual SweetAlert2; synthetic intercepted APIs; no PHP/header/DB execution.');
  } finally {await browser.close();await new Promise(resolve=>server.close(resolve));}
})().catch(error=>{console.error(error);process.exitCode=1;server.close();});
