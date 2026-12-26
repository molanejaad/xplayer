<?php if (!isset($chats)) { http_response_code(404); exit; }
if ($chats['notice'] !== ''): ?><p class="notice success" role="status"><?= e($chats['notice']) ?></p><?php endif;
if ($chat = $chats['chat']): $chatId = (int) $chat['id']; ?>
    <p><a href="?page=messages">پیام‌ها</a></p>
    <div class="page-head"><div><h1><?= e($chat['label']) ?></h1><p><?= e($chat['course']) ?> · <?= $chat['waiting'] ? '<span class="badge warn">در انتظار جواب</span>' : '<span class="badge live">بدون پیام بی‌جواب</span>' ?></p></div></div>
    <div class="dash-row">
        <section class="card stack"><?php messageThread($chats['thread'], true, '?page=message-image&id=', 'دانشجو', 'شما'); ?>
            <form method="post" enctype="multipart/form-data" class="stack" action="?page=messages&amp;id=<?= $chatId ?>" data-ticket-form><?php form('chat_answer', ['id' => $chatId]); ?>
                <?php messageField('جواب شما', REPLY_LENGTH, 5, $error && ($_POST['action'] ?? '') === 'chat_answer' && is_string($_POST['message'] ?? null) ? $_POST['message'] : '', true); ?>
                <?php ticketImagesField(); ?>
                <div class="actions"><button class="accent">فرستادن جواب</button></div></form></section>
        <section class="card stack crm-ticket-side"><h2>دانشجو</h2>
            <p><b><?= e($chat['label']) ?></b><?php if (trim($chat['viewer_contact']) !== ''): ?><br><bdi class="muted"><?= e($chat['viewer_contact']) ?></bdi><?php endif; ?></p>
            <p><a href="?page=license&amp;id=<?= (int) $chat['license_id'] ?>">لایسنس این دانشجو</a><br><a href="?page=courses&amp;course=<?= (int) $chat['course_id'] ?>"><?= e($chat['course']) ?></a></p>
            <?php if (!$chat['messages']): ?><p class="notice">پیام دادن برای این دوره خاموش است. دانشجو جواب شما را می‌بیند ولی پیام تازه نمی‌تواند بفرستد.</p><?php endif; ?>
            <div class="actions"><?php if ($chat['waiting']): ?><form method="post" action="?page=messages&amp;id=<?= $chatId ?>"><?php form('chat_done', ['id' => $chatId]); ?><button class="secondary small">جواب لازم نیست</button></form><?php endif; ?>
                <form method="post" action="?page=messages&amp;id=<?= $chatId ?>" data-confirm="این گفت‌وگو و همهٔ پیام‌هایش برای همیشه حذف شود؟ دانشجو هم دیگر آن را نمی‌بیند."><?php form('chat_delete', ['id' => $chatId]); ?><button class="plain small danger-text">حذف گفت‌وگو</button></form></div></section>
    </div>
<?php else:
$link = static fn (array $change): string => e('?' . http_build_query(array_filter($change + ['page' => 'messages', 'state' => $chats['answered'] ? 'answered' : '', 'course' => $chats['course']])));
?>
<div class="page-head"><div><h1>پیام‌ها</h1><p>گفت‌وگوی خصوصی دانشجوها با شما. هر دانشجو فقط پیام‌های خودش را می‌بیند.</p></div></div>
<?php if (!$chats['on'] && !array_sum($chats['counts']) && !$chats['course']): ?>
    <div class="card empty big"><?= icon('mail', 36) ?><h2>پیام دادن هنوز برای هیچ دوره‌ای روشن نیست</h2>
        <p>در صفحهٔ دوره، «تنظیمات دوره» را باز کنید و «دانشجوها بتوانند به من پیام بدهند» را روشن کنید.</p>
        <a class="button" href="?page=courses">رفتن به دوره‌ها</a></div>
<?php else: ?>
    <div class="question-filters">
        <nav class="crm-filters" aria-label="فیلتر پیام‌ها">
            <a href="<?= $link(['state' => '']) ?>"<?= $chats['answered'] ? '' : ' aria-current="true"' ?>>بدون جواب (<?= fa($chats['counts']['waiting']) ?>)</a>
            <a href="<?= $link(['state' => 'answered']) ?>"<?= $chats['answered'] ? ' aria-current="true"' : '' ?>>جواب داده‌شده (<?= fa($chats['counts']['answered']) ?>)</a>
        </nav>
        <?php if (count($chats['courses']) > 1): ?><form method="get"><input type="hidden" name="page" value="messages"><?php if ($chats['answered']): ?><input type="hidden" name="state" value="answered"><?php endif; ?>
            <select name="course" aria-label="دوره" data-submit-on-change><option value="">همهٔ دوره‌ها</option><?php foreach ($chats['courses'] as $courseId => $title): ?><option value="<?= (int) $courseId ?>"<?= (int) $courseId === $chats['course'] ? ' selected' : '' ?>><?= e($title) ?></option><?php endforeach; ?></select>
            <noscript><button class="secondary small">نمایش</button></noscript></form><?php endif; ?>
    </div>
    <?php if (!$chats['rows']): ?><div class="card empty big"><?= icon($chats['answered'] ? 'mail' : 'check', 36) ?><h2><?= $chats['answered'] ? 'هنوز به پیامی جواب نداده‌اید' : 'پیام بی‌جوابی نیست' ?></h2></div>
    <?php else: ?><section class="card"><ul class="wallet-entries chat-list"><?php foreach ($chats['rows'] as $item): ?>
        <li><span><a href="?page=messages&amp;id=<?= (int) $item['id'] ?>"><b><?= e($item['label']) ?></b></a> <span class="muted">· <?= e($item['course']) ?></span><small><?= e(ticketExcerpt((string) $item['body'], 110)) ?></small></span><span class="muted"><?= faDay((int) $item['updated_at']) ?></span></li>
    <?php endforeach; ?></ul></section><?php endif; ?>
    <?php if ($chats['number'] > 1 || $chats['more']): ?><div class="actions">
        <?php if ($chats['number'] > 1): ?><a class="button secondary small" href="<?= $link(['p' => $chats['number'] - 1]) ?>">صفحهٔ قبل</a><?php endif; ?>
        <?php if ($chats['more']): ?><a class="button secondary small" href="<?= $link(['p' => $chats['number'] + 1]) ?>">صفحهٔ بعد</a><?php endif; ?>
    </div><?php endif; ?>
<?php endif; endif; ?>
