#!/usr/bin/env bash
# Builds the installable ZIP in dist/. The folder name inside it must never change:
# WordPress uses it to recognize the plugin when updating. It differs from the repository name.
set -euo pipefail
cd "$(dirname "$0")/.."
folder=create2be-responsive-image-control
mkdir -p "dist/$folder"
cp -R create2be-responsive-image-control.php render.php admin.php languages LICENSE "dist/$folder/"
cd dist
zip -qrX create2be-divi-responsive-image-control.zip "$folder"
echo "dist/create2be-divi-responsive-image-control.zip"
