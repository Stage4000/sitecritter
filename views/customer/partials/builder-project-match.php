<script>
(() => {
    // Advisory only. Save still reopens the upload and checks its server-side receipt.
    const maxUpload = <?= (int) $maxUpload ?>;
    const hex = buffer => Array.from(new Uint8Array(buffer), byte => byte.toString(16).padStart(2, '0')).join('');
    for (const form of document.querySelectorAll('.project-check .project-upload')) {
        const input = form.elements.namedItem('project');
        const status = form.querySelector('.project-feedback');
        let selection = 0;
        const feedback = (message, error = '') => {
            input.setCustomValidity(error);
            if (error) input.setAttribute('aria-invalid', 'true');
            else input.removeAttribute('aria-invalid');
            status.textContent = message;
        };
        const verify = async () => {
            const current = ++selection;
            const file = input.files[0];
            if (!file) return feedback('');
            if (!file.size || file.size > maxUpload) {
                const reason = !file.size ? 'This file is empty. Choose your exported project.'
                    : 'This file is too large. Choose a project with up to 16 MiB of contents.';
                return feedback(reason, reason);
            }
            if (!form.dataset.projectMatch) {
                const size = file.size >= 1048576 ? (file.size / 1048576).toFixed(1) + ' MiB'
                    : Math.ceil(file.size / 1024) + ' KiB';
                return feedback(size + ' selected. Ready to check.');
            }
            const fallback = 'SiteCritter will compare the file when you save.';
            if (!window.crypto?.subtle || !file.arrayBuffer) return feedback(fallback);
            input.removeAttribute('aria-invalid');
            input.setCustomValidity('Wait for the file check to finish.');
            status.textContent = 'Comparing the selected file…';
            try {
                const digest = hex(await crypto.subtle.digest('SHA-256', await file.arrayBuffer()));
                const token = form.elements.namedItem('receipt').value;
                const bytes = new TextEncoder().encode(token + ':' + digest);
                const match = hex(await crypto.subtle.digest('SHA-256', bytes));
                if (selection !== current) return;
                if (match === form.dataset.projectMatch) {
                    feedback('File matches the checked project.');
                } else {
                    const reason = 'Different file. Select the exact project you checked or check another file below.';
                    feedback(reason, reason);
                }
            } catch {
                if (selection === current) feedback(fallback);
            }
        };
        input.addEventListener('change', verify);
        window.addEventListener('pageshow', verify);
    }
})();
</script>
