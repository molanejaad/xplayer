using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.Globalization;
using System.IO;
using System.Linq;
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
        private static readonly double[] Speeds = { 1, 1.25, 1.5, 1.75, 2, 0.75 };
        private readonly CaptureProtection guard = new CaptureProtection();
        private readonly System.Windows.Forms.Timer monitor = new System.Windows.Forms.Timer { Interval = 500 };
        private readonly TableLayoutPanel root = new TableLayoutPanel();
        private readonly Panel header = new Panel();
        private readonly TableLayoutPanel body = new TableLayoutPanel();
        private readonly Card sidebar = new Card();
        private readonly Card info = new Card();
        private readonly Panel videoBox = new Panel();
        private readonly Panel playerSurface = new Panel();
        private readonly Panel messagePanel = new Panel();
        private readonly Label message = new Label();
        private readonly FlatButton messageAction = FlatButton.Primary("");
        private readonly Panel readingPanel = new Panel();
        private readonly RichTextBox lessonReading = new RichTextBox();
        private readonly Panel controls = new Panel();
        private readonly Label eyebrow = new Label();
        private readonly Label heading = new Label();
        // Course support (Telegram id, phone or link) the publisher wrote in the course settings.
        private readonly Label support = new Label();
        private string supportText = "";
        // The lesson description: a panel under the video that the «توضیحات» button opens and closes.
        // Once opened it stays open for the next lessons, until the viewer closes it.
        private readonly DescriptionView about = new DescriptionView();
        private readonly Card aboutCard = new Card();
        private readonly Label panelHeading = new Label();
        // Under the title: description, questions and the teacher's inbox. The row is there only when one of them is.
        private readonly FlowLayoutPanel actions = new FlowLayoutPanel();
        private readonly FlatButton questionsToggle = FlatButton.Quiet("سؤال‌های شما");
        private readonly FlatButton messageTeacher = FlatButton.Primary("ارسال پیام به مدرس");
        private readonly QuestionsView questions;
        private bool questionsOpen;
        private int questionCount;
        private long questionLesson;
        // The lesson whose title stands under the video; a locked one is shown there too, without being open.
        private Dictionary<string, object> shown;
        private readonly MiniView mini = new MiniView();
        private TableLayoutPanel courseList;
        private int miniRequest;
        private List<Dictionary<string, object>> announced = new List<Dictionary<string, object>>();
        private AnnouncementView announcement;
        private ChatForm chat;
        private long chatCourse;
        private readonly FlatButton aboutToggle = FlatButton.Quiet("توضیحات");
        private TableLayoutPanel mainGrid;
        private string aboutText = "";
        // Open from the start, so the buyer sees the publisher's notes; closing it keeps it closed for the next lessons.
        private bool aboutOpen = true;
        private readonly Label timing = new Label();
        private string shownMark;
        private static readonly string[] WatermarkPositions = {
            "top-right", "top-center", "top-left", "middle-right", "middle-center", "middle-left",
            "bottom-right", "bottom-center", "bottom-left"
        };
        private readonly Slider seek = new Slider();
        private readonly Slider volume = new Slider { Maximum = 100, Value = 100 };
        private readonly CatalogView catalog = new CatalogView();
        private readonly ExamView examView = new ExamView();
        private readonly Label catalogStatus = new Label();
        private readonly TextBox activation = new TextBox();
        private readonly FlatButton submit = FlatButton.Primary("فعال‌سازی");
        private readonly FlatButton play = FlatButton.Player(Glyph.Play, "", "پخش");
        private readonly FlatButton back = FlatButton.Player(Glyph.Back, "۱۰", "۱۰ ثانیه عقب");
        private readonly FlatButton forward = FlatButton.Player(Glyph.Forward, "۱۰", "۱۰ ثانیه جلو");
        private readonly FlatButton mute = FlatButton.Player(Glyph.Volume, "", "قطع صدا");
        private readonly FlatButton speed = FlatButton.Player(Glyph.None, "1×", "سرعت پخش");
        private readonly FlatButton fullscreen = FlatButton.Player(Glyph.Expand, "", "تمام‌صفحه");
        private PlayerService service;
        private MpvPlayer player;
        private HlsRelay relay;
        private CancellationTokenSource playback;
        private Dictionary<string, object> lesson;
        private long lessonId;
        private List<string> marks;
        private long markInterval;
        private readonly Random watermarkRandom = new Random();
        private int watermarkStart;
        private List<string> markPositions;
        private List<Dictionary<string, object>> markStyles;
        private int markMargin;
        private bool recordingAllowed;
        private DateTime startedAt;
        private bool hasMedia;
        private bool full;
        private bool shuttingDown;
        private bool updateRequired;
        private bool muted;
        private int speedIndex;
        private Action messageClick;
        // Watch time for the dashboard, counted like the web player: only seconds actually played.
        private double watched;
        private DateTime? lastTick;
        private bool pingStarted;

        [STAThread]
        private static void Main()
        {
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new MainForm());
        }

        private MainForm()
        {
            questions = new QuestionsView(Problem);
            Text = "ویدرو";
            Icon = Icon.ExtractAssociatedIcon(typeof(MainForm).Assembly.Location);
            StartPosition = FormStartPosition.CenterScreen;
            MinimumSize = new Size(900, 600);
            ClientSize = new Size(1200, 720);
            Font = Theme.Font(9.5f);
            RightToLeft = RightToLeft.Yes;
            BackColor = Theme.Background;
            ForeColor = Theme.Text;
            KeyPreview = true;

            root.Dock = DockStyle.Fill;
            root.ColumnCount = 1;
            root.RowCount = 2;
            root.RowStyles.Add(new RowStyle(SizeType.Absolute, 64));
            root.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            root.Margin = Padding.Empty;
            Controls.Add(root);
            BuildHeader();
            root.Controls.Add(header, 0, 0);

            body.Dock = DockStyle.Fill;
            body.RightToLeft = RightToLeft.Yes;
            body.ColumnCount = 2;
            body.RowCount = 1;
            body.Padding = new Padding(12);
            body.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 340));
            body.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            root.Controls.Add(body, 0, 1);
            BuildSidebar();
            body.Controls.Add(sidebar, 0, 0);
            body.Controls.Add(BuildMain(), 1, 0);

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

