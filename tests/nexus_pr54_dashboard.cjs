/* PHP real y Chromium; APIs interceptadas con datos ficticios. Sin base de datos. */
const assert = require('node:assert/strict');
const fs = require('node:fs'), path = require('node:path'), http = require('node:http'), os = require('node:os');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const output = process.env.NEXUS_EVIDENCE_DIR || fs.mkdtempSync(path.join(os.tmpdir(), 'pr54-dashboard-'));
fs.mkdirSync(output, {recursive: true});
const roles = ['admin', 'tecnico_vendedor', 'worker'];
const html = new Map();
const php = process.env.NEXUS_PHP_BIN || 'php';
for (const role of roles) {
    const file = path.join(output, role + '.html');
    const result = JSON.parse(execFileSync(php, ['-n', path.join(__dirname, 'nexus_render_role.php'), root, role, file], {encoding: 'utf8', env: {...process.env, NEXUS_TEST_USER_NAME: 'Administrador Demo'}}));
    assert.equal(result.assertions, 'PASS');
    html.set(role, fs.readFileSync(file));
}
const server = http.createServer((req, res) => {
    const url = new URL(req.url, 'http://localhost');
    if (url.pathname === '/index.php') {res.setHeader('Content-Type', 'text/html; charset=utf-8'); return res.end(html.get(url.searchParams.get('role') || 'admin'));}
    const file = path.resolve(root, '.' + url.pathname);
    if (!file.startsWith(root + path.sep) || !['.js', '.css'].includes(path.extname(file)) || !fs.existsSync(file)) {res.writeHead(404); return res.end();}
    res.setHeader('Content-Type', file.endsWith('.css') ? 'text/css' : 'application/javascript'); res.end(fs.readFileSync(file));
});
const dashboard = {status: 'ok', data: {periodo: 'mes', mes: '2026-12', ordenes_totales: 3, productos_alerta: 2, ingresos_reparaciones: 120, costo_repuestos_reparaciones: 40, ganancia_reparaciones: 80, ingresos_ventas: 200, ganancia_ventas: 140, ventas_sin_costo_periodo: 0, ventas_hoy: 200, cantidad_ventas_hoy: 2, total_ventas: 200, server_now: '02/12/2026 11:30:00', fallas_frecuentes: [], equipos_mas_reparados: [], servicios_requeridos: [], repuestos_usados: [], equipos_demorados: [], estados_ordenes: {por_reparar: 1, en_proceso: 1, completadas: 1}, ventas_anuales: Array(12).fill(0)}};
const unified = {status: 'ok', resumen: {total_ventas: 320, total_costos: 100, ganancia_neta: 220, cantidad_operaciones: 3, cantidad_ventas: 3, desglose: {ventas: {cantidad: 2}, reparaciones: {cantidad: 1}}}};
(async () => {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const origin = 'http://127.0.0.1:' + server.address().port;
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
    const checks = [];
    try {
        for (const role of roles) {
            const context = await browser.newContext({viewport: {width: 1440, height: 1000}, reducedMotion: 'reduce'});
            const page = await context.newPage(), errors = [], reportRequests = [];
            let variant = 'unified';
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async route => {
                const url = new URL(route.request().url());
                if (url.pathname.endsWith('/api/reportes.php')) {
                    assert.equal(role, 'admin'); reportRequests.push(url.searchParams);
                    if (variant === '503') return route.fulfill({status: 503, json: {status: 'error'}});
                    if (variant === 'invalid') return route.fulfill({contentType: 'application/json', body: '{'});
                    if (variant === 'missing') return route.fulfill({json: {status: 'ok', resumen: {...unified.resumen, total_costos: null}}});
                    if (variant === 'legacy') return route.fulfill({json: {status: 'ok', resumen: {total_ventas: 40, total_costos: 10, ganancia_neta: 30, cantidad_ventas: 1}}});
                    if (variant === 'zero') return route.fulfill({json: {status: 'ok', resumen: {total_ventas: 0, total_costos: 0, ganancia_neta: 0, cantidad_ventas: 0}}});
                    return route.fulfill({json: unified});
                }
                if (url.pathname.endsWith('/api/dashboard.php')) {assert.equal(role, 'admin'); return route.fulfill({json: dashboard});}
                if (url.pathname.endsWith('/api/notificaciones.php')) return route.fulfill({json: {status: 'ok', data: [], unread_count: 0}});
                if (url.origin === origin) return route.continue();
                const vendor = process.env.NEXUS_VENDOR_DIR || '/tmp/smartcell-nexus-vendor';
                const file = /tailwind/.test(url.href) ? 'tailwind.js' : /lucide/.test(url.href) ? 'lucide.js' : /chart\.js/.test(url.href) ? 'chart.js' : null;
                if (file) return route.fulfill({contentType: 'application/javascript', body: fs.readFileSync(path.join(vendor, file))});
                return route.abort();
            });
            await page.goto(origin + '/index.php?role=' + role, {waitUntil: 'networkidle'});
            assert.equal(await page.locator('#nexusAccess').count(), 1);
            assert.equal(await page.locator('#nexusAccess a[href="pages/pos.php"]').count(), 1);
            assert.equal(await page.locator('#nexusAccess a[href="pages/reparaciones.php"]').count(), role === 'worker' ? 0 : 1);
            assert.equal(await page.locator('#nexusAccess a[href="pages/caja.php"]').count(), role === 'admin' ? 1 : 0);
            for (const width of [1440, 390]) {
                await page.setViewportSize({width, height: width === 390 ? 844 : 1000});
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), role + ' page overflow');
                const positions = await page.evaluate(() => ({access: document.getElementById('nexusAccess').getBoundingClientRect().top, hero: document.getElementById('nexusHero').getBoundingClientRect().top}));
                assert.ok(positions.access < positions.hero, 'Work shortcuts precede decorative hero');
                if (role === 'admin') await page.screenshot({path: path.join(output, 'inicio-' + width + '.jpg'), type: 'jpeg', quality: 80});
            }
            if (role === 'admin') {
                await page.waitForFunction(() => document.getElementById('reporteDiaEstado').dataset.state === 'ready');
                assert.match(await page.locator('#reporteDiaIngresos').innerText(), /320/);
                assert.equal(await page.locator('#reporteDiaCantidad').innerText(), '3');
                assert.equal(await page.locator('#nexusOpsStock').innerText(), '2');
                assert.match(await page.locator('#reporteDiaAlcance').innerText(), /Ventas y reparaciones/);
                assert.equal(reportRequests[0].get('fecha'), await page.locator('#reporteDia').getAttribute('data-date'));
                assert.equal(reportRequests[0].get('periodo'), 'dia');
                assert.equal(reportRequests[0].get('tipo'), 'todos');
                for (variant of ['503', 'invalid', 'missing']) {
                    await page.locator('#reporteDiaActualizar').click();
                    await page.waitForFunction(() => document.getElementById('reporteDiaEstado').dataset.state === 'error');
                    assert.match(await page.locator('#reporteDiaIngresos').innerText(), /320/);
                    assert.match(await page.locator('#reporteDiaEstado').innerText(), /últimas cifras confirmadas/);
                }
                variant = 'legacy'; await page.locator('#reporteDiaActualizar').click();
                await page.waitForFunction(() => document.getElementById('reporteDiaEstado').dataset.state === 'ready');
                assert.equal(await page.locator('#reporteDiaCantidad').innerText(), '1');
                assert.match(await page.locator('#reporteDiaAlcance').innerText(), /no ofrece desglose/);
                variant = 'zero'; await page.locator('#reporteDiaActualizar').click();
                await page.waitForFunction(() => document.getElementById('reporteDiaCantidad').textContent === '0');
                assert.match(await page.locator('#reporteDiaIngresos').innerText(), /0[.,]00/);
                await page.locator('#nexusExplode').click(); assert.equal(await page.locator('#nexusExplode').getAttribute('aria-pressed'), 'true');
                checks.push('Admin: reporte de hoy con contrato actual/unificado, filtros explícitos, errores sin ceros falsos, reintento, datos cero válidos, resumen operativo y teléfono intacto.');
            } else {
                assert.equal(await page.locator('#reporteDia,[id^="nexusOps"],script[src*="dashboard-daily-report"]').count(), 0);
                assert.equal(reportRequests.length, 0);
                checks.push(role + ': accesos permitidos, sin HTML ni solicitudes financieras.');
            }
            assert.deepEqual(errors, []);
            await context.close();
        }
        fs.writeFileSync(path.join(output, 'dashboard.json'), JSON.stringify({status: 'PASS', checks, role_renders: 3, responsive_views: 6, uses_mocked_api: true, database_connections: 0}, null, 2));
        console.log(JSON.stringify({status: 'PASS', checks, output}));
    } finally {await browser.close(); await new Promise(resolve => server.close(resolve));}
})().catch(error => {server.close(); console.error(error); process.exitCode = 1;});
