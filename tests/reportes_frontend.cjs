const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const codigo = fs.readFileSync(path.join(__dirname, '../assets/js/reportes_comerciales.js'), 'utf8');

class Elemento {
    constructor() {
        this.textContent = '';
        this.children = [];
        this.hidden = true;
        this.disabled = true;
        this.events = {};
    }
    addEventListener(tipo, callback) { this.events[tipo] = callback; }
    replaceChildren() { this.children = []; }
    insertRow() {
        const fila = new Elemento();
        this.children.push(fila);
        return fila;
    }
    insertCell() { return this.insertRow(); }
    append(...items) { this.children.push(...items); }
    setAttribute() {}
}

async function entorno() {
    const ids = [
        'filtrosComerciales', 'estadoComercial', 'resultadoComercial', 'imprimirComercial',
        'graficoComercial', 'rankingComercial', 'rangoComercial', 'ventasComerciales',
        'totalComprobantes', 'totalLineas', 'ajusteDevoluciones',
    ];
    const nodos = Object.fromEntries(ids.map(id => [id, new Elemento()]));
    const form = nodos.filtrosComerciales;
    form.elements = { fecha: { value: '' } };
    const respuestas = [];
    let payload = {
        status: 'ok', desde: '2026-11-12', hasta: '2026-11-12', ventas: 1,
        total_comprobantes: '10.00', total_lineas: '10.00', ajuste_devoluciones: '0.00',
        productos: [{ producto: 'Producto de prueba', cantidad: '1', importe: '10.00' }],
    };
    class FechaFija extends Intl.DateTimeFormat {
        formatToParts(fecha) {
            // En UTC ya es 13; en Lima todavía es 12 de noviembre.
            return super.formatToParts(fecha ?? new Date('2026-11-13T02:00:00Z'));
        }
    }
    vm.runInNewContext(codigo, {
        document: { getElementById: id => nodos[id], createElement: () => new Elemento() },
        Intl: { NumberFormat: Intl.NumberFormat, DateTimeFormat: FechaFija },
        Date, Number, Array, Math, AbortController, URLSearchParams,
        FormData: class {
            constructor() { return new Map([['periodo', 'dia'], ['fecha', form.elements.fecha.value]]); }
        },
        fetch: async () => {
            const actual = respuestas.length ? respuestas.shift() : payload;
            return { ok: true, json: async () => actual };
        },
        window: { print() {} },
    });
    await new Promise(resolve => setImmediate(resolve));
    return {
        nodos,
        async consultar(data) {
            payload = data;
            await form.events.submit({ preventDefault() {} });
        },
        actual: () => payload,
    };
}

(async () => {
    const app = await entorno();
    const n = app.nodos;
    const formato = new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium', timeZone: 'America/Lima' });
    const dia = valor => new Date(valor + 'T12:00:00-05:00');
    assert.equal(n.filtrosComerciales.elements.fecha.value, '2026-11-12');
    assert.equal(n.rangoComercial.textContent, formato.format(dia('2026-11-12')));
    assert.equal(n.rankingComercial.children.length, 1);
    assert.equal(n.resultadoComercial.hidden, false);
    assert.equal(n.imprimirComercial.disabled, false);
    console.log('OK fecha inicial y día de Lima, independientemente de la zona del equipo');

    const base = app.actual();
    await app.consultar({ ...base, desde: '2026-12-28', hasta: '2027-01-03' });
    assert.equal(n.rangoComercial.textContent, formato.formatRange(dia('2026-12-28'), dia('2027-01-03')));
    console.log('OK semana que cambia de mes y año');

    await app.consultar({ ...base, productos: [] });
    assert.equal(n.resultadoComercial.hidden, false);
    assert.equal(n.graficoComercial.children.length, 0);
    assert.match(n.estadoComercial.textContent, /No hay productos/);
    assert.match(n.rankingComercial.children[0].children[0].textContent, /No hay unidades/);
    console.log('OK arreglo vacío con mensaje y resultado visible');

    for (const productos of [undefined, null, {}, 'error', [null], [{}], [
        { producto: 'Producto', cantidad: null, importe: '10.00' },
    ]]) {
        await app.consultar({ ...base, productos });
        assert.match(n.estadoComercial.textContent, /formato inválido/);
        assert.equal(n.resultadoComercial.hidden, true);
        assert.equal(n.imprimirComercial.disabled, true);
    }
    console.log('OK productos ausentes, inválidos y filas incompletas sin pantalla en blanco');

    await app.consultar(base);
    assert.equal(n.resultadoComercial.hidden, false);
    assert.equal(n.estadoComercial.textContent, '');
    assert.equal(n.graficoComercial.children.length, 1);
    console.log('OK recuperación al recibir una respuesta válida');
})().catch(error => { console.error(error); process.exitCode = 1; });
