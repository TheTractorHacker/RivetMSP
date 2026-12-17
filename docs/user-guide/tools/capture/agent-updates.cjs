// Screenshots for docs/user-guide/28b-agent-updates-how-they-work.md  ->  images/endpoints/28b-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/agent-updates.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/endpoints/; DEMO_URL points at another copy)
//
// Needs seeds 65 and 69-y (stub agent builds). EXAMPLE DATA, NOT A LIVE CONNECTION. READ-ONLY: it opens the Agent binaries card,
// expands its Details and Older versions rows and never presses a button that saves.
const { launch, login, goto, shot, callout, clearCallouts, settle } = require('../lib.cjs');

const G = 'endpoints';

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  try {
    await login(page, 'admin');
    await goto(page, '/admin/settings_endpoint_agent.php');
    await page.click('[data-ea-tab="updates"]');
    await settle(page, 500);
    // 1: the card, from the fleet line down to the version rows
    await page.evaluate(() => { const el = document.getElementById('bn_fleet'); window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY - 90); });
    await settle(page, 300);
    await callout(page, [
      { selector: '#bn_fleet', n: 1, side: 'tl' },
      { selector: '#binaries tbody tr:first-child td:nth-child(2)', n: 2, side: 'tl' },
      { selector: '#binaries tbody tr:first-child select[name=release_ring]', n: 3, side: 'tl' },
      { selector: '#binaries tbody tr:first-child a[href="#bnv_0"]', n: 4, side: 'tr' }]);
    await shot(page, `${G}/28b-01-agent-binaries`);
    await clearCallouts(page);
    // 2: Details (SHA-256 and the per-build buttons) of the first version, and the folded older versions
    await page.click('#binaries a[href="#bnv_0"]');
    await page.click('#binaries a[href="#bn_older"]');
    await settle(page, 600);
    await page.evaluate(() => { const el = document.getElementById('bnv_0'); window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY - 230); });
    await settle(page, 300);
    await callout(page, [
      { selector: '#bnv_0 .fw-bold', n: 1, side: 'tl' },
      { selector: '#bnv_0 .font-monospace', n: 2, side: 'tl' },
      { selector: '#binaries a[href="#bn_older"]', n: 3, side: 'tl' }]);
    await shot(page, `${G}/28b-02-binaries-details`);
    await clearCallouts(page);

    // Two older pictures of the same tab are re-shot here so they show the by-version card: the whole tab (25-13, same as endpoints.cjs) and
    // the reference chapter's Agent binaries view (reference/endpoints/02-agent-updates, same as reference-endpoints.cjs).
    await goto(page, '/admin/settings_endpoint_agent.php');
    await page.click('[data-ea-tab="updates"]');
    await settle(page, 500);
    await shot(page, `${G}/25-13-agent-updates-tab`);
    const card = page.locator('#tab-updates .card', { hasText: 'Agent binaries' }).first();
    await card.scrollIntoViewIfNeeded();
    await page.evaluate(() => window.scrollBy(0, -60));
    await callout(page, [{ selector: '#tab-updates select[name=release_ring]', n: 1, side: 'tl' }, { selector: '#tab-updates input[name=rollout_pct]', n: 2, side: 'tl' }]);
    await shot(page, 'reference/endpoints/02-agent-updates');
    await clearCallouts(page);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
