package ir.xplayer.android;

import android.os.SystemClock;
import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.InetAddress;
import java.net.ServerSocket;
import java.net.Socket;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.UUID;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.concurrent.ArrayBlockingQueue;
import java.util.concurrent.RejectedExecutionException;
import java.util.concurrent.ThreadPoolExecutor;
import java.util.concurrent.TimeUnit;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import org.json.JSONObject;

final class HlsCacheStream implements AutoCloseable {
    private static final String VIDEO_HOST = "video.videro.ir";
    private static final Pattern PLAYLIST = Pattern.compile("/hls/([a-f0-9]{48})/index[.]m3u8");
    private static final Pattern PART = Pattern.compile("segment-[0-9]+[.]ts");
    private static final long RENEW_AFTER = 4 * 60 * 1000;
    private static final long GRANT_FOR = 9 * 60 * 1000;
    private static final int PREPARE_MEMORY = 8 * 1024 * 1024;
    private final NativeApi api;
    private final VideoCache cache;
    private final long course;
    private final long lesson;
    private final String token;
    private final String path = "/" + UUID.randomUUID().toString() + "/";
    private final ThreadPoolExecutor workers = new ThreadPoolExecutor(3, 3, 0, TimeUnit.SECONDS,
            new ArrayBlockingQueue<>(8));
    private final String asset;
    private final URL playlist;
    private final ServerSocket server;
    private volatile long openedAt;
    private volatile boolean closed;
    private volatile boolean cacheWriting;
    private final Map<String, byte[]> preloaded = new LinkedHashMap<>();
    private int preloadedBytes;
    private boolean started;
    private String cookie;
    private final long offlineUntil;

    /** @param token the mini course the lesson is played from, or empty for a lesson opened by a license */
    HlsCacheStream(NativeApi api, VideoCache cache, long course, long lesson, String token, JSONObject grant, boolean offline) throws Exception {
        this.api = api;
        this.cache = cache;
        this.course = course;
        this.lesson = lesson;
        this.token = token;
        playlist = videoUrl(grant.getString("playlist"));
        Matcher match = PLAYLIST.matcher(playlist.getPath());
        if (!match.matches()) throw new IOException("آدرس فهرست پخش معتبر نیست.");
        asset = match.group(1);
        offlineUntil = offline ? grant.optLong("offline_until") : 0;
        if (offline) {
            if (offlineUntil <= 0 || expired() || cache.load(course, asset, "index.m3u8") == null)
                throw new IOException("برای این جلسه فایل آفلاین معتبری در دستگاه وجود ندارد.");
        } else authorize(grant);
        server = new ServerSocket(0, 8, InetAddress.getByName("127.0.0.1"));
        Thread listener = new Thread(this::listen, "videro-local-hls");
        listener.setDaemon(true);
        listener.start();
    }

    String url() {
        return "http://127.0.0.1:" + server.getLocalPort() + path + "index.m3u8";
    }

    void setCacheWriting(boolean enabled) {
        cacheWriting = enabled;
        if (!enabled) return;
        synchronized (preloaded) {
            started = true;
            if (preloaded.isEmpty()) return;
        }
        try {
            workers.execute(this::storePreloaded);
        } catch (RejectedExecutionException full) {
            // The next segment request will also try to store the initial buffer.
        }
    }

    private void storePreloaded() {
        Map<String, byte[]> pending;
        synchronized (preloaded) {
            if (preloaded.isEmpty() || closed || !cacheWriting) return;
            pending = new LinkedHashMap<>(preloaded);
            preloaded.clear();
            preloadedBytes = 0;
        }
        for (Map.Entry<String, byte[]> entry : pending.entrySet()) {
            if (closed) return;
            cache.save(course, asset, entry.getKey(), entry.getValue());
        }
    }

    private void keepPart(String name, byte[] data) {
        if (closed || data.length == 0) return;
        synchronized (preloaded) {
            if (!cacheWriting) {
                if (!started && !preloaded.containsKey(name) && data.length <= PREPARE_MEMORY - preloadedBytes) {
                    preloaded.put(name, data);
                    preloadedBytes += data.length;
                }
                return;
            }
        }
        cache.save(course, asset, name, data);
    }

    boolean renewalDue() {
        return offlineUntil == 0 && SystemClock.elapsedRealtime() - openedAt >= RENEW_AFTER;
    }

