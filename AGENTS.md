# RX Source Hub — development and live workflow

The operator requires all application and operational code changes to be made
and tested in development, committed to Git, and deployed through the agreed
release process. **Do not edit code directly on the live server.**

The checkout at /var/www/hub.rxsource.com/web serves the live site. Read-only
diagnosis is permitted. Ask for the development location if it is unknown.
Do not infer authorization for live source edits from server access.

An isolated private checkout may be used to preserve existing live-only changes
on a separate Git branch. Do not deploy that branch, switch live branches or
merge to main without the agreed workflow. Production data changes and scheduled
operations require appropriate operator authorization separately.

Never commit credentials, recipient caches, sessions, source JSON, mail captures,
database backups or production recovery copies. Cron source and deployment
instructions belong in ops/imports; installed private/cron files are runtime
copies and must not be edited as the source of future changes.
