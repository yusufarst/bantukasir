<?php

namespace Tests\Harness\Fixtures;

use App\Actions\Access\BootstrapInput;
use App\Actions\Access\BootstrapInstallation;
use App\Actions\Access\ConsumeLink;
use App\Actions\Access\CreateStaffAccount;
use App\Actions\Cash\AddReviewNote;
use App\Actions\Cash\CloseCashSession;
use App\Actions\Cash\CreateCashRegister;
use App\Actions\Cash\OpenCashSession;
use App\Actions\Catalog\AddBarcode;
use App\Actions\Catalog\CreateCategory;
use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\RetireBarcode;
use App\Actions\Catalog\UpdateProduct;
use App\Actions\Commands\CommandAction;
use App\Actions\Commands\CommandContext;
use App\Actions\Costing\CorrectCost;
use App\Actions\Inventory\ConfirmAdjustment;
use App\Actions\Inventory\ConfirmManualIssue;
use App\Actions\Inventory\ConfirmOpeningStock;
use App\Actions\Inventory\ConfirmReceiving;
use App\Actions\Inventory\ConfirmReversal;
use App\Actions\Inventory\ReleaseOnboarding;
use App\Actions\Inventory\ReplaceOpeningStock;
use App\Actions\Inventory\StartOnboarding;
use App\Actions\Inventory\WithdrawZeroCount;
use App\Actions\Sales\CheckoutSale;
use App\Actions\Sales\RecordCorrection;
use App\Actions\Sales\RecordDrawerFundedCorrection;
use App\Database\DatabaseRefused;
use App\Database\EnvironmentMarker;
use App\Domain\Access\Accounts;
use App\Domain\Access\OneTimeLinks;
use App\Domain\Access\Role;
use App\Domain\Access\StaffRoles;
use App\Domain\Cash\CashCount;
use App\Domain\Cash\DrawerRefunds;
use App\Domain\Cash\SessionSales;
use App\Domain\Commands\CommandIdentities;
use App\Domain\Commands\Envelope;
use App\Domain\Commands\Fingerprint;
use App\Domain\Commands\Operations;
use App\Domain\Commands\RecoveryEpoch;
use App\Domain\Commands\StoredResult;
use App\Domain\Configuration\BusinessProfiles;
use App\Domain\Configuration\ProfileFields;
use App\Domain\Inventory\OnboardingState;
use App\Domain\Inventory\PostingBlocks;
use App\Domain\Sales\Corrections\SaleCorrections;
use App\Domain\Sales\Sales;
use App\Models\User;
use App\Support\Numbers\Money;
use App\Support\Numbers\Quantity;
use App\Support\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Tests\Harness\Inventory\PostingBlockScenario;

/**
 * The fixture builder of the synthetic shop "Toko Contoh" (KEY_SCREENS
 * section 5; EXECUTION_CONTEXT section 10; TASK-004). It runs only where the
 * database's marker and the configured environment name are both test, local
 * or performance (ENVIRONMENTS ENV-04; D-159), never on any other: it lives in
 * the test harness, which the release build does not contain.
 *
 * Its people and shop are those of the previews, all invented. Fixtures are
 * created through the Actions and services, never by inserting rows
 * (TEST_STRATEGY section 3; EXC-45), so each Task that delivers an Action
 * extends this builder with the records it creates. Since TASK-011 the people's
 * accounts come from OP-01 (Hendra, the Owner) and RC-35 (the staff, created by
 * the Owner), and a password is set the one way a password is set, through a
 * one-time link issued by the broker and consumed by ConsumeLink. A password
 * is generated at run time and never committed (EXECUTION_CONTEXT EXC-63).
 */
final class TokoContoh
{
    public const string SHOP = 'Toko Contoh';

    /**
     * The people of KEY_SCREENS section 5 with their roles (D-032).
     */
    public const array PEOPLE = [
        'Hendra' => ['SUPER_ADMIN'],
        'Agus' => ['OPERATIONS_ADMIN'],
        'Rina' => ['CASHIER'],
        'Dewi' => ['CASHIER', 'OPERATIONS_ADMIN'],
    ];

    /**
     * The day around which the previews' numbers and dates lie.
     */
    public const string AROUND = '2026-10-17';

    /**
     * The environments whose database the fixtures may build on: test and
     * local, and the temporary performance target of ENVIRONMENTS section 2,
     * whose database holds only the synthetic dataset of the performance
     * harness (D-159; TASK-043 review R-11). Never drill, staging or
     * production.
     */
    public const array ENVIRONMENTS = ['test', 'local', 'performance'];

    /**
     * Builds the shop on the database of this connection, after the marker
     * check, and returns the marker it was built on.
     *
     * @throws DatabaseRefused on any database whose marker is not test, local or performance
     */
    public static function build(ConnectionInterface $connection): string
    {
        return EnvironmentMarker::require($connection, self::ENVIRONMENTS);
    }

    /**
     * The email of a person, under the reserved domain `.test`.
     */
    public static function email(string $person): string
    {
        self::roles($person);

        return strtolower($person).'@contoh.test';
    }

