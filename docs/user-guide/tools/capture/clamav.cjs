// Screenshots for docs/user-guide/38c-clamav-scans-and-quarantine.md  ->  images/security-module/38c-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/clamav.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/security-module/; DEMO_URL points at another copy)
//
// Needs seed 65 (the Security switches) and 69-z-security-module.php. EXAMPLE DATA, NOT A LIVE CONNECTION: no computer with ClamAV exists in the demo.
// READ-ONLY: it opens the Scan form and the Delete question but never presses Start scan, Check now or a confirm button.
const { launch, login, goto, shot, callout, clearCallouts, settle } = require('../lib.cjs');

let k = 0;
async function mark(loc) {
  if ((await loc.count()) === 0) throw new Error('element not found: ' + loc);
  const v = 'cv' + (k++);
  await loc.first().evaluate((el, x) => el.setAttribute('data-ug', x), v);
  return `[data-ug="${v}"]`;
}
const G = 'security-module';
const C = 'client_id=3';   // Granite Peak Manufacturing

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');

    // 1: the ClamAV tab
    await goto(page, `/agent/security_clamav.php?${C}`);
    await callout(page, [{ selector: '#sec-client', n: 1, side: 'tr' },
      { selector: await mark(page.locator('tr', { hasText: 'WS-GPM-37' }).getByText('Stale')), n: 2, side: 'tr' },
      { selector: await mark(page.locator('tr', { hasText: 'SRV-GPM-DC01' }).getByRole('button', { name: 'Check now' })), n: 3, side: 'tl' },
      { selector: await mark(page.locator('tr', { hasText: 'SRV-GPM-DC01' }).locator('summary')), n: 4, side: 'tr' }]);
    await shot(page, `${G}/38c-01-clamav-tab`);
    await clearCallouts(page);

    // 2: the Scan... form, opened and left empty
    await page.setViewportSize({ width: 1800, height: 900 });   // the form opens to the right of its button and would run off a 1440 px window
    await goto(page, `/agent/security_clamav.php?${C}`);
    const row = page.locator('tr', { hasText: 'SRV-GPM-DC01' });
    await row.locator('summary').click();
    // The product's card (table-responsive) cuts this form off on a short list; lift the clip for the picture only (the page says so).
    await page.evaluate(() => document.querySelectorAll('.table-responsive').forEach((e) => { e.style.overflow = 'visible'; }));
    await settle(page, 300);
    await callout(page, [{ selector: await mark(row.locator('textarea')), n: 1, side: 'tl' },
      { selector: await mark(row.locator('input[name=recursive]')), n: 2, side: 'tl' },
      { selector: await mark(row.getByRole('button', { name: 'Start scan' })), n: 3, side: 'tr' }]);
    await shot(page, `${G}/38c-02-scan-form`);
    await clearCallouts(page);

    await page.setViewportSize({ width: 1440, height: 900 });

    // 3: the Quarantine tab
    await goto(page, `/agent/security_quarantine.php?${C}`);
    await callout(page, [{ selector: '#qs', n: 1, side: 'tl' }, { selector: await mark(page.locator('tbody tr:first-child td:nth-child(5)')), n: 2, side: 'tl' },
      { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Restore' })), n: 3, side: 'tl' },
      { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Not a threat' })), n: 4, side: 'tl' },
      { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Delete' })), n: 5, side: 'tr' }]);
    await shot(page, `${G}/38c-03-quarantine`);
    await clearCallouts(page);

    // 4: the question Delete asks (the answer is never pressed)
    await page.locator('tbody tr:first-child').getByRole('button', { name: 'Delete' }).click();
    await settle(page, 500);
    await shot(page, `${G}/38c-04-delete-question`);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
