<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/view-helpers.php';

/** Device caps per platform plus the cap on all of them together; values are a license or the default settings. */
function deviceLimits(array $values): void
{
    $cards = [
        'web' => ['وب', 'globe', 1], 'android' => ['اندروید', 'phone', 1], 'windows' => ['ویندوز', 'monitor', 1],
        'total' => ['همه', 'layers', 3],
    ];
    echo '<div class="limits">';
    foreach ($cards as $platform => [$label, $iconName, $fallback]) {
        $value = (int) ($values[$platform . '_device_limit'] ?? $fallback);
        echo '<div class="limit', $platform === 'total' ? ' limit-total' : '', '">',
            '<span class="limit-label">', icon($iconName, 20), $label, '</span>',
            '<span class="stepper"><button type="button" class="icon-button" data-step="-1" aria-label="کمتر">−</button>',
            '<input type="number" name="', $platform, '_device_limit" min="', $platform === 'total' ? 1 : 0, '" max="9" value="', $value, '" required aria-label="سقف ', $label, '">',
            '<button type="button" class="icon-button" data-step="1" aria-label="بیشتر">+</button></span>',
            '</div>';
    }
    echo '</div>';
}

function lessonIcon(string $kind): string
{
    return icon(['text' => 'text', 'link' => 'link', 'exam' => 'exam'][$kind] ?? 'video', 18);
}

function titleInput(string $value = '', string $placeholder = ''): void
{
    echo '<label>عنوان<input name="title" maxlength="180" required value="' . e($value) . '"' . ($placeholder !== '' ? ' placeholder="' . e($placeholder) . '"' : '') . '></label>';
}

// Bar shown while the publisher drags chapters or lessons into a new order.
function reorderBar(array $values, string $hint): void
{
    ?>
    <form method="post" class="reorder-bar" data-reorder-bar hidden>
        <?php form('reorder', $values); ?>
        <input type="hidden" name="order" data-reorder-order>
        <span><?= icon('move', 16) ?><?= e($hint) ?></span>
        <div class="actions"><button class="accent">ذخیرهٔ تغییرات</button><button type="button" class="plain" data-reorder-cancel>لغو تغییرات</button></div>
    </form>
    <?php
}

function courseTextFields(array $course = []): void
{
    ?>
    <label>پیام قسمت‌های قفل‌شده <small>(اختیاری)</small>
        <input name="contact" maxlength="2000" value="<?= e($course['contact'] ?? '') ?>" placeholder="مثلاً برای خرید این قسمت به آیدی تلگرام ‎@videro_support پیام بدهید">
        <small>وقتی در لایسنس، قسمتی را برای خریدار باز نکنید و آن قسمت «با قفل» نمایش داده شود، خریدار با زدن روی آن همین متن را می‌بیند. مثلاً راه خرید یا ارتقای دسترسی را بنویسید.</small></label>
    <label>پشتیبانی دوره <small>(اختیاری)</small>
        <input name="support" maxlength="2000" value="<?= e($course['support'] ?? '') ?>" placeholder="آیدی تلگرام، شمارهٔ تماس یا لینک صفحهٔ پشتیبانی">
        <small>زیر پلیر، در وب، ویندوز و اندروید با عنوان «پشتیبانی دوره» به خریدار نمایش داده می‌شود. اگر خالی بماند، چیزی نمایش داده نمی‌شود.</small></label>
    <?php chatField(!empty($course['messages']));
}

function coverInput(?string $url = null): void
{ ?>
    <div class="cover-field">
        <span class="field-label">تصویر کاور <small>(اختیاری)</small></span>
        <label class="cover-pick<?= $url ? ' has-image' : '' ?>" data-cover-pick>
            <img alt="" data-cover-preview<?= $url ? ' src="' . e($url) . '"' : ' hidden' ?>>
            <span class="cover-pick-empty"><?= icon('image', 24) ?><b>انتخاب تصویر</b></span>
            <span class="cover-pick-change"><?= icon('image', 16) ?>تغییر تصویر</span>
            <input type="file" name="cover" accept="image/jpeg,image/png,image/webp">
        </label>
        <small class="hint">بهترین اندازه ۱۲۰۰×۶۰۰ پیکسل (افقی ۲ به ۱)؛ JPG، PNG یا WebP تا ۵ مگابایت.</small>
        <?php if ($url): ?><label class="check"><input type="checkbox" name="remove_cover" value="1" data-cover-remove> <span>حذف تصویر فعلی</span></label><?php endif; ?>
    </div>
<?php }

function courseCover(array $config, array $course, string $size = ''): string
{
    $id = (int) $course['id'];
    $url = coverUrl($config, $id);
    $html = '<span class="course-cover' . ($size !== '' ? " $size" : '') . ' tone-' . ($id % 4) . ($url ? ' has-image' : '') . '">';
    if ($url) {
        return $html . '<img class="cover-image" src="' . e($url) . '" alt="" loading="lazy"></span>';
    }
    $html .= '<span>' . e(textStart($course['title'], 1)) . '</span>';
    return $html . ($size === '' ? '<img src="assets/videro-mark-white.png" alt="" width="40" height="60">' : '') . '</span>';
}

function videoFrame(array $playing, ?array $watermark, string $freeToken = ''): void
{ ?>
                    <div class="video-frame" data-player<?php if ($freeToken === ''): ?> data-lesson="<?= (int) $playing['id'] ?>" data-csrf="<?= e($_SESSION['csrf']) ?>"<?php endif; ?>>
                        <?php if ($playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?>
                            <video playsinline controlslist="nodownload nofullscreen noremoteplayback" disablepictureinpicture disableremoteplayback crossorigin="use-credentials" preload="metadata" data-hls-lesson="<?= (int) $playing['id'] ?>"<?php if ($freeToken !== ''): ?> data-free="<?= e($freeToken) ?>"<?php endif; ?> hidden></video>
                        <?php else: ?>
                            <video playsinline controlslist="nodownload nofullscreen noremoteplayback" disablepictureinpicture disableremoteplayback preload="metadata" src="?page=media&amp;id=<?= (int) $playing['id'] ?><?= $freeToken !== '' ? '&amp;c=' . e($freeToken) : '' ?>"></video>
                        <?php endif; ?>
                        <?php if (!empty($watermark['texts'])): ?>
                            <span class="video-watermark" dir="auto" aria-hidden="true" hidden data-video-watermark
                                data-texts="<?= e(json_encode($watermark['texts'], JSON_UNESCAPED_UNICODE)) ?>"
                                data-interval="<?= (int) $watermark['interval_seconds'] ?>"
                                data-appearance="<?= e(json_encode($watermark['appearance'])) ?>"></span>
                        <?php endif; ?>
                        <button class="player-center-play" type="button" aria-label="پخش" data-center-play disabled>▶&#xFE0E;</button>
                        <div class="player-controls">
                            <input type="range" min="0" max="1000" value="0" step="1" aria-label="موقعیت پخش" data-player-seek disabled>
                            <div class="player-controls-row">
                                <button type="button" data-player-play aria-label="پخش" disabled>▶&#xFE0E;</button>
                                <button type="button" data-player-skip="-10" aria-label="۱۰ ثانیه عقب" disabled>↶ ۱۰</button>
                                <button type="button" data-player-skip="10" aria-label="۱۰ ثانیه جلو" disabled>۱۰ ↷</button>
                                <button type="button" data-player-mute aria-label="قطع صدا" aria-pressed="false" disabled>◖))</button>
                                <bdi data-player-time>0:00 / 0:00</bdi>
                                <select dir="ltr" aria-label="سرعت پخش" data-player-rate disabled>
                                    <option value="0.75">0.75×</option><option value="1" selected>1×</option>
                                    <option value="1.25">1.25×</option><option value="1.5">1.5×</option><option value="2">2×</option>
                                </select>
                                <button type="button" data-player-fullscreen aria-label="تمام‌صفحه" disabled>⛶</button>
                            </div>
                            <p class="player-error" role="status" data-player-error hidden></p>
                        </div>
                    </div>
<?php }

// Lesson descriptions can hold boxes: the lines between [باکس] and [/باکس] (each on a line of its own)
// show in a frame with a copy button, on the site and in the apps. The «باکس» button wraps the selection.
const ABOUT_BOX_OPEN = '[باکس]';
const ABOUT_BOX_CLOSE = '[/باکس]';

function descriptionInput(string $value = '', bool $boxes = false): void
{
    if (!$boxes) {
        echo '<label>توضیحات <small>(اختیاری)</small><textarea name="description" maxlength="12000">' . e($value) . '</textarea></label>';
        return;
    }
    static $count = 0;
    $id = 'about-' . ++$count;
    echo '<div class="about-field"><div class="about-field-head"><label class="field-label" for="' . $id . '">توضیحات <small>(اختیاری)</small></label>' .
        '<button type="button" class="plain small" data-box-wrap="' . $id . '">' . icon('box', 16) . 'باکس</button></div>' .
        '<textarea id="' . $id . '" name="description" maxlength="12000">' . e($value) . '</textarea>' .
        '<small class="muted">متنی را انتخاب کنید و «باکس» را بزنید تا داخل یک کادر جدا، با دکمهٔ کپی، نمایش داده شود.</small></div>';
}

// A lesson description as shown to viewers: plain text and boxes, each line in its own direction.
function lessonAbout(string $text, string $class = ''): string
{
    $parts = [];
    $plain = [];
    $box = null;
    foreach (preg_split('/\R/u', $text) ?: [$text] as $line) {
        $mark = trim($line);
        if ($box === null && $mark === ABOUT_BOX_OPEN) {
            $parts[] = ['text', $plain];
            $plain = [];
            $box = [];
        } elseif ($box !== null && $mark === ABOUT_BOX_CLOSE) {
            $parts[] = ['box', $box];
            $box = null;
        } elseif ($box !== null) {
            $box[] = $line;
        } else {
            $plain[] = $line;
        }
    }
    if ($box !== null) $parts[] = ['box', $box];
    $parts[] = ['text', $plain];
    $html = '';
    foreach ($parts as [$kind, $lines]) {
        $body = trim(implode("\n", $lines), "\r\n");
        if (trim($body) === '') continue;
        $html .= $kind === 'box'
            ? '<div class="about-box"><button type="button" class="about-copy" data-copy-box>' . icon('copy', 14) . '<span>کپی</span></button><div class="about-box-text">' . e($body) . '</div></div>'
            : '<div class="about-text">' . e($body) . '</div>';
    }
    return '<div class="lesson-about' . ($class !== '' ? ' ' . $class : '') . '">' . $html . '</div>';
}

function watermarkEditor(string $index, string $text = '', array $style = []): void
{
    $name = 'marks[' . $index . ']';
    ?>
    <fieldset class="mark-row" data-mark-row>
        <legend>متن دیگر</legend>
        <label>متن<input name="<?= e($name) ?>[text]" minlength="3" maxlength="180" autocomplete="off" value="<?= e($text) ?>" data-mark-text placeholder="مثلاً نام دوره یا آدرس سایت شما"></label>
        <?php markStyleFields($name, $style); ?>
        <button type="button" class="plain small danger-text" data-mark-remove><?= icon('trash', 16) ?>حذف این متن</button>
    </fieldset>
    <?php
}

