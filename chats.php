<?php
declare(strict_types=1);

// «پیام به مدرس»: one private, ongoing conversation between a license and the teacher of a course. Unlike the questions under a
// lesson, nobody else ever sees it. The teacher turns it on per course (courses.messages). Pictures and the look of the
// messages are shared with the site's own tickets (tickets.php).

const CHAT_MESSAGES = 5; // messages in a row before the teacher answers
const CHAT_ROWS = 20;
const CHAT_SHOWN = 200; // the latest messages of a long conversation

/**
 * A course this viewer has, with the license that writes and its conversation so far. Null when there is nothing to show:
 * the course is not theirs, or messages are off and there is no earlier conversation to read.
 */
function studentChat(int $course, string $browser): ?array
{
    if (databaseUpgradeError() || $browser === '') return null;
    return row('SELECT c.id,c.title,c.messages,n.id AS license_id,t.id AS chat_id,t.unread FROM license_courses lc
        JOIN courses c ON c.id=lc.course_id JOIN licenses n ON n.id=lc.license_id AND n.enabled=1 JOIN activations a ON a.license_id=n.id
        LEFT JOIN license_options o ON o.license_id=n.id LEFT JOIN student_chats t ON t.license_id=n.id AND t.course_id=c.id
        WHERE lc.course_id=? AND a.browser_hash=? AND ' . platformAccessSql() . ' AND ' . VIEWER_LICENSE_CURRENT . ' AND ' . courseOpens('lc') . '
        AND (c.messages=1 OR t.id IS NOT NULL) ORDER BY t.updated_at DESC,n.id DESC LIMIT 1', [$course, $browser]);
}

/** Courses with an answer from the teacher this viewer has not opened yet, as [course id => true]. */
function freshChats(string $browser): array
{
    if (databaseUpgradeError() || !($licenses = viewerLicenseIds($browser))) return [];
    return array_fill_keys(array_map('intval', query('SELECT DISTINCT course_id FROM student_chats WHERE unread=1 AND license_id IN (' .
        implode(',', array_fill(0, count($licenses), '?')) . ')', $licenses)->fetchAll(PDO::FETCH_COLUMN)), true);
}

function chatMessages(?int $chat): array
{
    if (!$chat) return [];
    return array_reverse(query('SELECT id,from_teacher AS answer,body,images,created_at FROM student_messages WHERE chat_id=? ORDER BY id DESC LIMIT ' . CHAT_SHOWN, [$chat])->fetchAll());
}

function saveChatMessage(int $chat, bool $fromTeacher, string $body, array $images): void
{
    query('INSERT INTO student_messages (chat_id,from_teacher,body,images,created_at) VALUES (?,?,?,?,?)', [$chat, (int) $fromTeacher, $body, implode(',', $images), time()]);
}

function sendToTeacher(array $config, int $course, string $browser): void
{
    $own = studentChat($course, $browser);
    if (!$own || !$own['messages']) throw new DomainException('ارسال پیام به مدرس برای این دوره باز نیست.');
    $uploads = ticketUploads();
    $body = messageText($uploads, 'متن پیام را بنویسید.', MESSAGE_LENGTH);
    $license = (int) $own['license_id'];
    withTicketImages($config, $uploads, static fn (array $images): mixed => transaction(function () use ($course, $license, $body, $images): void {
        row('SELECT id FROM licenses WHERE id=? FOR UPDATE', [$license]); // two sends at the same moment are handled one after the other
        $chat = row('SELECT id,waiting FROM student_chats WHERE license_id=? AND course_id=?', [$license, $course]);
        $now = time();
        if ($chat) {
            $id = (int) $chat['id'];
            $last = query('SELECT from_teacher,body FROM student_messages WHERE chat_id=? ORDER BY id DESC LIMIT ' . CHAT_MESSAGES, [$id])->fetchAll();
            if (!$images && $last && !$last[0]['from_teacher'] && $last[0]['body'] === $body) return; // sent twice
            if ($chat['waiting'] && count($last) === CHAT_MESSAGES && !array_filter(array_column($last, 'from_teacher'))) {
                throw new DomainException('پیام‌هایتان رسیده است. لطفاً منتظر جواب مدرس بمانید.');
            }
            query('UPDATE student_chats SET waiting=1,updated_at=? WHERE id=?', [$now, $id]);
        } else {
            query('INSERT INTO student_chats (course_id,license_id,created_at,updated_at) VALUES (?,?,?,?)', [$course, $license, $now, $now]);
            $id = (int) $GLOBALS['db']->lastInsertId();
        }
        saveChatMessage($id, false, $body, $images);
    }));
}

/** What the student's page shows. Opening it marks the teacher's answer as read. */
function studentChatPage(int $course, string $browser): array
{
    $chat = studentChat($course, $browser) ?? throw new DomainException('ارسال پیام به مدرس برای این دوره باز نیست.');
    if ($chat['unread']) query('UPDATE student_chats SET unread=0 WHERE id=?', [$chat['chat_id']]);
    $notice = (string) ($_SESSION['chat_notice'] ?? '');
    unset($_SESSION['chat_notice']);
    return $chat + ['thread' => chatMessages((int) $chat['chat_id']), 'notice' => $notice];
}

/** In the player, beside the course's support text. */
function chatButton(array $chat, int $lesson): void
{
    ?><a class="button small <?= $chat['messages'] ? 'accent' : 'secondary' ?> chat-open" data-chat-open href="?page=chat&amp;course=<?= (int) $chat['id'] ?><?= $lesson ? '&amp;id=' . $lesson : '' ?>"><?= icon('mail', 17) ?><?= $chat['messages'] ? 'ارسال پیام به مدرس' : 'پیام‌های شما و مدرس' ?><?php if ($chat['unread']): ?> <b class="answer-tag">جواب تازه</b><?php endif; ?></a><?php
}

/** Sends one picture of a conversation, only to its student or its teacher. */
function sendChatImage(array $config, int $message, int $index, int $publisher): never
{
    $row = row('SELECT m.images,t.license_id,c.publisher_id FROM student_messages m JOIN student_chats t ON t.id=m.chat_id JOIN courses c ON c.id=t.course_id WHERE m.id=?', [$message]);
    $own = $row && (($publisher && (int) $row['publisher_id'] === $publisher) || in_array((int) $row['license_id'], viewerLicenseIds(browserHash()), true));
    sendStoredImage($config, $own ? messageImages($row)[$index] ?? '' : '');
}

/** Pictures of all conversations of a course or of one conversation, to remove from the disk after their rows. */
function chatPictures(string $column, int $id): array
{
    if (databaseUpgradeError()) return [];
    $where = $column === 'course' ? 't.course_id=?' : 't.id=?';
    return array_merge(...array_map('messageImages', query("SELECT m.images FROM student_messages m JOIN student_chats t ON t.id=m.chat_id WHERE m.images<>'' AND $where", [$id])->fetchAll()));
}

// ---- Teacher side ----

/** The teacher's switch in the course form. A form without this field changes nothing. */
function chatField(bool $on = false): void
{
    ?><div class="questions-field"><input type="hidden" name="messages_field" value="1">
        <label class="check"><input type="checkbox" name="messages" value="1"<?= checked($on) ?>> <span><b>دانشجوها بتوانند به من پیام بدهند</b>
            <small class="muted">زیر پلیر این دوره دکمهٔ «ارسال پیام به مدرس» می‌آید. هر دانشجو فقط گفت‌وگوی خودش را می‌بیند و شما از «پیام‌ها» در منوی پنل جواب می‌دهید. اگر خاموشش کنید، پیام تازه نمی‌آید ولی گفت‌وگوهای قبلی می‌مانند.</small></span></label></div>
    <?php
}

function saveChatField(int $course): void
{
    if (isset($_POST['messages_field'])) query('UPDATE courses SET messages=? WHERE id=?', [(int) isset($_POST['messages']), $course]);
}

function waitingChats(int $publisher): int
{
    if (databaseUpgradeError()) return 0;
    return (int) query('SELECT COUNT(*) FROM student_chats t JOIN courses c ON c.id=t.course_id WHERE c.publisher_id=? AND t.waiting=1', [$publisher])->fetchColumn();
}

function ownedChat(int $id, int $publisher): array
{
    return row('SELECT t.*,c.title AS course,c.messages,n.label,n.viewer_contact FROM student_chats t JOIN courses c ON c.id=t.course_id JOIN licenses n ON n.id=t.license_id
        WHERE t.id=? AND c.publisher_id=?', [$id, $publisher]) ?? throw new DomainException('این گفت‌وگو پیدا نشد؛ شاید حذف شده باشد.');
}

/** The teacher answers, marks a conversation as needing no answer, or deletes it. Returns [notice, conversation to open]. */
function teacherChatAction(array $config, string $action, int $id, int $publisher): array
{
    ownedChat($id, $publisher);
    if ($action === 'chat_delete') {
        $images = chatPictures('chat', $id);
        query('DELETE FROM student_chats WHERE id=?', [$id]);
        removeTicketImages($config, $images);
        return ['گفت‌وگو حذف شد.', 0];
    }
    if ($action === 'chat_done') {
        query('UPDATE student_chats SET waiting=0 WHERE id=?', [$id]);
        return ['این گفت‌وگو از بی‌جواب‌ها برداشته شد.', 0];
    }
    $uploads = ticketUploads();
    $body = messageText($uploads, 'جواب را بنویسید.', REPLY_LENGTH);
    withTicketImages($config, $uploads, static fn (array $images): mixed => transaction(function () use ($id, $body, $images): void {
        row('SELECT id FROM student_chats WHERE id=? FOR UPDATE', [$id]) ?? throw new DomainException('این گفت‌وگو حذف شده است.');
        saveChatMessage($id, true, $body, $images);
        query('UPDATE student_chats SET waiting=0,unread=1,updated_at=? WHERE id=?', [time(), $id]);
    }));
    return ['جواب شما ثبت شد. دانشجو آن را در همان گفت‌وگو می‌بیند.', $id];
}

/** The teacher's list: the conversations of all their courses, those waiting longest first. */
function teacherChats(int $publisher): array
{
    $answered = ($_GET['state'] ?? '') === 'answered';
    $course = max(0, (int) ($_GET['course'] ?? 0));
    $number = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
    $from = ' FROM student_chats t JOIN courses c ON c.id=t.course_id JOIN licenses n ON n.id=t.license_id WHERE c.publisher_id=?' . ($course ? ' AND c.id=?' : '');
    $values = $course ? [$publisher, $course] : [$publisher];
    $rows = query('SELECT t.*,c.title AS course,n.label,(SELECT m.body FROM student_messages m WHERE m.chat_id=t.id ORDER BY m.id DESC LIMIT 1) AS body' . $from .
        ($answered ? ' AND t.waiting=0 ORDER BY t.updated_at DESC,t.id DESC' : ' AND t.waiting=1 ORDER BY t.updated_at,t.id') .
        ' LIMIT ' . (CHAT_ROWS + 1) . ' OFFSET ' . ($number - 1) * CHAT_ROWS, $values)->fetchAll();
    return ['rows' => array_slice($rows, 0, CHAT_ROWS), 'more' => count($rows) > CHAT_ROWS, 'answered' => $answered, 'course' => $course, 'number' => $number,
        'counts' => array_map('intval', row('SELECT COALESCE(SUM(t.waiting=1),0) AS waiting,COALESCE(SUM(t.waiting=0),0) AS answered' . $from, $values)),
        'on' => (int) query('SELECT COUNT(*) FROM courses WHERE publisher_id=? AND messages=1', [$publisher])->fetchColumn(),
        'courses' => query('SELECT c.id,c.title FROM courses c WHERE c.publisher_id=? AND EXISTS (SELECT 1 FROM student_chats t WHERE t.course_id=c.id) ORDER BY c.id DESC', [$publisher])->fetchAll(PDO::FETCH_KEY_PAIR)];
}

function teacherChatPage(int $publisher, int $id): array
{
    $notice = (string) ($_SESSION['chat_notice'] ?? '');
    unset($_SESSION['chat_notice']);
    if ($id) return ['chat' => ownedChat($id, $publisher), 'thread' => chatMessages($id), 'notice' => $notice];
    $page = teacherChats($publisher);
    if (!$page['rows'] && $page['number'] > 1) { // the last one on this page was just answered
        $_GET['p'] = $page['number'] - 1;
        $page = teacherChats($publisher);
    }
    return $page + ['chat' => null, 'notice' => $notice];
}
