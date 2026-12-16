<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Does not run imports or send real email. Run with a captured sendmail_path.
if (!getenv('IMPORT_ALERT_CAPTURE_DIR') || !str_contains((string) ini_get('sendmail_path'), getenv('IMPORT_ALERT_CAPTURE_DIR') . '/mail.sh')) {
    throw new RuntimeException('Set IMPORT_ALERT_CAPTURE_DIR and use its mail.sh as the captured sendmail_path.');
}
define('IMPORT_ALERT_TEST', true);
require __DIR__ . '/import-alerts.php';
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$report = ['started'=>'2026-12-16 03:00:00','finished'=>'2026-12-16 03:01:08','exit'=>1,'error'=>'','feeds'=>[
 ['id'=>44,'name'=>'Portal Inventory','status'=>'failed','processed_count'=>0,'row_count'=>0,'http_status'=>0,'started_at'=>'2026-12-16 03:00:00','finished_at'=>'2026-12-16 03:01:00','error_text'=>'Operation timed out after 60002 milliseconds with 0 bytes received'],
 ['id'=>45,'name'=>'SO Portal Lines','status'=>'complete','processed_count'=>2114,'row_count'=>2114,'http_status'=>200,'started_at'=>'2026-12-16 03:01:00','finished_at'=>'2026-12-16 03:01:08','error_text'=>null]
]];
check(import_alert_required($report), 'failure must alert');
check(!import_alert_required(['exit'=>0,'feeds'=>[['status'=>'complete','skipped'=>true]]]), 'successful unchanged feed must remain silent');
check(!import_alert_required(['exit'=>0,'feeds'=>[['status'=>'complete']]]), 'successful refresh must remain silent');
check(import_alert_required(['exit'=>255,'feeds'=>[]]), 'script crash must alert');
check(import_alert_required(['exit'=>0,'feeds'=>[['status'=>'failed']]]), 'failed feed must alert even if command exits zero');
$text=import_alert_message($report);
foreach(['Portal Inventory: FAILED','SO Portal Lines: COMPLETE','2114 / 2114','60002','zero row count'] as $expected) check(str_contains($text,$expected),$expected);
check(!str_contains(import_alert_safe_error('Failed https://user:pass@example.com/feed?token=abc'), 'pass'), 'URL credential redaction');
check(!str_contains(import_alert_safe_error('SQLSTATE password secret'), 'secret'), 'internal error redaction');
check(import_alert_deliver(['to'=>['admin@example.invalid','admin2@example.invalid'],'bcc'=>['copy@example.invalid'],'from'=>'sender@example.invalid'],$report),'capture transport');
$captured = file_get_contents(getenv('IMPORT_ALERT_CAPTURE_DIR') . '/message.eml');
foreach (['To: admin@example.invalid, admin2@example.invalid', 'Bcc: copy@example.invalid', 'From: RX Source Hub <sender@example.invalid>', 'Subject: [RX Source Hub] Scheduled import FAILED', 'Content-Type: text/plain; charset=UTF-8'] as $header) check(str_contains($captured, $header), 'captured header: ' . $header);
echo "PASS: mixed outcomes, row counts, failure diagnostics, redaction and captured delivery\n";
