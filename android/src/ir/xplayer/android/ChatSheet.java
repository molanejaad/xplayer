package ir.xplayer.android;

import android.app.Dialog;
import android.content.Intent;
import android.graphics.Bitmap;
import android.net.Uri;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.TextView;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import org.json.JSONArray;
import org.json.JSONObject;

/** «پیام به مدرس»: the viewer's private conversation with the teacher of one course, with text and pictures. */
final class ChatSheet extends Sheet {
    static final int PICK = 41;
    private final long course;
    private final Runnable read;
    private final List<byte[]> pictures = new ArrayList<>();
    private int maxImages = 3;
    private int maxBytes = 2 * 1024 * 1024;
    private EditText input;
    private TextView counter;
    private TextView send;
    private TextView add;
    private TextView hint;
    private LinearLayout previews;
    private TextView problem;
    private boolean sending;
    private boolean preparing;
    private final Map<String, Bitmap> thumbnails = new HashMap<>();
    private int loading;

    /** @param read runs once the conversation is open, when the teacher's answer counts as read */
    ChatSheet(PlayerActivity app, long course, String courseTitle, boolean on, Runnable read) {
        super(app, on ? "پیام به مدرس" : "پیام‌های شما و مدرس", courseTitle + " · فقط شما و مدرس این گفت‌وگو را می‌بینید.");
        this.course = course;
        this.read = read;
        show();
        load();
    }

    private void load() {
        content.removeAllViews();
        app.add(content, app.text("در حال دریافت پیام‌ها…", 14, PlayerActivity.MUTED, false));
        app.talk(() -> app.api.chat(course), dialog::isShowing, chat -> {
            read.run();
            fill(chat);
        }, error -> {
            content.removeAllViews();
            app.add(content, app.text(error, 14, PlayerActivity.RED, false));
            app.add(content, app.button("تلاش دوباره", false, this::load));
        });
    }

    private void fill(JSONObject chat) {
        content.removeAllViews();
        JSONArray messages = chat.optJSONArray("messages");
        loading = 12;
        // From the newest one back, so its pictures come first.
        for (int i = messages == null ? -1 : messages.length() - 1; i >= 0; i--) {
            JSONObject message = messages.optJSONObject(i);
            if (message != null) bubble(message);
        }
        if (messages == null || messages.length() == 0)
            app.add(content, app.text("پیامتان را پایین همین صفحه بنویسید.", 14, PlayerActivity.MUTED, false));
        maxImages = chat.optInt("max_images", 3);
        maxBytes = chat.optInt("max_image_bytes", maxBytes);
        boolean on = chat.optBoolean("on");
        title.setText(on ? "پیام به مدرس" : "پیام‌های شما و مدرس");
        if (!on) {
            footer.removeAllViews();
            input = null;
            TextView closed = app.text("مدرس ارسال پیام برای این دوره را بسته است. پیام‌های قبلی همین‌جا می‌مانند.", 14, PlayerActivity.MUTED, false);
            closed.setPadding(0, app.dp(10), 0, 0);
            footer.addView(closed);
        } else if (input == null) composer(chat.optInt("limit", 1000));
        scroll.post(() -> scroll.fullScroll(View.FOCUS_DOWN));
    }