    boolean expired() {
        return offlineUntil > 0 ? System.currentTimeMillis() / 1000 >= offlineUntil :
            SystemClock.elapsedRealtime() - openedAt >= GRANT_FOR;
    }

    synchronized void refresh() throws Exception {
        if (!closed && renewalDue()) authorize(api.lesson(lesson, token));
    }

    private static URL videoUrl(String value) throws Exception {
        URL url = new URL(value);
        if (!"https".equals(url.getProtocol()) || !VIDEO_HOST.equalsIgnoreCase(url.getHost()) ||
                url.getUserInfo() != null || url.getQuery() != null || url.getRef() != null ||
                (url.getPort() != -1 && url.getPort() != 443)) {
            throw new IOException("آدرس سرور ویدئو معتبر نیست.");
        }
        return url;
    }

    private synchronized void authorize(JSONObject grant) throws Exception {
        if (!"ready".equals(grant.optString("state")) ||
                !playlist.toExternalForm().equals(grant.optString("playlist"))) {
            throw new IOException("مجوز پخش این فایل در دسترس نیست.");
        }
        URL session = videoUrl(grant.getString("session"));
        if (!session.getPath().equals("/hls/" + asset + "/session")) throw new IOException("مسیر مجوز معتبر نیست.");
        HttpURLConnection conn = NativeApi.connect(session);
        try {
            NativeApi.writeBody(conn, "text/plain", grant.getString("token").getBytes(java.nio.charset.StandardCharsets.UTF_8));
            int status = conn.getResponseCode();
            if (status != 204) throw new NativeApi.HttpFailure(status, "مجوز پخش صادر نشد.");
            String header = conn.getHeaderField("Set-Cookie");
            String newCookie = header == null ? "" : header.split(";", 2)[0];
            if (!newCookie.matches("__Secure-XPlayerVideo=[0-9]+[.][a-f0-9]{64}")) {
                throw new IOException("سرور مجوز معتبر پخش برنگرداند.");
            }
            cookie = newCookie;
            openedAt = SystemClock.elapsedRealtime();
        } finally {
            conn.disconnect();
        }
    }

    private byte[] upstream(String name, int maximum) throws Exception {
        URL url = new URL(playlist, name);
        for (int attempt = 0; attempt < 2; attempt++) {
            String current;
            synchronized (this) {
                if (closed) throw new IOException("پخش بسته شده است.");
                if (attempt > 0) authorize(api.lesson(lesson, token));
                else refresh();
                current = cookie;
            }
            HttpURLConnection conn = NativeApi.connect(url);
            try {
                conn.setRequestProperty("Cookie", current);
                int status = conn.getResponseCode();
                if ((status == 401 || status == 403) && attempt == 0) continue;
                if (status != 200) throw new NativeApi.HttpFailure(status, "دریافت بخش ویدئو انجام نشد.");
                return NativeApi.read(conn.getInputStream(), maximum);
            } finally {
                conn.disconnect();
            }
        }
        throw new IOException("دریافت بخش ویدئو انجام نشد.");
    }

    private byte[] manifest() throws Exception {
        byte[] source = offlineUntil > 0 ? cache.load(course, asset, "index.m3u8") : upstream("index.m3u8", 512 * 1024);
        if (source == null || expired()) throw new IOException("فهرست آفلاین ویدئو در دسترس نیست.");
        String text = new String(source, StandardCharsets.UTF_8);
        if (!text.startsWith("#EXTM3U") || !text.contains("#EXT-X-ENDLIST")) {
            throw new IOException("این فایل، فهرست پخش پشتیبانی‌شدهٔ ویدرو نیست.");
        }
        for (String line : text.split("\r?\n")) {
            String value = line.trim();
            if (value.isEmpty()) continue;
            if (value.startsWith("#") && !value.contains("URI=")) continue;
            if (!PART.matcher(value).matches()) throw new IOException("ساختار قطعهٔ ویدئو پشتیبانی نمی‌شود.");
        }
        if (offlineUntil == 0) cache.save(course, asset, "index.m3u8", source);
        return source;
    }

    private void listen() {
        while (!closed) {
            try {
                Socket socket = server.accept();
                try {
                    workers.execute(() -> serve(socket));
                } catch (RejectedExecutionException full) {
                    socket.close();
                }
            } catch (IOException stopped) {
                return;
            }
        }
    }

