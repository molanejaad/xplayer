<?php
declare(strict_types=1);

// «صدور دسته‌ای»: a teacher ticks the courses, gives an Excel file of buyers and gets one license for each buyer.
// The file may come from anywhere: another platform's export, our own sample or a hand-made list; only a name and a watermark
// are needed. The watermark is any text: usually the buyer's mobile number, or a code only the teacher knows. A buyer's key from another platform keeps working here (license_old_keys).
// The file waits in the session ('batch') until the teacher issues it, and everything shown is worked out again when they do.

const BATCH_COLUMNS = [
    'name' => ['name', 'full name', 'fullname', 'customer', 'نام', 'نام و نام خانوادگی', 'نام کامل', 'نام خریدار', 'خریدار', 'نام مشتری', 'مشتری', 'نام کاربر'],
    'mark' => ['watermark', 'واترمارک', 'متن واترمارک', 'mobile', 'phone', 'mobile number', 'phone number', 'tel', 'موبایل', 'شماره', 'شماره موبایل', 'شماره همراه', 'تلفن همراه',
        'تلفن', 'شماره تماس', 'شماره تلفن', 'موبایل خریدار', 'شماره خریدار', 'کد', 'کد خریدار', 'code'],
    'key' => ['key', 'license key', 'license', 'کلید', 'کلید قبلی', 'کلید لایسنس', 'لایسنس', 'کلید ویدرو'],
    'course' => ['course', 'courses', 'product', 'دوره', 'دوره ها', 'نام دوره', 'محصول', 'نام محصول'],
];
const BATCH_SHOWN = 100; // rows with a problem that can be corrected on the page

