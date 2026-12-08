for (const form of document.querySelectorAll('.lesson-form')) {
    const type = form.elements.kind;
    const file = form.querySelector('[data-file]');
    const url = form.querySelector('[data-url]');
    const text = form.querySelector('[data-text]');
    const sync = () => {
        file.hidden = type.value !== 'upload';
        url.hidden = !['link', 'video'].includes(type.value);
        text.hidden = type.value !== 'text';
        file.querySelector('input').required = !file.hidden;
        url.querySelector('input').required = !url.hidden;
    };
    type.addEventListener('change', sync);
    sync();
}

for (const form of document.querySelectorAll('[data-confirm]')) {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
}

for (const form of document.querySelectorAll('[data-license-copy]')) {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const legacy = form.hasAttribute('data-legacy');
        if (legacy && !window.confirm('برای این لایسنس کلید تازه صادر شود؟ کلید قبلی برای فعال‌سازی جدید اعتبارش را از دست می‌دهد. مرورگرهای فعال همچنان دسترسی دارند.')) return;
        const feedback = form.closest('.license-card').querySelector('.copy-feedback');
        const button = form.querySelector('button');
        button.disabled = true;
        feedback.textContent = '';
        try {
            const data = new FormData(form);
            if (legacy) data.set('replace_legacy', '1');
            const response = await fetch('?page=licenses', { method: 'POST', body: data });
            const result = await response.json();
            if (!response.ok || !result.key) {
                feedback.textContent = result.error || 'دریافت کلید ممکن نشد.';
                return;
            }
            form.removeAttribute('data-legacy');
            try {
                await navigator.clipboard.writeText(result.key);
                feedback.textContent = 'کلید کپی شد.';
            } catch {
                const input = document.createElement('input');
                input.value = result.key;
                input.readOnly = true;
                input.dir = 'ltr';
                input.setAttribute('aria-label', 'کلید لایسنس');
                feedback.append(input, 'برای کپی کلید Ctrl+C بزنید یا روی موبایل گزینهٔ کپی را انتخاب کنید.');
                input.focus();
                input.select();
            }
        } catch {
            feedback.textContent = 'دریافت کلید ممکن نشد. صفحه را تازه کنید و دوباره تلاش کنید.';
        } finally {
            button.disabled = false;
        }
    });
}

for (const editor of document.querySelectorAll('[data-editor]')) {
    const surface = editor.querySelector('[contenteditable]');
    const input = editor.querySelector('textarea');
    let range = null;
    document.addEventListener('selectionchange', () => {
        const selection = window.getSelection();
        if (selection.rangeCount && surface.contains(selection.anchorNode) && surface.contains(selection.focusNode)) {
            range = selection.getRangeAt(0).cloneRange();
        }
    });
    for (const control of editor.querySelectorAll('[data-command]')) {
        const button = control.tagName === 'BUTTON';
        if (button) control.addEventListener('mousedown', (event) => event.preventDefault());
        control.addEventListener(button ? 'click' : 'change', () => {
            surface.focus();
            if (range) {
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
            }
            document.execCommand(control.dataset.command, false, button ? null : control.value);
        });
    }
    surface.addEventListener('paste', (event) => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });
    surface.addEventListener('drop', (event) => event.preventDefault());
    editor.closest('form').addEventListener('submit', () => {
        input.value = editor.closest('[hidden]') ? '' : surface.innerHTML;
    });
}

