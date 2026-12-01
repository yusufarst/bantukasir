<?php

namespace Tests\Unit\StaticChecks;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * TRACEABILITY against the tests at the integrated final point (TASK-044 scope item 5, AC-044-01, AC-044-03;
 * TEST_STRATEGY TS-04 and section 12; ACCEPTANCE_SUITES section 3; TRACEABILITY sections 2, 3 and 6). Every
 * suite whose final point is integrated verification, and every race, guard and threat that such a suite
 * proves, is named by a test that holds its cases; every requirement whose final point is TASK-044 is accepted
 * by such a suite; every workflow is named by a test, or proven end to end by the test files this check lists,
 * each of which exists, or belongs to the operations verification. A test that names an identifier runs in the
 * command contract, so a green run of CI on the same revision is that identifier's passing cases. This file is
 * never counted as a test that names anything.
 */
final class TraceabilityCoverageTest extends TestCase
{
    private const string INTEGRATED = 'Integrated verification';

    private const string FINAL_TASK = 'TASK-044';

    /** A suite's identifier, L10N01 among them. */
    private const string SUITE = '[A-Z][A-Z0-9]*[0-9]{2}';

    /**
     * The workflows of TRACEABILITY section 3 that no test names by their identifier, with the tests that prove
     * each end to end (TASK-044 evidence, section 5).
     */
    private const array WORKFLOW_PROOFS = [
        'WF-01' => ['tests/Browser/access/sign-in.spec.ts', 'tests/Browser/shell/session.spec.ts', 'tests/Feature/Access/SignInTest.php'],
        'WF-03' => ['tests/Browser/access/account.spec.ts', 'tests/Feature/Access/PasswordChangeTest.php'],
        'WF-06' => ['tests/Browser/sales/documents.spec.ts', 'tests/Feature/Documents/ReceiptPrintTest.php'],
        'WF-12' => ['tests/Browser/sales/documents.spec.ts', 'tests/Browser/cash/sessions.spec.ts', 'tests/Feature/Documents/SessionReportDocumentsTest.php'],
        'WF-13' => ['tests/Browser/inventory/stock.spec.ts', 'tests/Browser/catalog/catalog.spec.ts', 'tests/Feature/Catalog/ProductSearchTest.php'],
        'WF-14' => ['tests/Browser/catalog/catalog.spec.ts', 'tests/Feature/Catalog/CatalogCommandsTest.php'],
        'WF-15' => ['tests/Browser/catalog/catalog.spec.ts', 'tests/Feature/Catalog/CatalogCommandsTest.php'],
        'WF-16' => ['tests/Browser/catalog/labels.spec.ts', 'tests/Feature/Catalog/ProductPhotoTest.php', 'tests/Feature/Documents/LabelPrintTest.php'],
        'WF-19' => ['tests/Browser/inventory/receiving.spec.ts', 'tests/Feature/Inventory/ConfirmReceivingTest.php'],
        'WF-20' => ['tests/Browser/inventory/issue.spec.ts', 'tests/Feature/Inventory/ConfirmManualIssueTest.php'],
        'WF-21' => ['tests/Browser/inventory/stock.spec.ts', 'tests/Feature/Inventory/StockPagesTest.php'],
        'WF-28' => ['tests/Browser/reporting/home.spec.ts', 'tests/Browser/reporting/finance.spec.ts', 'tests/Browser/reporting/daily.spec.ts'],
        'WF-29' => ['tests/Browser/access/users.spec.ts', 'tests/Feature/Access/UserManagementTest.php'],
        'WF-31' => ['tests/Browser/operations/status.spec.ts', 'tests/Browser/audit/audit.spec.ts', 'tests/Feature/Audit/AuditViewsTest.php'],
    ];

    /** The workflows whose final proof is the operations verification, TASK-045 (TEST_STRATEGY section 12). */
    private const array OPERATIONS_WORKFLOWS = ['WF-32'];

    /** @var array<string, string> The text of the test files under each folder, read once. */
    private static array $corpus = [];

    public function test_every_suite_of_the_integrated_final_point_is_named_by_its_tests(): void
    {
        $suites = array_keys(self::integratedSuites());

        $this->assertCount(45, $suites, 'The integrated suites of ACCEPTANCE_SUITES section 3.');
        $this->assertSame([], self::unnamed($suites), 'Suites that no test names.');
    }

    public function test_every_race_guard_and_threat_of_those_suites_is_named_by_its_tests(): void
    {
        $integrated = self::integratedSuites();
        $proved = [];

        foreach ($integrated as $row) {
            foreach (self::identifiers('/\b(?:RACE|G|THR)-\d{2}\b/', $row[3] ?? '') as $identifier) {
                $proved[$identifier] = true;
            }
        }

        foreach (['6.1 Races', '6.2 Guards', '6.3 Threats'] as $section) {
            foreach (self::table('docs/11-tasks/TRACEABILITY.md', '### '.$section, '/\A(?:RACE|G|THR)-\d{2}\z/') as $row) {
                if (array_intersect(self::identifiers('/\b'.self::SUITE.'\b/', $row[3] ?? ''), array_keys($integrated)) !== []) {
                    $proved[$row[0]] = true;
                }
            }
        }

        $identifiers = array_map(strval(...), array_keys($proved));
        sort($identifiers);
        /** @var array<string, int> $families */
        $families = ['RACE' => 0, 'G' => 0, 'THR' => 0];

        foreach ($identifiers as $identifier) {
            $family = (string) strstr($identifier, '-', true);
            $families[$family] = ($families[$family] ?? 0) + 1;
        }

        // RACE-12, RACE-34 and G-12 are REC02's alone, THR-16 and THR-17 those of SEC02, DB01, REC01 and REC02:
        // the operations verification's (TASK-045).
        $this->assertSame(['RACE' => 33, 'G' => 26, 'THR' => 19], $families);
        $this->assertSame([], self::unnamed($identifiers), 'Races, guards and threats that no test names.');
    }

