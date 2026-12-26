using System;
using System.Collections.Generic;
using System.Drawing;
using System.Runtime.InteropServices;
using System.Text.RegularExpressions;
using System.Windows.Forms;

namespace Videro.Windows
{
    /// <summary>
    /// A lesson description under the video, like lessonAbout() on the site: plain text and boxes.
    /// The lines between [باکس] and [/باکس] show in a frame with a «کپی» button; every line keeps
    /// its own direction, so an English line reads left to right. All of it can be selected and copied.
    /// </summary>
    internal sealed class DescriptionView : Panel
    {
        private const string BoxOpen = "[باکس]";
        private const string BoxClose = "[/باکس]";
        private readonly List<Control> blocks = new List<Control>();
        private bool laying;

        public DescriptionView()
        {
            AutoScroll = true;
            BackColor = Theme.Surface;
            Padding = new Padding(22, 14, 22, 16);
            RightToLeft = RightToLeft.Yes;
        }

        /// <summary>The description split into (isBox, text) parts, without empty parts.</summary>
        public static List<KeyValuePair<bool, string>> Parts(string text)
        {
            var parts = new List<KeyValuePair<bool, string>>();
            var plain = new List<string>();
            List<string> box = null;
            foreach (string line in Regex.Split(text ?? "", "\r\n|\r|\n"))
            {
                string mark = line.Trim();
                if (box == null && mark == BoxOpen) { Add(parts, false, plain); plain = new List<string>(); box = new List<string>(); }
                else if (box != null && mark == BoxClose) { Add(parts, true, box); box = null; }
                else if (box != null) box.Add(line);
                else plain.Add(line);
            }
            if (box != null) Add(parts, true, box);
            Add(parts, false, plain);
            return parts;
        }

        private static void Add(List<KeyValuePair<bool, string>> parts, bool isBox, List<string> lines)
        {
            string body = string.Join("\n", lines).Trim('\r', '\n');
            if (body.Trim().Length > 0) parts.Add(new KeyValuePair<bool, string>(isBox, body));
        }

        /// <summary>The description as plain text, without the box marks (for the locked-lesson message).</summary>
        public static string Plain(string text)
        {
            var lines = new List<string>();
            foreach (var part in Parts(text)) lines.Add(part.Value);
            return string.Join("\n\n", lines);
        }

        public void ShowText(string text)
        {
            SuspendLayout();
            foreach (Control block in blocks) { Controls.Remove(block); block.Dispose(); }
            blocks.Clear();
            AutoScrollPosition = Point.Empty;
            foreach (var part in Parts(text))
            {
                Control block = part.Key ? Box(part.Value) : TextBlock(part.Value, Theme.Surface);
                blocks.Add(block);
                Controls.Add(block);
            }
            ResumeLayout();
            LayoutBlocks();
        }

        private RichTextBox TextBlock(string value, Color background)
        {
            return Block(value, background, Theme.Font(10.5f), Theme.Text, ScrollBy, LayoutBlocks);
        }

        /// <summary>Read-only text as tall as it needs, that can be selected. It never scrolls by itself: the wheel goes to <paramref name="scroll"/>.</summary>
        public static RichTextBox Block(string value, Color background, Font font, Color ink, Action<int> scroll, Action resized)
        {
            var box = new RichTextBox
            {
                ReadOnly = true, DetectUrls = false, BorderStyle = BorderStyle.None, ScrollBars = RichTextBoxScrollBars.None,
                WordWrap = true, BackColor = background, ForeColor = ink, Font = font,
                RightToLeft = RightToLeft.Yes, Cursor = Cursors.IBeam, TabStop = false, Height = 24,
                AccessibleName = "توضیحات قسمت"
            };
            box.Text = value;
            SetDirections(box);
            box.ContentsResized += (sender, args) =>
            {
                int height = args.NewRectangle.Height + 4;
                if (box.Height != height) { box.Height = height; resized(); }
            };
            box.MouseWheel += (sender, args) => scroll(args.Delta);
            return box;
        }

        private Control Box(string value)
        {
            var card = new BoxFrame();
            var copy = FlatButton.Quiet("کپی");
            copy.Fill = Theme.Surface;
            copy.HoverFill = Theme.Line;
            copy.Size = new Size(84, 30);
            copy.Font = Theme.Font(9, FontStyle.Bold);
            copy.AccessibleName = "کپی متن این باکس";
            var text = TextBlock(value, Theme.Navy50);
            text.ForeColor = Theme.Navy;
            card.Copy = copy;
            card.Text = text;
            card.Controls.Add(copy);
            card.Controls.Add(text);
            copy.Click += (sender, args) =>
            {
                try { Clipboard.SetText(value.Replace("\n", "\r\n")); }
                catch (Exception) { text.SelectAll(); text.Focus(); copy.Text = "Ctrl+C را بزنید"; return; }
                copy.Text = "کپی شد ✓";
                var timer = new Timer { Interval = 1600 };
                timer.Tick += (s, e) => { timer.Dispose(); if (!copy.IsDisposed) copy.Text = "کپی"; };
                timer.Start();
            };

            card.MouseWheel += (sender, args) => ScrollBy(args.Delta);
            return card;
        }

