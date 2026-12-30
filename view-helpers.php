<?php
declare(strict_types=1);

// Small pieces of HTML that the panel, the player and the CRM share.

function checked(bool $enabled): string
{
    return $enabled ? ' checked' : '';
}

/** Persian digits for display. */
function fa(int|string $value): string
{
    return strtr((string) $value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

/** The length of one video, as a player shows it: ۱۲:۰۵ or ۱:۰۲:۰۵. */
function videoLength(int $seconds): string
{
    $hours = intdiv($seconds, 3600);
    return fa($hours ? sprintf('%d:%02d:%02d', $hours, intdiv($seconds, 60) % 60, $seconds % 60) : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60));
}

/** The length of many videos together: «۲ ساعت و ۵ دقیقه». */
function totalLength(int $seconds): string
{
    $minutes = max(1, (int) round($seconds / 60));
    return implode(' و ', array_filter([
        $minutes >= 60 ? fa(intdiv($minutes, 60)) . ' ساعت' : '',
        $minutes % 60 ? fa($minutes % 60) . ' دقیقه' : '',
    ]));
}

function videoSize(int $bytes): string
{
    $megabytes = max(1, (int) round($bytes / 1048576));
    return $megabytes < 1024 ? fa($megabytes) . ' مگابایت' : gigabytes($bytes);
}

/** Total length and size of the videos among these lessons, as texts to show; nothing for what isn't known. */
function videoTotals(array $lessons): array
{
    $videos = array_filter($lessons, fn ($lesson) => $lesson['kind'] === 'upload' && $lesson['video_status'] !== 'failed');
    $seconds = (int) array_sum(array_column($videos, 'duration_seconds'));
    $bytes = (int) array_sum(array_column($videos, 'size_bytes'));
    return ['length' => $seconds ? totalLength($seconds) : '', 'size' => $bytes ? videoSize($bytes) : ''];
}

function sparkline(array $values): string
{
    $max = max(1, ...$values);
    $count = max(2, count($values));
    $points = [];
    foreach (array_values($values) as $i => $value) {
        $points[] = round($i * 100 / ($count - 1), 2) . ',' . round(30 - $value / $max * 26, 2);
    }
    $line = 'M' . implode(' L', $points);
    return '<svg class="spark" viewBox="0 0 100 32" preserveAspectRatio="none" aria-hidden="true"><path class="spark-area" d="' .
        $line . ' L100,32 L0,32 Z"/><path class="spark-line" d="' . $line . '" vector-effect="non-scaling-stroke"/></svg>';
}

function delta(int $now, int $before): string
{
    if ($now === $before) return '<span class="delta flat">بدون تغییر</span>';
    if ($before === 0) return '<span class="delta up">جدید</span>';
    $percent = (int) round(($now - $before) / $before * 100);
    return '<span class="delta ' . ($percent >= 0 ? 'up' : 'down') . '">' . ($percent >= 0 ? '▲ ' : '▼ ') . fa(abs($percent)) . '٪</span>';
}

function watchHours(int $seconds): string
{
    if ($seconds < 3600) return fa((int) round($seconds / 60)) . '<small>دقیقه</small>';
    $hours = $seconds / 3600;
    return fa($hours >= 100 ? (int) round($hours) : str_replace('.', '٫', (string) round($hours, 1))) . '<small>ساعت</small>';
}

function agentName(string $agent): string
{
    $browser = match (true) {
        str_contains($agent, 'Edg/') => 'Edge', str_contains($agent, 'OPR/') => 'Opera', str_contains($agent, 'Firefox/') => 'Firefox',
        str_contains($agent, 'Chrome/') => 'Chrome', str_contains($agent, 'Safari/') => 'Safari', default => 'مرورگر',
    };
    $system = match (true) {
        str_contains($agent, 'Android') => 'Android', str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
        str_contains($agent, 'Windows') => 'Windows', str_contains($agent, 'Mac OS') => 'macOS', str_contains($agent, 'Linux') => 'Linux',
        default => '',
    };
    return $browser . ($system !== '' ? ' · ' . $system : '');
}

// Full brand logo. $dark picks the white version for navy backgrounds.
function brandLogo(bool $dark = false, string $class = ''): string
{
    $file = $dark ? 'videro-logo-light.png' : 'videro-logo.png';
    return '<img class="logo' . ($class !== '' ? " $class" : '') . '" src="' . assetUrl($file) . '" alt="ویدرو" width="802" height="240">';
}

// An image in assets/ with its change time in the address, so browsers fetch a replaced file (a new logo) at once.
function assetUrl(string $file): string
{
    return 'assets/' . $file . '?v=' . (int) @filemtime(__DIR__ . '/assets/' . $file);
}

/** Inline stroke icon. */
function icon(string $name, int $size = 20): string
{
    static $paths = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'book' => '<path d="M5 4.5A1.5 1.5 0 0 1 6.5 3H19v15H6.5A1.5 1.5 0 0 0 5 19.5v0A1.5 1.5 0 0 0 6.5 21H19"/><path d="M5 4.5v15"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.7-8.7M17 6l2.5 2.5M14.5 8.5l2 2"/>',
        'layers' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/>',
        'wallet' => '<path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18v3"/><rect x="4" y="8" width="17" height="12" rx="2.5"/><path d="M21 12h-4a2 2 0 0 0 0 4h4"/><path d="M4 7.5V17"/>',
        'plug' => '<path d="M9 3v5M15 3v5M7 8h10v3a5 5 0 0 1-10 0V8ZM12 16v5"/>',
        'play' => '<path d="M7 4.5v15a1 1 0 0 0 1.5.9l12-7.5a1 1 0 0 0 0-1.8l-12-7.5A1 1 0 0 0 7 4.5Z"/>',
        'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l-5-5 5-5M5 12h11"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7.5 8 5.5 8-5.5"/>',
        'chat' => '<path d="M4 5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5v10a1.5 1.5 0 0 1-1.5 1.5H10l-4 3.5V17h-.5A1.5 1.5 0 0 1 4 15.5Z"/><path d="M8 9h8M8 12.5h5"/>',
        'call' => '<path d="M6.5 3.5h2.6l1.5 4-2 1.6a12 12 0 0 0 6.3 6.3l1.6-2 4 1.5v2.6a2 2 0 0 1-2.2 2A16.5 16.5 0 0 1 4.500 5.700a2 2 0 0 1 2-2.200Z"/>',
        'question' => '<path d="M4 5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5v10a1.5 1.5 0 0 1-1.5 1.5H10l-4 3.5V17h-.5A1.5 1.5 0 0 1 4 15.5Z"/><path d="M10 8.7a2 2 0 1 1 2.8 1.8c-.5.3-.8.6-.8 1.2M12 13.9v.1"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'move' => '<path d="M12 3v18M8 7l4-4 4 4M8 17l4 4 4-4"/>',
        'grip' => '<circle cx="9" cy="6" r="1.2"/><circle cx="15" cy="6" r="1.2"/><circle cx="9" cy="12" r="1.2"/><circle cx="15" cy="12" r="1.2"/><circle cx="9" cy="18" r="1.2"/><circle cx="15" cy="18" r="1.2"/>',
        'edit' => '<path d="m14 6 4 4M4 20l5-1L20 8l-4-4L5 15l-1 5Z"/>',
        'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 4H6a2 2 0 0 0-2 2v10"/>',
        'box' => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M7 10h10M7 14h6"/>',
        'lock' => '<rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'video' => '<rect x="3" y="5" width="13" height="14" rx="2"/><path d="m16 10 5-3v10l-5-3"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'text' => '<path d="M5 6h14M5 11h14M5 16h9"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4-4"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'phone' => '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M11 18.5h2"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'exam' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M8.5 12l2 2 4-4M8.5 17h7"/>',
        'eye' => '<path d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M4 4l16 16M9.9 5.3A9 9 0 0 1 12 5c6 0 9.5 7 9.5 7a17 17 0 0 1-3 3.8M6.2 7.2A16.5 16.5 0 0 0 2.5 12S6 19 12 19a9 9 0 0 0 4.3-1.1M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'trend' => '<path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        'monitor' => '<rect x="2.5" y="4" width="19" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'shield' => '<path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6l-7-3Z"/><path d="m9 12 2 2 4-4"/>',
        'drop' => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11Z"/>',
        'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7 7 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2Z"/>',
        'alert' => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'download' => '<path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19h14"/>',
        'upload' => '<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5M5 19h14"/>',
        'gift' => '<rect x="3" y="8" width="18" height="5" rx="1"/><path d="M5 13v8h14v-8M12 8v13M12 8c-1.5-3.5-6-4-6-1s4 1 6 1zm0 0c1.5-3.5 6-4 6-1s-4 1-6 1z"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="m21 16-5-5-9 9"/>',
        'sparkle' => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'chevron' => '<path d="m9 6 6 6-6 6"/>',
    ];
    return '<svg class="icon" aria-hidden="true" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ($paths[$name] ?? '') . '</svg>';
}

