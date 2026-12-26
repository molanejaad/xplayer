<?php if (!defined('CRM_PAGES')) { http_response_code(404); exit; }

function crmPhone(string $mobile): string
{
    return '<a class="crm-phone" href="tel:' . e($mobile) . '">' . fa($mobile) . '</a> <button type="button" class="icon-button" data-copy-text="' . e($mobile) . '" title="کپی شماره" aria-label="کپی شماره">' . icon('copy', 16) . '</button>';
}

function crmPerson(array $item): string
{
    return $item['teacher_id'] ? '<a href="?page=teacher&amp;id=' . (int) $item['teacher_id'] . '">مدرس</a>' : 'مخاطب';
}

if ($page === 'tickets'): ?>
    <div class="page-head"><div><h1>تیکت‌ها</h1><p>پیام‌های بخش «ارتباط با ما» و پنل مدرس‌ها.</p></div></div>
    <nav class="crm-filters" aria-label="فیلتر تیکت‌ها"><?php foreach (CRM_TICKET_STATES as $value => $label): ?><a href="?page=tickets<?= $value === '' ? '' : '&amp;state=' . $value ?>"<?= $value === $data['state'] ? ' aria-current="true"' : '' ?>><?= $label ?> (<?= fa($data['counts'][$value]) ?>)</a><?php endforeach; ?></nav>
    <?php if (!$data['rows']): ?><div class="card empty big"><?= icon($data['state'] === '' ? 'check' : 'chat', 36) ?><h2><?= $data['state'] === '' ? 'تیکت بی‌جوابی نیست' : 'چیزی در این بخش نیست' ?></h2></div>
    <?php else: ?><div class="table-card crm-scroll"><table class="crm-table">
        <thead><tr><th>تیکت</th><th>فرستنده</th><th>آخرین پیام</th></tr></thead>
        <tbody><?php foreach ($data['rows'] as $item): ?><tr>
            <td class="crm-wrap"><a href="?page=ticket&amp;id=<?= (int) $item['id'] ?>"><b><?= e(TICKET_TOPICS[$item['topic']] ?? 'تیکت') ?></b></a><small><?= e(ticketExcerpt($item['body'], 110)) ?></small></td>
            <td><?= e($item['teacher'] ?? $item['name']) ?><small><?= crmPerson($item) ?></small></td>
            <td><?= crmTime($item['updated_at']) ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php crmPager($data['number'], $data['more'], array_filter(['page' => 'tickets', 'state' => $data['state']])); ?><?php endif; ?>

<?php elseif ($page === 'ticket'): $ticket = $data['ticket']; $ticketId = (int) $ticket['id']; ?>
    <p><a href="?page=tickets">تیکت‌ها</a></p>
    <div class="page-head"><div><h1><?= e(TICKET_TOPICS[$ticket['topic']] ?? 'تیکت') ?></h1><p>تیکت <?= fa($ticketId) ?> · <?= ticketState($ticket) ?></p></div></div>
    <div class="dash-row">
        <section class="card stack"><?php ticketThread($data['messages'], true); ?>
            <form method="post" enctype="multipart/form-data" class="stack" data-ticket-form><?php form('ticket_answer', ['id' => $ticketId]); ?>
                <label>جواب شما<textarea name="message" rows="6" maxlength="<?= TICKET_LENGTH ?>" required data-or-image><?= $error && ($_POST['action'] ?? '') === 'ticket_answer' && is_string($_POST['message'] ?? null) ? e($_POST['message']) : '' ?></textarea></label>
                <?php ticketImagesField(); ?>
                <div class="actions"><button class="accent">ثبت جواب</button></div></form></section>
        <section class="card stack crm-ticket-side"><h2><?= e($ticket['teacher'] ?? $ticket['name']) ?></h2>
            <p><?= crmPhone($ticket['teacher_mobile'] ?? $ticket['mobile']) ?></p>
            <p class="muted"><?= $ticket['teacher_id'] ? '<a href="?page=teacher&amp;id=' . (int) $ticket['teacher_id'] . '">پروندهٔ مدرس</a>' : 'مخاطب عادی؛ هنوز عضو نشده' ?></p>
            <?php if ($data['others']): ?><h3>تیکت‌های دیگرش</h3><ul class="wallet-entries"><?php foreach ($data['others'] as $other): ?><li><span><a href="?page=ticket&amp;id=<?= (int) $other['id'] ?>"><?= e(TICKET_TOPICS[$other['topic']] ?? 'تیکت') ?></a><small><?= crmTime($other['created_at'], false) ?></small></span><span><?= ticketState($other) ?></span></li><?php endforeach; ?></ul><?php endif; ?>
            <div class="actions"><form method="post"><?php form($ticket['closed_at'] === null ? 'ticket_close' : 'ticket_open', ['id' => $ticketId]); ?><button class="secondary small"><?= $ticket['closed_at'] === null ? 'بستن تیکت' : 'باز کردن دوباره' ?></button></form>
                <form method="post" data-confirm="این تیکت و همهٔ پیام‌هایش برای همیشه حذف شود؟"><?php form('ticket_delete', ['id' => $ticketId]); ?><button class="plain small danger-text">حذف تیکت</button></form></div></section>
    </div>

