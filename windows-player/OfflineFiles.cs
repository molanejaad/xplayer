using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Security.Cryptography;
using System.Text;

namespace Videro.Windows
{
    internal sealed class OfflineFiles
    {
        private readonly string root = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "XPlayer", "Player", "offline");
        private readonly object gate = new object();
        private const long Limit = 1024L * 1024 * 1024;
        private long bytes = -1;

        public byte[] Read(string name)
        {
            lock (gate)
            {
                try
                {
                    string path = Path.Combine(root, name);
                    var file = new FileInfo(path);
                    if (!file.Exists || file.Length > 13 * 1024 * 1024) return null;
                    return ProtectedData.Unprotect(File.ReadAllBytes(path), Encoding.UTF8.GetBytes(name), DataProtectionScope.CurrentUser);
                }
                catch (IOException) { return null; }
                catch (UnauthorizedAccessException) { return null; }
                catch (CryptographicException) { return null; }
            }
        }

        public void Delete(string name)
        {
            lock (gate)
            {
                try { File.Delete(Path.Combine(root, name)); bytes = -1; }
                catch (IOException) { }
                catch (UnauthorizedAccessException) { }
            }
        }

        public void Save(string name, byte[] payload)
        {
            if (payload.Length > 12 * 1024 * 1024) return;
            lock (gate)
            {
                string path = Path.Combine(root, name);
                string temporary = path + "." + Guid.NewGuid().ToString("N") + ".tmp";
                try
                {
                    Directory.CreateDirectory(root);
                    var sealedBytes = ProtectedData.Protect(payload, Encoding.UTF8.GetBytes(name), DataProtectionScope.CurrentUser);
                    var previous = new FileInfo(path);
                    if (bytes < 0) bytes = new DirectoryInfo(root).EnumerateFiles("*.bin").Sum(file => file.Length);
                    long oldSize = previous.Exists ? previous.Length : 0;
                    if (bytes - oldSize + sealedBytes.Length > Limit)
                    {
                        foreach (var old in new DirectoryInfo(root).EnumerateFiles("media-*.bin").OrderBy(file => file.LastWriteTimeUtc))
                        {
                            if (old.FullName == path) continue;
                            long size = old.Length;
                            old.Delete();
                            bytes -= size;
                            if (bytes - oldSize + sealedBytes.Length <= Limit) break;
                        }
                    }
                    if (bytes - oldSize + sealedBytes.Length > Limit) return;
                    File.WriteAllBytes(temporary, sealedBytes);
                    if (previous.Exists) File.Replace(temporary, path, null);
                    else File.Move(temporary, path);
                    bytes += sealedBytes.Length - oldSize;
                }
                catch (IOException) { bytes = -1; }
                catch (UnauthorizedAccessException) { bytes = -1; }
                catch (CryptographicException) { bytes = -1; }
                finally
                {
                    try { File.Delete(temporary); }
                    catch (IOException) { }
                    catch (UnauthorizedAccessException) { }
                }
            }
        }

        public void SaveJson(string name, Dictionary<string, object> value)
        {
            Save(name, Encoding.UTF8.GetBytes(PlayerService.Json().Serialize(value)));
        }

        public Dictionary<string, object> ReadJson(string name)
        {
            byte[] data = Read(name);
            if (data == null) return null;
            try { return PlayerService.Json().Deserialize<Dictionary<string, object>>(Encoding.UTF8.GetString(data)); }
            catch (ArgumentException) { return null; }
            catch (InvalidOperationException) { return null; }
        }
    }
}
