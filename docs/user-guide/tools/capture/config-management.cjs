// Screenshots for docs/user-guide/38e-configuration-management.md  ->  images/security-module/38e-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/config-management.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/security-module/; DEMO_URL points at another copy)
//
// Needs seed 65 (the Security switches) and 69-z-security-module.php (two profiles, a technician's revision waiting for approval, two deployments, three drift rows).
// EXAMPLE DATA, NOT A LIVE CONNECTION: no computer applied anything; the states of the computers were stored by the seed.
// READ-ONLY: it only opens pages. It presses nothing that saves, approves, starts or rolls back.
const { launch, login, goto, shot, callout, clearCallouts } = require('../lib.cjs');

let k = 0;
async function mark(loc) {
  if ((await loc.count()) === 0) throw new Error('element not found: ' + loc);
  const v = 'cm' + (k++);
  await loc.first().evaluate((el, x) => el.setAttribute('data-ug', x), v);
  return `[data-ug="${v}"]`;
}
const G = 'security-module';
const C = 'client_id=3';   // Granite Peak Manufacturing

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');

    // The profile to open is found by name, because its id depends on how often the demo was built.
    await goto(page, `/admin/config_profiles.php?${C}`);
    const href = await page.locator('tbody tr', { hasText: 'Granite Peak scan limits' }).locator('a', { hasText: 'Edit' }).first().getAttribute('href');
    const pid = new URL(href, 'http://x').searchParams.get('profile_id');

    // 1: profiles and templates
    await callout(page, [{ selector: '#sec-client', n: 1, side: 'tr' }, { selector: 'tbody tr:first-child td:nth-child(5)', n: 2, side: 'tl' },
      { selector: await mark(page.locator('tbody tr:first-child a', { hasText: 'Edit' })), n: 3, side: 'tl' }, { selector: await mark(page.locator('tbody tr:first-child a', { hasText: 'Revisions' })), n: 4, side: 'tr' },
      { selector: '#np_prov', n: 5, side: 'tl' }]);
    await shot(page, `${G}/38e-01-profiles`, { fullPage: true });
    await clearCallouts(page);

    // 2: the editor
    await goto(page, `/admin/config_editor.php?${C}&profile_id=${pid}`);
    await callout(page, [{ selector: '#cfg_body', n: 1, side: 'tl' }, { selector: 'button[value=config_profile_save]', n: 2, side: 'tl' }, { selector: 'button[value=config_profile_validate]', n: 3, side: 'tl' },
      { selector: 'button[value=config_profile_publish]', n: 4, side: 'tr' }]);
    await shot(page, `${G}/38e-02-editor`);
    await clearCallouts(page);

    // 3: revisions, with the body of the newest open
    await goto(page, `/admin/config_revisions.php?${C}&profile_id=${pid}`);
    const rev = await page.locator('tbody tr:first-child a', { hasText: 'View' }).first().getAttribute('href');
    await goto(page, rev);
    await callout(page, [{ selector: '#rp', n: 1, side: 'tl' }, { selector: 'tbody tr:first-child td:nth-child(4)', n: 2, side: 'tr' }, { selector: 'tbody tr:first-child td:nth-child(5)', n: 3, side: 'tr' },
      { selector: 'pre', n: 4, side: 'tl' }]);
    await shot(page, `${G}/38e-03-revisions`, { fullPage: true });
    await clearCallouts(page);

    // 4: pending approvals
    await goto(page, `/admin/config_approvals.php?${C}`);
    await callout(page, [{ selector: 'tbody tr:first-child td:nth-child(3)', n: 1, side: 'tl' }, { selector: 'tbody tr:first-child input[name=reason]', n: 2, side: 'tl' },
      { selector: 'button[value=config_revision_approve]', n: 3, side: 'tl' }, { selector: 'button[value=config_revision_reject]', n: 4, side: 'tr' }]);
    await shot(page, `${G}/38e-04-approvals`);
    await clearCallouts(page);

    // 5: deployments: the list and the new-deployment form
    await goto(page, `/admin/config_deployments.php?${C}`);
    await callout(page, [{ selector: 'tbody tr:first-child td:nth-child(4)', n: 1, side: 'tl' }, { selector: await mark(page.locator('tbody tr:first-child a', { hasText: 'Open' })), n: 2, side: 'tr' },
      { selector: '#dp_rev', n: 3, side: 'tl' }, { selector: 'input[name="test_device_ids[]"]', n: 4, side: 'tr' }]);
    await shot(page, `${G}/38e-05-deployments`, { fullPage: true });
    await clearCallouts(page);

    // 6: one deployment: Promote, Cancel and the per-computer buttons
    const dep = await page.locator('tbody tr:first-child a', { hasText: 'Open' }).first().getAttribute('href');
    await goto(page, dep);
    await callout(page, [{ selector: await mark(page.locator('button, a', { hasText: 'Promote to the rest' })), n: 1, side: 'bl' }, { selector: await mark(page.locator('button, a', { hasText: /^Cancel$/ })), n: 2, side: 'br' },
      { selector: 'tbody tr:first-child td:nth-child(2)', n: 3, side: 'tr' }, { selector: await mark(page.locator('tbody tr', { hasText: 'Successful' }).locator('button, a', { hasText: 'Roll back' })), n: 4, side: 'tl' }]);
    await shot(page, `${G}/38e-06-deployment`, { fullPage: true });
    await clearCallouts(page);

    // 7: the older deployment with a failed computer (Retry)
    await goto(page, `/admin/config_deployments.php?${C}`);
    const old = await page.locator('tbody tr:nth-child(2) a', { hasText: 'Open' }).first().getAttribute('href');
    await goto(page, old);
    await callout(page, [{ selector: await mark(page.locator('tbody tr', { hasText: 'Failed' }).locator('td:nth-child(4)')), n: 1, side: 'tl' }, { selector: await mark(page.locator('button, a', { hasText: 'Retry' })), n: 2, side: 'tr' }]);
    await shot(page, `${G}/38e-07-deployment-failed`);
    await clearCallouts(page);

    // 8: drift
    await goto(page, `/admin/config_drift.php?${C}&status=all`);
    await callout(page, [{ selector: '.nav-pills', n: 1, side: 'tr' }, { selector: 'tbody tr:first-child td:nth-child(2)', n: 2, side: 'tl' }, { selector: 'tbody tr:first-child td:nth-child(3)', n: 3, side: 'tr' },
      { selector: await mark(page.locator('button', { hasText: /^Accept$/ })), n: 4, side: 'tl' }, { selector: await mark(page.locator('button', { hasText: /^Ignore$/ })), n: 5, side: 'tr' }]);
    await shot(page, `${G}/38e-08-drift`);
    await clearCallouts(page);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
