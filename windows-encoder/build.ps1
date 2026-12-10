$ErrorActionPreference = 'Stop'
$compiler = Join-Path $env:windir 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'
if (-not (Test-Path -LiteralPath $compiler -PathType Leaf)) {
    throw 'Windows .NET Framework C# compiler was not found.'
}
$dist = Join-Path $PSScriptRoot 'dist'
New-Item -ItemType Directory -Force -Path $dist | Out-Null
$exe = Join-Path $dist 'VideroOptimizer.exe'
$icon = Join-Path $dist 'videro.ico'
& (Join-Path $PSScriptRoot 'build-icon.ps1') (Join-Path $PSScriptRoot '../assets/videro-icon.svg') $icon
& $compiler /nologo /target:winexe /optimize+ /codepage:65001 /reference:System.Drawing.dll /reference:System.Windows.Forms.dll /reference:System.Web.Extensions.dll "/win32icon:$icon" "/out:$exe" (Join-Path $PSScriptRoot 'MainForm.cs') (Join-Path $PSScriptRoot 'Encoder.cs') (Join-Path $PSScriptRoot 'MediaInfo.cs')
if ($LASTEXITCODE -ne 0) { throw "C# compilation failed ($LASTEXITCODE)." }
Write-Output $exe
