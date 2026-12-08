<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Paper;
use App\Models\Proposal;
use App\Models\SearchTerm;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carlos Hilado Memorial State University - Talisay Campus.
 *
 * Imports chmsu-seed-holdings.json: 300 simulated completed studies across the
 * eight colleges, standing in for the holdings that currently sit in
 * departmental offices in physical form. The seed carries no abstracts, which
 * is faithful to what a retrospective encoding of a filing cabinet actually
 * yields - a title, a year, an adviser and a college - and is why screening has
 * to work on the title alone.
 *
 * One adviser account is created per adviser named in the seed, so a proposal
 * can be addressed to the person who has in fact supervised work in the area.
 */
class ChmsuSeeder extends Seeder
{
    public const CAMPUSES = ['Talisay', 'Binalbagan', 'Alijis', 'Fortune Towne'];

    /** The eight colleges of the Talisay campus, in the order they are listed. */
    public const COLLEGES = [
        'College of Computer Studies',
        'College of Business Management and Accountancy',
        'College of Arts and Sciences',
        'College of Education',
        'College of Industrial Technology',
        'College of Criminal Justice Education',
        'College of Engineering',
        'College of Fisheries',
    ];

    public const SUBJECT_AREAS = [
        'Information Systems', 'Business and Management', 'Natural Sciences',
        'Education', 'Industrial Technology', 'Criminal Justice', 'Engineering',
        'Fisheries and Aquaculture', 'Public Health',
    ];

    /** Retained from the archive's first version: the broad category at deposit. */
    public const CATEGORIES = ['Social', 'Experimental', 'Technological'];

    /** The adviser an evaluator signs in as to work the queue. */
    private const DEMO_ADVISER = 'Dennis G. Alcantara, MIT';

    /** Which broad category each college's output falls under. */
    private const CATEGORY_BY_COLLEGE = [
        'CCS' => 'Technological', 'CIT' => 'Technological', 'COE' => 'Technological',
        'CBMA' => 'Social', 'COED' => 'Social', 'CCJ' => 'Social',
        'CAS' => 'Experimental', 'CF' => 'Experimental',
    ];

