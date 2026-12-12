param(
    [string] $Sdk = $env:ANDROID_HOME,
    [string] $BuildTools = '35.0.0',
    [string] $ReleaseKeystore,
    # A test build that talks to http://127.0.0.1:8092 (adb reverse tcp:8092 tcp:8092). Never ship it.
    [switch] $Local
)

$ErrorActionPreference = 'Stop'
if (-not $Sdk) { $Sdk = Join-Path $env:LOCALAPPDATA 'Android/Sdk' }
$tools = Join-Path $Sdk "build-tools/$BuildTools"
$platform = Join-Path $Sdk 'platforms/android-35/android.jar'
if (-not (Test-Path -LiteralPath $platform -PathType Leaf)) {
    throw 'Install Android SDK Platform 35 or pass its SDK directory with -Sdk.'
}
foreach ($file in 'aapt2.exe', 'd8.bat', 'zipalign.exe', 'apksigner.bat') {
    if (-not (Test-Path -LiteralPath (Join-Path $tools $file) -PathType Leaf)) {
        throw "Missing $file. Install Android SDK Build Tools $BuildTools."
    }
}

function Invoke-Tool($Executable, $Arguments) {
    & $Executable @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Executable exited with code $LASTEXITCODE." }
}

$work = Join-Path $PSScriptRoot '.build'
$classes = Join-Path $work 'classes'
$dex = Join-Path $work 'dex'
$dist = Join-Path $PSScriptRoot 'dist'
New-Item -ItemType Directory -Force -Path $work, $classes, $dex, $dist | Out-Null
$buildPlatform = Join-Path $work 'android.jar'
Copy-Item -LiteralPath $platform -Destination $buildPlatform -Force
$generated = Join-Path $work 'gen/ir/xplayer/android'
New-Item -ItemType Directory -Force -Path $generated | Out-Null
$origin = if ($Local) { 'http://127.0.0.1:8092' } else { 'https://app.videro.ir' }
$isLocal = if ($Local) { 'true' } else { 'false' }
$target = "package ir.xplayer.android;`n`n/** Written by build.ps1. */`nfinal class Target {`n    static final String ORIGIN = `"$origin`";`n    static final boolean LOCAL = $isLocal;`n}`n"
[IO.File]::WriteAllText((Join-Path $generated 'Target.java'), $target)
$sources = @(Get-ChildItem (Join-Path $PSScriptRoot 'src/ir/xplayer/android') -Filter '*.java' -File | Select-Object -ExpandProperty FullName) + (Join-Path $generated 'Target.java')
Remove-Item -Recurse -Force -LiteralPath $classes -ErrorAction SilentlyContinue
New-Item -ItemType Directory -Force -Path $classes | Out-Null
$manifest = Join-Path $PSScriptRoot 'AndroidManifest.xml'
$classesJar = Join-Path $work 'classes.jar'
$resources = Join-Path $work 'resources.zip'
$resourceDirectory = Join-Path $PSScriptRoot 'res'
$unsigned = Join-Path $work 'unsigned.apk'
$aligned = Join-Path $work 'aligned.apk'
$keystore = Join-Path $work 'debug.keystore'
$apk = Join-Path $dist ($(if ($Local) { 'Videro-Android-local.apk' } else { 'Videro-Android-test.apk' }))
$signingAlias = 'xplayer-dev'
$signingPassword = 'pass:android'
if ($ReleaseKeystore) {
    if ($Local) { throw 'A -Local test build cannot be signed for release.' }
    $keystore = (Get-Item -LiteralPath $ReleaseKeystore).FullName
    if (-not $env:VIDERO_ANDROID_KEYSTORE_PASSWORD) {
        throw 'Set VIDERO_ANDROID_KEYSTORE_PASSWORD for this release build.'
    }
    [xml]$manifestXml = Get-Content -LiteralPath $manifest -Raw
    $versionCode = $manifestXml.manifest.GetAttribute('versionCode', 'http://schemas.android.com/apk/res/android')
    $apk = Join-Path $dist "Videro-Android-$versionCode.apk"
    $signingAlias = 'videro-release'
    $signingPassword = 'env:VIDERO_ANDROID_KEYSTORE_PASSWORD'
}

Invoke-Tool 'javac' (@('--release', '8', '-encoding', 'UTF-8', '-classpath', $buildPlatform, '-d', $classes) + $sources)
Invoke-Tool 'jar' @('cf', $classesJar, '-C', $classes, '.')
Invoke-Tool (Join-Path $tools 'd8.bat') @('--lib', $buildPlatform, '--min-api', '26', '--output', $dex, $classesJar)
Invoke-Tool (Join-Path $tools 'aapt2.exe') @('compile', '--dir', $resourceDirectory, '-o', $resources)
Invoke-Tool (Join-Path $tools 'aapt2.exe') @('link', '-I', $buildPlatform, '--manifest', $manifest, '-o', $unsigned, $resources)
Invoke-Tool 'jar' @('uf', $unsigned, '-C', $dex, 'classes.dex')
Invoke-Tool (Join-Path $tools 'zipalign.exe') @('-f', '4', $unsigned, $aligned)
if (-not $ReleaseKeystore -and -not (Test-Path -LiteralPath $keystore -PathType Leaf)) {
    Invoke-Tool 'keytool' @('-genkeypair', '-keystore', $keystore, '-alias', 'xplayer-dev', '-storepass', 'android',
        '-keypass', 'android', '-dname', 'CN=XPlayer Local Test', '-keyalg', 'RSA', '-keysize', '2048', '-validity', '10000')
}
Invoke-Tool (Join-Path $tools 'apksigner.bat') @('sign', '--ks', $keystore, '--ks-key-alias', $signingAlias,
    '--ks-pass', $signingPassword, '--key-pass', $signingPassword, '--out', $apk, $aligned)
Invoke-Tool (Join-Path $tools 'apksigner.bat') @('verify', '--verbose', $apk)
Write-Output $apk
if ($ReleaseKeystore) {
    $hash = (Get-FileHash -LiteralPath $apk -Algorithm SHA256).Hash.ToLowerInvariant()
    # The app reports its signing certificate; the server accepts only this one (build_sha256).
    $certs = & (Join-Path $tools 'apksigner.bat') verify --print-certs $apk 2>$null | Out-String
    if ($certs -notmatch 'Signer #1 certificate SHA-256 digest: ([a-f0-9]{64})') { throw 'Signing certificate digest was not found.' }
    $signer = $Matches[1]
    Write-Output "SHA-256: $hash"
    Write-Output 'In config.local.php on the server, after uploading the file:'
    Write-Output "'android' => ['minimum_version' => $versionCode, 'download_url' => 'https://videro.ir/dl/$(Split-Path -Leaf $apk)', 'sha256' => '$hash', 'build_sha256' => '$signer'],"
}
