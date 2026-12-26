using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Linq;
using System.Net;
using System.Net.Http;
using System.Net.Sockets;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Threading.Tasks;

namespace Videro.Windows
{
    internal sealed class HlsRelay : IDisposable
    {
        private static readonly Regex PlaylistPath = new Regex(@"/hls/([a-f0-9]{48})/index[.]m3u8\z");
        private static readonly Regex Segment = new Regex(@"\Asegment-[0-9]+[.]ts\z");
        private readonly PlayerService service;
        private readonly long lesson;
        private readonly string token; // the mini course it plays from, or empty for a lesson opened by a license
        private readonly Uri playlist;
        private readonly string asset;
        private readonly long offlineUntil;
        private readonly bool cacheMedia;
        private readonly string prefix = "/" + Guid.NewGuid().ToString("N") + "/";
        private readonly TcpListener listener = new TcpListener(IPAddress.Loopback, 0);
        private readonly CancellationTokenSource stop = new CancellationTokenSource();
        private readonly SemaphoreSlim authorizing = new SemaphoreSlim(1);
        private readonly SemaphoreSlim requests = new SemaphoreSlim(4);
        private readonly Stopwatch clock = Stopwatch.StartNew();
        private long renewAt;
        private string cookie;
        private string lastFailure;
        private ApiError updateFailure;
        public string LastFailure { get { return Volatile.Read(ref lastFailure); } }
        public ApiError UpdateFailure { get { return Volatile.Read(ref updateFailure); } }

        private HlsRelay(PlayerService service, long lesson, string token, Dictionary<string, object> grant)
        {
            this.service = service;
            this.lesson = lesson;
            this.token = token;
            playlist = VideoUri(PlayerService.Text(grant, "playlist"));
            Match match = PlaylistPath.Match(playlist.AbsolutePath);
            if (!match.Success || match.Index != 0) throw new IOException("مسیر فهرست پخش معتبر نیست.");
            asset = match.Groups[1].Value;
            cacheMedia = PlayerService.Number(grant, "offline_until") > 0;
            offlineUntil = PlayerService.Text(grant, "offline_playback") == "True"
                ? PlayerService.Number(grant, "offline_until") : 0;
        }

        public static async Task<HlsRelay> Start(PlayerService service, long lesson, string token, Dictionary<string, object> grant,
            CancellationToken cancellation)
        {
            var relay = new HlsRelay(service, lesson, token, grant);
            try
            {
                if (relay.offlineUntil > 0)
                {
                    if (relay.Expired || service.Offline.Read(relay.MediaFile("index.m3u8")) == null)
                        throw new IOException("برای این جلسه فایل آفلاین معتبری در دستگاه وجود ندارد.");
                }
                else await relay.Authorize(grant, cancellation).ConfigureAwait(false);
                cancellation.ThrowIfCancellationRequested();
                relay.listener.Start(8);
                var listening = relay.Listen();
                return relay;
            }
            catch { relay.Dispose(); throw; }
        }

        public string Url
        {
            get { return "http://127.0.0.1:" + ((IPEndPoint)listener.LocalEndpoint).Port + prefix + "index.m3u8"; }
        }

        public bool Expired { get { return offlineUntil > 0 && DateTimeOffset.UtcNow.ToUnixTimeSeconds() >= offlineUntil; } }

        private string MediaFile(string file) { return "media-" + asset + "-" + file + ".bin"; }

        private static Uri VideoUri(string url)
        {
            Uri uri;
            if (!Uri.TryCreate(url, UriKind.Absolute, out uri) || uri.Scheme != "https" ||
                !uri.Host.Equals("video.videro.ir", StringComparison.OrdinalIgnoreCase) || uri.Port != 443 ||
                uri.UserInfo.Length != 0 || uri.Query.Length != 0 || uri.Fragment.Length != 0)
                throw new IOException("میزبان ویدئو معتبر نیست.");
            return uri;
        }