    public function run(): void
    {
        $this->writePlaceholderDocument();

        DB::table('proposal_matches')->delete();
        DB::table('proposals')->delete();
        DB::table('logs')->delete();
        DB::table('searches')->delete();
        DB::table('backups')->delete();
        DB::table('papers')->delete();
        User::query()->delete();

        $holdings = json_decode(
            file_get_contents(database_path('seeders/chmsu-seed-holdings.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $advisers = $this->createAdvisers($holdings);
        $accounts = $this->createAccounts();

        $this->importHoldings($holdings);
        $this->seedProposals($accounts, $advisers);

        ActivityLog::record('imported ' . count($holdings) . ' holdings from the CHMSU retrospective encoding');
        foreach (['inventory system', 'reading comprehension', 'tilapia feeds', 'barangay profiling'] as $term) {
            SearchTerm::create(['term' => $term]);
        }

        $this->command?->info('CHMSU seed: ' . Paper::count() . ' holdings, ' . User::count() . ' accounts.');
    }

    /** One account per adviser named in the seed, so the queue addresses a person. */
    private function createAdvisers(array $holdings): array
    {
        $accounts = [];

        foreach ($holdings as $row) {
            $name = $row['adviser'];
            if (isset($accounts[$name])) {
                continue;
            }
            /* Strip the honorific and the postnominal to build the address, so
               "Dr. Analyn V. Araneta" does not become "dr-analyn-v-araneta". */
            $bare = trim(preg_replace('/^(Dr|Engr|Atty)\.\s*|,.*$/', '', $name));
            $accounts[$name] = User::create([
                'name'     => $name,
                /* The adviser on the seeded proposal gets the short address, so
                   an evaluator signing in to try the queue does not have to copy
                   a slug off the screen. */
                'email'    => $name === self::DEMO_ADVISER
                    ? 'adviser@chmsu.edu.ph'
                    : Str::slug($bare) . '@chmsu.edu.ph',
                'password' => 'password',
                'role'     => 'adviser',
                'campus'   => 'Talisay',
                'college'  => $row['college'],
            ]);
        }

        return $accounts;
    }

    /** The four accounts an evaluator signs in with, one per role. */
    private function createAccounts(): array
    {
        $people = [
            ['Dr. Luis Antonio Y. Hilado', 'admin@chmsu.edu.ph',     'admin',     self::COLLEGES[0]],
            ['Remedios B. Tanchuling',     'librarian@chmsu.edu.ph', 'librarian', self::COLLEGES[0]],
            ['Kyle Matthew G. Sarrosa',    'student@chmsu.edu.ph',   'student',   self::COLLEGES[0]],
            ['Aira Nicole P. Ledesma',     'student2@chmsu.edu.ph',  'student',   self::COLLEGES[3]],
        ];

        $accounts = [];
        foreach ($people as [$name, $email, $role, $college]) {
            $accounts[$role][] = User::create([
                'name' => $name, 'email' => $email, 'password' => 'password',
                'role' => $role, 'campus' => 'Talisay', 'college' => $college,
            ]);
        }

        return $accounts;
    }

    /**
     * Subjects an adviser withholds the full document for. The description stays
     * public - the study exists and is discoverable - but the document itself is
     * released to the administrator holding custody and no one else, because the
     * participants were minors, detained, or named in connection with an offence.
     */
    private const WITHHOLD_WHEN_TITLE_MENTIONS = [
        'Persons Deprived of Liberty', 'Drug Abuse', 'Juvenile Delinquency',
        'Out-of-School Youth', 'Kindergarten', 'Barangay Protection Orders',
    ];

    private function importHoldings(array $holdings): void
    {
        $rows = [];
        $now = now();

        foreach ($holdings as $row) {
            $rows[] = [
                'title'          => $row['title'],
                'authors'        => $row['authors'],
                'co_authors'     => '',
                'adviser'        => $row['adviser'],
                'keywords'       => '',
                'year_published' => $row['year'],
                'agency'         => '',
                'category'       => self::CATEGORY_BY_COLLEGE[$row['college_code']],
                /* No abstract: the physical copy has one, the index card did not. */
                'abstract'       => null,
                'file_path'      => 'sample.pdf',
                'campus'         => 'Talisay',
                'college'        => $row['college'],
                'subject_area'   => $row['subject_area'],
                'access_level'   => $this->accessLevel($row['title']),
                'status'         => 'approved',
                'views'          => 0,
                'downloads'      => 0,
                'likes'          => 0,
                'submitted_by'   => null,
                'proposal_id'    => null,
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('papers')->insert($chunk);
        }
    }

    private function accessLevel(string $title): string
    {
        foreach (self::WITHHOLD_WHEN_TITLE_MENTIONS as $subject) {
            if (str_contains($title, $subject)) {
                return 'withheld';
            }
        }

        return 'restricted';
    }

    /**
     * Two proposals, so the screening pages and the adviser queue have something
     * in them before the evaluator types anything. The first is the duplicate
     * case: an inventory system for a hardware store, against an archive that
     * already holds one for a bakery and a supply system for a hardware store.
     */
    private function seedProposals(array $accounts, array $advisers): void
    {
        $adviser = $advisers[self::DEMO_ADVISER] ?? reset($advisers);

        Proposal::create([
            'student_id' => $accounts['student'][0]->id,
            'title'      => 'Web-Based Inventory Management System for a Hardware Store',
            'abstract'   => 'The study proposes a web-based system to record stock levels, '
                          . 'purchase orders and deliveries for a hardware retailer in Talisay City, '
                          . 'replacing the logbook currently used to track items on hand.',
            'adviser_id' => $adviser->id,
            'college'    => self::COLLEGES[0],
            'status'     => 'draft',
        ]);

        Proposal::create([
            'student_id' => $accounts['student'][1]->id,
            'title'      => 'Mother Tongue Based Instruction and Numeracy of Grade 2 Pupils',
            'abstract'   => 'The study examines whether numeracy achievement differs between '
                          . 'Grade 2 pupils taught in Hiligaynon and those taught in English in '
                          . 'two public elementary schools in Talisay City.',
            'adviser_id' => ($advisers['Dr. Teresita C. Ledesma'] ?? $adviser)->id,
            'college'    => self::COLLEGES[3],
            'status'     => 'draft',
        ]);
    }

    /**
     * A valid one-page PDF, written by hand rather than committed, so the
     * download path has something to release. The repository holds archive
     * content, not source.
     */
    private function writePlaceholderDocument(): void
    {
        $path = storage_path('app/private/sample.pdf');

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        if (is_file($path)) {
            return;
        }

        $body = 'BT /F1 13 Tf 56 740 Td (CHMSU Institutional Research Repository - placeholder document) Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R '
                . '/Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($body) . " >>\nstream\n" . $body . "\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $start = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n"
              . $start . "\n%%EOF";

        file_put_contents($path, $pdf);
    }
}