    private void serve(Socket socket) {
        try (Socket client = socket) {
            client.setSoTimeout(5000);
            BufferedReader reader = new BufferedReader(new InputStreamReader(client.getInputStream(), StandardCharsets.US_ASCII));
            String line = readLine(reader, 1024);
            if (line == null || line.length() > 1024) return;
            String[] request = line.split(" ", 3);
            if (request.length != 3 || (!request[0].equals("GET") && !request[0].equals("HEAD")) ||
                    !request[1].startsWith(path)) {
                respond(client.getOutputStream(), 404, "text/plain", new byte[0], null, false);
                return;
            }
            String range = null;
            for (int count = 0; count < 40; count++) {
                line = readLine(reader, 2048);
                if (line == null || line.isEmpty()) break;
                if (line.length() > 2048) return;
                if (line.regionMatches(true, 0, "Range:", 0, 6)) range = line.substring(6).trim();
                if (count == 39) return;
            }
            String name = request[1].substring(path.length());
            try {
                if (name.equals("index.m3u8")) {
                    respond(client.getOutputStream(), 200, "application/vnd.apple.mpegurl", manifest(), range, request[0].equals("HEAD"));
                } else if (PART.matcher(name).matches()) {
                    refresh();
                    if (closed || expired()) throw new IOException("مجوز پخش منقضی شد.");
                    storePreloaded();
                    byte[] data = cache.load(course, asset, name);
                    if (data == null) {
                        if (offlineUntil > 0) throw new IOException("این بخش قبلاً روی دستگاه ذخیره نشده است.");
                        synchronized (preloaded) {
                            data = preloaded.get(name);
                        }
                        if (data == null) data = upstream(name, VideoCache.MAX_PART);
                        keepPart(name, data);
                    }
                    respond(client.getOutputStream(), 200, "video/mp2t", data, range, request[0].equals("HEAD"));
                } else {
                    respond(client.getOutputStream(), 404, "text/plain", new byte[0], null, false);
                }
            } catch (Exception unavailable) {
                respond(client.getOutputStream(), 503, "text/plain", new byte[0], null, false);
            }
        } catch (IOException disconnected) {
            // MediaPlayer may close a request early when seeking or leaving playback.
        }
    }

    private static String readLine(BufferedReader reader, int limit) throws IOException {
        StringBuilder line = new StringBuilder();
        for (int c; (c = reader.read()) != -1;) {
            if (c == '\n') return line.toString();
            if (line.length() >= limit) throw new IOException("Header limit exceeded");
            if (c != '\r') line.append((char) c);
        }
        return line.length() == 0 ? null : line.toString();
    }

    private static void respond(OutputStream out, int code, String mime, byte[] bytes, String range, boolean head)
            throws IOException {
        int first = 0;
        int last = bytes.length - 1;
        String extra = "";
        if (code == 200 && range != null) {
            Matcher match = Pattern.compile("bytes=([0-9]{1,9})-([0-9]{0,9})").matcher(range);
            if (!match.matches()) {
                code = 416;
            } else {
                first = Integer.parseInt(match.group(1));
                if (!match.group(2).isEmpty()) last = Math.min(last, Integer.parseInt(match.group(2)));
                if (first > last) code = 416;
                else {
                    code = 206;
                    extra = "Content-Range: bytes " + first + "-" + last + "/" + bytes.length + "\r\n";
                }
            }
            if (code == 416) {
                extra = "Content-Range: bytes */" + bytes.length + "\r\n";
                first = 0;
                last = -1;
            }
        }
        int length = last - first + 1;
        String reason = code == 200 ? "OK" : code == 206 ? "Partial Content" : code == 404 ? "Not Found" :
            code == 416 ? "Range Not Satisfiable" : "Service Unavailable";
        out.write(("HTTP/1.1 " + code + " " + reason + "\r\nConnection: close\r\nAccept-Ranges: bytes\r\n" +
                "Content-Type: " + mime + "\r\nContent-Length: " + length + "\r\n" + extra + "\r\n")
                .getBytes(StandardCharsets.US_ASCII));
        if (!head && length > 0) out.write(bytes, first, length);
        out.flush();
    }

    @Override public void close() {
        closed = true;
        synchronized (preloaded) { preloaded.clear(); preloadedBytes = 0; }
        try { server.close(); } catch (IOException ignored) { }
        workers.shutdown();
    }
}
