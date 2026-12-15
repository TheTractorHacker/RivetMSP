// Screenshots for reference/03-tickets-and-service-desk.md (group reference/tickets).
//   NODE_PATH=$(npm root -g) node docs/user-guide/tools/capture/reference-tickets.cjs   (GUIDE_CLEAN=1 for call-out-free copies)
// Nothing is saved: pages and pop-ups are opened, photographed and closed.
const { launch, login, shot, goto, settle, callout } = require('../lib.cjs');
const G = 'reference/tickets';
const MODAL = '.modal.show .modal-content';
async function openModal(page, url, size = 'lg') {
  await page.evaluate(([u, s]) => window.openAjaxModal(u, s), [url, size]);
  await page.waitForSelector(MODAL, { state: 'visible' });
  await settle(page, 900);
}
async function closeModal(page) {
  await page.keyboard.press('Escape');
  await page.waitForTimeout(500);
  await page.evaluate(() => { document.querySelectorAll('.modal.show').forEach(m => { try { bootstrap.Modal.getInstance(m)?.hide(); } catch (e) {} }); });
  await page.waitForTimeout(500);
}
async function step(name, fn) { try { await fn(); } catch (e) { console.log('FAILED', name, String(e).split('\n')[0]); } }
(async () => {
  const { browser, page } = await launch({ width: 1440, height: 900 });
  await login(page, 'admin');
  await step('settings', async () => {
    await goto(page, '/admin/settings_ticket.php');
    await callout(page, [
      { selector: 'input[name=config_ticket_prefix]', n: 1, side: 'tr' },
      { selector: 'input[name=config_ticket_autoclose_hours]', n: 2, side: 'tr' },
      { selector: 'input[name=config_ticket_csat_enable]', n: 3, side: 'tr' },
    ]);
    await shot(page, `${G}/01-settings-ticketing`, { fullPage: true });
  });
  await step('status-edit', async () => {
    await goto(page, '/admin/ticket_status.php');
    await openModal(page, 'modals/ticket_status/ticket_status_edit.php?id=6', 'md');
    await shot(page, `${G}/02-edit-status`, { selector: MODAL });
    await closeModal(page);
  });
  await step('holiday-load', async () => {
    await goto(page, '/admin/holidays.php');
    await openModal(page, 'modals/holiday/holiday_load.php', 'md');
    await shot(page, `${G}/03-load-holidays`, { selector: MODAL });
    await closeModal(page);
  });
  await step('worksheet-field', async () => {
    await goto(page, '/admin/worksheet_template.php');
    const href = await page.evaluate(() => { const a = document.querySelector('a[href*="worksheet_template_details.php"]'); return a && a.getAttribute('href'); });
    if (href) { await goto(page, '/admin/' + href.replace(/^\//, '')); }
    const id = (page.url().match(/id=(\d+)/) || [])[1] || '1';
    await openModal(page, `modals/worksheet_template/worksheet_field_add.php?template_id=${id}`, 'md');
    await shot(page, `${G}/04-worksheet-field`, { selector: MODAL });
    await closeModal(page);
  });
  await step('labor-add', async () => {
    await goto(page, '/admin/labor_type.php');
    await openModal(page, 'modals/labor_type/labor_type_add.php', 'md');
    await shot(page, `${G}/05-new-labor-type`, { selector: MODAL });
    await closeModal(page);
  });
  await step('canned-add', async () => {
    await goto(page, '/admin/canned_responses.php');
    await openModal(page, 'modals/canned_response/canned_response_add.php', 'lg');
    await shot(page, `${G}/06-new-canned-response`, { selector: MODAL });
    await closeModal(page);
  });
  await browser.close();
})();
