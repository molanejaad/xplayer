<?php
declare(strict_types=1);

// Every price of Videro, in toman. A change here applies to the next charge; what was paid before stays as it was.
const LICENSE_FEE = 9900; // one license with its first course, on up to LICENSE_DEVICES devices
const LICENSE_COURSE_FEE = 6900; // each further course on the same license
const LICENSE_DEVICES = 3;
const LICENSE_DEVICE_FEE = 3300; // each device above that, when the viewer activates it
const COURSE_FREE_GB = 10;
const COURSE_GB_FEE = 340; // for each GB of a course above that, on each license
const STORAGE_PLANS = [20 => 69000, 50 => 139000, 125 => 319000, 250 => 589000, 500 => 1090000, 1000 => 1890000]; // GB => a month
const PLAN_MONTHS = [3 => 0, 6 => 8, 12 => 17]; // months => percent off
const STORAGE_HOLD_SECONDS = 30 * 86400; // a deleted video still counts for this long, so one small plan can't be refilled endlessly
const PLAN_KEEP_DAYS = 30; // videos stay this long after a plan ends; then the owner may delete them, by hand, in the CRM
const TRIAL_GB = 2; // «شروع رایگان», once for each teacher
const TRIAL_DAYS = 30;
const TRIAL_LICENSES = 5;
const BATCH_SALE_PERCENT = 50; // off everything issued from Excel files, for BATCH_SALE_SECONDS from a teacher's first paid batch
const BATCH_SALE_SECONDS = 86400;
const WALLET_MIN_CHARGE = 100000;
const WALLET_MAX_CHARGE = 50000000;
const GIGABYTE = 1073741824;

/** The wallet can't pay for something the publisher asked for; $shortage is what must be added first. */
class WalletException extends DomainException
{
    public function __construct(string $message, public readonly int $shortage = 0)
    {
        parent::__construct($message);
    }
}

