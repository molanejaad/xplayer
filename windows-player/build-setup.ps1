param(
    # 64-bit libmpv-2.dll from an mpv-dev-x86_64 package (it is not kept in git: about 120 MB).
    [string]$Mpv = $env:VIDERO_LIBMPV,
    # Inno Setup compiler, ISCC.exe.
    [string]$Iscc = $env:VIDERO_ISCC
)

$ErrorActionPreference = 'Stop'
if (-not $Mpv) { $Mpv = Join-Path $env:USERPROFILE 'BuildTools\mpv\libmpv-2.dll' }
if (-not $Iscc) {
    $Iscc = @(
        (Join-Path $env:USERPROFILE 'BuildTools\InnoSetup\ISCC.exe'),
        (Join-Path $env:LOCALAPPDATA 'Programs\Inno Setup 7\ISCC.exe'),
        (Join-Path ${env:ProgramFiles(x86)} 'Inno Setup 6\ISCC.exe')
    ) | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1
}
if (-not (Test-Path -LiteralPath $Mpv)) { throw "libmpv-2.dll was not found: $Mpv" }
if (-not $Iscc) { throw 'Inno Setup (ISCC.exe) was not found.' }

# The version the installer carries is the app's own version number.
$source = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'PlayerService.cs') -Raw
if ($source -notmatch 'public const int Version = (\d+);') { throw 'Version was not found in PlayerService.cs.' }
$version = [int]$Matches[1]

& (Join-Path $PSScriptRoot 'build.ps1') | Out-Null
$dist = Join-Path $PSScriptRoot 'dist'
Copy-Item -LiteralPath $Mpv -Destination (Join-Path $dist 'libmpv-2.dll') -Force
& $Iscc /Q "/DAppVersion=$version" (Join-Path $PSScriptRoot 'setup.iss')
if ($LASTEXITCODE -ne 0) { throw 'Installer build failed.' }

$setup = Join-Path $dist "Videro-Setup-$version.exe"
$hash = (Get-FileHash -LiteralPath $setup -Algorithm SHA256).Hash.ToLowerInvariant()
$size = [math]::Round((Get-Item -LiteralPath $setup).Length / 1MB, 1)
Write-Output "Installer: $setup ($size MB)"
Write-Output "Version:   $version"
Write-Output "SHA-256:   $hash"
Write-Output ''
Write-Output 'In config.local.php on the server, after uploading the file:'
# The program reports its own SHA-256; the server accepts only this one (build_sha256).
$program = (Get-FileHash -LiteralPath (Join-Path $dist 'Videro.exe') -Algorithm SHA256).Hash.ToLowerInvariant()
Write-Output "'windows' => ['minimum_version' => $version, 'download_url' => 'https://videro.ir/dl/Videro-Setup-$version.exe', 'sha256' => '$hash', 'build_sha256' => '$program'],"
