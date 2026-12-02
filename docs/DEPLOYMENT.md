# Deployment

> The application has been built and tested on DDEV (local) and in CI only. The steps below are a checklist for a production-like environment; they have **not** been executed against a real production host as part of this project.

## Requirements

PHP 8.3+ (gd, pdo_mysql, xml, mbstring, intl, zip, opcache), MariaDB 10.11+ / MySQL 8, a web server with Drupal rewrite rules, Composer 2, HTTPS, an SMTP relay, cron.

## Build

```bash
composer install --no-dev --optimize-autoloader --no-interaction
```
The theme's compiled CSS/JS/fonts are committed; no Node build is needed on the server.

## Settings

`web/sites/default/settings.php` is committed and secret-free. Provide per-environment values in `web/sites/default/settings.local.php` (never committed) or environment variables:

```php
<?php
$databases['default']['default'] = [
  'driver' => 'mysql', 'host' => getenv('DB_HOST'), 'database' => getenv('DB_NAME'),
  'username' => getenv('DB_USER'), 'password' => getenv('DB_PASSWORD'), 'prefix' => '',
];
$settings['hash_salt'] = getenv('HRFLOW_HASH_SALT');      // 64+ random chars
$settings['trusted_host_patterns'] = ['^hrflow\.example\.org$'];
$settings['file_private_path'] = '/var/lib/hrflow/private'; // outside the docroot, writable by PHP only
$config['system.logging']['error_level'] = 'hide';
$settings['skip_permissions_hardening'] = FALSE;
```

## First install

```bash
drush site:install --existing-config -y --account-name=admin --account-mail=ops@example.org
# Do NOT run hrflow:seed in production. Uninstall the demo module instead:
drush pm:uninstall hrflow_demo -y
```
Create departments (Structure → Taxonomy → Departments: top-level terms are departments, children are divisions), create accounts or connect SSO, and set each manager's **HRFlow department** on their user account.

## Subsequent releases

```bash
git pull && composer install --no-dev -o
drush deploy        # updatedb + config:import + cache:rebuild + deploy hooks
drush hrflow:audit-verify
```

## Operations

- **Cron** every 5–15 minutes (`drush cron`): cleans temporary files and flood records.
- **Email**: install and configure an SMTP transport (e.g. Symfony Mailer module) — DDEV uses Mailpit.
- **Backups**: database and the private files directory, encrypted, with tested restores.
- **Audit log**: forward `hrflow_audit_log` to a SIEM or write-once storage; run `drush hrflow:audit-verify` on a schedule and alert on failure.
- **Retention**: decide a retention period for submissions and documents (Webform supports purging) and document it in the privacy notice.
- **Hardening**: HTTPS only + HSTS at the web server, keep Drupal core/contrib updated (`composer audit`), restrict `/admin` by network if possible, enable two-factor authentication or SSO for reviewer roles.
