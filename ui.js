// Lesson type picker (radio cards) shows the matching fields.
for (const form of document.querySelectorAll('.lesson-form')) {
    const file = form.querySelector('[data-file]');
    const url = form.querySelector('[data-url]');
    const text = form.querySelector('[data-text]');
    const exam = form.querySelector('[data-exam]');
    const sync = () => {
        const type = form.elements.kind.value;
        file.hidden = type !== 'upload';
        url.hidden = !['link', 'video'].includes(type);
        text.hidden = type !== 'text';
        if (exam) exam.hidden = type !== 'exam';
        file.querySelector('input').required = !file.hidden;
        url.querySelector('input').required = !url.hidden;
    };
    form.addEventListener('change', (event) => {
        if (event.target.name === 'kind') sync();
    });
    sync();
}

// Exam editor: questions can be added and removed; each has a text, an optional picture and four options.
for (const editor of document.querySelectorAll('[data-exam-editor]')) {
    const list = editor.querySelector('[data-exam-questions]');
    const template = editor.querySelector('[data-exam-template]');
    const number = new Intl.NumberFormat('fa-IR');
    let next = Date.now();
    const renumber = () => {
        const questions = list.querySelectorAll('[data-exam-question]');
        questions.forEach((question, index) => {
            question.querySelector('[data-exam-num]').textContent = number.format(index + 1);
            question.querySelector('[data-exam-remove]').hidden = questions.length === 1;
        });
    };
    editor.querySelector('[data-exam-add]').addEventListener('click', () => {
        list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__K__', String(next++)));
        renumber();
        list.lastElementChild.querySelector('textarea').focus();
    });
    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-exam-remove]');
        if (remove) {
            remove.closest('[data-exam-question]').remove();
            renumber();
        }
        const image = event.target.closest('[data-exam-image-remove]');
        if (image) {
            const question = image.closest('[data-exam-question]');
            image.closest('[data-exam-image-current]').remove();
            question.querySelector('[data-exam-image-name]').textContent = 'افزودن تصویر به سؤال (اختیاری)';
        }
    });
    list.addEventListener('change', (event) => {
        if (event.target.type !== 'file') return;
        const name = event.target.files[0]?.name;
        event.target.closest('label').querySelector('[data-exam-image-name]').textContent = name || 'افزودن تصویر به سؤال (اختیاری)';
    });
    renumber();
}

// Exam sheet: a countdown that sends the answers when time is up, and a check for unanswered questions.
for (const sheet of document.querySelectorAll('[data-exam-sheet]')) {
    const questions = sheet.querySelectorAll('.exam-sheet-list > li');
    const answered = sheet.querySelector('[data-exam-answered]');
    const number = new Intl.NumberFormat('fa-IR');
    let finishing = false;
    const count = () => sheet.querySelectorAll('.exam-choice input:checked').length;
    const update = () => { answered.textContent = number.format(count()) + ' از ' + number.format(questions.length) + ' سؤال پاسخ داده شده'; };
    sheet.addEventListener('change', update);
    update();
    sheet.addEventListener('submit', (event) => {
        const left = questions.length - count();
        if (!finishing && left > 0 && !confirm(number.format(left) + ' سؤال بی‌پاسخ مانده است. آزمون تمام شود؟')) event.preventDefault();
    });
    const deadline = Number(sheet.dataset.deadline);
    const clock = sheet.querySelector('[data-exam-clock]');
    if (deadline && clock) {
        const skew = Date.now() / 1000 - Number(sheet.dataset.now);
        const two = new Intl.NumberFormat('fa-IR', { minimumIntegerDigits: 2 });
        const tick = () => {
            const left = Math.max(0, Math.round(deadline + skew - Date.now() / 1000));
            const hours = Math.floor(left / 3600);
            clock.textContent = (hours ? number.format(hours) + ':' : '') + two.format(Math.floor(left % 3600 / 60)) + ':' + two.format(left % 60);
            clock.closest('.exam-timer').classList.toggle('ending', left <= 60);
            if (left === 0 && !finishing) {
                finishing = true;
                sheet.requestSubmit();
                return;
            }
            setTimeout(tick, 1000);
        };
        tick();
    }
}

// Retry delay after a failed exam: count down and reload when the exam can be taken again.
for (const wait of document.querySelectorAll('[data-exam-wait]')) {
    const clock = wait.querySelector('[data-exam-clock]');
    const skew = Date.now() / 1000 - Number(wait.dataset.now);
    const number = new Intl.NumberFormat('fa-IR');
    const tick = () => {
        const left = Math.round(Number(wait.dataset.until) + skew - Date.now() / 1000);
        if (left <= 0) { location.reload(); return; }
        clock.textContent = left >= 60 ? number.format(Math.ceil(left / 60)) + ' دقیقهٔ' : number.format(left) + ' ثانیهٔ';
        setTimeout(tick, 1000);
    };
    tick();
}

// Mini course outline: chapters can be added and removed; each keeps a title and one line per part.
for (const form of document.querySelectorAll('[data-outline]')) {
    const list = form.querySelector('[data-outline-list]');
    const number = new Intl.NumberFormat('fa-IR');
    const renumber = () => {
        const sections = list.querySelectorAll('.outline-section');
        sections.forEach((section, index) => {
            section.querySelector('[data-outline-num]').textContent = number.format(index + 1);
            section.querySelector('[data-outline-remove]').hidden = sections.length === 1;
        });
    };
    form.querySelector('[data-outline-add]').addEventListener('click', () => {
        const section = list.querySelector('.outline-section').cloneNode(true);
        for (const field of section.querySelectorAll('input, textarea')) field.value = '';
        list.append(section);
        renumber();
        section.querySelector('input').focus();
    });
    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-outline-remove]');
        if (!remove || list.children.length < 2) return;
        remove.closest('.outline-section').remove();
        renumber();
    });
    renumber();
}

// Home menu: a backdrop appears under it once the page is scrolled.
const homeTop = document.querySelector('.site-top.on-dark');
if (homeTop) {
    const syncTop = () => homeTop.classList.toggle('scrolled', scrollY > 12);
    addEventListener('scroll', syncTop, { passive: true });
    syncTop();
}

