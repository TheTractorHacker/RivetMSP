// Settings reference, area 01 (General, appearance, modules, custom fields). Read-only: pages and pop-ups are opened, never saved.
//   NODE_PATH=$(npm root -g) DEMO_URL=http://127.0.0.1:8090 node docs/user-guide/tools/capture/reference-general.cjs   (GUIDE_CLEAN=1 for plain copies)
const { launch, login, shot, goto, settle, callout, BASE } = require('../lib.cjs');
const g = 'reference/general';

async function clean(page, label) {
  const text = await page.locator('body').innerText();
  const bad = text.match(/(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Stack trace|Uncaught \w+)/);
  if (bad) throw new Error(`${label}: page shows "${bad[1]}"`);
}

(async () => {
  const { browser, page } = await launch();
  await login(page, 'admin');

  await goto(page, '/admin/settings_company.php'); await clean(page, 'company');
  await callout(page, [{ selector: 'input[name=file]', n: 1 }, { selector: 'input[name=tax_id]', n: 2 }]);
  await shot(page, `${g}/01-company`, { fullPage: true });

  await goto(page, '/admin/settings_theme.php'); await clean(page, 'theme');
  await shot(page, `${g}/02-theme`);

  await goto(page, '/admin/settings_module.php'); await clean(page, 'modules');
  await shot(page, `${g}/03-modules`, { fullPage: true });

  await goto(page, '/admin/settings_custom_fields.php'); await clean(page, 'custom fields');
  await shot(page, `${g}/04-custom-fields`);
  await page.click('button[data-bs-target="#createCustomFieldModal"]');
  await page.waitForTimeout(700);
  await shot(page, `${g}/05-custom-field-create`, { selector: '#createCustomFieldModal .modal-content' });
  await page.keyboard.press('Escape');

  await goto(page, '/admin/custom_link.php'); await clean(page, 'custom links');
  await shot(page, `${g}/06-custom-links`);
  await page.click('button[data-modal-url*="custom_link_add"]');
  await page.waitForSelector('.modal.show form', { timeout: 8000 });
  await page.waitForTimeout(600);
  await callout(page, [{ selector: '.modal.show input[name=order]', n: 1 }, { selector: '.modal.show input[name=new_tab]', n: 2 }, { selector: '.modal.show select[name=location]', n: 3 }]);
  await shot(page, `${g}/07-custom-link-new`, { selector: '.modal.show .modal-content' });
  await page.keyboard.press('Escape');

  await goto(page, '/admin/settings_calendar_sync.php'); await clean(page, 'calendar sync');
  await shot(page, `${g}/08-calendar-sync`);

  await goto(page, '/admin/modules.php'); await clean(page, 'access modules');
  await shot(page, `${g}/09-access-modules`);

  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
