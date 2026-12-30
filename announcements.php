<?php
declare(strict_types=1);

// A teacher announces a course to the people who already hold one of their licenses: the next time such a viewer comes in
// (web, Windows or Android) a window presents the course, its outline and its free mini course.
// The rule that keeps it from becoming spam is the primary key of announcement_licenses: one row per course and license,
// written once. Stopping, starting again or changing the mini course never makes a second one.

const ANNOUNCEMENT_BAR_DAYS = 30; // how long the small bar above the course list stays after the window was shown
const ANNOUNCEMENT_BAR_LIMIT = 3;

/** Licenses a course can be announced to: this teacher's working licenses that don't open the course itself. */
function announcementAudience(): string
{
    return ' FROM licenses n LEFT JOIN license_options o ON o.license_id=n.id
    WHERE n.publisher_id=? AND n.enabled=1 AND (o.test_expires_at IS NULL OR o.test_expires_at>UNIX_TIMESTAMP())
        AND NOT EXISTS (SELECT 1 FROM license_courses lc WHERE lc.license_id=n.id AND lc.course_id=? AND ' . courseOpens('lc') . ')';
}

/** The course's mini courses with at least one lesson that plays now, the course's own one first. */
function announcementMinis(int $course): array
{
    return query("SELECT h.id,h.title,h.free_token,h.free_outline,h.free_announce,COUNT(*) AS lessons,COALESCE(SUM(l.duration_seconds),0) AS seconds
        FROM chapters h JOIN lessons l ON l.chapter_id=h.id
        WHERE h.course_id=? AND h.free_token IS NOT NULL
            AND l.kind<>'video' AND (l.kind<>'upload' OR l.video_status IS NULL OR l.video_status='ready')
        GROUP BY h.id,h.title,h.free_token,h.free_outline,h.free_announce ORDER BY h.free_announce,h.id", [$course])->fetchAll();
}

/** The mini course a viewer is offered beside a course they don't have. */
function offeredMini(int $course): ?array
{
    return databaseUpgradeError() || courseClosed($course) ? null : announcementMinis($course)[0] ?? null;
}

/** What the window shows for a course and one of its mini courses. The outline is the written one, else the course's own chapters. */
function announcementContent(array $course, array $mini, array $minis): array
{
    $outline = miniOutline($mini['free_outline']);
    foreach ($minis as $other) $outline = $outline ?: miniOutline($other['free_outline']);
    if (!$outline) {
        foreach (query('SELECT h.id,h.title AS chapter,l.title FROM chapters h LEFT JOIN lessons l ON l.chapter_id=h.id
            WHERE h.course_id=? AND h.free_token IS NULL ORDER BY h.position,h.id,l.position,l.id', [$course['id']]) as $line) {
            $outline[$line['id']] ??= ['title' => $line['chapter'], 'items' => []];
            if ($line['title'] !== null) $outline[$line['id']]['items'][] = $line['title'];
        }
        $outline = array_values($outline);
    }
    return ['course' => (int) $course['id'], 'title' => $course['title'], 'teacher' => $course['teacher'], 'outline' => $outline,
        'token' => $mini['free_token'], 'mini' => $mini['title'], 'lessons' => (int) $mini['lessons'], 'seconds' => (int) $mini['seconds']];
}

/** Everything the course page shows the teacher about the announcement of one course. */
function announcementState(int $publisher, array $course): array
{
    $minis = announcementMinis((int) $course['id']);
    $saved = row('SELECT * FROM course_announcements WHERE course_id=?', [$course['id']]);
    $total = (int) query('SELECT COUNT(*)' . announcementAudience(), [$publisher, $course['id']])->fetchColumn();
    $sent = (int) query('SELECT COUNT(*)' . announcementAudience() .
        ' AND EXISTS (SELECT 1 FROM announcement_licenses al WHERE al.license_id=n.id AND al.course_id=?)',
        [$publisher, $course['id'], $course['id']])->fetchColumn();
    $count = row('SELECT COUNT(seen_at) AS seen,COUNT(opened_at) AS opened FROM announcement_licenses WHERE course_id=?', [$course['id']]);
    $chosen = (int) ($saved['chapter_id'] ?? 0);
    if (!in_array($chosen, array_map('intval', array_column($minis, 'id')), true)) $chosen = (int) ($minis[0]['id'] ?? 0);
    $teacher = (string) query('SELECT name FROM publishers WHERE id=?', [$publisher])->fetchColumn();
    return ['minis' => $minis, 'chosen' => $chosen, 'started' => $saved !== null, 'active' => (bool) ($saved['active'] ?? false),
        'show_outline' => (bool) ($saved['show_outline'] ?? true),
        'total' => $total, 'sent' => $sent, 'new' => $total - $sent, 'seen' => (int) $count['seen'], 'opened' => (int) $count['opened'],
        'previews' => array_map(fn (array $mini): array => ['mini_id' => (int) $mini['id']] +
            announcementContent(['teacher' => $teacher] + $course, $mini, $minis), $minis)];
}

/** Sends the announcement to the licenses that never got it, or with $send off only saves the teacher's choices. Returns how many. */
function sendAnnouncement(int $publisher, int $course, int $chapter, bool $outline, bool $send): int
{
    return transaction(function () use ($publisher, $course, $chapter, $outline, $send): int {
        if (!row('SELECT id FROM courses WHERE id=? AND publisher_id=? FOR UPDATE', [$course, $publisher])) {
            throw new DomainException('دوره یافت نشد.');
        }
        if (!in_array($chapter, array_map('intval', array_column(announcementMinis($course), 'id')), true)) {
            throw new DomainException('برای اعلان، مینی‌دوره باید حداقل یک قسمت آماده داشته باشد.');
        }
        if (!$send) {
            query('UPDATE course_announcements SET chapter_id=?,show_outline=? WHERE course_id=?', [$chapter, (int) $outline, $course]);
            return 0;
        }
        $now = time();
        $sent = query('INSERT IGNORE INTO announcement_licenses (course_id,license_id,sent_at) SELECT ?,n.id,?' . announcementAudience(),
            [$course, $now, $publisher, $course])->rowCount();
        query('INSERT INTO course_announcements (course_id,chapter_id,show_outline,created_at) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE chapter_id=VALUES(chapter_id),show_outline=VALUES(show_outline),active=1', [$course, $chapter, (int) $outline, $now]);
        return $sent;
    });
}

/** The day in Tehran, as a number: a viewer gets at most one window from the same teacher in a day. */
function announcementDay(int $time): int
{
    return intdiv($time + 12600, 86400);
}

/**
 * What this viewer should see: 'window' is the one announcement to open now (or null), 'bar' the ones already shown that
 * stay as a small bar above the course list. All the viewer's licenses on this device count as one person.
 */
function viewerAnnouncements(string $browser): array
{
    $none = ['window' => null, 'bar' => []];
    if (databaseUpgradeError() || !($licenses = viewerLicenseIds($browser))) return $none;
    $marks = implode(',', array_fill(0, count($licenses), '?'));
    $rows = query("SELECT c.id,c.title,c.publisher_id,p.name AS teacher,a.chapter_id,a.show_outline,MIN(al.sent_at) AS sent_at,MAX(al.seen_at) AS seen_at
        FROM announcement_licenses al JOIN course_announcements a ON a.course_id=al.course_id AND a.active=1
        JOIN courses c ON c.id=al.course_id JOIN publishers p ON p.id=c.publisher_id AND p.blocked=0
        WHERE al.license_id IN ($marks)
            AND NOT EXISTS (SELECT 1 FROM license_courses lc WHERE lc.course_id=c.id AND lc.license_id IN ($marks) AND " . courseOpens('lc') . ")
        GROUP BY c.id,c.title,c.publisher_id,p.name,a.chapter_id,a.show_outline ORDER BY sent_at,c.id", [...$licenses, ...$licenses])->fetchAll();
    if (!$rows) return $none;
    $last = query("SELECT c.publisher_id,MAX(al.seen_at) FROM announcement_licenses al JOIN courses c ON c.id=al.course_id
        WHERE al.license_id IN ($marks) GROUP BY c.publisher_id", $licenses)->fetchAll(PDO::FETCH_KEY_PAIR);
    $content = function (array $course): ?array {
        $minis = announcementMinis((int) $course['id']);
        if (!$minis) return null; // its videos were deleted or are still being prepared
        $index = array_search((int) $course['chapter_id'], array_map('intval', array_column($minis, 'id')), true);
        $item = announcementContent($course, $minis[$index === false ? 0 : $index], $minis);
        if (!$course['show_outline']) $item['outline'] = [];
        return $item;
    };
    $rows = array_filter($rows, static fn (array $course): bool => !teacherClosed((int) $course['publisher_id']));
    $window = null;
    $bar = [];
    $today = announcementDay(time());
    foreach ($rows as $course) {
        if ($course['seen_at'] === null) {
            $shown = $last[$course['publisher_id']] ?? null;
            if (!$window && ($shown === null || announcementDay((int) $shown) < $today)) $window = $content($course);
        } elseif ((int) $course['seen_at'] > time() - ANNOUNCEMENT_BAR_DAYS * 86400) {
            $bar[] = $course;
        }
    }
    usort($bar, static fn (array $a, array $b): int => (int) $b['seen_at'] <=> (int) $a['seen_at']);
    $bar = array_values(array_filter(array_map($content, array_slice($bar, 0, ANNOUNCEMENT_BAR_LIMIT))));
    return ['window' => $window, 'bar' => $bar];
}

/** The viewer saw the window, or opened the mini course from it. Only announcements really sent to this viewer change. */
function markAnnouncement(string $browser, int $course, bool $opened): void
{
    if (!($licenses = viewerLicenseIds($browser))) return;
    $marks = implode(',', array_fill(0, count($licenses), '?'));
    $now = time();
    query('UPDATE announcement_licenses SET ' . ($opened ? 'opened_at=COALESCE(opened_at,?),' : '') . "seen_at=COALESCE(seen_at,?)
        WHERE course_id=? AND license_id IN ($marks)", [...($opened ? [$now] : []), $now, $course, ...$licenses]);
}
