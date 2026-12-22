/*
 * A name lit up as a sign: the homepage (resources/js/pages/homepage.js) and a schedule's page in
 * the Lights design (resources/js/pages/guest-lights.js).
 *
 * The letters are ordinary text. Behind them a canvas holds the same letters as a mask, and every
 * point of the picture looks back through that mask towards a lamp: where letters stand between, it
 * is bright, and the light runs out of them in rays. By day (a schedule's page in a light style) the letters are ink and
 * the same rays are colour on the page's own ground. So the text and the mask must agree to the
 * pixel, which is why both ask for "Sign", one font face with its whole weight range (designs/lights/sign-font).
 */
const TRACKING = -0.045;
const LINE = 0.86;
// A capital with an accent on a lower line would run into the line above it.
const LINE_WITH_ACCENTS = 1.04;

// The page's own list, fallbacks and all: a name in letters the font does not have (Hebrew, Greek) is
// drawn in whatever the browser fell back to, and the light has to fall back to the same.
let family = '';
export const font = (px) => {
    family = family || getComputedStyle(document.querySelector('.hm-sign, .gk-sign')).fontFamily;

    return `900 ${px}px ${family}`;
};
export const rgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
export const clamp = (v, min, max) => Math.min(max, Math.max(min, v));
export const mix = (a, b, k) => a + (b - a) * k;

const ruler = document.createElement('canvas').getContext('2d');

/** How wide a line is, in ems. */
function widthOf(text) {
    ruler.font = font(100);

    return ruler.measureText(text).width / 100 + TRACKING * Array.from(text).length;
}

/** Breaks a name into the lines that fill a box best. */
function linesFor(words, width, height, most) {
    const best = { size: 0, lines: null, line: LINE };
    // An event's name may be forty words: each stretch of it is measured once.
    const widths = new Map();
    const wide = (text) => widths.get(text) ?? widths.set(text, widthOf(text)).get(text);
    const tryFrom = (i, lines) => {
        if (i === words.length) {
            const line = lines.slice(1).some((text) => /\p{M}/u.test(text.normalize('NFD'))) ? LINE_WITH_ACCENTS : LINE;
            const size = Math.min(width / Math.max(...lines.map(wide)), height / (lines.length * line));
            if (size > best.size) {
                best.size = size;
                best.lines = lines;
                best.line = line;
            }
            return;
        }
        for (let j = i + 1; j <= words.length; j++) {
            if (lines.length < most - (j < words.length ? 1 : 0)) {
                tryFrom(j, [...lines, words.slice(i, j).join(' ')]);
            }
        }
    };
    tryFrom(0, []);

    return best;
}

// An emoji, with whatever joins on to it. The letters of a lit sign are see-through over a ground of
// light, which leaves an emoji as a white blob: in an <i> of its own it keeps its colours.
const PICTURES = /((?:\p{Extended_Pictographic}|\p{Regional_Indicator}{2})(?:\uFE0F|\p{Emoji_Modifier}|\u200D\p{Extended_Pictographic})*)/u;

function put(el, text) {
    el.append(...text.split(PICTURES).map((part, i) => {
        if (i % 2 === 0) {
            return part;
        }
        const picture = document.createElement('i');
        picture.textContent = part;

        return picture;
    }));
}

/** Fills one line after another at one size. A word wider than the box (or a name with no spaces) is broken. */
function linesAt(words, width, size) {
    const lines = [''];
    const add = (text, gap) => {
        const longer = lines.at(-1) + (lines.at(-1) ? gap : '') + text;
        const fits = widthOf(longer) * size <= width;
        if (fits || !lines.at(-1)) {
            lines[lines.length - 1] = longer;
        } else {
            lines.push(text);
        }
    };
    words.forEach((word) => {
        if (widthOf(word) * size <= width) {
            add(word, ' ');
        } else {
            lines.push('');
            Array.from(word).forEach((letter) => add(letter, ''));
        }
    });

    return lines.filter(Boolean);
}

/**
 * Sets a name in `el`, as large as the box around it allows, and with `least` never smaller than
 * that: the box grows for a name that needs it. Somebody's words: always textContent.
 */
export function fitName(el, name, most = 2, tag = 'span', least = 0) {
    const box = el.parentElement;
    // In the page's language, as its CSS does it: a Turkish i keeps its dot, in any browser.
    const words = name.trim().toLocaleUpperCase(document.documentElement.lang || undefined).split(/\s+/);
    const width = box.clientWidth * 0.985;
    if (least) {
        box.style.height = '';
    }
    let { size, lines, line: spacing } = linesFor(words, width, box.clientHeight, most);
    if (!lines) {
        return;
    }
    if (size < least) {
        size = least;
        lines = linesAt(words, width, size);
        spacing = LINE_WITH_ACCENTS;
        box.style.height = lines.length * size * spacing + 'px';
    }
    el.style.fontSize = size + 'px';
    el.style.lineHeight = spacing;
    el.replaceChildren(...lines.map((line) => {
        const part = document.createElement(tag);
        put(part, line);

        return part;
    }));
}

