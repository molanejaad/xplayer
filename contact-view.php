<?php if (!isset($contact)) { http_response_code(404); exit; }
$person = $contact['person'];
$teacher = $person && $person['publisher'];
$ticket = $contact['ticket'];
$sent = $error !== '' && is_string($_POST['action'] ?? null) ? $_POST['action'] : ''; // the form whose text must stay after an error
$old = static fn (string $name, string $form = 'contact_new'): string => $sent === $form && is_string($_POST[$name] ?? null) ? $_POST[$name] : (string) ($form === 'contact_new' ? $contact['draft'][$name] ?? '' : '');
$topic = $old('topic') ?: ($_GET['topic'] ?? '');
?>
<div class="<?= $layout === 'panel' ? '' : 'shell ' ?>contact-page">
<?php if ($ticket): $ticketId = (int) $ticket['id']; ?>
    <p><a href="?page=contact">ارتباط با ما</a></p>
    <div class="page-head"><div><h1><?= e(TICKET_TOPICS[$ticket['topic']] ?? 'تیکت') ?></h1><p>تیکت <?= fa($ticketId) ?> · <?= ticketState($ticket) ?></p></div></div>
    <?php if ($layout !== 'panel' && $error): ?><p role="alert" class="notice error"><?= e($error) ?></p><?php endif; ?>
    <?php if ($contact['notice'] !== ''): ?><p class="notice success" role="status"><?= e($contact['notice']) ?></p><?php endif; ?>
    <section class="card stack"><?php ticketThread($contact['messages'], false); ?>
        <?php if ($ticket['closed_at'] !== null): ?><p class="muted">این تیکت بسته شده است. برای سؤال تازه، <a href="?page=contact">تیکت تازه بزنید</a>.</p>
        <?php else: ?><form method="post" enctype="multipart/form-data" class="stack" action="?page=contact&amp;id=<?= $ticketId ?>" data-ticket-form><?php form('contact_reply', ['id' => $ticketId]); ?>
            <label>پیام تازه<textarea name="message" rows="4" maxlength="<?= TICKET_LENGTH ?>" required data-or-image><?= e($old('message', 'contact_reply')) ?></textarea></label>
            <?php ticketImagesField(); ?>
            <div class="actions"><button class="accent">فرستادن پیام</button></div></form><?php endif; ?>
    </section>
