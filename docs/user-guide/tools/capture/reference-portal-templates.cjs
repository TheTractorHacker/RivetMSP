// Screenshots for docs/user-guide/reference/05-portal-and-templates.md (group "reference/portal-templates").
// Read-only against the shared demo: pages and pop-ups are opened and cancelled, nothing is saved.
//   NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/reference-portal-templates.cjs   (GUIDE_CLEAN=1 for call-out-free copies)
const { launch, login, goto, shot, callout, settle } = require('../lib.cjs');
const G = 'reference/portal-templates';

async function closeModals(page) {
  await page.evaluate(() => document.querySelectorAll('.modal.show [data-bs-dismiss="modal"]').forEach((b) => b.click()));
  await page.waitForTimeout(500);
}
async function openModal(page, urlPart) {
  await page.locator(`[data-modal-url*="${urlPart}"]`).first().click();
  await page.locator('.modal.show .modal-content').first().waitFor({ state: 'visible' });
  await page.waitForTimeout(900);
}

(async () => {
  const { browser, page } = await launch();
  try {
    await login(page, 'admin');

    await goto(page, '/admin/settings_kb.php');
    await shot(page, `${G}/01-knowledge-base-settings`, { fullPage: true });

    await goto(page, '/admin/onboarding_templates.php');
    await openModal(page, 'onboarding_template_add.php');
    await callout(page, [
      { selector: '.modal.show input[name=name]', n: 1, side: 'tr' },
      { selector: '.modal.show select[name=default_contract_template_id] + .select2', n: 2, side: 'tr' },
    ]);
    await shot(page, `${G}/03-new-onboarding-template`, { selector: '.modal.show .modal-dialog' });
    await closeModals(page);

    await goto(page, '/admin/document_template.php');
    await openModal(page, 'document_template_add.php');
    await shot(page, `${G}/04-new-document-template`, { selector: '.modal.show .modal-dialog' });
    await closeModals(page);

    await goto(page, '/admin/vendor_template.php');
    await openModal(page, 'vendor_template_add.php');
    await shot(page, `${G}/06-new-vendor-template`, { selector: '.modal.show .modal-dialog' });
    await closeModals(page);
    if (false) {
      await openModal(page, 'vendor_template_edit.php');
      await page.locator('.modal.show #updateVendorsCheckbox' + (await page.locator('.modal.show [name=vendor_template_id]').inputValue())).check().catch(() => {});
      await page.waitForTimeout(500);
      await shot(page, `${G}/06-edit-vendor-template`, { selector: '.modal.show .modal-dialog' });
      await closeModals(page);
    }

    await goto(page, '/admin/software_template.php');
    await openModal(page, 'software_template_add.php');
    await shot(page, `${G}/08-new-license-template`, { selector: '.modal.show .modal-dialog' });
    await closeModals(page);

    await goto(page, '/admin/structured_doc_types.php');
    const fieldsLink = page.locator('a[href*="structured_doc_types.php?type_id="]').first();
    if (await fieldsLink.count()) {
      await Promise.all([page.waitForLoadState('domcontentloaded'), fieldsLink.click()]);
      await settle(page);
      await openModal(page, 'structured_doc_field_add.php');
      await callout(page, [
        { selector: '.modal.show select[name=field_kind] + .select2', n: 1, side: 'tr' },
        { selector: '.modal.show input[name=field_options]', n: 2, side: 'tr' },
      ]);
      await shot(page, `${G}/09-new-structured-field`, { selector: '.modal.show .modal-dialog' });
      await closeModals(page);
    }
  } finally { await browser.close(); }
})().catch((e) => { console.error(e); process.exit(1); });