    /**
     * The person's account, created if it does not exist yet, ACTIVE, with a
     * new password that meets AICWDF-COMPAT-8, set through a one-time link;
     * every sign-in session of the account is revoked by the consumption.
     * Runs on the application's default connection, after the marker check.
     *
     * @return array{id: int, email: string, password: string}
     *
     * @throws DatabaseRefused
     */
    public static function person(string $person): array
    {
        self::build(DB::connection());

        $email = self::email($person);

        // The installation first: its Owner, Hendra, comes from OP-01's Action.
        self::shop();

        $account = app(Accounts::class)->findByEmail($email);

        if ($account !== null && ! $account->isActive()) {
            throw new LogicException(sprintf('The fixture account of %s is not ACTIVE.', $person));
        }

        $id = $account === null ? self::createStaff($person, $email, StaffRoles::namesOf(self::roles($person))) : $account->id;
        $password = self::newPassword();
        app(ConsumeLink::class)($id, self::link($person)['token'], $password);

        return ['id' => $id, 'email' => $email, 'password' => $password];
    }

    /**
     * The installation of Toko Contoh (TASK-010; EXECUTION_CONTEXT EXC-45):
     * the recovery epoch, the onboarding state NOT_STARTED and the first
     * BusinessProfile revision "Toko Contoh" with its pointer, whose actor is
     * the Owner Hendra. On a database without any account, epoch or
     * onboarding state it is OP-01's own Action that installs it, with Hendra
     * as the Owner, as the operator would; where the fixtures of earlier
     * Tasks already created accounts or the epoch, the same services write
     * only what is missing. Returns the internal key of the revision in force.
     *
     * @throws DatabaseRefused
     */
    public static function shop(): int
    {
        self::build(DB::connection());

        $profiles = app(BusinessProfiles::class);
        $current = $profiles->current();

        if ($current !== null) {
            return $current->id;
        }

        if (! DB::table('users')->exists() && app(RecoveryEpoch::class)->current() === null && app(OnboardingState::class)->current() === null) {
            $revision = app(BootstrapInstallation::class)(new BootstrapInput('Hendra', self::email('Hendra'), self::SHOP, 'Instalasi Toko Contoh untuk pengujian.'))->revisionId;

            // The fixtures hand over no link: the Owner's first one is revoked, so
            // that an account's only link is the one its test issues.
            DB::transaction(static function (): void {
                $found = app(Accounts::class)->findByEmail(self::email('Hendra'));
                $owner = $found === null ? null : app(Accounts::class)->lockForUpdate($found->id);

                if ($owner instanceof User) {
                    app(OneTimeLinks::class)->revoke($owner);
                }
            });

            return $revision;
        }

        return DB::transaction(static function () use ($profiles): int {
            $accounts = app(Accounts::class);
            $owner = $accounts->findByEmail(self::email('Hendra')) ?? $accounts->create('Hendra', self::email('Hendra'), self::roles('Hendra'));
            $epochs = app(RecoveryEpoch::class);
            $onboarding = app(OnboardingState::class);

            if ($epochs->current() === null) {
                $epochs->issue();
            }

            if ($onboarding->current() === null) {
                $onboarding->insertInitial();
            }

            return $profiles->insertFirst(new ProfileFields(self::SHOP), $owner->id, $owner->display_name);
        });
    }

    /**
     * The installation's recovery epoch as pages receive it (TASK-008),
     * issued through the Commands module's service if absent; the bootstrap
     * of TASK-010 issues it, and shop() installs it with the rest.
     *
     * @throws DatabaseRefused
     */
    public static function recoveryEpoch(): string
    {
        self::build(DB::connection());
        self::shop();
        $epochs = app(RecoveryEpoch::class);

        return $epochs->current() ?? DB::transaction(static fn (): string => $epochs->issue());
    }

    /**
     * A new one-time link for the person's existing account, replacing any
     * earlier one: the account's internal identity and the token.
     *
     * @return array{user: int, token: string}
     *
     * @throws DatabaseRefused
     */
    public static function link(string $person): array
    {
        self::build(DB::connection());

        $email = self::email($person);

        return DB::transaction(static function () use ($email, $person): array {
            $found = app(Accounts::class)->findByEmail($email);
            $account = $found === null ? null : app(Accounts::class)->lockForUpdate($found->id);

            if (! $account instanceof User) {
                throw new LogicException(sprintf('The fixture account of %s does not exist.', $person));
            }

            return ['user' => $account->id, 'token' => app(OneTimeLinks::class)->issue($account)];
        });
    }

    /**
     * Another staff account of the shop, beside the people of KEY_SCREENS section
     * 5, for a test that changes it (TASK-011): created by RC-35's Action, with
     * these roles and, unless asked not to, a password set through a link.
     *
     * @param  list<string>  $roles  the names of RC-35's payload
     * @return array{id: int, email: string, password: string|null}
     *
     * @throws DatabaseRefused
     */
    public static function staff(string $name, array $roles = ['cashier'], bool $withPassword = true): array
    {
        self::build(DB::connection());
        self::shop();

        $email = strtolower($name).'@contoh.test';
        $id = self::createStaff($name, $email, $roles);

        if (! $withPassword) {
            return ['id' => $id, 'email' => $email, 'password' => null];
        }

        $password = self::newPassword();
        app(ConsumeLink::class)($id, self::tokenFor($id), $password);

        return ['id' => $id, 'email' => $email, 'password' => $password];
    }

