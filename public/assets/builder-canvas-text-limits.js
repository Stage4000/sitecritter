// A set of individually valid strings can still overflow one inspector
// control or leave an ambiguous choice on the visitor's contact form.
export function textGroupError(block, index) {
    if (block.type === 'form' && Array.isArray(block.choice?.options)) {
        const names = block.choice.options.map(value => value.trim().replace(/\s+/g, ' ').toLowerCase());
        if (new Set([...names, 'skip this question']).size !== names.length + 1) {
            return 'Give each answer in block ' + (index + 1) + ' a different name.';
        }
    }
    if (block.type === 'features' && Array.isArray(block.items) && block.items.join('\n').length > 2000) {
        return 'Shorten the bullet points in block ' + (index + 1) + ' to 2,000 characters.';
    }
    if (block.type === 'pricing' && Array.isArray(block.plans)
        && block.plans.some(plan => Array.isArray(plan?.features) && plan.features.join('\n').length > 4000)) {
        return 'Shorten the package features in block ' + (index + 1) + ' to 4,000 characters.';
    }
    return '';
}
