<?php
// MSP-DATA-3 / MSP-TENANT-4: new uploads get an unguessable 128-bit random name (no content hash, no 8-bit suffix).
// MSP-DATA-5: image-only endpoints verify the bytes (finfo + getimagesize) and the extension/type agreement.
// Run: php tests/msp_rt1121_data_3_5_uploads.php   (no database; extracts the two functions from functions.php)
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$src = file_get_contents($root . '/functions.php');
foreach (['checkFileUpload', 'checkImageUpload'] as $fn) {
    if (preg_match('/\nfunction ' . $fn . '\(.*?\n\}\n/s', $src, $m)) { eval($m[0]); } else { echo "note: $fn is not defined in functions.php\n"; }
}
$d = sys_get_temp_dir() . '/rt1121_up_' . bin2hex(random_bytes(3)); mkdir($d);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
$jpg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
$mk = function (string $name, string $bytes) use ($d): array { $p = $d . '/' . bin2hex(random_bytes(4)); file_put_contents($p, $bytes); return ['name' => $name, 'tmp_name' => $p, 'size' => strlen($bytes)]; };

// ---- DATA-3 / TENANT-4: naming
$names = [];
for ($i = 0; $i < 50; $i++) { $names[] = checkFileUpload($mk('a.png', $png), ['png']); }
$ok('names are 32 hex chars + extension', count(array_filter($names, fn ($n) => is_string($n) && preg_match('/^[0-9a-f]{32}\.png$/', $n))) === 50);
$ok('50 uploads of the SAME bytes give 50 different names', count(array_unique($names)) === 50);
$ok('the name does not contain the md5 of the content', !str_contains($names[0], md5($png)) && substr($names[0], 0, 32) !== md5($png));
$ok('no content-derived prefix at all (old format was md5 + 2 hex = 34 chars before the dot)', strlen(explode('.', $names[0])[0]) === 32);
$ok('a disallowed extension is still refused', checkFileUpload($mk('a.php', 'x'), ['png']) === false);
$ok('a missing upload is still refused', checkFileUpload(['name' => '', 'tmp_name' => '', 'size' => 0], ['png']) === false);
$ok('every caller regex used in the app (^[a-zA-Z0-9]+\\.[a-zA-Z0-9]+$) accepts the new name', (bool) preg_match('/^[a-zA-Z0-9]+\.[a-zA-Z0-9]+$/', $names[0]) && (bool) preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9]+$/', $names[0]));
$ok('email attachment / holding-file names are random too (no md5(uniqid(rand())) left)', !str_contains($src, 'md5(uniqid(rand()'));

// ---- DATA-5: image bytes
if (!function_exists('checkImageUpload')) { $ok('checkImageUpload exists', false); exit(1); }
$img = ['jpg', 'jpeg', 'gif', 'png', 'webp'];
$ok('a real PNG named .png is accepted', is_string(checkImageUpload($mk('shot.png', $png), $img)));
$ok('a real GIF named .gif is accepted', is_string(checkImageUpload($mk('a.gif', $gif), $img)));
$ok('a real JPEG named .jpg and .jpeg is accepted', is_string(checkImageUpload($mk('a.jpg', $jpg), $img)) && is_string(checkImageUpload($mk('a.JPEG', $jpg), $img)));
$ok('JSON named shot.png is refused (the red-team PoC)', checkImageUpload($mk('shot.png', '{"a":1}'), $img) === false);
$ok('HTML with script named .jpg is refused', checkImageUpload($mk('x.jpg', '<html><script>alert(1)</script>'), $img) === false);
$ok('SVG named .png is refused', checkImageUpload($mk('x.png', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'), $img) === false);
$ok('PHP source named .png is refused', checkImageUpload($mk('x.png', '<?php system($_GET[0]);'), $img) === false);
$ok('a GIF named .png is refused (type/extension mismatch)', checkImageUpload($mk('x.png', $gif), $img) === false);
$ok('PNG magic bytes followed by script, not a parsable image, is refused', checkImageUpload($mk('x.png', substr($png, 0, 8) . '<script>alert(1)</script>'), $img) === false);
$ok('a PDF named .png is refused', checkImageUpload($mk('x.png', "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF"), $img) === false);
$ok('a PDF is accepted only where the endpoint allows pdf (expense receipts)', checkImageUpload($mk('r.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"), array_merge($img, ['pdf'])) !== false);
$ok('a non-PDF named .pdf is refused on the expense list', checkImageUpload($mk('r.pdf', '{"a":1}'), array_merge($img, ['pdf'])) === false);
$ok('svg can never be allowed through this helper', checkImageUpload($mk('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), ['svg']) === false);
$ok('an empty tmp_name / a missing file is refused', checkImageUpload(['name' => 'a.png', 'tmp_name' => $d . '/none', 'size' => 5], $img) === false && checkImageUpload(['name' => 'a.png', 'tmp_name' => '', 'size' => 5], $img) === false);

// ---- every image-only endpoint uses the helper; general attachment endpoints keep the permissive checker
$imageOnly = ['admin/post/settings_theme.php', 'admin/post/settings_portal_branding.php', 'admin/post/users.php', 'admin/post/settings_company.php', 'agent/user/post/profile.php',
    'agent/post/contact.php', 'agent/post/location.php', 'agent/post/rack.php', 'agent/post/asset.php', 'agent/post/expense.php', 'agent/ticket_attachment_upload.php'];
foreach ($imageOnly as $f) { $s = file_get_contents("$root/$f"); $ok("$f: image-only upload goes through checkImageUpload()", str_contains($s, 'checkImageUpload(') && !preg_match('/checkFileUpload\(\$_FILES\[[^\]]+\], (?:array\(|\$allowed)/', $s)); }
foreach (['agent/post/file.php', 'client/post.php', 'agent/post/ticket.php'] as $f) { $ok("$f: general attachment uploads are unchanged", !str_contains(file_get_contents("$root/$f"), 'checkImageUpload(')); }
array_map('unlink', glob("$d/*")); rmdir($d);
exit($fail ? 1 : 0);