    /**
     * A new one-time link for an existing account, replacing any earlier one,
     * issued by the broker under the account's lock: its token.
     *
     * @throws DatabaseRefused
     */
    public static function tokenFor(int $id): string
    {
        self::build(DB::connection());

        return DB::transaction(static function () use ($id): string {
            $account = app(Accounts::class)->lockForUpdate($id);

            return $account instanceof User ? app(OneTimeLinks::class)->issue($account) : throw new LogicException('The fixture account exists.');
        });
    }

    /**
     * A random password of 24 characters that meets AICWDF-COMPAT-8: an
     * uppercase and a lowercase letter, a number and a symbol, then random
     * hexadecimal digits.
     */
    public static function newPassword(): string
    {
        return 'Kc7#'.bin2hex(random_bytes(10));
    }

    /**
     * A category of the shop, created by the Owner through RC-21's Action
     * (TASK-015; EXECUTION_CONTEXT EXC-45): its internal key.
     *
     * @throws DatabaseRefused
     */
    public static function category(string $name = 'Alat Tulis'): int
    {
        return self::asOwner(CreateCategory::class, CreateCategory::OPERATION, ['name' => $name]);
    }

    /**
     * A product of the shop, created by the Owner through RC-17's Action
     * (TASK-015; EXECUTION_CONTEXT EXC-45), in its own new category unless one
     * is given: its internal key.
     *
     * @param  array<string, mixed>  $fields  those of RC-17's payload that the test names
     *
     * @throws DatabaseRefused
     */
    public static function product(string $sku, array $fields = []): int
    {
        return self::asOwner(CreateProduct::class, CreateProduct::OPERATION, [
            'sku' => $sku,
            'name' => 'Pulpen Hitam',
            'categoryId' => $fields['categoryId'] ?? self::category(),
            'brand' => null,
            'baseUnit' => 'pcs',
            'quantityPrecision' => 0,
            'sellingPrice' => '7500',
            'minimumStock' => '0',
            ...$fields,
        ]);
    }

    /**
     * A new selling price of a product, set by the Owner through RC-18's Action (TASK-015;
     * EXECUTION_CONTEXT EXC-45), its other fields as they stand, at the version it stands at; the
     * price change of a cart that the till reviews (UXS-18; TASK-029).
     *
     * @throws DatabaseRefused
     */
    public static function reprice(int $product, string $price): void
    {
        $values = (array) DB::table('products')->where('id', $product)->first(['name', 'category_id', 'brand', 'base_unit', 'quantity_precision', 'minimum_stock', 'version']);
        $stored = $values['minimum_stock'] ?? null;
        // The stored minimum as a canonical quantity: "0.000" is "0", "2.500" is "2.5".
        $minimum = is_string($stored) && str_contains($stored, '.') ? rtrim(rtrim($stored, '0'), '.') : '0';

        self::asOwner(UpdateProduct::class, UpdateProduct::OPERATION, [
            'productId' => $product,
            'name' => $values['name'] ?? null,
            'categoryId' => $values['category_id'] ?? null,
            'brand' => $values['brand'] ?? null,
            'baseUnit' => $values['base_unit'] ?? null,
            'quantityPrecision' => $values['quantity_precision'] ?? null,
            'sellingPrice' => $price,
            'minimumStock' => $minimum,
        ], ['productVersion' => $values['version'] ?? null]);
    }

    /**
     * A manufacturer barcode of a product, attached by the Owner through RC-27's
     * Action (TASK-016; EXECUTION_CONTEXT EXC-45): its mapping's internal key.
     *
     * @throws DatabaseRefused
     */
    public static function barcode(int $product, string $token, ?string $symbology = null): int
    {
        return self::asOwner(AddBarcode::class, AddBarcode::OPERATION, ['productId' => $product, 'token' => $token, 'symbology' => $symbology]);
    }

    /**
     * Retires a mapping, by the Owner through RC-29's Action (TASK-016).
     *
     * @throws DatabaseRefused
     */
    public static function retireBarcode(int $mapping, string $reasonClass = 'OTHER'): void
    {
        self::asOwner(RetireBarcode::class, RetireBarcode::OPERATION, ['mappingId' => $mapping, 'reasonClass' => $reasonClass]);
    }

    /**
     * A receiving of the shop, confirmed by the Owner through RC-07's Action (TASK-021;
     * EXECUTION_CONTEXT EXC-45), at the versions its products stand at: its document's
     * internal key.
     *
     * @param  list<array{productId: int, quantity: string, cost: array<string, string>}>  $lines
     *
     * @throws DatabaseRefused
     */
    public static function receive(array $lines, ?string $reference = null, ?string $documentDate = null): int
    {
        $versions = [];

        foreach ($lines as $line) {
            $version = DB::table('products')->where('id', $line['productId'])->value('version');
            $versions[$line['productId']] = ['productId' => $line['productId'], 'version' => is_int($version) ? $version : 0];
        }

        return self::asOwner(ConfirmReceiving::class, ConfirmReceiving::OPERATION, ['reference' => $reference, 'documentDate' => $documentDate, 'lines' => $lines], ['products' => array_values($versions)]);
    }

