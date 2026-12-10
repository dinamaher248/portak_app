# Builds one web target and applies its own manifest, icons and favicon.
# Usage: .\tool\build_web.ps1 portak|drivers|broker|portal
param(
  [Parameter(Mandatory = $true)]
  [ValidateSet('portak', 'drivers', 'broker', 'portal')]
  [string]$App
)
$ErrorActionPreference = 'Stop'

$names = @{
  portak  = 'Portak'
  drivers = 'Portak Drivers'
  broker  = 'Portak Broker'
  portal  = 'Admin and partner portals'
}
$name = $names[$App]
$out = "build/web_$App"

flutter build web --release -t "lib/main_$App.dart" --output $out
if ($LASTEXITCODE -ne 0) { throw "flutter build web failed" }

Copy-Item "web_targets/$App/manifest.json" "$out/manifest.json" -Force
Copy-Item "web_targets/$App/favicon.png" "$out/favicon.png" -Force
Copy-Item "web_targets/$App/icons/*.png" "$out/icons/" -Force

# Page title and iOS home-screen name come from index.html.
$index = Join-Path $out 'index.html'
$html = Get-Content $index -Raw
$html = $html.Replace('<title>portak_app</title>', "<title>$name</title>")
$html = $html.Replace('content="portak_app"', "content=`"$name`"")
Set-Content $index $html -NoNewline
Write-Host "Built $out"
