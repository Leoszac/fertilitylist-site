<?php
// FertilityList — "CDC data update" email alerts signup.
// Stores email + language + source page + UTC time in ~/fl-data/subscribers.csv,
// OUTSIDE public_html (the deploy rsync --delete would wipe anything inside it).
// No IP address, no cookies. Single list; used only for data-update emails.
declare(strict_types=1);

function back(string $lang, string $status): void {
  $base = $lang === 'es' ? '/es/alertas/' : '/alerts/';
  header('Location: ' . $base . '?s=' . $status, true, 303);
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  http_response_code(405);
  header('Allow: POST');
  header('Content-Type: text/plain; charset=utf-8');
  echo "POST only\n";
  exit;
}

$lang = (($_POST['lang'] ?? 'en') === 'es') ? 'es' : 'en';
// Spam traps: hidden field must stay empty; form must be open for >= 3 seconds.
if (!empty($_POST['website'] ?? '')) back($lang, 'ok');
$ts = (int)($_POST['ts'] ?? 0);
if ($ts > 0 && (time() - intdiv($ts, 1000)) < 3) back($lang, 'ok');

$email = strtolower(trim((string)($_POST['email'] ?? '')));
if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) back($lang, 'invalid');
if (($_POST['consent'] ?? '') !== 'yes') back($lang, 'consent');

$src = (string)($_POST['src'] ?? '');
if (!preg_match('#^/[a-z0-9/_\-]{0,150}$#', $src)) $src = '';

$dir = dirname((string)$_SERVER['DOCUMENT_ROOT']) . '/fl-data';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) back($lang, 'error');
$file = $dir . '/subscribers.csv';
$fh = fopen($file, 'c+');
if ($fh === false) back($lang, 'error');
flock($fh, LOCK_EX);
$exists = false;
while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
  if (isset($row[1]) && $row[1] === $email) { $exists = true; break; }
}
if (!$exists) {
  fseek($fh, 0, SEEK_END);
  if (ftell($fh) === 0) fputcsv($fh, ['subscribed_at_utc', 'email', 'lang', 'source_page'], ',', '"', '');
  fputcsv($fh, [gmdate('Y-m-d\TH:i:s\Z'), $email, $lang, $src], ',', '"', '');
}
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);
@chmod($file, 0600);
back($lang, 'ok');