    /**
     * One line of a product received at a KNOWN cost, through RC-07's Action (TASK-021): the
     * document's internal key.
     *
     * @throws DatabaseRefused
     */
    public static function stock(int $product, string $quantity, string $amount = '1000'): int
    {
        return self::receive([['productId' => $product, 'quantity' => $quantity, 'cost' => ['status' => 'KNOWN', 'amount' => $amount]]]);
    }

    /**
     * A manual issue of the shop, confirmed by the Owner through RC-08's Action (TASK-023;
     * EXECUTION_CONTEXT EXC-45), at the versions its products stand at: its internal
     * key.
     *
     * @param  list<array{productId: int, quantity: string}>  $lines
     *
     * @throws DatabaseRefused
     */
    public static function issue(array $lines, string $reasonCode = 'DAMAGED', ?string $note = null): int
    {
        $versions = [];

        foreach ($lines as $line) {
            $version = DB::table('products')->where('id', $line['productId'])->value('version');
            $versions[$line['productId']] = ['productId' => $line['productId'], 'version' => is_int($version) ? $version : 0];
        }

        return self::asOwner(ConfirmManualIssue::class, ConfirmManualIssue::OPERATION, ['reasonCode' => $reasonCode, 'note' => $note, 'lines' => $lines], ['products' => array_values($versions)]);
    }

    /**
     * A stock adjustment of the shop, confirmed by the Owner through RC-09's Action (TASK-024;
     * EXECUTION_CONTEXT EXC-45), at the versions its products stand at: its internal key. The
     * recent authentication of RC-09 is its route's, which this fixture does not pass through.
     *
     * @param  list<array{productId: int, direction: string, quantity: string, cost?: array<string, string>}>  $lines
     *
     * @throws DatabaseRefused
     */
    public static function adjust(array $lines, string $reason = 'Hitung fisik bulanan', string $countReference = 'HIT-01', string $reference = 'REF-01'): int
    {
        $versions = [];

        foreach ($lines as $line) {
            $version = DB::table('products')->where('id', $line['productId'])->value('version');
            $versions[$line['productId']] = ['productId' => $line['productId'], 'version' => is_int($version) ? $version : 0];
        }

        return self::asOwner(ConfirmAdjustment::class, ConfirmAdjustment::OPERATION, ['reason' => $reason, 'countReference' => $countReference, 'reference' => $reference, 'lines' => $lines], ['products' => array_values($versions)]);
    }

    /**
     * The Owner's correction or completion of a cost source through RC-15's Action (TASK-025;
     * EXECUTION_CONTEXT EXC-45), as the latest correction of the source stands: its internal key. The
     * recent authentication of RC-15 is its route's, which this fixture does not pass through.
     *
     * @throws DatabaseRefused
     */
    public static function correctCost(int $evidence, string $amount, string $reason = 'Nota pemasok', ?string $zeroEvidence = null): int
    {
        $latest = DB::table('cost_corrections')->where('evidence_id', $evidence)->max('correction_no');

        return self::asOwner(CorrectCost::class, CorrectCost::OPERATION, ['evidenceId' => $evidence, 'newCost' => ['amount' => $amount, ...($zeroEvidence === null ? [] : ['zeroEvidence' => $zeroEvidence])], 'reason' => $reason], ['correctionNo' => is_int($latest) ? $latest : 0]);
    }

    /**
     * The Owner's reversal of one movement through RC-10's Action (TASK-026; EXECUTION_CONTEXT
     * EXC-45): its internal key. The recent authentication of RC-10 is its route's, which this
     * fixture does not pass through.
     *
     * @throws DatabaseRefused
     */
    public static function reverse(int $movement, string $reason = 'Salah catat'): int
    {
        return self::asOwner(ConfirmReversal::class, ConfirmReversal::OPERATION, ['movementId' => $movement, 'reason' => $reason]);
    }

    /**
     * The onboarding version as it stands (TASK-035), which every onboarding and opening command expects.
     *
     * @throws DatabaseRefused
     */
    public static function onboardingVersion(): int
    {
        self::build(DB::connection());
        self::shop();
        $version = DB::table('onboarding_state')->where('id', 1)->value('version');

        return is_int($version) ? $version : throw new LogicException('The bootstrap inserts the onboarding state.');
    }

    /**
     * The Owner's start of onboarding through RC-12's Action (TASK-035; EXECUTION_CONTEXT EXC-45), at the
     * version it stands at. The recent authentication of RC-12 is its route's, which this fixture does
     * not pass through.
     *
     * @throws DatabaseRefused
     */
    public static function startOnboarding(): void
    {
        self::runAsOwner(StartOnboarding::class, StartOnboarding::OPERATION, [], ['onboardingVersion' => self::onboardingVersion()]);
    }

