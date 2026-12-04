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

$titles = [
    'home' => 'انتشار و تماشای دوره', 'login' => 'ورود ناشر', 'signup' => 'ثبت‌نام ناشر',
    'courses' => 'دوره‌ها', 'licenses' => 'لایسنس‌ها', 'license' => 'تنظیم دسترسی',
    'watch' => 'پلیر وب', 'setup' => 'راه‌اندازی', 'missing' => 'صفحه یافت نشد',
];
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titles[$page] ?? $titles['missing']) ?> | XPlayer</title>
    <link rel="stylesheet" href="style.css">
    <script defer src="ui.js"></script>
</head>
<body>
<header class="top">
    <div class="shell nav">
        <a class="brand" href="?page=home"><span class="mark" aria-hidden="true">▶</span><b dir="ltr">XPlayer</b></a>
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
            <form method="post" class="stack">
                <?php form($page); ?>
                <?php if ($page === 'signup'): ?><label>نام ناشر<input name="name" maxlength="120" autocomplete="organization" required></label><?php endif; ?>
                <label>ایمیل<input type="email" name="email" dir="ltr" autocomplete="username" required></label>
                <label>رمز عبور<input type="password" name="password" dir="ltr" autocomplete="<?= $page === 'signup' ? 'new-password' : 'current-password' ?>" <?= $page === 'signup' ? 'minlength="10"' : '' ?> required></label>
                <button><?= $page === 'signup' ? 'ساخت حساب' : 'ورود' ?></button>
                <?php if ($page === 'login' && $signup): ?><a href="?page=signup">ساخت حساب ناشر</a><?php endif; ?>
            </form>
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
            </details>
            <?php foreach ($course['chapters'] as $chapter): ?>
                <details class="chapter">
                    <summary><?= e($chapter['title']) ?> <small><?= count($chapter['lessons']) ?> جلسه</small></summary>
                    <details><summary>ویرایش فصل</summary>
                        <form method="post" class="stack">
                            <?php form('chapter', ['id' => $chapter['id']]); titleInput($chapter['title']); positionInput((int) $chapter['position']); ?>
                            <button>ذخیرهٔ فصل</button>
                        </form>
                    </details>
                    <?php foreach ($chapter['lessons'] as $lesson): ?>
                        <details class="lesson"><summary><?= e($lesson['title']) ?></summary>
                            <form method="post" class="stack">
                                <?php form('lesson', ['id' => $lesson['id']]); titleInput($lesson['title']); descriptionInput($lesson['description']); positionInput((int) $lesson['position']); ?>
                                <button>ذخیرهٔ جلسه</button>
                            </form>
                        </details>
                    <?php endforeach; ?>
                    <details><summary>افزودن جلسه</summary>
                        <form method="post" enctype="multipart/form-data" class="stack lesson-form">
                            <?php form('lesson', ['chapter' => $chapter['id']]); titleInput(); descriptionInput(); positionInput(); ?>
                            <label>نوع محتوا<select name="kind"><option value="upload">آپلود MP4</option><option value="video">لینک مستقیم ویدئو</option><option value="link">لینک عادی</option></select></label>
                            <label data-file>فایل ویدئو<input type="file" name="video" accept="video/mp4,.mp4"></label>
                            <label data-url>آدرس لینک<input type="url" name="source" dir="ltr" maxlength="2000"></label>
                            <button>ایجاد جلسه</button>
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
            <label>کلید جدید را الآن کپی کنید. این کلید فقط یک بار در پنل نمایش داده می‌شود.
                <input id="issued-key" dir="ltr" readonly value="<?= e($newKey) ?>">
            </label>
            <button type="button" data-copy="issued-key">کپی کلید</button>
            <span class="muted" role="status" id="copy-status"></span>
        </section>
    <?php endif; ?>
    <?php if (!$licenses): ?><p class="card">هنوز لایسنسی نساخته‌اید.</p><?php endif; ?>
    <?php foreach ($licenses as $item): ?>
        <article class="card row">
            <div><h2><?= e($item['label']) ?></h2>
                <?php if ($item['viewer_contact']): ?><p><?= e($item['viewer_contact']) ?></p><?php endif; ?>
                <p><?= (int) $item['used'] ?> از <?= (int) $item['device_limit'] ?> فعال‌سازی · <?= $item['enabled'] ? 'فعال' : 'غیرفعال' ?></p>
            </div>
            <a href="?page=license&amp;id=<?= (int) $item['id'] ?>" class="button secondary">ویرایش</a>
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
    <div class="heading"><h1>پلیر وب</h1></div>
    <?php if ($playing && $playing['kind'] !== 'link'): ?>
        <section class="card player">
            <h2><?= e($playing['title']) ?></h2>
            <video controls playsinline preload="metadata" src="?page=media&amp;id=<?= (int) $playing['id'] ?>"></video>
        </section>
    <?php elseif ($id): ?>
        <p class="notice">این جلسه برای مرورگر شما قابل پخش نیست.</p>
    <?php endif; ?>
    <div class="watch-grid">
        <section class="card activation">
            <h2>فعال‌سازی دوره</h2>
            <form method="post" class="stack">
                <?php form('activate'); ?>
                <label>کلید لایسنس<input name="key" dir="ltr" required maxlength="128" spellcheck="false" autocomplete="off"></label>
                <button>فعال‌سازی</button>
            </form>
        </section>
        <section>
            <?php if (!$watchCourses): ?><p class="card">دوره‌های فعال این مرورگر اینجا نمایش داده می‌شوند.</p><?php endif; ?>
            <?php foreach ($watchCourses as $course): ?>
                <article class="card">
                    <h2><?= e($course['title']) ?></h2>
                    <p><?= e($course['description']) ?></p>
                    <?php if ($course['contact']): ?>
                        <p class="muted">ارتباط با ناشر
                            <?php if (filter_var($course['contact'], FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($course['contact'], PHP_URL_SCHEME) ?? ''), ['https', 'http'], true)): ?>
                                <a href="<?= e($course['contact']) ?>" target="_blank" rel="noopener noreferrer">صفحهٔ تماس</a>
                            <?php else: ?><bdi><?= e($course['contact']) ?></bdi><?php endif; ?>
                        </p>
                    <?php endif; ?>
                    <?php foreach (query('SELECT * FROM chapters WHERE course_id=? ORDER BY position,id', [$course['id']]) as $chapter): ?>
                        <details class="chapter" open><summary><?= e($chapter['title']) ?></summary>
                            <?php foreach (query('SELECT id,title,description,kind FROM lessons WHERE chapter_id=? ORDER BY position,id', [$chapter['id']]) as $lesson): ?>
                                <div class="lesson row">
                                    <div><strong><?= e($lesson['title']) ?></strong><p><?= e($lesson['description']) ?></p></div>
                                    <?php if (isset($allowed[$lesson['id']])): ?>
                                        <?php if ($lesson['kind'] === 'link'): ?>
                                            <a href="?page=media&amp;id=<?= (int) $lesson['id'] ?>" target="_blank" rel="noopener noreferrer">باز کردن لینک</a>
                                        <?php else: ?>
                                            <a href="?page=watch&amp;id=<?= (int) $lesson['id'] ?>">پخش</a>
                                        <?php endif; ?>
                                    <?php else: ?><span class="locked">قفل‌شده</span><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </details>
                    <?php endforeach; ?>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
<?php elseif ($page === 'setup'): ?>
    <section class="card narrow"><h1>اتصال به پایگاه داده برقرار نشد</h1><p>سرویس MySQL، تنظیمات اتصال و نصب جدول‌ها را طبق README بررسی کنید.</p></section>
<?php else: ?>
    <section class="card narrow"><h1>صفحه یافت نشد</h1><a href="?page=home">بازگشت به خانه</a></section>
<?php endif; ?>
</main>
<footer class="shell footer"><bdi>XPlayer</bdi><a href="?page=watch">پلیر وب</a></footer>
</body>
</html>