// Mini course settings: the buy button fields only matter when the button is on.
for (const toggle of document.querySelectorAll('[data-mini-button]')) {
    const fields = toggle.closest('form').querySelector('[data-mini-button-fields]');
    const sync = () => {
        fields.hidden = !toggle.checked;
        for (const input of fields.querySelectorAll('input')) input.required = toggle.checked;
    };
    toggle.addEventListener('change', sync);
    sync();
}

// Course cover: preview the chosen picture before saving.
for (const pick of document.querySelectorAll('[data-cover-pick]')) {
    const input = pick.querySelector('input[type=file]');
    const preview = pick.querySelector('[data-cover-preview]');
    const remove = pick.closest('.cover-field').querySelector('[data-cover-remove]');
    const original = preview.getAttribute('src');
    let objectUrl = null;
    input.addEventListener('change', () => {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        const chosen = input.files && input.files[0];
        objectUrl = chosen ? URL.createObjectURL(chosen) : null;
        const source = objectUrl || original;
        preview.hidden = !source;
        if (source) preview.src = source;
        pick.classList.toggle('has-image', Boolean(source));
        if (chosen && remove) remove.checked = false;
        pick.classList.remove('removed');
    });
    remove?.addEventListener('change', () => pick.classList.toggle('removed', remove.checked && !input.files.length));
    pick.closest('form').addEventListener('reset', () => setTimeout(() => input.dispatchEvent(new Event('change'))));
}

// Show the chosen file's name in the drop zone.
for (const zone of document.querySelectorAll('.dropzone')) {
    const input = zone.querySelector('input[type=file]');
    const label = zone.querySelector('[data-file-name]');
    const original = label ? label.textContent : '';
    input.addEventListener('change', () => {
        const chosen = input.files && input.files[0];
        zone.classList.toggle('has-file', Boolean(chosen));
        if (label) label.textContent = chosen ? chosen.name : original;
    });
    for (const type of ['dragenter', 'dragover']) zone.addEventListener(type, () => zone.classList.add('dragging'));
    for (const type of ['dragleave', 'drop']) zone.addEventListener(type, () => zone.classList.remove('dragging'));
}

// Modal dialogs: [data-dialog-open="x"] opens #x-dialog.
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-dialog-open]');
    if (opener) {
        const dialog = document.getElementById(opener.dataset.dialogOpen + '-dialog');
        if (dialog && !dialog.open) {
            dialog.showModal();
            dialog.querySelector('input:not([type=hidden]):not([type=radio]), textarea')?.focus();
        }
        return;
    }
    if (event.target.closest('[data-dialog-close]')) {
        event.target.closest('dialog')?.close();
        return;
    }
    if (event.target instanceof HTMLDialogElement) event.target.close();
});

// A link to ?page=courses&course=N#course-settings opens that dialog.
if (location.hash.length > 1) {
    const linked = document.getElementById(location.hash.slice(1) + '-dialog');
    if (linked instanceof HTMLDialogElement) linked.showModal();
}

// Reordering chapters or lessons by dragging. [data-reorder-start="x"] turns on sorting inside #x,
// whose own [data-reorder-item] children can then be dragged; its [data-reorder-bar] saves or cancels.
{
    const own = (scope, selector) => [...scope.querySelectorAll(selector)].filter(element =>
        element.parentElement.closest('[data-reorder]') === scope);
    let active = null;
    const finish = (scope, restore) => {
        if (restore) {
            for (const item of scope.originalOrder) item.parentElement.insertBefore(item, scope.orderAnchor);
        }
        scope.classList.remove('reordering');
        document.body.classList.remove('reorder-mode');
        own(scope, '[data-reorder-bar]')[0].hidden = true;
        active = null;
    };
    document.addEventListener('click', (event) => {
        const start = event.target.closest('[data-reorder-start]');
        if (start) {
            const scope = document.getElementById(start.dataset.reorderStart);
            if (!scope || active) return;
            active = scope;
            scope.originalOrder = own(scope, '[data-reorder-item]');
            scope.orderAnchor = scope.originalOrder[scope.originalOrder.length - 1]?.nextSibling ?? null;
            scope.classList.add('reordering');
            document.body.classList.add('reorder-mode');
            const bar = own(scope, '[data-reorder-bar]')[0];
            bar.hidden = false;
            bar.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            return;
        }
        const cancel = event.target.closest('[data-reorder-cancel]');
        if (cancel) finish(cancel.closest('[data-reorder]'), true);
    });
    document.addEventListener('submit', (event) => {
        const bar = event.target.closest('[data-reorder-bar]');
        if (!bar) return;
        bar.querySelector('[data-reorder-order]').value = own(bar.closest('[data-reorder]'), '[data-reorder-item]')
            .map(item => item.dataset.reorderItem).join(',');
    });
    document.addEventListener('pointerdown', (event) => {
        if (!active || event.button !== 0) return;
        const item = event.target.closest('[data-reorder-item]');
        if (!item || item.parentElement.closest('[data-reorder]') !== active) return;
        event.preventDefault();
        item.classList.add('dragging');
        item.setPointerCapture(event.pointerId);
        const move = (moveEvent) => {
            const siblings = own(active, '[data-reorder-item]').filter(other => other !== item);
            const before = siblings.find(other => {
                const box = other.getBoundingClientRect();
                return moveEvent.clientY < box.top + box.height / 2;
            });
            if (before) {
                if (item.nextElementSibling !== before) before.parentElement.insertBefore(item, before);
            } else {
                const last = siblings[siblings.length - 1];
                if (last && last.nextElementSibling !== item) last.after(item);
            }
            const edge = 60;
            if (moveEvent.clientY < edge) window.scrollBy(0, -12);
            else if (moveEvent.clientY > innerHeight - edge) window.scrollBy(0, 12);
        };
        const stop = () => {
            item.classList.remove('dragging');
            item.removeEventListener('pointermove', move);
            item.removeEventListener('pointerup', stop);
            item.removeEventListener('pointercancel', stop);
        };
        item.addEventListener('pointermove', move);
        item.addEventListener('pointerup', stop);
        item.addEventListener('pointercancel', stop);
    });
}

