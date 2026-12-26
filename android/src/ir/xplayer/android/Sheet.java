package ir.xplayer.android;

import android.app.Dialog;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.view.Window;
import android.view.WindowManager;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

/** A page that opens over the course or the player, so the lesson under it stays where it was. */
class Sheet {
    final PlayerActivity app;
    final Dialog dialog;
    final TextView title;
    final TextView note;
    final LinearLayout content;
    final ScrollView scroll;
    /** Stays at the bottom, above the keyboard. */
    final LinearLayout footer;

    Sheet(PlayerActivity app, String heading, String about) {
        this.app = app;
        dialog = new Dialog(app, android.R.style.Theme_Material_Light_NoActionBar);
        LinearLayout page = app.column();
        page.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
        page.setBackgroundColor(PlayerActivity.BG);
        page.setOnApplyWindowInsetsListener((view, insets) -> {
            view.setPadding(insets.getSystemWindowInsetLeft() + app.dp(16), insets.getSystemWindowInsetTop() + app.dp(10),
                insets.getSystemWindowInsetRight() + app.dp(16), insets.getSystemWindowInsetBottom() + app.dp(10));
            return insets;
        });
        LinearLayout head = app.row();
        LinearLayout names = app.column();
        title = app.text(heading, 19, PlayerActivity.NAVY, true);
        app.add(names, title, 2);
        note = app.text(about, 13, PlayerActivity.MUTED, false);
        app.add(names, note, 0);
        head.addView(names, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        TextView close = app.text("✕", 18, PlayerActivity.NAVY, true);
        close.setGravity(Gravity.CENTER);
        close.setBackground(app.rounded(PlayerActivity.SURFACE, 12, PlayerActivity.LINE));
        close.setContentDescription("بستن");
        close.setClickable(true);
        close.setFocusable(true);
        close.setOnClickListener(v -> dialog.dismiss());
        head.addView(close, new LinearLayout.LayoutParams(app.dp(44), app.dp(44)));
        app.add(page, head, 12);
        content = app.column();
        scroll = new ScrollView(app);
        scroll.setClipToPadding(false);
        scroll.addView(content);
        page.addView(scroll, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        footer = app.column();
        page.addView(footer, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        dialog.setContentView(page);
        dialog.setOnDismissListener(d -> app.sheetClosed(this));
        Window window = dialog.getWindow();
        window.setLayout(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT);
        window.setSoftInputMode(WindowManager.LayoutParams.SOFT_INPUT_ADJUST_RESIZE | WindowManager.LayoutParams.SOFT_INPUT_STATE_HIDDEN);
        window.setStatusBarColor(PlayerActivity.BG);
        window.setNavigationBarColor(PlayerActivity.BG);
        window.getDecorView().setSystemUiVisibility(PlayerActivity.lightBars());
    }

    void show() {
        app.pauseForSheet(this);
        dialog.show();
    }

    boolean open() { return dialog.isShowing() && !app.isFinishing() && !app.isDestroyed(); }

    /** The one text box of a page: grows with the text up to a few lines, then scrolls. */
    EditText field(String hint, int limit, int lines) {
        EditText input = new EditText(app);
        input.setTypeface(PlayerActivity.regular);
        input.setTextSize(15);
        input.setTextColor(PlayerActivity.TEXT);
        input.setHintTextColor(PlayerActivity.FAINT);
        input.setHint(hint);
        input.setTextDirection(View.TEXT_DIRECTION_FIRST_STRONG_RTL);
        input.setGravity(Gravity.TOP | Gravity.START);
        input.setBackground(app.rounded(PlayerActivity.SURFACE, 12, PlayerActivity.LINE));
        input.setPadding(app.dp(14), app.dp(10), app.dp(14), app.dp(10));
        input.setInputType(android.text.InputType.TYPE_CLASS_TEXT | android.text.InputType.TYPE_TEXT_FLAG_MULTI_LINE | android.text.InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        input.setMinLines(lines);
        input.setMaxLines(5);
        input.setFilters(new android.text.InputFilter[]{ new android.text.InputFilter.LengthFilter(limit) });
        return input;
    }

    /** Text the viewer or the teacher wrote: selectable, each line in its own direction. */
    TextView written(String value, float size, int color, boolean bold) {
        TextView view = app.text(value, size, color, bold);
        view.setLineSpacing(app.dp(3), 1f);
        view.setTextIsSelectable(true);
        return view;
    }
}
