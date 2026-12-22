/*
 * The homepage's room: a photograph of an audience, perforated into tickets. As many of them as a
 * platform's fees come to tear out and land in a heap beside the bill.
 */
import { clamp, mix } from '../../lit-sign.js';

const ease = (v) => (v < 0.5 ? 2 * v * v : 1 - 2 * (1 - v) * (1 - v));

export class Room {
    /** @param options canvas, sheet (where the photograph lies), heap, image, seats, colours, still */
    constructor(options) {
        Object.assign(this, options);
        this.context = this.canvas.getContext('2d');
        this.gone = 0;
        this.stale = true;
    }

    size() {
        const box = this.canvas.getBoundingClientRect();
        const sheet = this.sheet.getBoundingClientRect();
        const heap = this.heap.getBoundingClientRect();
        if (!box.width || !this.image.naturalWidth) {
            return;
        }
        this.stale = false;
        const k = Math.min(2, Math.max(1.25, window.devicePixelRatio || 1));
        this.canvas.width = box.width * k;
        this.canvas.height = box.height * k;
        const columns = box.width < 700 ? 10 : 15;
        const rows = this.seats / columns;
        const w = sheet.width / columns;
        const h = sheet.height / rows;
        const top = sheet.top - box.top;
        Object.assign(this, { k, w, h, top, W: sheet.width, H: sheet.height });

        // The same room every time: a small generator with a fixed seed, not Math.random().
        let seed = 11;
        const random = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
        const before = this.tickets;
        this.tickets = Array.from({ length: this.seats }, (_, i) => {
            const column = i % columns;
            const row = Math.floor(i / columns);
            const dx = (column + 0.5) / columns - 0.5;
            const dy = (row + 0.5) / rows - 0.5;
            // Where there is no room for a heap (a tablet) the torn ones drop out of the picture.
            // The ones that tear are never at the edge.
            return {
                x: column * w,
                y: top + row * h,
                tear: random() + (dy < -0.36 || dy > 0.42 ? 0.7 : 0) + (Math.abs(dx) > 0.44 ? 0.7 : 0),
                fallen: before ? before[i].fallen : 0,
                waited: 0,
                delay: random(),
                spin: (random() - 0.5) * 1.5,
                hx: (heap.width ? heap.left - box.left : column * w) + heap.width * (0.5 + (random() - 0.5) * 0.62),
                hy: (heap.width ? heap.top - box.top : box.height + 2 * h) + heap.height * (0.5 + (random() - 0.5) * 0.62),
            };
        });
        [...this.tickets].sort((a, b) => a.tear - b.tear).forEach((ticket, i) => {
            ticket.tears = i;
            ticket.hy += heap.height * (0.2 - (i / 21) * 0.34);
        });
        this.tint(this.colours);
    }

    /** The photograph, printed in the light of the sign. */
    tint(colours) {
        this.colours = colours;
        if (!this.tickets) {
            return;
        }
        const { W, H, k, image } = this;
        const zoom = Math.max(W / image.naturalWidth, H / image.naturalHeight);
        const print = (develop) => {
            const canvas = document.createElement('canvas');
            const x = canvas.getContext('2d');
            canvas.width = W * k;
            canvas.height = H * k;
            x.scale(k, k);
            x.drawImage(image, (W - image.naturalWidth * zoom) / 2, (H - image.naturalHeight * zoom) * 0.62, image.naturalWidth * zoom, image.naturalHeight * zoom);
            develop(x, (how, strength, fill) => {
                x.globalCompositeOperation = how;
                x.globalAlpha = strength;
                x.fillStyle = fill;
                x.fillRect(0, 0, W, H);
            });
            return canvas;
        };
        const fade = (gradient, ...stops) => {
            stops.forEach(([at, colour]) => gradient.addColorStop(at, colour));
            return gradient;
        };
        this.bright = print((x, wash) => {
            const light = fade(x.createLinearGradient(0, 0, W, 0), [0, colours[0]], [1, colours[1]]);
            wash('color', 0.74, light);
            wash('color-dodge', 0.5, '#8a8a8a');
            wash('soft-light', 0.45, '#fff');
            wash('soft-light', 1, fade(x.createRadialGradient(W / 2, -H * 0.2, 0, W / 2, -H * 0.2, W * 0.62), [0, 'rgba(255,255,255,.55)'], [1, 'rgba(255,255,255,0)']));
            wash('overlay', 0.34, light);
            wash('multiply', 1, fade(x.createLinearGradient(0, 0, 0, H), [0.45, '#fff'], [1, '#7d8494']));
        });
        this.dirty = true;
    }

