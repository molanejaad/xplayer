<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

function checked(bool $enabled): string
{
    return $enabled ? ' checked' : '';
}

function titleInput(string $value = ''): void
{
    echo '<label>عنوان<input name="title" maxlength="180" required value="' . e($value) . '"></label>';
}

function positionInput(int $value = 0): void
{
    echo '<label>ترتیب نمایش<input type="number" name="position" min="0" max="999999" value="' . $value . '"></label>';
}

function descriptionInput(string $value = ''): void
{
    echo '<label>توضیحات<textarea name="description" maxlength="12000">' . e($value) . '</textarea></label>';
}

function watermarkEditor(string $index, string $text = '', array $style = []): void
{
    $style += markDefaults();
    $name = 'marks[' . $index . ']';
    ?>
    <fieldset class="batch-grid" data-mark-row>
        <legend>واترمارک</legend>
        <label>متن<input name="<?= e($name) ?>[text]" maxlength="180" value="<?= e($text) ?>" data-mark-text></label>
        <label>وزن فونت<input name="<?= e($name) ?>[weight]" type="number" min="100" max="900" value="<?= (int) $style['weight'] ?>"></label>
        <label>سایز فونت<input name="<?= e($name) ?>[size]" type="number" min="10" max="72" value="<?= (int) $style['size'] ?>"></label>
        <label>سایز استروک<input name="<?= e($name) ?>[stroke]" type="number" min="0" max="6" value="<?= (int) $style['stroke'] ?>"></label>
        <label>رنگ استروک<input name="<?= e($name) ?>[stroke_color]" type="color" value="<?= e($style['stroke_color']) ?>"></label>
        <label>رنگ متن<input name="<?= e($name) ?>[color]" type="color" value="<?= e($style['color']) ?>"></label>
        <label>شفافیت واترمارک (درصد)<input name="<?= e($name) ?>[opacity]" type="number" min="0" max="100"
            value="<?= (int) $style['opacity'] ?>" required><small>۰ پنهان، ۱۰۰ کاملاً نمایان</small></label>
        <button type="button" class="plain" data-mark-remove>حذف واترمارک</button>
    </fieldset>
    <?php
}

function deleteForm(string $type, int $id, string $label, string $confirmation): void
{
    ?>
    <form method="post" class="delete-form" data-confirm="<?= e($confirmation) ?>">
        <?php form('delete_content', ['type' => $type, 'id' => $id]); ?>
        <button class="danger"><?= e($label) ?></button>
    </form>
    <?php
}

function textEditor(string $value = ''): void
{
    ?>
    <div class="editor" data-editor>
        <div class="toolbar" role="group" aria-label="قالب‌بندی متن">
            <label>نوع متن<select data-command="formatBlock"><option value="p">پاراگراف</option><option value="h2">تیتر اصلی</option><option value="h3">زیرعنوان</option></select></label>
            <label>اندازه<select data-command="fontSize"><option value="3">عادی</option><option value="2">کوچک</option><option value="5">بزرگ</option><option value="6">خیلی بزرگ</option></select></label>
            <label>رنگ<input type="color" value="#ffad75" data-command="foreColor"></label>
            <div class="toolbar-buttons">
                <button type="button" data-command="bold">پررنگ</button>
                <button type="button" data-command="italic">مورب</button>
                <button type="button" data-command="underline">زیرخط</button>
                <button type="button" data-command="justifyRight">راست‌چین</button>
                <button type="button" data-command="justifyCenter">وسط‌چین</button>
                <button type="button" data-command="justifyLeft">چپ‌چین</button>
                <button type="button" data-command="insertUnorderedList">فهرست</button>
            </div>
        </div>
        <div class="editor-surface rich-text" contenteditable="true" role="textbox" aria-label="متن جلسه" aria-multiline="true"><?= lessonText($value) ?></div>
        <textarea name="body" hidden></textarea>
    </div>
    <?php
}

