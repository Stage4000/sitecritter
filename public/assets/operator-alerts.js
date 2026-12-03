(() => {
    const workspace = document.querySelector('[data-operator-alert]');
    if (!workspace) return;
    const forms = [...workspace.querySelectorAll('form[data-alert-decision]')];
    const snapshot = form => JSON.stringify([...form.elements]
        .filter(field => field.name && !['hidden','submit','button'].includes(field.type))
        .map(field => [field.name,field.type === 'checkbox' ? field.checked : field.value]));
    const original = new Map(forms.map(form => [form,snapshot(form)]));
    let submitting = false;
    workspace.addEventListener('input', () => { submitting = false; });
    workspace.addEventListener('change', () => { submitting = false; });
    workspace.addEventListener('submit', event => {
        if (!forms.includes(event.target) || event.defaultPrevented) return;
        submitting = true;
        queueMicrotask(() => { if (event.defaultPrevented) submitting = false; });
    });
    window.addEventListener('beforeunload', event => {
        const dirty = workspace.dataset.retainedDecision === 'true' || forms.some(form => snapshot(form) !== original.get(form));
        if (!submitting && dirty) { event.preventDefault(); event.returnValue = ''; }
    });
    window.addEventListener('pageshow', () => { submitting = false; });
})();