function persianDigits(string $value): string
{
    return strtr($value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

function toman(int $amount): string
{
    return persianDigits(str_replace(',', '٬', number_format(abs($amount)))) . ' تومان';
}

function gigabytes(int $bytes): string
{
    $value = $bytes / GIGABYTE;
    return persianDigits(str_replace('.', '٫', (string) round($value, $value < 10 ? 2 : 1))) . ' گیگابایت';
}

function planPrice(int $gb, int $months): int
{
    return (int) (round(STORAGE_PLANS[$gb] * $months * (100 - PLAN_MONTHS[$months]) / 100000) * 1000);
}

/** The publisher's wallet, made on first use. $lock holds it until the caller's transaction ends. */
function wallet(int $publisher, bool $lock = false): array
{
    $sql = 'SELECT * FROM wallets WHERE publisher_id=?' . ($lock ? ' FOR UPDATE' : '');
    $wallet = row($sql, [$publisher]);
    if (!$wallet) {
        query('INSERT IGNORE INTO wallets (publisher_id) VALUES (?)', [$publisher]);
        $wallet = row($sql, [$publisher]);
    }
    return $wallet;
}

/** Changes the balance and writes the line that explains it. The caller owns the transaction. */
function walletEntry(int $publisher, int $amount, string $kind, string $note, ?int $license = null): void
{
    $balance = (int) wallet($publisher, true)['balance'] + $amount;
    query('UPDATE wallets SET balance=? WHERE publisher_id=?', [$balance, $publisher]);
    query('INSERT INTO wallet_entries (publisher_id,amount,balance_after,kind,note,license_id,created_at) VALUES (?,?,?,?,?,?,?)',
        [$publisher, $amount, $balance, $kind, textStart($note, 255), $license, time()]);
}

/** Stops here unless the wallet can pay $amount now; an earlier debt has to be covered too. Locks the wallet. */
function requireBalance(int $publisher, int $amount): void
{
    $wallet = wallet($publisher, true);
    $balance = (int) $wallet['balance'];
    if ($amount <= 0 || $wallet['exempt'] || $balance >= $amount) return;
    throw new WalletException('موجودی کیف پول کافی نیست. هزینهٔ این کار ' . toman($amount) . ' است و ' .
        ($balance < 0 ? 'کیف پول شما ' . toman($balance) . ' بدهی دارد' : 'موجودی شما ' . toman($balance) . ' است') .
        '. ' . toman($amount - $balance) . ' دیگر شارژ کنید.', $amount - $balance);
}

/** Bytes a course's own videos take; its free mini course is not part of what a buyer gets. */
function courseBytes(int $course): int
{
    return (int) query('SELECT COALESCE(SUM(l.size_bytes),0) FROM lessons l JOIN chapters h ON h.id=l.chapter_id
        WHERE h.course_id=? AND h.free_token IS NULL', [$course])->fetchColumn();
}

function courseSizeFee(int $course): int
{
    return max(0, (int) ceil(courseBytes($course) / GIGABYTE) - COURSE_FREE_GB) * COURSE_GB_FEE;
}

/** What a new license that opens these courses pays for, as the items of license_fees. The first course comes with the license. */
function newLicenseFees(array $courses): array
{
    $items = ['base' => LICENSE_FEE];
    foreach (array_values($courses) as $index => $course) {
        $items['course:' . $course] = ($index ? LICENSE_COURSE_FEE : 0) + courseSizeFee((int) $course);
    }
    return $items;
}

function courseFee(int $course): int
{
    return LICENSE_COURSE_FEE + courseSizeFee($course);
}

/** Whether this teacher's batches are discounted now: before the first paid one, and for a day from it. */
function batchSaleOpen(array $wallet): bool
{
    return !$wallet['exempt'] && ($wallet['batch_sale_started'] === null || time() < (int) $wallet['batch_sale_started'] + BATCH_SALE_SECONDS);
}

function batchSalePrice(int $amount): int
{
    return intdiv($amount * (100 - BATCH_SALE_PERCENT), 100);
}

/** SQL: this row of license_courses opens at least a part of its course. Otherwise the buyer only sees the course with a lock. */
function courseOpens(string $grant): string
{
    return "($grant.full_access=1
        OR EXISTS (SELECT 1 FROM license_chapters xc JOIN chapters xh ON xh.id=xc.chapter_id
            WHERE xc.license_id=$grant.license_id AND xh.course_id=$grant.course_id)
        OR EXISTS (SELECT 1 FROM license_lessons xl JOIN lessons xs ON xs.id=xl.lesson_id JOIN chapters xh ON xh.id=xs.chapter_id
            WHERE xl.license_id=$grant.license_id AND xh.course_id=$grant.course_id))";
}

/**
 * Takes what a license has not paid yet: its fee, and each course it opens once. A course shown only with a lock is free. A test license pays when it becomes a real one.
 * The caller owns the transaction.
 */
function settleLicense(int $publisher, int $license): void
{
    if (row('SELECT 1 FROM license_options WHERE license_id=? AND test_expires_at IS NOT NULL', [$license])) return;
    $paid = query('SELECT item FROM license_fees WHERE license_id=?', [$license])->fetchAll(PDO::FETCH_COLUMN);
    $courses = query('SELECT lc.course_id FROM license_courses lc WHERE lc.license_id=? AND ' . courseOpens('lc') . ' ORDER BY lc.course_id',
        [$license])->fetchAll(PDO::FETCH_COLUMN);
    $items = in_array('base', $paid, true) ? [] : ['base' => LICENSE_FEE];
    $included = preg_grep('/\Acourse:/', $paid) ? 0 : 1; // the first course comes with the license fee
    $added = 0;
    foreach ($courses as $course) {
        if (in_array('course:' . $course, $paid, true)) continue;
        $items['course:' . $course] = ($added++ < $included ? 0 : LICENSE_COURSE_FEE) + courseSizeFee((int) $course);
    }
    if (!$items) return;
    $wallet = wallet($publisher, true);
    $exempt = (bool) $wallet['exempt'];
    $gift = !$exempt && isset($items['base']) && $wallet['free_licenses'] > 0; // the whole license, as it is made now
    if ($gift) $items = array_fill_keys(array_keys($items), 0);
    $total = array_sum($items);
    requireBalance($publisher, $total);
    foreach ($items as $item => $amount) {
        query('INSERT INTO license_fees (license_id,item,amount) VALUES (?,?,?)', [$license, $item, $exempt ? 0 : $amount]);
    }
    if (!$exempt && $total > 0) {
        $label = (string) query('SELECT label FROM licenses WHERE id=?', [$license])->fetchColumn();
        walletEntry($publisher, -$total, 'license', (isset($items['base']) ? 'ساخت لایسنس «' : 'افزودن دوره به لایسنس «') .
            $label . '»' . ($added > 1 ? ' · ' . persianDigits((string) $added) . ' دوره' : ''), $license);
    }
    if ($gift) {
        query('UPDATE wallets SET free_licenses=free_licenses-1 WHERE publisher_id=?', [$publisher]);
        $label = (string) query('SELECT label FROM licenses WHERE id=?', [$license])->fetchColumn();
        walletEntry($publisher, 0, 'free_license', 'ساخت لایسنس «' . textStart($label, 180) . '» از لایسنس‌های رایگان', $license);
    }
}

/** Pays for one course added to many licenses at once, as a single line. Call before adding it, inside the same transaction. */
function chargeCourseGrant(int $publisher, int $course, array $licenses, bool $sale = false): void
{
    $due = courseGrantDue($course, $licenses);
    $fee = $sale ? batchSalePrice(courseFee($course)) : courseFee($course);
    requireBalance($publisher, $fee * count($due));
    $exempt = (bool) wallet($publisher, true)['exempt'];
    foreach (array_chunk($due, 500) as $chunk) {
        $values = [];
        foreach ($chunk as $license) array_push($values, $license, 'course:' . $course, $exempt ? 0 : $fee);
        query('INSERT INTO license_fees (license_id,item,amount) VALUES ' . implode(',', array_fill(0, count($chunk), '(?,?,?)')), $values);
    }
    if (!$exempt && $due) {
        $title = (string) query('SELECT title FROM courses WHERE id=?', [$course])->fetchColumn();
        walletEntry($publisher, -$fee * count($due), 'grant', 'افزودن دورهٔ «' . textStart($title, 180) . '» به ' .
            persianDigits((string) count($due)) . ' لایسنس' . ($sale ? ' · ' . persianDigits((string) BATCH_SALE_PERCENT) . '٪ تخفیف' : ''));
    }
}

/** Of these licenses, the ones that have not paid for the course yet. Test licenses pay when they become real ones. */
function courseGrantDue(int $course, array $licenses): array
{
    $due = [];
    foreach (array_chunk($licenses, 500) as $chunk) {
        array_push($due, ...array_map('intval', query('SELECT n.id FROM licenses n
            LEFT JOIN license_fees f ON f.license_id=n.id AND f.item=?
            LEFT JOIN license_options o ON o.license_id=n.id
            WHERE f.license_id IS NULL AND o.test_expires_at IS NULL AND n.id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')',
            ['course:' . $course, ...$chunk])->fetchAll(PDO::FETCH_COLUMN)));
    }
    return $due;
}

/**
 * A viewer activated another device. Above LICENSE_DEVICES each one has its own fee, taken from the publisher once.
 * The buyer is never stopped by the publisher's wallet: it goes below zero, and the debt is part of the next charge.
 */
function chargeDevice(int $publisher, int $license): void
{
    if (databaseUpgradeError()) return; // no wallet tables yet: the buyer still gets in
    $devices = totalActivationCount($license);
    if ($devices <= LICENSE_DEVICES ||
        row('SELECT 1 FROM license_options WHERE license_id=? AND test_expires_at IS NOT NULL', [$license])) return;
    $exempt = (bool) wallet($publisher, true)['exempt'];
    $new = query('INSERT IGNORE INTO license_fees (license_id,item,amount) VALUES (?,?,?)',
        [$license, 'device:' . $devices, $exempt ? 0 : LICENSE_DEVICE_FEE])->rowCount();
    if ($new && !$exempt) {
        $label = (string) query('SELECT label FROM licenses WHERE id=?', [$license])->fetchColumn();
        walletEntry($publisher, -LICENSE_DEVICE_FEE, 'device', 'دستگاه ' . persianDigits((string) $devices) . 'م لایسنس «' . $label . '»', $license);
    }
}

function planActive(array $wallet): bool
{
    return $wallet['plan_gb'] !== null && (int) $wallet['plan_expires'] > time();
}

/** Whole days until $time, counting a part of a day as one. */
function daysLeft(int $time): int
{
    return max(0, (int) ceil(($time - time()) / 86400));
}

/** The start of today in Tehran. Iran has had no daylight saving since 1401. */
function tehranToday(): int
{
    return intdiv(time() + 12600, 86400) * 86400 - 12600;
}

/** Courses close for the viewers from the day after the plan ended. A teacher who never had a plan keeps no videos here and is left alone. */
function planClosesCourses(array $wallet): bool
{
    return !$wallet['exempt'] && $wallet['plan_expires'] !== null && (int) $wallet['plan_expires'] < tehranToday();
}

/** Whether a teacher's courses are closed for their viewers now. A plan that renews itself is renewed first, whoever comes in. */
function teacherClosed(int $publisher): bool
{
    static $closed = [];
    if (databaseUpgradeError()) return false; // viewers keep watching meanwhile
    if (!isset($closed[$publisher])) {
        $wallet = row('SELECT * FROM wallets WHERE publisher_id=?', [$publisher]);
        if ($wallet && $wallet['auto_renew'] && planClosesCourses($wallet) && !$GLOBALS['db']->inTransaction()) {
            renewPlan($publisher);
            $wallet = wallet($publisher);
        }
        $closed[$publisher] = $wallet && planClosesCourses($wallet);
    }
    return $closed[$publisher];
}

function courseClosed(int $course): bool
{
    return teacherClosed((int) query('SELECT publisher_id FROM courses WHERE id=?', [$course])->fetchColumn());
}

/** When a course closes for its viewers unless the plan is renewed; null when it doesn't depend on one. */
function coursesCloseAt(int $course): ?int
{
    if (databaseUpgradeError()) return null;
    $wallet = row('SELECT w.exempt,w.plan_expires FROM wallets w JOIN courses c ON c.publisher_id=w.publisher_id WHERE c.id=?', [$course]);
    return !$wallet || $wallet['exempt'] || $wallet['plan_expires'] === null ? null
        : (intdiv((int) $wallet['plan_expires'] + 12600, 86400) + 1) * 86400 - 12600;
}

/** What a viewer reads about a closed course. It never mentions the teacher's plan. */
const COURSE_CLOSED_MESSAGE = 'این دوره موقتاً غیرفعال است. لطفاً به پشتیبان دوره پیام بدهید.';

const MINI_CLOSED_MESSAGE = 'این مینی‌دوره موقتاً غیرفعال است. بعداً دوباره سر بزنید.';

/** Whether the plan this teacher has now is the free start. */
function onTrial(array $wallet): bool
{
    return $wallet['trial_started_at'] !== null && (int) $wallet['plan_started'] === (int) $wallet['trial_started_at'];
}

/** A teacher who never had a plan may start free once, while the owner keeps that switch on. */
function trialOffered(array $wallet): bool
{
    return !$wallet['exempt'] && $wallet['plan_gb'] === null && $wallet['trial_started_at'] === null && siteSetting('free_start', '1') === '1';
}

function startTrial(int $publisher): void
{
    transaction(function () use ($publisher): void {
        if (!trialOffered(wallet($publisher, true))) throw new DomainException('شروع رایگان برای این حساب باز نیست.');
        $now = time();
        query('UPDATE wallets SET trial_started_at=?,plan_gb=?,plan_months=1,plan_paid=0,plan_started=?,plan_expires=?,auto_renew=0,free_licenses=free_licenses+? WHERE publisher_id=?',
            [$now, TRIAL_GB, $now, $now + TRIAL_DAYS * 86400, TRIAL_LICENSES, $publisher]);
        walletEntry($publisher, 0, 'trial', 'شروع رایگان: ' . persianDigits(TRIAL_GB . ' گیگابایت فضا برای ' . TRIAL_DAYS . ' روز و ' . TRIAL_LICENSES . ' لایسنس'));
    });
}

/** Until the first money comes in, a free start can't be pushed into debt by extra devices. */
function devicesHeld(int $publisher): bool
{
    if (databaseUpgradeError()) return false;
    $wallet = wallet($publisher);
    return !$wallet['exempt'] && $wallet['trial_started_at'] !== null &&
        !row('SELECT 1 FROM wallet_entries WHERE publisher_id=? AND amount>0 LIMIT 1', [$publisher]);
}

function siteSetting(string $name, string $default): string
{
    $value = query('SELECT value FROM site_settings WHERE name=?', [$name])->fetchColumn();
    return $value === false ? $default : (string) $value;
}

function saveSiteSetting(string $name, string $value): void
{
    query('INSERT INTO site_settings (name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$name, $value]);
}

/** Until when the videos of a plan that ended are kept for sure. */
function planKeepUntil(array $wallet): int
{
    return (int) $wallet['plan_expires'] + PLAN_KEEP_DAYS * 86400;
}

/** Bytes counted against the plan: ['videos' => now stored, 'held' => deleted lately]. */
function storageUsed(int $publisher): array
{
    return [
        'videos' => (int) query("SELECT COALESCE(SUM(l.size_bytes),0) FROM lessons l JOIN chapters h ON h.id=l.chapter_id
            JOIN courses c ON c.id=h.course_id WHERE c.publisher_id=? AND l.kind='upload' AND (l.video_status IS NULL OR l.video_status<>'failed')",
            [$publisher])->fetchColumn(),
        'held' => (int) query('SELECT COALESCE(SUM(bytes),0) FROM storage_deletions WHERE publisher_id=? AND deleted_at>?',
            [$publisher, time() - STORAGE_HOLD_SECONDS])->fetchColumn(),
    ];
}

/** Stops an upload that the publisher's plan has no room for. */
function requireStorage(int $publisher, int $bytes): void
{
    $wallet = wallet($publisher);
    if ($wallet['exempt']) return;
    if (!planActive($wallet)) {
        throw new WalletException($wallet['plan_gb'] === null
            ? 'برای آپلود ویدئو اول یک پلن فضا بگیرید. از صفحهٔ «پلن فضا» انتخابش کنید.'
            : 'مهلت پلن فضای شما تمام شده است. از صفحهٔ «پلن فضا» تمدیدش کنید.');
    }
    $free = (int) $wallet['plan_gb'] * GIGABYTE - array_sum(storageUsed($publisher));
    if ($bytes > $free) {
        throw new WalletException('فضای پلن شما برای این ویدئو کافی نیست. حجم ویدئو ' . gigabytes($bytes) . ' است و ' .
            gigabytes(max(0, $free)) . ' جا دارید. از صفحهٔ «پلن فضا» پلن بزرگ‌تری بگیرید.');
    }
}

/** New licenses and mini courses need a running plan once the publisher keeps videos here or has had a plan. */
function requirePlan(int $publisher, bool $always = false): void
{
    $wallet = wallet($publisher);
    if ($wallet['exempt'] || planActive($wallet) || (!$always && $wallet['plan_gb'] === null && storageUsed($publisher)['videos'] === 0)) return;
    throw new WalletException($wallet['plan_gb'] === null
        ? 'برای این کار یک پلن فضای فعال لازم است. از صفحهٔ «پلن فضا» انتخابش کنید.'
        : 'مهلت پلن فضای شما تمام شده است. از صفحهٔ «پلن فضا» تمدیدش کنید تا دوره‌ها برای خریدارها باز بماند.');
}

/** What is left of the running plan's price, returned to the wallet when another plan replaces it. */
function planCredit(array $wallet): int
{
    if (!planActive($wallet)) return 0;
    $length = (int) $wallet['plan_expires'] - (int) $wallet['plan_started'];
    return (int) floor((int) $wallet['plan_paid'] * min(1, ((int) $wallet['plan_expires'] - time()) / max(1, $length)));
}

/** Buys a plan, extends the running one, or changes to another size (the unused part of the old one comes back first). */
function buyPlan(int $publisher, int $gb, int $months, bool $autoRenew): string
{
    if (!isset(STORAGE_PLANS[$gb], PLAN_MONTHS[$months])) {
        throw new DomainException('پلن و مدت را از فهرست انتخاب کنید.');
    }
    return transaction(function () use ($publisher, $gb, $months, $autoRenew): string {
        $wallet = wallet($publisher, true);
        if ($wallet['exempt']) throw new DomainException('حساب شما رایگان است و به پلن نیاز ندارد.');
        $price = planPrice($gb, $months);
        $name = 'پلن ' . persianDigits((string) $gb) . ' گیگابایت، ' . persianDigits((string) $months) . ' ماهه';
        $now = time();
        if (planActive($wallet) && (int) $wallet['plan_gb'] === $gb) {
            $expires = strtotime("+$months months", (int) $wallet['plan_expires']);
            if ($expires > strtotime('+25 months')) throw new DomainException('پلن را حداکثر تا دو سال جلوتر می‌شود تمدید کرد.');
            requireBalance($publisher, $price);
            walletEntry($publisher, -$price, 'plan', 'تمدید ' . $name);
            query('UPDATE wallets SET plan_months=?,plan_paid=plan_paid+?,plan_expires=?,auto_renew=? WHERE publisher_id=?',
                [$months, $price, $expires, (int) $autoRenew, $publisher]);
            return $name . ' تمدید شد.';
        }
        $used = array_sum(storageUsed($publisher));
        if ($used > $gb * GIGABYTE) {
            throw new DomainException('ویدئوهای شما ' . gigabytes($used) . ' فضا گرفته‌اند و در این پلن جا نمی‌شوند.');
        }
        returnPlanCredit($publisher, $wallet);
        requireBalance($publisher, $price);
        walletEntry($publisher, -$price, 'plan', 'خرید ' . $name);
        query('UPDATE wallets SET plan_gb=?,plan_months=?,plan_paid=?,plan_started=?,plan_expires=?,auto_renew=? WHERE publisher_id=?',
            [$gb, $months, $price, $now, strtotime("+$months months", $now), (int) $autoRenew, $publisher]);
        return $name . ' فعال شد.';
    });
}

/** What the next automatic renewal costs; null for a plan that the CRM made to measure and the price list doesn't have. */
function planRenewPrice(array $wallet): ?int
{
    return isset(STORAGE_PLANS[(int) $wallet['plan_gb']], PLAN_MONTHS[(int) $wallet['plan_months']])
        ? planPrice((int) $wallet['plan_gb'], (int) $wallet['plan_months']) : null;
}

/** Renews a plan that ran out, when the publisher asked for that and the wallet can pay. Call outside transactions. */
function renewPlan(int $publisher): void
{
    $wallet = wallet($publisher);
    if ($wallet['exempt'] || !$wallet['auto_renew'] || $wallet['plan_gb'] === null || planActive($wallet) ||
        planRenewPrice($wallet) === null || (int) $wallet['balance'] < planRenewPrice($wallet)) return;
    transaction(function () use ($publisher): void {
        $wallet = wallet($publisher, true);
        $price = planRenewPrice($wallet);
        if ($price === null || planActive($wallet) || (int) $wallet['balance'] < $price) return; // another request was first
        walletEntry($publisher, -$price, 'plan', 'تمدید خودکار پلن ' . persianDigits((string) $wallet['plan_gb']) . ' گیگابایت، ' .
            persianDigits((string) $wallet['plan_months']) . ' ماهه');
        query('UPDATE wallets SET plan_paid=?,plan_started=?,plan_expires=? WHERE publisher_id=?',
            [$price, time(), strtotime('+' . $wallet['plan_months'] . ' months'), $publisher]);
    });
}

/** The owner changes a balance from the CRM. Kind crm_cash is money really received and counts as income; crm_gift is not. */
function adjustWallet(int $publisher, int $amount, bool $cash, string $note): void
{
    $text = $amount < 0 ? 'کسر از کیف پول توسط ویدرو' : ($cash ? 'شارژ کیف پول با پرداخت مستقیم' : 'اعتبار هدیه از ویدرو');
    walletEntry($publisher, $amount, $cash ? 'crm_cash' : 'crm_gift', $text . ($note !== '' ? ' · ' . $note : ''));
}

/** The owner gives a plan of any size from the CRM, free of charge. The same size on a running plan adds to its time. */
function givePlan(int $publisher, int $gb, int $months): string
{
    $wallet = wallet($publisher, true);
    $name = 'پلن ' . persianDigits((string) $gb) . ' گیگابایت، ' . persianDigits((string) $months) . ' ماهه';
    if (planActive($wallet) && (int) $wallet['plan_gb'] === $gb) {
        query('UPDATE wallets SET plan_expires=? WHERE publisher_id=?', [strtotime("+$months months", (int) $wallet['plan_expires']), $publisher]);
        walletEntry($publisher, 0, 'plan_gift', 'تمدید هدیهٔ ' . $name);
        return $name . ' به زمان پلن فعلی اضافه شد.';
    }
    returnPlanCredit($publisher, $wallet);
    query('UPDATE wallets SET plan_gb=?,plan_months=?,plan_paid=0,plan_started=?,plan_expires=?,auto_renew=0 WHERE publisher_id=?',
        [$gb, $months, time(), strtotime("+$months months"), $publisher]);
    walletEntry($publisher, 0, 'plan_gift', 'فعال شدن هدیهٔ ' . $name);
    return $name . ' فعال شد.';
}

/** Ends a running plan now; what was paid for the rest of it goes back to the wallet. */
function endPlan(int $publisher): void
{
    $wallet = wallet($publisher, true);
    if (!planActive($wallet)) throw new DomainException('این مدرس پلن فعالی ندارد.');
    returnPlanCredit($publisher, $wallet);
    query('UPDATE wallets SET plan_paid=0,plan_expires=?,auto_renew=0 WHERE publisher_id=?', [time(), $publisher]);
}

function returnPlanCredit(int $publisher, array $wallet): void
{
    $credit = planCredit($wallet);
    if ($credit > 0) walletEntry($publisher, $credit, 'plan_credit', 'برگشت باقی‌ماندهٔ پلن ' . persianDigits((string) $wallet['plan_gb']) . ' گیگابایت');
}

/** Sends one request to ZarinPal. Returns its answer, or null when it could not be reached. */
function zarinpal(array $config, string $method, array $data): ?array
{
    $settings = $config['zarinpal'] ?? [];
    if (!preg_match('/\A[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/i', $settings['merchant_id'] ?? '')) {
        throw new DomainException('درگاه پرداخت هنوز وصل نشده است.');
    }
    $connection = curl_init(zarinpalOrigin($config) . '/pg/v4/payment/' . $method . '.json');
    curl_setopt_array($connection, [
        CURLOPT_POSTFIELDS => json_encode(['merchant_id' => $settings['merchant_id']] + $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20,
    ]);
    $authority = $settings['ca_file'] ?? $config['media_hls']['ca_file'] ?? null;
    if ($authority) curl_setopt($connection, CURLOPT_CAINFO, $authority);
    $body = curl_exec($connection);
    $answer = is_string($body) ? json_decode($body, true) : null;
    if (!is_array($answer)) {
        error_log('Videro ZarinPal ' . $method . ' HTTP ' . curl_getinfo($connection, CURLINFO_RESPONSE_CODE) . ', cURL ' . curl_errno($connection));
    }
    curl_close($connection);
    return is_array($answer) ? $answer : null;
}

function zarinpalOrigin(array $config): string
{
    return empty($config['zarinpal']['sandbox']) ? 'https://payment.zarinpal.com' : 'https://sandbox.zarinpal.com';
}

/** Opens a payment for charging the wallet and returns the gateway address to send the publisher to. */
function startWalletPayment(array $config, int $publisher, int $amount): string
{
    if ($amount < WALLET_MIN_CHARGE || $amount > WALLET_MAX_CHARGE) {
        throw new DomainException('مبلغ شارژ باید بین ' . toman(WALLET_MIN_CHARGE) . ' و ' . toman(WALLET_MAX_CHARGE) . ' باشد.');
    }
    $origin = $config['site_origin'] ?? null;
    if (!is_string($origin) || $origin === '') {
        $origin = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    // auto_verify off: the money is only taken once this site has confirmed the payment; otherwise the bank returns it.
    $answer = zarinpal($config, 'request', [
        'amount' => $amount * 10, 'currency' => 'IRR', 'description' => 'شارژ کیف پول ویدرو',
        'callback_url' => rtrim($origin, '/') . '/?page=wallet-return', 'metadata' => ['auto_verify' => false],
    ]);
    $authority = $answer['data']['authority'] ?? '';
    if (($answer['data']['code'] ?? 0) !== 100 || !is_string($authority) || !preg_match('/\A[A-Za-z0-9]{10,64}\z/', $authority)) {
        if ($answer !== null) error_log('Videro ZarinPal request refused: ' . json_encode($answer['errors'] ?? null));
        throw new DomainException('درگاه پرداخت پاسخ نداد. چند دقیقهٔ دیگر دوباره امتحان کنید.');
    }
    query('INSERT INTO wallet_payments (publisher_id,amount,authority,created_at) VALUES (?,?,?,?)', [$publisher, $amount, $authority, time()]);
    return zarinpalOrigin($config) . '/pg/StartPay/' . $authority;
}

/**
 * Asks ZarinPal about a payment and adds it to the wallet exactly once, however often this runs.
 * Returns paid, failed, or pending when ZarinPal could not be reached.
 */
function settleWalletPayment(array $config, array $payment, bool $final): string
{
    if ($payment['status'] === 'paid') return 'paid';
    $answer = zarinpal($config, 'verify', ['amount' => (int) $payment['amount'] * 10, 'authority' => $payment['authority']]);
    if ($answer === null) return 'pending';
    $code = (int) ($answer['data']['code'] ?? $answer['errors']['code'] ?? 0);
    if ($code !== 100 && $code !== 101) {
        // -51: not paid, -50 to -55: this payment itself is wrong. Anything else is about the gateway and may pass.
        if (!$final || $code > -50 || $code < -55) return 'pending';
        query("UPDATE wallet_payments SET status='failed' WHERE id=? AND status='pending'", [$payment['id']]);
        return 'failed';
    }
    transaction(function () use ($payment, $answer): void {
        $current = row('SELECT * FROM wallet_payments WHERE id=? FOR UPDATE', [$payment['id']]);
        if ($current['status'] === 'paid') return;
        $reference = preg_replace('/[^0-9A-Za-z]/', '', (string) ($answer['data']['ref_id'] ?? ''));
        query("UPDATE wallet_payments SET status='paid',ref_id=?,paid_at=? WHERE id=?", [substr($reference, 0, 40), time(), $payment['id']]);
        walletEntry((int) $current['publisher_id'], (int) $current['amount'], 'charge', 'شارژ کیف پول' .
            ($reference !== '' ? ' · کد پیگیری ' . persianDigits($reference) : ''));
    });
    return 'paid';
}

/** Payments whose publisher never came back from the bank, or came back while ZarinPal was unreachable. */
function settleOpenPayments(array $config, ?int $publisher = null, int $limit = 20): void
{
    $payments = query("SELECT * FROM wallet_payments WHERE status='pending' AND created_at<?" . ($publisher ? ' AND publisher_id=?' : '') .
        ' ORDER BY id DESC LIMIT ' . $limit, $publisher ? [time() - 120, $publisher] : [time() - 120])->fetchAll();
    $started = microtime(true);
    foreach ($payments as $payment) {
        if (microtime(true) - $started > 5) return; // the gateway is slow: the next run continues
        try {
            settleWalletPayment($config, $payment, (int) $payment['created_at'] < time() - 3600);
        } catch (DomainException $exception) {
            return; // the gateway is not set up
        }
    }
}

/**
 * Texts the teachers whose plan is about to end, once about a week before and once the day before. A plan that will renew
 * itself needs no word. Runs every few minutes, sends only in the daytime, and tries again an hour later when a text fails.
 */
function planReminders(): void
{
    $clock = (time() + 12600) % 86400;
    if (empty(smsSettings()['sms_plan_body_id']) || $clock < 9 * 3600 || $clock >= 21 * 3600 || $clock % 3600 >= 600) return;
    $today = intdiv(time() + 12600, 86400);
    foreach (query('SELECT w.*,p.name,p.mobile FROM wallets w JOIN publishers p ON p.id=w.publisher_id
        WHERE w.exempt=0 AND p.blocked=0 AND w.plan_expires>? AND w.plan_expires<?', [time(), time() + 8 * 86400])->fetchAll() as $wallet) {
        $price = planRenewPrice($wallet);
        if ($wallet['auto_renew'] && $price !== null && (int) $wallet['balance'] >= $price) continue;
        $days = intdiv((int) $wallet['plan_expires'] + 12600, 86400) - $today;
        $stage = $days > 7 ? 0 : ($days > 1 ? 1 : 2);
        $done = (int) $wallet['reminded_expires'] === (int) $wallet['plan_expires'] ? (int) $wallet['reminded_stage'] : 0;
        if ($stage <= $done) continue;
        $when = [0 => 'امروز', 1 => 'فردا'][$days] ?? persianDigits((string) $days) . ' روز دیگر';
        if (sendNotice((string) $wallet['mobile'], 'sms_plan_body_id', [$wallet['name'], $when]) !== 'sent') continue;
        query('UPDATE wallets SET reminded_expires=?,reminded_stage=? WHERE publisher_id=?', [$wallet['plan_expires'], $stage, $wallet['publisher_id']]);
    }
}

/** Wallet work that nobody has to be on the page for: late payments, plans to renew and reminders. Runs from hls-cleanup.php. */
function walletMaintenance(array $config): void
{
    settleOpenPayments($config);
    foreach (query('SELECT publisher_id FROM wallets WHERE auto_renew=1 AND exempt=0 AND plan_expires<=?', [time()])->fetchAll(PDO::FETCH_COLUMN) as $publisher) {
        renewPlan((int) $publisher);
    }
    planReminders();
}