    private void bubble(JSONObject message) {
        boolean teacher = message.optBoolean("teacher");
        LinearLayout box = app.column();
        box.setBackground(app.rounded(teacher ? 0xffe6e9f2 : PlayerActivity.SURFACE, 16, teacher ? 0 : PlayerActivity.LINE));
        box.setPadding(app.dp(14), app.dp(10), app.dp(14), app.dp(12));
        box.addView(app.text((teacher ? "مدرس" : "شما") + " · " + PlayerActivity.day(message.optLong("at")), 12, PlayerActivity.MUTED, false));
        String body = message.optString("body");
        if (!body.isEmpty()) {
            TextView words = written(body, 15, PlayerActivity.TEXT, false);
            words.setMaxWidth(app.getResources().getDisplayMetrics().widthPixels * 7 / 10);
            words.setPadding(0, app.dp(4), 0, 0);
            box.addView(words);
        }
        int images = message.optInt("images");
        if (images > 0) {
            LinearLayout row = app.row();
            row.setPadding(0, app.dp(8), 0, 0);
            for (int i = 0; i < images; i++) {
                ImageView small = thumbnail("عکس " + PlayerActivity.persian(i + 1));
                LinearLayout.LayoutParams size = new LinearLayout.LayoutParams(app.dp(72), app.dp(72));
                size.setMarginEnd(app.dp(8));
                row.addView(small, size);
                final long id = message.optLong("id");
                final int index = i;
                String key = id + "-" + index;
                small.setOnClickListener(v -> app.talk(() -> app.api.chatImage(id, index), dialog::isShowing, this::enlarge, this::tell));
                // Pictures of an old part of a long conversation load only when they are opened.
                if (thumbnails.containsKey(key)) small.setImageBitmap(thumbnails.get(key));
                else if (loading-- > 0) app.talk(() -> Pictures.decode(app.api.chatImage(id, index), 200), dialog::isShowing, picture -> {
                    thumbnails.put(key, picture);
                    small.setImageBitmap(picture);
                }, error -> { });
            }
            box.addView(row);
        }
        LinearLayout.LayoutParams place = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        place.gravity = teacher ? Gravity.END : Gravity.START;
        place.bottomMargin = app.dp(10);
        content.addView(box, 0, place);
    }

    private ImageView thumbnail(String name) {
        ImageView small = new ImageView(app);
        small.setScaleType(ImageView.ScaleType.CENTER_CROP);
        small.setBackground(app.rounded(PlayerActivity.BG, 10, PlayerActivity.LINE));
        small.setClipToOutline(true);
        small.setContentDescription(name);
        return small;
    }

    private void enlarge(byte[] data) {
        Bitmap bitmap = Pictures.decode(data, 2400);
        if (bitmap == null) return;
        Dialog view = new Dialog(app, android.R.style.Theme_Black_NoTitleBar_Fullscreen);
        ImageView picture = new ImageView(app);
        picture.setImageBitmap(bitmap);
        picture.setScaleType(ImageView.ScaleType.FIT_CENTER);
        picture.setBackgroundColor(0xff000000);
        picture.setContentDescription("بستن عکس");
        picture.setOnClickListener(v -> view.dismiss());
        view.setContentView(picture);
        view.show();
    }

    private void composer(int limit) {
        footer.removeAllViews();
        footer.setPadding(0, app.dp(10), 0, 0);
        problem = app.text("", 13, PlayerActivity.RED, false);
        problem.setVisibility(View.GONE);
        app.add(footer, problem, 6);
        previews = app.row();
        HorizontalScrollView strip = new HorizontalScrollView(app);
        strip.setHorizontalScrollBarEnabled(false);
        strip.addView(previews);
        app.add(footer, strip, 0);
        input = field("پیام شما", limit, 2);
        app.add(footer, input, 4);
        LinearLayout notes = app.row();
        counter = app.text("", 12, PlayerActivity.MUTED, false);
        notes.addView(counter, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        hint = app.text("", 12, PlayerActivity.MUTED, false);
        notes.addView(hint);
        app.add(footer, notes, 8);
        LinearLayout actions = app.row();
        send = app.button("فرستادن پیام", true, this::send);
        app.addRow(actions, send, 1);
        add = app.button("افزودن عکس", false, this::pick);
        app.addRow(actions, add, 0);
        app.add(footer, actions, 0);
        input.addTextChangedListener(new TextWatcher() {
            @Override public void beforeTextChanged(CharSequence s, int start, int count, int after) { }
            @Override public void onTextChanged(CharSequence s, int start, int before, int count) { }
            @Override public void afterTextChanged(Editable text) {
                counter.setText(PlayerActivity.persian(text.length()) + " از " + PlayerActivity.persian(limit) + " حرف");
                counter.setTextColor(text.length() >= limit ? PlayerActivity.RED : PlayerActivity.MUTED);
            }
        });
        input.setText("");
        showPictures();
    }

    private void tell(String value) {
        if (problem == null) return; // the teacher closed the conversation, so there is no form
        problem.setText(value);
        problem.setVisibility(value.isEmpty() ? View.GONE : View.VISIBLE);
    }

    // ---------- Pictures to send ----------

    private void pick() {
        tell("");
        if (pictures.size() >= maxImages) { tell("حداکثر " + PlayerActivity.persian(maxImages) + " عکس انتخاب کنید."); return; }
        Intent intent = new Intent(Intent.ACTION_GET_CONTENT).setType("image/*").addCategory(Intent.CATEGORY_OPENABLE)
            .putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true);
        try { app.startActivityForResult(intent, PICK); }
        catch (RuntimeException error) { tell("برنامه‌ای برای انتخاب عکس پیدا نشد."); }
    }

