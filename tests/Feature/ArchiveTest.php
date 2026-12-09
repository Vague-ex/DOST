<?php

namespace Tests\Feature;

use App\Models\Paper;
use App\Models\User;
use Database\Seeders\ChmsuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Laravel equivalent of the proof of concept's selfcheck.php: the behaviour
 * that cannot be judged by looking at a page, because a wrong answer still looks
 * like an answer.
 */
class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChmsuSeeder::class);
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    /* ── public access (Objective 2) ─────────────────────────────────── */

    public function test_a_guest_can_read_the_archive_without_an_account(): void
    {
        $this->get('/')->assertOk()->assertSee('approved holdings');
        $this->get('/search')->assertOk();
        $this->get('/sitemap.xml')->assertOk()->assertHeader('content-type', 'application/xml; charset=utf-8');
    }

    public function test_a_guest_can_read_the_description_of_a_withheld_holding(): void
    {
        $withheld = Paper::approved()->where('access_level', 'withheld')->firstOrFail();

        $this->get(route('record', $withheld))
            ->assertOk()
            ->assertSee($withheld->title)
            ->assertSee('To request a copy', false);
    }

    public function test_every_approved_record_emits_harvestable_metadata(): void
    {
        $paper = Paper::approved()->firstOrFail();

        $this->get(route('record', $paper))
            ->assertSee('DC.title', false)
            ->assertSee('citation_author', false)
            /* The description is free; the document is not. Saying otherwise sends
               a harvester's users into a sign-in wall. */
            ->assertSee('"isAccessibleForFree": false', false);
    }

    /* ── tiered release (Objective 2) ────────────────────────────────── */

    public function test_a_full_document_is_released_only_to_the_right_people(): void
    {
        $restricted = Paper::approved()->where('access_level', 'restricted')->firstOrFail();
        $withheld   = Paper::approved()->where('access_level', 'withheld')->firstOrFail();

        $this->get(route('download', $restricted))->assertRedirect(route('login'));
        $this->get(route('download', $withheld))->assertRedirect(route('login'));

        $this->actingAs($this->user('student'))
            ->get(route('download', $restricted))->assertOk();
        $this->actingAs($this->user('student'))
            ->get(route('download', $withheld))->assertForbidden();
        $this->actingAs($this->user('adviser'))
            ->get(route('download', $withheld))->assertForbidden();
        $this->actingAs($this->user('admin'))
            ->get(route('download', $withheld))->assertOk();
    }

    /* ── search filtering (Objective 2) ──────────────────────────────── */

    public function test_filters_narrow_the_result_set_and_combine(): void
    {
        $all      = Paper::approved()->count();
        $byYear   = Paper::approved()->filtered(['year' => 2022])->count();
        $byBoth   = Paper::approved()->filtered([
            'year' => 2022, 'college' => 'College of Computer Studies',
        ])->count();

        $this->assertGreaterThan($byYear, $all, 'a year filter should narrow the set');
        $this->assertGreaterThan($byBoth, $byYear, 'two filters should narrow it further');
        $this->assertSame(0, Paper::approved()->filtered(['year' => 1999])->count());
    }

    /* ── duplicate detection (Objective 2) ───────────────────────────── */

    public function test_duplicate_detection_flags_near_matches_but_not_unrelated_work(): void
    {
        $existing = Paper::firstOrFail();

        $hits = Paper::findDuplicates($existing->title);
        $this->assertNotEmpty($hits);
        $this->assertSame(100.0, (float) $hits[0]->similarity);

        /* Punctuation and case must not defeat it. */
        $this->assertNotEmpty(Paper::findDuplicates(strtoupper($existing->title) . '!!'));

        $this->assertEmpty(Paper::findDuplicates('Zygomorphic Lattice Dynamics in Cold Plasma'));
    }

    /* ── role boundary (Objective 2) ─────────────────────────────────── */

    public function test_pages_admit_only_the_roles_they_declare(): void
    {
        foreach (['/dashboard', '/reports', '/backups', '/logs'] as $page) {
            $this->actingAs($this->user('student'))->get($page)->assertForbidden();
        }

        foreach (['/backups', '/logs', '/reports'] as $page) {
            $this->actingAs($this->user('adviser'))->get($page)->assertForbidden();
        }

        $this->actingAs($this->user('adviser'))->get('/dashboard')->assertOk();
        $this->actingAs($this->user('admin'))->get('/logs')->assertOk();
    }

    public function test_signing_in_sends_each_role_somewhere_it_is_allowed(): void
    {
        $this->post('/login', ['email' => 'student@chmsu.edu.ph', 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->post('/logout');
        $this->post('/login', ['email' => 'admin@chmsu.edu.ph', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->post('/logout');

        /* An adviser's work is the queue; a librarian's is the analytics. The
           framework's default lands everyone on /dashboard, which answers 403
           for both, so each role is routed somewhere it may actually open. */
        $this->post('/login', ['email' => 'adviser@chmsu.edu.ph', 'password' => 'password'])
            ->assertRedirect(route('adviser.queue'));
        $this->post('/logout');
        $this->post('/login', ['email' => 'librarian@chmsu.edu.ph', 'password' => 'password'])
            ->assertRedirect(route('analytics'));
    }

    /**
     * The preview is the public half of the tiered access: five pages to anyone,
     * nothing at all where the author withheld the document. It is also the one
     * PDF this app writes itself, so the structure is asserted, not eyeballed.
     */
    public function test_the_first_five_pages_are_public_unless_the_document_is_withheld(): void
    {
        $open = Paper::approved()->where('access_level', 'restricted')->firstOrFail();

        $response = $this->get(route('preview', $open))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $pdf = $response->getContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringEndsWith('%%EOF', $pdf);
        $this->assertSame(5, substr_count($pdf, '/Type /Page '), 'the preview is five pages');
        $this->assertStringContainsString('/Count 5', $pdf);
        /* The xref offsets are written by hand: each must land on its object. */
        foreach (explode("
", $pdf) as $line) {
            if (preg_match('/^(\d{10}) 00000 n $/', $line, $m) && (int) $m[1] > 0) {
                $this->assertMatchesRegularExpression('/^\d+ 0 obj$/', strtok(substr($pdf, (int) $m[1]), "
"));
            }
        }

        $withheld = Paper::approved()->where('access_level', 'withheld')->firstOrFail();
        $this->get(route('preview', $withheld))->assertNotFound();
        $this->get(route('record', $withheld))->assertOk()->assertDontSee('First Five Pages');
    }

    /**
     * Asking for a withheld copy names the reader in the log, once however many
     * times the button is pressed, and is closed to guests and to holdings that
     * were never withheld in the first place.
     */
    public function test_a_reader_can_ask_the_adviser_for_a_withheld_copy(): void
    {
        $withheld = Paper::approved()->where('access_level', 'withheld')->firstOrFail();
        $open = Paper::approved()->where('access_level', 'restricted')->firstOrFail();
        $student = $this->user('student');

        $this->get(route('record', $withheld))->assertOk()->assertSee('Sign in to request a copy');
        $this->post(route('request-copy', $withheld))->assertRedirect(route('login'));

        $this->actingAs($student)->post(route('request-copy', $withheld))
            ->assertRedirect()
            ->assertSessionHas('success');

        $asked = fn () => \App\Models\ActivityLog::where('user_id', $student->id)
            ->where('action', 'like', 'requested a copy of%')->count();
        $this->assertSame(1, $asked());

        /* A second press is not a second request. */
        $this->actingAs($student)->post(route('request-copy', $withheld))
            ->assertSessionHas('warn');
        $this->assertSame(1, $asked());

        $this->actingAs($student)->get(route('record', $withheld))
            ->assertOk()->assertSee('You asked for a copy on')->assertDontSee('Request a copy</button>');

        /* Nothing to request where the document is already released on sign-in. */
        $this->actingAs($student)->post(route('request-copy', $open))->assertNotFound();
        $this->actingAs($student)->get(route('record', $open))->assertOk()->assertDontSee('Request a copy');
    }

    /**
     * The review path. A paper a student has just deposited is not approved
     * yet, so none of the public guards let anyone near it - and the reviewer
     * is the one person who has to read it before it can be approved.
     */
    public function test_a_reviewer_can_open_the_document_of_a_paper_awaiting_approval(): void
    {
        $student = $this->user('student');
        $adviser = $this->user('adviser');
        $proposal = \App\Models\Proposal::create([
            'student_id' => $student->id,
            'title'      => 'Attendance Monitoring System for a Barangay Health Station',
            'abstract'   => 'A record of visits at a barangay health station.',
            'adviser_id' => $adviser->id,
            'college'    => 'College of Computer Studies',
            'status'     => 'approved',
        ]);

        $this->actingAs($student)->post('/deposit', [
            'proposal_id'    => $proposal->id,
            'title'          => $proposal->title,
            'authors'        => $student->name,
            'adviser'        => $adviser->name,
            'abstract'       => $proposal->abstract,
            'kw1'            => 'attendance',
            'kw2'            => 'barangay',
            'consent'        => 'on',
            'year_published' => 2026,
            'campus'         => 'Talisay',
            'college'        => 'College of Computer Studies',
            'subject_area'   => 'Information Systems',
            'category'       => 'Technological',
            'access_level'   => 'restricted',
            'document'       => \Illuminate\Http\UploadedFile::fake()->create('thesis.pdf', 40, 'application/pdf'),
        ])->assertRedirect();

        $paper = Paper::where('title', $proposal->title)->firstOrFail();
        $this->assertSame('pending', $paper->status, 'a student deposit waits for approval');

        /* The adviser who has to review it. */
        $this->actingAs($adviser)->get(route('record', $paper))->assertOk();
        $this->actingAs($adviser)->get(route('preview', $paper))->assertOk();
        $this->actingAs($adviser)->get(route('download', $paper))->assertOk();
        $this->actingAs($this->user('librarian'))->get(route('publications'))
            ->assertOk()->assertSee($proposal->title);

        /* And nobody else: an unapproved submission is not yet in the archive. */
        $this->app['auth']->forgetGuards();
        $this->get(route('record', $paper))->assertNotFound();
        $this->get(route('preview', $paper))->assertNotFound();
    }

    /**
     * The three verdicts on a deposit. Approving was the only one the queue
     * had, so a reviewer who would not pass a paper could only leave it
     * pending or have an administrator delete it.
     */
    public function test_a_reviewer_can_return_or_reject_a_deposit_and_a_returned_one_comes_back(): void
    {
        $student = $this->user('student');
        $adviser = $this->user('adviser');
        $proposal = \App\Models\Proposal::create([
            'student_id' => $student->id,
            'title'      => 'Water Consumption Monitoring for a Campus Dormitory',
            'abstract'   => 'Readings of dormitory water use over one semester.',
            'adviser_id' => $adviser->id,
            'college'    => 'College of Computer Studies',
            'status'     => 'approved',
        ]);

        $deposit = fn (array $extra = []) => $this->post('/deposit', array_merge([
            'proposal_id'    => $proposal->id,
            'title'          => $proposal->title,
            'authors'        => $student->name,
            'adviser'        => $adviser->name,
            'abstract'       => $proposal->abstract,
            'kw1'            => 'water',
            'consent'        => 'on',
            'year_published' => 2026,
            'campus'         => 'Talisay',
            'college'        => 'College of Computer Studies',
            'subject_area'   => 'Information Systems',
            'category'       => 'Technological',
            'access_level'   => 'restricted',
        ], $extra));

        $this->actingAs($student);
        $deposit()->assertRedirect();
        $paper = Paper::where('title', $proposal->title)->firstOrFail();

        /* A verdict other than approval has to say why. */
        $this->actingAs($adviser)
            ->post(route('papers.decide', $paper), ['decision' => 'returned', 'note' => ''])
            ->assertSessionHasErrors('note');
        $this->assertSame('pending', $paper->fresh()->status);

        $this->actingAs($adviser)->post(route('papers.decide', $paper), [
            'decision' => 'returned',
            'note'     => 'Chapter 3 is missing the sampling procedure.',
        ])->assertRedirect();

        $paper->refresh();
        $this->assertSame('returned', $paper->status);
        $this->assertNotNull($paper->decided_at);
        $this->assertStringContainsString('sampling procedure', $paper->decision_note);
        $this->assertSame(0, Paper::approved()->where('id', $paper->id)->count());

        /* The depositor reads the reason and the topic is open to deposit again. */
        $this->actingAs($student)->get(route('publications'))
            ->assertOk()->assertSee('sampling procedure');
        $this->actingAs($student)->get(route('deposit'))->assertOk()->assertSee($proposal->title);

        /* Correcting it reuses the same holding rather than filing a second. */
        $this->actingAs($student);
        $deposit(['abstract' => 'Readings of dormitory water use, with the sampling procedure.'])
            ->assertRedirect();
        $this->assertSame(1, Paper::where('proposal_id', $proposal->id)->count());

        $paper->refresh();
        $this->assertSame('pending', $paper->status);
        $this->assertNull($paper->decision_note, 'the old verdict does not follow the new deposit');

        /* Rejection closes it, and a decided submission is not decided twice. */
        $this->actingAs($adviser)->post(route('papers.decide', $paper), [
            'decision' => 'rejected',
            'note'     => 'The same ground is covered by an existing holding.',
        ])->assertRedirect();
        $this->assertSame('rejected', $paper->fresh()->status);

        $this->actingAs($adviser)->post(route('papers.decide', $paper), [
            'decision' => 'approved',
        ])->assertForbidden();
        $this->assertSame('rejected', $paper->fresh()->status);
    }

    /** Nobody signed in is bounced to a page their role cannot open. */
    public function test_a_signed_in_user_visiting_the_login_page_lands_somewhere_allowed(): void
    {
        foreach (['student', 'adviser', 'librarian', 'admin'] as $role) {
            $this->actingAs($this->user($role))
                ->get('/login')
                ->assertRedirect(route($this->user($role)->homeRoute()));

            $this->actingAs($this->user($role))
                ->get(route($this->user($role)->homeRoute()))
                ->assertOk();
        }
    }
}