#if VIDERO_LOCAL
        // Test build only: with VIDERO_PREVIEW=1 the window opens without taking the keyboard from other apps.
        protected override bool ShowWithoutActivation { get { return Environment.GetEnvironmentVariable("VIDERO_PREVIEW") == "1"; } }
#endif

        private void BuildHeader()
        {
            header.Dock = DockStyle.Fill;
            header.BackColor = Theme.Surface;
            header.Margin = Padding.Empty;
            header.Padding = new Padding(20, 0, 20, 1);
            header.Paint += (sender, args) => { using (var pen = new Pen(Theme.Line)) args.Graphics.DrawLine(pen, 0, header.Height - 1, header.Width, header.Height - 1); };
            var logo = new PictureBox { Image = Theme.Logo(false), SizeMode = PictureBoxSizeMode.Zoom, Size = new Size(112, 34),
                Dock = DockStyle.Right, BackColor = Color.Transparent, Margin = Padding.Empty };
            var logoBox = new Panel { Dock = DockStyle.Right, Width = 112, Padding = new Padding(0, 15, 0, 15) };
            logoBox.Controls.Add(logo);
            logo.Dock = DockStyle.Fill;
            var refresh = FlatButton.Quiet("همگام‌سازی");
            refresh.Icon = Glyph.Refresh;
            refresh.Size = new Size(130, 38);
            refresh.Click += async (sender, args) => await RefreshCatalog();
            var refreshBox = new Panel { Dock = DockStyle.Left, Width = 130, Padding = new Padding(0, 13, 0, 13) };
            refreshBox.Controls.Add(refresh);
            refresh.Dock = DockStyle.Fill;
            var version = new Label { Text = "نسخهٔ " + Theme.Fa(PlayerService.Version), ForeColor = Theme.Faint, Dock = DockStyle.Left,
                Width = 90, TextAlign = ContentAlignment.MiddleCenter, Font = Theme.Font(8.5f) };
            header.Controls.Add(version);
            header.Controls.Add(refreshBox);
            header.Controls.Add(logoBox);
        }

        private void BuildSidebar()
        {
            sidebar.Dock = DockStyle.Fill;
            sidebar.Padding = new Padding(16, 14, 16, 12);
            sidebar.Margin = new Padding(0, 0, 12, 0);
            var grid = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 1, RowCount = 4, BackColor = Theme.Surface, RightToLeft = RightToLeft.Yes };
            grid.RowStyles.Add(new RowStyle(SizeType.Absolute, 40));
            grid.RowStyles.Add(new RowStyle(SizeType.Absolute, 50));
            grid.RowStyles.Add(new RowStyle(SizeType.Absolute, 44));
            grid.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            sidebar.Controls.Add(grid);

            var title = new Label { Text = "دوره‌های من", Font = Theme.Font(12, FontStyle.Bold), ForeColor = Theme.Navy, Dock = DockStyle.Fill,
                TextAlign = ContentAlignment.MiddleLeft, BackColor = Theme.Surface };
            grid.Controls.Add(title, 0, 0);

            var input = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 2, RowCount = 1, RightToLeft = RightToLeft.Yes, BackColor = Theme.Surface, Margin = Padding.Empty };
            input.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            input.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 104));
            input.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            var field = new Card { Dock = DockStyle.Fill, Radius = 10, Padding = new Padding(10, 10, 10, 6), Margin = new Padding(0, 4, 0, 4), Fill = Theme.Background };
            activation.BorderStyle = BorderStyle.None;
            activation.Dock = DockStyle.Fill;
            activation.BackColor = Theme.Background;
            activation.ForeColor = Theme.Text;
            activation.Font = Theme.Font(10);
            activation.RightToLeft = RightToLeft.No;
            activation.AccessibleName = "کلید لایسنس";
            activation.MaxLength = 160;
            activation.UseSystemPasswordChar = true;
            activation.KeyDown += async (sender, args) =>
            {
                if (args.KeyCode != Keys.Enter) return;
                args.SuppressKeyPress = true;
                await ActivateLicense();
            };
            field.Controls.Add(activation);
            submit.Dock = DockStyle.Fill;
            submit.Margin = new Padding(8, 4, 0, 4);
            submit.Click += async (sender, args) => await ActivateLicense();
            input.Controls.Add(field, 0, 0);
            input.Controls.Add(submit, 1, 0);
            grid.Controls.Add(input, 0, 1);

            catalogStatus.Dock = DockStyle.Fill;
            catalogStatus.ForeColor = Theme.Muted;
            catalogStatus.Font = Theme.Font(8.5f);
            catalogStatus.TextAlign = ContentAlignment.MiddleLeft;
            catalogStatus.BackColor = Theme.Surface;
            catalogStatus.Text = "کلید لایسنس را وارد کن.";
            grid.Controls.Add(catalogStatus, 0, 2);

            catalog.Dock = DockStyle.Fill;
            catalog.Margin = Padding.Empty;
            catalog.Opened += async item => await OpenNode(item);
            grid.Controls.Add(catalog, 0, 3);
            catalog.Message += OpenChat;
            catalog.Mini += token => { var _ = OpenMini(token); };
            catalog.Announced += OpenAnnounced;
            courseList = grid;

            mini.Back += LeaveMini;
            mini.Opened += async item => await OpenLesson(item);
            mini.Other += token => { var _ = OpenMini(token); };
            mini.Link += OpenLink;
            sidebar.Controls.Add(mini);
        }

        private Control BuildMain()
        {
            var main = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 1, RowCount = 3, Margin = Padding.Empty, BackColor = Theme.Background };
            mainGrid = main;
            main.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            main.RowStyles.Add(new RowStyle(SizeType.Absolute, InfoHeight));
            main.RowStyles.Add(new RowStyle(SizeType.Absolute, 0));

            videoBox.Dock = DockStyle.Fill;
            videoBox.BackColor = Theme.Navy900;
            videoBox.Margin = Padding.Empty;
            videoBox.Resize += (sender, args) => RoundVideo();

            // The dark bar under the video, laid out left to right like the web player.
            controls.Dock = DockStyle.Bottom;
            controls.Height = 74;
            controls.BackColor = Theme.Navy900;
            controls.Padding = new Padding(12, 4, 12, 8);
            controls.RightToLeft = RightToLeft.No;
            seek.Dock = DockStyle.Top;
            seek.Enabled = false;
            seek.AccessibleName = "زمان پخش";
            seek.Moved += position =>
            {
                if (player != null && CheckProtection())
                    player.Run("seek", position.ToString("0.###", CultureInfo.InvariantCulture), "absolute+exact");
            };
            var row = new Panel { Dock = DockStyle.Fill, RightToLeft = RightToLeft.No };
            var left = new FlowLayoutPanel { Dock = DockStyle.Left, AutoSize = true, WrapContents = false, RightToLeft = RightToLeft.No, Padding = new Padding(0, 4, 0, 0) };
            var right = new FlowLayoutPanel { Dock = DockStyle.Right, AutoSize = true, WrapContents = false, RightToLeft = RightToLeft.No, Padding = new Padding(0, 4, 0, 0) };
            foreach (var button in new[] { play, back, forward, mute, speed, fullscreen }) button.Margin = new Padding(0, 0, 6, 0);
            volume.Size = new Size(86, 34);
            volume.Margin = new Padding(0, 0, 10, 0);
            volume.Track = Color.FromArgb(60, 255, 255, 255);
            volume.AccessibleName = "بلندی صدا";
            timing.AutoSize = false;
            timing.Size = new Size(120, 34);
            timing.ForeColor = Color.White;
            timing.Font = Theme.Font(9);
            timing.TextAlign = ContentAlignment.MiddleLeft;
            timing.RightToLeft = RightToLeft.No;
            timing.Text = "0:00 / 0:00";
            left.Controls.AddRange(new Control[] { play, back, forward, mute, volume, timing });
            right.Controls.AddRange(new Control[] { speed, fullscreen });
            row.Controls.Add(left);
            row.Controls.Add(right);
            // In a narrow window the volume bar gives its place to the speed button; the mute button stays.
            row.Resize += (sender, args) => volume.Visible = row.Width >= 550;
            controls.Controls.Add(row);
            controls.Controls.Add(seek);

            play.Click += async (sender, args) => await TogglePlay();
            back.Click += (sender, args) => Skip(-10);
            forward.Click += (sender, args) => Skip(10);
            mute.Click += (sender, args) => SetMuted(!muted);
            volume.Moved += value => { if (muted) SetMuted(false); ApplyAudio(); };
            speed.Click += (sender, args) => { speedIndex = (speedIndex + 1) % Speeds.Length; ApplySpeed(); };
            fullscreen.Click += (sender, args) => ToggleFullscreen();
            SetPlayerButtons(false);

            playerSurface.Dock = DockStyle.Fill;
            playerSurface.BackColor = Color.Black;
            messagePanel.Dock = DockStyle.Fill;
            messagePanel.BackColor = Theme.Navy900;
            message.ForeColor = Color.FromArgb(205, 212, 240);
            message.Font = Theme.Font(11);
            message.TextAlign = ContentAlignment.MiddleCenter;
            message.RightToLeft = RightToLeft.Yes;
            messageAction.Size = new Size(180, 42);
            messageAction.Visible = false;
            messageAction.Click += (sender, args) => { if (messageClick != null) messageClick(); };
            messagePanel.Controls.Add(message);
            messagePanel.Controls.Add(messageAction);
            messagePanel.Resize += (sender, args) => LayoutMessage();
            readingPanel.Dock = DockStyle.Fill;
            readingPanel.BackColor = Theme.Surface;
            readingPanel.Padding = new Padding(28, 22, 28, 22);
            readingPanel.Visible = false;
            lessonReading.Dock = DockStyle.Fill;
            lessonReading.AccessibleName = "متن جلسه";
            lessonReading.ReadOnly = true;
            lessonReading.DetectUrls = false;
            lessonReading.RightToLeft = RightToLeft.Yes;
            lessonReading.WordWrap = true;
            lessonReading.ScrollBars = RichTextBoxScrollBars.Vertical;
            lessonReading.BackColor = Theme.Surface;
            lessonReading.ForeColor = Theme.Text;
            lessonReading.Font = Theme.Font(11);
            lessonReading.BorderStyle = BorderStyle.None;
            readingPanel.Controls.Add(lessonReading);
            playerSurface.Resize += (sender, args) => shownMark = null;
            videoBox.Controls.Add(playerSurface);
            videoBox.Controls.Add(readingPanel);
            examView.Dock = DockStyle.Fill;
            examView.Passed += async () => await RefreshCatalog();
            videoBox.Controls.Add(examView);
            videoBox.Controls.Add(messagePanel);
            videoBox.Controls.Add(controls);
            messagePanel.BringToFront();
            controls.SendToBack();
            main.Controls.Add(videoBox, 0, 0);

            info.Dock = DockStyle.Fill;
            info.Margin = new Padding(0, 12, 0, 0);
            info.Padding = new Padding(22, 14, 22, 12);
            eyebrow.Dock = DockStyle.Top;
            eyebrow.Height = 26;
            eyebrow.ForeColor = Theme.Orange;
            eyebrow.Font = Theme.Font(9, FontStyle.Bold);
            eyebrow.TextAlign = ContentAlignment.MiddleLeft;
            eyebrow.BackColor = Theme.Surface;
            heading.Dock = DockStyle.Fill;
            heading.ForeColor = Theme.Navy;
            heading.Font = Theme.Font(14, FontStyle.Bold);
            heading.TextAlign = ContentAlignment.MiddleLeft;
            heading.AutoEllipsis = true;
            heading.BackColor = Theme.Surface;
            support.Dock = DockStyle.Left;
            support.Width = 300;
            support.Visible = false;
            support.BackColor = Theme.Surface;
            support.ForeColor = Theme.Muted;
            support.Font = Theme.Font(9);
            support.TextAlign = ContentAlignment.MiddleRight;
            support.AutoEllipsis = true;
            support.Cursor = Cursors.Hand;
            support.Click += (sender, args) => UseSupport();
            actions.Dock = DockStyle.Bottom;
            actions.Height = 44;
            actions.Padding = new Padding(0, 8, 0, 0);
            actions.WrapContents = false;
            actions.BackColor = Theme.Surface;
            actions.Visible = false;
            actions.Resize += (sender, args) => FitActions();
            foreach (var button in new[] { aboutToggle, questionsToggle, messageTeacher })
            {
                button.Height = 36;
                button.Margin = new Padding(8, 0, 0, 0);
                button.Visible = false;
                actions.Controls.Add(button);
            }
            // One panel at a time: opening the questions covers the description, closing them brings it back.
            aboutToggle.Click += (sender, args) =>
            {
                aboutOpen = questionsOpen || !aboutOpen;
                questionsOpen = false;
                LayoutAbout();
            };
            questionsToggle.Click += (sender, args) => { questionsOpen = !questionsOpen; LayoutAbout(); };
            messageTeacher.Click += (sender, args) => { if (shown != null) OpenChat(Course(shown)); };
            questions.Loaded += count =>
            {
                questionCount = count;
                LayoutAbout();
            };
            questions.Seen += () =>
            {
                if (shown == null) return;
                shown["fresh"] = false;
                catalog.ShowFresh();
                LayoutAbout();
            };
            info.Controls.Add(heading);
            info.Controls.Add(eyebrow);
            info.Controls.Add(support);
            info.Controls.Add(actions);
            main.Controls.Add(info, 0, 1);
            aboutCard.Dock = DockStyle.Fill;
            aboutCard.Margin = new Padding(0, 12, 0, 0);
            aboutCard.Padding = new Padding(4);
            aboutCard.Visible = false;
            about.Dock = DockStyle.Fill;
            aboutCard.Controls.Add(about);
            questions.Dock = DockStyle.Fill;
            questions.Visible = false;
            aboutCard.Controls.Add(questions);
            // The heading of the panel, with a short orange line under it.
            panelHeading.Dock = DockStyle.Top;
            panelHeading.Height = 40;
            panelHeading.BackColor = Theme.Surface;
            panelHeading.ForeColor = Theme.Navy;
            panelHeading.Font = Theme.Font(11, FontStyle.Bold);
            panelHeading.TextAlign = ContentAlignment.MiddleRight;
            panelHeading.RightToLeft = RightToLeft.No;
            panelHeading.Padding = new Padding(0, 6, 18, 0);
            panelHeading.Paint += (sender, args) =>
            {
                int width = TextRenderer.MeasureText(panelHeading.Text, panelHeading.Font).Width;
                using (var brush = new SolidBrush(Theme.Orange))
                    args.Graphics.FillRectangle(brush, panelHeading.Width - 18 - Math.Min(width, 60), panelHeading.Height - 4, Math.Min(width, 60), 3);
            };
            aboutCard.Controls.Add(panelHeading);
            main.Controls.Add(aboutCard, 0, 2);
            ShowLesson(null);
            ShowMessage("یک قسمت را از فهرست دوره‌ها انتخاب کن.", false);
            return main;
        }

        private void RoundVideo()
        {
            if (full || videoBox.Width < 2 || videoBox.Height < 2) { videoBox.Region = null; return; }
            using (var path = Theme.Rounded(new RectangleF(0, 0, videoBox.Width, videoBox.Height), 18))
                videoBox.Region = new Region(path);
        }

        private void LayoutMessage()
        {
            int buttonSpace = messageAction.Visible ? messageAction.Height + 16 : 0;
            message.Bounds = new Rectangle(30, 20, Math.Max(10, messagePanel.Width - 60), Math.Max(10, messagePanel.Height / 2 + 20 - buttonSpace / 2));
            message.TextAlign = messageAction.Visible ? ContentAlignment.BottomCenter : ContentAlignment.MiddleCenter;
            if (!messageAction.Visible) message.Height = Math.Max(10, messagePanel.Height - 40);
            messageAction.Location = new Point((messagePanel.Width - messageAction.Width) / 2, message.Bottom + 16);
        }

        protected override bool ProcessCmdKey(ref Message msg, Keys keyData)
        {
            if (announcement != null)
            {
                if (keyData == Keys.Escape) { CloseAnnouncement(); return true; }
                return base.ProcessCmdKey(ref msg, keyData);
            }
            // Player shortcuts, except while typing the license key or a question.
            if (!activation.Focused && !updateRequired && !about.ContainsFocus && !questions.ContainsFocus)
            {
                switch (keyData)
                {
                    case Keys.Space: if (player != null) { var _ = TogglePlay(); return true; } break;
                    case Keys.Left: if (player != null) { Skip(-10); return true; } break;
                    case Keys.Right: if (player != null) { Skip(10); return true; } break;
                    case Keys.F: ToggleFullscreen(); return true;
                    case Keys.M: SetMuted(!muted); return true;
                    case Keys.Escape: if (full) { ToggleFullscreen(); return true; } break;
                }
            }
            return base.ProcessCmdKey(ref msg, keyData);
        }

        private async Task TogglePlay()
        {
            if (lesson == null) return;
            if (player == null) { await OpenLesson(lesson); return; }
            if (!CheckProtection()) return;
            if (player.Flag("eof-reached"))
            {
                if (markPositions.Count > 1)
                    watermarkStart = (watermarkStart + 1 + watermarkRandom.Next(markPositions.Count - 1)) % markPositions.Count;
                player.Run("seek", "0", "absolute");
                player.Run("set", "pause", "no");
            }
            else player.Run("cycle", "pause");
        }

        private void Skip(int seconds)
        {
            if (player == null || !hasMedia || !CheckProtection()) return;
            player.Run("seek", seconds.ToString(CultureInfo.InvariantCulture), "relative+exact");
        }

        private void SetMuted(bool value)
        {
            muted = value;
            mute.Icon = muted ? Glyph.Mute : Glyph.Volume;
            mute.AccessibleName = muted ? "وصل صدا" : "قطع صدا";
            mute.Invalidate();
            ApplyAudio();
        }

        private void ApplyAudio()
        {
            if (player == null) return;
            player.Run("set", "mute", muted ? "yes" : "no");
            player.Run("set", "volume", ((int) volume.Value).ToString(CultureInfo.InvariantCulture));
        }

        private void ApplySpeed()
        {
            double rate = Speeds[speedIndex];
            speed.Text = rate.ToString("0.##", CultureInfo.InvariantCulture) + "×";
            if (player != null) player.Run("set", "speed", rate.ToString(CultureInfo.InvariantCulture));
        }

        private void SetPlayerButtons(bool enabled)
        {
            foreach (var button in new Control[] { back, forward, seek }) button.Enabled = enabled;
            play.Enabled = lesson != null;
        }

        private async Task RefreshCatalog()
        {
            if (service == null || shuttingDown || updateRequired) return;
            catalogStatus.Text = "در حال دریافت دوره‌ها…";
            try
            {
                var response = await service.Catalog(CancellationToken.None);
                if (shuttingDown || updateRequired) return;
                bool offline = PlayerService.Yes(response, "offline_catalog");
                var news = offline ? null : PlayerService.Part(response, "announcements");
                announced = PlayerService.List(news, "bar").ToList();
                catalog.Show(response, announced, service);
                if (lesson != null && !IsMini(lesson)) lesson = catalog.Find(lesson) ?? lesson;
                if (shown != null && !IsMini(shown)) { shown = catalog.Find(shown) ?? shown; LayoutAbout(); }
                catalog.Mark(lesson);
                catalogStatus.Text = offline
                    ? "آفلاین · فقط فایل‌های ذخیره‌شده با مجوز معتبر"
                    : catalog.LessonCount == 0 ? "کلید لایسنس را وارد کن." : "برای دیدن هر قسمت رویش کلیک کن.";
                var window = PlayerService.Part(news, "window");
                if (window != null) Announce(window, response);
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
            CloseAnnouncement();
            if (chat != null) chat.Close();
            StopPlayback();
            if (full) ToggleFullscreen();
            root.Visible = false;
            var screen = new UpdateScreen(failure);
            Controls.Add(screen);
            screen.BringToFront();
            return true;
        }

        private async Task ActivateLicense()
        {
            if (service == null || updateRequired || !submit.Enabled || activation.Text.Trim().Length == 0) return;
            submit.Enabled = false;
            catalogStatus.Text = "در حال فعال‌سازی…";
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

        private async Task OpenNode(Dictionary<string, object> item)
        {
            if (item == null) return;
            if (PlayerService.Text(item, "allowed") != "True")
            {
                StopPlayback();
                lesson = null;
                catalog.Mark(null);
                ShowLesson(item);
                SetPlayerButtons(false);
                // The publisher's own message for locked lessons, written in the course settings.
                string contact = PlayerService.Text(item, "course_contact");
                string reason = DescriptionView.Plain(PlayerService.Text(item, "description"));
                string free = PlayerService.Text(Course(item), "mini");
                string words = (reason.Length == 0 ? "" : reason + "\n\n") + (contact.Length == 0 ? "این قسمت برای کلید تو باز نیست." : contact);
                if (free.Length == 0) ShowMessage(words, false);
                else ShowMessage(words, false, "تماشای رایگان مینی‌دوره", () => { var _ = OpenMini(free); });
                return;
            }
            await OpenLesson(item);
        }

        private void ShowLesson(Dictionary<string, object> item)
        {
            shown = item;
            eyebrow.Text = item == null ? "ویدرو" : PlayerService.Text(item, "course_title");
            heading.Text = item == null ? "یک قسمت را انتخاب کن" : PlayerService.Text(item, "title");
            supportText = item == null ? "" : PlayerService.Text(item, "course_support").Trim();
            support.Text = "پشتیبانی دوره\n" + Isolated(supportText);
            support.Visible = supportText.Length > 0;
            string description = item == null || PlayerService.Text(item, "allowed") != "True" ? "" : PlayerService.Text(item, "description").Trim();
            if (description != aboutText)
            {
                aboutText = description;
                about.ShowText(aboutText);
            }
            long asked = HasQuestions ? PlayerService.Number(item, "id") : 0;
            if (asked != questionLesson)
            {
                questionLesson = asked;
                questionsOpen = false;
                questionCount = 0;
                if (asked > 0) questions.Open(service, asked); else questions.Close();
            }
            LayoutAbout();
        }

        private static bool IsMini(Dictionary<string, object> item) { return PlayerService.Text(item, "mini_token").Length > 0; }
        private static Dictionary<string, object> Course(Dictionary<string, object> item) { return PlayerService.Part(item, "course"); }

        private bool HasQuestions
        {
            get { return shown != null && PlayerService.Yes(shown, "allowed") && PlayerService.Yes(shown, "questions") && !IsMini(shown); }
        }

        private int InfoHeight { get { return HasActions ? 140 : 96; } }
        private bool HasActions { get { return aboutText.Length > 0 || HasQuestions || Messages != null; } }
        private Dictionary<string, object> Messages { get { return shown == null ? null : PlayerService.Part(Course(shown), "messages"); } }

        // The video gives up part of its height to the description only while the panel is open.
        private void LayoutAbout()
        {
            if (mainGrid == null) return;
            bool has = aboutText.Length > 0;
            bool asking = HasQuestions && questionsOpen;
            bool reading = has && aboutOpen && !asking;
            bool show = (asking || reading) && !full;
            aboutToggle.Text = reading ? "بستن توضیحات" : "توضیحات";
            aboutToggle.AccessibleName = reading ? "بستن توضیحات قسمت" : "نمایش توضیحات قسمت";
            questionsToggle.Text = asking ? "بستن سؤال‌ها" : questionCount > 0 ? "سؤال‌های شما (" + Theme.Fa(questionCount) + ")" : "سؤال‌های شما";
            questionsToggle.Fresh = HasQuestions && PlayerService.Yes(shown, "fresh");
            var messages = Messages;
            bool closed = messages != null && !PlayerService.Yes(messages, "on");
            messageTeacher.Text = closed ? "پیام‌های شما و مدرس" : "ارسال پیام به مدرس";
            messageTeacher.Fill = closed ? Theme.Navy50 : Theme.Orange;
            messageTeacher.HoverFill = closed ? Theme.Line : Theme.Orange600;
            messageTeacher.Ink = closed ? Theme.Navy : Color.White;
            messageTeacher.Fresh = PlayerService.Yes(messages, "fresh");
            aboutToggle.Visible = has;
            questionsToggle.Visible = HasQuestions;
            messageTeacher.Visible = messages != null;
            FitActions();
            actions.Visible = HasActions;
            mainGrid.SuspendLayout();
            // Asking needs more room than reading a note.
            int share = asking ? 48 : 36;
            mainGrid.RowStyles[0].Height = show ? 100 - share : 100;
            mainGrid.RowStyles[1].Height = full ? 0 : InfoHeight;
            mainGrid.RowStyles[2].SizeType = show ? SizeType.Percent : SizeType.Absolute;
            mainGrid.RowStyles[2].Height = show ? share : 0;
            panelHeading.Text = asking ? "سؤالتان دربارهٔ این قسمت" : "توضیحات این قسمت";
            about.Visible = !asking;
            questions.Visible = asking;
            aboutCard.Visible = show;
            mainGrid.ResumeLayout();
            RoundVideo();
            if (asking && show) questions.MarkSeen();
        }

        // The buttons under the title: with their tags when there is room, otherwise tighter and with a dot.
        private void FitActions()
        {
            var buttons = new[] { aboutToggle, questionsToggle, messageTeacher };
            var needed = new[] { aboutText.Length > 0, HasQuestions, Messages != null };
            foreach (bool compact in new[] { false, true })
            {
                int width = 0;
                for (int i = 0; i < buttons.Length; i++)
                {
                    buttons[i].Compact = compact;
                    buttons[i].Fit();
                    if (needed[i]) width += buttons[i].Width + buttons[i].Margin.Horizontal;
                }
                if (width <= actions.ClientSize.Width) break;
            }
            foreach (var button in buttons) button.Invalidate();
        }

        // ---------- Announcements, mini courses and messages ----------

        /// <summary>A failure as text for the viewer, or null when the update screen has taken over.</summary>
        private string Problem(Exception error)
        {
            return shuttingDown || RequireUpdate(error) ? null : ErrorText(error);
        }

        /// <summary>The window of a new course, only while nothing plays. The site is told at once, so it never opens a second time.</summary>
        private void Announce(Dictionary<string, object> item, Dictionary<string, object> response)
        {
            if (lesson != null || mini.Visible || full || announcement != null || chat != null || WindowState == FormWindowState.Minimized) return;
            var _ = service.Announcement(PlayerService.Number(item, "course"), false);
            Image backdrop = null;
            try
            {
                backdrop = new Bitmap(ClientSize.Width, ClientSize.Height);
                root.DrawToBitmap((Bitmap) backdrop, new Rectangle(Point.Empty, ClientSize));
            }
            catch (Exception) { }
            announcement = new AnnouncementView(service, item, backdrop, watch =>
            {
                CloseAnnouncement();
                // From now on it stays in the list above the courses.
                announced.Insert(0, item);
                if (announced.Count > 3) announced.RemoveRange(3, announced.Count - 3);
                catalog.Show(response, announced, service);
                catalog.Mark(lesson);
                if (watch) OpenAnnounced(item);
            });
            Controls.Add(announcement);
            announcement.BringToFront();
            announcement.LayoutCard();
            root.Enabled = false;
            announcement.Focus();
        }

        private void CloseAnnouncement()
        {
            if (announcement == null) return;
            var view = announcement;
            announcement = null;
            root.Enabled = true;
            Controls.Remove(view);
            // Its own button may still be handling the click.
            BeginInvoke(new Action(view.Dispose));
        }

        private void OpenAnnounced(Dictionary<string, object> item)
        {
            var told = service.Announcement(PlayerService.Number(item, "course"), true);
            var _ = OpenMini(PlayerService.Text(item, "token"));
        }

        /// <summary>Shows a free mini course in place of the course list, and opens its first lesson.</summary>
        private async Task OpenMini(string token)
        {
            if (service == null || updateRequired) return;
            int request = ++miniRequest;
            StopPlayback();
            lesson = null;
            catalog.Mark(null);
            ShowLesson(null);
            SetPlayerButtons(false);
            ShowMessage("در حال دریافت مینی‌دوره…", false);
            mini.Say("در حال دریافت مینی‌دوره…", false, null);
            courseList.Visible = false;
            mini.Visible = true;
            try
            {
                var found = await service.Mini(token);
                if (request != miniRequest || shuttingDown || updateRequired) return;
                var first = mini.Show(service, found);
                if (first != null) await OpenLesson(first);
                else ShowMessage("این مینی‌دوره هنوز قسمتی ندارد.", false);
            }
            catch (Exception error)
            {
                if (request != miniRequest) return;
                string reason = Problem(error);
                if (reason == null) return;
                mini.Say(reason, true, () => { var _ = OpenMini(token); });
                ShowMessage(reason, true);
            }
        }

        private void LeaveMini()
        {
            miniRequest++;
            StopPlayback();
            lesson = null;
            ShowLesson(null);
            SetPlayerButtons(false);
            ShowMessage("یک قسمت را از فهرست دوره‌ها انتخاب کن.", false);
            mini.Visible = false;
            courseList.Visible = true;
        }

        private void OpenChat(Dictionary<string, object> course)
        {
            var messages = PlayerService.Part(course, "messages");
            if (messages == null || service == null || updateRequired) return;
            long id = PlayerService.Number(course, "id");
            if (chat != null && chatCourse == id) { chat.Activate(); return; }
            if (chat != null) chat.Close();
            var window = new ChatForm(service, id, PlayerService.Text(course, "title"), PlayerService.Yes(messages, "on"), Problem, () =>
            {
                messages["fresh"] = false;
                // The list may have been refreshed since the window opened.
                if (shown != null && PlayerService.Number(Course(shown), "id") == id && Messages != null) Messages["fresh"] = false;
                catalog.ShowFresh();
                LayoutAbout();
            }) { Icon = Icon };
            chat = window;
            chatCourse = id;
            window.FormClosed += (sender, args) => { if (chat == window) chat = null; };
            var area = Screen.FromControl(this).WorkingArea;
            window.Location = new Point(Math.Max(area.X, Math.Min(area.Right - window.Width, Left + (Width - window.Width) / 2)),
                Math.Max(area.Y, Math.Min(area.Bottom - window.Height, Top + (Height - window.Height) / 2)));
            window.Show(this);
        }

        private void OpenLink(string address)
        {
            Uri link;
            if (Uri.TryCreate(address, UriKind.Absolute, out link) && (link.Scheme == Uri.UriSchemeHttps || link.Scheme == Uri.UriSchemeHttp))
                OpenBrowser(link.AbsoluteUri);
        }

        // Keeps "@id", phone numbers and links in their own left-to-right order inside the Persian label.
        private static string Isolated(string value)
        {
            return Regex.IsMatch(value, "[\u0600-\u06FF]") ? value : "\u200E" + value + "\u200E";
        }

        private void UseSupport()
        {
            Uri link;
            if (Uri.TryCreate(supportText, UriKind.Absolute, out link) && (link.Scheme == Uri.UriSchemeHttps || link.Scheme == Uri.UriSchemeHttp))
            {
                OpenBrowser(link.AbsoluteUri);
                return;
            }
            try
            {
                Clipboard.SetText(supportText);
                support.Text = "پشتیبانی دوره\nکپی شد ✓";
                var timer = new System.Windows.Forms.Timer { Interval = 1500 };
                timer.Tick += (sender, args) => { timer.Dispose(); support.Text = "پشتیبانی دوره\n" + Isolated(supportText); };
                timer.Start();
            }
            catch (Exception) { }
        }

        private async Task OpenLesson(Dictionary<string, object> item)
        {
            if (updateRequired) return;
            StopPlayback();
            lesson = item;
            catalog.Mark(IsMini(item) ? null : item);
            mini.Mark(item);
            ShowLesson(item);
            SetPlayerButtons(false);
            ShowMessage("در حال دریافت قسمت…", false);
            var current = new CancellationTokenSource();
            playback = current;
            var cancellation = current.Token;
            HlsRelay newRelay = null;
            string stage = "دریافت اطلاعات جلسه";
            try
            {
                long id = long.Parse(PlayerService.Text(item, "id"), CultureInfo.InvariantCulture);
                string token = PlayerService.Text(item, "mini_token");
                var response = await service.Lesson(id, token, cancellation, true);
                if (playback != current || shuttingDown) return;
                string kind = PlayerService.Text(response, "kind");
                if (kind == "text")
                {
                    ShowTextLesson(PlayerService.Text(response, "body"));
                    return;
                }
                if (kind == "exam")
                {
                    messagePanel.Hide();
                    examView.Open(service, id, response);
                    return;
                }
                if (kind == "link")
                {
                    Uri url;
                    if (Uri.TryCreate(PlayerService.Text(response, "url"), UriKind.Absolute, out url) &&
                        (url.Scheme == Uri.UriSchemeHttps || url.Scheme == Uri.UriSchemeHttp))
                        ShowMessage("این قسمت در یک صفحهٔ دیگر است و در مرورگر باز می‌شود.", false, "باز کردن لینک", () => OpenBrowser(url.AbsoluteUri));
                    else ShowMessage("لینک این قسمت معتبر نیست.", true);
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
                        "ویدئو هنوز در حال آماده‌سازی است. چند دقیقهٔ دیگر دوباره امتحان کن." : "آماده‌سازی این ویدئو ناموفق بود.");
                    stage = "اتصال به سرور ویدئو";
                    newRelay = await HlsRelay.Start(service, id, token, response, cancellation);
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
                ApplyAudio();
                ApplySpeed();
                if (!player.Run("loadfile", source, "replace")) throw new IOException("موتور پخش نتوانست فایل را باز کند.");
                // Watching a mini course needs no license, so it has no watch time either.
                lessonId = token.Length > 0 ? 0 : id;
                startedAt = DateTime.UtcNow;
                play.Enabled = true;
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
            shownMark = null;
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
            ShowMessage(reason, true, "باز کردن مدیر وظایف", () =>
            {
                try { Process.Start(Path.Combine(Environment.SystemDirectory, "Taskmgr.exe")); }
                catch (Exception) { }
            });
            return false;
        }

        private void MonitorPlayback()
        {
            if (player == null) return;
            if (relay != null && relay.Expired)
            {
                StopPlayback();
                ShowMessage("مهلت آفلاین تمام شده است. یک بار با اینترنت پخش کن.", true);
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
                messagePanel.Visible = false;
                playerSurface.BringToFront();
                SetPlayerButtons(true);
            }
            seek.Maximum = Math.Max(1, duration);
            if (!seek.Dragging) seek.Value = Math.Min(seek.Maximum, position);
            timing.Text = FormatTime(position) + " / " + FormatTime(duration);
            bool paused = player.Flag("pause") || player.Flag("eof-reached");
            if (play.Icon != (paused ? Glyph.Play : Glyph.Pause))
            {
                play.Icon = paused ? Glyph.Play : Glyph.Pause;
                play.AccessibleName = paused ? "پخش" : "مکث";
                play.Invalidate();
            }
            CountWatchTime(!paused);
            if (marks != null && marks.Count > 0) ShowWatermark((int)(position / markInterval));
        }

        private void CountWatchTime(bool playing)
        {
            if (!playing)
            {
                lastTick = null;
                SendWatchTime();
                return;
            }
            var now = DateTime.UtcNow;
            if (lastTick.HasValue) watched += Math.Min(2, (now - lastTick.Value).TotalSeconds);
            lastTick = now;
            if (!pingStarted)
            {
                pingStarted = true;
                if (service != null && lessonId != 0) { var _ = service.Ping(lessonId, 0, true); }
            }
            if (watched >= 60) SendWatchTime();
        }

        private void SendWatchTime()
        {
            int seconds = (int) watched;
            if (seconds <= 0 || service == null || lessonId == 0) return;
            watched -= seconds;
            var _ = service.Ping(lessonId, Math.Min(65, seconds), false);
        }

        private void ShowWatermark(int index)
        {
            int mark = index % marks.Count;
            string data = VideoWatermark.Build(marks[mark], mark < markStyles.Count ? markStyles[mark] : null,
                markPositions[(watermarkStart + index) % markPositions.Count], index, markMargin,
                playerSurface.ClientSize.Width, playerSurface.ClientSize.Height);
            if (data == shownMark) return;
            shownMark = data;
            if (data == null) player.Run("osd-overlay", VideoWatermark.Overlay.ToString(), "none", "");
            else player.Run("osd-overlay", VideoWatermark.Overlay.ToString(), "ass-events", data,
                playerSurface.ClientSize.Width.ToString(), playerSurface.ClientSize.Height.ToString());
        }

        private void ToggleFullscreen()
        {
            if (updateRequired && !full) return;
            full = !full;
            SuspendLayout();
            header.Visible = !full;
            root.RowStyles[0].Height = full ? 0 : 64;
            sidebar.Visible = !full;
            body.ColumnStyles[0].Width = full ? 0 : 340;
            body.Padding = full ? Padding.Empty : new Padding(12);
            info.Visible = !full;
            LayoutAbout();
            FormBorderStyle = full ? FormBorderStyle.None : FormBorderStyle.Sizable;
            WindowState = full ? FormWindowState.Maximized : FormWindowState.Normal;
            ResumeLayout();
            RoundVideo();
            fullscreen.Icon = full ? Glyph.Shrink : Glyph.Expand;
            fullscreen.AccessibleName = full ? "خروج از تمام‌صفحه" : "تمام‌صفحه";
            fullscreen.Invalidate();
            if (recordingAllowed) guard.AllowRecording(Handle);
            else guard.Protect(Handle);
            if (player != null) CheckProtection();
        }

        private void StopPlayback()
        {
            lastTick = null;
            SendWatchTime();
            watched = 0;
            pingStarted = false;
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
            lessonId = 0;
            shownMark = null;
            SetPlayerButtons(false);
            seek.Value = 0;
            timing.Text = "0:00 / 0:00";
            play.Icon = Glyph.Play;
            play.Invalidate();
        }

        private void ShowMessage(string value, bool blocked, string action = null, Action onAction = null)
        {
            readingPanel.Hide();
            examView.Close();
            message.Text = value;
            message.ForeColor = blocked ? ColorTranslator.FromHtml("#ffc9b0") : Color.FromArgb(205, 212, 240);
            messageClick = onAction;
            messageAction.Text = action ?? "";
            messageAction.Visible = action != null;
            messagePanel.Visible = true;
            messagePanel.BringToFront();
            LayoutMessage();
        }

        private void ShowTextLesson(string html)
        {
            lessonReading.Text = ReadLessonLines(html);
            lessonReading.SelectAll();
            lessonReading.SelectionAlignment = HorizontalAlignment.Right;
            lessonReading.Select(0, 0);
            examView.Close();
            messagePanel.Hide();
            readingPanel.Show();
            readingPanel.BringToFront();
            lessonReading.ScrollToCaret();
        }

        private void OpenBrowser(string address)
        {
            try { Process.Start(new ProcessStartInfo(address) { UseShellExecute = true }); }
            catch (Exception) { ShowMessage("باز کردن مرورگر ممکن نشد:\n" + address, true); }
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
