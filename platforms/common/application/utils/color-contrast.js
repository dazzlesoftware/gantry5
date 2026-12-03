'use strict';

// Text colour over a colour swatch (the admin colour fields): black or white, whichever contrasts more
// with what is drawn under the text, by the WCAG 2 relative luminance and contrast ratio. A colour that
// is not fully opaque is composited over the checkerboard the field is drawn on. The same rule is
// implemented in PHP (Genesis\Component\Admin\ColorContrast) for the first render of the fields.

// The two squares of the checkerboard under the colour fields (%g-transparent-bg, admin/mixins/_background.scss).
export const CHECKERBOARD = [{ r: 255, g: 255, b: 255 }, { r: 202, g: 202, b: 202 }];

const BLACK = { r: 0, g: 0, b: 0 };
const WHITE = { r: 255, g: 255, b: 255 };

// CSS named colours (CSS Color Module Level 4).
const NAMED = {
    aliceblue: 'f0f8ff', antiquewhite: 'faebd7', aqua: '00ffff', aquamarine: '7fffd4', azure: 'f0ffff',
    beige: 'f5f5dc', bisque: 'ffe4c4', black: '000000', blanchedalmond: 'ffebcd', blue: '0000ff',
    blueviolet: '8a2be2', brown: 'a52a2a', burlywood: 'deb887', cadetblue: '5f9ea0', chartreuse: '7fff00',
    chocolate: 'd2691e', coral: 'ff7f50', cornflowerblue: '6495ed', cornsilk: 'fff8dc', crimson: 'dc143c',
    cyan: '00ffff', darkblue: '00008b', darkcyan: '008b8b', darkgoldenrod: 'b8860b', darkgray: 'a9a9a9',
    darkgreen: '006400', darkgrey: 'a9a9a9', darkkhaki: 'bdb76b', darkmagenta: '8b008b', darkolivegreen: '556b2f',
    darkorange: 'ff8c00', darkorchid: '9932cc', darkred: '8b0000', darksalmon: 'e9967a', darkseagreen: '8fbc8f',
    darkslateblue: '483d8b', darkslategray: '2f4f4f', darkslategrey: '2f4f4f', darkturquoise: '00ced1',
    darkviolet: '9400d3', deeppink: 'ff1493', deepskyblue: '00bfff', dimgray: '696969', dimgrey: '696969',
    dodgerblue: '1e90ff', firebrick: 'b22222', floralwhite: 'fffaf0', forestgreen: '228b22', fuchsia: 'ff00ff',
    gainsboro: 'dcdcdc', ghostwhite: 'f8f8ff', gold: 'ffd700', goldenrod: 'daa520', gray: '808080', green: '008000',
    greenyellow: 'adff2f', grey: '808080', honeydew: 'f0fff0', hotpink: 'ff69b4', indianred: 'cd5c5c',
    indigo: '4b0082', ivory: 'fffff0', khaki: 'f0e68c', lavender: 'e6e6fa', lavenderblush: 'fff0f5',
    lawngreen: '7cfc00', lemonchiffon: 'fffacd', lightblue: 'add8e6', lightcoral: 'f08080', lightcyan: 'e0ffff',
    lightgoldenrodyellow: 'fafad2', lightgray: 'd3d3d3', lightgreen: '90ee90', lightgrey: 'd3d3d3',
    lightpink: 'ffb6c1', lightsalmon: 'ffa07a', lightseagreen: '20b2aa', lightskyblue: '87cefa',
    lightslategray: '778899', lightslategrey: '778899', lightsteelblue: 'b0c4de', lightyellow: 'ffffe0',
    lime: '00ff00', limegreen: '32cd32', linen: 'faf0e6', magenta: 'ff00ff', maroon: '800000',
    mediumaquamarine: '66cdaa', mediumblue: '0000cd', mediumorchid: 'ba55d3', mediumpurple: '9370db',
    mediumseagreen: '3cb371', mediumslateblue: '7b68ee', mediumspringgreen: '00fa9a', mediumturquoise: '48d1cc',
    mediumvioletred: 'c71585', midnightblue: '191970', mintcream: 'f5fffa', mistyrose: 'ffe4e1', moccasin: 'ffe4b5',
    navajowhite: 'ffdead', navy: '000080', oldlace: 'fdf5e6', olive: '808000', olivedrab: '6b8e23', orange: 'ffa500',
    orangered: 'ff4500', orchid: 'da70d6', palegoldenrod: 'eee8aa', palegreen: '98fb98', paleturquoise: 'afeeee',
    palevioletred: 'db7093', papayawhip: 'ffefd5', peachpuff: 'ffdab9', peru: 'cd853f', pink: 'ffc0cb',
    plum: 'dda0dd', powderblue: 'b0e0e6', purple: '800080', rebeccapurple: '663399', red: 'ff0000',
    rosybrown: 'bc8f8f', royalblue: '4169e1', saddlebrown: '8b4513', salmon: 'fa8072', sandybrown: 'f4a460',
    seagreen: '2e8b57', seashell: 'fff5ee', sienna: 'a0522d', silver: 'c0c0c0', skyblue: '87ceeb',
    slateblue: '6a5acd', slategray: '708090', slategrey: '708090', snow: 'fffafa', springgreen: '00ff7f',
    steelblue: '4682b4', tan: 'd2b48c', teal: '008080', thistle: 'd8bfd8', tomato: 'ff6347', turquoise: '40e0d0',
    violet: 'ee82ee', wheat: 'f5deb3', white: 'ffffff', whitesmoke: 'f5f5f5', yellow: 'ffff00',
    yellowgreen: '9acd32'
};

