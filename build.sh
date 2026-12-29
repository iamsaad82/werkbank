#!/bin/sh
# Baut die zwei Dateien zum Herunterladen: Plugin für WordPress, Erweiterung für Claude Desktop.
set -e
cd "$(dirname "$0")"
VERSION=$(node -p "require('./package.json').version")
rm -rf dist && mkdir -p dist/mcpb/hub
zip -qr dist/werkbank.zip werkbank -x '*/._*' -x '*/.DS_Store'
cp hub/werkbank.mjs hub/tools.json dist/mcpb/hub/
cat > dist/mcpb/manifest.json <<JSON
{
  "manifest_version": "0.3",
  "name": "werkbank",
  "display_name": "Werkbank",
  "version": "$VERSION",
  "description": "Rebuild WordPress sites with Claude: connect with one click, temporary access, undo.",
  "author": { "name": "pxl.systems", "url": "https://pxl.systems" },
  "license": "GPL-2.0-or-later",
  "server": {
    "type": "node",
    "entry_point": "hub/werkbank.mjs",
    "mcp_config": { "command": "node", "args": ["\${__dirname}/hub/werkbank.mjs"] }
  },
  "compatibility": { "runtimes": { "node": ">=18" } }
}
JSON
(cd dist/mcpb && zip -qr ../werkbank.mcpb . -x '*/._*' -x '._*')
rm -rf dist/mcpb
ls -l dist
