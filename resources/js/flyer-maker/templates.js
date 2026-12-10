/**
 * Starter flyers for the event flyer maker: six kinds of event, each with the words that kind of
 * flyer really carries and the design and colour that suit it, so a visitor edits rather than types
 * from nothing.
 *
 *   TEMPLATES                       // [{ id, name, description, design, accent, fields }]
 *   templateState('gig', previous)  // a full flyer state (flyer.js shape)
 *
 * The date is the next suitable day a few weeks out, so a template never prints a date in the past.
 * The size, the paper and the language of the date are the visitor's own and are kept. No DOM, so
 * the page test runs it in Node.
 */
import { emptyState } from './flyer.js';

export const TEMPLATES = [
    {
        id: 'gig',
        name: 'Gig',
        description: 'A band or a DJ in a bar or a club: photo-led, dark and loud.',
        design: 'gig',
        accent: '#d7263d',
        weekday: 6,
        fields: {
            title: 'The Night Owls',
            tagline: 'Live, with special guests Static Bloom',
            start: '21:00',
            venue: 'The Basement',
            address: '18 Mill Lane',
            price: '$12 advance, $15 at the door',
            line: 'Doors 8 PM. 18+.',
            host: 'Low Light Presents',
        },
    },
    {
        id: 'party',
        name: 'Party',
        description: 'A birthday, a launch or a night out: bright and full of color.',
        design: 'festival',
        accent: '#e84393',
        weekday: 6,
        fields: {
            title: 'Neon Summer Party',
            tagline: 'Dress code: glow',
            start: '20:00',
            end: '23:59',
            venue: 'Rooftop at The Grand',
            address: '500 Main Street',
            price: 'Free entry before 10 PM',
            line: 'DJ sets all night.',
            host: '',
        },
    },
    {
        id: 'workshop',
        name: 'Workshop',
        description: 'A class or a hands-on session: calm, clear and easy to read.',
        design: 'minimal',
        accent: '#0fa3b1',
        weekday: 3,
        fields: {
            title: 'Intro to Pottery',
            tagline: 'Make your first bowl on the wheel',
            start: '18:30',
            end: '20:30',
            venue: 'Riverside Studio',
            address: '42 Canal Road',
            price: '$35, materials included',
            line: 'Beginners welcome. 10 places.',
            host: 'Clay and Co.',
        },
    },
    {
        id: 'fundraiser',
        name: 'Fundraiser',
        description: 'A gala, a dinner or an auction for a good cause: framed and elegant.',
        design: 'elegant',
        accent: '#f2b705',
        weekday: 6,
        fields: {
            title: 'Spring Gala Dinner',
            tagline: 'An evening for the Riverside Food Bank',
            start: '19:00',
            venue: 'The Harbor Hall',
            address: '1 Pier Road',
            price: 'Tickets $60',
            line: 'Silent auction and live music.',
            host: 'Friends of Riverside',
        },
    },
    {
        id: 'meetup',
        name: 'Meetup',
        description: 'A talk, a networking night or a club meeting: clean and direct.',
        design: 'corporate',
        accent: '#2e6be6',
        weekday: 4,
        fields: {
            title: 'Product Design Meetup',
            tagline: 'Two short talks, then pizza and chat',
            start: '18:00',
            end: '20:00',
            venue: 'Hub Coworking',
            address: '77 Market Street',
            price: 'Free',
            line: 'Talks start at 6:30 PM.',
            host: 'Design Circle',
        },
    },
    {
        id: 'market',
        name: 'Market',
        description: 'A market, a fair or a sale: warm and friendly.',
        design: 'retro',
        accent: '#2bb673',
        weekday: 0,
        fields: {
            title: 'Sunday Makers Market',
            tagline: 'Local food, crafts and vintage finds',
            start: '10:00',
            end: '15:00',
            venue: 'Town Square',
            address: '',
            price: 'Free entry',
            line: 'Over 40 stalls. Dogs welcome.',
            host: 'Old Town Traders',
        },
    },
];

export function findTemplate(id) {
    return TEMPLATES.find((t) => t.id === id) || null;
}

/** The first `weekday` (0 is Sunday) at least `weeks` weeks after `from`, as YYYY-MM-DD. */
export function upcoming(weekday, from = new Date(), weeks = 2) {
    const d = new Date(from.getFullYear(), from.getMonth(), from.getDate() + weeks * 7);
    d.setDate(d.getDate() + ((weekday - d.getDay() + 7) % 7));

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** A flyer started from a template, keeping the visitor's size, paper and language of the date. */
export function templateState(id, previous = null, from = new Date()) {
    const t = findTemplate(id);
    if (!t) {
        return null;
    }

    return {
        ...emptyState(previous),
        ...t.fields,
        date: upcoming(t.weekday, from),
        design: t.design,
        accent: t.accent,
        fonts: 'auto',
    };
}