    /** A ticket's outline around the origin, with a half round bitten out of each end. */
    outline(x) {
        const bite = this.h * 0.13;
        const gap = Math.max(0.7, this.h * 0.03);
        const left = -this.w / 2 + gap;
        const top = -this.h / 2 + gap;
        x.beginPath();
        x.moveTo(left, top);
        x.lineTo(-left, top);
        x.lineTo(-left, -bite);
        x.arc(-left, 0, bite, -Math.PI / 2, Math.PI / 2, true);
        x.lineTo(-left, -top);
        x.lineTo(left, -top);
        x.lineTo(left, bite);
        x.arc(left, 0, bite, Math.PI / 2, -Math.PI / 2, true);
        x.closePath();
    }

    /** Moves every ticket on by dt. Returns whether any of them changed. */
    step(dt) {
        let changed = this.dirty;
        this.tickets.forEach((ticket) => {
            const fallen = ticket.tears < this.gone ? 1 : 0;
            if (ticket.fallen === fallen) {
                ticket.waited = 0;
                return;
            }
            ticket.waited += dt;
            if (this.still) {
                ticket.fallen = fallen;
            } else if (ticket.waited > ticket.delay * 0.55) {
                ticket.fallen = clamp(ticket.fallen + Math.sign(fallen - ticket.fallen) * dt * (fallen ? 0.95 : 1.5), 0, 1);
            }
            changed = true;
        });
        this.dirty = false;

        return changed;
    }

    draw(dt) {
        if (this.stale) {
            this.size();
        }
        if (!this.tickets || !this.step(dt)) {
            return;
        }
        const { context: x, k, w, h, top } = this;
        const paste = (ticket) => {
            x.drawImage(this.bright, ticket.x * k, (ticket.y - top) * k, w * k, h * k, -w / 2, -h / 2, w, h);
        };
        x.setTransform(k, 0, 0, k, 0, 0);
        x.clearRect(0, 0, this.canvas.width, this.canvas.height);

        this.tickets.filter((ticket) => ticket.fallen === 0).forEach((ticket) => {
            x.save();
            x.translate(ticket.x + w / 2, ticket.y + h / 2);
            this.outline(x);
            x.clip();
            paste(ticket);
            x.restore();
        });

        // Sideways first, inside the picture, then straight down: a ticket never crosses the words.
        this.tickets.filter((ticket) => ticket.fallen > 0).sort((a, b) => a.tears - b.tears).forEach((ticket) => {
            const p = ticket.fallen;
            const across = ease(clamp(p / 0.62, 0, 1));
            const down = clamp((p - 0.55) / 0.45, 0, 1);
            const lift = Math.sin(Math.min(1, p / 0.62) * Math.PI) * h * 0.5;
            const size = 1 + 0.25 * Math.sin(p * Math.PI) - 0.12 * p;
            x.save();
            x.translate(mix(ticket.x + w / 2, ticket.hx, across), mix(ticket.y + h / 2, ticket.hy, down * down) - lift);
            x.rotate(ticket.spin * ease(p) + (p < 1 ? Math.sin(p * 9 + ticket.delay * 6) * 0.25 * (1 - p) : 0));
            x.scale(size * (1 - 0.3 * Math.sin(p * 7) * (1 - p)), size);
            this.outline(x);
            x.shadowColor = 'rgba(0,0,0,.75)';
            x.shadowBlur = 14 * k;
            x.fillStyle = '#000';
            x.fill();
            x.shadowBlur = 0;
            x.clip();
            paste(ticket);
            x.restore();
        });
    }
}
