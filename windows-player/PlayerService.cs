using System;
using System.Collections;
using System.Collections.Generic;
using System.IO;
using System.Net;
using System.Net.Http;
using System.Security.Cryptography;
using System.Text;
using System.Threading;
using System.Threading.Tasks;
using System.Web.Script.Serialization;

[assembly: System.Reflection.AssemblyVersion("6.0.0.0")]
[assembly: System.Reflection.AssemblyFileVersion("6.0.0.0")]
[assembly: System.Reflection.AssemblyTitle("ویدرو")]
[assembly: System.Reflection.AssemblyProduct("Videro")]
[assembly: System.Reflection.AssemblyCompany("Videro")]

namespace Videro.Windows
{
    internal sealed class PlayerService
    {
        // Raise this with every release, together with app_releases.windows.minimum_version on the server.
        public const int Version = 6;
        // SHA-256 of this program file. The server accepts only the released build's, so a changed copy is sent to update.
        private static readonly string Build = OwnHash();

        private static string OwnHash()
        {
            try
            {
                using (var sha = System.Security.Cryptography.SHA256.Create())
                using (var file = File.OpenRead(typeof(PlayerService).Assembly.Location))
                    return BitConverter.ToString(sha.ComputeHash(file)).Replace("-", "").ToLowerInvariant();
            }
            catch (Exception) { return ""; }
        }

        public static readonly string Agent = "VideroWindows/" + Version.ToString(System.Globalization.CultureInfo.InvariantCulture);
#if VIDERO_LOCAL
        // Test build only (build.ps1 -Local): talks to the PHP dev server on this computer.
        public static readonly Uri Origin = new Uri(Environment.GetEnvironmentVariable("VIDERO_ORIGIN") ?? "http://127.0.0.1:8092/");
#else
        public static readonly Uri Origin = new Uri("https://app.videro.ir/");
#endif
        private readonly HttpClient http = new HttpClient(new HttpClientHandler
        {
            AllowAutoRedirect = false,
            UseCookies = false,
            AutomaticDecompression = DecompressionMethods.GZip | DecompressionMethods.Deflate
        }) { Timeout = TimeSpan.FromSeconds(18) };
        private readonly string device;
        public readonly OfflineFiles Offline = new OfflineFiles();

        static PlayerService()
        {
            // The inbox compiler can otherwise select old .NET Framework networking defaults.
            AppContext.SetSwitch("Switch.System.Net.DontEnableSchUseStrongCrypto", false);
            AppContext.SetSwitch("Switch.System.Net.DontEnableSystemDefaultTlsVersions", false);
            ServicePointManager.SecurityProtocol = SecurityProtocolType.SystemDefault;
        }

        public PlayerService()
        {
            string home = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "XPlayer", "Player");
            Directory.CreateDirectory(home);
            string file = Path.Combine(home, "device.bin");
            if (File.Exists(file))
            {
                byte[] saved = ProtectedData.Unprotect(File.ReadAllBytes(file), null, DataProtectionScope.CurrentUser);
                if (saved.Length != 32) throw new IOException("شناسهٔ ذخیره‌شدهٔ دستگاه معتبر نیست.");
                device = Hex(saved);
                return;
            }
            var random = new byte[32];
            using (var generator = RandomNumberGenerator.Create()) generator.GetBytes(random);
            using (var output = new FileStream(file, FileMode.CreateNew, FileAccess.Write, FileShare.None))
            {
                var sealedId = ProtectedData.Protect(random, null, DataProtectionScope.CurrentUser);
                output.Write(sealedId, 0, sealedId.Length);
            }
            device = Hex(random);
        }

        public string ViewerCookie { get { return "xp_browser=" + device; } }

        public async Task<Dictionary<string, object>> Catalog(CancellationToken cancellation)
        {
            try
            {
                var catalog = await Api("catalog", null, cancellation).ConfigureAwait(false);
                Offline.SaveJson("catalog.bin", catalog);
                return catalog;
            }
            catch (Exception failure)
            {
                if (!NetworkUnavailable(failure, cancellation)) throw;
                var saved = Offline.ReadJson("catalog.bin");
                if (saved == null) throw;
                saved["offline_catalog"] = true;
                return saved;
            }
        }

