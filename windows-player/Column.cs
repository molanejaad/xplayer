using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Linq;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>
    /// Controls under each other, each as tall as its text needs at the current width. Columns can hold columns, so a card with
    /// a few lines and buttons is one too. A <see cref="ScrollHost"/> gives the outer one its width.
    /// </summary>
    internal sealed class Column : Panel
    {
        private readonly List<Control> items = new List<Control>();
        private readonly Dictionary<Control, int> gaps = new Dictionary<Control, int>();
        private readonly HashSet<Control> stretched = new HashSet<Control>();
        private readonly HashSet<Control> hidden = new HashSet<Control>();
        public readonly Color Fill;
        public Color Edge = Color.Empty;
        public int Radius = 12;
        /// <summary>The orange line on the right of a teacher's answer.</summary>
        public Color Rule = Color.Empty;
        /// <summary>The width its content needs, or 0 for all of the available width. A message bubble is only as wide as its text.</summary>
        public int Wanted;
        public bool OnLeft;

        public Column(Color fill, Padding padding)
        {
            Fill = fill;
            BackColor = fill;
            Padding = padding;
            RightToLeft = RightToLeft.No; // every row draws its own right-to-left text
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
        }

        /// <summary>Adds a control. A stretched button takes the whole width; otherwise it keeps its own and stands on the right.</summary>
        public T Put<T>(T control, int gapAfter, bool stretch = false) where T : Control
        {
            items.Add(control);
            gaps[control] = gapAfter;
            if (stretch) stretched.Add(control);
            Controls.Add(control);
            return control;
        }

        public void Remove(Control control)
        {
            items.Remove(control);
            gaps.Remove(control);
            stretched.Remove(control);
            hidden.Remove(control);
            Controls.Remove(control);
            control.Dispose();
        }

        public void Clear()
        {
            foreach (var control in items.ToList()) Remove(control);
        }

        public void ShowItem(Control control, bool show)
        {
            if (show) hidden.Remove(control); else hidden.Add(control);
            control.Visible = show;
        }

        /// <summary>Places the rows for this width and returns the height they take.</summary>
        public int Arrange(int width)
        {
            int inner = Math.Max(40, width - Padding.Horizontal);
            int y = Padding.Top;
            int last = 0;
            foreach (var control in items)
            {
                if (hidden.Contains(control)) continue;
                int w = inner;
                int x = Padding.Left;
                int height;
                var column = control as Column;
                if (column != null)
                {
                    if (column.Wanted > 0) w = Math.Min(inner * 85 / 100, column.Wanted);
                    height = column.Arrange(w);
                    if (!column.OnLeft) x += inner - w;
                }
                else if (control is Label)
                {
                    height = TextHeight(control, w);
                }
                else if (control is FlatButton && !stretched.Contains(control))
                {
                    w = Math.Min(inner, control.Width);
                    height = control.Height;
                    x += inner - w;
                }
                else
                {
                    // A text box reports its new height while its width changes.
                    if (control.Width != w) control.Width = w;
                    height = control.Height;
                }
                control.Bounds = new Rectangle(x, y, w, height);
                last = gaps[control];
                y += height + last;
            }
            return y - last + Padding.Bottom;
        }

        private static int TextHeight(Control label, int width)
        {
            return TextRenderer.MeasureText(label.Text.Length == 0 ? " " : label.Text, label.Font, new Size(width - label.Padding.Horizontal, int.MaxValue),
                TextFormatFlags.WordBreak | TextFormatFlags.RightToLeft | TextFormatFlags.NoPrefix).Height + label.Padding.Vertical + 2;
        }

        protected override void OnPaintBackground(PaintEventArgs paint)
        {
            var g = paint.Graphics;
            g.Clear(Parent != null && Radius > 1 ? Parent.BackColor : Fill);
            if (Radius > 1) g.SmoothingMode = SmoothingMode.AntiAlias;
            if (Radius > 1) using (var path = Theme.Rounded(new RectangleF(0.5f, 0.5f, Width - 1.5f, Height - 1.5f), Radius))
            using (var brush = new SolidBrush(Fill))
            {
                g.FillPath(brush, path);
                if (Edge != Color.Empty) using (var pen = new Pen(Edge)) g.DrawPath(pen, path);
            }
            if (Rule != Color.Empty) using (var brush = new SolidBrush(Rule)) g.FillRectangle(brush, Width - 3, 0, 3, Height);
        }

        // ---------- The rows most pages use ----------

        public static Label Line(string value, float size, Color ink, Color fill, FontStyle style = FontStyle.Regular)
        {
            return new Label { Text = value, Font = Theme.Font(size, style), ForeColor = ink, BackColor = fill, AutoSize = false,
                // In a right-to-left label "left" is the side the text starts from: the right one.
                TextAlign = ContentAlignment.TopLeft, RightToLeft = RightToLeft.Yes, UseMnemonic = false };
        }

        /// <summary>A line that says how something went: red for a problem, green for done.</summary>
        public static void Tell(Label label, string value, Color ink)
        {
            label.Text = value;
            label.ForeColor = ink;
        }
    }

    /// <summary>Scrolls one column and keeps it as wide as the room it has.</summary>
    internal sealed class ScrollHost : Panel
    {
        public readonly Column Page;
        private bool laying;

        public ScrollHost(Color fill, Padding padding)
        {
            AutoScroll = true;
            BackColor = fill;
            RightToLeft = RightToLeft.Yes; // the scroll bar on the left, as in the rest of the app
            Page = new Column(fill, padding) { Radius = 1 };
            Controls.Add(Page);
        }

        public void Arrange()
        {
            if (laying || IsDisposed || ClientSize.Width < 60) return;
            laying = true;
            try
            {
                // The scroll bar that appears takes some width, so the text may need another round.
                for (int round = 0; round < 3; round++)
                {
                    int width = ClientSize.Width;
                    int height = Page.Arrange(width);
                    Page.Bounds = new Rectangle(0, AutoScrollPosition.Y, width, height);
                    AutoScrollMinSize = new Size(0, height);
                    PerformLayout();
                    if (ClientSize.Width == width) break;
                }
                Page.Location = new Point(0, AutoScrollPosition.Y);
            }
            finally { laying = false; }
        }

        public void ScrollBy(int delta)
        {
            AutoScrollPosition = new Point(0, Math.Max(0, -AutoScrollPosition.Y - delta / 120 * 60));
        }

        public void ScrollToEnd()
        {
            AutoScrollPosition = new Point(0, Math.Max(0, Page.Height - ClientSize.Height));
        }

        /// <summary>Text the viewer or the teacher wrote: it can be selected and copied.</summary>
        public RichTextBox Written(string value, float size, Color ink, Color fill, FontStyle style = FontStyle.Regular)
        {
            var box = DescriptionView.Block(value, fill, Theme.Font(size, style), ink, ScrollBy, Arrange);
            box.AccessibleName = value;
            return box;
        }

        protected override void OnClientSizeChanged(EventArgs e)
        {
            base.OnClientSizeChanged(e);
            Arrange();
        }

        // Selecting text must not move the page.
        protected override Point ScrollToControl(Control active)
        {
            var box = active as RichTextBox;
            return box != null && box.ReadOnly ? DisplayRectangle.Location : base.ScrollToControl(active);
        }
    }

    /// <summary>Where the viewer writes: a rounded box with a limit, and "۲۶ از ۱۰۰۰ حرف" under it when asked.</summary>
    internal sealed class Writing : Panel
    {
        private readonly TextBox box = new TextBox();
        private readonly Color fill;

        public Writing(int limit, int height, Color fill, string name)
        {
            this.fill = fill;
            Height = height;
            BackColor = fill;
            Padding = new Padding(12, 9, 12, 9);
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
            box.Multiline = true;
            box.AcceptsReturn = true;
            box.BorderStyle = BorderStyle.None;
            box.Dock = DockStyle.Fill;
            box.BackColor = fill;
            box.ForeColor = Theme.Text;
            box.Font = Theme.Font(10.5f);
            box.RightToLeft = RightToLeft.Yes;
            box.MaxLength = limit;
            box.AccessibleName = name;
            box.KeyDown += (sender, args) => { if (args.Control && args.KeyCode == Keys.A) { box.SelectAll(); args.SuppressKeyPress = true; } };
            Controls.Add(box);
        }

        public TextBox Box { get { return box; } }
        /// <summary>The text as the site counts it: one character for a new line.</summary>
        public string Value { get { return box.Text.Replace("\r\n", "\n"); } }

        protected override void OnPaintBackground(PaintEventArgs paint)
        {
            paint.Graphics.Clear(Parent != null ? Parent.BackColor : fill);
            paint.Graphics.SmoothingMode = SmoothingMode.AntiAlias;
            using (var path = Theme.Rounded(new RectangleF(0.5f, 0.5f, Width - 1.5f, Height - 1.5f), 12))
            using (var brush = new SolidBrush(fill))
            using (var pen = new Pen(Theme.Line))
            {
                paint.Graphics.FillPath(brush, path);
                paint.Graphics.DrawPath(pen, path);
            }
        }
    }
}
