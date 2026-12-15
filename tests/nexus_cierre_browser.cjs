/* Pruebas aisladas: PHP renderiza roles; se interceptan todas las APIs con respuestas sintéticas. */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),os=require('node:os'),http=require('node:http'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..'),output=process.env.NEXUS_EVIDENCE_DIR||fs.mkdtempSync(path.join(os.tmpdir(),'smartcell-nexus-qa-'));
fs.mkdirSync(output,{recursive:true});
const roles=['admin','tecnico_vendedor','worker'],rendered=new Map(),checks=[];
const php=process.env.NEXUS_PHP_BIN||'php';
for(const role of roles){
 const file=path.join(output,role+'.html');
 const report=JSON.parse(execFileSync(php,['-n',path.join(__dirname,'nexus_render_role.php'),root,role,file],{encoding:'utf8'}));
 assert.equal(report.php_warnings,0);rendered.set(role,fs.readFileSync(file));
}
function sample(params){
 const periodo=params.get('periodo')||'mes',factor={hoy:1,ayer:2,antier:3,mes:4}[periodo];
 return {status:'ok',data:{periodo,mes:params.get('mes')||'2026-11',ordenes_totales:3,productos_alerta:1,ingresos_reparaciones:100*factor,costo_repuestos_reparaciones:40*factor,ganancia_reparaciones:60*factor,ingresos_ventas:200*factor,ganancia_ventas:50*factor,ventas_sin_costo_periodo:0,ventas_hoy:25,cantidad_ventas_hoy:1,total_ventas:800,server_now:'23/11/2026 14:00:00',fallas_frecuentes:[],equipos_mas_reparados:[],servicios_requeridos:[],repuestos_usados:[],equipos_demorados:[],estados_ordenes:{por_reparar:1,en_proceso:1,completadas:1},ventas_anuales:Array(12).fill(0)}};
}
const server=http.createServer((req,res)=>{
 const u=new URL(req.url,'http://localhost');
 if(u.pathname==='/index.php'||u.pathname==='/'){
  const html=rendered.get(u.searchParams.get('role')||'admin');if(!html){res.writeHead(404);return res.end();}
  res.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});return res.end(html);
 }
 const file=path.resolve(root,'.'+decodeURIComponent(u.pathname));
 if(!file.startsWith(root+path.sep)||!/^\.(?:js|css)$/.test(path.extname(file))||!fs.existsSync(file)){res.writeHead(404);return res.end();}
 res.writeHead(200,{'Content-Type':file.endsWith('.css')?'text/css':'application/javascript'});res.end(fs.readFileSync(file));
});
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const base='http://127.0.0.1:'+server.address().port;
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
 try{
  for(const role of roles){
   const context=await browser.newContext({viewport:{width:1440,height:1000}}),page=await context.newPage(),errors=[],requests=[];
   let simulateFailure=false,simulateRace=false;
   page.on('pageerror',error=>errors.push(error.message));
   const vendor=process.env.NEXUS_VENDOR_DIR;
   if(vendor){
    for(const [pattern,name] of [['https://cdn.tailwindcss.com/**','tailwind.js'],['https://unpkg.com/lucide@latest','lucide.js'],['https://cdn.jsdelivr.net/npm/chart.js','chart.js']]){
     await page.route(pattern,route=>route.fulfill({contentType:'application/javascript',body:fs.readFileSync(path.join(vendor,name))}));
    }
   }
   await page.route('**/api/**',async route=>{
    const req=route.request(),url=new URL(req.url());requests.push({path:url.pathname,search:url.search,method:req.method()});
    if(url.pathname.endsWith('/api/dashboard.php')){
     assert.equal(role,'admin','El no administrador no debe consultar finanzas');
     if(simulateFailure)return route.fulfill({status:500,json:{status:'error',message:'Fallo controlado de prueba'}});
     if(simulateRace&&url.searchParams.get('periodo')==='hoy')await new Promise(resolve=>setTimeout(resolve,220));
     return route.fulfill({json:sample(url.searchParams)});
    }
    if(url.pathname.endsWith('/api/notificaciones.php'))return route.fulfill({json:{status:'ok',data:[],unread_count:0}});
    if(url.pathname.endsWith('/api/reportes.php')){
     assert.equal(role,'admin','El reporte diario no debe consultarse sin permiso');
     return route.fulfill({json:{status:'ok',resumen:{total_ventas:100,total_costos:40,ganancia_neta:60,cantidad_ventas:1}}});
    }
    if(url.pathname.endsWith('/api/auth.php'))return route.fulfill({json:{status:'ok'}});
    throw new Error('API inesperada: '+url.pathname);
   });
   await page.goto(base+'/index.php?role='+role,{waitUntil:'networkidle'});
   await page.waitForFunction(()=>document.querySelector('#nexusExplode svg'));
   assert.equal(await page.locator('.nx-phone-layer').count(),6);
   for(const href of ['pages/garantias.php','pages/catalogo_equipos.php'])assert.ok(await page.locator('a[href="'+href+'"]').count());
   assert.equal(await page.locator('a[href="pages/repuestos.php"]').count()>0,role!=='worker');
   assert.equal(await page.locator('a[href="pages/reparaciones.php"]').count()>0,role!=='worker');
   await page.locator('#nexusExplode').focus();await page.keyboard.press('Enter');assert.equal(await page.locator('#nexusExplode').getAttribute('aria-pressed'),'true');
   await page.keyboard.press('Space');assert.equal(await page.locator('#nexusExplode').getAttribute('aria-pressed'),'false');
   if(role==='admin'){
    await page.waitForFunction(()=>document.getElementById('estadoMetricas').textContent.includes('Información actualizada'));
    assert.match(await page.locator('#cifraDestacadaValor').innerText(),/440[.,]00/);
    assert.match(await page.locator('#finGananciaReparaciones').innerText(),/240[.,]00/);
    assert.match(await page.locator('#finGananciaVentas').innerText(),/200[.,]00/);
    assert.equal(await page.evaluate(()=>!!Chart.getChart(document.getElementById('chartDonaOrdenes'))&&!!Chart.getChart(document.getElementById('chartVentasMensuales'))),true);
    const count=requests.filter(r=>r.path.endsWith('dashboard.php')).length;
    await page.locator('[data-cat="reparaciones"]').click();assert.match(await page.locator('#cifraDestacadaValor').innerText(),/400[.,]00/);
    assert.equal(requests.filter(r=>r.path.endsWith('dashboard.php')).length,count);
    await page.locator('[data-cat="ganancia"]').click();
    for(const [periodo,label,value] of [['hoy','Hoy',110],['ayer','Ayer',220],['antier','Antier',330]]){
     await page.locator('[data-time="'+periodo+'"]').click();
     await page.waitForFunction(label=>document.getElementById('textoPeriodoActivo').textContent===label,label);
     assert.match(await page.locator('#cifraDestacadaValor').innerText(),new RegExp(value+'[.,]00'));
    }
    await page.locator('#filtroMesDashboard').fill('2026-08');await page.locator('#filtroMesDashboard').dispatchEvent('change');
    await page.waitForFunction(()=>document.getElementById('textoPeriodoActivo').textContent==='2026-08');
    assert.ok(requests.some(r=>new URLSearchParams(r.search).get('mes')==='2026-08'));
    simulateRace=true;
    await page.evaluate(()=>{cambiarPeriodo('hoy');cambiarPeriodo('ayer')});
    await page.waitForFunction(()=>document.getElementById('textoPeriodoActivo').textContent==='Ayer');await page.waitForTimeout(280);
    assert.match(await page.locator('#cifraDestacadaValor').innerText(),/220[.,]00/);
    simulateRace=false;simulateFailure=true;
    await page.locator('#actualizarDashboard').click();await page.waitForFunction(()=>!document.getElementById('alertaErrorDashboard').classList.contains('hidden'));
    assert.match(await page.locator('#cifraDestacadaValor').innerText(),/220[.,]00/);
    simulateFailure=false;await page.getByRole('button',{name:'Reintentar',exact:true}).click();
    await page.waitForFunction(()=>document.getElementById('alertaErrorDashboard').classList.contains('hidden'));
    checks.push('Admin: métricas existentes, cuatro períodos, categorías locales, gráficos reales, respuesta tardía descartada y recuperación de error.');
   }else{
    assert.equal(await page.locator('#resumenFinanciero,#finIngresosVentas,#cifraDestacadaValor,#actualizarDashboard').count(),0);
    assert.equal(await page.locator('script[src*="chart.js"],script[src*="dashboard-finance.js"]').count(),0);
    assert.equal(requests.filter(r=>r.path.endsWith('dashboard.php')).length,0);
    assert.ok((await page.locator('#nexusUserRole').innerText()).includes(role==='worker'?'Trabajador':'Técnico / vendedor'));
    checks.push(role+': HTML sin finanzas, sin consulta administrativa y navegación correcta.');
   }
   // Los bloques opcionales pueden no existir porque PHP no los entregó para el rol.
   await page.evaluate(()=>{
    document.dispatchEvent(new CustomEvent('smartcell:dashboard-data',{detail:{}}));
    document.dispatchEvent(new CustomEvent('smartcell:dashboard-state',{detail:'error'}));
   });
   for(const width of [1440,390]){
    await page.setViewportSize({width,height:width===390?844:1000});await page.waitForTimeout(600);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,'Sin desborde horizontal '+role+' '+width);
    await page.screenshot({path:path.join(output,'nexus-'+role+'-'+width+'.png'),fullPage:true});
   }
   assert.ok(requests.every(r=>r.method==='GET'),'Sin escrituras en las pruebas de navegación');
   assert.deepEqual(errors,[]);
   await context.close();
  }
  checks.push('Teléfono por teclado, eventos sin bloques opcionales, tres roles a 1440/390 px, sin errores JavaScript ni operaciones de negocio.');
  fs.writeFileSync(path.join(output,'report.json'),JSON.stringify({checks,source:'Pruebas aisladas con PHP real y APIs interceptadas; no se contactó base de datos ni producción.',output},null,2));
  console.log(JSON.stringify({status:'PASS',checks,output}));
 }finally{await browser.close();await new Promise(resolve=>server.close(resolve));}
})().catch(error=>{console.error(error);process.exitCode=1;server.close();});