for (const form of document.querySelectorAll('.lesson-form')) {
    const button = form.querySelector('[data-lesson-submit]');
    const indicator = form.querySelector('[data-lesson-progress]');
    const status = form.querySelector('[data-lesson-status]');
    const percent = form.querySelector('[data-lesson-percent]');
    const progress = indicator.querySelector('progress');
    const token = form.querySelector('[data-upload-token]');
    const formatPercent = new Intl.NumberFormat('fa-IR', { style: 'percent' });
    let polling;

    const saving = () => {
        progress.removeAttribute('value');
        percent.textContent = '';
        status.textContent = 'در حال ثبت جلسه…';
    };

    form.addEventListener('submit', (event) => {
        if (button.disabled) {
            event.preventDefault();
            return;
        }
        button.disabled = true;
        indicator.hidden = false;
        if (form.elements.kind.value !== 'upload') {
            saving();
            return;
        }
        status.textContent = 'در حال آپلود ویدئو…';
        if (!token) return;

        let observed = false;
        polling = new AbortController();
        const signal = polling.signal;
        const poll = async () => {
            if (signal.aborted) return;
            try {
                const response = await fetch('?page=lesson-progress&token=' + encodeURIComponent(token.value), { signal });
                if (!response.ok) return;
                const upload = await response.json();
                if (upload?.done || (observed && upload === null)) {
                    saving();
                    return;
                }
                if (upload?.total > 0) {
                    observed = true;
                    const value = Math.min(100, Math.floor(upload.uploaded / upload.total * 100));
                    progress.value = value;
                    percent.textContent = formatPercent.format(value / 100);
                }
            } catch {
                if (signal.aborted) return;
            }
            setTimeout(poll, 750);
        };
        setTimeout(poll, 750);
    });

    window.addEventListener('pagehide', () => polling?.abort());
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            button.disabled = false;
            indicator.hidden = true;
            progress.removeAttribute('value');
            percent.textContent = '';
        }
    });
}

for (const button of document.querySelectorAll('[data-copy]')) {
    button.addEventListener('click', async () => {
        const key = document.getElementById(button.dataset.copy);
        const status = document.getElementById(button.dataset.copyStatus || 'copy-status');
        const name = button.dataset.copyStatus ? 'شناسه' : 'کلید';
        key.select();
        try {
            await navigator.clipboard.writeText(key.value);
            status.textContent = name + ' کپی شد.';
        } catch {
            status.textContent = name + ' انتخاب شد. برای کپی Ctrl+C بزنید.';
        }
    });
}

const hlsStateLabels = {
    processing: 'ویدئو در سرور در حال آماده‌سازی است…',
    failed: 'آماده‌سازی ویدئو ناموفق بود. فایل را بررسی کنید و دوباره آپلود کنید.',
    ready: 'آمادهٔ پخش'
};

const syncCatalog = document.querySelector('[data-sync-catalog]');
if (syncCatalog) {
    syncCatalog.addEventListener('click', async () => {
        const status = document.querySelector('[data-sync-status]');
        const icon = syncCatalog.querySelector('[data-sync-icon]');
        const current = document.querySelector('[data-watch-catalog]');
        const url = new URL(window.location.href);
        url.searchParams.set('page', 'watch');
        url.searchParams.set('fragment', 'catalog');
        syncCatalog.disabled = true;
        syncCatalog.setAttribute('aria-busy', 'true');
        syncCatalog.classList.remove('sync-failed');
        syncCatalog.removeAttribute('title');
        icon.textContent = '↻';
        status.textContent = 'در حال همگام‌سازی…';
        try {
            const response = await fetch(url, { cache: 'no-store' });
            if (!response.ok) throw new Error();
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = html.querySelector('[data-watch-catalog]');
            if (!fresh) throw new Error();
            if (current.dataset.canWatch === '1' && fresh.dataset.canWatch === '0') {
                window.location.reload();
                return;
            }
            for (const name of ['course', 'chapter', 'locked']) {
                const states = new Map(Array.from(current.querySelectorAll(`details[data-${name}]`),
                    details => [details.dataset[name], details.open]));
                for (const details of fresh.querySelectorAll(`details[data-${name}]`)) {
                    if (states.has(details.dataset[name])) details.open = states.get(details.dataset[name]);
                }
            }
            fresh.querySelector('.activation').open = current.querySelector('.activation').open;
            fresh.querySelector('input[name="key"]').value = current.querySelector('input[name="key"]').value;
            const scroll = current.scrollTop;
            current.replaceWith(fresh);
            fresh.scrollTop = scroll;
            status.textContent = 'فهرست به‌روز شد.';
        } catch {
            status.textContent = 'همگام‌سازی انجام نشد. دوباره تلاش کنید.';
            syncCatalog.title = status.textContent;
            syncCatalog.classList.add('sync-failed');
            icon.textContent = '!';
        } finally {
            syncCatalog.disabled = false;
            syncCatalog.setAttribute('aria-busy', 'false');
        }
    });
}

