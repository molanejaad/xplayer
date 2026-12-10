using System;
using System.Diagnostics;
using System.Globalization;
using System.IO;
using System.Text;
using System.Threading;
using System.Threading.Tasks;

namespace VideroOptimizer
{
    internal sealed class EncodeOptions
    {
        public int Height;
        public int Quality;
        public bool Preview;
        public bool Mono;
        public string FrameRate;
    }

    internal sealed class Encoder
    {
        private readonly string ffmpeg;
        private readonly string ffprobe;

        private Encoder(string ffmpeg, string ffprobe)
        {
            this.ffmpeg = ffmpeg;
            this.ffprobe = ffprobe;
        }

        public static Encoder Find()
        {
            var home = AppDomain.CurrentDomain.BaseDirectory;
            var path = Environment.GetEnvironmentVariable("PATH") ?? "";
            foreach (var directory in (home + ";" + Path.Combine(home, "tools") + ";" + path).Split(';'))
            {
                if (string.IsNullOrWhiteSpace(directory)) continue;
                var location = directory.Trim().Trim('"');
                var encoder = Path.Combine(location, "ffmpeg.exe");
                var probe = Path.Combine(location, "ffprobe.exe");
                if (File.Exists(encoder) && File.Exists(probe))
                    return new Encoder(Path.GetFullPath(encoder), Path.GetFullPath(probe));
            }
            return null;
        }

        public async Task<string> Encode(string source, string folder, EncodeOptions options, MediaInfo info,
            IProgress<int> progress, CancellationToken cancellation)
        {
            var temporary = Path.Combine(folder, ".videro-" + Guid.NewGuid().ToString("N") + ".mp4");
            try
            {
                var duration = info.Duration;
                if (options.Preview && duration > 60) duration = 60;
                progress.Report(duration > 0 ? 0 : -1);
                var filter = options.Height == 0 ? "scale=trunc(iw/2)*2:trunc(ih/2)*2"
                    : "scale=-2:trunc(min(ih\\," + options.Height.ToString(CultureInfo.InvariantCulture) + ")/2)*2";
                var arguments = "-nostdin -hide_banner -loglevel error -nostats -progress pipe:1 -n -protocol_whitelist file -i " + Quote(source) +
                    " -map 0:V:0 -map 0:a:0? -map_metadata -1 -vf " + Quote(filter) +
                    " -c:v libx264 -preset fast -crf " + options.Quality.ToString(CultureInfo.InvariantCulture) +
                    " -pix_fmt yuv420p" + (options.FrameRate == null ? "" : " -r:v " + options.FrameRate) +
                    " -c:a aac -b:a " + (options.Mono ? "80k -ac 1" : "128k -ac 2") +
                    " -movflags +faststart" + (options.Preview ? " -t 60" : "") + " " + Quote(temporary);
                await Execute(ffmpeg, arguments, line =>
                {
                    if (duration <= 0 || !line.StartsWith("out_time_us=", StringComparison.Ordinal)) return;
                    long microseconds;
                    if (long.TryParse(line.Substring(12), NumberStyles.Integer, CultureInfo.InvariantCulture, out microseconds))
                        progress.Report((int)Math.Max(0, Math.Min(99, microseconds / (duration * 10000))));
                }, cancellation).ConfigureAwait(false);
                cancellation.ThrowIfCancellationRequested();
                if (!File.Exists(temporary) || new FileInfo(temporary).Length == 0)
                    throw new InvalidOperationException("FFmpeg فایل خروجی معتبری نساخت.");

                var stem = Path.GetFileNameWithoutExtension(source) + (options.Preview ? "_videro-preview" : "_videro");
                for (var number = 1; ; number++)
                {
                    var name = stem + (number == 1 ? "" : "_" + number.ToString(CultureInfo.InvariantCulture)) + ".mp4";
                    var destination = Path.Combine(folder, name);
                    try
                    {
                        File.Move(temporary, destination);
                        return destination;
                    }
                    catch (IOException)
                    {
                        if (!File.Exists(destination)) throw;
                    }
                }
            }
            finally
            {
                if (File.Exists(temporary)) File.Delete(temporary);
            }
        }

        public async Task<MediaInfo> Inspect(string source, CancellationToken cancellation)
        {
            var json = new StringBuilder();
            await Execute(ffprobe, "-v error -protocol_whitelist file -of json -show_entries " +
                "format=duration:stream=codec_type,codec_name,profile,width,height,avg_frame_rate,r_frame_rate,bit_rate,channels,sample_rate,duration:stream_disposition=attached_pic " +
                Quote(source), line => json.AppendLine(line), cancellation).ConfigureAwait(false);
            return MediaInfo.FromJson(json.ToString());
        }

        private static async Task Execute(string program, string arguments, Action<string> readLine, CancellationToken cancellation)
        {
            cancellation.ThrowIfCancellationRequested();
            using (var process = new Process())
            {
                process.StartInfo = new ProcessStartInfo(program, arguments)
                {
                    CreateNoWindow = true,
                    UseShellExecute = false,
                    RedirectStandardError = true,
                    RedirectStandardOutput = true,
                    StandardErrorEncoding = System.Text.Encoding.UTF8,
                    StandardOutputEncoding = System.Text.Encoding.UTF8
                };
                process.Start();
                using (cancellation.Register(() =>
                {
                    try { if (!process.HasExited) process.Kill(); }
                    catch (InvalidOperationException) { }
                    catch (System.ComponentModel.Win32Exception) { }
                }))
                {
                    var errors = process.StandardError.ReadToEndAsync();
                    string line;
                    while ((line = await process.StandardOutput.ReadLineAsync().ConfigureAwait(false)) != null)
                        readLine(line);
                    var error = (await errors.ConfigureAwait(false)).Trim();
                    process.WaitForExit();
                    cancellation.ThrowIfCancellationRequested();
                    if (process.ExitCode != 0)
                        throw new InvalidOperationException(error.Length == 0 ? "تبدیل انجام نشد." :
                            error.Substring(Math.Max(0, error.Length - 1500)));
                }
            }
        }

        private static string Quote(string value)
        {
            // Windows file names cannot contain quotes, and the fixed filters do not use them.
            return "\"" + value + "\"";
        }
    }
}