<?php else: ?>
    <div class="page-head"><div><h1>ارتباط با ما</h1><p>سؤالتان را بنویسید یا شماره‌تان را بگذارید تا با شما تماس بگیریم.</p></div></div>
    <?php if ($layout !== 'panel' && $error): ?><p role="alert" class="notice error"><?= e($error) ?></p><?php endif; ?>
    <?php if ($contact['notice'] !== ''): ?><p class="notice success" role="status"><?= e($contact['notice']) ?></p><?php endif; ?>
    <?php if ($contact['tickets']): ?><section class="card contact-tickets"><h2>تیکت‌های شما</h2><ul class="wallet-entries"><?php foreach ($contact['tickets'] as $item): ?>
        <li><span><a href="?page=contact&amp;id=<?= (int) $item['id'] ?>"><b><?= e(TICKET_TOPICS[$item['topic']] ?? 'تیکت') ?></b></a><?php if ($item['unread']): ?> <b class="answer-tag">جواب تازه</b><?php endif; ?><small><?= e(ticketExcerpt($item['body'], 90)) ?></small></span><span><?= ticketState($item) ?></span></li>
    <?php endforeach; ?></ul></section><?php endif; ?>
    <div class="contact-grid">
        <section class="card stack" id="ticket">
            <?php if ($pending = $contact['pending']): ?>
                <h2>تأیید شمارهٔ همراه</h2>
                <p class="otp-note">کد تأیید به <bdi dir="ltr"><?= e($pending['mobile']) ?></bdi> پیامک شد.<?= $contact['draft'] ? ' با وارد کردن کد، تیکتتان ثبت می‌شود.' : '' ?></p>
                <?php if ($pending['test_code'] !== null): ?><p class="notice">کد آزمایشی محلی <bdi><?= e($pending['test_code']) ?></bdi></p><?php endif; ?>
                <form method="post" class="stack" action="?page=contact"><?php form('contact_code'); ?>
                    <label>کد تأیید<input class="otp-input" name="code" dir="ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="40" required autofocus></label>
                    <button class="accent block"><?= $contact['draft'] ? 'تأیید و ثبت تیکت' : 'تأیید و دیدن تیکت‌ها' ?></button></form>
                <div class="otp-actions">
                    <form method="post" action="?page=contact"><?php form('contact_resend'); ?><button class="secondary small" data-otp-resend="<?= max(0, $pending['resend_at'] - time()) ?>">ارسال مجدد</button></form>
                    <form method="post" action="?page=contact"><?php form('contact_restart'); ?><button class="plain small">تغییر شماره یا متن</button></form>
                </div>
            <?php else: ?>
                <h2>تیکت تازه</h2>
                <form method="post" enctype="multipart/form-data" class="stack ticket-form" action="?page=contact" data-ticket-form><?php form('contact_new'); ?>
                    <?php if (!$teacher): ?><div class="contact-pair">
                        <label>نام شما<input name="name" maxlength="120" autocomplete="name" value="<?= e($old('name') ?: ($person['name'] ?? '')) ?>" required></label>
                        <?php if ($person): ?><p class="contact-known">شمارهٔ همراه<bdi dir="ltr"><?= e($person['mobile']) ?></bdi></p>
                        <?php else: ?><label>شمارهٔ همراه<input type="tel" name="mobile" dir="ltr" inputmode="tel" autocomplete="tel" maxlength="32" placeholder="09123456789" value="<?= e($old('mobile')) ?>" required></label><?php endif; ?>
                    </div><?php endif; ?>
                    <label>موضوع<select name="topic" required><option value="">انتخاب کنید</option><?php foreach ($teacher ? TEACHER_TOPICS : VISITOR_TOPICS as $value): ?><option value="<?= $value ?>"<?= $topic === $value ? ' selected' : '' ?>><?= e(TICKET_TOPICS[$value]) ?></option><?php endforeach; ?></select></label>
                    <?php if (!$teacher): ?><p class="notice buyer-note"><b>اول از مدرس دوره بپرسید.</b> کلید، محتوا و دسترسی دوره دست مدرسی است که دوره را از او خریده‌اید و ما آن‌ها را نمی‌بینیم. راه ارتباطی‌اش معمولاً زیر همان دوره در پلیر نوشته شده است. اگر سایت یا اپ ویدرو مشکل دارد، همین‌جا بنویسید.</p><?php endif; ?>
                    <label>متن تیکت<textarea name="message" rows="6" maxlength="<?= TICKET_LENGTH ?>" required><?= e($old('message')) ?></textarea></label>
                    <?php ticketImagesField(count($contact['draft']['images'] ?? [])); ?>
                    <?php if (!$person): ?><small class="muted">برای تأیید شماره، یک کد پیامکی می‌فرستیم. عضویت لازم نیست.</small><?php endif; ?>
                    <button class="accent"><?= $person ? 'ثبت تیکت' : 'دریافت کد و ثبت تیکت' ?></button>
                    <?php if (!$teacher): ?><small class="muted">ممکن است برای راهنمایی با شما تماس بگیریم.</small><?php endif; ?>
                </form>
                <?php if ($person && !$teacher): ?><form method="post" action="?page=contact"><?php form('contact_leave'); ?><button class="plain small">با شمارهٔ دیگری ادامه می‌دهم</button></form>
                <?php elseif (!$person): ?><details class="more"<?= $sent === 'contact_login' ? ' open' : '' ?>><summary>قبلاً تیکت زده‌اید؟ جوابش را ببینید</summary>
                    <form method="post" class="stack" action="?page=contact"><?php form('contact_login'); ?>
                        <label>شمارهٔ همراهی که با آن تیکت زدید<input type="tel" name="mobile" dir="ltr" inputmode="tel" autocomplete="tel" maxlength="32" placeholder="09123456789" value="<?= e($old('mobile', 'contact_login')) ?>" required></label>
                        <div class="actions"><button class="secondary">دریافت کد</button></div></form></details><?php endif; ?>
            <?php endif; ?>
        </section>
        <section class="card stack contact-call" id="call">
            <h2><?= icon('call', 22) ?>نیاز به مشاورهٔ تلفنی دارید؟</h2>
            <?php if ($contact['called']): ?><p class="notice success" role="status"><b>شمارهٔ <?= fa($contact['called']) ?> ثبت شد.</b> در اولین فرصت همکاران ما با شما تماس می‌گیرند تا شما را راهنمایی کنند.</p>
            <?php else: ?><form method="post" class="stack" action="?page=contact#call"><?php form('contact_call'); ?>
                <label>شمارهٔ تماس شما<input type="tel" name="mobile" dir="ltr" inputmode="tel" autocomplete="tel" maxlength="32" placeholder="09123456789" value="<?= e($old('mobile', 'contact_call') ?: ($person['mobile'] ?? '')) ?>" required></label>
                <button class="secondary block">با من تماس بگیرید</button>
                <small class="muted">در اولین فرصت همکاران ما با شما تماس می‌گیرند تا شما را راهنمایی کنند.</small></form><?php endif; ?>
        </section>
    </div>
<?php endif; ?>
</div>