    /** What the viewer chose in the phone's gallery. Large pictures are made smaller here, so the server accepts them. */
    void picked(Intent result) {
        if (result == null || input == null || sending || !open()) return;
        List<Uri> chosen = new ArrayList<>();
        if (result.getClipData() != null) {
            for (int i = 0; i < result.getClipData().getItemCount(); i++) {
                Uri uri = result.getClipData().getItemAt(i).getUri();
                if (uri != null) chosen.add(uri);
            }
        } else if (result.getData() != null) chosen.add(result.getData());
        if (chosen.isEmpty()) return;
        if (pictures.size() + chosen.size() > maxImages) { tell("حداکثر " + PlayerActivity.persian(maxImages) + " عکس انتخاب کنید."); return; }
        preparing = true;
        hint.setText("در حال آماده کردن عکس…");
        app.enable(send, false);
        app.enable(add, false);
        app.talk(() -> {
            List<byte[]> ready = new ArrayList<>();
            for (Uri uri : chosen) ready.add(Pictures.prepare(app.getContentResolver(), uri, maxBytes));
            return ready;
        }, dialog::isShowing, ready -> {
            preparing = false;
            pictures.addAll(ready);
            showPictures();
        }, error -> {
            preparing = false;
            showPictures();
            tell("این عکس باز نشد. یک عکس دیگر انتخاب کنید.");
        });
    }

    private void showPictures() {
        app.enable(send, !preparing);
        app.enable(add, !preparing);
        previews.removeAllViews();
        for (byte[] picture : new ArrayList<>(pictures)) {
            ImageView small = thumbnail("برداشتن این عکس");
            small.setImageBitmap(Pictures.decode(picture, 200));
            small.setOnClickListener(v -> {
                if (sending) return;
                pictures.remove(picture);
                showPictures();
            });
            LinearLayout.LayoutParams size = new LinearLayout.LayoutParams(app.dp(56), app.dp(56));
            size.setMarginEnd(app.dp(8));
            size.bottomMargin = app.dp(8);
            previews.addView(small, size);
        }
        hint.setText(pictures.isEmpty() ? "تا " + PlayerActivity.persian(maxImages) + " عکس"
            : PlayerActivity.persian(pictures.size()) + " عکس · برای برداشتن، روی عکس بزنید");
    }

    private void send() {
        String message = input.getText().toString();
        if (sending || preparing) return;
        if (message.trim().isEmpty() && pictures.isEmpty()) { tell("متن پیام را بنویسید."); return; }
        sending = true;
        tell("");
        app.enable(send, false);
        app.enable(add, false);
        input.setEnabled(false);
        hint.setText(pictures.isEmpty() ? "در حال فرستادن…" : "در حال فرستادن عکس…");
        List<byte[]> files = new ArrayList<>(pictures);
        app.talk(() -> app.api.sendMessage(course, message, files), dialog::isShowing, chat -> {
            finished();
            pictures.clear();
            input.setText("");
            showPictures();
            fill(chat);
        }, error -> {
            finished();
            showPictures();
            tell(error);
        });
    }

    private void finished() {
        sending = false;
        input.setEnabled(true);
    }
}
