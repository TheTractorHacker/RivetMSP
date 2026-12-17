// Screenshots for docs/user-guide/38d-scan-history.md  ->  images/security-module/38d-01..02-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/scan-history.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/security-module/; DEMO_URL points at another copy)
//
// Needs seed 65 (the Security switches) and 69-z-security-module.php. EXAMPLE DATA, NOT A LIVE CONNECTION: no computer with ClamAV exists in the demo.
// READ-ONLY: it only opens the Scan history page and sets the two filters through the address.
const { launch, login, goto, shot, callout, clearCallouts } = require('../lib.cjs');

let k = 0;
async function mark(loc) {
  if ((await loc.count()) === 0) throw new Error('element not found: ' + loc);
  const v = 'sh' + (k++);
  await loc.first().evaluate((el, x) => el.setAttribute('data-ug', x), v);
  return `[data-ug="${v}"]`;
}
const G = 'security-module';
const C = 'client_id=3';   // Granite Peak Manufacturing

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');

    // 5: the whole history
    await goto(page, `/agent/security_scans.php?${C}`);
    await callout(page, [{ selector: '#sec-client', n: 1, side: 'tr' }, { selector: '#sc_kind', n: 2, side: 'tl' }, { selector: '#sc_state', n: 3, side: 'tl' },
      { selector: await mark(page.locator('tbody tr', { hasText: 'Scheduled' }).locator('td:nth-child(4)')), n: 4, side: 'tr' },
      { selector: await mark(page.locator('tbody tr', { hasText: 'infected' }).locator('td:nth-child(6)')), n: 5, side: 'tr' },
      { selector: await mark(page.locator('tbody tr', { hasText: 'Failed' }).locator('td:nth-child(5)')), n: 6, side: 'tr' }]);
    await shot(page, `${G}/38d-01-scan-history`);
    await clearCallouts(page);

    // 6: filtered to failed scans
    await goto(page, `/agent/security_scans.php?${C}&kind=scan&state=failed`);
    await callout(page, [{ selector: '#sc_kind', n: 1, side: 'tl' }, { selector: '#sc_state', n: 2, side: 'tl' }, { selector: 'tbody tr:first-child td:nth-child(5)', n: 3, side: 'tr' }]);
    await shot(page, `${G}/38d-02-scan-history-filtered`);
    await clearCallouts(page);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