        private async Task Authorize(Dictionary<string, object> grant, CancellationToken cancellation)
        {
            Uri session = VideoUri(PlayerService.Text(grant, "session"));
            if (session.AbsolutePath != "/hls/" + asset + "/session" ||
                PlayerService.Text(grant, "playlist") != playlist.AbsoluteUri || PlayerService.Text(grant, "state") != "ready")
                throw new IOException("مجوز پخش در دسترس نیست.");
            using (var request = new HttpRequestMessage(HttpMethod.Post, session))
            {
                request.Content = new StringContent(PlayerService.Text(grant, "token"), Encoding.UTF8, "text/plain");
                using (var response = await service.Video(request, cancellation).ConfigureAwait(false))
                {
                    IEnumerable<string> values;
                    if (response.StatusCode != HttpStatusCode.NoContent || !response.Headers.TryGetValues("Set-Cookie", out values))
                        throw new ApiError((int) response.StatusCode, "مجوز پخش صادر نشد (HTTP " + (int) response.StatusCode + ").");
                    string value = values.Select(header => header.Split(';')[0]).FirstOrDefault(header =>
                        Regex.IsMatch(header, @"\A__Secure-XPlayerVideo=[0-9]+[.][a-f0-9]{64}\z"));
                    if (value == null) throw new IOException("پاسخ مجوز پخش معتبر نیست.");
                    Volatile.Write(ref cookie, value);
                    Interlocked.Exchange(ref renewAt, clock.ElapsedMilliseconds + 4 * 60 * 1000);
                }
            }
        }

        private async Task Refresh(bool force, CancellationToken cancellation)
        {
            if (!force && clock.ElapsedMilliseconds < Interlocked.Read(ref renewAt)) return;
            await authorizing.WaitAsync(cancellation).ConfigureAwait(false);
            try
            {
                if (force || clock.ElapsedMilliseconds >= Interlocked.Read(ref renewAt))
                    await Authorize(await service.Lesson(lesson, token, cancellation).ConfigureAwait(false), cancellation).ConfigureAwait(false);
            }
            finally { authorizing.Release(); }
        }

        private async Task Listen()
        {
            while (!stop.IsCancellationRequested)
            {
                TcpClient client;
                try { client = await listener.AcceptTcpClientAsync().ConfigureAwait(false); }
                catch (ObjectDisposedException) { return; }
                catch (InvalidOperationException) { return; }
                catch (SocketException) { return; }
                if (!requests.Wait(0)) { client.Close(); continue; }
                Task handling = Serve(client);
            }
        }

        private async Task Serve(TcpClient client)
        {
            try
            {
                using (client)
                using (var timeout = CancellationTokenSource.CreateLinkedTokenSource(stop.Token))
                {
                    timeout.CancelAfter(TimeSpan.FromSeconds(25));
                    var cancellation = timeout.Token;
                    using (cancellation.Register(client.Close))
                    {
                        NetworkStream stream = client.GetStream();
                        // Limit the complete local request header, including the first line.
                        string header = await ReadHeader(stream, cancellation).ConfigureAwait(false);
                        var lines = header.Split(new[] { "\r\n" }, StringSplitOptions.None);
                        string[] first = lines[0].Split(' ');
                        if (first.Length != 3 || (first[0] != "GET" && first[0] != "HEAD") || !first[1].StartsWith(prefix, StringComparison.Ordinal))
                        { await Respond(stream, "404 Not Found", "text/plain", new byte[0], "", false, cancellation).ConfigureAwait(false); return; }
                        string file = first[1].Substring(prefix.Length);
                        bool manifest = file == "index.m3u8";
                        if (!manifest && !Segment.IsMatch(file))
                        { await Respond(stream, "404 Not Found", "text/plain", new byte[0], "", false, cancellation).ConfigureAwait(false); return; }
                        byte[] data;
                        try { data = await Load(file, manifest, cancellation).ConfigureAwait(false); }
                        catch (OperationCanceledException) { throw; }
                        catch (ApiError error)
                        {
                            if (error.Status == 426) Volatile.Write(ref updateFailure, error);
                            Volatile.Write(ref lastFailure, error.Message);
                            data = null;
                        }
                        catch (IOException error) { Volatile.Write(ref lastFailure, error.Message); data = null; }
                        catch (HttpRequestException) { Volatile.Write(ref lastFailure, "ارتباط با سرور ویدئو قطع شد."); data = null; }
                        catch (InvalidOperationException) { data = null; }
                        if (data == null)
                        {
                            await Respond(stream, "503 Service Unavailable", "text/plain", new byte[0], "", first[0] == "HEAD", cancellation).ConfigureAwait(false);
                            return;
                        }
                        var range = lines.FirstOrDefault(line => line.StartsWith("Range:", StringComparison.OrdinalIgnoreCase));
                        await Respond(stream, "200 OK", manifest ? "application/vnd.apple.mpegurl" : "video/mp2t",
                            data, range == null ? "" : range.Substring(6).Trim(), first[0] == "HEAD", cancellation).ConfigureAwait(false);
                    }
                }
            }
            catch (IOException) { }
            catch (ObjectDisposedException) { }
            catch (OperationCanceledException) { }
            catch (SocketException) { }
            finally { requests.Release(); }
        }

