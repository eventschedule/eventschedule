<?php

namespace Tests\Support;

/**
 * Good requests kept aside (app:try-setup --held): what the reader is told was never written or changed
 * for the sake of one of these, so how many come out right is how well it reads a stranger. In the
 * shape of SetupWishes. One that is looked at and worked on belongs there from then on, and another is
 * written in its place.
 */
final class SetupWishesHeld
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $evening = SetupWishes::day(40, 'Y-m-d');
        $matinee = SetupWishes::day(41, 'Y-m-d');

        return [
            'arabic_evening' => [
                'words' => 'أمسية شعرية في دبي يوم '.SetupWishes::day(30, 'd/m/Y').' الساعة الثامنة مساء، في مكتبة المرسى، الدخول مجاني لكن لازم تحجز مكانك.',
                'wants' => ['language' => 'ar', 'timezone' => 'Asia/Dubai', 'events' => 1, 'event' => [['name' => 'شعر', 'repeats' => null, 'date' => SetupWishes::day(30, 'Y-m-d'), 'time' => '20:00', 'price' => 0, 'signup' => true, 'place.name' => 'المرسى']]],
            ],
            'spanish' => [
                'words' => 'Taller de cerámica en Valencia, los martes y jueves de 18 a 20 h, 25 euros, ocho plazas, con inscripción previa. Hasta el 29 de junio.',
                'wants' => ['language' => 'es', 'timezone' => 'Europe/Madrid', 'clock' => 24, 'events' => 1, 'event' => [['name' => 'cerámica', 'repeats' => 'weekly', 'days' => [2, 4], 'time' => '18:00', 'minutes' => 120, 'until' => SetupWishes::next(6, 29), 'price' => 25, 'currency' => 'EUR', 'signup' => true, 'places' => 8]]],
                'then' => ['words' => 'Ya no los jueves, solo los martes. Y añade un taller de torno los sábados a las 11.', 'wants' => ['events' => 2, 'event' => [
                    ['name' => 'cerámica', 'days' => [2], 'time' => '18:00', 'price' => 25, 'places' => 8], ['name' => 'torno', 'repeats' => 'weekly', 'days' => [6], 'time' => '11:00'],
                ]]],
            ],
            'french' => [
                'words' => 'Concerts de jazz au Caveau des Tilleuls à Nantes, le dernier vendredi du mois à 21h, quatorze euros.',
                'wants' => ['language' => 'fr', 'timezone' => 'Europe/Paris', 'clock' => 24, 'notes' => ['last_week'], 'events' => 1, 'event' => [['name' => 'jazz', 'repeats' => 'monthly_weekday', 'days' => [5], 'week' => 4, 'time' => '21:00', 'price' => 14, 'currency' => 'EUR']]],
            ],
            'russian' => [
                'words' => 'Киноклуб в Риге, каждую среду в 19:30, вход свободный. После фильма обсуждение.',
                'wants' => ['language' => 'ru', 'timezone' => 'Europe/Riga', 'clock' => 24, 'events' => 1, 'event' => [['name' => 'кино', 'repeats' => 'weekly', 'days' => [3], 'time' => '19:30', 'price' => 0]]],
            ],
            'portuguese_of_portugal' => [
                'words' => 'Aulas de dança de salão no Porto, às segundas e quartas às 21h, 8 euros cada aula. É preciso inscrever-se antes. Estamos ao pé da estação.',
                'wants' => ['language' => 'pt-PT', 'timezone' => 'Europe/Lisbon', 'events' => 1, 'event' => [['name' => 'dança', 'repeats' => 'weekly', 'days' => [1, 3], 'time' => '21:00', 'price' => 8, 'currency' => 'EUR', 'signup' => true]]],
            ],
            'hebrew_and_english' => [
                'words' => 'Open Mic בבר הגג בחיפה, כל יום חמישי ב-21:00, כניסה חופשית. מי שרוצה לנגן, please sign up מראש.',
                'wants' => ['language' => 'he', 'timezone' => 'Asia/Jerusalem', 'clock' => 24, 'events' => 1, 'event' => [['name' => ['open mic', 'אופן'], 'repeats' => 'weekly', 'days' => [4], 'time' => '21:00', 'price' => 0]]],
            ],
            'a_photographed_timetable' => [
                'words' => 'this is on our door, can you put it online? Gym is called Ironbark',
                'picture' => ['photo' => true, 'turned' => 8, 'lines' => [['CLASSES', 44, 0], ['Monday   6.00 pm   Boxing   45 min', 26, 20], ['Tuesday   7.15 am   Spin   30 min', 26, 20], ['Thursday   6.00 pm   Boxing   45 min', 26, 20], ['Friday   12.30 pm   Stretch   30 min', 26, 20]]],
                // Boxing on two days at one time may be one row or two.
                'wants' => ['name' => 'Ironbark', 'clock' => 12, 'event' => [
                    ['name' => 'boxing', 'repeats' => 'weekly', 'time' => '18:00', 'minutes' => 45], ['name' => 'spin', 'repeats' => 'weekly', 'days' => [2], 'time' => '07:15', 'minutes' => 30], ['name' => 'stretch', 'repeats' => 'weekly', 'days' => [5], 'time' => '12:30', 'minutes' => 30],
                ]],
            ],
            'a_flyer_with_two_dates' => [
                'words' => 'our spring play',
                'picture' => ['lines' => [['THE PAPER MOON', 56, 0], ['a play in two acts', 24, 60], [SetupWishes::day(40, 'l j F').', 19:30', 32, 0], [SetupWishes::day(41, 'l j F').', 15:00', 32, 0], ['Assembly Rooms, Ludlow', 30, 0], ['£9 / children £5', 30, 0]]],
                'wants' => ['timezone' => 'Europe/London', 'clock' => 24, 'events' => 2, 'event' => [
                    ['name' => 'paper moon', 'repeats' => null, 'date' => $evening, 'time' => '19:30', 'price' => 9, 'currency' => 'GBP', 'place.name' => 'Assembly', 'place.city' => 'Ludlow'], ['name' => 'paper moon', 'date' => $matinee, 'time' => '15:00', 'price' => 9],
                ]],
            ],
            'a_logo_and_a_photo' => [
                'words' => 'The Fernhill Voices, a community choir. Here are our logo and a photo from the last concert. We rehearse Sundays at 5pm.',
                'pictures' => [['mark' => true, 'lines' => [['     FERNHILL VOICES', 46, 0]]], ['lines' => [], 'busy' => true]],
                'wants' => ['name' => 'Fernhill Voices', 'logo' => 1, 'header' => 2, 'events' => 1, 'event' => [['repeats' => 'weekly', 'days' => [0], 'time' => '17:00']]],
            ],
            'one_word' => [
                'words' => 'Karaoke',
                'wants' => ['name' => 'Karaoke', 'events' => 0, 'notes' => ['timezone']],
            ],
            'walks_from_several_places' => [
                'words' => 'Guided walks in Bergen. Harbour walk mondays at 10, meet at the Fish Hall. Old town walk weds and fri 11.00, from the Cathedral steps. Night walk saturdays 22.00 from the Tram Stop cafe. 200 kroner each, kids free, book ahead pls, 15 people max',
                'wants' => ['timezone' => 'Europe/Oslo', 'events' => 3, 'event' => [
                    ['name' => 'harbour', 'days' => [1], 'time' => '10:00', 'price' => 200, 'currency' => 'NOK', 'signup' => true, 'places' => 15, 'place.name' => 'Fish Hall'], ['name' => 'old town', 'days' => [3, 5], 'time' => '11:00', 'place.name' => 'Cathedral'], ['name' => 'night', 'days' => [6], 'time' => '22:00', 'place.name' => 'Tram Stop'],
                ]],
            ],
            'a_list_of_others_events' => [
                'words' => "What's On Skipton - I go round collecting everything that's happening. For a start: poetry at the Old Forge on 5 May 7pm (free), and the brass band in Canal Gardens, 9 May 3pm. Let organisers send theirs in",
                'wants' => ['type' => 'curator', 'name' => 'Skipton', 'timezone' => 'Europe/London', 'requests' => true, 'events' => 2, 'event' => [
                    ['name' => 'poetry', 'date' => SetupWishes::next(5, 5), 'time' => '19:00', 'price' => 0, 'place.name' => 'Old Forge'], ['name' => 'brass', 'date' => SetupWishes::next(5, 9), 'time' => '15:00', 'price' => null, 'place.name' => 'Canal Gardens'],
                ]],
            ],
            'once_a_year' => [
                'words' => 'Lantern parade in our village, every year on 1 November, after dark. Everybody makes their own lantern.',
                'wants' => ['notes' => ['timezone', 'no_time'], 'events' => 1, 'event' => [['name' => 'lantern', 'repeats' => 'yearly', 'date' => SetupWishes::next(11, 1), 'time' => null, 'price' => null]]],
            ],
        ];
    }
}
