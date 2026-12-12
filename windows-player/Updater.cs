using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Net.Http;
using System.Security.Cryptography;
using System.Threading;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>
    /// Every release is mandatory. When the server answers 426, this screen covers the app, downloads the new setup,
    /// checks its SHA-256 against the server's value, runs it silently and closes the app so the files can be replaced.
    /// </summary>
    internal sealed class UpdateScreen : Panel
    {
        private const string DownloadPage = "https://videro.ir/?page=home#downloads";
        private readonly Label status = new Label();
        private readonly Slider bar = new Slider();
        private readonly FlatButton action = FlatButton.Primary("به‌روزرسانی");
        private readonly Uri url;
        private readonly string sha256;
        private readonly long version;
        private bool busy;

        public UpdateScreen(ApiError reason)
        {
            Dock = DockStyle.Fill;
            BackColor = Theme.Background;
            RightToLeft = RightToLeft.Yes;
            object value;
            var update = reason.Body != null && reason.Body.TryGetValue("update", out value) ? value as Dictionary<string, object> : null;
            version = PlayerService.Number(update, "version");
            sha256 = PlayerService.Text(update, "sha256").ToLowerInvariant();
            Uri parsed;
            if (Uri.TryCreate(PlayerService.Text(update, "url"), UriKind.Absolute, out parsed) && sha256.Length == 64 &&
                (parsed.Scheme == Uri.UriSchemeHttps || LocalTest(parsed))) url = parsed;

            var card = new Card { Size = new Size(460, 330), Padding = new Padding(32), Anchor = AnchorStyles.None };
            Controls.Add(card);
            Resize += (sender, args) => card.Location = new Point((Width - card.Width) / 2, (Height - card.Height) / 2);

            var logo = new PictureBox { Image = Theme.Logo(false), SizeMode = PictureBoxSizeMode.Zoom, Size = new Size(140, 42),
                BackColor = Color.Transparent, Location = new Point((card.Width - 140) / 2, 30) };
            var title = new Label { Text = "نسخهٔ تازهٔ ویدرو آماده است", Font = Theme.Font(14, FontStyle.Bold), ForeColor = Theme.Navy,
                TextAlign = ContentAlignment.MiddleCenter, Bounds = new Rectangle(24, 88, card.Width - 48, 34), BackColor = Color.Transparent };
            var text = new Label { Text = "برای ادامهٔ تماشای دوره‌ها، ویدرو را به‌روزرسانی کن. این کار چند ثانیه طول می‌کشد و دوره‌ها و فعال‌سازی‌ات سر جایشان می‌مانند.",
                Font = Theme.Font(9.5f), ForeColor = Theme.Muted, TextAlign = ContentAlignment.TopCenter,
                Bounds = new Rectangle(30, 128, card.Width - 60, 58), BackColor = Color.Transparent };
            bar.Bounds = new Rectangle(40, 196, card.Width - 80, 18);
            bar.Track = Theme.Line;
            bar.Interactive = false;
            bar.TabStop = false;
            bar.Cursor = Cursors.Default;
            bar.Visible = false;
            status.Font = Theme.Font(9);
            status.ForeColor = Theme.Muted;
            status.TextAlign = ContentAlignment.MiddleCenter;
            status.BackColor = Color.Transparent;
            status.Bounds = new Rectangle(24, 216, card.Width - 48, 26);
            action.Size = new Size(200, 44);
            action.Location = new Point((card.Width - 200) / 2, 252);
            action.Click += async (sender, args) => await Run();
            card.Controls.AddRange(new Control[] { logo, title, text, bar, status, action });
            if (url == null) status.Text = "دکمه را بزن تا صفحهٔ دانلود نسخهٔ تازه باز شود.";
        }

        private static bool LocalTest(Uri address)
        {
#if VIDERO_LOCAL
            return address.Scheme == Uri.UriSchemeHttp && address.IsLoopback; // test build only
#else
            return false;
#endif
        }

        private async Task Run()
        {
            if (busy) return;
            if (url == null)
            {
                Open(DownloadPage);
                return;
            }
            busy = true;
            action.Enabled = false;
            bar.Visible = true;
            bar.Value = 0;
            status.ForeColor = Theme.Muted;
            status.Text = "در حال دریافت نسخهٔ تازه…";
            string file = Path.Combine(Path.GetTempPath(), "Videro-Setup-" + version + ".exe");
            try
            {
                await Download(file);
                status.Text = "در حال نصب…";
                // Silent install over the current one; the setup starts the new version when it is done.
                Process.Start(new ProcessStartInfo(file, "/VERYSILENT /SUPPRESSMSGBOXES /NORESTART /CLOSEAPPLICATIONS") { UseShellExecute = true });
                Application.Exit();
            }
            catch (Exception error)
            {
                try { File.Delete(file); } catch (Exception) { }
                busy = false;
                action.Enabled = true;
                action.Text = "تلاش دوباره";
                bar.Visible = false;
                status.ForeColor = Theme.Red;
                status.Text = error is InvalidDataException || error is IOException && error.Message.Length > 0 && error.Message[0] > 0x600
                    ? error.Message : "دریافت نسخهٔ تازه ممکن نشد. اینترنت را بررسی کن و دوباره بزن.";
            }
        }

        private async Task Download(string file)
        {
            using (var http = new HttpClient { Timeout = TimeSpan.FromMinutes(30) })
            using (var response = await http.GetAsync(url, HttpCompletionOption.ResponseHeadersRead))
            {
                response.EnsureSuccessStatusCode();
                long total = response.Content.Headers.ContentLength ?? 0;
                using (var input = await response.Content.ReadAsStreamAsync())
                using (var output = new FileStream(file, FileMode.Create, FileAccess.Write, FileShare.None))
                using (var hash = SHA256.Create())
                {
                    var buffer = new byte[81920];
                    long received = 0;
                    for (int count; (count = await input.ReadAsync(buffer, 0, buffer.Length)) != 0;)
                    {
                        await output.WriteAsync(buffer, 0, count);
                        hash.TransformBlock(buffer, 0, count, null, 0);
                        received += count;
                        if (received > 600L * 1024 * 1024) throw new IOException("فایل دریافتی بزرگ‌تر از حد انتظار است.");
                        if (total > 0)
                        {
                            bar.Maximum = total;
                            bar.Value = received;
                            status.Text = "در حال دریافت… " + Persian((int) (received * 100 / total)) + "٪";
                        }
                    }
                    hash.TransformFinalBlock(buffer, 0, 0);
                    string actual = BitConverter.ToString(hash.Hash).Replace("-", "").ToLowerInvariant();
                    if (actual != sha256) throw new InvalidDataException("فایل دریافتی با نسخهٔ رسمی یکی نیست و نصب نشد. دوباره تلاش کن.");
                }
            }
        }

        private static string Persian(int number)
        {
            char[] digits = number.ToString(System.Globalization.CultureInfo.InvariantCulture).ToCharArray();
            for (int i = 0; i < digits.Length; i++) digits[i] = (char) ('۰' + (digits[i] - '0'));
            return new string(digits);
        }

        private void Open(string address)
        {
            try { Process.Start(new ProcessStartInfo(address) { UseShellExecute = true }); }
            catch (Exception) { status.Text = address; }
        }
    }
}
