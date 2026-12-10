using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.Globalization;
using System.IO;
using System.Threading;
using System.Threading.Tasks;
using System.Windows.Forms;

[assembly: System.Reflection.AssemblyTitle("Videro Optimizer")]
[assembly: System.Reflection.AssemblyProduct("Videro Optimizer")]

namespace VideroOptimizer
{
    internal sealed class MainForm : Form
    {
        private readonly Color background = Color.FromArgb(19, 15, 13);
        private readonly Color surface = Color.FromArgb(40, 29, 23);
        private readonly Color orange = Color.FromArgb(255, 133, 65);
        private readonly Color muted = Color.FromArgb(218, 192, 175);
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
        private readonly ProgressBar progress = new ProgressBar();
        private readonly Button add;
        private readonly Button remove;
        private readonly Button choose;
        private readonly Button start;
        private readonly Button cancel;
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
            Text = "Videro Optimizer";
            Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
            Font = new Font("Segoe UI", 10);
            BackColor = background;
            ForeColor = Color.WhiteSmoke;
            StartPosition = FormStartPosition.CenterScreen;
            RightToLeft = RightToLeft.Yes;
            RightToLeftLayout = false;
            AutoScaleMode = AutoScaleMode.Dpi;
            MinimumSize = new Size(690, 565);
            ClientSize = new Size(870, 615);

            var root = new TableLayoutPanel { Dock = DockStyle.Fill, Padding = new Padding(20), ColumnCount = 1, RowCount = 8 };
            foreach (var size in new[] { 57f, 47f, 100f, 66f, 75f, 43f, 27f, 46f })
                root.RowStyles.Add(new RowStyle(root.RowStyles.Count == 2 ? SizeType.Percent : SizeType.Absolute, size));
            Controls.Add(root);
            var title = new Label
            {
                Text = "Videro Optimizer", Dock = DockStyle.Fill, Font = new Font("Segoe UI", 19, FontStyle.Bold),
                ForeColor = orange, TextAlign = ContentAlignment.MiddleRight
            };
            root.Controls.Add(title, 0, 0);

            add = ButtonFor("افزودن ویدئو", false);
            remove = ButtonFor("برداشتن از صف", false);
            add.Click += async (sender, args) => await AddVideos();
            remove.Click += (sender, args) => RemoveSelected();
            root.Controls.Add(Row(add, remove), 0, 1);

            queue.Dock = DockStyle.Fill;
            queue.View = View.Details;
            queue.FullRowSelect = true;
            queue.BackColor = surface;
            queue.ForeColor = ForeColor;
            queue.RightToLeftLayout = true;
            queue.Columns.Add("فایل ورودی", 300);
            queue.Columns.Add("حجم اولیه", 95);
            queue.Columns.Add("وضعیت و حجم خروجی", 320);
            queue.Resize += (sender, args) => queue.Columns[0].Width = Math.Max(160, queue.ClientSize.Width - 435);
            queue.DoubleClick += (sender, args) => RevealOutput();
            queue.SelectedIndexChanged += (sender, args) => ShowMediaInfo();
            root.Controls.Add(queue, 0, 2);
            var metadata = new TableLayoutPanel { Dock = DockStyle.Fill, RowCount = 2, ColumnCount = 2,
                Padding = new Padding(8, 3, 8, 3), BackColor = surface };
            metadata.ColumnStyles.Add(new ColumnStyle(SizeType.AutoSize));
            metadata.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            metadata.RowStyles.Add(new RowStyle(SizeType.Percent, 50));
            metadata.RowStyles.Add(new RowStyle(SizeType.Percent, 50));
            metadata.Controls.Add(Caption("تصویر ورودی"), 0, 0);
            metadata.Controls.Add(Caption("صدای ورودی"), 0, 1);
            foreach (var label in new[] { videoInfo, audioInfo })
            {
                label.Dock = DockStyle.Fill;
                label.AutoEllipsis = true;
                label.TextAlign = ContentAlignment.MiddleRight;
            }
            metadata.Controls.Add(videoInfo, 1, 0);
            metadata.Controls.Add(audioInfo, 1, 1);
            root.Controls.Add(metadata, 0, 3);
            ShowMediaInfo();