// Mobile sidebar.
const sidebar = document.getElementById('sidebar');
const backdrop = document.querySelector('.sidebar-backdrop');
for (const toggle of document.querySelectorAll('[data-sidebar-toggle]')) {
    toggle.addEventListener('click', () => {
        const open = !document.body.classList.contains('sidebar-open');
        document.body.classList.toggle('sidebar-open', open);
        if (backdrop) backdrop.hidden = !open;
        for (const button of document.querySelectorAll('button[data-sidebar-toggle]')) button.setAttribute('aria-expanded', String(open));
        if (open) sidebar?.querySelector('a')?.focus();
    });
}

// Number steppers.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-step]');
    if (!button) return;
    const input = button.parentElement.querySelector('input[type=number]');
    const next = Math.min(Number(input.max), Math.max(Number(input.min), Number(input.value || 0) + Number(button.dataset.step)));
    input.value = String(next);
    input.dispatchEvent(new Event('change', { bubbles: true }));
});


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

// Lesson form: a video is sent with XMLHttpRequest so the page can show real progress and cancel it.
for (const form of document.querySelectorAll('.lesson-form')) {
    const dialog = form.closest('dialog');
    const button = form.querySelector('[data-lesson-submit]');
    const cancel = form.querySelector('[data-lesson-cancel]');
    const indicator = form.querySelector('[data-lesson-progress]');
    const status = form.querySelector('[data-lesson-status]');
    const percent = form.querySelector('[data-lesson-percent]');
    const sizeLabel = form.querySelector('[data-lesson-size]');
    const progress = indicator.querySelector('progress');
    const formatPercent = new Intl.NumberFormat('fa-IR', { style: 'percent' });
    const formatSize = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 });
    const megabytes = (bytes) => formatSize.format(bytes / 1048576);
    let request = null;

    const reset = (message = '') => {
        request = null;
        button.disabled = false;
        cancel.textContent = 'انصراف';
        progress.removeAttribute('value');
        percent.textContent = '';
        sizeLabel.textContent = '';
        status.textContent = message;
        indicator.hidden = message === '';
        indicator.classList.toggle('failed', message !== '');
    };
    const stop = () => {
        if (!request) return;
        const current = request;
        request = null;
        current.abort();
    };
    const busy = () => request !== null;

    // Mini course: videos together may be 60 minutes at most, so a longer file is refused before it is uploaded.
    const video = form.elements.video;
    if (form.dataset.miniRemaining && video) video.addEventListener('change', () => {
        const file = video.files[0];
        if (!file) return;
        const probe = document.createElement('video');
        const url = URL.createObjectURL(file);
        probe.preload = 'metadata';
        probe.addEventListener('loadedmetadata', () => {
            URL.revokeObjectURL(url);
            const remaining = Number(form.dataset.miniRemaining);
            if (Number.isFinite(probe.duration) && probe.duration > remaining + 59) {
                const minutes = new Intl.NumberFormat('fa-IR');
                video.value = '';
                reset('مجموع ویدئوهای مینی‌دوره حداکثر ۶۰ دقیقه است. این ویدئو ' + minutes.format(Math.ceil(probe.duration / 60)) +
                    ' دقیقه است و فقط ' + minutes.format(Math.floor(remaining / 60)) + ' دقیقه جا مانده.');
            } else if (!busy()) {
                reset();
            }
        }, { once: true });
        probe.addEventListener('error', () => URL.revokeObjectURL(url), { once: true });
        probe.src = url;
    });

    form.addEventListener('submit', (event) => {
        if (button.disabled) {
            event.preventDefault();
            return;
        }
        button.disabled = true;
        indicator.hidden = false;
        indicator.classList.remove('failed');
        if (form.elements.kind.value !== 'upload' || !form.elements.video?.files.length) {
            progress.removeAttribute('value');
            status.textContent = 'در حال ثبت جلسه…';
            return; // plain form post
        }
        event.preventDefault();
        const total = form.elements.video.files[0].size;
        const xhr = new XMLHttpRequest();
        request = xhr;
        cancel.textContent = 'لغو آپلود';
        status.textContent = 'در حال آپلود ویدئو…';
        progress.value = 0;
        percent.textContent = formatPercent.format(0);
        sizeLabel.textContent = '۰ از ' + megabytes(total) + ' مگابایت';
        xhr.upload.addEventListener('progress', (progressEvent) => {
            if (request !== xhr) return;
            const sent = progressEvent.lengthComputable ? progressEvent.loaded / progressEvent.total : 0;
            const value = Math.min(100, Math.floor(sent * 100));
            progress.value = value;
            percent.textContent = formatPercent.format(value / 100);
            sizeLabel.textContent = megabytes(Math.min(total, sent * total)) + ' از ' + megabytes(total) + ' مگابایت';
        });
        xhr.upload.addEventListener('load', () => {
            if (request !== xhr) return;
            progress.removeAttribute('value');
            percent.textContent = formatPercent.format(1);
            status.textContent = 'ویدئو کامل ارسال شد؛ در حال آماده‌سازی روی سرور…';
        });
        xhr.addEventListener('load', () => {
            if (request !== xhr) return;
            if (xhr.status >= 400) {
                reset(xhr.status === 413 || xhr.status === 404
                    ? 'حجم این فایل از سقف مجاز سرور بیشتر است. اول آن را با Videro Optimizer کم کنید.'
                    : 'سرور در ثبت ویدئو خطا داد (کد ' + xhr.status + '). دوباره امتحان کنید.');
                return;
            }
            request = null;
            // Show the server's answer exactly as a normal form post would.
            const target = xhr.responseURL || location.href;
            history.replaceState(null, '', /[?&]lesson=/.test(target) ? target + '#upload-result' : target);
            document.open();
            document.write(xhr.responseText);
            document.close();
            document.getElementById('upload-result')?.scrollIntoView({ block: 'center' });
        });
        xhr.addEventListener('error', () => {
            if (request === xhr) reset('اتصال در حین آپلود قطع شد. اینترنت را بررسی کنید و دوباره «افزودن قسمت» را بزنید.');
        });
        xhr.open('POST', location.href.split('#')[0]);
        xhr.send(new FormData(form));
    });

    // Cancel / ✕ while uploading: ask, then abort and leave the form ready for a new try.
    form.addEventListener('click', (event) => {
        if (!busy() || !event.target.closest('[data-dialog-close]')) return;
        if (!confirm('آپلود این ویدئو نیمه‌کاره لغو شود؟')) {
            event.preventDefault();
            event.stopPropagation();
            return;
        }
        stop();
        reset();
    }, true);
    dialog?.addEventListener('cancel', (event) => {
        if (busy()) event.preventDefault(); // Esc must not drop a running upload
    });
    dialog?.addEventListener('close', () => {
        stop();
        reset();
    });
    window.addEventListener('beforeunload', (event) => {
        if (busy()) event.preventDefault();
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) reset();
    });
}

