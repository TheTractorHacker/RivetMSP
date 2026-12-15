// Settings reference, area 02: Mail, notifications and templates.
// Read-only against the shared demo: pages and pop-ups are opened and photographed, nothing is saved or sent.
//   NODE_PATH=$(npm root -g) DEMO_URL=http://127.0.0.1:8090 node docs/user-guide/tools/capture/reference-mail.cjs
//   (GUIDE_CLEAN=1 for the call-out-free copies in images-clean/reference/mail/; this chapter uses no call-outs)
const { launch, login, shot, goto } = require('../lib.cjs');
const g = 'reference/mail';

async function clean(page, label) {
  const text = await page.locator('body').innerText();
  const bad = text.match(/(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Stack trace|Uncaught \w+)/);
  if (bad) throw new Error(`${label}: page shows "${bad[1]}"`);
}
async function mark(page, id, selector, text) {
  const ok = await page.evaluate(([id, selector, text]) => {
    const el = [...document.querySelectorAll(selector)].find((e) => !text || e.textContent.replace(/\s+/g, ' ').includes(text));
    if (!el) return false;
    el.id = id; return true;
  }, [id, selector, text]);
  if (!ok) throw new Error(`mark ${id}: nothing matches`);
}

(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  page.setDefaultTimeout(60000);
  await login(page, 'admin');

  await goto(page, '/admin/settings_mail.php');
  await clean(page, 'settings_mail');
  await shot(page, `${g}/01-mail-settings`, { fullPage: true });

  await goto(page, '/admin/mailbox.php');
  await clean(page, 'mailbox');
  await shot(page, `${g}/02-mailboxes`);
  await mark(page, 'ug-intake', '.card', 'Mail intake settings');
  await shot(page, `${g}/03-mail-intake-settings`, { selector: '#ug-intake' });

  await page.setViewportSize({ width: 1440, height: 1500 });
  await page.click('button.ajax-modal:has-text("Add Mailbox")');
  await page.waitForSelector('.modal.show .modal-content');
  await page.waitForTimeout(900);
  await shot(page, `${g}/04-mailbox-add`, { selector: '.modal.show .modal-content' });
  await page.keyboard.press('Escape');
  await page.waitForTimeout(500);
  await page.setViewportSize({ width: 1440, height: 900 });

  await goto(page, '/admin/email_log.php');
  await clean(page, 'email_log');
  await shot(page, `${g}/05-email-log`);

  await goto(page, '/admin/mail_queue.php');
  await clean(page, 'mail_queue');
  await shot(page, `${g}/06-mail-queue`);

  await goto(page, '/admin/settings_mail_templates.php');
  await clean(page, 'templates');
  await page.click('#mt-card-ticket_created .mt-card-toggle');
  await page.waitForTimeout(1500);
  await shot(page, `${g}/07-email-template-open`, { selector: '#mt-card-ticket_created' });

  await goto(page, '/admin/settings_notification.php');
  await clean(page, 'notification');
  await shot(page, `${g}/08-notifications`, { fullPage: true });
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
