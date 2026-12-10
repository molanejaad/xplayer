package ir.xplayer.android;

import android.content.Context;
import android.graphics.Canvas;
import android.graphics.Paint;
import android.text.Layout;
import android.widget.TextView;

final class VideoWatermark extends TextView {
    private float strokeWidth;
    private int strokeColor;

    VideoWatermark(Context context) {
        super(context);
    }

    void setOutline(float width, int color) {
        strokeWidth = width;
        strokeColor = color;
        invalidate();
    }

    @Override protected void onDraw(Canvas canvas) {
        Layout layout = getLayout();
        if (strokeWidth > 0 && layout != null) {
            Paint paint = layout.getPaint();
            Paint.Style previousStyle = paint.getStyle();
            float previousWidth = paint.getStrokeWidth();
            int previousColor = paint.getColor();
            int save = canvas.save();
            try {
                canvas.translate(getCompoundPaddingLeft(), getTotalPaddingTop());
                paint.setStyle(Paint.Style.STROKE);
                paint.setStrokeWidth(strokeWidth * 2);
                paint.setColor(strokeColor);
                layout.draw(canvas);
            } finally {
                paint.setColor(previousColor);
                paint.setStrokeWidth(previousWidth);
                paint.setStyle(previousStyle);
                canvas.restoreToCount(save);
            }
        }
        super.onDraw(canvas);
    }
}
