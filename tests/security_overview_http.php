<?php
// Security Overview, Findings and Threat detections: real pages and handler over HTTP on a SCRATCH database, with findings of two clients.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_overview_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 4, role_name = 'ViewOnly', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $mod, user_role_permission_level = 1");
foreach ([[5, 'Alpha Co'], [6, 'Beta Co']] as [$id, $n]) { $m->query("INSERT INTO clients SET client_id = $id, client_name = '$n', client_created_at = NOW()"); }
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$view = scratchMkUser($app, 'Vic', 'vic@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 4 WHERE user_id = $view");
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($tech, 5), ($view, 5)");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1");
$j = $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true, 'wazuh' => true]));
$m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
foreach ([[12, 'alpha-pc', 5], [13, 'beta-pc', 6]] as [$id, $h, $c]) { $m->query("INSERT INTO endpoint_agent_devices SET device_id = $id, install_id = UUID(), hostname = '$h', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); }
foreach ([5, 6] as $c) { $m->query("INSERT INTO security_integration SET client_id = $c, provider = 'wazuh', enabled = 1, settings_json = '{}', created_at = NOW(), updated_at = NOW()"); }
$m->query("INSERT INTO security_provider_health SET client_id = 5, provider = 'wazuh', status = 'ok', message = '', checked_at = NOW()");
$m->query("INSERT INTO security_provider_health SET client_id = 6, provider = 'wazuh', status = 'down', message = 'beta manager unreachable', checked_at = NOW()");
$f = fn (int $c, int $d, string $sev, string $kind, string $title, string $status, string $ext, string $ref = '') => $m->query("INSERT INTO security_finding SET client_id = $c, provider = 'wazuh', external_id = '$ext', device_id = $d, severity = '$sev', kind = '$kind', title = '" . $m->real_escape_string($title) . "', ref_url = '" . $m->real_escape_string($ref) . "', first_seen = NOW(), last_seen = NOW(), status = '$status'");
$f(5, 12, 'critical', 'malware', 'Alpha trojan found', 'open', 'a1', 'https://wazuh.example.test/app/a1');
$f(5, 12, 'high', 'vulnerability', 'Alpha CVE-2026-0001 <script>alert(1)</script>', 'open', 'a2', 'javascript:alert(1)');
$f(5, 12, 'low', 'sca', 'Alpha old check', 'resolved', 'a3');
$f(6, 13, 'critical', 'malware', 'Beta ransomware', 'open', 'b1');
foreach (['ada', 'tess', 'vic'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }

[$st, , $b] = scratchHttp($app, 'GET', '/agent/security.php', null, 'ada');
$ok("admin: Overview renders all clients ($st)", $st === 200 && str_contains($b, 'Security overview') && str_contains($b, 'Alpha Co') && str_contains($b, 'Beta Co') && str_contains($b, 'beta manager unreachable'));
$ok('admin: the strip has Overview, Wazuh, Threat detections and Findings', (bool) preg_match('#rmm-group-tabs.*href="/agent/security.php".*href="/agent/security_wazuh.php".*href="/agent/security_threats.php".*href="/agent/security_findings.php"#s', $b));
$ok('admin: two critical findings, one down connection', (bool) preg_match('#rmmx-kpi-value[^>]*>2</span><span class="rmmx-kpi-label[^>]*>Critical findings#', $b));
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security.php', null, 'tess');
$ok("technician scoped to Alpha: Overview shows Alpha only ($st)", $st === 200 && str_contains($b, 'Alpha') && !str_contains($b, 'Beta Co') && !str_contains($b, 'beta manager') && !str_contains($b, 'Beta ransomware'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security.php?client_id=6', null, 'tess');
$ok('technician asking for Beta Co sees no Beta data', !str_contains($b, 'beta manager') && !str_contains($b, 'beta-pc') && !str_contains($b, 'Beta ransomware'));

[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php', null, 'tess');
$ok("technician: Findings lists Alpha findings, never Beta ($st)", $st === 200 && str_contains($b, 'Alpha trojan found') && str_contains($b, 'Alpha old check') && !str_contains($b, 'Beta ransomware'));
$ok('finding text is escaped; a non-https ref is not a link; an https ref is', !str_contains($b, '<script>alert(1)') && str_contains($b, '&lt;script&gt;') && !str_contains($b, 'href="javascript:') && str_contains($b, 'href="https://wazuh.example.test/app/a1"'));
$ok('the device is named', str_contains($b, 'alpha-pc'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php?client_id=5&status=open', null, 'tess');
$ok('status filter hides the resolved finding', str_contains($b, 'Alpha trojan found') && !str_contains($b, 'Alpha old check'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php?client_id=5&min_severity=critical', null, 'tess');
$ok('severity filter keeps only critical', str_contains($b, 'Alpha trojan found') && !str_contains($b, 'CVE-2026-0001'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php?client_id=5&status=bogus&min_severity=%27%3Bdrop', null, 'tess');
$ok('bad filter values are ignored (no error)', str_contains($b, 'Alpha trojan found'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_threats.php', null, 'tess');
$ok('Threat detections: only the malware, not the CVE', str_contains($b, 'Alpha trojan found') && !str_contains($b, 'CVE-2026-0001') && !str_contains($b, 'Alpha old check'));
// A detection older than hundreds of newer findings of another kind is still listed, and a cut list says so.
$f(5, 12, 'high', 'threat', 'Old buried detection', 'open', 'buried');
$m->query("UPDATE security_finding SET last_seen = DATE_SUB(NOW(), INTERVAL 9 DAY) WHERE external_id = 'buried'");
for ($n = 0; $n < 520; $n++) { $f(5, 12, 'critical', 'vulnerability', "Filler $n", 'open', "fill$n"); }
[, , $tb] = scratchHttp($app, 'GET', '/agent/security_threats.php?client_id=5', null, 'tess');
$ok('Threat detections: an older detection is not pushed out by newer findings of other kinds', str_contains($tb, 'Old buried detection') && !str_contains($tb, 'Filler 1<') && !str_contains($tb, 'No detections'));
[, , $tb] = scratchHttp($app, 'GET', '/agent/security_findings.php?client_id=5', null, 'tess');
$ok('Findings: a cut list says how many it shows of how many', (bool) preg_match('/Showing the most severe 200 of 5\d\d\./', $tb));
$want = (int) $m->query("SELECT COUNT(*) FROM security_finding WHERE client_id = 5 AND status = 'open'")->fetch_row()[0];
$ok('Findings: the tab badge is the real open count, not the rows shown', $want > 200 && str_contains($tb, '"security_findings.php":' . $want));
// The link to all deployments is offered only to people who can open that page.
$m->query("INSERT INTO security_config_deployment SET client_id = 5, revision_id = 1, state = 'draft', created_by = 1, created_at = NOW()");
[, , $ova] = scratchHttp($app, 'GET', '/agent/security.php?client_id=5', null, 'ada');
[, , $ovt] = scratchHttp($app, 'GET', '/agent/security.php?client_id=5', null, 'tess');
$ok('All deployments: an administrator gets the link, a technician does not', str_contains($ova, 'All deployments') && !str_contains($ovt, 'All deployments'));
[$dst, , $deny] = scratchHttp($app, 'GET', '/admin/config_deployments.php', null, 'tess');
$ok("the refusal says why in plain words ($dst)", $dst === 403 && str_contains($deny, 'access to this page') && str_contains($deny, 'for administrators only') && !str_contains($deny, 'Tell your admin'));
$m->query("DELETE FROM security_config_deployment");
// A connection nothing has checked yet is in the Overview table.
$m->query("INSERT INTO clients SET client_id = 7, client_name = 'Gamma Co', client_created_at = NOW()");
$m->query("INSERT INTO security_integration SET client_id = 7, provider = 'wazuh', enabled = 1, created_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()");
[, , $ov] = scratchHttp($app, 'GET', '/agent/security.php', null, 'ada');
$ok('Overview: a never-checked connection is listed with its state', str_contains($ov, 'Gamma Co') && str_contains($ov, 'Configured, never synced'));
[, , $ov] = scratchHttp($app, 'GET', '/agent/security.php', null, 'tess');
$ok('Overview: and never for a client out of the technician\'s scope', !str_contains($ov, 'Gamma Co'));
$m->query("DELETE FROM security_integration WHERE client_id = 7"); $m->query("DELETE FROM clients WHERE client_id = 7");
[, , $tb] = scratchHttp($app, 'GET', '/agent/security_findings.php?client_id=6', null, 'tess');
$ok('Findings: a client outside the technician\'s scope shows nothing of it', !str_contains($tb, 'Beta '));
$m->query("DELETE FROM security_finding WHERE external_id = 'buried' OR external_id LIKE 'fill%'");

// status changes
$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/security_findings.php', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$act = fn (string $who, array $f) => scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrfOf($who), 'return' => '/agent/security_findings.php', 'action' => 'set_finding_status'] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . '/agent/security_findings.php']);
$id = fn (string $ext) => (int) $m->query("SELECT id FROM security_finding WHERE external_id = '$ext'")->fetch_row()[0];
$status = fn (string $ext) => (string) $m->query("SELECT status FROM security_finding WHERE external_id = '$ext'")->fetch_row()[0];
[, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php', null, 'tess');
$ok('technician (RMM 2) sees action buttons', str_contains($b, 'value="set_finding_status"') && str_contains($b, '>Acknowledge</button>'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php', null, 'vic');
$ok('viewer (RMM 1) sees the findings but no action buttons', str_contains($b, 'Alpha trojan found') && !str_contains($b, 'set_finding_status'));
$act('tess', ['client_id' => 5, 'finding_id' => $id('a1'), 'status' => 'acknowledged']);
$ok('technician acknowledges an Alpha finding', $status('a1') === 'acknowledged');
$act('vic', ['client_id' => 5, 'finding_id' => $id('a2'), 'status' => 'resolved']);
$ok('viewer cannot change a status', $status('a2') === 'open');
$act('tess', ['client_id' => 6, 'finding_id' => $id('b1'), 'status' => 'resolved']);
$ok('technician cannot change a Beta finding (client out of scope)', $status('b1') === 'open');
$act('tess', ['client_id' => 5, 'finding_id' => $id('b1'), 'status' => 'resolved']);
$ok("a Beta finding id sent with Alpha's client id is not touched either", $status('b1') === 'open');
$act('tess', ['client_id' => 5, 'finding_id' => $id('a2'), 'status' => 'bogus']);
$ok('an invalid status is refused', $status('a2') === 'open');
$act('ada', ['client_id' => 6, 'finding_id' => $id('b1'), 'status' => 'resolved']);
$ok('admin resolves a Beta finding', $status('b1') === 'resolved');
$ok('the status change is audited with the person', (int) $m->query("SELECT COUNT(*) FROM audit_events WHERE event_type = 'security.finding.status_changed'")->fetch_row()[0] >= 2);

// switch off
$j = $m->real_escape_string(json_encode(['security_config' => true]));
$m->query("UPDATE endpoint_agent_settings SET features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php', null, 'ada');
$ok("providers off: Findings says switched off ($st)", in_array($st, [200, 403], true) && str_contains($b, 'switched off') && !str_contains($b, 'Alpha trojan'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
