using System;
using System.Collections.Generic;
using System.Drawing;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>The viewer's courses in the sidebar, drawn like the playlist of the web player.</summary>
    internal sealed class CatalogView : Panel
    {
        private readonly List<LessonRow> rows = new List<LessonRow>();
        public event Action<Dictionary<string, object>> Opened;

        public CatalogView()
        {
            AutoScroll = true;
            BackColor = Theme.Surface;
            RightToLeft = RightToLeft.Yes;
            DoubleBuffered = true;
        }

        public int LessonCount { get { return rows.Count; } }

        public void Show(Dictionary<string, object> catalog)
        {
            SuspendLayout();
            foreach (Control old in Controls) old.Dispose();
            Controls.Clear();
            rows.Clear();
            var items = new List<Control>();
            foreach (var course in PlayerService.List(catalog, "courses"))
            {
                items.Add(new Heading(PlayerService.Text(course, "title"), true));
                foreach (var chapter in PlayerService.List(course, "chapters"))
                {
                    items.Add(new Heading(PlayerService.Text(chapter, "title"), false));
                    int number = 0;
                    foreach (var part in PlayerService.List(chapter, "lessons"))
                    {
                        part["course_contact"] = PlayerService.Text(course, "contact");
                        part["course_title"] = PlayerService.Text(course, "title");
                        var row = new LessonRow(part, ++number);
                        row.Click += (sender, args) => { if (Opened != null) Opened(row.Item); };
                        rows.Add(row);
                        items.Add(row);
                    }
                }
            }
            // Dock = Top stacks the last added control on top, so add from the end.
            for (int i = items.Count - 1; i >= 0; i--) Controls.Add(items[i]);
            ResumeLayout();
        }

        public void Mark(Dictionary<string, object> current)
        {
            foreach (var row in rows) row.Current = row.Item == current;
        }

        private sealed class Heading : Control
        {
            private readonly bool course;

            public Heading(string text, bool course)
            {
                this.course = course;
                Text = text;
                Dock = DockStyle.Top;
                Height = course ? 46 : 32;
                Font = course ? Theme.Font(10.5f, FontStyle.Bold) : Theme.Font(8.5f, FontStyle.Bold);
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
            }

            protected override void OnPaint(PaintEventArgs paint)
            {
                paint.Graphics.Clear(Theme.Surface);
                var area = new Rectangle(8, course ? 10 : 6, Width - 16, Height - (course ? 10 : 6));
                TextRenderer.DrawText(paint.Graphics, Text, Font, area, course ? Theme.Navy : Theme.Muted,
                    TextFormatFlags.Right | TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft |
                    TextFormatFlags.EndEllipsis | TextFormatFlags.SingleLine);
            }
        }

        private sealed class LessonRow : Control
        {
            public readonly Dictionary<string, object> Item;
            private readonly int number;
            private readonly bool allowed;
            private readonly string kind;
            private bool current;
            private bool hover;

            public LessonRow(Dictionary<string, object> item, int number)
            {
                Item = item;
                this.number = number;
                allowed = PlayerService.Text(item, "allowed") == "True";
                string type = PlayerService.Text(item, "kind");
                kind = !allowed ? "قفل" : type == "text" ? "متن" : type == "link" ? "لینک ↗" : "ویدئو";
                Text = PlayerService.Text(item, "title");
                AccessibleName = Text + (allowed ? "" : "، قفل");
                Dock = DockStyle.Top;
                Height = 46;
                Font = Theme.Font(9.5f);
                Cursor = Cursors.Hand;
                TabStop = true;
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw |
                    ControlStyles.UserPaint | ControlStyles.Selectable, true);
            }

            public bool Current { get { return current; } set { if (current != value) { current = value; Invalidate(); } } }

            protected override AccessibleObject CreateAccessibilityInstance()
            {
                return new Pressable(this, AccessibleRole.PushButton, () => OnClick(EventArgs.Empty));
            }

            protected override void OnMouseEnter(EventArgs e) { hover = true; Invalidate(); base.OnMouseEnter(e); }
            protected override void OnMouseLeave(EventArgs e) { hover = false; Invalidate(); base.OnMouseLeave(e); }
            protected override void OnGotFocus(EventArgs e) { Invalidate(); base.OnGotFocus(e); }
            protected override void OnLostFocus(EventArgs e) { Invalidate(); base.OnLostFocus(e); }
            protected override bool IsInputKey(Keys key) { return key == Keys.Enter || base.IsInputKey(key); }
            protected override void OnKeyDown(KeyEventArgs e)
            {
                if (e.KeyCode == Keys.Enter) OnClick(EventArgs.Empty);
                base.OnKeyDown(e);
            }

            protected override void OnPaint(PaintEventArgs paint)
            {
                var g = paint.Graphics;
                g.Clear(Theme.Surface);
                g.SmoothingMode = System.Drawing.Drawing2D.SmoothingMode.AntiAlias;
                var box = new RectangleF(2, 3, Width - 5, Height - 6);
                Color fill = current ? Theme.Navy : hover || Focused ? Theme.Navy50 : Theme.Surface;
                using (var path = Theme.Rounded(box, 12))
                using (var brush = new SolidBrush(fill))
                    g.FillPath(brush, path);

                var badge = new RectangleF(box.Right - 36, box.Y + (box.Height - 26) / 2, 26, 26);
                using (var path = Theme.Rounded(badge, 8))
                using (var brush = new SolidBrush(current ? Theme.Orange : allowed ? Theme.Background : Theme.Background))
                    g.FillPath(brush, path);
                if (current)
                    FlatButton.DrawGlyph(g, Glyph.Play, new RectangleF(badge.X + 8, badge.Y + 7, 11, 12), Color.White);
                else
                    TextRenderer.DrawText(g, allowed ? Persian(number) : "🔒", Theme.Font(8.5f, FontStyle.Bold), Rectangle.Round(badge),
                        allowed ? Theme.Navy : Theme.Faint, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter);

                Color ink = current ? Color.White : allowed ? Theme.Text : Theme.Faint;
                var title = new Rectangle(70, 0, (int) badge.X - 78, Height);
                TextRenderer.DrawText(g, Text, current ? Theme.Font(9.5f, FontStyle.Bold) : Font, title, ink,
                    TextFormatFlags.Right | TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft |
                    TextFormatFlags.EndEllipsis | TextFormatFlags.SingleLine);
                TextRenderer.DrawText(g, kind, Theme.Font(8), new Rectangle(10, 0, 58, Height),
                    current ? Color.FromArgb(200, 255, 255, 255) : Theme.Faint,
                    TextFormatFlags.Left | TextFormatFlags.VerticalCenter | TextFormatFlags.SingleLine);
            }

            private static string Persian(int value)
            {
                char[] digits = value.ToString(System.Globalization.CultureInfo.InvariantCulture).ToCharArray();
                for (int i = 0; i < digits.Length; i++) digits[i] = (char) ('۰' + (digits[i] - '0'));
                return new string(digits);
            }
        }
    }
}
