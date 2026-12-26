using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.IO;
using System.Threading;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>Opens the pictures the site sends: JPG and PNG directly, WebP with the decoder of Windows itself.</summary>
    internal static class Pictures
    {
        /// <summary>The picture, or null when this Windows can't open it.</summary>
        public static Image Open(byte[] data)
        {
            try
            {
                using (var source = Image.FromStream(new MemoryStream(data)))
                {
                    Turn(source);
                    return new Bitmap(source);
                }
            }
            catch (Exception) { }
            try
            {
                var decoder = System.Windows.Media.Imaging.BitmapDecoder.Create(new MemoryStream(data),
                    System.Windows.Media.Imaging.BitmapCreateOptions.None, System.Windows.Media.Imaging.BitmapCacheOption.OnLoad);
                var encoder = new System.Windows.Media.Imaging.PngBitmapEncoder();
                encoder.Frames.Add(System.Windows.Media.Imaging.BitmapFrame.Create(decoder.Frames[0]));
                using (var copy = new MemoryStream())
                {
                    encoder.Save(copy);
                    using (var source = Image.FromStream(copy)) return new Bitmap(source);
                }
            }
            catch (Exception) { return null; }
        }

        // Phones store a portrait photo sideways with a note about its direction.
        private static void Turn(Image image)
        {
            const int orientation = 0x0112;
            if (Array.IndexOf(image.PropertyIdList, orientation) < 0) return;
            int direction = image.GetPropertyItem(orientation).Value[0];
            if (direction == 3) image.RotateFlip(RotateFlipType.Rotate180FlipNone);
            else if (direction == 6) image.RotateFlip(RotateFlipType.Rotate90FlipNone);
            else if (direction == 8) image.RotateFlip(RotateFlipType.Rotate270FlipNone);
        }

        /// <summary>A small copy, so a long conversation doesn't keep large photos in memory.</summary>
        public static Image Small(Image image, int size)
        {
            float scale = Math.Min(1f, size / (float) Math.Max(1, Math.Min(image.Width, image.Height)));
            var small = new Bitmap(Math.Max(1, (int) (image.Width * scale)), Math.Max(1, (int) (image.Height * scale)));
            using (var g = Graphics.FromImage(small))
            {
                g.InterpolationMode = InterpolationMode.HighQualityBicubic;
                g.DrawImage(image, 0, 0, small.Width, small.Height);
            }
            return small;
        }

        /// <summary>Shows a picture of a message in its own window; Escape or a click closes it.</summary>
        public static void Enlarge(Form owner, byte[] data)
        {
            var picture = Open(data);
            if (picture == null)
            {
                // This Windows has no decoder for the picture, but its browser does.
                try
                {
                    string file = Path.Combine(Path.GetTempPath(), "videro-picture.webp");
                    File.WriteAllBytes(file, data);
                    System.Diagnostics.Process.Start(new System.Diagnostics.ProcessStartInfo(file) { UseShellExecute = true });
                }
                catch (Exception) { }
                return;
            }
            var area = Screen.FromControl(owner).WorkingArea;
            float scale = Math.Min(1f, Math.Min((area.Width - 120) / (float) picture.Width, (area.Height - 140) / (float) picture.Height));
            var window = new Form { Text = "عکس", Icon = owner.Icon, StartPosition = FormStartPosition.CenterScreen, BackColor = Color.Black, KeyPreview = true,
                ShowInTaskbar = false, MinimizeBox = false, ClientSize = new Size(Math.Max(320, (int) (picture.Width * scale)), Math.Max(220, (int) (picture.Height * scale))) };
            var view = new PictureBox { Dock = DockStyle.Fill, SizeMode = PictureBoxSizeMode.Zoom, Image = picture };
            window.Controls.Add(view);
            view.Click += (sender, args) => window.Close();
            window.KeyDown += (sender, args) => { if (args.KeyCode == Keys.Escape) window.Close(); };
            window.FormClosed += (sender, args) => { picture.Dispose(); window.Dispose(); };
            window.Show(owner);
        }
    }

    /// <summary>A picture that fills its rounded frame: a course cover, or a small picture of a message.</summary>
    internal sealed class PictureTile : Control
    {
        private readonly int radius;
        private readonly bool playing;
        private Image picture;

        public PictureTile(int radius, bool playing)
        {
            this.radius = radius;
            this.playing = playing;
            Cursor = Cursors.Hand;
            SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
        }

        public Color Empty = Theme.Navy;

        public Image Picture
        {
            get { return picture; }
            set { if (picture != null) picture.Dispose(); picture = value; Invalidate(); }
        }

        /// <summary>Loads a picture in the background; without one the frame stays as it is.</summary>
        public async void Load(Func<Task<byte[]>> request, int size)
        {
            try
            {
                byte[] data = await request();
                var small = await Task.Run(() =>
                {
                    using (var full = Pictures.Open(data)) return full == null ? null : Pictures.Small(full, size);
                });
                if (IsDisposed) { if (small != null) small.Dispose(); }
                else if (small != null) Picture = small;
            }
            catch (Exception) { }
        }

        protected override AccessibleObject CreateAccessibilityInstance()
        {
            return new Pressable(this, AccessibleRole.PushButton, () => OnClick(EventArgs.Empty));
        }

        protected override void Dispose(bool disposing)
        {
            if (disposing && picture != null) { picture.Dispose(); picture = null; }
            base.Dispose(disposing);
        }

        protected override void OnPaint(PaintEventArgs paint)
        {
            var g = paint.Graphics;
            g.Clear(Parent != null ? Parent.BackColor : Theme.Surface);
            Draw(g, picture, new RectangleF(0, 0, Width - 1, Height - 1), radius, Empty);
            if (!playing) return;
            var circle = new RectangleF(Width / 2f - 28, Height / 2f - 28, 56, 56);
            using (var brush = new SolidBrush(Color.White)) g.FillEllipse(brush, circle);
            FlatButton.DrawGlyph(g, Glyph.Play, new RectangleF(circle.X + 19, circle.Y + 17, 22, 22), Theme.Orange);
        }

        /// <summary>Draws a picture so it covers the frame, cut at the longer side.</summary>
        public static void Draw(Graphics g, Image picture, RectangleF frame, int radius, Color empty)
        {
            g.SmoothingMode = SmoothingMode.AntiAlias;
            using (var path = Theme.Rounded(frame, radius))
            {
                if (picture == null)
                {
                    using (var brush = new SolidBrush(empty)) g.FillPath(brush, path);
                    return;
                }
                float scale = Math.Max(frame.Width / picture.Width, frame.Height / picture.Height);
                using (var brush = new TextureBrush(picture, WrapMode.Clamp))
                {
                    brush.TranslateTransform(frame.X + (frame.Width - picture.Width * scale) / 2, frame.Y + (frame.Height - picture.Height * scale) / 2);
                    brush.ScaleTransform(scale, scale);
                    g.InterpolationMode = InterpolationMode.HighQualityBicubic;
                    g.FillPath(brush, path);
                }
            }
        }
    }
}