const clamp = (value, min, max) => Math.min(Math.max(value, min), max);

// A number, or a percentage of `full` ("50%" of 255 is 127.5). NaN when it is neither.
const component = (value, full) => {
    let match = /^([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)(%?)$/.exec(value);
    if (!match) { return NaN; }
    return match[2] ? parseFloat(match[1]) * full / 100 : parseFloat(match[1]);
};

// The arguments of rgb()/hsl(): comma separated ("1, 2, 3, .5") or space separated ("1 2 3 / .5").
const functionArguments = (body) => {
    body = body.trim();
    if (body.indexOf(',') !== -1) {
        return body.split(',').map((part) => part.trim());
    }
    let [colour, alpha] = body.split('/');
    let parts = colour.trim().split(/\s+/);
    if (alpha !== undefined) { parts.push(alpha.trim()); }
    return parts;
};

const hsl2rgb = (h, s, l) => {
    h = ((h % 360) + 360) % 360;
    s = clamp(s, 0, 100) / 100;
    l = clamp(l, 0, 100) / 100;
    let k = (n) => (n + h / 30) % 12,
        a = s * Math.min(l, 1 - l),
        f = (n) => 255 * (l - a * Math.max(-1, Math.min(k(n) - 3, 9 - k(n), 1)));
    return { r: f(0), g: f(8), b: f(4) };
};

// Parses a CSS colour (hex with 3, 4, 6 or 8 digits, rgb()/rgba(), hsl()/hsla(), a named colour or
// "transparent") into {r, g, b, a} (channels 0..255, alpha 0..1). Null when it is not one.
export const parseColor = (value) => {
    value = String(value == null ? '' : value).trim().toLowerCase();
    if (!value) { return null; }
    if (value === 'transparent') { return { r: 0, g: 0, b: 0, a: 0 }; }
    if (Object.prototype.hasOwnProperty.call(NAMED, value)) { value = '#' + NAMED[value]; }

    let match = /^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/.exec(value);
    if (match) {
        let hex = match[1];
        if (hex.length <= 4) { hex = hex.split('').map((digit) => digit + digit).join(''); }
        return {
            r: parseInt(hex.substr(0, 2), 16),
            g: parseInt(hex.substr(2, 2), 16),
            b: parseInt(hex.substr(4, 2), 16),
            a: hex.length === 8 ? parseInt(hex.substr(6, 2), 16) / 255 : 1
        };
    }

    match = /^(rgba?|hsla?)\((.*)\)$/.exec(value);
    if (!match) { return null; }
    let parts = functionArguments(match[2]);
    if (parts.length !== 3 && parts.length !== 4) { return null; }
    let alpha = parts.length === 4 ? component(parts[3], 1) : 1, colour;

    if (match[1].charAt(0) === 'r') {
        let [r, g, b] = parts.slice(0, 3).map((part) => component(part, 255));
        colour = { r, g, b };
    } else {
        let hue = /^([+-]?(?:\d+\.?\d*|\.\d+))(deg)?$/.exec(parts[0]),
            s = /%$/.test(parts[1]) ? component(parts[1], 100) : NaN,
            l = /%$/.test(parts[2]) ? component(parts[2], 100) : NaN;
        colour = hue ? hsl2rgb(parseFloat(hue[1]), s, l) : { r: NaN, g: NaN, b: NaN };
    }

    if ([colour.r, colour.g, colour.b, alpha].some((channel) => isNaN(channel))) { return null; }

    return { r: clamp(colour.r, 0, 255), g: clamp(colour.g, 0, 255), b: clamp(colour.b, 0, 255), a: clamp(alpha, 0, 1) };
};

// WCAG relative luminance of an {r, g, b} colour (0 black .. 1 white).
export const luminance = (rgb) => {
    let channel = (value) => {
        value /= 255;
        return value <= 0.03928 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * channel(rgb.r) + 0.7152 * channel(rgb.g) + 0.0722 * channel(rgb.b);
};

// WCAG contrast ratio of two opaque {r, g, b} colours (1 .. 21).
export const contrastRatio = (first, second) => {
    let a = luminance(first), b = luminance(second);
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
};

// The colour drawn when {r, g, b, a} is painted over an opaque background (source-over, as browsers do).
export const composite = (colour, background) => {
    let a = colour.a === undefined ? 1 : colour.a;
    return {
        r: colour.r * a + background.r * (1 - a),
        g: colour.g * a + background.g * (1 - a),
        b: colour.b * a + background.b * (1 - a)
    };
};

// The lowest contrast of a text colour with a colour drawn over each of the backgrounds.
const worstContrast = (text, colour, backgrounds) => Math.min(...backgrounds.map((background) => contrastRatio(text, composite(colour, background))));

// Whether black text contrasts more than white text with the colour (a CSS colour string or {r, g, b, a}),
// composited over each background (the checkerboard by default); the text has to be readable on all of
// them. A value that is not a colour draws nothing: the backgrounds show (black text on the checkerboard).
// On an opaque colour the better of black and white always reaches 4.5:1 (WCAG AA).
export const prefersDarkText = (value, backgrounds = CHECKERBOARD) => {
    let colour = typeof value === 'string' || value == null ? parseColor(value) : value;
    if (!colour) { colour = { r: 0, g: 0, b: 0, a: 0 }; }
    return worstContrast(BLACK, colour, backgrounds) >= worstContrast(WHITE, colour, backgrounds);
};

export default { CHECKERBOARD, parseColor, luminance, contrastRatio, composite, prefersDarkText };
