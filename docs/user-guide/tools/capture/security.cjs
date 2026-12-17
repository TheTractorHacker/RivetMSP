// Screenshots for docs/user-guide/28c-security-overview.md  ->  images/endpoints/28c-*.png
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/security.cjs
//       (GUIDE_CLEAN=1 writes the call-out-free copies to images-clean/endpoints/; DEMO_URL points at another copy)
//
// Needs seeds 65-endpoint-agent.php and 65-security-overview.php. EXAMPLE DATA, NOT A LIVE CONNECTION: no Wazuh manager or
// ClamAV agent exists in the sandbox; the Overview only reads the rows the seed stored. READ-ONLY: it opens pages and changes nothing.
const { launch, login, goto, shot, callout, clearCallouts, settle } = require('../lib.cjs');

const G = 'endpoints';
async function need(page, texts) {
  const body = await page.evaluate(() => document.body.innerText);
  if (/(Fatal error|Parse error|Uncaught|Warning:|Notice:)/.test(body)) throw new Error('error text on ' + page.url());
  for (const t of texts) if (!body.includes(t)) throw new Error(`"${t}" not found on ${page.url()}`);
}
/** Marks the card whose title is `t` and returns a selector for it (the call-out helper takes plain CSS). */
async function card(page, t) {
  const ok = await page.evaluate((t) => {
    const h = [...document.querySelectorAll('.card-header h4')].find((x) => x.textContent.trim() === t);
    if (!h) return false;
    h.closest('.card').setAttribute('data-ug', 'card-' + t.replace(/\W+/g, '-'));
    return true;
  }, t);
  if (!ok) throw new Error('card not found: ' + t);
  return `[data-ug="card-${t.replace(/\W+/g, '-')}"]`;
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

    // 1: all clients, the whole page (call-outs: client picker, KPI row, connections, most open findings, recent detections, stale list)
    await goto(page, '/agent/security.php');
    await need(page, ['Security overview', 'Connections healthy', 'Devices covered', 'Recent detections', 'Out-of-date signatures and rules']);
    await callout(page, [
      { selector: '#sec-client', n: 1, side: 'tr' },
      { selector: '.rmmx-kpis', n: 2, side: 'tl' },
      { selector: await card(page, 'Connections'), n: 3, side: 'tl' },
      { selector: await card(page, 'Devices with the most open findings'), n: 4, side: 'tl' },
      { selector: await card(page, 'Recent detections'), n: 5, side: 'tl' },
      { selector: await card(page, 'Out-of-date signatures and rules'), n: 6, side: 'tl' }]);
    await shot(page, `${G}/28c-01-security-overview`, { fullPage: true });
    await clearCallouts(page);

    // 2: one client (Lakeview), a degraded connection
    const lakeview = await byClient(page, 'Lakeview Family Credit Union');
    await goto(page, `/agent/security.php?client_id=${lakeview}`);
    await need(page, ['Lakeview Family Credit Union', 'Degraded']);
    await callout(page, [
      { selector: '#sec-client', n: 1, side: 'tr' },
      { selector: '.rmmx-kpis > :first-child', n: 2, side: 'tl' },
      { selector: await card(page, 'Connections'), n: 3, side: 'tl' }]);
    await shot(page, `${G}/28c-02-security-overview-one-client`);
    await clearCallouts(page);

    // 3: a client with nothing connected
    const northshore = await byClient(page, 'Northshore Dental Group');
    await goto(page, `/agent/security.php?client_id=${northshore}`);
    await need(page, ['Nothing connected yet']);
    await callout(page, [{ selector: '.rmmx-empty', n: 1, side: 'tl' }]);
    await shot(page, `${G}/28c-03-security-overview-empty`);
    await clearCallouts(page);
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