<?php else: ?>
    <div class="page-head"><div><h1>فهرست شماره‌ها</h1><p><?= fa($data['count']) ?> نفر که تیکت زده‌اند یا تماس خواسته‌اند. کسانی که فقط مشکل دورهٔ خریده‌شده دارند اینجا نیستند.</p></div>
        <a class="button secondary" href="?page=contacts&amp;export=1">خروجی اکسل</a></div>
    <form method="get" class="crm-search"><input type="hidden" name="page" value="contacts"><input type="hidden" name="filter" value="<?= e($data['filter']) ?>">
        <label class="search-field"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($data['search']) ?>" maxlength="100" placeholder="نام یا شمارهٔ همراه" aria-label="جست‌وجوی شماره"></label><button class="secondary">جست‌وجو</button></form>
    <nav class="crm-filters" aria-label="فیلتر شماره‌ها"><?php foreach (CRM_CONTACT_FILTERS as $value => $label): ?><a href="?<?= e(http_build_query(array_filter(['page' => 'contacts', 'filter' => $value, 'q' => $data['search']]))) ?>"<?= $value === $data['filter'] ? ' aria-current="true"' : '' ?>><?= $label ?><?= $value === 'call' && $badges['contacts'] ? ' (' . fa($badges['contacts']) . ')' : '' ?></a><?php endforeach; ?></nav>
    <?php if (!$data['rows']): ?><div class="card empty big"><?= icon('call', 36) ?><h2>شماره‌ای در این بخش نیست</h2></div>
    <?php else: ?><div class="table-card crm-scroll"><table class="crm-table">
        <thead><tr><th>نام</th><th>شماره</th><th>چه می‌خواست</th><th>وضعیت</th><th>آخرین پیام</th><th></th></tr></thead>
        <tbody><?php foreach ($data['rows'] as $item): $name = $item['name'] !== '' ? $item['name'] : (string) $item['teacher']; $calling = $item['call_asked_at'] !== null && $item['call_done_at'] === null; ?><tr>
            <td><?= $name !== '' ? e($name) : '<span class="muted">بدون نام</span>' ?></td>
            <td><?= crmPhone($item['mobile']) ?><?php if (!$item['verified']): ?><small>تأیید نشده با کد</small><?php endif; ?></td>
            <td><?php if ($item['ticket_id']): ?><a href="?page=ticket&amp;id=<?= (int) $item['ticket_id'] ?>"><?= e(TICKET_TOPICS[$item['topic']] ?? 'تیکت') ?></a><?php endif; ?><?php if ($calling): ?> <span class="badge warn">منتظر تماس</span><?php elseif ($item['call_done_at'] !== null): ?> <span class="badge">تماس گرفته شد</span><?php endif; ?></td>
            <td><?php if ($item['teacher_id']): ?><a href="?page=teacher&amp;id=<?= (int) $item['teacher_id'] ?>"><?= contactStage($item) ?></a><?php else: ?><?= contactStage($item) ?><?php endif; ?></td>
            <td><?= crmTime($item['last_at'], false) ?></td>
            <td><div class="actions crm-row-actions"><?php if ($calling): ?><form method="post"><?php form('contact_called', ['mobile' => $item['mobile']]); ?><button class="secondary small">تماس گرفتم</button></form><?php endif; ?>
                <form method="post" data-confirm="این شماره و همهٔ تیکت‌هایش برای همیشه حذف شود؟"><?php form('contact_delete', ['mobile' => $item['mobile']]); ?><button class="icon-button danger-text" title="حذف" aria-label="حذف شماره"><?= icon('trash', 16) ?></button></form></div></td>
        </tr><?php endforeach; ?></tbody></table></div>
        <?php crmPager($data['number'], $data['more'], array_filter(['page' => 'contacts', 'filter' => $data['filter'], 'q' => $data['search']])); ?><?php endif; ?>
<?php endif;
