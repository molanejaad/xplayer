using System;
using System.Collections;
using System.Collections.Generic;
using System.Globalization;
using System.Web.Script.Serialization;

namespace VideroOptimizer
{
    internal sealed class MediaInfo
    {
        public double Duration { get; private set; }
        public string Video { get; private set; }
        public string Audio { get; private set; }

        public static MediaInfo FromJson(string json)
        {
            var root = new JavaScriptSerializer().Deserialize<Dictionary<string, object>>(json);
            var format = Item(root, "format") as Dictionary<string, object>;
            var streams = Item(root, "streams") as IEnumerable;
            Dictionary<string, object> video = null, audio = null;
            if (streams != null)
            {
                foreach (var item in streams)
                {
                    var stream = item as Dictionary<string, object>;
                    var type = Text(stream, "codec_type");
                    var disposition = Item(stream, "disposition") as Dictionary<string, object>;
                    if (type == "video" && video == null && Text(disposition, "attached_pic") != "1") video = stream;
                    if (type == "audio" && audio == null) audio = stream;
                }
            }
            if (video == null) throw new InvalidOperationException("ترک ویدئو در فایل پیدا نشد.");
            var duration = Number(Text(format, "duration"));
            if (duration == 0) duration = Number(Text(video, "duration"));
            var fps = Rate(Text(video, "avg_frame_rate"));
            if (fps == 0) fps = Rate(Text(video, "r_frame_rate"));
            var width = Text(video, "width");
            var height = Text(video, "height");
            var size = width.Length > 0 && height.Length > 0 ? width + "×" + height : "";
            return new MediaInfo
            {
                Duration = duration,
                Video = Join(Codec(video), size, fps > 0 ? Display(fps) + " fps" : "",
                    Bitrate(video), duration > 0 && duration < TimeSpan.MaxValue.TotalSeconds
                    ? TimeSpan.FromSeconds(Math.Floor(duration)).ToString("c") : ""),
                Audio = audio == null ? "" : Join(Codec(audio), Suffix(audio, "channels", " ch"),
                    Suffix(audio, "sample_rate", " Hz"), Bitrate(audio))
            };
        }

        private static object Item(Dictionary<string, object> data, string key)
        {
            object value;
            return data != null && data.TryGetValue(key, out value) ? value : null;
        }

        private static string Text(Dictionary<string, object> data, string key)
        {
            return Convert.ToString(Item(data, key), CultureInfo.InvariantCulture);
        }

        private static double Number(string value)
        {
            double number;
            return double.TryParse(value, NumberStyles.Float, CultureInfo.InvariantCulture, out number) &&
                number > 0 && !double.IsInfinity(number) ? number : 0;
        }

        private static double Rate(string value)
        {
            var ratio = value.Split('/');
            var divisor = ratio.Length == 2 ? Number(ratio[1]) : 1;
            return divisor > 0 ? Number(ratio[0]) / divisor : 0;
        }

        private static string Display(double value)
        {
            return value.ToString("0.##", CultureInfo.InvariantCulture);
        }

        private static string Bitrate(Dictionary<string, object> data)
        {
            var bits = Number(Text(data, "bit_rate"));
            return bits > 0 ? Display(bits / 1000) + " kb/s" : "";
        }

        private static string Codec(Dictionary<string, object> data)
        {
            var codec = Text(data, "codec_name").ToUpperInvariant();
            var profile = Text(data, "profile");
            return profile.Length == 0 || profile == "unknown" ? codec : codec + " " + profile;
        }

        private static string Suffix(Dictionary<string, object> data, string key, string suffix)
        {
            var text = Text(data, key);
            return text.Length == 0 ? "" : text + suffix;
        }

        private static string Join(params string[] parts)
        {
            return string.Join("  /  ", Array.FindAll(parts, part => !string.IsNullOrEmpty(part)));
        }
    }
}
