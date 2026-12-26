param(
    [ValidatePattern('^[a-zA-Z0-9_-]+\.exe$')]
    [string]$OutputName = 'Videro.exe',
    # A test build that talks to http://127.0.0.1:8092 instead of app.videro.ir. Never ship it.
    [switch]$Local
)

$ErrorActionPreference = 'Stop'
$compiler = Join-Path $env:windir 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'
if (-not (Test-Path -LiteralPath $compiler)) { throw 'The 64-bit .NET Framework compiler is required.' }

$dist = Join-Path $PSScriptRoot 'dist'
New-Item -ItemType Directory -Force -Path $dist | Out-Null
$icon = Join-Path $dist 'Videro.ico'
$exe = Join-Path $dist $OutputName
# The program icon is the site's Videro mark (assets/videro-favicon.png) at every Windows icon size.
Add-Type -AssemblyName System.Drawing
$mark = [Drawing.Image]::FromFile((Resolve-Path (Join-Path $PSScriptRoot '../assets/videro-favicon.png')).Path)
$sizes = @(16, 24, 32, 48, 64, 128, 256)
$images = @{}
try {
    foreach ($size in $sizes) {
        $bitmap = New-Object Drawing.Bitmap $size, $size
        $graphics = [Drawing.Graphics]::FromImage($bitmap)
        try {
            $graphics.InterpolationMode = [Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
            $graphics.SmoothingMode = [Drawing.Drawing2D.SmoothingMode]::HighQuality
            $graphics.PixelOffsetMode = [Drawing.Drawing2D.PixelOffsetMode]::HighQuality
            $graphics.DrawImage($mark, 0, 0, $size, $size)
            $memory = New-Object IO.MemoryStream
            try { $bitmap.Save($memory, [Drawing.Imaging.ImageFormat]::Png); $images[$size] = $memory.ToArray() }
            finally { $memory.Dispose() }
        }
        finally { $graphics.Dispose(); $bitmap.Dispose() }
    }
}
finally { $mark.Dispose() }

$writer = New-Object IO.BinaryWriter ([IO.File]::Create($icon))
try {
    $writer.Write([uint16]0)
    $writer.Write([uint16]1)
    $writer.Write([uint16]$sizes.Count)
    $offset = 6 + 16 * $sizes.Count
    foreach ($size in $sizes) {
        $writer.Write([byte]($size % 256))
        $writer.Write([byte]($size % 256))
        $writer.Write([uint16]0)
        $writer.Write([uint16]1)
        $writer.Write([uint16]32)
        $writer.Write([uint32]$images[$size].Length)
        $writer.Write([uint32]$offset)
        $offset += $images[$size].Length
    }
    foreach ($size in $sizes) { $writer.Write([byte[]]$images[$size]) }
}
finally { $writer.Dispose() }

$sources = (Get-ChildItem -LiteralPath $PSScriptRoot -Filter '*.cs').FullName
# The site's logos are built into the program for the header and the update screen.
$logo = Join-Path $PSScriptRoot '../assets/videro-logo.png'
$logoLight = Join-Path $PSScriptRoot '../assets/videro-logo-light.png'
$fontRegular = Join-Path $PSScriptRoot '../assets/fonts/Vazirmatn-Regular.ttf'
$fontBold = Join-Path $PSScriptRoot '../assets/fonts/Vazirmatn-Bold.ttf'
$defines = if ($Local) { '/define:VIDERO_LOCAL' } else { '/define:VIDERO_RELEASE' }
& $compiler /nologo $defines /target:winexe /platform:x64 /optimize+ /codepage:65001 /reference:System.Drawing.dll /reference:System.Windows.Forms.dll /reference:System.Web.Extensions.dll /reference:System.Security.dll /reference:System.Net.Http.dll "/lib:$(Join-Path $env:windir 'Microsoft.NET\Framework64\v4.0.30319\WPF')" /reference:PresentationCore.dll /reference:WindowsBase.dll /reference:System.Xaml.dll "/resource:$logo,Videro.logo.png" "/resource:$logoLight,Videro.logo-light.png" "/resource:$fontRegular,Videro.Vazirmatn-Regular.ttf" "/resource:$fontBold,Videro.Vazirmatn-Bold.ttf" "/win32icon:$icon" "/out:$exe" $sources
if ($LASTEXITCODE -ne 0) { throw 'Videro build failed.' }
Write-Output $exe
