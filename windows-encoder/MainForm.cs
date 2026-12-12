using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.Globalization;
using System.IO;
using System.Threading;
using System.Threading.Tasks;
using System.Windows.Forms;
using Videro.Windows;

[assembly: System.Reflection.AssemblyTitle("Videro Optimizer")]
[assembly: System.Reflection.AssemblyProduct("Videro Optimizer")]

namespace VideroOptimizer
{
    internal sealed class MainForm : Form
    {
        private readonly ListView queue = new ListView();
        private readonly ComboBox quality = new ComboBox();
        private readonly ComboBox height = new ComboBox();
        private readonly ComboBox frameRate = new ComboBox();
        private readonly Label videoInfo = new Label();
        private readonly Label audioInfo = new Label();
        private readonly CheckBox preview = new CheckBox();
        private readonly CheckBox mono = new CheckBox();
        private readonly Label output = new Label();
        private readonly Label status = new Label();
        private readonly Slider progress = new Slider { Interactive = false, Track = Theme.Line, Maximum = 100 };
        private readonly FlatButton add = FlatButton.Primary("افزودن ویدئو");
        private readonly FlatButton remove = FlatButton.Quiet("برداشتن از صف");
        private readonly FlatButton choose = FlatButton.Quiet("پوشهٔ خروجی");
        private readonly FlatButton start = FlatButton.Primary("شروع بهینه‌سازی");
        private readonly FlatButton cancel = FlatButton.Quiet("لغو");
        private string folder;
        private CancellationTokenSource active;
        private CancellationTokenSource scanning;

        [STAThread]
        private static void Main(string[] args)
        {
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new MainForm());
        }

        private MainForm()
        {
            Text = "بهینه‌ساز ویدرو";
            Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
            Font = Theme.Font(9.5f);
            BackColor = Theme.Background;
            ForeColor = Theme.Text;
            StartPosition = FormStartPosition.CenterScreen;
            RightToLeft = RightToLeft.Yes;
            RightToLeftLayout = false;
            AutoScaleMode = AutoScaleMode.Dpi;
            MinimumSize = new Size(780, 640);
            ClientSize = new Size(920, 700);

            var root = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 1, RowCount = 2, Margin = Padding.Empty };
            root.RowStyles.Add(new RowStyle(SizeType.Absolute, 64));
            root.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            Controls.Add(root);
            root.Controls.Add(Header(), 0, 0);

