// Screenshots for docs/user-guide/reference/04-users-roles-and-security.md (group "reference/security").
// Pages that already have a picture in images/access/ are reused by the chapter, not captured again.
//
//   cd /home/user/rivetmsp && NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/reference-security.cjs
//   GUIDE_CLEAN=1 ...   writes call-out-free copies under images-clean/
//
// Nothing is saved: pop-ups are opened and closed, never submitted.

const { launch, login, goto, shot, settle } = require('../lib.cjs');
const G = 'reference/security';

function fail(msg) { throw new Error('CAPTURE FAILED: ' + msg); }
async function check(page, text = []) {
  const body = await page.evaluate(() => document.body.innerText);
  if (/(Fatal error|Parse error|Uncaught|Warning:|Notice:|Deprecated:)/.test(body)) fail(`error text on ${page.url()}`);
  for (const t of text) if (!body.includes(t)) fail(`"${t}" not found on ${page.url()}`);
}
async function closeModal(page) {
  await page.keyboard.press('Escape');
  await page.waitForFunction(() => !document.querySelector('.modal.show'), null, { timeout: 8000 }).catch(() => {});
  await page.waitForTimeout(500);
}

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  await login(page, 'admin');

  // API keys: rate limit card and key list
  await goto(page, '/admin/api_keys.php');
  await check(page, ['Rate limit', 'API Keys']);
  await shot(page, `${G}/01-api-keys`);

  // New API key pop-up (Details tab)
  await page.locator('button.ajax-modal', { hasText: 'New API Key' }).click();
  await page.waitForSelector('.modal.show .modal-content');
  await page.waitForTimeout(900);
  await check(page, ['Expiration Date', 'Permission']);
  await shot(page, `${G}/02-new-api-key`, { selector: '.modal.show .modal-content' });
  await closeModal(page);

  // Identity provider
  await goto(page, '/admin/identity_provider.php');
  await check(page, ['OpenID Connect for Client Portal']);
  await shot(page, `${G}/03-identity-provider`, { fullPage: true });

  // Credential restore
  await goto(page, '/admin/credential_restore.php');
  await check(page, ['Credential Restore']);
  await shot(page, `${G}/04-credential-restore`);

  // Restore-user pop-up, from the archived list (skipped when nobody is archived)
  await goto(page, '/admin/users.php?archived=1');
  const restore = page.locator('[data-modal-url*="user_restore.php"]').first();
  if (await restore.count()) {
    await restore.evaluate((el) => el.click());
    await page.waitForSelector('.modal.show .modal-content');
    await page.waitForTimeout(900);
    await shot(page, `${G}/05-restore-user`, { selector: '.modal.show .modal-content' });
    await closeModal(page);
  } else {
    console.log('no archived user in the demo: restore pop-up not captured');
  }


  // Role editor, Permissions tab: module rows carry readable names (Knowledge Base, RMM Scripts, ...)
  await goto(page, '/admin/roles.php');
  await page.setViewportSize({ width: 1440, height: 1900 });
  await page.locator('tr', { hasText: 'Billing clerk' }).first().locator('a.ajax-modal').first().click();
  await page.waitForSelector('.modal.show .modal-content');
  await page.waitForTimeout(900);
  await page.locator('.modal.show a:has-text("Permissions")').first().click();
  await page.waitForTimeout(500);
  await check(page, ['Knowledge Base', 'RMM Scripts', 'RMM Remote Connect']);
  await shot(page, `${G}/06-role-permissions`, { selector: '.modal.show .modal-content' });
  await closeModal(page);
  await page.setViewportSize({ width: 1440, height: 900 });

  // Users list, archived view: the row menu offers Restore only (no Activate)
  await goto(page, '/admin/users.php?archived=1');
  const arow = page.locator('tr', { hasText: 'Casey' }).first();
  if (await arow.count()) {
    await arow.locator('.dropdown button').click();
    await page.waitForTimeout(400);
    const menu = await page.locator('.dropdown-menu.show').innerText();
    if (/Activate/.test(menu) || !/Restore/.test(menu)) fail('archived row menu is not Restore only: ' + menu);
    await shot(page, `${G}/07-archived-user-menu`, { keepHover: true });
    await page.keyboard.press('Escape');
  }

  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
