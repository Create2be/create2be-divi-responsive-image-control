#!/usr/bin/env bash
# Builds the installable ZIP and the update description in dist/. The folder name inside it must never change:
# WordPress uses it to recognize the plugin when updating. It differs from the repository name.
set -euo pipefail
cd "$(dirname "$0")/.."
folder=create2be-responsive-image-control
mkdir -p "dist/$folder"
cp -R create2be-responsive-image-control.php render.php admin.php updates.php uninstall.php languages LICENSE "dist/$folder/"
cd dist
zip -qrX create2be-divi-responsive-image-control.zip "$folder"
echo "dist/create2be-divi-responsive-image-control.zip"

# Read by the plugin on each site to detect new versions. See updates.php.
header() { sed -n "s/^ \* $1:[[:space:]]*//p" "$folder/$folder.php" | head -1; }
printf '{"version":"%s","requires":"%s","requires_php":"%s","tested":"%s"}\n' \
  "$(header 'Version')" "$(header 'Requires at least')" "$(header 'Requires PHP')" "$(header 'Tested up to')" > update.json
echo "dist/update.json"