            var body = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 1, RowCount = 3, Padding = new Padding(14), RightToLeft = RightToLeft.Yes };
            body.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            body.RowStyles.Add(new RowStyle(SizeType.Absolute, 168));
            body.RowStyles.Add(new RowStyle(SizeType.Absolute, 62));
            root.Controls.Add(body, 0, 1);

            // The queue of videos, with the selected file's details under it.
            var queueCard = new Card { Dock = DockStyle.Fill, Padding = new Padding(18, 12, 18, 12), Margin = new Padding(0, 0, 0, 12) };
            var queueGrid = Grid(3);
            queueGrid.RowStyles.Add(new RowStyle(SizeType.Absolute, 50));
            queueGrid.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            queueGrid.RowStyles.Add(new RowStyle(SizeType.Absolute, 62));
            var queueHead = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 3, RowCount = 1, BackColor = Theme.Surface, RightToLeft = RightToLeft.Yes, Margin = Padding.Empty };
            queueHead.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            queueHead.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 140));
            queueHead.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 140));
            queueHead.Controls.Add(Title("ویدئوهای صف"), 0, 0);
            Place(remove, queueHead, 1);
            Place(add, queueHead, 2);
            add.Click += async (sender, args) => await AddVideos();
            remove.Click += (sender, args) => RemoveSelected();
            queueGrid.Controls.Add(queueHead, 0, 0);

            queue.Dock = DockStyle.Fill;
            queue.View = View.Details;
            queue.FullRowSelect = true;
            queue.BorderStyle = BorderStyle.None;
            queue.BackColor = Theme.Surface;
            queue.ForeColor = Theme.Text;
            queue.Font = Theme.Font(9.5f);
            queue.HeaderStyle = ColumnHeaderStyle.Nonclickable;
            queue.RightToLeftLayout = true;
            queue.Columns.Add("فایل ورودی", 300);
            queue.Columns.Add("حجم اولیه", 95);
            queue.Columns.Add("وضعیت و حجم خروجی", 320);
            queue.Resize += (sender, args) => queue.Columns[0].Width = Math.Max(160, queue.ClientSize.Width - 435);
            queue.DoubleClick += (sender, args) => RevealOutput();
            queue.SelectedIndexChanged += (sender, args) => ShowMediaInfo();
            queueGrid.Controls.Add(queue, 0, 1);

            var metadata = new TableLayoutPanel { Dock = DockStyle.Fill, RowCount = 2, ColumnCount = 2, BackColor = Theme.Background,
                Padding = new Padding(10, 4, 10, 4), Margin = new Padding(0, 8, 0, 0), RightToLeft = RightToLeft.Yes };
            metadata.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 104));
            metadata.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            metadata.RowStyles.Add(new RowStyle(SizeType.Percent, 50));
            metadata.RowStyles.Add(new RowStyle(SizeType.Percent, 50));
            // In a right-to-left window Windows mirrors label alignment: MiddleLeft puts the text on the right.
            metadata.Controls.Add(new Label { Text = "تصویر ورودی", Dock = DockStyle.Fill, ForeColor = Theme.Muted, TextAlign = ContentAlignment.MiddleLeft }, 0, 0);
            metadata.Controls.Add(new Label { Text = "صدای ورودی", Dock = DockStyle.Fill, ForeColor = Theme.Muted, TextAlign = ContentAlignment.MiddleLeft }, 0, 1);
            foreach (var label in new[] { videoInfo, audioInfo })
            {
                label.Dock = DockStyle.Fill;
                label.AutoEllipsis = true;
                label.TextAlign = ContentAlignment.MiddleLeft;
                label.ForeColor = Theme.Text;
                label.Font = Theme.Font(9);
            }
            metadata.Controls.Add(videoInfo, 1, 0);
            metadata.Controls.Add(audioInfo, 1, 1);
            queueGrid.Controls.Add(metadata, 0, 2);
            queueCard.Controls.Add(queueGrid);
            body.Controls.Add(queueCard, 0, 0);
            ShowMediaInfo();

            // Output settings.
            var settingsCard = new Card { Dock = DockStyle.Fill, Padding = new Padding(18, 10, 18, 10), Margin = new Padding(0, 0, 0, 12) };
            var settingsGrid = Grid(3);
            settingsGrid.RowStyles.Add(new RowStyle(SizeType.Absolute, 36));
            settingsGrid.RowStyles.Add(new RowStyle(SizeType.Absolute, 48));
            settingsGrid.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            settingsGrid.Controls.Add(Title("تنظیمات خروجی"), 0, 0);
            SetupCombo(quality, new[] { "کیفیت بالاتر", "متعادل", "حجم کمتر" }, 1);
            SetupCombo(height, new[] { "اندازهٔ اصلی", "حداکثر 1080p", "حداکثر 720p", "حداکثر 480p" }, 2);
            SetupCombo(frameRate, new[] { "بدون تغییر", "10", "12", "15", "20", "23.976", "24", "25", "29.97", "30", "50", "59.94", "60" }, 0);
            preview.Text = "فقط ۶۰ ثانیهٔ اول";
            mono.Text = "صدای مونو";
            foreach (var check in new[] { mono, preview })
            {
                check.AutoSize = true;
                check.ForeColor = Theme.Text;
                check.BackColor = Theme.Surface;
                check.Margin = new Padding(14, 9, 4, 0);
            }
            settingsGrid.Controls.Add(Row(Caption("کیفیت"), quality, Caption("وضوح"), height,
                Caption("فریم‌ریت"), frameRate, mono, preview), 0, 1);
            choose.Click += (sender, args) =>
            {
                using (var dialog = new FolderBrowserDialog())
                {
                    if (folder != null) dialog.SelectedPath = folder;
                    if (dialog.ShowDialog(this) == DialogResult.OK) SetFolder(dialog.SelectedPath);
                }
            };
            output.Text = "پس از انتخاب ویدئو، پوشهٔ همان ویدئو برای خروجی پیشنهاد می‌شود.";
            output.Dock = DockStyle.Fill;
            output.AutoEllipsis = true;
            output.TextAlign = ContentAlignment.MiddleLeft;
            output.ForeColor = Theme.Muted;
            output.BackColor = Theme.Surface;
            var destination = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 2, RowCount = 1, BackColor = Theme.Surface, RightToLeft = RightToLeft.Yes, Margin = Padding.Empty };
            destination.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 140));
            destination.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            Place(choose, destination, 0);
            destination.Controls.Add(output, 1, 0);
            settingsGrid.Controls.Add(destination, 0, 2);
            settingsCard.Controls.Add(settingsGrid);
            body.Controls.Add(settingsCard, 0, 1);

            // Start, cancel and progress.
            var footer = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 4, RowCount = 1, RightToLeft = RightToLeft.Yes, Margin = Padding.Empty };
            footer.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 190));
            footer.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 100));
            footer.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            footer.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute, 260));
            start.Font = Theme.Font(10.5f, FontStyle.Bold);
            Place(start, footer, 0, 46);
            Place(cancel, footer, 1, 46);
            cancel.Enabled = false;
            start.Click += async (sender, args) => await RunQueue();
            cancel.Click += (sender, args) => { cancel.Enabled = false; active.Cancel(); };
            status.Dock = DockStyle.Fill;
            status.ForeColor = Theme.Muted;
            status.TextAlign = ContentAlignment.MiddleLeft;
            status.Padding = new Padding(0, 0, 12, 0);
            footer.Controls.Add(status, 2, 0);
            progress.Dock = DockStyle.Fill;
            progress.Margin = new Padding(0, 14, 0, 14);
            footer.Controls.Add(progress, 3, 0);
            body.Controls.Add(footer, 0, 2);

            FormClosing += (sender, args) =>
            {
                if (scanning != null) scanning.Cancel();
                if (active == null) return;
                args.Cancel = true;
                active.Cancel();
            };
        }

        private Control Header()
        {
            var header = new Panel { Dock = DockStyle.Fill, BackColor = Theme.Surface, Padding = new Padding(20, 0, 20, 1), Margin = Padding.Empty };
            header.Paint += (sender, args) => { using (var pen = new Pen(Theme.Line)) args.Graphics.DrawLine(pen, 0, header.Height - 1, header.Width, header.Height - 1); };
            var logoBox = new Panel { Dock = DockStyle.Right, Width = 112, Padding = new Padding(0, 15, 0, 15) };
            logoBox.Controls.Add(new PictureBox { Image = Theme.Logo(false), SizeMode = PictureBoxSizeMode.Zoom, Dock = DockStyle.Fill });
            var name = new Label { Text = "بهینه‌ساز ویدئو", Dock = DockStyle.Right, AutoSize = false, Width = 170, Font = Theme.Font(12, FontStyle.Bold),
                ForeColor = Theme.Navy, TextAlign = ContentAlignment.MiddleLeft, Padding = new Padding(0, 0, 14, 0) };
            var hint = new Label { Text = "ویدئوها را برای آپلود در ویدرو آماده و سبک می‌کند", Dock = DockStyle.Fill, ForeColor = Theme.Faint,
                Font = Theme.Font(9), TextAlign = ContentAlignment.MiddleLeft };
            header.Controls.Add(hint);
            header.Controls.Add(name);
            header.Controls.Add(logoBox);
            return header;
        }

        private static TableLayoutPanel Grid(int rows)
        {
            return new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 1, RowCount = rows, BackColor = Theme.Surface,
                RightToLeft = RightToLeft.Yes, Margin = Padding.Empty };
        }

        private static void Place(FlatButton button, TableLayoutPanel table, int column, int height = 40)
        {
            button.Dock = DockStyle.None;
            button.Anchor = AnchorStyles.Left | AnchorStyles.Right;
            button.Height = height;
            button.Margin = new Padding(6, 0, 0, 0);
            table.Controls.Add(button, column, 0);
        }

        private static Label Title(string text)
        {
            return new Label { Text = text, Dock = DockStyle.Fill, Font = Theme.Font(11.5f, FontStyle.Bold), ForeColor = Theme.Navy,
                TextAlign = ContentAlignment.MiddleLeft, BackColor = Theme.Surface };
        }

        private Control Row(params Control[] controls)
        {
            var panel = new FlowLayoutPanel { Dock = DockStyle.Fill, WrapContents = false, Padding = new Padding(0, 2, 0, 0),
                BackColor = Theme.Surface, Margin = Padding.Empty };
            panel.Controls.AddRange(controls);
            return panel;
        }

        private Label Caption(string text)
        {
            return new Label { Text = text, AutoSize = true, ForeColor = Theme.Muted, BackColor = Color.Transparent, Margin = new Padding(4, 10, 6, 3) };
        }

        private void SetupCombo(ComboBox combo, string[] choices, int selected)
        {
            combo.DropDownStyle = ComboBoxStyle.DropDownList;
            combo.FlatStyle = FlatStyle.Flat;
            combo.Width = 128;
            combo.Margin = new Padding(4, 5, 4, 0);
            combo.Items.AddRange(choices);
            combo.SelectedIndex = selected;
            combo.BackColor = Theme.Background;
            combo.ForeColor = Theme.Text;
        }

        private void SetProgress(int value)
        {
            progress.Value = Math.Max(0, Math.Min(100, value));
        }
        private async Task AddVideos()
        {
            var added = new List<ListViewItem>();
            using (var picker = new OpenFileDialog())
            {
                picker.Multiselect = true;
                picker.Filter = "Video|*.mp4;*.mov;*.mkv;*.webm;*.avi;*.m4v;*.wmv;*.mts|All files|*.*";
                if (picker.ShowDialog(this) != DialogResult.OK) return;
                var existing = new HashSet<string>(StringComparer.OrdinalIgnoreCase);
                foreach (ListViewItem item in queue.Items) existing.Add(((Job)item.Tag).Source);
                foreach (var path in picker.FileNames)
                {
                    if (!existing.Add(path)) continue;
                    try
                    {
                        var job = new Job { Source = path, Bytes = new FileInfo(path).Length };
                        var item = new ListViewItem(new[] { Path.GetFileName(path), SizeOf(job.Bytes), "در صف" }) { Tag = job };
                        queue.Items.Add(item);
                        added.Add(item);
                        if (folder == null) SetFolder(Path.GetDirectoryName(path));
                    }
                    catch (IOException error) { MessageBox.Show(this, error.Message, Text); }
                    catch (UnauthorizedAccessException error) { MessageBox.Show(this, error.Message, Text); }
                }
            }
            if (added.Count == 0) return;
            if (queue.SelectedItems.Count == 0) added[0].Selected = true;
            var encoder = Encoder.Find();
            if (encoder == null)
            {
                foreach (var item in added) ((Job)item.Tag).InfoError = "برای خواندن مشخصات، FFprobe و FFmpeg را کنار برنامه قرار دهید.";
                ShowMediaInfo();
                return;
            }
            scanning = new CancellationTokenSource();
            add.Enabled = remove.Enabled = start.Enabled = false;
            ShowMediaInfo();
            try
            {
                foreach (var item in added)
                {
                    if (scanning.IsCancellationRequested) break;
                    var job = (Job)item.Tag;
                    try { job.Info = await encoder.Inspect(job.Source, scanning.Token); }
                    catch (OperationCanceledException) { break; }
                    catch (Exception error) { job.InfoError = error.Message; }
                    if (!IsDisposed && item.Selected) ShowMediaInfo();
                }
            }
            finally
            {
                scanning.Dispose();
                scanning = null;
                if (!IsDisposed) add.Enabled = remove.Enabled = start.Enabled = true;
            }
        }

        private void ShowMediaInfo()
        {
            var job = queue.SelectedItems.Count == 1 ? (Job)queue.SelectedItems[0].Tag : null;
            videoInfo.RightToLeft = audioInfo.RightToLeft = job != null && job.Info != null
                ? RightToLeft.No : RightToLeft.Yes;
            videoInfo.Text = job == null ? "یک ویدئو از صف انتخاب کنید." :
                (job.Info == null ? (job.InfoError ?? "در حال خواندن مشخصات…") : job.Info.Video);
            audioInfo.Text = job == null || job.Info == null ? "—" :
                (job.Info.Audio.Length == 0 ? "بدون ترک صدا" : job.Info.Audio);
        }

        private void RemoveSelected()
        {
            while (queue.SelectedItems.Count > 0) queue.Items.Remove(queue.SelectedItems[0]);
        }

        private void SetFolder(string path)
        {
            folder = path;
            output.Text = path;
            output.RightToLeft = RightToLeft.No;
            output.TextAlign = ContentAlignment.MiddleLeft;
        }

        private void RevealOutput()
        {
            if (queue.SelectedItems.Count != 1) return;
            var job = (Job)queue.SelectedItems[0].Tag;
            if (job.Output != null && File.Exists(job.Output))
                Process.Start("explorer.exe", "/select,\"" + job.Output + "\"");
            else if (!string.IsNullOrEmpty(job.Error))
                MessageBox.Show(this, job.Error, "خطای تبدیل");
        }

        private void ToggleWorking(bool working)
        {
            foreach (var control in new Control[] { add, remove, choose, quality, height, frameRate, mono, preview, start })
                control.Enabled = !working;
            cancel.Enabled = working;
        }

        private async Task RunQueue()
        {
            if (active != null || scanning != null || queue.Items.Count == 0) return;
            var encoder = Encoder.Find();
            if (encoder == null)
            {
                MessageBox.Show(this, "فایل‌های ffmpeg.exe و ffprobe.exe را کنار برنامه، در پوشهٔ tools یا در PATH قرار دهید.",
                    "FFmpeg پیدا نشد", MessageBoxButtons.OK, MessageBoxIcon.Information);
                return;
            }
            if (folder == null || !Directory.Exists(folder))
            {
                MessageBox.Show(this, "یک پوشهٔ خروجی موجود انتخاب کنید.", Text);
                return;
            }
            var settings = new EncodeOptions
            {
                Height = new[] { 0, 1080, 720, 480 }[height.SelectedIndex],
                Quality = new[] { 20, 23, 28 }[quality.SelectedIndex],
                Preview = preview.Checked,
                Mono = mono.Checked,
                FrameRate = GetOutputFrameRate()
            };
            active = new CancellationTokenSource();
            ToggleWorking(true);
            var done = 0;
            var failed = 0;
            try
            {
                foreach (ListViewItem item in queue.Items)
                {
                    if (active.IsCancellationRequested) break;
                    var job = (Job)item.Tag;
                    job.Output = null;
                    job.Error = null;
                    item.SubItems[2].Text = "در حال بررسی فایل…";
                    SetProgress(0);
                    status.Text = "فایل " + (item.Index + 1) + " از " + queue.Items.Count;
                    var meter = new Progress<int>(value =>
                    {
                        if (value < 0) return;
                        SetProgress(value);
                        item.SubItems[2].Text = "در حال تبدیل · " + value + "٪";
                    });
                    try
                    {
                        if (job.Info == null) job.Info = await encoder.Inspect(job.Source, active.Token);
                        if (item.Selected) ShowMediaInfo();
                        job.Output = await encoder.Encode(job.Source, folder, settings, job.Info, meter, active.Token);
                        var bytes = new FileInfo(job.Output).Length;
                        var outcome = bytes < job.Bytes && !settings.Preview
                            ? " · " + Math.Round(100.0 - bytes * 100.0 / job.Bytes) + "٪ کاهش"
                            : bytes >= job.Bytes && !settings.Preview ? " · کاهش حجم نداشت" : "";
                        item.SubItems[2].Text = "آماده · " + SizeOf(bytes) + outcome;
                        done++;
                    }
                    catch (OperationCanceledException) { item.SubItems[2].Text = "لغو شد"; break; }
                    catch (Exception error)
                    {
                        job.Error = error.Message;
                        item.SubItems[2].Text = "خطا · برای جزئیات دوبار کلیک کنید";
                        failed++;
                    }
                }
            }
            finally
            {
                SetProgress(active.IsCancellationRequested || failed > 0 ? 0 : 100);
                status.Text = (active.IsCancellationRequested ? "لغو شد · " : "") + done + " فایل آماده · " + failed + " خطا";
                active.Dispose();
                active = null;
                ToggleWorking(false);
            }
        }

        private string GetOutputFrameRate()
        {
            if (frameRate.SelectedIndex <= 0) return null;
            var rate = (string)frameRate.SelectedItem;
            switch (rate)
            {
                case "23.976": return "24000/1001";
                case "29.97": return "30000/1001";
                case "59.94": return "60000/1001";
                default: return rate;
            }
        }

        private static string SizeOf(long bytes)
        {
            return (bytes / (1024.0 * 1024)).ToString("0.##", CultureInfo.CurrentCulture) + " MB";
        }

        private sealed class Job
        {
            public string Source;
            public string Output;
            public string Error;
            public long Bytes;
            public MediaInfo Info;
            public string InfoError;
        }
    }
}
