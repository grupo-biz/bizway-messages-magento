#!/bin/bash
# Installs a clean Magento with this module. Usage: dev/setup.sh [2.4.9|2.4.7]
set -euo pipefail
cd "$(dirname "$0")"
case "${1:-2.4.9}" in
  2.4.9) export MAGENTO=2.4.9 PHP_VERSION=8.4 MARIADB=11.8 OPENSEARCH=3 PORT=4780; PACKAGE=2.4.9 ;;
  2.4.7) export MAGENTO=2.4.7 PHP_VERSION=8.2 MARIADB=10.6 OPENSEARCH=2.19.4 PORT=4781; PACKAGE='~2.4.7.0' ;;
  *) echo "Unknown version: $1" >&2; exit 1 ;;
esac
DC="docker compose"
$DC up -d --wait db search
# Docker creates the folders above the module's mount as root; Magento installs as user 1000.
$DC run --rm -T --no-deps --user root php chown 1000:1000 /app /app/app /app/app/code /app/app/code/Bizway
$DC run --rm -T --no-deps php bash -euo pipefail -c "
  if [ ! -f /app/composer.json ]; then
    composer create-project --no-interaction --no-install --repository-url=https://mirror.mage-os.org/ magento/project-community-edition /app/.new '$PACKAGE'
    cp -a /app/.new/. /app/ && rm -rf /app/.new
    composer config repositories.0 composer https://mirror.mage-os.org/
    composer config --no-plugins allow-plugins true
    # Magento itself requires versions with known notices. Fine here: a disposable store, open to this machine only.
    composer config audit.block-insecure false
  fi
  [ -f /app/bin/magento ] || composer install --no-interaction --no-progress
  [ -f app/etc/env.php ] || bin/magento setup:install --base-url=http://localhost:$PORT/ --backend-frontname=admin \
    --db-host=db --db-name=magento --db-user=root --db-password=magento \
    --search-engine=opensearch --opensearch-host=search --opensearch-port=9200 \
    --admin-user=admin --admin-password=Admin123456 --admin-email=admin@example.com --admin-firstname=Dev --admin-lastname=Admin \
    --currency=BRL --timezone=America/Sao_Paulo --use-rewrites=1 --no-interaction
  bin/magento module:disable Magento_TwoFactorAuth Magento_AdminAdobeImsTwoFactorAuth || true
  bin/magento deploy:mode:set developer
"
$DC up -d --wait php fake-api
echo "Magento $MAGENTO: http://localhost:$PORT  admin: http://localhost:$PORT/admin (admin / Admin123456)"