const VERTEX = '#version 300 es\nin vec2 v;void main(){gl_Position=vec4(v,0,1);}';

// m the mask, r the canvas, s the lamp, t time, p power, fl where a wet floor begins (0: none),
// a b c the three colours, day 0 at night and 1 by day, gd the ground of a page by day.
const FRAGMENT = `#version 300 es
precision highp float;
uniform sampler2D m; uniform vec2 r, s; uniform float t, p, fl, day; uniform vec3 a, b, c, gd; out vec4 o;
float h(vec2 q) { q = fract(q * vec2(123.34, 456.21)); q += dot(q, q + 45.32); return fract(q.x * q.y); }
float n(vec2 q) {
    vec2 i = floor(q), f = fract(q); f = f * f * (3. - 2. * f);
    return mix(mix(h(i), h(i + vec2(1, 0)), f.x), mix(h(i + vec2(0, 1)), h(i + 1.), f.x), f.y);
}
float fog(vec2 q) { return n(q) * .55 + n(q * 2.1 + 7.) * .3 + n(q * 4.3 + 3.) * .15; }
void main() {
    vec2 u = gl_FragCoord.xy / r; u.y = 1. - u.y;
    float as = r.x / r.y, dim = 1.; vec2 q = u;
    if (fl > 0. && u.y > fl) {
        float d = u.y - fl; q.y = fl - d * 1.15;
        q.x += (n(vec2(u.x * 9., d * 90. - t * .5)) - .5) * .05 * smoothstep(0., .25, d) + (n(vec2(u.x * 70., d * 260.)) - .5) * .008;
        dim = .62 * exp(-d * 2.6);
    }
    float j = h(gl_FragCoord.xy * .013 + fract(t * .37)); const int N = STEPS;
    vec2 d = (s - q) * .94 / float(N), x = q + d * j; float w = 1., z = 0.;
    for (int i = 0; i < N; i++) { z += textureLod(m, x, 1.6).r * w; w *= .957; x += d; }
    z /= float(N) * .42;
    float g = textureLod(m, q, 3.5).r * .3 + textureLod(m, q, 5.).r * .4 + textureLod(m, q, 6.5).r * .6;
    vec2 e = vec2(u.x * as, u.y);
    float f = fog(e * 2.2 + vec2(t * .05, -t * .09)), f2 = fog(e * 5. + vec2(-t * .12, t * .04) + f);
    float k = smoothstep(.12, .88, u.x + (f - .5) * .7);
    vec3 col = mix(a, b, k); col = mix(col, c, smoothstep(.45, 1., f2) * .55 + smoothstep(.55, 1., u.y) * .25);
    float ray = z * (.45 + f * .95 + f2 * .25);
    vec3 hue = mix(col, vec3(1.), clamp((.45 - dot(col, vec3(.21, .72, .07))) * 1.2, 0., .5));
    vec3 sun = mix(gd, hue, min(.94, 1. - exp(-(ray * 1.9 + g * 1.25) * p)));
    col = pow(col, vec3(1.75));
    vec3 l = col * ray * 2.3 + col * g * g * 1.7 + vec3(1.) * pow(min(z, 1.5), 3.4) * .3 + vec3(1.) * pow(g, 4.) * .5;
    l *= p * dim; l = 1. - exp(-l * 1.35);
    l += vec3(.016, .024, .047); l += (h(gl_FragCoord.xy * .021 + fract(t)) - .5) * .022;
    sun += (h(gl_FragCoord.xy * .021 + fract(t)) - .5) * .012;
    o = vec4(mix(l, sun, day), 1);
}`;

export class Light {
    /**
     * @param el      what carries .hm-lit while the light runs, and what a pointer moves the lamp over
     * @param options sign, canvas; colours: three hex colours; lines(): the most lines of the sign;
     *                floor: a wet floor under the letters; quality: canvas pixels to a CSS pixel;
     *                still: jump to the end of every change; keep: the picture will be read back
     */
    constructor(el, options) {
        this.el = el;
        this.options = options;
        this.sign = options.sign;
        this.canvas = options.canvas;
        this.quality = options.quality || (window.innerWidth < 700 ? 1 : 0.62);
        this.power = 0;
        this.kick = 0;
        this.lamp = [0.5, 0.5];
        this.aim = null;
        this.colours(options.colours);
        this.now = this.goal;
        this.ground = [1, 1, 1];
        this.day = this.dayGoal = 0;
        this.stale = true;
        el.addEventListener('pointermove', (event) => {
            const box = this.canvas.getBoundingClientRect();
            this.aim = [(event.clientX - box.left) / box.width, (event.clientY - box.top) / box.height];
        });
        el.addEventListener('pointerleave', () => { this.aim = null; });
    }

