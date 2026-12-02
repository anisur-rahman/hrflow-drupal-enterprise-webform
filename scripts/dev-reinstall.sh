#!/usr/bin/env bash
# Development helper: wipe and rebuild the site from module config (not from
# config/sync). Use scripts/install.sh for the normal, reproducible install.
set -euo pipefail
cd "$(dirname "$0")/.."
ddev drush site:install standard --site-name="HRFlow Enterprise eForms" --account-name=admin --account-mail=admin@example.invalid --site-mail=noreply@example.invalid \
  --account-pass="$(openssl rand -hex 16)" -y
ddev drush en webform webform_ui inline_form_errors hrflow_site hrflow_demo -y
if [ -d web/themes/custom/hrflow_uswds ]; then
  ddev drush theme:enable hrflow_uswds -y
  ddev drush config:set system.theme default hrflow_uswds -y
fi
ddev drush hrflow:seed
