# Renders every design in designs.html to a PNG in this folder.
# Usage:  powershell -ExecutionPolicy Bypass -File marketing\social\render.ps1
$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$browser = @(
  "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
  "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
  "$env:ProgramFiles\Google\Chrome\Application\chrome.exe"
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $browser) { throw 'Edge or Chrome is needed to render the images.' }

$designs = @(
  @{ id = 'launch'; file = 'launch-announcement.png';        w = 1080; h = 1350 },
  @{ id = 'how';    file = 'how-it-works.png';               w = 1080; h = 1350 },
  @{ id = 'why';    file = 'why-so-cheap.png';               w = 1080; h = 1350 },
  @{ id = 'drop';   file = 'drop-is-live-story.png';         w = 1080; h = 1920 },
  @{ id = 'share';  file = 'link-share-card.png';            w = 1200; h = 630  },
  @{ id = 'price';  file = 'same-brands-not-same-price.png'; w = 1080; h = 1080 },
  @{ id = 'cover';  file = 'facebook-cover.png';             w = 1640; h = 624  }
)
$page = ([Uri](Join-Path $here 'designs.html')).AbsoluteUri
$profile = Join-Path $env:TEMP 'findora-render-profile'
# The browser logs harmless warnings to stderr; don't treat them as failures.
$ErrorActionPreference = 'Continue'
foreach ($d in $designs) {
  $out = Join-Path $here $d.file
  & $browser --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=1 `
    "--user-data-dir=$profile" --virtual-time-budget=6000 `
    "--window-size=$($d.w),$($d.h)" "--screenshot=$out" "$page`?d=$($d.id)" 2>$null | Out-Null
  Write-Output "$($d.file)  $($d.w)x$($d.h)"
}
