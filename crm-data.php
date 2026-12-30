<?php
declare(strict_types=1);

// What the CRM pages show. Income is money really received: gateway payments plus wallet charges the owner marked as
// paid directly. Gifts are counted apart, and "used" is what the teachers' wallets spent, whatever filled them.

const CRM_INCOME = "(SELECT paid_at AS at,publisher_id,CAST(amount AS SIGNED) AS amount,'gateway' AS via,CONVERT(COALESCE(ref_id,'') USING utf8mb4) AS note
        FROM wallet_payments WHERE status='paid'
    UNION ALL SELECT created_at,publisher_id,amount,'direct',CONVERT(note USING utf8mb4) FROM wallet_entries WHERE kind='crm_cash') income";
const CRM_USED_KINDS = "('license','grant','device','plan','plan_credit')";
const CRM_ROWS = 30;
const JALALI_MONTHS = [1 => 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

/** Year, month and day of the Persian calendar in Tehran. */
function jalaliDate(int $time): array
{
    [$gy, $gm, $gd] = array_map('intval', explode('-', (new DateTimeImmutable("@$time"))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y-n-j')));
    $before = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334][$gm - 1];
    $leap = $gm > 2 ? $gy + 1 : $gy;
    $days = 355666 + 365 * $gy + intdiv($leap + 3, 4) - intdiv($leap + 99, 100) + intdiv($leap + 399, 400) + $gd + $before;
    $jy = -1595 + 33 * intdiv($days, 12053);
    $days %= 12053;
    $jy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    return $days < 186 ? [$jy, 1 + intdiv($days, 31), 1 + $days % 31] : [$jy, 7 + intdiv($days - 186, 30), 1 + ($days - 186) % 30];
}

function crmTime(int|string|null $time, bool $clock = true): string
{
    if (!$time) return '—';
    [$year, $month, $day] = jalaliDate((int) $time);
    return fa(sprintf('%d/%02d/%02d', $year, $month, $day)) . ($clock ? ' ' . fa(date('H:i', (int) $time)) : '');
}

/** Number of the Tehran day a Unix time falls in, for GROUP BY. Iran has had no daylight saving since 1401. */
function crmDay(string $column): string
{
    return "FLOOR(($column+12600)/86400)";
}

/** Daily totals from $from on: metric => [day number => value]. */
function crmDaily(int $from): array
{
    $sources = [
        'income' => ['SELECT ' . crmDay('at') . ' d, SUM(amount) v FROM ' . CRM_INCOME . ' WHERE at>=? GROUP BY d'],
        'used' => ['SELECT ' . crmDay('created_at') . ' d, -SUM(amount) v FROM wallet_entries WHERE kind IN ' . CRM_USED_KINDS . ' AND created_at>=? GROUP BY d'],
        'licenses' => ['SELECT ' . crmDay('UNIX_TIMESTAMP(created_at)') . ' d, COUNT(*) v FROM licenses WHERE created_at>=FROM_UNIXTIME(?) GROUP BY d'],
        'activations' => ['SELECT ' . crmDay('UNIX_TIMESTAMP(activated_at)') . ' d, COUNT(*) v FROM activations WHERE activated_at>=FROM_UNIXTIME(?) GROUP BY d'],
    ];
    return array_map(fn (array $sql): array => array_map('intval', query($sql[0], [$from])->fetchAll(PDO::FETCH_KEY_PAIR)), $sources);
}

/** The last 12 Persian months, newest first, from daily totals. */
function crmMonthly(): array
{
    [$year, $month] = jalaliDate(time());
    $months = [];
    for ($i = 0; $i < 12; $i++) {
        $months["$year-$month"] = ['name' => JALALI_MONTHS[$month] . ' ' . fa($year), 'income' => 0, 'used' => 0, 'licenses' => 0, 'activations' => 0];
        [$firstYear, $firstMonth] = [$year, $month];
        if (--$month === 0) [$year, $month] = [$year - 1, 12];
    }
    [$gy, $gm, $gd] = jalaliToGregorian($firstYear, $firstMonth, 1);
    foreach (crmDaily(gmmktime(0, 0, 0, $gm, $gd, $gy) - 12600) as $metric => $days) {
        foreach ($days as $day => $value) {
            [$year, $month] = jalaliDate($day * 86400); // midnight UTC of that day is still the same day in Tehran
            if (isset($months["$year-$month"])) $months["$year-$month"][$metric] += $value;
        }
    }
    return array_values($months);
}

function crmOverview(): array
{
    $today = intdiv(time() + 12600, 86400);
    $daily = crmDaily(($today - 59) * 86400 - 12600);
    $trend = ['days' => [], 'units' => ['income' => 'تومان دریافتی', 'used' => 'تومان مصرف', 'licenses' => 'لایسنس ساخته شد', 'activations' => 'دستگاه فعال شد']];
    $kpi = [];
    for ($day = $today - 29; $day <= $today; $day++) $trend['days'][] = gmdate('Y-m-d', $day * 86400);
    foreach ($daily as $metric => $days) {
        $kpi[$metric] = ['now' => 0, 'before' => 0];
        for ($day = $today - 59; $day <= $today; $day++) {
            $value = $days[$day] ?? 0;
            $kpi[$metric][$day > $today - 30 ? 'now' : 'before'] += $value;
            if ($day > $today - 30) $trend[$metric][] = $value;
        }
    }
    $now = time();
    return [
        'trial' => ['on' => siteSetting('free_start', '1') === '1'] + row('SELECT COUNT(*) AS started,COALESCE(SUM(plan_started=trial_started_at AND plan_expires>?),0) AS running,
            COALESCE(SUM(plan_paid>0),0) AS bought FROM wallets WHERE trial_started_at IS NOT NULL', [$now]),
        'trend' => $trend, 'kpi' => $kpi, 'months' => crmMonthly(),
        'totals' => row("SELECT
            (SELECT COUNT(*) FROM publishers) teachers,
            (SELECT COUNT(*) FROM publishers WHERE created_at>=?) new_teachers,
            (SELECT COUNT(DISTINCT publisher_id) FROM licenses WHERE created_at>=NOW()-INTERVAL 30 DAY) working,
            (SELECT COUNT(*) FROM wallets WHERE plan_expires>?) plans,
            (SELECT COALESCE(SUM(plan_gb),0) FROM wallets WHERE plan_expires>?) plan_gb,
            (SELECT COALESCE(SUM(balance),0) FROM wallets WHERE balance>0) credit,
            (SELECT COALESCE(-SUM(balance),0) FROM wallets WHERE balance<0) debt,
            (SELECT COALESCE(SUM(amount),0) FROM wallet_entries WHERE kind='crm_gift') gifts,
            (SELECT COALESCE(SUM(free_licenses),0) FROM wallets) free_licenses,
            (SELECT COALESCE(SUM(size_bytes),0) FROM lessons WHERE kind='upload' AND (video_status IS NULL OR video_status<>'failed')) bytes,
            (SELECT COUNT(*) FROM licenses) licenses,
            (SELECT COALESCE(SUM(amount),0) FROM " . CRM_INCOME . ") income", [$now - 30 * 86400, $now, $now]),
        'debtors' => query('SELECT p.id,p.name,w.balance FROM wallets w JOIN publishers p ON p.id=w.publisher_id WHERE w.balance<0 ORDER BY w.balance LIMIT 5')->fetchAll(),
        'expiring' => query('SELECT p.id,p.name,w.plan_gb,w.plan_expires FROM wallets w JOIN publishers p ON p.id=w.publisher_id
            WHERE w.exempt=0 AND w.plan_expires BETWEEN ? AND ? ORDER BY w.plan_expires LIMIT 8', [$now - 30 * 86400, $now + 7 * 86400])->fetchAll(),
        'failed' => query("SELECT p.id,p.name,l.title FROM lessons l JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id
            JOIN publishers p ON p.id=c.publisher_id WHERE l.video_status='failed' ORDER BY l.id DESC LIMIT 5")->fetchAll(),
        'recent' => query('SELECT income.*,p.name FROM ' . CRM_INCOME . ' JOIN publishers p ON p.id=income.publisher_id ORDER BY at DESC LIMIT 6')->fetchAll(),
    ];
}

/** Teachers whose plan ended more than PLAN_KEEP_DAYS ago and whose videos are still here, longest first. $publisher asks about one. */
function crmPurgeDue(?int $publisher = null): array
{
    return query("SELECT p.id,p.name,p.mobile,w.plan_gb,w.plan_expires,COUNT(*) videos,COALESCE(SUM(l.size_bytes),0) bytes
        FROM wallets w JOIN publishers p ON p.id=w.publisher_id JOIN courses c ON c.publisher_id=p.id
        JOIN chapters h ON h.course_id=c.id JOIN lessons l ON l.chapter_id=h.id AND l.kind='upload'
        WHERE w.exempt=0 AND w.plan_expires<=?" . ($publisher ? ' AND p.id=?' : '') . '
        GROUP BY p.id,p.name,p.mobile,w.plan_gb,w.plan_expires ORDER BY w.plan_expires',
        [time() - PLAN_KEEP_DAYS * 86400, ...($publisher ? [$publisher] : [])])->fetchAll();
}

/**
 * Deletes every uploaded video of a teacher whose time is over. Courses, chapters, texts, exams and licenses stay, so a teacher
 * who comes back only uploads again. Returns the sources to remove from storage. The caller owns the transaction and the wallet lock.
 */
function purgeVideos(int $publisher): array
{
    $wallet = wallet($publisher, true);
    if ($wallet['exempt'] || $wallet['plan_expires'] === null || planKeepUntil($wallet) > time()) {
        throw new DomainException('مهلت این مدرس هنوز تمام نشده یا پلنش تمدید شده است. چیزی حذف نشد.');
    }
    $lessons = query("SELECT l.id,l.source,l.size_bytes FROM lessons l JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id
        WHERE c.publisher_id=? AND l.kind='upload' FOR UPDATE", [$publisher])->fetchAll();
    if (!$lessons) throw new DomainException('این مدرس ویدئویی روی سرور ندارد.');
    foreach (array_chunk(array_column($lessons, 'id'), 500) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        query("DELETE FROM license_lessons WHERE lesson_id IN ($marks)", $chunk);
        query("DELETE FROM lessons WHERE id IN ($marks)", $chunk);
    }
    foreach ($lessons as $lesson) {
        if ($asset = hlsAsset($lesson['source'])) queueHlsDeletion($asset);
    }
    query('UPDATE wallets SET videos_deleted_at=? WHERE publisher_id=?', [time(), $publisher]);
    return $lessons;
}

/** Removes the files of videos already deleted above. What the video server doesn't confirm in time is left to hls-cleanup.php. */
function removePurgedFiles(array $config, array $sources): void
{
    ignore_user_abort(true);
    set_time_limit(120);
    $started = microtime(true);
    foreach ($sources as $source) {
        if (!hlsAsset($source)) removeVideo($source, $config);
    }
    foreach (array_filter(array_map('hlsAsset', $sources)) as $asset) {
        if (microtime(true) - $started > 15) return;
        finishHlsDeletion($config, $asset);
        if (row('SELECT 1 FROM hls_deletions WHERE asset=?', [$asset])) return; // the video server is not answering now
    }
}

const CRM_FILTERS = ['' => 'همه', 'plan' => 'پلن فعال', 'expiring' => 'پلن رو به پایان', 'expired' => 'پلن تمام‌شده', 'noplan' => 'بدون پلن', 'trial' => 'شروع رایگان',
    'debt' => 'بدهکار', 'exempt' => 'حساب رایگان', 'blocked' => 'غیرفعال'];

function crmTeachers(): array
{
    $search = is_string($_GET['q'] ?? null) ? textStart(trim($_GET['q']), 100) : '';
    $filter = is_string($_GET['filter'] ?? null) && isset(CRM_FILTERS[$_GET['filter']]) ? $_GET['filter'] : '';
    $number = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
    $now = time();
    [$where, $values] = match ($filter) {
        'plan' => ['w.plan_expires>?', [$now]], 'expiring' => ['w.plan_expires BETWEEN ? AND ?', [$now, $now + 7 * 86400]],
        'expired' => ['w.plan_expires<=?', [$now]], 'noplan' => ['w.plan_gb IS NULL', []], 'trial' => ['w.trial_started_at IS NOT NULL', []], 'debt' => ['w.balance<0', []],
        'exempt' => ['w.exempt=1', []], 'blocked' => ['p.blocked=1', []], default => ['1=1', []],
    };
    if ($search !== '') {
        // Only digits are compared with the mobile column: Persian text against it is an error in MySQL 8.
        $digits = preg_replace('/[\s-]+/', '', otpDigits($search));
        $like = static fn (string $text): string => '%' . addcslashes($text, '%_\\') . '%';
        $mobile = ctype_digit((string) $digits);
        $where .= $mobile ? ' AND (p.name LIKE ? OR p.mobile LIKE ?)' : ' AND p.name LIKE ?';
        array_push($values, $like($search), ...($mobile ? [$like($digits)] : []));
    }
    $rows = query("SELECT p.id,p.name,p.mobile,p.blocked,w.balance,w.exempt,w.plan_gb,w.plan_expires,w.plan_started,w.trial_started_at,w.free_licenses,
        (SELECT COUNT(*) FROM licenses n WHERE n.publisher_id=p.id) licenses,
        (SELECT COALESCE(SUM(l.size_bytes),0) FROM lessons l JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id
            WHERE c.publisher_id=p.id AND l.kind='upload' AND (l.video_status IS NULL OR l.video_status<>'failed')) bytes,
        (SELECT UNIX_TIMESTAMP(MAX(g.logged_at)) FROM publisher_login_log g WHERE g.publisher_id=p.id) last_login
        FROM publishers p LEFT JOIN wallets w ON w.publisher_id=p.id WHERE $where ORDER BY p.id DESC LIMIT " . (CRM_ROWS + 1) . ' OFFSET ' . ($number - 1) * CRM_ROWS, $values)->fetchAll();
    return ['rows' => array_slice($rows, 0, CRM_ROWS), 'more' => count($rows) > CRM_ROWS, 'number' => $number, 'search' => $search, 'filter' => $filter,
        'count' => (int) query("SELECT COUNT(*) FROM publishers p LEFT JOIN wallets w ON w.publisher_id=p.id WHERE $where", $values)->fetchColumn()];
}

/** What a teacher issued from Excel files with the discount: licenses and the money it saved them. */
function crmBatches(int $publisher): array
{
    $rows = query('SELECT license_ids,discount FROM license_batch_issues WHERE publisher_id=? AND discount>0', [$publisher])->fetchAll();
    return ['licenses' => array_sum(array_map(static function (array $row): int {
        $ids = json_decode($row['license_ids'], true) ?: [];
        return count($ids['new'] ?? []) + count($ids['added'] ?? []);
    }, $rows)), 'discount' => (int) array_sum(array_column($rows, 'discount'))];
}

function crmTeacher(int $id): ?array
{
    $teacher = row('SELECT * FROM publishers WHERE id=?', [$id]);
    if (!$teacher) return null;
    $number = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
    $entries = query('SELECT * FROM wallet_entries WHERE publisher_id=? ORDER BY id DESC LIMIT ' . (CRM_ROWS + 1) . ' OFFSET ' . ($number - 1) * CRM_ROWS, [$id])->fetchAll();
    return [
        'purge' => crmPurgeDue($id)[0] ?? null,
        'batches' => crmBatches($id),
        'terms' => query('SELECT MAX(accepted_at) FROM terms_acceptances WHERE publisher_id=?', [$id])->fetchColumn(),
        'teacher' => $teacher, 'wallet' => wallet($id), 'used' => storageUsed($id), 'number' => $number,
        'entries' => array_slice($entries, 0, CRM_ROWS), 'more' => count($entries) > CRM_ROWS,
        'stats' => row("SELECT
            (SELECT COUNT(*) FROM licenses WHERE publisher_id=?) licenses,
            (SELECT COUNT(*) FROM licenses WHERE publisher_id=? AND created_at>=NOW()-INTERVAL 30 DAY) new_licenses,
            (SELECT COUNT(*) FROM activations a JOIN licenses n ON n.id=a.license_id WHERE n.publisher_id=?) devices,
            (SELECT COALESCE(SUM(amount),0) FROM " . CRM_INCOME . " WHERE publisher_id=?) income,
            (SELECT COALESCE(SUM(amount),0) FROM wallet_entries WHERE publisher_id=? AND kind='crm_gift') gifts,
            (SELECT COALESCE(-SUM(amount),0) FROM wallet_entries WHERE publisher_id=? AND kind IN " . CRM_USED_KINDS . ") used,
            (SELECT COUNT(*) FROM publisher_api_keys WHERE publisher_id=?) shop", array_fill(0, 7, $id)),
        'courses' => query("SELECT c.id,c.title,COUNT(l.id) lessons,COALESCE(SUM(l.size_bytes),0) bytes,
            (SELECT COUNT(*) FROM license_courses lc WHERE lc.course_id=c.id AND " . courseOpens('lc') . ") licenses
            FROM courses c LEFT JOIN chapters h ON h.course_id=c.id LEFT JOIN lessons l ON l.chapter_id=h.id
            WHERE c.publisher_id=? GROUP BY c.id,c.title ORDER BY c.id DESC LIMIT 50", [$id])->fetchAll(),
        'payments' => query('SELECT * FROM wallet_payments WHERE publisher_id=? ORDER BY id DESC LIMIT 8', [$id])->fetchAll(),
        'logins' => query('SELECT UNIX_TIMESTAMP(logged_at) at,ip,user_agent FROM publisher_login_log WHERE publisher_id=? ORDER BY id DESC LIMIT 5', [$id])->fetchAll(),
        'log' => query('SELECT note,created_at FROM crm_log WHERE publisher_id=? ORDER BY id DESC LIMIT 8', [$id])->fetchAll(),
    ];
}

function crmFinance(): array
{
    $status = in_array($_GET['status'] ?? '', ['paid', 'pending', 'failed', 'direct', 'gift'], true) ? $_GET['status'] : 'paid';
    $number = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
    $limit = ' LIMIT ' . (CRM_ROWS + 1) . ' OFFSET ' . ($number - 1) * CRM_ROWS;
    $rows = in_array($status, ['direct', 'gift'], true)
        ? query('SELECT x.publisher_id,x.amount,x.created_at AS at,x.note,p.name,p.mobile FROM wallet_entries x JOIN publishers p ON p.id=x.publisher_id
            WHERE x.kind=? ORDER BY x.id DESC' . $limit, [$status === 'gift' ? 'crm_gift' : 'crm_cash'])->fetchAll()
        : query('SELECT x.publisher_id,x.amount,COALESCE(x.paid_at,x.created_at) AS at,x.ref_id AS note,p.name,p.mobile FROM wallet_payments x
            JOIN publishers p ON p.id=x.publisher_id WHERE x.status=? ORDER BY x.id DESC' . $limit, [$status])->fetchAll();
    return ['rows' => array_slice($rows, 0, CRM_ROWS), 'more' => count($rows) > CRM_ROWS, 'number' => $number, 'status' => $status, 'months' => crmMonthly(),
        'kinds' => query('SELECT kind,-SUM(amount) FROM wallet_entries WHERE kind IN ' . CRM_USED_KINDS . ' GROUP BY kind')->fetchAll(PDO::FETCH_KEY_PAIR)];
}

function crmSecurity(array $user): array
{
    return [
        'logins' => query('SELECT * FROM crm_logins WHERE user_id=? AND expires_at>? ORDER BY created_at DESC LIMIT 20', [$user['id'], time()])->fetchAll(),
        'log' => query('SELECT g.*,p.name FROM crm_log g LEFT JOIN publishers p ON p.id=g.publisher_id ORDER BY g.id DESC LIMIT 60')->fetchAll(),
    ];
}

/** All money received, as a file Excel opens. */
function crmExport(): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="videro-income-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['تاریخ', 'مدرس', 'موبایل', 'مبلغ (تومان)', 'روش', 'کد پیگیری یا توضیح'], ',', '"', '');
    // A cell that starts like a formula would run in Excel.
    $safe = static fn (string $text): string => preg_match('/\A[=+\-@\t\r]/', $text) ? "'" . $text : $text;
    foreach (query('SELECT income.*,p.name,p.mobile FROM ' . CRM_INCOME . ' JOIN publishers p ON p.id=income.publisher_id ORDER BY at DESC') as $line) {
        [$year, $month, $day] = jalaliDate((int) $line['at']);
        fputcsv($out, [sprintf('%d/%02d/%02d %s', $year, $month, $day, date('H:i', (int) $line['at'])), $safe($line['name']), $line['mobile'],
            $line['amount'], $line['via'] === 'gateway' ? 'زرین‌پال' : 'پرداخت مستقیم', $safe((string) $line['note'])], ',', '"', '');
    }
    exit;
}