        public Task<Dictionary<string, object>> Activate(string key, CancellationToken cancellation)
        {
            return Api("activate", Json().Serialize(new { key }), cancellation);
        }

        /// <summary>Watch time for the publisher dashboard; failures are ignored, as on the web player.</summary>
        public async Task Ping(long lesson, int seconds, bool start)
        {
            try { await Api("ping", Json().Serialize(new { id = lesson, seconds, start = start ? 1 : 0 }), CancellationToken.None).ConfigureAwait(false); }
            catch (Exception) { }
        }

        public async Task<Dictionary<string, object>> Lesson(long id, CancellationToken cancellation, bool permitOffline = false)
        {
            string path = "lesson-" + id + ".bin";
            try
            {
                var lesson = await Api("lesson&id=" + id, null, cancellation).ConfigureAwait(false);
                if (Number(lesson, "offline_until") > Number(lesson, "offline_checked_at"))
                {
                    var saved = new Dictionary<string, object>(lesson);
                    saved.Remove("token");
                    saved.Remove("session");
                    Offline.SaveJson(path, saved);
                }
                else Offline.Delete(path);
                return lesson;
            }
            catch (ApiError denied)
            {
                if (denied.Status == 401 || denied.Status == 403 || denied.Status == 404 || denied.Status == 426)
                    Offline.Delete(path);
                throw;
            }
            catch (Exception failure)
            {
                if (!permitOffline || !NetworkUnavailable(failure, cancellation)) throw;
                var saved = Offline.ReadJson(path);
                if (saved == null) throw;
                long now = DateTimeOffset.UtcNow.ToUnixTimeSeconds();
                if (now < Number(saved, "offline_checked_at") - 300 || now >= Number(saved, "offline_until"))
                    throw new IOException("مهلت آفلاین تمام شده است. یک بار آنلاین پخش کنید.");
                saved["offline_playback"] = true;
                return saved;
            }
        }

        public Task<Dictionary<string, object>> ExamStart(long id, CancellationToken cancellation)
        {
            return Api("exam_start", Json().Serialize(new { id }), cancellation);
        }

        public Task<Dictionary<string, object>> ExamSubmit(long id, long attempt, int?[] answers, CancellationToken cancellation)
        {
            return Api("exam_submit", Json().Serialize(new { id, attempt, answers }), cancellation);
        }

        /// <summary>The picture of one exam question; only a viewer who may take the exam gets it.</summary>
        public async Task<byte[]> ExamImage(long id, int question, CancellationToken cancellation)
        {
            using (var deadline = CancellationTokenSource.CreateLinkedTokenSource(cancellation))
            using (var request = new HttpRequestMessage(HttpMethod.Get, new Uri(Origin, "windows-api.php?action=exam_image&id=" + id + "&q=" + question)))
            {
                deadline.CancelAfter(TimeSpan.FromSeconds(30));
                request.Headers.TryAddWithoutValidation("X-Videro-Device", device);
                request.Headers.TryAddWithoutValidation("X-Videro-Build", Build);
                request.Headers.TryAddWithoutValidation("User-Agent", Agent);
                using (var response = await http.SendAsync(request, HttpCompletionOption.ResponseHeadersRead, deadline.Token).ConfigureAwait(false))
                {
                    if (!response.IsSuccessStatusCode) throw new IOException("تصویر سؤال دریافت نشد.");
                    return await Read(response, 4 * 1024 * 1024, deadline.Token).ConfigureAwait(false);
                }
            }
        }

        private static bool NetworkUnavailable(Exception failure, CancellationToken cancellation)
        {
            return !cancellation.IsCancellationRequested &&
                (failure is HttpRequestException || failure is OperationCanceledException);
        }

        public static long Number(Dictionary<string, object> data, string key, long fallback = 0)
        {
            long value;
            return long.TryParse(Text(data, key), out value) ? value : fallback;
        }

