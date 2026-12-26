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
    // build.ps1 writes Target: app.videro.ir, or this computer's dev server for a -Local test build.
    static final String ORIGIN = Target.ORIGIN;
    static final String AGENT = "VideroAndroid";
    private final String device;
    private final String agent;
    private final String build;
    private final VideoCache cache;

    NativeApi(String device, int versionCode, String build, VideoCache cache) {
        this.device = device;
        this.build = build;
        this.cache = cache;
        this.agent = AGENT + "/" + versionCode;
    }

    String agent() { return agent; }

    JSONObject catalog() throws Exception {
        return request("catalog", null);
    }

    /** A lesson to play. With a mini course's token it needs no license, and nothing of it is kept for offline. */
    JSONObject lesson(long id, String token) throws Exception {
        if (!token.isEmpty()) return request("lesson&id=" + id + "&c=" + token, null);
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

    /** Watch time for the publisher dashboard; failures are ignored, as on the web player. */
    void ping(long lesson, int seconds, boolean start) {
        try { request("ping", new JSONObject().put("id", lesson).put("seconds", seconds).put("start", start ? 1 : 0)); }
        catch (Exception ignored) { }
    }

    JSONObject examStart(long id) throws Exception {
        return request("exam_start", new JSONObject().put("id", id));
    }

    JSONObject examSubmit(long id, long attempt, org.json.JSONArray answers) throws Exception {
        return request("exam_submit", new JSONObject().put("id", id).put("attempt", attempt).put("answers", answers));
    }

    /** The picture of one exam question; only a viewer who may take the exam gets it. */
    byte[] examImage(long id, int question) throws Exception {
        return picture("/android-api.php?action=exam_image&id=" + id + "&q=" + question, 4 * 1024 * 1024);
    }

    /** A picture of the viewer's own conversation with a teacher. */
    byte[] chatImage(long message, int index) throws Exception {
        return picture("/android-api.php?action=chat_image&id=" + message + "&n=" + index, 12 * 1024 * 1024);
    }

    /** A course cover; the address comes from the server and is a public picture. */
    byte[] cover(String address) throws Exception {
        if (!address.startsWith("?page=cover&id=")) throw new IOException();
        return picture("/" + address, 12 * 1024 * 1024);
    }

    private byte[] picture(String address, int limit) throws Exception {
        HttpURLConnection conn = connect(new URL(ORIGIN + address));
        try {
            conn.setRequestProperty("X-Videro-Device", device);
            conn.setRequestProperty("X-Videro-Build", build);
            conn.setRequestProperty("User-Agent", agent);
            int status = conn.getResponseCode();
            if (status < 200 || status >= 300) throw new HttpFailure(status, "تصویر دریافت نشد.");
            return read(conn.getInputStream(), limit);
        } finally {
            conn.disconnect();
        }
    }

    /** A free mini course: its lessons, outline and the teacher's other ones. */
    JSONObject mini(String token) throws Exception {
        return request("mini&c=" + token, null);
    }

    JSONObject questions(long lesson) throws Exception {
        return request("questions&id=" + lesson, null);
    }

    JSONObject ask(long lesson, String question) throws Exception {
        return request("question_ask", new JSONObject().put("id", lesson).put("question", question));
    }

    void questionsSeen(long lesson) throws Exception {
        request("questions_seen", new JSONObject().put("id", lesson));
    }

    /** The viewer saw the window of an announcement, or opened its mini course. */
    void announcement(long course, boolean opened) throws Exception {
        request("announcement", new JSONObject().put("id", course).put("opened", opened));
    }

    JSONObject chat(long course) throws Exception {
        return request("chat&id=" + course, null);
    }

    /** Sends a message to the teacher with its pictures (JPG, PNG or WebP files). */
    JSONObject sendMessage(long course, String message, java.util.List<byte[]> pictures) throws Exception {
        String boundary = "videro" + Long.toHexString(System.nanoTime()) + "x" + Long.toHexString(Double.doubleToLongBits(Math.random()));
        ByteArrayOutputStream form = new ByteArrayOutputStream();
        form.write(("--" + boundary + "\r\nContent-Disposition: form-data; name=\"message\"\r\n\r\n" + message + "\r\n").getBytes(StandardCharsets.UTF_8));
        for (int i = 0; i < pictures.size(); i++) {
            form.write(("--" + boundary + "\r\nContent-Disposition: form-data; name=\"images[]\"; filename=\"" + (i + 1) +
                "\"\r\nContent-Type: application/octet-stream\r\n\r\n").getBytes(StandardCharsets.UTF_8));
            form.write(pictures.get(i));
            form.write("\r\n".getBytes(StandardCharsets.UTF_8));
        }
        form.write(("--" + boundary + "--\r\n").getBytes(StandardCharsets.UTF_8));
        return request("chat_send&id=" + course, "multipart/form-data; boundary=" + boundary, form.toByteArray());
    }

    void activate(String key) throws Exception {
        request("activate", new JSONObject().put("key", key));
    }

    String cookie() {
        return "xp_browser=" + device;
    }

    private JSONObject request(String action, JSONObject payload) throws Exception {
        return request(action, "application/json", payload == null ? null : payload.toString().getBytes(StandardCharsets.UTF_8));
    }

    private JSONObject request(String action, String mime, byte[] payload) throws Exception {
        HttpURLConnection conn = connect(new URL(ORIGIN + "/android-api.php?action=" + action));
        try {
            conn.setRequestProperty("X-Videro-Device", device);
            conn.setRequestProperty("X-Videro-Build", build);
            conn.setRequestProperty("User-Agent", agent);
            conn.setRequestProperty("Accept", "application/json");
            if (payload != null) {
                if (payload.length > 65536) conn.setReadTimeout(60000); // pictures on a slow line
                writeBody(conn, mime, payload);
            }
            int status = conn.getResponseCode();
            if (status < 200 || status >= 300) {
                String message = "پاسخ سرور ناموفق بود (HTTP " + status + ").";
                JSONObject body = null;
                try {
                    if (conn.getErrorStream() != null) {
                        body = new JSONObject(new String(read(conn.getErrorStream(), 32768), StandardCharsets.UTF_8));
                        message = body.optString("error", message);
                    }
                } catch (Exception ignored) { }
                throw new HttpFailure(status, message, body);
            }
            return new JSONObject(new String(read(conn.getInputStream(), 8 * 1024 * 1024), StandardCharsets.UTF_8));
        } finally {
            conn.disconnect();
        }
    }

    static HttpURLConnection connect(URL url) throws IOException {
        boolean localTest = Target.LOCAL && "http".equals(url.getProtocol()) && "127.0.0.1".equals(url.getHost());
        if (!"https".equals(url.getProtocol()) && !localTest) throw new IOException("ارتباط امن لازم است.");
        HttpURLConnection conn = (HttpURLConnection) url.openConnection();
        conn.setConnectTimeout(12000);
        conn.setReadTimeout(18000);
        conn.setInstanceFollowRedirects(false);
        conn.setUseCaches(false);
        conn.setRequestProperty("User-Agent", AGENT);
        return conn;
    }

    static void writeBody(HttpURLConnection conn, String mime, byte[] body) throws IOException {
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
        final JSONObject body;
        HttpFailure(int status, String message) { this(status, message, null); }
        HttpFailure(int status, String message, JSONObject body) {
            super(message);
            this.status = status;
            this.body = body;
        }
    }
}
