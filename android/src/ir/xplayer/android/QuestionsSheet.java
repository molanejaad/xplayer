package ir.xplayer.android;

import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;
import org.json.JSONArray;
import org.json.JSONObject;

/** «سؤال‌های شما» of one lesson: ask the teacher, see your own waiting questions and everyone's answered ones. */
final class QuestionsSheet extends Sheet {
    private static final int SHOWN = 10;
    private final long lesson;
    private final Runnable seen;
    private final LinearLayout list;
    private final TextView status;
    private final EditText input;
    private final TextView send;
    private boolean told;

    /** @param loaded what the lesson page already fetched, or null
     *  @param seen runs once the viewer's fresh answers are marked as read */
    QuestionsSheet(PlayerActivity app, long lesson, String lessonTitle, JSONObject loaded, Runnable seen) {
        super(app, "سؤال‌های شما", lessonTitle);
        this.lesson = lesson;
        this.seen = seen;
        LinearLayout form = app.card();
        app.add(form, app.text("سؤالتان دربارهٔ این قسمت", 14, PlayerActivity.NAVY, true), 8);
        input = field("مدرس جواب می‌دهد و بعد، سؤال و جواب برای بقیه هم دیده می‌شود.", 500, 3);
        input.setBackground(app.rounded(PlayerActivity.BG, 12, PlayerActivity.LINE));
        app.add(form, input, 10);
        send = app.button("فرستادن سؤال", true, this::ask);
        app.add(form, send, 6);
        status = app.text("", 13, PlayerActivity.MUTED, false);
        status.setVisibility(View.GONE);
        app.add(form, status, 0);
        app.add(content, form, 14);
        list = app.column();
        app.add(content, list, 0);
        show();
        if (loaded != null) fill(loaded);
        else load();
    }

    private void load() {
        list.removeAllViews();
        app.add(list, app.text("در حال دریافت سؤال‌ها…", 14, PlayerActivity.MUTED, false));
        app.talk(() -> app.api.questions(lesson), dialog::isShowing, this::fill, error -> {
            list.removeAllViews();
            app.add(list, app.text(error, 14, PlayerActivity.RED, false));
            app.add(list, app.button("تلاش دوباره", false, this::load));
        });
    }

    private void ask() {
        String question = input.getText().toString();
        if (question.trim().isEmpty()) { tell("سؤالتان را بنویسید.", PlayerActivity.RED); return; }
        app.enable(send, false);
        tell("در حال فرستادن…", PlayerActivity.MUTED);
        app.talk(() -> app.api.ask(lesson, question), dialog::isShowing, answer -> {
            app.enable(send, true);
            input.setText("");
            tell("سؤالتان ثبت شد. جواب مدرس همین‌جا نمایش داده می‌شود.", PlayerActivity.GREEN);
            fill(answer);
        }, error -> {
            app.enable(send, true);
            tell(error, PlayerActivity.RED);
        });
    }

    private void tell(String value, int color) {
        status.setVisibility(View.VISIBLE);
        status.setTextColor(color);
        status.setText(value);
    }

    private void fill(JSONObject found) {
        list.removeAllViews();
        JSONArray waiting = found.optJSONArray("waiting");
        JSONArray answered = found.optJSONArray("answered");
        int own = waiting == null ? 0 : waiting.length();
        int all = answered == null ? 0 : answered.length();
        for (int i = 0; i < own; i++) {
            LinearLayout box = box(0xfffff6e0);
            app.add(box, written(waiting.optString(i), 15, PlayerActivity.NAVY, true), 6);
            LinearLayout line = app.row();
            line.addView(app.text("در انتظار جواب", 12, 0xff9a6400, true));
            TextView only = app.text("فقط خودتان می‌بینید", 12, PlayerActivity.MUTED, false);
            only.setPaddingRelative(app.dp(8), 0, 0, 0);
            line.addView(only);
            app.add(box, line, 0);
            app.add(list, box, 10);
        }
        for (int i = 0; i < Math.min(all, SHOWN); i++) answer(answered.optJSONObject(i));
        if (all > SHOWN) {
            TextView[] more = new TextView[1];
            more[0] = app.button(PlayerActivity.persian(all - SHOWN) + " سؤال دیگر", false, () -> {
                list.removeView(more[0]);
                for (int i = SHOWN; i < all; i++) answer(answered.optJSONObject(i));
            });
            app.add(list, more[0], 10);
        }
        if (own + all == 0) app.add(list, app.text("هنوز سؤال جواب‌داده‌شده‌ای نیست.", 14, PlayerActivity.MUTED, false));
        if (found.optInt("new") > 0 && !told) {
            told = true;
            app.talk(() -> { app.api.questionsSeen(lesson); return null; }, () -> !app.isDestroyed(), done -> seen.run(), error -> { });
        }
    }

    private LinearLayout box(int color) {
        LinearLayout box = app.column();
        box.setBackground(app.rounded(color, 12, PlayerActivity.LINE));
        box.setPadding(app.dp(14), app.dp(12), app.dp(14), app.dp(12));
        return box;
    }

    private void answer(JSONObject row) {
        if (row == null) return;
        LinearLayout box = box(PlayerActivity.SURFACE);
        app.add(box, written(row.optString("question"), 15, PlayerActivity.NAVY, true), 6);
        if (row.optBoolean("own")) {
            LinearLayout line = app.row();
            if (row.optBoolean("new")) line.addView(app.freshTag());
            TextView mine = app.text("سؤال شما", 12, PlayerActivity.MUTED, false);
            if (row.optBoolean("new")) mine.setPaddingRelative(app.dp(8), 0, 0, 0);
            line.addView(mine);
            app.add(box, line, 6);
        }
        // The answer, with an orange line on its right.
        LinearLayout reply = new LinearLayout(app);
        View rule = new View(app);
        rule.setBackgroundColor(PlayerActivity.ORANGE);
        reply.addView(rule, new LinearLayout.LayoutParams(app.dp(3), ViewGroup.LayoutParams.MATCH_PARENT));
        LinearLayout words = app.column();
        words.setPaddingRelative(app.dp(12), 0, 0, 0);
        app.add(words, app.text("جواب مدرس", 12, PlayerActivity.MUTED, false), 2);
        app.add(words, written(row.optString("answer"), 15, PlayerActivity.TEXT, false), 0);
        reply.addView(words, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        app.add(box, reply, 0);
        app.add(list, box, 10);
    }
}
