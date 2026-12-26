using System;
using System.Collections.Generic;
using System.Drawing;
using System.Linq;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>
    /// A teacher's announcement of a new course, with its free mini course, on a card over the darkened app. The site decides when
    /// a viewer gets one, and only once per course.
    /// </summary>
    internal sealed class AnnouncementView : Panel
    {
        private readonly Card card = new Card { Radius = 20, BackColor = Theme.Surface, Border = Color.Empty };
        private readonly ScrollHost page = new ScrollHost(Theme.Surface, new Padding(22, 0, 22, 8));
        private readonly Column foot = new Column(Theme.Surface, new Padding(22, 8, 22, 12)) { Radius = 1 };
        private readonly Panel head = new Panel { Height = 52, BackColor = Theme.Surface };
        private readonly Image backdrop;

        /// <param name="closed">Gets true when the viewer wants to watch the mini course.</param>
        public AnnouncementView(PlayerService service, Dictionary<string, object> item, Image backdrop, Action<bool> closed)
        {
            this.backdrop = backdrop;
            Dock = DockStyle.Fill;
            BackColor = Theme.Navy900;
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
            string title = PlayerService.Text(item, "title");

            var tag = new Label { Text = "دورهٔ جدید", AutoSize = false, Size = new Size(82, 26), BackColor = Theme.Orange50, ForeColor = Theme.Orange600,
                Font = Theme.Font(8.5f, FontStyle.Bold), TextAlign = ContentAlignment.MiddleCenter };
            var close = new FlatButton { Text = "✕", Size = new Size(36, 36), Fill = Theme.Surface, HoverFill = Theme.Navy50, Ink = Theme.Navy, AccessibleName = "بستن" };
            head.Controls.Add(tag);
            head.Controls.Add(close);
            head.Resize += (sender, args) => { tag.Location = new Point(head.Width - tag.Width - 22, 14); close.Location = new Point(14, 9); };

            var rows = page.Page;
            rows.Put(Column.Line(PlayerService.Text(item, "teacher") + " دورهٔ «" + title + "» را منتشر کرد", 14, Theme.Navy, Theme.Surface, FontStyle.Bold), 4);
            rows.Put(Column.Line("مینی‌دورهٔ این دوره را رایگان ببینید.", 9.5f, Theme.Muted, Theme.Surface), 12);
            var cover = rows.Put(new PictureTile(14, true) { Height = 210, AccessibleName = "تماشای رایگان مینی‌دوره" }, 16);
            string address = PlayerService.Text(item, "cover");
            if (address.Length > 0) cover.Load(() => service.Cover(address), 560);
            cover.Click += (sender, args) => closed(true);
            var outline = PlayerService.List(item, "outline").ToList();
            if (outline.Count > 0)
            {
                rows.Put(Column.Line("سرفصل‌های دوره", 10.5f, Theme.Navy, Theme.Surface, FontStyle.Bold), 8);
                rows.Put(Outline(outline, false, page.Arrange), 4);
            }

            var watch = foot.Put(FlatButton.Primary("تماشای رایگان مینی‌دوره"), 6, true);
            watch.Height = 44;
            watch.Click += (sender, args) => closed(true);
            var size = foot.Put(Column.Line(LessonsText(item), 8.5f, Theme.Muted, Theme.Surface), 2);
            size.TextAlign = ContentAlignment.TopCenter;
            var later = foot.Put(new FlatButton { Text = "بعداً", Fill = Theme.Surface, HoverFill = Theme.Navy50, Ink = Theme.Navy, Height = 36 }, 0, true);
            later.Click += (sender, args) => closed(false);
            close.Click += (sender, args) => closed(false);

            card.Controls.Add(page);
            card.Controls.Add(foot);
            card.Controls.Add(head);
            Controls.Add(card);
            Resize += (sender, args) => LayoutCard();
        }

        public void LayoutCard()
        {
            int width = Math.Min(480, Width - 40);
            int inner = width - 8;
            if (inner < 200) return;
            int footHeight = foot.Arrange(inner);
            int wanted = head.Height + page.Page.Arrange(inner) + footHeight + 12;
            int height = Math.Min(Height - 40, wanted);
            card.Bounds = new Rectangle((Width - width) / 2, (Height - height) / 2, width, height);
            using (var path = Theme.Rounded(new RectangleF(0, 0, width, height), 20)) card.Region = new Region(path);
            head.Bounds = new Rectangle(4, 4, inner, head.Height);
            foot.Bounds = new Rectangle(4, height - footHeight - 6, inner, footHeight);
            page.Bounds = new Rectangle(4, head.Bottom, inner, foot.Top - head.Bottom);
            page.Arrange();
        }

        protected override void OnPaintBackground(PaintEventArgs paint)
        {
            if (backdrop != null) paint.Graphics.DrawImage(backdrop, ClientRectangle);
            else paint.Graphics.Clear(Theme.Navy900);
            using (var shade = new SolidBrush(Color.FromArgb(150, Theme.Navy900))) paint.Graphics.FillRectangle(shade, ClientRectangle);
        }

        protected override void Dispose(bool disposing)
        {
            if (disposing && backdrop != null) backdrop.Dispose();
            base.Dispose(disposing);
        }

        // ---------- Shared with the mini course's page ----------

        /// <summary>"۳ قسمت · ۱۲ دقیقه" of a mini course.</summary>
        public static string LessonsText(Dictionary<string, object> item, string kind = "قسمت")
        {
            long seconds = PlayerService.Number(item, "seconds");
            return Theme.Fa(PlayerService.Number(item, "lessons")) + " " + kind + (seconds > 0 ? " · " + Theme.Fa((seconds + 59) / 60) + " دقیقه" : "");
        }

        /// <summary>The outline of a course: numbered sections that open to their lines.</summary>
        public static Column Outline(IList<Dictionary<string, object>> sections, bool firstOpen, Action changed)
        {
            var list = new Column(Theme.Surface, Padding.Empty) { Radius = 1 };
            for (int i = 0; i < sections.Count; i++)
            {
                var lines = PlayerService.Lines(sections[i], "items");
                var heading = list.Put(new SectionRow(i + 1, PlayerService.Text(sections[i], "title"), lines.Count > 0), 6);
                if (lines.Count == 0) continue;
                var body = list.Put(new Column(Theme.Surface, new Padding(8, 0, 48, 6)) { Radius = 1 }, 0);
                foreach (string line in lines) body.Put(Column.Line(line, 9.5f, Theme.Muted, Theme.Surface), 5);
                heading.Expanded = firstOpen && i == 0;
                list.ShowItem(body, heading.Expanded);
                heading.Click += (sender, args) =>
                {
                    heading.Expanded = !heading.Expanded;
                    list.ShowItem(body, heading.Expanded);
                    changed();
                };
            }
            return list;
        }

        private sealed class SectionRow : Control
        {
            private readonly int number;
            private readonly bool opens;
            private bool expanded;

            public SectionRow(int number, string title, bool opens)
            {
                this.number = number;
                this.opens = opens;
                Text = title;
                Height = 44;
                Font = Theme.Font(9.5f, FontStyle.Bold);
                Cursor = opens ? Cursors.Hand : Cursors.Default;
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
            }

            public bool Expanded { get { return expanded; } set { expanded = value; Invalidate(); } }

            protected override AccessibleObject CreateAccessibilityInstance()
            {
                return new Pressable(this, AccessibleRole.PushButton, () => OnClick(EventArgs.Empty));
            }

            protected override void OnPaint(PaintEventArgs paint)
            {
                var g = paint.Graphics;
                g.Clear(Parent.BackColor);
                g.SmoothingMode = System.Drawing.Drawing2D.SmoothingMode.AntiAlias;
                using (var path = Theme.Rounded(new RectangleF(0, 0, Width - 1, Height - 1), 12))
                using (var brush = new SolidBrush(Theme.Background)) g.FillPath(brush, path);
                var badge = new RectangleF(Width - 38, 8, 28, 28);
                using (var path = Theme.Rounded(badge, 8))
                using (var brush = new SolidBrush(Theme.Surface)) g.FillPath(brush, path);
                TextRenderer.DrawText(g, Theme.Fa(number), Font, Rectangle.Round(badge), Theme.Navy, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter);
                TextRenderer.DrawText(g, Text, Font, new Rectangle(34, 0, Width - 82, Height), Theme.Navy, TextFormatFlags.Right | TextFormatFlags.VerticalCenter |
                    TextFormatFlags.RightToLeft | TextFormatFlags.EndEllipsis | TextFormatFlags.SingleLine | TextFormatFlags.NoPrefix);
                if (opens) CatalogView.DrawChevron(g, 20, Height / 2f, expanded, Theme.Navy);
            }
        }
    }

    /// <summary>A course with its cover, in the sidebar: an announced course, or another mini course of the same teacher.</summary>
    internal sealed class CoverRow : Control
    {
        private readonly string note;
        private readonly bool warm;
        private Image picture;
        private bool hover;

        public CoverRow(PlayerService service, string title, string note, string cover, bool warm)
        {
            this.note = note;
            this.warm = warm;
            Text = title;
            AccessibleName = title + "، " + note;
            Height = 72;
            Cursor = Cursors.Hand;
            TabStop = true;
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint | ControlStyles.Selectable, true);
            if (service != null && cover.Length > 0) Load(service, cover);
        }

        private async void Load(PlayerService service, string cover)
        {
            try
            {
                byte[] data = await service.Cover(cover);
                using (var full = Pictures.Open(data))
                {
                    if (full == null || IsDisposed) return;
                    picture = Pictures.Small(full, 90);
                }
                Invalidate();
            }
            catch (Exception) { }
        }

        protected override void Dispose(bool disposing)
        {
            if (disposing && picture != null) picture.Dispose();
            base.Dispose(disposing);
        }

        protected override AccessibleObject CreateAccessibilityInstance()
        {
            return new Pressable(this, AccessibleRole.PushButton, () => OnClick(EventArgs.Empty));
        }

        protected override void OnMouseEnter(EventArgs e) { hover = true; Invalidate(); base.OnMouseEnter(e); }
        protected override void OnMouseLeave(EventArgs e) { hover = false; Invalidate(); base.OnMouseLeave(e); }
        protected override void OnGotFocus(EventArgs e) { Invalidate(); base.OnGotFocus(e); }
        protected override void OnLostFocus(EventArgs e) { Invalidate(); base.OnLostFocus(e); }
        protected override bool IsInputKey(Keys key) { return key == Keys.Enter || base.IsInputKey(key); }
        protected override void OnKeyDown(KeyEventArgs e) { if (e.KeyCode == Keys.Enter) OnClick(EventArgs.Empty); base.OnKeyDown(e); }

        protected override void OnPaint(PaintEventArgs paint)
        {
            var g = paint.Graphics;
            g.Clear(Theme.Surface);
            g.SmoothingMode = System.Drawing.Drawing2D.SmoothingMode.AntiAlias;
            using (var path = Theme.Rounded(new RectangleF(1.5f, 2.5f, Width - 4, Height - 7), 12))
            using (var brush = new SolidBrush(warm ? Theme.Orange50 : hover || Focused ? Theme.Navy50 : Theme.Background))
            using (var pen = new Pen(warm ? (hover || Focused ? Theme.Orange : ColorTranslator.FromHtml("#ffd9c2")) : Theme.Line))
            {
                g.FillPath(brush, path);
                g.DrawPath(pen, path);
            }
            PictureTile.Draw(g, picture, new RectangleF(Width - 82, 13, 70, 42), 8, Theme.Navy);
            const TextFormatFlags flags = TextFormatFlags.Right | TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft | TextFormatFlags.EndEllipsis |
                TextFormatFlags.SingleLine | TextFormatFlags.NoPrefix;
            using (var bold = Theme.Font(9.5f, FontStyle.Bold)) TextRenderer.DrawText(g, Text, bold, new Rectangle(12, 9, Width - 104, 26), Theme.Navy, flags);
            using (var small = Theme.Font(8)) TextRenderer.DrawText(g, note, small, new Rectangle(12, 34, Width - 104, 22), Theme.Muted, flags);
        }
    }

    /// <summary>A free mini course in the sidebar: its lessons, the teacher's button, the outline and the teacher's other ones.</summary>
    internal sealed class MiniView : Panel
    {
        private readonly ScrollHost host = new ScrollHost(Theme.Surface, new Padding(4, 0, 4, 8));
        private readonly List<LessonRow> rows = new List<LessonRow>();
        private readonly FlatButton back = FlatButton.Quiet("برگشت به دوره‌های من");

        public event Action Back;
        public event Action<Dictionary<string, object>> Opened;
        public event Action<string> Other;
        public event Action<string> Link;

        public MiniView()
        {
            BackColor = Theme.Surface;
            Visible = false;
            Dock = DockStyle.Fill;
            host.Dock = DockStyle.Fill;
            var top = new Panel { Dock = DockStyle.Top, Height = 50, BackColor = Theme.Surface, Padding = new Padding(4, 2, 4, 10) };
            back.Dock = DockStyle.Fill;
            back.Click += (sender, args) => { if (Back != null) Back(); };
            top.Controls.Add(back);
            Controls.Add(host);
            Controls.Add(top);
        }

        public void Mark(Dictionary<string, object> current)
        {
            foreach (var row in rows) row.Current = row.Item == current;
        }

        public void Say(string value, bool failed, Action again)
        {
            var page = host.Page;
            page.Clear();
            rows.Clear();
            page.Put(Column.Line(value, 9.5f, failed ? Theme.Red : Theme.Muted, Theme.Surface), 10);
            if (again != null) page.Put(FlatButton.Quiet("تلاش دوباره"), 0).Click += (sender, args) => again();
            host.Arrange();
        }

        /// <summary>Shows the mini course and returns its first lesson, or null when it has none.</summary>
        public Dictionary<string, object> Show(PlayerService service, Dictionary<string, object> mini)
        {
            var page = host.Page;
            page.Clear();
            rows.Clear();
            string title = PlayerService.Text(mini, "title");
            page.Put(Column.Line(title, 12, Theme.Navy, Theme.Surface, FontStyle.Bold), 2);
            page.Put(Column.Line("مینی‌دورهٔ رایگان از " + PlayerService.Text(mini, "teacher"), 9, Theme.Muted, Theme.Surface), 10);
            int number = 0;
            foreach (var lesson in PlayerService.List(mini, "lessons"))
            {
                lesson["mini_token"] = PlayerService.Text(mini, "token");
                lesson["course_title"] = title;
                var row = page.Put(new LessonRow(lesson, ++number), 0);
                rows.Add(row);
                row.Click += (sender, args) => { if (Opened != null) Opened(row.Item); };
            }
            if (number == 0) page.Put(Column.Line("این مینی‌دوره هنوز قسمتی ندارد.", 9.5f, Theme.Muted, Theme.Surface), 6);
            var button = PlayerService.Part(mini, "button");
            if (button != null)
            {
                page.Put(new Panel { Height = 6, BackColor = Theme.Surface }, 0);
                string url = PlayerService.Text(button, "url");
                var buy = page.Put(FlatButton.Primary(PlayerService.Text(button, "label")), 0, true);
                buy.Height = 44;
                buy.Click += (sender, args) => { if (Link != null) Link(url); };
            }
            var outline = PlayerService.List(mini, "outline").ToList();
            if (outline.Count > 0)
            {
                page.Put(new Panel { Height = 16, BackColor = Theme.Surface }, 0);
                page.Put(Column.Line("سرفصل‌های دورهٔ «" + PlayerService.Text(mini, "course_title") + "»", 10, Theme.Navy, Theme.Surface, FontStyle.Bold), 8);
                page.Put(AnnouncementView.Outline(outline, true, host.Arrange), 0);
            }
            var others = PlayerService.List(mini, "others").ToList();
            if (others.Count > 0)
            {
                page.Put(new Panel { Height = 14, BackColor = Theme.Surface }, 0);
                page.Put(Column.Line("مینی‌دوره‌های دیگر این مدرس", 10, Theme.Navy, Theme.Surface, FontStyle.Bold), 6);
                foreach (var other in others)
                {
                    string token = PlayerService.Text(other, "token");
                    page.Put(new CoverRow(service, PlayerService.Text(other, "title"), AnnouncementView.LessonsText(other, "قسمت رایگان"),
                        PlayerService.Text(other, "cover"), false), 4).Click += (sender, args) => { if (Other != null) Other(token); };
                }
            }
            host.AutoScrollPosition = Point.Empty;
            host.Arrange();
            return rows.Count == 0 ? null : rows[0].Item;
        }
    }
}
