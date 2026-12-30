<?php if (!defined('CRM_PAGES')) { http_response_code(404); exit; }

function crmAmount(int|string $amount): string
{
    return ((int) $amount < 0 ? '<span class="minus">−' : '<span>') . toman((int) $amount) . '</span>';
}

function crmPlan(array $wallet): string
{
    if (!empty($wallet['exempt'])) return '<span class="badge">حساب رایگان</span>';
    if (($wallet['plan_gb'] ?? null) === null) return '<span class="muted">بدون پلن</span>';
    $left = daysLeft((int) $wallet['plan_expires']);
    $trial = ($wallet['trial_started_at'] ?? null) !== null && onTrial($wallet) ? ' <span class="badge">شروع رایگان</span>' : '';
    return fa((int) $wallet['plan_gb']) . ' گیگ' . $trial . ' <span class="badge ' . (!planActive($wallet) || $left <= 7 ? 'warn' : 'live') . '">' .
        (planActive($wallet) ? fa($left) . ' روز مانده' : 'تمام شده') . '</span>';
}

function crmPager(int $number, bool $more, array $query): void
{
    if ($number < 2 && !$more) return;
    echo '<div class="actions crm-pager">';
    foreach ([[$number > 1, $number - 1, 'جدیدتر'], [$more, $number + 1, 'قدیمی‌تر']] as [$show, $target, $label]) {
        if ($show) echo '<a class="button secondary small" href="?', e(http_build_query($query + ['p' => $target])), '">', $label, '</a>';
    }
    echo '</div>';
}

function crmSource(): void
{
    ?>
    <fieldset class="crm-choice"><legend>این پول از کجا آمده؟</legend>
        <label class="check"><input type="radio" name="source" value="gift" checked> <span>هدیه یا تست <small class="muted">· درآمد حساب نمی‌شود</small></span></label>
        <label class="check"><input type="radio" name="source" value="cash"> <span>پولش را گرفته‌ام <small class="muted">· مثلاً کارت به کارت؛ درآمد حساب می‌شود</small></span></label>
    </fieldset>
    <?php
}

