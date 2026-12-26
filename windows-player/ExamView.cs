using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Globalization;
using System.IO;
using System.Linq;
using System.Threading;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>
    /// An exam lesson, like the web player: the summary with the last result and a start button,
    /// the retry wait, or the questions with a countdown while the viewer takes it.
    /// </summary>
    internal sealed class ExamView : UserControl
    {
        private readonly Panel bar = new Panel();
        private readonly Label clock = new Label();
        private readonly Label answeredLabel = new Label();
        private readonly Panel sheet = new Panel();
        private readonly List<Control> flow = new List<Control>();
        private readonly Dictionary<Control, int> gaps = new Dictionary<Control, int>();
        private readonly System.Windows.Forms.Timer ticker = new System.Windows.Forms.Timer { Interval = 1000 };
        private readonly List<List<Choice>> questions = new List<List<Choice>>();
        private PlayerService service;
        private Dictionary<string, object> exam;
        private long lessonId;
        private long attempt;
        private long deadline;
        private long waitUntil;
        private double skew;
        private bool busy;
        private int generation;
        private Label waitLabel;
        private Label errorLabel;

        /// <summary>Raised after the viewer passes, so the course list can open the lessons behind the exam.</summary>
        public event Action Passed;

        public ExamView()
        {
            BackColor = Theme.Surface;
            RightToLeft = RightToLeft.Yes;
            Visible = false;
            bar.Dock = DockStyle.Top;
            bar.Height = 48;
            bar.BackColor = Theme.Navy;
            bar.Padding = new Padding(22, 0, 22, 0);
            bar.Visible = false;
            clock.Dock = DockStyle.Right;
            clock.Width = 260;
            clock.ForeColor = Color.White;
            clock.Font = Theme.Font(11, FontStyle.Bold);
            clock.TextAlign = ContentAlignment.MiddleRight;
            answeredLabel.Dock = DockStyle.Fill;
            answeredLabel.ForeColor = Color.FromArgb(205, 212, 240);
            answeredLabel.Font = Theme.Font(9.5f);
            answeredLabel.TextAlign = ContentAlignment.MiddleLeft;
            bar.Controls.Add(answeredLabel);
            bar.Controls.Add(clock);
            sheet.Dock = DockStyle.Fill;
            sheet.AutoScroll = true;
            sheet.BackColor = Theme.Surface;
            sheet.Padding = new Padding(28, 20, 28, 24);
            // Rows are placed by Arrange(); each row draws its own right-to-left text.
            sheet.RightToLeft = RightToLeft.No;
            sheet.SizeChanged += (sender, args) => Arrange();
            VisibleChanged += (sender, args) => { if (Visible) Arrange(); };
            Controls.Add(sheet);
            Controls.Add(bar);
            ticker.Tick += (sender, args) => Tick();
        }

        public void Open(PlayerService owner, long id, Dictionary<string, object> payload)
        {
            service = owner;
            lessonId = id;
            Visible = true;
            BringToFront();
            Parent.PerformLayout();
            Render(payload);
        }

        public void Close()
        {
            generation++;
            ticker.Stop();
            Visible = false;
            Clear();
        }

        private void Clear()
        {
            sheet.SuspendLayout();
            foreach (var control in flow) control.Dispose();
            flow.Clear();
            gaps.Clear();
            questions.Clear();
            sheet.Controls.Clear();
            sheet.ResumeLayout();
            waitLabel = null;
            errorLabel = null;
        }

        private void Render(Dictionary<string, object> payload)
        {
            generation++;
            ticker.Stop();
            exam = payload;
            Clear();
            skew = DateTimeOffset.UtcNow.ToUnixTimeSeconds() - PlayerService.Number(payload, "now");
            string status = PlayerService.Text(payload, "status");
            sheet.SuspendLayout();
            if (status == "taking") RenderSheet(payload);
            else RenderSummary(payload, status);
            sheet.ResumeLayout();
            sheet.AutoScrollPosition = Point.Empty;
            Arrange();
            if (deadline > 0 || waitUntil > 0) { Tick(); ticker.Start(); }
        }

        private void RenderSummary(Dictionary<string, object> payload, string status)
        {
            bar.Visible = false;
            deadline = 0;
            waitUntil = status == "waiting" ? PlayerService.Number(payload, "wait_until") : 0;
            int pass = (int) PlayerService.Number(payload, "pass", 50);
            object raw;
            var result = payload.TryGetValue("result", out raw) ? raw as Dictionary<string, object> : null;
            if (result != null)
            {
                bool passed = PlayerService.Text(result, "passed") == "True";
                Add(new ResultBox(passed, Fa(PlayerService.Number(result, "percent")) + "٪",
                    passed ? "در این آزمون قبول شدید" : "در این آزمون قبول نشدید",
                    Fa(PlayerService.Number(result, "correct")) + " پاسخ درست از " + Fa(PlayerService.Number(result, "total")) +
                    " سؤال · حداقل نمرهٔ قبولی " + Fa(pass) + "٪"), 16);
            }
            long minutes = PlayerService.Number(payload, "minutes");
            Add(Line(Fa(PlayerService.Number(payload, "count")) + " سؤال چهارگزینه‌ای   ·   " +
                (minutes > 0 ? "زمان: " + Fa(minutes) + " دقیقه" : "بدون محدودیت زمان") +
                "   ·   حداقل نمرهٔ قبولی: " + Fa(pass) + "٪", 10.5f, Theme.Navy, FontStyle.Bold), 14);
            if (PlayerService.Text(payload, "required") == "True" && status != "passed")
                Add(Note("تا در این آزمون قبول نشوید، قسمت‌های بعدی دوره برایتان باز نمی‌شود.", Theme.Orange50, ColorTranslator.FromHtml("#8a3b0c")), 14);
            if (status == "ready" && PlayerService.Number(payload, "count") > 0)
            {
                var start = FlatButton.Primary(PlayerService.Text(payload, "tried") == "True" ? "شرکت دوباره در آزمون" : "شروع آزمون");
                start.Size = new Size(220, 44);
                start.Font = Theme.Font(10.5f, FontStyle.Bold);
                start.Click += async (sender, args) => await Send(true);
                Add(start, 8);
                if (minutes > 0) Add(Line("با زدن این دکمه زمان آزمون شروع می‌شود و با بستن برنامه متوقف نمی‌شود.", 9, Theme.Muted), 8);
            }
            else if (status == "waiting")
            {
                waitLabel = Note("", Theme.Navy50, Theme.Navy);
                Add(waitLabel, 8);
            }
            errorLabel = Line("", 9.5f, Theme.Red);
            errorLabel.Visible = false;
            Add(errorLabel, 0);
        }

        private void RenderSheet(Dictionary<string, object> payload)
        {
            attempt = PlayerService.Number(payload, "attempt");
            deadline = PlayerService.Number(payload, "deadline");
            waitUntil = 0;
            bar.Visible = true;
            clock.Text = deadline > 0 ? "" : "بدون محدودیت زمان";
            int number = 0;
            int token = generation;
            foreach (var question in PlayerService.List(payload, "questions"))
            {
                int index = number++;
                Add(Line(Fa(number) + ".  " + PlayerService.Text(question, "text"), 11, Theme.Text, FontStyle.Bold), 10);
                if (PlayerService.Text(question, "image") == "True")
                {
                    var picture = new PictureBox { SizeMode = PictureBoxSizeMode.Zoom, BackColor = Theme.Background, Height = 200 };
                    picture.AccessibleName = "تصویر سؤال " + Fa(number);
                    Add(picture, 10);
                    LoadImage(picture, index, token);
                }
                var group = new List<Choice>();
                int choiceIndex = 0;
                foreach (string option in Options(question))
                {
                    var choice = new Choice(option, choiceIndex++, group);
                    choice.Changed += UpdateAnswered;
                    group.Add(choice);
                    Add(choice, 6);
                }
                questions.Add(group);
                gaps[flow[flow.Count - 1]] = 26;
            }
            var submit = FlatButton.Primary("ثبت پاسخ‌ها و پایان آزمون");
            submit.Size = new Size(240, 44);
            submit.Font = Theme.Font(10.5f, FontStyle.Bold);
            submit.Click += async (sender, args) => await Submit(false);
            Add(submit, 8);
            errorLabel = Line("", 9.5f, Theme.Red);
            errorLabel.Visible = false;
            Add(errorLabel, 0);
            UpdateAnswered();
        }

        private static IEnumerable<string> Options(Dictionary<string, object> question)
        {
            object value;
            var list = question.TryGetValue("options", out value) ? value as System.Collections.IEnumerable : null;
            if (list == null) yield break;
            foreach (var item in list) yield return Convert.ToString(item, CultureInfo.InvariantCulture);
        }

        private async void LoadImage(PictureBox picture, int question, int token)
        {
            try
            {
                byte[] data = await service.ExamImage(lessonId, question, CancellationToken.None);
                if (token != generation || picture.IsDisposed) return;
                var image = Image.FromStream(new MemoryStream(data));
                picture.Image = image;
                Arrange();
            }
            catch (Exception)
            {
                if (token == generation && !picture.IsDisposed) picture.Height = 0;
            }
        }

        private void UpdateAnswered()
        {
            answeredLabel.Text = Fa(Answered()) + " از " + Fa(questions.Count) + " سؤال پاسخ داده شده";
        }

        private int Answered()
        {
            return questions.Count(group => group.Any(choice => choice.Selected));
        }

        private async Task Submit(bool timeUp)
        {
            int left = questions.Count - Answered();
            if (!timeUp && left > 0 && MessageBox.Show(this, Fa(left) + " سؤال بی‌پاسخ مانده است. آزمون تمام شود؟", "پایان آزمون",
                MessageBoxButtons.YesNo, MessageBoxIcon.Question, MessageBoxDefaultButton.Button2,
                MessageBoxOptions.RightAlign | MessageBoxOptions.RtlReading) != DialogResult.Yes) return;
            await Send(false);
        }

        private async Task Send(bool start)
        {
            if (busy || service == null) return;
            busy = true;
            ticker.Stop();
            int token = generation;
            try
            {
                Dictionary<string, object> payload;
                if (start) payload = await service.ExamStart(lessonId, CancellationToken.None);
                else
                {
                    var answers = questions.Select(group =>
                    {
                        var chosen = group.FirstOrDefault(choice => choice.Selected);
                        return chosen == null ? (int?) null : chosen.Index;
                    }).ToArray();
                    payload = await service.ExamSubmit(lessonId, attempt, answers, CancellationToken.None);
                }
                if (token != generation || IsDisposed) return;
                Render(payload);
                if (!start && PlayerService.Text(payload, "status") == "passed" && Passed != null) Passed();
            }
            catch (Exception error)
            {
                if (token != generation || IsDisposed) return;
                if (errorLabel != null)
                {
                    errorLabel.Text = error.Message;
                    errorLabel.Visible = true;
                    Arrange();
                }
                if (deadline > 0 || waitUntil > 0) ticker.Start();
            }
            finally { busy = false; }
        }

        private async void Tick()
        {
            long now = DateTimeOffset.UtcNow.ToUnixTimeSeconds() - (long) skew;
            if (deadline > 0)
            {
                long left = Math.Max(0, deadline - now);
                clock.Text = "زمان باقی‌مانده   " + Fa((left / 3600) > 0 ? (left / 3600).ToString(CultureInfo.InvariantCulture) + ":" : "") +
                    Fa((left % 3600 / 60).ToString("00", CultureInfo.InvariantCulture) + ":" + (left % 60).ToString("00", CultureInfo.InvariantCulture));
                bar.BackColor = left <= 60 ? Theme.Red : Theme.Navy;
                if (left == 0) await Send(false);
            }
            else if (waitUntil > 0 && waitLabel != null)
            {
                long left = waitUntil - now;
                if (left <= 0)
                {
                    ticker.Stop();
                    waitUntil = 0;
                    int token = generation;
                    try
                    {
                        var payload = await service.Lesson(lessonId, "", CancellationToken.None);
                        if (token == generation && !IsDisposed) Render(payload);
                    }
                    catch (Exception) { }
                    return;
                }
                waitLabel.Text = "می‌توانید " + (left >= 60 ? Fa((left + 59) / 60) + " دقیقهٔ" : Fa(left) + " ثانیهٔ") + " دیگر دوباره در آزمون شرکت کنید.";
            }
        }

        // ---------- Layout ----------

        private void Add(Control control, int gapAfter)
        {
            flow.Add(control);
            gaps[control] = gapAfter;
            sheet.Controls.Add(control);
        }

        private void Arrange()
        {
            if (flow.Count == 0) return;
            int width = Math.Min(760, sheet.ClientSize.Width - sheet.Padding.Horizontal);
            if (width < 120) return;
            int x = sheet.ClientSize.Width - sheet.Padding.Right - width;
            int y = sheet.Padding.Top + sheet.AutoScrollPosition.Y;
            sheet.SuspendLayout();
            foreach (var control in flow)
            {
                if (!control.Visible) continue;
                int height;
                int w = width;
                if (control is FlatButton) { w = control.Width; height = control.Height; }
                else if (control is PictureBox)
                {
                    var image = ((PictureBox) control).Image;
                    height = image == null ? (control.Height == 0 ? 0 : 160) : Math.Min(320, image.Height * Math.Min(width, image.Width) / Math.Max(1, image.Width));
                }
                else if (control is Choice) height = ((Choice) control).HeightFor(width);
                else if (control is ResultBox) height = 76;
                else
                {
                    var padding = control.Padding.Horizontal;
                    height = TextRenderer.MeasureText(control.Text.Length == 0 ? " " : control.Text, control.Font, new Size(width - padding, int.MaxValue),
                        TextFormatFlags.WordBreak | TextFormatFlags.RightToLeft).Height + control.Padding.Vertical + 2;
                }
                control.Bounds = new Rectangle(x + width - w, y, w, height);
                y += height + gaps[control];
            }
            sheet.AutoScrollMinSize = new Size(0, y - sheet.AutoScrollPosition.Y + sheet.Padding.Bottom);
            sheet.ResumeLayout();
        }

        private static Label Line(string value, float size, Color color, FontStyle style = FontStyle.Regular)
        {
            return new Label { Text = value, Font = Theme.Font(size, style), ForeColor = color, BackColor = Theme.Surface, AutoSize = false,
                TextAlign = ContentAlignment.TopRight, RightToLeft = RightToLeft.Yes, UseMnemonic = false };
        }

        private static Label Note(string value, Color fill, Color ink)
        {
            var label = Line(value, 10, ink);
            label.BackColor = fill;
            label.Padding = new Padding(14, 10, 14, 10);
            label.TextAlign = ContentAlignment.MiddleRight;
            return label;
        }

        private static string Fa(long value)
        {
            return Fa(value.ToString(CultureInfo.InvariantCulture));
        }

        private static string Fa(string value)
        {
            var text = value.ToCharArray();
            for (int i = 0; i < text.Length; i++) if (text[i] >= '0' && text[i] <= '9') text[i] = (char) ('۰' + text[i] - '0');
            return new string(text);
        }

        /// <summary>The score after an attempt: green when passed, red otherwise.</summary>
        private sealed class ResultBox : Control
        {
            private readonly bool passed;
            private readonly string score;
            private readonly string title;
            private readonly string detail;

            public ResultBox(bool passed, string score, string title, string detail)
            {
                this.passed = passed;
                this.score = score;
                this.title = title;
                this.detail = detail;
                AccessibleName = title + "، " + score + "، " + detail;
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
            }

            protected override void OnPaint(PaintEventArgs e)
            {
                var g = e.Graphics;
                g.SmoothingMode = SmoothingMode.AntiAlias;
                g.Clear(Theme.Surface);
                Color ink = passed ? ColorTranslator.FromHtml("#0c8a5c") : Theme.Red;
                Color fill = passed ? ColorTranslator.FromHtml("#e8f6ef") : ColorTranslator.FromHtml("#fdecee");
                using (var path = Theme.Rounded(new RectangleF(0, 0, Width - 1, Height - 1), 12))
                using (var brush = new SolidBrush(fill)) g.FillPath(brush, path);
                var flags = TextFormatFlags.RightToLeft | TextFormatFlags.Right | TextFormatFlags.VerticalCenter | TextFormatFlags.NoPrefix;
                using (var big = Theme.Font(20, FontStyle.Bold))
                {
                    var size = TextRenderer.MeasureText(score, big);
                    TextRenderer.DrawText(g, score, big, new Rectangle(Width - 18 - size.Width, 0, size.Width, Height), ink, flags);
                    int right = Width - 36 - size.Width;
                    using (var bold = Theme.Font(11, FontStyle.Bold))
                        TextRenderer.DrawText(g, title, bold, new Rectangle(0, 10, right, Height / 2 - 6), ink, flags);
                    using (var small = Theme.Font(9))
                        TextRenderer.DrawText(g, detail, small, new Rectangle(0, Height / 2, right, Height / 2 - 10), Theme.Muted, flags);
                }
            }
        }

        /// <summary>One option of a question: a rounded row with a circle, like a radio button.</summary>
        private sealed class Choice : Control
        {
            private readonly List<Choice> group;
            private bool hover;
            public readonly int Index;
            public bool Selected { get; private set; }
            public event Action Changed;

            public Choice(string text, int index, List<Choice> group)
            {
                Text = text;
                Index = index;
                this.group = group;
                Font = Theme.Font(10.5f);
                Cursor = Cursors.Hand;
                TabStop = true;
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw |
                    ControlStyles.UserPaint | ControlStyles.Selectable, true);
            }

            public int HeightFor(int width)
            {
                return Math.Max(46, TextRenderer.MeasureText(Text, Font, new Size(width - 70, int.MaxValue), TextFormatFlags.WordBreak).Height + 24);
            }

            public void Pick()
            {
                foreach (var other in group)
                {
                    if (other.Selected == (other == this)) continue;
                    other.Selected = other == this;
                    other.Invalidate();
                }
                if (Changed != null) Changed();
            }

            protected override AccessibleObject CreateAccessibilityInstance()
            {
                return new Pressable(this, AccessibleRole.RadioButton, Pick);
            }

            protected override void OnClick(EventArgs e) { Focus(); Pick(); base.OnClick(e); }
            protected override void OnMouseEnter(EventArgs e) { hover = true; Invalidate(); base.OnMouseEnter(e); }
            protected override void OnMouseLeave(EventArgs e) { hover = false; Invalidate(); base.OnMouseLeave(e); }
            protected override void OnGotFocus(EventArgs e) { Invalidate(); base.OnGotFocus(e); }
            protected override void OnLostFocus(EventArgs e) { Invalidate(); base.OnLostFocus(e); }
            protected override bool IsInputKey(Keys key) { return key == Keys.Space || key == Keys.Enter || base.IsInputKey(key); }
            protected override void OnKeyDown(KeyEventArgs e)
            {
                if (e.KeyCode == Keys.Space || e.KeyCode == Keys.Enter) { Pick(); e.Handled = true; }
                base.OnKeyDown(e);
            }

            protected override void OnPaint(PaintEventArgs e)
            {
                var g = e.Graphics;
                g.SmoothingMode = SmoothingMode.AntiAlias;
                g.Clear(Theme.Surface);
                Color edge = Selected || hover || Focused ? Theme.Navy : ColorTranslator.FromHtml("#cfd4e3");
                using (var path = Theme.Rounded(new RectangleF(1, 1, Width - 3, Height - 3), 12))
                {
                    if (Selected) using (var fill = new SolidBrush(Theme.Navy50)) g.FillPath(fill, path);
                    using (var pen = new Pen(edge, 1.5f)) g.DrawPath(pen, path);
                }
                var circle = new RectangleF(Width - 36, Height / 2f - 9, 18, 18);
                using (var pen = new Pen(Selected ? Theme.Navy : ColorTranslator.FromHtml("#9aa0b6"), 1.6f)) g.DrawEllipse(pen, circle);
                if (Selected)
                    using (var dot = new SolidBrush(Theme.Navy)) g.FillEllipse(dot, RectangleF.Inflate(circle, -4.5f, -4.5f));
                TextRenderer.DrawText(g, Text, Font, new Rectangle(14, 0, Width - 62, Height), Theme.Text,
                    TextFormatFlags.RightToLeft | TextFormatFlags.Right | TextFormatFlags.VerticalCenter | TextFormatFlags.WordBreak | TextFormatFlags.NoPrefix);
            }
        }
    }
}