    /**
     * The Owner's release of onboarding through RC-13's Action (TASK-035), at the version it stands at.
     *
     * @throws DatabaseRefused
     */
    public static function releaseOnboarding(): void
    {
        self::runAsOwner(ReleaseOnboarding::class, ReleaseOnboarding::OPERATION, [], ['onboardingVersion' => self::onboardingVersion()]);
    }

    /**
     * An opening stock entry of these rows, confirmed by the Owner through RC-11's Action (TASK-035;
     * EXECUTION_CONTEXT EXC-45), at the versions that onboarding and its products stand at: its
     * internal key.
     *
     * @param  list<array{productId: int, quantity: string, countReference?: string|null, cost?: array<string, string>}>  $rows
     *
     * @throws DatabaseRefused
     */
    public static function opening(array $rows): int
    {
        $versions = [];

        foreach ($rows as $row) {
            $version = DB::table('products')->where('id', $row['productId'])->value('version');
            $versions[$row['productId']] = ['productId' => $row['productId'], 'version' => is_int($version) ? $version : 0];
        }

        return self::asOwner(ConfirmOpeningStock::class, ConfirmOpeningStock::OPERATION, ['rows' => $rows], ['onboardingVersion' => self::onboardingVersion(), 'products' => array_values($versions)]);
    }

    /**
     * One positive row of a product through RC-11's Action (TASK-035), at a KNOWN cost, or UNKNOWN when
     * the amount is null: its OPENING's internal key.
     *
     * @throws DatabaseRefused
     */
    public static function openingStock(int $product, string $quantity, ?string $amount = '1000', string $countReference = 'HIT-01'): int
    {
        self::opening([['productId' => $product, 'quantity' => $quantity, 'countReference' => $countReference, 'cost' => $amount === null ? ['status' => 'UNKNOWN'] : ['status' => 'KNOWN', 'amount' => $amount]]]);

        return self::openingOf($product);
    }

    /**
     * The latest OPENING of a product (TASK-035): its internal key.
     */
    public static function openingOf(int $product): int
    {
        $movement = DB::table('stock_movements')->where('product_id', $product)->where('movement_type', 'OPENING')->orderByDesc('id')->value('id');

        return is_int($movement) ? $movement : throw new LogicException('The product has an OPENING.');
    }

    /**
     * The opening line of an OPENING (TASK-035): its internal key.
     */
    public static function openingLineOf(int $movement): int
    {
        $line = DB::table('stock_movements')->where('id', $movement)->value('opening_line_id');

        return is_int($line) ? $line : throw new LogicException('The movement is an OPENING.');
    }

    /**
     * A zero count of a product on the checklist through RC-11's Action (TASK-035): its internal key.
     *
     * @throws DatabaseRefused
     */
    public static function zeroCount(int $product, ?string $countReference = null): int
    {
        self::opening([['productId' => $product, 'quantity' => '0', 'countReference' => $countReference]]);
        $zeroCount = DB::table('onboarding_zero_counts')->where('product_id', $product)->orderByDesc('id')->value('id');

        return is_int($zeroCount) ? $zeroCount : throw new LogicException('The row recorded its zero count.');
    }

    /**
     * The Owner's withdrawal of a zero count through RC-14's Action (TASK-035). The recent
     * authentication of RC-14 is its route's, which this fixture does not pass through.
     *
     * @throws DatabaseRefused
     */
    public static function withdrawZeroCount(int $zeroCount, string $reason = 'Salah hitung'): void
    {
        self::asOwner(WithdrawZeroCount::class, WithdrawZeroCount::OPERATION, ['zeroCountId' => $zeroCount, 'reason' => $reason], ['onboardingVersion' => self::onboardingVersion()]);
    }

    /**
     * The Owner's replacement of a reversed OPENING's line through RC-48's Action (TASK-035), at a KNOWN
     * cost, or UNKNOWN when the amount is null, at the versions that onboarding and the product stand at:
     * the replacement OPENING's internal key. The recent authentication of RC-48 is its route's.
     *
     * @throws DatabaseRefused
     */
    public static function replaceOpening(int $line, string $quantity, ?string $amount = '1000', string $reason = 'Hitung ulang', string $countReference = 'HIT-02'): int
    {
        $product = DB::table('opening_stock_lines')->where('id', $line)->value('product_id');
        $version = DB::table('products')->where('id', $product)->value('version');

        if (! is_int($product) || ! is_int($version)) {
            throw new LogicException('The line names its product.');
        }

        self::asOwner(ReplaceOpeningStock::class, ReplaceOpeningStock::OPERATION, [
            'replacesLineId' => $line,
            'quantity' => $quantity,
            'countReference' => $countReference,
            'cost' => $amount === null ? ['status' => 'UNKNOWN'] : ['status' => 'KNOWN', 'amount' => $amount],
            'reason' => $reason,
        ], ['onboardingVersion' => self::onboardingVersion(), 'productVersion' => $version]);

        return self::openingOf($product);
    }

