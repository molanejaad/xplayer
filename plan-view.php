<?php if (!isset($wallet, $walletUsed)) { http_response_code(404); exit; }
$exempt = (bool) $wallet['exempt'];
$active = planActive($wallet);
$planGb = $wallet['plan_gb'] === null ? null : (int) $wallet['plan_gb'];
$months = isset(PLAN_MONTHS[(int) $wallet['plan_months']]) ? (int) $wallet['plan_months'] : 3;
$credit = planCredit($wallet);
$balance = (int) $wallet['balance'];
?>
<div class="page-head"><div><h1>پلن فضا</h1><p>حجم ویدئوها و زمان باقی‌ماندهٔ پلن شما.</p></div>
    <?php if (!$exempt): ?><a class="button secondary" href="?page=wallet"><?= icon('wallet', 18) ?><?= $balance < 0 ? 'بدهی' : 'موجودی' ?>: <?= toman($balance) ?></a><?php endif; ?></div>
<?php if ($walletNotice): ?><p class="notice <?= e($walletNotice[0]) ?>" role="status"><?= e($walletNotice[1]) ?></p><?php endif; ?>
<?php if (trialOffered($wallet)) trialBox($publisher, $wallet, $walletUsed); ?>
<section class="card stack">
    <?php storageMeter($wallet, $walletUsed); ?>
    <?php if (!$exempt && $planGb !== null && planRenewPrice($wallet) !== null): ?>
        <form method="post" action="?page=plan"><?php form('wallet_auto_renew'); ?>
            <label class="switch"><input type="checkbox" name="auto_renew"<?= checked((bool) $wallet['auto_renew']) ?> data-submit-on-change><span class="switch-ui"></span><span>تمدید خودکار از کیف پول <small class="muted">· آخر هر دوره، <?= toman(planRenewPrice($wallet)) ?> برای <?= fa((int) $wallet['plan_months']) ?> ماه</small></span></label>
            <noscript><button class="secondary small">ذخیره</button></noscript>
        </form>
    <?php endif; ?>
</section>
<?php if (!$exempt): ?>
<p class="muted">اگر پلن تمام شود و تمدید نشود، از فردای آن روز دوره‌ها برای خریدارها بسته می‌شوند. ویدئوها <?= fa(PLAN_KEEP_DAYS) ?> روز نگه داشته می‌شوند و بعد ممکن است حذف شوند. با تمدید، دوره‌ها همان لحظه باز می‌شوند. <a href="?page=terms" target="_blank" rel="noopener">قوانین ویدرو</a></p>
<section class="card stack" id="plans">
    <h2><?= $active && !onTrial($wallet) ? 'تمدید یا تغییر پلن' : 'خرید پلن' ?></h2>
    <form method="post" class="stack" action="?page=plan" data-plan-form data-confirm="هزینهٔ این پلن از کیف پول پرداخت شود؟"><?php form('wallet_plan'); ?>
        <div class="plan-months" role="radiogroup" aria-label="مدت پلن">
            <?php foreach (PLAN_MONTHS as $count => $off): ?>
                <label><input type="radio" name="months" value="<?= $count ?>"<?= checked($count === $months) ?>><span><?= fa($count) ?> ماهه<?php if ($off): ?> <small><?= fa($off) ?>٪ تخفیف</small><?php endif; ?></span></label>
            <?php endforeach; ?>
        </div>
        <div class="plan-grid" role="radiogroup" aria-label="حجم پلن">
            <?php foreach (STORAGE_PLANS as $gb => $monthly): $prices = [];
                foreach (PLAN_MONTHS as $count => $off) $prices[$count] = ['total' => toman(planPrice($gb, $count)), 'month' => toman((int) round(planPrice($gb, $count) / $count, -2))]; ?>
                <label class="plan-card"><input type="radio" name="plan" value="<?= $gb ?>" required<?= checked($gb === (isset(STORAGE_PLANS[(int) $planGb]) ? $planGb : 20)) ?> data-prices='<?= e(json_encode($prices, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>'>
                    <span><b><?= fa($gb) ?> گیگابایت<?= $gb === $planGb && $active ? ' <small class="badge live">پلن شما</small>' : '' ?></b>
                    <span class="plan-price" data-plan-month><?= $prices[$months]['month'] ?></span><small>در ماه</small>
                    <small data-plan-total><?= $prices[$months]['total'] ?> برای کل مدت</small></span></label>
            <?php endforeach; ?>
        </div>
        <?php if ($active && onTrial($wallet)): ?><p class="muted">پلن تازه همین امروز جای شروع رایگان را می‌گیرد. دوره‌ها، ویدئوها و لایسنس‌ها سر جایشان می‌مانند.</p>
        <?php elseif ($active && $credit === 0): ?><p class="muted">اگر حجم دیگری بگیرید، جای پلن فعلی را می‌گیرد و زمان باقی‌ماندهٔ آن از بین می‌رود.</p><?php endif; ?>
        <?php if ($credit > 0): ?><p class="muted">اگر پلن دیگری بگیرید، <?= toman($credit) ?> باقی‌ماندهٔ پلن فعلی اول به کیف پول برمی‌گردد. انتخاب دوبارهٔ همین پلن، مدتش را بیشتر می‌کند.</p><?php endif; ?>
        <label class="check"><input type="checkbox" name="auto_renew"<?= checked((bool) $wallet['auto_renew']) ?>> <span>آخر هر دوره خودکار از کیف پول تمدید شود</span></label>
        <div class="actions"><button class="accent"><?= $active ? 'پرداخت از کیف پول' : 'خرید از کیف پول' ?></button></div>
    </form>
</section>
<?php endif; ?>
