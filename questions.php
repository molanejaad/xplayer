<?php
declare(strict_types=1);

// Questions viewers ask under a lesson. The teacher turns this on for each lesson; a question shows to everyone who can open
// the lesson once the teacher has answered it. Until then only its own asker sees it. The asker's name is for the teacher only.

const QUESTION_LENGTH = 500;
const QUESTION_EDIT_LENGTH = 1000; // the teacher may rewrite a question more fully
const ANSWER_LENGTH = 5000;
const QUESTIONS_WAITING = 3; // unanswered questions one license may have under one lesson
const QUESTIONS_OPEN = 10; // answered ones listed at once; the rest are behind a button
const QUESTION_ROWS = 20;
const QUESTION_KINDS = ['upload', 'text']; // a link opens elsewhere, and answers under an exam would give it away

/** Text of a form field, with line ends counted once, as the browser's own limit does. */
function questionField(string $name, int $max, string $empty): string
{
    $_POST[$name] = str_replace("\r\n", "\n", is_string($_POST[$name] ?? null) ? $_POST[$name] : '');
    if (trim($_POST[$name]) === '') throw new DomainException($empty);
    try {
        return field($name, $max);
    } catch (DomainException) {
        throw new DomainException('متن طولانی است؛ حداکثر ' . fa($max) . ' حرف بنویسید.');
    }
}

