<?php if (!isset($bulkCourses, $batchHistory)) { http_response_code(404); exit; }
$saleEnds = $wallet['batch_sale_started'] === null ? null : (int) $wallet['batch_sale_started'] + BATCH_SALE_SECONDS;
$percent = fa(BATCH_SALE_PERCENT) . '٪';
?>
<a class="back-link" href="?page=licenses">‹ همهٔ لایسنس‌ها</a>
<div class="page-head">
    <div><h1>صدور دسته‌ای لایسنس</h1><p>فایل اکسل خریدارهایتان را بدهید تا برای همه یک‌جا لایسنس ساخته شود.</p></div>
    <?php if ($batch): ?><form method="post"><?php form('batch_reset'); ?><button class="secondary"><?= icon('upload', 18) ?>فایل دیگر</button></form><?php endif; ?>
</div>
<?php if (!$batchDone && batchSaleOpen($wallet)): ?>
    <div class="batch-sale"><b class="batch-sale-mark"><?= $percent ?><small>تخفیف</small></b>
        <?php if ($saleEnds === null): ?><div><b>خریدارهایتان را با نصف قیمت بیاورید</b><p>از اولین صدور با اکسل، ۲۴ ساعت فرصت دارید هر تعداد لایسنس که بخواهید با <?= $percent ?> تخفیف بسازید. فرقی ندارد خریدارها از کدام پلتفرم بیایند. بعد از ۲۴ ساعت این تخفیف برای همیشه بسته می‌شود، پس اول همهٔ فایل‌هایتان را آماده کنید.</p></div>
        <?php else: $left = $saleEnds - time(); ?><div><b><?= $left >= 3600 ? fa(intdiv($left, 3600)) . ' ساعت' . (intdiv($left % 3600, 60) ? ' و ' . fa(intdiv($left % 3600, 60)) . ' دقیقه' : '') : fa(max(1, intdiv($left, 60))) . ' دقیقه' ?> از تخفیف مانده است</b><p>تا آن موقع هر فایل اکسلی که بدهید با <?= $percent ?> تخفیف صادر می‌شود. بعد از آن، تخفیف برای همیشه بسته می‌شود.</p></div><?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($batchDone): $made = count(array_filter($batchDone['rows'], static fn (array $row): bool => !$row['added'])); $addedCount = count($batchDone['rows']) - $made; ?>
    <section class="card stack">
        <h2 class="batch-done"><?= icon('check', 22) ?><?= $made ? fa($made) . ' لایسنس ساخته شد' : '' ?><?= $made && $addedCount ? ' و ' : '' ?><?= $addedCount ? 'دوره به ' . fa($addedCount) . ' لایسنس قبلی اضافه شد' : '' ?><?= !$batchDone['rows'] ? 'کلیدهای قبلی ثبت شدند' : '' ?></h2>
        <?php if ($batchDone['rows']): ?>
            <p>کلیدها را برای خریدارها بفرستید. اگر کلید قبلی‌شان در فایل بود، با همان هم می‌توانند وارد ویدرو شوند.</p>
            <div class="actions"><a class="button accent" href="?page=license-bulk&amp;keys=<?= e($batchDone['token']) ?>"><?= icon('download', 18) ?>دانلود اکسل کلیدها</a>
                <button type="button" class="secondary" data-copy-text="<?= e(implode("\n", array_map(static fn (array $row): string => $row['name'] . "\t" . $row['mark'] . "\t" . $row['key'], $batchDone['rows']))) ?>"><?= icon('copy', 18) ?>کپی همهٔ کلیدها</button>
                <a class="button secondary" href="?page=license-bulk">صدور یک فایل دیگر</a></div>
            <div class="batch-table-wrap"><table class="batch-table"><thead><tr><th>نام</th><th>واترمارک</th><th>کلید</th></tr></thead><tbody>
                <?php foreach ($batchDone['rows'] as $line): ?><tr><td><?= e($line['name']) ?><?php if ($line['added'] && $made): ?><small class="muted"> دوره اضافه شد</small><?php endif; ?></td><td><bdi><?= e($line['mark']) ?></bdi></td><td><?php if ($line['key'] !== ''): ?><code dir="ltr"><?= e($line['key']) ?></code><?php else: ?><span class="muted">از فهرست لایسنس‌ها کپی کنید</span><?php endif; ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php else: ?><div class="actions"><a class="button secondary" href="?page=license-bulk">صدور یک فایل دیگر</a></div><?php endif; ?>
    </section>
