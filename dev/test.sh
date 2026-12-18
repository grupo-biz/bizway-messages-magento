#!/bin/bash
# Runs all tests on a store of dev/setup.sh. Usage: dev/test.sh [2.4.9|2.4.7] [phpunit options]
set -euo pipefail
V="${1:-2.4.9}"; shift || true
docker exec "bizway-messages-magento-${V//./}-php-1" php /app/vendor/bin/phpunit -c /module/dev/phpunit/phpunit.xml "$@"
