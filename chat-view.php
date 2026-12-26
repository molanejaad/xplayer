<?php if (!isset($studentChat)) { http_response_code(404); exit; }
// The student's conversation. ui.js shows the .chat-box part in a window over the player, so the video is not interrupted.
$chatAddress = '?page=chat&amp;course=' . (int) $studentChat['id'] . ($id ? '&amp;id=' . $id : '');
?>
<div class="chat-page">
    <p><a href="?page=watch&amp;<?= $id ? 'id=' . $id : 'course=' . (int) $studentChat['id'] ?>#lesson">برگشت به دوره</a></p>
    <section class="card stack chat-box" data-chat-box>
        <div><h1><?= $studentChat['messages'] ? 'پیام به مدرس' : 'پیام‌های شما و مدرس' ?></h1><p class="muted"><?= e($studentChat['title']) ?> · فقط شما و مدرس این گفت‌وگو را می‌بینید.</p></div>
        <?php if ($studentChat['thread']) messageThread($studentChat['thread'], false, '?page=message-image&id=', 'شما', 'مدرس'); ?>
        <?php if ($error): ?><p role="alert" class="notice error"><?= e($error) ?></p>
        <?php elseif ($studentChat['notice'] !== ''): ?><p class="notice success" role="status"><?= e($studentChat['notice']) ?></p><?php endif; ?>
        <?php if ($studentChat['messages']): ?><form method="post" enctype="multipart/form-data" class="stack" action="<?= $chatAddress ?>" data-ticket-form><?php form('chat_send'); ?>
            <?php messageField($studentChat['thread'] ? 'پیام تازه' : 'پیام شما', MESSAGE_LENGTH, 4, $error && is_string($_POST['message'] ?? null) ? $_POST['message'] : '', true); ?>
            <?php ticketImagesField(); ?>
            <div class="actions"><button class="accent">فرستادن پیام</button></div></form>
        <?php else: ?><p class="muted">مدرس ارسال پیام برای این دوره را بسته است. پیام‌های قبلی همین‌جا می‌مانند.</p><?php endif; ?>
    </section>
</div>
