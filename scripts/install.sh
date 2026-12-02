#!/usr/bin/env bash
#
# Reproducible local install of HRFlow Enterprise eForms on DDEV.
#
# Installs Drupal from the exported configuration in config/sync, then seeds
# synthetic demonstration data. Safe by default: refuses to overwrite an
# existing installation unless --force is given.
#
# Usage: bash scripts/install.sh [--force] [--no-demo]
set -euo pipefail
cd "$(dirname "$0")/.."

FORCE=0
DEMO=1
for arg in "$@"; do
  case "$arg" in
    --force) FORCE=1 ;;
    --no-demo) DEMO=0 ;;
    -h|--help) sed -n '3,9p' "$0"; exit 0 ;;
    *) echo "Unknown option: $arg" >&2; exit 2 ;;
  esac
done

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }

step "Checking prerequisites"
command -v docker >/dev/null || { echo "Docker is not installed. Install Docker Desktop (or OrbStack) first." >&2; exit 1; }
docker info >/dev/null 2>&1 || { echo "Docker is not running. Start Docker Desktop and retry." >&2; exit 1; }
command -v ddev >/dev/null || { echo "DDEV is not installed: brew install ddev/ddev/ddev" >&2; exit 1; }
fs_type=$(df -T . 2>/dev/null | awk 'NR==2{print $2}' || true)
if [ "$(uname)" = "Darwin" ]; then
  fs_type=$(diskutil info "$(df . | awk 'NR==2{print $1}')" 2>/dev/null | awk -F: '/File System Personality/{gsub(/^ +/,"",$2); print $2}')
fi
case "$fs_type" in
  *ExFAT*|*exfat*|*FAT*|*fat*)
    echo "This folder is on a $fs_type volume, which lacks symlinks and extended attributes." >&2
    echo "DDEV image builds and Composer will fail here. Clone the project onto an APFS disk (e.g. ~/Projects)." >&2
    exit 1 ;;
esac

step "Starting DDEV"
ddev start

step "Installing PHP dependencies (Composer)"
ddev composer install --no-interaction --no-progress

if ddev drush status --field=bootstrap 2>/dev/null | grep -q Successful; then
  if [ "$FORCE" -ne 1 ]; then
    echo "A Drupal site is already installed in this DDEV project." >&2
    echo "Re-run with --force to DELETE it and reinstall from config/sync." >&2
    exit 1
  fi
fi

step "Installing Drupal from config/sync"
# The admin password is random and never printed; use 'ddev drush uli'.
ddev drush site:install --existing-config -y \
  --account-name=admin \
  --account-mail=admin@example.invalid \
  --account-pass="$(LC_ALL=C tr -dc 'A-Za-z0-9' </dev/urandom | head -c 32)"
ddev drush cache:rebuild

if [ "$DEMO" -eq 1 ]; then
  step "Seeding synthetic demonstration data"
  ddev drush hrflow:seed
fi

step "Verifying"
ddev drush config:status
ddev drush hrflow:audit-verify

step "Done"
echo "Site:     https://hrflow.ddev.site"
echo "Mailpit:  https://hrflow.ddev.site:8026 (captured notification emails)"
echo "Sign in:  ddev drush uli --name=demo_employee   (or demo_hr, demo_manager, demo_finance, demo_it, demo_auditor, admin)"
