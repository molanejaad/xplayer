using System;
using System.IO;
using System.Runtime.InteropServices;
using System.Text;

namespace Videro.Windows
{
    internal sealed class MpvPlayer : IDisposable
    {
        private IntPtr library;
        private IntPtr player;
        private Setup option;
        private Command command;
        private ReadDouble number;
        private ReadFlag flag;
        private WaitEvent waitEvent;
        private Destroy destroy;

        [DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
        private static extern IntPtr LoadLibraryEx(string path, IntPtr reserved, uint flags);
        [DllImport("kernel32.dll", CharSet = CharSet.Ansi, ExactSpelling = true)]
        private static extern IntPtr GetProcAddress(IntPtr library, string name);
        [DllImport("kernel32.dll")]
        private static extern bool FreeLibrary(IntPtr library);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)] private delegate IntPtr Create();
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)] private delegate int Initialize(IntPtr handle);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)] private delegate int Setup(IntPtr handle, string name, IntPtr value);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)] private delegate int Command(IntPtr handle, IntPtr[] values);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)] private delegate int ReadDouble(IntPtr handle, string name, int format, out double value);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)] private delegate int ReadFlag(IntPtr handle, string name, int format, out int value);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)] private delegate void Destroy(IntPtr handle);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)] private delegate IntPtr WaitEvent(IntPtr handle, double timeout);

        [StructLayout(LayoutKind.Sequential)]
        private struct PlayerEvent
        {
            public int Id;
            public int Error;
            public ulong Reply;
            public IntPtr Data;
        }

        public MpvPlayer(IntPtr surface, string cookie)
        {
            string path = Path.Combine(Path.GetDirectoryName(typeof(MpvPlayer).Assembly.Location), "libmpv-2.dll");
            if (!File.Exists(path)) throw new IOException("فایل ۶۴ بیتی libmpv-2.dll را کنار برنامه قرار بده.");
            // Resolve native library dependencies in its directory or the Windows system directory.
            library = LoadLibraryEx(path, IntPtr.Zero, 0x900);
            if (library == IntPtr.Zero) throw new IOException("libmpv بارگیری نشد. نسخهٔ ۶۴ بیتی و وابستگی‌های همان بسته را بررسی کن.");
            try
            {
                destroy = Export<Destroy>("mpv_terminate_destroy");
                option = Export<Setup>("mpv_set_option_string");
                command = Export<Command>("mpv_command");
                player = Export<Create>("mpv_create")();
                if (player == IntPtr.Zero) throw new IOException("آماده‌سازی موتور پخش ویندوز انجام نشد.");
                number = Export<ReadDouble>("mpv_get_property");
                flag = Export<ReadFlag>("mpv_get_property");
                waitEvent = Export<WaitEvent>("mpv_wait_event");
                Set("wid", unchecked((uint) surface.ToInt64()).ToString(System.Globalization.CultureInfo.InvariantCulture));
                Set("config", "no");
                Set("load-scripts", "no");
                Set("input-default-bindings", "no");
                Set("input-vo-keyboard", "no");
                Set("osc", "no");
                string fonts = Theme.FontFolder();
                if (fonts != null) TrySet("osd-fonts-dir", fonts);
                Set("terminal", "no");
                Set("cache-on-disk", "no");
                Set("keep-open", "yes");
                Set("user-agent", PlayerService.Agent);
                Set("tls-verify", "yes");
                if (!string.IsNullOrEmpty(cookie)) Set("http-header-fields", "Cookie: " + cookie);
                if (Export<Initialize>("mpv_initialize")(player) < 0) throw new IOException("موتور پخش راه‌اندازی نشد.");
            }
            catch { Dispose(); throw; }
        }

        private T Export<T>(string name) where T : class
        {
            IntPtr symbol = GetProcAddress(library, name);
            if (symbol == IntPtr.Zero) throw new IOException("نسخهٔ libmpv با پلیر سازگار نیست.");
            return (T) (object) Marshal.GetDelegateForFunctionPointer(symbol, typeof(T));
        }

        private void TrySet(string name, string value)
        {
            IntPtr argument = Utf8(value);
            try { option(player, name, argument); }
            finally { Marshal.FreeHGlobal(argument); }
        }

        private void Set(string name, string value)
        {
            IntPtr argument = Utf8(value);
            try
            {
                if (option(player, name, argument) < 0) throw new IOException("تنظیم موتور پخش پذیرفته نشد: " + name);
            }
            finally { Marshal.FreeHGlobal(argument); }
        }

        private static IntPtr Utf8(string value)
        {
            byte[] bytes = Encoding.UTF8.GetBytes(value + "\0");
            IntPtr buffer = Marshal.AllocHGlobal(bytes.Length);
            Marshal.Copy(bytes, 0, buffer, bytes.Length);
            return buffer;
        }

        public bool Run(params string[] args)
        {
            if (player == IntPtr.Zero) return false;
            var pointers = new IntPtr[args.Length + 1];
            try
            {
                for (int i = 0; i < args.Length; i++) pointers[i] = Utf8(args[i]);
                return command(player, pointers) >= 0;
            }
            finally
            {
                foreach (var pointer in pointers)
                    if (pointer != IntPtr.Zero) Marshal.FreeHGlobal(pointer);
            }
        }

        public double Number(string property)
        {
            double value;
            return player != IntPtr.Zero && number(player, property, 5, out value) >= 0 ? value : 0;
        }

        public bool Flag(string property)
        {
            int value;
            return player != IntPtr.Zero && flag(player, property, 3, out value) >= 0 && value != 0;
        }

        public int PlaybackError()
        {
            // MPV_EVENT_NONE = 0, MPV_EVENT_END_FILE = 7, MPV_END_FILE_REASON_ERROR = 4.
            while (player != IntPtr.Zero)
            {
                var next = (PlayerEvent) Marshal.PtrToStructure(waitEvent(player, 0), typeof(PlayerEvent));
                if (next.Id == 0) break;
                if (next.Id == 7 && next.Data != IntPtr.Zero && Marshal.ReadInt32(next.Data) == 4)
                    return Marshal.ReadInt32(next.Data, sizeof(int));
            }
            return 0;
        }

        public void Dispose()
        {
            if (player != IntPtr.Zero)
            {
                destroy(player);
                player = IntPtr.Zero;
            }
            if (library != IntPtr.Zero)
            {
                FreeLibrary(library);
                library = IntPtr.Zero;
            }
        }
    }
}
