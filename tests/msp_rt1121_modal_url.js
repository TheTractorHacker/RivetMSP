// Red team 2026-11-21 section 2 (CHAIN / MSP-DS-1 regression): a modal trigger pointing at /uploads/ or any non-modals path is refused by js/ajax_modal.js and nothing is fetched.
// Run: node tests/msp_rt1121_modal_url.js
const fs = require('fs'), vm = require('vm'), path = require('path');
const code = fs.readFileSync(path.join(__dirname, '..', 'js', 'ajax_modal.js'), 'utf8');
let fail = 0;
const ok = (c, l) => { if (!c) { fail++; } console.log((c ? '  ok   ' : '  FAIL ') + l); };
const fetched = [];
const host = { appendChild() {} };
const doc = { addEventListener() {}, querySelector: () => host, body: host, getElementById: () => null,
  createElement: () => ({ remove() {}, setAttribute() {}, attributes: [], id: '', className: '', innerHTML: '' }) };
const win = { location: { href: 'https://msp.example/agent/clients.php', origin: 'https://msp.example' }, CSP_NONCE: 'N' };
const ctx = vm.createContext({ window: win, document: doc, URL, console: { warn() {}, error() {}, log() {} }, Date, Promise, Array,
  RivetDialog: { alert() {} }, fetch: (u) => { fetched.push(u); return new Promise(() => {}); }, bootstrap: {} });
vm.runInContext(code, ctx);
const refused = [
  '/uploads/clients/7/abcdef0123.json', '/uploads/tickets/1/x.php', 'uploads/clients/7/x.json', '../uploads/x.json', '/agent/modals/../../uploads/x.json',
  '/agent/post.php?delete_client=2', '/agent/ajax.php?x=1', '/agent/clients.php', '/client/post.php?create_stripe_checkout', '/api/v1/clients', '/guest/guest_post.php',
  '/agent/modals/client/x.json', '/agent/modals/client/x.php.txt', '/agent/modalsx/a.php', '/modals/../agent/post.php', 'https://evil.example/agent/modals/a/b.php',
  '//evil.example/agent/modals/a/b.php', 'javascript:alert(1)', 'data:application/json,{}', '/agent/modals/a/b.php/../../../uploads/c.json', '/agent/modals/a%2fb.php',
];
for (const u of refused) {
  let err = null;
  win.openAjaxModal(u, 'md', { onError: (e) => { err = e; } });
  ok(win.isAllowedModalUrl(u) === false && err !== null, 'refused: ' + u);
}
ok(fetched.length === 0, 'no request was made for any refused trigger URL');
for (const u of ['/agent/modals/client/client_add.php', 'modals/ticket/ticket_add.php?client_id=1', '/admin/modals/api/api_key_edit.php?id=2']) { ok(win.isAllowedModalUrl(u) === true, 'still allowed: ' + u); }
process.exit(fail ? 1 : 0);
