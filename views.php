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
                    <a href="?page=licenses"<?= in_array($page, ['licenses', 'license'], true) ? ' aria-current="page"' : '' ?>>لایسنس‌ها</a>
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
            <details><summary>تنظیمات دوره</summary>
                <form method="post" class="stack">
                    <?php form('course', ['id' => $course['id']]); titleInput($course['title']); descriptionInput($course['description']); ?>
                    <label>راه ارتباط با ناشر<input name="contact" maxlength="2000" value="<?= e($course['contact']) ?>"></label>
                    <button>ذخیرهٔ دوره</button>
                </form>
                <?php deleteForm('course', (int) $course['id'], 'حذف دوره', 'دوره به همراه همهٔ فصل‌ها، جلسه‌ها و دسترسی‌های مربوط حذف شود؟'); ?>
            </details>
            <?php foreach ($course['chapters'] as $chapter): ?>
                <details class="chapter">
                    <summary><?= e($chapter['title']) ?> <small><?= count($chapter['lessons']) ?> جلسه</small></summary>
                    <details><summary>ویرایش فصل</summary>
                        <form method="post" class="stack">
                            <?php form('chapter', ['id' => $chapter['id']]); titleInput($chapter['title']); positionInput((int) $chapter['position']); ?>
                            <button>ذخیرهٔ فصل</button>
                        </form>
                        <?php deleteForm('chapter', (int) $chapter['id'], 'حذف فصل', 'این فصل و همهٔ جلسه‌های آن حذف شوند؟'); ?>
                    </details>
                    <?php foreach ($chapter['lessons'] as $lesson): ?>
                        <details class="lesson"><summary><?= e($lesson['title']) ?></summary>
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
<?php elseif ($page === 'licenses'): ?>
    <div class="heading"><h1>لایسنس‌ها</h1><a href="?page=license" class="button">ساخت لایسنس</a></div>
    <?php if ($newKey): ?>
        <section class="notice stack">
            <label>کلید لایسنس ساخته شد.
                <input id="issued-key" dir="ltr" readonly value="<?= e($newKey) ?>">
            </label>
            <button type="button" data-copy="issued-key">کپی کلید</button>
            <span class="muted" role="status" id="copy-status"></span>
        </section>
    <?php endif; ?>
    <?php if (!$licenses): ?><p class="card">هنوز لایسنسی نساخته‌اید.</p><?php endif; ?>
    <?php foreach ($licenses as $item): ?>
        <article class="card license-card">
            <div><h2><?= e($item['label']) ?></h2>
                <?php if ($item['viewer_contact']): ?><p><?= e($item['viewer_contact']) ?></p><?php endif; ?>
                <div class="license-meta"><span class="badge<?= $item['enabled'] ? ' live' : '' ?>"><?= $item['enabled'] ? 'فعال' : 'غیرفعال' ?></span>
                    <span><?= (int) $item['used'] ?> از <?= (int) $item['device_limit'] ?> فعال‌سازی</span>
                    <span>شناسه <code dir="ltr"><?= e($item['public_id']) ?></code></span>
                </div>
            </div>
            <div class="actions">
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
            <label>سقف فعال‌سازی<input type="number" name="device_limit" min="1" max="9" value="<?= (int) ($license['device_limit'] ?? 1) ?>" required></label>
            <label class="check"><input type="checkbox" name="enabled"<?= checked((bool) ($license['enabled'] ?? true)) ?>> لایسنس فعال است</label>
            <p class="muted">دوره را به لایسنس اضافه کنید و دسترسی پخش را برای کل دوره، فصل یا جلسه‌های دلخواه انتخاب کنید.</p>
            <?php foreach ($courses as $course): $courseId = (int) $course['id']; ?>
                <fieldset class="grant">
                    <legend><?= e($course['title']) ?></legend>
                    <label class="check"><input type="checkbox" name="courses[<?= $courseId ?>]"<?= checked(isset($courseGrants[$courseId])) ?>> افزودن دوره به پلیر</label>
                    <label class="check"><input type="checkbox" name="full[<?= $courseId ?>]"<?= checked((bool) ($courseGrants[$courseId] ?? false)) ?>> همهٔ فصل‌ها و جلسه‌های این دوره</label>
                    <?php foreach ($course['chapters'] as $chapter): ?>
                        <details class="chapter" open>
                            <summary><?= e($chapter['title']) ?></summary>
                            <label class="check"><input type="checkbox" name="chapters[<?= (int) $chapter['id'] ?>]"<?= checked(in_array($chapter['id'], $chapterGrants)) ?>> همهٔ جلسه‌های این فصل</label>
                            <?php foreach ($chapter['lessons'] as $lesson): ?>
                                <label class="check inset"><input type="checkbox" name="lessons[<?= (int) $lesson['id'] ?>]"<?= checked(in_array($lesson['id'], $lessonGrants)) ?>> <?= e($lesson['title']) ?></label>
                            <?php endforeach; ?>
                        </details>
                    <?php endforeach; ?>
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
            <span class="sync-status" data-sync-status role="status"></span>
            <button type="button" class="secondary sync-button" data-sync-catalog>
                <span aria-hidden="true">↻</span> همگام‌سازی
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
                <?php elseif ($playing['kind'] === 'upload' && hlsAsset($playing['source'])): ?>
                    <video controls playsinline crossorigin="use-credentials" preload="metadata" data-hls-lesson="<?= (int) $playing['id'] ?>" hidden></video>
                    <p role="status" data-hls-message></p>
                <?php else: ?>
                    <video controls playsinline preload="metadata" src="?page=media&amp;id=<?= (int) $playing['id'] ?>"></video>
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
