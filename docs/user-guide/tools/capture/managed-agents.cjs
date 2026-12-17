// Screenshots for docs/user-guide/28e-managed-agents.md  ->  images/endpoints/28e-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/managed-agents.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/endpoints/; DEMO_URL points at another copy)
//
// Needs seeds 65 (the Security switches) and 69-z-security-module.php (one Wazuh connection stored for Granite Peak Manufacturing).
// EXAMPLE DATA, NOT A LIVE CONNECTION: the demo has no Wazuh manager, so the agents list can not be shown. READ-ONLY: it presses nothing that saves or queues a job.
const { launch, login, goto, shot, callout, clearCallouts } = require('../lib.cjs');

const G = 'endpoints';
let k = 0;
async function mark(loc) {
  if ((await loc.count()) === 0) throw new Error('element not found: ' + loc);
  const v = 'ma' + (k++);
  await loc.first().evaluate((el, x) => el.setAttribute('data-ug', x), v);
  return `[data-ug="${v}"]`;
}

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');

    // 1: a connected client whose manager does not answer (the demo case)
    await goto(page, '/agent/security_agents.php?client_id=3');
    await callout(page, [{ selector: '#sec-client', n: 1, side: 'tr' }, { selector: await mark(page.locator('a', { hasText: /^Wazuh$/ })), n: 2, side: 'tl' }, { selector: '.alert-danger', n: 3, side: 'tl' }]);
    await shot(page, `${G}/28e-01-managed-agents-unreachable`);
    await clearCallouts(page);

    // 2: a client with no Wazuh connection
    await goto(page, '/agent/security_agents.php');
    const id = await page.evaluate(() => { const o = [...document.querySelectorAll('#sec-client option')].find((x) => x.textContent.trim() === 'Northshore Dental Group'); return o ? o.value : ''; });
    if (!id) throw new Error('client not in the picker');
    await goto(page, `/agent/security_agents.php?client_id=${id}`);
    await callout(page, [{ selector: '.rmmx-empty', n: 1, side: 'tl' }, { selector: await mark(page.locator('a', { hasText: 'Open Wazuh' })), n: 2, side: 'tr' }]);
    await shot(page, `${G}/28e-02-managed-agents-no-connection`);
    await clearCallouts(page);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