/** Where watermarks may show: a 3×3 grid of checkboxes. */
function markPositions(array $selected): void
{
    ?>
    <div class="field">
        <span class="field-label">جای نمایش روی ویدئو</span>
        <div class="position-grid">
            <?php foreach (MARK_POSITIONS as $position => $label): ?>
                <label title="<?= e($label) ?>"><input type="checkbox" name="mark_positions[]" value="<?= e($position) ?>"
                    <?= checked(in_array($position, $selected, true)) ?>><span><?= e($label) ?></span></label>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

function markStyleFields(string $name, array $style): void
{
    $style += markDefaults();
    // Older saved looks may be fainter than the players now allow; show what they'll actually get.
    $style['size'] = max(12, (int) $style['size']);
    $style['stroke'] = max(1, (int) $style['stroke']);
    $style['opacity'] = max(50, (int) $style['opacity']);
    ?>
        <div class="mark-grid">
            <label>وزن قلم<input name="<?= e($name) ?>[weight]" type="number" min="100" max="900" step="100" value="<?= (int) $style['weight'] ?>"></label>
            <label>اندازه<input name="<?= e($name) ?>[size]" type="number" min="12" max="72" value="<?= (int) $style['size'] ?>"></label>
            <label>دورخط<input name="<?= e($name) ?>[stroke]" type="number" min="1" max="6" value="<?= (int) $style['stroke'] ?>"></label>
            <label>شفافیت ٪<input name="<?= e($name) ?>[opacity]" type="number" min="50" max="100" value="<?= (int) $style['opacity'] ?>" required></label>
            <label>رنگ متن<input name="<?= e($name) ?>[color]" type="color" value="<?= e($style['color']) ?>"></label>
            <label>رنگ دورخط<input name="<?= e($name) ?>[stroke_color]" type="color" value="<?= e($style['stroke_color']) ?>"></label>
        </div>
    <?php
}

function deleteForm(string $type, int $id, string $label, string $confirmation, int $returnCourse = 0): void
{
    ?>
    <form method="post" class="delete-form" data-confirm="<?= e($confirmation) ?>">
        <?php form('delete_content', ['type' => $type, 'id' => $id, 'return_course' => $returnCourse]); ?>
        <button class="plain small danger-text"><?= icon('trash', 16) ?><?= e($label) ?></button>
    </form>
    <?php
}

/** The exam editor: settings, then multiple-choice questions with an optional picture each. */
function examEditor(?string $source = null, int $lessonId = 0): void
{
    $exam = $source === null ? ['minutes' => 30, 'pass' => 50, 'retry' => 30, 'required' => false, 'questions' => []] : examData($source);
    $questions = $exam['questions'] ?: [['text' => '', 'image' => null, 'options' => [], 'answer' => 0]];
    ?>
    <div class="exam-editor" data-exam-editor>
        <div class="exam-settings">
            <label>زمان آزمون (دقیقه)<input type="number" name="exam_minutes" min="0" max="600" value="<?= (int) $exam['minutes'] ?>"><small>۰ یعنی بدون محدودیت زمان</small></label>
            <label>حداقل نمرهٔ قبولی (درصد)<input type="number" name="exam_pass" min="1" max="100" value="<?= (int) $exam['pass'] ?>"><small>مثلاً ۵۰ یعنی نصف پاسخ‌ها درست باشد</small></label>
            <label>فاصلهٔ شرکت دوباره (دقیقه)<input type="number" name="exam_retry" min="0" max="10080" value="<?= (int) $exam['retry'] ?>"><small>اگر قبول نشود، بعد از این مدت دوباره شرکت می‌کند</small></label>
        </div>
        <label class="check exam-required"><input type="checkbox" name="exam_required" value="1"<?= checked($exam['required']) ?>> <span><b>پیش‌نیاز قسمت‌های بعدی</b><small>تا خریدار در این آزمون قبول نشود، قسمت‌های بعد از آن در همین دوره برایش قفل می‌ماند.</small></span></label>
        <div class="exam-questions" data-exam-questions>
            <?php foreach ($questions as $index => $question) examQuestion((string) $index, $question, $lessonId, $index); ?>
        </div>
        <button type="button" class="plain exam-add" data-exam-add><?= icon('plus', 16) ?>افزودن سؤال</button>
        <template data-exam-template><?php examQuestion('__K__', ['text' => '', 'image' => null, 'options' => [], 'answer' => 0], 0, 0); ?></template>
    </div>
    <?php
}

function examQuestion(string $key, array $question, int $lessonId, int $index): void
{
    $options = array_pad(array_values($question['options'] ?? []), 4, '');
    ?>
    <fieldset class="exam-question" data-exam-question>
        <div class="exam-question-head"><b>سؤال <span data-exam-num></span></b><button type="button" class="icon-button" data-exam-remove title="حذف سؤال" aria-label="حذف سؤال"><?= icon('trash', 16) ?></button></div>
        <textarea name="q_text[<?= e($key) ?>]" rows="2" maxlength="2000" placeholder="متن سؤال" aria-label="متن سؤال"><?= e($question['text'] ?? '') ?></textarea>
        <div class="exam-image">
            <?php if (!empty($question['image']) && $lessonId): ?>
                <span class="exam-image-current" data-exam-image-current>
                    <img src="?page=exam-image&amp;id=<?= $lessonId ?>&amp;q=<?= $index ?>" alt="تصویر سؤال">
                    <input type="hidden" name="q_keep_image[<?= e($key) ?>]" value="<?= e($question['image']) ?>">
                    <button type="button" class="plain" data-exam-image-remove><?= icon('trash', 14) ?>حذف تصویر</button>
                </span>
            <?php endif; ?>
            <label class="exam-image-pick"><?= icon('plus', 15) ?><span data-exam-image-name><?= empty($question['image']) ? 'افزودن تصویر به سؤال (اختیاری)' : 'عوض کردن تصویر' ?></span><input type="file" name="q_image[<?= e($key) ?>]" accept="image/jpeg,image/png,image/webp"></label>
        </div>
        <div class="exam-options">
            <?php foreach ($options as $option => $value): ?>
                <div class="exam-option">
                    <label title="گزینهٔ درست"><input type="radio" name="q_answer[<?= e($key) ?>]" value="<?= $option ?>"<?= checked((int) ($question['answer'] ?? 0) === $option) ?>><span><?= icon('check', 14) ?></span><span class="visually-hidden">گزینهٔ درست</span></label>
                    <input name="q_options[<?= e($key) ?>][<?= $option ?>]" maxlength="500" value="<?= e($value) ?>" placeholder="گزینهٔ <?= fa($option + 1) ?>" aria-label="گزینهٔ <?= fa($option + 1) ?>">
                </div>
            <?php endforeach; ?>
        </div>
        <small class="muted">دایرهٔ کنار پاسخ درست را بزنید تا سبز شود. گزینه‌های خالی نمایش داده نمی‌شوند.</small>
    </fieldset>
    <?php
}

/** The exam as the viewer sees it in the web player. */
function examView(array $lesson, array $state, string $courseTitle): void
{
    $exam = $state['exam'];
    $count = count($exam['questions']);
    $last = $state['attempts'][0] ?? null;
    $lessonId = (int) $lesson['id'];
    ?>
    <div class="card reading-card exam-card">
        <p class="eyebrow"><?= e($courseTitle) ?></p>
        <h1><?= e($lesson['title']) ?></h1>
        <?php if ($lesson['description']) echo lessonAbout($lesson['description']); ?>
        <?php if ($state['status'] === 'taking'): $attempt = $state['attempt'];
            $deadline = $exam['minutes'] ? (int) $attempt['started_at'] + $exam['minutes'] * 60 : 0; ?>
            <form method="post" class="exam-sheet" data-exam-sheet data-deadline="<?= $deadline ?>" data-now="<?= time() ?>">
                <?php form('exam_submit', ['id' => $lessonId, 'attempt' => (int) $attempt['id']]); ?>
                <?php if ($deadline): ?><div class="exam-timer" role="timer"><?= icon('clock', 18) ?>زمان باقی‌مانده <b data-exam-clock></b></div><?php endif; ?>
                <ol class="exam-sheet-list">
                    <?php foreach ($exam['questions'] as $index => $question): ?>
                        <li><fieldset>
                            <legend><span class="exam-q-num"><?= fa($index + 1) ?></span><span><?= nl2br(e($question['text'])) ?></span></legend>
                            <?php if (!empty($question['image'])): ?><img class="exam-q-image" src="?page=exam-image&amp;id=<?= $lessonId ?>&amp;q=<?= $index ?>" alt="تصویر سؤال <?= fa($index + 1) ?>" loading="lazy"><?php endif; ?>
                            <div class="exam-choices">
                                <?php foreach ($question['options'] as $option => $text): ?>
                                    <label class="exam-choice"><input type="radio" name="answer[<?= $index ?>]" value="<?= $option ?>"><span><?= e($text) ?></span></label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset></li>
                    <?php endforeach; ?>
                </ol>
                <div class="exam-submit"><span class="muted" data-exam-answered></span><button class="accent">ثبت پاسخ‌ها و پایان آزمون</button></div>
            </form>
        <?php else: ?>
            <?php if ($last && $last['finished_at'] !== null): $shown = $state['status'] === 'passed' ? $state['attempt'] : $last; ?>
                <div class="exam-result <?= $shown['passed'] ? 'pass' : 'fail' ?>">
                    <span class="exam-score"><?= fa((int) $shown['percent']) ?>٪</span>
                    <div><b><?= $shown['passed'] ? 'در این آزمون قبول شدید' : 'در این آزمون قبول نشدید' ?></b>
                        <small><?= fa((int) $shown['correct']) ?> پاسخ درست از <?= fa((int) $shown['total']) ?> سؤال · حداقل نمرهٔ قبولی <?= fa($exam['pass']) ?>٪</small></div>
                </div>
            <?php endif; ?>
            <ul class="exam-facts">
                <li><?= icon('text', 16) ?><?= fa($count) ?> سؤال چهارگزینه‌ای</li>
                <li><?= icon('clock', 16) ?><?= $exam['minutes'] ? 'زمان: ' . fa($exam['minutes']) . ' دقیقه' : 'بدون محدودیت زمان' ?></li>
                <li><?= icon('check', 16) ?>حداقل نمرهٔ قبولی: <?= fa($exam['pass']) ?>٪</li>
            </ul>
            <?php if ($exam['required'] && $state['status'] !== 'passed'): ?>
                <p class="notice">تا در این آزمون قبول نشوید، قسمت‌های بعدی دوره برایتان باز نمی‌شود.</p>
            <?php endif; ?>
            <?php if ($state['status'] === 'ready' && $count): ?>
                <form method="post" class="exam-start">
                    <?php form('exam_start', ['id' => $lessonId]); ?>
                    <button class="accent"><?= $last ? 'شرکت دوباره در آزمون' : 'شروع آزمون' ?></button>
                    <?php if ($exam['minutes']): ?><small class="muted">با زدن این دکمه زمان آزمون شروع می‌شود و با بستن صفحه متوقف نمی‌شود.</small><?php endif; ?>
                </form>
            <?php elseif ($state['status'] === 'waiting'): ?>
                <p class="exam-wait" data-exam-wait data-until="<?= (int) $state['wait_until'] ?>" data-now="<?= time() ?>">می‌توانید <b data-exam-clock><?= fa((int) ceil(($state['wait_until'] - time()) / 60)) ?> دقیقهٔ</b> دیگر دوباره در آزمون شرکت کنید.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}

function textEditor(string $value = ''): void
{
    ?>
    <div class="editor" data-editor>
        <div class="toolbar" role="group" aria-label="قالب‌بندی متن">
            <select data-command="formatBlock" aria-label="نوع متن"><option value="p">پاراگراف</option><option value="h2">تیتر اصلی</option><option value="h3">زیرعنوان</option></select>
            <select data-command="fontSize" aria-label="اندازه"><option value="3">عادی</option><option value="2">کوچک</option><option value="5">بزرگ</option><option value="6">خیلی بزرگ</option></select>
            <input type="color" value="#0c1a5a" data-command="foreColor" aria-label="رنگ">
            <div class="toolbar-buttons">
                <button type="button" data-command="bold" title="پررنگ"><b>B</b></button>
                <button type="button" data-command="italic" title="مورب"><i>I</i></button>
                <button type="button" data-command="underline" title="زیرخط"><u>U</u></button>
                <button type="button" data-command="justifyRight" title="راست‌چین">راست</button>
                <button type="button" data-command="justifyCenter" title="وسط‌چین">وسط</button>
                <button type="button" data-command="justifyLeft" title="چپ‌چین">چپ</button>
                <button type="button" data-command="insertUnorderedList" title="فهرست">• فهرست</button>
            </div>
        </div>
        <div class="editor-surface rich-text" contenteditable="true" role="textbox" aria-label="متن جلسه" aria-multiline="true"><?= lessonText($value) ?></div>
        <textarea name="body" hidden></textarea>
    </div>
    <?php
}

/** What the viewer can do about a course that is only shown to them: the teacher's message and its free mini course. */
function lockedCourseOffer(array $course): void
{
    global $config;
    $mini = offeredMini((int) $course['id']);
    ?>
    <div class="locked-offer">
        <p><?= trim((string) $course['contact']) !== '' ? '<bdi>' . e($course['contact']) . '</bdi>' : 'برای گرفتن این دوره با مدرس تماس بگیرید.' ?></p>
        <?php if ($mini): ?><a class="button accent block" href="<?= e(miniPlayUrl($config, $mini['free_token'])) ?>"><?= icon('play', 16) ?>تماشای رایگان مینی‌دوره</a><?php endif; ?>
    </div>
    <?php
}

function watchCatalog(array $watchCourses, array $allowed, ?array $playing, int $activeCourseId, int $id, string $error, array $bar, array $fresh, array $chats): void
{
    global $config;
    ?>
    <aside class="playlist" aria-label="فهرست دوره‌ها" data-watch-catalog data-can-watch="<?= !$id || $playing ? '1' : '0' ?>">
        <?php announcementBar($config, $bar); ?>
        <div class="playlist-head"><h2>دوره‌های من</h2><span class="muted"><?= fa(count(array_filter($watchCourses, static fn(array $course): bool => !$course['locked']))) ?> دوره</span></div>
        <?php if (!$watchCourses): ?><p class="playlist-empty">پس از فعال‌سازی کلید، دوره‌ها اینجا نمایش داده می‌شوند.</p><?php endif; ?>
        <div class="playlist-scroll" data-playlist-scroll>
        <?php foreach ($watchCourses as $course): ?>
            <details class="watch-course<?= $course['locked'] || $course['closed'] ? ' locked' : '' ?>" data-course="<?= (int) $course['id'] ?>"<?= $activeCourseId === (int) $course['id'] ? ' open' : '' ?>>
                <summary><?php if ($course['locked']): ?><?= icon('lock', 15) ?><span><?= e($course['title']) ?></span><small>هنوز ندارید</small><?php elseif ($course['closed']): ?><?= icon('lock', 15) ?><span><?= e($course['title']) ?></span><small>موقتاً غیرفعال</small><?php else: ?><?= e($course['title']) ?><?php if (isset($chats[(int) $course['id']]) || array_intersect_key($fresh, array_flip(array_map('intval', array_merge(...array_map(static fn (array $chapter): array => array_column($chapter['lessons'], 'id'), array_values($course['chapters']))))))): ?><b class="answer-tag">جواب تازه</b><?php endif; ?><?php endif; ?></summary>
                <?php if ($course['locked']) lockedCourseOffer($course); ?>
                <?php if ($course['closed']): ?><div class="locked-offer"><p><?= COURSE_CLOSED_MESSAGE ?></p></div><?php endif; ?>
                <a class="course-info" href="?page=watch&amp;course=<?= (int) $course['id'] ?>#lesson">دربارهٔ دوره</a>
                <?php foreach ($course['chapters'] as $chapterIndex => $chapter): ?>
                    <details class="watch-chapter" data-chapter="<?= (int) $chapter['id'] ?>"<?= (int) ($playing['chapter_id'] ?? 0) === (int) $chapter['id'] ? ' open' : '' ?>>
                        <summary><?= e($chapter['title']) ?><?php if (array_intersect_key($fresh, array_flip(array_map('intval', array_column($chapter['lessons'], 'id'))))): ?><b class="answer-tag">جواب تازه</b><?php endif; ?></summary>
                        <?php $number = 0; foreach ($chapter['lessons'] as $lesson): $lessonId = (int) $lesson['id']; $number++; ?>
                            <?php if (isset($allowed[$lessonId])): ?>
                                <a class="watch-item" href="<?= $lesson['kind'] === 'link' ? "?page=media&amp;id=$lessonId" : "?page=watch&amp;id=$lessonId#lesson" ?>"
                                    <?= $lesson['kind'] === 'link' ? 'target="_blank" rel="noopener noreferrer"' : '' ?><?= $id === $lessonId ? ' aria-current="page"' : '' ?>>
                                    <span class="watch-num"><?= $id === $lessonId ? icon('play', 12) : fa($number) ?></span>
                                    <span class="watch-title"><?= e($lesson['title']) ?></span>
                                    <?php if (isset($fresh[$lessonId])): ?><b class="answer-tag">جواب تازه</b><?php endif; ?>
                                    <small><?= ['link' => 'لینک ↗', 'text' => 'متن', 'exam' => 'آزمون'][$lesson['kind']] ?? 'ویدئو' ?></small>
                                </a>
                            <?php else: ?>
                                <details class="watch-locked" data-locked="<?= $lessonId ?>">
                                    <summary><span class="watch-num"><?= icon('lock', 13) ?></span><span class="watch-title"><?= e($lesson['title']) ?></span></summary>
                                    <?php if ($lesson['description'] && !$course['closed']) echo lessonAbout($lesson['description']); ?>
                                    <?php if ($course['closed']): ?><p><?= COURSE_CLOSED_MESSAGE ?></p>
                                    <?php elseif (!empty($lesson['exam_lock'])): ?><p>این قسمت بعد از قبولی در آزمون «<?= e($lesson['exam_lock']) ?>» باز می‌شود.</p>
                                    <?php else: ?><p><?= $course['contact'] !== '' ? '<bdi>' . e($course['contact']) . '</bdi>' : 'این قسمت در لایسنس شما باز نیست.' ?></p><?php endif; ?>
                                </details>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </details>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
        </div>
        <details class="activation"<?= !$watchCourses || $error ? ' open' : '' ?>>
            <summary><?= $watchCourses ? 'افزودن کلید دیگر' : 'فعال‌سازی کلید' ?></summary>
            <form method="post" action="?page=watch" class="stack">
                <?php form('activate'); ?>
                <label class="visually-hidden" for="activation-key">کلید لایسنس</label>
                <input id="activation-key" name="key" dir="ltr" required maxlength="200" spellcheck="false" autocomplete="off" placeholder="XP-…">
                <button class="accent block">فعال‌سازی</button>
            </form>
        </details>
    </aside>
    <?php
}

if ($page === 'watch' && ($_GET['fragment'] ?? '') === 'catalog' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    watchCatalog($watchCourses, $allowed, $playing, $activeCourseId, $id, $error, $announcements['bar'], $freshAnswers, $freshChats);
    return;
}

$titles = [
    'home' => 'پلتفرم محافظت از فایل‌های ویدئویی', 'login' => 'ورود مدرس', 'signup' => 'ساخت حساب مدرس',
    'dashboard' => 'داشبورد', 'courses' => 'دوره‌ها', 'licenses' => 'لایسنس‌ها', 'license' => 'تنظیم دسترسی',
    'publisher-api' => 'اتصال به فروشگاه', 'license-test' => 'تست صدور لایسنس', 'license-bulk' => 'صدور دسته‌ای', 'wallet' => 'کیف پول', 'plan' => 'پلن فضا',
    'watch' => 'پلیر', 'free' => 'مینی‌دوره', 'setup' => 'راه‌اندازی', 'api-guide' => 'راهنمای اتصال فروشگاه', 'terms' => 'قوانین', 'questions' => 'سؤال‌ها', 'messages' => 'پیام‌ها', 'chat' => 'پیام به مدرس', 'contact' => 'ارتباط با ما', 'missing' => 'صفحه یافت نشد',
];
if ($page === 'free' && !empty($mini)) {
    $titles['free'] = $mini['title'];
}
$playerOnly = $playerHost && $page === 'watch';
$panelPages = ['dashboard', 'courses', 'licenses', 'license', 'license-bulk', 'publisher-api', 'license-test', 'wallet', 'plan', 'questions', 'messages', 'contact'];
$layout = $publisher && in_array($page, $panelPages, true) ? 'panel' : (in_array($page, ['watch', 'free', 'chat'], true) ? 'player' : 'site');
$publisherName = $publisherName ?? '';

// Courses page shows either the course grid or one course's curriculum.
$currentCourse = null;
if ($page === 'courses') {
    $courseView = (int) ($_GET['course'] ?? 0);
    foreach ($courses as $candidate) {
        if (!$courseView && $openChapter) {
            foreach ($candidate['chapters'] as $chapter) {
                if ((int) $chapter['id'] === $openChapter) $courseView = (int) $candidate['id'];
            }
        }
    }
    foreach ($courses as $candidate) {
        if ((int) $candidate['id'] === $courseView) $currentCourse = $candidate;
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="<?= $page === 'home' ? '#0c1a5a' : '#ffffff' ?>">
    <title><?= e($titles[$page] ?? $titles['missing']) ?> | ویدرو</title>
    <link rel="icon" type="image/png" href="<?= assetUrl('videro-favicon.png') ?>">
    <link rel="apple-touch-icon" href="<?= assetUrl('videro-touch-icon.png') ?>">
    <meta name="apple-mobile-web-app-title" content="ویدرو">
    <?php if ($page === 'free'): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
    <?php if ($page === 'free' && !empty($mini)):
        // Link preview in Telegram and other messengers: the mini course name, a line about it, and the course cover.
        $here = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/';
        $cover = coverUrl($config, (int) $mini['course_id']);
        $preview = 'قسمت‌های رایگان دورهٔ «' . $mini['course_title'] . '» را در ویدرو ببینید.'; ?>
        <meta name="description" content="<?= e($preview) ?>">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="ویدرو">
        <meta property="og:locale" content="fa_IR">
        <meta property="og:title" content="<?= e($mini['title']) ?>">
        <meta property="og:description" content="<?= e($preview) ?>">
        <meta property="og:url" content="<?= e(miniCourseUrl($config, $mini['free_token'])) ?>">
        <meta property="og:image" content="<?= e($here . ($cover ?? assetUrl('videro-logo.png'))) ?>">
        <meta name="twitter:card" content="<?= $cover ? 'summary_large_image' : 'summary' ?>">
    <?php endif; ?>
    <?php if ($page === 'home'): ?><meta name="description" content="ویدرو پلتفرم محافظت از فایل‌های ویدئویی و پخش امن دوره‌های آموزشی است، با نرم‌افزار اختصاصی ویندوز و اندروید، پلیر وب و پنل مدیریت مدرس؛ همراه با کد لایسنس، قفل روی دستگاه و واترمارک."><?php endif; ?>
    <link rel="stylesheet" href="style.css?v=<?= (int) filemtime(__DIR__ . '/style.css') ?>">
    <?php if (!empty($playing) && $playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?>
        <script defer src="assets/hls.min.js"></script>
    <?php endif; ?>
    <script defer src="ui.js?v=<?= (int) filemtime(__DIR__ . '/ui.js') ?>"></script>
</head>
<body class="layout-<?= $layout ?> page-<?= e($page) ?>">
<?php if ($layout === 'panel'): ?>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <a class="sidebar-brand" href="?page=dashboard"><?= brandLogo(true) ?></a>
        <nav class="sidebar-nav" aria-label="منوی پنل">
            <?php
            $menu = [
                ['dashboard', 'grid', 'داشبورد', ['dashboard']],
                ['courses', 'book', 'دوره‌ها', ['courses']],
                ['questions', 'question', 'سؤال‌ها', ['questions']],
                ['messages', 'mail', 'پیام‌ها', ['messages']],
                ['licenses', 'key', 'لایسنس‌ها', ['licenses', 'license']],
                ['license-bulk', 'layers', 'صدور دسته‌ای', ['license-bulk']],
                ['wallet', 'wallet', 'کیف پول', ['wallet']],
                ['plan', 'folder', 'پلن فضا', ['plan']],
                ['publisher-api', 'plug', 'اتصال به فروشگاه', ['publisher-api', 'license-test']],
                ['contact', 'chat', 'ارتباط با ما', ['contact']],
            ];
            $menuCounts = ['questions' => [$questionsWaiting ?? 0, 'سؤال بدون جواب'], 'messages' => [$chatsWaiting ?? 0, 'گفت‌وگوی بدون جواب'], 'contact' => [$contactUnread ?? 0, 'جواب تازه']];
            foreach ($menu as [$target, $iconName, $label, $active]): ?>
                <a href="?page=<?= $target ?>"<?= in_array($page, $active, true) ? ' aria-current="page"' : '' ?>><?= icon($iconName) ?><span><?= $label ?></span><?php if (!empty($menuCounts[$target][0])): ?><b class="crm-count" title="<?= $menuCounts[$target][1] ?>"><?= fa($menuCounts[$target][0]) ?></b><?php endif; ?></a>
            <?php endforeach; ?>
            <span class="sidebar-sep"></span>
            <a href="?page=watch" target="_blank" rel="noopener"><?= icon('play') ?><span>پلیر وب</span></a>
        </nav>
        <div class="sidebar-user">
            <span class="avatar" aria-hidden="true"><?= e(textStart($publisherName !== '' ? $publisherName : 'ن', 1)) ?></span>
            <span class="sidebar-user-name"><?= e($publisherName !== '' ? $publisherName : 'مدرس') ?><small>حساب مدرس</small></span>
            <form method="post"><?php form('logout'); ?><button class="icon-button" title="خروج" aria-label="خروج"><?= icon('logout', 18) ?></button></form>
        </div>
    </aside>
    <div class="app-main">
        <header class="mobile-bar">
            <a class="sidebar-brand" href="?page=dashboard"><?= brandLogo() ?></a>
            <button type="button" class="icon-button" aria-controls="sidebar" aria-expanded="false" data-sidebar-toggle aria-label="منو"><?= icon('menu') ?></button>
        </header>
        <main class="content">
            <?php if ($error): ?><p role="alert" class="notice error"><?= e($error) ?></p><?php endif; ?>
            <?php if (isset($walletShortage) && $page !== 'wallet'): ?><p><a class="button accent" href="<?= $walletShortage ? '?page=wallet&amp;need=' . $walletShortage : '?page=plan' ?>"><?= icon($walletShortage ? 'wallet' : 'folder', 18) ?><?= $walletShortage ? 'شارژ کیف پول' : 'رفتن به پلن فضا' ?></a></p><?php endif; ?>
            <?php $planEnded = !empty($wallet) && !$wallet['exempt'] && $wallet['plan_gb'] !== null && !planActive($wallet);
            if ($planEnded && $page !== 'plan') echo planEndedNotice($publisher, $wallet);
            if (!empty($wallet) && !$wallet['exempt'] && !$planEnded && $page !== 'wallet' && !isset($walletShortage)):
                $walletPage = (int) $wallet['balance'] < 0 ? 'wallet' : 'plan';
                $walletWarning = $walletPage === 'wallet' ? 'کیف پول شما ' . toman((int) $wallet['balance']) . ' بدهی دارد. برای ساخت لایسنس یا تمدید پلن، اول شارژش کنید.'
                    : (planActive($wallet) && (int) $wallet['plan_expires'] < time() + 7 * 86400 && (!$wallet['auto_renew'] || (int) $wallet['balance'] < (planRenewPrice($wallet) ?? PHP_INT_MAX))
                        ? 'پلن فضای شما تا چند روز دیگر تمام می‌شود. اگر تمدید نشود، دوره‌هایتان برای خریدارها بسته می‌شود.' : '');
                if ($walletWarning !== '' && $walletPage !== $page): ?><p class="notice wallet-warning"><?= $walletWarning ?> <a href="?page=<?= $walletPage ?>"><?= $walletPage === 'wallet' ? 'کیف پول' : 'پلن فضا' ?></a></p><?php endif; endif; ?>
<?php elseif ($layout === 'player'): ?>
<header class="player-top">
    <div class="shell player-top-inner">
        <?php if ($page === 'free'): ?><a class="brand" href="<?= e(siteUrl($config, '?page=home')) ?>"><?= brandLogo() ?></a><?php else: ?><a class="brand" href="<?= $playerHost ? '/' : '?page=home' ?>"><?= brandLogo() ?></a><?php endif; ?>
        <?php if ($page === 'watch'): ?><div class="watch-sync">
            <span class="visually-hidden" data-sync-status role="status"></span>
            <button type="button" class="secondary small sync-button" data-sync-catalog><span aria-hidden="true" data-sync-icon>↻</span> همگام‌سازی</button>
            <?php if ($publisher && !$playerOnly): ?><a class="button plain small" href="?page=dashboard">پنل مدرس</a><?php endif; ?>
        </div><?php elseif (!empty($hasCourses)): ?><a class="button secondary small" href="?page=watch">دوره‌های من</a><?php endif; ?>
    </div>
</header>
<main class="shell player-page">
    <?php if ($error && $page !== 'chat'): ?><p role="alert" class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php else: ?>
<header class="site-top<?= $page === 'home' ? ' on-dark' : '' ?>">
    <div class="shell site-nav">
        <a class="brand" href="?page=home"><?= brandLogo($page === 'home') ?></a>
        <nav aria-label="منوی اصلی">
            <?php if ($page === 'home'): ?>
                <a class="hide-sm" href="#how">ویدرو چیست</a>
                <a class="hide-sm" href="#security">امنیت</a>
                <a class="hide-sm" href="#features">امکانات</a>
                <a class="hide-sm" href="#downloads">دانلود نرم‌افزار</a>
            <?php endif; ?>
            <a class="hide-sm" href="?page=contact">ارتباط با ما</a>
            <a href="?page=watch">ورود بیننده</a>
            <a class="button small <?= $page === 'home' ? 'accent' : '' ?>" href="?page=<?= $publisher ? 'dashboard' : 'login' ?>"><?= $publisher ? 'پنل مدرس' : 'ورود مدرس' ?></a>
        </nav>
    </div>
</header>
<main class="site-main">
    <?php if ($error && !in_array($page, ['login', 'signup'], true)): ?><div class="shell"><p role="alert" class="notice error"><?= e($error) ?></p></div><?php endif; ?>
<?php endif; ?>

<?php if ($page === 'home'): ?>
    <section class="landing-hero">
        <div class="shell landing-hero-inner">
            <div class="landing-copy">
                <span class="pill"><?= icon('shield', 16) ?> پلتفرم محافظت از فایل‌های ویدئویی</span>
                <h1>ساخت دوره از تو،<br><em>محافظت</em> از دوره با ما.</h1>
                <p>ویدرو پلتفرم محافظت از فایل‌های ویدئویی و پخش امن دوره‌های آموزشی است و نرم‌افزار اختصاصی خودش را برای ویندوز و اندروید دارد. خریدار دوره را در نرم‌افزار ویدرو یا پلیر وب می‌بیند؛ با کد لایسنس اختصاصی، قفل روی دستگاه و واترمارکی که نام خریدار را روی تصویر نگه می‌دارد.</p>
                <div class="actions">
                    <a class="button accent big" href="?page=<?= $publisher ? 'dashboard' : 'login' ?>"><?= $publisher ? 'رفتن به پنل' : 'ورود مدرس' ?></a>
                    <a class="button ghost big" href="#downloads">کد لایسنس دارم، دیدن دوره</a>
                </div>
            </div>
            <div class="mock-stage" aria-hidden="true">
                <div class="mock-window">
                    <div class="mock-bar"><i></i><i></i><i></i></div>
                    <div class="mock-body">
                        <div class="mock-player">
                            <div class="mock-video">
                                <span class="mock-play"><?= icon('play', 24) ?></span>
                                <em class="mock-mark">علی رضایی · ۰۹۱۲</em>
                                <i class="mock-scan"></i>
                            </div>
                            <div class="mock-progress"><i></i></div>
                            <div class="mock-lines"><i></i><i></i></div>
                        </div>
                        <div class="mock-list">
                            <b>فصل ۱: شروع</b>
                            <span class="on"><?= icon('play', 11) ?> معرفی دوره</span>
                            <span>نصب و راه‌اندازی</span>
                            <span>ابزارهای اصلی</span>
                            <b>فصل ۲: پیشرفته</b>
                            <span class="locked"><?= icon('lock', 11) ?> تکنیک‌های حرفه‌ای</span>
                            <span class="locked"><?= icon('lock', 11) ?> پروژهٔ پایانی</span>
                        </div>
                    </div>
                </div>
                <span class="mock-chip chip-a"><?= icon('shield', 16) ?>ضبط صفحه مسدود شد</span>
                <span class="mock-chip chip-b"><?= icon('monitor', 16) ?>دستگاه ۱ از ۲ فعال</span>
                <span class="mock-chip chip-c"><?= icon('key', 16) ?>لایسنس تأیید شد</span>
            </div>
        </div>
    </section>

    <section class="landing-section" id="how">
        <div class="shell">
            <div class="section-head"><span class="kicker">ویدرو چه می‌کند</span><h2>دوره‌ات را آپلود کن، به هر خریدار یک کلید بده</h2><p>ویدرو پلتفرم محافظت از فایل‌های ویدئویی است و از دو بخش تشکیل شده: پنل تحت وب مدرس برای آپلود دوره و ساخت لایسنس، و نرم‌افزار پخش‌کنندهٔ ویدرو برای خریدار. هر خریدار فقط با کد لایسنس خودش و فقط روی دستگاه‌های خودش دوره را می‌بیند.</p></div>
            <ol class="how-steps">
                <li><span class="how-num">۱</span><span class="how-icon"><?= icon('video', 24) ?></span><h3>دوره را بارگذاری کن</h3><p>ویدئوها را از پنل مدرس، فصل‌به‌فصل آپلود کن. ویدئو برای پخش امن آماده می‌شود و هیچ‌جا لینک مستقیم ندارد.</p></li>
                <li><span class="how-num">۲</span><span class="how-icon"><?= icon('key', 24) ?></span><h3>برای خریدار لایسنس بساز</h3><p>مشخص کن کدام دوره‌ها را ببیند و روی چند دستگاه. کلید را برایش بفرست.</p></li>
                <li><span class="how-num">۳</span><span class="how-icon"><?= icon('play', 24) ?></span><h3>خریدار تماشا می‌کند</h3><p>با وارد کردن کد در نرم‌افزار ویدرو روی ویندوز و اندروید یا در پلیر وب، دوره برایش باز می‌شود. تو در داشبورد آمار تماشا را می‌بینی.</p></li>
            </ol>
        </div>
    </section>

    <section class="landing-section security" id="security">
        <div class="shell">
            <div class="security-head">
                <span class="kicker">امنیت</span>
                <h2>ویدئوهایت فقط به دست خریدار خودت می‌رسد</h2>
                <p>چند لایه محافظت کنار هم کار می‌کنند تا دوره‌ات کپی، دانلود یا بین چند نفر پخش نشود.</p>
            </div>
            <div class="security-grid">
                <?php foreach ([
                    ['link', 'بدون لینک دانلود', 'ویدئو تکه‌تکه و با مجوزهای امضاشده‌ای پخش می‌شود که بعد از چند دقیقه باطل می‌شوند. لینکی برای دانلود یا اشتراک‌گذاری وجود ندارد.'],
                    ['monitor', 'قفل روی دستگاه', 'هر کلید فقط روی تعداد دستگاهی که تو تعیین کرده‌ای فعال می‌شود؛ جدا برای وب، اندروید و ویندوز. دادن کد به دیگران فایده‌ای ندارد.'],
                    ['drop', 'واترمارک متحرک', 'نام یا شمارهٔ خریدار مدام جای خود را روی ویدئو عوض می‌کند. اگر فیلمی منتشر شود، معلوم است از کدام لایسنس بوده.'],
                    ['shield', 'جلوگیری از ضبط صفحه', 'نرم‌افزار ویندوز و اپ اندروید ویدرو جلوی اسکرین‌شات و نرم‌افزارهای ضبط صفحه را می‌گیرند؛ تصویر ضبط‌شده سیاه است.'],
                    ['lock', 'قطع فوری دسترسی', 'هر لایسنس را هر وقت بخواهی غیرفعال کن؛ پخش روی همهٔ دستگاه‌های آن خریدار همان لحظه متوقف می‌شود.'],
                    ['clock', 'لایسنس آزمایشی', 'برای معرفی دوره، لایسنس تستی بساز که بعد از ۷ روز خودبه‌خود منقضی می‌شود.'],
                ] as [$iconName, $heading, $text]): ?>
                    <article class="security-item"><span class="security-icon"><?= icon($iconName, 22) ?></span><div><h3><?= $heading ?></h3><p><?= $text ?></p></div></article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="landing-section" id="features">
        <div class="shell">
            <div class="section-head"><span class="kicker">امکانات پنل مدرس</span><h2>مدیریت دوره و خریدار، ساده و یک‌جا</h2></div>
            <div class="feature-grid">
                <?php foreach ([
                    ['users', 'مدیریت خریداران', 'همهٔ لایسنس‌ها را با جست‌وجو، تگ رنگی و وضعیت دستگاه‌ها یک‌جا ببین و ویرایش کن.'],
                    ['book', 'چند دوره با یک کلید', 'خریداری که چند دوره خریده، همه را با یک کد لایسنس می‌بیند.'],
                    ['trend', 'آمار تماشا', 'لایسنس‌های جدید، دستگاه‌ها، بازدید و ساعت تماشای هر دوره و قسمت را در داشبورد ببین.'],
                    ['layers', 'صدور دسته‌ای', 'فایل اکسل خریدارهایت را بده؛ برای همه یک‌جا لایسنس ساخته می‌شود، حتی از پلتفرم‌های دیگر.'],
                    ['plug', 'اتصال به فروشگاه', 'بعد از خرید در سایتت، لایسنس خودکار ساخته و برای مشتری فرستاده می‌شود. افزونهٔ وردپرس و ووکامرس هم آماده است.'],
                    ['globe', 'وب، اندروید و ویندوز', 'خریدار هر جا راحت‌تر است تماشا می‌کند؛ در مرورگر یا با نرم‌افزار ویدرو روی ویندوز و اندروید.'],
                ] as [$iconName, $heading, $text]): ?>
                    <article class="feature"><span class="feature-icon"><?= icon($iconName, 22) ?></span><h3><?= $heading ?></h3><p><?= $text ?></p></article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="landing-section" id="downloads">
        <div class="shell">
            <div class="section-head"><span class="kicker">دانلود نرم‌افزار</span><h2>نرم‌افزار ویدرو برای ویندوز، اندروید و وب</h2><p>خریدار دوره، نرم‌افزار ویدرو را نصب می‌کند و با کد لایسنسی که از مدرس گرفته وارد می‌شود. بدون نصب هم می‌توان دوره را در پلیر وب ویدرو دید.</p></div>
            <div class="download-grid">
                <?php foreach (['web' => ['پلیر وب ویدرو', 'بدون نصب، در مرورگر', 'globe'], 'android' => ['ویدرو برای اندروید', 'اندروید ۸ و بالاتر', 'phone'], 'windows' => ['ویدرو برای ویندوز', 'ویندوز ۱۰ و ۱۱', 'monitor']] as $platform => [$label, $hint, $iconName]): ?>
                    <?php $download = $platform === 'web' ? (playerOrigin($config) ?? 'https://app.videro.ir') . '/' : appRelease($config, $platform)['download_url']; ?>
                    <div class="app-download-item" id="download-<?= e($platform) ?>">
                        <?php if ($download): ?><a class="download-card" href="<?= e($download) ?>"><?php else: ?><div class="download-card soon"><?php endif; ?>
                            <span class="feature-icon"><?= icon($iconName, 24) ?></span>
                            <span class="download-text"><strong><?= e($label) ?></strong><small><?= $download ? $hint : 'به‌زودی' ?></small></span>
                        <?php if ($download): ?></a><?php else: ?></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="download-help">
                <div>
                    <b><?= icon('monitor', 16) ?>نصب روی ویندوز</b>
                    <p>اگر مرورگر هنگام دانلود فایل را بررسی کرد یا هشدار داد، صبر کنید و بعد «<bdi dir="ltr">Keep</bdi>» (نگه‌داشتن) را بزنید. اگر هنگام اجرا صفحهٔ آبی ویندوز آمد، «<bdi dir="ltr">More info</bdi>» و بعد «<bdi dir="ltr">Run anyway</bdi>» را بزنید.</p>
                </div>
                <div>
                    <b><?= icon('phone', 16) ?>نصب روی اندروید</b>
                    <p>اگر مرورگر هشدار داد، «دانلود در هر صورت» را بزنید. هنگام نصب، اگر گوشی خواست، به مرورگر یا برنامهٔ مدیریت فایل اجازهٔ «نصب برنامه‌های ناشناس» بدهید. اگر <bdi dir="ltr">Play Protect</bdi> هشدار داد، «جزئیات بیشتر» و بعد «نصب در هر صورت» را بزنید.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="shell">
        <div class="cta-band">
            <?php if ($signup): ?>
                <div><h2>دوره‌ات را با خیال راحت منتشر کن</h2><p>ساخت حساب مدرس با شمارهٔ همراه، کمتر از یک دقیقه.</p></div>
            <?php else: ?>
                <div><h2>ثبت‌نام مدرس‌ها به‌زودی باز می‌شود</h2><p>ویدرو در مرحلهٔ آزمایشی است. اگر حساب مدرس دارید، از همین‌جا وارد پنل شوید.</p></div>
            <?php endif; ?>
            <a class="button accent big" href="?page=<?= $publisher ? 'dashboard' : ($signup ? 'signup' : 'login') ?>"><?= $publisher ? 'رفتن به پنل' : ($signup ? 'ساخت حساب مدرس' : 'ورود مدرس') ?></a>
        </div>
    </section>

<?php elseif (in_array($page, ['login', 'signup'], true)): ?>
    <section class="auth">
        <div class="auth-art" aria-hidden="true">
            <?= brandLogo(true, 'auth-logo') ?>
            <h2>دوره‌هایت، امن و مرتب.</h2>
            <p>لایسنس بساز، دسترسی بده و خیالت از ویدئوهایت راحت باشد.</p>
        </div>
        <div class="auth-form">
            <h1><?= e($titles[$page]) ?></h1>
            <?php if ($error): ?>
                <div class="auth-alert" role="alert">
                    <span class="auth-alert-icon"><?= icon('lock', 20) ?></span>
                    <div>
                        <b><?= e($error) ?></b>
                        <?php if ($error === PUBLISHER_UNKNOWN): ?>
                            <p>ویدرو فعلاً در مرحلهٔ آزمایشی است و حساب مدرس فقط از طرف ویدرو ساخته می‌شود. به‌زودی ثبت‌نام برای همهٔ مدرس‌ها باز می‌شود.</p>
                            <p>خریدار دوره هستید؟ به این صفحه نیازی ندارید؛ کد لایسنس را در <a href="?page=watch">ورود بیننده</a> وارد کنید.</p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($page !== 'signup' || $signup): ?>
                <?php $pending = $_SESSION['publisher_otp'] ?? null; ?>
                <?php if ($pending && $pending['page'] === $page): ?>
                    <p class="otp-note">کد تأیید به <bdi dir="ltr"><?= e($pending['mobile']) ?></bdi> پیامک شد.</p>
                    <?php if ($pending['test_code'] !== null): ?><p class="notice">کد آزمایشی محلی <bdi><?= e($pending['test_code']) ?></bdi></p><?php endif; ?>
                    <form method="post" class="stack">
                        <?php form('otp_verify'); ?>
                        <label>کد تأیید<input class="otp-input" name="code" dir="ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="40" required autofocus></label>
                        <button class="accent block"><?= $page === 'signup' ? 'تأیید و ساخت حساب' : 'تأیید و ورود' ?></button>
                    </form>
                    <div class="otp-actions">
                        <form method="post"><?php form('otp_resend'); ?><button class="secondary small" data-otp-resend="<?= max(0, $pending['resend_at'] - time()) ?>">ارسال مجدد</button></form>
                        <form method="post"><?php form('otp_restart'); ?><button class="plain small">تغییر شماره</button></form>
                    </div>
                <?php else: ?>
                    <p class="muted"><?= $page === 'signup' ? 'برای ساخت حساب، نام و شمارهٔ همراه را وارد کنید.' : 'شمارهٔ همراه حساب مدرس را وارد کنید تا کد ورود برایتان پیامک شود.' ?></p>
                    <form method="post" class="stack">
                        <?php form('otp_request'); ?>
                        <?php if ($page === 'signup'): ?><label>نام مدرس یا آموزشگاه<input name="name" maxlength="120" autocomplete="organization" required></label><?php endif; ?>
                        <label>شمارهٔ همراه<input type="tel" name="mobile" dir="ltr" inputmode="tel" autocomplete="tel" maxlength="32" placeholder="09123456789" required></label>
                        <button class="accent block">دریافت کد تأیید</button>
                    </form>
                    <p class="auth-switch">
                        <?php if ($page === 'login' && $signup): ?>حساب ندارید؟ <a href="?page=signup">ساخت حساب مدرس</a><?php elseif ($page === 'login'): ?>خریدار دوره هستید؟ <a href="?page=watch">ورود بیننده</a><?php endif; ?>
                        <?php if ($page === 'signup'): ?>قبلاً ثبت‌نام کرده‌اید؟ <a href="?page=login">ورود</a><?php endif; ?>
                    </p>
                <?php endif; ?>
            <?php else: ?><p class="muted">ویدرو فعلاً در مرحلهٔ آزمایشی است. به‌زودی ثبت‌نام برای همهٔ مدرس‌ها باز می‌شود.</p><a class="button secondary" href="?page=login">ورود مدرس</a><?php endif; ?>
        </div>
    </section>

<?php elseif ($page === 'dashboard'): ?>
    <div class="page-head">
        <div><h1>سلام<?= $publisherName !== '' ? '، ' . e($publisherName) : '' ?> 👋</h1><p>آمار ۳۰ روز اخیر دوره‌ها و لایسنس‌هایتان.</p></div>
        <div class="actions">
            <a class="button secondary" href="?page=courses"><?= icon('book', 18) ?>دوره‌ها</a>
            <a class="button accent" href="?page=license"><?= icon('plus', 18) ?>لایسنس جدید</a>
        </div>
    </div>
    <?php if ($flash !== ''): ?><p class="notice success" role="status"><?= e($flash) ?></p><?php endif; ?>
    <?php trialBox($publisher, $wallet, $walletUsed); ?>
    <?php $planRunning = planActive($wallet); $usedBytes = array_sum($walletUsed); $free = (bool) $wallet['exempt']; ?>
    <div class="account-row">
        <a class="card account-card<?= $wallet['balance'] < 0 ? ' alarm' : '' ?>" href="?page=wallet">
            <span class="account-label"><?= icon('wallet', 18) ?><?= $wallet['balance'] < 0 ? 'بدهی کیف پول' : 'اعتبار کیف پول' ?></span>
            <b><?= toman((int) $wallet['balance']) ?></b>
            <small><?= $free ? 'حساب شما رایگان است' : ($wallet['free_licenses'] > 0 ? fa((int) $wallet['free_licenses']) . ' لایسنس رایگان دارید' : 'شارژ کیف پول') ?></small>
        </a>
        <a class="card account-card<?= !$free && $planRunning && $usedBytes > $wallet['plan_gb'] * GIGABYTE * 0.9 ? ' alarm' : '' ?>" href="?page=plan">
            <span class="account-label"><?= icon('folder', 18) ?>حجم مصرف‌شده</span>
            <b><?= gigabytes($usedBytes) ?></b>
            <?php if ($wallet['plan_gb'] !== null): storageBar($usedBytes, (int) $wallet['plan_gb']); ?>
                <small>از <?= fa((int) $wallet['plan_gb']) ?> گیگابایت · <?= gigabytes(max(0, $wallet['plan_gb'] * GIGABYTE - $usedBytes)) ?> جا دارید</small>
            <?php else: ?><small><?= $free ? 'بدون محدودیت حجم' : 'هنوز پلنی ندارید · خرید پلن' ?></small><?php endif; ?>
        </a>
        <a class="card account-card<?= !$free && $wallet['plan_gb'] !== null && daysLeft((int) $wallet['plan_expires']) <= 7 ? ' alarm' : '' ?>" href="?page=plan">
            <span class="account-label"><?= icon('clock', 18) ?>زمان باقی‌مانده</span>
            <?php if ($wallet['plan_gb'] === null): ?><b><?= $free ? 'نامحدود' : 'بدون پلن' ?></b><small><?= $free ? 'حساب شما رایگان است' : 'برای آپلود، پلن بگیرید' ?></small>
            <?php else: ?><b><?= $planRunning ? fa(daysLeft((int) $wallet['plan_expires'])) . ' روز' : 'تمام شده' ?></b>
                <small><?= $planRunning ? 'تا' : 'از' ?> <?= faDay((int) $wallet['plan_expires']) ?> · <?= $planRunning && $wallet['auto_renew'] ? 'تمدید خودکار روشن است' : 'تمدید پلن' ?></small><?php endif; ?>
        </a>
    </div>
    <div class="kpi-grid">
        <?php foreach ([
            ['licenses', 'key', 'لایسنس جدید', fa($kpi['licenses']['now']), 'از ' . fa((int) $stats['active_licenses']) . ' لایسنس فعال'],
            ['activations', 'monitor', 'دستگاه فعال‌شده', fa($kpi['activations']['now']), 'روی هم ' . fa((int) $stats['devices']) . ' دستگاه'],
            ['plays', 'eye', 'بازدید قسمت‌ها', fa($kpi['plays']['now']), 'در ' . fa((int) $stats['lessons']) . ' قسمت'],
            ['seconds', 'clock', 'زمان تماشا', watchHours($kpi['seconds']['now']), 'میانگین روزانه ' . strip_tags(str_replace('<small>', ' ', watchHours(intdiv($kpi['seconds']['now'], 30))))],
        ] as [$metric, $iconName, $label, $value, $note]): ?>
            <article class="kpi kpi-<?= $metric ?>">
                <div class="kpi-top"><span class="kpi-icon"><?= icon($iconName, 19) ?></span><span class="kpi-label"><?= $label ?></span><?= delta($kpi[$metric]['now'], $kpi[$metric]['before']) ?></div>
                <b class="kpi-value"><?= $value ?></b>
                <small class="kpi-note"><?= $note ?></small>
                <?= sparkline($trend[$metric]) ?>
            </article>
        <?php endforeach; ?>
    </div>
    <div class="dash-row">
        <section class="card trend-card" data-trend='<?= e(json_encode($trend, JSON_THROW_ON_ERROR)) ?>'>
            <div class="trend-head">
                <h2>روند ۳۰ روز اخیر</h2>
                <div class="trend-tabs" role="tablist">
                    <button type="button" role="tab" aria-selected="true" data-trend-tab="licenses">لایسنس</button>
                    <button type="button" role="tab" aria-selected="false" data-trend-tab="activations">فعال‌سازی</button>
                    <button type="button" role="tab" aria-selected="false" data-trend-tab="plays">بازدید</button>
                    <button type="button" role="tab" aria-selected="false" data-trend-tab="seconds">تماشا</button>
                </div>
            </div>
            <div class="trend-total"><b data-trend-total>۰</b><span data-trend-unit></span></div>
            <div class="trend-chart">
                <div class="trend-grid" data-trend-grid></div>
                <div class="trend-bars" data-trend-bars></div>
                <div class="trend-tip" data-trend-tip hidden></div>
            </div>
            <div class="trend-axis" data-trend-axis></div>
        </section>
        <section class="card device-card">
            <h2>دستگاه‌ها</h2>
            <?php
            $deviceTotal = array_sum($platforms);
            $colors = ['web' => '#1b2b78', 'android' => '#0c8a5c', 'windows' => '#ff5a00'];
            $stops = [];
            $offset = 0;
            foreach ($colors as $key => $color) {
                $share = $deviceTotal ? ($platforms[$key] ?? 0) / $deviceTotal * 100 : 0;
                $stops[] = "$color $offset% " . ($offset + $share) . '%';
                $offset += $share;
            }
            ?>
            <div class="donut" style="--ring: conic-gradient(<?= $deviceTotal ? implode(',', $stops) : '#e4e7f0 0 100%' ?>)">
                <span><b><?= fa($deviceTotal) ?></b><small>دستگاه</small></span>
            </div>
            <ul class="legend">
                <?php foreach (['web' => ['globe', 'وب'], 'android' => ['phone', 'اندروید'], 'windows' => ['monitor', 'ویندوز']] as $key => [$iconName, $label]):
                    $count = (int) ($platforms[$key] ?? 0); ?>
                    <li><i style="background: <?= $colors[$key] ?>"></i><?= icon($iconName, 16) ?><span><?= $label ?></span><b><?= fa($count) ?></b><small><?= fa($deviceTotal ? (int) round($count / $deviceTotal * 100) : 0) ?>٪</small></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
    <div class="dash-row three">
        <?php foreach ([
            ['پربیننده‌ترین دوره‌ها', $topCourses, 'seconds', 'book'],
            ['پربازدیدترین قسمت‌ها', $topLessons, 'plays', 'play'],
        ] as [$heading, $items, $measure, $iconName]):
            $top = max(1, ...array_map(fn ($item) => (int) $item[$measure], $items ?: [['seconds' => 0, 'plays' => 0]])); ?>
            <section class="card rank-card">
                <h2><?= $heading ?></h2>
                <?php if (!$items): ?>
                    <div class="empty"><?= icon($iconName, 26) ?><p>بعد از اولین تماشای خریدارها اینجا پر می‌شود.</p></div>
                <?php else: ?>
                    <ol class="rank">
                        <?php foreach ($items as $index => $item): ?>
                            <li>
                                <span class="rank-num"><?= fa($index + 1) ?></span>
                                <span class="rank-body">
                                    <span class="rank-title"><?= e($item['title']) ?><?php if (isset($item['course'])): ?><small><?= e($item['course']) ?></small><?php endif; ?></span>
                                    <span class="rank-bar"><i style="width: <?= max(4, round((int) $item[$measure] / $top * 100)) ?>%"></i></span>
                                </span>
                                <b class="rank-value"><?= $measure === 'plays' ? fa((int) $item['plays']) . '<small>بازدید</small>' : watchHours((int) $item['seconds']) ?></b>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
        <section class="card login-card">
            <div class="card-head"><h2>ورودهای اخیر به پنل</h2></div>
            <?php if (!$logins): ?>
                <div class="empty"><?= icon('shield', 26) ?><p>ورودهای بعدی اینجا ثبت می‌شوند.</p></div>
            <?php else: ?>
                <ul class="login-list">
                    <?php foreach ($logins as $index => $login): ?>
                        <li>
                            <span class="login-icon"><?= icon(preg_match('/Android|iPhone|iPad/', $login['user_agent']) ? 'phone' : 'monitor', 17) ?></span>
                            <span class="login-text"><b><?= e(agentName($login['user_agent'])) ?></b><small dir="ltr"><?= e($login['ip']) ?></small></span>
                            <time datetime="<?= e($login['logged_at']) ?>" data-fa-date><?= e($login['logged_at']) ?></time>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($otherSessions): ?>
                <form method="post" class="login-out" data-confirm="از همهٔ دستگاه‌های دیگر خارج شوید؟"><?php form('logout_others'); ?>
                    <button class="danger small block"><?= icon('logout', 16) ?>خروج از <?= fa($otherSessions) ?> دستگاه دیگر</button>
                </form>
            <?php endif; ?>
        </section>
    </div>

<?php elseif ($page === 'courses' && !$currentCourse): ?>
    <div class="page-head">
        <div><h1>دوره‌ها</h1><p>یک دوره را باز کنید تا فصل‌ها و قسمت‌هایش را مدیریت کنید.</p></div>
        <button type="button" class="accent" data-dialog-open="new-course"><?= icon('plus', 18) ?>دورهٔ جدید</button>
    </div>
    <?php if (!$courses): ?>
        <div class="card empty big">
            <?= icon('book', 36) ?>
            <h2>هنوز دوره‌ای ندارید</h2>
            <p>اولین دوره را بسازید، بعد فصل‌ها و ویدئوها را اضافه کنید.</p>
            <button type="button" class="accent" data-dialog-open="new-course"><?= icon('plus', 18) ?>ساخت اولین دوره</button>
        </div>
    <?php else: ?>
        <div class="course-grid">
            <?php foreach ($courses as $courseIndex => $course):
                $lessonCount = array_sum(array_map(fn ($chapter) => count($chapter['lessons']), $course['chapters'])); ?>
                <a class="course-card" href="?page=courses&amp;course=<?= (int) $course['id'] ?>">
                    <?= courseCover($config, $course) ?>
                    <span class="course-body">
                        <strong><?= e($course['title']) ?></strong>
                        <small class="course-desc"><?= e($course['description'] !== '' ? $course['description'] : 'بدون توضیحات') ?></small>
                        <span class="course-meta">
                            <span><?= icon('folder', 15) ?><?= fa(count($course['chapters'])) ?> فصل</span>
                            <span><?= icon('video', 15) ?><?= fa($lessonCount) ?> قسمت</span>
                            <span><?= icon('key', 15) ?><?= fa((int) ($courseLicenses[$course['id']] ?? 0)) ?> لایسنس</span>
                        </span>
                    </span>
                </a>
            <?php endforeach; ?>
            <button type="button" class="course-card add" data-dialog-open="new-course"><?= icon('plus', 28) ?><span>دورهٔ جدید</span></button>
        </div>
    <?php endif; ?>
    <dialog class="modal" id="new-course-dialog">
        <form method="post" enctype="multipart/form-data" class="stack">
            <div class="modal-head"><h2>دورهٔ جدید</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
            <?php form('course'); titleInput('', 'مثلاً آموزش فتوشاپ از صفر'); coverInput(); descriptionInput(); courseTextFields(); ?>
            <div class="modal-actions"><button class="accent">ساخت دوره</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
        </form>
    </dialog>

<?php elseif ($page === 'courses'): ?>
    <?php
    $course = $currentCourse;
    $courseId = (int) $course['id'];
    $optimizerDownload = appRelease($config, 'optimizer')['download_url'];
    $lessonCount = array_sum(array_map(fn ($chapter) => count($chapter['lessons']), $course['chapters']));
    ?>
    <a class="back-link" href="?page=courses"><?= icon('chevron', 16) ?>همهٔ دوره‌ها</a>
    <div class="page-head">
        <div class="course-title-head">
            <?= courseCover($config, $course, 'small') ?>
            <div><h1><?= e($course['title']) ?></h1><p><?= fa(count($course['chapters'])) ?> فصل · <?= fa($lessonCount) ?> قسمت<?php foreach (array_filter(videoTotals(array_merge(...array_column($course['chapters'], 'lessons')))) as $total) echo ' · ', $total; ?> · <?= fa((int) ($courseLicenses[$courseId] ?? 0)) ?> لایسنس<?= empty($courseLocked[$courseId]) ? '' : ' با دسترسی · ' . fa((int) $courseLocked[$courseId]) . ' لایسنس فقط نمایش' ?></p></div>
        </div>
        <div class="actions">
            <?php if (count($course['chapters']) > 1): ?><button type="button" class="reorder-start quiet" data-reorder-start="curriculum"><?= icon('move', 18) ?>جابه‌جایی فصل‌ها</button><?php endif; ?>
            <button type="button" class="secondary" data-dialog-open="course-grant"><?= icon('key', 18) ?>افزودن به لایسنس‌های قبلی</button>
            <button type="button" class="secondary" data-dialog-open="course-settings"><?= icon('settings', 18) ?>تنظیمات دوره</button>
            <button type="button" class="accent" data-dialog-open="new-chapter"><?= icon('plus', 18) ?>فصل جدید</button>
        </div>
    </div>
    <?php if ($courseGrantNotice !== ''): ?><p class="notice success" role="status"><?= e($courseGrantNotice) ?></p><?php endif; ?>
    <?php if ($uploadResult): ?>
        <section class="notice success upload-result" id="upload-result" role="status">
            <b><?= icon('check', 18) ?> ویدئو آپلود شد و قسمت ساخته شد.</b>
            <?php if ($uploadResult['processing']): ?><p>ویدئو روی سرور در حال آماده‌سازی است و چند دقیقه بعد قابل پخش می‌شود.</p><?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if (!$course['chapters']): ?>
        <div class="card empty big">
            <?= icon('folder', 36) ?>
            <h2>این دوره هنوز فصلی ندارد</h2>
            <p>قسمت‌ها داخل فصل‌ها قرار می‌گیرند. اول یک فصل بسازید.</p>
            <button type="button" class="accent" data-dialog-open="new-chapter"><?= icon('plus', 18) ?>ساخت فصل</button>
        </div>
    <?php endif; ?>
    <?php if ($announcement) announcementPanel($config, $course, $announcement); ?>
    <div class="curriculum" id="curriculum" data-reorder>
    <?php if (count($course['chapters']) > 1) reorderBar(['course' => $courseId, 'return_course' => $courseId], 'فصل‌ها را با موس بگیرید و بالا یا پایین ببرید.'); ?>
    <?php $paidLessons = array_sum(array_map(fn ($item) => count($item['lessons']), $course['chapters']));
    $canMoveLessons = $paidLessons > 1 || ($paidLessons === 1 && count($course['chapters']) > 1);
    if ($canMoveLessons): ?>
        <form method="post" class="reorder-bar" data-lesson-bar hidden>
            <?php form('move_lessons', ['course' => $courseId]); ?>
            <input type="hidden" name="order" data-lesson-order>
            <span><?= icon('move', 16) ?>قسمت‌ها را با موس بگیرید و جابه‌جا کنید؛ می‌توانید آن‌ها را به فصل دیگری هم ببرید.</span>
            <div class="actions"><button class="accent">ذخیرهٔ تغییرات</button><button type="button" class="plain" data-lesson-cancel>لغو تغییرات</button></div>
        </form>
    <?php endif; ?>
    <?php if (!$course['mini']): ?>
        <section class="mini-empty" id="mini-course">
            <span class="mini-icon"><?= icon('gift', 22) ?></span>
            <div><h2>مینی‌دورهٔ رایگان</h2><p>تا ۳ قسمت را با یک لینک، بدون کلید لایسنس، به علاقه‌مندها نشان دهید.</p></div>
            <form method="post"><?php form('mini_create', ['course' => $courseId]); ?><button class="secondary"><?= icon('plus', 16) ?>ساخت مینی‌دوره</button></form>
        </section>
    <?php endif; ?>
    <?php $chapterNumber = 0;
    foreach ([...array_filter([$course['mini'], $course['announce_mini']]), ...$course['chapters']] as $chapter):
        $chapterId = (int) $chapter['id'];
        $isMini = $chapter['free_token'] !== null;
        $miniAnchor = empty($chapter['free_announce']) ? 'mini-course' : 'mini-announce';
        $miniFull = $isMini && count($chapter['lessons']) >= MINI_LESSON_LIMIT;
        $miniUsed = $isMini ? array_sum(array_map(fn ($item) => (int) ($item['duration_seconds'] ?? 0), $chapter['lessons'])) : 0;
        $miniOutline = $isMini ? miniOutline($chapter['free_outline']) : [];
        $chapterLength = $isMini ? '' : videoTotals($chapter['lessons'])['length'];
        if (!$isMini) $chapterNumber++; ?>
        <section class="chapter-block<?= $isMini ? ' mini-block' : '' ?>" id="<?= $isMini ? $miniAnchor : 'chapter-' . $chapterId ?>" data-reorder<?= $isMini ? '' : ' data-reorder-item="' . $chapterId . '"' ?>>
            <header class="chapter-head">
                <span class="chapter-num"><?= $isMini ? icon('gift', 18) : fa($chapterNumber) ?></span>
                <div class="chapter-title"><h2><?= e($chapter['title']) ?></h2><small><?= $isMini ? ($miniAnchor === 'mini-announce' ? 'مینی‌دورهٔ مخصوص اعلان · ' : 'مینی‌دورهٔ رایگان · ') . fa(count($chapter['lessons'])) . ' از ' . fa(MINI_LESSON_LIMIT) . ' قسمت · ' . faMinutes(min($miniUsed, MINI_MAX_SECONDS)) . ' از ۶۰ دقیقه' : fa(count($chapter['lessons'])) . ' قسمت' . ($chapterLength !== '' ? ' · ' . $chapterLength : '') ?></small></div>
                <div class="chapter-tools">
                    <?php if (!$miniFull): ?><button type="button" class="lesson-add-button" data-dialog-open="add-lesson-<?= $chapterId ?>"><?= icon('plus', 16) ?>افزودن قسمت</button><?php endif; ?>
                    <?php if ($isMini && count($chapter['lessons']) > 1): ?><button type="button" class="reorder-start" data-reorder-start="<?= $miniAnchor ?>"><?= icon('move', 16) ?>جابه‌جایی قسمت‌ها</button><?php endif; ?>
                    <?php if (!$isMini && $chapter['lessons'] && $canMoveLessons): ?><button type="button" class="reorder-start" data-lesson-start="chapter-<?= $chapterId ?>"><?= icon('move', 16) ?>جابه‌جایی قسمت‌ها</button><?php endif; ?>
                </div>
                <button type="button" class="icon-button" data-dialog-open="chapter-<?= $chapterId ?>" title="<?= $isMini ? 'تنظیمات مینی‌دوره' : 'ویرایش فصل' ?>" aria-label="<?= $isMini ? 'تنظیمات مینی‌دوره' : 'ویرایش فصل' ?>"><?= icon($isMini ? 'settings' : 'edit', 18) ?></button>
            </header>
            <?php if ($isMini): $miniLink = miniCourseUrl($config, $chapter['free_token']); ?>
                <div class="mini-link">
                    <div class="copy-field"><input id="mini-link-<?= $chapterId ?>" dir="ltr" readonly value="<?= e($miniLink) ?>" aria-label="لینک مینی‌دوره"><button type="button" class="secondary" data-copy="mini-link-<?= $chapterId ?>"><?= icon('copy', 16) ?>کپی لینک</button><a class="button plain" href="<?= e($miniLink) ?>" target="_blank" rel="noopener">باز کردن</a></div>
                    <small>هر کسی این لینک را داشته باشد، بدون کلید این قسمت‌ها را داخل سایت می‌بیند.<?= $chapter['free_button_url'] !== null ? ' دکمهٔ «' . e($chapter['free_button_label']) . '» زیر ویدئو نمایش داده می‌شود.' : '' ?></small>
                </div>
                <div class="mini-outline-row">
                    <span><?= icon('book', 18) ?><b>سرفصل‌های دوره</b><small><?= $miniOutline ? fa(count($miniOutline)) . ' فصل · ' . fa(array_sum(array_map(fn ($section) => count($section['items']), $miniOutline))) . ' قسمت' : 'هنوز نوشته نشده' ?></small></span>
                    <button type="button" class="secondary" data-dialog-open="mini-outline-<?= $chapterId ?>"><?= icon($miniOutline ? 'edit' : 'plus', 16) ?><?= $miniOutline ? 'ویرایش سرفصل‌ها' : 'نوشتن سرفصل‌ها' ?></button>
                </div>
                <dialog class="modal wide" id="mini-outline-<?= $chapterId ?>-dialog">
                    <form method="post" class="stack" data-outline>
                        <div class="modal-head"><h2>سرفصل‌های دوره</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
                        <?php form('mini_outline', ['id' => $chapterId]); ?>
                        <p class="muted">سرفصل‌های دورهٔ کامل زیر مینی‌دوره نمایش داده می‌شود تا بیننده ببیند در دوره چه چیزهایی یاد می‌گیرد. هر قسمت را در یک خط بنویسید.</p>
                        <div class="outline-sections" data-outline-list>
                            <?php foreach ($miniOutline ?: [['title' => '', 'items' => []]] as $section): ?>
                                <fieldset class="outline-section">
                                    <div class="outline-section-head"><span class="outline-num" data-outline-num></span><input name="outline_title[]" maxlength="180" value="<?= e($section['title']) ?>" placeholder="عنوان فصل، مثلاً فصل ۱: شروع کار" aria-label="عنوان فصل"><button type="button" class="icon-button" data-outline-remove title="حذف فصل" aria-label="حذف فصل"><?= icon('trash', 16) ?></button></div>
                                    <textarea name="outline_items[]" rows="4" placeholder="هر قسمت در یک خط&#10;مثلاً: آشنایی با ابزارها&#10;نصب و راه‌اندازی" aria-label="قسمت‌های فصل"><?= e(implode("\n", $section['items'])) ?></textarea>
                                </fieldset>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="plain outline-add" data-outline-add><?= icon('plus', 16) ?>افزودن فصل</button>
                        <div class="modal-actions"><button class="accent">ذخیره</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
                    </form>
                </dialog>
            <?php endif; ?>
            <?php if ($isMini && count($chapter['lessons']) > 1) reorderBar(['id' => $chapterId, 'return_course' => $courseId], 'قسمت‌ها را با موس بگیرید و بالا یا پایین ببرید.'); ?>
            <ul class="lesson-list"<?= $isMini ? '' : ' data-lesson-chapter="' . $chapterId . '"' ?>>
                <?php foreach ($chapter['lessons'] as $lesson): $lessonId = (int) $lesson['id']; ?>
                    <li class="lesson-row" id="lesson-<?= $lessonId ?>" data-reorder-item="<?= $lessonId ?>"<?= $isMini ? '' : ' data-ticked="' . (int) $lesson['ticked'] . '"' ?>>
                        <span class="lesson-kind kind-<?= e($lesson['kind']) ?>"><?= lessonIcon($lesson['kind']) ?></span>
                        <span class="lesson-name"><?= e($lesson['title']) ?>
                            <small><?= ['upload' => 'ویدئو', 'video' => 'ویدئو (لینک قدیمی)', 'link' => 'لینک', 'text' => 'متن', 'exam' => 'آزمون · ' . fa(count(examData($lesson['body'])['questions'])) . ' سؤال'][$lesson['kind']] ?? '' ?><?php if ($lesson['kind'] === 'upload' && $lesson['video_status'] !== 'failed') echo $lesson['duration_seconds'] ? ' · ' . videoLength((int) $lesson['duration_seconds']) : '', $lesson['size_bytes'] ? ' · ' . videoSize((int) $lesson['size_bytes']) : ''; ?><?= $lesson['questions'] ? ' · سؤال و جواب' : '' ?></small></span>
                        <?php if ($lesson['is_hls'] && $lesson['video_status'] !== 'ready'): ?><span class="badge" role="status" data-hls-status="<?= $lessonId ?>"></span><?php endif; ?>
                        <button type="button" class="icon-button" data-dialog-open="lesson-<?= $lessonId ?>" title="ویرایش" aria-label="ویرایش <?= e($lesson['title']) ?>"><?= icon('edit', 18) ?></button>
                        <dialog class="modal<?= in_array($lesson['kind'], ['text', 'exam'], true) ? ' wide' : '' ?>" id="lesson-<?= $lessonId ?>-dialog">
                            <form method="post" class="stack"<?= in_array($lesson['kind'], ['video', 'exam'], true) ? ' enctype="multipart/form-data"' : '' ?>>
                                <div class="modal-head"><h2>ویرایش قسمت</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
                                <?php form('lesson', ['id' => $lessonId, 'return_course' => $courseId]); titleInput($lesson['title']); descriptionInput($lesson['description'], true);
                                if (!$isMini && in_array($lesson['kind'], QUESTION_KINDS, true)) lessonQuestionsField((bool) $lesson['questions'], (int) $lesson['asked']); ?>
                                <?php if (!$isMini && count($course['chapters']) > 1): ?>
                                    <label>فصل
                                        <select name="move_to">
                                            <?php foreach ($course['chapters'] as $index => $option): ?>
                                                <option value="<?= (int) $option['id'] ?>"<?= (int) $option['id'] === $chapterId ? ' selected' : '' ?>><?= fa($index + 1) ?>. <?= e($option['title']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="muted">با عوض کردن فصل، این قسمت به آخر فصل تازه می‌رود و دسترسی به آن تابع همان فصل می‌شود.<?= (int) $lesson['ticked'] > 0 ? ' ' . fa((int) $lesson['ticked']) . ' لایسنس فقط همین قسمت را تکی دارند و بعد از جابه‌جایی دیگر آن را نمی‌بینند.' : '' ?></small>
                                    </label>
                                <?php endif; ?>
                                <?php if ($lesson['kind'] === 'text') textEditor($lesson['body'] ?? ''); ?>
                                <?php if ($lesson['kind'] === 'exam'): examEditor($lesson['body'], $lessonId); $results = examResults($lessonId); ?>
                                    <details class="more exam-results">
                                        <summary>نتیجهٔ شرکت‌کننده‌ها (<?= fa(count($results)) ?> نفر)</summary>
                                        <?php if (!$results): ?><p class="muted">هنوز کسی در این آزمون شرکت نکرده است.</p><?php else: ?>
                                            <table class="batch-table"><thead><tr><th>لایسنس</th><th>دفعات</th><th>بهترین نمره</th><th>وضعیت</th></tr></thead><tbody>
                                                <?php foreach ($results as $result): ?>
                                                    <tr><td><?= e($result['label'] !== '' ? $result['label'] : $result['public_id']) ?></td><td><?= fa((int) $result['tries']) ?></td><td><?= fa((int) $result['best']) ?>٪</td><td><?= $result['passed'] ? '<span class="exam-tag pass">قبول</span>' : '<span class="exam-tag">قبول نشده</span>' ?></td></tr>
                                                <?php endforeach; ?>
                                            </tbody></table>
                                        <?php endif; ?>
                                    </details>
                                <?php endif; ?>
                                <?php if ($lesson['kind'] === 'video'): ?>
                                    <label>جایگزینی لینک قدیمی با ویدئوی آپلودی<input type="file" name="video" accept="video/mp4,.mp4"></label>
                                <?php endif; ?>
                                <div class="modal-actions"><button class="accent">ذخیره</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
                            </form>
                            <?php deleteForm('lesson', $lessonId, 'حذف این قسمت', (int) $lesson['asked'] > 0 ? 'این قسمت و ' . fa((int) $lesson['asked']) . ' سؤال خریدارها زیر آن حذف شود؟' : 'این قسمت حذف شود؟', $courseId); ?>
                        </dialog>
                    </li>
                <?php endforeach; ?>
                <?php if ($miniFull): ?><li class="lesson-add"><small class="muted">مینی‌دوره به سقف ۳ قسمت رسیده است. برای قسمت تازه، اول یکی را حذف کنید.</small></li><?php endif; ?>
            </ul>
            <dialog class="modal" id="chapter-<?= $chapterId ?>-dialog">
                <?php if ($isMini): $hasButton = $chapter['free_button_url'] !== null; ?>
                    <form method="post" class="stack">
                        <div class="modal-head"><h2>تنظیمات مینی‌دوره</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
                        <?php form('mini_settings', ['id' => $chapterId]); titleInput($chapter['title']); ?>
                        <label class="check"><input type="checkbox" name="button" value="1" data-mini-button<?= checked($hasButton) ?>> <span>نمایش دکمه زیر ویدئو</span></label>
                        <div class="stack" data-mini-button-fields<?= $hasButton ? '' : ' hidden' ?>>
                            <label>متن دکمه<input name="button_label" maxlength="60" value="<?= e($chapter['free_button_label'] ?? 'خرید دورهٔ کامل') ?>"></label>
                            <label>لینک دکمه<input type="url" name="button_url" dir="ltr" maxlength="2000" value="<?= e($chapter['free_button_url'] ?? '') ?>" placeholder="https://"></label>
                        </div>
                        <small class="muted">اگر خاموش باشد، هیچ دکمه‌ای به بیننده نشان داده نمی‌شود.</small>
                        <label class="check"><input type="checkbox" name="listed" value="1"<?= checked((bool) ($chapter['free_listed'] ?? true)) ?>> <span>در بقیهٔ مینی‌دوره‌های من هم پیشنهاد شود <small class="muted">· بیننده‌ها از دکمهٔ «مینی‌دوره‌های دیگر این مدرس» به آن می‌رسند</small></span></label>
                        <div class="modal-actions"><button class="accent">ذخیره</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
                    </form>
                    <form method="post" class="mini-relink" data-confirm="لینک فعلی دیگر کار نمی‌کند و باید لینک تازه را دوباره بفرستید. ادامه می‌دهید؟">
                        <?php form('mini_relink', ['id' => $chapterId]); ?>
                        <button class="plain"><?= icon('link', 16) ?>ساخت لینک تازه و باطل کردن لینک فعلی</button>
                    </form>
                    <?php deleteForm('chapter', $chapterId, 'حذف مینی‌دوره', 'مینی‌دوره و همهٔ قسمت‌هایش حذف شوند؟ لینک آن هم دیگر کار نمی‌کند.', $courseId); ?>
                <?php else: ?>
                <form method="post" class="stack">
                    <div class="modal-head"><h2>ویرایش فصل</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
                    <?php form('chapter', ['id' => $chapterId, 'return_course' => $courseId]); titleInput($chapter['title']); ?>
                    <div class="modal-actions"><button class="accent">ذخیره</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
                </form>
                <?php chapterQuestionsForms($chapterId, $chapter['lessons'], $courseId); ?>
                <?php deleteForm('chapter', $chapterId, 'حذف فصل', 'این فصل و همهٔ قسمت‌های آن حذف شوند؟', $courseId); ?>
                <?php endif; ?>
            </dialog>
            <dialog class="modal wide" id="add-lesson-<?= $chapterId ?>-dialog">
                <form method="post" enctype="multipart/form-data" class="stack lesson-form"<?= empty($config['media_hls']) ? '' : ' data-direct-upload' ?><?= $isMini ? ' data-mini-remaining="' . max(0, MINI_MAX_SECONDS - $miniUsed) . '"' : '' ?>>
                    <div class="modal-head"><h2>قسمت جدید در «<?= e($chapter['title']) ?>»</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
                    <?php if (ini_get('session.upload_progress.enabled')): ?>
                        <input type="hidden" name="<?= e(ini_get('session.upload_progress.name')) ?>" value="<?= bin2hex(random_bytes(16)) ?>" data-upload-token>
                    <?php endif; ?>
                    <?php form('lesson', ['chapter' => $chapterId, 'return_course' => $courseId]); ?>
                    <div class="kind-picker" role="radiogroup" aria-label="نوع محتوا">
                        <label><input type="radio" name="kind" value="upload" checked><span><?= icon('video', 22) ?><b>ویدئو</b><small>آپلود فایل MP4</small></span></label>
                        <label><input type="radio" name="kind" value="text"><span><?= icon('text', 22) ?><b>متن</b><small>نوشته با قالب‌بندی</small></span></label>
                        <label><input type="radio" name="kind" value="link"><span><?= icon('link', 22) ?><b>لینک</b><small>آدرس صفحه‌ای دیگر</small></span></label>
                        <?php if (!$isMini): ?><label><input type="radio" name="kind" value="exam"><span><?= icon('exam', 22) ?><b>آزمون</b><small>سؤال‌های چهارگزینه‌ای</small></span></label><?php endif; ?>
                    </div>
                    <?php titleInput('', 'مثلاً قسمت ۱: معرفی'); ?>
                    <div class="upload-video-field" data-file>
                        <label class="dropzone">
                            <span class="dropzone-icon"><?= icon('video', 26) ?></span>
                            <b data-file-name>فایل ویدئو را انتخاب کنید یا اینجا رها کنید</b>
                            <small>فرمت MP4</small>
                            <input type="file" name="video" accept="video/mp4,.mp4">
                        </label>
                        <div class="optimizer-tip" role="note">
                            <span class="optimizer-icon"><?= icon('alert', 18) ?></span>
                            <div>
                                <b>قبل از آپلود، ویدئو را حتماً با <bdi dir="ltr">Videro Optimizer</bdi> بهینه کنید.</b>
                                <p>ویدئوی بهینه‌نشده برای بیننده‌ها دیر باز می‌شود و وسط پخش گیر می‌کند، مخصوصاً روی موبایل و اینترنت ضعیف.</p>
                                <?php if ($optimizerDownload): ?><a class="optimizer-download" href="<?= e($optimizerDownload) ?>" download>دانلود <bdi dir="ltr">Videro Optimizer</bdi></a><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <label data-url>آدرس لینک<input type="url" name="source" dir="ltr" maxlength="2000" placeholder="https://"></label>
                    <div data-text hidden><?php textEditor(); ?></div>
                    <?php if (!$isMini): ?><div data-exam hidden><?php examEditor(); ?></div><?php endif; ?>
                    <details class="more">
                        <summary>توضیحات</summary>
                        <div class="stack"><?php descriptionInput('', true); ?></div>
                    </details>
                    <?php if (!$isMini) lessonQuestionsField(); ?>
                    <div class="lesson-progress" data-lesson-progress hidden>
                        <div class="row"><span role="status" data-lesson-status></span><bdi data-lesson-percent aria-hidden="true"></bdi></div>
                        <progress max="100" aria-label="پیشرفت آپلود"></progress>
                        <small data-lesson-size></small>
                    </div>
                    <div class="modal-actions"><button class="accent" data-lesson-submit>افزودن قسمت</button><button type="button" class="plain" data-dialog-close data-lesson-cancel>انصراف</button></div>
                </form>
            </dialog>
        </section>
    <?php endforeach; ?>
    </div>
    <dialog class="modal" id="new-chapter-dialog">
        <form method="post" class="stack">
            <div class="modal-head"><h2>فصل جدید</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
            <?php form('chapter', ['course' => $courseId, 'return_course' => $courseId]); titleInput('', 'مثلاً فصل ۱: آشنایی'); ?>
            <div class="modal-actions"><button class="accent">ساخت فصل</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
        </form>
    </dialog>
    <dialog class="modal" id="course-grant-dialog">
        <form method="post" class="stack course-grant" data-course-grant>
            <div class="modal-head"><h2>افزودن به لایسنس‌های قبلی</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
            <?php form('course_grant', ['id' => $courseId]); $otherCourses = array_diff_key(array_column($courses, 'title', 'id'), [$courseId => true]); ?>
            <p class="muted">این دوره به لایسنس‌هایی که از قبل ساخته‌اید اضافه می‌شود. لایسنس‌هایی که این دوره را دارند دست نمی‌خورند. برای لایسنس‌های تازه، «معرفی دوره‌های دیگر» را در <a href="?page=licenses#license-defaults">تنظیمات لایسنس‌ها</a> روشن کنید.</p>
            <fieldset class="grant-choice">
                <legend>کدام لایسنس‌ها؟</legend>
                <label class="check"><input type="radio" name="scope" value="all" checked> همهٔ لایسنس‌ها</label>
                <?php if ($otherCourses): ?>
                    <label class="check"><input type="radio" name="scope" value="courses"> دارندگان این دوره‌ها</label>
                    <div class="grant-sub" data-grant-for="courses" hidden>
                        <?php foreach ($otherCourses as $otherId => $otherTitle): ?><label class="check"><input type="checkbox" name="courses[]" value="<?= (int) $otherId ?>"> <?= e($otherTitle) ?></label><?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <label class="check"><input type="checkbox" name="dated" data-grant-toggle="dated"> فقط لایسنس‌هایی که در این بازه ساخته شده‌اند</label>
                <div class="grant-sub grant-dates" data-grant-part="dated" hidden>
                    <label>از تاریخ<input name="from" dir="ltr" inputmode="numeric" maxlength="10" placeholder="۱۴۰۴/۰۹/۱۱" autocomplete="off"></label>
                    <label>تا تاریخ<input name="to" dir="ltr" inputmode="numeric" maxlength="10" placeholder="۱۴۰۴/۰۹/۲۰" autocomplete="off"></label>
                    <small class="muted">هر دو روز هم حساب می‌شوند. اگر یکی را خالی بگذارید، از آن طرف محدودیتی نیست.</small>
                </div>
                <label class="check"><input type="checkbox" name="active_only" checked> فقط لایسنس‌های فعال</label>
            </fieldset>
            <fieldset class="grant-choice">
                <legend>دسترسی</legend>
                <label class="check"><input type="radio" name="access" value="locked" checked> فقط نمایش با قفل؛ رایگان</label>
                <small class="muted grant-hint">دانشجو فصل‌ها و قسمت‌ها را با قفل می‌بیند و با زدن روی هرکدام، «پیام قسمت‌های قفل‌شده» از تنظیمات دوره را می‌خواند<?= trim((string) $course['contact']) === '' ? '؛ این پیام هنوز نوشته نشده است' : '' ?>.</small>
                <label class="check"><input type="radio" name="access" value="full"> دسترسی کامل به همهٔ قسمت‌ها</label>
                <small class="muted grant-hint">لایسنس‌هایی که این دوره را فقط با قفل نشان می‌دهند هم باز می‌شوند.</small>
            </fieldset>
            <p class="grant-preview" role="status" data-grant-preview>در حال شمارش لایسنس‌ها…</p>
            <div class="modal-actions"><button class="accent" data-grant-submit disabled>افزودن دوره</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
        </form>
    </dialog>
    <dialog class="modal" id="course-settings-dialog">
        <form method="post" enctype="multipart/form-data" class="stack">
            <div class="modal-head"><h2>تنظیمات دوره</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
            <?php form('course', ['id' => $courseId]); titleInput($course['title']); coverInput(coverUrl($config, $courseId)); descriptionInput($course['description']); courseTextFields($course); ?>
            <div class="modal-actions"><button class="accent">ذخیره</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
        </form>
        <?php $affected = (int) ($courseLicenses[$courseId] ?? 0); ?>
        <details class="course-delete">
            <summary class="danger-text"><?= icon('trash', 16) ?>حذف کل دوره</summary>
            <form method="post" class="stack">
                <?php form('delete_content', ['type' => 'course', 'id' => $courseId]); ?>
                <div class="notice danger-notice">
                    <strong>این کار برگشت‌پذیر نیست.</strong>
                    <p>همهٔ فصل‌ها، قسمت‌ها و فایل‌های ویدئویی این دوره برای همیشه از سرور پاک می‌شوند.</p>
                    <?php if ($affected): ?><p><strong><?= fa($affected) ?> لایسنس</strong> به این دوره دسترسی دارند. لایسنس‌ها باقی می‌مانند، ولی دانشجوها دیگر این دوره را در پلیر نمی‌بینند.</p><?php endif; ?>
                </div>
                <label>برای تأیید، نام دوره را دقیقاً بنویسید: <b><?= e($course['title']) ?></b>
                    <input name="confirm_title" required autocomplete="off" spellcheck="false"></label>
                <button class="danger"><?= icon('trash', 16) ?>حذف همیشگی دوره</button>
            </form>
        </details>
    </dialog>

<?php elseif ($page === 'publisher-api'): ?>
    <div class="page-head"><div><h1>اتصال به فروشگاه</h1><p>با این کلید، سایت فروشگاهی شما بعد از هر خرید خودکار لایسنس صادر می‌کند.</p></div></div>
    <?php if ($newApiKey): ?>
        <section class="notice success stack">
            <b><?= icon('check', 18) ?> کلید جدید ساخته شد</b>
            <div class="copy-field"><input id="publisher-api-token" dir="ltr" readonly value="<?= e($newApiKey) ?>"><button type="button" class="secondary" data-copy="publisher-api-token"><?= icon('copy', 16) ?>کپی</button></div>
            <p>این کلید فقط همین یک بار نمایش داده می‌شود. آن را در تنظیمات افزونهٔ وردپرس بگذارید یا به برنامه‌نویس فروشگاه بدهید.</p>
            <span id="copy-status" role="status"></span>
        </section>
    <?php endif; ?>
    <section class="card stack narrow-card">
        <div class="api-status"><span class="dot<?= $apiKey ? ' on' : '' ?>"></span><h2><?= $apiKey ? 'کلید اتصال فعال است' : 'هنوز کلید اتصال نساخته‌اید' ?></h2><?php if ($apiKey): ?><code dir="ltr"><?= e($apiKey['prefix']) ?>…</code><?php endif; ?></div>
        <div class="actions">
            <form method="post"<?= $apiKey ? ' data-confirm="کلید فعلی باطل شود و کلید تازه صادر شود؟ تا کلید تازه را در سایتتان نگذارید، خریدهای جدید لایسنس نمی‌گیرند."' : '' ?>>
                <?php form('rotate_api_key'); ?>
                <button class="<?= $apiKey ? 'secondary' : 'accent' ?>"><?= $apiKey ? 'ساخت کلید جدید' : 'ساخت کلید اتصال' ?></button>
            </form>
            <?php if ($apiKey): ?>
                <form method="post" data-confirm="کلید اتصال فعلی باطل شود؟ بعد از آن، خریدهای سایتتان لایسنس نمی‌گیرند."><?php form('revoke_api_key'); ?><button class="danger">ابطال کلید</button></form>
            <?php endif; ?>
        </div>
    </section>
    <section class="card stack narrow-card shop-plugin" aria-labelledby="shop-plugin-title">
        <h2 id="shop-plugin-title">سایت شما با وردپرس و ووکامرس است؟</h2>
        <p>این افزونه را نصب کنید؛ برنامه‌نویس لازم نیست. بعد از هر خرید، کلید دوره همان لحظه به خریدار نشان داده و ایمیل می‌شود.</p>
        <ol>
            <li>افزونه را دانلود کنید و در وردپرس از «افزونه‌ها ← افزودن ← بارگذاری افزونه» نصب و فعالش کنید.</li>
            <li>بالای همین صفحه کلید اتصال بسازید و کپی کنید.</li>
            <li>در وردپرس «ووکامرس ← ویدرو» را باز کنید، کلید را بگذارید و «ذخیره و تست اتصال» را بزنید.</li>
            <li>هر محصول را باز کنید و دورهٔ ویدروی آن را تیک بزنید.</li>
        </ol>
        <div class="actions"><a class="button accent" href="<?= e(assetUrl('videro-wordpress.zip')) ?>" download="videro-woocommerce.zip"><?= icon('download', 18) ?>دانلود افزونه</a></div>
        <p class="muted">هر خرید یک لایسنس تازه با واترمارک خودش می‌سازد. واترمارک به‌طور پیش‌فرض شمارهٔ موبایل حساب خریدار در سایت شماست و در تنظیمات افزونه عوض می‌شود.</p>
    </section>
    <section class="card stack narrow-card" aria-labelledby="shop-api-title">
        <h2 id="shop-api-title">سایت شما چیز دیگری است؟</h2>
        <div class="api-endpoints">
            <div><small>فهرست دوره‌ها</small><code dir="ltr">GET /api.php?resource=courses</code></div>
            <div><small>صدور لایسنس</small><code dir="ltr">POST /api.php?resource=licenses</code></div>
        </div>
        <div class="api-guide-link">
            <b>راهنما برای برنامه‌نویس فروشگاه</b>
            <p class="muted">این لینک را برایش بفرستید. کلید API را جدا و خصوصی بدهید؛ داخل راهنما نیست.</p>
            <div class="copy-field"><input id="api-guide-url" dir="ltr" readonly value="<?= e((($config['site_origin'] ?? null) ?: 'https://videro.ir') . '/?page=api-guide') ?>" aria-label="لینک راهنما"><button type="button" class="secondary" data-copy="api-guide-url"><?= icon('copy', 16) ?>کپی لینک</button><a class="button plain" href="?page=api-guide" target="_blank" rel="noopener">دیدن</a></div>
        </div>
    </section>
    <section class="card stack narrow-card shop-buyer" aria-labelledby="shop-buyer-title">
        <h2 id="shop-buyer-title">خریدار فروشگاه چه می‌بیند؟</h2>
        <ul>
            <li><?= icon('check', 18) ?><span><b>دوره‌ای که خریده</b><small>کامل باز است.</small></span></li>
            <li><?= icon($showOtherCourses ? 'lock' : 'eye-off', 18) ?><span><b>دوره‌های دیگر شما</b><small><?= $showOtherCourses
                ? 'با قفل و پیام شما برای خرید نشان داده می‌شوند. هزینه‌ای برای شما ندارد.'
                : 'خریدار آن‌ها را نمی‌بیند. اگر روشن کنید، با قفل نشان داده می‌شوند و هزینه‌ای هم ندارد.' ?></small></span>
                <span class="badge<?= $showOtherCourses ? ' live' : '' ?>"><?= $showOtherCourses ? 'روشن' : 'خاموش' ?></span></li>
        </ul>
        <a class="button secondary" href="?page=licenses#license-defaults"><?= icon('settings', 16) ?>تغییر در تنظیمات لایسنس‌ها</a>
        <p class="muted">این تنظیم برای خریدهای بعدی است و لازم نیست در کد فروشگاه چیزی عوض شود.</p>
    </section>

<?php elseif ($page === 'license-test'): ?>
    <div class="page-head"><div><h1>تست صدور لایسنس با API</h1><p>تست موفق یک لایسنس واقعی می‌سازد.</p></div></div>
    <?php if (!$testCourses): ?>
        <p class="card">برای تست، اول <a href="?page=courses">یک دوره بسازید</a>.</p>
    <?php else: ?>
        <section class="card narrow-card">
            <form method="post" class="stack" data-license-test data-test-order="<?= e($testOrder) ?>">
                <label>کلید API<input dir="ltr" type="password" data-test-api-key autocomplete="off" spellcheck="false" required></label>
                <label>دوره
                    <select name="course_id" required>
                        <?php foreach ($testCourses as $course): ?><option value="<?= (int) $course['id'] ?>"><?= e($course['title']) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <button class="accent">تست صدور لایسنس</button>
                <p role="status" data-license-test-status></p>
                <div class="stack" data-license-test-result hidden>
                    <div class="copy-field"><input dir="ltr" id="test-issued-license" data-test-license-key readonly><button type="button" class="secondary" data-copy="test-issued-license">کپی</button></div>
                    <span id="copy-status" role="status"></span>
                </div>
            </form>
        </section>
    <?php endif; ?>

<?php elseif ($page === 'license-bulk'): ?>
    <?php require __DIR__ . '/bulk-license-view.php'; ?>

<?php elseif ($page === 'wallet'): ?>
    <?php require __DIR__ . '/wallet-view.php'; ?>
<?php elseif ($page === 'plan'): ?>
    <?php require __DIR__ . '/plan-view.php'; ?>

<?php elseif ($page === 'licenses'): ?>
    <div class="page-head">
        <div><h1>لایسنس‌ها</h1><p>هر لایسنس یک کلید است که به خریدار می‌دهید.</p></div>
        <div class="actions">
            <button type="button" class="secondary" data-dialog-open="license-defaults"><?= icon('settings', 18) ?>تنظیمات</button>
            <a href="?page=license-bulk" class="button secondary"><?= icon('layers', 18) ?>صدور دسته‌ای</a>
            <a href="?page=license" class="button accent"><?= icon('plus', 18) ?>لایسنس جدید</a>
        </div>
    </div>
    <?php if ($licensesNotice !== ''): ?><p class="notice success"><?= icon('check', 18) ?> <?= e($licensesNotice) ?></p><?php endif; ?>
    <dialog class="modal wide" id="license-defaults-dialog">
        <form method="post" class="stack">
            <div class="modal-head"><h2>تنظیمات پیش‌فرض لایسنس‌ها</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
            <?php form('license_defaults'); ?>
            <p class="muted">هر لایسنس تازه، چه از این پنل، چه از صدور دسته‌ای و چه از API فروشگاه، با همین تنظیمات ساخته می‌شود. در فرم ساخت هر لایسنس باز هم می‌توانید عوضشان کنید؛ واترمارک بعد از ساخت قفل می‌شود. لایسنس‌هایی که قبلاً ساخته‌اید تغییری نمی‌کنند.</p>
            <fieldset class="defaults-group">
                <legend>تعداد دستگاه</legend>
                <?php deviceLimits($licenseDefaults); ?>
                <p class="muted">«همه» سقف کل دستگاه‌ها در همهٔ بسترهاست و بر عدد هر بستر مقدم است.</p>
            </fieldset>
            <fieldset class="defaults-group">
                <legend>واترمارک</legend>
                <p class="muted">متن واترمارک مال هر خریدار است و در فرم همان لایسنس نوشته می‌شود؛ این‌جا فقط ظاهرش را تعیین می‌کنید.</p>
                <?php markPositions($licenseDefaults['appearance']['positions']); ?>
                <div class="mark-grid">
                    <label>جابه‌جایی (ثانیه)<input name="watermark_interval" type="number" min="5" max="120" required value="<?= (int) $licenseDefaults['watermark_interval'] ?>"></label>
                    <label>فاصله از لبه (پیکسل)<input name="mark_margin" type="number" min="0" max="96" required value="<?= (int) $licenseDefaults['appearance']['margin'] ?>"></label>
                </div>
                <?php markStyleFields('mark_style', $licenseDefaults['appearance']['style']); ?>
            </fieldset>
            <fieldset class="defaults-group">
                <legend>معرفی دوره‌های دیگر</legend>
                <label class="check"><input type="checkbox" name="show_other_courses"<?= checked((bool) $licenseDefaults['show_other_courses']) ?>> <span>دوره‌هایی که خریدار نخریده، با قفل نشان داده شوند</span></label>
                <p class="muted">خریدار می‌فهمد چه دوره‌های دیگری دارید، ولی نمی‌تواند بازشان کند. برای شما رایگان است. این گزینه فقط برای لایسنس‌های تازه است؛ برای لایسنس‌های قبلی، در صفحهٔ هر دوره «افزودن به لایسنس‌های قبلی» را بزنید.</p>
            </fieldset>
            <fieldset class="defaults-group">
                <legend>تنظیمات بیشتر</legend>
                <label>پخش آفلاین در اپ‌ها (روز)<input name="offline_days" type="number" min="0" max="30" required value="<?= (int) $licenseDefaults['offline_days'] ?>"><small>۰ یعنی پخش همیشه به اینترنت نیاز دارد.</small></label>
                <label class="check"><input type="checkbox" name="enabled"<?= checked((bool) $licenseDefaults['enabled']) ?>> لایسنس‌های دسته‌ای از همان اول فعال باشند</label>
            </fieldset>
            <div class="modal-actions"><button class="accent">ذخیرهٔ پیش‌فرض‌ها</button><button type="button" class="plain" data-dialog-close>انصراف</button></div>
        </form>
    </dialog>
    <?php if ($newKey): ?>
        <section class="notice success stack">
            <b><?= icon('check', 18) ?> <?= $copiedLicense !== null ? 'کلید لایسنس «' . e($copiedLicense) . '»:' : 'لایسنس ساخته شد. این کلید را برای خریدار بفرستید:' ?></b>
            <div class="copy-field"><input id="issued-key" dir="ltr" readonly value="<?= e($newKey) ?>"><button type="button" class="accent" data-copy="issued-key"><?= icon('copy', 16) ?>کپی کلید</button></div>
            <span class="muted" role="status" id="copy-status"></span>
        </section>
    <?php endif; ?>
    <form method="get" class="filters">
        <input type="hidden" name="page" value="licenses">
        <label class="search-field"><?= icon('search', 18) ?><span class="visually-hidden">جست‌وجو</span><input name="q" value="<?= e($search) ?>" placeholder="جست‌وجوی نام، واترمارک، شماره، شناسه یا تگ"></label>
        <select name="course" aria-label="دوره">
            <option value="">همهٔ دوره‌ها</option>
            <?php foreach ($filterCourses as $courseId => $title): ?>
                <option value="<?= (int) $courseId ?>"<?= $courseFilter === (int) $courseId ? ' selected' : '' ?>><?= e($title) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="state" aria-label="وضعیت">
            <option value="">همهٔ وضعیت‌ها</option>
            <option value="1"<?= $stateFilter === '1' ? ' selected' : '' ?>>فعال</option>
            <option value="0"<?= $stateFilter === '0' ? ' selected' : '' ?>>غیرفعال</option>
        </select>
        <button class="secondary">اعمال</button>
    </form>
    <script>
    // «کپی کلید» pressed before ui.js is here: the press waits for it. If ui.js doesn't come, the form goes the normal way.
    window.earlyCopies = new Set();
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!window.earlyCopies || !form.matches('[data-license-copy]')) return;
        event.preventDefault();
        if (window.earlyCopies.has(form)) return;
        window.earlyCopies.add(form);
        form.querySelector('button').setAttribute('aria-busy', 'true');
        setTimeout(() => { if (window.earlyCopies) form.submit(); }, 6000);
    });
    </script>
    <?php if (!$licenses): ?>
        <div class="card empty big"><?= icon('key', 36) ?><h2><?= $search !== '' || $courseFilter || $stateFilter !== '' ? 'نتیجه‌ای پیدا نشد' : 'هنوز لایسنسی ندارید' ?></h2>
            <p>برای هر خریدار یک لایسنس بسازید و کلیدش را برایش بفرستید.</p><a class="button accent" href="?page=license"><?= icon('plus', 18) ?>ساخت لایسنس</a></div>
    <?php else: ?>
        <div class="table-card">
            <div class="table-head" aria-hidden="true"><span>خریدار</span><span>وضعیت</span><span>دستگاه‌ها <small>(استفاده‌شده/سقف)</small></span><span></span></div>
            <?php foreach ($licenses as $item): ?>
                <article class="license-card">
                    <div class="license-main">
                        <span class="avatar small" aria-hidden="true"><?= e(textStart($item['label'], 1)) ?></span>
                        <div>
                            <a class="license-name" href="?page=license&amp;id=<?= (int) $item['id'] ?>"><?= e($item['label']) ?></a>
                            <div class="license-meta">
                                <span><?= fa((int) $item['course_count']) ?> دوره<?= (int) $item['locked_count'] ? ' · ' . fa((int) $item['locked_count']) . ' قفل‌شده' : '' ?></span>
                                <?php foreach (batchSplit($item['tag'] ?? '') as $tag): ?>
                                    <a class="badge license-tag" data-color="<?= e(LICENSE_TAG_COLORS[$tag] ?? '') ?>" href="?page=licenses&amp;q=<?= e(rawurlencode($tag)) ?>"><?= e($tag) ?></a>
                                <?php endforeach; ?>
                                <?php if ($item['test_expires_at']): ?><span class="badge warn"><?= (int) $item['test_expires_at'] > time() ? 'تستی' : 'تستی · منقضی' ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="license-state"><span class="badge<?= $item['active_now'] ? ' live' : '' ?>"><?= $item['active_now'] ? 'فعال' : 'غیرفعال' ?></span></div>
                    <div class="license-devices">
                        <?php foreach (['web' => 'globe', 'android' => 'phone', 'windows' => 'monitor'] as $platform => $iconName):
                            $used = (int) $item[$platform . '_used']; $limit = (int) $item[$platform . '_device_limit']; ?>
                            <span class="device<?= $limit === 0 ? ' off' : ($used >= $limit ? ' full' : '') ?>" title="<?= e(PLATFORM_LABELS[$platform]) ?>"><?= icon($iconName, 15) ?><bdi><?= fa($used) ?>/<?= fa($limit) ?></bdi></span>
                        <?php endforeach; ?>
                        <?php $total = (int) $item['total_device_limit']; $used = (int) $item['web_used'] + (int) $item['android_used'] + (int) $item['windows_used']; ?>
                            <span class="device total<?= $used >= $total ? ' full' : '' ?>" title="سقف کل دستگاه‌ها">همه <bdi><?= fa($used) ?>/<?= fa($total) ?></bdi></span>
                    </div>
                    <div class="row-actions">
                        <form method="post" data-license-copy<?= !$item['copy_ready'] ? ' data-legacy' : '' ?>>
                            <?php form('copy_license', ['id' => $item['id']]); ?>
                            <button class="secondary small license-action"><?= icon('key', 16) ?>کپی کلید</button>
                        </form>
                        <button type="button" class="icon-button license-action" data-copy-license-id="<?= e($item['public_id']) ?>" title="کپی شناسه" aria-label="کپی شناسه"><?= icon('copy', 18) ?></button>
                        <a href="?page=license&amp;id=<?= (int) $item['id'] ?>" class="icon-button" title="ویرایش" aria-label="ویرایش"><?= icon('edit', 18) ?></a>
                    </div>
                    <div class="copy-feedback" aria-live="polite"></div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($page === 'license'): ?>
    <a class="back-link" href="?page=licenses"><?= icon('chevron', 16) ?>همهٔ لایسنس‌ها</a>
    <div class="page-head"><div><h1><?= $license ? 'ویرایش لایسنس' : 'لایسنس جدید' ?></h1><p>مشخص کنید خریدار به کدام دوره‌ها و فصل‌ها دسترسی داشته باشد.</p></div></div>
    <?php if (!$courses): ?>
        <div class="card empty big"><?= icon('book', 36) ?><h2>اول یک دوره بسازید</h2><p>لایسنس به دوره‌ها دسترسی می‌دهد.</p><a class="button accent" href="?page=courses">رفتن به دوره‌ها</a></div>
    <?php else: ?>
        <form method="post" class="license-layout" data-license-form>
            <?php form('license', ['id' => $id]); ?>
            <input type="hidden" name="license_options" value="1">
            <div class="license-sections">
                <section class="card form-section">
                    <h2><span class="step">۱</span>خریدار</h2>
                    <label>نام یا عنوان لایسنس<input name="label" maxlength="180" required value="<?= e($license['label'] ?? '') ?>" placeholder="مثلاً علی رضایی"></label>
                    <div class="field">
                        <span class="field-label">تگ <small>(اختیاری، برای دسته‌بندی)</small></span>
                        <div class="license-tag-list">
                            <?php
                            $savedTags = batchSplit($licenseOptions['tag'] ?? '');
                            $tagChoices = LICENSE_TAG_COLORS + array_fill_keys($savedTags, '');
                            foreach ($tagChoices as $tag => $color): ?>
                                <label class="badge license-tag" data-color="<?= e($color) ?>">
                                    <input type="checkbox" name="license_tags[]" value="<?= e((string) $tag) ?>"<?= checked(in_array((string) $tag, $savedTags, true)) ?>>
                                    <?= e((string) $tag) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>

                <section class="card form-section">
                    <h2><span class="step">۲</span>دسترسی به دوره‌ها</h2>
                    <p class="muted">برای هر دوره مشخص کنید خریدار چه می‌بیند. یک لایسنس می‌تواند چند دوره را باز کند.</p>
                    <?php foreach ($courses as $course):
                        $courseId = (int) $course['id'];
                        $policy = $courseGrants[$courseId] ?? null;
                        $mode = $policy['mode'] ?? 'none';
                        if ($policy && onlyLocked($policy) && $policy['locked_visibility'] === 'show' && !in_array('hidden', $policy['lesson_states'] ?? [], true)) $mode = 'locked';
                        $name = 'courses[' . $courseId . ']';
                        $lessonCount = array_sum(array_map(fn ($chapter) => count($chapter['lessons']), $course['chapters']));
                        $defaultVisibility = $policy['locked_visibility'] ?? 'show';
                    ?>
                        <fieldset class="grant" data-grant data-title="<?= e($course['title']) ?>">
                            <legend class="visually-hidden"><?= e($course['title']) ?></legend>
                            <div class="grant-head">
                                <?= courseCover($config, $course, 'tiny') ?>
                                <div class="grant-title"><?= e($course['title']) ?><small><?= fa(count($course['chapters'])) ?> فصل · <?= fa($lessonCount) ?> قسمت</small></div>
                            </div>
                            <div class="grant-modes" role="radiogroup" aria-label="دسترسی به <?= e($course['title']) ?>" data-grant-mode>
                                <?php foreach (GRANT_MODES as $value => [$modeIcon, $text, $hint]): ?>
                                    <label><input type="radio" name="<?= $name ?>[mode]" value="<?= $value ?>"<?= checked($mode === $value) ?>><span><b><?= icon($modeIcon, 16) ?><?= $text ?></b><small><?= $hint ?></small></span></label>
                                <?php endforeach; ?>
                            </div>
                            <p class="grant-locked-note" data-grant-locked<?= $mode !== 'locked' ? ' hidden' : '' ?>><?= icon('lock', 16) ?><span><?= $lessonCount ? 'خریدار این دوره و سرفصل‌هایش را با قفل می‌بیند' : 'این دوره هنوز قسمتی ندارد؛ خریدار فعلاً فقط اسمش را با قفل می‌بیند' ?><?= !empty($course['mini']) ? ' و می‌تواند مینی‌دورهٔ رایگانش را تماشا کند' : '' ?>.
                                <?= trim((string) $course['contact']) === '' ? 'برای اینکه بداند چطور بخرد، «پیام قسمت‌های قفل‌شده» را در' : '«پیام قسمت‌های قفل‌شده» را هم می‌خواند؛ متنش در' ?> <a href="?page=courses&amp;course=<?= $courseId ?>#course-settings" target="_blank" rel="noopener">تنظیمات همین دوره</a> <?= trim((string) $course['contact']) === '' ? 'بنویسید' : 'است' ?>.</span></p>
                            <p class="grant-full-note" data-grant-full<?= $mode !== 'full' ? ' hidden' : '' ?>><?= icon('check', 16) ?> کل دوره باز است، از جمله فصل‌ها و قسمت‌هایی که بعداً اضافه می‌کنید.</p>
                            <div class="grant-body" data-grant-selection<?= $mode !== 'selected' ? ' hidden' : '' ?>>
                                <div class="grant-tools">
                                    <div class="actions">
                                        <button type="button" class="plain small" data-grant-all="1"><?= icon('check', 16) ?>انتخاب همهٔ فصل‌ها</button>
                                        <button type="button" class="plain small" data-grant-all="0">هیچ‌کدام</button>
                                    </div>
                                    <label class="grant-visibility"><?= icon('lock', 15) ?>قسمت‌های بسته
                                        <select name="<?= $name ?>[locked_visibility]" data-grant-visibility>
                                            <option value="show"<?= $defaultVisibility === 'show' ? ' selected' : '' ?>>با قفل دیده شوند</option>
                                            <option value="hide"<?= $defaultVisibility === 'hide' ? ' selected' : '' ?>>مخفی باشند</option>
                                        </select>
                                    </label>
                                </div>
                                <p class="grant-locked-help"><?= icon('alert', 15) ?><span>خریدار با زدن روی قسمتِ قفل‌شده، «پیام قسمت‌های قفل‌شده» را می‌بیند. این متن را در <a href="?page=courses&amp;course=<?= $courseId ?>#course-settings" target="_blank" rel="noopener">تنظیمات همین دوره</a> می‌نویسید.<?= trim((string) $course['contact']) === '' ? ' برای این دوره هنوز پیامی نوشته نشده است.' : '' ?></span></p>
                                <?php if (!$course['chapters']): ?><p class="muted">این دوره هنوز فصلی ندارد.</p><?php endif; ?>
                                <?php foreach ($course['chapters'] as $chapter):
                                    $chapterId = (int) $chapter['id'];
                                    $inherited = in_array($chapterId, $policy['chapters'] ?? [], true);
                                    $hasLegacyExceptions = $inherited && array_intersect(array_column($chapter['lessons'], 'id'), $policy['excluded_lessons'] ?? []);
                                    $fullChapter = $inherited && !$hasLegacyExceptions;
                                    $defaultState = $defaultVisibility === 'hide' ? 'hidden' : 'locked';
                                ?>
                                    <div class="grant-chapter" data-grant-chapter>
                                        <div class="grant-chapter-head">
                                            <label class="check"><input type="checkbox" name="<?= $name ?>[chapters][<?= $chapterId ?>]" data-grant-chapter-all<?= checked($fullChapter) ?>>
                                                <span><?= e($chapter['title']) ?> <small class="muted"><?= fa(count($chapter['lessons'])) ?> قسمت</small></span></label>
                                            <span class="grant-chapter-note"><?= icon('sparkle', 14) ?>هر قسمتی که بعداً به این فصل اضافه شود، برای این خریدار هم باز است</span>
                                        </div>
                                        <?php if ($hasLegacyExceptions): ?><p class="legacy-note">این فصل قبلاً استثنا داشت. با ذخیره، دسترسی قسمت‌ها طبق انتخاب‌های زیر اعمال می‌شود.</p><?php endif; ?>
                                        <?php if ($chapter['lessons']): ?>
                                        <details class="grant-lessons" data-grant-lessons>
                                            <summary>فقط بعضی قسمت‌ها</summary>
                                            <?php foreach ($chapter['lessons'] as $lesson):
                                                $lessonId = (int) $lesson['id'];
                                                $canPlay = !in_array($lessonId, $policy['excluded_lessons'] ?? [], true) &&
                                                    ($inherited || in_array($lessonId, $policy['lessons'] ?? [], true));
                                                $state = $canPlay ? 'play' : ($policy['lesson_states'][$lessonId] ?? $defaultState);
                                            ?>
                                                <div class="grant-lesson">
                                                    <label class="check"><input type="checkbox" data-grant-play<?= checked($canPlay) ?>> <span><?= e($lesson['title']) ?></span></label>
                                                    <select name="<?= $name ?>[lesson_states][<?= $lessonId ?>]" aria-label="وضعیت <?= e($lesson['title']) ?>" data-grant-lesson>
                                                        <option value="play" hidden<?= $state === 'play' ? ' selected' : '' ?>>قابل پخش</option>
                                                        <option value="locked"<?= $state === 'locked' ? ' selected' : '' ?>>با قفل</option>
                                                        <option value="hidden"<?= $state === 'hidden' ? ' selected' : '' ?>>مخفی</option>
                                                    </select>
                                                </div>
                                            <?php endforeach; ?>
                                        </details>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </section>

                <?php if ($license && $licenseMarkTexts): ?>
                <section class="card form-section">
                    <h2><span class="step">۳</span>واترمارک</h2>
                    <?php foreach ($licenseMarkTexts as $text): ?><div class="mark-locked"><?= icon('lock', 16) ?><bdi><?= e($text) ?></bdi></div><?php endforeach; ?>
                    <p class="muted">واترمارک بعد از ساخت لایسنس قفل می‌شود و دیگر قابل تغییر نیست.</p>
                </section>
                <?php else: ?>
                <section class="card form-section" data-mark-editor>
                    <h2><span class="step">۳</span>واترمارک</h2>
                    <p class="notice"><?= icon('lock', 16) ?> متن و ظاهر واترمارک را با دقت وارد کنید؛ بعد از ذخیره قفل می‌شود و دیگر قابل تغییر نیست.</p>
                    <label>متن واترمارک<input name="marks[0][text]" required minlength="3" maxlength="180" autocomplete="off" value="<?= e($licenseMarkTexts[0] ?? '') ?>" data-mark-text placeholder="مثلاً نام و شمارهٔ خریدار"><small>روی ویدئو، هر چند ثانیه یک‌جا، نشان داده می‌شود. دست‌کم ۳ حرف. هر لایسنس واترمارک مخصوص خودش را می‌خواهد؛ تکراری قبول نمی‌شود.</small></label>
                    <details class="mark-settings">
                        <summary><?= icon('settings', 16) ?>تنظیمات واترمارک<?php if (count($licenseMarkTexts) > 1): ?> <small>(<?= fa(count($licenseMarkTexts) - 1) ?> متن دیگر)</small><?php endif; ?></summary>
                        <div class="stack mark-settings-body">
                            <?php markPositions($markAppearance['positions'] ?? array_keys(MARK_POSITIONS)); ?>
                            <div class="mark-grid">
                                <label>هر چند ثانیه جابه‌جا شود<input name="watermark_interval" type="number" min="5" max="120" required value="<?= (int) ($licenseMark['interval_seconds'] ?? 15) ?>"></label>
                                <label>فاصله از لبه (پیکسل)<input name="mark_margin" type="number" min="0" max="96" required value="<?= (int) ($markAppearance['margin'] ?? 12) ?>"></label>
                            </div>
                            <fieldset class="mark-row">
                                <legend>ظاهر متن</legend>
                                <?php markStyleFields('marks[0]', $markAppearance['styles'][0] ?? $markStyleDefault); ?>
                            </fieldset>
                            <div class="stack" data-mark-rows>
                                <?php foreach (array_slice($licenseMarkTexts, 1, null, true) as $index => $text) watermarkEditor((string) $index, $text, $markAppearance['styles'][$index] ?? $markStyleDefault); ?>
                            </div>
                            <template data-mark-template><?php watermarkEditor('__INDEX__', '', $markStyleDefault); ?></template>
                            <button type="button" class="secondary small" data-mark-add><?= icon('plus', 16) ?>متن دیگر</button>
                        </div>
                    </details>
                </section>
                <?php endif; ?>

                <section class="card form-section">
                    <h2><span class="step">۴</span>تعداد دستگاه</h2>
                    <p class="muted">خریدار روی چند دستگاه در هر بستر می‌تواند ببیند. ۰ یعنی آن بستر بسته است. «همه» سقف کل دستگاه‌ها در همهٔ بسترهاست و بر بقیه مقدم است؛ مثلاً اگر هر بستر ۱ و همه ۱ باشد، خریدار فقط روی یک دستگاه (هر کدام که اول فعال شود) می‌بیند.</p>
                    <?php deviceLimits($license ?? $licenseDefaults); ?>
                </section>

                <section class="card form-section">
                    <details class="stack"<?= !empty($licenseOptions['test_expires_at']) || (int) ($licenseOptions['offline_days'] ?? 0) ? ' open' : '' ?>>
                        <summary><span class="step"><?= icon('settings', 15) ?></span>تنظیمات بیشتر</summary>
                        <label class="switch"><input type="checkbox" name="test_license"<?= checked(!empty($licenseOptions['test_expires_at'])) ?>><span class="switch-ui"></span><span>لایسنس تستی <small class="muted">· ۷ روز اعتبار</small></span></label>
                        <label>پخش آفلاین در اپ‌ها (روز)<input name="offline_days" type="number" min="0" max="30" required value="<?= (int) ($licenseOptions['offline_days'] ?? 0) ?>"><small>۰ یعنی پخش همیشه به اینترنت نیاز دارد.</small></label>
                    </details>
                </section>
            </div>

            <aside class="license-aside">
                <div class="card summary-card">
                    <h2>خلاصهٔ دسترسی</h2>
                    <div class="access-summary" data-access-summary aria-live="polite"></div>
                    <label class="switch"><input type="checkbox" name="enabled"<?= checked((bool) ($license['enabled'] ?? true)) ?>><span class="switch-ui"></span><span>لایسنس فعال است</span></label>
                    <input type="hidden" name="complete" value="1">
                    <?php if (!$license && !$wallet['exempt'] && $wallet['free_licenses'] > 0): ?><p class="muted small-text">این لایسنس رایگان است. <?= fa((int) $wallet['free_licenses']) ?> لایسنس رایگان دارید.</p>
                    <?php elseif (!$wallet['exempt']): ?><p class="muted small-text"><?= $license ? 'هر دورهٔ تازه‌ای که روی این لایسنس باز کنید ' . toman(LICENSE_COURSE_FEE)
                        : 'هزینه: ' . toman(LICENSE_FEE) . ' با یک دوره و تا ' . fa(LICENSE_DEVICES) . ' دستگاه. هر دورهٔ بازِ اضافه ' . toman(LICENSE_COURSE_FEE) ?> از کیف پول کم می‌شود. «فقط نمایش» رایگان است. موجودی: <?= (int) $wallet['balance'] < 0 ? 'بدهی ' : '' ?><?= toman((int) $wallet['balance']) ?></p><?php endif; ?>
                    <button class="accent block"><?= $license ? 'ذخیرهٔ تغییرات' : 'ساخت لایسنس' ?></button>
                    <?php if ($license): ?><p class="muted small-text">شناسه: <code dir="ltr"><?= e($license['public_id']) ?></code></p><?php endif; ?>
                </div>
            </aside>
        </form>
    <?php endif; ?>

<?php elseif ($page === 'watch'): ?>
    <div class="watch-grid">
        <section id="lesson" class="player">
            <?php if ($playing && $playing['kind'] !== 'link'): ?>
                <?php if ($playing['kind'] === 'text'): ?>
                    <div class="card reading-card">
                        <p class="eyebrow"><?= e($activeCourse['title'] ?? '') ?></p>
                        <h1><?= e($playing['title']) ?></h1>
                        <?php if ($playing['description']) echo lessonAbout($playing['description']); ?>
                        <article class="rich-text lesson-reading" dir="rtl" tabindex="0" aria-label="متن جلسه"><?= lessonText($playing['source']) ?></article>
                    </div>
                <?php elseif ($playing['kind'] === 'exam'): ?>
                    <?php examView($playing, $examState, $activeCourse['title'] ?? ''); ?>
                <?php elseif ($playing['kind'] === 'video'): ?>
                    <div class="card reading-card"><h1><?= e($playing['title']) ?></h1><p class="notice">مدرس باید این ویدئو را برای پخش محافظت‌شده دوباره آپلود کند.</p></div>
                <?php else: ?>
                    <?php videoFrame($playing, $playingWatermark); ?>
                    <div class="now-playing">
                        <p class="eyebrow"><?= e($activeCourse['title'] ?? '') ?></p>
                        <h1><?= e($playing['title']) ?></h1>
                        <?php if ($playing['description']) echo lessonAbout($playing['description']); ?>
                        <?php if ($playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?><p role="status" data-hls-message></p><?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php elseif (!empty($activeCourse['closed'])): ?>
                <div class="card player-placeholder"><span class="placeholder-icon"><?= icon('lock', 30) ?></span><p class="eyebrow"><?= e($activeCourse['title']) ?></p><h1>این دوره موقتاً غیرفعال است</h1><p>لطفاً به پشتیبان دوره پیام بدهید.</p></div>
            <?php elseif ($id): ?>
                <div class="card player-placeholder"><span class="placeholder-icon"><?= icon('lock', 30) ?></span><h1>این قسمت برای شما باز نیست</h1><p>برای دسترسی، با مدرس دوره تماس بگیرید.</p></div>
            <?php elseif ($activeCourse): ?>
                <div class="card reading-card"><p class="eyebrow">دربارهٔ دوره</p><h1><?= e($activeCourse['title']) ?></h1><p><?= e($activeCourse['description']) ?></p><?php if ($activeCourse['locked']) lockedCourseOffer($activeCourse); ?></div>
            <?php else: ?>
                <div class="card player-placeholder">
                    <span class="placeholder-icon brand"><img src="assets/videro-mark.png" alt="" width="36" height="54"></span>
                    <h1><?= $watchCourses ? 'یک قسمت را انتخاب کنید' : 'خوش آمدید' ?></h1>
                    <p><?= $watchCourses ? 'از فهرست کنار صفحه، فصل و قسمت مورد نظر را باز کنید.' : 'کلید لایسنسی را که از مدرس گرفته‌اید در کادر «فعال‌سازی کلید» وارد کنید.' ?></p>
                </div>
            <?php endif; ?>
            <?php if ($lessonQuestions !== null) questionsPanel($id, $lessonQuestions, $error); ?>
            <?php if (!empty($activeCourse['support']) || $courseChat): $contact = (string) ($activeCourse['support'] ?? ''); ?>
                <div class="publisher-contact">
                    <strong>پشتیبانی دوره</strong>
                    <?php if (filter_var($contact, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($contact, PHP_URL_SCHEME) ?? ''), ['https', 'http'], true)): ?>
                        <a href="<?= e($contact) ?>" target="_blank" rel="noopener noreferrer">صفحهٔ تماس</a>
                    <?php elseif ($contact !== ''): ?><bdi><?= e($contact) ?></bdi><?php endif; ?>
                    <?php if ($courseChat) chatButton($courseChat, $id); ?>
                </div>
            <?php endif; ?>
        </section>
        <?php watchCatalog($watchCourses, $allowed, $playing, $activeCourseId, $id, $error, $announcements['bar'], $freshAnswers, $freshChats); ?>
    </div>
    <?php if ($announcements['window'] && ($playing['kind'] ?? '') !== 'exam') announcementDialog($config, $announcements['window'], 'announcement'); ?>

<?php elseif ($page === 'free'): ?>
    <div class="watch-grid free-grid">
        <section id="lesson" class="player">
            <?php if ($miniClosed): ?>
                <div class="card player-placeholder"><span class="placeholder-icon"><?= icon('lock', 30) ?></span><p class="eyebrow"><?= e($mini['title']) ?></p><h1>این مینی‌دوره موقتاً غیرفعال است</h1><p>بعداً دوباره سر بزنید.</p></div>
            <?php elseif (!$playing): ?>
                <div class="card player-placeholder"><span class="placeholder-icon brand"><img src="assets/videro-mark.png" alt="" width="36" height="54"></span><h1><?= e($mini['title']) ?></h1><p>این مینی‌دوره هنوز قسمتی ندارد.</p></div>
            <?php elseif ($playing['kind'] === 'text'): ?>
                <div class="card reading-card">
                    <p class="eyebrow"><?= e($mini['title']) ?></p>
                    <h1><?= e($playing['title']) ?></h1>
                    <?php if ($playing['description']) echo lessonAbout($playing['description']); ?>
                    <article class="rich-text lesson-reading" dir="rtl" tabindex="0" aria-label="متن جلسه"><?= lessonText($playing['source']) ?></article>
                </div>
            <?php elseif ($playing['kind'] === 'link'): ?>
                <div class="card reading-card">
                    <p class="eyebrow"><?= e($mini['title']) ?></p>
                    <h1><?= e($playing['title']) ?></h1>
                    <?php if ($playing['description']) echo lessonAbout($playing['description']); ?>
                    <a class="button secondary" href="?page=media&amp;id=<?= (int) $playing['id'] ?>&amp;c=<?= e($freeToken) ?>" target="_blank" rel="noopener noreferrer"><?= icon('link', 16) ?>باز کردن لینک</a>
                </div>
            <?php elseif ($playing['kind'] === 'video'): ?>
                <div class="card reading-card"><h1><?= e($playing['title']) ?></h1><p class="notice">این ویدئو هنوز برای پخش آماده نیست.</p></div>
            <?php else: ?>
                <?php videoFrame($playing, null, $freeToken); ?>
                <div class="now-playing">
                    <p class="eyebrow"><?= e($mini['title']) ?></p>
                    <h1><?= e($playing['title']) ?></h1>
                    <?php if ($playing['description']) echo lessonAbout($playing['description']); ?>
                    <?php if ($playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?><p role="status" data-hls-message></p><?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($mini['free_button_url'] !== null && !$miniClosed): ?>
                <a class="button accent mini-cta" href="<?= e($mini['free_button_url']) ?>" target="_blank" rel="noopener"><?= e($mini['free_button_label']) ?></a>
            <?php endif; ?>
        </section>
        <?php if (!$miniClosed): ?><aside class="playlist" aria-label="قسمت‌های مینی‌دوره">
            <div class="playlist-head"><h2><?= e($mini['title']) ?></h2></div>
            <div class="playlist-scroll" data-playlist-scroll>
            <?php $number = 0; foreach ($miniLessons as $lesson): $lessonId = (int) $lesson['id']; $number++; ?>
                <a class="watch-item" href="?page=free&amp;c=<?= e($freeToken) ?>&amp;id=<?= $lessonId ?>#lesson"<?= $id === $lessonId ? ' aria-current="page"' : '' ?>>
                    <span class="watch-num"><?= $id === $lessonId ? icon('play', 12) : fa($number) ?></span>
                    <span class="watch-title"><?= e($lesson['title']) ?></span>
                    <small><?= $lesson['kind'] === 'link' ? 'لینک ↗' : ($lesson['kind'] === 'text' ? 'متن' : 'ویدئو') ?></small>
                </a>
            <?php endforeach; ?>
            </div>
        </aside><?php endif; ?>
        <?php if ($otherMinis): $otherCount = count($otherMinis); ?>
            <button type="button" class="other-minis" data-dialog-open="other-minis" aria-haspopup="dialog">
                <span class="other-minis-covers" aria-hidden="true"><?php foreach (array_slice($otherMinis, 0, 3) as $other) echo courseCover($config, ['id' => $other['course_id'], 'title' => $other['course_title']], 'tiny'); ?></span>
                <span class="other-minis-text"><b>این مدرس <?= $otherCount === 1 ? 'یک' : fa($otherCount) ?> مینی‌دورهٔ دیگر هم دارد</b><small>رایگان ببینید</small></span>
                <?= icon('chevron', 20) ?>
            </button>
        <?php endif; ?>
    </div>
    <?php if ($otherMinis): ?>
        <dialog class="modal" id="other-minis-dialog" aria-labelledby="other-minis-title">
            <div class="other-minis-body">
                <div class="modal-head"><h2 id="other-minis-title">مینی‌دوره‌های دیگر این مدرس</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
                <ul class="other-minis-list">
                    <?php foreach ($otherMinis as $other): ?>
                        <li><a href="?page=free&amp;c=<?= e($other['free_token']) ?>">
                            <?= courseCover($config, ['id' => $other['course_id'], 'title' => $other['course_title']], 'wide') ?>
                            <span><b><?= e($other['title']) ?></b>
                                <?php if (!str_contains($other['title'], $other['course_title'])): ?><small>از دورهٔ «<?= e($other['course_title']) ?>»</small><?php endif; ?>
                                <small><?= fa((int) $other['lessons']) ?> قسمت رایگان<?php if ($other['seconds'] > 0): ?> · <?= faMinutes((int) $other['seconds']) ?> دقیقه<?php endif; ?></small></span>
                            <?= icon('chevron', 18) ?>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </dialog>
    <?php endif; ?>
    <?php if ($freeOutline = miniOutline($mini['free_outline'])): ?>
        <section class="card free-outline" aria-labelledby="free-outline-title">
            <div class="free-outline-head"><h2 id="free-outline-title">سرفصل‌های دورهٔ «<?= e($mini['course_title']) ?>»</h2></div>
            <?php foreach ($freeOutline as $index => $section): ?>
                <details<?= $index === 0 ? ' open' : '' ?>>
                    <summary><span class="outline-num"><?= fa($index + 1) ?></span><b><?= e($section['title']) ?></b></summary>
                    <?php if ($section['items']): ?><ol><?php foreach ($section['items'] as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ol><?php endif; ?>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <div class="cta-band free-cta">
        <div><h2>دوره‌هاتو با کلی قابلیت جذاب در ویدرو منتشر کن</h2></div>
        <a class="button accent big" href="<?= e(siteUrl($config, '?page=login')) ?>">ورود مدرس</a>
    </div>

<?php elseif ($page === 'api-guide'): ?>
    <?php require __DIR__ . '/api-guide-view.php'; ?>

<?php elseif ($page === 'contact'): ?>
    <?php require __DIR__ . '/contact-view.php'; ?>

<?php elseif ($page === 'chat'): ?>
    <?php require __DIR__ . '/chat-view.php'; ?>

<?php elseif ($page === 'messages'): ?>
    <?php require __DIR__ . '/messages-view.php'; ?>

<?php elseif ($page === 'questions'): ?>
    <?php require __DIR__ . '/questions-view.php'; ?>

<?php elseif ($page === 'terms'): ?>
    <div class="shell terms-page">
        <h1>قوانین استفاده از ویدرو</h1>
        <p class="muted">برای مدرس‌ها و آموزشگاه‌هایی که از ویدرو استفاده می‌کنند. نسخهٔ <?= TERMS_DATE ?></p>
        <section class="card terms-text"><?php termsText(); ?></section>
    </div>

<?php elseif ($page === 'setup'): ?>
    <?php if (databaseUpgradeError()): ?>
    <section class="shell"><div class="card status-card"><h1>به‌روزرسانی دیتابیس کامل نشد</h1><p>سایت برای نسخهٔ جدید باید دیتابیس را تغییر دهد و نتوانست. داده‌ای پاک نشده است. این کد را برای پشتیبانی فنی بفرستید: <bdi dir="ltr"><?= e(databaseUpgradeError()) ?></bdi></p></div></section>
    <?php else: ?>
    <section class="shell"><div class="card status-card"><h1>اتصال به پایگاه داده برقرار نشد</h1><p>سرویس MySQL، تنظیمات اتصال و نصب جدول‌ها را طبق README بررسی کنید.</p></div></section>
    <?php endif; ?>
<?php else: ?>
    <section class="shell"><div class="card status-card"><span class="big-num">۴۰۴</span><h1>صفحه پیدا نشد</h1><p>ممکن است آدرس اشتباه باشد یا صفحه حذف شده باشد.</p><a class="button" href="?page=<?= $publisher ? 'dashboard' : 'home' ?>">بازگشت</a></div></section>
<?php endif; ?>

<?php if ($layout === 'panel'): ?>
        </main>
    </div>
</div>
<div class="sidebar-backdrop" data-sidebar-toggle hidden></div>
<?php elseif ($layout === 'player' && $page !== 'free'): ?>
</main>
<?php else: ?>
</main>
<footer class="site-footer">
    <div class="shell site-footer-inner">
        <a class="brand" href="<?= e(siteUrl($config, '?page=home')) ?>"><?= brandLogo() ?></a>
        <nav aria-label="پیوندهای پایین صفحه"><a href="<?= e(siteUrl($config, '?page=watch')) ?>">پلیر وب</a><a href="<?= e(siteUrl($config, '?page=login')) ?>">ورود مدرس</a><a href="<?= e(siteUrl($config, '?page=home#downloads')) ?>">دانلود اپ‌ها</a><a href="<?= e(siteUrl($config, '?page=terms')) ?>">قوانین</a><a href="<?= e(siteUrl($config, '?page=contact')) ?>">ارتباط با ما</a></nav>
        <small>© <?= fa(1405) ?> ویدرو · پلتفرم محافظت از فایل‌های ویدئویی</small>
        <?php if ($page === 'home'): ?><a class="enamad-seal" referrerpolicy="origin" target="_blank" href="https://trustseal.enamad.ir/?id=9215783&amp;Code=PcfzgZB9KVk68KUZUh116hNUitk7D28E"><img referrerpolicy="origin" src="https://trustseal.enamad.ir/logo.aspx?id=9215783&amp;Code=PcfzgZB9KVk68KUZUh116hNUitk7D28E" alt="نماد اعتماد الکترونیکی" style="cursor:pointer" code="PcfzgZB9KVk68KUZUh116hNUitk7D28E"></a><?php endif; ?>
    </div>
</footer>
<?php endif; ?>
</body>
</html>