for (const label of document.querySelectorAll('[data-hls-status]')) {
    const lesson = label.closest('details');
    let timer;
    let controller;
    const refresh = async () => {
        clearTimeout(timer);
        controller?.abort();
        if (!lesson.open) return;
        controller = new AbortController();
        const { signal } = controller;
        const update = async () => {
            try {
                const response = await fetch('?page=hls-status&id=' + label.dataset.hlsStatus, { signal });
                if (!response.ok) throw new Error();
                const { state } = await response.json();
                label.textContent = hlsStateLabels[state];
                if (state === 'processing' && !signal.aborted) timer = setTimeout(update, 5000);
            } catch {
                if (!signal.aborted) label.textContent = 'وضعیت ویدئو در دسترس نیست.';
            }
        };
        label.textContent = 'در حال بررسی وضعیت ویدئو…';
        await update();
    };
    lesson.addEventListener('toggle', refresh);
    if (lesson.open) refresh();
}

for (const video of document.querySelectorAll('[data-hls-lesson]')) {
    const message = video.parentElement.querySelector('[data-hls-message]');
    let timer;
    let pending = false;
    let started = false;
    let player;
    let expiresAt = 0;
    let denied = false;

    const refresh = async () => {
        if (pending || denied) return;
        pending = true;
        clearTimeout(timer);
        try {
            const response = await fetch('?page=hls-session&id=' + video.dataset.hlsLesson);
            if (response.status === 404) {
                denied = true;
                video.pause();
                player?.destroy();
                video.removeAttribute('src');
                video.load();
                video.hidden = true;
                message.textContent = 'دسترسی به این جلسه فعال نیست.';
                return;
            }
            if (!response.ok) throw new Error();
            const grant = await response.json();
            if (grant.state !== 'ready') {
                message.textContent = grant.state === 'failed' ? 'ویدئو آمادهٔ پخش نیست. با ناشر تماس بگیرید.' : hlsStateLabels.processing;
                if (grant.state === 'processing') timer = setTimeout(refresh, 5000);
                return;
            }
            const cookie = await fetch(grant.session, {
                method: 'POST',
                credentials: 'include',
                body: grant.token
            });
            if (!cookie.ok) throw new Error();
            expiresAt = Number(grant.token.split('.')[0]) * 1000;
            if (!started) {
                if (video.canPlayType('application/vnd.apple.mpegurl')) {
                    video.src = grant.playlist;
                } else if (window.Hls?.isSupported()) {
                    player = new window.Hls({ xhrSetup: xhr => { xhr.withCredentials = true; } });
                    player.on(window.Hls.Events.ERROR, (_event, error) => {
                        if (error.fatal) message.textContent = 'پخش متوقف شد. صفحه را دوباره باز کنید.';
                    });
                    player.loadSource(grant.playlist);
                    player.attachMedia(video);
                } else {
                    message.textContent = 'پخش HLS در این مرورگر در دسترس نیست.';
                    return;
                }
                video.hidden = false;
                started = true;
            }
            message.textContent = '';
            timer = setTimeout(refresh, 240000);
        } catch {
            message.textContent = 'ارتباط با سرور پخش برقرار نشد. در حال تلاش مجدد…';
            timer = setTimeout(refresh, 15000);
        } finally {
            pending = false;
        }
    };

    video.addEventListener('error', () => {
        if (!denied) message.textContent = 'پخش متوقف شد. صفحه را دوباره باز کنید.';
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && Date.now() >= expiresAt - 60000) refresh();
    });
    refresh();
}

