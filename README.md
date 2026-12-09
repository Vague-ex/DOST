# CHMSU Institutional Research Repository

A web-based institutional research repository for **Carlos Hilado Memorial State
University – Talisay Campus**, built as a proof of concept for a DOST Grants-in-Aid
mock proposal.

Completed undergraduate and graduate research currently sits in departmental offices in
physical form: nothing is searchable, and students repeat topics without anyone noticing
until the work is finished. Three things make this more than an archive.

**Duplicate topic detection at the proposal stage.** A student enters a proposed title
and abstract before the work begins; the system ranks every completed study that covers
the same ground and the adviser approves, narrows or returns the topic. The screening is
deliberately *not* part of the deposit flow — by the time a paper is deposited it is
already written and bound, and a warning then is a warning nobody can act on.

**Research output analytics.** Holdings by college, academic year and subject area, and
what screening has actually caught.

**Tiered access.** Every description is public, so the work is discoverable from outside
the university. Full documents are released on institutional sign-in, and the author sets
the tier at deposit under a written deposit licence — the student keeps ownership.

Built on the ASSET v2 codebase (Cagayan State University – Aparri), which contributed the
archive, search, tiered release, backup and logging. This repository retargets it to CHMSU
and adds proposal screening.

## Layout

```
/            Laravel 12 application — the deliverable
/poc         plain-PHP proof of concept, from the ASSET v2 work this was built on
/docs-output generated .docx deliverables (not committed)
```

The `poc/` directory predates the CHMSU retarget and still carries the Cagayan State
University data and branding. It is kept because the proposal documents' screenshots come
from it; it is not part of the CHMSU deliverable.

## Running the Laravel application

Requires **PHP 8.2+ and Composer.**
```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Then open <http://127.0.0.1:8000>.

It runs on MySQL/MariaDB against the database `dost_repo`, which is what the XAMPP
control panel and phpMyAdmin show. Start MySQL first and create the database before
migrating. The seeder imports `database/seeders/chmsu-seed-holdings.json` — **300 simulated
completed studies** across the eight Talisay colleges (CCS, CBMA, CAS, COED, CIT, CCJ,
COE, CF), standing in for the retrospective encoding of the departmental filing cabinets.

The seed carries no abstracts, which is faithful to what encoding a filing cabinet
actually yields — a title, a year, an adviser and a college — and is why screening has to
work on the title alone.

### Running it on SQLite instead

The application runs on either. For a file-based database with nothing to install, set
`DB_CONNECTION=sqlite` in `.env` and `migrate` creates it inside the project. The test
suite always runs on in-memory SQLite, whatever `.env` says.

Everything behaves identically on both. Where the two differ in SQL — the fulltext index,
the quarterly grouping in the composition report, and the way the backup reads a table's
definition — the code handles each driver explicitly.

### Pages

| Page | Open to |
|---|---|
| Home, Holdings, Record, `sitemap.xml` | anyone, no account needed |
| Login, Register, My Profile | — |
| Screen a Topic, Deposit, My Submissions | any signed-in user |
| Adviser Queue, proposal decisions | advisers (own advisees), librarians, administrators |
| Research Output Analytics | librarians and administrators |
| Dashboard | all staff roles |
| Backup & Restoration, System Logs | administrators |

A student cannot deposit without an approved proposal to deposit against. Librarians and
administrators can, because the physical backlog they are encoding predates screening
entirely and has no proposal to link to.

### Demo accounts

Password is `password` for all of them.

| Email | Role | Lands on |
|---|---|---|
| `student@chmsu.edu.ph` | student | Home — propose and screen a topic, then deposit |
| `adviser@chmsu.edu.ph` | adviser | Adviser Queue — decide on proposed topics |
| `librarian@chmsu.edu.ph` | librarian | Research Output Analytics |
| `admin@chmsu.edu.ph` | administrator | Dashboard — everything, plus backup and logs |

The seeder also creates one account per adviser named in the holdings (24 of them), so a
proposal can be addressed to someone who has in fact supervised work in the area.

## How screening works

`app/Services/SimilarityService.php`. TF-IDF cosine over unigrams and bigrams: title and
abstract concatenated, lowercased, punctuation stripped, English stop words and
institutional boilerplate removed, sublinear term frequency, minimum document frequency 2,
L2-normalised vectors. The flag threshold is `config/screening.php` — 0.45 to start, meant
to be recalibrated on labelled pairs once the research office has judged real screenings.

Screening the proposal *Web-Based Inventory Management System for a Hardware Store*
against the seed returns four flagged matches:

| Score | Completed study |
|---|---|
| 0.75 | Web-Based Inventory Management System for a Bakeshop in Talisay City |
| 0.72 | Web-Based Inventory and Sales Management System for a Pharmacy |
| 0.58 | Inventory Management System for a School Canteen |
| 0.53 | Supply Management System for a Hardware Store |

The last one is the point. The word *inventory* does not appear in it, so no keyword
search and no title comparison would ever surface it — the IDF-weighted bigrams are what
see that it is the same study under another name. An unrelated study of the same shape,
*Web-Based Enrollment Management System for Senior High School*, stays below the line at
0.39.

`proposal_matches` is the audit trail: written once at screening time and never edited, so
the research office can show that a proposal was screened, which studies came back, and
what the adviser decided.

### Not built

The optional embeddings sidecar (FastAPI + sentence-transformers) and the `record_vectors`
cache are not implemented. TF-IDF is rebuilt in memory on every screening, which at a few
hundred holdings takes single-digit milliseconds and has the property a cached vector table
does not: the IDF is always current with the corpus, so a screening can never be scored
against stale document frequencies. Add the cache if the holdings pass roughly five
figures; add the sidecar if TF-IDF proves too literal on real labelled pairs.

## Tests

```bash
php artisan test
```

21 tests. `tests/Feature/ScreeningTest.php` covers the acceptance case above, the rule that
the deposit flow must not re-screen, the adviser decision boundary, and the analytics role
gate.

## Running the POC

The PoC is plain PHP with no framework and no dependencies. From the repository root:

```bash
php -S localhost:8080 -t poc
```

Open <http://localhost:8080/install.php> once to create and seed its database, then
<http://localhost:8080/>. Re-running `install.php` resets it to a clean state.

It uses its own database, `asset_v2`, so the two applications never tread on each other.

```bash
php poc/selfcheck.php
```

20 assertions covering duplicate detection, the tiered-access rule, deposited-file
validation, and the backup → verify → restore cycle. It runs against the live database
and leaves it as it found it.

## Not in this repository

`vendor/` and `.env` are excluded deliberately — the first is rebuilt by
`composer install`, the second holds credentials. Generated `.docx` deliverables and
deposited PDFs are excluded too; both are produced rather than authored.
