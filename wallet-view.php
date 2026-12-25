<?php if (!isset($wallet, $walletEntries)) { http_response_code(404); exit; }
$balance = (int) $wallet['balance'];
$exempt = (bool) $wallet['exempt'];
$active = planActive($wallet);
$planGb = $wallet['plan_gb'] === null ? null : (int) $wallet['plan_gb'];
$need = max(0, min(WALLET_MAX_CHARGE, (int) ($_GET['need'] ?? ($walletShortage ?? 0))), -$balance);
$suggested = $need > 0 ? max(WALLET_MIN_CHARGE, $need) : 200000;
$months = isset(PLAN_MONTHS[(int) $wallet['plan_months']]) ? (int) $wallet['plan_months'] : 3;
$credit = planCredit($wallet);
?>
<div class="page-head"><div><h1>کیف پول</h1><p>موجودی، پلن فضا و هزینه‌های حساب شما.</p></div></div>
<?php if ($walletNotice): ?><p class="notice <?= e($walletNotice[0]) ?>" role="status"><?= e($walletNotice[1]) ?></p><?php endif; ?>
<?php if ($exempt): ?><p class="notice" role="status"><?= icon('gift', 16) ?> حساب شما رایگان است. برای آپلود، لایسنس و دستگاه‌ها چیزی از کیف پول کم نمی‌شود.</p><?php endif; ?>
<div class="wallet-top">
    <section class="card stack wallet-balance<?= $balance < 0 ? ' in-debt' : '' ?>">
        <h2><?= $balance < 0 ? 'بدهی کیف پول' : 'موجودی' ?></h2>
        <b class="wallet-amount"><?= toman($balance) ?></b>
        <?php if ($balance < 0): ?>
            <p>این بدهی از دستگاه‌های اضافه‌ای است که خریدارها فعال کرده‌اند. خریدارها بدون مشکل تماشا می‌کنند؛ ولی برای ساخت لایسنس یا تمدید پلن، اول باید کیف پول را شارژ کنید. بدهی از همان شارژ کم می‌شود.</p>
        <?php endif; ?>
        <form method="post" class="stack" data-wallet-charge action="?page=wallet"><?php form('wallet_charge'); ?>
            <label>مبلغ شارژ (تومان)<input name="amount" inputmode="numeric" autocomplete="off" maxlength="20" required dir="ltr" value="<?= persianDigits(number_format($suggested, 0, '', '٬')) ?>" data-wallet-amount></label>
            <div class="wallet-quick">
                <?php foreach (array_unique([...($need > 0 ? [$suggested] : []), 100000, 200000, 500000, 1000000]) as $amount): ?>
                    <button type="button" class="secondary small" data-wallet-quick="<?= $amount ?>"><?= toman($amount) ?></button>
                <?php endforeach; ?>
            </div>
            <?php if (empty($config['zarinpal']['merchant_id'])): ?><p class="muted">درگاه پرداخت هنوز وصل نشده است.</p>
            <?php else: ?><button class="accent">پرداخت و شارژ کیف پول</button><p class="muted small-text">پرداخت با همهٔ کارت‌های بانکی، از درگاه زرین‌پال.</p><?php endif; ?>
        </form>
    </section>
    <section class="card stack">
        <h2>پلن فضا</h2>
        <?php $limit = ($planGb ?? 0) * GIGABYTE; $used = array_sum($walletUsed); ?>
        <?php if ($planGb !== null): ?>
            <div class="row"><b><?= fa($planGb) ?> گیگابایت</b>
                <span class="badge <?= $active ? 'live' : 'warn' ?>"><?= $active ? 'فعال' : 'تمام شده' ?></span></div>
            <p><?= $active ? 'تا' : 'در' ?> <time datetime="<?= gmdate('c', (int) $wallet['plan_expires']) ?>" data-fa-day><?= gmdate('Y-m-d', (int) $wallet['plan_expires']) ?></time> <?= $active ? 'اعتبار دارد.' : 'تمام شد. آپلود و ساخت لایسنس تا تمدید بسته است؛ دسترسی خریدارهای قبلی باز می‌ماند.' ?></p>
            <progress class="wallet-storage<?= $used > $limit * 0.9 ? ' full' : '' ?>" max="100" value="<?= $limit ? min(100, round($used / $limit * 100, 1)) : 0 ?>" aria-label="فضای مصرف‌شده"></progress>
            <p class="muted"><?= gigabytes($used) ?> از <?= fa($planGb) ?> گیگابایت<?php if ($walletUsed['held'] > 0): ?>؛ <?= gigabytes($walletUsed['held']) ?> آن مال ویدئوهای حذف‌شده است و ۳۰ روز بعد از حذف آزاد می‌شود<?php endif; ?></p>
            <?php if (!$exempt): ?>
                <form method="post" action="?page=wallet"><?php form('wallet_auto_renew'); ?>
                    <label class="switch"><input type="checkbox" name="auto_renew"<?= checked((bool) $wallet['auto_renew']) ?> data-submit-on-change><span class="switch-ui"></span><span>تمدید خودکار از کیف پول <small class="muted">· آخر هر دوره، <?= toman(planPrice(isset(STORAGE_PLANS[$planGb]) ? $planGb : 20, $months)) ?> برای <?= fa($months) ?> ماه</small></span></label>
                    <noscript><button class="secondary small">ذخیره</button></noscript>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <p><?= $exempt ? 'به پلن نیاز ندارید. ویدئوهای تازهٔ شما تا الان ' . gigabytes($used) . ' فضا گرفته‌اند.' : 'هنوز پلنی ندارید. برای آپلود ویدئو یکی از پلن‌های پایین را بگیرید.' ?></p>
        <?php endif; ?>
    </section>
