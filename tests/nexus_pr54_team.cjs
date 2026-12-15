/* Focused UI compatibility checks for team PR57/58. Real PHP renders, synthetic browser data,
 * no database, no HTTP server and no application API requests or business writes. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const vm = require('node:vm');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const php = process.env.NEXUS_PHP_BIN || '/tmp/smartcell-php-shared/php8.4';
const vendor = process.env.NEXUS_VENDOR_DIR || '/tmp/smartcell-nexus-vendor';
const reportPath = process.env.NEXUS_TEAM_REPORT || '/tmp/nexus-pr54-team-report.json';
const ram = process.env.NEXUS_TEAM_TMPDIR || (fs.existsSync('/dev/shm') ? '/dev/shm' : os.tmpdir());
const temporary = fs.mkdtempSync(path.join(ram, 'nexus-pr54-team-'));
const env = {...process.env, LD_LIBRARY_PATH: process.env.LD_LIBRARY_PATH || '/tmp/smartcell-php-shared'};
const roles = ['admin', 'tecnico_vendedor', 'worker'];
const fixture = [
  {id:1,code:'TST-FUNDA-01',name:'Funda QA',category:'Fundas',quantity:12,sale_price:20,cost_price:3.75,status:'CON_STOCK',min_stock:2,bajo:false},
  {id:2,code:'TST-MICA-01',name:'Mica QA',category:'Micas',quantity:9,sale_price:15,cost_price:2,status:'CON_STOCK',min_stock:2,bajo:false},
  {id:3,code:'TST-REP-01',name:'Repuesto QA',category:'Repuestos',quantity:2,sale_price:30,cost_price:5,status:'STOCK_BAJO',min_stock:3,bajo:true}
];
const report = {status:'RUNNING', renders:[], categories:[], labels:[]};
const read = name => fs.readFileSync(path.join(root, name), 'utf8');
function selectHtml(html, id) {
  const match = html.match(new RegExp('<select\\b[^>]*\\bid="'+id+'"[^>]*>([^]*?)</select>'));
  assert.ok(match, id); return match[1];
}
function sourceFunction(source, name) {
  const match = source.match(new RegExp('function '+name+'\\([^]*?\\n\\}'));
  assert.ok(match, name); return match[0];
}
function renderAndLint() {
  for (const page of ['inventario', 'repuestos', 'etiquetas']) {
    execFileSync(php, ['-n', '-l', path.join(root, 'pages', page+'.php')], {env, encoding:'utf8'});
    if (page !== 'etiquetas') {
      const scripts = [...read('pages/'+page+'.php').matchAll(/<script\b[^>]*>([^]*?)<\/script>/gi)].map(match => match[1].replace(/<\?(?:php|=)[^]*?\?>/g, 'true')).join('\n');
      execFileSync(process.execPath, ['--check'], {input:scripts, encoding:'utf8'});
    }
    for (const role of roles) {
      const output = path.join(temporary, page+'-'+role+'.html');
      const result = JSON.parse(execFileSync(php, ['-n','-d','sys_temp_dir='+temporary,path.join(root,'tests/nexus_inventory_render.php'),root,page,role,output], {env,encoding:'utf8'}));
      assert.equal(result.status, 'PASS'); assert.equal(result.php_warnings, 0);
      const html = fs.readFileSync(output, 'utf8');
      if (page === 'repuestos' && role === 'worker') {
        assert.match(html, /No tienes permisos para acceder a Repuestos/);
      } else if (page === 'inventario') {
        for (const category of ['Fundas','Micas']) {
          for (const id of ['filtroCategoria', ...(role === 'admin' ? ['prodCategoria','editProdCategoria'] : [])]) assert.ok(selectHtml(html,id).includes('value="'+category+'"'));
          assert.ok(html.includes('data-category="'+category+'"'));
          assert.ok(html.includes('id="catCount'+category+'">—'));
        }
      } else if (page === 'repuestos') {
        for (const category of ['Fundas','Micas']) assert.ok(selectHtml(html,'filtroCategoria').includes('value="'+category+'"'));
        assert.equal(html.includes('onclick="abrirNuevoRepuesto()"'), role === 'admin');
      } else {
        assert.ok(html.includes('data-et-admin="'+(role === 'admin' ? '1' : '0')+'"'));
        assert.equal(html.includes('id="et-costo"'), role === 'admin');
        for (const format of ['58','80','a4','a4-40']) {
          assert.ok(selectHtml(html,'et-formato').includes('value="'+format+'"'));
          assert.ok(html.includes('data-et-formato="'+format+'"'));
        }
      }
      report.renders.push({page,role,phpWarnings:0,forbidden:result.forbidden});
    }
  }
  execFileSync(process.execPath,['--check',path.join(root,'assets/js/etiquetas.js')]);
  assert.match(read('pages/inventario.php'), /function imprimirEtiquetas80mm\(\)[^]*?window\.print\(\)/);
  assert.match(read('assets/js/etiquetas.js'), /async function imprimir\(\)[^]*?window\.print\(\)/);
}
function categoryRuntime() {
  const inventory=read('pages/inventario.php'), parts=read('pages/repuestos.php');
  for(const role of roles) {
    const nodes=new Map(), document={getElementById(id){if(!nodes.has(id))nodes.set(id,{value:'',innerHTML:'',textContent:''});return nodes.get(id);}};
    const context={catalogoCompleto:fixture,document}; vm.createContext(context);
    vm.runInContext(['normalizarCategoriaInventario','actualizarConteosCategorias','iconoCategoria'].map(name=>sourceFunction(inventory,name)).join('\n'),context);
    for(const category of ['Fundas','Micas']) assert.equal(context.normalizarCategoriaInventario(category),category);
    assert.equal(context.normalizarCategoriaInventario('Desconocida'),'Otros'); context.actualizarConteosCategorias();
    for(const category of ['Fundas','Micas']) assert.equal(document.getElementById('catCount'+category).textContent,'1 productos');
    if(role!=='worker') {
      const ctx={document,repuestos:fixture,repuestosConfirmados:true,errorCargaRepuestos:false,ES_ADMIN:role==='admin'};vm.createContext(ctx);
      vm.runInContext(sourceFunction(parts,'esc')+'\n'+parts.match(/^const soles =[^\n]+/m)[0]+'\n'+['etiquetaEstado','pintarRepuestos','pintarSelectRepuestos'].map(name=>sourceFunction(parts,name)).join('\n'),ctx);
      for(const category of ['Fundas','Micas']) {
        document.getElementById('filtroCategoria').value=category;ctx.pintarRepuestos();
        const html=document.getElementById('listaRepuestos').innerHTML;
        assert.ok(html.includes(category==='Fundas'?'TST-FUNDA-01':'TST-MICA-01'));
        assert.ok(!html.includes(category==='Fundas'?'TST-MICA-01':'TST-FUNDA-01'));
      }
      ctx.pintarSelectRepuestos();for(const category of ['Fundas','Micas']) assert.ok(document.getElementById('selRepuesto').innerHTML.includes('['+category+']'));
    }
    report.categories.push({role,inventory:true,parts:role==='worker'?'forbidden':true});
  }
  assert.match(parts,/category:\s*document\.getElementById\('nrCategoria'\)\.value/);
  assert.ok(parts.includes("poner('nrCategoria', previo.category)"));
}
async function labelBrowser() {
  // Keep Chromium's profile/cache in RAM; never fill the repository disk with artifacts.
  process.env.TMPDIR=temporary;
  const browser=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
  try { for(const role of roles) {
    const page=await browser.newPage({reducedMotion:'reduce',viewport:{width:1440,height:1000}}),errors=[];
    page.on('pageerror',error=>errors.push(error.message));await page.route('**/*',route=>route.abort());
    const html=fs.readFileSync(path.join(temporary,'etiquetas-'+role+'.html'),'utf8').replace(/<script\b[^>]*>[^]*?<\/script>/gi,'').replace(/<link\b[^>]*>/gi,'');
    await page.setContent(html);
    for(const stylesheet of ['assets/css/nexus-modules.css','assets/css/etiquetas.css']) await page.addStyleTag({content:read(stylesheet)});
    await page.evaluate(data=>{window.__prints=0;window.print=()=>window.__prints++;window.lucide={createIcons(){}};window.fetch=async(_url,options)=>{if(options?.method && options.method!=='GET')throw new Error('Business writes are forbidden');return{ok:true,status:200,json:async()=>({status:'ok',data})};};},fixture);
    for(const library of ['jsbarcode.js','qrcode.js']) await page.addScriptTag({path:path.join(vendor,library)});
    await page.addScriptTag({path:path.join(root,'assets/js/etiquetas.js')});
    await page.waitForFunction(()=>document.querySelectorAll('#et-categoria option').length===4);
    await page.locator('#et-categoria').selectOption('Fundas');assert.equal(await page.locator('#et-productos tr').count(),1);
    await page.locator('#et-productos input[type=checkbox]').check();
    for(const format of ['58','80','a4']) {
      await page.locator('#et-formato').selectOption(format);await page.locator('#et-vista-previa').click();
      await page.waitForFunction(()=>document.querySelectorAll('#et-sheet .et-label').length===1);assert.equal(await page.locator('.et-label-costo').count(),0);
    }
    await page.locator('#et-productos input[type=number]').fill('41');await page.locator('#et-productos input[type=number]').dispatchEvent('change');
    await page.locator('#et-formato').selectOption('a4-40');await page.locator('#et-vista-previa').click();
    await page.waitForFunction(()=>document.querySelectorAll('#et-sheet .et-label').length===41);
    assert.equal(await page.locator('.et-pagina-40').count(),2);
    for(const [index,count] of [40,1].entries()) assert.equal(await page.locator('.et-pagina-40').nth(index).locator('.et-label').count(),count);
    assert.equal(await page.locator('#et-costo').count(),role==='admin'?1:0);
    assert.equal(await page.locator('.et-label-costo').count(),role==='admin'?41:0);
    assert.equal(await page.locator('.et-label-codigo > span:first-child').first().innerText(),'TST-FUNDA-01');
    if(role==='admin') {assert.equal(await page.locator('#et-costo-opcion').isVisible(),true);assert.equal(await page.locator('.et-label-costo').first().innerText(),'3.75');}
    await page.locator('#et-imprimir').click();await page.waitForFunction(()=>window.__prints===1);assert.deepEqual(errors,[]);
    report.labels.push({role,formats:4,pages:[40,1],costVisible:role==='admin',nativePrintCalls:1,jsErrors:0});await page.close();
  }} finally {await browser.close();}
}
(async()=>{
  try {renderAndLint();categoryRuntime();await labelBrowser();report.status='PASS';}
  catch(error){report.status='FAIL';report.error=error.message;process.exitCode=1;}
  finally{fs.writeFileSync(reportPath,JSON.stringify(report,null,2)+'\n');fs.rmSync(temporary,{recursive:true,force:true});}
  console.log(JSON.stringify({...report,report:reportPath}));
})();