<?php elseif (!$bulkCourses): ?>
    <p class="card">برای صدور لایسنس ابتدا <a href="?page=courses">یک دوره بسازید</a>.</p>
<?php elseif (!$batch): ?>
    <form method="post" enctype="multipart/form-data" class="card stack" action="?page=license-bulk"><?php form('batch_start'); ?>
        <section class="form-section"><h2><span class="step">۱</span>کدام دوره برایشان باز شود؟</h2>
            <div class="batch-courses"><?php foreach ($bulkCourses as $courseId => $title): ?><label class="check"><input type="checkbox" name="courses[]" value="<?= (int) $courseId ?>"<?= checked(count($bulkCourses) === 1 || in_array((string) $courseId, is_array($_POST['courses'] ?? null) ? $_POST['courses'] : [], true)) ?>> <span><?= e($title) ?></span></label><?php endforeach; ?></div>
        </section>
        <section class="form-section"><h2><span class="step">۲</span>فایل اکسل خریدارها</h2>
            <input type="file" name="workbook" accept=".xlsx" required aria-label="فایل اکسل خریدارها">
            <p class="muted">فایل باید ستون نام و ستون واترمارک داشته باشد. واترمارک هر متنی می‌تواند باشد؛ شمارهٔ موبایل یا کد خودتان. خروجی پلتفرم‌های دیگر را هم همان‌طور که هست بدهید. هر فایل تا ۱۰۰۰ خریدار. <a href="?page=license-bulk&amp;template=1">دانلود فایل نمونه</a></p>
        </section>
        <div class="actions"><button class="accent">بررسی فایل</button><span class="muted small-text">در این مرحله چیزی ساخته نمی‌شود و هزینه‌ای کم نمی‌شود.</span></div>
    </form>
<?php elseif (!$batch['ready']): ?>
    <form method="post" class="card stack" action="?page=license-bulk"><?php form('batch_answer'); ?>
        <?php if (!$batch['sure']): ?><section class="form-section"><h2>کدام ستون چیست؟</h2>
            <p class="muted">عنوان ستون‌های این فایل را نشناختیم. یک بار نگاه کنید که درست انتخاب شده باشند.</p>
            <div class="batch-columns"><?php foreach (['name' => 'نام خریدار', 'mark' => 'واترمارک (شماره یا کد خریدار)', 'key' => 'کلید قبلی خریدار'] as $field => $label): ?>
                <label><?= $label ?><select name="column_<?= $field ?>"<?= $field === 'key' ? '' : ' required' ?>><option value=""><?= $field === 'key' ? 'ندارد' : 'انتخاب کنید' ?></option>
                    <?php foreach ($batch['columns'] as $column => $title): ?><option value="<?= $column ?>"<?= $batch['map'][$field] === $column ? ' selected' : '' ?>><?= e($title) ?></option><?php endforeach; ?></select></label>
            <?php endforeach; ?></div></section><?php endif; ?>
        <?php if ($batch['names']): ?><section class="form-section"><h2>خریدارهای کدام دوره را می‌خواهید؟</h2>
            <p class="muted">در این فایل نام <?= fa(count($batch['names'])) ?> دوره هست. خریدارهای هر کدام را که تیک بزنید، دورهٔ «<?= e(implode('» و «', array_intersect_key($bulkCourses, array_flip($batch['courses'])))) ?>» را در ویدرو می‌گیرند.</p>
            <div class="batch-courses"><?php $index = 0; foreach ($batch['names'] as $title => $count): ?><label class="check"><input type="checkbox" name="names[]" value="<?= $index++ ?>"> <span><?= e((string) $title) ?> <small class="muted"><?= fa($count) ?> خریدار</small></span></label><?php endforeach; ?></div></section><?php endif; ?>
        <div class="actions"><button class="accent">ادامه</button></div>
    </form>
