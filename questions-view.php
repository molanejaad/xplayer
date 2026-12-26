<?php if (!isset($questions)) { http_response_code(404); exit; }
$link = static fn (array $change): string => e('?' . http_build_query(array_filter($change + ['page' => 'questions', 'state' => $questions['answered'] ? 'answered' : '', 'course' => $questions['course']])));
$failed = $error && ($_POST['action'] ?? '') === 'question_answer' ? (int) ($_POST['id'] ?? 0) : 0; // keep what was typed
$typed = static fn (string $name, string $saved, int $id): string => e($failed === $id && is_string($_POST[$name] ?? null) ? $_POST[$name] : $saved);
?>
<div class="page-head"><div><h1>سؤال‌ها</h1><p>سؤال‌هایی که خریدارها زیر قسمت‌ها پرسیده‌اند.</p></div></div>
<?php if ($questionNotice !== ''): ?><p class="notice success" role="status"><?= e($questionNotice) ?></p><?php endif; ?>
<?php if (!$questions['on'] && !array_sum($questions['counts']) && !$questions['course']): ?>
    <div class="card empty big"><?= icon('question', 36) ?><h2>سؤال و جواب هنوز برای هیچ قسمتی روشن نیست</h2>
        <p>در صفحهٔ دوره، مداد کنار یک قسمت را بزنید و «سؤال و جواب برای این قسمت» را روشن کنید. موقع افزودن قسمت تازه هم همین گزینه هست.</p>
        <a class="button" href="?page=courses">رفتن به دوره‌ها</a></div>
<?php else: ?>
    <div class="question-filters">
        <nav class="crm-filters" aria-label="فیلتر سؤال‌ها">
            <a href="<?= $link(['state' => '']) ?>"<?= $questions['answered'] ? '' : ' aria-current="true"' ?>>بدون جواب (<?= fa($questions['counts']['waiting']) ?>)</a>
            <a href="<?= $link(['state' => 'answered']) ?>"<?= $questions['answered'] ? ' aria-current="true"' : '' ?>>جواب داده‌شده (<?= fa($questions['counts']['answered']) ?>)</a>
        </nav>
        <?php if (count($questions['courses']) > 1): ?><form method="get"><input type="hidden" name="page" value="questions"><?php if ($questions['answered']): ?><input type="hidden" name="state" value="answered"><?php endif; ?>
            <select name="course" aria-label="دوره" data-submit-on-change><option value="">همهٔ دوره‌ها</option><?php foreach ($questions['courses'] as $courseId => $title): ?><option value="<?= (int) $courseId ?>"<?= (int) $courseId === $questions['course'] ? ' selected' : '' ?>><?= e($title) ?></option><?php endforeach; ?></select>
            <noscript><button class="secondary small">نمایش</button></noscript></form><?php endif; ?>
    </div>
    <?php if (!$questions['rows']): ?><div class="card empty big"><?= icon($questions['answered'] ? 'question' : 'check', 36) ?><h2><?= $questions['answered'] ? 'هنوز به سؤالی جواب نداده‌اید' : 'سؤال بی‌جوابی نیست' ?></h2></div><?php endif; ?>
    <?php foreach ($questions['rows'] as $row): $questionId = (int) $row['id']; ?>
        <article class="card question-card" id="question-<?= $questionId ?>">
            <p class="question-meta"><b><?= e($row['label'] ?? 'لایسنس حذف‌شده') ?></b> · <a href="?page=courses&amp;course=<?= (int) $row['course_id'] ?>#lesson-<?= (int) $row['lesson_id'] ?>"><?= e($row['course']) ?> · <?= e($row['lesson']) ?></a> · <?= faDay((int) $row['asked_at']) ?><?php if (!$row['shown']): ?> <span class="badge warn">سؤال و جواب این قسمت خاموش است</span><?php endif; ?></p>
            <p class="question-text"><?= e($row['question']) ?></p>
            <?php if ($row['answered_at'] !== null): ?><div class="question-answer"><small>جواب شما</small><p><?= e($row['answer']) ?></p></div><?php endif; ?>
            <?php if ($row['answered_at'] !== null): ?><details class="more"<?= $failed === $questionId ? ' open' : '' ?>><summary>ویرایش</summary><?php endif; ?>
            <form method="post" class="stack" action="<?= $link(['p' => $questions['number']]) ?>"><?php form('question_answer', ['id' => $questionId]); ?>
                <label>جواب شما<textarea name="answer" rows="4" maxlength="<?= ANSWER_LENGTH ?>" required><?= $typed('answer', (string) $row['answer'], $questionId) ?></textarea></label>
                <?php if ($row['answered_at'] === null): ?><details class="more"<?= $failed === $questionId ? ' open' : '' ?>><summary>اصلاح متن سؤال</summary><?php endif; ?>
                <label>متن سؤال <small>همین متن برای همه نمایش داده می‌شود؛ اگر اطلاعات شخصی دارد پاکش کنید.</small><textarea name="question" rows="3" maxlength="<?= QUESTION_EDIT_LENGTH ?>" required><?= $typed('question', $row['question'], $questionId) ?></textarea></label>
                <?php if ($row['answered_at'] === null): ?></details><?php endif; ?>
                <div class="actions"><button class="accent"><?= $row['answered_at'] === null ? 'ثبت و نمایش به همه' : 'ذخیره' ?></button></div>
            </form>
            <?php if ($row['answered_at'] !== null): ?></details><?php endif; ?>
            <form method="post" class="delete-form" action="<?= $link(['p' => $questions['number']]) ?>" data-confirm="این سؤال<?= $row['answered_at'] !== null ? ' و جوابش' : '' ?> حذف شود؟"><?php form('question_delete', ['id' => $questionId]); ?><button class="plain small danger-text"><?= icon('trash', 16) ?>حذف سؤال</button></form>
        </article>
    <?php endforeach; ?>
    <?php if ($questions['number'] > 1 || $questions['more']): ?><div class="actions">
        <?php if ($questions['number'] > 1): ?><a class="button secondary small" href="<?= $link(['p' => $questions['number'] - 1]) ?>">صفحهٔ قبل</a><?php endif; ?>
        <?php if ($questions['more']): ?><a class="button secondary small" href="<?= $link(['p' => $questions['number'] + 1]) ?>">صفحهٔ بعد</a><?php endif; ?>
    </div><?php endif; ?>
<?php endif; ?>
