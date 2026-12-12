<?php
declare(strict_types=1);

// Exams are lessons of kind 'exam'. Their settings and questions are JSON in lessons.source:
// {"minutes":20,"pass":50,"retry":30,"required":true,"questions":[{"text":"…","image":"file.jpg"|null,"options":["…"],"answer":0}]}
// Each try of a viewer is a row of exam_attempts, kept per license. For now exams are taken in the web player only.

const EXAM_MAX_QUESTIONS = 100;
const EXAM_MAX_OPTIONS = 6;
const EXAM_IMAGE_BYTES = 3 * 1048576;
const EXAM_GRACE_SECONDS = 30; // a slow connection may deliver answers a little after the clock ran out

function examData(?string $source): array
{
    $data = json_decode((string) $source, true);
    $data = is_array($data) ? $data : [];
    return [
        'minutes' => max(0, (int) ($data['minutes'] ?? 0)),
        'pass' => max(1, min(100, (int) ($data['pass'] ?? 50))),
        'retry' => max(0, (int) ($data['retry'] ?? 0)),
        'required' => !empty($data['required']),
        'questions' => array_values(array_filter(is_array($data['questions'] ?? null) ? $data['questions'] : [], 'is_array')),
    ];
}

function examImagePath(array $config, string $name): string
{
    return privateStorage($config) . '/exam-images/' . $name;
}