function faDay(int $time): string
{
    return '<time datetime="' . gmdate('c', $time) . '" data-fa-day>' . gmdate('Y-m-d', $time) . '</time>';
}

/** What a plan that ended means for the publisher's videos. */
function planEndedText(array $wallet, bool $videos): string
{
    if ($videos) {
        return (planClosesCourses($wallet) ? 'دوره‌ها برای خریدارها بسته است و آپلود و ساخت لایسنس هم تا تمدید باز نمی‌شود. '
            : 'آپلود و ساخت لایسنس بسته شد و از فردا دوره‌ها هم برای خریدارها بسته می‌شوند. ') . (planKeepUntil($wallet) > time()
            ? 'ویدئوها تا ' . faDay(planKeepUntil($wallet)) . ' نگه داشته می‌شوند؛ بعد از آن ممکن است حذف شوند.'
            : 'مهلت نگهداری ویدئوها هم گذشته است و هر زمان ممکن است حذف شوند. برای نگه داشتنشان همین حالا تمدید کنید.');
    }
    return (int) ($wallet['videos_deleted_at'] ?? 0) > (int) $wallet['plan_expires']
        ? 'ویدئوهای شما در ' . faDay((int) $wallet['videos_deleted_at']) . ' به‌خاطر تمدید نشدن پلن حذف شدند. دوره‌ها و لایسنس‌ها سر جایشان هستند؛ بعد از خرید پلن می‌توانید ویدئوها را دوباره آپلود کنید.'
        : (planClosesCourses($wallet) ? 'دوره‌ها برای خریدارها بسته است و آپلود هم تا تمدید باز نمی‌شود.' : 'از فردا دوره‌ها برای خریدارها بسته می‌شوند.');
}