for (const button of document.querySelectorAll('[data-copy-license-id]')) {
    button.addEventListener('click', async () => {
        const status = button.closest('.license-card').querySelector('.copy-feedback');
        status.textContent = '';
        try {
            await navigator.clipboard.writeText(button.dataset.copyLicenseId);
            status.textContent = 'شناسه کپی شد.';
        } catch {
            status.textContent = 'کپی شناسه ممکن نشد.';
        }
    });
}

for (const button of document.querySelectorAll('[data-copy]')) {
    button.addEventListener('click', async () => {
        const key = document.getElementById(button.dataset.copy);
        const status = document.getElementById('copy-status');
        key.select();
        try {
            await navigator.clipboard.writeText(key.value);
            if (status) {
                status.textContent = 'کلید کپی شد.';
            } else {
                // No status line on this page: confirm on the button itself.
                const original = button.innerHTML;
                button.textContent = 'کپی شد ✓';
                setTimeout(() => { button.innerHTML = original; }, 1600);
            }
        } catch {
            if (status) status.textContent = 'کلید انتخاب شد. برای کپی Ctrl+C بزنید.';
        }
    });
}

const hlsStateLabels = {
    processing: 'ویدئو در سرور در حال آماده‌سازی است…',
    failed: 'آماده‌سازی ویدئو ناموفق بود. ویدئو را با Videro Optimizer خروجی بگیرید و دوباره آپلود کنید.',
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
    const message = video.closest('.player').querySelector('[data-hls-message]');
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
            const response = await fetch('?page=hls-session&id=' + video.dataset.hlsLesson + (video.dataset.free ? '&c=' + video.dataset.free : ''));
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
                if (window.Hls?.isSupported()) {
                    // A short buffer: if someone freezes the page's scripts (a debugger), the video stops soon after.
                    player = new window.Hls({ maxBufferLength: 20, maxMaxBufferLength: 30, backBufferLength: 30,
                        xhrSetup: xhr => { xhr.withCredentials = true; } });
                    player.on(window.Hls.Events.ERROR, (_event, error) => {
                        if (error.fatal) message.textContent = 'پخش متوقف شد. صفحه را دوباره باز کنید.';
                    });
                    player.loadSource(grant.playlist);
                    player.attachMedia(video);
                } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                    // This browser can only play HLS by opening the playlist directly.
                    video.src = grant.playlist;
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

const licenseForm = document.querySelector('[data-license-form]');
if (licenseForm) {
    const summary = licenseForm.querySelector('[data-access-summary]');
    const modeOf = (group) => group.querySelector('[data-grant-mode] input:checked')?.value || 'none';
    const updateGrant = (group) => {
        const mode = modeOf(group);
        const selection = group.querySelector('[data-grant-selection]');
        group.querySelector('[data-grant-full]').hidden = mode !== 'full';
        selection.hidden = mode !== 'selected';
        const fallback = group.querySelector('[data-grant-visibility]').value === 'hide' ? 'hidden' : 'locked';
        group.querySelector('[data-grant-visibility]').disabled = selection.hidden;
        for (const chapter of selection.querySelectorAll('[data-grant-chapter]')) {
            const all = chapter.querySelector('[data-grant-chapter-all]');
            all.disabled = selection.hidden;
            for (const row of chapter.querySelectorAll('.grant-lesson')) {
                const play = row.querySelector('[data-grant-play]');
                const state = row.querySelector('[data-grant-lesson]');
                if (all.checked) play.checked = true;
                play.disabled = selection.hidden || all.checked;
                if (play.checked) state.value = 'play';
                else if (state.value === 'play') state.value = fallback;
                state.hidden = play.checked;
                state.disabled = selection.hidden || all.checked;
            }
        }
    };
    const describe = () => {
        const items = [];
        for (const group of licenseForm.querySelectorAll("[data-grant]")) {
            const mode = modeOf(group);
            const title = escapeHtml(group.dataset.title);
            if (mode === "full") items.push(`<div class="summary-item full"><span>✓</span><span><b>${title}</b><small>دسترسی کامل</small></span></div>`);
            if (mode === "selected") {
                const chapters = group.querySelectorAll("[data-grant-chapter-all]:checked").length;
                const lessons = [...group.querySelectorAll("[data-grant-chapter]")]
                    .filter((chapter) => !chapter.querySelector("[data-grant-chapter-all]").checked)
                    .reduce((sum, chapter) => sum + chapter.querySelectorAll("[data-grant-play]:checked").length, 0);
                const bits = [];
                if (chapters) bits.push(`${chapters.toLocaleString("fa-IR")} فصل کامل`);
                if (lessons) bits.push(`${lessons.toLocaleString("fa-IR")} قسمت`);
                items.push(`<div class="summary-item"><span>◐</span><span><b>${title}</b><small>${bits.length ? bits.join(" + ") : "هنوز چیزی انتخاب نشده"}</small></span></div>`);
            }
        }
        summary.innerHTML = items.length ? items.join("") : "<div class=\"summary-item\">هنوز دوره‌ای انتخاب نشده است.</div>";
    };
    const escapeHtml = (text) => text.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    for (const group of licenseForm.querySelectorAll('[data-grant]')) {
        for (const chapter of group.querySelectorAll('[data-grant-chapter]')) {
            const all = chapter.querySelector('[data-grant-chapter-all]');
            const lessons = chapter.querySelector('[data-grant-lessons]');
            if (lessons && !all.checked && lessons.querySelector('[data-grant-play]:checked')) lessons.open = true;
        }
        updateGrant(group);
        group.addEventListener('change', (event) => {
            const target = event.target;
            if (target.matches('[data-grant-chapter-all]') && !target.checked) {
                for (const play of target.closest('[data-grant-chapter]').querySelectorAll('[data-grant-play]')) play.checked = false;
            }
            updateGrant(group);
            describe();
        });
        group.addEventListener('click', (event) => {
            const button = event.target.closest('[data-grant-all]');
            if (!button) return;
            const on = button.dataset.grantAll === '1';
            for (const all of group.querySelectorAll('[data-grant-chapter-all]')) {
                all.checked = on;
                if (!on) for (const play of all.closest('[data-grant-chapter]').querySelectorAll('[data-grant-play]')) play.checked = false;
            }
            updateGrant(group);
            describe();
        });
    }
    describe();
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
                headers: { 'Content-Type': 'application/json', 'X-Videro-Key': keyInput.value.trim() },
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
        const chosen = Array.isArray(values.course) ? values.course.map(String) : [];
        row.querySelector('[data-batch-name]').value = values.name ?? '';
        row.querySelector('[data-batch-voice]').value = values.voice ?? '';
        row.querySelector('[data-batch-watermark]').value =
            (Array.isArray(values.watermark) ? values.watermark[0] : values.watermark) ?? '';
        for (const option of row.querySelector('[data-batch-course]').options) {
            option.selected = chosen.includes(option.value);
        }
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
            course: Array.from(row.querySelector('[data-batch-course]').selectedOptions, option => option.value),
            watermark: row.querySelector('[data-batch-watermark]').value.trim(),
            voice: row.querySelector('[data-batch-voice]').value
        })));
    });
}

