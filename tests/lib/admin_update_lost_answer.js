// Drives js/admin_update.js with a minimal page: the click on "Yes", then the answer to the update request. Run by tests/msp_update_web_reload.sh.
'use strict';
const fs = require('fs'), vm = require('vm');
const src = fs.readFileSync(process.argv[2], 'utf8');
let fail = 0;
const ok = (name, c) => { console.log((c ? 'ok   ' : 'FAIL ') + name); if (!c) fail = 1; };

function node(attrs) {
    const classes = new Set();
    return {
        attrs: attrs || {}, hidden: true, textContent: '',
        classList: { add: (c) => classes.add(c), remove: (c) => classes.delete(c), contains: (c) => classes.has(c) },
        getAttribute(n) { return n in this.attrs ? this.attrs[n] : null; }, setAttribute(n, v) { this.attrs[n] = v; }, removeAttribute(n) { delete this.attrs[n]; },
        querySelector() { return this.child || (this.child = node()); }, querySelectorAll: () => [], scrollIntoView() {}, focus() {},
    };
}
async function run({ version, stored, answers, toast }) {
    const store = new Map(stored ? [['rivetmsp.update.started', JSON.stringify(stored)]] : []);
    const listeners = {}, asked = [], went = [];
    const page = node({ 'data-upd-last-app': '7', 'data-upd-version': version });
    const panel = node(), box = node();
    const link = node({ href: 'post.php?update&csrf_token=x', 'data-upd-action': 'app' });
    link.classList.add('confirm-link');
    class Element { closest(sel) { return this.match === sel ? this.node : null; } }
    const target = (match, n) => Object.assign(new Element(), { match, node: n });
    const window = {
        sessionStorage: { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, v), removeItem: (k) => store.delete(k) },
        setInterval: () => 1, clearInterval() {}, setTimeout: (f) => { setImmediate(f); return 1; }, addEventListener() {},
        location: { href: 'https://x.test/admin/update.php', assign: (u) => went.push(u) },
        fetch: (url) => { asked.push(url); const a = answers.shift(); return a instanceof Error ? Promise.reject(a) : Promise.resolve(a); },
    };
    const document = {
        readyState: 'complete', addEventListener: (t, f) => { listeners[t] = f; },
        getElementById: (id) => (id === 'upd-progress' ? panel : id === 'upd-result' ? box : null),
        querySelector: (s) => (s === '.upd-page' ? page : s === '#toast-container .toast' ? toast || null : null),
        querySelectorAll: () => [link],
    };
    vm.runInNewContext(src, { window, document, Element, URL, Date, JSON, Promise });
    let stopped = false;
    const click = (t) => listeners.click && listeners.click({ target: t, button: 0, preventDefault() {}, stopImmediatePropagation() { stopped = true; } });
    const press = async () => {
        click(target('a[data-upd-action]', link));
        click(target('#confirmSubmitBtn', node()));
        for (let i = 0; i < 40; i++) await new Promise(setImmediate);
    };
    return { press, asked, went, box, store, stopped: () => stopped };
}

(async () => {
    let p = await run({ version: 'aaa', answers: [{ type: 'opaqueredirect', status: 0 }] });
    await p.press();
    ok('the page sends the update itself and then shows the Update page', p.stopped() && p.asked.length === 1 && p.went.join() === 'update.php');
    ok('... and does not mark the answer as lost', !JSON.parse(p.store.get('rivetmsp.update.started')).lost);

    p = await run({ version: 'aaa', answers: [{ status: 502, ok: false }, { status: 502, ok: false }, new Error('down'), { status: 200, ok: true }] });
    await p.press();
    ok('a lost answer: it asks again until the server answers', p.asked.length === 4 && p.went.join() === 'update.php');
    ok('... and remembers that the answer was lost', JSON.parse(p.store.get('rivetmsp.update.started')).lost === true);

    const stored = { kind: 'app', at: Date.now(), lastId: 7, version: 'aaa', lost: true };
    p = await run({ version: 'bbb', stored, answers: [] });
    ok('after a lost answer a new version counts as finished', p.box.classList.contains('alert-success'));
    p = await run({ version: 'aaa', stored, answers: [] });
    ok('... and the same version as not finished', p.box.classList.contains('alert-danger'));
    process.exit(fail);
})();