for (const group of document.querySelectorAll('.grant')) {
    const course = group.querySelector('[data-grant-enabled]');
    const mode = group.querySelector('[data-grant-mode]');
    const selection = group.querySelector('[data-grant-selection]');
    const updateControls = () => {
        mode.disabled = !course.checked;
        selection.hidden = mode.disabled || mode.value === 'full';
        for (const input of selection.querySelectorAll('input, select')) input.disabled = selection.hidden;
        for (const chapter of selection.querySelectorAll('[data-grant-chapter]')) {
            const all = chapter.querySelector('[data-grant-chapter-all]');
            for (const part of chapter.querySelectorAll('[data-grant-lesson]')) {
                part.disabled = selection.hidden || all.checked;
            }
        }
    };
    updateControls();
    group.addEventListener('change', (event) => {
        const changed = event.target;
        if (changed === course || changed === mode || changed.matches('[data-grant-chapter-all]')) {
            updateControls();
        }
    });
}

const licenseTest = document.querySelector('[data-license-test]');
if (licenseTest) {
    const button = licenseTest.querySelector('button');
    const status = licenseTest.querySelector('[data-license-test-status]');
    const result = licenseTest.querySelector('[data-license-test-result]');
    const keyInput = licenseTest.querySelector('[data-test-api-key]');
    licenseTest.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (button.disabled) return;
        button.disabled = true;
        result.hidden = true;
        licenseTest.querySelector('[data-test-license-key]').value = '';
        licenseTest.querySelector('#copy-status').textContent = '';
        status.textContent = 'در حال بررسی و صدور…';
        try {
            const courseId = Number(licenseTest.elements.course_id.value);
            const response = await fetch('api.php?resource=licenses', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-XPlayer-Key': keyInput.value.trim() },
                body: JSON.stringify({
                    order_id: licenseTest.dataset.testOrder + '-' + courseId,
                    label: 'لایسنس آزمایشی API',
                    courses: [{ id: courseId, mode: 'full' }]
                })
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const messages = { 401: 'کلید API معتبر یا فعال نیست.', 409: 'این شمارهٔ سفارش با تنظیمات دیگری ثبت شده است.' };
                status.textContent = data.message || messages[response.status] || `صدور لایسنس ناموفق بود (HTTP ${response.status}).`;
                return;
            }
            if (typeof data.key !== 'string' || !data.key) throw new Error();
            licenseTest.querySelector('[data-test-license-key]').value = data.key;
            result.hidden = false;
            status.textContent = data.replayed ? 'کلید قبلی همان سفارش دریافت شد.' : 'لایسنس با موفقیت صادر شد.';
        } catch {
            status.textContent = 'ارتباط با API برقرار نشد یا پاسخ معتبر نبود.';
        } finally {
            button.disabled = false;
        }
    });
}
for (const button of document.querySelectorAll('[data-otp-resend]')) {
    const deadline = Date.now() + Number(button.dataset.otpResend) * 1000;
    const label = button.textContent;
    const seconds = new Intl.NumberFormat('fa-IR');
    let timer;
    const update = () => {
        const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        button.disabled = remaining > 0;
        button.textContent = remaining ? label + ' (' + seconds.format(remaining) + ')' : label;
        if (!remaining) clearInterval(timer);
    };
    timer = setInterval(update, 1000);
    update();
}
const bulkManual = document.querySelector('[data-batch-manual]');
if (bulkManual) {
    const container = bulkManual.querySelector('[data-batch-rows]');
    const rowTemplate = bulkManual.querySelector('[data-batch-template]');
    const watermarkTemplate = bulkManual.querySelector('[data-watermark-template]');
    const data = bulkManual.querySelector('[data-batch-data]');
    const add = bulkManual.querySelector('[data-batch-add]');
    const limit = Number(bulkManual.dataset.batchLimit);

    function numberRows() {
        Array.from(container.children).forEach((row, index) => {
            row.querySelector('[data-batch-row-title]').textContent = 'لایسنس ' + (index + 1);
            row.querySelector('[data-batch-remove]').disabled = container.children.length === 1;
        });
        add.disabled = container.children.length >= limit;
    }

    function addRow(values = {}) {
        const row = rowTemplate.content.firstElementChild.cloneNode(true);
        const texts = row.querySelector('[data-batch-watermarks]');
        const more = row.querySelector('[data-batch-add-watermark]');
        const chosen = Array.isArray(values.course) ? values.course.map(String) : [];
        row.querySelector('[data-batch-name]').value = values.name ?? '';
        row.querySelector('[data-batch-contact]').value = values.contact ?? '';
        row.querySelector('[data-batch-voice]').value = values.voice ?? '';
        for (const option of row.querySelector('[data-batch-course]').options) {
            option.selected = chosen.includes(option.value);
        }
        const addText = (value = '') => {
            if (texts.children.length >= 3) return;
            const label = watermarkTemplate.content.firstElementChild.cloneNode(true);
            label.querySelector('input').value = value;
            texts.append(label);
            more.disabled = texts.children.length >= 3;
        };
        if (Array.isArray(values.watermark)) values.watermark.slice(0, 3).forEach(addText);
        more.addEventListener('click', () => addText());
        row.querySelector('[data-batch-remove]').addEventListener('click', () => {
            row.remove();
            numberRows();
        });
        container.append(row);
        numberRows();
    }

    const draft = JSON.parse(data.value);
    if (draft.length) draft.forEach(addRow);
    else addRow();
    add.addEventListener('click', () => addRow());
    bulkManual.addEventListener('submit', () => {
        data.value = JSON.stringify(Array.from(container.children, row => ({
            name: row.querySelector('[data-batch-name]').value,
            contact: row.querySelector('[data-batch-contact]').value,
            course: Array.from(row.querySelector('[data-batch-course]').selectedOptions, option => option.value),
            watermark: Array.from(row.querySelectorAll('[data-batch-watermark]'), input => input.value.trim()).filter(Boolean),
            voice: row.querySelector('[data-batch-voice]').value
        })));
    });
}