        private void ScrollBy(int delta)
        {
            int y = -AutoScrollPosition.Y - delta / 120 * 48;
            AutoScrollPosition = new Point(0, Math.Max(0, y));
        }

        protected override void OnResize(EventArgs e)
        {
            base.OnResize(e);
            LayoutBlocks();
        }

        private void LayoutBlocks()
        {
            if (laying || blocks.Count == 0) return;
            laying = true;
            try
            {
                int width = Math.Max(60, ClientSize.Width - Padding.Horizontal);
                int y = Padding.Top + AutoScrollPosition.Y;
                foreach (Control block in blocks)
                {
                    var frame = block as BoxFrame;
                    if (frame != null)
                    {
                        frame.Bounds = new Rectangle(Padding.Left, y, width, frame.Height);
                        frame.PerformLayout();
                        frame.Height = frame.Text.Bottom + BoxFrame.Inset.Bottom;
                        y = block.Bottom + 10;
                    }
                    else
                    {
                        block.Bounds = new Rectangle(Padding.Left, y, width, block.Height);
                        y = block.Bottom + 6;
                    }
                }
                // Room below the last block, so scrolling reaches it fully.
                AutoScrollMinSize = new Size(0, y - AutoScrollPosition.Y + Padding.Bottom);
            }
            finally { laying = false; }
        }

        /// <summary>The frame of a box. It places its own copy button and text, so no anchoring moves them.</summary>
        private sealed class BoxFrame : Panel
        {
            public static readonly Padding Inset = new Padding(12, 8, 12, 10);
            public Control Copy;
            public new RichTextBox Text;

            public BoxFrame()
            {
                SetStyle(ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.UserPaint, true);
                BackColor = Theme.Navy50;
            }

            protected override void OnLayout(LayoutEventArgs e)
            {
                if (Copy == null || Text == null) return;
                Copy.Location = new Point(Inset.Left, Inset.Top);
                Text.Bounds = new Rectangle(Inset.Left, Copy.Bottom + 6, Math.Max(40, Width - Inset.Horizontal), Text.Height);
            }

            protected override void OnPaintBackground(PaintEventArgs paint)
            {
                paint.Graphics.Clear(Parent != null ? Parent.BackColor : Theme.Surface);
                paint.Graphics.SmoothingMode = System.Drawing.Drawing2D.SmoothingMode.AntiAlias;
                using (var path = Theme.Rounded(new RectangleF(0.5f, 0.5f, Width - 1.5f, Height - 1.5f), 12))
                using (var fill = new SolidBrush(Theme.Navy50))
                using (var pen = new Pen(Theme.Line))
                {
                    paint.Graphics.FillPath(fill, path);
                    paint.Graphics.DrawPath(pen, path);
                }
            }
        }

        // Each line (paragraph) gets the direction of its first letter: Persian right to left, Latin left to right.
        private static void SetDirections(RichTextBox box)
        {
            IntPtr handle = box.Handle;
            string[] lines = box.Lines;
            int start = 0;
            foreach (string line in lines)
            {
                box.Select(start, 0);
                bool latin = FirstStrong(line) == 'L';
                var format = new ParaFormat2
                {
                    cbSize = Marshal.SizeOf(typeof(ParaFormat2)),
                    dwMask = PfmRtlPara | PfmAlignment,
                    wEffects = (short) (latin ? 0 : PfeRtlPara),
                    wAlignment = (short) (latin ? PfaLeft : PfaRight),
                    rgxTabs = new int[32]
                };
                SendMessage(handle, EmSetParaFormat, IntPtr.Zero, ref format);
                start += line.Length + 1;
            }
            box.Select(0, 0);
        }

        private static char FirstStrong(string line)
        {
            foreach (char c in line)
            {
                if ((c >= 'A' && c <= 'Z') || (c >= 'a' && c <= 'z')) return 'L';
                if (c >= '֐' && c <= 'ࣿ' || c >= 'יִ' && c <= 'ﻼ') return 'R';
            }
            return 'R';
        }

        private const int EmSetParaFormat = 0x0400 + 71;
        private const uint PfmAlignment = 0x00000008;
        private const uint PfmRtlPara = 0x00010000;
        private const int PfeRtlPara = 0x0001;
        private const int PfaLeft = 1;
        private const int PfaRight = 2;

        [StructLayout(LayoutKind.Sequential)]
        private struct ParaFormat2
        {
            public int cbSize;
            public uint dwMask;
            public short wNumbering;
            public short wEffects;
            public int dxStartIndent;
            public int dxRightIndent;
            public int dxOffset;
            public short wAlignment;
            public short cTabCount;
            [MarshalAs(UnmanagedType.ByValArray, SizeConst = 32)] public int[] rgxTabs;
            public int dySpaceBefore;
            public int dySpaceAfter;
            public int dyLineSpacing;
            public short sStyle;
            public byte bLineSpacingRule;
            public byte bOutlineLevel;
            public short wShadingWeight;
            public short wShadingStyle;
            public short wNumberingStart;
            public short wNumberingStyle;
            public short wNumberingTab;
            public short wBorderSpace;
            public short wBorderWidth;
            public short wBorders;
        }

        [DllImport("user32.dll", CharSet = CharSet.Auto)]
        private static extern IntPtr SendMessage(IntPtr window, int message, IntPtr wParam, ref ParaFormat2 lParam);
    }
}
