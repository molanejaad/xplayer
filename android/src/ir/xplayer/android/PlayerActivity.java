package ir.xplayer.android;

import android.app.Activity;
import android.app.AlertDialog;
import android.app.PendingIntent;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.ActivityInfo;
import android.content.pm.PackageInstaller;
import android.content.res.ColorStateList;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.media.MediaPlayer;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.os.SystemClock;
import android.provider.Settings;
import android.text.Html;
import android.text.InputType;
import android.text.TextUtils;
import android.view.Gravity;
import android.view.SurfaceHolder;
import android.util.TypedValue;
import android.view.SurfaceView;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.webkit.CookieManager;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.SeekBar;
import android.widget.TextView;
import android.widget.Toast;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.security.MessageDigest;
import java.security.SecureRandom;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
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
    // The colors of the Videro website (style.css).
    static final int BG = 0xfff2f4f9;
    static final int SURFACE = Color.WHITE;
    static final int LINE = 0xffe4e7f0;
    static final int TEXT = 0xff0f1533;
    static final int NAVY = 0xff0c1a5a;
    static final int NAVY900 = 0xff071040;
    static final int NAVY50 = 0xffeef1fb;
    static final int MUTED = 0xff646b85;
    static final int FAINT = 0xff9aa0b6;
    static final int ORANGE = 0xffff5a00;
    static final int RED = 0xffcf2e3e;
    static final int GREEN = 0xff0c8a5c;
    private static final float[] SPEEDS = {1f, 1.25f, 1.5f, 1.75f, 2f, 0.75f};
    private static final String INSTALL_STATUS = "ir.xplayer.android.INSTALL_STATUS";
    private static final String DOWNLOAD_PAGE = "https://videro.ir/?page=home#downloads";
    private final ExecutorService io = Executors.newSingleThreadExecutor();
    private final ExecutorService pings = Executors.newSingleThreadExecutor();
    // Questions, messages and pictures, so they never wait for a lesson that is opening.
    private final ExecutorService talks = Executors.newFixedThreadPool(3);
    private final Handler timer = new Handler(Looper.getMainLooper());
    private SharedPreferences prefs;
    NativeApi api;
    private VideoCache cache;
    private LinearLayout shell;
    // Chapter drawers the viewer opened; everything starts closed.
    private final java.util.HashSet<Long> openChapters = new java.util.HashSet<>();
    private LinearLayout body;
    private LinearLayout toolbar;
    private JSONObject currentCourse;
    private JSONObject currentLesson;
    private JSONArray courses = new JSONArray();
    // New courses the viewer's teachers announced: one window at most, and small lines above the course list.
    private JSONArray announced = new JSONArray();
    // The course page a mini course was opened from, to go back to it.
    private JSONObject miniFrom;
    private Sheet sheet;
    private android.app.Dialog window;
    private ChatSheet chat;
    private MediaPlayer player;
    private HlsCacheStream stream;
    private SurfaceView surface;
    private AspectFrame frame;
    // The control bar and the box it lives in outside fullscreen. In fullscreen it sits over the picture instead,
    // and slides down after a few seconds of playback without a touch.
    private LinearLayout controls;
    private LinearLayout playerBox;
    private boolean controlsShown = true;
    private final Runnable hideControls = () -> setControlsShown(false);
    private View info;
    private SeekBar seek;
    private IconButton play;
    private IconButton fullscreen;
    private TextView speed;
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
    private int lastPosition;
    private int generation;
    private int speedIndex;
    private boolean prepared;
    private boolean dragging;
    private boolean renewing;
    private boolean full;
    private String progressKey;
    // Watch time for the publisher dashboard, counted like the web player: only time actually played.
    private long lessonId;
    private double watchedSeconds;
    private long lastTickAt;
    private boolean pingStarted;
    // The mandatory update.
    private JSONObject update;
    private ProgressBar updateBar;
    private TextView updateStatus;
    private TextView updateButton;
    private boolean updating;
    private boolean waitingForInstallPermission;
    // Vazirmatn, the site's font (res/font, SIL Open Font License).
    static Typeface regular = Typeface.DEFAULT;
    static Typeface bold = Typeface.DEFAULT_BOLD;

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        getWindow().setStatusBarColor(BG);
        getWindow().setNavigationBarColor(BG);
        getWindow().getDecorView().setSystemUiVisibility(lightBars());
        try {
            regular = getResources().getFont(getResources().getIdentifier("vazirmatn_regular", "font", getPackageName()));
            bold = getResources().getFont(getResources().getIdentifier("vazirmatn_bold", "font", getPackageName()));
        } catch (RuntimeException ignored) { }
        prefs = getSharedPreferences("native-xplayer", MODE_PRIVATE);
        cache = new VideoCache(getNoBackupFilesDir());
        int version;
        try { version = getPackageManager().getPackageInfo(getPackageName(), 0).versionCode; }
        catch (android.content.pm.PackageManager.NameNotFoundException error) { throw new IllegalStateException(error); }
        api = new NativeApi(device(), version, signer(), cache);
        new File(getCacheDir(), "update.apk").delete();
        loadCatalog();
    }

    /** SHA-256 of the certificate this app was signed with: a rebuilt (changed) app can't carry Videro's. */
    private String signer() {
        try {
            android.content.pm.Signature[] signatures;
            if (Build.VERSION.SDK_INT >= 28) {
                android.content.pm.SigningInfo info = getPackageManager().getPackageInfo(getPackageName(),
                    android.content.pm.PackageManager.GET_SIGNING_CERTIFICATES).signingInfo;
                signatures = info.hasMultipleSigners() ? info.getApkContentsSigners() : info.getSigningCertificateHistory();
            } else {
                signatures = getPackageManager().getPackageInfo(getPackageName(),
                    android.content.pm.PackageManager.GET_SIGNATURES).signatures;
            }
            byte[] digest = java.security.MessageDigest.getInstance("SHA-256").digest(signatures[signatures.length - 1].toByteArray());
            StringBuilder hex = new StringBuilder();
            for (byte b : digest) hex.append(String.format(java.util.Locale.ROOT, "%02x", b));
            return hex.toString();
        } catch (Exception error) {
            return "";
        }
    }

    static int lightBars() {
        int flags = View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR;
        if (Build.VERSION.SDK_INT >= 26) flags |= View.SYSTEM_UI_FLAG_LIGHT_NAVIGATION_BAR;
        return flags;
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

    // ---------- Building blocks, styled like the site ----------

    int dp(float value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    GradientDrawable rounded(int color, float radius, int stroke) {
        GradientDrawable shape = new GradientDrawable();
        shape.setColor(color);
        shape.setCornerRadius(dp(radius));
        if (stroke != 0) shape.setStroke(dp(1), stroke);
        return shape;
    }

    LinearLayout column() {
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        return box;
    }

    LinearLayout row() {
        LinearLayout box = new LinearLayout(this);
        box.setGravity(Gravity.CENTER_VERTICAL);
        box.setOrientation(LinearLayout.HORIZONTAL);
        return box;
    }

    LinearLayout card() {
        LinearLayout box = column();
        box.setBackground(rounded(SURFACE, 16, LINE));
        box.setPadding(dp(16), dp(14), dp(16), dp(14));
        return box;
    }

    TextView text(String value, float size, int color, boolean bold) {
        TextView view = new TextView(this);
        view.setText(value);
        view.setTextSize(size);
        view.setTextColor(color);
        view.setTextDirection(View.TEXT_DIRECTION_FIRST_STRONG_RTL);
        view.setGravity(Gravity.START);
        view.setTypeface(bold ? PlayerActivity.bold : regular);
        return view;
    }

    // ---------- Lesson descriptions ----------
    // Like lessonAbout() on the site: the lines between [باکس] and [/باکس] show in a frame with a «کپی»
    // button. Every line takes its own direction, and all of the text can be selected and copied.

    /** The description split into parts: {"box" or "text", body}, without empty parts. */
    static List<String[]> descriptionParts(String text) {
        List<String[]> parts = new ArrayList<>();
        List<String> plain = new ArrayList<>();
        List<String> box = null;
        for (String line : (text == null ? "" : text).split("\r\n|\r|\n", -1)) {
            String mark = line.trim();
            if (box == null && mark.equals("[باکس]")) { addPart(parts, "text", plain); plain = new ArrayList<>(); box = new ArrayList<>(); }
            else if (box != null && mark.equals("[/باکس]")) { addPart(parts, "box", box); box = null; }
            else if (box != null) box.add(line);
            else plain.add(line);
        }
        if (box != null) addPart(parts, "box", box);
        addPart(parts, "text", plain);
        return parts;
    }

    private static void addPart(List<String[]> parts, String kind, List<String> lines) {
        String body = TextUtils.join("\n", lines).replaceAll("^[\r\n]+|[\r\n]+$", "");
        if (!body.trim().isEmpty()) parts.add(new String[]{kind, body});
    }

    /** The description as plain text, without the box marks (for the locked-lesson message). */
    static String descriptionPlain(String text) {
        List<String> bodies = new ArrayList<>();
        for (String[] part : descriptionParts(text)) bodies.add(part[1]);
        return TextUtils.join("\n\n", bodies);
    }

    private TextView descriptionText(String value, int color) {
        TextView view = text(value, 14, color, false);
        view.setLineSpacing(dp(3), 1f);
        view.setTextIsSelectable(true);
        return view;
    }

    /** The lesson description, or null when there is none. */
    private LinearLayout description(String value) {
        List<String[]> parts = descriptionParts(value);
        if (parts.isEmpty()) return null;
        LinearLayout column = column();
        for (String[] part : parts) {
            if (part[0].equals("text")) { add(column, descriptionText(part[1], TEXT), 8); continue; }
            LinearLayout box = column();
            box.setBackground(rounded(NAVY50, 12, LINE));
            box.setPadding(dp(12), dp(8), dp(12), dp(12));
            String body = part[1];
            TextView copy = text("کپی", 13, NAVY, true);
            copy.setGravity(Gravity.CENTER);
            copy.setBackground(rounded(SURFACE, 8, LINE));
            copy.setPadding(dp(14), dp(4), dp(14), dp(4));
            copy.setContentDescription("کپی متن این باکس");
            copy.setClickable(true);
            copy.setFocusable(true);
            copy.setOnClickListener(v -> {
                ClipboardManager clipboard = (ClipboardManager) getSystemService(CLIPBOARD_SERVICE);
                if (clipboard == null) return;
                clipboard.setPrimaryClip(ClipData.newPlainText("ویدرو", body));
                copy.setText("کپی شد ✓");
                // Android 13 and later show their own note for every copy.
                if (Build.VERSION.SDK_INT < 33) Toast.makeText(this, "کپی شد", Toast.LENGTH_SHORT).show();
                copy.postDelayed(() -> copy.setText("کپی"), 1600);
            });
            LinearLayout.LayoutParams copyParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, dp(32));
            copyParams.gravity = Gravity.END;
            copyParams.bottomMargin = dp(6);
            box.addView(copy, copyParams);
            box.addView(descriptionText(body, NAVY));
            add(column, box, 10);
        }
        return column;
    }

    TextView button(String label, boolean primary, Runnable action) {
        TextView view = text(label, 15, primary ? Color.WHITE : NAVY, true);
        view.setGravity(Gravity.CENTER);
        view.setBackground(rounded(primary ? ORANGE : NAVY50, 12, 0));
        view.setMinHeight(dp(48));
        view.setPadding(dp(16), dp(6), dp(16), dp(6));
        view.setClickable(true);
        view.setFocusable(true);
        view.setOnClickListener(v -> { if (v.isEnabled()) action.run(); });
        return view;
    }

    void enable(View view, boolean enabled) {
        view.setEnabled(enabled);
        view.setAlpha(enabled ? 1f : 0.55f);
    }

    void add(LinearLayout container, View view) {
        add(container, view, 10);
    }

    void add(LinearLayout container, View view, int gap) {
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        params.bottomMargin = dp(gap);
        container.addView(view, params);
    }

    void addRow(LinearLayout container, View view, float weight) {
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(
            weight > 0 ? 0 : ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT, weight);
        params.setMarginEnd(dp(8));
        container.addView(view, params);
    }

    private ImageView logo(int height) {
        ImageView image = new ImageView(this);
        image.setImageResource(getResources().getIdentifier("videro_logo", "drawable", getPackageName()));
        image.setAdjustViewBounds(true);
        image.setContentDescription("ویدرو");
        image.setLayoutParams(new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, dp(height)));
        return image;
    }

    static String persian(long value) {
        char[] digits = Long.toString(value).toCharArray();
        for (int i = 0; i < digits.length; i++) if (digits[i] >= '0' && digits[i] <= '9') digits[i] = (char) ('۰' + digits[i] - '0');
        return new String(digits);
    }

    /** A page: the Videro logo (or a back button) on top, then the page title and its content. */
    private void screen(String title, boolean scroll, Runnable back) {
        shell = column();
        shell.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
        shell.setBackgroundColor(BG);
        shell.setOnApplyWindowInsetsListener((view, insets) -> {
            int side = full ? 0 : dp(16);
            view.setPadding(insets.getSystemWindowInsetLeft() + side, insets.getSystemWindowInsetTop() + (full ? 0 : dp(10)),
                insets.getSystemWindowInsetRight() + side, insets.getSystemWindowInsetBottom() + (full ? 0 : dp(10)));
            return insets;
        });
        setContentView(shell);
        shell.requestApplyInsets();
        toolbar = column();
        LinearLayout top = row();
        top.addView(logo(30));
        View space = new View(this);
        top.addView(space, new LinearLayout.LayoutParams(0, 1, 1));
        if (back != null) {
            TextView backButton = button("بازگشت", false, back);
            backButton.setMinHeight(dp(40));
            top.addView(backButton);
        }
        add(toolbar, top, 14);
        if (title != null) {
            TextView heading = text(title, 22, NAVY, true);
            heading.setMaxLines(2);
            heading.setEllipsize(TextUtils.TruncateAt.END);
            add(toolbar, heading, 12);
        }
        add(shell, toolbar, 0);
        body = column();
        if (scroll) {
            ScrollView view = new ScrollView(this);
            view.setFillViewport(true);
            view.setClipToPadding(false);
            view.addView(body);
            shell.addView(view, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        } else {
            shell.addView(body, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        }
    }

    // ---------- Courses ----------

    private void loadCatalog() {
        closePlayback();
        currentCourse = currentLesson = null;
        screen("دوره‌های من", true, null);
        add(body, text("در حال دریافت دوره‌ها…", 15, MUTED, false));
        final int request = generation;
        io.execute(() -> {
            try {
                JSONObject catalog = api.catalog();
                JSONArray loaded = catalog.getJSONArray("courses");
                cache.save(0, "offline", "catalog", loaded.toString().getBytes(java.nio.charset.StandardCharsets.UTF_8));
                runOnUiThread(() -> {
                    if (!visible(request)) return;
                    courses = loaded;
                    JSONObject news = catalog.optJSONObject("announcements");
                    JSONObject window = news == null ? null : news.optJSONObject("window");
                    announced = news == null || news.optJSONArray("bar") == null ? new JSONArray() : news.optJSONArray("bar");
                    showCourses(null);
                    if (window != null) announce(window);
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
                    announced = new JSONArray();
                    showCourses(offline == null ? message(error) : "آفلاین · فقط قسمت‌های ذخیره‌شده با مجوز معتبر پخش می‌شوند.");
                });
            }
        });
    }

    private void showCourses(String error) {
        closePlayback();
        currentCourse = currentLesson = null;
        screen("دوره‌های من", true, null);
        LinearLayout actions = row();
        addRow(actions, button("فعال‌سازی لایسنس", true, this::activation), 1);
        addRow(actions, button("همگام‌سازی", false, this::loadCatalog), 0);
        add(body, actions, 14);
        if (error != null) add(body, text(error, 14, RED, false));
        for (int i = 0; i < announced.length(); i++) if (announced.optJSONObject(i) != null) add(body, announcedRow(announced.optJSONObject(i)));
        if (courses.length() == 0) {
            LinearLayout empty = card();
            add(empty, text("هنوز دوره‌ای اضافه نشده", 16, NAVY, true), 4);
            add(empty, text("کلید لایسنسی را که از مدرس گرفته‌ای با دکمهٔ «فعال‌سازی لایسنس» وارد کن تا دوره‌هایت اینجا بیایند.", 14, MUTED, false), 0);
            add(body, empty);
        }
        for (int i = 0; i < courses.length(); i++) {
            JSONObject course = courses.optJSONObject(i);
            if (course == null) continue;
            LinearLayout panel = card();
            LinearLayout line = row();
            LinearLayout texts = column();
            boolean locked = course.optBoolean("locked");
            TextView title = text((locked ? "🔒 " : "") + course.optString("title"), 17, locked ? MUTED : NAVY, true);
            add(texts, title, 2);
            long stored = cache.bytes(course.optLong("id"));
            add(texts, text(locked ? "هنوز ندارید" : stored > 0 ? "ذخیره روی دستگاه: " + bytes(stored) : countLessons(course), 13, FAINT, false), 0);
            line.addView(texts, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
            if (freshCourse(course)) line.addView(freshTag(), tagSpace());
            line.addView(text("‹", 26, FAINT, false));
            panel.addView(line);
            panel.setClickable(true);
            panel.setOnClickListener(v -> showCourse(course));
            add(body, panel);
        }
    }

    private static String countLessons(JSONObject course) {
        int count = 0;
        JSONArray chapters = course.optJSONArray("chapters");
        for (int i = 0; chapters != null && i < chapters.length(); i++) {
            JSONObject chapter = chapters.optJSONObject(i);
            JSONArray lessons = chapter == null ? null : chapter.optJSONArray("lessons");
            if (lessons != null) count += lessons.length();
        }
        return persian(count) + " قسمت";
    }

    private void activation() {
        EditText key = new EditText(this);
        key.setSingleLine(true);
        key.setHint("XP-…");
        key.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS);
        key.setTextDirection(View.TEXT_DIRECTION_LTR);
        key.setTypeface(regular);
        FrameLayout box = new FrameLayout(this);
        box.setPadding(dp(20), dp(8), dp(20), 0);
        box.addView(key);
        AlertDialog dialog = new AlertDialog.Builder(this).setTitle("فعال‌سازی لایسنس").setView(box)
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
        if (course.has("mini_token")) { showMini(course); return; }
        closePlayback();
        currentCourse = course;
        currentLesson = null;
        screen(course.optString("title"), true, () -> showCourses(null));
        long id = course.optLong("id");
        String description = course.optString("description");
        String contact = course.optString("contact");
        View support = courseContact(course);
        long stored = cache.bytes(id);
        if (course.optBoolean("locked")) add(body, lockedOffer(course), 14);
        if (!description.isEmpty() || support != null || stored > 0) {
            LinearLayout about = card();
            if (!description.isEmpty()) add(about, text(description, 14, MUTED, false), 6);
            if (support != null) add(about, support, 6);
            if (stored > 0) {
                LinearLayout line = row();
                line.addView(text("ذخیره روی دستگاه: " + bytes(stored), 13, FAINT, false), new LinearLayout.LayoutParams(0, -2, 1));
                TextView clear = button("پاک‌کردن", false, () ->
                    new AlertDialog.Builder(this).setTitle("فایل‌های ذخیره‌شدهٔ این دوره پاک شوند؟")
                        .setNegativeButton("لغو", null).setPositiveButton("پاک‌کردن", (dialog, which) -> {
                            boolean cleared = cache.clear(id);
                            showCourse(course);
                            if (!cleared) add(body, text("پاک‌کردن بخشی از فایل‌ها ممکن نبود.", 14, RED, false));
                        }).show());
                clear.setMinHeight(dp(36));
                line.addView(clear);
                about.addView(line);
            }
            add(body, about, 14);
        }
        JSONArray chapters = course.optJSONArray("chapters");
        if (chapters == null) return;
        LinearLayout list = card();
        list.setPadding(dp(8), dp(8), dp(8), dp(8));
        for (int i = 0; i < chapters.length(); i++) {
            JSONObject chapter = chapters.optJSONObject(i);
            JSONArray lessons = chapter == null ? null : chapter.optJSONArray("lessons");
            if (lessons == null) continue;
            long chapterId = chapter.optLong("id");
            LinearLayout drawer = column();
            drawer.setVisibility(openChapters.contains(chapterId) ? View.VISIBLE : View.GONE);
            for (int n = 0; n < lessons.length(); n++) {
                JSONObject lesson = lessons.optJSONObject(n);
                if (lesson != null) add(drawer, lessonRow(course, lesson, n + 1, contact), 4);
            }
            LinearLayout heading = row();
            heading.setPadding(dp(10), dp(12), dp(10), dp(12));
            heading.setMinimumHeight(dp(50));
            heading.setBackground(rounded(BG, 12, 0));
            LinearLayout names = column();
            add(names, text(chapter.optString("title"), 15, NAVY, true), 2);
            add(names, text(persian(lessons.length()) + " قسمت", 12, FAINT, false), 0);
            heading.addView(names, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
            if (freshChapter(chapter)) heading.addView(freshTag(), tagSpace());
            TextView chevron = text(openChapters.contains(chapterId) ? "⌃" : "⌄", 20, NAVY, true);
            heading.addView(chevron);
            heading.setClickable(true);
            heading.setContentDescription(chapter.optString("title"));
            heading.setOnClickListener(v -> {
                boolean opening = drawer.getVisibility() != View.VISIBLE;
                if (opening) openChapters.add(chapterId); else openChapters.remove(chapterId);
                drawer.setVisibility(opening ? View.VISIBLE : View.GONE);
                chevron.setText(opening ? "⌃" : "⌄");
            });
            add(list, heading, 6);
            add(list, drawer, 6);
        }
        add(body, list);
    }

    private View lessonRow(JSONObject course, JSONObject lesson, int number, String contact) {
        boolean allowed = lesson.optBoolean("allowed");
        String kind = lesson.optString("kind");
        LinearLayout line = row();
        line.setPadding(dp(8), dp(8), dp(8), dp(8));
        line.setMinimumHeight(dp(52));
        GradientDrawable press = rounded(NAVY50, 12, 0);
        line.setBackground(new android.graphics.drawable.StateListDrawable() {{
            addState(new int[]{android.R.attr.state_pressed}, press);
        }});
        TextView badge = text(allowed ? persian(number) : "🔒", 13, allowed ? NAVY : FAINT, true);
        badge.setGravity(Gravity.CENTER);
        badge.setBackground(rounded(BG, 9, 0));
        line.addView(badge, new LinearLayout.LayoutParams(dp(32), dp(32)));
        TextView title = text(lesson.optString("title"), 15, allowed ? TEXT : FAINT, false);
        title.setPadding(dp(12), 0, dp(8), 0);
        title.setMaxLines(2);
        title.setEllipsize(TextUtils.TruncateAt.END);
        // A lesson with a description says so in the list, so the buyer knows before opening it.
        boolean described = allowed && !descriptionParts(lesson.optString("description")).isEmpty();
        boolean fresh = lesson.optBoolean("fresh");
        if (described || fresh) {
            LinearLayout titles = column();
            titles.addView(title);
            LinearLayout tags = row();
            tags.setPaddingRelative(dp(12), dp(4), 0, 0);
            if (fresh) tags.addView(freshTag(), tagSpace());
            if (described) {
                TextView tag = text("دارای توضیحات", 11, 0xffc44a00, true);
                tag.setBackground(rounded(0xfffff1e8, 6, 0));
                tag.setPadding(dp(8), dp(1), dp(8), dp(2));
                tags.addView(tag);
            }
            titles.addView(tags);
            line.addView(titles, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        } else {
            line.addView(title, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        }
        line.addView(text(!allowed ? "قفل" : kind.equals("text") ? "متن" : kind.equals("link") ? "لینک" : kind.equals("exam") ? "آزمون" : "ویدئو", 12, FAINT, false));
        line.setClickable(true);
        line.setOnClickListener(v -> {
            if (allowed) { openLesson(course, lesson); return; }
            // The publisher's own message for locked lessons, written in the course settings.
            String reason = descriptionPlain(lesson.optString("description"));
            AlertDialog.Builder message = new AlertDialog.Builder(this).setTitle("این قسمت برای کلید تو باز نیست")
                .setMessage((reason.isEmpty() ? "" : reason + "\n\n") + contact).setPositiveButton("باشه", null);
            String mini = course.isNull("mini") ? "" : course.optString("mini");
            if (!mini.isEmpty()) message.setNeutralButton("تماشای رایگان مینی‌دوره", (dialog, which) -> openMini(mini, course.optString("title"), course));
            message.show();
        });
        return line;
    }

    // ---------- Announcements and free mini courses ----------

    /** The window of a new course. The site is told at once, so it never opens a second time. */
    private void announce(JSONObject item) {
        long course = item.optLong("course");
        tell(course, false);
        JSONArray bar = new JSONArray();
        bar.put(item);
        for (int i = 0; i < announced.length() && i < 2; i++) bar.put(announced.optJSONObject(i));
        window = AnnouncementWindow.show(this, item);
        window.setOnDismissListener(dialog -> {
            window = null;
            announced = bar;
            if (currentCourse == null && update == null && !isDestroyed()) showCourses(null);
        });
    }

    void openAnnounced(JSONObject item) {
        tell(item.optLong("course"), true);
        openMini(item.optString("token"), item.optString("mini"), null);
    }

    private void tell(long course, boolean opened) {
        talk(() -> { api.announcement(course, opened); return null; }, () -> false, done -> { }, error -> { });
    }

    private View announcedRow(JSONObject item) {
        LinearLayout line = row();
        line.setBackground(rounded(0xfffff3eb, 14, 0xffffd9c2));
        line.setPadding(dp(10), dp(10), dp(12), dp(10));
        LinearLayout.LayoutParams size = new LinearLayout.LayoutParams(dp(72), dp(44));
        size.setMarginEnd(dp(12));
        line.addView(cover(item.optString("cover"), 8), size);
        LinearLayout names = column();
        add(names, text(item.optString("title"), 15, NAVY, true), 1);
        add(names, text("دورهٔ جدید " + item.optString("teacher") + " · مینی‌دورهٔ رایگان", 12, MUTED, false), 0);
        line.addView(names, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        line.addView(text("‹", 24, ORANGE, true));
        line.setClickable(true);
        line.setFocusable(true);
        line.setOnClickListener(v -> openAnnounced(item));
        return line;
    }

    /** What a course that is only shown with a lock offers: the teacher's message and its free mini course. */
    private View lockedOffer(JSONObject course) {
        LinearLayout box = card();
        TextView words = text(course.optString("contact"), 14, 0xff8a3a08, false);
        words.setLineSpacing(dp(3), 1f);
        words.setTextIsSelectable(true);
        words.setBackground(rounded(0xfffff3eb, 10, 0));
        words.setPadding(dp(14), dp(10), dp(14), dp(10));
        String token = course.isNull("mini") ? "" : course.optString("mini");
        add(box, words, token.isEmpty() ? 0 : 10);
        if (!token.isEmpty()) add(box, button("تماشای رایگان مینی‌دوره", true, () -> openMini(token, course.optString("title"), course)), 0);
        return box;
    }

    /** Opens a mini course inside the app. {@code from} is the course page to go back to, or null for the course list. */
    private void openMini(String token, String title, JSONObject from) {
        closePlayback();
        miniFrom = from;
        currentLesson = null;
        currentCourse = new JSONObject();
        try { currentCourse.put("mini_token", token).put("title", title); } catch (org.json.JSONException ignored) { }
        screen(title, true, this::leaveCourse);
        add(body, text("در حال دریافت مینی‌دوره…", 15, MUTED, false));
        final int request = generation;
        talk(() -> api.mini(token), () -> visible(request), mini -> {
            try { mini.put("mini_token", token).put("id", mini.optLong("course")); } catch (org.json.JSONException ignored) { }
            showMini(mini);
        }, error -> {
            body.removeAllViews();
            add(body, text(error, 15, RED, false));
            add(body, button("تلاش دوباره", true, () -> openMini(token, title, from)));
        });
    }

    private void leaveCourse() {
        JSONObject from = currentCourse != null && currentCourse.has("mini_token") ? miniFrom : null;
        miniFrom = null;
        if (from != null) showCourse(from);
        else showCourses(null);
    }

    private void showMini(JSONObject mini) {
        if (!mini.has("lessons")) { openMini(mini.optString("mini_token"), mini.optString("title"), miniFrom); return; }
        closePlayback();
        currentCourse = mini;
        currentLesson = null;
        screen(mini.optString("title"), true, this::leaveCourse);
        add(body, text("مینی‌دورهٔ رایگان «" + mini.optString("course_title") + "» از " + mini.optString("teacher"), 14, MUTED, false), 12);
        JSONArray lessons = mini.optJSONArray("lessons");
        LinearLayout list = card();
        list.setPadding(dp(8), dp(8), dp(8), dp(8));
        int count = lessons == null ? 0 : lessons.length();
        for (int i = 0; i < count; i++) {
            JSONObject lesson = lessons.optJSONObject(i);
            if (lesson != null) add(list, lessonRow(mini, lesson, i + 1, ""), 4);
        }
        if (count == 0) add(list, text("این مینی‌دوره هنوز قسمتی ندارد.", 14, MUTED, false), 0);
        add(body, list, 12);
        View offer = miniButton(mini);
        if (offer != null) add(body, offer, 14);
        JSONArray outline = mini.optJSONArray("outline");
        if (outline != null && outline.length() > 0) {
            LinearLayout box = card();
            add(box, text("سرفصل‌های دورهٔ «" + mini.optString("course_title") + "»", 16, NAVY, true), 10);
            add(box, outline(outline, true), 0);
            add(body, box, 14);
        }
        JSONArray others = mini.optJSONArray("others");
        if (others == null || others.length() == 0) return;
        add(body, text("مینی‌دوره‌های دیگر این مدرس", 16, NAVY, true), 8);
        for (int i = 0; i < others.length(); i++) {
            JSONObject other = others.optJSONObject(i);
            if (other == null) continue;
            LinearLayout line = row();
            line.setBackground(rounded(SURFACE, 14, LINE));
            line.setPadding(dp(10), dp(10), dp(12), dp(10));
            LinearLayout.LayoutParams size = new LinearLayout.LayoutParams(dp(72), dp(44));
            size.setMarginEnd(dp(12));
            line.addView(cover(other.optString("cover"), 8), size);
            LinearLayout names = column();
            add(names, text(other.optString("title"), 15, NAVY, true), 1);
            add(names, text(lessonsText(other).replace("قسمت", "قسمت رایگان"), 12, MUTED, false), 0);
            line.addView(names, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
            line.addView(text("‹", 24, FAINT, false));
            line.setClickable(true);
            line.setOnClickListener(v -> openMini(other.optString("token"), other.optString("title"), miniFrom));
            add(body, line, 8);
        }
    }

    /** The teacher's own button of a mini course, for example «خرید دورهٔ کامل». */
    private View miniButton(JSONObject course) {
        JSONObject button = course.has("mini_token") ? course.optJSONObject("button") : null;
        return button == null ? null : button(button.optString("label"), true, () -> openLink(button.optString("url")));
    }

    /** "۳ قسمت · ۱۲ دقیقه" of a mini course. */
    static String lessonsText(JSONObject item) {
        long seconds = item.optLong("seconds");
        return persian(item.optLong("lessons")) + " قسمت" + (seconds > 0 ? " · " + persian((seconds + 59) / 60) + " دقیقه" : "");
    }

    /** The outline of a course: numbered sections that open to their lines. */
    LinearLayout outline(JSONArray sections, boolean firstOpen) {
        LinearLayout list = column();
        for (int i = 0; i < sections.length(); i++) {
            JSONObject section = sections.optJSONObject(i);
            if (section == null) continue;
            JSONArray items = section.optJSONArray("items");
            int count = items == null ? 0 : items.length();
            LinearLayout head = row();
            head.setBackground(rounded(BG, 12, 0));
            head.setPadding(dp(10), dp(8), dp(12), dp(8));
            head.setMinimumHeight(dp(46));
            TextView number = text(persian(i + 1), 13, NAVY, true);
            number.setGravity(Gravity.CENTER);
            number.setBackground(rounded(SURFACE, 8, 0));
            LinearLayout.LayoutParams size = new LinearLayout.LayoutParams(dp(28), dp(28));
            size.setMarginEnd(dp(10));
            head.addView(number, size);
            head.addView(text(section.optString("title"), 14, NAVY, true), new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
            add(list, head, 6);
            if (count == 0) continue;
            LinearLayout lines = column();
            lines.setPaddingRelative(dp(48), 0, dp(8), dp(6));
            for (int n = 0; n < count; n++) add(lines, text(items.optString(n), 14, MUTED, false), 6);
            lines.setVisibility(firstOpen && i == 0 ? View.VISIBLE : View.GONE);
            TextView chevron = text(lines.getVisibility() == View.VISIBLE ? "⌃" : "⌄", 18, NAVY, true);
            head.addView(chevron);
            head.setClickable(true);
            head.setOnClickListener(v -> {
                boolean opening = lines.getVisibility() != View.VISIBLE;
                lines.setVisibility(opening ? View.VISIBLE : View.GONE);
                chevron.setText(opening ? "⌃" : "⌄");
            });
            add(list, lines, 0);
        }
        return list;
    }

    /** A course cover with rounded corners; navy until the picture comes, or when the course has none. */
    ImageView cover(String address, int radius) {
        ImageView picture = new ImageView(this);
        picture.setScaleType(ImageView.ScaleType.CENTER_CROP);
        picture.setBackground(rounded(NAVY, radius, 0));
        picture.setClipToOutline(true);
        picture.setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_NO);
        if (address.startsWith("?page=cover")) {
            talk(() -> Pictures.decode(api.cover(address), 800), () -> !isDestroyed(), picture::setImageBitmap, error -> { });
        }
        return picture;
    }

    // ---------- Questions and messages ----------

    interface Job<T> { T run() throws Exception; }

    /** Runs a request away from the screen, then one of the two answers on it, if the page that asked is still there. */
    <T> void talk(Job<T> job, java.util.function.BooleanSupplier wanted, java.util.function.Consumer<T> done, java.util.function.Consumer<String> failed) {
        try {
            talks.execute(() -> {
                try {
                    T result = job.run();
                    runOnUiThread(() -> { if (!isDestroyed() && wanted.getAsBoolean()) done.accept(result); });
                } catch (Exception error) {
                    runOnUiThread(() -> {
                        if (isDestroyed() || !wanted.getAsBoolean() || requireUpdate(error)) return;
                        failed.accept(message(error));
                    });
                }
            });
        } catch (java.util.concurrent.RejectedExecutionException closing) { }
    }

    void pauseForSheet(Sheet opened) {
        sheet = opened;
        if (prepared && player != null && player.isPlaying()) togglePlay();
    }

    void sheetClosed(Sheet closed) {
        if (sheet == closed) sheet = null;
        if (chat == closed) chat = null;
    }

    @Override protected void onActivityResult(int request, int result, Intent data) {
        super.onActivityResult(request, result, data);
        if (request == ChatSheet.PICK && result == RESULT_OK && chat != null) chat.picked(data);
    }

    TextView freshTag() {
        TextView tag = text("جواب تازه", 11, GREEN, true);
        tag.setBackground(rounded(0xffe8f6ef, 100, 0));
        tag.setPadding(dp(8), dp(1), dp(8), dp(2));
        return tag;
    }

    private LinearLayout.LayoutParams tagSpace() {
        LinearLayout.LayoutParams space = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        space.setMarginEnd(dp(8));
        return space;
    }

    private static boolean freshChapter(JSONObject chapter) {
        JSONArray lessons = chapter.optJSONArray("lessons");
        for (int i = 0; lessons != null && i < lessons.length(); i++) {
            JSONObject lesson = lessons.optJSONObject(i);
            if (lesson != null && lesson.optBoolean("fresh")) return true;
        }
        return false;
    }

    private static boolean freshCourse(JSONObject course) {
        JSONObject messages = course.optJSONObject("messages");
        if (messages != null && messages.optBoolean("fresh")) return true;
        JSONArray chapters = course.optJSONArray("chapters");
        for (int i = 0; chapters != null && i < chapters.length(); i++)
            if (chapters.optJSONObject(i) != null && freshChapter(chapters.optJSONObject(i))) return true;
        return false;
    }

    private static void read(JSONObject item) {
        try { if (item != null) item.put("fresh", false); } catch (org.json.JSONException ignored) { }
    }

    /** A button with room for the «جواب تازه» tag beside its text. */
    private LinearLayout talkButton(TextView label, int color, int line, TextView tag, Runnable action) {
        LinearLayout button = row();
        button.setGravity(Gravity.CENTER);
        button.setBackground(rounded(color, 12, line));
        button.setMinimumHeight(dp(48));
        button.setPadding(dp(16), dp(6), dp(16), dp(6));
        button.addView(label);
        LinearLayout.LayoutParams space = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        space.setMarginStart(dp(10));
        button.addView(tag, space);
        button.setClickable(true);
        button.setFocusable(true);
        button.setOnClickListener(v -> { if (sheet == null) action.run(); });
        return button;
    }

    /** Under a course: its support text, and the button that writes to the teacher when the teacher allows it. */
    private View courseContact(JSONObject course) {
        View support = supportLine(course);
        JSONObject messages = course.optJSONObject("messages");
        if (messages == null) return support;
        LinearLayout box = column();
        if (support != null) add(box, support, 8);
        boolean on = messages.optBoolean("on");
        TextView tag = freshTag();
        tag.setVisibility(messages.optBoolean("fresh") ? View.VISIBLE : View.GONE);
        add(box, talkButton(text(on ? "ارسال پیام به مدرس" : "پیام‌های شما و مدرس", 15, on ? Color.WHITE : NAVY, true), on ? ORANGE : NAVY50, 0, tag, () ->
            chat = new ChatSheet(this, course.optLong("id"), course.optString("title"), on, () -> {
                read(messages);
                tag.setVisibility(View.GONE);
            })), 0);
        return box;
    }

    /** Under a lesson the teacher answers questions for; null for the other lessons. */
    private View questionsButton(JSONObject course, JSONObject lesson) {
        if (!lesson.optBoolean("questions")) return null;
        long id = lesson.optLong("id");
        TextView label = text("سؤال‌های شما", 15, NAVY, true);
        TextView tag = freshTag();
        tag.setVisibility(lesson.optBoolean("fresh") ? View.VISIBLE : View.GONE);
        JSONObject[] loaded = new JSONObject[1];
        final int request = generation;
        talk(() -> api.questions(id), () -> visible(request), found -> {
            loaded[0] = found;
            JSONArray answered = found.optJSONArray("answered");
            if (answered != null && answered.length() > 0) label.setText("سؤال‌های شما (" + persian(answered.length()) + ")");
        }, error -> { });
        return talkButton(label, NAVY50, 0, tag, () -> {
            JSONObject found = loaded[0];
            loaded[0] = null; // the next time it is asked again
            new QuestionsSheet(this, id, lesson.optString("title"), found, () -> {
                read(lesson);
                tag.setVisibility(View.GONE);
            });
        });
    }

    /** "۵ دی ۱۴۰۵" for a moment in seconds. */
    static String day(long at) {
        return new android.icu.text.SimpleDateFormat("d MMMM yyyy", new android.icu.util.ULocale("fa_IR@calendar=persian")).format(new java.util.Date(at * 1000));
    }

    // ---------- Lessons ----------

    private void openLesson(JSONObject course, JSONObject lesson) {
        closePlayback();
        currentCourse = course;
        currentLesson = lesson;
        screen(lesson.optString("title"), true, () -> showCourse(course));
        add(body, text("در حال آماده‌سازی قسمت…", 15, MUTED, false));
        int request = generation;
        long id = lesson.optLong("id");
        String token = course.optString("mini_token");
        io.execute(() -> {
            HlsCacheStream opened = null;
            try {
                boolean offline = false;
                JSONObject payload;
                try {
                    payload = api.lesson(id, token);
                } catch (NativeApi.HttpFailure denied) {
                    throw denied;
                } catch (IOException unavailable) {
                    if (!token.isEmpty()) throw unavailable;
                    byte[] saved = cache.load(0, "offline", "lesson-" + id);
                    if (saved == null) throw unavailable;
                    payload = new JSONObject(new String(saved, java.nio.charset.StandardCharsets.UTF_8));
                    long now = System.currentTimeMillis() / 1000;
                    if (now < payload.optLong("offline_checked_at") - 300 || now >= payload.optLong("offline_until"))
                        throw new IOException("مهلت آفلاین تمام شده است. یک بار با اینترنت پخش کن.");
                    offline = true;
                }
                final JSONObject content = payload;
                String kind = content.optString("kind");
                if (kind.equals("hls") && !content.optString("state").equals("ready")) {
                    throw new IOException(content.optString("state").equals("processing")
                        ? "ویدئو هنوز در حال آماده‌سازی است. چند دقیقهٔ دیگر دوباره امتحان کن." : "آماده‌سازی این ویدئو ناموفق بود.");
                }
                if (kind.equals("hls")) opened = new HlsCacheStream(api, cache, course.optLong("id"), id, token, content, offline);
                final HlsCacheStream result = opened;
                runOnUiThread(() -> {
                    if (!visible(request)) { if (result != null) result.close(); return; }
                    stream = result;
                    if (kind.equals("hls") || kind.equals("video")) showPlayer(course, lesson, content);
                    else if (kind.equals("exam")) showExam(course, lesson, content);
                    else showContent(course, lesson, content);
                });
            } catch (Exception error) {
                if (opened != null) opened.close();
                runOnUiThread(() -> {
                    if (!visible(request) || requireUpdate(error)) return;
                    body.removeAllViews();
                    add(body, text(message(error), 15, RED, false));
                    add(body, button("تلاش دوباره", true, () -> openLesson(course, lesson)));
                });
            }
        });
    }

    private void showContent(JSONObject course, JSONObject lesson, JSONObject content) {
        screen(lesson.optString("title"), true, () -> showCourse(course));
        LinearLayout page = card();
        page.setPadding(dp(18), dp(16), dp(18), dp(16));
        LinearLayout description = description(lesson.optString("description"));
        if (description != null) add(page, description, 4);
        if (content.optString("kind").equals("text")) {
            TextView rich = text("", 16, TEXT, false);
            rich.setLineSpacing(dp(5), 1f);
            rich.setText(Html.fromHtml(content.optString("body"), Html.FROM_HTML_MODE_COMPACT));
            add(page, rich, 0);
        } else {
            add(page, text("این قسمت در یک صفحهٔ دیگر است و در مرورگر باز می‌شود.", 15, MUTED, false), 12);
            add(page, button("باز کردن لینک", true, () -> openLink(content.optString("url"))), 0);
        }
        add(body, page, 12);
        View questions = questionsButton(course, lesson);
        if (questions != null) add(body, questions, 12);
        View support = courseContact(course);
        if (support != null) {
            LinearLayout box = card();
            box.addView(support);
            add(body, box);
        }
        View offer = miniButton(course);
        if (offer != null) add(body, offer);
    }

    // ---------- Exams ----------

    /** The course as the latest catalog has it, so lessons opened by passing an exam show up when going back. */
    private JSONObject latest(JSONObject course) {
        for (int i = 0; i < courses.length(); i++) {
            JSONObject item = courses.optJSONObject(i);
            if (item != null && item.optLong("id") == course.optLong("id")) return item;
        }
        return course;
    }

    /** An exam lesson, like the web player: summary and result, retry wait, or the questions with a countdown. */
    private void showExam(JSONObject course, JSONObject lesson, JSONObject exam) {
        screen(lesson.optString("title"), true, () -> showCourse(latest(course)));
        final int request = generation;
        final long skew = System.currentTimeMillis() / 1000 - exam.optLong("now");
        String status = exam.optString("status");
        if (status.equals("taking")) { showExamSheet(course, lesson, exam, request, skew); return; }
        LinearLayout page = card();
        LinearLayout description = description(lesson.optString("description"));
        if (description != null) add(page, description, 8);
        int pass = exam.optInt("pass", 50);
        JSONObject result = exam.optJSONObject("result");
        if (result != null) {
            boolean passed = result.optBoolean("passed");
            int ink = passed ? 0xff0c8a5c : RED;
            LinearLayout box = row();
            box.setBackground(rounded(passed ? 0xffe8f6ef : 0xfffdecee, 12, 0));
            box.setPadding(dp(14), dp(12), dp(14), dp(12));
            box.addView(text(persian(result.optInt("percent")) + "٪", 26, ink, true));
            LinearLayout words = column();
            words.setPadding(dp(14), 0, 0, 0);
            add(words, text(passed ? "در این آزمون قبول شدید" : "در این آزمون قبول نشدید", 15, ink, true), 2);
            add(words, text(persian(result.optInt("correct")) + " پاسخ درست از " + persian(result.optInt("total")) +
                " سؤال · حداقل نمرهٔ قبولی " + persian(pass) + "٪", 12, MUTED, false), 0);
            box.addView(words, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
            add(page, box, 14);
        }
        int minutes = exam.optInt("minutes");
        add(page, text(persian(exam.optInt("count")) + " سؤال چهارگزینه‌ای", 14, NAVY, true), 4);
        add(page, text(minutes > 0 ? "زمان: " + persian(minutes) + " دقیقه" : "بدون محدودیت زمان", 14, NAVY, true), 4);
        add(page, text("حداقل نمرهٔ قبولی: " + persian(pass) + "٪", 14, NAVY, true), 12);
        if (exam.optBoolean("required") && !status.equals("passed")) {
            TextView note = text("تا در این آزمون قبول نشوید، قسمت‌های بعدی دوره برایتان باز نمی‌شود.", 13, 0xff8a3b0c, false);
            note.setBackground(rounded(0xfffff3eb, 12, 0));
            note.setPadding(dp(12), dp(10), dp(12), dp(10));
            add(page, note, 12);
        }
        TextView error = text("", 13, RED, false);
        if (status.equals("ready") && exam.optInt("count") > 0) {
            TextView[] start = new TextView[1];
            start[0] = button(exam.optBoolean("tried") ? "شرکت دوباره در آزمون" : "شروع آزمون", true, () -> {
                enable(start[0], false);
                sendExam(course, lesson, request, () -> api.examStart(lesson.optLong("id")), error, () -> enable(start[0], true));
            });
            add(page, start[0], 8);
            if (minutes > 0) add(page, text("با زدن این دکمه زمان آزمون شروع می‌شود و با بستن برنامه متوقف نمی‌شود.", 12, MUTED, false), 4);
        } else if (status.equals("waiting")) {
            TextView wait = text("", 14, NAVY, false);
            wait.setBackground(rounded(NAVY50, 12, 0));
            wait.setPadding(dp(12), dp(10), dp(12), dp(10));
            add(page, wait, 4);
            long until = exam.optLong("wait_until");
            Runnable[] tick = new Runnable[1];
            tick[0] = () -> {
                if (!visible(request)) return;
                long left = until - (System.currentTimeMillis() / 1000 - skew);
                if (left <= 0) { openLesson(course, lesson); return; }
                wait.setText("می‌توانید " + (left >= 60 ? persian((left + 59) / 60) + " دقیقهٔ" : persian(left) + " ثانیهٔ") + " دیگر دوباره در آزمون شرکت کنید.");
                timer.postDelayed(tick[0], 1000);
            };
            tick[0].run();
        }
        add(page, error, 0);
        add(body, page, 12);
        View support = courseContact(course);
        if (support != null) {
            LinearLayout box = card();
            box.addView(support);
            add(body, box);
        }
    }

    private interface ExamCall { JSONObject call() throws Exception; }

    private void sendExam(JSONObject course, JSONObject lesson, int request, ExamCall call, TextView error, Runnable failed) {
        io.execute(() -> {
            try {
                JSONObject payload = call.call();
                boolean passed = payload.optString("status").equals("passed");
                JSONArray refreshed = null;
                if (passed) {
                    try { refreshed = api.catalog().getJSONArray("courses"); } catch (Exception ignored) { }
                }
                final JSONArray loaded = refreshed;
                runOnUiThread(() -> {
                    if (loaded != null) courses = loaded;
                    if (visible(request)) showExam(course, lesson, payload);
                });
            } catch (Exception failure) {
                runOnUiThread(() -> {
                    if (!visible(request) || requireUpdate(failure)) return;
                    error.setText(message(failure));
                    failed.run();
                });
            }
        });
    }

    private void showExamSheet(JSONObject course, JSONObject lesson, JSONObject exam, int request, long skew) {
        long lessonId = lesson.optLong("id");
        long deadline = exam.optLong("deadline");
        JSONArray questions = exam.optJSONArray("questions");
        int count = questions == null ? 0 : questions.length();
        android.widget.RadioGroup[] groups = new android.widget.RadioGroup[count];
        TextView clock = text(deadline > 0 ? "" : "بدون محدودیت زمان", 15, Color.WHITE, true);
        clock.setBackground(rounded(NAVY, 12, 0));
        clock.setPadding(dp(14), dp(10), dp(14), dp(10));
        TextView answered = text("", 12, MUTED, false);
        add(toolbar, clock, 6);
        add(toolbar, answered, 10);
        Runnable update = () -> {
            int done = 0;
            for (android.widget.RadioGroup group : groups) if (group != null && group.getCheckedRadioButtonId() != -1) done++;
            answered.setText(persian(done) + " از " + persian(groups.length) + " سؤال پاسخ داده شده");
        };
        for (int i = 0; i < count; i++) {
            JSONObject question = questions.optJSONObject(i);
            if (question == null) continue;
            LinearLayout box = card();
            add(box, text(persian(i + 1) + ". " + question.optString("text"), 16, TEXT, true), 10);
            if (question.optBoolean("image")) {
                ImageView picture = new ImageView(this);
                picture.setAdjustViewBounds(true);
                picture.setMaxHeight(dp(260));
                picture.setContentDescription("تصویر سؤال " + persian(i + 1));
                add(box, picture, 10);
                final int index = i;
                io.execute(() -> {
                    try {
                        byte[] data = api.examImage(lessonId, index);
                        android.graphics.Bitmap bitmap = android.graphics.BitmapFactory.decodeByteArray(data, 0, data.length);
                        runOnUiThread(() -> { if (visible(request) && bitmap != null) picture.setImageBitmap(bitmap); });
                    } catch (Exception ignored) { }
                });
            }
            android.widget.RadioGroup group = new android.widget.RadioGroup(this);
            JSONArray options = question.optJSONArray("options");
            for (int n = 0; options != null && n < options.length(); n++) {
                android.widget.RadioButton choice = new android.widget.RadioButton(this);
                choice.setId(View.generateViewId());
                choice.setTag(n);
                choice.setText(options.optString(n));
                choice.setTextSize(15);
                choice.setTextColor(TEXT);
                choice.setTypeface(regular);
                choice.setTextDirection(View.TEXT_DIRECTION_FIRST_STRONG_RTL);
                choice.setButtonTintList(ColorStateList.valueOf(NAVY));
                choice.setMinHeight(dp(48));
                choice.setPadding(dp(6), dp(8), dp(8), dp(8));
                choice.setBackground(rounded(BG, 12, 0));
                android.widget.RadioGroup.LayoutParams params = new android.widget.RadioGroup.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
                params.bottomMargin = dp(6);
                group.addView(choice, params);
            }
            group.setOnCheckedChangeListener((g, id) -> update.run());
            groups[i] = group;
            add(box, group, 0);
            add(body, box, 12);
        }
        TextView error = text("", 13, RED, false);
        boolean[] sent = new boolean[1];
        TextView[] submit = new TextView[1];
        Runnable send = () -> {
            if (sent[0]) return;
            sent[0] = true;
            enable(submit[0], false);
            JSONArray answers = new JSONArray();
            for (android.widget.RadioGroup group : groups) {
                View checked = group == null ? null : group.findViewById(group.getCheckedRadioButtonId());
                answers.put(checked == null ? JSONObject.NULL : checked.getTag());
            }
            sendExam(course, lesson, request, () -> api.examSubmit(lessonId, exam.optLong("attempt"), answers), error, () -> {
                sent[0] = false;
                enable(submit[0], true);
            });
        };
        submit[0] = button("ثبت پاسخ‌ها و پایان آزمون", true, () -> {
            int left = 0;
            for (android.widget.RadioGroup group : groups) if (group == null || group.getCheckedRadioButtonId() == -1) left++;
            if (left == 0) { send.run(); return; }
            new AlertDialog.Builder(this).setTitle("پایان آزمون")
                .setMessage(persian(left) + " سؤال بی‌پاسخ مانده است. آزمون تمام شود؟")
                .setNegativeButton("ادامهٔ آزمون", null).setPositiveButton("پایان آزمون", (d, w) -> send.run()).show();
        });
        add(body, submit[0], 8);
        add(body, error, 12);
        update.run();
        if (deadline > 0) {
            Runnable[] tick = new Runnable[1];
            tick[0] = () -> {
                if (!visible(request) || sent[0]) return;
                long left = Math.max(0, deadline - (System.currentTimeMillis() / 1000 - skew));
                clock.setText("زمان باقی‌مانده  " + (left >= 3600 ? persian(left / 3600) + ":" : "") +
                    persian(left % 3600 / 60 / 10) + persian(left % 3600 / 60 % 10) + ":" + persian(left % 60 / 10) + persian(left % 10));
                clock.setBackground(rounded(left <= 60 ? RED : NAVY, 12, 0));
                if (left == 0) { send.run(); return; }
                timer.postDelayed(tick[0], 1000);
            };
            tick[0].run();
        }
    }

    /** The course's support text (Telegram id, phone or link): tap to open a link or copy the rest. */
    private View supportLine(JSONObject course) {
        String value = course.optString("support").trim();
        if (value.isEmpty()) return null;
        LinearLayout line = row();
        line.setPadding(0, dp(4), 0, dp(4));
        line.addView(text("پشتیبانی دوره", 13, NAVY, true));
        TextView shown = text(value, 14, MUTED, false);
        shown.setTextDirection(View.TEXT_DIRECTION_ANY_RTL);
        shown.setPadding(dp(10), 0, 0, 0);
        line.addView(shown, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        Uri link = Uri.parse(value);
        boolean web = "https".equalsIgnoreCase(link.getScheme()) || "http".equalsIgnoreCase(link.getScheme());
        TextView action = text(web ? "باز کردن" : "کپی", 13, ORANGE, true);
        line.addView(action);
        line.setClickable(true);
        line.setOnClickListener(v -> {
            if (web) { openLink(value); return; }
            android.content.ClipboardManager clipboard = (android.content.ClipboardManager) getSystemService(CLIPBOARD_SERVICE);
            if (clipboard != null) clipboard.setPrimaryClip(android.content.ClipData.newPlainText("پشتیبانی دوره", value));
            action.setText("کپی شد ✓");
        });
        return line;
    }

    private void openLink(String value) {
        Uri uri = Uri.parse(value);
        if (!"https".equalsIgnoreCase(uri.getScheme()) && !"http".equalsIgnoreCase(uri.getScheme())) return;
        try { startActivity(new Intent(Intent.ACTION_VIEW, uri)); }
        catch (RuntimeException error) { add(body, text("مرورگری برای باز کردن لینک پیدا نشد.", 14, RED, false)); }
    }

    // ---------- Player ----------

    /** The video box: 16:9 of the screen width, or the whole screen in fullscreen. */
    private static final class AspectFrame extends FrameLayout {
        boolean fill;
        /** The video's own width ÷ height; the picture keeps it inside the box (black bars rather than stretching). */
        float videoAspect = 16f / 9f;
        View picture;
        AspectFrame(android.content.Context context) { super(context); }
        void setVideoAspect(float aspect) {
            if (aspect <= 0 || Math.abs(aspect - videoAspect) < 0.001f) return;
            videoAspect = aspect;
            requestLayout();
        }
        @Override protected void onMeasure(int width, int height) {
            if (!fill) {
                int size = MeasureSpec.getSize(width);
                height = MeasureSpec.makeMeasureSpec(size * 9 / 16, MeasureSpec.EXACTLY);
            }
            super.onMeasure(width, height);
            if (picture == null) return;
            int boxWidth = getMeasuredWidth();
            int boxHeight = getMeasuredHeight();
            int pictureWidth = boxWidth;
            int pictureHeight = Math.round(boxWidth / videoAspect);
            if (pictureHeight > boxHeight) {
                pictureHeight = boxHeight;
                pictureWidth = Math.round(boxHeight * videoAspect);
            }
            picture.measure(MeasureSpec.makeMeasureSpec(pictureWidth, MeasureSpec.EXACTLY),
                MeasureSpec.makeMeasureSpec(pictureHeight, MeasureSpec.EXACTLY));
        }
    }

    private void showPlayer(JSONObject course, JSONObject lesson, JSONObject content) {
        screen(null, false, () -> showCourse(course));
        long playing = lesson.optLong("id");
        lessonId = course.has("mini_token") ? 0 : playing; // watch time is counted for a license, and a mini course has none
        progressKey = "watched:" + playing;
        lastPosition = prefs.getInt(progressKey + ":resume", 0);
        boolean allowRecording = content.optBoolean("allow_recording");
        if (allowRecording) getWindow().clearFlags(WindowManager.LayoutParams.FLAG_SECURE);

        LinearLayout player = column();
        playerBox = player;
        player.setBackground(rounded(NAVY900, 18, 0));
        player.setClipToOutline(true);
        frame = new AspectFrame(this);
        frame.setBackgroundColor(Color.BLACK);
        surface = new SurfaceView(this);
        surface.setSecure(!allowRecording);
        frame.addView(surface, new FrameLayout.LayoutParams(-1, -1, Gravity.CENTER));
        frame.picture = surface;
        watermark = new VideoWatermark(this);
        watermark.setTextColor(Color.WHITE);
        watermark.setShadowLayer(dp(2), 0, dp(1), 0x73000000);
        watermark.setVisibility(View.GONE);
        frame.addView(watermark, new FrameLayout.LayoutParams(-2, -2, Gravity.TOP | Gravity.START));
        frame.setOnClickListener(v -> { if (full) setControlsShown(!controlsShown); else togglePlay(); });
        player.addView(frame, new LinearLayout.LayoutParams(-1, -2));
        loadWatermark(content);

        // The control bar, left to right like the web player.
        controls = column();
        controlsShown = true;
        controls.setLayoutDirection(View.LAYOUT_DIRECTION_LTR);
        controls.setPadding(dp(8), dp(2), dp(8), dp(8));
        seek = new SeekBar(this);
        seek.setLayoutDirection(View.LAYOUT_DIRECTION_LTR);
        seek.setEnabled(false);
        seek.setProgressTintList(ColorStateList.valueOf(ORANGE));
        seek.setThumbTintList(ColorStateList.valueOf(ORANGE));
        seek.setProgressBackgroundTintList(ColorStateList.valueOf(0x66ffffff));
        seek.setOnSeekBarChangeListener(new SeekBar.OnSeekBarChangeListener() {
            @Override public void onStartTrackingTouch(SeekBar bar) { dragging = true; }
            @Override public void onProgressChanged(SeekBar bar, int target, boolean user) {
                if (!user || !prepared) return;
                updateClock(target);
                if (!dragging) moveTo(target);
            }
            @Override public void onStopTrackingTouch(SeekBar bar) {
                dragging = false;
                moveTo(bar.getProgress());
            }
        });
        controls.addView(seek, new LinearLayout.LayoutParams(-1, dp(32)));
        LinearLayout buttons = row();
        play = new IconButton(this, IconButton.PLAY, "پخش", this::togglePlay);
        enable(play, false);
        IconButton back = new IconButton(this, IconButton.BACK, "۱۰ ثانیه عقب", () -> skip(-10000));
        IconButton forward = new IconButton(this, IconButton.FORWARD, "۱۰ ثانیه جلو", () -> skip(10000));
        speed = text("1×", 13, Color.WHITE, true);
        speed.setGravity(Gravity.CENTER);
        speed.setBackground(rounded(0x24ffffff, 9, 0x33ffffff));
        speed.setContentDescription("سرعت پخش");
        speed.setOnClickListener(v -> { speedIndex = (speedIndex + 1) % SPEEDS.length; applySpeed(); });
        fullscreen = new IconButton(this, IconButton.EXPAND, "تمام‌صفحه", this::toggleFullscreen);
        clock = text("0:00 / 0:00", 12, 0xccffffff, false);
        clock.setTextDirection(View.TEXT_DIRECTION_LTR);
        clock.setPadding(dp(6), 0, dp(4), 0);
        clock.setSingleLine(true);
        for (View view : new View[]{play, back, forward}) {
            LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(dp(42), dp(38));
            params.rightMargin = dp(6);
            buttons.addView(view, params);
        }
        buttons.addView(clock, new LinearLayout.LayoutParams(0, -2, 1));
        LinearLayout.LayoutParams speedParams = new LinearLayout.LayoutParams(dp(52), dp(38));
        speedParams.rightMargin = dp(6);
        buttons.addView(speed, speedParams);
        buttons.addView(fullscreen, new LinearLayout.LayoutParams(dp(42), dp(38)));
        controls.addView(buttons);
        player.addView(controls);
        add(body, player, 12);

        LinearLayout about = card();
        add(about, text(course.optString("title"), 13, ORANGE, true), 2);
        TextView title = text(lesson.optString("title"), 18, NAVY, true);
        add(about, title, 4);
        playbackStatus = text("در حال دریافت ویدئو…", 13, MUTED, false);
        add(about, playbackStatus, 0);
        View questions = questionsButton(course, lesson);
        if (questions != null) {
            about.addView(new View(this), new LinearLayout.LayoutParams(1, dp(12)));
            add(about, questions, 0);
        }
        LinearLayout description = description(lesson.optString("description"));
        if (description != null) {
            View rule = new View(this);
            rule.setBackgroundColor(LINE);
            LinearLayout.LayoutParams ruleParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(1));
            ruleParams.topMargin = dp(12);
            ruleParams.bottomMargin = dp(12);
            about.addView(rule, ruleParams);
            add(about, description, 0);
        }
        View support = courseContact(course);
        if (support != null) add(about, support, 0);
        View offer = miniButton(course);
        if (offer != null) {
            about.addView(new View(this), new LinearLayout.LayoutParams(1, dp(12)));
            add(about, offer, 0);
        }
        // The video screen itself does not scroll, so the card under the video scrolls on its own:
        // a long description with boxes is read to the end without moving the video.
        ScrollView aboutScroll = new ScrollView(this);
        aboutScroll.setClipToPadding(false);
        aboutScroll.setVerticalScrollBarEnabled(false);
        aboutScroll.addView(about, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        info = aboutScroll;
        body.addView(aboutScroll, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));

        surface.getHolder().addCallback(new SurfaceHolder.Callback() {
            @Override public void surfaceCreated(SurfaceHolder holder) { if (PlayerActivity.this.player != null) PlayerActivity.this.player.setDisplay(holder); }
            @Override public void surfaceChanged(SurfaceHolder holder, int format, int width, int height) { }
            @Override public void surfaceDestroyed(SurfaceHolder holder) { if (PlayerActivity.this.player != null) PlayerActivity.this.player.setDisplay(null); }
        });
        prepare(content);
    }

    private void loadWatermark(JSONObject content) {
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
            player.setOnVideoSizeChangedListener((media, videoWidth, videoHeight) -> {
                if (media == player && videoWidth > 0 && videoHeight > 0) frame.setVideoAspect(videoWidth / (float) videoHeight);
            });
            player.setOnPreparedListener(media -> {
                if (media != player) return;
                prepared = true;
                duration = Math.max(0, media.getDuration());
                seek.setMax(Math.max(1, duration));
                seek.setEnabled(duration > 0);
                enable(play, true);
                if (lastPosition > 0 && lastPosition < duration - 3000) moveTo(lastPosition);
                else lastPosition = 0;
                playbackStatus.setText(stream == null ? "آمادهٔ پخش" : "آمادهٔ پخش · با ذخیرهٔ امن روی دستگاه");
                updateClock(lastPosition);
                timer.removeCallbacks(tick);
                timer.post(tick);
            });
            player.setOnCompletionListener(media -> {
                if (media != player) return;
                watermarkReplay = true;
                if (stream != null) stream.setCacheWriting(false);
                lastPosition = 0;
                rememberPosition();
                play.setGlyph(IconButton.PLAY, "پخش");
                if (full) setControlsShown(true);
                flushWatchTime();
            });
            player.setOnInfoListener((media, code, extra) -> {
                if (media == player && code == MediaPlayer.MEDIA_INFO_BUFFERING_START) playbackStatus.setText("در حال دریافت بخش بعدی…");
                if (media == player && code == MediaPlayer.MEDIA_INFO_BUFFERING_END) playbackStatus.setText("در حال پخش");
                return false;
            });
            player.setOnErrorListener((media, what, extra) -> {
                if (media == player) playbackFailed("پخش قطع شد. اینترنت یا دسترسی را بررسی کن و دوباره امتحان کن.");
                return true;
            });
            player.prepareAsync();
        } catch (Exception error) {
            playbackFailed(message(error));
        }
    }

    private void moveTo(int target) {
        if (!prepared || player == null) return;
        lastPosition = Math.max(0, Math.min(target, Math.max(0, duration - 500)));
        player.seekTo(lastPosition, MediaPlayer.SEEK_CLOSEST);
        seek.setProgress(lastPosition);
        updateClock(lastPosition);
    }

    private void skip(int millis) {
        if (!prepared || player == null) return;
        moveTo(player.getCurrentPosition() + millis);
    }

    private void togglePlay() {
        if (!prepared || player == null) return;
        if (player.isPlaying()) {
            player.pause();
            if (stream != null) stream.setCacheWriting(false);
            play.setGlyph(IconButton.PLAY, "پخش");
            rememberPosition();
            flushWatchTime();
            if (full) setControlsShown(true);
        } else {
            if (watermarkReplay && markPositions.length > 1) {
                watermarkStart = (watermarkStart + 1 + watermarkRandom.nextInt(markPositions.length - 1)) % markPositions.length;
                watermarkReplay = false;
            }
            if (stream != null) stream.setCacheWriting(true);
            player.start();
            applySpeed();
            play.setGlyph(IconButton.PAUSE, "مکث");
            playbackStatus.setText("در حال پخش");
        }
    }

    private void applySpeed() {
        float rate = SPEEDS[speedIndex];
        speed.setText((rate == (int) rate ? String.valueOf((int) rate) : String.valueOf(rate)) + "×");
        // Changing the speed of a paused player would start it, so a paused player gets it on the next play.
        if (player == null || !prepared || !player.isPlaying()) return;
        try { player.setPlaybackParams(player.getPlaybackParams().setSpeed(rate)); }
        catch (RuntimeException ignored) { }
    }

    private final Runnable tick = new Runnable() {
        @Override public void run() {
            if (!prepared || player == null) return;
            if (stream != null && stream.expired()) {
                playbackFailed("مهلت پخش تمام شد. برای اعتبارسنجی دوباره امتحان کن.");
                return;
            }
            if (stream != null && stream.renewalDue() && !renewing) renewStream();
            try {
                int position = player.getCurrentPosition();
                countWatchTime(player.isPlaying());
                if (!dragging) {
                    if (player.isPlaying()) lastPosition = position;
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

    private void countWatchTime(boolean playing) {
        long now = SystemClock.elapsedRealtime();
        if (!playing) {
            lastTickAt = 0;
            return;
        }
        if (lastTickAt > 0) watchedSeconds += Math.min(2000, now - lastTickAt) / 1000.0;
        lastTickAt = now;
        if (!pingStarted) {
            pingStarted = true;
            sendPing(0, true);
        }
        if (watchedSeconds >= 60) flushWatchTime();
    }

    private void flushWatchTime() {
        lastTickAt = 0;
        int seconds = (int) watchedSeconds;
        if (seconds <= 0) return;
        watchedSeconds -= seconds;
        sendPing(Math.min(65, seconds), false);
    }

    private void sendPing(int seconds, boolean start) {
        final long lesson = lessonId;
        if (lesson == 0) return;
        try { pings.execute(() -> api.ping(lesson, seconds, start)); }
        catch (RuntimeException ignored) { }
    }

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

    // The watermark changes colour as it moves, starting from the publisher's colour (the same in every player).
    private static final String[] MARK_COLORS = { "#ffffff", "#ffe14d", "#5cf2ff", "#ff8fb1", "#9dff8a" };

    private void rotateWatermark(int position) {
        if (marks == null || marks.length() == 0) return;
        int index = Math.max(0, position / (markEvery * 1000));
        watermark.setVisibility(View.VISIBLE);
        int mark = index % marks.length();
        watermark.setText(marks.optString(mark));
        JSONObject style = markStyles == null ? new JSONObject() : markStyles.optJSONObject(mark);
        if (style == null) style = new JSONObject();
        // Same look as the web and Windows players: outlined text sized to the video's height, never faint, and a
        // new colour each time it moves so it stands out on any picture.
        watermark.setAlpha(Math.max(50, Math.min(100, style.optInt("opacity", 80))) / 100f);
        String own = style.optString("color", "#ffffff").toLowerCase(java.util.Locale.ROOT);
        if (!own.matches("#[0-9a-f]{6}")) own = "#ffffff";
        java.util.List<String> colors = new java.util.ArrayList<>();
        colors.add(own);
        for (String color : MARK_COLORS) if (!color.equals(own)) colors.add(color);
        watermark.setTextColor(Color.parseColor(colors.get(index % colors.size())));
        String outline = style.optString("stroke_color", "#000000");
        watermark.setOutline(dp(Math.min(6, Math.max(1, style.optInt("stroke", 1)))),
            Color.parseColor(outline.matches("#[0-9a-fA-F]{6}") ? outline : "#000000"));
        float size = Math.min(72, Math.max(12, style.optInt("size", 18)));
        float height = frame.getHeight() / getResources().getDisplayMetrics().density;
        watermark.setTextSize(TypedValue.COMPLEX_UNIT_DIP, Math.min(size * 1.5f, Math.max(14, size * height / 600)));
        watermark.setTypeface(style.optInt("weight", 600) >= 600 ? bold : regular);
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
        clock.setText(time(position) + " / " + time(duration));
    }

    private void rememberPosition() {
        if (progressKey == null) return;
        prefs.edit().putInt(progressKey + ":resume", lastPosition).apply();
    }

    private void playbackFailed(String error) {
        final JSONObject course = currentCourse;
        final JSONObject lesson = currentLesson;
        closePlayback();
        if (lesson == null) { showCourses(error); return; }
        screen(lesson.optString("title"), true, () -> showCourse(course));
        add(body, text(error, 15, RED, false));
        add(body, button("تلاش دوباره", true, () -> openLesson(course, lesson)));
    }

    private void toggleFullscreen() {
        if (frame == null) return;
        full = !full;
        toolbar.setVisibility(full ? View.GONE : View.VISIBLE);
        if (info != null) info.setVisibility(full ? View.GONE : View.VISIBLE);
        frame.fill = full;
        View box = (View) frame.getParent();
        LinearLayout.LayoutParams boxParams = (LinearLayout.LayoutParams) box.getLayoutParams();
        boxParams.height = full ? ViewGroup.LayoutParams.MATCH_PARENT : ViewGroup.LayoutParams.WRAP_CONTENT;
        boxParams.bottomMargin = full ? 0 : dp(12);
        box.setLayoutParams(boxParams);
        LinearLayout.LayoutParams frameParams = (LinearLayout.LayoutParams) frame.getLayoutParams();
        frameParams.height = full ? 0 : ViewGroup.LayoutParams.WRAP_CONTENT;
        frameParams.weight = full ? 1 : 0;
        frame.setLayoutParams(frameParams);
        if (full) box.setBackgroundColor(NAVY900);
        else box.setBackground(rounded(NAVY900, 18, 0));
        shell.setBackgroundColor(full ? NAVY900 : BG);
        fullscreen.setGlyph(full ? IconButton.SHRINK : IconButton.EXPAND, full ? "خروج از تمام‌صفحه" : "تمام‌صفحه");
        setRequestedOrientation(full ? ActivityInfo.SCREEN_ORIENTATION_SENSOR_LANDSCAPE : ActivityInfo.SCREEN_ORIENTATION_UNSPECIFIED);
        getWindow().getDecorView().setSystemUiVisibility(full ? View.SYSTEM_UI_FLAG_FULLSCREEN |
            View.SYSTEM_UI_FLAG_HIDE_NAVIGATION | View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY : lightBars());
        shell.requestApplyInsets();
        placeControls();
    }

    /** Fullscreen: the controls over the bottom of the picture, on a dark fade. Otherwise: under the picture. */
    private void placeControls() {
        if (controls == null || frame == null || playerBox == null) return;
        timer.removeCallbacks(hideControls);
        ViewGroup parent = (ViewGroup) controls.getParent();
        if (parent != null) parent.removeView(controls);
        controls.animate().cancel();
        controls.setTranslationY(0);
        controls.setAlpha(1f);
        controls.setVisibility(View.VISIBLE);
        controlsShown = true;
        if (full) {
            controls.setBackground(new GradientDrawable(GradientDrawable.Orientation.BOTTOM_TOP, new int[]{0xcc000000, 0x00000000}));
            controls.setPadding(dp(16), dp(36), dp(16), dp(12));
            frame.addView(controls, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.BOTTOM));
        } else {
            controls.setBackground(null);
            controls.setPadding(dp(8), dp(2), dp(8), dp(8));
            playerBox.addView(controls);
        }
        scheduleHide();
    }

    /** Hides the fullscreen controls in a few seconds, only while the video plays. */
    private void scheduleHide() {
        timer.removeCallbacks(hideControls);
        if (!full || !controlsShown || !prepared || player == null) return;
        try { if (!player.isPlaying()) return; } catch (IllegalStateException e) { return; }
        timer.postDelayed(hideControls, 3500);
    }

    private void setControlsShown(boolean shown) {
        if (controls == null) return;
        if (!full) shown = true;
        controlsShown = shown;
        timer.removeCallbacks(hideControls);
        controls.animate().cancel();
        if (shown) {
            controls.setVisibility(View.VISIBLE);
            controls.animate().translationY(0).alpha(1f).setDuration(200).start();
            scheduleHide();
        } else {
            controls.animate().translationY(controls.getHeight()).alpha(0f).setDuration(260)
                .withEndAction(() -> { if (!controlsShown) controls.setVisibility(View.INVISIBLE); }).start();
        }
    }

    // Any touch on the fullscreen controls (a button, the seek bar) starts the wait again; a pause keeps them up.
    @Override public boolean dispatchTouchEvent(android.view.MotionEvent event) {
        boolean handled = super.dispatchTouchEvent(event);
        if (full && controlsShown) {
            int action = event.getActionMasked();
            if (action == android.view.MotionEvent.ACTION_DOWN) timer.removeCallbacks(hideControls);
            if (action == android.view.MotionEvent.ACTION_UP || action == android.view.MotionEvent.ACTION_CANCEL) scheduleHide();
        }
        return handled;
    }

    private void closePlayback() {
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        generation++;
        if (full) toggleFullscreen();
        timer.removeCallbacks(tick);
        timer.removeCallbacks(hideControls);
        if (prepared && player != null) {
            try { if (player.isPlaying()) lastPosition = player.getCurrentPosition(); }
            catch (IllegalStateException ignored) { }
        }
        rememberPosition();
        flushWatchTime();
        progressKey = null;
        lessonId = 0;
        watchedSeconds = 0;
        pingStarted = false;
        prepared = dragging = renewing = false;
        duration = lastPosition = 0;
        frame = null;
        info = null;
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

    // ---------- Mandatory update ----------

    private boolean requireUpdate(Exception error) {
        if (!(error instanceof NativeApi.HttpFailure) || ((NativeApi.HttpFailure) error).status != 426) return false;
        if (update != null) return true;
        NativeApi.HttpFailure failure = (NativeApi.HttpFailure) error;
        update = failure.body == null ? null : failure.body.optJSONObject("update");
        if (update == null) update = new JSONObject();
        if (sheet != null) sheet.dialog.dismiss();
        if (window != null) window.dismiss();
        closePlayback();
        courses = new JSONArray();
        currentCourse = currentLesson = null;
        showUpdate();
        return true;
    }

    private void showUpdate() {
        screen(null, true, null);
        toolbar.setVisibility(View.GONE);
        LinearLayout center = column();
        center.setGravity(Gravity.CENTER);
        LinearLayout box = card();
        box.setGravity(Gravity.CENTER_HORIZONTAL);
        box.setPadding(dp(22), dp(26), dp(22), dp(22));
        ImageView image = logo(40);
        box.addView(image);
        TextView title = text("نسخهٔ تازهٔ ویدرو آماده است", 19, NAVY, true);
        title.setGravity(Gravity.CENTER);
        title.setPadding(0, dp(18), 0, dp(8));
        add(box, title, 0);
        TextView about = text("برای ادامهٔ تماشای دوره‌ها، ویدرو را به‌روزرسانی کن. دوره‌ها و فعال‌سازی‌ات سر جایشان می‌مانند.", 14, MUTED, false);
        about.setGravity(Gravity.CENTER);
        add(box, about, 16);
        updateBar = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        updateBar.setMax(100);
        updateBar.setProgressTintList(ColorStateList.valueOf(ORANGE));
        updateBar.setProgressBackgroundTintList(ColorStateList.valueOf(LINE));
        updateBar.setVisibility(View.GONE);
        add(box, updateBar, 6);
        updateStatus = text("", 13, MUTED, false);
        updateStatus.setGravity(Gravity.CENTER);
        add(box, updateStatus, 10);
        updateButton = button("به‌روزرسانی", true, this::startUpdate);
        add(box, updateButton, 0);
        center.addView(box, new LinearLayout.LayoutParams(-1, -2));
        body.addView(center, new LinearLayout.LayoutParams(-1, -1));
        body.setGravity(Gravity.CENTER);
    }

    private Uri updateUrl() {
        String url = update == null ? "" : update.optString("url");
        String hash = update == null ? "" : update.optString("sha256");
        if (!url.startsWith("https://") || !hash.matches("[a-f0-9]{64}")) return null;
        return Uri.parse(url);
    }

    private void startUpdate() {
        if (updating) return;
        Uri url = updateUrl();
        if (url == null) {
            try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(DOWNLOAD_PAGE))); }
            catch (RuntimeException error) { updateStatus.setText(DOWNLOAD_PAGE); }
            return;
        }
        if (!getPackageManager().canRequestPackageInstalls()) {
            // Android asks once whether Videro may install its own updates.
            waitingForInstallPermission = true;
            updateStatus.setTextColor(MUTED);
            updateStatus.setText("در صفحهٔ بعد «اجازه از این منبع» را روشن کن و برگرد.");
            try {
                startActivity(new Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:" + getPackageName())));
            } catch (RuntimeException error) {
                waitingForInstallPermission = false;
                updateStatus.setText("اجازهٔ نصب را از تنظیمات اندروید برای ویدرو روشن کن.");
            }
            return;
        }
        updating = true;
        enable(updateButton, false);
        updateBar.setVisibility(View.VISIBLE);
        updateBar.setProgress(0);
        updateStatus.setTextColor(MUTED);
        updateStatus.setText("در حال دریافت نسخهٔ تازه…");
        final String expected = update.optString("sha256");
        io.execute(() -> {
            File apk = new File(getCacheDir(), "update.apk");
            try {
                download(url.toString(), apk, expected);
                runOnUiThread(() -> updateStatus.setText("در حال نصب…"));
                install(apk);
            } catch (Exception error) {
                apk.delete();
                runOnUiThread(() -> updateFailed(error instanceof IOException && error.getMessage() != null &&
                    error.getMessage().matches(".*[آ-ی].*") ? error.getMessage() : "دریافت نسخهٔ تازه ممکن نشد. اینترنت را بررسی کن و دوباره بزن."));
            }
        });
    }

    private void updateFailed(String reason) {
        updating = false;
        if (updateButton == null) return;
        enable(updateButton, true);
        updateButton.setText("تلاش دوباره");
        updateBar.setVisibility(View.GONE);
        updateStatus.setTextColor(RED);
        updateStatus.setText(reason);
    }

    private void download(String address, File target, String expected) throws Exception {
        HttpURLConnection conn = null;
        URL url = new URL(address);
        for (int hop = 0; ; hop++) {
            conn = NativeApi.connect(url);
            conn.setReadTimeout(30000);
            int status = conn.getResponseCode();
            if (status >= 300 && status < 400 && hop < 4) {
                String next = conn.getHeaderField("Location");
                conn.disconnect();
                if (next == null) throw new IOException();
                url = new URL(url, next);
                continue;
            }
            if (status != 200) { conn.disconnect(); throw new IOException(); }
            break;
        }
        long total = conn.getContentLengthLong();
        MessageDigest sha = MessageDigest.getInstance("SHA-256");
        try (InputStream in = conn.getInputStream(); OutputStream out = new FileOutputStream(target)) {
            byte[] buffer = new byte[65536];
            long received = 0;
            int shown = -1;
            for (int length; (length = in.read(buffer)) != -1;) {
                out.write(buffer, 0, length);
                sha.update(buffer, 0, length);
                received += length;
                if (received > 300L * 1024 * 1024) throw new IOException("فایل دریافتی بزرگ‌تر از حد انتظار است.");
                int percent = total > 0 ? (int) (received * 100 / total) : -1;
                if (percent != shown && percent >= 0) {
                    shown = percent;
                    runOnUiThread(() -> {
                        if (updateBar == null) return;
                        updateBar.setProgress(percent);
                        updateStatus.setText("در حال دریافت… " + persian(percent) + "٪");
                    });
                }
            }
        } finally {
            conn.disconnect();
        }
        StringBuilder hex = new StringBuilder(64);
        for (byte value : sha.digest()) hex.append(String.format(Locale.ROOT, "%02x", value & 255));
        if (!hex.toString().equals(expected)) throw new IOException("فایل دریافتی با نسخهٔ رسمی یکی نیست و نصب نشد. دوباره امتحان کن.");
    }

    private void install(File apk) throws IOException {
        PackageInstaller installer = getPackageManager().getPackageInstaller();
        PackageInstaller.SessionParams params = new PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL);
        params.setAppPackageName(getPackageName());
        int id = installer.createSession(params);
        try (PackageInstaller.Session session = installer.openSession(id)) {
            try (InputStream in = new FileInputStream(apk); OutputStream out = session.openWrite("videro.apk", 0, apk.length())) {
                byte[] buffer = new byte[65536];
                for (int length; (length = in.read(buffer)) != -1;) out.write(buffer, 0, length);
                session.fsync(out);
            }
            Intent callback = new Intent(this, PlayerActivity.class).setAction(INSTALL_STATUS);
            int flags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 31 ? PendingIntent.FLAG_MUTABLE : 0);
            session.commit(PendingIntent.getActivity(this, id, callback, flags).getIntentSender());
        } finally {
            apk.delete();
        }
    }

    @Override protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        if (!INSTALL_STATUS.equals(intent.getAction())) return;
        int status = intent.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE);
        if (status == PackageInstaller.STATUS_PENDING_USER_ACTION) {
            Intent confirm = intent.getParcelableExtra(Intent.EXTRA_INTENT);
            if (confirm != null) {
                try { startActivity(confirm); return; }
                catch (RuntimeException ignored) { }
            }
        }
        if (status == PackageInstaller.STATUS_SUCCESS) return; // Android restarts Videro on the new version.
        updateFailed(status == PackageInstaller.STATUS_FAILURE_ABORTED ? "نصب لغو شد. برای ادامه دوباره بزن."
            : "نصب نسخهٔ تازه انجام نشد. دوباره بزن.");
    }

    @Override protected void onResume() {
        super.onResume();
        if (waitingForInstallPermission && update != null) {
            waitingForInstallPermission = false;
            if (getPackageManager().canRequestPackageInstalls()) startUpdate();
            else updateStatus.setText("بدون این اجازه، ویدرو نمی‌تواند خودش را به‌روز کند.");
        }
    }

    // ---------- Helpers ----------

    private boolean visible(int request) { return generation == request && !isFinishing() && !isDestroyed(); }

    private static String time(int millis) {
        int seconds = Math.max(0, millis) / 1000;
        return seconds >= 3600 ? String.format(Locale.ROOT, "%d:%02d:%02d", seconds / 3600, seconds / 60 % 60, seconds % 60)
            : String.format(Locale.ROOT, "%d:%02d", seconds / 60, seconds % 60);
    }

    private static String bytes(long length) {
        if (length == 0) return "۰ مگابایت";
        if (length < 1024 * 1024) return persian(Math.round(length / 1024.0)) + " کیلوبایت";
        return persian(Math.round(length / (1024.0 * 1024))) + " مگابایت";
    }

    private static String message(Exception error) {
        if (error instanceof NativeApi.HttpFailure) return error.getMessage();
        if (error instanceof IOException && error.getMessage() != null && error.getMessage().matches(".*[آ-ی].*"))
            return error.getMessage();
        return "ارتباط برقرار نشد. اینترنت را بررسی کن و دوباره امتحان کن.";
    }

    @Override public void onBackPressed() {
        if (update != null) { super.onBackPressed(); return; }
        if (full) toggleFullscreen();
        else if (currentLesson != null) showCourse(currentCourse);
        else if (currentCourse != null) leaveCourse();
        else super.onBackPressed();
    }

    @Override protected void onPause() {
        if (prepared && player != null && player.isPlaying()) {
            player.pause();
            if (stream != null) stream.setCacheWriting(false);
            play.setGlyph(IconButton.PLAY, "پخش");
            lastPosition = player.getCurrentPosition();
            rememberPosition();
            flushWatchTime();
        }
        super.onPause();
    }

    @Override protected void onDestroy() {
        closePlayback();
        if (sheet != null) sheet.dialog.dismiss();
        if (window != null) window.dismiss();
        io.shutdownNow();
        talks.shutdownNow();
        pings.shutdown();
        super.onDestroy();
    }
}
