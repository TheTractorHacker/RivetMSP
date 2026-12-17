// Screenshots for docs/user-guide/38b-findings-and-threat-detections.md  ->  images/security-module/38b-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/findings.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/security-module/; DEMO_URL points at another copy)
//
// Needs the Security demo data of seed 65-security-overview.php (findings with a console address). EXAMPLE DATA, NOT A LIVE CONNECTION.
// READ-ONLY: it only opens pages and filters; it presses no Acknowledge, Resolve, Ignore, Reopen or Quarantine button.
const { launch, login, goto, shot, callout, clearCallouts, settle } = require('../lib.cjs');

let k = 0;
async function mark(loc) {
  if ((await loc.count()) === 0) throw new Error('element not found: ' + loc);
  const v = 'fd' + (k++);
  await loc.first().evaluate((el, x) => el.setAttribute('data-ug', x), v);
  return `[data-ug="${v}"]`;
}
const G = 'security-module';
const C = 'client_id=3';   // Granite Peak Manufacturing

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');

    // 1: the Findings tab: filters, severity, tool, status, console link, row buttons
    await goto(page, `/agent/security_findings.php?${C}`);
    await callout(page, [{ selector: '#sf_status', n: 1, side: 'tl' }, { selector: '#sf_min_severity', n: 2, side: 'tl' }, { selector: '#sf_provider', n: 3, side: 'tl' },
      { selector: await mark(page.locator('tbody tr', { hasText: 'CVE-2026-1188' }).locator('a[target=_blank]')), n: 4, side: 'tr' },
      { selector: await mark(page.locator('tbody tr', { hasText: 'CVE-2026-1188' }).getByRole('button', { name: 'Acknowledge' })), n: 5, side: 'tl' }]);
    await shot(page, `${G}/38b-01-findings`, { fullPage: true });
    await clearCallouts(page);

    // 2: Findings filtered to one tool and a status that shows the Reopen button
    await goto(page, `/agent/security_findings.php?${C}&status=resolved`);
    await callout(page, [{ selector: '#sf_status', n: 1, side: 'tl' }, { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Reopen' })), n: 2, side: 'tr' }]);
    await shot(page, `${G}/38b-02-findings-resolved`);
    await clearCallouts(page);

    // 3: Threat detections for a client with Wazuh detections (no Quarantine: it is only offered on ClamAV findings)
    await goto(page, '/agent/security_threats.php?client_id=4');
    await callout(page, [{ selector: '#sf_status', n: 1, side: 'tl' }, { selector: 'tbody tr:first-child td:nth-child(1) .badge, tbody tr:first-child td:nth-child(1) > *', n: 2, side: 'tl' },
      { selector: await mark(page.locator('tbody tr:first-child a[target=_blank]')), n: 3, side: 'tr' }]);
    await shot(page, `${G}/38b-03-threats-wazuh`);
    await clearCallouts(page);

    // 4: Threat detections with a ClamAV detection: Quarantine
    await goto(page, `/agent/security_threats.php?${C}`);
    await callout(page, [{ selector: '#sf_provider', n: 1, side: 'tl' }, { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Quarantine' })), n: 2, side: 'tr' }]);
    await shot(page, `${G}/38b-04-threats-clamav`);
    await clearCallouts(page);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
