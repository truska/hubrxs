#!/bin/sh
# Called daily at 03:00 by the operator's crontab. Server timezone: Etc/UTC.
umask 007
SITE=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd) || exit 1
CRON_DIR="$SITE/private/cron"
PATH=/usr/bin:/bin
export PATH
TZ=Etc/UTC
export TZ

# Keep 30 days of private daily logs.
find "$CRON_DIR/logs" -type f -name 'imports-*.log' -mtime +30 -delete
exec >> "$CRON_DIR/logs/imports-$(date -u +%F).log" 2>&1
exec 9> "$CRON_DIR/imports.lock"
if ! flock -n 9; then
    echo "$(date -u '+%FT%TZ') SKIP: a scheduled import is already running."
    exit 0
fi
cd "$SITE/web" || exit 1
echo "$(date -u '+%FT%TZ') START: all active imports, sequentially."
/usr/bin/php -d "session.save_path=$CRON_DIR/sessions" "$CRON_DIR/import-alerts.php"
result=$?
echo "$(date -u '+%FT%TZ') FINISH: exit status $result."
exit "$result"
