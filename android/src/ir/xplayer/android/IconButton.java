package ir.xplayer.android;

import android.content.Context;
import android.graphics.Canvas;
import android.graphics.Paint;
import android.graphics.Path;
import android.graphics.RectF;
import android.view.View;

/** A button of the dark player bar that draws its own simple icon, like the web player's controls. */
final class IconButton extends View {
    static final int PLAY = 1, PAUSE = 2, BACK = 3, FORWARD = 4, EXPAND = 5, SHRINK = 6;
    private final Paint fill = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint ink = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint line = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint label = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final float density;
    private int glyph;

    IconButton(Context context, int glyph, String name, Runnable action) {
        super(context);
        density = context.getResources().getDisplayMetrics().density;
        fill.setColor(0x24ffffff);
        ink.setColor(0xffffffff);
        line.setColor(0xffffffff);
        line.setStyle(Paint.Style.STROKE);
        line.setStrokeWidth(2 * density);
        line.setStrokeCap(Paint.Cap.ROUND);
        line.setStrokeJoin(Paint.Join.ROUND);
        label.setColor(0xffffffff);
        label.setTextSize(9 * density);
        label.setTypeface(PlayerActivity.bold);
        label.setTextAlign(Paint.Align.CENTER);
        setClickable(true);
        setFocusable(true);
        setGlyph(glyph, name);
        setOnClickListener(v -> { if (isEnabled()) action.run(); });
    }

    void setGlyph(int glyph, String name) {
        this.glyph = glyph;
        setContentDescription(name);
        invalidate();
    }

    @Override protected void drawableStateChanged() {
        super.drawableStateChanged();
        fill.setColor(isPressed() ? 0x40ffffff : 0x24ffffff);
        invalidate();
    }

    @Override protected void onDraw(Canvas canvas) {
        float w = getWidth(), h = getHeight(), r = 9 * density;
        canvas.drawRoundRect(new RectF(0, 0, w, h), r, r, fill);
        float s = Math.min(w, h) * 0.42f, cx = w / 2, cy = h / 2;
        Path path = new Path();
        switch (glyph) {
            case PLAY:
                path.moveTo(cx - s * 0.38f, cy - s * 0.5f);
                path.lineTo(cx + s * 0.5f, cy);
                path.lineTo(cx - s * 0.38f, cy + s * 0.5f);
                path.close();
                canvas.drawPath(path, ink);
                break;
            case PAUSE:
                canvas.drawRect(cx - s * 0.4f, cy - s * 0.45f, cx - s * 0.12f, cy + s * 0.45f, ink);
                canvas.drawRect(cx + s * 0.12f, cy - s * 0.45f, cx + s * 0.4f, cy + s * 0.45f, ink);
                break;
            case BACK:
            case FORWARD:
                boolean back = glyph == BACK;
                RectF arc = new RectF(cx - s * 0.55f, cy - s * 0.55f, cx + s * 0.55f, cy + s * 0.55f);
                canvas.drawArc(arc, back ? 200 : -20, back ? 250 : -250, false, line);
                float ax = back ? arc.left + s * 0.06f : arc.right - s * 0.06f, ay = cy - s * 0.2f;
                path.moveTo(ax + (back ? -4 : 4) * density, ay - 4 * density);
                path.lineTo(ax + (back ? 4 : -4) * density, ay - 3 * density);
                path.lineTo(ax, ay + 3 * density);
                path.close();
                canvas.drawPath(path, ink);
                canvas.drawText("10", cx, cy + label.getTextSize() * 0.36f, label);
                break;
            case EXPAND:
            case SHRINK:
                float k = s * 0.32f, e = s * 0.5f;
                boolean expand = glyph == EXPAND;
                for (int sx = -1; sx <= 1; sx += 2) for (int sy = -1; sy <= 1; sy += 2) {
                    float tipX = cx + sx * (expand ? e : e - k), tipY = cy + sy * (expand ? e : e - k);
                    float dir = expand ? -1 : 1;
                    canvas.drawLine(tipX, tipY, tipX + dir * sx * k, tipY, line);
                    canvas.drawLine(tipX, tipY, tipX, tipY + dir * sy * k, line);
                }
                break;
        }
    }
}