function crmMonthsTable(array $months): void
{
    $top = max(1, ...array_column($months, 'income'));
    ?>
    <div class="crm-scroll"><table class="crm-table">
        <thead><tr><th>ماه</th><th>دریافتی</th><th class="crm-bar-cell"><span class="visually-hidden">نسبت دریافتی</span></th><th>مصرف کیف پول‌ها</th><th>لایسنس</th></tr></thead>
        <tbody><?php foreach ($months as $month): ?>
            <tr><td><?= $month['name'] ?></td><td><b><?= crmAmount($month['income']) ?></b></td>
                <td class="crm-bar-cell"><span class="rank-bar"><i style="width: <?= max(0, round($month['income'] / $top * 100)) ?>%"></i></span></td>
                <td><?= crmAmount($month['used']) ?></td><td><?= fa($month['licenses']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php
}
$title = $user ? ($page === 'teacher' ? $data['teacher']['name'] : CRM_PAGES[$page]) : 'ورود';
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> | CRM ویدرو</title>
    <link rel="icon" type="image/png" href="<?= assetUrl('videro-favicon.png') ?>">
    <link rel="stylesheet" href="style.css?v=<?= (int) filemtime(__DIR__ . '/style.css') ?>">
    <script defer src="ui.js?v=<?= (int) filemtime(__DIR__ . '/ui.js') ?>"></script>
</head>
<body class="layout-<?= $user && $broken === null ? 'panel' : 'site' ?> page-crm">
<?php if ($broken !== null): ?>
    <main class="shell"><div class="card status-card"><h1>CRM باز نشد</h1><p>سایت نتوانست با دیتابیس کار کند یا آن را به‌روز کند. داده‌ای پاک نشده است. این کد را برای پشتیبانی فنی بفرستید: <bdi dir="ltr"><?= e($broken) ?></bdi></p></div></main>
<?php elseif (!$user): ?>
    <main class="crm-enter"><section class="card stack">
        <?= brandLogo() ?>
        <h1><?= $setup ? 'راه‌اندازی CRM' : 'ورود به CRM' ?></h1>
        <?php if ($error): ?><p role="alert" class="notice error"><?= e($error) ?></p><?php endif; ?>
        <?php if ($setup): ?>
            <p class="muted">نام کاربری و رمز خودتان را انتخاب کنید. کد راه‌اندازی در فایل <code dir="ltr">config.local.php</code> است و فقط یک بار کار می‌کند.</p>
            <form method="post" class="stack"><?php form('crm_setup'); ?>
                <label>کد راه‌اندازی<input name="code" dir="ltr" autocomplete="off" maxlength="200" required autofocus></label>
                <label>نام کاربری <small>(حروف انگلیسی)</small><input name="username" dir="ltr" autocomplete="username" maxlength="40" pattern="[A-Za-z0-9._\-]{3,40}" value="<?= e(is_string($_POST['username'] ?? null) ? $_POST['username'] : '') ?>" required></label>
                <label>رمز <small>(حداقل <?= fa(CRM_PASSWORD_MIN) ?> نویسه)</small><input type="password" name="new_password" dir="ltr" autocomplete="new-password" minlength="<?= CRM_PASSWORD_MIN ?>" maxlength="72" required></label>
                <label>تکرار رمز<input type="password" name="repeat_password" dir="ltr" autocomplete="new-password" minlength="<?= CRM_PASSWORD_MIN ?>" maxlength="72" required></label>
                <button class="accent block">ساخت کاربر و ورود</button>
            </form>
        <?php else: ?>
            <form method="post" class="stack"><?php form('crm_login'); ?>
                <label>نام کاربری<input name="username" dir="ltr" autocomplete="username" maxlength="40" value="<?= e(is_string($_POST['username'] ?? null) ? $_POST['username'] : '') ?>" required autofocus></label>
                <label>رمز<input type="password" name="password" dir="ltr" autocomplete="current-password" maxlength="200" required></label>
                <button class="accent block">ورود</button>
            </form>
        <?php endif; ?>
    </section></main>
<?php else: ?>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <a class="sidebar-brand" href="?page=overview"><?= brandLogo(true) ?></a>
        <nav class="sidebar-nav" aria-label="منوی CRM">
            <?php foreach ([['overview', 'grid', ['overview']], ['teachers', 'users', ['teachers', 'teacher']], ['tickets', 'chat', ['tickets', 'ticket']], ['contacts', 'call', ['contacts']], ['finance', 'wallet', ['finance']], ['security', 'shield', ['security']]] as [$target, $iconName, $active]): ?>
                <a href="?page=<?= $target ?>"<?= in_array($page, $active, true) ? ' aria-current="page"' : '' ?>><?= icon($iconName) ?><span><?= CRM_PAGES[$target] ?></span><?php if ($target === 'overview' && $purgeDue): ?><b class="crm-count" title="مهلت ویدئوها تمام شده"><?= fa(count($purgeDue)) ?></b><?php elseif (!empty($badges[$target])): ?><b class="crm-count" title="<?= $target === 'tickets' ? 'تیکت بدون جواب' : 'منتظر تماس' ?>"><?= fa($badges[$target]) ?></b><?php endif; ?></a>
            <?php endforeach; ?>
            <span class="sidebar-sep"></span>
            <a href="./?page=dashboard" target="_blank" rel="noopener"><?= icon('book') ?><span>پنل مدرس</span></a>
        </nav>
        <div class="sidebar-user">
            <span class="avatar" aria-hidden="true"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></span>
            <span class="sidebar-user-name"><bdi><?= e($user['username']) ?></bdi><small>مدیر سایت</small></span>
            <form method="post"><?php form('crm_logout'); ?><button class="icon-button" title="خروج" aria-label="خروج"><?= icon('logout', 18) ?></button></form>
        </div>
    </aside>
    <div class="app-main">
        <header class="mobile-bar">
            <a class="sidebar-brand" href="?page=overview"><?= brandLogo() ?></a>
            <button type="button" class="icon-button" aria-controls="sidebar" aria-expanded="false" data-sidebar-toggle aria-label="منو"><?= icon('menu') ?></button>
        </header>
        <main class="content">
        <?php if ($error): ?><p role="alert" class="notice error"><?= e($error) ?></p><?php endif; ?>
        <?php if ($notice !== ''): ?><p class="notice success" role="status"><?= e($notice) ?></p><?php endif; ?>

<?php if ($page === 'overview'): $totals = array_map('intval', $data['totals']); $kpi = $data['kpi']; ?>
    <div class="page-head"><div><h1>نمای کلی</h1><p>۳۰ روز اخیر، در مقایسه با ۳۰ روز قبلش.</p></div>
        <button type="button" class="accent" data-dialog-open="new-teacher"><?= icon('plus', 18) ?>مدرس جدید</button></div>
    <?php if ($purgeDue): ?><section class="card crm-purge" role="status">
        <h2><?= icon('alert', 20) ?>مهلت ویدئوهای <?= fa(count($purgeDue)) ?> مدرس تمام شده است</h2>
        <p class="muted">بیشتر از <?= fa(PLAN_KEEP_DAYS) ?> روز از پایان پلنشان گذشته و تمدید نکرده‌اند. دوره‌هایشان برای خریدارها بسته است. چیزی خودکار حذف نمی‌شود؛ برای حذف، مدرس را باز کنید.</p>
        <ul class="wallet-entries"><?php foreach ($purgeDue as $item): ?>
            <li><span><b><?= e($item['name']) ?></b><small><?= fa((int) $item['videos']) ?> ویدئو · <?= gigabytes((int) $item['bytes']) ?> · پلن <?= fa(intdiv(time() - (int) $item['plan_expires'], 86400)) ?> روز پیش تمام شد</small></span><a class="button secondary small" href="?page=teacher&amp;id=<?= (int) $item['id'] ?>#videos">بررسی و حذف</a></li>
        <?php endforeach; ?></ul>
    </section><?php endif; ?>
    <div class="kpi-grid">
        <?php foreach ([
            ['income', 'activations', 'wallet', 'دریافتی', toman($kpi['income']['now']), 'از اول تا امروز ' . toman($totals['income'])],
            ['used', 'seconds', 'trend', 'مصرف کیف پول‌ها', toman($kpi['used']['now']), 'لایسنس، دستگاه و پلن'],
            ['licenses', 'licenses', 'key', 'لایسنس جدید', fa($kpi['licenses']['now']), 'روی هم ' . fa($totals['licenses']) . ' لایسنس'],
            ['activations', 'plays', 'monitor', 'دستگاه فعال‌شده', fa($kpi['activations']['now']), 'روی همهٔ پلتفرم‌ها'],
        ] as [$metric, $color, $iconName, $label, $value, $note]): ?>
            <article class="kpi kpi-<?= $color ?>">
                <div class="kpi-top"><span class="kpi-icon"><?= icon($iconName, 19) ?></span><span class="kpi-label"><?= $label ?></span><?= delta($kpi[$metric]['now'], $kpi[$metric]['before']) ?></div>
                <b class="kpi-value<?= in_array($metric, ['income', 'used'], true) ? ' crm-money' : '' ?>"><?= $value ?></b><small class="kpi-note"><?= $note ?></small>
                <?= sparkline(array_map(fn ($point) => max(0, $point), $data['trend'][$metric])) ?>
            </article>
        <?php endforeach; ?>
    </div>
    <div class="dash-row">
        <section class="card trend-card" data-trend='<?= e(json_encode($data['trend'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>'>
            <div class="trend-head"><h2>روند ۳۰ روز اخیر</h2>
                <div class="trend-tabs" role="tablist">
                    <?php foreach (['income' => 'دریافتی', 'used' => 'مصرف', 'licenses' => 'لایسنس', 'activations' => 'دستگاه'] as $metric => $label): ?>
                        <button type="button" role="tab" aria-selected="<?= $metric === 'income' ? 'true' : 'false' ?>" data-trend-tab="<?= $metric ?>"><?= $label ?></button>
                    <?php endforeach; ?>
                </div></div>
            <div class="trend-total"><b data-trend-total>۰</b><span data-trend-unit></span></div>
            <div class="trend-chart"><div class="trend-grid" data-trend-grid></div><div class="trend-bars" data-trend-bars></div><div class="trend-tip" data-trend-tip hidden></div></div>
            <div class="trend-axis" data-trend-axis></div>
        </section>
        <section class="card"><h2>وضعیت امروز</h2>
            <dl class="crm-facts">
                <div><dt>مدرس‌ها</dt><dd><a href="?page=teachers"><?= fa($totals['teachers']) ?></a><?php if ($totals['new_teachers']): ?> <small><?= fa($totals['new_teachers']) ?> تازه</small><?php endif; ?></dd></div>
                <div><dt>مدرس فعال <small>در ۳۰ روز اخیر لایسنس ساخته</small></dt><dd><?= fa($totals['working']) ?></dd></div>
                <div><dt>پلن فعال</dt><dd><a href="?page=teachers&amp;filter=plan"><?= fa($totals['plans']) ?></a></dd></div>
                <div><dt>موجودی کیف پول مدرس‌ها</dt><dd><?= toman($totals['credit']) ?></dd></div>
                <div><dt>بدهی مدرس‌ها</dt><dd><a href="?page=teachers&amp;filter=debt"><?= toman($totals['debt']) ?></a></dd></div>
                <div><dt>اعتبار هدیه‌ای که داده‌اید</dt><dd><?= crmAmount($totals['gifts']) ?></dd></div>
                <div><dt>لایسنس رایگانِ مصرف‌نشده</dt><dd><?= fa($totals['free_licenses']) ?></dd></div>
                <div><dt>حجم ویدئوها <small>پلن‌های فعال روی هم <?= fa($totals['plan_gb']) ?> گیگابایت</small></dt><dd><?= gigabytes($totals['bytes']) ?></dd></div>
            </dl>
        </section>
    </div>
    <div class="dash-row crm-even">
        <section class="card"><h2>نیاز به پیگیری</h2>
            <?php if (!$data['debtors'] && !$data['expiring'] && !$data['failed']): ?><div class="empty"><?= icon('shield', 26) ?><p>فعلاً چیزی نیست.</p></div><?php else: ?>
                <ul class="wallet-entries">
                    <?php foreach ($data['expiring'] as $item): ?><li><span><a href="?page=teacher&amp;id=<?= (int) $item['id'] ?>"><?= e($item['name']) ?></a><small>پلن <?= fa((int) $item['plan_gb']) ?> گیگابایت</small></span><span class="badge warn"><?= $item['plan_expires'] > time() ? fa(daysLeft((int) $item['plan_expires'])) . ' روز مانده' : 'تمام شده' ?></span></li><?php endforeach; ?>
                    <?php foreach ($data['debtors'] as $item): ?><li><span><a href="?page=teacher&amp;id=<?= (int) $item['id'] ?>"><?= e($item['name']) ?></a><small>کیف پول منفی</small></span><b><?= crmAmount($item['balance']) ?></b></li><?php endforeach; ?>
                    <?php foreach ($data['failed'] as $item): ?><li><span><a href="?page=teacher&amp;id=<?= (int) $item['id'] ?>"><?= e($item['name']) ?></a><small>آماده‌سازی ویدئوی «<?= e($item['title']) ?>» ناموفق بود</small></span><span class="badge warn">ویدئو</span></li><?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="card"><div class="card-head"><h2>آخرین دریافتی‌ها</h2><a href="?page=finance">همه</a></div>
            <?php if (!$data['recent']): ?><div class="empty"><?= icon('wallet', 26) ?><p>اولین پرداخت مدرس‌ها اینجا نشان داده می‌شود.</p></div><?php else: ?>
                <ul class="wallet-entries"><?php foreach ($data['recent'] as $item): ?>
                    <li><span><a href="?page=teacher&amp;id=<?= (int) $item['publisher_id'] ?>"><?= e($item['name']) ?></a><small><?= crmTime($item['at']) ?> · <?= $item['via'] === 'gateway' ? 'زرین‌پال' : 'پرداخت مستقیم' ?></small></span><b><?= crmAmount($item['amount']) ?></b></li>
                <?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
    </div>
    <section class="card"><h2>ماه به ماه</h2><?php crmMonthsTable($data['months']); ?></section>
    <section class="card"><h2>شروع رایگان</h2><?php $trial = $data['trial']; ?>
        <div class="row crm-setting"><div><b><?= $trial['on'] ? 'روشن است' : 'خاموش است' ?></b><p class="muted">هر مدرس تازه یک بار <?= fa(TRIAL_GB) ?> گیگابایت فضا و <?= fa(TRIAL_LICENSES) ?> لایسنس برای <?= fa(TRIAL_DAYS) ?> روز می‌گیرد. تا امروز <?= fa((int) $trial['started']) ?> مدرس فعالش کرده‌اند؛ <?= fa((int) $trial['running']) ?> نفر هنوز در آن هستند و <?= fa((int) $trial['bought']) ?> نفر پلن خریده‌اند. <a href="?page=teachers&amp;filter=trial">دیدن مدرس‌ها</a></p></div>
            <form method="post"><?php form('site_free_start', ['on' => $trial['on'] ? '0' : '1']); ?><button class="secondary"><?= $trial['on'] ? 'خاموش شود' : 'روشن شود' ?></button></form></div></section>

<?php elseif (in_array($page, ['tickets', 'ticket', 'contacts'], true)): ?>
    <?php require __DIR__ . '/crm-tickets-view.php'; ?>

<?php elseif ($page === 'teachers'): ?>
    <div class="page-head"><div><h1>مدرس‌ها</h1><p><?= fa($data['count']) ?> مدرس</p></div>
        <button type="button" class="accent" data-dialog-open="new-teacher"><?= icon('plus', 18) ?>مدرس جدید</button></div>
    <form method="get" class="crm-search"><input type="hidden" name="page" value="teachers"><input type="hidden" name="filter" value="<?= e($data['filter']) ?>">
        <label class="search-field"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($data['search']) ?>" maxlength="100" placeholder="نام یا شمارهٔ همراه" aria-label="جست‌وجوی مدرس"></label><button class="secondary">جست‌وجو</button></form>
    <nav class="crm-filters" aria-label="فیلتر مدرس‌ها"><?php foreach (CRM_FILTERS as $value => $label): ?>
        <a href="?<?= e(http_build_query(['page' => 'teachers', 'filter' => $value, 'q' => $data['search']])) ?>"<?= $value === $data['filter'] ? ' aria-current="true"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?></nav>
    <?php if (!$data['rows']): ?><div class="card empty big"><?= icon('users', 36) ?><h2>مدرسی پیدا نشد</h2><p>جست‌وجو یا فیلتر را عوض کنید، یا مدرس تازه بسازید.</p></div>
    <?php else: ?><div class="table-card crm-scroll"><table class="crm-table">
        <thead><tr><th>مدرس</th><th>کیف پول</th><th>پلن فضا</th><th>حجم ویدئوها</th><th>لایسنس</th><th>آخرین ورود</th></tr></thead>
        <tbody><?php foreach ($data['rows'] as $item): ?>
            <tr><td><a href="?page=teacher&amp;id=<?= (int) $item['id'] ?>"><b><?= e($item['name']) ?></b></a><?php if ($item['blocked']): ?> <span class="badge warn">غیرفعال</span><?php endif; ?><small><?= fa($item['mobile']) ?></small></td>
                <td><?= crmAmount((int) $item['balance']) ?></td><td><?= crmPlan($item) ?></td><td><?= gigabytes((int) $item['bytes']) ?></td>
                <td><?= fa((int) $item['licenses']) ?><?php if ($item['free_licenses'] > 0): ?><small><?= fa((int) $item['free_licenses']) ?> رایگان مانده</small><?php endif; ?></td><td><?= crmTime($item['last_login'], false) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
        <?php crmPager($data['number'], $data['more'], ['page' => 'teachers', 'filter' => $data['filter'], 'q' => $data['search']]); ?>
    <?php endif; ?>

<?php elseif ($page === 'teacher'): $teacher = $data['teacher']; $wallet = $data['wallet']; $id = (int) $teacher['id']; $stats = array_map('intval', $data['stats']); $active = planActive($wallet); ?>
    <p><a href="?page=teachers">مدرس‌ها</a></p>
    <div class="page-head"><div><h1><?= e($teacher['name']) ?><?php if ($teacher['blocked']): ?> <span class="badge warn">غیرفعال</span><?php endif; ?></h1>
        <p><?= fa($teacher['mobile']) ?><?php if ($teacher['created_at']): ?> · عضو از <?= crmTime($teacher['created_at'], false) ?><?php endif; ?> · <?= $data['terms'] ? 'قوانین را در ' . crmTime($data['terms'], false) . ' قبول کرده' : 'هنوز قوانین را قبول نکرده' ?></p></div>
        <button type="button" class="secondary" data-dialog-open="profile"><?= icon('edit', 18) ?>نام و شماره</button></div>
    <?php if ($wallet['exempt']): ?><div class="notice"><b><?= icon('gift', 16) ?>این حساب رایگان است</b><p>چیزی از کیف پولش کم نمی‌شود. برای عادی کردنش اول پلن بدهید و کیف پول را شارژ کنید، بعد از پایین صفحه «عادی شود» را بزنید.</p></div>
    <?php elseif ($stats['shop'] && (!$active || ($wallet['balance'] < LICENSE_FEE && !$wallet['free_licenses']))): ?><p class="notice error">این مدرس فروشگاه وصل‌شده دارد و موجودی یا پلنش کافی نیست؛ سفارش‌های تازهٔ فروشگاهش لایسنس نمی‌گیرند.</p><?php endif; ?>
    <div class="account-row">
        <div class="card account-card<?= $wallet['balance'] < 0 ? ' alarm' : '' ?>"><span class="account-label"><?= icon('wallet', 18) ?><?= $wallet['balance'] < 0 ? 'بدهی کیف پول' : 'کیف پول' ?></span><b><?= toman((int) $wallet['balance']) ?></b><small>دریافتی از این مدرس <?= toman($stats['income']) ?> · هدیه <?= crmAmount($stats['gifts']) ?></small></div>
        <div class="card account-card"><span class="account-label"><?= icon('folder', 18) ?>پلن فضا</span><b><?= $wallet['plan_gb'] === null ? 'بدون پلن' : fa((int) $wallet['plan_gb']) . ' گیگابایت' ?></b>
            <?php if ($wallet['plan_gb'] !== null) storageBar(array_sum($data['used']), (int) $wallet['plan_gb']); ?>
            <small><?= gigabytes(array_sum($data['used'])) ?> مصرف شده<?php if ($wallet['plan_gb'] !== null): ?> · <?= $active ? fa(daysLeft((int) $wallet['plan_expires'])) . ' روز مانده، تا ' : 'تمام‌شده در ' ?><?= crmTime($wallet['plan_expires'], false) ?><?php endif; ?></small></div>
        <div class="card account-card"><span class="account-label"><?= icon('key', 18) ?>لایسنس‌ها</span><b><?= fa($stats['licenses']) ?></b><small><?= fa($stats['new_licenses']) ?> در ۳۰ روز اخیر · <?= fa($stats['devices']) ?> دستگاه · <?= fa((int) $wallet['free_licenses']) ?> رایگان مانده</small></div>
    </div>
    <?php if (!$wallet['exempt'] && $wallet['plan_gb'] !== null && !$active && ($data['purge'] || $data['used']['videos'] > 0)): ?><section class="card crm-purge" id="videos">
        <?php if ($purge = $data['purge']): ?>
            <h2><?= icon('alert', 20) ?>مهلت ویدئوهای این مدرس تمام شده است</h2>
            <p>پلنش <?= fa(intdiv(time() - (int) $wallet['plan_expires'], 86400)) ?> روز پیش تمام شده و <?= fa((int) $purge['videos']) ?> ویدئو (<?= gigabytes((int) $purge['bytes']) ?>) روی سرور دارد. اگر هنوز می‌خواهد بماند، پلنش را تمدید کند یا از پایین به او پلن بدهید.</p>
            <div class="actions"><button type="button" class="danger" data-dialog-open="purge"><?= icon('trash', 18) ?>حذف ویدئوها</button></div>
            <dialog class="modal" id="purge-dialog"><form method="post" class="stack"><?php form('teacher_purge', ['id' => $id]); ?>
                <div class="modal-head"><h2>حذف ویدئوهای <?= e($teacher['name']) ?></h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
                <p><b><?= fa((int) $purge['videos']) ?> ویدئو (<?= gigabytes((int) $purge['bytes']) ?>) برای همیشه حذف می‌شود و برنمی‌گردد.</b></p>
                <p>خریدارهای این مدرس (<?= fa($stats['licenses']) ?> لایسنس) دیگر ویدئوها را نمی‌بینند. نام دوره‌ها، فصل‌ها، متن‌ها، آزمون‌ها و لایسنس‌ها می‌مانند تا اگر مدرس برگشت، فقط ویدئوها را دوباره آپلود کند. سؤال و جواب‌های زیر همین ویدئوها هم حذف می‌شوند.</p>
                <label>برای تأیید بنویسید: حذف<input name="confirm" autocomplete="off" maxlength="20" pattern="\s*حذف\s*" required></label>
                <div class="modal-actions"><button type="button" class="secondary" data-dialog-close>انصراف</button><button class="danger"><?= icon('trash', 18) ?>حذف برای همیشه</button></div></form></dialog>
        <?php else: ?>
            <h2>پلن این مدرس تمام شده است</h2>
            <p><?= planClosesCourses($wallet) ? 'دوره‌هایش الان برای خریدارها بسته است.' : 'اگر تمدید نکند، از فردا دوره‌هایش برای خریدارها بسته می‌شود.' ?> ویدئوهایش تا <?= crmTime(planKeepUntil($wallet), false) ?> نگه داشته می‌شوند. اگر تا آن روز تمدید نکند، در «نمای کلی» به شما اعلام می‌شود تا خودتان دربارهٔ حذف تصمیم بگیرید.</p>
        <?php endif; ?>
    </section><?php endif; ?>
    <div class="crm-forms">
        <section class="card stack"><h2>شارژ کیف پول</h2>
            <form method="post" class="stack" data-confirm="موجودی کیف پول این مدرس عوض شود؟"><?php form('teacher_charge', ['id' => $id]); ?>
                <label>مبلغ (تومان)<input name="amount" inputmode="numeric" autocomplete="off" maxlength="20" dir="ltr" required data-wallet-amount></label>
                <label>کار<select name="direction"><option value="plus">به کیف پول اضافه شود</option><option value="minus">از کیف پول کم شود</option></select></label>
                <?php crmSource(); ?>
                <label>توضیح <small>(اختیاری؛ مدرس در گردش حسابش می‌بیند)</small><input name="note" maxlength="120"></label>
                <button class="accent">ثبت</button></form>
        </section>
        <section class="card stack"><h2>دادن پلن فضا</h2>
            <form method="post" class="stack"><?php form('teacher_plan', ['id' => $id]); ?>
                <div class="crm-pair"><label>حجم (گیگابایت)<input name="gb" type="number" min="1" max="60000" value="<?= (int) ($wallet['plan_gb'] ?? 50) ?>" required></label>
                    <label>مدت (ماه)<input name="months" type="number" min="1" max="36" value="3" required></label></div>
                <p class="muted small-text">هزینه‌ای از کیف پول کم نمی‌شود. <?= $active ? 'اگر حجم همین ' . fa((int) $wallet['plan_gb']) . ' گیگابایت باشد، مدت به زمان فعلی اضافه می‌شود؛ حجم دیگر، از همین امروز جای پلن فعلی را می‌گیرد.' : 'از همین امروز شروع می‌شود.' ?></p>
                <button class="accent">فعال کردن پلن</button></form>
            <?php if ($active): ?><form method="post" data-confirm="پلن این مدرس همین حالا تمام شود؟ آپلود و ساخت لایسنس همین الان و دوره‌ها از فردا برای خریدارها بسته می‌شود."><?php form('teacher_plan_end', ['id' => $id]); ?><button class="danger small">پایان دادن به پلن</button></form><?php endif; ?>
        </section>
        <section class="card stack"><h2>لایسنس رایگان</h2>
            <form method="post" class="stack"><?php form('teacher_free_licenses', ['id' => $id]); ?>
                <label>چند لایسنس رایگان داشته باشد؟<input name="free_licenses" type="number" min="0" max="1000000" value="<?= (int) $wallet['free_licenses'] ?>" required></label>
                <p class="muted small-text">ساخت هر لایسنس، با هر تعداد دوره، یکی از این‌ها کم می‌کند و چیزی از کیف پول برنمی‌دارد. دستگاهِ بیشتر از <?= fa(LICENSE_DEVICES) ?> تا و دوره‌ای که بعداً اضافه شود، هزینهٔ خودش را دارد.</p>
                <button class="accent">ذخیره</button></form>
        </section>
        <section class="card stack"><h2>یادداشت شما</h2>
            <form method="post" class="stack"><?php form('teacher_note', ['id' => $id]); ?>
                <label>فقط در CRM دیده می‌شود<textarea name="crm_note" rows="5" maxlength="2000"><?= e($teacher['crm_note']) ?></textarea></label>
                <button class="secondary">ذخیرهٔ یادداشت</button></form>
        </section>
    </div>
    <section class="card"><h2>گردش کیف پول</h2><p class="muted">مصرف این مدرس تا امروز: <?= toman($stats['used']) ?></p>
        <?php if (!$data['entries']): ?><p class="muted">هنوز تراکنشی ندارد.</p><?php else: ?><div class="crm-scroll"><table class="crm-table">
            <thead><tr><th>شرح</th><th>مبلغ</th><th>مانده</th><th>زمان</th></tr></thead>
            <tbody><?php foreach ($data['entries'] as $entry): ?><tr><td class="crm-wrap"><?= e($entry['note']) ?></td><td><b class="<?= $entry['amount'] > 0 ? 'plus' : '' ?>"><?= (int) $entry['amount'] === 0 ? 'رایگان' : crmAmount($entry['amount']) ?></b></td><td><?= crmAmount($entry['balance_after']) ?></td><td><?= crmTime($entry['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div>
            <?php crmPager($data['number'], $data['more'], ['page' => 'teacher', 'id' => $id]); ?><?php endif; ?>
    </section>
    <div class="dash-row crm-even crm-gap">
        <section class="card"><h2>دوره‌ها</h2><?php if (!$data['courses']): ?><p class="muted">هنوز دوره‌ای ندارد.</p><?php else: ?><ul class="wallet-entries"><?php foreach ($data['courses'] as $course): ?>
            <li><span><?= e($course['title']) ?><small><?= fa((int) $course['lessons']) ?> قسمت · <?= fa((int) $course['licenses']) ?> لایسنس</small></span><b><?= gigabytes((int) $course['bytes']) ?></b></li><?php endforeach; ?></ul><?php endif; ?></section>
        <section class="card"><h2>پرداخت‌های درگاه</h2><?php if (!$data['payments']): ?><p class="muted">هنوز پرداختی ندارد.</p><?php else: ?><ul class="wallet-entries"><?php foreach ($data['payments'] as $payment): ?>
            <li><span><?= toman((int) $payment['amount']) ?><small><?= crmTime($payment['paid_at'] ?? $payment['created_at']) ?><?php if ($payment['ref_id']): ?> · پیگیری <?= fa($payment['ref_id']) ?><?php endif; ?></small></span><span class="badge <?= ['paid' => 'live', 'failed' => 'warn', 'pending' => ''][$payment['status']] ?>"><?= ['paid' => 'پرداخت شد', 'failed' => 'ناموفق', 'pending' => 'نیمه‌کاره'][$payment['status']] ?></span></li><?php endforeach; ?></ul><?php endif; ?></section>
        <section class="card"><h2>ورودهای اخیر به پنل</h2><?php if (!$data['logins']): ?><p class="muted">هنوز وارد نشده است.</p><?php else: ?><ul class="wallet-entries"><?php foreach ($data['logins'] as $login): ?>
            <li><span><?= e(agentName($login['user_agent'])) ?><small dir="ltr"><?= e($login['ip']) ?></small></span><span><?= crmTime($login['at']) ?></span></li><?php endforeach; ?></ul><?php endif; ?></section>
        <section class="card"><h2>کارهای شما روی این حساب</h2><?php if (!$data['log']): ?><p class="muted">هنوز کاری ثبت نشده است.</p><?php else: ?><ul class="wallet-entries"><?php foreach ($data['log'] as $item): ?>
            <li><span><?= e($item['note']) ?><small><?= crmTime($item['created_at']) ?></small></span></li><?php endforeach; ?></ul><?php endif; ?></section>
    </div>
    <section class="card stack"><h2>شروع رایگان و تخفیف اکسل</h2>
        <div class="row crm-setting"><div><b>شروع رایگان</b><p class="muted"><?= $wallet['trial_started_at'] === null ? 'استفاده نکرده است.' : 'در ' . crmTime($wallet['trial_started_at'], false) . ' فعال کرده' . (onTrial($wallet) ? ($active ? ' و تا ' . crmTime($wallet['plan_expires'], false) . ' ادامه دارد.' : ' و در ' . crmTime($wallet['plan_expires'], false) . ' تمام شده است.') : ' و بعد از آن پلن دیگری گرفته است.') ?></p></div></div>
        <div class="row crm-setting"><div><b>تخفیف <?= fa(BATCH_SALE_PERCENT) ?>٪ صدور با اکسل</b><p class="muted"><?php $started = $wallet['batch_sale_started']; ?><?= $started === null ? 'هنوز استفاده نکرده؛ ۲۴ ساعتش از اولین صدور شروع می‌شود.' : (batchSaleOpen($wallet) ? 'باز است تا ' . crmTime((int) $started + BATCH_SALE_SECONDS) . '.' : 'در ' . crmTime((int) $started + BATCH_SALE_SECONDS) . ' بسته شد.') ?><?php if ($data['batches']['licenses']): ?> با تخفیف <?= fa($data['batches']['licenses']) ?> لایسنس صادر کرده و <?= toman($data['batches']['discount']) ?> کمتر داده است.<?php endif; ?></p></div>
            <?php if ($started !== null): ?><form method="post" data-confirm="تخفیف ۲۴ ساعته یک بار دیگر برای این مدرس باز شود؟"><?php form('teacher_batch_sale', ['id' => $id]); ?><button class="secondary">باز کردن دوباره</button></form><?php endif; ?></div>
    </section>
    <section class="card stack"><h2>نوع حساب</h2>
        <div class="row crm-setting"><div><b><?= $wallet['exempt'] ? 'حساب رایگان' : 'حساب عادی' ?></b><p class="muted"><?= $wallet['exempt'] ? 'برای آپلود و لایسنس هزینه‌ای نمی‌دهد.' : 'مثل همهٔ مدرس‌ها، هزینه‌ها از کیف پولش کم می‌شود.' ?></p></div>
            <form method="post" data-confirm="<?= $wallet['exempt'] ? ($active ? '' : 'این مدرس هنوز پلن فعال ندارد. ') . 'بعد از این، بدون پلن و موجودی کافی نمی‌تواند لایسنس بسازد؛ حتی از فروشگاه.' . (!$active && $wallet['plan_expires'] !== null ? ' چون پلنش تمام شده، دوره‌هایش هم برای خریدارها بسته می‌شود.' : '') . ' عادی شود؟' : 'این حساب رایگان شود و دیگر هزینه‌ای ندهد؟' ?>"><?php form('teacher_exempt', ['id' => $id, 'exempt' => $wallet['exempt'] ? '0' : '1']); ?><button class="secondary"><?= $wallet['exempt'] ? 'عادی شود' : 'رایگان شود' ?></button></form></div>
        <div class="row crm-setting"><div><b><?= $teacher['blocked'] ? 'پنل بسته است' : 'پنل باز است' ?></b><p class="muted">بستن حساب، ورود مدرس و صدور لایسنس از فروشگاهش را قطع می‌کند. خریدارهای قبلی تا وقتی پلنش فعال است تماشا می‌کنند.</p></div>
            <form method="post" data-confirm="<?= $teacher['blocked'] ? 'پنل این مدرس دوباره باز شود؟' : 'پنل این مدرس بسته شود؟' ?>"><?php form('teacher_blocked', ['id' => $id, 'blocked' => $teacher['blocked'] ? '0' : '1']); ?><button class="<?= $teacher['blocked'] ? 'secondary' : 'danger' ?>"><?= $teacher['blocked'] ? 'باز کردن پنل' : 'بستن پنل' ?></button></form></div>
    </section>
    <dialog class="modal" id="profile-dialog"><form method="post" class="stack"><?php form('teacher_profile', ['id' => $id]); ?>
        <div class="modal-head"><h2>نام و شماره</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
        <label>نام مدرس یا آموزشگاه<input name="name" maxlength="120" value="<?= e($teacher['name']) ?>" required></label>
        <label>شمارهٔ همراه<input type="tel" name="mobile" dir="ltr" maxlength="32" value="<?= e($teacher['mobile']) ?>" required><small>کد ورود به همین شماره پیامک می‌شود. با عوض کردنش، مدرس از پنل خارج می‌شود.</small></label>
        <div class="modal-actions"><button class="accent">ذخیره</button></div></form></dialog>

<?php elseif ($page === 'finance'): $names = ['paid' => 'پرداخت‌شده در درگاه', 'direct' => 'پرداخت مستقیم', 'gift' => 'هدیه‌ها', 'pending' => 'نیمه‌کاره', 'failed' => 'ناموفق']; ?>
    <div class="page-head"><div><h1>مالی</h1><p>دریافتی یعنی پولی که واقعاً رسیده: درگاه و پرداخت مستقیم، بدون هدیه‌ها.</p></div><a class="button secondary" href="?page=finance&amp;export=1">خروجی اکسل</a></div>
    <div class="dash-row"><section class="card"><h2>ماه به ماه</h2><?php crmMonthsTable($data['months']); ?></section>
        <section class="card"><h2>مصرف کیف پول‌ها از چه بوده؟</h2><dl class="crm-facts">
            <?php foreach (['license' => 'ساخت لایسنس', 'grant' => 'افزودن دورهٔ گروهی', 'device' => 'دستگاه اضافه', 'plan' => 'پلن فضا', 'plan_credit' => 'برگشت پلن'] as $kind => $label): ?><div><dt><?= $label ?></dt><dd><?= crmAmount((int) ($data['kinds'][$kind] ?? 0)) ?></dd></div><?php endforeach; ?>
        </dl><p class="muted small-text">اعتبار هدیه‌ای هم که خرج شود، اینجا حساب می‌شود.</p></section></div>
    <nav class="crm-filters" aria-label="نوع تراکنش"><?php foreach ($names as $value => $label): ?><a href="?page=finance&amp;status=<?= $value ?>"<?= $value === $data['status'] ? ' aria-current="true"' : '' ?>><?= $label ?></a><?php endforeach; ?></nav>
    <?php if (!$data['rows']): ?><div class="card empty"><?= icon('wallet', 26) ?><p>در این بخش چیزی نیست.</p></div><?php else: ?><div class="table-card crm-scroll"><table class="crm-table">
        <thead><tr><th>مدرس</th><th>مبلغ</th><th>زمان</th><th><?= in_array($data['status'], ['direct', 'gift'], true) ? 'شرح' : 'کد پیگیری' ?></th></tr></thead>
        <tbody><?php foreach ($data['rows'] as $item): ?><tr><td><a href="?page=teacher&amp;id=<?= (int) $item['publisher_id'] ?>"><b><?= e($item['name']) ?></b></a><small><?= fa($item['mobile']) ?></small></td><td><b><?= crmAmount($item['amount']) ?></b></td><td><?= crmTime($item['at']) ?></td><td class="crm-wrap"><?= e(fa((string) $item['note'])) ?: '—' ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php crmPager($data['number'], $data['more'], ['page' => 'finance', 'status' => $data['status']]); ?><?php endif; ?>

<?php else: ?>
    <div class="page-head"><div><h1>امنیت و گزارش کارها</h1><p>رمز CRM، دستگاه‌های واردشده و هر کاری که در CRM انجام شده است.</p></div></div>
    <div class="dash-row crm-even">
        <section class="card stack"><h2>عوض کردن رمز</h2><form method="post" class="stack"><?php form('crm_password'); ?>
            <input type="text" name="username" value="<?= e($user['username']) ?>" autocomplete="username" hidden>
            <label>رمز فعلی<input type="password" name="password" dir="ltr" autocomplete="current-password" maxlength="200" required></label>
            <label>رمز تازه <small>(حداقل <?= fa(CRM_PASSWORD_MIN) ?> نویسه)</small><input type="password" name="new_password" dir="ltr" autocomplete="new-password" minlength="<?= CRM_PASSWORD_MIN ?>" maxlength="72" required></label>
            <label>تکرار رمز تازه<input type="password" name="repeat_password" dir="ltr" autocomplete="new-password" minlength="<?= CRM_PASSWORD_MIN ?>" maxlength="72" required></label>
            <button class="accent">عوض کردن رمز</button></form></section>
        <section class="card"><h2>دستگاه‌های واردشده</h2><ul class="wallet-entries"><?php foreach ($data['logins'] as $login): ?>
            <li><span><?= e(agentName($login['user_agent'])) ?><?= $login['token_hash'] === $user['token_hash'] ? ' <span class="badge live">همین دستگاه</span>' : '' ?><small dir="ltr"><?= e($login['ip']) ?></small></span><span><?= crmTime($login['created_at']) ?></span></li><?php endforeach; ?></ul>
            <?php if (count($data['logins']) > 1): ?><form method="post" data-confirm="بقیهٔ دستگاه‌ها از CRM خارج شوند؟"><?php form('crm_logout_others'); ?><button class="danger small">خروج بقیهٔ دستگاه‌ها</button></form><?php endif; ?></section>
    </div>
    <section class="card"><h2>گزارش کارها</h2><?php if (!$data['log']): ?><p class="muted">هنوز کاری ثبت نشده است.</p><?php else: ?><div class="crm-scroll"><table class="crm-table">
        <thead><tr><th>کار</th><th>مدرس</th><th>زمان</th><th>آی‌پی</th></tr></thead>
        <tbody><?php foreach ($data['log'] as $item): ?><tr><td class="crm-wrap"><?= e($item['note']) ?></td><td><?php if ($item['publisher_id']): ?><a href="?page=teacher&amp;id=<?= (int) $item['publisher_id'] ?>"><?= e($item['name']) ?></a><?php else: ?>—<?php endif; ?></td><td><?= crmTime($item['created_at']) ?></td><td dir="ltr"><?= e($item['ip']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php endif; ?>

<?php if (in_array($page, ['overview', 'teachers'], true)): $old = static fn (string $name): string => $error && is_string($_POST[$name] ?? null) ? e($_POST[$name]) : ''; ?>
    <dialog class="modal" id="new-teacher-dialog"><form method="post" class="stack" action="?page=teachers"><?php form('teacher_new'); ?>
        <div class="modal-head"><h2>مدرس جدید</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
        <label>نام مدرس یا آموزشگاه<input name="name" maxlength="120" value="<?= $old('name') ?>" required></label>
        <label>شمارهٔ همراه<input type="tel" name="mobile" dir="ltr" inputmode="tel" maxlength="32" placeholder="09123456789" value="<?= $old('mobile') ?>" required><small>با همین شماره و کد پیامکی وارد پنلش می‌شود.</small></label>
        <details class="stack"<?= $error ? ' open' : '' ?>><summary>شارژ، پلن و لایسنس رایگان (اختیاری)</summary>
            <label>شارژ کیف پول (تومان)<input name="amount" inputmode="numeric" autocomplete="off" maxlength="20" dir="ltr" value="<?= $old('amount') ?>" data-wallet-amount></label>
            <?php crmSource(); ?>
            <div class="crm-pair"><label>پلن فضا (گیگابایت)<input name="gb" type="number" min="0" max="60000" value="<?= $old('gb') ?>" placeholder="بدون پلن"></label>
                <label>مدت (ماه)<input name="months" type="number" min="1" max="36" value="<?= $old('months') ?: 3 ?>"></label></div>
            <label>تعداد لایسنس رایگان<input name="free_licenses" type="number" min="0" max="1000000" value="<?= $old('free_licenses') ?>" placeholder="۰"></label>
        </details>
        <div class="modal-actions"><button class="accent">ساخت حساب مدرس</button></div></form></dialog>
<?php endif; ?>
        </main>
    </div>
</div>
<div class="sidebar-backdrop" data-sidebar-toggle hidden></div>
<?php endif; ?>
</body>
</html>
