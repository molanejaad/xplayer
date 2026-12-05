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

for (const button of document.querySelectorAll('[data-copy]')) {
    button.addEventListener('click', async () => {
        const key = document.getElementById(button.dataset.copy);
        const status = document.getElementById('copy-status');
        key.select();
        try {
            await navigator.clipboard.writeText(key.value);
            status.textContent = 'کلید کپی شد.';
        } catch {
            status.textContent = 'کلید انتخاب شد. برای کپی Ctrl+C بزنید.';
        }
    });
}

for (const group of document.querySelectorAll('.grant')) {
    const course = group.querySelector('input[name^="courses["]');
    group.addEventListener('change', (event) => {
        if (event.target !== course && event.target.checked) {
            course.checked = true;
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