for (const editor of document.querySelectorAll('[data-mark-editor]')) {
    const rows = editor.querySelector('[data-mark-rows]');
    const add = editor.querySelector('[data-mark-add]');
    const template = editor.querySelector('[data-mark-template]');
    let next = rows.children.length;
    const sync = () => { add.disabled = rows.children.length >= 5; };
    add.addEventListener('click', () => {
        if (rows.children.length >= 5) return;
        const row = template.content.firstElementChild.cloneNode(true);
        const index = String(next++);
        for (const input of row.querySelectorAll('[name]')) input.name = input.name.replace('__INDEX__', index);
        rows.append(row);
        row.querySelector('[data-mark-text]').focus();
        sync();
    });
    rows.addEventListener('click', event => {
        if (event.target.matches('[data-mark-remove]')) {
            event.target.closest('[data-mark-row]').remove();
            sync();
        }
    });
    sync();
}

/**
 * Keeps the watermark on screen while a lesson plays. The watermark is what tells a publisher who leaked a
 * recording, so anything that removes, hides, shrinks, recolours or moves it (from the developer tools or an
 * injected style) stops the video until the page is loaded again. Something laid over it from outside the player,
 * such as a browser extension's button, only pauses the video until it's gone. A determined developer can still
 * get around page scripts; this makes it far more than a couple of clicks.
 */