    /**
     * A cash register of the shop, created by the Owner through RC-33's Action (TASK-027;
     * EXECUTION_CONTEXT EXC-45): its internal key. The recent authentication of RC-33 is its
     * route's, which this fixture does not pass through.
     *
     * @throws DatabaseRefused
     */
    public static function register(string $code = 'LACI-1', string $label = 'Laci 1', bool $active = true): int
    {
        return self::asOwner(CreateCashRegister::class, CreateCashRegister::OPERATION, ['code' => $code, 'label' => $label, 'active' => $active]);
    }

    /**
     * A cash session opened by a person of Toko Contoh as themselves through RC-02's Action (TASK-027;
     * EXECUTION_CONTEXT EXC-45): its internal key.
     *
     * @throws DatabaseRefused
     */
    public static function openSession(string $person, int $register, string $openingCash = '0'): int
    {
        self::build(DB::connection());
        self::shop();

        // The person's account as it is, its password and sign-in sessions kept; created on first use.
        $actor = app(Accounts::class)->findByEmail(self::email($person))->id ?? self::person($person)['id'];
        $envelope = new Envelope(OpenCashSession::OPERATION, Operations::VERSION, (string) Str::uuid(), (string) Str::uuid(), self::recoveryEpoch(), [], ['registerId' => $register, 'openingCash' => $openingCash]);
        $id = app(OpenCashSession::class)->execute(new CommandContext($actor, $envelope, app(Clock::class)->now()))->result['id'] ?? null;

        return is_int($id) ? $id : throw new LogicException('The fixture session was not opened.');
    }

    /**
     * The close of a session by its responsible user through RC-03's Action (TASK-030; EXECUTION_CONTEXT
     * EXC-45), against its activity version now, with the physical cash given or, by default, the
     * session's expected cash, its drawer-funded refunds taken out (TASK-034), a variance of Rp0: the
     * session's internal key. The user must hold no unresolved checkout receipt (G-27).
     *
     * @throws DatabaseRefused
     */
    public static function closeSession(int $session, ?string $physicalCash = null): int
    {
        self::build(DB::connection());

        $values = (array) DB::table('cash_sessions')->where('id', $session)->first(['responsible_user_id', 'activity_version', 'opening_cash']);
        $actor = $values['responsible_user_id'] ?? null;
        $version = $values['activity_version'] ?? null;
        $opening = $values['opening_cash'] ?? null;

        if (! is_int($actor) || ! is_int($version) || (! is_int($opening) && ! is_string($opening))) {
            throw new LogicException('The fixture session exists.');
        }

        $sales = SessionSales::of(app(Sales::class)->ofSession($session));
        $refunds = DrawerRefunds::of(app(SaleCorrections::class)->drawerRefundsOf($session));
        $physical = $physicalCash ?? CashCount::due(Money::fromDatabase($opening), $sales->cashApplied, $refunds->total)->toCanonical();
        $envelope = new Envelope(CloseCashSession::OPERATION, Operations::VERSION, (string) Str::uuid(), (string) Str::uuid(), self::recoveryEpoch(), ['activityVersion' => $version], ['sessionId' => $session, 'physicalCash' => $physical]);
        $id = app(CloseCashSession::class)->execute(new CommandContext($actor, $envelope, app(Clock::class)->now()))->result['id'] ?? null;

        return is_int($id) ? $id : throw new LogicException('The fixture session was not closed.');
    }

    /**
     * The Owner's review note on a CLOSED session through RC-43's Action (TASK-032; EXECUTION_CONTEXT
     * EXC-45): the note's internal key.
     *
     * @throws DatabaseRefused
     */
    public static function reviewNote(int $session, string $text = 'Selisih sudah dijelaskan kasir.'): int
    {
        return self::asOwner(AddReviewNote::class, AddReviewNote::OPERATION, ['sessionId' => $session, 'text' => $text]);
    }

    /**
     * A Sale by a person of Toko Contoh in their own OPEN session through RC-01's Action (TASK-028;
     * EXECUTION_CONTEXT EXC-45), at the price revisions its products stand at, paid by default in
     * CASH with the exact total: its internal key.
     *
     * @param  list<array{productId: int, quantity: string}>  $lines
     * @param  array<string, mixed>  $payment  RC-01's `payment`, when the test names one
     *
     * @throws DatabaseRefused
     */
    public static function sell(string $person, int $session, array $lines, array $payment = []): int
    {
        self::build(DB::connection());
        self::shop();

        // The person's account as it is, its password and sign-in sessions kept; created on first use.
        $actor = app(Accounts::class)->findByEmail(self::email($person))->id ?? self::person($person)['id'];
        $reviewed = [];
        $total = Money::zero();

        foreach ($lines as $line) {
            $values = (array) DB::table('products as p')->join('selling_price_revisions as r', 'r.id', '=', 'p.current_price_revision_id')->where('p.id', $line['productId'])->first(['p.quantity_precision', 'r.id', 'r.amount']);
            $precision = $values['quantity_precision'] ?? null;
            $revision = $values['id'] ?? null;
            $amount = $values['amount'] ?? null;

            if (! is_int($precision) || ! is_int($revision) || (! is_int($amount) && ! is_string($amount))) {
                throw new LogicException('A product of the fixture Sale exists, with its price in force.');
            }

            $reviewed[] = ['priceRevisionId' => $revision];
            $total = $total->plus(Money::lineTotal(Quantity::of($line['quantity'], $precision), Money::fromDatabase($amount)));
        }

        $payload = ['sessionId' => $session, 'lines' => $lines, 'payment' => $payment === [] ? ['method' => 'CASH', 'tendered' => $total->toCanonical()] : $payment];
        $envelope = new Envelope(CheckoutSale::OPERATION, Operations::VERSION, (string) Str::uuid(), (string) Str::uuid(), self::recoveryEpoch(), ['lines' => $reviewed], $payload);
        $id = app(CheckoutSale::class)->execute(new CommandContext($actor, $envelope, app(Clock::class)->now()))->result['id'] ?? null;

        return is_int($id) ? $id : throw new LogicException('The fixture Sale was not committed.');
    }

