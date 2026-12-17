// Screenshots for docs/user-guide/reference/08-endpoints-and-rmm.md  ->  images/reference/endpoints/NN-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/reference-endpoints.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/reference/endpoints/; DEMO_URL points at another copy)
//
// EXAMPLE DATA, NOT A LIVE CONNECTION. READ-ONLY: it opens Administration > Endpoint agent, clicks through its tabs and the
// MeshCentral setup page, and never presses a Save button. Nothing is changed.
const { launch, login, goto, shot, callout, settle } = require('../lib.cjs');

const G = 'reference/endpoints';
const TABS = [
  ['overview', '01-overview'], ['updates', '02-agent-updates'], ['checks', '03-checks'], ['remote', '04-remote-and-mesh'],
  ['inventory', '05-inventory-and-logs'], ['patching', '06-patching'], ['software', '07-software-deployment'],
  ['hypervisor', '08-hypervisors'], ['secmodule', '09a-security-module'], ['security', '09-security-and-policy'],
];

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');
    await goto(page, '/admin/settings_endpoint_agent.php');
    for (const [key, name] of TABS) {
      await page.click(`[data-ea-tab="${key}"]`);
      await settle(page, 500);
      if (key === 'updates') {
        // The Agent binaries card holds Offer as update (ring) and Rollout %: the two numbers the worked example refers to.
        const card = page.locator('#tab-updates .card', { hasText: 'Agent binaries' }).first();
        await card.scrollIntoViewIfNeeded();
        await page.evaluate(() => window.scrollBy(0, -60));
        await callout(page, [{ selector: '#tab-updates select[name=release_ring]', n: 1, side: 'tl' }, { selector: '#tab-updates input[name=rollout_pct]', n: 2, side: 'tl' }]);
        await shot(page, `${G}/${name}`);
        continue;
      }
      if (key === 'secmodule') {
        await callout(page, [{ selector: '#ea_sw_security_config', n: 1, side: 'tl' }, { selector: '#ea_sw_security_providers', n: 2, side: 'tl' }, { selector: '#ea_sw_wazuh', n: 3, side: 'tl' },
          { selector: '#ea_sw_clamav', n: 4, side: 'tl' }, { selector: '#ea_sw_config_management', n: 5, side: 'tl' }, { selector: 'a[href="/admin/settings_security_connections.php"]', n: 6, side: 'tr' }]);
      }
      await page.evaluate(() => document.getElementById('ea-tabs').scrollIntoView());
      await shot(page, `${G}/${name}`);
      await page.evaluate(() => window.scrollTo(0, 0));
    }
    await goto(page, '/admin/rmm_mesh_wizard.php');
    await shot(page, `${G}/10-mesh-wizard`);
    // The per-client Wazuh connection form (nothing is saved; the demo has no Wazuh manager, so the form shows its Connect state).
    await goto(page, '/admin/settings_security_connections.php');
    await callout(page, [{ selector: '#sec_f_manager_url', n: 1, side: 'tl' }, { selector: '#sec_f_api_password', n: 2, side: 'tl' }, { selector: '#sec_f_ca_pem', n: 3, side: 'tl' }, { selector: '#sec_f_allowed_networks', n: 4, side: 'tr' }]);
    await shot(page, `${G}/09b-security-connections`);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
