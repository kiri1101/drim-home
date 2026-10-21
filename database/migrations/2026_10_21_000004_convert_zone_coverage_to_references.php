<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns the names agents typed into references to the reviewed list (#167).
 *
 * Until now `zone_coverage` held free text. Each name is matched against the
 * Douala neighbourhoods' names and aliases, ignoring case and accents, so
 * "ndobong" finds Ndogbong and "Makepe" finds Makepe Missoke (the review
 * renamed it and kept the old name as an alias). Names that match nothing are
 * kept, word for word, in `zone_proposals`, for an admin to add (#226).
 *
 * **Needs the full list seeded first.** Converting against the old 13 would
 * turn most agents' areas into proposals for good, so the migration stops when
 * a profile has names to convert but the list holds 13 neighbourhoods or
 * fewer. Deploy order: migrate, `db:seed --class=LocationSeeder`, migrate
 * again (prodLog).
 *
 * A value that is already a uuid is left alone, so running it twice changes
 * nothing.
 */
return new class extends Migration
{
    private const PRE_REVIEW_LIST_SIZE = 13;

    public function up(): void
    {
        $profiles = DB::table('profiles')
            ->whereNotNull('zone_coverage')
            ->get(['id', 'zone_coverage', 'zone_proposals'])
            ->filter(fn (object $profile): bool => array_filter(
                $this->decode($profile->zone_coverage),
                fn (string $value): bool => ! Str::isUuid($value),
            ) !== []);

        if ($profiles->isEmpty()) {
            return;
        }

        $neighbourhoods = DB::table('locations')
            ->where('type', 'neighborhood')
            ->whereNull('deleted_at')
            ->get(['uuid', 'name', 'aliases']);

        if ($neighbourhoods->count() <= self::PRE_REVIEW_LIST_SIZE) {
            throw new RuntimeException(
                "Cannot convert agents' areas: the neighbourhood list holds {$neighbourhoods->count()} rows, not the reviewed list. "
                .'Nothing has been changed. Run `php artisan db:seed --class=LocationSeeder`, then migrate again.'
            );
        }

        $byName = [];
        foreach ($neighbourhoods as $neighbourhood) {
            foreach ([$neighbourhood->name, ...$this->decode($neighbourhood->aliases)] as $name) {
                $byName[$this->key($name)] ??= $neighbourhood->uuid;
            }
        }

        foreach ($profiles as $profile) {
            $references = [];
            $proposals = $this->decode($profile->zone_proposals);

            foreach ($this->decode($profile->zone_coverage) as $value) {
                $reference = Str::isUuid($value) ? $value : ($byName[$this->key($value)] ?? null);

                if ($reference === null) {
                    $proposals[] = $value;
                } elseif (! in_array($reference, $references, true)) {
                    $references[] = $reference;
                }
            }

            DB::table('profiles')->where('id', $profile->id)->update([
                'zone_coverage' => json_encode($references),
                'zone_proposals' => $proposals === [] ? null : json_encode(array_values(array_unique($proposals))),
            ]);
        }
    }

    /**
     * Back to names: each reference becomes its neighbourhood's name, and the
     * proposals rejoin the list they came from.
     */
    public function down(): void
    {
        $names = DB::table('locations')->where('type', 'neighborhood')->pluck('name', 'uuid');

        DB::table('profiles')->whereNotNull('zone_coverage')->orWhereNotNull('zone_proposals')->get(['id', 'zone_coverage', 'zone_proposals'])
            ->each(function (object $profile) use ($names): void {
                $restored = array_map(
                    fn (string $value): string => Str::isUuid($value) ? ($names[$value] ?? $value) : $value,
                    $this->decode($profile->zone_coverage),
                );

                DB::table('profiles')->where('id', $profile->id)->update([
                    'zone_coverage' => json_encode([...$restored, ...$this->decode($profile->zone_proposals)]),
                    'zone_proposals' => null,
                ]);
            });
    }

    /**
     * @return list<string>
     */
    private function decode(?string $json): array
    {
        $values = $json === null ? [] : json_decode($json, true);

        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }

    private function key(string $name): string
    {
        return Str::squish(Str::lower(Str::ascii($name)));
    }
};
