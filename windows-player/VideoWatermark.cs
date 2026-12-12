using System;
using System.Collections.Generic;
using System.Globalization;
using System.Text;

namespace Videro.Windows
{
    // The watermark is drawn by mpv itself (an ASS OSD overlay) so it sits in the picture with no box behind it:
    // a WinForms control over the video window can't be see-through. Same look as the web and Android players.
    internal static class VideoWatermark
    {
        public const int Overlay = 41;

        /// <summary>The overlay text for a video area of width × height, or null when the style hides it.</summary>
        public static string Build(string text, Dictionary<string, object> style, string position, int margin, int width, int height)
        {
            long opacity = Math.Min(100, Math.Max(0, PlayerService.Number(style, "opacity", 55)));
            if (opacity == 0 || width < 2 || height < 2) return null;
            int alpha = 255 - (int) Math.Round(opacity * 255 / 100.0);
            int shadow = 255 - (int) Math.Round(opacity * 0.45 * 255 / 100.0);
            double size = FontSize(PlayerService.Number(style, "size", 16), height);
            long stroke = Math.Min(6, Math.Max(0, PlayerService.Number(style, "stroke", 0)));
            bool bold = PlayerService.Number(style, "weight", 500) >= 600;
            int edge = Math.Min(margin, Math.Min(width, height) / 4);
            int column = position.EndsWith("-left", StringComparison.Ordinal) ? 1 : position.EndsWith("-right", StringComparison.Ordinal) ? 3 : 2;
            int row = position.StartsWith("top-", StringComparison.Ordinal) ? 0 : position.StartsWith("middle-", StringComparison.Ordinal) ? 1 : 2;
            int x = column == 1 ? edge : column == 3 ? width - edge : width / 2;
            int y = row == 0 ? edge : row == 1 ? height / 2 : height - edge;
            int align = (row == 0 ? 7 : row == 1 ? 4 : 1) + column - 1;
            var tags = new StringBuilder("{");
            tags.Append(string.Format(CultureInfo.InvariantCulture,
                "\\an{0}\\pos({1},{2})\\fnVazirmatn\\b{3}\\fs{4:0.#}\\1c{5}\\1a&H{6:X2}&\\bord{7}\\3c{8}\\3a&H{6:X2}&\\shad1\\4c&H000000&\\4a&H{9:X2}&",
                align, x, y, bold ? 1 : 0, size * 1.7, Color(PlayerService.Text(style, "color"), "&HFFFFFF&"), alpha,
                stroke, Color(PlayerService.Text(style, "stroke_color"), "&H000000&"), shadow));
            tags.Append('}');
            return tags + Escape(text);
        }

        /// <summary>Size in CSS pixels, following the video's height like the web and Android players.
        /// (libass sizes Vazirmatn by its full line height, about 1.7 of the em the web uses.)</summary>
        public static double FontSize(long size, int height)
        {
            double wanted = Math.Min(72, Math.Max(10, size));
            return Math.Min(wanted * 1.5, Math.Max(11, wanted * height / 600.0));
        }

        private static string Color(string value, string fallback)
        {
            int rgb;
            if (value == null || value.Length != 7 || value[0] != '#' ||
                !int.TryParse(value.Substring(1), NumberStyles.HexNumber, CultureInfo.InvariantCulture, out rgb)) return fallback;
            return string.Format(CultureInfo.InvariantCulture, "&H{0:X2}{1:X2}{2:X2}&", rgb & 0xff, (rgb >> 8) & 0xff, rgb >> 16);
        }

        private static string Escape(string text)
        {
            // ASS reads {…} as tags and a backslash as an escape; keep the publisher's text literal.
            return text.Replace("\\", "\u29F5").Replace("{", "\uFF5B").Replace("}", "\uFF5D")
                .Replace("\r\n", "\\N").Replace("\n", "\\N").Replace("\r", "\\N");
        }
    }
}
