// Fetch only on request. Never render sender-controlled file bytes in the
// document or use a sender-provided filename for the download.
export function messageFiles(panel, request, notice) {
    const list = panel.querySelector('ul');
    const status = panel.querySelector('#file-status');
    const urls = new Set();

    function release(url) {
        if (urls.delete(url)) URL.revokeObjectURL(url);
    }

    function clear() {
        for (const url of urls) release(url);
        if (status) {
            notice(status);
            panel.append(status);
        }
        panel.open = false;
        list.replaceChildren();
    }

    function download(file, source, button) {
        if (!button.isConnected || button.hasAttribute('aria-disabled')) return;
        // Keep the one live status beside the active file, even with
        // enlarged text and a long attachment list.
        button.after(status);
        button.setAttribute('aria-disabled', 'true');
        request({...source, view: 'attachment', attachment: file.key}, status, data => {
            if (!button.isConnected || !panel.open) return;
            if (data.attachment !== file.key || data.validity !== source.validity || data.type !== file.type
                || typeof data.content !== 'string' || data.content.length > 349528) throw Error('Attachment changed');
            const decoded = atob(data.content);
            if (decoded.length !== file.size) throw Error('Attachment incomplete');
            const bytes = Uint8Array.from(decoded, char => char.charCodeAt(0));
            const url = URL.createObjectURL(new Blob([bytes], {type: 'application/octet-stream'}));
            urls.add(url);
            const link = document.createElement('a');
            link.download = 'attachment-' + (file.index + 1) + '.' + file.type;
            link.href = url;
            setTimeout(() => release(url), 30000);
            link.click();
            notice(status, 'Check your downloads for ' + link.download + '.');
        }).finally(() => {
            button.removeAttribute('aria-disabled');
            if (button.isConnected && panel.open && status.previousElementSibling === button) {
                status.scrollIntoView({block: 'nearest'});
            }
        });
    }

    function show(names, count, files, source) {
        clear();
        panel.hidden = !count;
        panel.querySelector('summary').textContent = 'Files (' + count + ')';
        names.forEach((name, index) => {
            const item = document.createElement('li');
            const label = document.createElement('bdi');
            label.textContent = name;
            item.append(label);
            const file = status && files?.find(option => option.index === index);
            if (file && ['txt', 'jpg', 'png'].includes(file.type) && /^[a-f0-9]{64}$/.test(file.key)
                && Number.isInteger(file.size) && file.size > 0 && file.size <= 262144) {
                const button = document.createElement('button');
                button.type = 'button';
                const size = file.size < 1024 ? file.size + ' B' : Math.ceil(file.size / 1024) + ' KiB';
                const format = file.type.toUpperCase();
                const meta = document.createElement('small');
                meta.textContent = format + ' · ' + size;
                label.append(meta);
                button.textContent = 'Download';
                button.setAttribute('aria-label', 'Download ' + format + ', file ' + (index + 1) + ' of ' + count + ', ' + name + ', ' + size);
                button.setAttribute('aria-describedby', 'file-help');
                button.addEventListener('click', () => download(file, source, button));
                item.append(button);
            } else if (status) {
                const help = document.createElement('small');
                help.textContent = 'Use mail app';
                item.append(help);
            }
            list.append(item);
        });
        if (count > names.length && status) notice(status, 'Showing the first ' + names.length + ' attachments.');
    }

    return {show, clear};
}
