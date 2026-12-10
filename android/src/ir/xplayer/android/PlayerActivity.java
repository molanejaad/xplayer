package ir.xplayer.android;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.media.MediaPlayer;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.text.Html;
import android.text.InputType;
import android.view.Gravity;
import android.view.SurfaceHolder;
import android.view.SurfaceView;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.webkit.CookieManager;
import android.widget.Button;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.SeekBar;
import android.widget.TextView;
import java.io.IOException;
import java.security.SecureRandom;
import java.util.HashMap;
import java.util.Locale;
import java.util.Map;
import java.util.Random;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import org.json.JSONArray;
import org.json.JSONObject;

public final class PlayerActivity extends Activity {
    private static final int BG = Color.rgb(19, 14, 12);
    private static final int CARD = Color.rgb(40, 27, 21);
    private static final int MUTED = Color.rgb(216, 189, 173);
    private static final int ACCENT = Color.rgb(255, 164, 112);
    private final ExecutorService io = Executors.newSingleThreadExecutor();
    private final Handler timer = new Handler(Looper.getMainLooper());
    private SharedPreferences prefs;
    private NativeApi api;
    private VideoCache cache;
    private LinearLayout shell;
    private LinearLayout body;
    private LinearLayout toolbar;
    private JSONObject currentCourse;
    private JSONObject currentLesson;
    private JSONArray courses = new JSONArray();
    private MediaPlayer player;
    private HlsCacheStream stream;
    private SurfaceView surface;
    private SeekBar seek;
    private Button play;
    private TextView clock;
    private VideoWatermark watermark;
    private TextView playbackStatus;
    private JSONArray marks;
    private JSONArray markStyles;
    private String[] markPositions;
    private int markMargin;
    private int markEvery;
    private final Random watermarkRandom = new Random();
    private int watermarkStart;
    private boolean watermarkReplay;
    private int duration;
    private int watched;
    private int lastPosition;
    private int savedWatched;
    private int generation;
    private boolean prepared;
    private boolean dragging;
    private boolean seeking;
    private boolean renewing;
    private boolean full;
    private String progressKey;

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        getWindow().setStatusBarColor(BG);
        getWindow().setNavigationBarColor(BG);
        prefs = getSharedPreferences("native-xplayer", MODE_PRIVATE);
        cache = new VideoCache(getNoBackupFilesDir());
        int version;
        try { version = getPackageManager().getPackageInfo(getPackageName(), 0).versionCode; }
        catch (android.content.pm.PackageManager.NameNotFoundException error) { throw new IllegalStateException(error); }
        api = new NativeApi(device(), version, cache);
        loadCatalog();
    }

    private String device() {
        String previous = prefs.getString("device", "");
        if (previous.matches("[a-f0-9]{64}")) return previous;
        try {
            CookieManager jar = CookieManager.getInstance();
            for (String site : new String[]{ NativeApi.ORIGIN, "https://videro.ir" }) {
                String cookies = jar.getCookie(site);
                Matcher found = Pattern.compile("(?:^|;\\s*)xp_browser=([a-f0-9]{64})(?:;|$)")
                    .matcher(cookies == null ? "" : cookies);
                if (found.find()) {
                    previous = found.group(1);
                    break;
                }
            }
        } catch (RuntimeException ignored) { }
        if (!previous.matches("[a-f0-9]{64}")) {
            byte[] random = new byte[32];
            new SecureRandom().nextBytes(random);
            StringBuilder hex = new StringBuilder(64);
            for (byte value : random) hex.append(String.format(Locale.ROOT, "%02x", value & 255));
            previous = hex.toString();
        }
        prefs.edit().putString("device", previous).apply();
        return previous;
    }

    private int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    private GradientDrawable rounded(int color) {
        GradientDrawable shape = new GradientDrawable();
        shape.setColor(color);
        shape.setCornerRadius(dp(14));
        return shape;
    }

    private LinearLayout column() {
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        return box;
    }

    private LinearLayout row() {
        LinearLayout box = new LinearLayout(this);
        box.setGravity(Gravity.CENTER_VERTICAL);
        box.setOrientation(LinearLayout.HORIZONTAL);
        return box;
    }

    private TextView text(String value, int size, int color, boolean bold) {
        TextView view = new TextView(this);
        view.setText(value);
        view.setTextSize(size);
        view.setTextColor(color);
        view.setTextDirection(View.TEXT_DIRECTION_FIRST_STRONG);
        if (bold) view.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        view.setPadding(dp(6), dp(7), dp(6), dp(7));
        return view;
    }

    private Button button(String label, boolean primary, Runnable action) {
        Button view = new Button(this);
        view.setAllCaps(false);
        view.setText(label);
        view.setTextColor(primary ? BG : Color.WHITE);
        view.setBackground(rounded(primary ? ACCENT : CARD));
        view.setMinimumHeight(dp(44));
        view.setPadding(dp(13), dp(4), dp(13), dp(4));
        view.setOnClickListener(v -> action.run());
        return view;
    }

    private void add(LinearLayout container, View view) {
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        params.bottomMargin = dp(8);
        container.addView(view, params);
    }

    private void addRow(LinearLayout container, View view) {
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1);
        params.setMarginEnd(dp(6));
        container.addView(view, params);
    }

    private void screen(String title, boolean scroll, Runnable back) {
        shell = column();
        shell.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
        shell.setBackgroundColor(BG);
        shell.setOnApplyWindowInsetsListener((view, insets) -> {
            view.setPadding(insets.getSystemWindowInsetLeft() + dp(14), insets.getSystemWindowInsetTop() + dp(8),
                insets.getSystemWindowInsetRight() + dp(14), insets.getSystemWindowInsetBottom() + dp(8));
            return insets;
        });
        setContentView(shell);
        shell.requestApplyInsets();
        toolbar = row();
        TextView heading = text(title, 23, Color.WHITE, true);
        heading.setMaxLines(2);
        addRow(toolbar, heading);
        if (back != null) toolbar.addView(button("بازگشت", false, back));
        add(shell, toolbar);
        body = column();
        if (scroll) {
            ScrollView view = new ScrollView(this);
            view.setFillViewport(true);
            view.addView(body);
            shell.addView(view, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        } else {
            shell.addView(body, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        }
    }

    private void loadCatalog() {
        closePlayback();
        currentCourse = currentLesson = null;
        screen("ویدرو", true, null);
        add(body, text("در حال دریافت دوره‌ها…", 16, MUTED, false));
        final int request = generation;
        io.execute(() -> {
            try {
                JSONArray loaded = api.catalog().getJSONArray("courses");
                cache.save(0, "offline", "catalog", loaded.toString().getBytes(java.nio.charset.StandardCharsets.UTF_8));
                runOnUiThread(() -> {
                    if (!visible(request)) return;
                    courses = loaded;
                    showCourses(null);
                });
            } catch (Exception error) {
                JSONArray saved = null;
                if (error instanceof IOException && !(error instanceof NativeApi.HttpFailure)) {
                    try {
                        byte[] bytes = cache.load(0, "offline", "catalog");
                        if (bytes != null) saved = new JSONArray(new String(bytes, java.nio.charset.StandardCharsets.UTF_8));
                    } catch (Exception ignored) { }
                }
                final JSONArray offline = saved;
                runOnUiThread(() -> {
                    if (!visible(request) || requireUpdate(error)) return;
                    if (offline != null) courses = offline;
                    showCourses(offline == null ? message(error) : "آفلاین · فقط جلسه‌های ذخیره‌شده با مجوز معتبر پخش می‌شوند.");
                });
            }
        });
    }

    private boolean requireUpdate(Exception error) {
        if (!(error instanceof NativeApi.HttpFailure) || ((NativeApi.HttpFailure) error).status != 426) return false;
        closePlayback();
        courses = new JSONArray();
        currentCourse = currentLesson = null;
        screen("به‌روزرسانی لازم است", true, null);
        add(body, text(error.getMessage(), 16, MUTED, false));
        add(body, button("به‌روزرسانی", true, () -> {
            try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse("https://videro.ir/#download-android"))); }
            catch (android.content.ActivityNotFoundException ignored) {
                add(body, text("https://videro.ir/#download-android", 15, ACCENT, false));
            }
        }));
        return true;
    }

    private void showCourses(String error) {
        closePlayback();
        currentCourse = currentLesson = null;
        screen("دوره‌های من", true, null);
        LinearLayout actions = row();
        addRow(actions, button("فعال‌سازی لایسنس", true, this::activation));
        addRow(actions, button("همگام‌سازی", false, this::loadCatalog));
        add(body, actions);
        if (error != null) add(body, text(error, 15, ACCENT, false));
        if (courses.length() == 0) add(body, text("برای افزودن دوره، کلید لایسنس رو وارد کن.", 16, MUTED, false));
        for (int i = 0; i < courses.length(); i++) {
            JSONObject course = courses.optJSONObject(i);
            if (course == null) continue;
            LinearLayout panel = column();
            panel.setPadding(dp(10), dp(8), dp(10), dp(8));
            panel.setBackground(rounded(CARD));
            add(panel, button(course.optString("title"), false, () -> showCourse(course)));
            add(panel, text("روی دستگاه: " + bytes(cache.bytes(course.optLong("id"))), 14, MUTED, false));
            add(body, panel);
        }
    }

    private void activation() {
        EditText key = new EditText(this);
        key.setSingleLine(true);
        key.setHint("XP-…");
        key.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS);
        key.setTextDirection(View.TEXT_DIRECTION_LTR);
        AlertDialog dialog = new AlertDialog.Builder(this).setTitle("فعال‌سازی لایسنس").setView(key)
            .setPositiveButton("فعال‌سازی", null).setNegativeButton("بستن", null).create();
        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String value = key.getText().toString().trim();
            if (value.isEmpty()) { key.setError("کلید را وارد کن."); return; }
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            io.execute(() -> {
                try {
                    api.activate(value);
                    runOnUiThread(() -> { if (!isFinishing()) { dialog.dismiss(); loadCatalog(); } });
                } catch (Exception error) {
                    runOnUiThread(() -> {
                        if (!dialog.isShowing()) return;
                        if (requireUpdate(error)) { dialog.dismiss(); return; }
                        key.setError(message(error));
                        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                    });
                }
            });
        }));
        dialog.show();
    }

    private void showCourse(JSONObject course) {
        closePlayback();
        currentCourse = course;
        currentLesson = null;
        screen(course.optString("title"), true, () -> showCourses(null));
        long id = course.optLong("id");
        add(body, text("روی دستگاه: " + bytes(cache.bytes(id)), 15, MUTED, false));
        if (cache.bytes(id) > 0) add(body, button("پاک‌کردن کش دوره", false, () ->
            new AlertDialog.Builder(this).setTitle("پاک‌کردن فایل‌های ذخیره‌شدهٔ دوره؟")
                .setNegativeButton("لغو", null).setPositiveButton("پاک‌کردن", (dialog, which) -> {
                    boolean cleared = cache.clear(id);
                    showCourse(course);
                    if (!cleared) add(body, text("پاک‌کردن بخشی از کش ممکن نبود.", 14, ACCENT, false));
                }).show()));
        addDescription(course.optString("description"));
        String contact = course.optString("contact");
        if (!contact.isEmpty()) add(body, text("پشتیبانی: " + contact, 14, MUTED, false));
        JSONArray chapters = course.optJSONArray("chapters");
        if (chapters == null) return;
        for (int i = 0; i < chapters.length(); i++) {
            JSONObject chapter = chapters.optJSONObject(i);
            if (chapter == null) continue;
            JSONArray lessons = chapter.optJSONArray("lessons");
            if (lessons == null) continue;
            LinearLayout parts = column();
            parts.setVisibility(i == 0 ? View.VISIBLE : View.GONE);
            add(body, button(chapter.optString("title") + " · " + lessons.length() + " جلسه", false,
                () -> parts.setVisibility(parts.getVisibility() == View.VISIBLE ? View.GONE : View.VISIBLE)));
            for (int n = 0; n < lessons.length(); n++) {
                JSONObject lesson = lessons.optJSONObject(n);
                if (lesson == null) continue;
                if (lesson.optBoolean("allowed")) add(parts, button(lesson.optString("title"), false, () -> openLesson(course, lesson)));
                else {
                    add(parts, text(lesson.optString("title") + " · قفل‌شده", 16, MUTED, true));
                    if (!lesson.optString("description").isEmpty())
                        add(parts, text(lesson.optString("description"), 15, MUTED, false));
                    if (!contact.isEmpty()) add(parts, text("راه تماس برای دسترسی: " + contact, 14, MUTED, false));
                }
            }
            add(body, parts);
        }
    }

    private void addDescription(String value) {
        if (!value.isEmpty()) add(body, text(value, 15, MUTED, false));
    }

    private void openLesson(JSONObject course, JSONObject lesson) {
        closePlayback();
        currentCourse = course;
        currentLesson = lesson;
        screen(lesson.optString("title"), true, () -> showCourse(course));
        add(body, text("در حال آماده‌سازی جلسه…", 16, MUTED, false));
        int request = generation;
        long id = lesson.optLong("id");
        io.execute(() -> {
            HlsCacheStream opened = null;
            try {
                boolean offline = false;
                JSONObject payload;
                try {
                    payload = api.lesson(id);
                } catch (NativeApi.HttpFailure denied) {
                    throw denied;
                } catch (IOException unavailable) {
                    byte[] saved = cache.load(0, "offline", "lesson-" + id);
                    if (saved == null) throw unavailable;
                    payload = new JSONObject(new String(saved, java.nio.charset.StandardCharsets.UTF_8));
                    long now = System.currentTimeMillis() / 1000;
                    if (now < payload.optLong("offline_checked_at") - 300 || now >= payload.optLong("offline_until"))
                        throw new IOException("مهلت آفلاین تمام شده است. یک بار آنلاین پخش کنید.");
                    offline = true;
                }
                final JSONObject content = payload;
                String kind = content.optString("kind");
                if (kind.equals("hls") && !content.optString("state").equals("ready")) {
                    throw new IOException(content.optString("state").equals("processing")
                        ? "ویدئو هنوز در حال آماده‌سازی است." : "آماده‌سازی ویدئو ناموفق بود.");
                }
                if (kind.equals("hls")) opened = new HlsCacheStream(api, cache, course.optLong("id"), id, content, offline);
                final HlsCacheStream result = opened;
                runOnUiThread(() -> {
                    if (!visible(request)) { if (result != null) result.close(); return; }
                    stream = result;
                    if (kind.equals("hls") || kind.equals("video")) showPlayer(course, lesson, content);
                    else showContent(course, lesson, content);
                });
            } catch (Exception error) {
                if (opened != null) opened.close();
                runOnUiThread(() -> {
                    if (!visible(request) || requireUpdate(error)) return;
                    body.removeAllViews();
                    add(body, text(message(error), 16, ACCENT, false));
                    add(body, button("تلاش دوباره", true, () -> openLesson(course, lesson)));
                });
            }
        });
    }

    private void showContent(JSONObject course, JSONObject lesson, JSONObject content) {
        screen(lesson.optString("title"), true, () -> showCourse(course));
        addDescription(lesson.optString("description"));
        if (content.optString("kind").equals("text")) {
            TextView rich = text("", 17, Color.WHITE, false);
            rich.setGravity(Gravity.TOP | Gravity.RIGHT);
            rich.setTextDirection(View.TEXT_DIRECTION_FIRST_STRONG_RTL);
            rich.setLineSpacing(dp(4), 1f);
            rich.setText(Html.fromHtml(content.optString("body"), Html.FROM_HTML_MODE_COMPACT));
            add(body, rich);
        } else {
            add(body, button("باز کردن لینک", true, () -> openLink(content.optString("url"))));
        }
    }

    private void openLink(String value) {
        Uri uri = Uri.parse(value);
        if (!"https".equalsIgnoreCase(uri.getScheme()) && !"http".equalsIgnoreCase(uri.getScheme())) return;
        try { startActivity(new Intent(Intent.ACTION_VIEW, uri)); }
        catch (RuntimeException error) { add(body, text("مرورگری برای باز کردن لینک پیدا نشد.", 15, ACCENT, false)); }
    }

    private void showPlayer(JSONObject course, JSONObject lesson, JSONObject content) {
        screen(lesson.optString("title"), false, () -> showCourse(course));
        progressKey = "watched:" + lesson.optLong("id");
        watched = savedWatched = prefs.getInt(progressKey, 0);
        lastPosition = prefs.getInt(progressKey + ":resume", 0);
        surface = new SurfaceView(this);
        boolean allowRecording = content.optBoolean("allow_recording");
        if (allowRecording) getWindow().clearFlags(WindowManager.LayoutParams.FLAG_SECURE);
        surface.setSecure(!allowRecording);
        FrameLayout frame = new FrameLayout(this);
        frame.setBackgroundColor(Color.BLACK);
        frame.addView(surface, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        watermark = new VideoWatermark(this);
        watermark.setTextSize(13);
        watermark.setTextColor(Color.WHITE);
        watermark.setTypeface(Typeface.DEFAULT_BOLD);
        watermark.setPadding(dp(6), dp(3), dp(6), dp(3));
        watermark.setBackground(rounded(0x66000000));
        watermark.setVisibility(View.GONE);
        frame.addView(watermark, new FrameLayout.LayoutParams(-2, -2, Gravity.TOP | Gravity.START));
        JSONObject mark = content.optJSONObject("watermark");
        marks = mark == null ? null : mark.optJSONArray("texts");
        markEvery = mark == null ? 15 : Math.max(5, mark.optInt("interval_seconds", 15));
        JSONObject appearance = mark == null ? null : mark.optJSONObject("appearance");
        markStyles = appearance == null ? null : appearance.optJSONArray("styles");
        markMargin = appearance == null ? 12 : appearance.optInt("margin", 12);
        JSONArray positions = appearance == null ? null : appearance.optJSONArray("positions");
        markPositions = new String[]{"top-right", "top-center", "top-left", "middle-right", "middle-center",
            "middle-left", "bottom-right", "bottom-center", "bottom-left"};
        if (positions != null && positions.length() > 0) {
            markPositions = new String[positions.length()];
            for (int i = 0; i < markPositions.length; i++) markPositions[i] = positions.optString(i);
        }
        watermarkStart = watermarkRandom.nextInt(markPositions.length);
        watermarkReplay = false;
        body.addView(frame, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));

        playbackStatus = text("در حال دریافت ویدئو…", 14, MUTED, false);
        add(body, playbackStatus);
        clock = text("۰:۰۰", 14, MUTED, false);
        add(body, clock);
        seek = new SeekBar(this);
        seek.setLayoutDirection(View.LAYOUT_DIRECTION_LTR);
        seek.setEnabled(false);
        seek.setOnSeekBarChangeListener(new SeekBar.OnSeekBarChangeListener() {
            @Override public void onStartTrackingTouch(SeekBar bar) { dragging = true; }
            @Override public void onProgressChanged(SeekBar bar, int target, boolean user) {
                if (!user || !prepared) return;
                int safe = Math.min(target, watched);
                if (safe != target) bar.setProgress(safe);
                updateClock(safe);
                if (!dragging) moveTo(safe);
            }
            @Override public void onStopTrackingTouch(SeekBar bar) {
                dragging = false;
                moveTo(bar.getProgress());
            }
        });
        add(body, seek);
        LinearLayout controls = row();
        play = button("پخش", true, this::togglePlay);
        play.setEnabled(false);
        addRow(controls, play);
        addRow(controls, button("۱۰ ثانیه عقب", false, () -> moveTo(lastPosition - 10000)));
        addRow(controls, button("تمام‌صفحه", false, this::toggleFullscreen));
        add(body, controls);
        surface.getHolder().addCallback(new SurfaceHolder.Callback() {
            @Override public void surfaceCreated(SurfaceHolder holder) {
                if (player != null) player.setDisplay(holder);
            }
            @Override public void surfaceChanged(SurfaceHolder holder, int format, int width, int height) { }
            @Override public void surfaceDestroyed(SurfaceHolder holder) { if (player != null) player.setDisplay(null); }
        });
        prepare(content);
    }

    private void prepare(JSONObject content) {
        try {
            player = new MediaPlayer();
            if (surface.getHolder().getSurface().isValid()) player.setDisplay(surface.getHolder());
            if (stream != null) player.setDataSource(stream.url());
            else {
                String url = content.getString("url");
                if (url.startsWith("/?page=media&id=")) {
                    Map<String, String> headers = new HashMap<>();
                    headers.put("Cookie", api.cookie());
                    headers.put("User-Agent", api.agent());
                    player.setDataSource(this, Uri.parse(NativeApi.ORIGIN + url), headers);
                } else if (url.startsWith("https://")) player.setDataSource(url);
                else throw new IOException("لینک مستقیم باید از HTTPS استفاده کند.");
            }
            player.setVideoScalingMode(MediaPlayer.VIDEO_SCALING_MODE_SCALE_TO_FIT);
            player.setOnPreparedListener(media -> {
                if (media != player) return;
                prepared = true;
                duration = Math.max(0, media.getDuration());
                if (duration > 0) watched = Math.min(watched, duration);
                seek.setMax(Math.max(1, duration));
                seek.setEnabled(duration > 0);
                play.setEnabled(true);
                if (lastPosition > 0) moveTo(lastPosition);
                playbackStatus.setText(stream == null ? "پخش مستقیم" : "پخش با کش خصوصی ویدرو");
                updateClock(lastPosition);
                timer.removeCallbacks(tick);
                timer.post(tick);
            });
            player.setOnSeekCompleteListener(media -> {
                if (media != player) return;
                seeking = false;
                if (media.getCurrentPosition() > watched + 1000) {
                    seeking = true;
                    media.seekTo(watched, MediaPlayer.SEEK_PREVIOUS_SYNC);
                }
            });
            player.setOnCompletionListener(media -> {
                if (media != player) return;
                watermarkReplay = true;
                if (stream != null) stream.setCacheWriting(false);
                lastPosition = media.getCurrentPosition();
                if (duration > 0 && lastPosition >= duration - 2000) watched = Math.max(watched, duration);
                rememberPosition();
                play.setText("پخش");
            });
            player.setOnInfoListener((media, code, extra) -> {
                if (media == player && code == MediaPlayer.MEDIA_INFO_BUFFERING_START) playbackStatus.setText("در حال دریافت بخش بعدی…");
                if (media == player && code == MediaPlayer.MEDIA_INFO_BUFFERING_END) playbackStatus.setText("آمادهٔ پخش");
                return false;
            });
            player.setOnErrorListener((media, what, extra) -> {
                if (media == player) playbackFailed("پخش قطع شد. اتصال یا دسترسی رو بررسی و دوباره تلاش کن.");
                return true;
            });
            player.prepareAsync();
        } catch (Exception error) {
            playbackFailed(message(error));
        }
    }

    private void moveTo(int target) {
        if (!prepared || player == null) return;
        lastPosition = Math.max(0, Math.min(target, watched));
        seeking = true;
        player.seekTo(lastPosition, MediaPlayer.SEEK_CLOSEST);
        seek.setProgress(lastPosition);
    }

    private void togglePlay() {
        if (!prepared || player == null) return;
        if (player.isPlaying()) {
            player.pause();
            if (stream != null) stream.setCacheWriting(false);
            play.setText("پخش");
            rememberPosition();
        } else {
            if (watermarkReplay && markPositions.length > 1) {
                watermarkStart = (watermarkStart + 1 + watermarkRandom.nextInt(markPositions.length - 1)) % markPositions.length;
                watermarkReplay = false;
            }
            if (duration > 0 && lastPosition >= duration) moveTo(0);
            if (stream != null) stream.setCacheWriting(true);
            player.start();
            play.setText("توقف");
        }
    }

    private final Runnable tick = new Runnable() {
        @Override public void run() {
            if (!prepared || player == null) return;
            if (stream != null && stream.expired()) {
                playbackFailed("مهلت پخش تمام شد. برای اعتبارسنجی دوباره تلاش کن.");
                return;
            }
            if (stream != null && stream.renewalDue() && !renewing) renewStream();
            try {
                int position = player.getCurrentPosition();
                if (player.isPlaying() && !seeking) {
                    watched = Math.max(watched, position);
                    if (watched - savedWatched > 3000) rememberPosition();
                }
                if (!dragging) {
                    lastPosition = position;
                    seek.setSecondaryProgress(watched);
                    seek.setProgress(position);
                    updateClock(position);
                }
                rotateWatermark(position);
            } catch (IllegalStateException error) {
                playbackFailed("پخش ویدئو متوقف شد.");
                return;
            }
            timer.postDelayed(this, 500);
        }
    };

    private void renewStream() {
        final HlsCacheStream current = stream;
        final int request = generation;
        renewing = true;
        io.execute(() -> {
            Exception failure = null;
            try { current.refresh(); }
            catch (Exception error) { failure = error; }
            final Exception result = failure;
            runOnUiThread(() -> {
                if (!visible(request)) return;
                renewing = false;
                if (requireUpdate(result)) return;
                if (result instanceof NativeApi.HttpFailure && ((NativeApi.HttpFailure) result).status == 403)
                    playbackFailed(message(result));
            });
        });
    }

    private void rotateWatermark(int position) {
        if (marks == null || marks.length() == 0) return;
        int index = Math.max(0, position / (markEvery * 1000));
        watermark.setVisibility(View.VISIBLE);
        int mark = index % marks.length();
        watermark.setText(marks.optString(mark));
        JSONObject style = markStyles == null ? null : markStyles.optJSONObject(mark);
        watermark.setAlpha(style == null ? 1f : Math.max(0, Math.min(100, style.optInt("opacity", 100))) / 100f);
        if (style != null) {
            watermark.setTextColor(Color.parseColor(style.optString("color")));
            watermark.setTextSize(style.optInt("size", 18));
            int weight = style.optInt("weight", 600);
            watermark.setTypeface(android.os.Build.VERSION.SDK_INT >= 28 ? Typeface.create(Typeface.DEFAULT, weight, false) :
                Typeface.create(Typeface.DEFAULT, weight >= 600 ? Typeface.BOLD : Typeface.NORMAL));
            watermark.setOutline(dp(style.optInt("stroke", 1)), Color.parseColor(style.optString("stroke_color")));
        }
        FrameLayout.LayoutParams params = (FrameLayout.LayoutParams) watermark.getLayoutParams();
        String positionName = markPositions[(watermarkStart + index) % markPositions.length];
        int vertical = positionName.startsWith("top-") ? Gravity.TOP : positionName.startsWith("bottom-") ? Gravity.BOTTOM : Gravity.CENTER_VERTICAL;
        int horizontal = positionName.endsWith("-right") ? Gravity.RIGHT : positionName.endsWith("-left") ? Gravity.LEFT : Gravity.CENTER_HORIZONTAL;
        int gravity = vertical | horizontal;
        int margin = dp(markMargin);
        if (params.gravity != gravity || params.leftMargin != margin) {
            params.gravity = gravity;
            params.setMargins(margin, margin, margin, margin);
            watermark.setLayoutParams(params);
        }
    }

    private void updateClock(int position) {
        clock.setText(time(position) + " / " + time(duration) + "    ·    جابه‌جایی تا " + time(watched));
    }

    private void rememberPosition() {
        if (progressKey == null) return;
        prefs.edit().putInt(progressKey, watched).putInt(progressKey + ":resume", Math.min(lastPosition, watched)).apply();
        savedWatched = watched;
    }

    private void playbackFailed(String error) {
        final JSONObject course = currentCourse;
        final JSONObject lesson = currentLesson;
        closePlayback();
        screen(lesson.optString("title"), true, () -> showCourse(course));
        add(body, text(error, 15, ACCENT, false));
        add(body, button("تلاش دوباره", true, () -> openLesson(course, lesson)));
    }

    private void toggleFullscreen() {
        full = !full;
        toolbar.setVisibility(full ? View.GONE : View.VISIBLE);
        getWindow().getDecorView().setSystemUiVisibility(full ? View.SYSTEM_UI_FLAG_FULLSCREEN |
            View.SYSTEM_UI_FLAG_HIDE_NAVIGATION | View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY : 0);
        shell.requestApplyInsets();
    }

    private void closePlayback() {
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        generation++;
        if (full) toggleFullscreen();
        timer.removeCallbacks(tick);
        rememberPosition();
        progressKey = null;
        prepared = dragging = renewing = seeking = false;
        duration = watched = lastPosition = savedWatched = 0;
        if (player != null) {
            MediaPlayer old = player;
            player = null;
            old.release();
        }
        if (stream != null) {
            stream.close();
            stream = null;
        }
    }

    private boolean visible(int request) { return generation == request && !isFinishing() && !isDestroyed(); }

    private static String time(int millis) {
        int seconds = millis / 1000;
        return seconds >= 3600 ? String.format(Locale.ROOT, "%d:%02d:%02d", seconds / 3600, seconds / 60 % 60, seconds % 60)
            : String.format(Locale.ROOT, "%d:%02d", seconds / 60, seconds % 60);
    }

    private static String bytes(long length) {
        if (length == 0) return "۰ مگابایت";
        if (length < 1024 * 1024) return String.format(Locale.ROOT, "%.0f کیلوبایت", length / 1024.0);
        return String.format(Locale.ROOT, "%.1f مگابایت", length / (1024.0 * 1024));
    }

    private static String message(Exception error) {
        if (error instanceof NativeApi.HttpFailure) return error.getMessage();
        if (error instanceof IOException && error.getMessage() != null && error.getMessage().matches(".*[آ-ی].*"))
            return error.getMessage();
        return "ارتباط یا پخش ناموفق بود. دوباره تلاش کن.";
    }

    @Override public void onBackPressed() {
        if (full) toggleFullscreen();
        else if (currentLesson != null) showCourse(currentCourse);
        else if (currentCourse != null) showCourses(null);
        else super.onBackPressed();
    }

    @Override protected void onPause() {
        if (prepared && player != null && player.isPlaying()) {
            player.pause();
            if (stream != null) stream.setCacheWriting(false);
            play.setText("پخش");
            rememberPosition();
        }
        super.onPause();
    }

    @Override protected void onDestroy() {
        closePlayback();
        io.shutdownNow();
        super.onDestroy();
    }
}
