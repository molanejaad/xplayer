param(
    [ValidatePattern('^[a-zA-Z0-9_-]+\.exe$')]
    [string]$OutputName = 'XPlayer.exe'
)

$ErrorActionPreference = 'Stop'
$compiler = Join-Path $env:windir 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'
if (-not (Test-Path -LiteralPath $compiler)) { throw 'The 64-bit .NET Framework compiler is required.' }

$dist = Join-Path $PSScriptRoot 'dist'
New-Item -ItemType Directory -Force -Path $dist | Out-Null
$icon = Join-Path $dist 'XPlayer.ico'
$exe = Join-Path $dist $OutputName
Add-Type -AssemblyName WindowsBase, PresentationCore
[xml]$svg = Get-Content -LiteralPath (Join-Path $PSScriptRoot '../assets/xplayer-icon.svg') -Raw
$visual = New-Object Windows.Media.DrawingVisual
$brush = New-Object Windows.Media.BrushConverter
$drawing = $visual.RenderOpen()
try {
    foreach ($shape in $svg.DocumentElement.ChildNodes) {
        $fill = $brush.ConvertFromString($shape.fill)
        if ($shape.LocalName -eq 'rect') {
            $stroke = New-Object Windows.Media.Pen ($brush.ConvertFromString($shape.stroke)), ([double]$shape.'stroke-width')
            $rect = New-Object Windows.Rect ([double]$shape.x), ([double]$shape.y), ([double]$shape.width), ([double]$shape.height)
            $drawing.DrawRoundedRectangle($fill, $stroke, $rect, [double]$shape.rx, [double]$shape.rx)
        }
        if ($shape.LocalName -eq 'path') { $drawing.DrawGeometry($fill, $null, [Windows.Media.Geometry]::Parse($shape.d)) }
    }
}
finally { $drawing.Close() }

$sizes = @(16, 24, 32, 48, 64, 128, 256)
$images = @{}
foreach ($size in $sizes) {
    $dpi = [double]$size
    $bitmap = New-Object Windows.Media.Imaging.RenderTargetBitmap $size, $size, $dpi, $dpi, ([Windows.Media.PixelFormats]::Pbgra32)
    $bitmap.Render($visual)
    $encoder = New-Object Windows.Media.Imaging.PngBitmapEncoder
    $encoder.Frames.Add([Windows.Media.Imaging.BitmapFrame]::Create($bitmap))
    $memory = New-Object IO.MemoryStream
    try { $encoder.Save($memory); $images[$size] = $memory.ToArray() }
    finally { $memory.Dispose() }
}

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
& $compiler /nologo /target:winexe /platform:x64 /optimize+ /codepage:65001 /reference:System.Drawing.dll /reference:System.Windows.Forms.dll /reference:System.Web.Extensions.dll /reference:System.Security.dll /reference:System.Net.Http.dll "/win32icon:$icon" "/out:$exe" $sources
if ($LASTEXITCODE -ne 0) { throw 'XPlayer build failed.' }
Write-Output $exe
