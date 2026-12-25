<?php if (!isset($bulkDefaults)) { http_response_code(404); exit; } ?>
<a class="back-link" href="?page=licenses">‹ همهٔ لایسنس‌ها</a>
<div class="page-head">
    <div><h1>صدور دسته‌ای لایسنس</h1><p>تا ۱۰۰ لایسنس را یک‌جا، دستی یا با فایل Excel بسازید.</p></div>
</div>
<?php if ($batchNotice): ?><p class="notice" role="status"><?= e($batchNotice) ?></p><?php endif; ?>
<?php if ($bulkResults): ?>
    <section class="card stack" id="batch-results">
        <h2><?= count($bulkResults) ?> لایسنس صادر شد</h2>
        <?php foreach ($bulkResults as $issued): ?>
            <div class="batch-key">
                <label><?= e($issued['name']) ?><input id="batch-key-<?= (int) $issued['id'] ?>" dir="ltr" readonly value="<?= e($issued['key']) ?>"></label>
                <button type="button" class="plain" data-copy="batch-key-<?= (int) $issued['id'] ?>">کپی کلید</button>
            </div>
        <?php endforeach; ?>
        <span id="copy-status" role="status"></span>
    </section>
<?php endif; ?>
<details class="card">
    <summary>تنظیمات پیش‌فرض صدور دسته‌ای</summary>
    <form method="post" class="stack">
        <?php form('batch_defaults'); ?>
        <div class="batch-grid">
            <label>سقف وب<input type="number" name="web_device_limit" min="0" max="9" value="<?= (int) $bulkDefaults['web_device_limit'] ?>" required></label>
            <label>سقف اندروید<input type="number" name="android_device_limit" min="0" max="9" value="<?= (int) $bulkDefaults['android_device_limit'] ?>" required></label>
            <label>سقف ویندوز<input type="number" name="windows_device_limit" min="0" max="9" value="<?= (int) $bulkDefaults['windows_device_limit'] ?>" required></label>
            <label>سقف همه<input type="number" name="total_device_limit" min="1" max="9" value="<?= (int) $bulkDefaults['total_device_limit'] ?>" required></label>
        </div>
        <label>فاصلهٔ جابه‌جایی واترمارک تصویری (ثانیه) <input type="number" name="watermark_interval" min="5" max="120" value="<?= (int) $bulkDefaults['watermark_interval'] ?>" required></label>
        <label class="check"><input type="checkbox" name="enabled"<?= checked((bool) $bulkDefaults['enabled']) ?>> لایسنس‌های جدید فعال باشند</label>
        <button>ذخیرهٔ پیش‌فرض‌ها</button>
    </form>
</details>
<?php if ($bulkPreview): ?>
    <section class="card stack" id="batch-preview">
        <h2>پیش‌نمایش صدور</h2>
        <?php foreach ($bulkPreview['errors'] as $problem): ?><p class="notice error"><?= e($problem) ?></p><?php endforeach; ?>
        <?php if ($bulkPreview['entries']): ?>
            <div class="batch-table-wrap">
                <table class="batch-table">
                    <thead><tr><th>ردیف</th><th>نام</th><th>دوره‌ها</th><th>واترمارک تصویری</th><th>کد صوتی</th></tr></thead>
                    <tbody>
                    <?php foreach ($bulkPreview['entries'] as $entry): ?>
                        <tr>
                            <td><?= (int) $entry['row'] ?></td><td><?= e($entry['input']['label']) ?></td>
                            <td><?= e(implode('، ', $entry['course_titles'])) ?></td>
                            <td><?= e(implode('، ', $entry['watermark']) ?: '—') ?></td><td><bdi><?= e($entry['voice'] ?? '—') ?></bdi></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if (!$bulkPreview['errors'] && $bulkPreview['entries']): ?>
            <form method="post" class="stack"><?php form('batch_confirm', ['preview_token' => $bulkPreview['token']]); ?>
                <?php $limits = $bulkPreview['entries'][0]['input']['device_limits'] ?? platformLimits($bulkDefaults); ?>
                <div class="batch-grid">
                    <label>سقف وب برای این دسته<input type="number" name="web_device_limit" min="0" max="9" value="<?= (int) $limits['web'] ?>" required></label>
                    <label>سقف اندروید برای این دسته<input type="number" name="android_device_limit" min="0" max="9" value="<?= (int) $limits['android'] ?>" required></label>
                    <label>سقف ویندوز برای این دسته<input type="number" name="windows_device_limit" min="0" max="9" value="<?= (int) ($limits['windows'] ?? $bulkDefaults['windows_device_limit']) ?>" required></label>
                    <label>سقف همه برای این دسته<input type="number" name="total_device_limit" min="1" max="9" value="<?= (int) $bulkDefaults['total_device_limit'] ?>" required></label>
                </div>
                <p class="muted">این سقف‌ها برای همهٔ لایسنس‌های این دسته اعمال می‌شن. ۰ یعنی دسترسی در همون پلتفرم بسته است.</p>
                <?php if (!$wallet['exempt']): ?><p>هزینهٔ این دسته <b><?= toman(batchCost($bulkPreview, (int) $wallet['free_licenses'])) ?></b> است و از کیف پول کم می‌شود.<?php if ($wallet['free_licenses'] > 0): ?> <?= fa(min((int) $wallet['free_licenses'], count($bulkPreview['entries']))) ?> لایسنس آن از لایسنس‌های رایگان شماست.<?php endif; ?> موجودی: <?= (int) $wallet['balance'] < 0 ? 'بدهی ' : '' ?><?= toman((int) $wallet['balance']) ?></p><?php endif; ?>
                <button>تأیید و صدور <?= count($bulkPreview['entries']) ?> لایسنس</button>
            </form>
        <?php else: ?>
            <p>ردیف‌ها را اصلاح کنید و دوباره پیش‌نمایش بگیرید.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if (!$bulkCourses): ?>
    <p class="card">برای صدور لایسنس ابتدا <a href="?page=courses">یک دوره بسازید</a>.</p>
