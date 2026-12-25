<?php
declare(strict_types=1);

/** The announcement window: the same card for the viewer and for the teacher's preview. */
function announcementDialog(array $config, array $item, string $dialog, bool $preview = false, bool $showOutline = true): void
{
    $newTab = $preview ? ' target="_blank" rel="noopener"' : '';
    ?>
    <dialog class="modal announce" id="<?= e($dialog) ?>-dialog" aria-labelledby="<?= e($dialog) ?>-title"<?= $preview ? '' : ' data-announcement="' . $item['course'] . '" data-csrf="' . e($_SESSION['csrf']) . '"' ?>>
        <div class="announce-body">
            <div class="announce-top"><span class="announce-tag"><?= icon('sparkle', 15) ?>دورهٔ جدید</span><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
            <h2 id="<?= e($dialog) ?>-title"><bdi><?= e($item['teacher']) ?></bdi> دورهٔ «<?= e($item['title']) ?>» را منتشر کرد</h2>
            <p>مینی‌دورهٔ این دوره را رایگان ببینید.</p>
            <a class="announce-cover" href="<?= e(miniPlayUrl($config, $item['token'])) ?>" tabindex="-1" aria-hidden="true"<?= $newTab ?><?= $preview ? '' : ' data-announcement-link="' . $item['course'] . '"' ?>><?= courseCover($config, ['id' => $item['course'], 'title' => $item['title']]) ?><span class="announce-play"><?= icon('play', 24) ?></span></a>
            <?php if ($item['outline']): ?>
                <section class="free-outline" aria-label="سرفصل‌های دوره"<?= $preview ? ' data-preview-outline' : '' ?><?= $showOutline ? '' : ' hidden' ?>>
                    <h3>سرفصل‌های دوره</h3>
                    <?php foreach ($item['outline'] as $index => $section): ?>
                        <?php if ($section['items']): ?>
                            <details>
                                <summary><span class="outline-num"><?= fa($index + 1) ?></span><b><?= e($section['title']) ?></b><small><?= fa(count($section['items'])) ?> قسمت</small></summary>
                                <ol><?php foreach ($section['items'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ol>
                            </details>
                        <?php else: ?><p class="announce-section"><span class="outline-num"><?= fa($index + 1) ?></span><b><?= e($section['title']) ?></b></p><?php endif; ?>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </div>
        <div class="announce-actions">
            <a class="button accent block" href="<?= e(miniPlayUrl($config, $item['token'])) ?>"<?= $newTab ?><?= $preview ? '' : ' data-announcement-link="' . $item['course'] . '"' ?>><?= icon('play', 16) ?>تماشای رایگان مینی‌دوره<small><?= fa($item['lessons']) ?> قسمت<?= $item['seconds'] > 0 ? ' · ' . faMinutes($item['seconds']) . ' دقیقه' : '' ?></small></a>
            <button type="button" class="plain block" data-dialog-close>بعداً</button>
        </div>
    </dialog>
    <?php
}

/** Announcements the viewer has already seen: small lines above the course list. */
function announcementBar(array $config, array $items): void
{
    foreach ($items as $item): ?>
        <a class="announce-bar" href="<?= e(miniPlayUrl($config, $item['token'])) ?>" data-announcement-link="<?= $item['course'] ?>" data-csrf="<?= e($_SESSION['csrf']) ?>">
            <?= courseCover($config, ['id' => $item['course'], 'title' => $item['title']], 'tiny') ?>
            <span><b><?= e($item['title']) ?></b><small>دورهٔ جدید <bdi><?= e($item['teacher']) ?></bdi> · مینی‌دورهٔ رایگان</small></span>
            <?= icon('chevron', 18) ?>
        </a>
    <?php endforeach;
}

/** The announcement of one course, on its page in the teacher's panel. */
function announcementPanel(array $config, array $course, array $state): void
{
    $courseId = (int) $course['id'];
    $status = !$state['started'] ? 'این دوره را به مخاطب‌هایی که از شما لایسنس دارند معرفی کنید.'
        : ($state['active'] ? 'روشن' : 'متوقف') . ' · ' . fa($state['seen']) . ' لایسنس دیده · ' . fa($state['opened']) . ' لایسنس مینی‌دوره را باز کرده';
    ?>
    <section class="announce-row" id="announce">
        <span class="mini-icon"><?= icon('sparkle', 22) ?></span>
        <div><h2>اعلان دوره به مخاطب‌ها</h2><p><?= $status ?></p></div>
        <?php if ($state['started'] && $state['new'] > 0): ?><span class="badge warn"><?= fa($state['new']) ?> لایسنس جدید</span><?php endif; ?>
        <button type="button" class="secondary" data-dialog-open="announce"><?= $state['started'] ? 'مدیریت اعلان' : 'ساخت اعلان' ?></button>
    </section>
    <dialog class="modal" id="announce-dialog" aria-labelledby="announce-title">
        <div class="announce-body stack">
            <div class="modal-head"><h2 id="announce-title">اعلان دوره به مخاطب‌ها</h2><button type="button" class="icon-button" data-dialog-close aria-label="بستن">✕</button></div>
            <p class="muted">هر مخاطب با ورود به پلیر، یک پنجره با معرفی این دوره و مینی‌دورهٔ رایگانش می‌بیند. کسی که خود این دوره را دارد، آن را نمی‌بیند.</p>
            <?php if (!$state['minis']): ?>
                <p class="notice">برای اعلان، اول باید مینی‌دورهٔ این دوره حداقل یک قسمت آماده داشته باشد.<?= $course['mini'] ? ' قسمت را اضافه کنید یا تا آماده شدن ویدئو صبر کنید.' : '' ?></p>
                <?php if (!$course['mini']): ?><form method="post"><?php form('mini_create', ['course' => $courseId]); ?><button class="accent block"><?= icon('plus', 16) ?>ساخت مینی‌دوره</button></form><?php endif; ?>
            <?php else: ?>
                <form method="post" class="stack" data-announce-form id="announce-form">
                    <?php form('announce_send', ['id' => $courseId]); ?>
                    <fieldset class="announce-minis">
                        <legend>کدام مینی‌دوره نشان داده شود؟</legend>
                        <?php foreach ($state['minis'] as $mini): $miniId = (int) $mini['id']; ?>
                            <label><input type="radio" name="mini" value="<?= $miniId ?>"<?= checked($miniId === $state['chosen']) ?>><span><b><?= e($mini['title']) ?></b><small><?= $mini['free_announce'] ? 'مخصوص اعلان' : 'مینی‌دورهٔ همین دوره' ?> · <?= fa((int) $mini['lessons']) ?> قسمت آماده</small></span></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label class="check"><input type="checkbox" name="outline" value="1"<?= checked($state['show_outline']) ?>> <span>نمایش سرفصل‌های دوره در پنجره</span></label>
                </form>
                <?php if ($course['announce_mini'] && !in_array((int) $course['announce_mini']['id'], array_map('intval', array_column($state['minis'], 'id')), true)): ?>
                    <p class="muted small-text">مینی‌دورهٔ مخصوص اعلان هنوز قسمت آماده‌ای ندارد. وقتی ویدئویش آماده شد، همین‌جا قابل انتخاب می‌شود.</p>
                <?php elseif (!$course['announce_mini'] && $course['mini']): ?>
                    <form method="post"><?php form('mini_announce', ['course' => $courseId]); ?><button class="plain"><?= icon('plus', 16) ?>ساخت یک مینی‌دورهٔ تازه مخصوص اعلان</button></form>
                <?php endif; ?>
                <div class="announce-count">
                    <p>از <b><?= fa($state['total']) ?></b> لایسنس، برای <b><?= fa($state['sent']) ?></b> تا قبلاً ارسال شده.</p>
                    <small class="muted">اعلان این دوره برای هر لایسنس فقط یک بار می‌رود. هر مخاطب از شما حداکثر روزی یک پنجره می‌بیند.</small>
                </div>
                <?php foreach ($state['previews'] as $item): ?>
                    <button type="button" class="secondary block" data-dialog-open="announce-preview-<?= $item['mini_id'] ?>" data-announce-preview="<?= $item['mini_id'] ?>"<?= $item['mini_id'] === $state['chosen'] ? '' : ' hidden' ?>><?= icon('eye', 18) ?>پیش‌نمایش پنجرهٔ مخاطب</button>
                <?php endforeach; ?>
                <?php if ($state['new'] > 0): ?>
                    <button class="accent block" form="announce-form" data-confirm-click="اعلان برای <?= fa($state['new']) ?> لایسنس ارسال شود؟ برای هر لایسنس فقط یک بار می‌رود."><?= $state['started'] ? 'ارسال برای ' . fa($state['new']) . ' لایسنس جدید' : 'ارسال برای ' . fa($state['new']) . ' لایسنس' ?></button>
                <?php else: ?><button type="button" class="accent block" disabled><?= $state['total'] ? 'برای همه ارسال شده' : 'هنوز لایسنسی برای ارسال نیست' ?></button><?php endif; ?>
                <?php if ($state['started']): ?>
                    <button class="secondary block" form="announce-form" name="action" value="announce_choose" data-announce-choose hidden>ذخیرهٔ تغییرات بدون ارسال</button>
                    <form method="post"><?php form($state['active'] ? 'announce_stop' : 'announce_start', ['id' => $courseId]); ?><button class="plain block"><?= $state['active'] ? 'توقف اعلان' : 'روشن کردن دوباره' ?></button></form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </dialog>
    <?php foreach ($state['previews'] as $item) announcementDialog($config, $item, 'announce-preview-' . $item['mini_id'], true, $state['show_outline']);
}
