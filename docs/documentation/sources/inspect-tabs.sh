#!/bin/bash
set -euo pipefail
R=/home/ubuntu/beply-docs-mod-20261209/core-plantillas-pdf
sudo -n docker cp "$R/seed-own.php" bdm-core-plantillas-pdf-fs:/tmp/seed-own.php
sudo -n docker exec bdm-core-plantillas-pdf-fs chmod 644 /tmp/seed-own.php
sudo -n docker exec --user www-data bdm-core-plantillas-pdf-fs php /tmp/seed-own.php
node "$R/inspect-ui.mjs" "@$R/inspect-plan.json"
