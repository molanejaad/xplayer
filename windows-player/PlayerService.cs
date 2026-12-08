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

namespace XPlayer.Windows
{
    internal sealed class PlayerService
    {
        public const int Version = 2;
        public static readonly string Agent = "XPlayerWindows/" + Version.ToString(System.Globalization.CultureInfo.InvariantCulture);
        public static readonly Uri Origin = new Uri("https://app.xplayer.ir/");
        private readonly HttpClient http = new HttpClient(new HttpClientHandler
        {
            AllowAutoRedirect = false,
            UseCookies = false,
            AutomaticDecompression = DecompressionMethods.GZip | DecompressionMethods.Deflate
        }) { Timeout = TimeSpan.FromSeconds(18) };
        private readonly string device;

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

        public Task<Dictionary<string, object>> Catalog(CancellationToken cancellation)
        {
            return Api("catalog", null, cancellation);
        }

        public Task<Dictionary<string, object>> Activate(string key, CancellationToken cancellation)
        {
            return Api("activate", Json().Serialize(new { key }), cancellation);
        }

        public Task<Dictionary<string, object>> Lesson(long id, CancellationToken cancellation)
        {
            return Api("lesson&id=" + id, null, cancellation);
        }

        private async Task<Dictionary<string, object>> Api(string query, string body, CancellationToken cancellation)
        {
            using (var deadline = CancellationTokenSource.CreateLinkedTokenSource(cancellation))
            using (var request = new HttpRequestMessage(body == null ? HttpMethod.Get : HttpMethod.Post,
                new Uri(Origin, "windows-api.php?action=" + query)))
            {
                deadline.CancelAfter(TimeSpan.FromSeconds(18));
                request.Headers.TryAddWithoutValidation("X-XPlayer-Device", device);
                request.Headers.TryAddWithoutValidation("User-Agent", Agent);
                if (body != null) request.Content = new StringContent(body, Encoding.UTF8, "application/json");
                using (var response = await http.SendAsync(request, HttpCompletionOption.ResponseHeadersRead, deadline.Token).ConfigureAwait(false))
                {
                    if (response.StatusCode == HttpStatusCode.NotFound)
                        throw new ApiError(404, "آدرس سرویس ویندوز روی سرور پیدا نشد (HTTP 404). استقرار windows-api.php روی app.xplayer.ir را بررسی کنید.");
                    byte[] data = await Read(response, 8 * 1024 * 1024, deadline.Token).ConfigureAwait(false);
                    Dictionary<string, object> json;
                    try { json = Json().Deserialize<Dictionary<string, object>>(Encoding.UTF8.GetString(data)); }
                    catch (ArgumentException) { json = null; }
                    catch (InvalidOperationException) { json = null; }
                    if (!response.IsSuccessStatusCode || json == null)
                    {
                        var message = Text(json, "error");
                        throw new ApiError((int) response.StatusCode, message.Length > 0 ? message :
                            "پاسخ سرور ناموفق بود (HTTP " + (int) response.StatusCode + ").");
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
        public ApiError(int status, string message) : base(message) { Status = status; }
    }
}
