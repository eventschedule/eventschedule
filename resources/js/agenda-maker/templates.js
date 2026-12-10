/**
 * Starter agendas for the event agenda maker: eight kinds of event, each filled with the sort of
 * items that event really has, so a visitor edits rather than types from nothing.
 *
 *   TEMPLATES                 // [{ id, name, description, layout, days, clock, rows }]
 *   templateState('wedding')  // a full editor state (agenda.js shape) with fresh row ids
 *   blank()                   // an empty editor state
 *
 * Rows use agenda.js's shape: `day`, `start` ('HH:MM', or '' to follow on from the row above),
 * `duration` (minutes, as text), `title`, `who`, `where`, `note`. The conference adds `track`,
 * because its afternoon runs two rooms side by side; rows that run in parallel each carry a typed
 * start, since a follow-on time would put the second track after the first.
 */

import { blankRow, defaultClock, newId } from './agenda.js';

const r = (day, start, duration, title, who = '', where = '', note = '', track = '') => {
    const row = { day, start, duration: duration ? String(duration) : '', title, who, where, note };
    if (track) {
        row.track = track;
    }

    return row;
};

export const TEMPLATES = [
    {
        id: 'conference',
        name: 'Conference',
        description: 'A one-day conference with keynotes, two tracks of talks and a closing panel.',
        layout: 'agenda',
        days: 1,
        eventName: 'Future of Local Media Summit',
        rows: [
            r(1, '08:00', 60, 'Registration and breakfast', '', 'Lobby', 'Badges are sorted by last name.'),
            r(1, '09:00', 15, 'Welcome and housekeeping', 'Maya Okafor, program chair', 'Main hall'),
            r(1, '09:15', 45, 'Keynote: What readers will pay for in 2027', 'Daniel Brooks', 'Main hall'),
            r(1, '10:00', 30, 'Coffee break', '', 'Lobby'),
            r(1, '10:30', 45, 'Building a membership program from zero', 'Lena Fischer', 'Room A', '', 'Revenue'),
            r(1, '10:30', 45, 'Verification tools every newsroom can afford', 'Tomas Ruiz', 'Room B', '', 'Newsroom'),
            r(1, '11:15', 45, 'Events as a revenue line: three case studies', 'Aisha Rahman', 'Room A', '', 'Revenue'),
            r(1, '11:15', 45, 'Covering local elections with a team of four', 'Grace Liu', 'Room B', '', 'Newsroom'),
            r(1, '12:00', 60, 'Lunch', '', 'Terrace', 'Vegetarian and gluten-free plates are labeled.'),
            r(1, '13:00', 45, 'Pricing experiments that worked, and two that did not', 'Owen Park', 'Room A', '', 'Revenue'),
            r(1, '13:00', 45, 'Workshop: writing headlines for search and for people', 'Priya Nair', 'Room B', 'Bring a laptop.', 'Newsroom'),
            r(1, '13:45', 15, 'Room change', ''),
            r(1, '14:00', 60, 'Panel: Where local news goes next', 'Moderated by Maya Okafor', 'Main hall'),
            r(1, '15:00', 15, 'Closing remarks and thank yous', 'Maya Okafor', 'Main hall'),
            r(1, '15:15', 90, 'Reception', '', 'Terrace', 'Two drink tickets are in your badge holder.'),
        ],
    },
    {
        id: 'wedding',
        name: 'Wedding day',
        description: 'The day from getting ready to the last dance, for the couple, the family and the vendors.',
        layout: 'itinerary',
        days: 1,
        eventName: 'Alex and Jordan\'s Wedding',
        rows: [
            r(1, '10:00', 150, 'Hair and makeup', 'Wedding party', 'Bridal suite', 'Breakfast is delivered to the suite.'),
            r(1, '', 30, 'Photographer arrives for getting-ready photos', 'Photographer', 'Bridal suite'),
            r(1, '13:00', 45, 'First look and couple portraits', 'Alex, Jordan, photographer', 'Rose garden'),
            r(1, '', 45, 'Family and wedding party photos', '', 'Front steps', 'Shot list is with the photographer.'),
            r(1, '15:00', 30, 'Guests arrive and are seated', 'Ushers', 'Garden lawn'),
            r(1, '', 30, 'Ceremony', 'Officiant: Rev. Helen Marsh', 'Garden lawn'),
            r(1, '', 60, 'Cocktail hour', '', 'Terrace', 'Lawn games are set up by the fountain.'),
            r(1, '17:00', 15, 'Grand entrance', 'DJ', 'Ballroom'),
            r(1, '', 60, 'Dinner is served', '', 'Ballroom'),
            r(1, '', 20, 'Toasts', 'Maid of honor, best man, parents', 'Ballroom'),
            r(1, '', 10, 'First dance', '', 'Ballroom'),
            r(1, '', 15, 'Cake cutting', '', 'Ballroom'),
            r(1, '', 150, 'Dancing', 'DJ', 'Ballroom'),
            r(1, '', 15, 'Sparkler send-off', '', 'Front drive', 'Sparklers are handed out during the last song.'),
        ],
    },
    {
        id: 'workshop',
        name: 'Workshop',
        description: 'A half-day hands-on workshop with short teaching blocks and time to practice.',
        layout: 'agenda',
        days: 1,
        eventName: 'Hands-on Data Visualization Workshop',
        rows: [
            r(1, '09:00', 15, 'Arrival, wifi and setup check', 'Workshop team', 'Studio 2'),
            r(1, '', 15, 'Introductions and goals for the morning', 'Hannah Cole'),
            r(1, '', 30, 'Choosing the right chart for the question', 'Hannah Cole', '', 'Slides are shared after the session.'),
            r(1, '', 45, 'Exercise 1: redesign a cluttered chart', 'Work in pairs', '', 'Starter files are in the shared folder.'),
            r(1, '', 15, 'Break'),
            r(1, '', 30, 'Color, labels and accessibility', 'Marcus Webb'),
            r(1, '', 45, 'Exercise 2: build a chart from a real dataset', 'Work on your own data or ours'),
            r(1, '', 20, 'Show and tell', 'Volunteers'),
            r(1, '', 10, 'Wrap-up and next steps', 'Hannah Cole'),
        ],
    },
    {
        id: 'festival',
        name: 'Festival',
        description: 'A three-day music festival with gate times, stage sets and late shows.',
        layout: 'agenda',
        days: 3,
        eventName: 'Riverside Summer Festival',
        rows: [
            r(1, '16:00', 60, 'Gates open', '', 'Main gate', 'Wristband exchange at the box office.'),
            r(1, '17:00', 45, 'The Lantern Club', '', 'Main stage'),
            r(1, '18:15', 60, 'Mira Sol', '', 'Main stage'),
            r(1, '19:45', 75, 'Northbound Trains', '', 'Main stage'),
            r(1, '21:30', 90, 'Headliner: The Harbor Lights', '', 'Main stage'),
            r(2, '12:00', 60, 'Gates open', '', 'Main gate'),
            r(2, '13:00', 60, 'Family hour: drumming circle', 'Rhythm Roots', 'Meadow tent', 'All ages, instruments provided.'),
            r(2, '14:30', 45, 'Juniper and the Wolves', '', 'Main stage'),
            r(2, '16:00', 60, 'Casa Verde', '', 'Main stage'),
            r(2, '17:30', 60, 'Songwriters in the round', 'Three local writers', 'Meadow tent'),
            r(2, '19:00', 75, 'Static Bloom', '', 'Main stage'),
            r(2, '21:00', 90, 'Headliner: Velvet Coast', '', 'Main stage'),
            r(2, '23:00', 90, 'Late show: DJ set', 'DJ Okon', 'Night tent'),
            r(3, '11:00', 60, 'Gates open', '', 'Main gate'),
            r(3, '11:30', 60, 'Sunday brunch session', 'The Porch Pickers', 'Meadow tent'),
            r(3, '13:30', 60, 'Paper Kites Club', '', 'Main stage'),
            r(3, '15:00', 75, 'Amara Quinn', '', 'Main stage'),
            r(3, '17:00', 90, 'Closing set: The River Kings', '', 'Main stage', 'The last shuttle to town leaves an hour after the final set.'),
        ],
    },
    {
        id: 'retreat',
        name: 'Retreat',
        description: 'A two-day team or wellness retreat with sessions, meals and time outdoors.',
        layout: 'itinerary',
        days: 2,
        eventName: 'Spring Leadership Retreat',
        rows: [
            r(1, '10:00', 60, 'Arrival and room check-in', '', 'Main lodge'),
            r(1, '', 30, 'Welcome circle', 'Facilitator: Nora Patel', 'Fireside room'),
            r(1, '', 60, 'Lunch', '', 'Dining hall'),
            r(1, '', 90, 'Session 1: Where we are and where we are going', 'Nora Patel', 'Fireside room'),
            r(1, '', 30, 'Break', '', '', 'Tea and fruit on the porch.'),
            r(1, '', 90, 'Guided hike to the lookout', 'Trail guide', 'Meet at the trailhead', 'Wear walking shoes; water bottles provided.'),
            r(1, '18:30', 90, 'Dinner', '', 'Dining hall'),
            r(1, '', 60, 'Campfire and open conversation', '', 'Fire pit'),
            r(2, '07:30', 30, 'Optional morning yoga', 'Sam Ito', 'Lakeside deck'),
            r(2, '08:00', 60, 'Breakfast', '', 'Dining hall'),
            r(2, '', 90, 'Session 2: Priorities for the next six months', 'Nora Patel', 'Fireside room'),
            r(2, '', 15, 'Break'),
            r(2, '', 60, 'Session 3: Commitments and owners', 'Small groups', 'Breakout rooms'),
            r(2, '', 60, 'Lunch and closing reflections', '', 'Dining hall'),
            r(2, '', 30, 'Check-out and departures', '', 'Main lodge', 'The shuttle to the station leaves from the lodge door.'),
        ],
    },
    {
        id: 'church-service',
        name: 'Church service',
        description: 'A Sunday service run of show with cues for the band, readers and tech team.',
        layout: 'runofshow',
        days: 1,
        eventName: 'Sunday Morning Service',
        rows: [
            r(1, '10:00', 5, 'Prelude', 'Worship band', 'Stage', 'House lights to half one minute before.'),
            r(1, '', 5, 'Welcome and announcements', 'Pastor Ruth Daniels', 'Lectern', 'Announcement slides on screen.'),
            r(1, '', 12, 'Opening songs', 'Worship band', 'Stage', 'Lyrics on screen; two songs.'),
            r(1, '', 5, 'Prayer', 'Elder James Moore', 'Lectern'),
            r(1, '', 5, 'Scripture reading', 'Youth reader', 'Lectern', 'Reading on screen; handheld mic.'),
            r(1, '', 5, 'Children dismissed to Sunday school', '', '', 'Kids walk out during the song.'),
            r(1, '', 30, 'Sermon', 'Pastor Ruth Daniels', 'Lectern', 'Clicker for slides; lapel mic.'),
            r(1, '', 8, 'Response song and offering', 'Worship band', 'Stage', 'Offering baskets from the back.'),
            r(1, '', 3, 'Benediction', 'Pastor Ruth Daniels', 'Lectern'),
            r(1, '', 5, 'Postlude', 'Worship band', 'Stage', 'House lights to full.'),
        ],
    },
    {
        id: 'school-day',
        name: 'School day',
        description: 'A class timetable for one school day, with lessons, breaks and lunch.',
        layout: 'agenda',
        days: 1,
        eventName: 'Year 6 Timetable',
        rows: [
            r(1, '08:30', 15, 'Registration', 'Ms. Alvarez', 'Room 12'),
            r(1, '', 60, 'Mathematics: fractions and decimals', 'Ms. Alvarez', 'Room 12'),
            r(1, '', 60, 'English: persuasive writing', 'Mr. Thompson', 'Room 12'),
            r(1, '', 20, 'Morning break', '', 'Playground'),
            r(1, '', 45, 'Science: the water cycle', 'Dr. Mensah', 'Science lab', 'Lab coats on hooks by the door.'),
            r(1, '', 45, 'History: ancient Egypt', 'Mr. Thompson', 'Room 12'),
            r(1, '', 45, 'Lunch', '', 'Canteen'),
            r(1, '', 45, 'Physical education', 'Coach Rivera', 'Sports hall', 'Bring PE kit.'),
            r(1, '', 45, 'Art: printmaking', 'Ms. Kowalski', 'Art room'),
            r(1, '', 15, 'Story time and dismissal', 'Ms. Alvarez', 'Room 12'),
        ],
    },
    {
        id: 'team-meeting',
        name: 'Team meeting',
        description: 'A focused one-hour team meeting with updates, one big decision and clear actions.',
        layout: 'agenda',
        days: 1,
        eventName: 'Weekly Product Team Meeting',
        rows: [
            r(1, '10:00', 5, 'Check-in', 'Everyone', 'Meeting room 3 and video call'),
            r(1, '', 10, 'Last week\'s action items', 'Chair: Leah Kim', '', 'Owners say done, blocked or moved.'),
            r(1, '', 15, 'Metrics review', 'Ravi Shah', '', 'Dashboard link in the calendar invite.'),
            r(1, '', 20, 'Decision: launch date for the new onboarding', 'Leah Kim', '', 'Two options in the pre-read; we leave with one date.'),
            r(1, '', 5, 'Shout-outs', 'Everyone'),
            r(1, '', 5, 'Actions and owners', 'Note taker: Ben Torres', '', 'Notes go out within the hour.'),
        ],
    },
];

/** The template with this id, or null. */
export function findTemplate(id) {
    return TEMPLATES.find((t) => t.id === id) || null;
}

/**
 * A template as a full editor state, ready to load. Every row gets a fresh id, so loading the
 * same template twice gives two independent agendas.
 *
 * @param {string} id
 * @param {{ clock?: '12'|'24', date?: string }} [options]  clock defaults to the visitor's locale
 * @returns {object|null}
 */
export function templateState(id, options = {}) {
    const t = findTemplate(id);
    if (!t) {
        return null;
    }

    return {
        name: t.eventName,
        date: /^\d{4}-\d{2}-\d{2}$/.test(options.date || '') ? options.date : '',
        days: t.days,
        layout: t.layout,
        clock: options.clock === '24' || options.clock === '12' ? options.clock : defaultClock(),
        rows: t.rows.map((row) => ({ ...row, id: newId() })),
    };
}

/** An empty editor state: no name, one day, one empty row. */
export function blank(options = {}) {
    return {
        name: '',
        date: '',
        days: 1,
        layout: options.layout || 'agenda',
        clock: options.clock === '24' || options.clock === '12' ? options.clock : defaultClock(),
        rows: [blankRow(1)],
    };
}
