// Use actual photo pixels, including for the suggested colors. Binning keeps
// photographic noise from splitting the vote between nearly identical shades.
export function toHex([r, g, b]) {
    return '#' + [r, g, b].map(value => value.toString(16).padStart(2, '0')).join('');
}

function separation([r, g, b], [red, green, blue]) {
    const mean = (r + red) / 2 / 255;
    return (2 + mean) * (r - red) ** 2 + 4 * (g - green) ** 2 + (3 - mean) * (b - blue) ** 2;
}

export function photoPalette(pixels) {
    const bins = new Map();
    for (let i = 0; i < pixels.length; i += 4) {
        if (pixels[i + 3] !== 255) continue;
        const r = pixels[i], g = pixels[i + 1], b = pixels[i + 2];
        const key = (r >> 5) * 64 + (g >> 5) * 8 + (b >> 5);
        if (!bins.has(key)) bins.set(key, {sum: [0, 0, 0], samples: []});
        const bin = bins.get(key);
        bin.sum[0] += r;
        bin.sum[1] += g;
        bin.sum[2] += b;
        bin.samples.push([r, g, b]);
    }

    const candidates = [];
    for (const {sum, samples} of bins.values()) {
        const center = sum.map(value => value / samples.length);
        const color = samples.reduce((best, point) => separation(point, center) < separation(best, center) ? point : best);
        // Give colorful details a chance against large areas of paper or sky.
        const chroma = Math.max(...color) - Math.min(...color);
        const weight = Math.sqrt(samples.length) * (1 + chroma / 72);
        candidates.push({color, weight});
    }

    const result = [];
    while (result.length < 6) {
        let winner;
        let score = 0;
        for (const {color, weight} of candidates) {
            const distance = Math.min(320, ...result.map(previous => Math.sqrt(separation(color, previous))));
            if (distance >= 84 && distance * weight > score) {
                score = distance * weight;
                winner = color;
            }
        }
        if (!winner) break;
        result.push(winner);
    }
    return result.map(toHex);
}