</div>
<?php if (!$exempt): ?>
<section class="card stack" id="plans">
    <h2><?= $active ? 'تمدید یا تغییر پلن' : 'خرید پلن' ?></h2>
    <form method="post" class="stack" action="?page=wallet" data-plan-form data-confirm="هزینهٔ این پلن از کیف پول پرداخت شود؟"><?php form('wallet_plan'); ?>
        <div class="plan-months" role="radiogroup" aria-label="مدت پلن">
            <?php foreach (PLAN_MONTHS as $count => $off): ?>
                <label><input type="radio" name="months" value="<?= $count ?>"<?= checked($count === $months) ?>><span><?= fa($count) ?> ماهه<?php if ($off): ?> <small><?= fa($off) ?>٪ تخفیف</small><?php endif; ?></span></label>
            <?php endforeach; ?>
        </div>
        <div class="plan-grid" role="radiogroup" aria-label="حجم پلن">
            <?php foreach (STORAGE_PLANS as $gb => $monthly): $prices = [];
                foreach (PLAN_MONTHS as $count => $off) $prices[$count] = ['total' => toman(planPrice($gb, $count)), 'month' => toman((int) round(planPrice($gb, $count) / $count, -2))]; ?>
                <label class="plan-card"><input type="radio" name="plan" value="<?= $gb ?>" required<?= checked($gb === ($planGb ?? 20)) ?> data-prices='<?= e(json_encode($prices, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>'>
                    <span><b><?= fa($gb) ?> گیگابایت<?= $gb === $planGb && $active ? ' <small class="badge live">پلن شما</small>' : '' ?></b>
                    <span class="plan-price" data-plan-month><?= $prices[$months]['month'] ?></span><small>در ماه</small>
                    <small data-plan-total><?= $prices[$months]['total'] ?> برای کل مدت</small></span></label>
            <?php endforeach; ?>
        </div>
        <?php if ($credit > 0): ?><p class="muted">اگر پلن دیگری بگیرید، <?= toman($credit) ?> باقی‌ماندهٔ پلن فعلی اول به کیف پول برمی‌گردد. انتخاب دوبارهٔ همین پلن، مدتش را بیشتر می‌کند.</p><?php endif; ?>
        <label class="check"><input type="checkbox" name="auto_renew"<?= checked((bool) $wallet['auto_renew']) ?>> <span>آخر هر دوره خودکار از کیف پول تمدید شود</span></label>
        <div class="actions"><button class="accent"><?= $active ? 'پرداخت از کیف پول' : 'خرید از کیف پول' ?></button></div>
    </form>
</section>
<?php endif; ?>
<section class="card stack">
    <h2>هزینهٔ لایسنس‌ها</h2>
    <dl class="price-list">
        <div><dt>هر لایسنس <small>با یک دوره و تا <?= fa(LICENSE_DEVICES) ?> دستگاه</small></dt><dd><?= toman(LICENSE_FEE) ?></dd></div>
        <div><dt>هر دورهٔ اضافه روی همان لایسنس <small>موقع ساخت یا بعداً</small></dt><dd><?= toman(LICENSE_COURSE_FEE) ?></dd></div>
        <div><dt>هر دستگاه بیشتر از <?= fa(LICENSE_DEVICES) ?> تا <small>فقط وقتی خریدار واقعاً فعالش کند</small></dt><dd><?= toman(LICENSE_DEVICE_FEE) ?></dd></div>
        <div><dt>دورهٔ بزرگ‌تر از <?= fa(COURSE_FREE_GB) ?> گیگابایت <small>هر گیگابایت اضافه، برای هر لایسنس</small></dt><dd><?= toman(COURSE_GB_FEE) ?></dd></div>
    </dl>
    <p class="muted">لایسنس تستی رایگان است و وقتی به لایسنس عادی تبدیل شود هزینه‌اش کم می‌شود. هزینهٔ لایسنسِ ساخته‌شده برنمی‌گردد.</p>
</section>
<section class="card stack">
    <h2>گردش حساب</h2>
    <?php if (!$walletEntries): ?><p class="muted">هنوز تراکنشی ندارید.</p><?php else: ?>
        <ul class="wallet-entries">
            <?php foreach (array_slice($walletEntries, 0, 30) as $entry): ?>
                <li><span><?= e($entry['note']) ?><small><time datetime="<?= gmdate('c', (int) $entry['created_at']) ?>" data-fa-date><?= gmdate('Y-m-d H:i', (int) $entry['created_at']) ?></time></small></span>
                    <span class="wallet-change<?= $entry['amount'] > 0 ? ' plus' : '' ?>"><b><?= $entry['amount'] > 0 ? 'واریز ' : 'برداشت ' ?><?= toman((int) $entry['amount']) ?></b><small><?= $entry['balance_after'] < 0 ? 'بدهی ' : 'مانده ' ?><?= toman((int) $entry['balance_after']) ?></small></span></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($entryPage > 1 || count($walletEntries) > 30): ?><div class="actions">
            <?php if ($entryPage > 1): ?><a class="button secondary small" href="?page=wallet&amp;p=<?= $entryPage - 1 ?>">جدیدتر</a><?php endif; ?>
            <?php if (count($walletEntries) > 30): ?><a class="button secondary small" href="?page=wallet&amp;p=<?= $entryPage + 1 ?>">قدیمی‌تر</a><?php endif; ?>
        </div><?php endif; ?>
    <?php endif; ?>
</section>