function watchCatalog(array $watchCourses, array $allowed, ?array $playing, int $activeCourseId, int $id, string $error): void
{
    ?>
    <aside class="card watch-sidebar" aria-label="فهرست دوره‌ها" data-watch-catalog data-can-watch="<?= !$id || $playing ? '1' : '0' ?>">
        <h2>دوره‌های من</h2>
        <?php if (!$watchCourses): ?><p>پس از فعال‌سازی، دوره‌ها اینجا نمایش داده می‌شوند.</p><?php endif; ?>
        <?php foreach ($watchCourses as $course): ?>
            <details class="watch-course" data-course="<?= (int) $course['id'] ?>"<?= $activeCourseId === (int) $course['id'] ? ' open' : '' ?>>
                <summary><?= e($course['title']) ?></summary>
                <a class="course-info" href="?page=watch&amp;course=<?= (int) $course['id'] ?>#lesson">دربارهٔ دوره</a>
                <?php foreach ($course['chapters'] as $chapter): ?>
                    <details class="watch-chapter" data-chapter="<?= (int) $chapter['id'] ?>"<?= (int) ($playing['chapter_id'] ?? 0) === (int) $chapter['id'] ? ' open' : '' ?>>
                        <summary><?= e($chapter['title']) ?></summary>
                        <?php foreach ($chapter['lessons'] as $lesson): $lessonId = (int) $lesson['id']; ?>
                            <?php if (isset($allowed[$lessonId])): ?>
                                <a class="watch-item" href="<?= $lesson['kind'] === 'link' ? "?page=media&amp;id=$lessonId" : "?page=watch&amp;id=$lessonId#lesson" ?>"
                                    <?= $lesson['kind'] === 'link' ? 'target="_blank" rel="noopener noreferrer"' : '' ?><?= $id === $lessonId ? ' aria-current="page"' : '' ?>>
                                    <span><?= e($lesson['title']) ?></span><small><?= $lesson['kind'] === 'link' ? '↗' : ($lesson['kind'] === 'text' ? 'متن' : 'پخش') ?></small>
                                </a>
                            <?php else: ?>
                                <details class="watch-locked" data-locked="<?= $lessonId ?>">
                                    <summary><?= e($lesson['title']) ?> <small>قفل‌شده</small></summary>
                                    <p><?= e($lesson['description']) ?></p>
                                    <?php if ($course['contact'] !== ''): ?>
                                        <p>پشتیبانی دوره <bdi><?= e($course['contact']) ?></bdi></p>
                                    <?php endif; ?>
                                </details>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </details>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
        <details class="activation"<?= !$watchCourses || $error ? ' open' : '' ?>>
            <summary>فعال‌سازی کلید</summary>
            <form method="post" action="?page=watch" class="stack">
                <?php form('activate'); ?>
                <label>کلید لایسنس<input name="key" dir="ltr" required maxlength="128" spellcheck="false" autocomplete="off"></label>
                <button>فعال‌سازی</button>
            </form>
        </details>
    </aside>
    <?php
}

if ($page === 'watch' && ($_GET['fragment'] ?? '') === 'catalog' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    watchCatalog($watchCourses, $allowed, $playing, $activeCourseId, $id, $error);
    return;
}

