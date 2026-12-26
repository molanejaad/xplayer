package ir.xplayer.android;

import android.app.Dialog;
import android.graphics.Color;
import android.graphics.drawable.ColorDrawable;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import org.json.JSONArray;
import org.json.JSONObject;

/** A teacher's announcement of a new course, with its free mini course. The site decides when a viewer gets one, and only once. */
final class AnnouncementWindow {
    private AnnouncementWindow() { }

    static Dialog show(PlayerActivity app, JSONObject item) {
        Dialog dialog = new Dialog(app, android.R.style.Theme_Material_Light_Dialog_NoActionBar);
        LinearLayout card = app.column();
        card.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
        card.setBackground(app.rounded(PlayerActivity.SURFACE, 20, 0));
        card.setPadding(app.dp(18), app.dp(14), app.dp(18), app.dp(14));

        LinearLayout top = app.row();
        TextView tag = app.text("دورهٔ جدید", 12, PlayerActivity.ORANGE, true);
        tag.setBackground(app.rounded(0xfffff3eb, 100, 0));
        tag.setPadding(app.dp(12), app.dp(3), app.dp(12), app.dp(4));
        top.addView(tag);
        top.addView(new View(app), new LinearLayout.LayoutParams(0, 1, 1));
        TextView close = app.text("✕", 17, PlayerActivity.NAVY, true);
        close.setGravity(Gravity.CENTER);
        close.setContentDescription("بستن");
        close.setClickable(true);
        close.setOnClickListener(v -> dialog.dismiss());
        top.addView(close, new LinearLayout.LayoutParams(app.dp(44), app.dp(40)));
        app.add(card, top, 6);

        LinearLayout page = app.column();
        app.add(page, app.text(item.optString("teacher") + " دورهٔ «" + item.optString("title") + "» را منتشر کرد", 19, PlayerActivity.NAVY, true), 4);
        app.add(page, app.text("مینی‌دورهٔ این دوره را رایگان ببینید.", 14, PlayerActivity.MUTED, false), 12);
        Runnable watch = () -> {
            dialog.dismiss();
            app.openAnnounced(item);
        };
        FrameLayout cover = new FrameLayout(app);
        cover.addView(app.cover(item.optString("cover"), 14), new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, app.dp(170)));
        IconButton play = new IconButton(app, IconButton.PLAY, "تماشای رایگان مینی‌دوره", watch);
        play.setBackground(app.rounded(PlayerActivity.ORANGE, 100, 0));
        play.setClipToOutline(true);
        cover.addView(play, new FrameLayout.LayoutParams(app.dp(56), app.dp(56), Gravity.CENTER));
        cover.setOnClickListener(v -> watch.run());
        app.add(page, cover, 14);
        JSONArray outline = item.optJSONArray("outline");
        if (outline != null && outline.length() > 0) {
            app.add(page, app.text("سرفصل‌های دوره", 15, PlayerActivity.NAVY, true), 8);
            app.add(page, app.outline(outline, false), 4);
        }
        ScrollView scroll = new ScrollView(app);
        scroll.setVerticalScrollBarEnabled(false);
        scroll.addView(page);
        // Takes the height its content needs, and shrinks before the buttons do on a small screen.
        card.addView(scroll, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT, 1));

        TextView open = app.button("تماشای رایگان مینی‌دوره", true, watch);
        LinearLayout.LayoutParams gap = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        gap.topMargin = app.dp(12);
        card.addView(open, gap);
        TextView size = app.text(PlayerActivity.lessonsText(item), 12, PlayerActivity.MUTED, false);
        size.setGravity(Gravity.CENTER);
        size.setPadding(0, app.dp(6), 0, 0);
        app.add(card, size, 2);
        TextView later = app.text("بعداً", 14, PlayerActivity.NAVY, true);
        later.setGravity(Gravity.CENTER);
        later.setMinHeight(app.dp(44));
        later.setClickable(true);
        later.setOnClickListener(v -> dialog.dismiss());
        app.add(card, later, 0);

        dialog.setContentView(card);
        dialog.getWindow().setBackgroundDrawable(new ColorDrawable(Color.TRANSPARENT));
        int screen = app.getResources().getDisplayMetrics().widthPixels;
        dialog.getWindow().setLayout(Math.min(screen - app.dp(28), app.dp(440)), ViewGroup.LayoutParams.WRAP_CONTENT);
        dialog.show();
        return dialog;
    }
}