    public function test_every_requirement_of_this_final_point_is_accepted_by_a_suite_of_it(): void
    {
        $integrated = self::integratedSuites();
        $requirements = 0;
        $unaccepted = [];

        foreach (self::table('docs/11-tasks/TRACEABILITY.md', '## 2. Requirements', '/\AREQ-[A-Z0-9]+-\d{2}\z/') as $row) {
            if (! str_contains($row[4] ?? '', self::FINAL_TASK)) {
                continue;
            }

            $requirements++;

            // The final point's cell exists, so the suites' cell before it does too.
            if (array_intersect(self::identifiers('/\b'.self::SUITE.'\b/', $row[3]), array_keys($integrated)) === []) {
                $unaccepted[] = $row[0];
            }
        }

        $this->assertSame(123, $requirements, 'The requirements of TRACEABILITY section 2 whose final point is TASK-044.');
        $this->assertSame([], $unaccepted, 'Requirements that no integrated suite accepts.');
    }

    public function test_every_workflow_is_named_by_its_tests_or_proven_by_the_tests_listed_here(): void
    {
        $workflows = [];

        foreach (self::table('docs/11-tasks/TRACEABILITY.md', '## 3. Workflows', '/\AWF-\d{2} /') as $row) {
            $workflows[] = substr($row[0], 0, 5);
        }

        $this->assertCount(32, $workflows, 'The workflows of TRACEABILITY section 3.');
        $unproven = [];
        $root = self::root();

        foreach ($workflows as $workflow) {
            if (in_array($workflow, self::OPERATIONS_WORKFLOWS, true) || self::unnamed([$workflow]) === []) {
                continue;
            }

            $files = self::WORKFLOW_PROOFS[$workflow] ?? [];

            if ($files === []) {
                $unproven[] = $workflow;
            }

            foreach ($files as $file) {
                if (! is_file($root.'/'.$file)) {
                    $unproven[] = $workflow.' '.$file;
                }
            }
        }

        $this->assertSame([], $unproven, 'Workflows that no test names and no listed test proves.');
        $this->assertSame([], array_diff(array_keys(self::WORKFLOW_PROOFS), $workflows), 'Listed workflows that TRACEABILITY does not hold.');
    }

    public function test_every_page_is_named_by_a_browser_test_of_ux01(): void
    {
        // UX01 runs every page for every role (TASK-044 scope item 3; TEST_STRATEGY TS-25): each page of
        // TRACEABILITY section 9.1 has its browser test, which the command contract runs in CI.
        $pages = [];

        foreach (self::table('docs/11-tasks/TRACEABILITY.md', '### 9.1 Pages', '/\AUXP-\d{3} /') as $row) {
            $pages[] = substr($row[0], 0, 7);
        }

        $this->assertCount(61, $pages, 'The pages of TRACEABILITY section 9.1.');
        $this->assertSame([], self::unnamed($pages, 'tests/Browser'), 'Pages that no browser test names.');
    }

    /**
     * The suites of ACCEPTANCE_SUITES section 3 whose final point is integrated verification, each with its row.
     *
     * @return array<string, list<string>>
     */
    private static function integratedSuites(): array
    {
        $suites = [];

        foreach (self::table('docs/08-testing/ACCEPTANCE_SUITES.md', '## 3. Catalogue', '/\A'.self::SUITE.'\z/') as $row) {
            if (str_contains($row[5] ?? '', self::INTEGRATED)) {
                $suites[$row[0]] = $row;
            }
        }

        return $suites;
    }

    /**
     * The rows of the table under a heading, until the next heading, whose first cell matches the pattern.
     *
     * @return list<list<string>>
     */
    private static function table(string $document, string $heading, string $first): array
    {
        $text = file_get_contents(self::root().'/'.$document);

        if (! is_string($text)) {
            self::fail('Cannot read '.$document);
        }

        $rows = [];
        $inside = false;

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (str_starts_with($line, '#')) {
                $inside = rtrim($line) === $heading;

                continue;
            }

            if (! $inside || ! str_starts_with($line, '|')) {
                continue;
            }

            $cells = array_map(trim(...), explode('|', trim(trim($line), '|')));

            if (preg_match($first, $cells[0]) === 1) {
                $rows[] = $cells;
            }
        }

        self::assertNotSame([], $rows, $document.' '.$heading);

        return $rows;
    }

    /**
     * @return list<string>
     */
    private static function identifiers(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * The identifiers that no file under the folder names, this file apart.
     *
     * @param  list<string>  $identifiers
     * @return list<string>
     */
    private static function unnamed(array $identifiers, string $folder = 'tests'): array
    {
        $corpus = self::corpus($folder);
        $missing = [];

        foreach ($identifiers as $identifier) {
            if (preg_match('/\b'.preg_quote($identifier, '/').'\b/', $corpus) !== 1) {
                $missing[] = $identifier;
            }
        }

        return $missing;
    }

    private static function corpus(string $folder): string
    {
        if (isset(self::$corpus[$folder])) {
            return self::$corpus[$folder];
        }

        $corpus = '';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::root().'/'.$folder, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getRealPath() === realpath(__FILE__)) {
                continue;
            }

            if (! in_array($file->getExtension(), ['php', 'ts', 'tsx', 'json'], true)) {
                continue;
            }

            $text = file_get_contents($file->getPathname());
            $corpus .= is_string($text) ? $text."\n" : '';
        }

        self::$corpus[$folder] = $corpus;

        return $corpus;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