    colours(hexes) {
        this.goal = hexes.map(rgb);
    }

    /** Day on a ground (a hex colour), or night (nothing). `now`: at once, before it is first seen. */
    daylight(ground, now = false) {
        this.dayGoal = ground ? 1 : 0;
        if (ground) {
            this.ground = rgb(ground);
        }
        if (now) {
            this.day = this.dayGoal;
        }
    }

    /** To the colours it was on its way to, now, and drawn in them. */
    jump() {
        this.now = this.goal;
        this.day = this.dayGoal;
        this.draw(performance.now(), 0);
    }

    /** Starts the canvas, the first time the sign is near. Without WebGL the letters keep their glow. */
    wake() {
        if (this.asked) {
            return;
        }
        this.asked = true;
        const gl = this.canvas.getContext('webgl2', { alpha: false, antialias: false, preserveDrawingBuffer: !!this.options.keep });
        const program = gl && this.program(gl);
        if (!program) {
            return;
        }
        this.uniforms = {};
        'm r s t p fl a b c day gd'.split(' ').forEach((name) => { this.uniforms[name] = gl.getUniformLocation(program, name); });
        this.mask = document.createElement('canvas').getContext('2d');
        this.gl = gl;
        this.stale = true;
        this.el.classList.add('hm-lit');
        // A browser may take the context away (a phone low on memory): the glow takes over again.
        this.canvas.addEventListener('webglcontextlost', () => {
            this.gl = null;
            this.el.classList.remove('hm-lit');
        });
    }

    program(gl) {
        const program = gl.createProgram();
        const parts = [[gl.VERTEX_SHADER, VERTEX], [gl.FRAGMENT_SHADER, FRAGMENT.replace('STEPS', window.innerWidth < 700 ? '28' : '48')]];
        parts.forEach(([type, source]) => {
            const shader = gl.createShader(type);
            gl.shaderSource(shader, source);
            gl.compileShader(shader);
            gl.attachShader(program, shader);
        });
        gl.linkProgram(program);
        if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
            return null;
        }
        gl.useProgram(program);
        gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
        const v = gl.getAttribLocation(program, 'v');
        gl.enableVertexAttribArray(v);
        gl.vertexAttribPointer(v, 2, gl.FLOAT, false, 0, 0);
        gl.bindTexture(gl.TEXTURE_2D, gl.createTexture());

