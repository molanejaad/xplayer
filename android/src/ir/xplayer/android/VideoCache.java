package ir.xplayer.android;

import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.security.KeyStore;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.List;
import javax.crypto.Cipher;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;

final class VideoCache {
    static final int MAX_PART = 12 * 1024 * 1024;
    private static final long LIMIT = 1024L * 1024 * 1024;
    private static final String KEY = "xplayer.hls.cache.v1";
    private final File root;
    private SecretKey key;

    VideoCache(File privateFiles) {
        root = new File(privateFiles, "xplayer-cache-v1");
    }

    private SecretKey key() throws Exception {
        if (key == null) {
            KeyStore store = KeyStore.getInstance("AndroidKeyStore");
            store.load(null);
            key = (SecretKey) store.getKey(KEY, null);
            if (key == null) {
                KeyGenerator generator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore");
                generator.init(new KeyGenParameterSpec.Builder(KEY,
                        KeyProperties.PURPOSE_ENCRYPT | KeyProperties.PURPOSE_DECRYPT)
                        .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                        .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).build());
                key = generator.generateKey();
            }
        }
        return key;
    }

    private File path(long course, String asset, String part) {
        if (course == 0 && asset.equals("offline") && part.matches("catalog|lesson-[0-9]+")) {
            return new File(new File(root, "offline"), part + ".bin");
        }
        if (course < 1 || !asset.matches("[a-f0-9]{48}") || !part.matches("index[.]m3u8|segment-[0-9]+[.]ts")) {
            throw new IllegalArgumentException("Invalid cache path");
        }
        return new File(new File(new File(root, Long.toString(course)), asset), part + ".bin");
    }

    synchronized byte[] load(long course, String asset, String part) {
        File target = path(course, asset, part);
        if (!target.isFile()) return null;
        try {
            byte[] stored = NativeApi.read(new FileInputStream(target), MAX_PART + 28);
            if (stored.length < 28) throw new IllegalStateException("Cache record is incomplete");
            Cipher cipher = Cipher.getInstance("AES/GCM/NoPadding");
            cipher.init(Cipher.DECRYPT_MODE, key(), new GCMParameterSpec(128, stored, 0, 12));
            cipher.updateAAD(target.getPath().getBytes(java.nio.charset.StandardCharsets.UTF_8));
            byte[] data = cipher.doFinal(stored, 12, stored.length - 12);
            target.setLastModified(System.currentTimeMillis());
            return data;
        } catch (Exception error) {
            target.delete();
            return null;
        }
    }

    synchronized void save(long course, String asset, String part, byte[] data) {
        File target = path(course, asset, part);
        if ((course != 0 && target.exists()) || data.length > MAX_PART) return;
        File temporary = new File(target.getPath() + ".tmp");
        try {
            if (!target.getParentFile().isDirectory() && !target.getParentFile().mkdirs()) return;
            Cipher cipher = Cipher.getInstance("AES/GCM/NoPadding");
            cipher.init(Cipher.ENCRYPT_MODE, key());
            cipher.updateAAD(target.getPath().getBytes(java.nio.charset.StandardCharsets.UTF_8));
            byte[] iv = cipher.getIV();
            if (iv.length != 12) return;
            byte[] contents = cipher.doFinal(data);
            if (!trim(contents.length + iv.length)) return;
            try (FileOutputStream stream = new FileOutputStream(temporary)) {
                stream.write(iv);
                stream.write(contents);
            }
            temporary.renameTo(target);
        } catch (Exception ignored) {
            // Playback can continue from the network when device storage is unavailable.
        } finally {
            if (temporary.exists()) temporary.delete();
        }
    }

    synchronized void forget(long lesson) {
        path(0, "offline", "lesson-" + lesson).delete();
    }

    private boolean trim(long incoming) {
        List<File> files = new ArrayList<>();
        collect(root, files);
        long bytes = incoming;
        for (File file : files) bytes += file.length();
        if (bytes <= LIMIT) return true;
        files.sort(Comparator.comparingLong(File::lastModified));
        for (File file : files) {
            long size = file.length();
            if (file.delete()) bytes -= size;
            if (bytes <= LIMIT) return true;
        }
        return false;
    }

    synchronized long bytes(long course) {
        List<File> files = new ArrayList<>();
        collect(new File(root, Long.toString(course)), files);
        long size = 0;
        for (File file : files) size += file.length();
        return size;
    }

    synchronized boolean clear(long course) {
        File folder = new File(root, Long.toString(course));
        return !folder.exists() || remove(folder);
    }

    private static void collect(File folder, List<File> files) {
        File[] children = folder.listFiles();
        if (children == null) return;
        for (File child : children) {
            if (child.isDirectory()) collect(child, files);
            else if (child.getName().endsWith(".bin")) files.add(child);
            else if (child.getName().endsWith(".tmp")) child.delete();
        }
    }

    private static boolean remove(File file) {
        if (file.isDirectory()) {
            File[] children = file.listFiles();
            if (children == null) return false;
            for (File child : children) if (!remove(child)) return false;
        }
        return file.delete();
    }
}
