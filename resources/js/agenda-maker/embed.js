/**
 * "Copy for your website": the agenda as one block of HTML that a website builder's HTML box takes
 * as it is. Every style is inline (no stylesheet, no script, no font file and no frame), in the
 * colours and type of the visitor's look (styles.js lookVars()), so it looks like the agenda
 * wherever it is pasted and keeps working with nothing loaded from anywhere. It ends with a small
 * "Made with Event Schedule" link to the tool.
 *
 *   toHtml(state, look, { siteUrl, locale, zoneNote })  // '<div ...>...</div>'
 *
 * Everything the visitor typed is escaped (escapeHtml), so a title can never become markup on the
 * site it is pasted into. Pure and DOM-free: EventAgendaMakerModulesTest runs it in Node.
 */

import { dayDate, formatDate, formatLength, formatTime, hasContent, resolve } from './agenda.js';
import { lookVars, paperDirection } from './styles.js';

export function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

const KIND = { agenda: 'Agenda', itinerary: 'Itinerary', runofshow: 'Run of show', grid: 'Program' };

/** A style attribute from an object, with quotes in font names made safe for the attribute. */
function css(rules) {
    return Object.entries(rules)
        .filter(([, v]) => v !== null && v !== undefined && v !== '')
        .map(([k, v]) => `${k}:${String(v).replace(/"/g, "'")}`)
        .join(';');
}

/**
 * @param {object} state  the editor's state (agenda.js)
 * @param {object} look   the visitor's look (styles.js)
 * @param {{ siteUrl?: string, locale?: string, zoneNote?: string }} [options]
 * @returns {string}
 */
export function toHtml(state, look, options = {}) {
    const v = lookVars(look);
    const show = look.show || {};
    const ink = '#15171c';
    const quiet = '#4b5563';
    const rule = '#e5e7eb';
    const dir = paperDirection(state);
    const clock = state.clock;
    const t = (m) => formatTime(m, clock);
    const out = [];

    out.push(`<div dir="${dir}" style="${css({
        'max-width': '720px', margin: '0 auto', padding: '28px', background: v['--am-paper'], color: ink,
        'font-family': v['--am-body'], 'font-size': '15px', 'line-height': '1.5', 'border-radius': '12px',
        border: `1px solid ${rule}`, 'box-sizing': 'border-box',
    })}">`);

    out.push(`<p style="${css({ margin: '0 0 4px', color: v['--am-accent-ink'], 'font-size': '12px', 'font-weight': '700', 'letter-spacing': '.12em', 'text-transform': 'uppercase' })}">${escapeHtml(KIND[state.layout] || 'Agenda')}</p>`);
    if (String(state.name || '').trim()) {
        out.push(`<h2 style="${css({ margin: '0', 'font-family': v['--am-display'], 'font-size': '30px', 'line-height': '1.15', color: ink })}">${escapeHtml(state.name.trim())}</h2>`);
    }
    const first = formatDate(dayDate(state.date, 1), options.locale);
    const days = Math.max(1, parseInt(state.days, 10) || 1);
    const dateLine = first
        ? (days > 1 ? `${first} to ${formatDate(dayDate(state.date, days), options.locale)}` : first)
        : (days > 1 ? `${days} days` : '');
    if (dateLine) {
        out.push(`<p style="${css({ margin: '6px 0 0', color: quiet })}">${escapeHtml(dateLine)}</p>`);
    }
    if (options.zoneNote) {
        out.push(`<p style="${css({ margin: '2px 0 0', color: quiet, 'font-size': '13px' })}">${escapeHtml(options.zoneNote)}</p>`);
    }
    out.push(`<div style="${css({ height: '4px', width: '56px', background: v['--am-accent-line'], margin: '16px 0 8px', 'border-radius': '2px' })}"></div>`);

    resolve(state).forEach((group) => {
        const rows = group.rows.filter(hasContent);
        if (!rows.length) {
            return;
        }
        if (days > 1 || state.layout === 'itinerary') {
            const when = formatDate(dayDate(state.date, group.day), options.locale, false);
            out.push(`<h3 style="${css({ margin: '20px 0 4px', 'font-size': '13px', 'font-weight': '700', 'letter-spacing': '.08em', 'text-transform': 'uppercase', color: ink })}">Day ${group.day}${when ? ` <span style="${css({ 'font-weight': '400', color: quiet, 'text-transform': 'none', 'letter-spacing': '0' })}">${escapeHtml(when)}</span>` : ''}</h3>`);
        }
        out.push(`<table role="presentation" style="${css({ width: '100%', 'border-collapse': 'collapse' })}">`);
        rows.forEach((r, i) => {
            const time = r.startMin === null ? '' : t(r.startMin);
            const end = show.end !== false && r.endMin !== null ? `to ${t(r.endMin)}` : '';
            const meta = [
                show.track !== false ? (r.track || '').trim() : '',
                show.who !== false ? r.who.trim() : '',
                show.where !== false ? r.where.trim() : '',
            ].filter(Boolean);
            const number = state.layout === 'runofshow' ? `${i + 1}. ` : '';
            const length = state.layout === 'runofshow' && r.length ? ` (${formatLength(r.length)})` : '';
            out.push(`<tr><td style="${css({ padding: '10px 14px 10px 0', 'vertical-align': 'top', width: '110px', 'border-bottom': `1px solid ${rule}`, 'white-space': 'nowrap' })}" dir="ltr">`
                + `<span style="${css({ 'font-weight': '700', color: v['--am-accent-ink'] })}">${escapeHtml(time)}</span>`
                + (end ? `<br><span style="${css({ 'font-size': '12px', color: quiet })}">${escapeHtml(end)}</span>` : '')
                + `</td><td style="${css({ padding: '10px 0', 'vertical-align': 'top', 'border-bottom': `1px solid ${rule}` })}">`
                + `<strong style="${css({ 'font-family': v['--am-display'], 'font-size': '16px' })}">${escapeHtml(number)}${escapeHtml(r.title.trim() || 'Untitled')}${escapeHtml(length)}</strong>`
                + (meta.length ? `<br><span style="${css({ 'font-size': '13px', color: quiet })}">${meta.map(escapeHtml).join(' &middot; ')}</span>` : '')
                + (show.note !== false && r.note.trim() ? `<br><span style="${css({ 'font-size': '13px', color: quiet, 'white-space': 'pre-line' })}">${escapeHtml(r.note.trim())}</span>` : '')
                + '</td></tr>');
        });
        out.push('</table>');
    });

    if (options.siteUrl) {
        out.push(`<p style="${css({ margin: '18px 0 0', 'font-size': '12px', color: quiet, 'text-align': 'end' })}">Made with <a href="${escapeHtml(options.siteUrl)}" style="${css({ color: v['--am-accent-ink'] })}">Event Schedule</a></p>`);
    }
    out.push('</div>');

    return out.join('\n');
}