/** A title of the file as BATCH_COLUMNS writes it. */
function batchWord(string $title): string
{
    $title = preg_replace(['/\([^)]*\)/u', '/\x{0654}/u', '/[\s\x{200b}-\x{200f}_*:]+/u'], ['', '', ' '], strtr(strtolower($title), ['ي' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه']));
    return trim((string) $title);
}

/**
 * The cell as a mobile number, however it was typed: 0912…, a lost first zero, +98, spaces or Persian digits.
 * A number of another country counts when it is written with + or 00. Null for any other text.
 */
function batchMobile(string $text): ?string
{
    $text = otpDigits($text);
    $digits = preg_replace(['/\.0+\z/', '/[\s\x{200b}-\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}\x{feff}().\-_\/\']+/u'], '', $text);
    if (preg_match('/\A(?:(?:\+|00)?98)?0?(9\d{9})\z/', (string) $digits, $match)) return '0' . $match[1];
    if (preg_match('/\A(?:\+|00)([1-9]\d{7,14})\z/', (string) $digits, $match)) return '+' . $match[1];
    return null;
}

/** The watermark in a cell: a mobile number in its usual form, any other text as it is. Null when it is too short or too long. */
function batchMark(string $text): ?string
{
    $text = batchMobile($text) ?? trim($text);
    return preg_match_all('/\S/u', $text) >= 3 && preg_match_all('/./us', $text) <= 180 ? $text : null;
}

/** A key as the file has it, or '' when the cell can't be one. */
function batchKey(string $text): string
{
    $text = trim($text);
    return preg_match('/\A[\x21-\x7e]{16,200}\z/', $text) ? $text : '';
}

/** Finds which column is the name, the watermark, the old key and the course. 'sure' is false when the teacher has to confirm the first two. */
function batchTable(array $rows): array
{
    $first = $rows[0]['cells'];
    $words = array_merge(...array_values(BATCH_COLUMNS));
    $hasMobile = static fn (array $row): bool => (bool) array_filter($row['cells'], static fn (string $cell): bool => batchMobile($cell) !== null);
    // The first row holds titles when one is known, or when it has no number and the row after it does.
    $header = !$hasMobile($rows[0]) && (array_filter($first, static fn (string $cell): bool => in_array(batchWord($cell), $words, true)) || (isset($rows[1]) && $hasMobile($rows[1])));
    $data = $header ? array_slice($rows, 1) : $rows;
    if (!$data) throw new DomainException('این فایل خریداری ندارد؛ فقط سطر عنوان‌ها پر شده است.');
    if (count($data) > WORKBOOK_ROWS) throw new DomainException('هر فایل حداکثر ۱۰۰۰ خریدار می‌تواند داشته باشد. فایل را چند تکه کنید و پشت سر هم بدهید.');
    $columns = [];
    foreach ($data as $row) foreach ($row['cells'] as $column => $cell) $columns[$column] ??= $cell; // a sample of each column
    ksort($columns);
    $mobiles = $names = array_fill_keys(array_keys($columns), 0);
    foreach ($data as $row) foreach ($row['cells'] as $column => $cell) {
        $mobile = batchMobile($cell) !== null;
        $mobiles[$column] += (int) $mobile;
        $names[$column] += (int) (!$mobile && preg_match('/\p{L}{2}/u', $cell) && batchKey($cell) === '');
    }
    $titled = ['name' => [], 'mark' => [], 'key' => [], 'course' => []];
    if ($header) foreach (BATCH_COLUMNS as $field => $words) foreach ($words as $word) foreach ($first as $column => $title) {
        if (isset($columns[$column]) && batchWord($title) === $word) $titled[$field][] = $column;
    }
    $map = array_map(static fn (array $found): ?int => $found[0] ?? null, $titled);
    $sure = $map['name'] !== null && $map['mark'] !== null;
    $map['mark'] ??= max($mobiles) > 0 ? array_search(max($mobiles), $mobiles, true) : null;
    if ($map['name'] === null) {
        unset($names[$map['mark'] ?? -1], $names[$map['course'] ?? -1], $names[$map['key'] ?? -1]);
        $map['name'] = $names && max($names) > 0 ? array_search(max($names), $names, true) : null;
    }
    $labels = [];
    foreach ($columns as $column => $sample) {
        $labels[$column] = ($header && isset($first[$column]) ? $first[$column] : 'ستون ' . persianDigits((string) ($column + 1))) . ' (مثلاً: ' . textStart($sample, 30) . ')';
    }
    return ['rows' => $data, 'columns' => $labels, 'map' => $map, 'sure' => $sure];
}

/** The course names in a cell. Several are joined by commas, but a name may hold a comma itself: $known are the cells of the whole file. */
function batchTitles(string $cell, array $known): array
{
    $parts = batchSplit($cell);
    return count($parts) > 1 && array_filter($parts, static fn (string $part): bool => isset($known[$part])) ? array_values(array_unique($parts)) : [$cell];
}

/** Every course name of the file with its number of buyers. */
function batchCourseNames(array $rows, ?int $column): array
{
    if ($column === null) return [];
    $cells = array_filter(array_map(static fn (array $row): string => $row['cells'][$column] ?? '', $rows), static fn (string $cell): bool => $cell !== '');
    $known = array_fill_keys($cells, true);
    $names = [];
    foreach ($cells as $cell) foreach (batchTitles($cell, $known) as $title) $names[$title] = ($names[$title] ?? 0) + 1;
    arsort($names);
    return $names;
}

/** Takes the uploaded file. Returns what waits in the session. */
function batchStart(int $publisher, mixed $courses, array $file): array
{
    $courses = batchChosenCourses($publisher, $courses);
    $table = batchTable(readWorkbook($file));
    $names = batchCourseNames($table['rows'], $table['map']['course']);
    return ['publisher' => $publisher, 'token' => bin2hex(random_bytes(24)), 'courses' => $courses, 'fixes' => [],
        'file' => textStart(preg_match('//u', (string) $file['name']) ? (string) $file['name'] : 'فایل اکسل', 100),
        'names' => count($names) > 1 ? $names : [], 'taken' => null, 'ready' => $table['sure'] && count($names) < 2] + $table;
}

function batchChosenCourses(int $publisher, mixed $courses): array
{
    $courses = is_array($courses) ? array_values(array_unique(array_map('intval', $courses))) : [];
    if (!$courses) throw new DomainException('حداقل یک دوره را تیک بزنید.');
    if (array_diff($courses, array_keys(batchCourses($publisher)))) throw new DomainException('یکی از دوره‌های انتخاب‌شده در حساب شما وجود ندارد.');
    sort($courses);
    return $courses;
}

/** The teacher said which column is which, and whose buyers to take when the file has several courses. */
function batchAnswer(array $batch): array
{
    if (!$batch['sure']) {
        foreach (['name' => 'نام', 'mark' => 'واترمارک'] as $field => $label) {
            $column = $_POST['column_' . $field] ?? '';
            if (!is_string($column) || !ctype_digit($column) || !isset($batch['columns'][(int) $column])) throw new DomainException("ستون «{$label}» را انتخاب کنید.");
            $batch['map'][$field] = (int) $column;
        }
        if ($batch['map']['name'] === $batch['map']['mark']) throw new DomainException('ستون نام و ستون واترمارک نمی‌توانند یکی باشند.');
        $key = $_POST['column_key'] ?? '';
        $batch['map']['key'] = is_string($key) && ctype_digit($key) && isset($batch['columns'][(int) $key]) ? (int) $key : null;
    }
    if ($batch['names']) {
        $names = array_keys($batch['names']);
        $taken = is_array($_POST['names'] ?? null) ? $_POST['names'] : [];
        $batch['taken'] = array_values(array_intersect_key($names, array_flip(array_filter($taken, static fn ($index): bool => is_string($index) && ctype_digit($index)))));
        if (!$batch['taken']) throw new DomainException('حداقل یکی از دوره‌های داخل فایل را تیک بزنید.');
        $batch['taken'] = array_map('strval', $batch['taken']);
    }
    $batch['ready'] = true;
    return $batch;
}

/** Watermarks typed for rows that had none. An empty box leaves that buyer out. */
function batchFix(array $batch): array
{
    foreach (is_array($_POST['fix'] ?? null) ? $_POST['fix'] : [] as $row => $mark) {
        if (is_int($row) && is_string($mark) && strlen($mark) <= 720 && preg_match('//u', $mark)) $batch['fixes'][$row] = trim($mark);
    }
    return $batch;
}

/** The buyers of the file (rows with the same name and watermark are one buyer) and the rows that can't get a license yet. */
function batchBuyers(array $batch): array
{
    $map = $batch['map'];
    $known = $map['course'] === null ? [] : array_fill_keys(array_map(static fn (array $row): string => $row['cells'][$map['course']] ?? '', $batch['rows']), true);
    $buyers = $problems = [];
    $repeated = 0;
    foreach ($batch['rows'] as $row) {
        $cell = static fn (string $field): string => $map[$field] === null ? '' : $row['cells'][$map[$field]] ?? '';
        if ($batch['taken'] !== null && !array_intersect(batchTitles($cell('course'), $known), $batch['taken'])) continue;
        $name = textStart(trim($cell('name')), 180);
        $typed = $batch['fixes'][$row['row']] ?? '';
        $value = $typed !== '' ? $typed : $cell('mark');
        $key = batchKey($cell('key'));
        if ($name === '' && $value === '' && $key === '') continue;
        $mark = batchMark($value);
        if ($mark === null) {
            $problems[] = ['row' => $row['row'], 'name' => $name, 'value' => $value];
            continue;
        }
        $buyer = $name . "\n" . markForm($mark);
        if (isset($buyers[$buyer])) $repeated++;
        $buyers[$buyer] ??= ['name' => $name !== '' ? $name : $mark, 'mark' => $mark, 'keys' => []];
        if ($key !== '') $buyers[$buyer]['keys'][$key] = $key;
    }
    return ['buyers' => array_values($buyers), 'problems' => $problems, 'repeated' => $repeated];
}

/** Runs a query over a long list of values: $sql has one %s for the marks. Returns all rows. */
function batchLookup(string $sql, array $before, array $values, array $after = []): array
{
    $rows = [];
    foreach (array_chunk($values, 400) as $chunk) {
        array_push($rows, ...query(sprintf($sql, implode(',', array_fill(0, count($chunk), '?'))), [...$before, ...$chunk, ...$after])->fetchAll());
    }
    return $rows;
}

/**
 * What issuing does with each buyer, and its price. Every buyer gets a new license, with two exceptions: one whose key in the file
 * already opens a license here gets the courses on it, and one with the same name, watermark and courses as a license here is
 * left out, so giving the same file twice costs nothing. A watermark that another license has gets a sign after it (freeMark).
 */
function batchPlan(int $publisher, array $batch, array $buyers): array
{
    $wallet = wallet($publisher);
    $owners = []; // hash => [license, publisher]
    $hashes = [];
    foreach ($buyers as $buyer) foreach ($buyer['keys'] as $key) $hashes[] = [oldKeyHash($key), hash('sha256', $key)];
    foreach (batchLookup('SELECT k.key_hash,k.license_id,n.publisher_id FROM license_old_keys k JOIN licenses n ON n.id=k.license_id WHERE k.key_hash IN (%s)', [], array_column($hashes, 0)) as $row) {
        $owners[$row['key_hash']] = [(int) $row['license_id'], (int) $row['publisher_id']];
    }
    foreach (batchLookup('SELECT key_hash,id,publisher_id FROM licenses WHERE key_hash IN (%s)', [], array_column($hashes, 1)) as $row) {
        $owners[$row['key_hash']] = [(int) $row['id'], (int) $row['publisher_id']];
    }
    $twins = []; // name and watermark => a license that has all these courses
    $twin = static fn (string $name, string $mark): string => $name . "\n" . preg_replace('/#\d+\z/', '', markForm($mark));
    foreach (query('SELECT n.id,n.label,w.texts FROM licenses n JOIN license_watermarks w ON w.license_id=n.id LEFT JOIN license_options o ON o.license_id=n.id
        WHERE n.publisher_id=? AND n.enabled=1 AND o.test_expires_at IS NULL AND (SELECT COUNT(*) FROM license_courses lc WHERE lc.license_id=n.id
        AND lc.course_id IN (' . implode(',', $batch['courses']) . ') AND ' . courseOpens('lc') . ')=?', [$publisher, count($batch['courses'])]) as $row) {
        foreach (json_decode($row['texts'], true) ?: [] as $text) $twins[$twin($row['label'], (string) $text)] = (int) $row['id'];
    }
    $new = $found = $foreign = $aliases = [];
    foreach ($buyers as $index => $buyer) {
        $license = 0;
        $moved = [];
        foreach ($buyer['keys'] as $key) {
            $owner = $owners[oldKeyHash($key)] ?? $owners[hash('sha256', $key)] ?? null;
            if ($owner === null) $moved[oldKeyHash($key)] = true;
            elseif ($owner[1] !== $publisher) $foreign[$index] = true; // the key stays with the teacher who brought it first
            else $license = $license ?: $owner[0];
        }
        $license = $license ?: $twins[$twin($buyer['name'], $buyer['mark'])] ?? 0;
        if ($license) $found[$index] = $license;
        else $new[] = $index;
        foreach ($moved as $hash => $true) $aliases[$hash] ??= $index;
    }
    $used = usedMarks($publisher);
    $marks = $signed = [];
    foreach ($new as $index) {
        $marks[$index] = freeMark($buyers[$index]['mark'], $used);
        if ($marks[$index] !== $buyers[$index]['mark']) $signed[] = $index;
    }
    $open = $off = [];
    $licenses = array_values(array_unique($found));
    foreach (batchLookup('SELECT id FROM licenses WHERE enabled=0 AND id IN (%s)', [], $licenses) as $row) $off[(int) $row['id']] = true;
    foreach (batchLookup('SELECT lc.license_id,lc.course_id FROM license_courses lc WHERE lc.license_id IN (%s) AND ' . courseOpens('lc'), [], $licenses) as $row) {
        $open[(int) $row['license_id']][(int) $row['course_id']] = true;
    }
    $add = [];
    foreach ($licenses as $license) if (!isset($off[$license])) foreach ($batch['courses'] as $course) {
        if (!isset($open[$license][$course])) $add[$course][] = $license;
    }
    $changed = array_fill_keys(array_merge(...array_values($add) ?: [[]]), true);
    $status = [];
    foreach ($buyers as $index => $buyer) {
        $license = $found[$index] ?? 0;
        $status[$index] = !$license ? 'new' : (isset($off[$license]) ? 'off' : (isset($changed[$license]) ? 'add' : 'have'));
    }
    $sale = batchSaleOpen($wallet);
    $fees = array_map(static fn (int $fee): int => $sale ? batchSalePrice($fee) : $fee, newLicenseFees($batch['courses']));
    $free = $wallet['exempt'] ? 0 : min((int) $wallet['free_licenses'], count($new));
    $full = array_sum(newLicenseFees($batch['courses'])) * (count($new) - $free);
    $total = array_sum($fees) * (count($new) - $free);
    foreach ($add as $course => $ids) {
        $due = count(courseGrantDue($course, $ids));
        $full += courseFee($course) * $due;
        $total += ($sale ? batchSalePrice(courseFee($course)) : courseFee($course)) * $due;
    }
    if ($wallet['exempt']) $full = $total = 0;
    return ['wallet' => $wallet, 'new' => $new, 'found' => $found, 'add' => $add, 'status' => $status, 'counts' => array_count_values($status),
        'aliases' => $aliases, 'marks' => $marks, 'signed' => count($signed), 'foreign' => count($foreign), 'sale' => $sale, 'fees' => $fees, 'free' => $free, 'full' => $full, 'total' => $total,
        'shortage' => max(0, $total - ($total ? (int) $wallet['balance'] : 0))];
}

/** Inserts many rows with as few statements as possible. */
function batchInsert(string $into, array $rows, string $end = ''): void
{
    foreach (array_chunk($rows, 200) as $chunk) {
        $marks = '(' . implode(',', array_fill(0, count($chunk[0]), '?')) . ')';
        query("INSERT INTO $into VALUES " . implode(',', array_fill(0, count($chunk), $marks)) . $end, array_merge(...array_map('array_values', $chunk)));
    }
}

/** Issues the file that waits in the session, once however often it is sent. $expected is the price the teacher saw. */
function issueBatch(int $publisher, array $batch, int $expected): string
{
    set_time_limit(120);
    transaction(function () use ($publisher, $batch, $expected): void {
        $reference = [$publisher, $batch['token']];
        query("INSERT INTO license_batch_issues (publisher_id,token,license_ids) VALUES (?,?,'[]') ON DUPLICATE KEY UPDATE token=VALUES(token)", $reference);
        if (query('SELECT license_ids FROM license_batch_issues WHERE publisher_id=? AND token=? FOR UPDATE', $reference)->fetchColumn() !== '[]') return;
        row('SELECT id FROM publishers WHERE id=? FOR UPDATE', [$publisher]);
        wallet($publisher, true); // two files at the same moment are handled one after the other
        requirePlan($publisher);
        foreach ($batch['courses'] as $course) {
            if (!row('SELECT id FROM courses WHERE id=? AND publisher_id=? FOR UPDATE', [$course, $publisher])) {
                throw new DomainException('یکی از دوره‌های انتخاب‌شده دیگر وجود ندارد. از اول شروع کنید.');
            }
        }
        $buyers = batchBuyers($batch)['buyers'];
        $plan = batchPlan($publisher, $batch, $buyers);
        if (!$plan['new'] && !$plan['add'] && !$plan['aliases']) throw new DomainException('همهٔ این خریدارها همین حالا این دوره را دارند.');
        if ($plan['total'] !== $expected) throw new DomainException('هزینه از وقتی این صفحه را باز کردید عوض شده است. هزینهٔ تازه را ببینید و دوباره بزنید.');
        requireBalance($publisher, $plan['total']);
        $ids = batchWriteLicenses($publisher, $batch['courses'], array_intersect_key($buyers, array_flip($plan['new'])), $plan);
        foreach ($plan['add'] as $course => $licenses) {
            chargeCourseGrant($publisher, $course, $licenses, $plan['sale']);
            batchInsert('license_courses (license_id,course_id,full_access,locked_visibility)', array_map(static fn (int $license): array => [$license, $course, 1, 'show'], $licenses),
                ' ON DUPLICATE KEY UPDATE full_access=1');
        }
        $keys = [];
        foreach ($plan['aliases'] as $hash => $index) $keys[] = [$hash, $ids[$index] ?? $plan['found'][$index]];
        batchInsert('license_old_keys (key_hash,license_id)', $keys);
        if ($plan['total'] > 0) query('UPDATE wallets SET batch_sale_started=COALESCE(batch_sale_started,?) WHERE publisher_id=?', [time(), $publisher]);
        $added = array_values(array_unique(array_merge(...array_values($plan['add']) ?: [[]])));
        query('UPDATE license_batch_issues SET license_ids=?,created_at=?,discount=? WHERE publisher_id=? AND token=?',
            [json_encode(['new' => array_values($ids), 'added' => $added], JSON_THROW_ON_ERROR), time(), $plan['full'] - $plan['total'], ...$reference]);
    });
    return $batch['token'];
}

/** Makes the licenses of new buyers, as writeLicense() does one by one, and takes their price in one line. Returns [buyer => license id]. */
function batchWriteLicenses(int $publisher, array $courses, array $buyers, array $plan): array
{
    if (!$buyers) return [];
    $defaults = batchDefaults($publisher);
    $limits = platformLimits($defaults);
    $rows = $references = [];
    foreach ($buyers as $index => $buyer) {
        $references[$index] = bin2hex(random_bytes(12));
        $rows[] = [$buyer['name'], '', max(1, $limits['web']), $limits['web'], $limits['android'], $limits['windows'], (int) $defaults['total_device_limit'],
            (int) $defaults['enabled'], $publisher, hash('sha256', licenseKey($references[$index], true)), $references[$index], 1];
    }
    batchInsert('licenses (label,viewer_contact,device_limit,web_device_limit,android_device_limit,windows_device_limit,total_device_limit,enabled,publisher_id,key_hash,public_id,copy_ready)', $rows);
    $made = array_column(batchLookup('SELECT public_id,id FROM licenses WHERE public_id IN (%s)', [], array_values($references)), 'id', 'public_id');
    $ids = array_map(static fn (string $reference): int => (int) $made[$reference], $references);
    $grants = array_map(static fn (int $course): array => [$course, 1], $courses);
    if ($defaults['show_other_courses']) foreach (lockedCourses($publisher, $courses) as $course) $grants[] = [$course['id'], 0];
    $look = defaultMarkOptions($defaults);
    $options = $access = $marks = $fees = [];
    $free = $plan['free'];
    foreach ($ids as $index => $id) {
        $options[] = [$id, (int) $defaults['offline_days'], $look];
        $marks[] = [$id, json_encode([$plan['marks'][$index]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), (int) $defaults['watermark_interval']];
        foreach ($grants as [$course, $full]) $access[] = [$id, $course, $full, 'show'];
        foreach ($plan['fees'] as $item => $amount) $fees[] = [$id, $item, $free > 0 || $plan['wallet']['exempt'] ? 0 : $amount];
        $free--;
    }
    batchInsert('license_options (license_id,offline_days,watermark_options)', $options);
    batchInsert('license_courses (license_id,course_id,full_access,locked_visibility)', $access);
    batchInsert('license_watermarks (license_id,texts,interval_seconds)', $marks);
    batchInsert('license_fees (license_id,item,amount)', $fees);
    if ($plan['wallet']['exempt']) return $ids;
    if ($plan['free']) {
        query('UPDATE wallets SET free_licenses=free_licenses-? WHERE publisher_id=?', [$plan['free'], $publisher]);
        walletEntry($publisher, 0, 'free_license', 'صدور دسته‌ای: ' . persianDigits((string) $plan['free']) . ' لایسنس از لایسنس‌های رایگان');
    }
    if ($paid = count($ids) - $plan['free']) {
        walletEntry($publisher, -array_sum($plan['fees']) * $paid, 'license', 'صدور دسته‌ای: ' . persianDigits((string) $paid) . ' لایسنس' .
            ($plan['sale'] ? ' · ' . persianDigits((string) BATCH_SALE_PERCENT) . '٪ تخفیف' : ''));
    }
    return $ids;
}

function batchIds(string $json): array
{
    $ids = json_decode($json, true) ?: [];
    return isset($ids['new']) ? $ids : ['new' => $ids, 'added' => []];
}

/** The keys of a batch issued earlier: name, watermark, key and whether the license was made then or only got a course. */
function batchKeys(int $publisher, string $token): array
{
    $batch = row('SELECT license_ids,created_at FROM license_batch_issues WHERE publisher_id=? AND token=?', [$publisher, $token]);
    if (!$batch) throw new DomainException('این صدور دسته‌ای پیدا نشد.');
    $ids = batchIds($batch['license_ids']);
    $licenses = [];
    foreach (batchLookup('SELECT n.id,n.label,n.public_id,n.key_hash,n.copy_ready,w.texts FROM licenses n LEFT JOIN license_watermarks w ON w.license_id=n.id
        WHERE n.publisher_id=? AND n.id IN (%s)', [$publisher], array_merge($ids['new'], $ids['added'])) as $license) $licenses[(int) $license['id']] = $license;
    $rows = [];
    foreach (['new', 'added'] as $kind) foreach ($ids[$kind] as $id) {
        if (!$license = $licenses[$id] ?? null) continue; // deleted since
        $key = $license['copy_ready'] ? licenseKey($license['public_id']) : '';
        $rows[] = ['name' => $license['label'], 'mark' => json_decode($license['texts'] ?? '[]', true)[0] ?? '', 'added' => $kind === 'added',
            'key' => $key !== '' && hash_equals($license['key_hash'], hash('sha256', $key)) ? $key : ''];
    }
    return ['at' => (int) $batch['created_at'], 'rows' => $rows, 'token' => $token];
}

/** The latest batches, to download their keys again. */
function batchHistory(int $publisher): array
{
    return array_map(static fn (array $row): array => ['token' => $row['token'], 'at' => (int) $row['created_at'], 'count' => count(array_merge(...array_values(batchIds($row['license_ids']))))],
        query('SELECT token,license_ids,created_at FROM license_batch_issues WHERE publisher_id=? AND created_at IS NOT NULL ORDER BY created_at DESC LIMIT 10', [$publisher])->fetchAll());
}

function sendBatchKeys(int $publisher, string $token): never
{
    $keys = batchKeys($publisher, $token);
    sendWorkbook('videro-keys', [['نام', 'واترمارک', 'کلید ویدرو'],
        ...array_map(static fn (array $row): array => [$row['name'], $row['mark'], $row['key']], $keys['rows'])]);
}
