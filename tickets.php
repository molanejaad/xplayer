<?php
declare(strict_types=1);

// «ارتباط با ما»: anyone can write to the site without an account. A visitor proves their mobile number with a text-message
// code; a teacher writes from the panel. Both end up in the CRM. `contacts` has one row per number: it is the owner's list of
// people to call, and also the row that is locked while a number's tickets change.

const TICKET_TOPICS = ['start' => 'می‌خواهم مدرس شوم', 'price' => 'قیمت‌ها و پلن فضا', 'technical' => 'مشکل فنی',
    'payment' => 'پرداخت و کیف پول', 'buyer' => 'دوره‌ای خریده‌ام و مشکل دارم', 'other' => 'موضوع دیگر'];
const VISITOR_TOPICS = ['start', 'price', 'technical', 'buyer', 'other'];
const TEACHER_TOPICS = ['technical', 'payment', 'price', 'other'];
const MESSAGE_LENGTH = 1000; // characters in a message to the site or to a teacher
const REPLY_LENGTH = 2000; // and in the answer
const TICKETS_OPEN = 3; // open tickets one number may have
const TICKET_MESSAGES = 5; // messages in a row before the site answers
const TICKET_IMAGES = 3; // pictures in one message
const TICKET_IMAGE_BYTES = 10 * 1048576;
const CONTACT_LOGIN_SECONDS = 90 * 86400;
const CALLS_PER_HOUR = 20; // call requests from one address, since they need no code; mobile networks put many people behind one