        private async Task<byte[]> Load(string file, bool manifest, CancellationToken cancellation)
        {
            if (offlineUntil > 0)
            {
                if (Expired) throw new IOException("مهلت آفلاین تمام شده است.");
                var cached = service.Offline.Read(MediaFile(file));
                if (cached == null) throw new IOException("این بخش قبلاً روی دستگاه ذخیره نشده است.");
                return cached;
            }
            for (int attempt = 0; attempt < 2; attempt++)
            {
                await Refresh(attempt > 0, cancellation).ConfigureAwait(false);
                if (cacheMedia && attempt == 0)
                {
                    var cached = service.Offline.Read(MediaFile(file));
                    if (cached != null) return cached;
                }
                using (var request = new HttpRequestMessage(HttpMethod.Get, new Uri(playlist, file)))
                {
                    request.Headers.TryAddWithoutValidation("Cookie", Volatile.Read(ref cookie));
                    using (var response = await service.Video(request, cancellation).ConfigureAwait(false))
                    {
                        if ((int)response.StatusCode == 403 && attempt == 0) continue;
                        if (response.StatusCode != HttpStatusCode.OK)
                            throw new IOException("سرور ویدئو هنگام دریافت " + (manifest ? "فهرست پخش" : "قطعهٔ ویدئو") +
                                " خطا داد (HTTP " + (int) response.StatusCode + ").");
                        byte[] bytes = await PlayerService.Read(response, manifest ? 512 * 1024 : 12 * 1024 * 1024, cancellation).ConfigureAwait(false);
                        if (manifest)
                        {
                            string text = Encoding.UTF8.GetString(bytes);
                            if (!text.StartsWith("#EXTM3U") || !text.Contains("#EXT-X-ENDLIST") ||
                                text.Split('\n').Select(line => line.Trim()).Any(line => line.Length > 0 &&
                                    !(line.StartsWith("#") && !line.Contains("URI=")) && !Segment.IsMatch(line)))
                                throw new IOException("قالب فهرست پخش پشتیبانی نمی‌شود.");
                        }
                        if (cacheMedia) service.Offline.Save(MediaFile(file), bytes);
                        return bytes;
                    }
                }
            }
            throw new IOException("دریافت بخش ویدئو انجام نشد.");
        }

        private static async Task<string> ReadHeader(NetworkStream stream, CancellationToken cancellation)
        {
            var header = new StringBuilder();
            var bytes = new byte[1024];
            while (header.Length < 8192)
            {
                int count = await stream.ReadAsync(bytes, 0, bytes.Length, cancellation).ConfigureAwait(false);
                if (count == 0) break;
                header.Append(Encoding.ASCII.GetString(bytes, 0, count));
                string text = header.ToString();
                if (text.Contains("\r\n\r\n")) return text;
            }
            throw new IOException("Invalid local HTTP request");
        }

        private static async Task Respond(NetworkStream stream, string code, string mime, byte[] data, string range,
            bool head, CancellationToken cancellation)
        {
            int start = 0, end = data.Length - 1;
            string contentRange = "";
            if (range.Length > 0 && code == "200 OK")
            {
                Match match = Regex.Match(range, @"\Abytes=([0-9]{1,9})-([0-9]{0,9})\z");
                if (match.Success)
                {
                    start = int.Parse(match.Groups[1].Value);
                    if (match.Groups[2].Length > 0) end = Math.Min(end, int.Parse(match.Groups[2].Value));
                }
                if (!match.Success || start > end)
                {
                    code = "416 Range Not Satisfiable";
                    contentRange = "Content-Range: bytes */" + data.Length + "\r\n";
                    start = 0; end = -1;
                }
                else
                {
                    code = "206 Partial Content";
                    contentRange = "Content-Range: bytes " + start + "-" + end + "/" + data.Length + "\r\n";
                }
            }
            int count = end - start + 1;
            byte[] header = Encoding.ASCII.GetBytes("HTTP/1.1 " + code + "\r\nContent-Type: " + mime +
                "\r\nContent-Length: " + count + "\r\nAccept-Ranges: bytes\r\nConnection: close\r\n" + contentRange + "\r\n");
            await stream.WriteAsync(header, 0, header.Length, cancellation).ConfigureAwait(false);
            if (!head && count > 0) await stream.WriteAsync(data, start, count, cancellation).ConfigureAwait(false);
        }

        public void Dispose()
        {
            if (stop.IsCancellationRequested) return;
            stop.Cancel();
            listener.Stop();
        }
    }
}
