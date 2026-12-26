using System;
using System.Collections.Generic;
using System.Drawing;
using System.IO;
using System.Linq;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>
    /// «پیام به مدرس»: the viewer's private conversation with the teacher of one course, with text and pictures. It is its own
    /// window, so the video behind it goes on playing.
    /// </summary>
    internal sealed class ChatForm : Form
    {
        private const int Latest = 40;
        private readonly PlayerService service;
        private readonly long course;
        private readonly Func<Exception, string> problem;
        private readonly Action read;
        private readonly Label title = Column.Line("", 13, Theme.Navy, Theme.Background, FontStyle.Bold);
        private readonly ScrollHost thread = new ScrollHost(Theme.Background, new Padding(18, 8, 18, 12));
        private readonly Column footer = new Column(Theme.Background, new Padding(18, 6, 18, 16)) { Radius = 1 };
        private readonly List<byte[]> pictures = new List<byte[]>();
        private readonly FlowLayoutPanel previews = new FlowLayoutPanel { Height = 66, RightToLeft = RightToLeft.Yes, WrapContents = false, BackColor = Theme.Background };
        private readonly Label warning = Column.Line("", 9, Theme.Red, Theme.Background);
        private readonly Panel counts = new Panel { Height = 24, BackColor = Theme.Background };
        private readonly Label counter = new Label();
        private readonly Label hint = new Label();
        private readonly Panel actions = new Panel { Height = 42, BackColor = Theme.Background };
        private readonly FlatButton send = FlatButton.Primary("فرستادن پیام");
        private readonly FlatButton add = FlatButton.Quiet("افزودن عکس");
        private Writing input;
        private Label closed; // in place of the text box, when the teacher closed the conversation
        private int limit = 1000;
        private int maxImages = 3;
        private long maxBytes = 2 * 1024 * 1024;
        private bool sending;

        /// <param name="read">Runs once the conversation is open, when the teacher's answer counts as read.</param>
        public ChatForm(PlayerService service, long course, string courseTitle, bool on, Func<Exception, string> problem, Action read)
        {
            this.service = service;
            this.course = course;
            this.problem = problem;
            this.read = read;
            Text = Named(on);
            StartPosition = FormStartPosition.Manual;
            ShowInTaskbar = false;
            MinimizeBox = false;
            KeyPreview = true;
            BackColor = Theme.Background;
            ForeColor = Theme.Text;
            Font = Theme.Font(9.5f);
            RightToLeft = RightToLeft.Yes;
            ClientSize = new Size(560, 640);
            MinimumSize = new Size(440, 480);

            var head = new Panel { Dock = DockStyle.Top, Height = 70, BackColor = Theme.Background, Padding = new Padding(18, 12, 18, 0) };
            title.Dock = DockStyle.Top;
            title.Height = 30;
            title.Text = Named(on);
            // Aligned like the headings of the main window: with a right-to-left label, "left" is the right side.
            title.TextAlign = ContentAlignment.MiddleLeft;
            var about = Column.Line(courseTitle + " · فقط شما و مدرس این گفت‌وگو را می‌بینید.", 9, Theme.Muted, Theme.Background);
            about.Dock = DockStyle.Fill;
            about.TextAlign = ContentAlignment.TopLeft;
            about.AutoEllipsis = true;
            head.Controls.Add(about);
            head.Controls.Add(title);
            thread.Dock = DockStyle.Fill;
            footer.Dock = DockStyle.Bottom;
            footer.Height = 10;
            Controls.Add(thread);
            Controls.Add(footer);
            Controls.Add(head);

            KeyDown += (sender, args) => { if (args.KeyCode == Keys.Escape) Close(); };
            Resize += (sender, args) => LayoutFooter();
            Shown += async (sender, args) => { LayoutFooter(); await LoadThread(); };
        }

        private static string Named(bool on) { return on ? "پیام به مدرس" : "پیام‌های شما و مدرس"; }

#if VIDERO_LOCAL
        protected override bool ShowWithoutActivation { get { return Environment.GetEnvironmentVariable("VIDERO_PREVIEW") == "1"; } }
#endif

        private void LayoutFooter()
        {
            if (ClientSize.Width < 100) return;
            footer.Height = input == null && closed == null ? 0 : footer.Arrange(ClientSize.Width);
        }

        private async Task LoadThread()
        {
            thread.Page.Clear();
            thread.Page.Put(Column.Line("در حال دریافت پیام‌ها…", 9.5f, Theme.Muted, Theme.Background), 0);
            thread.Arrange();
            try
            {
                var chat = await service.Chat(course);
                if (IsDisposed) return;
                read();
                Fill(chat);
            }
            catch (Exception error)
            {
                if (IsDisposed) return;
                string reason = problem(error);
                if (reason == null) { Close(); return; }
                thread.Page.Clear();
                thread.Page.Put(Column.Line(reason, 9.5f, Theme.Red, Theme.Background), 8);
                thread.Page.Put(FlatButton.Quiet("تلاش دوباره"), 0).Click += async (sender, args) => await LoadThread();
                thread.Arrange();
            }
        }

        private void Fill(Dictionary<string, object> chat)
        {
            bool on = PlayerService.Yes(chat, "on");
            Text = title.Text = Named(on);
            limit = (int) PlayerService.Number(chat, "limit", limit);
            maxImages = (int) PlayerService.Number(chat, "max_images", maxImages);
            maxBytes = PlayerService.Number(chat, "max_image_bytes", maxBytes);
            Render(PlayerService.List(chat, "messages").ToList(), Latest);
            if (on && input == null) Composer();
            else if (!on && closed == null)
            {
                footer.Clear();
                input = null;
                closed = footer.Put(Column.Line("مدرس ارسال پیام برای این دوره را بسته است. پیام‌های قبلی همین‌جا می‌مانند.", 9.5f, Theme.Muted, Theme.Background), 0);
            }
            LayoutFooter();
            thread.Arrange();
            thread.ScrollToEnd();
        }

        private void Render(List<Dictionary<string, object>> messages, int count)
        {
            thread.SuspendLayout();
            thread.Page.Clear();
            if (messages.Count == 0) thread.Page.Put(Column.Line("پیامتان را پایین همین پنجره بنویسید.", 9.5f, Theme.Muted, Theme.Background), 0);
            if (messages.Count > count)
            {
                var older = thread.Page.Put(FlatButton.Quiet("پیام‌های قدیمی‌تر"), 12);
                older.Size = new Size(160, 36);
                older.Click += (sender, args) => { Render(messages, messages.Count); thread.Arrange(); };
            }
            foreach (var message in messages.Skip(Math.Max(0, messages.Count - count))) Bubble(message);
            thread.ResumeLayout();
        }

        private void Bubble(Dictionary<string, object> message)
        {
            bool teacher = PlayerService.Yes(message, "teacher");
            Color fill = teacher ? ColorTranslator.FromHtml("#e6e9f2") : Theme.Surface;
            var box = new Column(fill, new Padding(16, 10, 16, 12)) { Radius = 16, Edge = teacher ? Color.Empty : Theme.Line, OnLeft = teacher };
            string stamp = (teacher ? "مدرس" : "شما") + " · " + Theme.Day(PlayerService.Number(message, "at"));
            var small = box.Put(Column.Line(stamp, 8.5f, Theme.Muted, fill), 2);
            int wanted = TextRenderer.MeasureText(stamp, small.Font).Width;
            string body = PlayerService.Text(message, "body");
            if (body.Length > 0)
            {
                var words = box.Put(thread.Written(body, 10.5f, Theme.Text, fill), 0);
                foreach (string line in body.Split('\n')) wanted = Math.Max(wanted, TextRenderer.MeasureText(line, words.Font).Width + 14);
            }
            int images = (int) PlayerService.Number(message, "images");
            if (images > 0)
            {
                var row = new FlowLayoutPanel { Height = 96, RightToLeft = RightToLeft.Yes, WrapContents = false, BackColor = fill, Padding = new Padding(0, 6, 0, 0) };
                long id = PlayerService.Number(message, "id");
                for (int i = 0; i < images; i++)
                {
                    int index = i;
                    var tile = new PictureTile(10, false) { Size = new Size(84, 84), Margin = new Padding(0, 0, 8, 0), Empty = Theme.Line, AccessibleName = "عکس " + Theme.Fa(i + 1) };
                    tile.Load(() => service.ChatImage(id, index), 168);
                    tile.Click += async (sender, args) =>
                    {
                        try
                        {
                            byte[] data = await service.ChatImage(id, index);
                            if (!IsDisposed) Pictures.Enlarge(this, data);
                        }
                        catch (Exception error) { if (!IsDisposed) Warn(problem(error) ?? ""); }
                    };
                    row.Controls.Add(tile);
                }
                box.Put(row, 0);
                wanted = Math.Max(wanted, images * 92);
            }
            box.Wanted = wanted + box.Padding.Horizontal + 4;
            thread.Page.Put(box, 10);
        }

        // ---------- Writing ----------

        private void Composer()
        {
            footer.Clear();
            closed = null;
            footer.Put(warning, 6);
            footer.Put(previews, 4);
            input = footer.Put(new Writing(limit, 92, Theme.Surface, "پیام شما"), 4);
            input.Box.TextChanged += (sender, args) => Count();
            counter.Dock = DockStyle.Right;
            counter.Width = 200;
            hint.Dock = DockStyle.Fill;
            foreach (var label in new[] { counter, hint })
            {
                label.Font = Theme.Font(8.5f);
                label.ForeColor = Theme.Muted;
                label.RightToLeft = RightToLeft.Yes;
            }
            counter.TextAlign = ContentAlignment.MiddleLeft;
            hint.TextAlign = ContentAlignment.MiddleRight;
            counts.RightToLeft = RightToLeft.No;
            counts.Controls.Add(hint);
            counts.Controls.Add(counter);
            footer.Put(counts, 6);
            actions.RightToLeft = RightToLeft.No;
            send.Dock = DockStyle.Fill;
            add.Dock = DockStyle.Left;
            add.Width = 130;
            var space = new Panel { Dock = DockStyle.Left, Width = 10, BackColor = Theme.Background };
            actions.Controls.Add(send);
            actions.Controls.Add(space);
            actions.Controls.Add(add);
            footer.Put(actions, 0);
            send.Click += async (sender, args) => await Send();
            add.Click += (sender, args) => Pick();
            Warn("");
            Count();
            ShowPictures();
        }

        private void Count()
        {
            int length = input.Value.Length;
            counter.Text = Theme.Fa(length) + " از " + Theme.Fa(limit) + " حرف";
            counter.ForeColor = length >= limit ? Theme.Red : Theme.Muted;
        }

        private void Warn(string value)
        {
            warning.Text = value;
            footer.ShowItem(warning, value.Length > 0);
            LayoutFooter();
        }

        private void Pick()
        {
            if (sending) return;
            Warn("");
            using (var dialog = new OpenFileDialog { Title = "انتخاب عکس", Filter = "عکس (JPG، PNG، WebP)|*.jpg;*.jpeg;*.png;*.webp", Multiselect = true })
            {
                if (dialog.ShowDialog(this) != DialogResult.OK) return;
                Add(dialog.FileNames);
            }
        }

        private void Add(string[] files)
        {
            if (pictures.Count + files.Length > maxImages) { Warn("حداکثر " + Theme.Fa(maxImages) + " عکس انتخاب کنید."); return; }
            var chosen = new List<byte[]>();
            foreach (string file in files)
            {
                try
                {
                    if (new FileInfo(file).Length > maxBytes) { Warn("حجم هر عکس باید کمتر از " + Theme.Fa(maxBytes / 1048576) + " مگابایت باشد."); return; }
                    chosen.Add(File.ReadAllBytes(file));
                }
                catch (Exception) { Warn("این عکس باز نشد. یک عکس دیگر انتخاب کنید."); return; }
            }
            pictures.AddRange(chosen);
            ShowPictures();
        }

        private void ShowPictures()
        {
            foreach (Control old in previews.Controls.Cast<Control>().ToList()) old.Dispose();
            previews.Controls.Clear();
            foreach (var picture in pictures)
            {
                var data = picture;
                var tile = new PictureTile(10, false) { Size = new Size(58, 58), Margin = new Padding(0, 2, 8, 2), Empty = Theme.Line, AccessibleName = "برداشتن این عکس" };
                tile.Load(() => Task.FromResult(data), 116);
                tile.Click += (sender, args) => { if (sending) return; pictures.Remove(data); ShowPictures(); };
                previews.Controls.Add(tile);
            }
            footer.ShowItem(previews, pictures.Count > 0);
            hint.Text = pictures.Count == 0 ? "تا " + Theme.Fa(maxImages) + " عکس، هر کدام حداکثر " + Theme.Fa(maxBytes / 1048576) + " مگابایت"
                : Theme.Fa(pictures.Count) + " عکس · برای برداشتن، روی عکس کلیک کنید";
            LayoutFooter();
        }

        private async Task Send()
        {
            if (sending || input == null) return;
            string message = input.Value;
            if (message.Trim().Length == 0 && pictures.Count == 0) { Warn("متن پیام را بنویسید."); return; }
            sending = true;
            Warn("");
            send.Enabled = add.Enabled = input.Box.Enabled = false;
            hint.Text = pictures.Count == 0 ? "در حال فرستادن…" : "در حال فرستادن عکس…";
            try
            {
                var chat = await service.SendMessage(course, message, pictures.ToList());
                if (IsDisposed) return;
                pictures.Clear();
                input.Box.Clear();
                Fill(chat);
            }
            catch (Exception error)
            {
                if (IsDisposed) return;
                string reason = problem(error);
                if (reason == null) { Close(); return; }
                Warn(reason);
            }
            finally
            {
                sending = false;
                if (!IsDisposed)
                {
                    send.Enabled = add.Enabled = true;
                    if (input != null) { input.Box.Enabled = true; ShowPictures(); }
                }
            }
        }
    }
}