    /**
     * The Owner's correction of a Sale — a refund paid from the Owner's own funds or by bank transfer, a
     * return, or both — through RC-06's Action (TASK-033; EXECUTION_CONTEXT EXC-45): its internal key. A
     * line's amounts default to zero. The recent authentication of RC-06 is its route's, which this
     * fixture does not pass through.
     *
     * @param  list<array{saleLineId: int, refundAmount?: string, returnedSaleable?: string, returnedNotSaleable?: string}>  $lines
     * @param  array{method: string, reference: string}|null  $payout  null for a return without money
     *
     * @throws DatabaseRefused
     */
    public static function correct(int $sale, array $lines, ?array $payout = null, string $reason = 'Barang dikembalikan pembeli'): int
    {
        $payload = [
            'saleId' => $sale,
            'lines' => array_map(static fn (array $line): array => [
                'saleLineId' => $line['saleLineId'],
                'refundAmount' => $line['refundAmount'] ?? '0',
                'returnedSaleable' => $line['returnedSaleable'] ?? '0',
                'returnedNotSaleable' => $line['returnedNotSaleable'] ?? '0',
            ], $lines),
            'reason' => $reason,
            ...($payout === null ? [] : ['payout' => $payout]),
        ];

        return self::asOwner(RecordCorrection::class, RecordCorrection::OPERATION, $payload);
    }

    /**
     * The Owner's CASH refund paid from the drawer of an OPEN session, with or without a return, through
     * RC-05's Action (TASK-034; EXECUTION_CONTEXT EXC-45): its correction's internal key. A line's returns
     * default to zero. The recent authentication of RC-05 is its route's, which this fixture does not pass
     * through.
     *
     * @param  list<array{saleLineId: int, refundAmount: string, returnedSaleable?: string, returnedNotSaleable?: string}>  $lines
     *
     * @throws DatabaseRefused
     */
    public static function refundFromDrawer(int $sale, int $session, array $lines, string $reason = 'Uang dikembalikan dari laci'): int
    {
        $payload = [
            'saleId' => $sale,
            'lines' => array_map(static fn (array $line): array => [
                'saleLineId' => $line['saleLineId'],
                'refundAmount' => $line['refundAmount'],
                'returnedSaleable' => $line['returnedSaleable'] ?? '0',
                'returnedNotSaleable' => $line['returnedNotSaleable'] ?? '0',
            ], $lines),
            'reason' => $reason,
            'payout' => ['sessionId' => $session],
        ];

        return self::asOwner(RecordDrawerFundedCorrection::class, RecordDrawerFundedCorrection::OPERATION, $payload);
    }

    /**
     * The lines of a Sale in their order (TASK-028): their internal keys.
     *
     * @return list<int>
     */
    public static function saleLinesOf(int $sale): array
    {
        $lines = [];

        foreach (DB::table('sale_lines')->where('sale_id', $sale)->orderBy('line_no')->pluck('id') as $id) {
            $lines[] = is_int($id) ? $id : throw new LogicException('A Sale line has its key.');
        }

        return $lines;
    }

    /**
     * The SALE_ISSUE of a Sale's first line (TASK-028): its internal key.
     */
    public static function saleIssueOf(int $sale): int
    {
        $movement = DB::table('stock_movements as m')->join('sale_lines as l', 'l.id', '=', 'm.sale_line_id')->where('l.sale_id', $sale)->orderBy('l.line_no')->value('m.id');

        return is_int($movement) ? $movement : throw new LogicException('The Sale posted its SALE_ISSUE.');
    }

    /**
     * The movement of a receiving document's first line, or of a manual issue's (TASK-026): its
     * internal key.
     */
    public static function movementOf(int $document, string $kind = 'RECEIPT'): int
    {
        $movement = $kind === 'RECEIPT'
            ? DB::table('stock_movements as m')->join('receiving_lines as l', 'l.id', '=', 'm.receiving_line_id')->where('l.receiving_document_id', $document)->orderBy('l.line_no')->value('m.id')
            : DB::table('stock_movements as m')->join('manual_issue_lines as l', 'l.id', '=', 'm.manual_issue_line_id')->where('l.manual_issue_id', $document)->orderBy('l.line_no')->value('m.id');

        return is_int($movement) ? $movement : throw new LogicException('The document posted its movement.');
    }

