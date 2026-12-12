using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Runtime.InteropServices;
using System.Windows.Forms;

namespace Videro.Windows
{
    internal sealed class CaptureProtection
    {
        private const uint ExcludeFromCapture = 0x11;
        private readonly HashSet<string> blocked = new HashSet<string>(StringComparer.OrdinalIgnoreCase)
        {
            "obs", "obs32", "obs64", "obs-studio", "streamlabs", "streamlabs obs", "bandicam", "bdcam",
            "camtasia", "camtasiarecorder", "camrecorder", "screenrec", "sharex", "snippingtool",
            "snipandsketch", "action", "fraps", "xsplit", "xsplit.core", "xsplit.broadcaster", "medal",
            "gamebar", "gamebarftserver", "ffmpeg", "dxtory", "camtasiastudio",
            "audacity", "reaper", "soundrecorder", "voicerecorder", "soundcapture",
            "anydesk", "teamviewer", "teamviewer_service", "rustdesk", "remotepc",
            "splashtop", "srserver", "quickassist", "msra", "remoting_host", "vncserver",
            "tvnserver", "winvnc", "parsecd", "screenconnect", "remotely", "chatgpt",
            "chatgptdesktop", "appcodex", "codex", "codexapp"
        };

        [DllImport("user32.dll", SetLastError = true)]
        private static extern bool SetWindowDisplayAffinity(IntPtr window, uint affinity);

        [DllImport("user32.dll", SetLastError = true)]
        private static extern bool GetWindowDisplayAffinity(IntPtr window, out uint affinity);

        [DllImport("wtsapi32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
        private static extern bool WTSQuerySessionInformation(IntPtr server, int session, int information,
            out IntPtr buffer, out int bytes);

        [DllImport("wtsapi32.dll")]
        private static extern void WTSFreeMemory(IntPtr memory);

        public CaptureProtection()
        {
            var extra = Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "capture-blocklist.txt");
            try
            {
                if (!File.Exists(extra) || new FileInfo(extra).Length > 32768) return;
                foreach (var line in File.ReadAllLines(extra))
                {
                    var name = line.Trim();
                    if (name.Length == 0 || name[0] == '#' || name.IndexOfAny(Path.GetInvalidFileNameChars()) >= 0) continue;
                    if (name.EndsWith(".exe", StringComparison.OrdinalIgnoreCase)) name = name.Substring(0, name.Length - 4);
                    if (name.Length > 0) blocked.Add(name);
                }
            }
            catch (IOException) { }
            catch (UnauthorizedAccessException) { }
        }

#if VIDERO_LOCAL
        // Test build only: VIDERO_PREVIEW=1 lets screenshots of the window be taken to check its look.
        private static readonly bool Preview = Environment.GetEnvironmentVariable("VIDERO_PREVIEW") == "1";
#else
        private const bool Preview = false;
#endif

        public bool Protect(IntPtr window)
        {
            if (Preview) return true;
            uint affinity;
            return SetWindowDisplayAffinity(window, ExcludeFromCapture) &&
                GetWindowDisplayAffinity(window, out affinity) && affinity == ExcludeFromCapture;
        }

        public bool AllowRecording(IntPtr window)
        {
            return SetWindowDisplayAffinity(window, 0);
        }

        public string Reason(IntPtr window)
        {
            if (Preview) return null;
            if (IsRemoteSession()) return "یک نشست Remote Desktop شناسایی شد. برای پخش به نشست محلی ویندوز برگرد.";
            uint affinity;
            if (!GetWindowDisplayAffinity(window, out affinity) || affinity != ExcludeFromCapture)
                return "حفاظت پنجره در این نشست فعال نیست. پخش تحت حفاظت در دسترس نیست.";
            try
            {
                string found = null;
                foreach (var process in Process.GetProcesses())
                {
                    using (process)
                    {
                        if (found != null) continue;
                        try
                        {
                            var name = process.ProcessName;
                            if (blocked.Contains(name)) found = name;
                        }
                        catch (InvalidOperationException) { }
                        catch (System.ComponentModel.Win32Exception) { }
                    }
                }
                if (found != null) return "برنامهٔ " + found + ".exe شناسایی شد. آن را ببند و دوباره پخش را بزن.";
            }
            catch (System.ComponentModel.Win32Exception)
            {
                return "بررسی برنامه‌های در حال اجرا ممکن نیست.";
            }
            return null;
        }

        private static bool IsRemoteSession()
        {
            if (SystemInformation.TerminalServerSession) return true;
            IntPtr buffer;
            int bytes;
            // WTS_CURRENT_SESSION = -1, WTSClientProtocolType = 16. Zero is the console.
            if (!WTSQuerySessionInformation(IntPtr.Zero, -1, 16, out buffer, out bytes)) return false;
            try { return buffer != IntPtr.Zero && bytes >= 2 && Marshal.ReadInt16(buffer) != 0; }
            finally { if (buffer != IntPtr.Zero) WTSFreeMemory(buffer); }
        }
    }
}
