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
        const questions = form.querySelector('[data-questions-field]');
        if (questions) questions.hidden = !['upload', 'text'].includes(type);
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

// A form that posts the normal way goes once: more clicks while the server answers would save it again
// (two licenses for one buyer, say). Runs after every other submit handler, and skips forms they sent themselves.
window.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method !== 'post') return;
    if (form.dataset.sending) {
        event.preventDefault();
        return;
    }
    form.dataset.sending = '1';
    const button = event.submitter ?? form.querySelector('button:not([type=button]), [type=submit]');
    // Disabled after this event, so the pressed button's own name and value still go with the form.
    setTimeout(() => {
        button?.setAttribute('aria-busy', 'true');
        for (const each of form.querySelectorAll('button:not([type=button]), [type=submit]')) each.disabled = true;
    });
});
// A field the browser won't accept (empty, or a number out of range) inside a closed section: the browser can't
// show its message there, so pressing the button seemed to do nothing. Open the section and point at the field.
{
    let told = false;
    document.addEventListener('invalid', (event) => {
        const field = event.target;
        let opened = false;
        for (let section = field.closest('details:not([open])'); section; section = section.parentElement?.closest('details:not([open])')) {
            section.open = true;
            opened = true;
        }
        if (told) return;
        told = true;
        setTimeout(() => { told = false; }, 500);
        if (!field.getClientRects().length) {
            // In a part of the form that isn't shown at all: say which field it is.
            const label = (field.closest('label')?.textContent || field.getAttribute('aria-label') || field.name).trim().split('\n')[0];
            alert('فرم ذخیره نشد: «' + label + '» ' + field.validationMessage);
        } else if (opened) {
            requestAnimationFrame(() => {
                field.reportValidity();
                field.scrollIntoView({ block: 'center' });
            });
        }
    }, true);
}

// Back to this page from the next one (the browser may restore it as it was): ready to send again.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    for (const form of document.querySelectorAll('form[data-sending]')) {
        delete form.dataset.sending;
        for (const each of form.querySelectorAll('[aria-busy="true"]')) each.removeAttribute('aria-busy');
        for (const each of form.querySelectorAll('button:not([type=button]), [type=submit]')) each.disabled = false;
    }
});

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

// A teacher's announcement of a course: its window opens once by itself, and the site remembers that it was seen.
{
    const tell = (element, action, course) => {
        const body = new FormData();
        body.append('csrf', element.dataset.csrf ?? element.closest('[data-csrf]').dataset.csrf);
        body.append('action', action);
        body.append('id', course);
        const url = location.pathname + '?page=watch';
        if (!navigator.sendBeacon?.(url, body)) fetch(url, { method: 'POST', body, credentials: 'same-origin', keepalive: true }).catch(() => {});
    };
    const announcement = document.querySelector('[data-announcement]');
    if (announcement?.showModal) {
        const open = () => {
            if (document.hidden || announcement.open || announcement.dataset.shown) return;
            announcement.dataset.shown = '1';
            announcement.showModal();
            tell(announcement, 'announcement_seen', announcement.dataset.announcement);
        };
        open();
        document.addEventListener('visibilitychange', open);
        // Coming back with the browser's Back button brings this page as it was: don't open a second time.
    }
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-announcement-link]');
        if (link) tell(link, 'announcement_opened', link.dataset.announcementLink);
    });

    // The teacher's side: the preview follows the choices, and changed ones can be saved.
    const form = document.querySelector('[data-announce-form]');
    form?.addEventListener('change', () => {
        const chosen = form.elements.mini.value;
        for (const button of document.querySelectorAll('[data-announce-preview]')) button.hidden = button.dataset.announcePreview !== chosen;
        for (const outline of document.querySelectorAll('[data-preview-outline]')) outline.hidden = !form.elements.outline.checked;
        const save = document.querySelector('[data-announce-choose]');
        if (save) save.hidden = [...form.querySelectorAll('[name=mini], [name=outline]')].every(input => input.checked === input.defaultChecked);
    });
    for (const button of document.querySelectorAll('[data-confirm-click]')) {
        button.addEventListener('click', event => { if (!window.confirm(button.dataset.confirmClick)) event.preventDefault(); });
    }
}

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

