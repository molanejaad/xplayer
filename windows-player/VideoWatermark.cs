using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Windows.Forms;

namespace Videro.Windows
{
    internal sealed class VideoWatermark : Label
    {
        private int stroke = 1;
        private int alpha = 255;
        private Color outline = Color.FromArgb(21, 16, 13);
        private Font ownedFont;
        public bool HasVisibleInk { get { return alpha > 0; } }

        public void Apply(Dictionary<string, object> style)
        {
            long weight = PlayerService.Number(style, "weight", 600);
            float size = (float) PlayerService.Number(style, "size", 18);
            stroke = (int) PlayerService.Number(style, "stroke", 1);
            long opacity = PlayerService.Number(style, "opacity", 100);
            alpha = (int)Math.Round(Math.Min(100, Math.Max(0, opacity)) * 255 / 100.0);
            ForeColor = ParseColor(PlayerService.Text(style, "color"), Color.White);
            outline = ParseColor(PlayerService.Text(style, "stroke_color"), Color.Black);
            string family = weight <= 300 ? "Segoe UI Light" : weight >= 600 && weight < 700 ? "Segoe UI Semibold" : "Segoe UI";
            var replacement = new Font(family, size, weight >= 700 ? FontStyle.Bold : FontStyle.Regular, GraphicsUnit.Pixel);
            Font = replacement;
            if (ownedFont != null) ownedFont.Dispose();
            ownedFont = replacement;
            Invalidate();
        }

        private static Color ParseColor(string value, Color fallback)
        {
            if (value.Length != 7 || value[0] != '#') return fallback;
            try { return ColorTranslator.FromHtml(value); }
            catch (ArgumentException) { return fallback; }
        }

        protected override void OnPaint(PaintEventArgs paint)
        {
            using (var shape = new GraphicsPath())
            using (var format = new StringFormat())
            using (var fill = new SolidBrush(Color.FromArgb(alpha, ForeColor)))
            {
                if (RightToLeft == RightToLeft.Yes) format.FormatFlags |= StringFormatFlags.DirectionRightToLeft;
                var area = new RectangleF(Padding.Left, Padding.Top,
                    Math.Max(1, Width - Padding.Horizontal), Math.Max(1, Height - Padding.Vertical));
                shape.AddString(Text, Font.FontFamily, (int) Font.Style, Font.Size, area, format);
                paint.Graphics.SmoothingMode = SmoothingMode.AntiAlias;
                if (stroke > 0)
                {
                    using (var border = new Pen(Color.FromArgb(alpha, outline), stroke * 2) { LineJoin = LineJoin.Round })
                        paint.Graphics.DrawPath(border, shape);
                }
                paint.Graphics.FillPath(fill, shape);
            }
        }

        protected override void Dispose(bool disposing)
        {
            base.Dispose(disposing);
            if (disposing && ownedFont != null) ownedFont.Dispose();
        }
    }
}