/** Who is writing: the signed-in teacher, or a visitor whose number this browser has proved. Null when unknown. */
function contactPerson(int $publisher): ?array
{
    if ($publisher) {
        $teacher = row('SELECT name,mobile FROM publishers WHERE id=?', [$publisher]);
        return $teacher ? ['mobile' => $teacher['mobile'], 'name' => $teacher['name'], 'publisher' => $publisher] : null;
    }
    $token = accessToken($_COOKIE['xp_contact'] ?? null);
    $contact = $token === '' ? null : row('SELECT c.mobile,c.name FROM contact_logins l JOIN contacts c ON c.mobile=l.mobile
        WHERE l.token_hash=? AND l.expires_at>?', [hash('sha256', $token), time()]);
    return $contact ? $contact + ['publisher' => 0] : null;
}

/** The condition for a person's own tickets (alias t), as [SQL, values]. */
function ownTickets(array $person): array
{
    // A teacher keeps their tickets when their number changes; whoever holds the old number later doesn't get them.
    return $person['publisher'] ? ['(t.publisher_id=? OR (t.publisher_id IS NULL AND t.mobile=?))', [$person['publisher'], $person['mobile']]]
        : ['t.mobile=? AND (t.publisher_id IS NULL OR EXISTS (SELECT 1 FROM publishers o WHERE o.id=t.publisher_id AND o.mobile=t.mobile))', [$person['mobile']]];
}

function personTickets(array $person): array
{
    [$where, $values] = ownTickets($person);
    return query("SELECT t.*,(SELECT m.body FROM ticket_messages m WHERE m.ticket_id=t.id ORDER BY m.id LIMIT 1) AS body
        FROM tickets t WHERE $where ORDER BY t.unread DESC,t.updated_at DESC LIMIT 50", $values)->fetchAll();
}

function personTicket(array $person, int $id): ?array
{
    [$where, $values] = ownTickets($person);
    return row("SELECT t.* FROM tickets t WHERE t.id=? AND $where", [$id, ...$values]);
}

function ticketMessages(int $ticket): array
{
    return query('SELECT *,from_site AS answer FROM ticket_messages WHERE ticket_id=? ORDER BY id', [$ticket])->fetchAll();
}

/** Answers a teacher has not opened yet, for the number beside the panel menu. */
function unreadAnswers(int $publisher): int
{
    if (databaseUpgradeError() || !($person = contactPerson($publisher))) return 0;
    [$where, $values] = ownTickets($person);
    return (int) query("SELECT COUNT(*) FROM tickets t WHERE t.unread=1 AND $where", $values)->fetchColumn();
}

/** Largest picture in whole megabytes that this server really accepts: php.ini may allow less than TICKET_IMAGE_BYTES. */
function ticketImageBytes(): int
{
    $limit = static function (string $name, int $share): int {
        $value = trim((string) ini_get($name));
        $bytes = (int) $value * (['K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper(substr($value, -1))] ?? 1);
        return $bytes > 0 ? intdiv($bytes, $share) : TICKET_IMAGE_BYTES;
    };
    // All pictures of a message travel in one form, together with its text.
    $bytes = min(TICKET_IMAGE_BYTES, $limit('upload_max_filesize', 1), $limit('post_max_size', TICKET_IMAGES));
    return max(1, intdiv($bytes, 1048576)) * 1048576;
}

/** Stops a form that was larger than post_max_size: PHP drops all its fields, so it would look like an expired one. */
function refuseOversizedTicket(): void
{
    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        throw new DomainException('حجم عکس‌ها زیاد بود و پیام نرسید. عکس کمتر یا کوچک‌تری بفرستید.');
    }
}

/** Checks the pictures sent with a message before anything is saved, as [temporary file, extension] each. */
function ticketUploads(): array
{
    $files = $_FILES['images'] ?? null;
    if (!is_array($files) || !is_array($files['tmp_name'] ?? null)) return [];
    $uploads = [];
    foreach ($files['tmp_name'] as $key => $file) {
        $problem = $files['error'][$key] ?? UPLOAD_ERR_NO_FILE;
        if ($problem === UPLOAD_ERR_NO_FILE) continue;
        if (in_array($problem, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $files['size'][$key] > ticketImageBytes()) {
            throw new DomainException('حجم هر عکس باید کمتر از ' . fa(intdiv(ticketImageBytes(), 1048576)) . ' مگابایت باشد.');
        }
        if ($problem !== UPLOAD_ERR_OK || !is_uploaded_file($file)) throw new DomainException('آپلود عکس کامل نشد. دوباره امتحان کنید.');
        $extension = COVER_TYPES[(new finfo(FILEINFO_MIME_TYPE))->file($file)] ?? null;
        if (!$extension || !@getimagesize($file)) throw new DomainException('فقط عکس JPG، PNG یا WebP بفرستید.');
        $uploads[] = [$file, $extension];
    }
    if (count($uploads) > TICKET_IMAGES) throw new DomainException('در هر پیام حداکثر ' . fa(TICKET_IMAGES) . ' عکس بفرستید.');
    return $uploads;
}

/** Pictures of a ticket that still waits for the text-message code are kept apart, in drafts. */
function ticketImagePath(array $config, string $name, bool $draft = false): string
{
    return privateStorage($config) . '/ticket-images/' . ($draft ? 'drafts/' : '') . $name;
}

function storeTicketImages(array $config, array $uploads, bool $draft = false): array
{
    if (!$uploads) return [];
    $folder = ticketImagePath($config, '', $draft);
    if (!is_dir($folder) && !@mkdir($folder, 0750, true) && !is_dir($folder)) throw new DomainException('ذخیرهٔ عکس ممکن نشد. پیام را بدون عکس بفرستید.');
    if ($draft) { // the ones nobody came back for
        foreach (glob($folder . '*') ?: [] as $file) if (is_file($file) && filemtime($file) < time() - 86400) @unlink($file);
    }
    $names = [];
    foreach ($uploads as [$file, $extension]) {
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($file, $folder . $name)) {
            removeTicketImages($config, $names, $draft);
            throw new DomainException('ذخیرهٔ عکس ممکن نشد. پیام را بدون عکس بفرستید.');
        }
        $names[] = $name;
    }
    return $names;
}

function removeTicketImages(array $config, array $names, bool $draft = false): void
{
    foreach ($names as $name) @unlink(ticketImagePath($config, $name, $draft));
}

/** Saves the pictures of a message, then the message; if the message can't be saved, its pictures go too. */
function withTicketImages(array $config, array $uploads, callable $save): mixed
{
    $names = storeTicketImages($config, $uploads);
    try {
        return $save($names);
    } catch (Throwable $exception) {
        removeTicketImages($config, $names);
        throw $exception;
    }
}

function messageImages(array $message): array
{
    return $message['images'] === '' ? [] : explode(',', $message['images']);
}

/** Sends one picture of a message. $person: only from their own tickets; null is the site owner in the CRM. */
function sendTicketImage(array $config, int $message, int $index, ?array $person): never
{
    $row = row('SELECT ticket_id,images FROM ticket_messages WHERE id=?', [$message]);
    sendStoredImage($config, $row && (!$person || personTicket($person, (int) $row['ticket_id'])) ? messageImages($row)[$index] ?? '' : '');
}

function sendStoredImage(array $config, string $name): never
{
    session_write_close();
    $file = preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $name) ? ticketImagePath($config, $name) : '';
    if ($file === '' || !is_file($file)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . array_search(pathinfo($file, PATHINFO_EXTENSION), COVER_TYPES, true));
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=86400');
    readfile($file);
    exit;
}

/** The text of a message in a conversation; pictures alone are enough. */
function messageText(array $uploads, string $empty, int $max): string
{
    if ($uploads && (!is_string($_POST['message'] ?? null) || trim($_POST['message']) === '')) return '';
    return longField('message', $max, $empty);
}

/** The text box of a message with its limit; ui.js turns the limit into a running count. $orImage: pictures alone are enough. */
function messageField(string $label, int $max, int $rows, string $value = '', bool $orImage = false): void
{
    ?><div class="message-field"><label><?= $label ?><textarea name="message" rows="<?= $rows ?>" maxlength="<?= $max ?>" required<?= $orImage ? ' data-or-image' : '' ?> data-count><?= e($value) ?></textarea></label>
        <small class="muted" data-count-note>حداکثر <?= fa($max) ?> حرف</small></div>
    <?php
}

/** The button that adds pictures to a message (see ui.js). $kept: pictures already waiting with an unfinished ticket. */
function ticketImagesField(int $kept = 0): void
{
    ?><div class="ticket-images" data-ticket-images data-max="<?= TICKET_IMAGES ?>" data-max-bytes="<?= ticketImageBytes() ?>">
        <label class="exam-image-pick"><?= icon('image', 16) ?><span>افزودن عکس (اختیاری)</span><input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
        <small class="muted" data-ticket-images-note role="status"><?= $kept ? fa($kept) . ' عکسی که انتخاب کرده بودید همراه تیکت می‌رود. عکس تازه جای آن‌ها را می‌گیرد.' : 'تا ' . fa(TICKET_IMAGES) . ' عکس، هر کدام حداکثر ' . fa(intdiv(ticketImageBytes(), 1048576)) . ' مگابایت' ?></small>
        <div class="ticket-previews" data-ticket-images-list></div></div>
    <?php
}

/** Topic and text of the new-ticket form. */
function ticketInput(bool $teacher): array
{
    $topic = $_POST['topic'] ?? '';
    if (!is_string($topic) || !in_array($topic, $teacher ? TEACHER_TOPICS : VISITOR_TOPICS, true)) throw new DomainException('موضوع تیکت را انتخاب کنید.');
    return ['topic' => $topic, 'message' => longField('message', MESSAGE_LENGTH, 'متن تیکت را بنویسید.')];
}

function saveTicketMessage(int $ticket, bool $fromSite, string $body, array $images): void
{
    query('INSERT INTO ticket_messages (ticket_id,from_site,body,created_at,images) VALUES (?,?,?,?,?)', [$ticket, (int) $fromSite, $body, time(), implode(',', $images)]);
}

/** Opens a ticket for a person whose number is proved. The same text sent twice is one ticket. */
function createTicket(array $person, string $topic, string $message, array $images = []): int
{
    [$id, $new] = transaction(function () use ($person, $topic, $message, $images): array {
        $now = time();
        query('INSERT INTO contacts (mobile,name,verified,created_at,last_at) VALUES (?,?,1,?,?)
            ON DUPLICATE KEY UPDATE name=VALUES(name),verified=1,last_at=VALUES(last_at)', [$person['mobile'], $person['name'], $now, $now]);
        $open = query('SELECT t.id,t.topic,(SELECT m.body FROM ticket_messages m WHERE m.ticket_id=t.id ORDER BY m.id DESC LIMIT 1) AS body
            FROM tickets t WHERE t.mobile=? AND t.closed_at IS NULL', [$person['mobile']])->fetchAll();
        foreach ($open as $ticket) if (!$images && $ticket['topic'] === $topic && $ticket['body'] === $message) return [(int) $ticket['id'], false];
        if (count($open) >= TICKETS_OPEN) {
            throw new DomainException(fa(TICKETS_OPEN) . ' تیکت باز دارید. ادامهٔ گفت‌وگو را در همان تیکت‌ها بنویسید.');
        }
        $publisher = $person['publisher'] ?: query('SELECT id FROM publishers WHERE mobile=?', [$person['mobile']])->fetchColumn();
        query('INSERT INTO tickets (mobile,publisher_id,topic,created_at,updated_at) VALUES (?,?,?,?,?)',
            [$person['mobile'], $publisher ?: null, $topic, $now, $now]);
        $id = (int) $GLOBALS['db']->lastInsertId();
        saveTicketMessage($id, false, $message, $images);
        return [$id, true];
    });
    if ($new) tellOwner('تیکت تازه', $person['mobile']);
    return $id;
}

function continueTicket(array $person, int $id, string $message, array $images): void
{
    if (!personTicket($person, $id)) throw new DomainException('این تیکت پیدا نشد.');
    transaction(function () use ($id, $message, $images): void {
        $ticket = row('SELECT mobile,closed_at FROM tickets WHERE id=? FOR UPDATE', [$id]);
        if (!$ticket || $ticket['closed_at'] !== null) throw new DomainException('این تیکت بسته شده است. برای سؤال تازه، تیکت تازه بزنید.');
        $last = query('SELECT from_site,body FROM ticket_messages WHERE ticket_id=? ORDER BY id DESC LIMIT ' . TICKET_MESSAGES, [$id])->fetchAll();
        if (!$images && $last && !$last[0]['from_site'] && $last[0]['body'] === $message) return; // sent twice
        if (count($last) === TICKET_MESSAGES && !array_filter(array_column($last, 'from_site'))) {
            throw new DomainException('پیام‌هایتان رسیده است. لطفاً منتظر جواب ما بمانید.');
        }
        saveTicketMessage($id, false, $message, $images);
        query('UPDATE tickets SET waiting=1,updated_at=? WHERE id=?', [time(), $id]);
        query('UPDATE contacts SET last_at=? WHERE mobile=?', [time(), $ticket['mobile']]);
    });
}

/** Someone asks to be called. The number is not proved, so nothing but the request itself is stored under it. */
function askForCall(string $mobile, ?array $person): void
{
    $known = $person && $person['mobile'] === $mobile;
    $new = transaction(function () use ($mobile, $person, $known): bool {
        useOtpAllowance('c:' . hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '')), intdiv(time(), 3600), CALLS_PER_HOUR,
            'درخواست‌ها زیاد بود. یک ساعت دیگر دوباره امتحان کنید یا تیکت بزنید.');
        $now = time();
        query("INSERT IGNORE INTO contacts (mobile,name,verified,created_at,last_at) VALUES (?,'',0,?,?)", [$mobile, $now, $now]);
        $contact = row('SELECT * FROM contacts WHERE mobile=? FOR UPDATE', [$mobile]);
        if ($known) query('UPDATE contacts SET name=?,verified=1 WHERE mobile=?', [$person['name'], $mobile]);
        if ($contact['call_asked_at'] !== null && $contact['call_done_at'] === null) return false; // already in the queue, and keeps its place
        query('UPDATE contacts SET call_asked_at=?,call_done_at=NULL,last_at=? WHERE mobile=?', [$now, $now, $mobile]);
        return true;
    });
    if ($new) tellOwner('درخواست تماس', $mobile);
}

/** This browser has proved a number: remember it, so answers open without another code. */
function rememberContact(string $mobile, string $name, array $config): array
{
    $now = time();
    query("INSERT INTO contacts (mobile,name,verified,created_at,last_at) VALUES (?,?,1,?,?)
        ON DUPLICATE KEY UPDATE verified=1,name=IF(VALUES(name)='',name,VALUES(name))", [$mobile, $name, $now, $now]);
    $token = bin2hex(random_bytes(32));
    query('DELETE FROM contact_logins WHERE expires_at<=?', [$now]);
    query('INSERT INTO contact_logins (token_hash,mobile,expires_at) VALUES (?,?,?)', [hash('sha256', $token), $mobile, $now + CONTACT_LOGIN_SECONDS]);
    accessCookie('xp_contact', $token, $now + CONTACT_LOGIN_SECONDS, $config);
    $_COOKIE['xp_contact'] = $token; // this same request may still show the page
    session_regenerate_id(true);
    return ['mobile' => $mobile, 'name' => (string) query('SELECT name FROM contacts WHERE mobile=?', [$mobile])->fetchColumn(), 'publisher' => 0];
}

/** Makes the ticket that was written before the number was proved, and moves its pictures out of the drafts. */
function createDraftTicket(array $config, array $person, array $draft): int
{
    $images = array_values(array_filter($draft['images'], static fn (string $name): bool => is_file(ticketImagePath($config, $name, true))));
    $ticket = createTicket($person, $draft['topic'], $draft['message'], $images);
    foreach ($images as $name) rename(ticketImagePath($config, $name, true), ticketImagePath($config, $name));
    return $ticket;
}

function forgetTicketDraft(array $config): void
{
    removeTicketImages($config, $_SESSION['contact_draft']['images'] ?? [], true);
    unset($_SESSION['contact_draft']);
}

/** Everything sent from the page «ارتباط با ما». */
function contactAction(array $config, int $publisher, string $action, int $id): never
{
    $done = static function (string $notice = '', int $ticket = 0): never {
        if ($notice !== '') $_SESSION['contact_notice'] = $notice;
        header('Location: ?page=contact' . ($ticket ? '&id=' . $ticket : ''), true, 303);
        exit;
    };
    $person = contactPerson($publisher);
    // The same form sent again (a double click while pictures were uploading) opens the ticket it already made or continued.
    $once = is_string($_POST['once'] ?? null) ? $_POST['once'] : '';
    if (isset($_SESSION['contact_sent'][$once])) $done('', $_SESSION['contact_sent'][$once]);
    $saved = static function (string $notice, int $ticket) use ($done, $once): never {
        $_SESSION['contact_sent'] = array_slice([$once => $ticket] + ($_SESSION['contact_sent'] ?? []), 0, 50, true);
        $done($notice, $ticket);
    };
    if ($action === 'contact_call') {
        $mobile = normalizeMobile(field('mobile', 32));
        askForCall($mobile, $person);
        $_SESSION['contact_call'] = $mobile;
        $done();
    }
    if ($action === 'contact_leave') {
        query('DELETE FROM contact_logins WHERE token_hash=?', [hash('sha256', accessToken($_COOKIE['xp_contact'] ?? null))]);
        accessCookie('xp_contact', '', time() - 3600, $config);
        $done();
    }
    if ($action === 'contact_reply') {
        if (!$person) throw new DomainException('برای ادامهٔ گفت‌وگو، دوباره شمارهٔ همراهتان را تأیید کنید.');
        $uploads = ticketUploads();
        $message = messageText($uploads, 'متن پیام را بنویسید.', MESSAGE_LENGTH);
        withTicketImages($config, $uploads, static function (array $images) use ($person, $id, $message): void { continueTicket($person, $id, $message, $images); });
        $saved('پیامتان ثبت شد.', $id);
    }
    if ($action === 'contact_new' && $person) {
        $input = ticketInput((bool) $person['publisher']);
        if (!$person['publisher']) $person['name'] = field('name', 120);
        $draft = $_SESSION['contact_draft'] ?? null;
        $ticket = ($uploads = ticketUploads())
            ? withTicketImages($config, $uploads, static fn (array $images): int => createTicket($person, $input['topic'], $input['message'], $images))
            : createDraftTicket($config, $person, $input + ['images' => $draft['images'] ?? []]);
        forgetTicketDraft($config);
        $saved('تیکتتان ثبت شد. جواب ما همین‌جا نمایش داده می‌شود.', $ticket);
    }
    $pending = $_SESSION['publisher_otp'] ?? null;
    if ($action === 'contact_restart') {
        if (($pending['page'] ?? '') === 'contact') unset($_SESSION['publisher_otp']);
        $done(); // the text already written stays in the session and fills the form again
    }
    $settings = smsSettings();
    if ($action === 'contact_new') {
        $draft = ['name' => field('name', 120), 'mobile' => normalizeMobile(field('mobile', 32))] + ticketInput(false);
        $uploads = ticketUploads();
        $_SESSION['contact_draft'] = $draft + ['images' => $_SESSION['contact_draft']['images'] ?? []];
        requestPublisherOtp($draft['mobile'], $draft['name'], 'contact', $settings);
        if ($uploads) {
            useOtpAllowance('d:' . hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '')), intdiv(time(), 3600), CALLS_PER_HOUR, 'عکس‌های زیادی فرستاده شد. یک ساعت دیگر دوباره امتحان کنید.');
            $images = storeTicketImages($config, $uploads, true);
            removeTicketImages($config, $_SESSION['contact_draft']['images'], true);
            $_SESSION['contact_draft']['images'] = $images;
        }
        $done();
    }
    if ($action === 'contact_login') {
        $mobile = normalizeMobile(field('mobile', 32));
        if (!row('SELECT 1 FROM tickets WHERE mobile=?', [$mobile])) throw new DomainException('با این شماره تیکتی ثبت نشده است.');
        forgetTicketDraft($config);
        requestPublisherOtp($mobile, null, 'contact', $settings);
        $done();
    }
    if (!$pending || $pending['page'] !== 'contact') throw new DomainException('ابتدا کد تأیید را درخواست کنید.');
    if ($action === 'contact_resend') {
        requestPublisherOtp($pending['mobile'], $pending['name'], 'contact', $settings, true);
        $done();
    }
    if ($action !== 'contact_code') throw new DomainException('این کار شناخته نشد.');
    confirmPublisherOtp($pending, $settings);
    $draft = $_SESSION['contact_draft'] ?? null;
    unset($_SESSION['publisher_otp']);
    $person = rememberContact($pending['mobile'], (string) $pending['name'], $config);
    if (!$draft || $draft['mobile'] !== $pending['mobile']) $done();
    $ticket = createDraftTicket($config, $person, $draft); // on an error the draft stays, to fill the form
    forgetTicketDraft($config);
    $done('تیکتتان ثبت شد. جواب ما همین‌جا نمایش داده می‌شود.', $ticket);
}

/** What the page shows. Opening a ticket marks its answer as read. */
function contactPage(int $publisher, int $id): array
{
    $person = contactPerson($publisher);
    $ticket = $person && $id ? personTicket($person, $id) : null;
    if ($ticket && $ticket['unread']) query('UPDATE tickets SET unread=0 WHERE id=?', [$ticket['id']]);
    $pending = $_SESSION['publisher_otp'] ?? null;
    $page = ['person' => $person, 'ticket' => $ticket, 'messages' => $ticket ? ticketMessages((int) $ticket['id']) : [],
        'tickets' => $person ? personTickets($person) : [], 'pending' => !$person && ($pending['page'] ?? '') === 'contact' ? $pending : null,
        'draft' => $_SESSION['contact_draft'] ?? [], 'called' => $_SESSION['contact_call'] ?? null, 'notice' => (string) ($_SESSION['contact_notice'] ?? '')];
    unset($_SESSION['contact_notice'], $_SESSION['contact_call']);
    return $page;
}

function ticketExcerpt(string $body, int $length): string
{
    if ($body === '') return 'عکس';
    $start = textStart($body, $length);
    return $start === $body ? $body : preg_replace('/\s+\S*\z/u', '', $start) . '…';
}

function ticketState(array $ticket): string
{
    return $ticket['closed_at'] !== null ? '<span class="badge">بسته</span>'
        : ($ticket['waiting'] ? '<span class="badge warn">در انتظار جواب</span>' : '<span class="badge live">جواب داده شد</span>');
}

/** A conversation. $answering: seen by the side that answers. $picture: the address of a message's pictures, up to its id. */
function messageThread(array $messages, bool $answering, string $picture, string $asker, string $answerer): void
{
    echo '<ol class="ticket-thread">';
    foreach ($messages as $message) {
        $own = (bool) $message['answer'] === $answering;
        echo '<li class="', $own ? 'own' : 'other', '"><small>', $message['answer'] ? $answerer : $asker, ' · ', faDay((int) $message['created_at']),
            '</small>', $message['body'] === '' ? '' : '<p>' . e($message['body']) . '</p>';
        if ($images = messageImages($message)) {
            echo '<div class="ticket-pictures">';
            foreach (array_keys($images) as $index) {
                $address = e($picture . (int) $message['id'] . '&n=' . $index);
                echo '<a href="', $address, '" target="_blank" rel="noopener"><img src="', $address, '" alt="عکس ', fa($index + 1), '" loading="lazy"></a>';
            }
            echo '</div>';
        }
        echo '</li>';
    }
    echo '</ol>';
}

/** Sends one of the ready-made texts of the SMS panel. Returns sent, off (its number is not set yet) or failed. Never throws. */
function sendNotice(string $mobile, string $pattern, array $values): string
{
    $settings = smsSettings();
    $body = (int) ($settings[$pattern] ?? 0);
    if (!$body || $mobile === '' || !$settings['sms_user'] || !$settings['sms_pass'] || !function_exists('curl_init')) return 'off';
    try {
        sendPublisherSms($mobile, implode(';', array_map(static fn (string $value): string => str_replace(';', ' ', $value), $values)), $settings, $body);
        return 'sent';
    } catch (SmsDeliveryException) {
        return 'failed';
    }
}

function tellOwner(string $what, string $mobile): void
{
    sendNotice((string) (smsSettings()['owner_mobile'] ?? ''), 'sms_owner_body_id', [$what, $mobile]);
}

// ---- CRM side ----

function crmTicketBadges(): array
{
    return array_map('intval', row('SELECT (SELECT COUNT(*) FROM tickets WHERE waiting=1 AND closed_at IS NULL) AS tickets,
        (SELECT COUNT(*) FROM contacts WHERE call_asked_at IS NOT NULL AND call_done_at IS NULL) AS contacts'));
}

const CRM_TICKET_STATES = ['' => 'بدون جواب', 'answered' => 'جواب داده‌شده', 'closed' => 'بسته'];
// The teacher a ticket belongs to: the account it was sent from, or the one its number has by now.
const CRM_TICKET_TEACHER = ' JOIN contacts c ON c.mobile=t.mobile LEFT JOIN publishers p ON p.id=COALESCE(t.publisher_id,(SELECT q.id FROM publishers q WHERE q.mobile=t.mobile))';

function crmTickets(): array
{
    $state = is_string($_GET['state'] ?? null) && isset(CRM_TICKET_STATES[$_GET['state']]) ? $_GET['state'] : '';
    $number = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
    [$where, $order] = match ($state) {
        'answered' => ['t.closed_at IS NULL AND t.waiting=0', 't.updated_at DESC'], 'closed' => ['t.closed_at IS NOT NULL', 't.closed_at DESC'],
        default => ['t.closed_at IS NULL AND t.waiting=1', 't.updated_at'],
    };
    $rows = query('SELECT t.*,c.name,p.id AS teacher_id,p.name AS teacher,(SELECT m.body FROM ticket_messages m WHERE m.ticket_id=t.id ORDER BY m.id DESC LIMIT 1) AS body
        FROM tickets t' . CRM_TICKET_TEACHER . " WHERE $where ORDER BY $order,t.id LIMIT " . (CRM_ROWS + 1) . ' OFFSET ' . ($number - 1) * CRM_ROWS)->fetchAll();
    $counts = array_map('intval', row('SELECT COALESCE(SUM(closed_at IS NULL AND waiting=1),0) AS waiting,COALESCE(SUM(closed_at IS NULL AND waiting=0),0) AS answered,
        COUNT(closed_at) AS closed FROM tickets'));
    return ['rows' => array_slice($rows, 0, CRM_ROWS), 'more' => count($rows) > CRM_ROWS, 'number' => $number, 'state' => $state,
        'counts' => ['' => $counts['waiting'], 'answered' => $counts['answered'], 'closed' => $counts['closed']]];
}

function crmTicket(int $id): ?array
{
    $ticket = row('SELECT t.*,c.name,c.verified,p.id AS teacher_id,p.name AS teacher,p.mobile AS teacher_mobile FROM tickets t' . CRM_TICKET_TEACHER . ' WHERE t.id=?', [$id]);
    if (!$ticket) return null;
    return ['ticket' => $ticket, 'messages' => ticketMessages($id),
        'others' => query('SELECT id,topic,created_at,waiting,closed_at FROM tickets WHERE mobile=? AND id<>? ORDER BY id DESC LIMIT 20', [$ticket['mobile'], $id])->fetchAll()];
}

const CRM_CONTACT_FILTERS = ['' => 'همه', 'call' => 'منتظر تماس', 'new' => 'هنوز عضو نشده', 'teacher' => 'مدرس شده'];
// Someone who only has a problem with a course they bought is the teacher's customer, not the site's.
const CRM_CONTACTS = " FROM contacts c LEFT JOIN publishers p ON p.mobile=c.mobile LEFT JOIN wallets w ON w.publisher_id=p.id
    WHERE (c.call_asked_at IS NOT NULL OR EXISTS (SELECT 1 FROM tickets b WHERE b.mobile=c.mobile AND b.topic<>'buyer'))";
const CRM_CONTACT_COLUMNS = "SELECT c.*,p.id AS teacher_id,p.name AS teacher,w.exempt,w.plan_gb,w.plan_expires,
    (SELECT t.id FROM tickets t WHERE t.mobile=c.mobile ORDER BY t.topic='buyer',t.id DESC LIMIT 1) AS ticket_id,
    (SELECT t.topic FROM tickets t WHERE t.mobile=c.mobile ORDER BY t.topic='buyer',t.id DESC LIMIT 1) AS topic";

function crmContacts(): array
{
    $filter = is_string($_GET['filter'] ?? null) && isset(CRM_CONTACT_FILTERS[$_GET['filter']]) ? $_GET['filter'] : '';
    $search = is_string($_GET['q'] ?? null) ? textStart(trim($_GET['q']), 100) : '';
    $number = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
    $where = match ($filter) {
        'call' => ' AND c.call_asked_at IS NOT NULL AND c.call_done_at IS NULL', 'new' => ' AND p.id IS NULL', 'teacher' => ' AND p.id IS NOT NULL', default => '',
    };
    $values = [];
    if ($search !== '') {
        // Only digits are compared with the mobile column: Persian text against it is an error in MySQL 8.
        $digits = (string) preg_replace('/[\s-]+/', '', otpDigits($search));
        $like = static fn (string $text): string => '%' . addcslashes($text, '%_\\') . '%';
        $where .= ' AND (c.name LIKE ? OR p.name LIKE ?' . (ctype_digit($digits) ? ' OR c.mobile LIKE ?)' : ')');
        $values = [$like($search), $like($search), ...(ctype_digit($digits) ? [$like($digits)] : [])];
    }
    $rows = query(CRM_CONTACT_COLUMNS . CRM_CONTACTS . $where . ' ORDER BY ' . ($filter === 'call' ? 'c.call_asked_at' : 'c.last_at DESC') . ',c.mobile LIMIT ' . (CRM_ROWS + 1) .
        ' OFFSET ' . ($number - 1) * CRM_ROWS, $values)->fetchAll();
    return ['rows' => array_slice($rows, 0, CRM_ROWS), 'more' => count($rows) > CRM_ROWS, 'number' => $number, 'filter' => $filter, 'search' => $search,
        'count' => (int) query('SELECT COUNT(*)' . CRM_CONTACTS . $where, $values)->fetchColumn()];
}

function contactStage(array $contact): string
{
    if (!$contact['teacher_id']) return 'هنوز عضو نشده';
    return $contact['exempt'] ? 'مدرس · حساب رایگان' : (planActive($contact) ? 'مدرس · پلن دارد' : 'مدرس · بدون پلن فعال');
}

/** The list of numbers, as a file Excel opens. */
function crmContactsExport(): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="videro-contacts-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['نام', 'موبایل', 'موضوع', 'وضعیت', 'درخواست تماس', 'آخرین پیام'], ',', '"', '');
    // A cell that starts like a formula would run in Excel; a number that starts with 0 would lose it.
    $safe = static fn (string $text): string => preg_match('/\A[=+\-@\t\r]/', $text) ? "'" . $text : $text;
    $day = static fn (int $time): string => vsprintf('%d/%02d/%02d', jalaliDate($time));
    foreach (query(CRM_CONTACT_COLUMNS . CRM_CONTACTS . ' ORDER BY c.last_at DESC,c.mobile') as $line) {
        fputcsv($out, [$safe($line['name'] !== '' ? $line['name'] : (string) $line['teacher']), '="' . $line['mobile'] . '"', TICKET_TOPICS[$line['topic'] ?? ''] ?? '', contactStage($line),
            $line['call_asked_at'] === null ? '' : ($line['call_done_at'] === null ? 'منتظر تماس' : 'تماس گرفته شد'), $day((int) $line['last_at'])], ',', '"', '');
    }
    exit;
}

/** The owner's work on tickets and numbers. Returns [page address, notice]. */
function crmTicketAction(array $config, string $action, int $id): array
{
    // The pictures of the tickets about to be deleted, removed from the disk after their rows.
    $pictures = static fn (string $where, int|string $value): array => array_merge(...array_map('messageImages',
        query("SELECT m.images FROM ticket_messages m JOIN tickets t ON t.id=m.ticket_id WHERE m.images<>'' AND $where", [$value])->fetchAll()));
    if ($action === 'contact_called' || $action === 'contact_delete') {
        $mobile = normalizeMobile(field('mobile', 32));
        $back = 'contacts' . (($_GET['filter'] ?? '') === 'call' ? '&filter=call' : '');
        if ($action === 'contact_called') {
            query('UPDATE contacts SET call_done_at=? WHERE mobile=? AND call_asked_at IS NOT NULL AND call_done_at IS NULL', [time(), $mobile]);
            return [$back, 'تماس با ' . fa($mobile) . ' انجام‌شده ثبت شد.'];
        }
        $images = $pictures('t.mobile=?', $mobile);
        query('DELETE FROM contacts WHERE mobile=?', [$mobile]);
        removeTicketImages($config, $images);
        crmLog(null, 'شمارهٔ ' . fa($mobile) . ' و تیکت‌هایش حذف شد.');
        return [$back, 'شمارهٔ ' . fa($mobile) . ' و تیکت‌هایش حذف شد.'];
    }
    $ticket = row('SELECT t.*,c.name,p.id AS teacher_id,p.name AS teacher,p.mobile AS teacher_mobile FROM tickets t' . CRM_TICKET_TEACHER . ' WHERE t.id=?', [$id]);
    if (!$ticket) throw new DomainException('این تیکت پیدا نشد؛ شاید حذف شده باشد.');
    if ($action === 'ticket_delete') {
        $images = $pictures('t.id=?', $id);
        query('DELETE FROM tickets WHERE id=?', [$id]);
        removeTicketImages($config, $images);
        crmLog(null, 'تیکت ' . fa($id) . ' از ' . fa($ticket['mobile']) . ' حذف شد.');
        return ['tickets', 'تیکت حذف شد.'];
    }
    if ($action === 'ticket_close' || $action === 'ticket_open') {
        query('UPDATE tickets SET closed_at=? WHERE id=?', [$action === 'ticket_close' ? time() : null, $id]);
        return ["ticket&id=$id", $action === 'ticket_close' ? 'تیکت بسته شد.' : 'تیکت دوباره باز شد.'];
    }
    if ($action !== 'ticket_answer') throw new DomainException('این کار شناخته نشد.');
    $uploads = ticketUploads();
    $answer = messageText($uploads, 'جواب را بنویسید.', REPLY_LENGTH);
    withTicketImages($config, $uploads, static fn (array $images): mixed => transaction(function () use ($id, $answer, $images): void {
        saveTicketMessage($id, true, $answer, $images);
        query('UPDATE tickets SET waiting=0,unread=1,closed_at=NULL,updated_at=? WHERE id=?', [time(), $id]);
    }));
    if ($ticket['unread']) return ["ticket&id=$id", 'جواب ثبت شد. هنوز جواب قبلی را باز نکرده، پس پیامک دوباره نرفت.'];
    $sent = sendNotice($ticket['teacher_mobile'] ?? $ticket['mobile'], 'sms_answer_body_id', [$ticket['teacher'] ?? $ticket['name']]);
    return ["ticket&id=$id", 'جواب ثبت شد' . match ($sent) {
        'sent' => ' و پیامکش رفت.', 'failed' => '، ولی پیامک «جواب آماده است» نرفت.', default => '. پیامک «جواب آماده است» هنوز تنظیم نشده است.',
    }];
}
