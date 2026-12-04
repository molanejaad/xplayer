for (const form of document.querySelectorAll('.lesson-form')) {
    const type = form.elements.kind;
    const file = form.querySelector('[data-file]');
    const url = form.querySelector('[data-url]');
    const sync = () => {
        file.hidden = type.value !== 'upload';
        url.hidden = type.value === 'upload';
        file.querySelector('input').required = !file.hidden;
        url.querySelector('input').required = !url.hidden;
    };
    type.addEventListener('change', sync);
    sync();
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
