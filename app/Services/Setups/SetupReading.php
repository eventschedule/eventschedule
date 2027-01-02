<?php

namespace App\Services\Setups;

/** What was read of a request: the setup, checked, and what the model said about the words it came from. */
final readonly class SetupReading
{
    /**
     * @param  list<array{quote: string, ref: string}>  $phrases  as the model gave them; SetupResult decides what is lit
     * @param  array<int, string>  $shows  what a picture was read for (timetable, prices), by its number
     */
    public function __construct(
        public SetupFile $file,
        public array $phrases = [],
        public array $shows = [],
    ) {}

    /**
     * @param  list<array<string, mixed>>|null  $pictures  the request's, as stored
     * @return list<array<string, mixed>>|null
     */
    public function shownIn(?array $pictures): ?array
    {
        foreach ($pictures ?? [] as $at => $picture) {
            $pictures[$at]['used_as'] = $this->shows[$at + 1] ?? null;
        }

        return $pictures;
    }
}
