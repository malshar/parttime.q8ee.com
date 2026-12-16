<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\Section;
use App\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeachingMinutesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_stored_meetings_and_weekly_load_lose_their_breaks(): void
    {
        $term = Term::factory()->open()->create();
        $section = Section::factory()->for($term)->create();
        $section->meetings()->createMany([
            ['day_of_week' => 2, 'type' => 'theory', 'starts_at' => '18:00', 'ends_at' => '19:50', 'minutes' => 110, 'activity_ar' => 'محاضرة'],
            ['day_of_week' => 0, 'type' => 'practical', 'starts_at' => '17:00', 'ends_at' => '19:50', 'minutes' => 170, 'activity_ar' => 'مختبر'],
            ['day_of_week' => 1, 'type' => 'theory', 'starts_at' => '08:00', 'ends_at' => '09:15', 'minutes' => 75, 'activity_ar' => 'محاضرة'],
        ]);
        $application = Application::factory()->for($term)->create(['weekly_minutes' => 355]);
        Assignment::create(['application_id' => $application->id, 'section_id' => $section->id]);

        (require database_path('migrations/2026_12_16_100000_drop_breaks_from_section_meeting_minutes.php'))->up();

        $this->assertEqualsCanonicalizing([100, 150, 75], $section->meetings()->pluck('minutes')->map(fn ($m) => (int) $m)->all());
        $this->assertSame(325, (int) $application->fresh()->weekly_minutes);
    }
}