function guardWatermark({ frame, video, watermark, expected, refresh, stop }) {
    let locked = false;
    let covered = false;
    let lastCheck = performance.now();
    let lastTime = video.currentTime;
    let steady = 0;
    const ancestors = [];
    for (let node = frame.parentElement; node; node = node.parentElement) ancestors.push(node);
    const children = [...frame.children];
    const layers = [video, ...children.filter(child => child !== watermark && child !== video), frame, ...ancestors];
    // Only what could hide part of the picture; layout values change with the screen size and fullscreen.
    const look = (element, pseudo) => {
        const css = getComputedStyle(element, pseudo);
        // A ::before / ::after can only lie over the video when it is taken out of the flow.
        if (pseudo && (css.content === 'none' || css.content === 'normal' || !/^(absolute|fixed)$/.test(css.position))) return 'none';
        return pseudo ? css.content + '|' + css.display + '|' + css.position + '|' + css.backgroundColor + '|' + css.backgroundImage
            : css.clipPath + '|' + css.maskImage + '|' + css.visibility + '|' + css.mixBlendMode + '|' +
                css.contentVisibility + (element === video ? '|' + css.transform + '|' + css.opacity : '');
    };
    const baseline = new Map();
    const remember = () => {
        for (const element of document.querySelectorAll('*')) {
            if (!baseline.has(element)) baseline.set(element, look(element, '::before') + '#' + look(element, '::after'));
        }
        layers.forEach((element, index) => baseline.set('layer:' + index, look(element)));
    };
    if (document.readyState === 'complete') remember(); else addEventListener('load', remember, { once: true });

    const z = element => { const value = parseInt(getComputedStyle(element).zIndex, 10); return Number.isFinite(value) ? value : 0; };
    const inside = (rect, area) => rect.left >= area.left - 1 && rect.right <= area.right + 1 && rect.top >= area.top - 1 && rect.bottom <= area.bottom + 1;
    const overlaps = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
    const rgb = hex => 'rgb(' + [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16)).join(', ') + ')';
    const markLines = () => {
        const range = document.createRange();
        range.selectNodeContents(watermark);
        return [...range.getClientRects()].filter(rect => rect.width > 0);
    };
    // Whether a visible element lies over the watermark's text.
    const over = (element, lines) => {
        const rect = element.getBoundingClientRect();
        if (!rect.width || !rect.height || !lines.some(line => overlaps(line, rect))) return false;
        const css = getComputedStyle(element);
        return css.visibility === 'visible' && css.opacity !== '0' && css.display !== 'contents';
    };

    // The watermark itself: any change here is tampering.
    const tampered = () => {
        const mark = expected();
        if (!watermark.isConnected || watermark.parentElement !== frame) return 'removed';
        if (watermark.hidden || watermark.textContent !== mark.text || watermark.style.cssText !== mark.css ||
            watermark.className !== 'video-watermark' || watermark.dataset.position !== mark.position ||
            watermark.childNodes.length !== 1 || watermark.firstChild.nodeType !== Node.TEXT_NODE) return 'changed';
        if (children.some(child => child.parentElement !== frame)) return 'frame';
        const css = getComputedStyle(watermark);
        if (css.display === 'none' || css.visibility !== 'visible' || Math.abs(parseFloat(css.opacity) - mark.opacity) > 0.02 ||
            css.color !== rgb(mark.color) || (css.webkitTextFillColor && css.webkitTextFillColor !== css.color) ||
            parseFloat(css.fontSize) < mark.fontSize - 0.6 || css.transform !== 'none' || (css.scale && css.scale !== 'none') ||
            (css.rotate && css.rotate !== 'none') || css.clipPath !== 'none' || (css.maskImage && css.maskImage !== 'none') ||
            css.filter !== 'none' || css.mixBlendMode !== 'normal' || css.textIndent !== '0px' || css.overflow !== 'visible' ||
            css.contentVisibility === 'hidden' || css.position !== 'absolute') return 'style';
        const box = video.getBoundingClientRect();
        const lines = markLines();
        if (!lines.length || lines.some(rect => !inside(rect, box) || rect.height < mark.fontSize * 0.8)) return 'moved';
        const own = z(watermark);
        if (children.some(child => child !== watermark && z(child) >= own)) return 'layer';
        if (baseline.size) {
            const full = document.fullscreenElement === frame;
            for (const [index, element] of layers.entries()) {
                if (full && (element === frame || ancestors.includes(element))) continue;
                if (baseline.get('layer:' + index) !== look(element)) return 'mask';
            }
        }
        return '';
    };

    // Something else laid over the watermark: a new element in the player, an element from elsewhere on the page
    // or a ::before / ::after taken out of the flow (those boxes can't be measured, so a new one anywhere counts).
    const coveredBy = () => {
        const lines = markLines();
        for (const child of frame.children) {
            if (!children.includes(child) && over(child, lines)) return 'cover-player';
        }
        if (!baseline.size || document.fullscreenElement === frame) return '';
        for (const element of document.querySelectorAll('*')) {
            const pseudo = look(element, '::before') + '#' + look(element, '::after');
            const known = baseline.get(element);
            if (known === undefined ? pseudo !== 'none#none' : known !== pseudo) return 'cover-layer';
            if (frame.contains(element) || ancestors.includes(element) || !over(element, lines)) continue;
            // The sticky page header may slide over the top of the video while the page scrolls.
            const header = element.closest('.player-top, .mobile-bar');
            if (header) {
                const bar = header.getBoundingClientRect();
                if (getComputedStyle(header).position === 'sticky' && bar.top <= 1 && bar.height <= 140 &&
                    inside(element.getBoundingClientRect(), bar)) continue;
            }
            return 'cover-page';
        }
        return '';
    };

    const lock = reason => {
        locked = true;
        video.pause();
        frame.classList.add('watermark-locked');
        stop('واترمارک این ویدئو دستکاری شده است. برای ادامهٔ تماشا صفحه را دوباره باز کنید. (کد: ' + reason + ')');
        console.warn('Videro watermark:', reason);
    };
    let tick = 0;
    const check = (update = true) => {
        const now = performance.now();
        const gap = now - lastCheck;
        const played = video.currentTime - lastTime;
        lastCheck = now;
        lastTime = video.currentTime;
        if (locked) { if (!video.paused) video.pause(); return; }
        if (video.paused || video.ended || !expected()) { steady = 0; return; }
        if (update) refresh();
        // Page scripts frozen (a debugger) while the video kept playing: the video moved on by about as long as the
        // scripts were stopped. Only after a few seconds of normal checks, so a tab coming back or a seek isn't one.
        steady = gap < 1000 && !video.seeking ? steady + 1 : 0;
        if (gap > 3000 && steady === 0 && played > 2.5 && Math.abs(played - gap / 1000 * video.playbackRate) < 1.5 &&
            document.visibilityState === 'visible' && lastSteady >= 12) return lock('pause');
        lastSteady = steady;
        const reason = tampered();
        if (reason) return lock(reason);
        if (++tick % 4 !== 0 && !covered) return;
        const cover = coveredBy();
        if (cover && !covered) {
            covered = true;
            video.pause();
            stop('چیزی روی واترمارک ویدئو قرار گرفته است؛ اگر افزونه‌ای (مثل دانلودر) روی ویدئو دکمه می‌گذارد، آن را ببندید یا غیرفعال کنید. (کد: ' + cover + ')');
            console.warn('Videro watermark:', cover);
        } else if (!cover && covered) {
            covered = false;
            stop('');
        }
    };
    let lastSteady = 0;
    setInterval(check, 250);
    video.addEventListener('timeupdate', () => check(false));
    video.addEventListener('play', () => {
        lastCheck = performance.now();
        lastTime = video.currentTime;
        if (locked) video.pause();
        else if (covered && coveredBy()) video.pause();
    });
    for (const event of ['seeking', 'seeked', 'waiting']) video.addEventListener(event, () => { lastTime = video.currentTime; lastSteady = 0; });
    document.addEventListener('visibilitychange', () => { lastCheck = performance.now(); lastTime = video.currentTime; lastSteady = 0; });
    // No rewrite from here: the player's own updates would wake this observer again.
    new MutationObserver(() => { if (!locked) check(false); }).observe(frame, { subtree: true, childList: true, attributes: true, characterData: true });
}

