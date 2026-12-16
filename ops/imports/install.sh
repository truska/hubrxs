#!/bin/sh
# Install versioned source outside the document root; no crontab modification.
set -eu
umask 007
SOURCE=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
if [ "$#" -ne 1 ]; then
    echo 'Usage: sh ops/imports/install.sh /absolute/site/root' >&2
    exit 1
fi
SITE=$1
case "$SITE" in /*) ;; *) echo 'Site root must be absolute.' >&2; exit 1 ;; esac
if [ ! -f "$SITE/web/tools/run_remote_imports.php" ]; then
    echo 'Expected site-root/web/tools/run_remote_imports.php not found.' >&2
    exit 1
fi
php -l "$SOURCE/import-alerts.php"
sh -n "$SOURCE/run-imports.sh"
mkdir -p "$SITE/private/cron/logs" "$SITE/private/cron/sessions"
chmod 770 "$SITE/private/cron" "$SITE/private/cron/logs" "$SITE/private/cron/sessions"
for name in import-alerts.php run-imports.sh; do
    cp "$SOURCE/$name" "$SITE/private/cron/$name.new"
    chmod 660 "$SITE/private/cron/$name.new"
    mv "$SITE/private/cron/$name.new" "$SITE/private/cron/$name"
done
chmod 770 "$SITE/private/cron/run-imports.sh"
echo "Installed import runner in $SITE/private/cron."
echo 'Existing logs, recipient cache and crontab were preserved. No imports or emails were triggered.'