        return program;
    }

    /** The letters as they stand on the page now, as a mask. */
    size() {
        const { gl, canvas, mask } = this;
        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        if (!gl || !width || !height) {
            return;
        }
        this.stale = false;
        canvas.width = width * this.quality;
        canvas.height = height * this.quality;
        gl.viewport(0, 0, canvas.width, canvas.height);

        const scale = Math.min(1, 1024 / width);
        const box = canvas.getBoundingClientRect();
        mask.canvas.width = width * scale;
        mask.canvas.height = height * scale;
        mask.scale(scale, scale);
        mask.fillStyle = '#fff';
        this.type(mask);
        let x = 0;
        let y = 0;
        let count = 0;
        let lowest = 0;
        const middles = [];
        this.letters((text, left, base, line) => {
            this.write(mask, text, left, base);
            x += (line.left + line.width / 2 - box.left) / width;
            y += (line.top + line.height / 2 - box.top) / height;
            lowest = base;
            middles.push((line.top + line.height / 2 - box.top) / height);
            count++;
        });
        this.middle = [x / count, y / count];
        // A lamp at the letters' edge would throw no light past it, and end the picture in a line.
        this.reach = [Math.min(...middles), Math.max(...middles)];
        this.floor = this.options.floor ? (lowest + this.fontSize() * 0.1) / height : 0;

        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, mask.canvas);
        gl.generateMipmap(gl.TEXTURE_2D);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    }

    fontSize() {
        return parseFloat(getComputedStyle(this.sign).fontSize);
    }

    /** Sets a canvas to the sign's own type. */
    type(context) {
        const size = this.fontSize();
        context.font = font(size);
        context.letterSpacing = TRACKING * size + 'px';
    }

    /**
     * One line on a canvas set by type(). Safari draws a canvas without letterSpacing before 18.4:
     * there the letters are set one by one, except in scripts that join or run the other way.
     */
    write(context, text, left, base) {
        if ('letterSpacing' in context || /[\u0590-\u08ff\ufb1d-\ufefc]/.test(text)) {
            context.fillText(text, left, base);
            return;
        }
        const tracking = TRACKING * this.fontSize();
        let before = '';
        Array.from(text).forEach((letter, i) => {
            context.fillText(letter, left + context.measureText(before).width + tracking * i, base);
            before += letter;
        });
    }

    /** Each line of the sign: its text, its left edge and baseline on the canvas, and its box. */
    letters(each) {
        const box = this.canvas.getBoundingClientRect();
        this.sign.querySelectorAll('span').forEach((line) => {
            const r = line.getBoundingClientRect();
            const m = this.mask.measureText(line.textContent);
            const up = m.fontBoundingBoxAscent;
            each(line.textContent, r.left - box.left, r.top - box.top + (r.height - up - m.fontBoundingBoxDescent) / 2 + up, r);
        });
    }

    draw(now, dt) {
        const { gl, uniforms: u } = this;
        if (gl && this.stale) {
            this.size();
        }
        if (!gl || !this.middle) {
            return;
        }
        const t = now / 1000;
        const [mx, my] = this.middle;
        const near = (rate) => (this.options.still ? 1 : 1 - Math.exp(-dt * rate));
        const lamp = this.aim || [mx + Math.sin(t * 0.55) * 0.26, my + Math.cos(t * 0.4) * 0.1 - 0.02];
        lamp[1] = clamp(lamp[1], ...this.reach);
        this.lamp = this.lamp.map((v, i) => mix(v, lamp[i], near(3.2)));
        this.power = mix(this.power, 1, near(6));
        this.kick *= Math.exp(-dt * 4);
        this.now = this.now.map((colour, i) => colour.map((v, j) => mix(v, this.goal[i][j], near(7))));

        this.day = mix(this.day, this.dayGoal, near(9));

        const canvas = this.canvas.getBoundingClientRect();
        const sign = this.sign.getBoundingClientRect();
        this.sign.style.setProperty('--sx', canvas.left + this.lamp[0] * canvas.width - sign.left + 'px');
        this.sign.style.setProperty('--sy', canvas.top + this.lamp[1] * canvas.height - sign.top + 'px');

        gl.uniform2f(u.r, this.canvas.width, this.canvas.height);
        gl.uniform2f(u.s, ...this.lamp);
        gl.uniform1f(u.t, t % 600);
        gl.uniform1f(u.p, this.power + (this.options.still ? 0 : this.kick));
        gl.uniform1f(u.fl, this.floor);
        gl.uniform3f(u.a, ...this.now[0]);
        gl.uniform3f(u.b, ...this.now[1]);
        gl.uniform3f(u.c, ...this.now[2]);
        gl.uniform1f(u.day, this.day);
        gl.uniform3f(u.gd, ...this.ground);
        gl.drawArrays(gl.TRIANGLES, 0, 3);
    }
}

/** The sign as a picture to keep: 1080 by 1350, their name in their light. */
export async function picture(name, colours) {
    const stage = document.createElement('div');
    stage.style.cssText = 'position:fixed;left:-2000px;top:0;width:540px;height:675px';
    const canvas = document.createElement('canvas');
    canvas.className = 'hm-gl';
    const box = document.createElement('div');
    box.style.cssText = 'position:absolute;left:30px;top:120px;width:480px;height:300px;display:grid;place-content:center';
    const sign = document.createElement('div');
    sign.className = 'hm-sign';
    box.append(sign);
    stage.append(canvas, box);
    document.querySelector('.hm').append(stage);

    const light = new Light(stage, { sign, canvas, colours, floor: true, quality: 2, still: true, keep: true });
    light.wake();
    fitName(sign, name, 3);
    light.size();
    light.aim = [light.middle[0] + 0.08, light.middle[1]];
    light.draw(performance.now(), 0.016);

    const out = document.createElement('canvas');
    out.width = 1080;
    out.height = 1350;
    const x = out.getContext('2d');
    x.drawImage(canvas, 0, 0, 1080, 1350);
    x.scale(2, 2);
    x.fillStyle = '#fff';
    light.type(x);
    light.letters((text, left, base) => light.write(x, text, left, base));
    x.letterSpacing = '0px';
    x.textAlign = 'center';
    x.font = '700 19px "Sign", sans-serif';
    x.fillText('Doors open soon', 270, 622);
    stage.remove();
    light.gl.getExtension('WEBGL_lose_context')?.loseContext();

    return new Promise((done) => { out.toBlob(done, 'image/png'); });
}