for (const frame of document.querySelectorAll('[data-player]')) {
    const video = frame.querySelector('video');
    const play = frame.querySelector('[data-player-play]');
    const center = frame.querySelector('[data-center-play]');
    const seek = frame.querySelector('[data-player-seek]');
    const mute = frame.querySelector('[data-player-mute]');
    const rate = frame.querySelector('[data-player-rate]');
    const fullscreen = frame.querySelector('[data-player-fullscreen]');
    const time = frame.querySelector('[data-player-time]');
    const error = frame.querySelector('[data-player-error]');
    const skips = frame.querySelectorAll('[data-player-skip]');
    const watermark = frame.querySelector('[data-video-watermark]');
    const texts = watermark ? JSON.parse(watermark.dataset.texts) : [];
    const appearance = watermark ? JSON.parse(watermark.dataset.appearance) : null;
    const positions = appearance?.positions?.length ? appearance.positions : ['top-right', 'top-center', 'top-left', 'middle-right', 'middle-center',
        'middle-left', 'bottom-right', 'bottom-center', 'bottom-left'];
    const markMargin = (appearance?.margin ?? 12) + 'px';
    let expectedMark = null;
    const interval = watermark ? Number(watermark.dataset.interval) : 15;
    let startPosition = Math.floor(Math.random() * positions.length);
    let replay = false;
    const setError = message => {
        error.textContent = message;
        error.hidden = !message;
    };
    const format = seconds => {
        const value = Number.isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;
        const pad = number => String(number).padStart(2, '0');
        const minutes = Math.floor(value / 60);
        return (minutes >= 60 ? Math.floor(minutes / 60) + ':' + pad(minutes % 60) : minutes) + ':' + pad(value % 60);
    };
    const updateTime = () => {
        const valid = Number.isFinite(video.duration) && video.duration > 0;
        seek.disabled = !valid;
        for (const skip of skips) skip.disabled = !valid;
        seek.value = valid ? Math.round(video.currentTime / video.duration * 1000) : 0;
        time.textContent = format(video.currentTime) + ' / ' + format(video.duration);
        if (texts.length && !watermark.hidden) {
            const step = Math.floor(video.currentTime / interval);
            const markIndex = step % texts.length;
            const style = appearance?.styles?.[markIndex];
            // Same look as the Android and Windows players: plain see-through text sized to the video's height.
            const size = Math.min(72, Math.max(10, Number(style?.size ?? 16)));
            const opacity = Math.max(0, Math.min(100, Number(style?.opacity ?? 55))) / 100;
            const fontSize = Math.round(Math.min(size * 1.5, Math.max(11, size * video.clientHeight / 600)) * 10) / 10;
            const color = /^#[0-9a-f]{6}$/i.test(style?.color ?? '') ? style.color : '#ffffff';
            const stroke = Number(style?.stroke ?? 0);
            const text = texts[markIndex];
            const position = positions[(startPosition + step) % positions.length];
            if (watermark.textContent !== text) watermark.textContent = text;
            // The whole inline style is rewritten each time, so nothing added from outside survives it.
            watermark.style.cssText = '--watermark-margin:' + markMargin + ';opacity:' + opacity + ';font-weight:' +
                (Number(style?.weight) || 500) + ';font-size:' + fontSize + 'px;color:' + color +
                (stroke > 0 ? ';-webkit-text-stroke:' + stroke + 'px ' + style.stroke_color : '');
            watermark.dataset.position = position;
            expectedMark = { text, position, opacity, fontSize, color, css: watermark.style.cssText };
        }
    };
    const updatePlay = () => {
        play.textContent = video.paused ? '\u25B6\uFE0E' : '❚❚';
        play.setAttribute('aria-label', video.paused ? 'پخش' : 'مکث');
        center.hidden = !video.paused;
    };
    const togglePlay = async () => {
        if (play.disabled) return;
        try {
            setError('');
            if (video.paused) await video.play();
            else video.pause();
        } catch {
            setError('ویدئو قابل پخش نیست. دوباره تلاش کنید.');
        }
    };
    const ready = () => {
        play.disabled = center.disabled = mute.disabled = rate.disabled = false;
        fullscreen.disabled = !frame.requestFullscreen;
        updateTime();
    };
    const reset = () => {
        play.disabled = center.disabled = mute.disabled = rate.disabled = fullscreen.disabled = true;
        if (watermark) watermark.hidden = true;
        updatePlay();
        updateTime();
    };

    // Watch time for the publisher dashboard: counts only seconds actually played.
    let watched = 0;
    let lastTick = 0;
    let started = false;
    const ping = (start = false) => {
        const seconds = Math.round(watched);
        if (!frame.dataset.lesson || !frame.dataset.csrf || (!seconds && !start)) return;
        watched -= seconds;
        const body = new FormData();
        body.append("csrf", frame.dataset.csrf);
        body.append("action", "watch_ping");
        body.append("id", frame.dataset.lesson);
        body.append("seconds", String(seconds));
        if (start) body.append("start", "1");
        const url = location.pathname + "?page=watch";
        if (!navigator.sendBeacon?.(url, body)) fetch(url, { method: "POST", body, credentials: "same-origin", keepalive: true }).catch(() => {});
    };
    video.addEventListener("timeupdate", () => {
        const now = performance.now();
        if (!video.paused && !video.seeking && lastTick) watched += Math.min(2, (now - lastTick) / 1000) * 1;
        lastTick = now;
        if (watched >= 60) ping();
    });
    video.addEventListener("playing", () => {
        lastTick = performance.now();
        if (!started) { started = true; ping(true); }
    });
    for (const event of ["pause", "ended", "seeking"]) video.addEventListener(event, () => { lastTick = 0; ping(); });
    addEventListener("pagehide", () => ping());
    document.addEventListener("visibilitychange", () => { if (document.hidden) ping(); });
    for (const button of [play, center]) button.addEventListener('click', togglePlay);
    video.addEventListener('click', togglePlay);
    video.addEventListener('contextmenu', event => event.preventDefault());
    video.addEventListener('loadedmetadata', ready);
    video.addEventListener('emptied', reset);
    video.addEventListener('error', () => { reset(); setError('بارگیری ویدئو انجام نشد.'); });
    video.addEventListener('playing', () => {
        if (replay && positions.length > 1) {
            startPosition = (startPosition + 1 + Math.floor(Math.random() * (positions.length - 1))) % positions.length;
            replay = false;
        }
        replay = false;
        if (texts.length) watermark.hidden = false;
        updateTime();
        updatePlay();
    });
    video.addEventListener('ended', () => { replay = true; });
    if (texts.length) guardWatermark({ frame, video, watermark, expected: () => expectedMark, refresh: updateTime, stop: setError });
    for (const event of ['play', 'pause', 'ended']) video.addEventListener(event, updatePlay);
    for (const event of ['timeupdate', 'durationchange', 'seeked']) video.addEventListener(event, updateTime);
    seek.addEventListener('input', () => { video.currentTime = video.duration * Number(seek.value) / 1000; });
    for (const skip of skips) skip.addEventListener('click', () => {
        video.currentTime = Math.max(0, Math.min(video.duration, video.currentTime + Number(skip.dataset.playerSkip)));
    });
    mute.addEventListener('click', () => { video.muted = !video.muted; });
    video.addEventListener('volumechange', () => {
        mute.textContent = video.muted ? '◖×' : '◖))';
        mute.setAttribute('aria-pressed', String(video.muted));
        mute.setAttribute('aria-label', video.muted ? 'وصل صدا' : 'قطع صدا');
    });
    rate.addEventListener('change', () => { video.playbackRate = Number(rate.value); });
    fullscreen.addEventListener('click', async () => {
        try {
            if (document.fullscreenElement === frame) await document.exitFullscreen();
            else await frame.requestFullscreen();
        } catch {
            setError('تمام‌صفحه در این مرورگر در دسترس نیست.');
        }
    });
    document.addEventListener('fullscreenchange', () => {
        fullscreen.setAttribute('aria-label', document.fullscreenElement === frame ? 'خروج از تمام‌صفحه' : 'تمام‌صفحه');
    });
    // Controls fade out while the video plays, and come back on mouse move or a tap.
    let idleTimer;
    const showControls = () => {
        frame.classList.remove('controls-hidden');
        clearTimeout(idleTimer);
        if (!video.paused) idleTimer = setTimeout(() => frame.classList.add('controls-hidden'), 2500);
    };
    frame.addEventListener('pointermove', event => { if (event.pointerType === 'mouse') showControls(); });
    frame.addEventListener('focusin', showControls);
    frame.addEventListener('click', event => {
        if (frame.classList.contains('controls-hidden')) {
            event.stopPropagation(); // the first tap only brings the controls back
            event.preventDefault();
        }
        showControls();
    }, true);
    for (const event of ['play', 'pause', 'ended']) video.addEventListener(event, showControls);
    if (video.readyState >= 1) ready();
}

