<?php

namespace Tests\Feature;

use App\Models\Instructor;
use App\Models\User;
use App\Support\LegacyDegrees;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Instructor\ProfileTest;
use Tests\TestCase;

class DegreesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChecklistItemSeeder::class);
        $this->user = User::factory()->instructor()->create();
    }

    public function test_profile_saves_one_two_and_three_degrees_and_derives_highest(): void
    {
        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload())->assertRedirect(route('instructor.home'))->assertSessionHasNoErrors();
        $i = $this->user->instructor()->first();
        $this->assertSame(['bachelor', 'master'], $i->degrees->pluck('level')->all());
        $this->assertSame('master', $i->highest_degree);
        $this->assertSame('ماجستير هندسة كهربائية', $i->degree('master')->title);

        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload(['degrees' => [
            'bachelor' => ['title' => 'بكالوريوس هندسة كهربائية', 'country' => 'KW', 'obtained_on' => '2012-06-01'],
            'master' => ['held' => '1', 'title' => 'ماجستير هندسة كهربائية', 'country' => 'GB', 'obtained_on' => '2018-06-01'],
            'phd' => ['held' => '1', 'title' => 'دكتوراه هندسة كهربائية', 'country' => 'US', 'obtained_on' => '2024-06-01'],
        ]]))->assertSessionHasNoErrors();
        $i = $i->fresh();
        $this->assertSame(['bachelor', 'master', 'phd'], $i->degrees->pluck('level')->all());
        $this->assertSame('phd', $i->highest_degree);
        $this->assertTrue($i->isForeignDegree('master'));
        $this->assertTrue($i->isForeignDegree());   // highest = phd, US

        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload(['degrees' => [
            'bachelor' => ['title' => 'بكالوريوس هندسة كهربائية', 'country' => 'KW', 'obtained_on' => '2012-06-01'],
        ], 'experience_years' => '12']))->assertSessionHasNoErrors();
        $i = $i->fresh();
        $this->assertSame(['bachelor'], $i->degrees->pluck('level')->all());
        $this->assertSame('bachelor', $i->highest_degree);
    }

    public function test_bachelor_required_and_checked_levels_need_all_fields(): void
    {
        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload(['degrees' => []]))->assertSessionHasErrors('degrees.bachelor.title');
        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload(['degrees' => [
            'bachelor' => ['title' => 'بكالوريوس', 'country' => 'KW', 'obtained_on' => '2012-06-01'],
            'master' => ['held' => '1', 'title' => '', 'country' => 'KW', 'obtained_on' => ''],
        ]]))->assertSessionHasErrors(['degrees.master.title', 'degrees.master.obtained_on']);
        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload(['degrees' => [
            'bachelor' => ['title' => 'بكالوريوس', 'country' => 'KW', 'obtained_on' => '2012-06-01'],
        ]]))->assertSessionHasErrors('experience_years');   // bachelor-only needs experience
    }

    public function test_unchecked_master_block_with_invalid_date_saves_fine(): void
    {
        // The master block is hidden (not held) client-side, but a stale/invalid value left in its
        // fields (e.g. from toggling the checkbox back off) must not block the save.
        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload([
            'degrees' => [
                'bachelor' => ['title' => 'بكالوريوس هندسة كهربائية', 'country' => 'KW', 'obtained_on' => '2012-06-01'],
                'master' => ['title' => 'قديم', 'country' => 'KW', 'obtained_on' => 'not-a-date'],
            ],
            'experience_years' => '12',
        ]))->assertSessionHasNoErrors();

        $i = $this->user->instructor()->first();
        $this->assertSame(['bachelor'], $i->degrees->pluck('level')->all());
    }

    public function test_audit_names_flat_degree_keys_only(): void
    {
        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload());
        $this->actingAs($this->user)->put(route('instructor.profile.update'), ProfileTest::payload(['degrees' => [
            'bachelor' => ['title' => 'بكالوريوس هندسة كهربائية', 'country' => 'KW', 'obtained_on' => '2012-06-01'],
            'master' => ['held' => '1', 'title' => 'ماجستير هندسة كهربائية', 'country' => 'GB', 'obtained_on' => '2018-06-01'],
        ]]));
        $this->assertDatabaseHas('audit_log', ['action' => 'edit_profile', 'details' => 'degree_master_country']);
        $this->assertDatabaseMissing('audit_log', ['details' => 'GB']);
    }

    public function test_migration_copies_old_fields_into_the_highest_degree_row(): void
    {
        // RefreshDatabase already ran both Task 1 migrations, so the legacy columns are gone;
        // restore them temporarily (SQLite handles this in-process) to exercise the real copy
        // path — LegacyDegrees::copy(), the same query-builder code the create-table migration
        // calls — rather than a model method nothing in the migration actually uses.
        $i = Instructor::factory()->for(User::factory()->instructor())->create();
        $i->degrees()->delete();

        Schema::table('instructors', function (Blueprint $table) {
            $table->string('degree_title', 150)->nullable();
            $table->char('degree_country', 2)->nullable();
            $table->date('degree_obtained_on')->nullable();
        });

        DB::table('instructors')->where('id', $i->id)->update([
            'degree_title' => 'ماجستير قديم',
            'degree_country' => 'EG',
            'degree_obtained_on' => '2016-01-01',
        ]);

        $this->assertSame(1, LegacyDegrees::copy());

        $this->assertSame('ماجستير قديم', $i->fresh()->degree('master')->title);
        $this->assertSame('master', $i->fresh()->highest_degree); // unchanged: copy() never touches instructors

        Schema::table('instructors', function (Blueprint $table) {
            $table->dropColumn(['degree_title', 'degree_country', 'degree_obtained_on']);
        });
    }

    public function test_master_checkbox_is_not_re_checked_after_a_validation_error(): void
    {
        $i = Instructor::factory()->withDegrees(['bachelor', 'master'])->for($this->user)->create();
        $this->assertTrue($i->holds('master'));

        $payload = ProfileTest::payload();
        unset($payload['degrees']['master']); // the box is unticked: the browser posts nothing for it
        $payload['mobile'] = 'not-a-number'; // forces a validation error so the page is re-rendered with old input

        $this->actingAs($this->user)->from(route('instructor.profile.edit'))
            ->put(route('instructor.profile.update'), $payload)
            ->assertSessionHasErrors('mobile');

        $html = $this->actingAs($this->user)->get(route('instructor.profile.edit'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="degrees\[master\]\[held\]"[^>]*\schecked\b/', $html);
    }

    public function test_pages_list_every_degree(): void
    {
        $i = Instructor::factory()->withDegrees(['bachelor', 'master', 'phd'])->for($this->user)->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.instructors.show', $i))->assertOk()->assertSee(__('app.profile.degrees.phd'))->assertSee(__('app.profile.degrees.bachelor'));
        $this->actingAs($this->user)->get(route('instructor.profile.edit'))->assertOk()->assertSee('degrees[phd][held]', false);
    }
}