/** The notice above every page of a teacher whose courses are closed, or will be tomorrow. */
function planEndedNotice(int $publisher, array $wallet): string
{
    $buyers = (int) query('SELECT COUNT(*) FROM licenses WHERE publisher_id=? AND enabled=1', [$publisher])->fetchColumn();
    $button = ' <a class="button accent small" href="?page=plan">' . (planRenewPrice($wallet) === null ? 'خرید پلن' : 'تمدید پلن') . '</a>';
    $body = planClosesCourses($wallet)
        ? '<b>پلن شما تمام شده و دوره‌هایتان ' . ($buyers ? 'برای ' . fa($buyers) . ' خریدار ' : '') . 'بسته است.</b> بعد از خرید پلن، همه‌چیز همان لحظه باز می‌شود؛ کلیدها و دستگاه‌های خریدارها عوض نمی‌شوند.'
        : '<b>پلن شما امروز تمام شد.</b> اگر تمدید نشود، از فردا دوره‌هایتان ' . ($buyers ? 'برای ' . fa($buyers) . ' خریدار ' : 'برای خریدارها ') . 'بسته می‌شود.';
    return '<div class="notice error plan-ended"><p>' . $body . '</p>' . $button . '</div>';
}

/** «شروع رایگان»: the offer for a teacher who never had a plan, or what is left of it while it runs. */
function trialBox(int $publisher, array $wallet, array $used): void
{
    if (trialOffered($wallet)): ?>
        <section class="card trial-box">
            <span class="trial-icon"><?= icon('gift', 26) ?></span>
            <div><h2>رایگان شروع کنید</h2><p><?= fa(TRIAL_GB) ?> گیگابایت فضا و <?= fa(TRIAL_LICENSES) ?> لایسنس، برای <?= fa(TRIAL_DAYS) ?> روز. چیزی از کیف پول کم نمی‌شود.</p></div>
            <form method="post" action="?page=dashboard"><?php form('trial_start'); ?>
                <?php if (termsAccepted($publisher) === null): ?><label class="check small-text"><input type="checkbox" name="terms" value="<?= TERMS_VERSION ?>" required> <span><a href="?page=terms" target="_blank" rel="noopener">قوانین ویدرو</a> را قبول دارم.</span></label><?php endif; ?>
                <button class="accent">فعال کردن</button></form>
        </section>
    <?php elseif (onTrial($wallet) && planActive($wallet)): ?>
        <section class="card trial-box">
            <span class="trial-icon"><?= icon('gift', 26) ?></span>
            <div><h2>شروع رایگان شما فعال است</h2><p><b><?= fa(daysLeft((int) $wallet['plan_expires'])) ?> روز</b> مانده · <b><?= fa((int) $wallet['free_licenses']) ?> لایسنس</b> مانده · <b><?= gigabytes(max(0, (int) $wallet['plan_gb'] * GIGABYTE - array_sum($used))) ?></b> جا</p>
                <small class="muted">با خرید پلن، همهٔ دوره‌ها و لایسنس‌هایتان سر جایشان می‌مانند.<?php if (devicesHeld($publisher)): ?> تا اولین شارژ کیف پول، هر لایسنس حداکثر روی <?= fa(LICENSE_DEVICES) ?> دستگاه باز می‌شود.<?php endif; ?></small></div>
            <a class="button secondary" href="?page=plan#plans">خرید پلن</a>
        </section>
    <?php endif;
}

