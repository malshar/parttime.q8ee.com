<?php

namespace Database\Factories;

use App\Models\Instructor;
use App\Models\InstructorDegree;
use Illuminate\Database\Eloquent\Factories\Factory;

class InstructorFactory extends Factory
{
    protected $model = Instructor::class;

    /** Default title/country/date per level, used unless withDegrees()/bachelor() pick a different set. */
    private const DEGREE_DEFAULTS = [
        'bachelor' => ['title' => 'بكالوريوس هندسة كهربائية', 'country' => 'KW', 'obtained_on' => '2012-06-01'],
        'master' => ['title' => 'ماجستير هندسة كهربائية', 'country' => 'KW', 'obtained_on' => '2018-06-01'],
        'phd' => ['title' => 'دكتوراه هندسة كهربائية', 'country' => 'KW', 'obtained_on' => '2024-06-01'],
    ];

    public function definition(): array
    {
        $w = [2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
        $serial = $this->faker->unique()->numberBetween(0, 9999);
        do {                                      // skip serials whose check digit would be 10 or 11
            $first11 = '2900101'.str_pad((string) $serial, 4, '0', STR_PAD_LEFT);
            $sum = 0;
            foreach (str_split($first11) as $i => $d) {
                $sum += (int) $d * $w[$i];
            }
            $check = (11 - ($sum % 11)) % 11;
            $serial = ($serial + 1) % 10000;
        } while ($check >= 10);

        return [
            'full_name' => $this->faker->name(),
            'civil_id' => $first11.$check,
            'civil_id_expires_on' => now()->addYears(2)->toDateString(),
            'nationality' => 'كويتي', 'mobile' => '99'.$this->faker->numerify('######'),
            'employer' => 'وزارة الكهرباء والماء', 'employer_sector' => 'government',
            'job_title' => 'مهندس', 'highest_degree' => 'master',
            'bank_name' => 'بنك الكويت الوطني', 'bank_branch' => 'الرميثية',
            'iban' => 'KW81CBKU0000000000001234560101', 'basic_salary' => '1200', 'total_salary' => '1650',
        ];
    }

    /**
     * Factory::newInstance() rebuilds a plain `new static(...)` for every state()/afterCreating()/
     * count() call (not a PHP clone), so custom instance properties never survive chaining. The
     * degree plan is therefore carried entirely through the standard afterCreating callback list:
     * row-shape callbacks (withDegrees()/bachelor()) are *prepended* so they always run before the
     * default-rows callback below (which backs off once rows already exist), while foreignDegree()
     * is appended so it always sees the final row set when it picks the "highest" level.
     */
    public function configure(): static
    {
        return $this
            ->afterCreating(function (Instructor $instructor) {
                if (! $instructor->degrees()->exists()) {
                    self::createDegreeRows($instructor, ['bachelor', 'master']);
                }
            })
            ->afterCreating(function (Instructor $instructor) {
                $instructor->syncHighestDegree();
            });
    }

    private static function createDegreeRows(Instructor $instructor, array $levels): void
    {
        foreach ($levels as $level) {
            InstructorDegree::factory()->for($instructor)->create(array_merge(
                self::DEGREE_DEFAULTS[$level],
                ['level' => $level],
            ));
        }
    }

    /** Creates exactly these degree rows (defaults from DEGREE_DEFAULTS), instead of the default bachelor+master. */
    public function withDegrees(array $levels = ['bachelor', 'master']): static
    {
        return $this->newInstance(['afterCreating' => $this->afterCreating->prepend(
            function (Instructor $instructor) use ($levels) {
                $instructor->degrees()->delete();
                self::createDegreeRows($instructor, $levels);
            }
        )]);
    }

    /** Sets country = GB on the given level's row, or the highest level present when no level is given. */
    public function foreignDegree(?string $level = null): static
    {
        return $this->afterCreating(function (Instructor $instructor) use ($level) {
            $target = $level ?? $instructor->highestDegreeRow()?->level;
            if ($target !== null) {
                $instructor->degrees()->where('level', $target)->update(['country' => 'GB']);
                // The default/sync callbacks above may already have cached the (now stale) degrees
                // relation; drop it so isForeignDegree() etc. see the just-written country.
                $instructor->unsetRelation('degrees');
            }
        });
    }

    public function privateSector(): static
    {
        return $this->state(fn () => ['employer_sector' => 'private', 'employer' => 'شركة خاصة']);
    }

    /** Only a bachelor row, with the given years of experience. */
    public function bachelor(int $years = 12): static
    {
        $factory = $this->state(fn () => ['highest_degree' => 'bachelor', 'experience_years' => $years]);

        return $factory->newInstance(['afterCreating' => $factory->afterCreating->prepend(
            function (Instructor $instructor) {
                $instructor->degrees()->delete();
                self::createDegreeRows($instructor, ['bachelor']);
            }
        )]);
    }
}
