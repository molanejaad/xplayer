package ir.xplayer.android;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import org.json.JSONObject;

final class NativeApi {
    static final String ORIGIN = "https://app.videro.ir";
    static final String AGENT = "VideroAndroid";
    private final String device;
    private final String agent;
    private final VideoCache cache;

    NativeApi(String device, int versionCode, VideoCache cache) {
        this.device = device;
        this.cache = cache;
        this.agent = AGENT + "/" + versionCode;
    }

    String agent() { return agent; }

    JSONObject catalog() throws Exception {
        return request("catalog", null);
    }

    JSONObject lesson(long id) throws Exception {
        try {
            JSONObject lesson = request("lesson&id=" + id, null);
            if (lesson.optLong("offline_until") > lesson.optLong("offline_checked_at")) {
                JSONObject ticket = new JSONObject(lesson.toString());
                ticket.remove("session");
                ticket.remove("token");
                cache.save(0, "offline", "lesson-" + id, ticket.toString().getBytes(StandardCharsets.UTF_8));
            } else cache.forget(id);
            return lesson;
        } catch (HttpFailure denied) {
            if (denied.status == 401 || denied.status == 403 || denied.status == 404 || denied.status == 426) cache.forget(id);
            throw denied;
        }
    }

    void activate(String key) throws Exception {
        request("activate", new JSONObject().put("key", key));
    }

    String cookie() {
        return "xp_browser=" + device;
    }

    private JSONObject request(String action, JSONObject payload) throws Exception {
        HttpURLConnection conn = connect(new URL(ORIGIN + "/android-api.php?action=" + action));
        try {
            conn.setRequestProperty("X-Videro-Device", device);
            conn.setRequestProperty("User-Agent", agent);
            conn.setRequestProperty("Accept", "application/json");
            if (payload != null) {
                writeBody(conn, "application/json", payload.toString());
            }
            int status = conn.getResponseCode();
            if (status < 200 || status >= 300) {
                String message = "پاسخ سرور ناموفق بود (HTTP " + status + ").";
                try {
                    if (conn.getErrorStream() != null) {
                        message = new JSONObject(new String(read(conn.getErrorStream(), 32768),
                                StandardCharsets.UTF_8)).optString("error", message);
                    }
                } catch (Exception ignored) { }
                throw new HttpFailure(status, message);
            }
            return new JSONObject(new String(read(conn.getInputStream(), 8 * 1024 * 1024), StandardCharsets.UTF_8));
        } finally {
            conn.disconnect();
        }
    }

    static HttpURLConnection connect(URL url) throws IOException {
        if (!"https".equals(url.getProtocol())) throw new IOException("ارتباط امن لازم است.");
        HttpURLConnection conn = (HttpURLConnection) url.openConnection();
        conn.setConnectTimeout(12000);
        conn.setReadTimeout(18000);
        conn.setInstanceFollowRedirects(false);
        conn.setUseCaches(false);
        conn.setRequestProperty("User-Agent", AGENT);
        return conn;
    }

    static void writeBody(HttpURLConnection conn, String mime, String value) throws IOException {
        byte[] body = value.getBytes(StandardCharsets.UTF_8);
        conn.setRequestMethod("POST");
        conn.setRequestProperty("Content-Type", mime);
        conn.setFixedLengthStreamingMode(body.length);
        conn.setDoOutput(true);
        try (OutputStream out = conn.getOutputStream()) {
            out.write(body);
        }
    }

    static byte[] read(InputStream input, int limit) throws IOException {
        try (InputStream in = input; ByteArrayOutputStream out = new ByteArrayOutputStream()) {
            byte[] buffer = new byte[16384];
            for (int length; (length = in.read(buffer)) != -1;) {
                if (out.size() + length > limit) throw new IOException("پاسخ از حد مجاز بزرگ‌تر است.");
                out.write(buffer, 0, length);
            }
            return out.toByteArray();
        }
    }

    static final class HttpFailure extends IOException {
        final int status;
        HttpFailure(int status, String message) {
            super(message);
            this.status = status;
        }
    }
}
