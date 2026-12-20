// Only these groups can travel between unlike blocks. The destination owns
// its layout, illustrations, typography and every content field.
const groups = {
    tone: ['tone'],
    spacing: ['spacing', 'space_top', 'space_bottom'],
    animation: ['animation'],
};

export function sharedStyle({style = {}}) {
    return {
        tone: style.tone || 'light', spacing: style.spacing || 'normal',
        space_top: style.space_top, space_bottom: style.space_bottom,
        animation: style.animation === 'none' ? undefined : style.animation,
    };
}

export function matchStyle(block, sample, properties = Object.keys(groups)) {
    const existing = sharedStyle(block);
    const changed = properties.filter(name => groups[name].some(key => existing[key] !== sample[key]));
    if (!changed.length) return null;
    const keys = changed.flatMap(name => groups[name]);
    const style = {...block.style};
    for (const key of keys) {
        if (sample[key] === undefined) delete style[key];
        else style[key] = sample[key];
    }
    return {style, changed};
}