/** The publisher's plan: size, time left and how full it is. $used comes from storageUsed(). */
function storageMeter(array $wallet, array $used): void
{
    $total = array_sum($used);
    if ($wallet['plan_gb'] === null) {
        echo '<p>', $wallet['exempt'] ? 'حساب شما به پلن نیاز ندارد.' : 'هنوز پلنی ندارید. برای آپلود ویدئو یک پلن بگیرید.', ' ویدئوهای شما ', gigabytes($total), ' فضا گرفته‌اند.</p>';
        return;
    }
    $active = planActive($wallet);
    $expires = (int) $wallet['plan_expires'];
    echo '<div class="row"><b>', fa((int) $wallet['plan_gb']), ' گیگابایت</b><span class="badge ', $active ? 'live' : 'warn', '">', $active ? 'فعال' : 'تمام شده', '</span></div>';
    echo '<p>', $active ? fa(daysLeft($expires)) . ' روز مانده · تا ' . faDay($expires)
        : 'در ' . faDay($expires) . ' تمام شد. ' . planEndedText($wallet, $used['videos'] > 0), '</p>';
    storageBar($total, (int) $wallet['plan_gb']);
    echo '<p class="muted">', gigabytes($total), ' از ', fa((int) $wallet['plan_gb']), ' گیگابایت',
        $used['held'] > 0 ? '؛ ' . gigabytes($used['held']) . ' آن مال ویدئوهای حذف‌شده است و ۳۰ روز بعد از حذف آزاد می‌شود' : '', '</p>';
}

function storageBar(int $used, int $gb): void
{
    $percent = min(100, round($used / max(1, $gb * GIGABYTE) * 100, 1));
    echo '<progress class="wallet-storage', $percent > 90 ? ' full' : '', '" max="100" value="', $percent, '" aria-label="فضای مصرف‌شده"></progress>';
}
