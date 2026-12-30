<?php if (!isset($wallet, $walletEntries)) { http_response_code(404); exit; }
$balance = (int) $wallet['balance'];
$exempt = (bool) $wallet['exempt'];
$active = planActive($wallet);
$need = max(0, min(WALLET_MAX_CHARGE, (int) ($_GET['need'] ?? ($walletShortage ?? 0))), -$balance);
$suggested = $need > 0 ? max(WALLET_MIN_CHARGE, $need) : 200000;
?>
<div class="page-head"><div><h1>کیف پول</h1><p>موجودی، شارژ و گردش حساب شما.</p></div></div>
<?php if ($walletNotice): ?><p class="notice <?= e($walletNotice[0]) ?>" role="status"><?= e($walletNotice[1]) ?></p><?php endif; ?>
<?php if ($exempt): ?><p class="notice" role="status"><?= icon('gift', 16) ?> حساب شما رایگان است. برای آپلود، لایسنس و دستگاه‌ها چیزی از کیف پول کم نمی‌شود.</p><?php endif; ?>
<div class="wallet-top">
    <section class="card stack wallet-balance<?= $balance < 0 ? ' in-debt' : '' ?>">
        <h2><?= $balance < 0 ? 'بدهی کیف پول' : 'موجودی' ?></h2>
        <b class="wallet-amount"><?= toman($balance) ?></b>
        <?php if ($balance < 0): ?>
            <p>بدهی معمولاً از دستگاه‌های اضافه‌ای است که خریدارها فعال می‌کنند. این بدهی جلوی تماشای خریدارها را نمی‌گیرد؛ ولی برای ساخت لایسنس یا تمدید پلن، اول باید کیف پول را شارژ کنید. بدهی از همان شارژ کم می‌شود.</p>
        <?php endif; ?>
        <form method="post" class="stack" data-wallet-charge action="?page=wallet"><?php form('wallet_charge'); ?>
            <label>مبلغ شارژ (تومان) <small>حداقل <?= toman(WALLET_MIN_CHARGE) ?></small><input name="amount" inputmode="numeric" autocomplete="off" maxlength="20" required dir="ltr" value="<?= persianDigits(number_format($suggested, 0, '', '٬')) ?>" data-wallet-amount></label>
            <div class="wallet-quick">
                <?php foreach (array_unique([...($need > 0 ? [$suggested] : []), 100000, 200000, 500000, 1000000]) as $amount): ?>
                    <button type="button" class="secondary small" data-wallet-quick="<?= $amount ?>"><?= toman($amount) ?></button>
                <?php endforeach; ?>
            </div>
            <?php if (empty($config['zarinpal']['merchant_id'])): ?><p class="muted">درگاه پرداخت هنوز وصل نشده است.</p>
            <?php else: ?>
                <?php if ($termsAccepted === null): ?>
                    <label class="check"><input type="checkbox" name="terms" value="<?= TERMS_VERSION ?>" required> <span>قوانین ویدرو را خواندم و قبول دارم.</span></label>
                    <div class="terms-text terms-box" tabindex="0" role="region" aria-label="قوانین ویدرو"><?php termsText(); ?></div>
                <?php endif; ?>
                <button class="accent">پرداخت و شارژ کیف پول</button><p class="muted small-text">پرداخت با همهٔ کارت‌های بانکی، از درگاه زرین‌پال.<?php if ($termsAccepted !== null): ?> · <a href="?page=terms" target="_blank" rel="noopener">قوانین ویدرو</a> را در <?= faDay($termsAccepted) ?> قبول کرده‌اید.<?php endif; ?></p><?php endif; ?>
        </form>
    </section>
    <section class="card stack">
        <h2>پلن فضا</h2>
        <?php storageMeter($wallet, $walletUsed); ?>
        <?php if (!$exempt): ?><div class="actions"><a class="button secondary" href="?page=plan"><?= $active ? 'تمدید یا تغییر پلن' : 'خرید پلن' ?></a></div><?php endif; ?>
        <?php if (!$exempt && $wallet['free_licenses'] > 0): ?><p class="notice"><?= icon('gift', 16) ?> <?= fa((int) $wallet['free_licenses']) ?> لایسنس رایگان دارید. تا تمام نشده‌اند، ساخت لایسنس چیزی از کیف پول کم نمی‌کند.</p><?php endif; ?>
    </section>
</div>
<section class="card stack">
    <h2>گردش حساب</h2>
    <?php if (!$walletEntries): ?><p class="muted">هنوز تراکنشی ندارید.</p><?php else: ?>
        <ul class="wallet-entries">
            <?php foreach (array_slice($walletEntries, 0, 30) as $entry): ?>
                <li><span><?= e($entry['note']) ?><small><time datetime="<?= gmdate('c', (int) $entry['created_at']) ?>" data-fa-date><?= gmdate('Y-m-d H:i', (int) $entry['created_at']) ?></time></small></span>
                    <span class="wallet-change<?= $entry['amount'] > 0 ? ' plus' : '' ?>"><b><?= (int) $entry['amount'] === 0 ? 'رایگان' : ($entry['amount'] > 0 ? 'واریز ' : 'برداشت ') . toman((int) $entry['amount']) ?></b><small><?= $entry['balance_after'] < 0 ? 'بدهی ' : 'مانده ' ?><?= toman((int) $entry['balance_after']) ?></small></span></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($entryPage > 1 || count($walletEntries) > 30): ?><div class="actions">
            <?php if ($entryPage > 1): ?><a class="button secondary small" href="?page=wallet&amp;p=<?= $entryPage - 1 ?>">جدیدتر</a><?php endif; ?>
            <?php if (count($walletEntries) > 30): ?><a class="button secondary small" href="?page=wallet&amp;p=<?= $entryPage + 1 ?>">قدیمی‌تر</a><?php endif; ?>
        </div><?php endif; ?>
    <?php endif; ?>
</section>
