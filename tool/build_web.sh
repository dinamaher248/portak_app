#!/usr/bin/env bash
# Builds one web target and applies its own manifest, icons and favicon.
# Usage: tool/build_web.sh portak|drivers|broker|portal
set -euo pipefail

app="${1:-}"
case "$app" in
  portak)  name="Portak" ;;
  drivers) name="Portak Drivers" ;;
  broker)  name="Portak Broker" ;;
  portal)  name="Admin and partner portals" ;;
  *) echo "Usage: $0 portak|drivers|broker|portal" >&2; exit 1 ;;
esac

out="build/web_$app"
flutter build web --release -t "lib/main_$app.dart" --output "$out"

cp "web_targets/$app/manifest.json" "$out/manifest.json"
cp "web_targets/$app/favicon.png" "$out/favicon.png"
cp "web_targets/$app/icons/"*.png "$out/icons/"

# Page title and iOS home-screen name come from index.html.
sed -i.bak "s#<title>portak_app</title>#<title>$name</title>#; s#content=\"portak_app\"#content=\"$name\"#" "$out/index.html"
rm -f "$out/index.html.bak"
echo "Built $out"
