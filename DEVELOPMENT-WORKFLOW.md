# Source changes must originate in development

All application and operational code changes must be implemented and tested in
development, committed to Git, then deployed through the agreed release process.
Do not edit code directly in the production checkout or private runtime scripts.
This rule was explicitly established by the operator on 16 December 2026.

The production public checkout is /var/www/hub.rxsource.com/web. Its private
runtime is /var/www/hub.rxsource.com/private. Development is on a separate server
at /var/www/dev-hubrxs.witecanvas.com/web. Integrate reviewed and validated changes
into main and push to origin before coordinating a live deployment.

The preservation branch fix/scheduled-import-failure-alerts captures the existing
production cron/email implementation and earlier import-pause safeguard. Review
and integrate this branch in development before the next deployment. Follow
ops/imports/README.md to install runtime scripts outside the document root.
No production database changes or runtime files belong in that deployment.
