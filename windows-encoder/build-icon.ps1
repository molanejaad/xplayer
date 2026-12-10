param([string] $Source, [string] $Destination)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName WindowsBase
Add-Type -AssemblyName PresentationCore
[xml] $svg = Get-Content -LiteralPath $Source -Raw
$color = [Windows.Media.BrushConverter]::new()
$sizes = @(16, 24, 32, 48, 64, 128, 256)
$images = [Collections.Generic.List[byte[]]]::new()
foreach ($size in $sizes) {
    $visual = [Windows.Media.DrawingVisual]::new()
    $drawing = $visual.RenderOpen()
    $drawing.PushTransform([Windows.Media.ScaleTransform]::new($size / 96.0, $size / 96.0))
    foreach ($shape in $svg.DocumentElement.ChildNodes) {
        if ($shape.LocalName -eq 'rect') {
            $bounds = [Windows.Rect]::new([double]$shape.x, [double]$shape.y, [double]$shape.width, [double]$shape.height)
            $pen = [Windows.Media.Pen]::new($color.ConvertFromString($shape.stroke), [double]$shape.'stroke-width')
            $drawing.DrawRoundedRectangle($color.ConvertFromString($shape.fill), $pen, $bounds, [double]$shape.rx, [double]$shape.rx)
        } elseif ($shape.LocalName -eq 'path') {
            $drawing.DrawGeometry($color.ConvertFromString($shape.fill), $null, [Windows.Media.Geometry]::Parse($shape.d))
        }
    }
    $drawing.Pop()
    $drawing.Close()
    $bitmap = [Windows.Media.Imaging.RenderTargetBitmap]::new($size, $size, 96, 96, [Windows.Media.PixelFormats]::Pbgra32)
    $bitmap.Render($visual)
    $png = [Windows.Media.Imaging.PngBitmapEncoder]::new()
    $png.Frames.Add([Windows.Media.Imaging.BitmapFrame]::Create($bitmap))
    $bytes = [IO.MemoryStream]::new()
    try { $png.Save($bytes); $images.Add($bytes.ToArray()) } finally { $bytes.Dispose() }
}

$writer = [IO.BinaryWriter]::new([IO.File]::Create($Destination))
try {
    $writer.Write([uint16]0)
    $writer.Write([uint16]1)
    $writer.Write([uint16]$sizes.Count)
    $offset = 6 + 16 * $sizes.Count
    for ($i = 0; $i -lt $sizes.Count; $i++) {
        $dimension = [byte]($sizes[$i] % 256)
        $writer.Write($dimension)
        $writer.Write($dimension)
        $writer.Write([uint16]0)
        $writer.Write([uint16]1)
        $writer.Write([uint16]32)
        $writer.Write([uint32]$images[$i].Length)
        $writer.Write([uint32]$offset)
        $offset += $images[$i].Length
    }
    foreach ($image in $images) { $writer.Write($image) }
} finally {
    $writer.Dispose()
}
