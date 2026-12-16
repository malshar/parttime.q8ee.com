<?php

namespace Tests\Unit;

use App\Models\Section;
use App\Models\Term;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SectionModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_minutes_by_type_and_summary(): void
    {
        $section = Section::factory()->for(Term::factory()->open())->withMeetings()->create();

        $this->assertSame(['theory' => 150, 'practical' => 100, 'field' => 0], $section->weeklyMinutesByType());
        $this->assertSame(250, $section->weeklyMinutes());
        $this->assertSame('3.0', Section::hoursFromMinutes(150));
        $this->assertSame('5.0', Section::hoursFromMinutes(250));
        $this->assertStringContainsString('محاضرة: الأحد/الثلاثاء 8:00-9:15', $section->meetingSummary());
        $this->assertStringContainsString('مختبر: الاثنين 9:30-11:10', $section->meetingSummary());
    }

    public function test_unique_section_per_term_and_meeting_uniqueness(): void
    {
        $term = Term::factory()->open()->create();
        Section::factory()->for($term)->create(['course_code' => '7220220', 'section_number' => '1']);
        $this->expectException(UniqueConstraintViolationException::class);
        Section::factory()->for($term)->create(['course_code' => '7220220', 'section_number' => '1']);
    }

    public function test_applications_store_weekly_minutes_as_the_only_load_column(): void
    {
        $this->assertTrue(Schema::hasColumn('applications', 'weekly_minutes'));
        $this->assertFalse(Schema::hasColumn('applications', 'weekly_hours'));
        $this->assertFalse(Schema::hasColumn('applications', 'weekly_hours_decimal'));
    }

    public function test_hours_for_form_trims_decimals(): void
    {
        $this->assertSame('2', Section::hoursForForm(100));
        $this->assertSame('3', Section::hoursForForm(150));
        $this->assertSame('1.5', Section::hoursForForm(75));
        $this->assertSame('1.6', Section::hoursForForm(80));
        $this->assertSame('0', Section::hoursForForm(0));
    }

    public function test_hourly_grid_meetings_drop_their_breaks(): void
    {
        $this->assertSame(50, Section::teachingMinutes(50));    // 18:00-18:50, one hour
        $this->assertSame(100, Section::teachingMinutes(110));  // 18:00-19:50, two hours
        $this->assertSame(150, Section::teachingMinutes(170));  // 17:00-19:50, three hours
        $this->assertSame(75, Section::teachingMinutes(75));    // 8:00-9:15 stays 1.5 hours
        $this->assertSame(100, Section::teachingMinutes(100));  // 9:30-11:10 stays two hours
        $this->assertSame(75, Section::teachingMinutes(80));    // 18:00-19:20, one and a half
        $this->assertSame(100, Section::teachingMinutes(120));  // 18:00-20:00, two hours
        $this->assertSame('2', Section::hoursForForm(Section::teachingMinutes(110)));
        $this->assertSame('3', Section::hoursForForm(Section::teachingMinutes(170)));
    }
}