// Moving lessons across a course: [data-lesson-start] turns every paid chapter's [data-lesson-chapter] list
// into a drop target, so a lesson can be sorted or carried into another chapter (an empty one too);
// [data-lesson-bar] then saves the whole layout at once.
{
    const bar = document.querySelector('[data-lesson-bar]');
    const curriculum = document.getElementById('curriculum');
    const lists = () => [...document.querySelectorAll('[data-lesson-chapter]')];
    const rows = list => [...list.children].filter(child => child.matches('[data-reorder-item]'));
    let original = null;
    const finish = (restore) => {
        if (restore && original) {
            for (const [list, items] of original) for (const item of items) list.append(item);
        }
        for (const list of lists()) list.closest('.chapter-block').classList.remove('reordering');
        curriculum.classList.remove('moving-lessons');
        document.body.classList.remove('reorder-mode');
        bar.hidden = true;
        original = null;
    };
    if (bar && curriculum) {
        document.addEventListener('click', (event) => {
            const start = event.target.closest('[data-lesson-start]');
            if (start) {
                if (original || document.body.classList.contains('reorder-mode')) return;
                original = lists().map(list => [list, rows(list)]);
                for (const [list, items] of original) {
                    list.closest('.chapter-block').classList.add('reordering');
                    for (const item of items) item.dataset.home = list.dataset.lessonChapter;
                }
                curriculum.classList.add('moving-lessons');
                document.body.classList.add('reorder-mode');
                bar.hidden = false;
                bar.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                return;
            }
            if (event.target.closest('[data-lesson-cancel]')) finish(true);
        });
        bar.addEventListener('submit', (event) => {
            // Licenses that had a moved lesson ticked on its own lose it (see lessonsLeftChapter in app.php).
            let cut = 0;
            for (const list of lists()) {
                for (const item of rows(list)) {
                    if (item.dataset.home !== list.dataset.lessonChapter) cut += Number(item.dataset.ticked || 0);
                }
            }
            if (cut > 0 && !confirm('بعضی خریدارها قسمت‌هایی را که به فصل دیگر بردید تکی داشتند (' + cut.toLocaleString('fa-IR') +
                ' مورد). بعد از ذخیره، دیگر آن قسمت‌ها را نمی‌بینند، مگر اینکه فصل تازه را داشته باشند. ذخیره شود؟')) {
                event.preventDefault();
                return;
            }
            bar.querySelector('[data-lesson-order]').value = lists()
                .map(list => list.dataset.lessonChapter + ':' + rows(list).map(item => item.dataset.reorderItem).join(',')).join('|');
        });
        document.addEventListener('pointerdown', (event) => {
            if (!original || event.button !== 0) return;
            const item = event.target.closest('[data-lesson-chapter] > [data-reorder-item]');
            if (!item) return;
            event.preventDefault();
            item.classList.add('dragging');
            item.setPointerCapture(event.pointerId);
            const move = (moveEvent) => {
                // The chapter under the pointer, or the nearest one when the pointer is between chapters.
                let target = null;
                let distance = Infinity;
                for (const list of lists()) {
                    const box = list.closest('.chapter-block').getBoundingClientRect();
                    const gap = moveEvent.clientY < box.top ? box.top - moveEvent.clientY
                        : moveEvent.clientY > box.bottom ? moveEvent.clientY - box.bottom : 0;
                    if (gap < distance) { distance = gap; target = list; }
                }
                if (!target) return;
                const before = rows(target).filter(other => other !== item).find(other => {
                    const box = other.getBoundingClientRect();
                    return moveEvent.clientY < box.top + box.height / 2;
                });
                if (before) {
                    if (item.nextElementSibling !== before) target.insertBefore(item, before);
                } else if (target.lastElementChild !== item) {
                    target.append(item);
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
}

// Lesson descriptions: «باکس» wraps the selected lines of the description in [باکس] … [/باکس]
// (see lessonAbout in views.php), and each box's «کپی» copies just its text.
document.addEventListener('click', async (event) => {
    const wrap = event.target.closest('[data-box-wrap]');
    if (wrap) {
        const field = document.getElementById(wrap.dataset.boxWrap);
        const { value, selectionStart: start, selectionEnd: end } = field;
        const inner = value.slice(start, end).replace(/^\n+|\n+$/g, '');
        const before = start > 0 && value[start - 1] !== '\n' ? '\n' : '';
        const after = end < value.length && value[end] !== '\n' ? '\n' : '';
        const open = before + '[باکس]\n';
        field.setRangeText(open + inner + '\n[/باکس]' + after, start, end, 'end');
        field.focus();
        field.setSelectionRange(start + open.length, start + open.length + inner.length);
        field.dispatchEvent(new Event('input', { bubbles: true }));
        return;
    }
    const copy = event.target.closest('[data-copy-box]');
    if (!copy) return;
    const text = copy.closest('.about-box').querySelector('.about-box-text');
    const label = copy.querySelector('span');
    try {
        await navigator.clipboard.writeText(text.textContent);
        label.textContent = 'کپی شد';
        copy.classList.add('copied');
    } catch {
        getSelection().selectAllChildren(text);
        label.textContent = 'Ctrl+C را بزنید';
    }
    clearTimeout(copy.resetTimer);
    copy.resetTimer = setTimeout(() => { label.textContent = 'کپی'; copy.classList.remove('copied'); }, 1800);
});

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
            const response = await fetch('?page=licenses', { method: 'POST', body: data, headers: { 'X-Videro-Copy': '1' } });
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
// Presses made while this file was still on its way (see the list of licenses in views.php).
if (window.earlyCopies) {
    const early = window.earlyCopies;
    window.earlyCopies = null;
    for (const form of early) {
        form.querySelector('button').removeAttribute('aria-busy');
        form.requestSubmit();
    }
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

// Direct upload: the video goes from the browser straight to the video server in small pieces. What has arrived is
// kept there for a day, so a dropped connection, or choosing the same file again later, continues where it stopped.
const UPLOAD_PIECE = 8 * 1048576;
const UPLOAD_STALL = 45000; // no byte moved for this long: treat the connection as dropped
const UPLOAD_GIVE_UP = 5 * 60000;
const savedUploads = {
    prefix: 'videro-upload:',
    key: (file, chapter) => savedUploads.prefix + [chapter, file.size, file.lastModified, file.name].join(':'),
    read(key) {
        try {
            const saved = JSON.parse(localStorage.getItem(key));
            return saved && saved.expires * 1000 > Date.now() + 60000 ? saved : null;
        } catch { return null; }
    },
    write(key, value) {
        try {
            for (const old of Object.keys(localStorage)) {
                if (old.startsWith(this.prefix) && !this.read(old)) localStorage.removeItem(old);
            }
            localStorage.setItem(key, JSON.stringify(value));
        } catch { /* storage is off: the upload still works, it only cannot be continued after a reload */ }
    },
    remove(key) { try { localStorage.removeItem(key); } catch { /* storage is off */ } },
};

class DirectUpload {
    constructor(file, chapter, csrf, { onProgress, onState }) {
        Object.assign(this, { file, chapter, csrf, onProgress, onState, stopped: false, xhr: null, wake: null });
        this.key = savedUploads.key(file, chapter);
    }

    send(method, url, { headers = {}, body = null, onProgress = null } = {}) {
        return new Promise((resolve) => {
            const xhr = this.xhr = new XMLHttpRequest();
            let timer = 0;
            const watch = () => { clearTimeout(timer); timer = setTimeout(() => xhr.abort(), UPLOAD_STALL); };
            xhr.open(method, url);
            for (const [name, value] of Object.entries(headers)) xhr.setRequestHeader(name, value);
            xhr.upload.addEventListener('progress', (event) => { watch(); onProgress?.(event.loaded); });
            xhr.addEventListener('loadend', () => {
                clearTimeout(timer);
                let data = {};
                try { data = JSON.parse(xhr.responseText) || {}; } catch { /* no JSON body */ }
                resolve({ status: xhr.status, data });
            });
            watch();
            xhr.send(body);
        });
    }

    toServer(method, extra = {}) {
        return this.send(method, this.permit.url, { ...extra, headers: { 'X-Upload-Permit': this.permit.permit, ...extra.headers } });
    }

    async newPermit() {
        const body = new FormData();
        for (const [name, value] of Object.entries({ action: 'upload_permit', csrf: this.csrf, chapter: this.chapter, size: this.file.size })) {
            body.append(name, value);
        }
        const { status, data } = await this.send('POST', location.href.split('#')[0], { body });
        if (this.stopped) return;
        if (!data.permit) {
            throw new Error(data.error || (status ? 'سایت اجازهٔ آپلود نداد. صفحه را تازه کنید و دوباره امتحان کنید.'
                : 'اتصال به سایت برقرار نشد. اینترنت را بررسی کنید و دوباره بزنید.'));
        }
        this.permit = data;
        savedUploads.write(this.key, data);
    }

    pause(time) {
        return new Promise((resolve) => {
            const timer = setTimeout(resolve, time);
            this.wake = () => { clearTimeout(timer); resolve(); };
        });
    }

    /** Sends the file. Resolves to its permit when all of it is on the video server, or to null when stopped. */
    async run() {
        this.permit = savedUploads.read(this.key);
        if (!this.permit) await this.newPermit();
        // The site forgets an idle visitor, and the lesson form is only sent after the whole file has gone.
        const keepAlive = setInterval(() => fetch('?page=lesson-progress&token=' + '0'.repeat(32)).catch(() => {}), 240000);
        const online = () => this.wake?.();
        window.addEventListener('online', online);
        try {
            let offset = -1; // unknown: ask the server
            let wait = 1000;
            let moved = Date.now();
            let renewed = false;
            while (!this.stopped && offset < this.file.size) {
                const asking = offset < 0;
                const { status, data } = asking ? await this.toServer('GET') : await this.toServer('POST', {
                    headers: { 'X-Upload-Offset': offset, 'Content-Type': 'application/octet-stream' },
                    body: this.file.slice(offset, offset + UPLOAD_PIECE),
                    onProgress: (sent) => { moved = Date.now(); this.onProgress(Math.min(this.file.size, offset + sent)); },
                });
                if (this.stopped) return null;
                if (status === 409 && data.state === 'done') break;
                if ((status === 200 || status === 409) && Number.isInteger(data.received)) {
                    if (status === 409) await this.pause(1000);
                    offset = data.received;
                    if (status === 200) { wait = 1000; if (!asking) moved = Date.now(); }
                    this.onState('sending');
                    this.onProgress(offset);
                    continue;
                }
                if (status === 403 && !renewed) {
                    renewed = true;
                    await this.newPermit();
                    offset = -1;
                    continue;
                }
                if (status === 413) {
                    savedUploads.remove(this.key);
                    const limit = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 }).format((data.max || 0) / 1073741824);
                    throw new Error('حجم این فایل بیشتر از سقف ' + limit + ' گیگابایت است. اول آن را با Videro Optimizer کم کنید.');
                }
                if (status === 507) throw new Error('فضای سرور ویدئو فعلاً کافی نیست. کمی بعد دوباره امتحان کنید.');
                if (status >= 400 && status < 500 && status !== 408 && status !== 429) {
                    savedUploads.remove(this.key);
                    throw new Error('سرور ویدئو این فایل را نپذیرفت (کد ' + status + '). دوباره امتحان کنید.');
                }
                try {
                    await this.file.slice(0, 1).arrayBuffer();
                } catch {
                    throw new Error('فایل ویدئو روی کامپیوتر شما جابه‌جا یا عوض شده است. دوباره انتخابش کنید.');
                }
                if (Date.now() - moved > UPLOAD_GIVE_UP) {
                    throw new Error('اتصال به سرور ویدئو برقرار نشد. اینترنت را بررسی کنید و دوباره «افزودن قسمت» را بزنید؛ آپلود از همان‌جا ادامه پیدا می‌کند.');
                }
                this.onState('waiting');
                await this.pause(wait);
                wait = Math.min(wait * 2, 15000);
                offset = -1;
            }
            return this.stopped ? null : this.permit;
        } finally {
            clearInterval(keepAlive);
            window.removeEventListener('online', online);
        }
    }

    /** Cancelled by the publisher: what has arrived is removed too. */
    abort() {
        this.stopped = true;
        this.xhr?.abort();
        this.wake?.();
        savedUploads.remove(this.key);
        if (this.permit) {
            fetch(this.permit.url, { method: 'DELETE', headers: { 'X-Upload-Permit': this.permit.permit }, keepalive: true }).catch(() => {});
        }
    }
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
        const file = form.elements.video.files[0];
        const total = file.size;
        cancel.textContent = 'لغو آپلود';
        status.textContent = 'در حال آپلود ویدئو…';
        const showSent = (bytes) => {
            const value = total ? Math.min(100, Math.floor(bytes / total * 100)) : 0;
            progress.value = value;
            percent.textContent = formatPercent.format(value / 100);
            sizeLabel.textContent = megabytes(Math.min(total, bytes)) + ' از ' + megabytes(total) + ' مگابایت';
        };
        const showComplete = () => {
            progress.removeAttribute('value');
            percent.textContent = formatPercent.format(1);
            status.textContent = 'ویدئو کامل ارسال شد؛ در حال آماده‌سازی روی سرور…';
        };
        showSent(0);
        if (!('directUpload' in form.dataset)) {
            submitLesson(new FormData(form), { total, showSent, showComplete });
            return;
        }
        const upload = new DirectUpload(file, form.elements.chapter.value, form.elements.csrf.value, {
            onProgress: (bytes) => { if (request === upload) showSent(bytes); },
            onState: (state) => {
                if (request !== upload) return;
                status.textContent = state === 'waiting' ? 'اتصال قطع شد؛ به‌محض وصل شدن از همین‌جا ادامه می‌دهیم…' : 'در حال آپلود ویدئو…';
            },
        });
        request = upload;
        upload.run().then((permit) => {
            if (request !== upload || !permit) return;
            showComplete();
            const data = new FormData(form);
            data.delete('video');
            data.append('uploaded_asset', permit.asset);
            data.append('uploaded_permit', permit.permit);
            submitLesson(data, { uploadKey: upload.key });
        }).catch((error) => {
            if (request === upload) reset(error.message);
        });
    });

    // Sends the lesson form itself. The video is inside it only when direct upload is off.
    const submitLesson = (data, { total = 0, showSent, showComplete, uploadKey = '' }) => {
        const xhr = new XMLHttpRequest();
        request = xhr;
        if (!uploadKey) {
            xhr.upload.addEventListener('progress', (progressEvent) => {
                if (request === xhr) showSent(progressEvent.lengthComputable ? progressEvent.loaded / progressEvent.total * total : 0);
            });
            xhr.upload.addEventListener('load', () => { if (request === xhr) showComplete(); });
        }
        xhr.addEventListener('load', () => {
            if (request !== xhr) return;
            if (xhr.status >= 400) {
                reset(xhr.status === 413 || xhr.status === 404
                    ? 'حجم این فایل از سقف مجاز سرور بیشتر است. اول آن را با Videro Optimizer کم کنید.'
                    : 'سرور در ثبت ویدئو خطا داد (کد ' + xhr.status + '). دوباره امتحان کنید.');
                return;
            }
            // Saved: open the page the server names, as a normal form post would. (Writing the answer into this
            // page instead ran this script a second time, which failed and left every button dead until a reload.)
            let next = '';
            try { next = JSON.parse(xhr.responseText).next || ''; } catch { /* an HTML page: the form's error */ }
            if (next) {
                request = null;
                if (uploadKey) savedUploads.remove(uploadKey);
                const target = new URL(next, location.href);
                if (target.pathname + target.search === location.pathname + location.search) {
                    location.hash = target.hash;
                    location.reload();
                } else {
                    location.assign(target);
                }
                return;
            }
            const page = new DOMParser().parseFromString(xhr.responseText, 'text/html');
            reset(page.querySelector('.notice.error')?.textContent.trim() || 'ثبت ویدئو کامل نشد. صفحه را دوباره باز کنید و ببینید قسمت ساخته شده است یا نه.');
        });
        xhr.addEventListener('error', () => {
            if (request !== xhr) return;
            reset(uploadKey ? 'ویدئو کامل رسیده ولی ثبت قسمت انجام نشد. دوباره «افزودن قسمت» را بزنید؛ ویدئو از اول آپلود نمی‌شود.'
                : 'اتصال در حین آپلود قطع شد. اینترنت را بررسی کنید و دوباره «افزودن قسمت» را بزنید.');
        });
        xhr.open('POST', location.href.split('#')[0]);
        xhr.setRequestHeader('X-Videro-Upload', '1');
        xhr.send(data);
    };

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

// Days are sent as Gregorian dates and shown in the Persian calendar.
function showDays(root) {
    for (const time of root.querySelectorAll('[data-fa-day]')) {
        time.textContent = new Intl.DateTimeFormat('fa-IR', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(time.dateTime));
    }
}

// Pictures of a ticket message: small previews before sending, and a clear word when there are too many or one is too big.
const setUpMessageForm = (form) => {
    const field = form.querySelector('[data-ticket-images]');
    const input = field.querySelector('input');
    const note = field.querySelector('[data-ticket-images-note]');
    const list = field.querySelector('[data-ticket-images-list]');
    const text = form.querySelector('[data-or-image]');
    const hint = note.textContent;
    const number = new Intl.NumberFormat('fa-IR', { useGrouping: false });
    const message = form.querySelector('[data-count]');
    const count = form.querySelector('[data-count-note]');
    const countMessage = () => {
        count.textContent = number.format(message.value.length) + ' از ' + number.format(message.maxLength) + ' حرف';
        count.classList.toggle('full', message.value.length >= message.maxLength);
    };
    message.addEventListener('input', countMessage);
    countMessage();
    input.addEventListener('change', () => {
        const files = Array.from(input.files);
        const max = Number(field.dataset.max);
        const bytes = Number(field.dataset.maxBytes);
        const problem = files.length > max ? 'حداکثر ' + number.format(max) + ' عکس انتخاب کنید.'
            : files.some((file) => file.size > bytes) ? 'حجم هر عکس باید کمتر از ' + number.format(bytes / 1048576) + ' مگابایت باشد.' : '';
        for (const image of list.querySelectorAll('img')) URL.revokeObjectURL(image.src);
        list.replaceChildren();
        if (problem) input.value = '';
        note.textContent = problem || (files.length ? number.format(files.length) + ' عکس انتخاب شد.' : hint);
        note.classList.toggle('danger-text', problem !== '');
        if (text) text.required = !input.files.length;
        for (const file of input.files) {
            const image = document.createElement('img');
            image.src = URL.createObjectURL(file);
            image.alt = file.name;
            list.append(image);
        }
    });
    form.addEventListener('submit', () => {
        if (!input.files.length) return;
        note.textContent = 'در حال فرستادن عکس…';
        setTimeout(() => { for (const button of form.querySelectorAll('button')) button.disabled = true; });
    });
    // Back from the next page: the browser may show this one as it was left.
    window.addEventListener('pageshow', () => { for (const button of form.querySelectorAll('button')) button.disabled = false; countMessage(); });
};
for (const form of document.querySelectorAll('[data-ticket-form]')) setUpMessageForm(form);

// «ارسال پیام به مدرس»: the conversation opens in a window over the player, so the video is not interrupted. The window holds
// the main part of the page the button links to; if anything goes wrong, that page itself opens.
{
    const opener = document.querySelector('[data-chat-open]');
    const dialog = document.createElement('dialog');
    dialog.className = 'modal wide chat-modal';
    dialog.setAttribute('aria-label', 'پیام به مدرس');
    const send = async (event) => {
        event.preventDefault();
        const form = event.target;
        if (form.dataset.busy) return;
        form.dataset.busy = '1';
        const body = new FormData(form);
        for (const button of form.querySelectorAll('button')) button.disabled = true;
        try {
            show(await fetch(form.getAttribute('action'), { method: 'POST', body, credentials: 'same-origin' }).then(read));
        } catch {
            delete form.dataset.busy;
            // After the pictures' own handler, which turns the button off a moment later.
            setTimeout(() => { for (const button of form.querySelectorAll('button')) button.disabled = false; });
            const note = form.querySelector('[data-chat-problem]') ?? form.appendChild(document.createElement('p'));
            note.dataset.chatProblem = '';
            note.className = 'notice error';
            note.setAttribute('role', 'alert');
            note.textContent = 'پیام فرستاده نشد. اینترنت را بررسی کنید و دوباره بزنید.';
            note.scrollIntoView({ block: 'nearest' });
            form.querySelector('[type=file]').dispatchEvent(new Event('change')); // «در حال فرستادن عکس» back to the number of pictures
        }
    };
    const read = async (response) => {
        const box = response.ok && new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-chat-box]');
        if (!box) throw new Error('no conversation');
        return box;
    };
    const show = (box) => {
        dialog.replaceChildren(document.adoptNode(box));
        showDays(box);
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'icon-button';
        close.dataset.dialogClose = '';
        close.setAttribute('aria-label', 'بستن');
        close.textContent = '✕';
        box.firstElementChild.classList.add('chat-head');
        box.firstElementChild.append(close);
        const form = box.querySelector('[data-ticket-form]');
        if (form) {
            setUpMessageForm(form);
            form.addEventListener('submit', send);
        }
        if (!dialog.isConnected) document.body.append(dialog);
        if (!dialog.open) dialog.showModal();
        dialog.scrollTop = dialog.scrollHeight; // the newest message and the text box
        form?.elements.message.focus({ preventScroll: true });
    };
    opener?.addEventListener('click', async (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || !dialog.showModal) return;
        event.preventDefault();
        if (opener.getAttribute('aria-busy') || dialog.open) return;
        const form = dialog.querySelector('form');
        if (form && (form.dataset.busy || form.elements.message.value.trim() || form.querySelector('[type=file]').files.length)) {
            dialog.showModal(); // closed in the middle of writing: the text is still there
            return;
        }
        opener.setAttribute('aria-busy', 'true');
        try {
            show(await fetch(opener.href, { credentials: 'same-origin' }).then(read));
            opener.querySelector('.answer-tag')?.remove();
            const course = document.querySelector('.watch-course[data-course="' + new URL(opener.href).searchParams.get('course') + '"]');
            if (course && !course.querySelector('.watch-item .answer-tag')) course.querySelector(':scope > summary .answer-tag')?.remove();
        } catch {
            location.href = opener.href;
        } finally {
            opener.removeAttribute('aria-busy');
        }
    });
}

for (const button of document.querySelectorAll('[data-copy-text]')) {
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copyText);
            const original = button.innerHTML;
            button.textContent = '✓';
            setTimeout(() => { button.innerHTML = original; }, 1600);
        } catch { /* the number itself is on the page and can be selected */ }
    });
}

