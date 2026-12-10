using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.Globalization;
using System.IO;
using System.Net;
using System.Net.Http;
using System.Net.Sockets;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace Videro.Windows
{
    internal sealed class MainForm : Form
    {
        private static readonly Color Ink = Color.FromArgb(21, 15, 13);
        private static readonly Color Surface = Color.FromArgb(41, 28, 22);
        private static readonly Color Orange = Color.FromArgb(255, 159, 102);
        private static readonly Color Muted = Color.FromArgb(215, 187, 169);
        private readonly CaptureProtection guard = new CaptureProtection();
        private readonly System.Windows.Forms.Timer monitor = new System.Windows.Forms.Timer { Interval = 500 };
        private readonly Panel playerSurface = new Panel();
        private readonly Panel videoBox = new Panel();
        private readonly RichTextBox lessonReading = new RichTextBox();
        private readonly Label message = new Label();
        private readonly Label heading = new Label();
        private readonly Label timing = new Label();
        private readonly VideoWatermark watermark = new VideoWatermark();
        private static readonly string[] WatermarkPositions = {
            "top-right", "top-center", "top-left", "middle-right", "middle-center", "middle-left",
            "bottom-right", "bottom-center", "bottom-left"
        };
        private readonly TrackBar seek = new TrackBar();
        private readonly TreeView catalog = new TreeView();
        private readonly Label catalogStatus = new Label();
        private readonly TextBox activation = new TextBox();
        private readonly Button submit;
        private readonly Button play;
        private readonly Button tasks;
        private readonly Button fullscreen;
        private readonly SplitContainer layout;
        private PlayerService service;
        private MpvPlayer player;
        private HlsRelay relay;
        private CancellationTokenSource playback;
        private Dictionary<string, object> lesson;
        private List<string> marks;
        private long markInterval;
        private int lastMark = -1;
        private readonly Random watermarkRandom = new Random();
        private int watermarkStart;
        private List<string> markPositions;
        private List<Dictionary<string, object>> markStyles;
        private int markMargin;
        private bool recordingAllowed;
        private DateTime startedAt;
        private bool hasMedia;
        private bool settingSeek;
        private bool full;
        private bool shuttingDown;
        private bool updateRequired;

        [STAThread]
        private static void Main()
        {
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new MainForm());
        }

        private MainForm()
        {
            Text = "ویدرو برای ویندوز";
            Icon = Icon.ExtractAssociatedIcon(typeof(MainForm).Assembly.Location);
            StartPosition = FormStartPosition.CenterScreen;
            MinimumSize = new Size(780, 530);
            ClientSize = new Size(1110, 660);
            Font = new Font("Segoe UI", 10);
            RightToLeft = RightToLeft.Yes;
            RightToLeftLayout = false;
            BackColor = Ink;
            ForeColor = Color.White;
            layout = new SplitContainer {
                Dock = DockStyle.Fill, BackColor = Ink, FixedPanel = FixedPanel.Panel2,
                RightToLeft = RightToLeft.No,
                Size = new Size(1110, 660), SplitterDistance = 747, Panel1MinSize = 400, Panel2MinSize = 285
            };
            Controls.Add(layout);

            var sidebar = Grid(5);
            sidebar.Padding = new Padding(12);
            sidebar.BackColor = Surface;
            sidebar.RowStyles.Add(new RowStyle(SizeType.Absolute, 48));
            sidebar.RowStyles.Add(new RowStyle(SizeType.Absolute, 42));
            sidebar.RowStyles.Add(new RowStyle(SizeType.Absolute, 35));
            sidebar.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            sidebar.RowStyles.Add(new RowStyle(SizeType.Absolute, 42));
            layout.Panel2.Controls.Add(sidebar);
            var sidebarTitle = new Label();
            ConfigureLabel(sidebarTitle, "دوره‌های من", Orange, true);
            sidebar.Controls.Add(sidebarTitle, 0, 0);
            var input = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 2, RightToLeft = RightToLeft.Yes };
            input.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            input.ColumnStyles.Add(new ColumnStyle(SizeType.AutoSize));
            activation.Dock = DockStyle.Fill;
            activation.RightToLeft = RightToLeft.No;
            activation.AccessibleName = "کلید لایسنس";
            activation.MaxLength = 160;
            activation.UseSystemPasswordChar = true;
            activation.BackColor = Ink;
            activation.ForeColor = Color.White;
            submit = Button("فعال‌سازی", true);
            submit.Click += async (sender, args) => await ActivateLicense();
            activation.KeyDown += async (sender, args) => {
                if (args.KeyCode != Keys.Enter) return;
                args.SuppressKeyPress = true;
                await ActivateLicense();
            };
            input.Controls.Add(activation, 0, 0);
            input.Controls.Add(submit, 1, 0);
            sidebar.Controls.Add(input, 0, 1);
            ConfigureLabel(catalogStatus, "کلید لایسنس را وارد کن.", Muted, false);
            sidebar.Controls.Add(catalogStatus, 0, 2);
            catalog.Dock = DockStyle.Fill;
            catalog.BackColor = Ink;
            catalog.ForeColor = Color.White;
            catalog.BorderStyle = BorderStyle.FixedSingle;
            catalog.RightToLeft = RightToLeft.Yes;
            catalog.RightToLeftLayout = true;
            catalog.NodeMouseDoubleClick += async (sender, args) => await OpenNode(args.Node);
            catalog.KeyDown += async (sender, args) => {
                if (args.KeyCode == Keys.Enter) await OpenNode(catalog.SelectedNode);
            };
            sidebar.Controls.Add(catalog, 0, 3);
            var refresh = Button("همگام‌سازی", false);
            refresh.Dock = DockStyle.Fill;
            refresh.Click += async (sender, args) => await RefreshCatalog();
            sidebar.Controls.Add(refresh, 0, 4);

            var left = Grid(4);
            left.Padding = new Padding(13);
            left.RowStyles.Add(new RowStyle(SizeType.Absolute, 42));
            left.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            left.RowStyles.Add(new RowStyle(SizeType.Absolute, 34));
            left.RowStyles.Add(new RowStyle(SizeType.Absolute, 48));
            layout.Panel1.Controls.Add(left);
            ConfigureLabel(heading, "ویدرو", Orange, true);
            left.Controls.Add(heading, 0, 0);
            videoBox.Dock = DockStyle.Fill;
            videoBox.BackColor = Color.Black;
            playerSurface.Dock = DockStyle.Fill;
            playerSurface.BackColor = Color.Black;
            videoBox.Controls.Add(playerSurface);
            ConfigureLabel(message, "یک جلسه از فهرست کناری انتخاب کن.", Muted, false);
            message.TextAlign = ContentAlignment.MiddleCenter;
            message.BackColor = Color.Black;
            videoBox.Controls.Add(message);
            message.BringToFront();
            lessonReading.Dock = DockStyle.Fill;
            lessonReading.AccessibleName = "متن جلسه";
            lessonReading.ReadOnly = true;
            lessonReading.DetectUrls = false;
            lessonReading.RightToLeft = RightToLeft.Yes;
            lessonReading.WordWrap = true;
            lessonReading.ScrollBars = RichTextBoxScrollBars.Vertical;
            lessonReading.BackColor = Ink;
            lessonReading.ForeColor = Color.White;
            lessonReading.BorderStyle = BorderStyle.None;
            lessonReading.Visible = false;
            videoBox.Controls.Add(lessonReading);
            ConfigureLabel(watermark, "", Color.White, false);
            watermark.Dock = DockStyle.None;
            watermark.AutoSize = true;
            watermark.BackColor = Surface;
            watermark.Padding = new Padding(6);
            watermark.Visible = false;
            videoBox.Controls.Add(watermark);
            left.Controls.Add(videoBox, 0, 1);

            seek.Dock = DockStyle.Fill;
            seek.Minimum = 0;
            seek.Maximum = 1;
            seek.TickStyle = TickStyle.None;
            seek.Enabled = false;
            seek.Scroll += (sender, args) =>
            {
                if (player != null && !settingSeek && CheckProtection())
                    player.Run("seek", seek.Value.ToString(CultureInfo.InvariantCulture), "absolute+exact");
            };
            left.Controls.Add(seek, 0, 2);
            var buttons = new FlowLayoutPanel { Dock = DockStyle.Fill, RightToLeft = RightToLeft.Yes, WrapContents = false };
            play = Button("پخش", true);
            play.Click += async (sender, args) =>
            {
                if (lesson == null) return;
                if (player == null) await OpenLesson(lesson);
                else if (CheckProtection())
                {
                    if (player.Flag("eof-reached"))
                    {
                        if (markPositions.Count > 1)
                            watermarkStart = (watermarkStart + 1 + watermarkRandom.Next(markPositions.Count - 1)) % markPositions.Count;
                        player.Run("seek", "0", "absolute");
                        player.Run("set", "pause", "no");
                    }
                    else player.Run("cycle", "pause");
                }
            };
            play.Enabled = false;
            fullscreen = Button("تمام‌صفحه", false);
            fullscreen.Click += (sender, args) => ToggleFullscreen();
            tasks = Button("مدیر وظایف", false);
            tasks.Click += (sender, args) =>
            {
                try { Process.Start(Path.Combine(Environment.SystemDirectory, "Taskmgr.exe")); }
                catch (Exception) { ShowMessage("باز کردن مدیر وظایف ممکن نشد.", true); }
            };
            tasks.Visible = false;
            ConfigureLabel(timing, "۰:۰۰", Muted, false);
            timing.Dock = DockStyle.None;
            timing.AutoSize = true;
            buttons.Controls.AddRange(new Control[] { play, fullscreen, tasks, timing });
            left.Controls.Add(buttons, 0, 3);
            KeyPreview = true;
            KeyDown += (sender, args) => { if (args.KeyCode == Keys.Escape && full) ToggleFullscreen(); };
            monitor.Tick += (sender, args) => MonitorPlayback();
            Shown += async (sender, args) =>
            {
                guard.Protect(Handle);
                monitor.Start();
                try { service = new PlayerService(); }
                catch (Exception) { catalogStatus.Text = "شناسهٔ دستگاه ایجاد یا بازیابی نشد."; submit.Enabled = false; return; }
                await RefreshCatalog();
            };
            FormClosing += (sender, args) => { shuttingDown = true; monitor.Stop(); StopPlayback(); };
        }

        private static TableLayoutPanel Grid(int rows)
        {
            var panel = new TableLayoutPanel { Dock = DockStyle.Fill, RowCount = rows, ColumnCount = 1 };
            panel.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            return panel;
        }

        private void ConfigureLabel(Label label, string value, Color color, bool large)
        {
            label.Text = value;
            label.Dock = DockStyle.Fill;
            label.TextAlign = ContentAlignment.MiddleRight;
            label.Padding = new Padding(6);
            label.ForeColor = color;
            label.RightToLeft = RightToLeft.Yes;
            if (large) label.Font = new Font("Segoe UI", 15, FontStyle.Bold);
        }

        private static Button Button(string label, bool primary)
        {
            return new Button { Text = label, AutoSize = true, Padding = new Padding(7, 0, 7, 0),
                Height = 34, FlatStyle = FlatStyle.Flat, BackColor = primary ? Color.FromArgb(142, 51, 22) : Surface,
                ForeColor = Color.White };
        }

        private async Task RefreshCatalog()
        {
            if (service == null || shuttingDown || updateRequired) return;
            catalogStatus.Text = "در حال دریافت دوره‌ها…";
            try
            {
                var response = await service.Catalog(CancellationToken.None);
                if (shuttingDown || updateRequired) return;
                catalog.BeginUpdate();
                try
                {
                    catalog.Nodes.Clear();
                    foreach (var course in PlayerService.List(response, "courses"))
                    {
                        TreeNode courseNode = catalog.Nodes.Add(PlayerService.Text(course, "title"));
                        courseNode.NodeFont = new Font(catalog.Font, FontStyle.Bold);
                        foreach (var chapter in PlayerService.List(course, "chapters"))
                        {
                            TreeNode chapterNode = courseNode.Nodes.Add(PlayerService.Text(chapter, "title"));
                            foreach (var part in PlayerService.List(chapter, "lessons"))
                            {
                                bool allowed = PlayerService.Text(part, "allowed") == "True";
                                TreeNode entry = chapterNode.Nodes.Add(PlayerService.Text(part, "title") + (allowed ? "" : " · قفل‌شده"));
                                part["course_contact"] = PlayerService.Text(course, "contact");
                                entry.Tag = part;
                                if (!allowed) entry.ForeColor = Muted;
                            }
                        }
                        courseNode.Expand();
                    }
                }
                finally { catalog.EndUpdate(); }
                catalogStatus.Text = PlayerService.Text(response, "offline_catalog") == "True"
                    ? "آفلاین · فقط فایل‌های ذخیره‌شده با مجوز معتبر"
                    : catalog.Nodes.Count == 0 ? "کلید لایسنس را وارد کن." : "برای باز کردن جلسه دوبار کلیک کن.";
            }
            catch (Exception error)
            {
                if (!shuttingDown && !RequireUpdate(error)) catalogStatus.Text = ErrorText(error);
            }
        }

        private bool RequireUpdate(Exception error)
        {
            var failure = error as ApiError;
            if (failure == null || failure.Status != 426) return false;
            if (updateRequired) return true;
            updateRequired = true;
            StopPlayback();
            layout.Visible = false;
            var update = new FlowLayoutPanel { Dock = DockStyle.Fill, FlowDirection = FlowDirection.TopDown,
                RightToLeft = RightToLeft.Yes, Padding = new Padding(30) };
            const string address = "https://videro.ir/#download-windows";
            var notice = new Label { AutoSize = true, Text = failure.Message, ForeColor = Orange };
            var download = Button("به‌روزرسانی", true);
            download.Click += (sender, args) =>
            {
                try { Process.Start(new ProcessStartInfo(address) { UseShellExecute = true }); }
                catch (Exception) { notice.Text = address; }
            };
            update.Controls.Add(notice);
            update.Controls.Add(download);
            Controls.Add(update);
            update.BringToFront();
            return true;
        }

        private async Task ActivateLicense()
        {
            if (service == null || updateRequired || !submit.Enabled || activation.Text.Trim().Length == 0) return;
            submit.Enabled = false;
            try
            {
                await service.Activate(activation.Text.Trim(), CancellationToken.None);
                if (shuttingDown) return;
                activation.Clear();
                await RefreshCatalog();
            }
            catch (Exception error) { if (!shuttingDown && !RequireUpdate(error)) catalogStatus.Text = ErrorText(error); }
            finally { if (!shuttingDown && !updateRequired) submit.Enabled = true; }
        }

        private async Task OpenNode(TreeNode node)
        {
            var item = node == null ? null : node.Tag as Dictionary<string, object>;
            if (item == null) return;
            if (PlayerService.Text(item, "allowed") != "True")
            {
                StopPlayback();
                lesson = null;
                play.Enabled = false;
                string contact = PlayerService.Text(item, "course_contact");
                string support = contact.Length == 0 ? "" : "\nراه تماس برای دسترسی: " + contact;
                ShowMessage("این جلسه قفل است.\n" + PlayerService.Text(item, "description") + support, false);
                return;
            }
            await OpenLesson(item);
        }

        private async Task OpenLesson(Dictionary<string, object> item)
        {
            if (updateRequired) return;
            StopPlayback();
            lesson = item;
            heading.Text = PlayerService.Text(item, "title");
            play.Enabled = true;
            ShowMessage("در حال دریافت جلسه…", false);
            var current = new CancellationTokenSource();
            playback = current;
            var cancellation = current.Token;
            HlsRelay newRelay = null;
            string stage = "دریافت اطلاعات جلسه";
            try
            {
                long id = long.Parse(PlayerService.Text(item, "id"), CultureInfo.InvariantCulture);
                var response = await service.Lesson(id, cancellation, true);
                if (playback != current || shuttingDown) return;
                string kind = PlayerService.Text(response, "kind");
                if (kind == "text")
                {
                    ShowTextLesson(PlayerService.Text(response, "body"));
                    return;
                }
                if (kind == "link")
                {
                    Uri url;
                    if (Uri.TryCreate(PlayerService.Text(response, "url"), UriKind.Absolute, out url) &&
                        (url.Scheme == "https" || url.Scheme == "http"))
                        ShowMessage("لینک این جلسه:\n" + url.AbsoluteUri, false);
                    else ShowMessage("لینک معتبر نیست.", false);
                    return;
                }
                recordingAllowed = PlayerService.Text(response, "allow_recording") == "True";
                if (recordingAllowed && !guard.AllowRecording(Handle))
                    throw new IOException("تغییر وضعیت حفاظت پنجره ممکن نشد.");
                if (!CheckProtection()) return;
                string source;
                string cookie = null;
                if (kind == "hls")
                {
                    string state = PlayerService.Text(response, "state");
                    if (state != "ready") throw new IOException(state == "processing" ?
                        "ویدئو هنوز در حال آماده‌سازی است." : "آماده‌سازی ویدئو ناموفق بود.");
                    stage = "اتصال به سرور ویدئو";
                    newRelay = await HlsRelay.Start(service, id, response, cancellation);
                    source = newRelay.Url;
                }
                else
                {
                    string href = PlayerService.Text(response, "url");
                    if (href.StartsWith("/?page=media&id=", StringComparison.Ordinal))
                    {
                        source = new Uri(PlayerService.Origin, href).AbsoluteUri;
                        cookie = service.ViewerCookie;
                    }
                    else
                    {
                        Uri url;
                        if (!Uri.TryCreate(href, UriKind.Absolute, out url) || url.Scheme != "https")
                            throw new IOException("لینک مستقیم باید HTTPS باشد.");
                        source = url.AbsoluteUri;
                    }
                }
                if (playback != current || shuttingDown || !CheckProtection()) return;
                relay = newRelay;
                newRelay = null;
                stage = "راه‌اندازی موتور پخش";
                LoadWatermark(response);
                player = new MpvPlayer(playerSurface.Handle, cookie);
                if (!player.Run("loadfile", source, "replace")) throw new IOException("موتور پخش نتوانست فایل را باز کند.");
                startedAt = DateTime.UtcNow;
                ShowMessage("در حال شروع پخش…", false);
            }
            catch (Exception error)
            {
                if (playback == current && !shuttingDown)
                {
                    if (RequireUpdate(error)) return;
                    StopPlayback();
                    ShowMessage(ErrorText(error, stage), true);
                }
            }
            finally { if (newRelay != null) newRelay.Dispose(); }
        }

        private void LoadWatermark(Dictionary<string, object> response)
        {
            marks = new List<string>();
            markInterval = 15;
            lastMark = -1;
            object value;
            var data = response.TryGetValue("watermark", out value) ? value as Dictionary<string, object> : null;
            markPositions = new List<string>(WatermarkPositions);
            markStyles = new List<Dictionary<string, object>>();
            markMargin = 12;
            if (data != null && data.TryGetValue("appearance", out value))
            {
                var appearance = value as Dictionary<string, object>;
                if (appearance != null)
                {
                    markStyles.AddRange(PlayerService.List(appearance, "styles"));
                    markMargin = (int) PlayerService.Number(appearance, "margin", 12);
                    if (appearance.TryGetValue("positions", out value) && value is System.Collections.IEnumerable)
                    {
                        var selected = new List<string>();
                        foreach (var position in (System.Collections.IEnumerable) value)
                            if (position is string && markPositions.Contains((string) position)) selected.Add((string) position);
                        if (selected.Count > 0) markPositions = selected;
                    }
                }
            }
            watermarkStart = watermarkRandom.Next(markPositions.Count);
            if (data == null) return;
            if (data.TryGetValue("texts", out value))
            {
                var entries = value as System.Collections.IEnumerable;
                if (entries != null)
                    foreach (var entry in entries) if (entry is string) marks.Add((string) entry);
            }
            long interval;
            if (long.TryParse(PlayerService.Text(data, "interval_seconds"), out interval)) markInterval = Math.Max(5, interval);
        }

        private bool CheckProtection()
        {
            if (recordingAllowed) return true;
            string reason = guard.Reason(Handle);
            if (reason == null) return true;
            StopPlayback();
            ShowMessage(reason, true);
            return false;
        }

        private void MonitorPlayback()
        {
            if (player == null) return;
            if (relay != null && relay.Expired)
            {
                StopPlayback();
                ShowMessage("مهلت آفلاین تمام شده است.", true);
                return;
            }
            if (relay != null && relay.UpdateFailure != null && RequireUpdate(relay.UpdateFailure)) return;
            if (!CheckProtection()) return;
            int engineError = player.PlaybackError();
            if (engineError != 0)
            {
                string problem = relay == null ? null : relay.LastFailure;
                StopPlayback();
                ShowMessage(problem ?? ("موتور پخش نتوانست ویدئو را باز کند (mpv " + engineError + ")."), true);
                return;
            }
            double duration = player.Number("duration");
            double position = Math.Max(0, player.Number("time-pos"));
            if (!hasMedia && duration <= 0)
            {
                if ((DateTime.UtcNow - startedAt).TotalSeconds > 30)
                {
                    string problem = relay == null ? null : relay.LastFailure;
                    StopPlayback();
                    ShowMessage(problem ?? "ویدئو در مهلت پخش آماده نشد. دوباره پخش را بزن.", true);
                }
                return;
            }
            if (!hasMedia)
            {
                hasMedia = true;
                message.Visible = false;
                playerSurface.BringToFront();
                seek.Enabled = true;
            }
            seek.Maximum = (int)Math.Max(1, Math.Min(duration, int.MaxValue));
            settingSeek = true;
            seek.Value = (int)Math.Min(seek.Maximum, position);
            settingSeek = false;
            timing.Text = FormatTime(position) + " / " + FormatTime(duration);
            play.Text = player.Flag("pause") || player.Flag("eof-reached") ? "پخش" : "مکث";
            if (marks != null && marks.Count > 0) ShowWatermark((int)(position / markInterval));
        }

        private void ShowWatermark(int index)
        {
            if (lastMark != index)
            {
                lastMark = index;
                int mark = index % marks.Count;
                watermark.Apply(mark < markStyles.Count ? markStyles[mark] : null);
                watermark.Text = marks[mark];
            }
            if (!watermark.HasVisibleInk)
            {
                watermark.Hide();
                return;
            }
            PlaceWatermark(watermark, markPositions[(watermarkStart + index) % markPositions.Count]);
        }

        private void PlaceWatermark(Label mark, string position)
        {
            mark.MaximumSize = new Size(Math.Max(1, videoBox.Width * 3 / 4), 0);
            int width = videoBox.Width - mark.Width;
            int height = videoBox.Height - mark.Height;
            int margin = Math.Min(markMargin, Math.Min(videoBox.Width, videoBox.Height) / 4);
            mark.Left = Math.Max(0, position.EndsWith("-left", StringComparison.Ordinal) ? margin :
                (position.EndsWith("-right", StringComparison.Ordinal) ? width - margin : width / 2));
            mark.Top = Math.Max(0, position.StartsWith("top-", StringComparison.Ordinal) ? margin :
                (position.StartsWith("bottom-", StringComparison.Ordinal) ? height - margin : height / 2));
            mark.Visible = true;
            mark.BringToFront();
        }

        private void ToggleFullscreen()
        {
            full = !full;
            layout.Panel2Collapsed = full;
            FormBorderStyle = full ? FormBorderStyle.None : FormBorderStyle.Sizable;
            WindowState = full ? FormWindowState.Maximized : FormWindowState.Normal;
            fullscreen.Text = full ? "خروج از تمام‌صفحه" : "تمام‌صفحه";
            if (recordingAllowed) guard.AllowRecording(Handle);
            else guard.Protect(Handle);
            if (player != null) CheckProtection();
        }

        private void StopPlayback()
        {
            if (recordingAllowed)
            {
                recordingAllowed = false;
                guard.Protect(Handle);
            }
            if (playback != null)
            {
                var previous = playback;
                playback = null;
                previous.Cancel();
                previous.Dispose();
            }
            if (relay != null)
            {
                relay.Dispose();
                relay = null;
            }
            if (player != null)
            {
                player.Run("stop");
                player.Dispose();
                player = null;
            }
            hasMedia = false;
            watermark.Visible = false;
            seek.Enabled = false;
            seek.Value = 0;
            timing.Text = "۰:۰۰";
            play.Text = "پخش";
        }

        private void ShowMessage(string value, bool blocked)
        {
            lessonReading.Hide();
            message.Text = value;
            message.ForeColor = blocked ? Orange : Muted;
            message.Visible = true;
            message.BringToFront();
            tasks.Visible = blocked;
        }

        private void ShowTextLesson(string html)
        {
            lessonReading.Text = ReadLessonLines(html);
            lessonReading.SelectAll();
            lessonReading.SelectionAlignment = HorizontalAlignment.Right;
            lessonReading.Select(0, 0);
            message.Hide();
            tasks.Hide();
            lessonReading.Show();
            lessonReading.BringToFront();
            lessonReading.ScrollToCaret();
        }

        private static string ReadLessonLines(string html)
        {
            var text = new StringBuilder();
            bool blockBoundary = false;
            foreach (Match token in Regex.Matches(html, @"</?(?<tag>[a-z][a-z0-9]*)\b[^>]*>|[^<]+|<",
                RegexOptions.IgnoreCase))
            {
                string tag = token.Groups["tag"].Value.ToLowerInvariant();
                if (tag == "div" || tag == "p" || tag == "h2" || tag == "h3" || tag == "h4" ||
                    tag == "blockquote" || tag == "li" || tag == "ol" || tag == "ul")
                    blockBoundary = true;

                string content;
                if (tag == "br") content = "\n";
                else if (tag == "li" && token.Value[1] != '/') content = "• ";
                else if (tag.Length == 0) content = WebUtility.HtmlDecode(token.Value);
                else continue;

                if (blockBoundary)
                {
                    if (tag.Length == 0 && string.IsNullOrWhiteSpace(content)) continue;
                    if (text.Length > 0 && text[text.Length - 1] != '\n') text.Append('\n');
                    blockBoundary = false;
                }
                text.Append(content.Replace("\r\n", "\n").Replace('\r', '\n'));
            }
            return text.ToString().Trim().Replace("\n", Environment.NewLine);
        }

        private static string FormatTime(double value)
        {
            if (value <= 0 || double.IsNaN(value) || value > 86400 * 10) return "0:00";
            var time = TimeSpan.FromSeconds(value);
            return time.TotalHours >= 1 ? time.ToString(@"h\:mm\:ss") : time.ToString(@"m\:ss");
        }

        private static string ErrorText(Exception error, string stage = "اتصال به سرور")
        {
            if (error is ApiError) return error.Message;
            if (error is IOException && Regex.IsMatch(error.Message, "[آ-ی]")) return error.Message;
            if (error is OperationCanceledException) return "مهلت «" + stage + "» تمام شد. دوباره تلاش کن.";
            for (Exception cause = error; cause != null; cause = cause.InnerException)
            {
                var socket = cause as SocketException;
                if (socket != null) return "«" + stage + "» ناموفق بود (شبکه " + socket.SocketErrorCode + ").";
                var web = cause as WebException;
                if (web != null)
                {
                    if (web.Status == WebExceptionStatus.SecureChannelFailure || web.Status == WebExceptionStatus.TrustFailure)
                        return "اتصال امن هنگام «" + stage + "» برقرار نشد (TLS: " + web.Status + ").";
                    return "«" + stage + "» ناموفق بود (شبکه " + web.Status + ").";
                }
            }
            if (error is HttpRequestException) return "ارتباط هنگام «" + stage + "» قطع شد.";
            return "«" + stage + "» ناموفق بود (" + error.GetType().Name + ").";
        }
    }
}
