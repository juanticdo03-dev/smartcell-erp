/* Focused PR54 checks: real PHP router on loopback and actual Ubicaciones handlers.
 * No database is loaded. Browser APIs are intercepted with synthetic records. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const net = require('node:net');
const http = require('node:http');
const {spawn, execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const php = process.env.NEXUS_PHP_BIN || '/tmp/smartcell-php-shared/php8.4';
const output = process.env.PR54_EVIDENCE_DIR || '/workspace/smartcell-evidencias/cierre-pr54';
const vendor = process.env.NEXUS_VENDOR_DIR || '/tmp/smartcell-nexus-vendor';
const temporary = fs.mkdtempSync(path.join(os.tmpdir(), 'nexus-pr54-guards-'));
const phpEnv = {PATH:process.env.PATH, LD_LIBRARY_PATH:'/tmp/smartcell-php-shared'};
const children = [];
fs.mkdirSync(output, {recursive:true});
async function freePort() {
  const socket = net.createServer();
  await new Promise(resolve => socket.listen(0, '127.0.0.1', resolve));
  const port = socket.address().port;
  await new Promise(resolve => socket.close(resolve));
  return port;
}
async function startServer(directory, router, env) {
  const port = await freePort();
  const args = ['-n', '-d', 'display_errors=0', '-S', '127.0.0.1:'+port, '-t', directory];
  if(router) args.push(router);
  const child = spawn(php, args, {env:{...phpEnv,...env},stdio:'ignore'});
  children.push(child);
  const base = 'http://127.0.0.1:'+port;
  for(let attempt=0; attempt<80; attempt++) {
    if(child.exitCode !== null) throw new Error('PHP test server exited');
    try {await fetch(base+'/public.php'); return base;} catch {}
    await new Promise(resolve => setTimeout(resolve,25));
  }
  throw new Error('PHP test server did not start');
}
async function routerChecks() {
  const web = path.join(temporary,'www');
  fs.mkdirSync(path.join(web,'tests'),{recursive:true});
  fs.mkdirSync(path.join(web,'nested'));
  const router = path.join(web,'tests','nexus_inventory_router.php');
  fs.copyFileSync(path.join(root,'tests/nexus_inventory_router.php'),router);
  fs.writeFileSync(path.join(web,'public.php'),'<?php echo "PUBLIC_SANDBOX_OK";');
  for(const file of ['__nexus_test_probe.php','__NEXUS_TEST_probe.php','__nexus_test_session_extra.php','nested/__nexus_test_probe.php']) {
    fs.writeFileSync(path.join(web,file),'<?php echo "RESERVED_EXECUTED";');
  }
  const env = {SMARTCELL_NEXUS_TEST_FIXTURE:'isolated',DB_LOCAL_HOST:'127.0.0.1',DB_LOCAL_NAME:'smartcell_test_nexus_e1_guard_only',DB_LOCAL_PORT:'65431',DB_LOCAL_USER:'synthetic',DB_LOCAL_PASS:'',SMARTCELL_TEST_DB:'smartcell_test_nexus_e1_guard_only'};
  const token = 'a'.repeat(64); // Synthetic guard token; never establishes a session.
  const config = path.join(temporary,'private-config.json');
  fs.writeFileSync(config,JSON.stringify({env,auth_token:token,fixtures:{user_ids:{}}}),{mode:0o600});
  const disabled = await startServer(web,router,{...env,SMARTCELL_NEXUS_TEST_FIXTURE:'',SMARTCELL_NEXUS_TEST_CONFIG:config});
  const enabled = await startServer(web,router,{...env,SMARTCELL_NEXUS_TEST_CONFIG:config});
  const direct = await startServer(web,null,{});
  const checks=[];
  async function check(base,url,status,options={}) {
    // http.request preserves the supplied Host; fetch may replace it with the URL host.
    const response=await new Promise((resolve,reject)=>{
      const request=http.request(base+url,options,res=>{
        let body='';res.setEncoding('utf8');res.on('data',chunk=>body+=chunk);
        res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,body}));
      });
      request.on('error',reject);request.end();
    });
    const body=response.body;
    assert.equal(response.status,status,url);
    assert.ok(!body.includes('RESERVED_EXECUTED'),'Reserved namespace must never execute physical files');
    assert.equal(response.headers['set-cookie']??null,null,'Guard checks must not create sessions');
    checks.push({route:url,status,scenario:base===disabled?'no opt-in':base===direct?'direct file':'explicit isolated sandbox'});
    return body;
  }
  for(const route of ['/__nexus_test_session?role=admin','/__nexus_test_probe.php','/nested/__nexus_test_probe.php','/tests/nexus_inventory_router.php']) await check(disabled,route,404);
  for(const route of ['/__nexus_test_probe.php','/__NEXUS_TEST_probe.php','/__nexus_test_session_extra.php','/nested/__nexus_test_probe.php','/%5f%5fnexus_test_probe.php','/tests/nexus_inventory_router.php']) await check(enabled,route,404);
  await check(direct,'/tests/nexus_inventory_router.php',404);
  await check(enabled,'/__nexus_test_session?role=admin',403);
  await check(enabled,'/__nexus_test_session?role=admin',405,{method:'POST',headers:{'X-Nexus-Test-Token':token}});
  await check(enabled,'/__nexus_test_session?role=invalid',422,{headers:{'X-Nexus-Test-Token':token}});
  const missingFixture=await check(enabled,'/__nexus_test_session?role=admin',503,{headers:{'X-Nexus-Test-Token':token}});
  assert.match(missingFixture,/fixture/,'Guard must stop before any DB include');
  await check(enabled,'/__nexus_test_session',404,{headers:{Host:'example.invalid'}});
  await check(enabled,'/__nexus_test_session',404,{headers:{Host:'127.0.0.1.example.invalid'}});
  await check(enabled,'/__nexus_test_session',403,{headers:{Host:'localhost:'+new URL(enabled).port}});
  assert.equal(await check(enabled,'/public.php',200),'PUBLIC_SANDBOX_OK');
  const cli=JSON.parse(execFileSync(php,['-n',router],{env:phpEnv,encoding:'utf8'}));
  assert.equal(cli.status,'error');assert.equal(cli.message,'No disponible.');
  const apache=fs.readFileSync(path.join(root,'.htaccess'),'utf8'), testsApache=fs.readFileSync(path.join(root,'tests/.htaccess'),'utf8');
  assert.match(apache,/RewriteRule\s+\(\^\|\/\)__nexus_test\s+\[F,L,NC\]/);
  assert.match(apache,/FilesMatch[^\n]*nexus_inventory_router[^\n]*__nexus_test/);
  for(const source of [apache,testsApache]) {assert.match(source,/Require all denied/);assert.match(source,/Deny from all/);}
  return {status:'PASS',checks,cli_rejected:true,database:'Not loaded; fake fixture IDs are absent',apache:{status:'SOURCE_CHECK_ONLY',note:'Apache is unavailable here; deny/rewrite directives inspected, PHP does not interpret .htaccess'}};
}
async function locationChecks() {
  const htmlFile=path.join(temporary,'ubicaciones-admin.html');
  const render=JSON.parse(execFileSync(php,['-n',path.join(root,'tests/nexus_inventory_render.php'),root,'ubicaciones','admin',htmlFile],{env:phpEnv,encoding:'utf8'}));
  assert.equal(render.status,'PASS');assert.equal(render.php_warnings,0);
  const rows=[{id:71,name:'Almacén sintético',address:'Dirección de prueba',reference:'Referencia de prueba',contact_name:'Contacto de prueba',contact_phone:'000000000',contact_email:'qa@example.invalid',is_active:0},{id:72,name:'Taller sintético',address:'Otra dirección',reference:'Otra referencia',contact_name:'Otro contacto',contact_phone:'111111111',contact_email:'taller@example.invalid',is_active:'1'}];
  const browser=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
  const page=await browser.newPage(), writes=[], errors=[];
  page.on('pageerror',error=>errors.push(error.message));
  const origin='http://127.0.0.1:11954';
  await page.route('**/*',async route=>{
    const request=route.request(),url=new URL(request.url());
    if(url.origin===origin) {
      if(url.pathname==='/pages/ubicaciones.php') return route.fulfill({contentType:'text/html',body:fs.readFileSync(htmlFile)});
      if(url.pathname==='/api/locations.php') {
        if(request.method()!=='GET') writes.push({method:request.method(),body:JSON.parse(request.postData())});
        return route.fulfill({json:{status:'ok',data:rows,message:'Cambio sintético guardado'}});
      }
      if(url.pathname==='/api/notificaciones.php')return route.fulfill({json:{status:'ok',data:[],unread_count:0}});
      const file=path.resolve(root,'.'+url.pathname);
      if(file.startsWith(root+'/assets/')&&fs.existsSync(file))return route.fulfill({contentType:file.endsWith('.css')?'text/css':'application/javascript',body:fs.readFileSync(file)});
    }
    const library=[[/cdn\.tailwindcss\.com/,'tailwind.js'],[/unpkg\.com\/lucide/,'lucide.js'],[/sweetalert2/,'sweetalert2.js']].find(([pattern])=>pattern.test(url.href));
    if(library)return route.fulfill({contentType:'application/javascript',body:fs.readFileSync(path.join(vendor,library[1]))});
    if(url.hostname==='fonts.googleapis.com')return route.fulfill({contentType:'text/css',body:''});
    throw new Error('Unexpected browser resource: '+url.pathname);
  });
  try {
    await page.goto(origin+'/pages/ubicaciones.php',{waitUntil:'networkidle'});
    for(const [row,state] of [[rows[0],'0'],[rows[1],'1']]) {
      await page.locator('#filtroEstadoUb').selectOption(state);
      await page.getByRole('button',{name:'Editar',exact:true}).click();
      await page.locator('#ubNombre').fill(row.name+' editado');
      const response=page.waitForResponse(res=>res.url().endsWith('/api/locations.php')&&res.request().method()==='PUT');
      await page.locator('#formUbicacion button[type=submit]').click();await response;
      assert.deepEqual(writes.at(-1),{method:'PUT',body:{name:row.name+' editado',address:row.address,reference:row.reference,contact_name:row.contact_name,contact_phone:row.contact_phone,contact_email:row.contact_email,id:row.id,is_active:Number(row.is_active)}});
      await page.waitForFunction(()=>document.getElementById('modalUbicacion').classList.contains('hidden'));
      await page.evaluate(()=>Swal.close());
      await page.waitForFunction(()=>ubicacionesCargadas);
    }
    await page.evaluate(()=>abrirModalUbicacion(71));
    await page.locator('#ubNombre').fill('Edición pendiente');
    await page.evaluate(()=>abrirModalUbicacion(999));
    assert.equal(await page.locator('#ubId').inputValue(),'71');
    assert.equal(await page.locator('#ubNombre').inputValue(),'Edición pendiente');
    await page.evaluate(()=>Swal.close());
    const rejected=[];
    for(const scenario of ['missing snapshot','not loaded','undefined state','null state','invalid state']) {
      const before=writes.length;
      await page.evaluate(({scenario,row})=>{
        ubicacionesCargadas=scenario!=='not loaded';
        ubicaciones=scenario==='missing snapshot'?[]:[{...row}];
        if(scenario==='undefined state')delete ubicaciones[0].is_active;
        if(scenario==='null state')ubicaciones[0].is_active=null;
        if(scenario==='invalid state')ubicaciones[0].is_active=2;
        document.getElementById('formUbicacion').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));
      },{scenario,row:rows[0]});
      await page.waitForFunction(()=>document.querySelector('.swal2-title')?.textContent==='Actualiza el directorio');
      assert.equal(writes.length,before,scenario+': must not POST or PUT defaults');
      rejected.push(scenario);await page.evaluate(()=>Swal.close());
    }
    assert.deepEqual(errors,[]);
    return {status:'PASS',php_render:render.status,payloads:writes,blocked_edits:rejected,unknown_id_preserves_open_form:true,database:'Not loaded; all browser APIs intercepted'};
  } finally {await browser.close();}
}
(async()=>{
  const report={router:await routerChecks(),ubicaciones:await locationChecks()};
  fs.writeFileSync(path.join(output,'roles-router-ubicaciones.json'),JSON.stringify(report,null,2));
  console.log(JSON.stringify({status:'PASS',router_checks:report.router.checks.length,complete_put_payloads:report.ubicaciones.payloads.length,blocked_edits:report.ubicaciones.blocked_edits.length,output}));
})().catch(error=>{console.error(error);process.exitCode=1;fs.writeFileSync(path.join(output,'roles-router-ubicaciones.json'),JSON.stringify({status:'FAIL',error:error.message},null,2));}).finally(async()=>{
  for(const child of children){child.kill();await new Promise(resolve=>child.once('exit',resolve));}
  fs.rmSync(temporary,{recursive:true,force:true});
});