        private async Task<Dictionary<string, object>> Api(string query, string body, CancellationToken cancellation)
        {
            using (var deadline = CancellationTokenSource.CreateLinkedTokenSource(cancellation))
            using (var request = new HttpRequestMessage(body == null ? HttpMethod.Get : HttpMethod.Post,
                new Uri(Origin, "windows-api.php?action=" + query)))
            {
                deadline.CancelAfter(TimeSpan.FromSeconds(18));
                request.Headers.TryAddWithoutValidation("X-Videro-Device", device);
                request.Headers.TryAddWithoutValidation("X-Videro-Build", Build);
                request.Headers.TryAddWithoutValidation("User-Agent", Agent);
                if (body != null) request.Content = new StringContent(body, Encoding.UTF8, "application/json");
                using (var response = await http.SendAsync(request, HttpCompletionOption.ResponseHeadersRead, deadline.Token).ConfigureAwait(false))
                {
                    if (response.StatusCode == HttpStatusCode.NotFound)
                        throw new ApiError(404, "آدرس سرویس ویندوز روی سرور پیدا نشد (HTTP 404). استقرار windows-api.php روی app.videro.ir را بررسی کنید.");
                    byte[] data = await Read(response, 8 * 1024 * 1024, deadline.Token).ConfigureAwait(false);
                    Dictionary<string, object> json;
                    try { json = Json().Deserialize<Dictionary<string, object>>(Encoding.UTF8.GetString(data)); }
                    catch (ArgumentException) { json = null; }
                    catch (InvalidOperationException) { json = null; }
                    if (!response.IsSuccessStatusCode || json == null)
                    {
                        var message = Text(json, "error");
                        throw new ApiError((int) response.StatusCode, message.Length > 0 ? message :
                            "پاسخ سرور ناموفق بود (HTTP " + (int) response.StatusCode + ").", json);
                    }
                    return json;
                }
            }
        }

        public Task<HttpResponseMessage> Video(HttpRequestMessage request, CancellationToken cancellation)
        {
            return http.SendAsync(request, HttpCompletionOption.ResponseHeadersRead, cancellation);
        }

        public static async Task<byte[]> Read(HttpResponseMessage response, int maximum, CancellationToken cancellation)
        {
            using (var input = await response.Content.ReadAsStreamAsync().ConfigureAwait(false))
            using (var output = new MemoryStream())
            {
                var buffer = new byte[32768];
                for (int count; (count = await input.ReadAsync(buffer, 0, buffer.Length, cancellation).ConfigureAwait(false)) != 0;)
                {
                    if (output.Length + count > maximum) throw new IOException("پاسخ سرور بزرگ‌تر از حد مجاز است.");
                    output.Write(buffer, 0, count);
                }
                return output.ToArray();
            }
        }

        public static JavaScriptSerializer Json()
        {
            return new JavaScriptSerializer { MaxJsonLength = 8 * 1024 * 1024 };
        }

        public static string Text(Dictionary<string, object> data, string key)
        {
            object value;
            return data != null && data.TryGetValue(key, out value)
                ? Convert.ToString(value, System.Globalization.CultureInfo.InvariantCulture) : "";
        }

        public static IEnumerable<Dictionary<string, object>> List(Dictionary<string, object> data, string key)
        {
            object value;
            if (data == null || !data.TryGetValue(key, out value)) yield break;
            var list = value as IEnumerable;
            if (list == null) yield break;
            foreach (var row in list)
            {
                var item = row as Dictionary<string, object>;
                if (item != null) yield return item;
            }
        }

        private static string Hex(byte[] data)
        {
            return BitConverter.ToString(data).Replace("-", "").ToLowerInvariant();
        }
    }

    internal sealed class ApiError : IOException
    {
        public readonly int Status;
        public readonly Dictionary<string, object> Body;
        public ApiError(int status, string message, Dictionary<string, object> body = null) : base(message) { Status = status; Body = body; }
    }
}