/** What this viewer sees under a lesson: 'waiting' (their own, not answered yet), 'answered' (everyone's) and 'new' (own answers not seen). */
function lessonQuestions(int $lesson, string $browser): array
{
    $licenses = viewerLicenseIds($browser);
    $rows = query('SELECT id,license_id,question,answer,answered_at,seen_at FROM lesson_questions WHERE lesson_id=? AND answered_at IS NOT NULL
        ORDER BY answered_at DESC,id DESC LIMIT 300', [$lesson])->fetchAll();
    $new = 0;
    foreach ($rows as &$row) {
        $row['own'] = $row['license_id'] !== null && in_array((int) $row['license_id'], $licenses, true);
        $row['new'] = $row['own'] && $row['seen_at'] === null;
        $new += (int) $row['new'];
    }
    unset($row);
    // The viewer's fresh answers come first, then their other questions, then everyone's.
    usort($rows, static fn (array $a, array $b): int => [$b['new'], $b['own'], $b['answered_at'], $b['id']] <=> [$a['new'], $a['own'], $a['answered_at'], $a['id']]);
    $waiting = $licenses ? query('SELECT question FROM lesson_questions WHERE lesson_id=? AND answered_at IS NULL AND license_id IN (' .
        implode(',', array_fill(0, count($licenses), '?')) . ') ORDER BY id DESC', [$lesson, ...$licenses])->fetchAll() : [];
    return ['waiting' => $waiting, 'answered' => $rows, 'new' => $new];
}

/** Lessons with an answer this viewer asked for and has not opened yet, as [lesson id => true]. */
function freshAnswers(string $browser): array
{
    if (databaseUpgradeError() || !($licenses = viewerLicenseIds($browser))) return [];
    return array_fill_keys(array_map('intval', query('SELECT DISTINCT q.lesson_id FROM lesson_questions q JOIN lessons l ON l.id=q.lesson_id AND l.questions=1
        WHERE q.seen_at IS NULL AND q.answered_at IS NOT NULL AND q.license_id IN (' . implode(',', array_fill(0, count($licenses), '?')) . ')',
        $licenses)->fetchAll(PDO::FETCH_COLUMN)), true);
}

function lessonTakesQuestions(array $lesson): bool
{
    return !empty($lesson['questions']) && in_array($lesson['kind'], QUESTION_KINDS, true);
}

/** Saves a viewer's question under a lesson that is open for them. */
function askQuestion(int $lesson, string $browser): void
{
    $playing = databaseUpgradeError() ? null : playback($lesson);
    if (!$playing || !lessonTakesQuestions($playing)) throw new DomainException('پرسیدن سؤال برای این قسمت باز نیست. صفحه را تازه کنید.');
    $question = questionField('question', QUESTION_LENGTH, 'سؤالتان را بنویسید.');
    $license = (int) $playing['grant_license_id'];
    transaction(function () use ($lesson, $license, $question): void {
        row('SELECT id FROM licenses WHERE id=? FOR UPDATE', [$license]); // two sends at the same moment are counted one after the other
        $waiting = query('SELECT question FROM lesson_questions WHERE lesson_id=? AND license_id=? AND answered_at IS NULL', [$lesson, $license])
            ->fetchAll(PDO::FETCH_COLUMN);
        if (in_array($question, $waiting, true)) return; // the same question sent twice
        if (count($waiting) >= QUESTIONS_WAITING) {
            throw new DomainException(fa(QUESTIONS_WAITING) . ' سؤال شما در این قسمت هنوز در انتظار جواب است. بعد از جواب مدرس می‌توانید سؤال تازه بپرسید.');
        }
        query('INSERT INTO lesson_questions (lesson_id,license_id,question,asked_at) VALUES (?,?,?,?)', [$lesson, $license, $question, time()]);
    });
}

function markAnswersSeen(int $lesson, string $browser): void
{
    if (databaseUpgradeError() || !($licenses = viewerLicenseIds($browser))) return;
    query('UPDATE lesson_questions SET seen_at=? WHERE lesson_id=? AND seen_at IS NULL AND answered_at IS NOT NULL AND license_id IN (' .
        implode(',', array_fill(0, count($licenses), '?')) . ')', [time(), $lesson, ...$licenses]);
}

/** The teacher's choice in the lesson form. A form without this field changes nothing. */
function saveLessonQuestions(int $lesson, string $kind, bool $mini): void
{
    if (!isset($_POST['questions_field'])) return;
    query('UPDATE lessons SET questions=? WHERE id=?', [(int) (isset($_POST['questions']) && !$mini && in_array($kind, QUESTION_KINDS, true)), $lesson]);
}

/** Turns questions on or off for every lesson of a chapter that can have them. Returns how many lessons that is. */
function saveChapterQuestions(int $chapter, int $publisher, bool $on): int
{
    if (owned('chapter', $chapter, $publisher)['free_token'] !== null) throw new DomainException('مینی‌دوره سؤال و جواب ندارد.');
    $kinds = "kind IN ('" . implode("','", QUESTION_KINDS) . "')";
    query("UPDATE lessons SET questions=? WHERE chapter_id=? AND $kinds", [(int) $on, $chapter]);
    return (int) query("SELECT COUNT(*) FROM lessons WHERE chapter_id=? AND $kinds", [$chapter])->fetchColumn();
}

/** In the chapter settings: the switch for all its lessons at once. */
function chapterQuestionsForms(int $chapter, array $lessons, int $course): void
{
    $lessons = array_filter($lessons, static fn (array $lesson): bool => in_array($lesson['kind'], QUESTION_KINDS, true));
    if (!$lessons) return;
    $on = count(array_filter($lessons, static fn (array $lesson): bool => (bool) $lesson['questions']));
    $all = count($lessons);
    ?>
    <div class="questions-field chapter-questions"><b>سؤال و جواب قسمت‌های این فصل</b>
        <small class="muted"><?= $on === $all ? 'برای همهٔ ' . fa($all) . ' قسمت ویدئو و متن روشن است.' : ($on ? 'برای ' . fa($on) . ' قسمت از ' . fa($all) . ' قسمت ویدئو و متن روشن است.' : 'برای هیچ‌کدام از ' . fa($all) . ' قسمت ویدئو و متن روشن نیست.') ?></small>
        <div class="actions">
            <?php if ($on < $all): ?><form method="post"><?php form('chapter_questions', ['id' => $chapter, 'on' => 1, 'return_course' => $course]); ?><button class="secondary small">روشن کردن برای همهٔ قسمت‌ها</button></form><?php endif; ?>
            <?php if ($on): ?><form method="post" data-confirm="سؤال و جواب همهٔ قسمت‌های این فصل خاموش شود؟ سؤال‌های فعلی پاک نمی‌شوند؛ فقط خریدارها آن‌ها را نمی‌بینند."><?php form('chapter_questions', ['id' => $chapter, 'on' => 0, 'return_course' => $course]); ?><button class="plain small">خاموش کردن همه</button></form><?php endif; ?>
        </div>
    </div>
    <?php
}

function lessonQuestionsField(bool $on = false, int $count = 0): void
{
    ?><div class="questions-field" data-questions-field><input type="hidden" name="questions_field" value="1">
        <label class="check"><input type="checkbox" name="questions" value="1"<?= checked($on) ?>> <span><b>سؤال و جواب برای این قسمت</b>
            <small class="muted">خریدار زیر این قسمت سؤال می‌پرسد. بعد از جواب شما، سؤال و جواب برای همهٔ خریدارهای این قسمت دیده می‌شود.<?= $count ? ' اگر خاموشش کنید، ' . fa($count) . ' سؤال فعلی پاک نمی‌شود؛ فقط خریدارها نمی‌بینند.' : '' ?></small></span></label></div>
    <?php
}

/** Everything under the form: replaced as a whole after a new question is sent. */
function questionsList(array $questions): void
{
    $item = static function (array $row): void { ?>
        <li><p class="question-text"><?= e($row['question']) ?></p>
            <?php if ($row['own']): ?><small class="question-own"><?= $row['new'] ? '<b class="answer-tag">جواب تازه</b> ' : '' ?>سؤال شما</small><?php endif; ?>
            <div class="question-answer"><small>جواب مدرس</small><p><?= e($row['answer']) ?></p></div></li>
    <?php };
    if ($questions['waiting']): ?><ul class="question-list">
        <?php foreach ($questions['waiting'] as $row): ?><li class="waiting"><p class="question-text"><?= e($row['question']) ?></p><small><span class="badge warn">در انتظار جواب</span> فقط خودتان می‌بینید</small></li><?php endforeach; ?>
    </ul><?php endif;
    if ($questions['answered']): ?><ul class="question-list"><?php foreach (array_slice($questions['answered'], 0, QUESTIONS_OPEN) as $row) $item($row); ?></ul>
        <?php if ($rest = array_slice($questions['answered'], QUESTIONS_OPEN)): ?><details class="question-more"><summary><?= fa(count($rest)) ?> سؤال دیگر</summary><ul class="question-list"><?php foreach ($rest as $row) $item($row); ?></ul></details><?php endif;
    elseif (!$questions['waiting']): ?><p class="muted">هنوز سؤال جواب‌داده‌شده‌ای نیست.</p><?php endif;
}

function questionsPanel(int $lesson, array $questions, string $error = ''): void
{
    ?>
    <details class="lesson-questions" data-questions="<?= $lesson ?>"<?= $questions['new'] ? ' data-new' : '' ?><?= isset($_GET['asked']) || $error !== '' ? ' open' : '' ?>>
        <summary><?= icon('question', 18) ?>سؤال‌های شما<?php if ($questions['answered']): ?> (<?= fa(count($questions['answered'])) ?>)<?php endif; ?><?php if ($questions['new']): ?> <b class="answer-tag">جواب تازه</b><?php endif; ?></summary>
        <form method="post" action="?page=watch" class="stack" data-question-form><?php form('question_ask', ['id' => $lesson]); ?>
            <label>سؤالتان دربارهٔ این قسمت<textarea name="question" rows="3" maxlength="<?= QUESTION_LENGTH ?>" required placeholder="مدرس جواب می‌دهد و بعد، سؤال و جواب برای بقیه هم دیده می‌شود."></textarea></label>
            <div class="question-send"><button class="accent small">فرستادن سؤال</button><span role="status" data-question-status></span></div>
        </form>
        <div data-question-list><?php questionsList($questions); ?></div>
    </details>
    <?php
}

function waitingQuestions(int $publisher): int
{
    if (databaseUpgradeError()) return 0;
    return (int) query('SELECT COUNT(*) FROM lesson_questions q JOIN lessons l ON l.id=q.lesson_id JOIN chapters h ON h.id=l.chapter_id
        JOIN courses c ON c.id=h.course_id WHERE c.publisher_id=? AND q.answered_at IS NULL', [$publisher])->fetchColumn();
}

function ownedQuestion(int $id, int $publisher): array
{
    return row('SELECT q.* FROM lesson_questions q JOIN lessons l ON l.id=q.lesson_id JOIN chapters h ON h.id=l.chapter_id
        JOIN courses c ON c.id=h.course_id WHERE q.id=? AND c.publisher_id=?', [$id, $publisher]) ?? throw new DomainException('این سؤال پیدا نشد؛ شاید حذف شده باشد.');
}

/** The teacher answers a question, or corrects a question and answer that are already shown. */
function saveAnswer(int $id, int $publisher): string
{
    $saved = ownedQuestion($id, $publisher);
    $answer = questionField('answer', ANSWER_LENGTH, 'جواب را بنویسید.');
    $question = questionField('question', QUESTION_EDIT_LENGTH, 'متن سؤال خالی است.');
    query('UPDATE lesson_questions SET question=?,answer=?,answered_at=COALESCE(answered_at,?) WHERE id=?', [$question, $answer, time(), $id]);
    return $saved['answered_at'] === null ? 'جواب ثبت شد و حالا خریدارهای این قسمت آن را می‌بینند.' : 'تغییرات ذخیره شد.';
}

/** The teacher's page: questions of all their courses, unanswered ones oldest first. */
function teacherQuestions(int $publisher): array
{
    $answered = ($_GET['state'] ?? '') === 'answered';
    $course = max(0, (int) ($_GET['course'] ?? 0));
    $number = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
    $from = ' FROM lesson_questions q JOIN lessons l ON l.id=q.lesson_id JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id';
    $where = ' WHERE c.publisher_id=?' . ($course ? ' AND c.id=?' : '');
    $values = $course ? [$publisher, $course] : [$publisher];
    $rows = query('SELECT q.*,l.title AS lesson,l.questions AS shown,c.id AS course_id,c.title AS course,n.label' . $from . ' LEFT JOIN licenses n ON n.id=q.license_id' . $where .
        ' AND q.answered_at IS ' . ($answered ? 'NOT NULL ORDER BY q.answered_at DESC,q.id DESC' : 'NULL ORDER BY q.id') .
        ' LIMIT ' . (QUESTION_ROWS + 1) . ' OFFSET ' . ($number - 1) * QUESTION_ROWS, $values)->fetchAll();
    $counts = row('SELECT COALESCE(SUM(q.answered_at IS NULL),0) AS waiting,COUNT(q.answered_at) AS answered' . $from . $where, $values);
    return ['rows' => array_slice($rows, 0, QUESTION_ROWS), 'more' => count($rows) > QUESTION_ROWS, 'answered' => $answered, 'course' => $course, 'number' => $number,
        'counts' => array_map('intval', $counts),
        'on' => (int) query('SELECT COUNT(*) FROM lessons l JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id WHERE c.publisher_id=? AND l.questions=1', [$publisher])->fetchColumn(),
        'courses' => query('SELECT c.id,c.title FROM courses c WHERE c.publisher_id=? AND EXISTS (SELECT 1 FROM lesson_questions q JOIN lessons l ON l.id=q.lesson_id
            JOIN chapters h ON h.id=l.chapter_id WHERE h.course_id=c.id) ORDER BY c.id DESC', [$publisher])->fetchAll(PDO::FETCH_KEY_PAIR)];
}
