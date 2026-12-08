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

function copyContentId(string $type, string $label, int $id): void
{
    $input = $type . '-id-' . $id;
    $status = $type . '-copy-' . $id;
    ?>
    <div class="content-id">
        <label for="<?= e($input) ?>"><?= e($label) ?></label>
        <input id="<?= e($input) ?>" dir="ltr" readonly value="<?= $id ?>">
        <button type="button" class="plain" data-copy="<?= e($input) ?>" data-copy-status="<?= e($status) ?>">کپی شناسه</button>
        <span id="<?= e($status) ?>" class="muted" role="status"></span>
    </div>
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
    <title><?= e($titles[$page] ?? $titles['missing']) ?> | XPlayer</title>
    <link rel="icon" type="image/svg+xml" href="assets/xplayer-icon.svg">
    <link rel="stylesheet" href="style.css?v=<?= (int) filemtime(__DIR__ . '/style.css') ?>">
    <?php if (!empty($playing) && $playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?>
        <script defer src="assets/hls.min.js"></script>
    <?php endif; ?>
    <script defer src="ui.js?v=<?= (int) filemtime(__DIR__ . '/ui.js') ?>"></script>
</head>
<body>
<header class="top">
    <div class="shell nav">
        <a class="brand" href="<?= $playerHost ? '/' : '?page=home' ?>"><img class="brand-icon" src="assets/xplayer-icon.svg" alt="" width="42" height="42"><b dir="ltr">XPlayer</b></a>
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
        <h2 id="downloads-title">دریافت XPlayer</h2>
        <div class="app-downloads-list">
            <?php foreach (['web' => 'وب', 'android' => 'اندروید', 'windows' => 'ویندوز'] as $platform => $label): ?>
                <?php $download = $platform === 'web' ? 'https://app.xplayer.ir/' : appRelease($config, $platform)['download_url']; ?>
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
            <label>راه ارتباط با ناشر<input name="contact" maxlength="2000" placeholder="شماره، ایمیل یا آدرس صفحهٔ تماس"></label>
            <button>ایجاد دوره</button>
        </form>
    </details>
    <?php foreach ($courses as $course): ?>
        <article class="card">
            <h2><?= e($course['title']) ?></h2>
            <p><?= e($course['description']) ?></p>
            <?php copyContentId('course', 'شناسهٔ دوره', (int) $course['id']); ?>
            <details><summary>تنظیمات دوره</summary>
                <form method="post" class="stack">
                    <?php form('course', ['id' => $course['id']]); titleInput($course['title']); descriptionInput($course['description']); ?>
                    <label>راه ارتباط با ناشر<input name="contact" maxlength="2000" value="<?= e($course['contact']) ?>"></label>
                    <button>ذخیرهٔ دوره</button>
                </form>
                <?php deleteForm('course', (int) $course['id'], 'حذف دوره', 'دوره به همراه همهٔ فصل‌ها، جلسه‌ها و دسترسی‌های مربوط حذف شود؟'); ?>
            </details>
            <?php foreach ($course['chapters'] as $chapter): ?>
                <details class="chapter" id="chapter-<?= (int) $chapter['id'] ?>"<?= (int) $chapter['id'] === $openChapter ? ' open' : '' ?>>
                    <summary><?= e($chapter['title']) ?> <small><?= count($chapter['lessons']) ?> جلسه · شناسهٔ فصل <bdi><?= (int) $chapter['id'] ?></bdi></small></summary>
                    <?php copyContentId('chapter', 'شناسهٔ فصل', (int) $chapter['id']); ?>
                    <details><summary>ویرایش فصل</summary>
                        <form method="post" class="stack">
                            <?php form('chapter', ['id' => $chapter['id']]); titleInput($chapter['title']); positionInput((int) $chapter['position']); ?>
                            <button>ذخیرهٔ فصل</button>
                        </form>
                        <?php deleteForm('chapter', (int) $chapter['id'], 'حذف فصل', 'این فصل و همهٔ جلسه‌های آن حذف شوند؟'); ?>
                    </details>
                    <?php foreach ($chapter['lessons'] as $lesson): ?>
                        <details class="lesson" id="lesson-<?= (int) $lesson['id'] ?>"<?= (int) $lesson['id'] === $openLesson ? ' open' : '' ?>>
                            <summary><?= e($lesson['title']) ?> <small>شناسهٔ قسمت <bdi><?= (int) $lesson['id'] ?></bdi></small></summary>
                            <?php copyContentId('lesson', 'شناسهٔ قسمت', (int) $lesson['id']); ?>
                            <?php if ($lesson['is_hls']): ?>
                                <p role="status" data-hls-status="<?= (int) $lesson['id'] ?>"></p>
                            <?php endif; ?>
                            <form method="post" class="stack">
                                <?php form('lesson', ['id' => $lesson['id']]); titleInput($lesson['title']); descriptionInput($lesson['description']); positionInput((int) $lesson['position']); ?>
                                <?php if ($lesson['kind'] === 'text') textEditor($lesson['body'] ?? ''); ?>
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
                            <label>نوع محتوا<select name="kind"><option value="upload">آپلود MP4</option><option value="video">لینک مستقیم ویدئو</option><option value="link">لینک عادی</option><option value="text">متن قالب‌بندی‌شده</option></select></label>
                            <label data-file>فایل ویدئو<input type="file" name="video" accept="video/mp4,.mp4"></label>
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
        <p>فروشگاه می‌تواند شناسهٔ دوره‌ها، فصل‌ها و قسمت‌ها را بخواند و برای هر سفارش لایسنس صادر کند.</p>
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
    <?php if ($batchNotice): ?><p class="notice" role="status"><?= e($batchNotice) ?></p><?php endif; ?>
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
        <label>جست‌وجو<input name="q" value="<?= e($search) ?>" placeholder="نام، راه تماس یا شناسه"></label>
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
    <?php if ($licenses): ?>
        <details class="card">
            <summary>ویرایش دسته‌ای لایسنس‌های انتخاب‌شده</summary>
            <form method="post" id="license-batch-edit" class="batch-filters" data-batch-edit>
                <?php form('batch_edit'); ?>
                <label>وضعیت<select name="batch_enabled"><option value="">بدون تغییر</option><option value="1">فعال</option><option value="0">غیرفعال</option></select></label>
                <label>سقف وب<input name="web_device_limit" type="number" min="0" max="9" placeholder="بدون تغییر"></label>
                <label>سقف اندروید<input name="android_device_limit" type="number" min="0" max="9" placeholder="بدون تغییر"></label>
                <label>سقف ویندوز<input name="windows_device_limit" type="number" min="0" max="9" placeholder="بدون تغییر"></label>
                <label class="check"><input type="checkbox" data-batch-select-all> انتخاب نتیجه‌های فیلتر</label>
                <button>ذخیرهٔ تغییرات</button>
                <span data-batch-edit-status role="status"></span>
            </form>
        </details>
    <?php endif; ?>
    <?php foreach ($licenses as $item): ?>
        <article class="card license-card">
            <div><h2><?= e($item['label']) ?></h2>
                <?php if ($item['viewer_contact']): ?><p><?= e($item['viewer_contact']) ?></p><?php endif; ?>
                <div class="license-meta"><span class="badge<?= $item['enabled'] ? ' live' : '' ?>"><?= $item['enabled'] ? 'فعال' : 'غیرفعال' ?></span>
                    <?php if ($item['course_count'] > 1): ?><span class="badge">Full Package · <?= (int) $item['course_count'] ?> دوره</span><?php endif; ?>
                    <span>وب · <?= (int) $item['web_used'] ?> از <?= (int) $item['web_device_limit'] ?></span>
                    <span>اندروید · <?= (int) $item['android_used'] ?> از <?= (int) $item['android_device_limit'] ?></span>
                    <span>ویندوز · <?= (int) $item['windows_used'] ?> از <?= (int) $item['windows_device_limit'] ?></span>
                    <span>شناسه <code dir="ltr"><?= e($item['public_id']) ?></code></span>
                </div>
            </div>
            <div class="actions">
                <label class="check"><input type="checkbox" form="license-batch-edit" name="license_ids[]" value="<?= (int) $item['id'] ?>" data-batch-choice> انتخاب</label>
                <a href="?page=license&amp;id=<?= (int) $item['id'] ?>" class="button secondary">ویرایش</a>
                <form method="post" data-license-copy<?= !$item['copy_ready'] ? ' data-legacy' : '' ?>>
                    <?php form('copy_license', ['id' => $item['id']]); ?>
                    <button class="secondary">کپی کلید</button>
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
            <label>مشخصات یا راه تماس بیننده<input name="viewer_contact" maxlength="254" value="<?= e($license['viewer_contact'] ?? '') ?>"></label>
            <div class="batch-grid">
                <label>سقف وب<input type="number" name="web_device_limit" min="0" max="9" value="<?= (int) ($license['web_device_limit'] ?? 1) ?>" required></label>
                <label>سقف اندروید<input type="number" name="android_device_limit" min="0" max="9" value="<?= (int) ($license['android_device_limit'] ?? 1) ?>" required></label>
                <label>سقف ویندوز<input type="number" name="windows_device_limit" min="0" max="9" value="<?= (int) ($license['windows_device_limit'] ?? 1) ?>" required></label>
            </div>
            <p class="muted">۰ یعنی دسترسی در همان پلتفرم بسته است.</p>
            <label class="check"><input type="checkbox" name="enabled"<?= checked((bool) ($license['enabled'] ?? true)) ?>> لایسنس فعال است</label>
            <p class="muted">برای Full Package، چند دوره را به همین لایسنس اضافه کنید و دسترسی هرکدام را جدا تنظیم کنید.</p>
            <?php foreach ($courses as $course):
                $courseId = (int) $course['id'];
                $policy = $courseGrants[$courseId] ?? null;
                $mode = $policy['mode'] ?? 'full';
                $name = 'courses[' . $courseId . ']';
            ?>
                <fieldset class="grant stack">
                    <legend><?= e($course['title']) ?> <small>شناسه <?= $courseId ?></small></legend>
                    <label class="check"><input type="checkbox" name="<?= $name ?>[enabled]" data-grant-enabled<?= checked($policy !== null) ?>> افزودن این دوره به لایسنس</label>
                    <label>دسترسی به دوره
                        <select name="<?= $name ?>[mode]" data-grant-mode>
                            <option value="full"<?= $mode === 'full' ? ' selected' : '' ?>>کامل</option>
                            <option value="selected"<?= $mode === 'selected' ? ' selected' : '' ?>>انتخابی</option>
                        </select>
                    </label>
                    <div class="stack" data-grant-selection<?= $mode === 'full' ? ' hidden' : '' ?>>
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
                                <summary><?= e($chapter['title']) ?> <small>شناسهٔ فصل <bdi><?= $chapterId ?></bdi></small></summary>
                                <label class="check"><input type="checkbox" name="<?= $name ?>[chapters][<?= $chapterId ?>]" data-grant-chapter-all<?= checked($fullChapter) ?>> همهٔ قسمت‌های فعلی و آیندهٔ فصل</label>
                                <?php if ($hasLegacyExceptions): ?><p>این فصل قبلاً استثنا داشت. هنگام ذخیره، دسترسی قسمت‌های فعلی طبق انتخاب‌های زیر اعمال می‌شود.</p><?php endif; ?>
                                <?php foreach ($chapter['lessons'] as $lesson):
                                    $lessonId = (int) $lesson['id'];
                                    $canPlay = !in_array($lessonId, $policy['excluded_lessons'] ?? [], true) &&
                                        ($inherited || in_array($lessonId, $policy['lessons'] ?? [], true));
                                    $state = $canPlay ? 'play' : ($policy['lesson_states'][$lessonId] ?? $defaultState);
                                ?>
                                    <label class="grant-lesson">
                                        <span><?= e($lesson['title']) ?> <small class="muted">شناسهٔ قسمت <bdi><?= $lessonId ?></bdi></small></span>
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
                    <article class="rich-text lesson-reading"><?= lessonText($playing['source']) ?></article>
                <?php else: ?>
                    <div class="video-frame">
                        <?php if ($playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?>
                            <video controls playsinline crossorigin="use-credentials" preload="metadata" data-hls-lesson="<?= (int) $playing['id'] ?>" hidden></video>
                            <p role="status" data-hls-message></p>
                        <?php else: ?>
                            <video controls playsinline preload="metadata" src="?page=media&amp;id=<?= (int) $playing['id'] ?>"></video>
                        <?php endif; ?>
                        <?php if (!empty($playingWatermark['texts'])): ?>
                            <span class="video-watermark" dir="auto" aria-hidden="true" hidden data-video-watermark
                                data-texts="<?= e(json_encode($playingWatermark['texts'], JSON_UNESCAPED_UNICODE)) ?>"
                                data-interval="<?= (int) $playingWatermark['interval_seconds'] ?>"></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php elseif ($id): ?>
                <h2>جلسه در دسترس نیست</h2><p>برای باز شدن این جلسه باید دسترسی آن در لایسنس شما فعال شود.</p>
            <?php elseif ($activeCourse): ?>
                <h2><?= e($activeCourse['title']) ?></h2><p><?= e($activeCourse['description']) ?></p>
            <?php else: ?>
                <div class="player-placeholder">
                    <img class="brand-icon" src="assets/xplayer-icon.svg" alt="" width="52" height="52">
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
    <footer class="shell footer"><bdi>XPlayer</bdi><a href="?page=watch">پلیر وب</a></footer>
<?php endif; ?>
</body>
</html>