$titles = [
    'home' => 'انتشار و تماشای دوره', 'login' => 'ورود ناشر', 'signup' => 'ثبت‌نام ناشر',
    'courses' => 'دوره‌ها', 'licenses' => 'لایسنس‌ها', 'license' => 'تنظیم دسترسی',
    'publisher-api' => 'اتصال API', 'license-test' => 'تست صدور لایسنس', 'license-bulk' => 'صدور دسته‌ای',
    'watch' => 'پلیر وب', 'setup' => 'راه‌اندازی', 'missing' => 'صفحه یافت نشد',
];
$playerOnly = $playerHost && $page === 'watch';
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#14100e">
    <title><?= e($titles[$page] ?? $titles['missing']) ?> | ویدرو</title>
    <link rel="icon" type="image/svg+xml" href="assets/videro-icon.svg">
    <link rel="stylesheet" href="style.css?v=<?= (int) filemtime(__DIR__ . '/style.css') ?>">
    <?php if (!empty($playing) && $playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?>
        <script defer src="assets/hls.min.js"></script>
    <?php endif; ?>
    <script defer src="ui.js?v=<?= (int) filemtime(__DIR__ . '/ui.js') ?>"></script>
</head>
<body>
<header class="top">
    <div class="shell nav">
        <a class="brand" href="<?= $playerHost ? '/' : '?page=home' ?>"><img class="brand-icon" src="assets/videro-icon.svg" alt="" width="42" height="42"><b>ویدرو</b></a>
        <?php if (!$playerOnly): ?>
            <nav aria-label="منوی اصلی">
                <?php if ($publisher): ?>
                    <a href="?page=courses"<?= $page === 'courses' ? ' aria-current="page"' : '' ?>>دوره‌ها</a>
                    <a href="?page=licenses"<?= in_array($page, ['licenses', 'license', 'license-bulk'], true) ? ' aria-current="page"' : '' ?>>لایسنس‌ها</a>
                    <a href="?page=publisher-api"<?= $page === 'publisher-api' ? ' aria-current="page"' : '' ?>>اتصال API</a>
                <?php else: ?>
                    <a href="?page=login">پنل ناشر</a>
                <?php endif; ?>
                <a href="?page=watch"<?= $page === 'watch' ? ' aria-current="page"' : '' ?>>پلیر وب</a>
                <?php if ($publisher): ?>
                    <form method="post"><?php form('logout'); ?><button class="plain">خروج</button></form>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
</header>
<main class="shell">
<?php if ($error): ?><p role="alert" class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php if ($page === 'home'): ?>
    <section class="hero">
        <div>
            <h1>دوره‌هایت را منتشر کن.<br><em>دسترسی را دقیق تنظیم کن.</em></h1>
            <p>از ساخت فصل و آپلود ویدئو تا صدور کلید برای یک دورهٔ کامل یا چند جلسهٔ مشخص.</p>
            <div class="actions">
                <a class="button" href="?page=<?= $publisher ? 'courses' : ($signup ? 'signup' : 'login') ?>"><?= $publisher ? 'مدیریت دوره‌ها' : 'ورود به پنل ناشر' ?></a>
                <a class="button secondary" href="?page=watch">وارد کردن کلید</a>
            </div>
        </div>
        <div class="hero-preview" aria-hidden="true">
            <div class="preview-screen"><span>▶</span></div>
            <div class="preview-line"><i></i></div>
            <div class="preview-bars"><i></i><i></i><i></i></div>
        </div>
    </section>
    <section class="app-downloads" id="downloads" aria-labelledby="downloads-title">
        <h2 id="downloads-title">دریافت ویدرو</h2>
        <div class="app-downloads-list">
            <?php foreach (['web' => 'وب', 'android' => 'اندروید', 'windows' => 'ویندوز'] as $platform => $label): ?>
                <?php $download = $platform === 'web' ? (playerOrigin($config) ?? 'https://app.videro.ir') . '/' : appRelease($config, $platform)['download_url']; ?>
                <div class="app-download-item" id="download-<?= e($platform) ?>">
                    <?php if ($download): ?>
                        <a class="app-download-option" href="<?= e($download) ?>">
                    <?php else: ?>
                        <div class="app-download-option">
                    <?php endif; ?>
                        <span class="app-download-icon"><img src="assets/platform-<?= e($platform) ?>.svg" alt="" width="34" height="34"></span>
                        <strong><?= e($label) ?></strong>
                    <?php if ($download): ?></a><?php else: ?></div><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php elseif (in_array($page, ['login', 'signup'], true)): ?>
    <section class="card narrow">
        <h1><?= e($titles[$page]) ?></h1>
        <?php if ($page !== 'signup' || $signup): ?>
            <?php $pending = $_SESSION['publisher_otp'] ?? null; ?>
            <?php if ($pending && $pending['page'] === $page): ?>
                <p class="otp-note">کد تأیید برای <bdi dir="ltr"><?= e($pending['mobile']) ?></bdi> درخواست شد.</p>
                <?php if ($pending['test_code'] !== null): ?><p>کد آزمایشی محلی <bdi><?= e($pending['test_code']) ?></bdi></p><?php endif; ?>
                <form method="post" class="stack">
                    <?php form('otp_verify'); ?>
                    <label>کد تأیید<input name="code" dir="ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="<?= (int) $pending['digits'] ?>" required autofocus></label>
                    <button><?= $page === 'signup' ? 'تأیید و ساخت حساب' : 'تأیید و ورود' ?></button>
                </form>
                <div class="otp-actions">
                    <form method="post"><?php form('otp_resend'); ?><button class="secondary" data-otp-resend="<?= max(0, $pending['resend_at'] - time()) ?>">ارسال مجدد</button></form>
                    <form method="post"><?php form('otp_restart'); ?><button class="plain">تغییر شماره</button></form>
                </div>
            <?php else: ?>
                <form method="post" class="stack">
                    <?php form('otp_request'); ?>
                    <?php if ($page === 'signup'): ?><label>نام ناشر<input name="name" maxlength="120" autocomplete="organization" required></label><?php endif; ?>
                    <label>شمارهٔ همراه<input type="tel" name="mobile" dir="ltr" inputmode="tel" autocomplete="tel" maxlength="32" placeholder="09123456789" required></label>
                    <button>دریافت کد تأیید</button>
                    <?php if ($page === 'login' && $signup): ?><a href="?page=signup">ساخت حساب ناشر</a><?php endif; ?>
                    <?php if ($page === 'signup'): ?><a href="?page=login">قبلاً حساب ساخته‌ام</a><?php endif; ?>
                </form>
            <?php endif; ?>
        <?php else: ?><p>ثبت‌نام ناشر بسته است.</p><?php endif; ?>
    </section>
<?php elseif ($page === 'courses'): ?>
    <?php $optimizerDownload = appRelease($config, 'optimizer')['download_url']; ?>
    <div class="heading"><h1>دوره‌ها</h1><a class="button secondary" href="?page=licenses">مدیریت لایسنس‌ها</a></div>
    <?php if ($uploadResult): ?>
        <section class="notice upload-result" id="upload-result" role="status">
            <h2>آپلود موفق بود و جلسه ایجاد شد.</h2>
            <?php if ($uploadResult['processing']): ?><p>ویدئو در سرور در حال آماده‌سازی برای پخش است.</p><?php endif; ?>
            <div class="actions">
                <a class="button secondary" href="?page=courses&amp;chapter=<?= (int) $uploadResult['chapter'] ?>#chapter-<?= (int) $uploadResult['chapter'] ?>">بازگشت به فصل</a>
                <a class="button secondary" href="?page=courses&amp;chapter=<?= (int) $uploadResult['chapter'] ?>&amp;lesson=<?= (int) $uploadResult['lesson'] ?>#lesson-<?= (int) $uploadResult['lesson'] ?>">به‌روزرسانی وضعیت</a>
            </div>
        </section>
    <?php endif; ?>
    <details class="card"<?= !$courses ? ' open' : '' ?>>
        <summary>ساخت دوره</summary>
        <form method="post" class="stack">
            <?php form('course'); titleInput(); descriptionInput(); ?>
            <label>راه تماس برای دسترسی به بخش‌های قفل‌شده<input name="contact" maxlength="2000" placeholder="شماره، ایمیل یا آدرس صفحهٔ تماس"></label>
            <button>ایجاد دوره</button>
        </form>
    </details>
    <?php foreach ($courses as $course): ?>
        <article class="card">
            <h2><?= e($course['title']) ?></h2>
            <p><?= e($course['description']) ?></p>
            <details><summary>تنظیمات دوره</summary>
                <form method="post" class="stack">
                    <?php form('course', ['id' => $course['id']]); titleInput($course['title']); descriptionInput($course['description']); ?>
                    <label>راه تماس برای دسترسی به بخش‌های قفل‌شده<input name="contact" maxlength="2000" value="<?= e($course['contact']) ?>"></label>
                    <button>ذخیرهٔ دوره</button>
                </form>
                <?php deleteForm('course', (int) $course['id'], 'حذف دوره', 'دوره به همراه همهٔ فصل‌ها، جلسه‌ها و دسترسی‌های مربوط حذف شود؟'); ?>
            </details>
            <?php foreach ($course['chapters'] as $chapter): ?>
                <details class="chapter" id="chapter-<?= (int) $chapter['id'] ?>"<?= (int) $chapter['id'] === $openChapter ? ' open' : '' ?>>
                    <summary><?= e($chapter['title']) ?> <small><?= count($chapter['lessons']) ?> جلسه</small></summary>
                    <details><summary>ویرایش فصل</summary>
                        <form method="post" class="stack">
                            <?php form('chapter', ['id' => $chapter['id']]); titleInput($chapter['title']); positionInput((int) $chapter['position']); ?>
                            <button>ذخیرهٔ فصل</button>
                        </form>
                        <?php deleteForm('chapter', (int) $chapter['id'], 'حذف فصل', 'این فصل و همهٔ جلسه‌های آن حذف شوند؟'); ?>
                    </details>
                    <?php foreach ($chapter['lessons'] as $lesson): ?>
                        <details class="lesson" id="lesson-<?= (int) $lesson['id'] ?>"<?= (int) $lesson['id'] === $openLesson ? ' open' : '' ?>>
                            <summary><?= e($lesson['title']) ?></summary>
                            <?php if ($lesson['is_hls']): ?>
                                <p role="status" data-hls-status="<?= (int) $lesson['id'] ?>"></p>
                            <?php endif; ?>
                            <form method="post" class="stack"<?= $lesson['kind'] === 'video' ? ' enctype="multipart/form-data"' : '' ?>>
                                <?php form('lesson', ['id' => $lesson['id']]); titleInput($lesson['title']); descriptionInput($lesson['description']); positionInput((int) $lesson['position']); ?>
                                <?php if ($lesson['kind'] === 'text') textEditor($lesson['body'] ?? ''); ?>
                                <?php if ($lesson['kind'] === 'video'): ?>
                                    <label>جایگزینی لینک مستقیم با ویدئوی آپلودشده<input type="file" name="video" accept="video/mp4,.mp4"></label>
                                <?php endif; ?>
                                <button>ذخیرهٔ جلسه</button>
                            </form>
                            <?php deleteForm('lesson', (int) $lesson['id'], 'حذف جلسه', 'این جلسه حذف شود؟'); ?>
                        </details>
                    <?php endforeach; ?>
                    <details><summary>افزودن جلسه</summary>
                        <form method="post" enctype="multipart/form-data" class="stack lesson-form">
                            <?php if (ini_get('session.upload_progress.enabled')): ?>
                                <input type="hidden" name="<?= e(ini_get('session.upload_progress.name')) ?>" value="<?= bin2hex(random_bytes(16)) ?>" data-upload-token>
                            <?php endif; ?>
                            <?php form('lesson', ['chapter' => $chapter['id']]); titleInput(); descriptionInput(); positionInput(); ?>
                            <label>نوع محتوا<select name="kind"><option value="upload">آپلود MP4</option><option value="link">لینک عادی</option><option value="text">متن قالب‌بندی‌شده</option></select></label>
                            <div class="upload-video-field" data-file>
                                <label>فایل ویدئو<input type="file" name="video" accept="video/mp4,.mp4"></label>
                                <aside class="optimizer-tip">
                                    <p>برای آپلود سریع‌تر، پیش از انتخاب فایل، حجم ویدئو را با
                                        <?php if ($optimizerDownload): ?>
                                            <a href="<?= e($optimizerDownload) ?>" download dir="ltr">Videro Optimizer</a>
                                        <?php else: ?>
                                            <bdi dir="ltr">Videro Optimizer</bdi>
                                        <?php endif; ?>
                                        کم کنید.</p>
                                </aside>
                            </div>
                            <label data-url>آدرس لینک<input type="url" name="source" dir="ltr" maxlength="2000"></label>
                            <div data-text hidden><?php textEditor(); ?></div>
                            <button data-lesson-submit>ایجاد جلسه</button>
                            <div class="lesson-progress" data-lesson-progress hidden>
                                <div class="row"><span role="status" data-lesson-status></span><bdi data-lesson-percent aria-hidden="true"></bdi></div>
                                <progress max="100" aria-label="پیشرفت ایجاد جلسه"></progress>
                            </div>
                        </form>
                    </details>
                </details>
            <?php endforeach; ?>
            <details><summary>افزودن فصل</summary>
                <form method="post" class="stack">
                    <?php form('chapter', ['course' => $course['id']]); titleInput(); positionInput(); ?>
                    <button>ایجاد فصل</button>
                </form>
            </details>
        </article>
    <?php endforeach; ?>
<?php elseif ($page === 'publisher-api'): ?>
    <div class="heading"><h1>اتصال API</h1></div>
    <?php if ($newApiKey): ?>
        <section class="notice stack">
            <label>کلید جدید API<input id="publisher-api-token" dir="ltr" readonly value="<?= e($newApiKey) ?>"></label>
            <p>کلید کامل فقط همین‌جا نمایش داده می‌شود. آن را در تنظیمات سرور فروشگاه ذخیره کنید.</p>
            <button type="button" class="secondary" data-copy="publisher-api-token">کپی کلید API</button>
            <span id="copy-status" role="status"></span>
        </section>
    <?php endif; ?>
    <section class="card stack">
        <h2><?= $apiKey ? 'کلید API فعال است' : 'کلید API فعال ندارید' ?></h2>
        <?php if ($apiKey): ?><p>ابتدای کلید <bdi><?= e($apiKey['prefix']) ?>…</bdi></p><?php endif; ?>
        <p>فروشگاه می‌تواند شناسهٔ دوره‌ها را بخواند و برای هر سفارش لایسنس با دسترسی کامل صادر کند.</p>
        <div class="actions">
            <form method="post"<?= $apiKey ? ' data-confirm="کلید فعلی باطل شود و کلید تازه صادر شود؟"' : '' ?>>
                <?php form('rotate_api_key'); ?>
                <button><?= $apiKey ? 'جایگزینی کلید' : 'ساخت کلید API' ?></button>
            </form>
            <?php if ($apiKey): ?>
                <form method="post" data-confirm="کلید API فعلی باطل شود؟">
                    <?php form('revoke_api_key'); ?><button class="danger">ابطال کلید</button>
                </form>
            <?php endif; ?>
        </div>
        <p>مسیر فهرست محتوا <bdi><code>/api.php?resource=courses</code></bdi></p>
        <p>مسیر صدور لایسنس <bdi><code>/api.php?resource=licenses</code></bdi></p>
    </section>
<?php elseif ($page === 'license-test'): ?>
    <div class="heading"><h1>تست صدور لایسنس با API</h1></div>
    <?php if (!$testCourses): ?>
        <p class="card">برای تست، اول در <a href="./?page=courses">پنل یک دوره بسازید</a>.</p>
    <?php else: ?>
        <section class="card narrow">
            <p>تست موفق یک لایسنس واقعی ثبت می‌کند.</p>
            <form method="post" class="stack" data-license-test data-test-order="<?= e($testOrder) ?>">
                <label>کلید API<input dir="ltr" type="password" data-test-api-key autocomplete="off" spellcheck="false" required></label>
                <label>دوره
                    <select name="course_id" required>
                        <?php foreach ($testCourses as $course): ?>
                            <option value="<?= (int) $course['id'] ?>"><?= e($course['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button>تست صدور لایسنس</button>
                <p role="status" data-license-test-status></p>
                <div class="stack" data-license-test-result hidden>
                    <label>کلید لایسنس<input dir="ltr" id="test-issued-license" data-test-license-key readonly></label>
                    <button type="button" class="plain" data-copy="test-issued-license">کپی کلید لایسنس</button>
                    <span id="copy-status" role="status"></span>
                </div>
            </form>
        </section>
    <?php endif; ?>
<?php elseif ($page === 'license-bulk'): ?>
    <?php require __DIR__ . '/bulk-license-view.php'; ?>
<?php elseif ($page === 'licenses'): ?>
    <div class="heading"><h1>لایسنس‌ها</h1><div class="actions">
        <a href="?page=license" class="button">ساخت لایسنس</a>
        <a href="?page=license-bulk" class="button secondary">صدور دسته‌ای</a>
    </div></div>
    <?php if ($newKey): ?>
        <section class="notice stack">
            <label>کلید لایسنس ساخته شد.
                <input id="issued-key" dir="ltr" readonly value="<?= e($newKey) ?>">
            </label>
            <button type="button" data-copy="issued-key">کپی کلید</button>
            <span class="muted" role="status" id="copy-status"></span>
        </section>
    <?php endif; ?>
    <form method="get" class="card batch-filters">
        <input type="hidden" name="page" value="licenses">
        <label>جست‌وجو<input name="q" value="<?= e($search) ?>" placeholder="نام، شناسه یا تگ"></label>
        <label>دوره<select name="course">
            <option value="">همهٔ دوره‌ها</option>
            <?php foreach ($filterCourses as $courseId => $title): ?>
                <option value="<?= (int) $courseId ?>"<?= $courseFilter === (int) $courseId ? ' selected' : '' ?>><?= e($title) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label>وضعیت<select name="state">
            <option value="">همه</option>
            <option value="1"<?= $stateFilter === '1' ? ' selected' : '' ?>>فعال</option>
            <option value="0"<?= $stateFilter === '0' ? ' selected' : '' ?>>غیرفعال</option>
        </select></label>
        <button>اعمال فیلتر</button>
    </form>
    <?php if (!$licenses): ?><p class="card">لایسنسی برای نمایش پیدا نشد.</p><?php endif; ?>
    <?php foreach ($licenses as $item): ?>
        <article class="card license-card">
            <div><h2><?= e($item['label']) ?></h2>
                <div class="license-meta"><span class="badge<?= $item['active_now'] ? ' live' : '' ?>"><?= $item['active_now'] ? 'فعال' : 'غیرفعال' ?></span>
                    <?php foreach (batchSplit($item['tag'] ?? '') as $tag): ?>
                        <a class="badge license-tag" data-color="<?= e(LICENSE_TAG_COLORS[$tag] ?? '') ?>"
                            href="?page=licenses&amp;q=<?= e(rawurlencode($tag)) ?>"><?= e($tag) ?></a>
                    <?php endforeach; ?>
                    <?php if ($item['test_expires_at']): ?><span class="badge"><?= (int) $item['test_expires_at'] > time() ? 'تستی' : 'تستی · منقضی' ?></span><?php endif; ?>
                    <?php if ($item['course_count'] > 1): ?><span class="badge">Full Package · <?= (int) $item['course_count'] ?> دوره</span><?php endif; ?>
                    <span>وب · <?= (int) $item['web_used'] ?> از <?= (int) $item['web_device_limit'] ?></span>
                    <span>اندروید · <?= (int) $item['android_used'] ?> از <?= (int) $item['android_device_limit'] ?></span>
                    <span>ویندوز · <?= (int) $item['windows_used'] ?> از <?= (int) $item['windows_device_limit'] ?></span>
                </div>
            </div>
            <div class="actions">
                <a href="?page=license&amp;id=<?= (int) $item['id'] ?>" class="button secondary license-action">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m14 6 4 4M4 20l5-1L20 8l-4-4L5 15z"/></svg>ویرایش
                </a>
                <button type="button" class="secondary license-action" data-copy-license-id="<?= e($item['public_id']) ?>">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 4H6a2 2 0 0 0-2 2v10"/></svg>کپی شناسه
                </button>
                <form method="post" data-license-copy<?= !$item['copy_ready'] ? ' data-legacy' : '' ?>>
                    <?php form('copy_license', ['id' => $item['id']]); ?>
                    <button class="secondary license-action">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="16" cy="8" r="4"/><path d="M13 11 4 20m3-3 2 2m0-4 2 2"/></svg>کپی کلید
                    </button>
                </form>
            </div>
            <div class="copy-feedback" aria-live="polite"></div>
        </article>
    <?php endforeach; ?>
<?php elseif ($page === 'license'): ?>
    <div class="heading"><h1><?= $license ? 'ویرایش لایسنس' : 'ساخت لایسنس' ?></h1><a href="?page=licenses">همهٔ لایسنس‌ها</a></div>
    <?php if (!$courses): ?>
        <p class="card">برای ساخت لایسنس، ابتدا <a href="?page=courses">یک دوره بسازید</a>.</p>
    <?php else: ?>
        <form method="post" class="stack card">
            <?php form('license', ['id' => $id]); ?>
            <label>عنوان لایسنس<input name="label" maxlength="180" required value="<?= e($license['label'] ?? '') ?>"></label>
            <input type="hidden" name="license_options" value="1">
            <fieldset>
                <legend>تگ‌ها</legend>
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
            </fieldset>
            <label class="check"><input type="checkbox" name="test_license"<?= checked(!empty($licenseOptions['test_expires_at'])) ?>> لایسنس تستی · اعتبار ۷ روز</label>
            <label>مهلت پخش آفلاین اپ‌ها (روز)<input name="offline_days" type="number" min="0" max="30" required
                value="<?= (int) ($licenseOptions['offline_days'] ?? 0) ?>"></label>
            <label class="check"><input type="checkbox" name="allow_recording"<?= checked(!empty($licenseOptions['allow_recording'])) ?>> نمایش برنامه هنگام ضبط در اندروید و ویندوز</label>
            <div class="batch-grid">
                <label>سقف وب<input type="number" name="web_device_limit" min="0" max="9" value="<?= (int) ($license['web_device_limit'] ?? 1) ?>" required></label>
                <label>سقف اندروید<input type="number" name="android_device_limit" min="0" max="9" value="<?= (int) ($license['android_device_limit'] ?? 1) ?>" required></label>
                <label>سقف ویندوز<input type="number" name="windows_device_limit" min="0" max="9" value="<?= (int) ($license['windows_device_limit'] ?? 1) ?>" required></label>
            </div>
            <p class="muted">۰ یعنی دسترسی در همان پلتفرم بسته است.</p>
            <details class="stack" data-mark-editor<?= $licenseMarkTexts ? ' open' : '' ?>>
                <summary>واترمارک لایسنس</summary>
                <fieldset class="batch-grid">
                    <legend>مکان نمایش</legend>
                    <?php foreach (MARK_POSITIONS as $position => $label): ?>
                        <label class="check"><input type="checkbox" name="mark_positions[]" value="<?= e($position) ?>"
                            <?= checked(in_array($position, $markAppearance['positions'] ?? array_keys(MARK_POSITIONS), true)) ?>><?= e($label) ?></label>
                    <?php endforeach; ?>
                    <label>فاصلهٔ جابه‌جایی (ثانیه)<input name="watermark_interval" type="number" min="5" max="120" required
                        value="<?= (int) ($licenseMark['interval_seconds'] ?? 15) ?>"></label>
                    <label>حاشیه (پیکسل)<input name="mark_margin" type="number" min="0" max="96" required
                        value="<?= (int) ($markAppearance['margin'] ?? 12) ?>"></label>
                </fieldset>
                <div class="stack" data-mark-rows>
                    <?php foreach ($licenseMarkTexts ?: [''] as $index => $text) watermarkEditor((string) $index, $text, $markAppearance['styles'][$index] ?? []); ?>
                </div>
                <template data-mark-template><?php watermarkEditor('__INDEX__'); ?></template>
                <button type="button" class="secondary" data-mark-add>افزودن واترمارک +</button>
            </details>
            <label class="check"><input type="checkbox" name="enabled"<?= checked((bool) ($license['enabled'] ?? true)) ?>> لایسنس فعال است</label>
            <p class="muted">برای Full Package، چند دوره را به همین لایسنس اضافه کنید و دسترسی هرکدام را جدا تنظیم کنید.</p>
            <?php foreach ($courses as $course):
                $courseId = (int) $course['id'];
                $policy = $courseGrants[$courseId] ?? null;
                $mode = $policy['mode'] ?? 'none';
                $name = 'courses[' . $courseId . ']';
            ?>
                <fieldset class="grant stack">
                    <legend><?= e($course['title']) ?></legend>
                    <label>دسترسی به دوره
                        <select name="<?= $name ?>[mode]" data-grant-mode>
                            <option value="none"<?= $mode === 'none' ? ' selected' : '' ?>>بدون دسترسی</option>
                            <option value="full"<?= $mode === 'full' ? ' selected' : '' ?>>کامل</option>
                            <option value="selected"<?= $mode === 'selected' ? ' selected' : '' ?>>انتخابی</option>
                        </select>
                    </label>
                    <div class="stack" data-grant-selection<?= $mode !== 'selected' ? ' hidden' : '' ?>>
                        <?php
                        $defaultVisibility = $policy['locked_visibility'] ?? 'show';
                        $defaultState = $defaultVisibility === 'hide' ? 'hidden' : 'locked';
                        ?>
                        <input type="hidden" name="<?= $name ?>[locked_visibility]" value="<?= e($defaultVisibility) ?>">
                        <?php foreach ($course['chapters'] as $chapter):
                            $chapterId = (int) $chapter['id'];
                            $inherited = in_array($chapterId, $policy['chapters'] ?? [], true);
                            $hasLegacyExceptions = $inherited && array_intersect(
                                array_column($chapter['lessons'], 'id'), $policy['excluded_lessons'] ?? []
                            );
                            $fullChapter = $inherited && !$hasLegacyExceptions;
                        ?>
                            <details class="chapter" data-grant-chapter>
                                <summary><?= e($chapter['title']) ?></summary>
                                <label class="check"><input type="checkbox" name="<?= $name ?>[chapters][<?= $chapterId ?>]" data-grant-chapter-all<?= checked($fullChapter) ?>> همهٔ قسمت‌های فعلی و آیندهٔ فصل</label>
                                <?php if ($hasLegacyExceptions): ?><p>این فصل قبلاً استثنا داشت. هنگام ذخیره، دسترسی قسمت‌های فعلی طبق انتخاب‌های زیر اعمال می‌شود.</p><?php endif; ?>
                                <?php foreach ($chapter['lessons'] as $lesson):
                                    $lessonId = (int) $lesson['id'];
                                    $canPlay = !in_array($lessonId, $policy['excluded_lessons'] ?? [], true) &&
                                        ($inherited || in_array($lessonId, $policy['lessons'] ?? [], true));
                                    $state = $canPlay ? 'play' : ($policy['lesson_states'][$lessonId] ?? $defaultState);
                                ?>
                                    <label class="grant-lesson">
                                        <span><?= e($lesson['title']) ?></span>
                                        <select name="<?= $name ?>[lesson_states][<?= $lessonId ?>]" data-grant-lesson<?= $fullChapter ? ' disabled' : '' ?>>
                                            <option value="play"<?= $state === 'play' ? ' selected' : '' ?>>اجازهٔ پخش</option>
                                            <option value="locked"<?= $state === 'locked' ? ' selected' : '' ?>>قفل برای بیننده</option>
                                            <option value="hidden"<?= $state === 'hidden' ? ' selected' : '' ?>>مخفی از بیننده</option>
                                        </select>
                                    </label>
                                <?php endforeach; ?>
                            </details>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>
            <input type="hidden" name="complete" value="1">
            <button>ذخیرهٔ لایسنس</button>
        </form>
    <?php endif; ?>
<?php elseif ($page === 'watch'): ?>
    <div class="heading watch-heading">
        <h1>پلیر وب</h1>
        <div class="watch-sync">
            <span class="visually-hidden" data-sync-status role="status"></span>
            <button type="button" class="secondary sync-button" data-sync-catalog>
                <span aria-hidden="true" data-sync-icon>↻</span> همگام‌سازی
            </button>
        </div>
    </div>
    <div class="watch-grid">
        <?php watchCatalog($watchCourses, $allowed, $playing, $activeCourseId, $id, $error); ?>
        <section id="lesson" class="card player">
            <?php if ($playing && $playing['kind'] !== 'link'): ?>
                <p class="eyebrow"><?= e($activeCourse['title'] ?? '') ?></p>
                <h2><?= e($playing['title']) ?></h2>
                <?php if ($playing['description']): ?><p><?= e($playing['description']) ?></p><?php endif; ?>
                <?php if ($playing['kind'] === 'text'): ?>
                    <article class="rich-text lesson-reading" dir="rtl" tabindex="0" aria-label="متن جلسه"><?= lessonText($playing['source']) ?></article>
                <?php elseif ($playing['kind'] === 'video'): ?>
                    <p class="notice">ناشر باید این ویدئو را برای پخش محافظت‌شده دوباره آپلود کند.</p>
                <?php else: ?>
                    <div class="video-frame" data-player>
                        <?php if ($playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?>
                            <video playsinline controlslist="nodownload nofullscreen noremoteplayback" disablepictureinpicture disableremoteplayback crossorigin="use-credentials" preload="metadata" data-hls-lesson="<?= (int) $playing['id'] ?>" hidden></video>
                        <?php else: ?>
                            <video playsinline controlslist="nodownload nofullscreen noremoteplayback" disablepictureinpicture disableremoteplayback preload="metadata" src="?page=media&amp;id=<?= (int) $playing['id'] ?>"></video>
                        <?php endif; ?>
                        <?php if (!empty($playingWatermark['texts'])): ?>
                            <span class="video-watermark" dir="auto" aria-hidden="true" hidden data-video-watermark
                                data-texts="<?= e(json_encode($playingWatermark['texts'], JSON_UNESCAPED_UNICODE)) ?>"
                                data-interval="<?= (int) $playingWatermark['interval_seconds'] ?>"
                                data-appearance="<?= e(json_encode($playingWatermark['appearance'])) ?>"></span>
                        <?php endif; ?>
                        <button class="player-center-play" type="button" aria-label="پخش" data-center-play disabled>▶</button>
                        <div class="player-controls">
                            <input type="range" min="0" max="1000" value="0" step="1" aria-label="موقعیت پخش" data-player-seek disabled>
                            <div class="player-controls-row">
                                <button type="button" data-player-play aria-label="پخش" disabled>▶</button>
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
                    <?php if ($playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?>
                        <p role="status" data-hls-message></p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php elseif ($id): ?>
                <h2>جلسه در دسترس نیست</h2><p>برای باز شدن این جلسه باید دسترسی آن در لایسنس شما فعال شود.</p>
            <?php elseif ($activeCourse): ?>
                <h2><?= e($activeCourse['title']) ?></h2><p><?= e($activeCourse['description']) ?></p>
            <?php else: ?>
                <div class="player-placeholder">
                    <img class="brand-icon" src="assets/videro-icon.svg" alt="" width="52" height="52">
                    <h2><?= $watchCourses ? 'جلسه‌ای انتخاب کنید' : 'دوره‌ات را فعال کن' ?></h2>
                    <p><?= $watchCourses ? 'فصل و جلسه را از فهرست دوره‌ها باز کنید.' : 'کلید لایسنس خود را وارد کنید.' ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($activeCourse['contact'])): $contact = $activeCourse['contact']; ?>
                <div class="publisher-contact">
                    <strong>پشتیبانی دوره</strong>
                    <?php if (filter_var($contact, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($contact, PHP_URL_SCHEME) ?? ''), ['https', 'http'], true)): ?>
                        <a href="<?= e($contact) ?>" target="_blank" rel="noopener noreferrer">صفحهٔ تماس</a>
                    <?php else: ?><bdi><?= e($contact) ?></bdi><?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
<?php elseif ($page === 'setup'): ?>
    <section class="card narrow"><h1>اتصال به پایگاه داده برقرار نشد</h1><p>سرویس MySQL، تنظیمات اتصال و نصب جدول‌ها را طبق README بررسی کنید.</p></section>
<?php else: ?>
    <section class="card narrow"><h1>صفحه یافت نشد</h1><a href="?page=home">بازگشت به خانه</a></section>
<?php endif; ?>
</main>
<?php if (!$playerOnly): ?>
    <footer class="shell footer"><bdi>ویدرو</bdi><a href="?page=watch">پلیر وب</a></footer>
<?php endif; ?>
</body>
</html>