/** Reads the exam editor form. $previous is the current source when editing, so kept images survive. */
function readExam(array $config, ?string $previous = null): string
{
    $old = examData($previous);
    $texts = $_POST['q_text'] ?? [];
    $options = $_POST['q_options'] ?? [];
    $answers = $_POST['q_answer'] ?? [];
    $keep = $_POST['q_keep_image'] ?? [];
    if (!is_array($texts) || !is_array($options) || !is_array($answers) || !is_array($keep)) {
        throw new DomainException('فیلدهای آزمون را بررسی کنید.');
    }
    $oldImages = array_filter(array_column($old['questions'], 'image'));
    $questions = [];
    $newImages = [];
    $number = 0;
    foreach ($texts as $key => $text) {
        $number++;
        $text = is_string($text) ? trim($text) : '';
        $choices = array_values(array_filter(array_map(fn ($value) => is_string($value) ? trim($value) : '',
            is_array($options[$key] ?? null) ? $options[$key] : []), 'strlen'));
        $answer = $answers[$key] ?? null;
        $rawChoices = is_array($options[$key] ?? null) ? array_values($options[$key]) : [];
        $image = null;
        $upload = $_FILES['q_image']['tmp_name'][$key] ?? '';
        $uploadError = $_FILES['q_image']['error'][$key] ?? UPLOAD_ERR_NO_FILE;
        if ($uploadError !== UPLOAD_ERR_NO_FILE) {
            if ($uploadError !== UPLOAD_ERR_OK || !is_string($upload) || !is_uploaded_file($upload) ||
                filesize($upload) > EXAM_IMAGE_BYTES) {
                throw new DomainException("تصویر سؤال $number آپلود نشد. تصویر باید کمتر از ۳ مگابایت باشد.");
            }
            $extension = COVER_TYPES[(new finfo(FILEINFO_MIME_TYPE))->file($upload)] ?? null;
            if (!$extension || !@getimagesize($upload)) {
                throw new DomainException("برای سؤال $number یک تصویر JPG، PNG یا WebP انتخاب کنید.");
            }
            $image = bin2hex(random_bytes(16)) . '.' . $extension;
            $newImages[$image] = $upload;
        } elseif (is_string($keep[$key] ?? null) && in_array($keep[$key], $oldImages, true)) {
            $image = $keep[$key];
        }
        if ($text === '' && !$choices && $image === null) {
            continue;
        }
        if ($text === '' && $image === null) {
            throw new DomainException("متن یا تصویر سؤال $number را وارد کنید.");
        }
        if (count($choices) < 2 || count($choices) > EXAM_MAX_OPTIONS) {
            throw new DomainException("سؤال $number باید دست‌کم دو گزینه داشته باشد.");
        }
        // The right answer is chosen among the option boxes; empty boxes are dropped, so map its position.
        $chosen = is_string($answer) && ctype_digit($answer) ? (int) $answer : -1;
        if ($chosen < 0 || trim((string) ($rawChoices[$chosen] ?? '')) === '') {
            throw new DomainException("گزینهٔ درست سؤال $number را مشخص کنید.");
        }
        $index = count(array_filter(array_slice($rawChoices, 0, $chosen), fn ($value) => is_string($value) && trim($value) !== ''));
        if (preg_match_all('/./us', $text) > 2000) {
            throw new DomainException("متن سؤال $number خیلی طولانی است.");
        }
        foreach ($choices as $choice) {
            if (preg_match_all('/./us', $choice) > 500) throw new DomainException("یکی از گزینه‌های سؤال $number خیلی طولانی است.");
        }
        $questions[] = ['text' => $text, 'image' => $image, 'options' => $choices, 'answer' => $index];
    }
    if (!$questions) {
        throw new DomainException('آزمون دست‌کم یک سؤال لازم دارد.');
    }
    if (count($questions) > EXAM_MAX_QUESTIONS) {
        throw new DomainException('آزمون حداکثر ۱۰۰ سؤال دارد.');
    }
    $source = json_encode([
        'minutes' => max(0, min(600, (int) ($_POST['exam_minutes'] ?? 0))),
        'pass' => max(1, min(100, (int) ($_POST['exam_pass'] ?? 50))),
        'retry' => max(0, min(10080, (int) ($_POST['exam_retry'] ?? 0))),
        'required' => ($_POST['exam_required'] ?? '') === '1',
        'questions' => $questions,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if ($newImages) {
        $folder = privateStorage($config) . '/exam-images';
        if (!is_dir($folder) && !@mkdir($folder, 0750, true) && !is_dir($folder)) {
            throw new DomainException('مسیر ذخیرهٔ تصویرهای آزمون در دسترس نیست.');
        }
        foreach ($newImages as $name => $upload) {
            if (!move_uploaded_file($upload, examImagePath($config, $name))) {
                throw new DomainException('ذخیرهٔ تصویر سؤال ممکن نشد.');
            }
        }
    }
    $used = array_filter(array_column($questions, 'image'));
    foreach (array_diff($oldImages, $used) as $unused) {
        @unlink(examImagePath($config, $unused));
    }
    return $source;
}

function removeExamImages(array $config, ?string $source): void
{
    foreach (array_filter(array_column(examData($source)['questions'], 'image')) as $image) {
        if (is_string($image) && preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $image)) {
            @unlink(examImagePath($config, $image));
        }
    }
}

function examGatedCourse(int $course): bool
{
    return (bool) query("SELECT 1 FROM lessons l JOIN chapters h ON h.id=l.chapter_id WHERE h.course_id=? AND l.kind='exam'
        AND l.source LIKE '%\"required\":true%' LIMIT 1", [$course])->fetchColumn();
}

/** Licenses through which this browser watches right now. */
function viewerLicenseIds(string $browser): array
{
    return array_map('intval', query('SELECT DISTINCT n.id FROM licenses n JOIN activations a ON a.license_id=n.id
        LEFT JOIN license_options o ON o.license_id=n.id
        WHERE n.enabled=1 AND a.browser_hash=? AND ' . platformAccessSql() . ' AND ' . VIEWER_LICENSE_CURRENT, [$browser])
        ->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Lessons that wait behind an exam marked "required" the viewer has not passed yet: every lesson after it
 * in the course. $playable is the ids the license itself opens. Returns [lesson id => exam title].
 */
function examLocks(string $browser, array $playable): array
{
    if (!$playable) return [];
    $marks = implode(',', array_fill(0, count($playable), '?'));
    $exams = query("SELECT l.id,l.title,l.source,h.course_id FROM lessons l JOIN chapters h ON h.id=l.chapter_id
        WHERE l.kind='exam' AND h.free_token IS NULL AND l.id IN ($marks)", array_values($playable))->fetchAll();
    $exams = array_filter($exams, fn ($exam) => examData($exam['source'])['required']);
    if (!$exams) return [];
    $licenses = viewerLicenseIds($browser);
    $passed = [];
    if ($licenses) {
        $licenseMarks = implode(',', array_fill(0, count($licenses), '?'));
        $passed = array_flip(array_map('intval', query("SELECT DISTINCT lesson_id FROM exam_attempts WHERE passed=1
            AND license_id IN ($licenseMarks)", $licenses)->fetchAll(PDO::FETCH_COLUMN)));
    }
    $pending = [];
    foreach ($exams as $exam) {
        if (!isset($passed[(int) $exam['id']])) $pending[(int) $exam['course_id']][(int) $exam['id']] = $exam['title'];
    }
    $locks = [];
    $open = array_flip(array_map('intval', $playable));
    foreach ($pending as $course => $courseExams) {
        $blocking = null;
        foreach (query('SELECT l.id FROM lessons l JOIN chapters h ON h.id=l.chapter_id WHERE h.course_id=? AND h.free_token IS NULL
            ORDER BY h.position,h.id,l.position,l.id', [$course])->fetchAll(PDO::FETCH_COLUMN) as $lesson) {
            $lesson = (int) $lesson;
            if ($blocking !== null && isset($open[$lesson])) {
                $locks[$lesson] = $blocking;
            } elseif ($blocking === null && isset($courseExams[$lesson])) {
                $blocking = $courseExams[$lesson];
            }
        }
    }
    return $locks;
}

/** The viewer's attempts at an exam, newest first, through any of their current licenses. */
function examAttempts(int $lesson, string $browser): array
{
    $licenses = viewerLicenseIds($browser);
    if (!$licenses) return [];
    $marks = implode(',', array_fill(0, count($licenses), '?'));
    return query("SELECT * FROM exam_attempts WHERE lesson_id=? AND license_id IN ($marks) ORDER BY id DESC LIMIT 20",
        [$lesson, ...$licenses])->fetchAll();
}

/** An unfinished attempt whose clock ran out counts as submitted with no answers. */
function closeExpiredAttempt(array $attempt, array $exam): array
{
    if ($attempt['finished_at'] !== null || !$exam['minutes']) return $attempt;
    $deadline = (int) $attempt['started_at'] + $exam['minutes'] * 60;
    if (time() <= $deadline + EXAM_GRACE_SECONDS) return $attempt;
    query('UPDATE exam_attempts SET finished_at=?,correct=0,total=?,percent=0,passed=0 WHERE id=? AND finished_at IS NULL',
        [$deadline, count($exam['questions']), $attempt['id']]);
    return row('SELECT * FROM exam_attempts WHERE id=?', [$attempt['id']]);
}

/** What the exam page shows: passed, taking (an open attempt), waiting (retry delay) or ready to start. */
function examState(array $lesson, string $browser): array
{
    $exam = examData($lesson['source']);
    $attempts = examAttempts((int) $lesson['id'], $browser);
    if ($attempts) $attempts[0] = closeExpiredAttempt($attempts[0], $exam);
    $passed = array_values(array_filter($attempts, fn ($attempt) => (bool) $attempt['passed']));
    $state = ['exam' => $exam, 'attempts' => $attempts, 'status' => 'ready', 'attempt' => null, 'wait_until' => null];
    if ($passed) {
        $state['status'] = 'passed';
        $state['attempt'] = $passed[0];
    } elseif ($attempts && $attempts[0]['finished_at'] === null) {
        $state['status'] = 'taking';
        $state['attempt'] = $attempts[0];
    } elseif ($attempts && $exam['retry'] && (int) $attempts[0]['finished_at'] + $exam['retry'] * 60 > time()) {
        $state['status'] = 'waiting';
        $state['wait_until'] = (int) $attempts[0]['finished_at'] + $exam['retry'] * 60;
    }
    return $state;
}

function startExam(int $lessonId, string $browser): void
{
    $lesson = playback($lessonId);
    if (!$lesson || $lesson['kind'] !== 'exam' || !$lesson['grant_license_id']) {
        throw new DomainException('این آزمون برای شما باز نیست.');
    }
    $state = examState($lesson, $browser);
    if ($state['status'] === 'ready') {
        query('INSERT INTO exam_attempts (lesson_id,license_id,started_at,total) VALUES (?,?,?,?)',
            [$lessonId, (int) $lesson['grant_license_id'], time(), count($state['exam']['questions'])]);
    }
}

function submitExam(int $lessonId, string $browser, int $attemptId, array $given): void
{
    $lesson = playback($lessonId);
    if (!$lesson || $lesson['kind'] !== 'exam') {
        throw new DomainException('این آزمون برای شما باز نیست.');
    }
    $state = examState($lesson, $browser);
    if ($state['status'] !== 'taking' || (int) $state['attempt']['id'] !== $attemptId) {
        return; // already submitted, or the time ran out and it was closed
    }
    $questions = $state['exam']['questions'];
    $answers = [];
    $correct = 0;
    foreach ($questions as $index => $question) {
        $choice = $given[$index] ?? null;
        $choice = (is_int($choice) || (is_string($choice) && ctype_digit($choice))) && (int) $choice < count($question['options']) ? (int) $choice : null;
        $answers[] = $choice;
        if ($choice !== null && $choice === (int) $question['answer']) $correct++;
    }
    $total = count($questions);
    $percent = $total ? (int) floor($correct * 100 / $total) : 0;
    query('UPDATE exam_attempts SET finished_at=?,correct=?,total=?,percent=?,passed=?,answers=? WHERE id=? AND finished_at IS NULL',
        [time(), $correct, $total, $percent, $percent >= $state['exam']['pass'] ? 1 : 0,
            json_encode($answers, JSON_THROW_ON_ERROR), $state['attempt']['id']]);
}

/** The exam for the Android and Windows apps: the same states as the web player, questions only while taking it. */
function examPayload(array $lesson, string $browser): array
{
    $state = examState($lesson, $browser);
    $exam = $state['exam'];
    $last = $state['attempts'][0] ?? null;
    $data = ['kind' => 'exam', 'status' => $state['status'], 'minutes' => $exam['minutes'], 'pass' => $exam['pass'],
        'required' => $exam['required'], 'count' => count($exam['questions']), 'tried' => $last !== null, 'now' => time()];
    $shown = $state['status'] === 'passed' ? $state['attempt'] : ($last && $last['finished_at'] !== null ? $last : null);
    if ($shown) {
        $data['result'] = ['percent' => (int) $shown['percent'], 'correct' => (int) $shown['correct'],
            'total' => (int) $shown['total'], 'passed' => (bool) $shown['passed']];
    }
    if ($state['status'] === 'waiting') $data['wait_until'] = (int) $state['wait_until'];
    if ($state['status'] === 'taking') {
        $data['attempt'] = (int) $state['attempt']['id'];
        $data['deadline'] = $exam['minutes'] ? (int) $state['attempt']['started_at'] + $exam['minutes'] * 60 : 0;
        $data['questions'] = array_map(fn (array $question): array => ['text' => (string) $question['text'],
            'image' => !empty($question['image']), 'options' => array_values($question['options'])], $exam['questions']);
    }
    return $data;
}

/** Question pictures: shown to the publisher who owns the exam and to viewers who may take it. */
function sendExamImage(array $config, int $lessonId, int $question, ?int $publisher): never
{
    $lesson = $publisher ? (function () use ($lessonId, $publisher) {
        try { return owned('lesson', $lessonId, $publisher); } catch (DomainException) { return null; }
    })() : null;
    $lesson = $lesson ?: playback($lessonId);
    $image = $lesson && $lesson['kind'] === 'exam' ? (examData($lesson['source'])['questions'][$question]['image'] ?? null) : null;
    session_write_close();
    $file = is_string($image) && preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $image) ? examImagePath($config, $image) : '';
    if ($file === '' || !is_file($file)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . array_search(pathinfo($file, PATHINFO_EXTENSION), COVER_TYPES, true));
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

/** Results of an exam for the publisher's panel: the latest attempt of each license and its best score. */
function examResults(int $lessonId): array
{
    return query('SELECT n.label,n.public_id,COUNT(*) AS tries,MAX(t.percent) AS best,MAX(t.passed) AS passed,
        MAX(t.finished_at) AS last_at FROM exam_attempts t JOIN licenses n ON n.id=t.license_id
        WHERE t.lesson_id=? AND t.finished_at IS NOT NULL GROUP BY t.license_id,n.label,n.public_id ORDER BY last_at DESC LIMIT 500', [$lessonId])->fetchAll();
}
