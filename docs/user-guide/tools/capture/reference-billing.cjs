// Settings reference, area 11: Billing, quotes, contracts, payments, payroll and accounting.
// Read-only against the shared demo: pages and pop-ups are opened and photographed, nothing is saved.
//   NODE_PATH=$(npm root -g) DEMO_URL=http://127.0.0.1:8090 node docs/user-guide/tools/capture/reference-billing.cjs
//   (GUIDE_CLEAN=1 for the call-out-free copies in images-clean/reference/billing/)
const { launch, login, shot, goto } = require('../lib.cjs');
const g = 'reference/billing';

async function clean(page, label) {
  const text = await page.locator('body').innerText();
  const bad = text.match(/(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Stack trace|Uncaught \w+)/);
  if (bad) throw new Error(`${label}: page shows "${bad[1]}"`);
}
async function openModal(page, locator) {
  await locator.click();
  await page.waitForSelector('.modal.show .modal-body', { timeout: 15000 });
  await page.waitForTimeout(700);
}
async function closeModal(page) {
  await page.keyboard.press('Escape');
  await page.waitForTimeout(500);
  await page.evaluate(() => { document.querySelectorAll('.modal.show').forEach((m) => m.remove()); document.querySelectorAll('.modal-backdrop').forEach((m) => m.remove()); document.body.classList.remove('modal-open'); });
}
const modalShot = (page, name) => shot(page, `${g}/${name}`, { selector: '.modal.show .modal-content' });

(async () => {
  const { browser, page } = await launch({ width: 1500, height: 900 });
  page.setDefaultTimeout(60000);
  await login(page, 'admin');

  await goto(page, '/admin/settings_invoice.php'); await clean(page, 'invoice');
  await shot(page, `${g}/01-invoice-settings`, { fullPage: true });
  await goto(page, '/admin/settings_quote.php'); await clean(page, 'quote');
  await shot(page, `${g}/02-quote-settings`);

  await goto(page, '/admin/tax.php'); await clean(page, 'tax');
  await openModal(page, page.locator('button.ajax-modal:has-text("New Tax")'));
  await modalShot(page, '03-tax-new'); await closeModal(page);

  await goto(page, '/admin/payment_method.php'); await clean(page, 'pm');
  await openModal(page, page.locator('button.ajax-modal:has-text("Add Payment Method")'));
  await modalShot(page, '04-payment-method-new'); await closeModal(page);

  await goto(page, '/admin/payment_provider.php'); await clean(page, 'pp');
  await openModal(page, page.locator('button.ajax-modal:has-text("Add Provider")'));
  await modalShot(page, '05-provider-details');
  await page.click('a[href="#pills-expense"]'); await page.waitForTimeout(500);
  await modalShot(page, '06-provider-expense'); await closeModal(page);

  await goto(page, '/admin/contract_template.php'); await clean(page, 'ct');
  await openModal(page, page.locator('button.ajax-modal:has-text("New Template")'));
  await modalShot(page, '08-template-general');
  await page.click('#sla-tab'); await page.waitForTimeout(400); await modalShot(page, '09-template-sla');
  await page.click('#rates-tab'); await page.waitForTimeout(400); await modalShot(page, '10-template-rates');
  await closeModal(page);
  await goto(page, '/admin/payroll_settings.php'); await clean(page, 'payroll settings');
  await shot(page, `${g}/12-payroll-settings`);
  await goto(page, '/admin/payroll_employee.php?id=3'); await clean(page, 'payroll employee');
  await shot(page, `${g}/13-payroll-employee`, { fullPage: true });
  await goto(page, '/admin/payroll_deductions.php'); await clean(page, 'deductions');
  await openModal(page, page.locator('button.ajax-modal').first());
  await modalShot(page, '15-deduction-category-new'); await closeModal(page);
  await goto(page, '/admin/payroll_periods.php'); await clean(page, 'periods');
  await openModal(page, page.locator('button.ajax-modal').first());
  await modalShot(page, '16-pay-period-new'); await closeModal(page);

  await goto(page, '/admin/settings_accounting.php'); await clean(page, 'accounting');
  await shot(page, `${g}/17-accounting-connection`, { fullPage: true });
  await goto(page, '/admin/settings_pax8.php?tab=connection'); await clean(page, 'pax8');
  await shot(page, `${g}/18-pax8-connection`, { fullPage: true });
  await goto(page, '/admin/settings_pax8.php?tab=billing_rules'); await clean(page, 'pax8 rules');
  await shot(page, `${g}/19-pax8-billing-rules`);
  await goto(page, '/admin/saved_payment_method.php'); await clean(page, 'saved pm');
  await shot(page, `${g}/20-saved-payment-methods`);

  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
