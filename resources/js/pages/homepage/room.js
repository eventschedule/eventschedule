/*
 * The homepage's room: a photograph of an audience, perforated into tickets. The share of them that
 * a platform's fees come to tears out and falls away.
 */
import { clamp } from '../../lit-sign.js';

export class Room {
    /** @param options canvas, stage (where the photograph lies), image, colour, still */
    constructor(options) {
        Object.assign(this, options);
        this.context = this.canvas.getContext('2d');
        this.share = 0;
        this.stale = true;
    }

    size() {
        const { width: W, height: H } = this.stage.getBoundingClientRect();
        if (!W || !this.image.naturalWidth) {
            return;
        }
        this.stale = false;
        const k = Math.min(2, Math.max(1.25, window.devicePixelRatio || 1));
        this.canvas.width = W * k;
        this.canvas.height = H * k;
        const columns = W < 700 ? 10 : 15;
        const rows = 10;
        Object.assign(this, { k, W, H, w: W / columns, h: H / rows });

        // The same room every time: a small generator with a fixed seed, not Math.random().
        let seed = 11;
        const random = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
        const before = this.tickets;
        this.tickets = Array.from({ length: columns * rows }, (_, i) => ({
            x: (i % columns) * this.w,
            y: Math.floor(i / columns) * this.h,
            tear: random(),
            fallen: before && before[i] ? before[i].fallen : 0,
            waited: 0,
            delay: random(),
            spin: (random() - 0.5) * 1.5,
        }));
        [...this.tickets].sort((a, b) => a.tear - b.tear).forEach((ticket, i) => { ticket.tears = i; });
        this.tint(this.colour);
    }

    /** The photograph, printed in one colour: as the stylesheet has it until the script is here. */
    tint(colour) {
        this.colour = colour;
        if (!this.tickets) {
            return;
        }
        const { W, H, k, image } = this;
        const zoom = Math.max(W / image.naturalWidth, H / image.naturalHeight);
        const canvas = document.createElement('canvas');
        const x = canvas.getContext('2d');
        canvas.width = W * k;
        canvas.height = H * k;
        x.scale(k, k);
        x.drawImage(image, (W - image.naturalWidth * zoom) / 2, (H - image.naturalHeight * zoom) * 0.62, image.naturalWidth * zoom, image.naturalHeight * zoom);
        [['saturation', 1, '#808080'], ['color-dodge', 1, '#666'], ['soft-light', 0.75, '#fff'], ['multiply', 1, colour]].forEach(([how, strength, fill]) => {
            x.globalCompositeOperation = how;
            x.globalAlpha = strength;
            x.fillStyle = fill;
            x.fillRect(0, 0, W, H);
        });
        this.print = canvas;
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
        const gone = Math.round(clamp(this.share, 0, 1) * this.tickets.length);
        let changed = this.dirty;
        this.tickets.forEach((ticket) => {
            const fallen = ticket.tears < gone ? 1 : 0;
            if (ticket.fallen === fallen) {
                ticket.waited = 0;
                return;
            }
            ticket.waited += dt;
            if (this.still) {
                ticket.fallen = fallen;
            } else if (ticket.waited > ticket.delay * 0.45) {
                ticket.fallen = clamp(ticket.fallen + Math.sign(fallen - ticket.fallen) * dt * (fallen ? 1.1 : 1.6), 0, 1);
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
        const { context: x, k, w, h, H } = this;
        x.setTransform(k, 0, 0, k, 0, 0);
        x.clearRect(0, 0, this.canvas.width, this.canvas.height);
        const place = (ticket, y, turn, shade) => {
            x.save();
            x.translate(ticket.x + w / 2, y);
            x.rotate(turn);
            this.outline(x);
            if (shade) {
                x.shadowColor = 'rgba(0,0,0,.75)';
                x.shadowBlur = 14 * k;
                x.fill();
                x.shadowBlur = 0;
            }
            x.clip();
            x.drawImage(this.print, ticket.x * k, ticket.y * k, w * k, h * k, -w / 2, -h / 2, w, h);
            x.restore();
        };
        this.tickets.filter((ticket) => ticket.fallen === 0).forEach((ticket) => place(ticket, ticket.y + h / 2, 0));
        // Up a little as it tears off, then down out of the picture, over the ones that stay.
        this.tickets.filter((ticket) => ticket.fallen > 0 && ticket.fallen < 1).forEach((ticket) => {
            const p = ticket.fallen;
            place(ticket, ticket.y + h / 2 - Math.sin(p * Math.PI) * h * 0.5 + p * p * (H - ticket.y + h), ticket.spin * p, true);
        });
    }
}
