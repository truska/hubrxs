<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/** Private CLI runner; no web route. */
function import_alert_message(array $report): string {
    $lines = [
        'The scheduled RX Source Hub import did not complete successfully.',
        'Started (GMT): ' . $report['started'],
        'Finished (GMT): ' . $report['finished'],
        'Command exit status: ' . $report['exit'],
        '',
    ];
    foreach ($report['feeds'] as $feed) {
        $lines[] = $feed['name'] . ': ' . strtoupper($feed['status']);
        $lines[] = '  Fetch ID: ' . ($feed['id'] ?? 'not available');
        $lines[] = '  Rows processed / received: ' . ($feed['processed_count'] ?? 'unknown') . ' / ' . ($feed['row_count'] ?? 'unknown');
        $lines[] = '  HTTP status: ' . ($feed['http_status'] ?: 'not available');
        $lines[] = '  Started / finished (database time): ' . ($feed['started_at'] ?? 'unknown') . ' / ' . ($feed['finished_at'] ?? 'not finished');
        if (!empty($feed['skipped'])) $lines[] = '  Feed unchanged; processing skipped.';
        if (!empty($feed['error_text'])) $lines[] = '  Error: ' . import_alert_safe_error($feed['error_text']);
        $lines[] = '';
    }
    if (!empty($report['error'])) $lines[] = 'Runner error: ' . import_alert_safe_error($report['error']);
    $lines[] = 'A zero row count on a failed download does not mean the source feed was empty.';
    $lines[] = 'Check Admin > Import sources: https://hub.rxsource.com/admin/import-sources.php';
    $lines[] = 'Private server log: /var/www/hub.rxsource.com/private/cron/logs/imports-' . substr($report['started'], 0, 10) . '.log';
    $lines[] = 'Source JSON and credentials are not attached.';
    return implode("\n", $lines) . "\n";
}

function import_alert_safe_error(string $error): string {
    // Do not disclose credentials, SQL parameters or remote URL query strings.
    $error = preg_replace('~https?://[^\s]+~i', '[remote URL omitted]', $error);
    if (preg_match('/SQLSTATE|password|passwd|secret|token|authorization/i', $error)) {
        return 'Internal error details withheld; inspect the private server log.';
    }
    return substr(str_replace(["\r", "\n"], ' ', $error), 0, 1500);
}

function import_alert_required(array $report): bool {
    if ($report['exit'] !== 0) return true;
    foreach ($report['feeds'] as $feed) {
        if ($feed['status'] !== 'complete') return true;
    }
    return false;
}

function import_alert_deliver(array $config, array $report): bool {
    if (!$config['to']) {
        error_log('IMPORT ALERT ERROR: no valid super-admin email recipients available.');
        return false;
    }
    $headers = ['MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'From: RX Source Hub <' . $config['from'] . '>'];
    if ($config['bcc']) $headers[] = 'Bcc: ' . implode(', ', $config['bcc']);
    $ok = mail(implode(', ', $config['to']), '[RX Source Hub] Scheduled import FAILED', import_alert_message($report), implode("\r\n", $headers));
    error_log($ok ? 'Import failure alert accepted by local mail service.' : 'IMPORT ALERT ERROR: local mail service rejected the alert.');
    return $ok;
}

if (defined('IMPORT_ALERT_TEST')) return;
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0007);
$cache = __DIR__ . '/alert-recipients.json';
$config = is_file($cache) ? (json_decode(file_get_contents($cache), true) ?: []) : [];
$report = ['started' => gmdate('Y-m-d H:i:s'), 'finished' => '', 'exit' => 1, 'feeds' => [], 'error' => ''];
$finished = false;
register_shutdown_function(static function () use (&$finished, &$report, &$config) {
    if ($finished) return;
    $report['finished'] = gmdate('Y-m-d H:i:s');
    $report['error'] = 'Import runner stopped unexpectedly. Check the private log for details.';
    if (!empty($config)) import_alert_deliver($config, $report);
});
try {
    require_once __DIR__ . '/../../web/includes/app/user_requests.php';
    if (!$DB_OK || !($pdo instanceof PDO)) throw new RuntimeException('Database unavailable; imports could not start.');
    $validEmails = static function (string $value): array {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;]+/', $value)), static fn($v) => (bool) filter_var($v, FILTER_VALIDATE_EMAIL))));
    };
    $from = (string) hub_pref('prefEmailFrom', hub_pref('prefEmailSendFrom', 'no-reply@hub.rxsource.com'));
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) $from = 'no-reply@hub.rxsource.com';
    $config = ['to' => hub_user_approval_recipients(), 'bcc' => $validEmails((string) hub_pref('prefEmailBCC', '')), 'from' => $from];
    if (file_put_contents($cache, json_encode($config, JSON_PRETTY_PRINT), LOCK_EX) === false) throw new RuntimeException('Unable to save fallback alert recipients.');
    chmod($cache, 0660);
    $lastId = (int) $pdo->query('SELECT COALESCE(MAX(id),0) FROM hub_import_fetch')->fetchColumn();
    $command = [PHP_BINARY, '-d', 'session.save_path=' . __DIR__ . '/sessions', __DIR__ . '/../../web/tools/run_remote_imports.php'];
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => STDOUT, 2 => STDERR], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Unable to start import command.');
    $report['exit'] = proc_close($process);
    $q = $pdo->prepare('SELECT f.*, s.name FROM hub_import_fetch f JOIN hub_import_source s ON s.id=f.source_id WHERE f.id > ? AND f.triggered_by IS NULL ORDER BY f.id');
    $q->execute([$lastId]);
    $report['feeds'] = $q->fetchAll(PDO::FETCH_ASSOC);
    if ($report['exit'] !== 0 && !$report['feeds']) $report['error'] = 'Import command failed before any feed results were recorded; see private log.';
} catch (Throwable $e) {
    error_log('Import runner error: ' . $e->getMessage());
    $report['error'] = $e->getMessage();
    $report['exit'] = 1;
}
$report['finished'] = gmdate('Y-m-d H:i:s');
$finished = true;
if (import_alert_required($report)) {
    if (!$config || !import_alert_deliver($config, $report)) error_log('IMPORT ALERT ERROR: notification could not be sent; inspect server mail and recipient configuration.');
}
exit($report['exit']);
