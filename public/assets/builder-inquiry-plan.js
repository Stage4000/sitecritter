// Work with original stack positions, even if cards are incomplete or have
// identical names. Keep the existing form and every authored destination.
export function offerList(block) {
    if (!block || block.draft_only || !['pricing', 'cards'].includes(block.type)) return null;
    const pricing = block.type === 'pricing';
    const field = pricing ? 'plans' : 'items';
    const entries = block[field] || [];
    const rows = [];
    for (const [index, item] of entries.entries()) {
        const heading = item.heading?.trim();
        if (!heading || !(pricing ? item.price : item.body)?.trim()) continue;
        const label = item.button?.label?.trim();
        const url = item.button?.url?.trim();
        rows.push({
            index, heading, price: pricing ? item.price.trim() : '',
            available: !label && !url,
            connected: Boolean(label && url === '#contact'),
        });
    }
    return {
        field, pricing, rows, skipped: entries.length - rows.length,
    };
}

// Mirror the single-line and duplicate checks from FormChoiceQuestion.
// The normal canvas renderer and Save draft still validate the entire stack.
export function answerLine(value) {
    return value.replace(/\p{Zs}+/gu, ' ').trim();
}

export function lineIssue(value, limit) {
    if (/[\p{Cc}\p{Zl}\p{Zp}]/u.test(value)) return 'Use one line of text.';
    const line = answerLine(value);
    if (!/[^\s\p{Cf}]/u.test(line)) return 'Enter some text.';
    if (Array.from(line).length > limit) return 'Use up to ' + limit + ' characters.';
    return '';
}

export function questionIssues(label, answers) {
    const seen = new Set(['skip this question']);
    return [lineIssue(label, 100), ...answers.map(answer => {
        const issue = lineIssue(answer, 60);
        if (issue) return issue;
        const key = answerLine(answer).toLowerCase();
        if (seen.has(key)) return 'Use a different name for this answer.';
        seen.add(key);
        return '';
    })];
}

function newForm(layout) {
    return {
        type: 'form', enabled: true, collect_phone: false,
        heading: 'Tell us what you have in mind',
        intro: 'Share a few details so we can answer your question.',
        message_label: 'What would you like to know?',
        submit_label: 'Send inquiry',
        success_message: 'Thanks. Your inquiry was received.',
        layout, style: {tone: 'light', spacing: 'normal', layout},
    };
}

export function inquiryProposal(snapshot, index, {layout, question, button, selected}) {
    const blocks = JSON.parse(snapshot);
    const offers = offerList(blocks[index]);
    const contact = blocks.findIndex(block => block.type === 'form');
    const target = contact < 0 ? index + 1 : contact;
    if (contact < 0) blocks.splice(target, 0, newForm(layout));
    const form = blocks[target];
    if (question) form.choice = question;
    const additions = [];
    if (button) {
        for (const row of offers.rows) {
            if (!selected.has(row.index) || !row.available) continue;
            blocks[index][offers.field][row.index].button = {label: button, url: '#contact'};
            additions.push(row.index);
        }
    }
    return {blocks, index, target, form, additions, button};
}
