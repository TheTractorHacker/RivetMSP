// Settings reference, area 10: Backups, updates, jobs and server maintenance.
// Read-only against the shared demo: pages are opened and photographed, nothing is saved or run.
//   NODE_PATH=$(npm root -g) DEMO_URL=http://127.0.0.1:8090 node docs/user-guide/tools/capture/reference-operations.cjs
//   (GUIDE_CLEAN=1 for the call-out-free copies in images-clean/reference/operations/)
const { launch, login, shot, goto, callout, clearCallouts } = require('../lib.cjs');
const g = 'reference/operations';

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
  const { browser, page } = await launch({ width: 1500, height: 900 });
  page.setDefaultTimeout(60000);
  await login(page, 'admin');

  await goto(page, '/admin/backup.php');
  await clean(page, 'backup');
  await mark(page, 'ug-sched', '.card', 'Scheduled Backups');
  await callout(page, [
    { selector: '#backup_auto', n: 1, side: 'tr' },
    { selector: 'select[name=config_backup_frequency]', n: 2, side: 'tr' },
    { selector: 'input[name=config_backup_passphrase]', n: 3, side: 'tr' },
    { selector: '#backup_allow_unencrypted', n: 4, side: 'tr' },
    { selector: 'button[name=backup_master_key]', n: 5, side: 'tr' },
  ]);
  await shot(page, `${g}/01-backup-schedule`);
  await clearCallouts(page);

  await mark(page, 'ug-s3', '.card', 'Remote Storage');
  await shot(page, `${g}/02-backup-remote-storage`, { selector: '#ug-s3' });

  await shot(page, `${g}/03-backup-recovery-alerts`, { selector: '#restore-drill' });

  await goto(page, '/admin/cron.php');
  await clean(page, 'cron');
  await shot(page, `${g}/04-scheduled-jobs`);

  await goto(page, '/admin/settings_redis.php');
  await clean(page, 'redis');
  await shot(page, `${g}/05-redis`, { fullPage: true });

  await goto(page, '/admin/update.php');
  await clean(page, 'update');
  await shot(page, `${g}/06-update-channel`, { selector: '#update-channel' });

  await goto(page, '/admin/app_log.php');
  await clean(page, 'app log');
  await callout(page, [
    { selector: 'input[name=q]', n: 1, side: 'tr' },
    { selector: 'select[name=type] + .select2', n: 2, side: 'tr' },
    { selector: 'select[name=category] + .select2', n: 3, side: 'tr' },
  ]);
  await shot(page, `${g}/07-app-log`);
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
