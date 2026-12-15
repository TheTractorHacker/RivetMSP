// Screenshots for the settings reference chapter reference/09-integrations-automation-ai.md
// -> images/reference/integrations/   (GUIDE_CLEAN=1 writes the same files, without call-outs, to images-clean/reference/integrations/)
//
// Run:  cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/reference-integrations.cjs
// Read-only: opens pages and dialogs, closes them with Escape. Nothing is saved. Pages that the existing guide pictures already show
// (AI settings, providers, Remote MCP, webhook list and wizard, event rule editor) are reused from images/integrations/.

const { launch, login, goto, shot, callout, clearCallouts, settle } = require('../lib.cjs');

const G = 'reference/integrations';
let n = 0;
const next = (slug) => `${G}/${String(++n).padStart(2, '0')}-${slug}`;
const failures = [];
const MODAL = '.modal.show .modal-content';

async function mark(locator, name) {
  if ((await locator.count()) === 0) throw new Error(`mark(${name}): element not found`);
  await locator.first().evaluate((el, v) => el.setAttribute('data-ug', v), name);
  return `[data-ug="${name}"]`;
}
async function waitModal(page, ms = 900) {
  await page.waitForSelector(MODAL, { timeout: 15000 });
  await page.waitForTimeout(ms);
}
async function closeModal(page) {
  await page.keyboard.press('Escape');
  await page.waitForTimeout(500);
  await page.mouse.move(2, 2);
}
async function tall(page, h, fn) {
  const vp = page.viewportSize();
  await page.setViewportSize({ width: vp.width, height: h });
  await page.waitForTimeout(400);
  try { await fn(); } finally { await page.setViewportSize(vp); await page.waitForTimeout(300); }
}
async function step(label, fn) {
  try { await fn(); } catch (e) { failures.push(`${label}: ${e.message}`); console.error('FAILED', label, e.message); }
}
async function clean(page, label) {
  const text = await page.locator('body').innerText();
  const bad = text.match(/(Fatal error|Uncaught|Warning:|Notice:|Deprecated:|Parse error|Undefined (variable|array key|index))/);
  if (bad) throw new Error(`${label}: PHP problem (${bad[0]})`);
}

(async () => {
  const { browser, page } = await launch();
  try {
    await login(page, 'admin');

    await step('hub rmm', async () => {
      await goto(page, '/admin/settings_integrations.php?tab=rmm');
      await clean(page, 'rmm');
      await tall(page, 2300, async () => {
        await callout(page, [
          { selector: await mark(page.locator('#integrationsTabs a:has-text("RMM")').first(), 'tab'), n: 1 },
          { selector: await mark(page.locator('#rmm_module_enabled').locator('xpath=..'), 'sw'), n: 2, side: 'tr' },
          { selector: await mark(page.locator('.card:has(h3:has-text("Stale assets"))').first(), 'stale'), n: 3, side: 'tr' },
        ]);
        await shot(page, next('hub-rmm'));
        await clearCallouts(page);
      });
    });

    await step('hub backups', async () => {
      await goto(page, '/admin/settings_integrations.php?tab=backups');
      await clean(page, 'backups');
      await shot(page, next('hub-backups'), { fullPage: true });
    });

    await step('hub firewalls', async () => {
      await goto(page, '/admin/settings_integrations.php?tab=firewalls');
      await clean(page, 'firewalls');
      await shot(page, next('hub-firewalls'), { fullPage: true });
    });

    await step('sophos dialog', async () => {
      await goto(page, '/admin/settings_integrations.php?tab=firewalls');
      await page.locator('button:has-text("Add Connection")').first().click();
      await waitModal(page);
      await shot(page, next('sophos-dialog'), { selector: MODAL });
      await closeModal(page);
    });

    await step('hub unifi', async () => {
      await goto(page, '/admin/settings_integrations.php?tab=unifi');
      await clean(page, 'unifi');
      await shot(page, next('hub-unifi'), { fullPage: true });
    });

    await step('unifi dialog', async () => {
      await goto(page, '/admin/settings_integrations.php?tab=unifi');
      await page.locator('button:has-text("Add Controller")').first().click();
      await waitModal(page);
      await shot(page, next('unifi-dialog'), { selector: MODAL });
      await closeModal(page);
    });

    await step('ai model dialog', async () => {
      await goto(page, '/admin/ai_model.php');
      await page.locator('button:has-text("Add Model")').first().click();
      await waitModal(page);
      await shot(page, next('ai-model-dialog'), { selector: MODAL });
      await closeModal(page);
    });

    await step('webhook edit advanced tab', async () => {
      await goto(page, '/admin/settings_webhooks.php');
      const href = await page.locator('a[href*="webhook_edit.php?id="]').first().getAttribute('href');
      if (!href) throw new Error('no webhook row');
      const id = href.match(/id=(\d+)/)[1];
      await goto(page, `/admin/webhook_edit.php?id=${id}&tab=advanced`);
      await clean(page, 'webhook edit');
      await tall(page, 1250, async () => { await shot(page, next('webhook-edit-advanced')); });
    });

    await step('webhook networks card', async () => {
      await goto(page, '/admin/settings_webhooks.php');
      await shot(page, next('webhook-networks'), { selector: '.card:has(h3:has-text("Internal network access"))' });
    });

    await step('event rule then-step', async () => {
      await goto(page, '/admin/event_rules.php');
      await clean(page, 'event rules');
      await page.locator('a:has-text("New rule")').first().click();
      await page.waitForTimeout(800);
      await page.locator('.er-action:has-text("Send a webhook"), .er-action:has-text("webhook")').first().click().catch(() => {});
      await page.waitForTimeout(500);
      await tall(page, 2000, async () => { await shot(page, next('event-rule-new')); });
    });
  } finally {
    await browser.close();
  }
  if (failures.length) { console.error('\nFAILURES:\n' + failures.join('\n')); process.exit(1); }
})();
