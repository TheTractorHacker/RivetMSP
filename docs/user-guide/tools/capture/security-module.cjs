// Screenshots for docs/user-guide/38-security-module.md  ->  images/security-module/38-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/security-module.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/security-module/; DEMO_URL points at another copy)
//
// Needs seed 65 (the five Security switches are turned on there), 65-security-overview.php and 69-z-security-module.php. EXAMPLE DATA, NOT A LIVE CONNECTION: no Wazuh
// manager or ClamAV exists in the demo. READ-ONLY: it only opens pages and presses nothing that saves or queues a job.
const { launch, login, goto, shot, callout, clearCallouts, settle } = require('../lib.cjs');

// callout() takes CSS selectors only, so elements found by text or by row are tagged first.
let k = 0;
async function mark(loc) {
  if ((await loc.count()) === 0) throw new Error('element not found: ' + loc);
  const v = 'sm' + (k++);
  await loc.first().evaluate((el, x) => el.setAttribute('data-ug', x), v);
  return `[data-ug="${v}"]`;
}
const G = 'security-module';
const C = 'client_id=3';   // Granite Peak Manufacturing

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');

    // 1: the five switches
    await goto(page, '/admin/settings_endpoint_agent.php');
    await page.click('[data-ea-tab="secmodule"]');
    await settle(page, 500);
    await callout(page, [
      { selector: '#ea_sw_security_config', n: 1, side: 'tl' }, { selector: '#ea_sw_security_providers', n: 2, side: 'tl' }, { selector: '#ea_sw_wazuh', n: 3, side: 'tl' },
      { selector: '#ea_sw_clamav', n: 4, side: 'tl' }, { selector: '#ea_sw_config_management', n: 5, side: 'tl' }, { selector: 'button[name=save_security_module]', n: 6, side: 'tr' },
      { selector: 'a[href="/admin/settings_security_connections.php"]', n: 7, side: 'tr' }]);
    await shot(page, `${G}/38-01-switches`, { selector: '#secmodule' });
    await clearCallouts(page);

    // 2: the overview
    await goto(page, `/agent/security.php?${C}`);
    await callout(page, [{ selector: await mark(page.locator('a', { hasText: /^Overview$/ })), n: 1, side: 'tl' }, { selector: '#sec-client', n: 2, side: 'tr' },
      { selector: '.rmmx-kpis', n: 3, side: 'tl' }]);
    await shot(page, `${G}/38-02-overview`, { fullPage: true });
    await clearCallouts(page);

    // 3: managed agents: the demo manager is not reachable, so the page shows the sentence it shows then
    await goto(page, `/agent/security_agents.php?${C}`);
    await callout(page, [{ selector: '.alert-danger', n: 1, side: 'tl' }]);
    await shot(page, `${G}/38-03-managed-agents`);
    await clearCallouts(page);

    // 4: ClamAV
    await goto(page, `/agent/security_clamav.php?${C}`);
    await callout(page, [{ selector: await mark(page.locator('tr', { hasText: 'WS-GPM-37' }).getByText('Stale')), n: 1, side: 'tr' },
      { selector: await mark(page.locator('tr', { hasText: 'SRV-GPM-DC01' }).getByRole('button', { name: 'Check now' })), n: 2, side: 'tl' },
      { selector: await mark(page.locator('tr', { hasText: 'SRV-GPM-DC01' }).locator('summary')), n: 3, side: 'tr' }]);
    await shot(page, `${G}/38-04-clamav`);
    await clearCallouts(page);

    // 5: threat detections
    await goto(page, `/agent/security_threats.php?${C}`);
    await callout(page, [{ selector: '#sf_status', n: 1, side: 'tl' }, { selector: 'tbody tr:first-child td:nth-child(5)', n: 2, side: 'tl' },
      { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Quarantine' })), n: 3, side: 'tr' }]);
    await shot(page, `${G}/38-05-threats`);
    await clearCallouts(page);

    // 6: quarantine
    await goto(page, `/agent/security_quarantine.php?${C}`);
    await callout(page, [{ selector: '#qs', n: 1, side: 'tl' }, { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Restore' })), n: 2, side: 'tl' },
      { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Not a threat' })), n: 3, side: 'tl' },
      { selector: await mark(page.locator('tbody tr:first-child').getByRole('button', { name: 'Delete' })), n: 4, side: 'tr' }]);
    await shot(page, `${G}/38-06-quarantine`);
    await clearCallouts(page);

    // 7: scan history
    await goto(page, `/agent/security_scans.php?${C}`);
    await callout(page, [{ selector: '#sc_kind', n: 1, side: 'tl' }, { selector: '#sc_state', n: 2, side: 'tl' }, { selector: 'tbody tr:nth-child(2) td:nth-child(6)', n: 3, side: 'tl' }]);
    await shot(page, `${G}/38-07-scan-history`);
    await clearCallouts(page);

    // 8: the Security tab of a computer
    await goto(page, '/agent/asset_details.php?asset_id=43');
    await page.locator('[data-bs-target="#rmm-pane-security"]').first().click();
    await settle(page, 700);
    await page.evaluate(() => { const el = document.getElementById('rmm-pane-security'); window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY - 150); });
    await settle(page, 300);
    await callout(page, [{ selector: '[data-bs-target="#rmm-pane-security"]', n: 1, side: 'tr' }, { selector: '#rmm-security table', n: 2, side: 'tl' },
      { selector: await mark(page.locator('#rmm-security a', { hasText: 'All findings of this client' })), n: 3, side: 'tr' }]);
    await shot(page, `${G}/38-08-device-security`);
    await clearCallouts(page);

    // 9: configuration management: profiles, then the editor
    await goto(page, `/agent/config_profiles.php?${C}`);
    await callout(page, [{ selector: 'tbody tr:first-child td:nth-child(5)', n: 1, side: 'tl' }, { selector: await mark(page.locator('tbody tr:first-child a', { hasText: 'Edit' })), n: 2, side: 'tl' }, { selector: '#np_prov', n: 3, side: 'tl' }]);
    await shot(page, `${G}/38-09-profiles`, { fullPage: true });
    await clearCallouts(page);
    await goto(page, `/agent/config_editor.php?${C}&profile_id=1`);
    await callout(page, [{ selector: '#cfg_body', n: 1, side: 'tl' }, { selector: 'button[value=config_profile_save]', n: 2, side: 'tl' }, { selector: 'button[value=config_profile_validate]', n: 3, side: 'tl' },
      { selector: 'button[value=config_profile_publish]', n: 4, side: 'tr' }]);
    await shot(page, `${G}/38-10-editor`);
    await clearCallouts(page);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
