param(
    # Folder with ffmpeg.exe and ffprobe.exe: the bin folder of the gyan.dev "release essentials" ZIP.
    [string]$Ffmpeg = $env:VIDERO_FFMPEG,
    # Inno Setup compiler, ISCC.exe.
    [string]$Iscc = $env:VIDERO_ISCC
)

$ErrorActionPreference = 'Stop'
if (-not $Ffmpeg) { $Ffmpeg = Join-Path $env:USERPROFILE 'BuildTools\ffmpeg\bin' }
if (-not $Iscc) {
    $Iscc = @(
        (Join-Path $env:USERPROFILE 'BuildTools\InnoSetup\ISCC.exe'),
        (Join-Path $env:LOCALAPPDATA 'Programs\Inno Setup 7\ISCC.exe'),
        (Join-Path ${env:ProgramFiles(x86)} 'Inno Setup 6\ISCC.exe')
    ) | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1
}
foreach ($file in 'ffmpeg.exe', 'ffprobe.exe') {
    if (-not (Test-Path -LiteralPath (Join-Path $Ffmpeg $file))) { throw "$file was not found in $Ffmpeg" }
}
if (-not $Iscc) { throw 'Inno Setup (ISCC.exe) was not found.' }

& (Join-Path $PSScriptRoot 'build.ps1') | Out-Null
$version = 2
& $Iscc /Q "/DAppVersion=$version" "/DFfmpegDir=$((Resolve-Path -LiteralPath $Ffmpeg).Path)" (Join-Path $PSScriptRoot 'setup.iss')
if ($LASTEXITCODE -ne 0) { throw 'Installer build failed.' }

$setup = Join-Path $PSScriptRoot 'dist\Videro-Optimizer-Setup.exe'
$size = [math]::Round((Get-Item -LiteralPath $setup).Length / 1MB, 1)
Write-Output "Installer: $setup ($size MB)"
Write-Output "Upload it to /dl/ and set app_releases.optimizer.download_url to https://videro.ir/dl/Videro-Optimizer-Setup.exe"
