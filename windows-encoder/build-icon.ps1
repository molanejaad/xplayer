param([string] $Source, [string] $Destination)

# Turns a square PNG (the Videro mark) into a Windows icon with every common size.
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
$mark = [Drawing.Image]::FromFile((Resolve-Path -LiteralPath $Source).Path)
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

$writer = New-Object IO.BinaryWriter ([IO.File]::Create($Destination))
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