const bulkEdit = document.querySelector('[data-batch-edit]');
if (bulkEdit) {
    const choices = Array.from(document.querySelectorAll('[data-batch-choice]'));
    const all = bulkEdit.querySelector('[data-batch-select-all]');
    const status = bulkEdit.querySelector('[data-batch-edit-status]');
    const update = () => {
        const count = choices.filter(choice => choice.checked).length;
        all.checked = count === choices.length;
        all.indeterminate = count > 0 && count < choices.length;
        status.textContent = count ? count + ' لایسنس انتخاب شد.' : '';
        return count;
    };
    all.addEventListener('change', () => {
        choices.forEach(choice => { choice.checked = all.checked; });
        update();
    });
    choices.forEach(choice => choice.addEventListener('change', update));
    bulkEdit.addEventListener('submit', event => {
        const count = update();
        if (count < 1 || count > 100) {
            event.preventDefault();
            status.textContent = 'بین ۱ تا ۱۰۰ لایسنس انتخاب کنید.';
        }
    });
}

for (const watermark of document.querySelectorAll('[data-video-watermark]')) {
    const video = watermark.parentElement.querySelector('video');
    const texts = JSON.parse(watermark.dataset.texts);
    let position = 0;
    let timer;
    const display = () => {
        watermark.hidden = false;
        watermark.dataset.corner = String(position % 4);
        watermark.textContent = texts[position % texts.length];
        position++;
    };
    const stop = () => clearInterval(timer);
    video.addEventListener('playing', () => {
        stop();
        if (watermark.hidden) display();
        timer = setInterval(display, Number(watermark.dataset.interval) * 1000);
    });
    video.addEventListener('pause', stop);
    video.addEventListener('ended', stop);
}
