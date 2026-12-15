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

  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
