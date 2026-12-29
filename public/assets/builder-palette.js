// The site stores either a preset name or the four explicit colors. Never
// store a sampled photo, CSS expression or a link back to a mutable page.
export const roles = ['paper', 'tint', 'ink', 'muted'];

function channels(hex) {
    return [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16));
}

function luminance(hex) {
    const [r, g, b] = channels(hex).map(channel => {
        const n = channel / 255;
        return n <= .04045 ? n / 12.92 : ((n + .055) / 1.055) ** 2.4;
    });
    return .2126 * r + .7152 * g + .0722 * b;
}

// Match BuilderPalette::custom. Direction matters since the two lighter
// colors also appear as text on the dark background.
export function weakestPair(colors) {
    const surface = luminance(colors.paper) < luminance(colors.tint) ? 'paper' : 'tint';
    const text = luminance(colors.ink) > luminance(colors.muted) ? 'ink' : 'muted';
    const ratio = (luminance(colors[surface]) + .05) / (luminance(colors[text]) + .05);
    return {surface, text, ratio};
}

export function validPalette(value) {
    if (typeof value === 'string') return ['original','linen','grove','coast','clay','iris','slate'].includes(value);
    return !!value && typeof value === 'object' && !Array.isArray(value) && Object.keys(value).length === roles.length &&
        roles.every(role => Object.hasOwn(value, role) && typeof value[role] === 'string' &&
            /^#[0-9a-f]{6}$/.test(value[role])) && weakestPair(value).ratio >= 4.5;
}

function mix(source, target, amount) {
    const to = channels(target);
    return '#' + channels(source).map((n, i) => Math.round(n + (to[i] - n) * amount)
        .toString(16).padStart(2, '0')).join('');
}

// Test the actual eight-bit channels, not a rounded ratio or an idealized
// floating point shade. Only adjust a surface if even black text fails.
function toward(color, target, meets) {
    if (meets(luminance(color))) return color;
    for (let i = 1; i < 100; i++) {
        const candidate = mix(color, target, i / 100);
        if (meets(luminance(candidate))) return candidate;
    }
    return target;
}

export function readableColors(colors) {
    const light = n => (n + .05) / .05 >= 4.5;
    const paper = toward(colors.paper, '#ffffff', light);
    const tint = toward(colors.tint, '#ffffff', light);
    const lower = Math.min(luminance(paper), luminance(tint));
    const dark = n => (lower + .05) / (n + .05) >= 4.5;
    const ink = toward(colors.ink, '#000000', dark);
    const muted = toward(colors.muted, '#000000', dark);
    return {paper, tint, ink, muted};
}

export function colorsFromAccent(accent) {
    // Pull pale yellows and off-whites away from white before making the
    // two light surfaces so that adjacent sections remain distinct.
    const base = luminance(accent) > .65 ? mix(accent, '#3d414a', .3) : accent;
    return readableColors({
        paper: mix(base, '#ffffff', .97),
        tint: mix(base, '#ffffff', .82),
        ink: mix(base, '#10141b', .74),
        muted: mix(base, '#344353', .79),
    });
}
