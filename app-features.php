<?php
declare(strict_types=1);

// What the Windows and Android apps show besides playing lessons: course announcements, free mini courses, questions under a
// lesson and messages to the teacher. The rules are the web player's own (announcements.php, questions.php, chats.php);
// this file only turns them into the apps' JSON. Included by android-api.php.

/** One announcement or mini course as the apps need it: names, cover, outline and the token that plays it. */
function appAnnouncement(array $config, ?array $item): ?array
{
    return $item ? $item + ['cover' => coverUrl($config, $item['course'])] : null;
}

function appAnnouncements(array $config, string $browser): array
{
    $found = viewerAnnouncements($browser);
    return ['window' => appAnnouncement($config, $found['window']),
        'bar' => array_map(static fn (array $item): ?array => appAnnouncement($config, $item), $found['bar'])];
}

/** Extra fields of one course in the catalog. $chats: courses with an answer from the teacher not opened yet. */
function appCourseExtras(array $course, string $browser, array $chats): array
{
    if ($course['locked']) {
        $mini = offeredMini((int) $course['id']);
        return ['locked' => true, 'mini' => $mini['free_token'] ?? null, 'messages' => null,
            'contact' => trim((string) $course['contact']) !== '' ? $course['contact'] : 'برای گرفتن این دوره با مدرس تماس بگیرید.'];
    }
    $chat = studentChat((int) $course['id'], $browser);
    return ['locked' => false, 'mini' => null, 'contact' => $course['closed'] ? COURSE_CLOSED_MESSAGE : $course['contact'],
        'messages' => $chat ? ['on' => (bool) $chat['messages'], 'fresh' => isset($chats[(int) $course['id']])] : null];
}

/** The free mini course behind a link token, like the web's page "free". Null when the link doesn't exist any more. */
function appMini(array $config, string $token): ?array
{
    $mini = $token === '' || databaseUpgradeError() ? null : row('SELECT h.*,c.title AS course_title,c.publisher_id,p.name AS teacher FROM chapters h
        JOIN courses c ON c.id=h.course_id JOIN publishers p ON p.id=c.publisher_id WHERE h.free_token=?', [$token]);
    if (!$mini) return null;
    if (teacherClosed((int) $mini['publisher_id'])) throw new DomainException(MINI_CLOSED_MESSAGE);
    $lessons = array_map(static fn (array $lesson): array => ['id' => (int) $lesson['id'], 'title' => $lesson['title'],
        'description' => $lesson['description'], 'kind' => $lesson['kind'], 'allowed' => true],
        query('SELECT id,title,description,kind FROM lessons WHERE chapter_id=? ORDER BY position,id', [$mini['id']])->fetchAll());
    $others = array_map(static fn (array $other): array => ['token' => $other['free_token'], 'title' => $other['title'],
        'course_title' => $other['course_title'], 'lessons' => (int) $other['lessons'], 'seconds' => (int) $other['seconds'],
        'cover' => coverUrl($config, (int) $other['course_id'])], otherMiniCourses((int) $mini['id'], (int) $mini['publisher_id']));
    return ['token' => $token, 'title' => $mini['title'], 'course' => (int) $mini['course_id'], 'course_title' => $mini['course_title'], 'teacher' => $mini['teacher'],
        'cover' => coverUrl($config, (int) $mini['course_id']), 'lessons' => $lessons, 'outline' => miniOutline($mini['free_outline']), 'others' => $others,
        'button' => $mini['free_button_url'] !== null ? ['label' => $mini['free_button_label'], 'url' => $mini['free_button_url']] : null];
}

/** The questions a viewer sees under a lesson that is open for them. */
function appQuestions(int $lesson, string $browser): array
{
    $playing = $lesson && !databaseUpgradeError() ? playback($lesson) : null;
    if (!$playing || !lessonTakesQuestions($playing)) throw new DomainException('سؤال و جواب این قسمت باز نیست. دوره‌ها را همگام‌سازی کنید.');
    $found = lessonQuestions($lesson, $browser);
    return ['limit' => QUESTION_LENGTH, 'new' => $found['new'], 'waiting' => array_column($found['waiting'], 'question'),
        'answered' => array_map(static fn (array $row): array => ['question' => $row['question'], 'answer' => $row['answer'],
            'own' => $row['own'], 'new' => $row['new']], $found['answered'])];
}

/** The viewer's private conversation with the teacher of a course. Reading it marks the answers as seen. */
function appChat(int $course, string $browser): array
{
    $chat = studentChatPage($course, $browser);
    return ['course' => $course, 'title' => $chat['title'], 'on' => (bool) $chat['messages'],
        'limit' => MESSAGE_LENGTH, 'max_images' => TICKET_IMAGES, 'max_image_bytes' => ticketImageBytes(),
        'messages' => array_map(static fn (array $message): array => ['id' => (int) $message['id'], 'teacher' => (bool) $message['answer'],
            'body' => $message['body'], 'images' => count(messageImages($message)), 'at' => (int) $message['created_at']], $chat['thread'])];
}

/** Answers the requests of these features, or returns when $action is none of them. */
function appFeatures(array $config, string $method, string $action): void
{
    $id = max(0, (int) ($_GET['id'] ?? 0));
    if ($method === 'GET') {
        switch ($action) {
            case 'mini':
                androidResponse(appMini($config, freeTokenParam()) ?? throw new DomainException('این مینی‌دوره دیگر در دسترس نیست.'));
            case 'questions':
                androidResponse(appQuestions($id, browserHash()));
            case 'chat':
                androidResponse(appChat($id, browserHash()));
            case 'chat_image':
                sendChatImage($config, $id, max(0, (int) ($_GET['n'] ?? 0)), 0);
        }
        return;
    }
    if ($method !== 'POST') return;
    if ($action === 'chat_send') { // a form with pictures, not JSON
        refuseOversizedTicket();
        sendToTeacher($config, $id, browserHash());
        androidResponse(appChat($id, browserHash()));
    }
    if (!in_array($action, ['question_ask', 'questions_seen', 'announcement'], true)) return;
    $body = json_decode(file_get_contents('php://input', false, null, 0, 16384), true);
    $id = max(0, (int) ($body['id'] ?? 0));
    if ($action === 'question_ask') {
        $_POST['question'] = $body['question'] ?? '';
        askQuestion($id, browserHash());
        androidResponse(appQuestions($id, browserHash()));
    }
    if ($action === 'questions_seen') markAnswersSeen($id, browserHash());
    elseif (!databaseUpgradeError()) markAnnouncement(browserHash(), $id, !empty($body['opened']));
    androidResponse(['ok' => true]);
}
