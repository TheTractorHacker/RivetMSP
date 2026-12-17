// Screenshots for docs/user-guide/28d-wazuh-and-security-connections.md  ->  images/endpoints/28d-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/wazuh.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/endpoints/; DEMO_URL points at another copy)
//
// Needs seeds 65 (the Security switches), 65-security-overview.php and 69-z-security-module.php (one Wazuh connection stored for Granite Peak Manufacturing).
// EXAMPLE DATA, NOT A LIVE CONNECTION: there is no Wazuh manager in the demo. READ-ONLY: it opens pages and presses nothing that saves, tests or removes.
const { launch, login, goto, shot, callout, clearCallouts, settle } = require('../lib.cjs');

const G = 'endpoints';
let k = 0;
/** callout() takes CSS selectors only, so elements found by text are tagged first. */
async function mark(loc) {
  if ((await loc.count()) === 0) throw new Error('element not found: ' + loc);
  const v = 'wz' + (k++);
  await loc.first().evaluate((el, x) => el.setAttribute('data-ug', x), v);
  return `[data-ug="${v}"]`;
}
async function byClient(page, name) {
  const id = await page.evaluate((n) => { const o = [...document.querySelectorAll('#sec-client option')].find((x) => x.textContent.trim() === n); return o ? o.value : ''; }, name);
  if (!id) throw new Error('client not in the picker: ' + name);
  return id;
}

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');

    // 1: the connection form (administrators only)
    await goto(page, '/admin/settings_security_connections.php?client_id=3');
    await callout(page, [
      { selector: '#sec_f_manager_url', n: 1, side: 'tl' }, { selector: '#sec_f_api_password', n: 2, side: 'tl' }, { selector: '#sec_f_ca_pem', n: 3, side: 'tl' },
      { selector: '#sec_f_allowed_networks', n: 4, side: 'tr' }, { selector: await mark(page.locator('button', { hasText: 'Test connection' })), n: 5, side: 'tr' },
      { selector: await mark(page.locator('button', { hasText: 'Remove connection' })), n: 6, side: 'tr' }]);
    await shot(page, `${G}/28d-01-security-connections`, { fullPage: true });
    await clearCallouts(page);

    // 2: the read-only Wazuh tab of a connected client
    await goto(page, '/agent/security_wazuh.php?client_id=3');
    await callout(page, [{ selector: '#sec-client', n: 1, side: 'tr' }, { selector: 'dl.row', n: 2, side: 'tl' }, { selector: await mark(page.locator('a', { hasText: 'Edit in Administration' })), n: 3, side: 'tr' }]);
    await shot(page, `${G}/28d-02-wazuh-tab`);
    await clearCallouts(page);

    // 3: a client with no connection
    await goto(page, '/agent/security_wazuh.php');
    const none = await byClient(page, 'Northshore Dental Group');
    await goto(page, `/agent/security_wazuh.php?client_id=${none}`);
    await callout(page, [{ selector: '.rmmx-empty', n: 1, side: 'tl' }, { selector: await mark(page.locator('a', { hasText: 'Set up in Administration' })), n: 2, side: 'tr' }]);
    await shot(page, `${G}/28d-03-wazuh-not-connected`);
    await clearCallouts(page);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
