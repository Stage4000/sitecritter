// The reader owns the session, request lifetime and row selection. Keep
// message bodies and credentials out of this control.
export function messageActions({request, cancel, expire, applied, refresh}) {
    const root = document.querySelector('#organize');
    if (!root) return null;
    const mark = root.querySelector('#mark-message');
    const star = root.querySelector('#star-message');
    const move = root.querySelector('#move-message');
    const reload = root.querySelector('#check-messages');
    const result = root.querySelector('.notice');
    const dialog = document.querySelector('#choose-destination');
    const choices = dialog.querySelector('select');
    const confirm = dialog.querySelector('.primary');
    const hint = dialog.querySelector('.notice');
    const buttons = root.querySelector('[role=group]');
    let current;

    function close() {
        if (dialog.open) {
            cancel();
            dialog.close();
        }
        choices.replaceChildren();
        confirm.querySelector('span').textContent = '';
        confirm.querySelector('span').hidden = true;
        dialog.querySelector('bdi').textContent = '';
        hint.textContent = '';
        confirm.disabled = choices.disabled = true;
    }

    function clear() {
        close();
        current = null;
        buttons.hidden = false;
        reload.hidden = true;
        result.textContent = '';
        result.removeAttribute('data-error');
    }

    function show(message, folder, validity) {
        clear();
        current = {uid: message.uid, folder: folder.key, validity};
        mark.dataset.action = message.unread ? 'read' : 'unread';
        mark.querySelector('span').textContent = message.unread ? 'Mark read' : 'Mark unread';
        star.dataset.action = message.starred ? 'unstar' : 'star';
        star.querySelector('span').textContent = message.starred ? 'Unstar' : 'Star';
    }

    const confirmations = {
        read: 'Marked as read.', unread: 'Marked as unread.', star: 'Star added.', unstar: 'Star removed.',
    };

    function change(button, target) {
        if (!current || expire()) return;
        const action = button.dataset.action;
        const params = {...current, action, context: root.dataset.context};
        if (target) params.destination = target.value;
        const feedback = target ? 'Moved to ' + target.textContent + '.' : confirmations[action];
        function uncertain() {
            buttons.hidden = true;
            reload.hidden = false;
            reload.focus();
        }
        request(params, result, data => {
            if (data.uid !== params.uid || data.validity !== params.validity || data.action !== action) {
                throw Error('Message change was not confirmed');
            }
            if (applied(data, feedback)) {
                result.textContent = feedback;
                button.focus({preventScroll: true});
            }
        }, uncertain);
    }

    mark.addEventListener('click', () => change(mark));
    star.addEventListener('click', () => change(star));
    reload.addEventListener('click', refresh);
    dialog.querySelector('[data-cancel]').addEventListener('click', close);
    dialog.addEventListener('cancel', close);
    choices.addEventListener('change', () => {
        const name = confirm.querySelector('span');
        confirm.disabled = choices.selectedIndex < 1;
        // Native selects can truncate names. Echo the entire destination on
        // the confirmation, including on narrow screens with enlarged text.
        name.hidden = confirm.disabled;
        name.textContent = name.hidden ? '' : ' to ' + choices.selectedOptions[0].textContent;
    });
    confirm.addEventListener('click', () => {
        if (choices.selectedIndex < 1 || !dialog.open || expire()) return;
        const target = choices.selectedOptions[0];
        close();
        change(move, target);
    });

    move.addEventListener('click', () => {
        if (!current || expire()) return;
        dialog.querySelector('bdi').textContent = document.querySelector('#message h2').textContent;
        dialog.showModal();
        choices.disabled = confirm.disabled = true;
        request({view: 'folders'}, hint, data => {
            if (!Array.isArray(data.folders)) throw Error('Missing mailbox directory');
            const folders = [{label: 'Inbox', key: ''}, ...data.folders]
                .filter(item => item.key !== current.folder);
            const first = new Option(folders.length ? 'Choose a folder' : 'No other folders', '', true, true);
            first.disabled = true;
            choices.replaceChildren(first, ...folders.map(item => new Option(item.label, item.key)));
            choices.disabled = !folders.length;
            if (data.partial) hint.textContent = 'Some folders are unavailable.';
            if (!folders.length) hint.textContent = 'No other available folders. You can cancel and keep reading.';
        });
    });
    return {clear, show};
}
