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
        private readonly List<Heading> courses = new List<Heading>();
        private readonly List<Control> items = new List<Control>();
        // Drawers the viewer opened; kept across refreshes. Everything starts closed.
        private readonly HashSet<string> open = new HashSet<string>();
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
            foreach (Control old in items) old.Dispose();
            Controls.Clear();
            rows.Clear();
            courses.Clear();
            items.Clear();
            foreach (var course in PlayerService.List(catalog, "courses"))
            {
                var courseHeading = new Heading(PlayerService.Text(course, "title"), true, "c" + PlayerService.Text(course, "id"));
                courseHeading.Toggled += Toggle;
                courses.Add(courseHeading);
                items.Add(courseHeading);
                foreach (var chapter in PlayerService.List(course, "chapters"))
                {
                    var chapterHeading = new Heading(PlayerService.Text(chapter, "title"), false, "h" + PlayerService.Text(chapter, "id"));
                    chapterHeading.Toggled += Toggle;
                    courseHeading.Children.Add(chapterHeading);
                    items.Add(chapterHeading);
                    int number = 0;
                    foreach (var part in PlayerService.List(chapter, "lessons"))
                    {
                        part["course_contact"] = PlayerService.Text(course, "contact");
                        part["course_support"] = PlayerService.Text(course, "support");
                        part["course_title"] = PlayerService.Text(course, "title");
                        var row = new LessonRow(part, ++number);
                        row.Click += (sender, args) => { if (Opened != null) Opened(row.Item); };
                        chapterHeading.Children.Add(row);
                        rows.Add(row);
                        items.Add(row);
                    }
                }
                items.Add(new Gap());
            }
            Apply();
            ResumeLayout();
        }

        public void Mark(Dictionary<string, object> current)
        {
            foreach (var row in rows) row.Current = row.Item == current;
        }

        private void Toggle(Heading heading)
        {
            if (!open.Remove(heading.Key)) open.Add(heading.Key);
            SuspendLayout();
            Apply();
            ResumeLayout();
        }

        // Only the open drawers' rows are placed in the panel, in order, so docking never shuffles them.
        private void Apply()
        {
            var shown = new HashSet<Control>();
            foreach (var course in courses)
            {
                course.Expanded = open.Contains(course.Key);
                foreach (Heading chapter in course.Children)
                {
                    chapter.Expanded = open.Contains(chapter.Key);
                    if (!course.Expanded) continue;
                    shown.Add(chapter);
                    if (chapter.Expanded) foreach (Control row in chapter.Children) shown.Add(row);
                }
            }
            int scroll = -AutoScrollPosition.Y;
            Controls.Clear();
            // Dock = Top stacks the last added control on top, so add from the end.
            for (int i = items.Count - 1; i >= 0; i--)
                if (items[i] is Heading && courses.Contains((Heading) items[i]) || items[i] is Gap || shown.Contains(items[i]))
                    Controls.Add(items[i]);
            AutoScrollPosition = new Point(0, scroll);
            Invalidate(true);
        }

        private sealed class Gap : Control
        {
            public Gap() { Dock = DockStyle.Top; Height = 8; BackColor = Theme.Surface; TabStop = false; }
        }

        /// <summary>A course or chapter title that opens and closes the drawer under it.</summary>
        private sealed class Heading : Control
        {
            private readonly bool course;
            private bool expanded;
            private bool hover;
            public readonly string Key;
            public readonly List<Control> Children = new List<Control>();
            public event Action<Heading> Toggled;

            public Heading(string text, bool course, string key)
            {
                this.course = course;
                Key = key;
                Text = text;
                Dock = DockStyle.Top;
                Height = course ? 52 : 42;
                Font = course ? Theme.Font(10.5f, FontStyle.Bold) : Theme.Font(9.5f, FontStyle.Bold);
                Cursor = Cursors.Hand;
                TabStop = true;
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw |
                    ControlStyles.UserPaint | ControlStyles.Selectable, true);
            }

            public bool Expanded
            {
                get { return expanded; }
                set
                {
                    if (expanded == value) return;
                    expanded = value;
                    AccessibleDescription = value ? "باز" : "بسته";
                    Invalidate();
                }
            }

            protected override AccessibleObject CreateAccessibilityInstance()
            {
                return new Pressable(this, AccessibleRole.PushButton, () => OnClick(EventArgs.Empty));
            }

            protected override void OnClick(EventArgs e) { if (Toggled != null) Toggled(this); base.OnClick(e); }
            protected override void OnMouseEnter(EventArgs e) { hover = true; Invalidate(); base.OnMouseEnter(e); }
            protected override void OnMouseLeave(EventArgs e) { hover = false; Invalidate(); base.OnMouseLeave(e); }
            protected override void OnGotFocus(EventArgs e) { Invalidate(); base.OnGotFocus(e); }
            protected override void OnLostFocus(EventArgs e) { Invalidate(); base.OnLostFocus(e); }
            protected override bool IsInputKey(Keys key) { return key == Keys.Enter || key == Keys.Space || base.IsInputKey(key); }
            protected override void OnKeyDown(KeyEventArgs e)
            {
                if (e.KeyCode == Keys.Enter || e.KeyCode == Keys.Space) OnClick(EventArgs.Empty);
                base.OnKeyDown(e);
            }

            protected override void OnPaint(PaintEventArgs paint)
            {
                var g = paint.Graphics;
                g.Clear(Theme.Surface);
                g.SmoothingMode = System.Drawing.Drawing2D.SmoothingMode.AntiAlias;
                var box = course ? new RectangleF(1, 4, Width - 3, Height - 6) : new RectangleF(8, 3, Width - 11, Height - 6);
                Color fill = course ? (hover || Focused ? Theme.Navy50 : Theme.Background) : (hover || Focused ? Theme.Background : Theme.Surface);
                using (var path = Theme.Rounded(box, 12))
                using (var brush = new SolidBrush(fill))
                    g.FillPath(brush, path);

                // Chevron on the left: down when closed, up when open.
                float cx = box.X + 18, cy = box.Y + box.Height / 2;
                using (var pen = new Pen(course ? Theme.Navy : Theme.Muted, 1.8f))
                {
                    pen.StartCap = pen.EndCap = System.Drawing.Drawing2D.LineCap.Round;
                    float d = expanded ? -2.5f : 2.5f;
                    g.DrawLines(pen, new[] { new PointF(cx - 5, cy - d), new PointF(cx, cy + d), new PointF(cx + 5, cy - d) });
                }
                var area = new Rectangle((int) box.X + 34, (int) box.Y, (int) box.Width - 46, (int) box.Height);
                TextRenderer.DrawText(g, Text, Font, area, course ? Theme.Navy : Theme.Text,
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
            // The lesson has a description: the row says so under its title.
            private readonly bool described;
            private bool current;
            private bool hover;

            public LessonRow(Dictionary<string, object> item, int number)
            {
                Item = item;
                this.number = number;
                allowed = PlayerService.Text(item, "allowed") == "True";
                string type = PlayerService.Text(item, "kind");
                kind = !allowed ? "قفل" : type == "text" ? "متن" : type == "link" ? "لینک ↗" : type == "exam" ? "آزمون" : "ویدئو";
                Text = PlayerService.Text(item, "title");
                described = allowed && DescriptionView.Parts(PlayerService.Text(item, "description")).Count > 0;
                AccessibleName = Text + (allowed ? "" : "، قفل") + (described ? "، دارای توضیحات" : "");
                Dock = DockStyle.Top;
                Height = described ? 62 : 46;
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
                var title = described ? new Rectangle(70, 5, (int) badge.X - 78, 28) : new Rectangle(70, 0, (int) badge.X - 78, Height);
                TextRenderer.DrawText(g, Text, current ? Theme.Font(9.5f, FontStyle.Bold) : Font, title, ink,
                    TextFormatFlags.Right | TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft |
                    TextFormatFlags.EndEllipsis | TextFormatFlags.SingleLine);
                if (described)
                {
                    const string label = "دارای توضیحات";
                    Font tagFont = Theme.Font(7.5f, FontStyle.Bold);
                    int width = TextRenderer.MeasureText(label, tagFont).Width + 12;
                    var tag = new RectangleF(title.Right - width, 34, width, 20);
                    using (var path = Theme.Rounded(tag, 6))
                    using (var brush = new SolidBrush(current ? Theme.Orange : Theme.Orange50))
                        g.FillPath(brush, path);
                    TextRenderer.DrawText(g, label, tagFont, Rectangle.Round(tag), current ? Color.White : Theme.Orange600,
                        TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft | TextFormatFlags.SingleLine);
                }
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
