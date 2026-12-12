$ErrorActionPreference = 'Stop'
$compiler = Join-Path $env:windir 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'
if (-not (Test-Path -LiteralPath $compiler -PathType Leaf)) {
    throw 'Windows .NET Framework C# compiler was not found.'
}
$dist = Join-Path $PSScriptRoot 'dist'
New-Item -ItemType Directory -Force -Path $dist | Out-Null
$exe = Join-Path $dist 'VideroOptimizer.exe'
$icon = Join-Path $dist 'videro.ico'
$assets = Join-Path $PSScriptRoot '../assets'
& (Join-Path $PSScriptRoot 'build-icon.ps1') (Join-Path $assets 'videro-favicon.png') $icon
# The look (colors, buttons, Vazirmatn font, logo) is shared with the Videro player: windows-player/Theme.cs.
$sources = @('MainForm.cs', 'Encoder.cs', 'MediaInfo.cs' | ForEach-Object { Join-Path $PSScriptRoot $_ }) + (Join-Path $PSScriptRoot '../windows-player/Theme.cs')
$resources = @(
    "/resource:$(Join-Path $assets 'videro-logo.png'),Videro.logo.png",
    "/resource:$(Join-Path $assets 'videro-logo-light.png'),Videro.logo-light.png",
    "/resource:$(Join-Path $assets 'fonts/Vazirmatn-Regular.ttf'),Videro.Vazirmatn-Regular.ttf",
    "/resource:$(Join-Path $assets 'fonts/Vazirmatn-Bold.ttf'),Videro.Vazirmatn-Bold.ttf"
)
& $compiler /nologo /target:winexe /optimize+ /codepage:65001 /reference:System.Drawing.dll /reference:System.Windows.Forms.dll /reference:System.Web.Extensions.dll $resources "/win32icon:$icon" "/out:$exe" $sources
if ($LASTEXITCODE -ne 0) { throw "C# compilation failed ($LASTEXITCODE)." }
Write-Output $exe