for (const card of document.querySelectorAll('[data-trend]')) {
    const data = JSON.parse(card.dataset.trend);
    const bars = card.querySelector('[data-trend-bars]');
    const grid = card.querySelector('[data-trend-grid]');
    const axis = card.querySelector('[data-trend-axis]');
    const tip = card.querySelector('[data-trend-tip]');
    const total = card.querySelector('[data-trend-total]');
    const unit = card.querySelector('[data-trend-unit]');
    const num = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 });
    const dayName = new Intl.DateTimeFormat('fa-IR', { day: 'numeric', month: 'long' });
    const weekday = new Intl.DateTimeFormat('fa-IR', { weekday: 'long' });
    const dates = data.days.map((day) => new Date(day + 'T12:00:00'));
    const units = { licenses: 'لایسنس ساخته شد', activations: 'دستگاه فعال شد', plays: 'بازدید', seconds: 'ساعت تماشا' };
    const value = (metric, raw) => (metric === 'seconds' ? raw / 3600 : raw);
    const render = (metric) => {
        const values = data[metric].map((raw) => value(metric, raw));
        const max = Math.max(...values);
        const top = max <= 0 ? 4 : (() => {
            const step = Math.pow(10, Math.floor(Math.log10(max)));
            return Math.ceil(max / step / (max / step > 5 ? 2 : 1)) * step * (max / step > 5 ? 2 : 1);
        })();
        grid.innerHTML = [4, 3, 2, 1, 0].map((i) => `<span><em>${num.format(top * i / 4)}</em></span>`).join('');
        bars.innerHTML = values.map((v, i) => `<button type="button" class="trend-bar${i === values.length - 1 ? ' today' : ''}" data-i="${i}" aria-label="${dayName.format(dates[i])}: ${num.format(v)}"><i style="height:${top ? Math.max(v > 0 ? 3 : 0, v / top * 100) : 0}%"></i></button>`).join('');
        total.textContent = num.format(values.reduce((a, b) => a + b, 0));
        unit.textContent = units[metric];
        card.dataset.metric = metric;
        tip.hidden = true;
    };
    axis.innerHTML = dates.map((date, i) => `<span>${i % 5 === 4 || i === dates.length - 1 ? dayName.format(date) : ''}</span>`).join('');
    bars.addEventListener('pointerover', (event) => {
        const bar = event.target.closest('.trend-bar');
        if (!bar) return;
        const i = Number(bar.dataset.i);
        const metric = card.dataset.metric;
        tip.innerHTML = `<small>${weekday.format(dates[i])}، ${dayName.format(dates[i])}</small><b>${num.format(value(metric, data[metric][i]))}</b> ${units[metric]}`;
        tip.hidden = false;
        const left = bar.offsetLeft + bar.offsetWidth / 2;
        tip.style.left = Math.min(Math.max(left, 70), bars.offsetWidth - 70) + 'px';
        tip.style.top = Math.max(40, bars.offsetHeight - bar.firstElementChild.offsetHeight - 8) + 'px';
    });
    bars.addEventListener('pointerleave', () => { tip.hidden = true; });
    for (const tab of card.querySelectorAll('[data-trend-tab]')) {
        tab.addEventListener('click', () => {
            for (const other of card.querySelectorAll('[data-trend-tab]')) other.setAttribute('aria-selected', String(other === tab));
            render(tab.dataset.trendTab);
        });
    }
    render('licenses');
}

for (const time of document.querySelectorAll('[data-fa-date]')) {
    const date = new Date(time.dateTime.replace(' ', 'T'));
    if (!Number.isNaN(date.getTime())) {
        time.textContent = new Intl.DateTimeFormat('fa-IR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(date);
    }
}

// Home page: fade sections in as they scroll into view.
if ("IntersectionObserver" in window) {
    const items = document.querySelectorAll(".how-steps li, .security-item, .feature, .download-card, .section-head, .security-head");
    if (items.length) {
        document.documentElement.classList.add("reveal-ready");
        const seen = new IntersectionObserver((entries) => {
            for (const entry of entries) if (entry.isIntersecting) { entry.target.classList.add("in"); seen.unobserve(entry.target); }
        }, { threshold: .15 });
        for (const item of items) {
            item.dataset.reveal = "";
            item.style.setProperty("--i", [...item.parentElement.children].indexOf(item) % 3);
            seen.observe(item);
        }
    }
}