const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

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
    append(...items) { this.children.push(...items); }
    insertRow() {
        const fila = new Elemento();
        this.children.push(fila);
        return fila;
    }
    insertCell() { return this.insertRow(); }
}

(async () => {
    const ids = [
        'filtrosOperativos', 'estadoOperativo', 'resultadoOperativo', 'imprimirOperativo',
        'resumenOperativo', 'ordenesOperativas', 'rangoOperativo',
    ];
    const nodos = Object.fromEntries(ids.map(id => [id, new Elemento()]));
    const form = nodos.filtrosOperativos;
    form.elements = { fecha: { value: '' } };
    const base = {
        status: 'ok', desde: '2026-11-16', hasta: '2026-11-16', total_ordenes: 1,
        estados: { recibido: 1 },
        ordenes: [{
            codigo: 'REP-1', tipo_equipo: 'Laptop', equipo: 'Equipo de prueba',
            estado: 'recibido', tecnico: 'Sin técnico asignado',
            ingreso: '2026-11-16T00:00:00-05:00',
        }],
    };
    let payload = base;
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../assets/js/reportes_operativos.js'), 'utf8'), {
        document: { getElementById: id => nodos[id], createElement: () => new Elemento() },
        Intl, Date, Number, Object, Array, AbortController, URLSearchParams,
        FormData: class {
            constructor() { return new Map([['fecha', '2026-11-16'], ['periodo', 'dia']]); }
        },
        fetch: async () => ({ ok: true, json: async () => payload }),
        window: { print() {} },
    });
    await new Promise(resolve => setImmediate(resolve));
    const consultar = async data => {
        payload = data;
        await form.events.submit({ preventDefault() {} });
    };
    assert.equal(nodos.resultadoOperativo.hidden, false);
    assert.equal(nodos.ordenesOperativas.children[0].children[4].textContent,
        new Intl.DateTimeFormat('es-PE', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/Lima' })
            .format(new Date('2026-11-16T00:00:00-05:00')));
    assert.equal(nodos.resumenOperativo.children.length, 5);
    console.log('OK órdenes, indicadores y fecha de ingreso en Lima');

    await consultar({ ...base, total_ordenes: 0, estados: {}, ordenes: [] });
    assert.equal(nodos.resultadoOperativo.hidden, false);
    assert.match(nodos.estadoOperativo.textContent, /No hay órdenes/);
    assert.match(nodos.ordenesOperativas.children[0].children[0].textContent, /No hay órdenes ingresadas/);
    console.log('OK período sin órdenes');

    for (const invalido of [
        { ...base, ordenes: null }, { ...base, ordenes: [null] }, { ...base, estados: [] },
        { ...base, estados: { recibido: 8 } }, { ...base, total_ordenes: 3 },
    ]) {
        await consultar(invalido);
        assert.equal(nodos.resultadoOperativo.hidden, true);
        assert.equal(nodos.imprimirOperativo.disabled, true);
        assert.match(nodos.estadoOperativo.textContent, /No se pudo cargar/);
    }
    await consultar(base);
    assert.equal(nodos.resultadoOperativo.hidden, false);
    assert.equal(nodos.imprimirOperativo.disabled, false);
    console.log('OK respuestas inválidas y recuperación');
})().catch(error => { console.error(error); process.exitCode = 1; });
