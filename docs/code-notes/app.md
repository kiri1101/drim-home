# Notes: app

## `app/helpers.php`

**`platform_setting()`**

Read a platform setting: the admin-set DB override when present, otherwise
the static config default. Symmetric with Laravel's config() helper —
keys mirror config dot-paths (e.g. `subscription.grace_days`).
