using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Text;
using System.IO;
using System.Runtime.InteropServices;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>Colors and fonts of the Videro website (style.css), so the app looks like the site.</summary>
    internal static class Theme
    {
        public static readonly Color Navy = ColorTranslator.FromHtml("#0c1a5a");
        public static readonly Color Navy900 = ColorTranslator.FromHtml("#071040");
        public static readonly Color Navy700 = ColorTranslator.FromHtml("#1b2b78");
        public static readonly Color Navy50 = ColorTranslator.FromHtml("#eef1fb");
        public static readonly Color Orange = ColorTranslator.FromHtml("#ff5a00");
        public static readonly Color Orange600 = ColorTranslator.FromHtml("#e94f00");
        public static readonly Color Orange50 = ColorTranslator.FromHtml("#fff3eb");
        public static readonly Color Background = ColorTranslator.FromHtml("#f2f4f9");
        public static readonly Color Surface = Color.White;
        public static readonly Color Line = ColorTranslator.FromHtml("#e4e7f0");
        public static readonly Color Text = ColorTranslator.FromHtml("#0f1533");
        public static readonly Color Muted = ColorTranslator.FromHtml("#646b85");
        public static readonly Color Faint = ColorTranslator.FromHtml("#9aa0b6");
        public static readonly Color Red = ColorTranslator.FromHtml("#cf2e3e");
        public static readonly Color Green = ColorTranslator.FromHtml("#0c8a5c");
        public static readonly Color Green50 = ColorTranslator.FromHtml("#e8f6ef");
        public static readonly Color Amber50 = ColorTranslator.FromHtml("#fff6e0");

        // Vazirmatn, the site's font, is built into the program (assets/fonts, SIL Open Font License).
        // Tahoma, which every Windows has, is the fallback.
        private static readonly PrivateFontCollection fonts = new PrivateFontCollection();
        private static readonly FontFamily family = LoadFonts();

        [DllImport("gdi32.dll")]
        private static extern IntPtr AddFontMemResourceEx(IntPtr font, uint length, IntPtr reserved, ref uint count);

        private static FontFamily LoadFonts()
        {
            try
            {
                foreach (string name in new[] { "Videro.Vazirmatn-Regular.ttf", "Videro.Vazirmatn-Bold.ttf" })
                {
                    using (Stream stream = typeof(Theme).Assembly.GetManifestResourceStream(name))
                    {
                        if (stream == null) return new FontFamily("Tahoma");
                        var data = new byte[stream.Length];
                        stream.Read(data, 0, data.Length);
                        // The memory stays for the life of the program: both GDI+ and GDI (TextRenderer) read it.
                        IntPtr memory = Marshal.AllocCoTaskMem(data.Length);
                        Marshal.Copy(data, 0, memory, data.Length);
                        fonts.AddMemoryFont(memory, data.Length);
                        uint count = 0;
                        AddFontMemResourceEx(memory, (uint) data.Length, IntPtr.Zero, ref count);
                    }
                }
                return fonts.Families.Length > 0 ? fonts.Families[0] : new FontFamily("Tahoma");
            }
            catch (Exception) { return new FontFamily("Tahoma"); }
        }

        public static FontFamily Family { get { return family; } }

        /// <summary>A folder with the Vazirmatn files for mpv's watermark, or null when it can't be written.</summary>
        public static string FontFolder()
        {
            try
            {
                string folder = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "Videro", "fonts");
                Directory.CreateDirectory(folder);
                foreach (string name in new[] { "Vazirmatn-Regular.ttf", "Vazirmatn-Bold.ttf" })
                {
                    using (Stream stream = typeof(Theme).Assembly.GetManifestResourceStream("Videro." + name))
                    {
                        if (stream == null) return null;
                        string file = Path.Combine(folder, name);
                        if (File.Exists(file) && new FileInfo(file).Length == stream.Length) continue;
                        using (var output = File.Create(file)) stream.CopyTo(output);
                    }
                }
                return folder;
            }
            catch (Exception) { return null; }
        }

        public static Font Font(float size, FontStyle style = FontStyle.Regular)
        {
            return new Font(family, size, style);
        }

        public static GraphicsPath Rounded(RectangleF area, float radius)
        {
            var path = new GraphicsPath();
            float d = Math.Max(1, Math.Min(radius * 2, Math.Min(area.Width, area.Height)));
            path.AddArc(area.X, area.Y, d, d, 180, 90);
            path.AddArc(area.Right - d, area.Y, d, d, 270, 90);
            path.AddArc(area.Right - d, area.Bottom - d, d, d, 0, 90);
            path.AddArc(area.X, area.Bottom - d, d, d, 90, 90);
            path.CloseFigure();
            return path;
        }

        /// <summary>Persian digits for display.</summary>
        public static string Fa(long value) { return Fa(value.ToString(System.Globalization.CultureInfo.InvariantCulture)); }

        public static string Fa(string value)
        {
            var text = value.ToCharArray();
            for (int i = 0; i < text.Length; i++) if (text[i] >= '0' && text[i] <= '9') text[i] = (char) ('۰' + text[i] - '0');
            return new string(text);
        }

        private static readonly string[] Months = { "فروردین", "اردیبهشت", "خرداد", "تیر", "مرداد", "شهریور", "مهر", "آبان", "آذر", "دی", "بهمن", "اسفند" };

        /// <summary>"۵ دی ۱۴۰۵" for a moment in Unix seconds.</summary>
        public static string Day(long seconds)
        {
            var day = DateTimeOffset.FromUnixTimeSeconds(seconds).LocalDateTime;
            var calendar = new System.Globalization.PersianCalendar();
            return Fa(calendar.GetDayOfMonth(day)) + " " + Months[calendar.GetMonth(day) - 1] + " " + Fa(calendar.GetYear(day));
        }

        /// <summary>The green «جواب تازه» tag, with its right edge at <paramref name="right"/>. Returns its left edge.</summary>
        public static int FreshTag(Graphics g, int right, int middle)
        {
            const string label = "جواب تازه";
            using (var font = Font(7.5f, FontStyle.Bold))
            {
                int width = TextRenderer.MeasureText(label, font).Width + 12;
                var tag = new RectangleF(right - width, middle - 10, width, 20);
                g.SmoothingMode = SmoothingMode.AntiAlias;
                using (var path = Rounded(tag, 10))
                using (var brush = new SolidBrush(Green50)) g.FillPath(brush, path);
                TextRenderer.DrawText(g, label, font, Rectangle.Round(tag), Green, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter |
                    TextFormatFlags.RightToLeft | TextFormatFlags.SingleLine);
                return right - width;
            }
        }

        public const int FreshTagWidth = 74;

        /// <summary>The Videro logo, built into the program.</summary>
        public static Image Logo(bool light)
        {
            using (Stream stream = typeof(Theme).Assembly.GetManifestResourceStream(light ? "Videro.logo-light.png" : "Videro.logo.png"))
                return stream == null ? null : Image.FromStream(stream);
        }
    }

    /// <summary>A white card with rounded corners, like .card on the site.</summary>
    internal sealed class Card : Panel
    {
        public Color Fill = Theme.Surface;
        public Color Border = Theme.Line;
        public int Radius = 16;

        public Card()
        {
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
        }

        protected override void OnPaintBackground(PaintEventArgs paint)
        {
            paint.Graphics.Clear(Parent != null ? Parent.BackColor : Theme.Background);
            paint.Graphics.SmoothingMode = SmoothingMode.AntiAlias;
            using (var path = Theme.Rounded(new RectangleF(0.5f, 0.5f, Width - 1.5f, Height - 1.5f), Radius))
            using (var fill = new SolidBrush(Fill))
            {
                paint.Graphics.FillPath(fill, path);
                if (Border != Color.Empty) using (var pen = new Pen(Border)) paint.Graphics.DrawPath(pen, path);
            }
        }
    }

    /// <summary>Lets screen readers and accessibility tools press the custom buttons and rows.</summary>
    internal sealed class Pressable : Control.ControlAccessibleObject
    {
        private readonly Control owner;
        private readonly AccessibleRole role;
        private readonly Action press;

        public Pressable(Control owner, AccessibleRole role, Action press) : base(owner)
        {
            this.owner = owner;
            this.role = role;
            this.press = press;
        }

        public override AccessibleRole Role { get { return role; } }
        public override string Name { get { return owner.AccessibleName ?? owner.Text; } set { } }
        public override string DefaultAction { get { return "Press"; } }
        public override AccessibleStates State
        {
            get { return base.State | (owner.Enabled ? AccessibleStates.Focusable : AccessibleStates.Unavailable); }
        }

        public override void DoDefaultAction()
        {
            if (owner.Enabled) owner.BeginInvoke(press);
        }
    }

    internal enum Glyph { None, Play, Pause, Back, Forward, Volume, Mute, Expand, Shrink, Refresh }

    /// <summary>A flat rounded button: orange for the main action, quiet for the rest. Can draw a simple icon.</summary>
    internal sealed class FlatButton : Control
    {
        public Color Fill = Theme.Orange;
        public Color HoverFill = Theme.Orange600;
        public Color Ink = Color.White;
        public Color Edge = Color.Empty;
        public int Radius = 10;
        public Glyph Icon;
        private bool fresh;
        private bool hover;
        private bool down;

        public FlatButton()
        {
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw |
                ControlStyles.UserPaint | ControlStyles.SupportsTransparentBackColor | ControlStyles.Selectable, true);
            Cursor = Cursors.Hand;
            Font = Theme.Font(9.5f, FontStyle.Bold);
            Size = new Size(110, 38);
            TabStop = true;
        }

        public static FlatButton Primary(string text)
        {
            return new FlatButton { Text = text };
        }

        public static FlatButton Quiet(string text)
        {
            return new FlatButton { Text = text, Fill = Theme.Navy50, HoverFill = Theme.Line, Ink = Theme.Navy };
        }

        /// <summary>A button of the dark player bar.</summary>
        public static FlatButton Player(Glyph icon, string text, string name)
        {
            return new FlatButton { Icon = icon, Text = text, AccessibleName = name, Fill = Color.FromArgb(22, 255, 255, 255),
                HoverFill = Color.FromArgb(46, 255, 255, 255), Edge = Color.FromArgb(31, 255, 255, 255), Radius = 9,
                Size = new Size(text.Length == 0 ? 38 : 58, 34), Font = Theme.Font(8.5f, FontStyle.Bold) };
        }

        /// <summary>Shows the «جواب تازه» tag beside the text.</summary>
        public bool Fresh
        {
            get { return fresh; }
            set { fresh = value; Invalidate(); }
        }

        /// <summary>A green dot in place of the tag, where the row has no room for it.</summary>
        public bool Compact;

        /// <summary>Makes the button as wide as its text and tag.</summary>
        public void Fit()
        {
            Width = TextRenderer.MeasureText(Text, Font).Width + (Compact ? 20 : 30) + (!fresh ? 0 : Compact ? 12 : Theme.FreshTagWidth + 8);
        }

        protected override AccessibleObject CreateAccessibilityInstance()
        {
            return new Pressable(this, AccessibleRole.PushButton, () => OnClick(EventArgs.Empty));
        }

        protected override void OnMouseEnter(EventArgs e) { hover = true; Invalidate(); base.OnMouseEnter(e); }
        protected override void OnMouseLeave(EventArgs e) { hover = false; down = false; Invalidate(); base.OnMouseLeave(e); }
        protected override void OnMouseDown(MouseEventArgs e) { down = true; Invalidate(); base.OnMouseDown(e); }
        protected override void OnMouseUp(MouseEventArgs e) { down = false; Invalidate(); base.OnMouseUp(e); }
        protected override void OnEnabledChanged(EventArgs e) { Invalidate(); base.OnEnabledChanged(e); }
        protected override void OnTextChanged(EventArgs e) { Invalidate(); base.OnTextChanged(e); }
        protected override void OnGotFocus(EventArgs e) { Invalidate(); base.OnGotFocus(e); }
        protected override void OnLostFocus(EventArgs e) { Invalidate(); base.OnLostFocus(e); }

        protected override bool IsInputKey(Keys key)
        {
            return key == Keys.Enter || key == Keys.Space || base.IsInputKey(key);
        }

        protected override void OnKeyUp(KeyEventArgs e)
        {
            if (e.KeyCode == Keys.Enter || e.KeyCode == Keys.Space) OnClick(EventArgs.Empty);
            base.OnKeyUp(e);
        }

        protected override void OnPaint(PaintEventArgs paint)
        {
            var g = paint.Graphics;
            g.SmoothingMode = SmoothingMode.AntiAlias;
            g.TextRenderingHint = System.Drawing.Text.TextRenderingHint.ClearTypeGridFit;
            Color fill = !Enabled ? Color.FromArgb(Math.Min(Fill.A, (byte) 110), Fill) : (hover || down ? HoverFill : Fill);
            using (var path = Theme.Rounded(new RectangleF(0.5f, 0.5f, Width - 1.5f, Height - 1.5f), Radius))
            {
                using (var brush = new SolidBrush(fill)) g.FillPath(brush, path);
                if (Edge != Color.Empty) using (var pen = new Pen(Edge)) g.DrawPath(pen, path);
                if (Focused && ShowFocusCues) using (var pen = new Pen(Theme.Orange, 2)) g.DrawPath(pen, path);
            }
            Color ink = Enabled ? Ink : Color.FromArgb(150, Ink);
            float iconSize = Math.Min(16, Height - 16);
            float textLeft = 0;
            if (Icon != Glyph.None)
            {
                float x = Text.Length == 0 ? (Width - iconSize) / 2 : 9;
                DrawGlyph(g, Icon, new RectangleF(x, (Height - iconSize) / 2, iconSize, iconSize), ink);
                textLeft = x + iconSize + 2;
            }
            if (Text.Length > 0)
            {
                if (fresh)
                {
                    // The text on the right, the tag on its left, both together in the middle.
                    int words = TextRenderer.MeasureText(Text, Font).Width;
                    int start = (Width + words + (Compact ? 12 : Theme.FreshTagWidth + 8)) / 2;
                    if (!Compact) Theme.FreshTag(g, start - words - 8, Height / 2);
                    else
                    {
                        using (var ring = new SolidBrush(Color.White)) g.FillEllipse(ring, start - words - 12, Height / 2 - 6, 12, 12);
                        using (var dot = new SolidBrush(Theme.Green)) g.FillEllipse(dot, start - words - 10, Height / 2 - 4, 8, 8);
                    }
                    TextRenderer.DrawText(g, Text, Font, new Rectangle(start - words, 0, words, Height), ink, TextFormatFlags.HorizontalCenter |
                        TextFormatFlags.VerticalCenter | TextFormatFlags.SingleLine | TextFormatFlags.RightToLeft);
                    return;
                }
                var area = new Rectangle((int) textLeft, 0, Width - (int) textLeft, Height);
                TextRenderer.DrawText(g, Text, Font, area, ink, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter |
                    TextFormatFlags.SingleLine | (RightToLeft == RightToLeft.Yes ? TextFormatFlags.RightToLeft : 0));
            }
        }

        public static void DrawGlyph(Graphics g, Glyph icon, RectangleF r, Color ink)
        {
            using (var brush = new SolidBrush(ink))
            using (var pen = new Pen(ink, 1.8f) { StartCap = LineCap.Round, EndCap = LineCap.Round, LineJoin = LineJoin.Round })
            {
                float cx = r.X + r.Width / 2, cy = r.Y + r.Height / 2;
                switch (icon)
                {
                    case Glyph.Play:
                        g.FillPolygon(brush, new[] { new PointF(r.X + r.Width * .22f, r.Y + 1), new PointF(r.Right - 1, cy), new PointF(r.X + r.Width * .22f, r.Bottom - 1) });
                        break;
                    case Glyph.Pause:
                        g.FillRectangle(brush, r.X + r.Width * .18f, r.Y + 1, r.Width * .22f, r.Height - 2);
                        g.FillRectangle(brush, r.X + r.Width * .6f, r.Y + 1, r.Width * .22f, r.Height - 2);
                        break;
                    case Glyph.Back:
                    case Glyph.Forward:
                        bool back = icon == Glyph.Back;
                        var arc = new RectangleF(r.X + 1, r.Y + 1, r.Width - 2, r.Height - 2);
                        g.DrawArc(pen, arc, back ? 200 : -20, back ? 250 : -250);
                        float ax = back ? arc.X + arc.Width * .06f : arc.Right - arc.Width * .06f;
                        float ay = cy - arc.Height * .17f;
                        g.FillPolygon(brush, back
                            ? new[] { new PointF(ax - 3, ay - 4), new PointF(ax + 4, ay - 3), new PointF(ax, ay + 3) }
                            : new[] { new PointF(ax + 3, ay - 4), new PointF(ax - 4, ay - 3), new PointF(ax, ay + 3) });
                        break;
                    case Glyph.Volume:
                    case Glyph.Mute:
                        g.FillPolygon(brush, new[] { new PointF(r.X, cy - 3), new PointF(r.X + 4, cy - 3), new PointF(r.X + 9, cy - 7),
                            new PointF(r.X + 9, cy + 7), new PointF(r.X + 4, cy + 3), new PointF(r.X, cy + 3) });
                        if (icon == Glyph.Volume)
                        {
                            g.DrawArc(pen, r.X + 6, cy - 4, 8, 8, -55, 110);
                            g.DrawArc(pen, r.X + 6, cy - 7.5f, 14, 15, -50, 100);
                        }
                        else
                        {
                            g.DrawLine(pen, r.X + 11.5f, cy - 3.5f, r.Right - 1, cy + 3.5f);
                            g.DrawLine(pen, r.X + 11.5f, cy + 3.5f, r.Right - 1, cy - 3.5f);
                        }
                        break;
                    case Glyph.Expand:
                    case Glyph.Shrink:
                        float k = r.Width * .34f;
                        bool expand = icon == Glyph.Expand;
                        foreach (var corner in new[] { new PointF(r.X, r.Y), new PointF(r.Right, r.Y), new PointF(r.X, r.Bottom), new PointF(r.Right, r.Bottom) })
                        {
                            float sx = corner.X == r.X ? 1 : -1, sy = corner.Y == r.Y ? 1 : -1;
                            var tip = expand ? corner : new PointF(corner.X + sx * k, corner.Y + sy * k);
                            g.DrawLine(pen, tip.X, tip.Y, tip.X + sx * k * (expand ? 1 : -1), tip.Y);
                            g.DrawLine(pen, tip.X, tip.Y, tip.X, tip.Y + sy * k * (expand ? 1 : -1));
                        }
                        break;
                    case Glyph.Refresh:
                        g.DrawArc(pen, r.X + 1, r.Y + 1, r.Width - 2, r.Height - 2, -60, 300);
                        g.FillPolygon(brush, new[] { new PointF(r.Right - 1, r.Y - 1), new PointF(r.Right, r.Y + 6), new PointF(r.Right - 7, r.Y + 4) });
                        break;
                }
            }
        }
    }

    /// <summary>A slim progress bar the viewer can click or drag: the seek bar and the volume bar.</summary>
    internal sealed class Slider : Control
    {
        private double value;
        private double maximum = 1;
        private bool dragging;
        public Color Track = Color.FromArgb(60, 255, 255, 255);
        public Color Progress = Theme.Orange;
        /// <summary>False for a plain progress bar (the update download) that only shows a value.</summary>
        public bool Interactive = true;
        public event Action<double> Moved;

        public Slider()
        {
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw |
                ControlStyles.UserPaint | ControlStyles.SupportsTransparentBackColor | ControlStyles.Selectable, true);
            BackColor = Color.Transparent;
            Cursor = Cursors.Hand;
            Height = 18;
            TabStop = true;
        }

        public double Maximum { get { return maximum; } set { maximum = Math.Max(0.001, value); Invalidate(); } }
        public double Value { get { return value; } set { this.value = Math.Max(0, Math.Min(maximum, value)); Invalidate(); } }
        public bool Dragging { get { return dragging; } }

        private void Pick(int x)
        {
            if (!Enabled || !Interactive) return;
            // Left to right, like the web player's bar: the start of the video is on the left.
            Value = Math.Max(0, Math.Min(1, (x - 6) / (double) Math.Max(1, Width - 12))) * maximum;
            if (Moved != null) Moved(value);
        }

        protected override void OnMouseDown(MouseEventArgs e) { dragging = true; Capture = true; Pick(e.X); base.OnMouseDown(e); }
        protected override void OnMouseMove(MouseEventArgs e) { if (dragging) Pick(e.X); base.OnMouseMove(e); }
        protected override void OnMouseUp(MouseEventArgs e) { dragging = false; Capture = false; base.OnMouseUp(e); }
        protected override void OnEnabledChanged(EventArgs e) { Invalidate(); base.OnEnabledChanged(e); }

        protected override void OnPaint(PaintEventArgs paint)
        {
            var g = paint.Graphics;
            g.SmoothingMode = SmoothingMode.AntiAlias;
            float y = Height / 2f, left = 6, width = Math.Max(1, Width - 12);
            float done = (float) (value / maximum) * width;
            using (var track = new Pen(Track, 4) { StartCap = LineCap.Round, EndCap = LineCap.Round })
                g.DrawLine(track, left, y, left + width, y);
            if (!Enabled && Interactive) return;
            using (var progress = new Pen(Progress, 4) { StartCap = LineCap.Round, EndCap = LineCap.Round })
                if (done > 0.5f) g.DrawLine(progress, left, y, left + done, y);
            if (Interactive) using (var knob = new SolidBrush(Progress)) g.FillEllipse(knob, left + done - 6, y - 6, 12, 12);
        }
    }
}