    /**
     * The cost source of a movement, the evidence of an OPENING, a RECEIPT or a positive ADJUSTMENT
     * (TASK-025): its internal key.
     */
    public static function evidenceOf(int $movement): int
    {
        $evidence = DB::table('acquisition_cost_evidence')->where('movement_id', $movement)->value('id');

        return is_int($evidence) ? $evidence : throw new LogicException('The movement carries cost evidence.');
    }

    /**
     * A posting block of a product, through the Inventory module's block service, until the
     * reconciliation of TASK-036 exists (TASK-021 scope item 7; EXECUTION_CONTEXT EXC-45): its
     * internal key.
     *
     * @throws DatabaseRefused
     */
    public static function postingBlock(int $product, string $detailCode = 'BALANCE_MISMATCH'): int
    {
        self::build(DB::connection());

        return PostingBlockScenario::write($product, $detailCode, self::recoveryEpoch());
    }

    /**
     * The Owner's reopening of a block, through the same service, until RC-16 of TASK-036
     * exists (TASK-021 scope item 7).
     *
     * @throws DatabaseRefused
     */
    public static function reopenPostings(int $block, ?string $reason = null): void
    {
        self::build(DB::connection());

        $owner = User::query()->where('role_super_admin', true)->where('status', 'ACTIVE')->firstOrFail();
        $envelope = new Envelope('posting_block.reopen', Operations::VERSION, (string) Str::uuid(), (string) Str::uuid(), self::recoveryEpoch(), [], ['blockId' => $block]);

        DB::transaction(static function () use ($owner, $envelope, $block, $reason): void {
            $identities = app(CommandIdentities::class);
            $fingerprint = Fingerprint::of($envelope->operation, $envelope->version, Fingerprint::user($owner->id), [], $envelope->payload);
            $command = $identities->insertCommand($envelope, $owner->id, $fingerprint, app(Clock::class)->now()->format('Y-m-d H:i:s.uP'));

            app(PostingBlocks::class)->reopen($block, $owner->id, $owner->display_name, $reason, $command);
            $identities->recordResult($command, new StoredResult('posting_block', $block));
        });
    }

    /**
     * The result's key of a command that the Owner runs through its Action.
     *
     * @param  class-string<CommandAction>  $action
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $expected
     */
    private static function asOwner(string $action, string $operation, array $payload, array $expected = []): int
    {
        $id = self::runAsOwner($action, $operation, $payload, $expected)['id'] ?? null;

        return is_int($id) ? $id : throw new LogicException(sprintf('The fixture of %s was not created.', $operation));
    }

    /**
     * The result of a command that the Owner runs through its Action, also one that names no record, as
     * the start and the release of onboarding (TASK-035).
     *
     * @param  class-string<CommandAction>  $action
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $expected
     * @return array<array-key, mixed>|null
     */
    private static function runAsOwner(string $action, string $operation, array $payload, array $expected = []): ?array
    {
        self::build(DB::connection());
        self::shop();

        $owner = User::query()->where('role_super_admin', true)->where('status', 'ACTIVE')->firstOrFail();
        $envelope = new Envelope($operation, Operations::VERSION, (string) Str::uuid(), (string) Str::uuid(), self::recoveryEpoch(), $expected, $payload);

        return app($action)->execute(new CommandContext($owner->id, $envelope, app(Clock::class)->now()))->result;
    }

    /**
     * The staff account of a person, created by the Owner through RC-35's
     * Action (EXECUTION_CONTEXT EXC-45), as the page would, without its link.
     *
     * @param  list<string>  $roles  the names of RC-35's payload
     */
    private static function createStaff(string $person, string $email, array $roles): int
    {
        $owner = User::query()->where('role_super_admin', true)->where('status', 'ACTIVE')->firstOrFail();
        $envelope = new Envelope(
            CreateStaffAccount::OPERATION,
            Operations::VERSION,
            (string) Str::uuid(),
            (string) Str::uuid(),
            self::recoveryEpoch(),
            [],
            ['displayName' => $person, 'email' => $email, 'roles' => $roles],
        );
        $outcome = app(CreateStaffAccount::class)->execute(new CommandContext($owner->id, $envelope, app(Clock::class)->now()));
        $id = $outcome->result['id'] ?? null;

        return is_int($id) ? $id : throw new LogicException(sprintf('The fixture account of %s was not created.', $person));
    }

    /**
     * @return non-empty-list<Role>
     */
    private static function roles(string $person): array
    {
        if (! array_key_exists($person, self::PEOPLE)) {
            throw new InvalidArgumentException(sprintf('%s is not a person of Toko Contoh (KEY_SCREENS section 5).', $person));
        }

        return array_map(static fn (string $role): Role => Role::from($role), self::PEOPLE[$person]);
    }
}