<?php else: ?>
    <section class="card stack">
        <div class="heading"><h2>ورود از Excel</h2><a class="button secondary" href="?page=license-bulk&amp;template=1">دانلود قالب Excel</a></div>
        <p>فایل <bdi>.xlsx</bdi> با ستون‌های <bdi><code>name, course, watermark, voice</code></bdi> و حداکثر ۱۰۰ ردیف. شناسهٔ دوره‌ها را با ویرگول جدا کنید. ستون <bdi><code>watermark</code></bdi> برای هر ردیف لازم است (دست‌کم ۳ حرف).</p>
        <form method="post" enctype="multipart/form-data" class="stack">
            <?php form('batch_import'); ?>
            <label>فایل اکسل<input type="file" name="workbook" accept=".xlsx" required></label>
            <button>خواندن فایل و پیش‌نمایش</button>
        </form>
    </section>
    <section class="card stack">
        <h2>ورود دستی</h2>
        <form method="post" class="stack" data-batch-manual data-batch-limit="<?= LICENSE_BATCH_LIMIT ?>">
            <?php form('batch_preview'); ?>
            <input type="hidden" name="bulk_rows" data-batch-data value="<?= e(json_encode($bulkPreview['draft'] ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
            <div class="stack" data-batch-rows></div>
            <template data-batch-template>
                <fieldset class="batch-row stack" data-batch-row>
                    <legend data-batch-row-title>لایسنس</legend>
                    <div class="batch-grid">
                        <label>نام لایسنس<input data-batch-name maxlength="180" required></label>
                    </div>
                    <label>دوره‌ها
                        <select data-batch-course multiple required>
                            <?php foreach ($bulkCourses as $courseId => $name): ?>
                                <option value="<?= (int) $courseId ?>"><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <p class="muted">برای انتخاب چند دوره با صفحه‌کلید، Ctrl یا Command را نگه دارید.</p>
                    <label>متن واترمارک تصویری<input data-batch-watermark required minlength="3" maxlength="180" autocomplete="off" placeholder="مثلاً نام و شمارهٔ خریدار"><small>بعد از صدور قابل تغییر نیست.</small></label>
                    <label>کد صوتی (اختیاری)<input data-batch-voice inputmode="numeric" dir="ltr" maxlength="10" pattern="[0-9]{10}"></label>
                    <div class="actions">
                        <button type="button" class="plain danger" data-batch-remove>برداشتن ردیف</button>
                    </div>
                </fieldset>
            </template>
            <div class="actions">
                <button type="button" class="secondary" data-batch-add>افزودن لایسنس</button>
                <button>پیش‌نمایش</button>
            </div>
        </form>
    </section>
<?php endif; ?>
