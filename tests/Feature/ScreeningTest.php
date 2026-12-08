<?php

namespace Tests\Feature;

use App\Models\Paper;
use App\Models\Proposal;
use App\Models\User;
use App\Services\SimilarityService;
use Database\Seeders\ChmsuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The acceptance test for proposal screening.
 *
 * The number that matters is not any single score — the threshold is meant to be
 * recalibrated on labelled pairs — but the behaviour: a handful of flags rather
 * than a page of them, every flag a study that genuinely covers the ground, and
 * the one match that shares no distinctive word with the proposal still found.
 */
class ScreeningTest extends TestCase
{
    use RefreshDatabase;

    private const PROPOSAL = 'Web-Based Inventory Management System for a Hardware Store';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChmsuSeeder::class);
    }

    public function test_the_seed_holds_three_hundred_studies_across_eight_colleges(): void
    {
        $this->assertSame(300, Paper::count());
        $this->assertSame(8, Paper::distinct()->count('college'));
        /* The retrospective encoding carries no abstracts: screening must cope. */
        $this->assertSame(300, Paper::whereNull('abstract')->count());
    }

    public function test_screening_a_hardware_store_inventory_proposal_flags_about_four_studies(): void
    {
        $scores = app(SimilarityService::class)->score(self::PROPOSAL);
        $threshold = (float) config('screening.threshold');
        $flagged = array_filter($scores, fn (float $s) => $s >= $threshold);

        /* "About four": few enough that an adviser reads every one of them. */
        $this->assertGreaterThanOrEqual(3, count($flagged));
        $this->assertLessThanOrEqual(6, count($flagged));

        $titles = Paper::whereIn('id', array_keys($flagged))->pluck('title')->all();

        $this->assertContains('Web-Based Inventory Management System for a Bakeshop in Talisay City', $titles);

        /* The one that matters. "Inventory" does not appear in this title, so no
           keyword search and no title comparison would ever surface it — the
           IDF-weighted bigrams are what see that a supply management system for
           a hardware store is the same study under another name. */
        $supply = 'Supply Management System for a Hardware Store';
        $this->assertContains($supply, $titles);
        $this->assertStringNotContainsStringIgnoringCase('inventory', $supply);
    }

    public function test_an_unrelated_system_of_the_same_shape_is_not_flagged(): void
    {
        $scores = app(SimilarityService::class)->score(self::PROPOSAL);
        $enrolment = Paper::where('title', 'Web-Based Enrollment Management System for Senior High School')
            ->value('id');

        /* Four of this title's seven words are in the proposal. Term weighting is
           the only reason it stays below the line, and if it ever crosses it the
           threshold is worthless: advisers stop reading a list that cries wolf. */
        $this->assertLessThan(
            (float) config('screening.threshold'),
            $scores[$enrolment] ?? 0.0
        );
    }

    public function test_a_topic_in_no_way_covered_by_the_archive_comes_back_clear(): void
    {
        $scores = app(SimilarityService::class)->score(
            'Seismic Retrofitting of Unreinforced Masonry Heritage Churches in Negros Occidental',
            'The study assesses retrofitting schemes for nineteenth century coral stone churches.'
        );
        $threshold = (float) config('screening.threshold');

        $this->assertEmpty(array_filter($scores, fn (float $s) => $s >= $threshold));
    }

    public function test_screening_writes_an_audit_trail_the_research_office_can_show(): void
    {
        $student = User::where('email', 'student@chmsu.edu.ph')->first();
        $adviser = User::where('role', 'adviser')->first();

        $this->actingAs($student)->post('/proposals', [
            'title'      => self::PROPOSAL,
            'abstract'   => 'A web-based system to record stock levels, purchase orders and '
                          . 'deliveries for a hardware retailer in Talisay City.',
            'adviser_id' => $adviser->id,
            'college'    => 'College of Computer Studies',
        ])->assertRedirect();

        $proposal = Proposal::latest('id')->first();

        $this->assertSame('screened', $proposal->status);
        $this->assertNotEmpty($proposal->matches);
        $this->assertTrue($proposal->matches->where('flagged', true)->isNotEmpty());
        /* Scores descend, so the top of the page is the closest study. */
        $this->assertSame(
            $proposal->matches->pluck('score')->sortDesc()->values()->all(),
            $proposal->matches->pluck('score')->values()->all()
        );
    }

    public function test_only_the_named_adviser_decides_on_a_proposal(): void
    {
        $student = User::where('email', 'student@chmsu.edu.ph')->first();
        $advisers = User::where('role', 'adviser')->limit(2)->get();

        $proposal = Proposal::create([
            'student_id' => $student->id,
            'title'      => self::PROPOSAL,
            'abstract'   => 'A stock recording system for a hardware retailer in Talisay City.',
            'adviser_id' => $advisers[0]->id,
            'college'    => 'College of Computer Studies',
            'status'     => 'screened',
        ]);

        $decision = ['decision' => 'approved', 'note' => 'Proceed, but narrow to a single branch.'];

        $this->actingAs($advisers[1])
            ->post("/proposals/{$proposal->id}/decision", $decision)
            ->assertForbidden();

        $this->actingAs($student)
            ->post("/proposals/{$proposal->id}/decision", $decision)
            ->assertForbidden();

        $this->actingAs($advisers[0])
            ->post("/proposals/{$proposal->id}/decision", $decision)
            ->assertRedirect();

        $proposal->refresh();
        $this->assertSame('approved', $proposal->status);
        $this->assertNotNull($proposal->decided_at);
        $this->assertSame($decision['note'], $proposal->decision_note);

        /* Decided once. A second decision would rewrite the record a research
           office may later be asked to produce. */
        $this->actingAs($advisers[0])
            ->post("/proposals/{$proposal->id}/decision", ['decision' => 'rejected', 'note' => 'Changed my mind entirely.'])
            ->assertForbidden();
    }

    /**
     * The design rule that matters most: screening is at the proposal, never at
     * the deposit. A finished paper that happens to resemble an existing holding
     * is deposited without argument — it is already written, printed and bound,
     * and the only thing a warning here would achieve is to teach depositors to
     * click past warnings.
     */
    public function test_the_deposit_flow_does_not_re_screen_a_finished_paper(): void
    {
        $existing = Paper::firstOrFail();
        $before = Paper::count();

        $this->actingAs(User::where('role', 'admin')->first())->post('/deposit', [
            /* Word for word a title already in the archive. */
            'title'        => $existing->title,
            'authors'      => 'Someone Else Entirely',
            'adviser'      => 'Dennis G. Alcantara, MIT',
            'abstract'     => 'A finished study that shares its title with an existing holding.',
            'year_published' => 2025,
            'category'     => 'Technological',
            'campus'       => 'Talisay',
            'college'      => 'College of Computer Studies',
            'subject_area' => 'Information Systems',
            'access_level' => 'restricted',
            'consent'      => '1',
        ])->assertRedirect(route('publications'))->assertSessionHasNoErrors();

        $this->assertSame($before + 1, Paper::count(), 'the deposit must go through');
        /* Depositing writes no screening. */
        $this->assertDatabaseCount('proposal_matches', 0);
    }

    /** A student deposits against the topic an adviser cleared, or not at all. */
    public function test_a_student_cannot_deposit_without_an_approved_proposal(): void
    {
        $student = User::where('email', 'student@chmsu.edu.ph')->first();

        $this->actingAs($student)->get('/deposit')
            ->assertOk()->assertSee('No approved proposal to deposit against');

        $this->actingAs($student)->post('/deposit', [
            'title'        => 'Web-Based Inventory Management System for a Hardware Store',
            'authors'      => $student->name,
            'adviser'      => 'Dennis G. Alcantara, MIT',
            'abstract'     => 'The finished system, submitted at graduation.',
            'year_published' => 2026,
            'category'     => 'Technological',
            'campus'       => 'Talisay',
            'college'      => 'College of Computer Studies',
            'subject_area' => 'Information Systems',
            'access_level' => 'restricted',
            'consent'      => '1',
        ])->assertSessionHasErrors('proposal_id');
    }

    /** Linking the deposit to the proposal is what makes the trail end to end. */
    public function test_an_approved_proposal_carries_through_to_the_deposited_holding(): void
    {
        $student = User::where('email', 'student@chmsu.edu.ph')->first();
        $adviser = User::where('role', 'adviser')->first();

        $proposal = Proposal::create([
            'student_id' => $student->id,
            'title'      => 'Web-Based Inventory Management System for a Hardware Store',
            'abstract'   => 'A stock recording system for a hardware retailer.',
            'adviser_id' => $adviser->id,
            'college'    => 'College of Computer Studies',
            'status'     => 'approved',
            'decided_at' => now(),
        ]);

        $this->actingAs($student)->post('/deposit', [
            'proposal_id'  => $proposal->id,
            'title'        => 'Web-Based Inventory Management System for a Hardware Store in Talisay City',
            'authors'      => $student->name,
            'adviser'      => $adviser->name,
            'abstract'     => 'The finished system, submitted at graduation.',
            'year_published' => 2026,
            'category'     => 'Technological',
            'campus'       => 'Talisay',
            'college'      => 'College of Computer Studies',
            'subject_area' => 'Information Systems',
            'access_level' => 'restricted',
            'consent'      => '1',
        ])->assertRedirect(route('publications'));

        $this->assertSame($proposal->id, Paper::latest('id')->first()->proposal_id);
    }

    /** Every page of the feature renders for the role that is meant to see it. */
    public function test_the_screening_pages_render(): void
    {
        $student = User::where('email', 'student@chmsu.edu.ph')->first();
        $adviser = User::where('role', 'adviser')->first();

        $this->actingAs($student)->get('/proposals/create')->assertOk()->assertSee('Screen a Proposed Topic');

        $proposal = Proposal::create([
            'student_id' => $student->id,
            'title'      => self::PROPOSAL,
            'abstract'   => 'A stock recording system for a hardware retailer in Talisay City.',
            'adviser_id' => $adviser->id,
            'college'    => 'College of Computer Studies',
            'status'     => 'screened',
        ]);

        $this->actingAs($student)->get("/proposals/{$proposal->id}")->assertOk()->assertSee('Ranked Matches');
        $this->actingAs($adviser)->get("/proposals/{$proposal->id}")->assertOk()->assertSee('Adviser Decision');
        $this->actingAs($adviser)->get('/adviser/queue')->assertOk()->assertSee(self::PROPOSAL);
        $this->actingAs(User::where('role', 'librarian')->first())->get('/analytics')
            ->assertOk()->assertSee('Topics screened');

        /* Another student's screening is not readable. */
        $this->actingAs(User::where('email', 'student2@chmsu.edu.ph')->first())
            ->get("/proposals/{$proposal->id}")->assertForbidden();
    }

    public function test_analytics_is_closed_to_students_and_advisers(): void
    {
        $this->actingAs(User::where('role', 'student')->first())->get('/analytics')->assertForbidden();
        $this->actingAs(User::where('role', 'adviser')->first())->get('/analytics')->assertForbidden();
        $this->actingAs(User::where('role', 'librarian')->first())->get('/analytics')->assertOk();
        $this->actingAs(User::where('role', 'admin')->first())->get('/analytics')->assertOk();
    }
}