            SetupCombo(quality, new[] { "کیفیت بالاتر", "متعادل", "حجم کمتر" }, 1);
            SetupCombo(height, new[] { "اندازهٔ اصلی", "حداکثر 1080p", "حداکثر 720p", "حداکثر 480p" }, 2);
            SetupCombo(frameRate, new[] { "بدون تغییر", "10", "12", "15", "20", "23.976", "24", "25", "29.97", "30", "50", "59.94", "60" }, 0);
            preview.Text = "فقط ۶۰ ثانیهٔ اول";
            mono.Text = "صدای مونو";
            preview.AutoSize = mono.AutoSize = true;
            root.Controls.Add(Row(Caption("کیفیت"), quality, Caption("وضوح"), height,
                Caption("فریم‌ریت"), frameRate, mono, preview), 0, 4);

            choose = ButtonFor("پوشهٔ خروجی", false);
            choose.Click += (sender, args) =>
            {
                using (var dialog = new FolderBrowserDialog())
                {
                    if (folder != null) dialog.SelectedPath = folder;
                    if (dialog.ShowDialog(this) == DialogResult.OK) SetFolder(dialog.SelectedPath);
                }
            };
            output.Text = "پس از انتخاب ویدئو، پوشهٔ ورودی برای خروجی پیشنهاد می‌شود.";
            output.Dock = DockStyle.Fill;
            output.AutoEllipsis = true;
            output.TextAlign = ContentAlignment.MiddleRight;
            output.ForeColor = muted;
            var destination = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 2, RowCount = 1 };
            destination.ColumnStyles.Add(new ColumnStyle(SizeType.AutoSize));
            destination.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            destination.Controls.Add(choose, 0, 0);
            destination.Controls.Add(output, 1, 0);
            root.Controls.Add(destination, 0, 5);

            progress.Dock = DockStyle.Fill;
            root.Controls.Add(progress, 0, 6);
            start = ButtonFor("شروع بهینه‌سازی", true);
            cancel = ButtonFor("لغو", false);
            cancel.Enabled = false;
            start.Click += async (sender, args) => await RunQueue();
            cancel.Click += (sender, args) => { cancel.Enabled = false; active.Cancel(); };
            status.AutoSize = true;
            status.ForeColor = muted;
            root.Controls.Add(Row(start, cancel, status), 0, 7);
            FormClosing += (sender, args) =>
            {
                if (scanning != null) scanning.Cancel();
                if (active == null) return;
                args.Cancel = true;
                active.Cancel();
            };
        }

        private Control Row(params Control[] controls)
        {
            var panel = new FlowLayoutPanel { Dock = DockStyle.Fill, WrapContents = true, Padding = new Padding(0, 3, 0, 0) };
            panel.Controls.AddRange(controls);
            return panel;
        }

        private Label Caption(string text)
        {
            return new Label { Text = text, AutoSize = true, ForeColor = muted, Margin = new Padding(5, 6, 5, 3) };
        }

        private void SetupCombo(ComboBox combo, string[] choices, int selected)
        {
            combo.DropDownStyle = ComboBoxStyle.DropDownList;
            combo.Width = 120;
            combo.Items.AddRange(choices);
            combo.SelectedIndex = selected;
            combo.BackColor = surface;
            combo.ForeColor = ForeColor;
        }

        private Button ButtonFor(string text, bool primary)
        {
            return new OptimizerButton
            {
                Text = text, AutoSize = true, Height = 33, FlatStyle = FlatStyle.Flat,
                BackColor = primary ? Color.FromArgb(153, 55, 19) : surface, ForeColor = Color.White,
                Padding = new Padding(6, 0, 6, 0)
            };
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
                    progress.Style = ProgressBarStyle.Marquee;
                    status.Text = "فایل " + (item.Index + 1) + " از " + queue.Items.Count;
                    var meter = new Progress<int>(value =>
                    {
                        if (value < 0) return;
                        progress.Style = ProgressBarStyle.Continuous;
                        progress.Value = value;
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
                progress.Style = ProgressBarStyle.Continuous;
                progress.Value = active.IsCancellationRequested || failed > 0 ? 0 : 100;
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

        private sealed class OptimizerButton : Button
        {
            protected override void OnPaint(PaintEventArgs e)
            {
                if (Enabled)
                {
                    base.OnPaint(e);
                    return;
                }
                var disabled = Color.FromArgb(52, 43, 38);
                e.Graphics.Clear(disabled);
                ControlPaint.DrawBorder(e.Graphics, ClientRectangle, Color.FromArgb(89, 73, 64), ButtonBorderStyle.Solid);
                TextRenderer.DrawText(e.Graphics, Text, Font, ClientRectangle, Color.White,
                    TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter | TextFormatFlags.RightToLeft);
            }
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
