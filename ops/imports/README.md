# Scheduled imports and failure email

This directory is the versioned source for the CLI scripts installed outside the
public document root. Do not edit the installed copies in private/cron. Make
changes in development, commit/review them, deploy the repository, then reinstall:

    sh ops/imports/install.sh /var/www/hub.rxsource.com

For development, supply that environment's own site root, containing web/ and
private/. The installer does not run imports, send mail or edit crontabs. The
runner resolves its site root from its installed location. Keep this directory's
.htaccess denial rule; PHP files also reject non-CLI requests.

The existing live operator crontab contains:

    0 3 * * * /bin/sh /var/www/hub.rxsource.com/private/cron/run-imports.sh

The live server uses Etc/UTC, hence 03:00 GMT all year. If deploying on a different
server, verify the cron daemon timezone before installing a schedule. Do not
schedule development imports against production feeds or email recipients.

The runner invokes tools/run_remote_imports.php, which processes active sources
sequentially. flock prevents concurrent scheduled runs, but does not cover admin
page runs. Imports respect the private/imports.paused marker. No retry is added.
Daily logs are private/cron/logs/imports-YYYY-MM-DD.log and retained for 30 days.

A failed command, failed feed or unexpected PHP runner shutdown attempts one
combined plain-text email. Recipients are enabled, non-archived super_admin
accounts. BCC uses prefEmailBCC. Successful/unchanged runs remain silent. Email
includes per-feed status, fetch ID, processed/received counts, HTTP status,
timing and sanitized errors. Raw source JSON and credentials are not attached.
The last recipient settings are cached privately for database-outage alerts.
Host/cron outages or mail delivery failures require external monitoring.

No runtime data belongs in Git: recipient cache, credentials, mail captures,
sessions, import JSON, project recovery backups and crontab snapshots stay on the
server. Database project cleanup is a live data change, not a migration to replay.

## Validation without sending email or importing

    php -l ops/imports/import-alerts.php
    sh -n ops/imports/run-imports.sh
    sh -n ops/imports/install.sh

The test-import-alerts.php test must be run with a captured sendmail_path; it
uses example.invalid recipients and never invokes imports. Example:

    capture=$(mktemp -d)
    printf '#!/bin/sh\ncat > "%s/message.eml"\n' "$capture" > "$capture/mail.sh"
    IMPORT_ALERT_CAPTURE_DIR="$capture" php -d "sendmail_path=/bin/sh $capture/mail.sh" ops/imports/test-import-alerts.php
    cat "$capture/message.eml"
    rm -r "$capture"

Tests cover failed/successful/unchanged outcomes, script crashes, row counts,
error redaction and mail headers. Test actual inbox delivery only by explicit
operator request, with a clearly marked test and selected recipients.

The live import pause safeguard in includes/app/imports/remote_sources.php was
also preserved on this branch; it predated the December cron/email work.
