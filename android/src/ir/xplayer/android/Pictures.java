package ir.xplayer.android;

import android.content.ContentResolver;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.graphics.Matrix;
import android.media.ExifInterface;
import android.net.Uri;
import java.io.ByteArrayInputStream;
import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;

/** Reads pictures without using more memory than the screen needs, and prepares the ones the viewer sends. */
final class Pictures {
    private static final int LARGEST = 2000;

    private Pictures() { }

    /** The picture, at most about twice the wanted size on its longer side; null when it is not a picture. */
    static Bitmap decode(byte[] data, int wanted) {
        BitmapFactory.Options size = new BitmapFactory.Options();
        size.inJustDecodeBounds = true;
        BitmapFactory.decodeByteArray(data, 0, data.length, size);
        BitmapFactory.Options options = new BitmapFactory.Options();
        options.inSampleSize = 1;
        while (Math.max(size.outWidth, size.outHeight) / (options.inSampleSize * 2) >= wanted) options.inSampleSize *= 2;
        try { return upright(BitmapFactory.decodeByteArray(data, 0, data.length, options), data); }
        catch (OutOfMemoryError error) { return null; }
    }

    /** Phones store a portrait photo sideways with a note about its direction. */
    private static Bitmap upright(Bitmap bitmap, byte[] data) {
        if (bitmap == null || data.length < 2 || (data[0] & 255) != 0xff || (data[1] & 255) != 0xd8) return bitmap;
        int turn = 0;
        try {
            int direction = new ExifInterface(new ByteArrayInputStream(data)).getAttributeInt(ExifInterface.TAG_ORIENTATION, 1);
            turn = direction == ExifInterface.ORIENTATION_ROTATE_90 ? 90 : direction == ExifInterface.ORIENTATION_ROTATE_180 ? 180
                : direction == ExifInterface.ORIENTATION_ROTATE_270 ? 270 : 0;
        } catch (IOException | RuntimeException ignored) { }
        if (turn == 0) return bitmap;
        Matrix matrix = new Matrix();
        matrix.postRotate(turn);
        return Bitmap.createBitmap(bitmap, 0, 0, bitmap.getWidth(), bitmap.getHeight(), matrix, true);
    }

    /** A JPG, PNG or WebP the server accepts: the file itself, or a smaller JPG when it is too large or of another type. */
    static byte[] prepare(ContentResolver files, Uri uri, int maximum) throws IOException {
        InputStream input = files.openInputStream(uri);
        if (input == null) throw new IOException();
        byte[] data = NativeApi.read(input, 60 * 1024 * 1024);
        if (data.length <= maximum && accepted(data)) return data;
        Bitmap bitmap = decode(data, LARGEST);
        if (bitmap == null) throw new IOException();
        float scale = Math.min(1f, LARGEST / (float) Math.max(bitmap.getWidth(), bitmap.getHeight()));
        for (int step = 0; step < 6; step++, scale *= 0.7f) {
            Bitmap smaller = Bitmap.createScaledBitmap(bitmap, Math.max(1, Math.round(bitmap.getWidth() * scale)),
                Math.max(1, Math.round(bitmap.getHeight() * scale)), true);
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            smaller.compress(Bitmap.CompressFormat.JPEG, 86, out);
            if (out.size() <= maximum) return out.toByteArray();
        }
        throw new IOException();
    }

    private static boolean accepted(byte[] data) {
        if (data.length < 12) return false;
        boolean jpg = (data[0] & 255) == 0xff && (data[1] & 255) == 0xd8;
        boolean png = (data[0] & 255) == 0x89 && data[1] == 'P' && data[2] == 'N' && data[3] == 'G';
        boolean webp = data[0] == 'R' && data[1] == 'I' && data[2] == 'F' && data[3] == 'F' && data[8] == 'W' && data[9] == 'E' && data[10] == 'B' && data[11] == 'P';
        return jpg || png || webp;
    }
}
