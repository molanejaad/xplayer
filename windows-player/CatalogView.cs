using System;
using System.Collections.Generic;
using System.Drawing;
using System.Linq;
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
        // Announced courses, above the viewer's own ones.
        private readonly HashSet<Control> news = new HashSet<Control>();
        public event Action<Dictionary<string, object>> Opened;
        public event Action<Dictionary<string, object>> Announced;
        /// <summary>The viewer wants to write to the teacher of a course.</summary>
        public event Action<Dictionary<string, object>> Message;
        /// <summary>The free mini course (its token) of a course the viewer doesn't have.</summary>
        public event Action<string> Mini;

        public CatalogView()
        {
            AutoScroll = true;
            BackColor = Theme.Surface;
            RightToLeft = RightToLeft.Yes;
            DoubleBuffered = true;
        }

        public int LessonCount { get { return rows.Count; } }

        /// <param name="bar">Announced courses, shown above the list.</param>
        public void Show(Dictionary<string, object> catalog, IEnumerable<Dictionary<string, object>> bar, PlayerService service)
        {
            SuspendLayout();
            foreach (Control old in items) old.Dispose();
            Controls.Clear();
            rows.Clear();
            courses.Clear();
            items.Clear();
            news.Clear();
            foreach (var item in bar)
            {
                var one = item;
                var row = new CoverRow(service, PlayerService.Text(item, "title"), "مینی‌دورهٔ رایگان · " + PlayerService.Text(item, "teacher"),
                    PlayerService.Text(item, "cover"), true) { Dock = DockStyle.Top };
                row.Click += (sender, args) => { if (Announced != null) Announced(one); };
                news.Add(row);
                items.Add(row);
            }
            if (news.Count > 0) items.Add(new Gap());
            foreach (var course in PlayerService.List(catalog, "courses"))
            {
                var own = course;
                bool locked = PlayerService.Yes(course, "locked");
                var courseHeading = new Heading(PlayerService.Text(course, "title"), true, "c" + PlayerService.Text(course, "id"), course, locked);
                courseHeading.Toggled += Toggle;
                courses.Add(courseHeading);
                items.Add(courseHeading);
                var messages = PlayerService.Part(course, "messages");
                if (locked) items.Add(courseHeading.Extra = Offer(course));
                else if (messages != null) items.Add(courseHeading.Extra = Row(new Padding(8, 2, 3, 6), box =>
                {
                    bool on = PlayerService.Yes(messages, "on");
                    courseHeading.Message = box.Put(on ? FlatButton.Primary("ارسال پیام به مدرس") : FlatButton.Quiet("پیام‌های شما و مدرس"), 0, true);
                    courseHeading.Message.Click += (sender, args) => { if (Message != null) Message(own); };
                }));
                foreach (var chapter in PlayerService.List(course, "chapters"))
                {
                    var chapterHeading = new Heading(PlayerService.Text(chapter, "title"), false, "h" + PlayerService.Text(chapter, "id"), chapter, locked);
                    chapterHeading.Toggled += Toggle;
                    courseHeading.Children.Add(chapterHeading);
                    items.Add(chapterHeading);
                    int number = 0;
                    foreach (var part in PlayerService.List(chapter, "lessons"))
                    {
                        part["course_contact"] = PlayerService.Text(course, "contact");
                        part["course_support"] = PlayerService.Text(course, "support");
                        part["course_title"] = PlayerService.Text(course, "title");
                        part["course"] = course;
                        var row = new LessonRow(part, ++number) { Dock = DockStyle.Top };
                        row.Click += (sender, args) => { if (Opened != null) Opened(row.Item); };
                        chapterHeading.Lessons.Add(row);
                        rows.Add(row);
                        items.Add(row);
                    }
                }
                items.Add(new Gap());
            }
            Apply();
            ResumeLayout();
            ShowFresh();
        }

        // Full-width content between the rows, as tall as it needs.
        private static Column Row(Padding padding, Action<Column> fill)
        {
            var row = new Column(Theme.Surface, padding) { Radius = 1, Dock = DockStyle.Top };
            fill(row);
            row.SizeChanged += (sender, args) => FitRow(row);
            FitRow(row);
            return row;
        }

        private static void FitRow(Column row)
        {
            int height = row.Arrange(row.Width);
            if (row.Height != height) row.Height = height;
        }

        /// <summary>What a locked course offers: the teacher's message and its free mini course.</summary>
        private Column Offer(Dictionary<string, object> course)
        {
            return Row(new Padding(8, 2, 3, 6), row =>
            {
                string token = PlayerService.Text(course, "mini");
                var words = row.Put(new Column(Theme.Orange50, new Padding(14, 9, 14, 9)), 8);
                words.Put(Column.Line(PlayerService.Text(course, "contact"), 9, ColorTranslator.FromHtml("#8a3a08"), Theme.Orange50), 0);
                if (token.Length == 0) return;
                var watch = row.Put(FlatButton.Primary("تماشای رایگان مینی‌دوره"), 0, true);
                watch.Click += (sender, args) => { if (Mini != null) Mini(token); };
            });
        }

        /// <summary>Shows «جواب تازه» on every course, chapter and lesson with an answer the viewer hasn't read yet.</summary>
        public void ShowFresh()
        {
            foreach (var row in rows) row.Fresh = PlayerService.Yes(row.Item, "fresh");
            foreach (var course in courses)
            {
                bool message = PlayerService.Yes(PlayerService.Part(course.Item, "messages"), "fresh");
                if (course.Message != null) course.Message.Fresh = message;
                foreach (var chapter in course.Children)
                    chapter.Fresh = PlayerService.List(chapter.Item, "lessons").Any(lesson => PlayerService.Yes(lesson, "fresh"));
                course.Fresh = message || course.Children.Any(chapter => chapter.Fresh);
            }
        }

        /// <summary>The same lesson in the list as it is now, after a refresh.</summary>
        public Dictionary<string, object> Find(Dictionary<string, object> lesson)
        {
            string id = PlayerService.Text(lesson, "id");
            foreach (var row in rows) if (PlayerService.Text(row.Item, "id") == id) return row.Item;
            return null;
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
                if (course.Expanded && course.Extra != null) shown.Add(course.Extra);
                foreach (var chapter in course.Children)
                {
                    chapter.Expanded = open.Contains(chapter.Key);
                    if (!course.Expanded) continue;
                    shown.Add(chapter);
                    if (chapter.Expanded) foreach (var row in chapter.Lessons) shown.Add(row);
                }
            }
            int scroll = -AutoScrollPosition.Y;
            Controls.Clear();
            // Dock = Top stacks the last added control on top, so add from the end.
            for (int i = items.Count - 1; i >= 0; i--)
                if (items[i] is Heading && courses.Contains((Heading) items[i]) || items[i] is Gap || news.Contains(items[i]) || shown.Contains(items[i]))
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
            private readonly bool locked;
            private bool expanded;
            private bool hover;
            private bool fresh;
            public readonly string Key;
            public readonly Dictionary<string, object> Item;
            /// <summary>The chapters of a course.</summary>
            public readonly List<Heading> Children = new List<Heading>();
            public readonly List<Control> Lessons = new List<Control>();
            /// <summary>What stands right under a course title: the message button, or the offer of a locked course.</summary>
            public Control Extra;
            public FlatButton Message;
            public event Action<Heading> Toggled;

            public Heading(string text, bool course, string key, Dictionary<string, object> item, bool locked)
            {
                Item = item;
                this.locked = locked;
                if (course && locked) AccessibleName = text + "، هنوز ندارید";
                this.course = course;
                Key = key;
                Text = text;
                Dock = DockStyle.Top;
                Fit();
                Font = course ? Theme.Font(10.5f, FontStyle.Bold) : Theme.Font(9.5f, FontStyle.Bold);
                Cursor = Cursors.Hand;
                TabStop = true;
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw |
                    ControlStyles.UserPaint | ControlStyles.Selectable, true);
            }

            public bool Fresh { get { return fresh; } set { if (fresh != value) { fresh = value; Fit(); Invalidate(); } } }

            // A tag takes a line of its own, so the title keeps the whole width.
            private bool Tagged { get { return fresh || course && locked; } }
            private void Fit() { Height = (course ? 52 : 42) + (Tagged ? 22 : 0); }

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
                DrawChevron(g, cx, cy, expanded, course && !locked ? Theme.Navy : Theme.Muted);
                var area = new Rectangle((int) box.X + 34, (int) box.Y, (int) box.Width - 46, (int) box.Height);
                if (Tagged) area.Height -= 24;
                int under = area.Bottom + 8;
                if (fresh) Theme.FreshTag(g, area.Right, under);
                else if (course && locked)
                {
                    const string label = "هنوز ندارید";
                    using (var small = Theme.Font(7.5f, FontStyle.Bold))
                    {
                        int width = TextRenderer.MeasureText(label, small).Width + 12;
                        var tag = new RectangleF(area.Right - width, under - 10, width, 20);
                        using (var path = Theme.Rounded(tag, 10))
                        using (var brush = new SolidBrush(Theme.Line)) g.FillPath(brush, path);
                        TextRenderer.DrawText(g, label, small, Rectangle.Round(tag), Theme.Muted, TextFormatFlags.HorizontalCenter |
                            TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft | TextFormatFlags.SingleLine);
                        TextRenderer.DrawText(g, "🔒", small, new Rectangle((int) tag.X - 26, under - 10, 24, 20), Theme.Muted,
                            TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter);
                    }
                }
                TextRenderer.DrawText(g, Text, Font, area, locked ? Theme.Muted : course ? Theme.Navy : Theme.Text,
                    TextFormatFlags.Right | TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft |
                    TextFormatFlags.EndEllipsis | TextFormatFlags.SingleLine);
            }
        }

        /// <summary>Down when closed, up when open.</summary>
        public static void DrawChevron(Graphics g, float cx, float cy, bool expanded, Color ink)
        {
            using (var pen = new Pen(ink, 1.8f))
            {
                pen.StartCap = pen.EndCap = System.Drawing.Drawing2D.LineCap.Round;
                float d = expanded ? -2.5f : 2.5f;
                g.DrawLines(pen, new[] { new PointF(cx - 5, cy - d), new PointF(cx, cy + d), new PointF(cx + 5, cy - d) });
            }
        }
    }

    /// <summary>One lesson of a chapter or of a mini course.</summary>
    internal sealed class LessonRow : Control
    {
        public readonly Dictionary<string, object> Item;
        private readonly int number;
        private readonly bool allowed;
        private readonly string kind;
        // The lesson has a description: the row says so under its title.
        private readonly bool described;
        private bool current;
        private bool fresh;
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
            Height = described ? 62 : 46;
            Font = Theme.Font(9.5f);
            Cursor = Cursors.Hand;
            TabStop = true;
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw |
                ControlStyles.UserPaint | ControlStyles.Selectable, true);
        }

        /// <summary>The teacher answered the viewer's question about this lesson.</summary>
        public bool Fresh
        {
            get { return fresh; }
            set
            {
                if (fresh == value) return;
                fresh = value;
                Height = described || fresh ? 62 : 46;
                Invalidate();
            }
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
                TextRenderer.DrawText(g, allowed ? Theme.Fa(number) : "🔒", Theme.Font(8.5f, FontStyle.Bold), Rectangle.Round(badge),
                    allowed ? Theme.Navy : Theme.Faint, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter);

            Color ink = current ? Color.White : allowed ? Theme.Text : Theme.Faint;
            var title = described || fresh ? new Rectangle(70, 5, (int) badge.X - 78, 28) : new Rectangle(70, 0, (int) badge.X - 78, Height);
            TextRenderer.DrawText(g, Text, current ? Theme.Font(9.5f, FontStyle.Bold) : Font, title, ink,
                TextFormatFlags.Right | TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft |
                TextFormatFlags.EndEllipsis | TextFormatFlags.SingleLine);
            int tagRight = title.Right;
            if (fresh) tagRight = Theme.FreshTag(g, tagRight, 44) - 6;
            if (described)
            {
                const string label = "دارای توضیحات";
                Font tagFont = Theme.Font(7.5f, FontStyle.Bold);
                int width = TextRenderer.MeasureText(label, tagFont).Width + 12;
                var tag = new RectangleF(tagRight - width, 34, width, 20);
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
    }
}
