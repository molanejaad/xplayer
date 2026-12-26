using System;
using System.Collections.Generic;
using System.Drawing;
using System.Linq;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>«سؤال‌های شما» under a lesson: ask the teacher, see your own waiting questions and everyone's answered ones.</summary>
    internal sealed class QuestionsView : UserControl
    {
        private const int Shown = 10;
        private readonly ScrollHost host = new ScrollHost(Theme.Surface, new Padding(22, 10, 22, 16));
        private readonly Column list = new Column(Theme.Surface, Padding.Empty);
        private readonly Writing input = new Writing(500, 62, Theme.Background, "سؤالتان دربارهٔ این قسمت");
        private readonly FlatButton send = FlatButton.Primary("فرستادن سؤال");
        private readonly Label status = Column.Line("", 9, Theme.Muted, Theme.Surface);
        private readonly Func<Exception, string> problem;
        private PlayerService service;
        private long lesson;
        private int generation;

        /// <summary>The number of answered questions, once they are here.</summary>
        public event Action<int> Loaded;
        /// <summary>The viewer has read their fresh answers.</summary>
        public event Action Seen;

        private bool unseen;

        /// <param name="problem">Turns a failure into a message, or null when the app itself handles it.</param>
        public QuestionsView(Func<Exception, string> problem)
        {
            this.problem = problem;
            BackColor = Theme.Surface;
            host.Dock = DockStyle.Fill;
            Controls.Add(host);
            var page = host.Page;
            page.Put(input, 8);
            // The button on the right and the note beside it, so the answers start higher in this low panel.
            var row = new Panel { Height = 36, BackColor = Theme.Surface, RightToLeft = RightToLeft.No };
            var note = Column.Line("مدرس جواب می‌دهد و بعد، سؤال و جواب برای بقیه هم دیده می‌شود.", 8.5f, Theme.Muted, Theme.Surface);
            note.Dock = DockStyle.Fill;
            note.TextAlign = ContentAlignment.MiddleLeft;
            note.Padding = new Padding(10, 0, 0, 0);
            note.AutoEllipsis = true;
            send.Dock = DockStyle.Right;
            send.Width = 124;
            row.Controls.Add(note);
            row.Controls.Add(send);
            page.Put(row, 8);
            page.Put(status, 10);
            page.ShowItem(status, false);
            page.Put(list, 0);
            send.Click += async (sender, args) => await Ask();
        }

        public bool Typing { get { return input.ContainsFocus; } }

        /// <summary>Loads the questions of a lesson in the background, so their number can be shown before the panel opens.</summary>
        public async void Open(PlayerService owner, long id)
        {
            service = owner;
            lesson = id;
            unseen = false;
            int request = ++generation;
            input.Box.Clear();
            Tell("", Theme.Muted);
            list.Clear();
            list.Put(Column.Line("در حال دریافت سؤال‌ها…", 9.5f, Theme.Muted, Theme.Surface), 0);
            host.Arrange();
            try
            {
                var found = await service.Questions(id);
                if (request == generation && !IsDisposed) Fill(found);
            }
            catch (Exception error)
            {
                if (request != generation || IsDisposed) return;
                string reason = problem(error);
                if (reason == null) return;
                list.Clear();
                list.Put(Column.Line(reason, 9.5f, Theme.Red, Theme.Surface), 8);
                var again = list.Put(FlatButton.Quiet("تلاش دوباره"), 0);
                again.Click += (sender, args) => Open(service, id);
                host.Arrange();
            }
        }

        public void Close()
        {
            generation++;
            list.Clear();
        }

        /// <summary>The panel is on the screen now: fresh answers count as read.</summary>
        public async void MarkSeen()
        {
            if (!unseen) return;
            unseen = false;
            int request = generation;
            try { await service.QuestionsSeen(lesson); }
            catch (Exception) { return; }
            if (request == generation && Seen != null) Seen();
        }

        private void Tell(string value, Color ink)
        {
            Column.Tell(status, value, ink);
            host.Page.ShowItem(status, value.Length > 0);
            host.Arrange();
        }

        private async Task Ask()
        {
            if (service == null || !send.Enabled) return;
            string question = input.Value;
            if (question.Trim().Length == 0) { Tell("سؤالتان را بنویسید.", Theme.Red); return; }
            int request = generation;
            send.Enabled = false;
            Tell("در حال فرستادن…", Theme.Muted);
            try
            {
                var found = await service.Ask(lesson, question);
                if (request != generation || IsDisposed) return;
                input.Box.Clear();
                Fill(found);
                Tell("سؤالتان ثبت شد. جواب مدرس همین‌جا نمایش داده می‌شود.", Theme.Green);
            }
            catch (Exception error)
            {
                if (request != generation || IsDisposed) return;
                string reason = problem(error);
                if (reason != null) Tell(reason, Theme.Red);
            }
            finally { if (!IsDisposed) send.Enabled = true; }
        }

        private void Fill(Dictionary<string, object> found)
        {
            host.SuspendLayout();
            list.Clear();
            var waiting = PlayerService.Lines(found, "waiting");
            foreach (string question in waiting)
            {
                var box = list.Put(new Column(Theme.Amber50, new Padding(16, 12, 16, 12)) { Edge = Theme.Line }, 10);
                box.Put(host.Written(question, 10, Theme.Navy, Theme.Amber50, FontStyle.Bold), 4);
                box.Put(Column.Line("در انتظار جواب · فقط خودتان می‌بینید", 8.5f, ColorTranslator.FromHtml("#9a6400"), Theme.Amber50), 0);
            }
            var answered = PlayerService.List(found, "answered").ToList();
            foreach (var row in answered.Take(Shown)) Answer(row);
            if (answered.Count > Shown)
            {
                var more = list.Put(FlatButton.Quiet(Theme.Fa(answered.Count - Shown) + " سؤال دیگر"), 10);
                more.Size = new Size(150, 36);
                more.Click += (sender, args) =>
                {
                    list.Remove(more);
                    foreach (var row in answered.Skip(Shown)) Answer(row);
                    host.Arrange();
                };
            }
            if (waiting.Count + answered.Count == 0) list.Put(Column.Line("هنوز سؤال جواب‌داده‌شده‌ای نیست.", 9.5f, Theme.Muted, Theme.Surface), 0);
            host.ResumeLayout();
            host.Arrange();
            unseen = PlayerService.Number(found, "new") > 0;
            if (Loaded != null) Loaded(answered.Count);
        }

        private void Answer(Dictionary<string, object> row)
        {
            var box = list.Put(new Column(Theme.Surface, new Padding(16, 12, 16, 12)) { Edge = Theme.Line }, 10);
            box.Put(host.Written(PlayerService.Text(row, "question"), 10, Theme.Navy, Theme.Surface, FontStyle.Bold), 4);
            if (PlayerService.Yes(row, "own")) box.Put(new OwnLine(PlayerService.Yes(row, "new")), 4);
            var reply = box.Put(new Column(Theme.Surface, new Padding(0, 2, 14, 2)) { Radius = 1, Rule = Theme.Orange }, 0);
            reply.Put(Column.Line("جواب مدرس", 8.5f, Theme.Muted, Theme.Surface), 2);
            reply.Put(host.Written(PlayerService.Text(row, "answer"), 10, Theme.Text, Theme.Surface), 0);
        }

        /// <summary>«سؤال شما», with the green tag while the answer is new.</summary>
        private sealed class OwnLine : Control
        {
            private readonly bool fresh;

            public OwnLine(bool fresh)
            {
                this.fresh = fresh;
                Height = 24;
                AccessibleName = fresh ? "سؤال شما، جواب تازه" : "سؤال شما";
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
            }

            protected override void OnPaint(PaintEventArgs paint)
            {
                paint.Graphics.Clear(Theme.Surface);
                int right = fresh ? Theme.FreshTag(paint.Graphics, Width - 1, Height / 2) - 8 : Width;
                using (var font = Theme.Font(8.5f))
                    TextRenderer.DrawText(paint.Graphics, "سؤال شما", font, new Rectangle(0, 0, right, Height), Theme.Muted,
                        TextFormatFlags.RightToLeft | TextFormatFlags.Right | TextFormatFlags.VerticalCenter);
            }
        }
    }
}