for (const button of document.querySelectorAll('[data-copy]')) {
    button.addEventListener('click', async () => {
        const key = document.getElementById(button.dataset.copy);
        const status = button.closest('section')?.querySelector('#copy-status');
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

for (const button of document.querySelectorAll('[data-copy-code]')) {
    button.addEventListener('click', async () => {
        const code = button.closest('.code-box').querySelector('code');
        const label = button.querySelector('span');
        try {
            await navigator.clipboard.writeText(code.textContent);
            label.textContent = 'کپی شد';
        } catch {
            window.getSelection().selectAllChildren(code);
            label.textContent = 'Ctrl+C بزنید';
        }
        setTimeout(() => { label.textContent = 'کپی'; }, 1600);
    });
}

const hlsStateLabels = {
    processing: 'ویدئو در سرور در حال آماده‌سازی است…',
    failed: 'آماده‌سازی ویدئو ناموفق بود. ویدئو را با Videro Optimizer خروجی بگیرید و دوباره آپلود کنید.',
    ready: 'آمادهٔ پخش'
};

// A long course list scrolls inside its card: start it at the lesson being watched.
for (const list of document.querySelectorAll('[data-playlist-scroll]')) {
    const current = list.querySelector('[aria-current]');
    if (current && list.scrollHeight > list.clientHeight) {
        const top = current.getBoundingClientRect().top - list.getBoundingClientRect().top + list.scrollTop;
        list.scrollTop = Math.max(0, top - list.clientHeight / 3);
    }
}

// Adding a course to existing licenses: show how many licenses the chosen group holds before it's sent.
for (const form of document.querySelectorAll('[data-course-grant]')) {
    const preview = form.querySelector('[data-grant-preview]');
    const submit = form.querySelector('[data-grant-submit]');
    let count = 0;
    let timer = 0;
    let request = 0;
    const refresh = async () => {
        const scope = form.querySelector('[name="scope"]:checked').value;
        for (const part of form.querySelectorAll('[data-grant-for]')) part.hidden = part.dataset.grantFor !== scope;
        for (const part of form.querySelectorAll('[data-grant-part]')) part.hidden = !form.querySelector('[data-grant-toggle="' + part.dataset.grantPart + '"]').checked;
        const ticket = ++request;
        submit.disabled = true;
        preview.classList.remove('error');
        preview.textContent = 'در حال شمارش لایسنس‌ها…';
        const data = new FormData(form);
        data.set('action', 'course_grant_preview');
        try {
            const response = await fetch(window.location.href, { method: 'POST', body: data });
            const result = await response.json().catch(() => ({}));
            if (ticket !== request) return;
            if (!response.ok || result.error || typeof result.add !== 'number') throw new Error(result.error || '');
            count = result.add;
            preview.textContent = (count ? 'این دوره به ' + count.toLocaleString('fa-IR') + ' لایسنس اضافه می‌شود.'
                : 'لایسنسی برای افزودن پیدا نشد.') + (result.already ? ' ' + result.already.toLocaleString('fa-IR') +
                ' لایسنس از قبل این دوره را دارند و دست نمی‌خورند.' : '') + (result.cost ? ' هزینه: ' + result.cost + ' از کیف پول.' : '');
            submit.disabled = count === 0;
        } catch (error) {
            if (ticket !== request) return;
            preview.classList.add('error');
            preview.textContent = error.message || 'شمارش لایسنس‌ها ممکن نشد. دوباره تلاش کنید.';
        }
    };
    const later = () => { clearTimeout(timer); timer = setTimeout(refresh, 300); };
    form.addEventListener('change', later);
    form.addEventListener('input', later);
    const dialog = form.closest('dialog');
    for (const opener of document.querySelectorAll('[data-dialog-open="' + dialog.id.replace(/-dialog$/, '') + '"]')) opener.addEventListener('click', refresh);
    form.addEventListener('submit', event => {
        const full = form.querySelector('[name="access"]:checked').value === 'full';
        if (!window.confirm('این دوره ' + (full ? 'با دسترسی کامل ' : 'به‌صورت قفل ') + 'به ' + count.toLocaleString('fa-IR') + ' لایسنس اضافه شود؟')) event.preventDefault();
        else submit.disabled = true;
    });
}

// Questions under a lesson: sent in the background so the video keeps playing; opening the list marks the viewer's new answers as seen.
for (const panel of document.querySelectorAll('[data-questions]')) {
    const form = panel.querySelector('[data-question-form]');
    const status = panel.querySelector('[data-question-status]');
    const button = form.querySelector('button');
    const seen = () => {
        if (!panel.open || !('new' in panel.dataset)) return;
        delete panel.dataset.new;
        const body = new FormData();
        body.append('csrf', form.elements.csrf.value);
        body.append('action', 'question_seen');
        body.append('id', panel.dataset.questions);
        fetch('?page=watch', { method: 'POST', body, credentials: 'same-origin', keepalive: true }).then((response) => {
            if (!response.ok) return;
            panel.querySelector('summary .answer-tag')?.remove();
            const item = document.querySelector('.watch-item[aria-current]');
            const chapter = item?.closest('.watch-chapter');
            const course = item?.closest('.watch-course');
            item?.querySelector('.answer-tag')?.remove();
            // The chapter and course keep their tag while another lesson inside still has a new answer.
            if (chapter && !chapter.querySelector('.watch-item .answer-tag')) chapter.querySelector(':scope > summary .answer-tag')?.remove();
            if (course && !course.querySelector('.watch-item .answer-tag')) course.querySelector(':scope > summary .answer-tag')?.remove();
        }).catch(() => {});
    };
    panel.addEventListener('toggle', seen);
    seen();
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (button.disabled) return;
        button.disabled = true;
        status.className = '';
        status.textContent = 'در حال فرستادن…';
        try {
            const response = await fetch('?page=watch', { method: 'POST', body: new FormData(form), headers: { 'X-Videro-Question': '1' } });
            const result = await response.json();
            if (result.error) {
                status.className = 'danger-text';
                status.textContent = result.error;
            } else {
                panel.querySelector('[data-question-list]').innerHTML = result.list;
                form.elements.question.value = '';
                status.textContent = 'سؤالتان ثبت شد. جواب مدرس همین‌جا نمایش داده می‌شود.';
            }
        } catch {
            status.className = 'danger-text';
            status.textContent = 'سؤال فرستاده نشد. اینترنت را بررسی کنید و دوباره بزنید، یا صفحه را تازه کنید.';
        } finally {
            button.disabled = false;
        }
    });
}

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
            const scroll = current.querySelector('[data-playlist-scroll]')?.scrollTop ?? 0;
            current.replaceWith(fresh);
            const list = fresh.querySelector('[data-playlist-scroll]');
            if (list) list.scrollTop = scroll;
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
        if (lesson && !lesson.open) return;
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
    lesson?.addEventListener('toggle', refresh);
    if (!lesson || lesson.open) refresh();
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
        group.querySelector('[data-grant-locked]').hidden = mode !== 'locked';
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
        const locked = [];
        let open = 0;
        for (const group of licenseForm.querySelectorAll("[data-grant]")) {
            const mode = modeOf(group);
            const title = escapeHtml(group.dataset.title);
            if (mode === "full") items.push(`<div class="summary-item full"><span>✓</span><span><b>${title}</b><small>دسترسی کامل</small></span></div>`);
            if (mode === "full") open++;
            if (mode === "locked") locked.push(title);
            if (mode === "selected") {
                const chapters = group.querySelectorAll("[data-grant-chapter-all]:checked").length;
                const lessons = [...group.querySelectorAll("[data-grant-chapter]")]
                    .filter((chapter) => !chapter.querySelector("[data-grant-chapter-all]").checked)
                    .reduce((sum, chapter) => sum + chapter.querySelectorAll("[data-grant-play]:checked").length, 0);
                if (chapters || lessons) open++;
                const bits = [];
                if (chapters) bits.push(`${chapters.toLocaleString("fa-IR")} فصل کامل`);
                if (lessons) bits.push(`${lessons.toLocaleString("fa-IR")} قسمت`);
                items.push(`<div class="summary-item"><span>◐</span><span><b>${title}</b><small>${bits.length ? bits.join(" + ") : "هنوز چیزی انتخاب نشده"}</small></span></div>`);
            }
        }
        summary.innerHTML = (items.length ? items.join("") : "<div class=\"summary-item\">هنوز دوره‌ای برای خریدار باز نشده است.</div>") + (locked.length ?
            `<div class="summary-item locked"><span>${licenseForm.querySelector('[data-grant-locked] .icon').outerHTML}</span><span><b>فقط نمایش · رایگان</b><small>${locked.join('، ')}</small></span></div>` : '');
        const first = licenseForm.querySelector('[data-grant-mode] input');
        if (first && licenseForm.elements.id.value === '0') first.setCustomValidity(open ? '' : 'حداقل یک دوره را برای خریدار باز کنید.');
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

// Text of this page that ends up beside a watermark text, pasted by accident (seen in Chrome and on iPhones):
// three words in a row from the form's own labels and hints, or one of its labels glued to the next.
const MARK_PAGE_WORDS = ['وزن قلم', 'رنگ دورخط', 'حذف این متن', 'جای نمایش روی ویدئو', 'تنظیمات واترمارک'];
const MARK_WORD = /[^\s،,.؛;:!?«»()"'٪%\-–—]+/g;
let markPageText = null;
function markPageCopy() {
    if (markPageText === null) {
        const parts = [];
        const form = document.querySelector('[data-license-form]') ?? document.body;
        // Course, chapter and lesson names may well be part of a real watermark: only the form's own wording counts.
        const named = node => node.closest('.license-aside') ||
            (node.closest('section')?.querySelector('[name^="courses["]') && !node.matches('h2, .form-section > p'));
        for (const node of form.querySelectorAll('h2, p, small, legend, summary, .field-label, .notice, .position-grid span')) {
            if (!named(node)) parts.push(node.textContent);
        }
        for (const label of form.querySelectorAll('label')) {
            if (named(label)) continue;
            for (const child of label.childNodes) if (child.nodeType === Node.TEXT_NODE) parts.push(child.textContent);
        }
        markPageText = ' ' + parts.map(part => (part.match(MARK_WORD) ?? []).join(' ')).join(' ') + ' ';
    }
    return markPageText;
}
/** Where text of this page starts inside a watermark text (a character index), or -1. */
function markPageStart(value) {
    let start = -1;
    for (const word of MARK_PAGE_WORDS) {
        const at = value.indexOf(word);
        if (at >= 0 && (start < 0 || at < start)) start = at;
    }
    const words = [...value.matchAll(MARK_WORD)];
    const page = markPageCopy();
    for (let i = 0; i + 3 <= words.length; i++) {
        if (page.includes(' ' + words.slice(i, i + 3).map(word => word[0]).join(' ') + ' ')) {
            if (start < 0 || words[i].index < start) start = words[i].index;
            break;
        }
    }
    return start;
}
/** Page text that ended up beside a watermark is dropped on the spot: the buyer's own text stays, nothing to clean by hand. */
function cleanMarkText(field) {
    const value = field.value;
    const start = markPageStart(value);
    if (start < 0) return;
    let kept = value.slice(0, start).replace(/[\s،,.؛;:\-–—]+$/u, '').trim();
    if (!kept) {
        // The page text came first: keep the words that are not part of it.
        const page = markPageCopy();
        const words = [...value.matchAll(MARK_WORD)].map(word => word[0]);
        const drop = new Set();
        for (let i = 0; i + 3 <= words.length; i++) {
            if (page.includes(' ' + words.slice(i, i + 3).join(' ') + ' ')) for (let j = i; j < i + 3; j++) drop.add(j);
        }
        kept = words.filter((word, index) => !drop.has(index) && !MARK_PAGE_WORDS.some(label => word.includes(label.split(' ')[0]))).join(' ');
    }
    field.value = kept;
}
function checkMarkText(field) {
    cleanMarkText(field);
    // A watermark of one or two letters can't name a buyer; the browser's own minlength only checks typed text.
    const letters = field.value.match(/\S/gu)?.length ?? 0;
    field.setCustomValidity(!letters && field.required ? 'متن واترمارک را بنویسید؛ دست‌کم ۳ حرف، مثلاً نام و شمارهٔ خریدار.'
        : letters && letters < 3 ? 'متن واترمارک باید دست‌کم ۳ حرف باشد.' : '');
}
for (const editor of document.querySelectorAll('[data-mark-editor]')) {
    const rows = editor.querySelector('[data-mark-rows]');
    const add = editor.querySelector('[data-mark-add]');
    const template = editor.querySelector('[data-mark-template]');
    // The first text sits above the settings; the rows here are the extra texts, so five in all means four here.
    let next = rows.children.length + 1;
    const sync = () => { add.disabled = rows.children.length >= 4; };
    add.addEventListener('click', () => {
        if (rows.children.length >= 4) return;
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
    // A paste puts in exactly what was copied, on one line (a phone can bring along more than the number).
    editor.addEventListener('paste', event => {
        const field = event.target;
        const text = event.clipboardData?.getData('text/plain');
        if (!field.matches?.('[data-mark-text]') || typeof text !== 'string') return;
        event.preventDefault();
        field.setRangeText(text.replace(/\s+/g, ' ').trim(), field.selectionStart, field.selectionEnd, 'end');
        if (field.maxLength > 0 && field.value.length > field.maxLength) field.value = field.value.slice(0, field.maxLength);
        field.dispatchEvent(new Event('input', {bubbles: true}));
    });
    // Page text that slips in some other way is dropped as you type.
    editor.addEventListener('input', event => {
        if (event.target.matches('[data-mark-text]')) checkMarkText(event.target);
    });
    for (const text of editor.querySelectorAll('[data-mark-text]')) checkMarkText(text);
    sync();
}

// The browser's own canvas and video functions, kept before anything else on the page can replace them.
const nativePaint = (() => {
    const context = CanvasRenderingContext2D.prototype;
    const setter = name => Object.getOwnPropertyDescriptor(context, name).set;
    const call = name => context[name];
    return {
        draw: call('drawImage'), fill: call('fillText'), stroke: call('strokeText'), measure: call('measureText'),
        save: call('save'), restore: call('restore'), frame: requestAnimationFrame.bind(window),
        set: Object.fromEntries(['font', 'fillStyle', 'strokeStyle', 'globalAlpha', 'lineWidth', 'lineJoin', 'textAlign',
            'textBaseline', 'direction', 'shadowColor', 'shadowBlur', 'shadowOffsetY'].map(name => [name, setter(name)])),
    };
})();
// Nothing on the page may hand the raw picture to a recorder or a floating window.
for (const [owner, name] of [[HTMLMediaElement.prototype, 'captureStream'], [HTMLMediaElement.prototype, 'mozCaptureStream'],
    [HTMLVideoElement.prototype, 'requestPictureInPicture']]) {
    try { delete owner[name]; } catch { /* not in this browser */ }
}

/**
 * Plays a lesson through a canvas with the watermark drawn into the picture itself, as the Windows and Android
 * players do: there is no watermark element on the page to delete, hide or restyle. The <video> underneath only
 * decodes and stays invisible. Anything that hides the canvas, brings the bare video forward or opens it in a
 * picture-in-picture window stops the lesson until the page is loaded again; something laid over the picture from
 * outside the player (a browser extension's button, say) only pauses it until it's gone. A determined developer can
 * still get around page scripts; this makes it far more than a couple of clicks.
 */
// The watermark changes colour as it moves, starting from the publisher's colour (the same in every player).
const MARK_COLORS = ['#ffffff', '#ffe14d', '#5cf2ff', '#ff8fb1', '#9dff8a'];

// Players that fill the page because the browser has no real fullscreen for them (see fill() in the player below).
const filledPlayers = new WeakSet();

function paintedVideo({ frame, video, texts, appearance, interval, stop }) {
    const positions = appearance?.positions?.length ? appearance.positions : ['top-right', 'top-center', 'top-left',
        'middle-right', 'middle-center', 'middle-left', 'bottom-right', 'bottom-center', 'bottom-left'];
    const margin = Math.max(0, Number(appearance?.margin ?? 12));
    let start = Math.floor(Math.random() * positions.length);
    let replay = false;
    const canvas = document.createElement('canvas');
    canvas.className = 'video-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    canvas.hidden = true;
    video.after(canvas);
    frame.classList.add('painted');
    const context = canvas.getContext('2d', { alpha: false });
    const set = (name, value) => nativePaint.set[name].call(context, value);
    let mark = null; // where the watermark was painted, inside the canvas
    // Its place on the page right now: the player may have moved or changed size (fullscreen, scrolling) since it was painted.
    const markPlace = () => {
        if (mark && (mark.wide !== canvas.clientWidth || mark.high !== canvas.clientHeight)) paint();
        if (!mark) return null;
        const { area, wide, high } = mark;
        const box = canvas.getBoundingClientRect();
        return Math.abs(box.width - wide) > 2
            ? { left: box.left + high - area.bottom, right: box.left + high - area.top, top: box.top + area.left, bottom: box.top + area.right }
            : { left: box.left + area.left, right: box.left + area.right, top: box.top + area.top, bottom: box.top + area.bottom };
    };
    let shown = false;

    const wrap = (text, width) => {
        const rows = [];
        let row = '';
        for (const word of text.split(/\s+/)) {
            const next = row ? row + ' ' + word : word;
            if (row && nativePaint.measure.call(context, next).width > width) { rows.push(row); row = word; } else row = next;
        }
        return row ? [...rows, row] : rows;
    };
    const paint = () => {
        const width = video.videoWidth;
        const height = video.videoHeight;
        if (!width || !height || video.readyState < 2) return;
        if (canvas.width !== width) canvas.width = width;
        if (canvas.height !== height) canvas.height = height;
        nativePaint.draw.call(context, video, 0, 0, width, height);
        if (!shown) { shown = true; canvas.hidden = false; }
        mark = null;
        const wide = canvas.clientWidth; // the canvas's own size: a phone held upright shows the filled player turned by 90°
        const high = canvas.clientHeight;
        const scale = Math.min(wide / width, high / height); // page pixels per video pixel
        if (!scale || !texts.length) return;
        const step = Math.floor(video.currentTime / interval);
        const index = step % texts.length;
        const style = appearance?.styles?.[index] ?? {};
        // Same look as the Android and Windows players: outlined text sized to the video's height, never faint,
        // changing colour each time it moves so it stands out on any picture.
        const opacity = Math.max(50, Math.min(100, Number(style.opacity ?? 80))) / 100;
        const size = Math.min(72, Math.max(12, Number(style.size ?? 18)));
        const font = Math.min(size * 1.5, Math.max(14, size * height * scale / 600)) / scale;
        const own = /^#[0-9a-f]{6}$/i.test(style.color ?? '') ? style.color.toLowerCase() : '#ffffff';
        const colors = [own, ...MARK_COLORS.filter(color => color !== own)];
        const color = colors[step % colors.length];
        const stroke = Math.min(6, Math.max(1, Number(style.stroke ?? 1)));
        const text = texts[index];
        const position = positions[(start + step) % positions.length];
        nativePaint.save.call(context);
        set('font', (Number(style.weight) || 600) + ' ' + font + 'px Vazirmatn, Tahoma, sans-serif');
        set('direction', /[\u0600-\u06ff]/.test(text) ? 'rtl' : 'ltr');
        const rows = wrap(text, width * 0.75);
        const line = font * 1.4;
        const edge = Math.min(margin / scale, width / 4, height / 4);
        const bottom = Math.min(Math.max(60, margin) / scale, height / 3);
        const left = position.endsWith('-left');
        const right = position.endsWith('-right');
        const x = left ? edge : right ? width - edge : width / 2;
        const total = rows.length * line;
        const y = position.startsWith('top-') ? edge : position.startsWith('middle-') ? (height - total) / 2 : height - bottom - total;
        set('textAlign', left ? 'left' : right ? 'right' : 'center');
        set('textBaseline', 'middle');
        set('globalAlpha', opacity);
        set('shadowColor', 'rgba(0, 0, 0, .45)');
        set('shadowBlur', 2 / scale);
        set('shadowOffsetY', 1 / scale);
        let widest = 0;
        rows.forEach((row, i) => {
            const middle = y + i * line + line / 2;
            widest = Math.max(widest, nativePaint.measure.call(context, row).width);
            set('lineWidth', stroke * 2 / scale);
            set('lineJoin', 'round');
            set('strokeStyle', /^#[0-9a-f]{6}$/i.test(style.stroke_color ?? '') ? style.stroke_color : '#000000');
            nativePaint.stroke.call(context, row, x, middle);
            set('fillStyle', color);
            nativePaint.fill.call(context, row, x, middle);
        });
        nativePaint.restore.call(context);
        // Where the watermark sits on the page, for the guard below.
        const from = left ? x : right ? x - widest : x - widest / 2;
        const area = { left: (wide - width * scale) / 2 + from * scale, top: (high - height * scale) / 2 + y * scale };
        area.right = area.left + widest * scale;
        area.bottom = area.top + total * scale;
        mark = { area, wide, high };
    };
    let lastTime = -1;
    const loop = () => {
        if (!video.paused && video.currentTime !== lastTime) { lastTime = video.currentTime; paint(); }
        nativePaint.frame(loop);
    };
    nativePaint.frame(loop);
    for (const event of ['loadeddata', 'seeked', 'pause', 'playing']) video.addEventListener(event, paint);
    new ResizeObserver(() => paint()).observe(canvas);
    document.fonts?.ready.then(paint);
    video.addEventListener('ended', () => { replay = true; });
    video.addEventListener('playing', () => {
        if (replay && positions.length > 1) start = (start + 1 + Math.floor(Math.random() * (positions.length - 1))) % positions.length;
        replay = false;
    });

    // The guard.
    let locked = false;
    let covered = false;
    const ancestors = [];
    for (let node = frame.parentElement; node; node = node.parentElement) ancestors.push(node);
    const children = [...frame.children];
    const parts = children.filter(child => child !== canvas && child !== video);
    const z = element => { const value = parseInt(getComputedStyle(element).zIndex, 10); return Number.isFinite(value) ? value : 0; };
    const near = (a, b) => Math.abs(a.left - b.left) < 2 && Math.abs(a.top - b.top) < 2 && Math.abs(a.width - b.width) < 2 && Math.abs(a.height - b.height) < 2;
    const overlaps = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
    const inside = (rect, area) => rect.left >= area.left - 1 && rect.right <= area.right + 1 && rect.top >= area.top - 1 && rect.bottom <= area.bottom + 1;
    // A ::before / ::after can only lie over the video when it is taken out of the flow.
    const pseudo = element => ['::before', '::after'].map(name => {
        const css = getComputedStyle(element, name);
        return css.content === 'none' || css.content === 'normal' || !/^(absolute|fixed)$/.test(css.position) ? 'none'
            : css.content + '|' + css.position + '|' + css.backgroundColor + '|' + css.backgroundImage;
    }).join('#');
    const cut = element => { const css = getComputedStyle(element); return css.clipPath + '|' + css.maskImage; };
    const baseline = new Map();
    const full = () => document.fullscreenElement === frame || filledPlayers.has(frame);
    const remember = () => {
        for (const element of document.querySelectorAll('*')) if (!baseline.has(element)) baseline.set(element, pseudo(element));
        for (const element of [frame, ...ancestors]) baseline.set('cut:' + ancestors.indexOf(element), cut(element));
    };
    if (document.readyState === 'complete') remember(); else addEventListener('load', remember, { once: true });

    // Tampering: the painted picture hidden, moved or cut, or the bare video shown.
    const tampered = () => {
        if (document.pictureInPictureElement) return 'pip';
        if (!canvas.isConnected || canvas.parentElement !== frame) return 'removed';
        if (canvas.hidden || canvas.getAttribute('style') || canvas.className !== 'video-canvas') return 'changed';
        if (children.some(child => child.parentElement !== frame)) return 'frame';
        const css = getComputedStyle(canvas);
        if (css.display === 'none' || css.visibility !== 'visible' || css.opacity !== '1' || css.filter !== 'none' ||
            css.transform !== 'none' || (css.scale && css.scale !== 'none') || (css.rotate && css.rotate !== 'none') ||
            css.clipPath !== 'none' || (css.maskImage && css.maskImage !== 'none') || css.mixBlendMode !== 'normal' ||
            css.position !== 'absolute' || css.contentVisibility === 'hidden') return 'style';
        if (!near(canvas.getBoundingClientRect(), frame.getBoundingClientRect())) return 'moved';
        const shown = getComputedStyle(video);
        if (shown.opacity !== '0' && shown.visibility === 'visible' && shown.display !== 'none') return 'video';
        const own = z(canvas);
        if (z(video) >= own) return 'layer';
        if (baseline.size) {
            for (const element of [frame, ...ancestors]) {
                if (full() && element !== frame) continue;
                if (baseline.get('cut:' + ancestors.indexOf(element)) !== cut(element)) return 'mask';
            }
        }
        return '';
    };
    // Something laid over the watermark: a new element in the player, one from elsewhere on the page, or a new
    // out-of-flow ::before / ::after (those boxes can't be measured).
    const visible = element => {
        const css = getComputedStyle(element);
        return css.visibility === 'visible' && css.opacity !== '0' && css.display !== 'contents';
    };
    const coveredBy = () => {
        const markBox = markPlace();
        if (!markBox) return '';
        const hits = element => { const rect = element.getBoundingClientRect(); return rect.width && rect.height && overlaps(rect, markBox) && visible(element); };
        for (const child of frame.children) if (!children.includes(child) && hits(child)) return 'cover-player';
        if (!baseline.size || full()) return '';
        for (const element of document.querySelectorAll('*')) {
            const known = baseline.get(element);
            const now = pseudo(element);
            if (known === undefined ? now !== 'none#none' : known !== now) return 'cover-layer';
            if (frame.contains(element) || ancestors.includes(element) || !hits(element)) continue;
            // The sticky page header may slide over the top of the video while the page scrolls.
            const header = element.closest('.player-top, .mobile-bar');
            if (header) {
                const bar = header.getBoundingClientRect();
                if (getComputedStyle(header).position === 'sticky' && bar.top <= 1 && bar.height <= 140 && inside(element.getBoundingClientRect(), bar)) continue;
            }
            return 'cover-page';
        }
        return '';
    };
    const lock = reason => {
        locked = true;
        video.pause();
        frame.classList.add('watermark-locked');
        stop('پخش این ویدئو دستکاری شده است. برای ادامهٔ تماشا صفحه را دوباره باز کنید. (کد: ' + reason + ')');
        console.warn('Videro watermark:', reason);
    };
    let tick = 0;
    const check = () => {
        if (locked) { if (!video.paused) video.pause(); return; }
        if (covered && video.paused && !coveredBy()) { // gone while paused: the message goes too
            covered = false;
            stop('');
        }
        if (video.paused || video.ended || !shown) return;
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
    setInterval(check, 250);
    video.addEventListener('timeupdate', check);
    video.addEventListener('enterpictureinpicture', () => lock('pip'));
    video.addEventListener('play', () => {
        if (locked) video.pause();
        else if (covered && coveredBy()) video.pause();
    });
    new MutationObserver(() => { if (!locked) check(); }).observe(frame, { subtree: true, childList: true, attributes: true });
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
    // The watermark's settings arrive in the page once; the element goes and the text is drawn into the picture.
    const watermark = frame.querySelector('[data-video-watermark]');
    const texts = watermark ? JSON.parse(watermark.dataset.texts) : [];
    const appearance = watermark ? JSON.parse(watermark.dataset.appearance) : null;
    const interval = Math.max(5, watermark ? Number(watermark.dataset.interval) || 15 : 15);
    watermark?.remove();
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
        fullscreen.disabled = false;
        updateTime();
    };
    const reset = () => {
        play.disabled = center.disabled = mute.disabled = rate.disabled = fullscreen.disabled = true;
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
        updateTime();
        updatePlay();
    });
    if (texts.length) paintedVideo({ frame, video, texts, appearance, interval, stop: setError });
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
    const isFull = () => document.fullscreenElement === frame || filledPlayers.has(frame);
    const labelFullscreen = () => fullscreen.setAttribute('aria-label', isFull() ? 'خروج از تمام‌صفحه' : 'تمام‌صفحه');
    // Safari on iPhone, and the browsers inside apps such as Telegram, have no fullscreen for a page element. Their own
    // video fullscreen would drop the watermark and these controls, so the player fills the page instead. A wide video is
    // turned while the phone is upright. As a popover it lies above everything else on the page, like real fullscreen.
    const fill = on => {
        if (on === filledPlayers.has(frame)) return;
        if (on) {
            filledPlayers.add(frame);
            frame.classList.toggle('turned', video.videoWidth >= video.videoHeight);
            frame.classList.add('filled');
            if (frame.showPopover) {
                frame.popover = 'manual';
                frame.showPopover();
            }
        } else {
            if (frame.hasAttribute('popover')) {
                frame.hidePopover();
                frame.removeAttribute('popover');
            }
            frame.classList.remove('filled', 'turned');
            filledPlayers.delete(frame);
        }
        document.documentElement.classList.toggle('player-filled', on);
        labelFullscreen();
    };
    fullscreen.addEventListener('click', async () => {
        if (filledPlayers.has(frame)) return fill(false);
        if (document.fullscreenElement === frame) return void document.exitFullscreen().catch(() => {});
        if (frame.requestFullscreen && document.fullscreenEnabled) {
            // Some in-app browsers never answer the request.
            const answer = new Promise(resolve => setTimeout(resolve, 1200));
            await Promise.race([frame.requestFullscreen().catch(() => {}), answer]);
        }
        if (document.fullscreenElement !== frame) fill(true);
        else if (video.videoWidth >= video.videoHeight) screen.orientation?.lock?.('landscape').catch(() => {}); // phones only; computers refuse
    });
    document.addEventListener('fullscreenchange', () => {
        if (document.fullscreenElement === frame) fill(false); // a late answer: the real one wins
        labelFullscreen();
    });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') fill(false); });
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
    const units = data.units ?? { licenses: 'لایسنس ساخته شد', activations: 'دستگاه فعال شد', plays: 'بازدید', seconds: 'ساعت تماشا' };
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
    render(card.querySelector('[data-trend-tab]').dataset.trendTab);
}

showDays(document);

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
// Wallet page: thousands separators in the amount, quick amounts, and the plan prices for the chosen length.
{
    const amount = document.querySelector('[data-wallet-charge] [data-wallet-amount]');
    const latin = (text) => text.replace(/[۰-۹]/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)).replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/\D/g, '');
    const show = (value, input = amount) => { input.value = value ? Number(value).toLocaleString('fa-IR') : ''; };
    for (const input of document.querySelectorAll('[data-wallet-amount]')) input.addEventListener('input', () => show(latin(input.value).slice(0, 9), input));
    for (const button of document.querySelectorAll('[data-wallet-quick]')) {
        button.addEventListener('click', () => { show(button.dataset.walletQuick); amount.focus(); });
    }
    const plans = document.querySelector('[data-plan-form]');
    const refresh = () => {
        const months = plans.elements.months.value;
        for (const input of plans.querySelectorAll('[data-prices]')) {
            const price = JSON.parse(input.dataset.prices)[months];
            const card = input.closest('label');
            card.querySelector('[data-plan-month]').textContent = price.month;
            card.querySelector('[data-plan-total]').textContent = price.total + ' برای کل مدت';
            if (input.checked) plans.dataset.confirm = 'پلن ' + Number(input.value).toLocaleString('fa-IR') + ' گیگابایت، ' + Number(months).toLocaleString('fa-IR') + ' ماهه: ' + price.total + ' از کیف پول پرداخت شود؟';
        }
    };
    if (plans) { plans.addEventListener('change', refresh); refresh(); }
    for (const input of document.querySelectorAll('[data-submit-on-change]')) input.addEventListener('change', () => input.form.requestSubmit());
}