<?php else: $counts = $batchPlan['counts'] + ['new' => 0, 'add' => 0, 'have' => 0, 'off' => 0]; $problems = $batchBuyers['problems']; $moved = count(array_unique($batchPlan['aliases'])); $todo = $counts['new'] || $batchPlan['add'] || $batchPlan['aliases']; ?>
    <section class="card stack">
        <h2>نتیجهٔ بررسی فایل</h2>
        <p class="muted"><bdi><?= e($batch['file']) ?></bdi> · برای دورهٔ «<?= e(implode('» و «', array_intersect_key($bulkCourses, array_flip($batch['courses'])))) ?>»</p>
        <ul class="batch-facts">
            <?php foreach ([
                [$counts['new'], 'لایسنس تازه ساخته می‌شود', 'live'],
                [$counts['add'], 'خریدار با همین کلید لایسنس دارد؛ دوره به همان لایسنسش اضافه می‌شود', 'live'],
                [$moved, 'خریدار با کلید قبلی خودش هم می‌تواند وارد ویدرو شود', 'live'],
                [$counts['have'], 'خریدار با همین نام و واترمارک، این دوره را از قبل دارد؛ دوباره ساخته نمی‌شود', ''],
                [$counts['off'], 'خریدار لایسنسِ غیرفعال دارد و دست نمی‌خورد', ''],
                [$batchPlan['signed'], 'واترمارک تکراری بود؛ آخرش علامت گذاشته می‌شود، مثل <bdi dir="ltr">09123456789#2</bdi>', ''],
                [$batchBuyers['repeated'], 'ردیف تکراری بود (همان نام و واترمارک) و یکی شد', ''],
                [$batchPlan['foreign'], 'کلید قبلی در حساب مدرس دیگری ثبت شده؛ این خریدارها فقط با کلید ویدرو وارد می‌شوند', 'warn'],
                [count($problems), 'ردیف واترمارک ندارد یا کمتر از ۳ حرف است', 'warn'],
            ] as [$count, $text, $look]): if ($count): ?><li><b class="badge <?= $look ?>"><?= fa($count) ?></b><?= $text ?></li><?php endif; endforeach; ?>
        </ul>
        <?php if ($problems): ?>
            <form method="post" class="batch-problems stack" action="?page=license-bulk"><?php form('batch_fix'); ?>
                <p><b>واترمارک این خریدارها را بنویسید.</b> هر کدام را خالی بگذارید، برایش لایسنس ساخته نمی‌شود.</p>
                <?php foreach (array_slice($problems, 0, BATCH_SHOWN) as $problem): ?><label class="batch-fix"><span><?= e($problem['name'] !== '' ? $problem['name'] : 'بدون نام') ?><small class="muted">ردیف <?= fa($problem['row']) ?><?php if ($problem['value'] !== ''): ?> · در فایل: <bdi><?= e(textStart($problem['value'], 40)) ?></bdi><?php endif; ?></small></span><input name="fix[<?= (int) $problem['row'] ?>]" dir="ltr" maxlength="180" placeholder="09123456789"></label><?php endforeach; ?>
                <?php if (count($problems) > BATCH_SHOWN): ?><p class="muted"><?= fa(count($problems) - BATCH_SHOWN) ?> ردیف دیگر هم هست. آن‌ها را در خود اکسل درست کنید و فایل را دوباره بدهید.</p><?php endif; ?>
                <div class="actions"><button class="secondary small">ثبت</button></div>
            </form>
        <?php endif; ?>
        <?php if ($batchBuyers['buyers']): ?><details class="batch-list"><summary>دیدن فهرست <?= fa(count($batchBuyers['buyers'])) ?> خریدار</summary><div class="batch-table-wrap"><table class="batch-table"><thead><tr><th>نام</th><th>واترمارک</th><th>چه می‌شود؟</th><th>کلید قبلی</th></tr></thead><tbody>
            <?php foreach ($batchBuyers['buyers'] as $index => $buyer): ?><tr><td><?= e($buyer['name']) ?></td><td><bdi><?= e($batchPlan['marks'][$index] ?? $buyer['mark']) ?></bdi></td><td><?= ['new' => 'لایسنس تازه', 'add' => 'دوره اضافه می‌شود', 'have' => 'از قبل دارد', 'off' => 'لایسنسش غیرفعال است'][$batchPlan['status'][$index]] ?></td><td><?= $buyer['keys'] ? 'دارد' : '—' ?></td></tr><?php endforeach; ?>
        </tbody></table></div></details><?php endif; ?>
    </section>
    <?php if ($todo): ?><section class="card stack">
        <h2>ساخت لایسنس‌ها</h2>
        <p class="muted">واترمارک بعد از ساخت عوض نمی‌شود. تعداد دستگاه و ظاهر واترمارک از <a href="?page=licenses#license-defaults">تنظیمات پیش‌فرض لایسنس‌ها</a> برداشته می‌شود (الان هر لایسنس تا <?= fa((int) $bulkDefaults['total_device_limit']) ?> دستگاه).</p>
        <?php if (!$wallet['exempt']): ?><dl class="batch-cost">
            <?php if ($batchPlan['free']): ?><div><dt>از لایسنس‌های رایگان شما</dt><dd><?= fa($batchPlan['free']) ?> لایسنس</dd></div><?php endif; ?>
            <?php if ($batchPlan['full'] !== $batchPlan['total']): ?><div><dt>قیمت عادی</dt><dd><s><?= toman($batchPlan['full']) ?></s></dd></div><div class="plus"><dt><?= $percent ?> تخفیف</dt><dd><?= toman($batchPlan['full'] - $batchPlan['total']) ?></dd></div><?php endif; ?>
            <div class="total"><dt>از کیف پول کم می‌شود</dt><dd><?= $batchPlan['total'] ? toman($batchPlan['total']) : 'رایگان' ?></dd></div>
            <div><dt><?= (int) $wallet['balance'] < 0 ? 'بدهی شما' : 'موجودی شما' ?></dt><dd><?= toman((int) $wallet['balance']) ?></dd></div>
        </dl>
        <?php if ($batchPlan['total'] && $saleEnds === null): ?><p class="notice">با زدن این دکمه، ۲۴ ساعت تخفیف شما شروع می‌شود.</p><?php endif; ?><?php endif; ?>
        <?php if (!$wallet['exempt'] && $batchPlan['shortage']): ?>
            <div class="actions"><a class="button accent" href="?page=wallet&amp;need=<?= $batchPlan['shortage'] ?>"><?= icon('wallet', 18) ?>شارژ کیف پول</a><span class="muted"><?= toman($batchPlan['shortage']) ?> کم دارید. بعد از شارژ به همین صفحه برگردید؛ فایل سر جایش می‌ماند.</span></div>
        <?php else: ?><form method="post" action="?page=license-bulk"><?php form('batch_issue', ['batch' => $batch['token'], 'total' => $batchPlan['total']]); ?>
            <button class="accent big"><?= $counts['new'] ? 'ساخت ' . fa($counts['new']) . ' لایسنس' : ($batchPlan['add'] ? 'افزودن دوره به ' . fa($counts['add']) . ' خریدار' : 'ثبت کلیدهای قبلی') ?></button></form><?php endif; ?>
    </section><?php elseif (!$problems): ?><p class="notice"><?= $batchBuyers['buyers'] ? 'همهٔ خریدارهای این فایل همین حالا این دوره را دارند. کاری لازم نیست.' : 'خریداری در این فایل پیدا نشد.' ?></p><?php endif; ?>
<?php endif; ?>
<?php if (!$batch && $batchHistory): ?>
    <section class="card stack"><h2>صدورهای قبلی</h2><ul class="wallet-entries"><?php foreach ($batchHistory as $item): ?>
        <li><span><?= fa($item['count']) ?> لایسنس<small><time datetime="<?= gmdate('c', $item['at']) ?>" data-fa-date><?= gmdate('Y-m-d H:i', $item['at']) ?></time></small></span><a class="button secondary small" href="?page=license-bulk&amp;keys=<?= e($item['token']) ?>">دانلود کلیدها</a></li>
    <?php endforeach; ?></ul></section>
<?php endif; ?>
