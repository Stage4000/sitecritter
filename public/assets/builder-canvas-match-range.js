// Only mark a field represented once, in full. Builder inserts <br> before
// line breaks but leaves the newline in the following text node. Group just
// those lines, never neighbouring fields or unrelated pieces of a layout.
export function matchRange(block, match) {
    if (!match) return;
    const doc = block.ownerDocument;
    const walker = doc.createTreeWalker(block, NodeFilter.SHOW_TEXT);
    const text = match.text.trim();
    const multiline = text.includes('\n');
    let found;
    while (walker.nextNode()) {
        const node = walker.currentNode;
        const candidate = multiline ? node.parentElement : node;
        if (candidate === found || candidate.textContent.trim() !== text) continue;
        if (multiline && [...candidate.children].some(child => child.tagName !== 'BR')) continue;
        if (found) return;
        found = candidate;
    }
    if (!found) return;
    let start = match.start + found.textContent.indexOf(text) - match.text.indexOf(text);
    const length = match.end - match.start;
    if (start < 0) return;
    for (const node of multiline ? found.childNodes : [found]) {
        if (node.nodeType !== Node.TEXT_NODE) continue;
        if (start < node.length) {
            if (start + length > node.length) return;
            const range = doc.createRange();
            range.setStart(node, start);
            range.setEnd(node, start + length);
            return range;
        }
        start -= node.length;
    }
}
