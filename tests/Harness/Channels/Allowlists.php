<?php

namespace Tests\Harness\Channels;

/**
 * The allowlists of the sensitive channels, per role (SECURITY_MODEL
 * SEC-CH-01, SEC-CH-02, SEC-PR-03; suite AUTH02; TASK-007 scope item 3): the
 * paths of every field that each channel may carry to each kind of account.
 * A path names a field by its keys from the top, with `*` for every item of
 * a list or every key of a map. ChannelInspector compares what a response
 * really carries with these lists, exactly: a field the list does not name is
 * a leak, and a field it names that is missing is a defect of the test data.
 *
 * Every later Task adds the pages and JSON reads it serves, per role, and the
 * secrets that must never appear in them (EXECUTION_CONTEXT section 10).
 */
final class Allowlists
{
    /** The kinds of account of the matrix, and a visitor without a sign-in session. */
    public const array ACTORS = ['owner', 'ops', 'cashier', 'combined', 'guest'];

    /**
     * SEC-CH-02: the shared props of a page of a signed-in user, the same
     * fields for every role — its identity, display name, roles and capability
     * flags, and the limits of its sign-in session — beside Inertia's own
     * validation-error channel (SEC-CH-03) and the once prop of the dictionary
     * (ADR-005), which the inspector checks apart.
     */
    public const array SHARED_SIGNED_IN = [
        'auth',
        'auth.user',
        'auth.user.id',
        'auth.user.displayName',
        'auth.user.roles',
        'auth.user.roles.*',
        'auth.user.capabilities',
        'auth.user.capabilities.*',
        'auth.session',
        'auth.session.idleLimit',
        'auth.session.idleEndsIn',
        'auth.session.absoluteEndsAt',
        'auth.session.absoluteEndsIn',
        'errors',
        // The recovery epoch of every command envelope (TASK-009).
        'recoveryEpoch',
        // The shop's name, initials and accent for the shell (TASK-010;
        // SEC-CH-02 as amended).
        'shop',
        'shop.name',
        'shop.initials',
        'shop.accent',
    ];

    /** The shared props before sign-in: nobody's data; `auth`, `recoveryEpoch` and `shop` are null (TASK-009, TASK-010). */
    public const array SHARED_GUEST = ['auth', 'errors', 'recoveryEpoch', 'shop'];

    /**
     * The page props of each Inertia page, per kind of account; `*` for every
     * kind that may open it.
     *
     * @var array<string, array<string, list<string>>>
     */
    public const array PAGES = [
        'access/SignIn' => ['guest' => ['notice']],
        'access/SetPassword' => ['guest' => ['passwordSet']],
        'access/Account' => ['*' => ['account', 'account.displayName', 'account.email', 'account.roles', 'account.roles.*', 'account.owner', 'passwordChanged']],
        'access/ChangePassword' => ['*' => []],
        'shell/Error' => ['*' => ['state', 'retryAfter'], 'guest' => ['state', 'retryAfter']],
        // UXP-006 (TASK-009): no props; the list is built in the browser from
        // the references and RD-04.
        'commands/Requests' => ['*' => []],
        // UXP-601, UXP-607 and UXP-608, the Owner's alone (TASK-010): the
        // entries of the index, and the revisions, the earlier ones with at
        // least one.
        'access/Settings' => ['owner' => ['entries', 'entries.*', 'entries.*.id', 'entries.*.href']],
        'configuration/Profile' => ['owner' => [
            'current', 'current.id', 'current.number', 'current.shopName', 'current.address', 'current.contact', 'current.email', 'current.documentHeader',
            'current.documentFooter', 'current.documentIdentity', 'current.accentToken', 'current.logo', 'current.createdAt', 'current.actorDisplayName',
            'earlier', 'earlier.*', 'earlier.*.id', 'earlier.*.number', 'earlier.*.shopName', 'earlier.*.address', 'earlier.*.contact', 'earlier.*.email',
            'earlier.*.documentHeader', 'earlier.*.documentFooter', 'earlier.*.documentIdentity', 'earlier.*.accentToken', 'earlier.*.logo', 'earlier.*.createdAt',
            'earlier.*.actorDisplayName',
        ]],
        'configuration/ProfileEdit' => ['owner' => [
            'current', 'current.id', 'current.number', 'current.shopName', 'current.address', 'current.contact', 'current.email', 'current.documentHeader',
            'current.documentFooter', 'current.documentIdentity', 'current.accentToken', 'current.logo', 'current.createdAt', 'current.actorDisplayName',
            'accents', 'accents.*',
        ]],
        // The user pages, the Owner's alone (TASK-011). UXP-606 carries only whose
        // link it is for: never the link (SEC-ACC-05).
        'access/OwnerDetails' => ['owner' => ['account', 'account.displayName', 'account.email', 'account.version']],
        'access/Users' => ['owner' => ['users', 'users.*', 'users.*.id', 'users.*.displayName', 'users.*.email', 'users.*.roles', 'users.*.roles.*', 'users.*.status', 'users.*.holdsSession', 'filters', 'filters.status', 'filters.role']],
        // The cash pages (TASK-027): UXP-609 and UXP-610, the Owner's alone, the registers with the
        // name of the responsible user of an OPEN session; UXP-104, for every holder of CAP-21, the
        // registers available now, never a session, an amount or another user.
        'cash/Registers' => ['owner' => ['registers', 'registers.*', ...self::REGISTER_ROW]],
        'cash/RegisterForm' => ['owner' => ['register', 'register.id', 'register.code', 'register.label', 'register.active', 'register.version', 'register.openBy']],
        'cash/OpenSession' => ['*' => ['registers', 'registers.*', 'registers.*.id', 'registers.*.code', 'registers.*.label']],
        // The close and the session pages (TASK-030), for every holder of CAP-21 on its own sessions and
        // the Owner on every one: UXP-105's header, its close preview a deferred prop read apart; UXP-205's
        // page of sessions with its filters, and the Owner's registers and people of the filters, empty
        // lists for anyone else; UXP-206's session with its figures and, once CLOSED, its count. Never a
        // cost, a margin or a profit (BR-CASH-20).
        'cash/CloseSession' => ['*' => ['session', 'session.id', 'session.number', 'session.registerCode', 'session.registerLabel']],
        'cash/Sessions' => [
            'owner' => [...self::SESSION_LIST, 'registers.*', 'registers.*.id', 'registers.*.code', 'registers.*.label', 'responsibles.*', 'responsibles.*.id', 'responsibles.*.displayName'],
            'cashier' => self::SESSION_LIST,
            'combined' => self::SESSION_LIST,
        ],
        // A CLOSED session's drawer-funded refunds beside the variance (UXI-143; TASK-034), each as the report
        // froze it with the Owner as actor; an empty list while OPEN or without one, the full rows apart.
        'cash/Session' => ['*' => [...self::SESSION, ...self::SESSION_FIGURES, 'drawerRefunds']],
        'cash/Session#refunds' => ['*' => [...self::SESSION, ...self::SESSION_FIGURES, ...self::REPORT_REFUNDS]],
        // UXP-207, the Owner's alone (TASK-032): the session's header with its responsible user; its close
        // preview a deferred prop read apart.
        'cash/AssistedClose' => ['owner' => ['session', 'session.id', 'session.number', 'session.registerCode', 'session.registerLabel', 'session.responsible']],
        // The till and its payment view (TASK-029), for every holder of CAP-21 in its own OPEN session: the
        // view, the session's header, the onboarding freeze and the active categories of the search's
        // filter; never a product, a price or a cost, which RD-01 carries. The receipt, for its cashier and
        // the Owner: the snapshot and the shop identity it froze as `issuer`, beside the shell's shared
        // `shop`, never a cost (BR-COST-08).
        'sales/Till' => ['*' => ['view', 'session', 'session.id', 'session.number', 'session.register', 'postingFrozen', ...self::CATEGORIES]],
        'sales/Receipt' => ['*' => [
            'receipt', 'receipt.saleId', 'receipt.number', 'receipt.issuedAt', 'receipt.cashier', 'receipt.sessionNumber', 'receipt.method', 'receipt.total', 'receipt.tendered',
            'receipt.change', 'receipt.customerName', 'receipt.lines', 'receipt.lines.*', 'receipt.lines.*.lineNo', 'receipt.lines.*.sku', 'receipt.lines.*.name', 'receipt.lines.*.unit',
            'receipt.lines.*.quantity', 'receipt.lines.*.unitPrice', 'receipt.lines.*.lineTotal',
            'issuer', 'issuer.name', 'issuer.identity', 'issuer.address', 'issuer.contact', 'issuer.email', 'issuer.header', 'issuer.footer', 'issuer.logo',
        ]],
        // The print views and the Sales pages (TASK-031), for a holder of CAP-21 on its own and the Owner
        // on every one: RP-103P, the receipt's snapshot as RP-103 gives it with its template, size and copy
        // marker; RP-206P, the report's snapshot with the shop's name and document identity; UXP-201's page
        // of Sales with its filters, and the Owner's registers and people, empty lists for anyone else;
        // UXP-202's Sale with its frozen lines and its payment. Never a cost or a profit (BR-COST-08).
        'documents/ReceiptPrint' => ['*' => [
            'receipt', 'receipt.saleId', 'receipt.number', 'receipt.issuedAt', 'receipt.cashier', 'receipt.sessionNumber', 'receipt.method', 'receipt.total', 'receipt.tendered',
            'receipt.change', 'receipt.customerName', 'receipt.lines', 'receipt.lines.*', 'receipt.lines.*.lineNo', 'receipt.lines.*.sku', 'receipt.lines.*.name', 'receipt.lines.*.unit',
            'receipt.lines.*.quantity', 'receipt.lines.*.unitPrice', 'receipt.lines.*.lineTotal',
            'issuer', 'issuer.name', 'issuer.identity', 'issuer.address', 'issuer.contact', 'issuer.email', 'issuer.header', 'issuer.footer', 'issuer.logo',
            'template', 'size', 'copy',
        ]],
        'documents/SessionReportPrint' => ['*' => [...self::REPORT_PRINT, 'report.drawerRefundRows']],
        // DC-02 row 8 with its rows, each drawer-funded refund as the snapshot froze it (TASK-034).
        'documents/SessionReportPrint#refunds' => ['*' => [
            ...self::REPORT_PRINT, 'report.drawerRefundRows', 'report.drawerRefundRows.*', 'report.drawerRefundRows.*.saleNumber', 'report.drawerRefundRows.*.reference',
            'report.drawerRefundRows.*.amount', 'report.drawerRefundRows.*.recordedAt', 'report.drawerRefundRows.*.owner',
        ]],
        'sales/Index' => [
            'owner' => [...self::SALE_LIST, 'registers.*', 'registers.*.id', 'registers.*.code', 'registers.*.label', 'cashiers.*', 'cashiers.*.id', 'cashiers.*.displayName'],
            'cashier' => self::SALE_LIST,
            'combined' => self::SALE_LIST,
        ],
        // For the Owner also the linked corrections (UXI-120) and whether anything remains to correct
        // (UXI-118; TASK-034): an empty list without one, its entries apart.
        'sales/Show' => [
            'owner' => [...self::SALE_DETAIL, 'corrections', 'refundable'],
            'cashier' => self::SALE_DETAIL,
            'combined' => self::SALE_DETAIL,
        ],
        'sales/Show#corrections' => ['owner' => [...self::SALE_DETAIL, ...self::CORRECTIONS, 'refundable']],
        // UXP-203 and UXP-204, the Owner's alone (TASK-034): the Sale's lines with what remains on each and
        // every OPEN session with its expected cash; the committed correction, here a drawer-funded one with
        // its session and its returns. Never a cost.
        'sales/Refund' => ['owner' => [
            'sale', 'sale.id', 'sale.number',
            'lines', 'lines.*', 'lines.*.saleLineId', 'lines.*.lineNo', 'lines.*.name', 'lines.*.sku', 'lines.*.unit', 'lines.*.quantityPrecision', 'lines.*.quantity',
            'lines.*.lineTotal', 'lines.*.remainingAmount', 'lines.*.remainingQuantity',
            'sessions', 'sessions.*', 'sessions.*.id', 'sessions.*.number', 'sessions.*.registerCode', 'sessions.*.registerLabel', 'sessions.*.responsible', 'sessions.*.expectedCash',
        ]],
        'sales/RefundRecorded' => ['owner' => [
            'sale', 'sale.id', 'sale.number', 'correction', 'correction.id', 'correction.recordedAt', 'correction.reason', 'correction.actor', 'correction.refund',
            'correction.refund.amount', 'correction.refund.method', 'correction.refund.fundingSource', 'correction.refund.reference', 'correction.refund.drawer',
            'correction.refund.drawer.sessionId', 'correction.refund.drawer.sessionNumber', 'correction.refund.drawer.registerCode', 'correction.refund.drawer.registerLabel',
            'correction.lines', 'correction.lines.*', 'correction.lines.*.saleLineId', 'correction.lines.*.lineNo', 'correction.lines.*.name', 'correction.lines.*.unit',
            'correction.lines.*.quantityPrecision', 'correction.lines.*.refundAmount', 'correction.lines.*.returnedSaleable', 'correction.lines.*.returnedNotSaleable',
        ]],
        'access/UserCreate' => ['owner' => []],
        // UXP-604 also names the account's OPEN cash session, null without one (UXI-340; TASK-030).
        'access/User' => ['owner' => ['user', 'user.id', 'user.displayName', 'user.email', 'user.roles', 'user.roles.*', 'user.status', 'user.version', 'user.passwordSet', 'user.linkExpiresAt', 'user.superAdmin', 'user.self', 'openSession', 'openSession.id']],
        'access/UserEdit' => ['owner' => ['user', 'user.id', 'user.displayName', 'user.email', 'user.roles', 'user.roles.*', 'user.version']],
        'access/LinkHandover' => ['owner' => ['user', 'user.id', 'user.displayName']],
        // The catalogue pages (TASK-017), for every kind of account that CAP-04 opens
        // them to: never a cost, a valuation or a margin (BR-CAT-26). TASK-022 and TASK-025
        // add their sections to UXP-302.
        'catalog/Products' => ['*' => ['filters', 'filters.q', 'filters.category', 'filters.brand', 'filters.status', 'filters.page', 'filters.import', ...self::CATEGORIES, 'canPrintLabels']],
        // UXP-308 (TASK-019): the column list of DC-04.
        'catalog/Import' => ['*' => ['columns', 'columns.*', 'columns.*.header', 'columns.*.required', 'canManageCategories']],
        'catalog/ProductCreate' => ['*' => [...self::CATEGORIES, 'code']],
        'catalog/Product' => ['*' => [
            ...self::PRODUCT,
            'priceHistory', 'priceHistory.*', 'priceHistory.*.amount', 'priceHistory.*.startedAt', 'priceHistory.*.actorDisplayName',
            'barcodes', 'barcodes.*', 'barcodes.*.mappingId', 'barcodes.*.token', 'barcodes.*.kind', 'barcodes.*.active', 'barcodes.*.reasonClass',
            'canCorrectBarcode', 'canChangePhoto', 'canPrintLabels',
            // The section "Stok" (UXI-167; TASK-022), for a full holder of CAP-14: never a cost.
            'stock', 'stock.onHand', 'stock.minimum', 'stock.state',
        ]],
        // UXP-305, the Owner's alone (TASK-020): the product it opened from.
        'catalog/BarcodeCorrection' => ['owner' => ['product', 'product.id']],
        // UXP-306 and its print view (TASK-018): a label is the code, the name and the
        // SKU, never a cost or a price (BR-CAT-35).
        'catalog/Labels' => ['*' => ['product', 'product.id', 'product.name', 'barcodes', 'barcodes.*', 'barcodes.*.mappingId', 'barcodes.*.token']],
        'documents/LabelPrint' => ['*' => ['label', 'label.name', 'label.sku', 'label.code', 'label.count']],
        'catalog/ProductEdit' => ['*' => [...self::PRODUCT, ...self::CATEGORIES]],
        'catalog/Categories' => ['*' => ['filters', 'filters.status', ...self::CATEGORIES]],
        // The stock pages (TASK-022), for every kind of account that CAP-14 opens them to: no
        // cost in the list, the history or a movement; the movement's cost evidence for the
        // Owner alone (CAP-20).
        'inventory/Stock' => ['*' => ['filters', 'filters.q', 'filters.state', 'filters.category', 'filters.perPage', ...self::CATEGORIES, ...self::STOCK_LIST_PROP, 'postingFrozen']],
        'inventory/History' => ['*' => [
            'filters', 'filters.products', 'filters.products.*', 'filters.type', 'filters.from', 'filters.to', 'products', 'products.*', 'products.*.id', 'products.*.name',
            'products.*.sku', 'opener', 'postingFrozen',
            'history', 'history.rows', 'history.rows.*', 'history.rows.*.id', 'history.rows.*.productSequence', 'history.rows.*.recordedAt', 'history.rows.*.type',
            'history.rows.*.quantity', 'history.rows.*.baseUnit', 'history.rows.*.quantityPrecision', 'history.rows.*.product', 'history.rows.*.product.id',
            'history.rows.*.product.name', 'history.rows.*.product.sku', 'history.rows.*.actorDisplayName', 'history.rows.*.source', 'history.rows.*.source.kind',
            'history.rows.*.source.id', 'history.rows.*.source.at', 'history.nextCursor', 'history.previousCursor',
        ]],
        'inventory/Movement' => [
            // The Owner's: whether the onboarding freeze is on, for "Batalkan mutasi" (UXI-227; TASK-026), and
            // whether a restore hold waits, while which an OPENING's is not offered (UXI-228; TASK-052).
            'owner' => [...self::MOVEMENT, 'costEvidence', 'costEvidence.evidenceId', 'costEvidence.status', 'costEvidence.total', 'costEvidence.zeroNote', 'costEvidence.corrections', 'postingFrozen', 'restoreHeld'],
            'ops' => self::MOVEMENT,
            'combined' => self::MOVEMENT,
        ],
        // The receiving pages (TASK-022), for every kind of account that CAP-11 opens them to:
        // the purchase cost of each line (CAP-12, D-033, D-047) — since TASK-025 as it is now, with
        // the mark and the cost at confirmation; a zero's evidence or reason, the cost source and
        // the correction history for the Owner alone.
        'inventory/Receivings' => ['*' => [
            'filters', 'filters.from', 'filters.to', 'filters.q', 'postingFrozen',
            'receivings', 'receivings.rows', 'receivings.rows.*', 'receivings.rows.*.id', 'receivings.rows.*.confirmedAt', 'receivings.rows.*.reference',
            'receivings.rows.*.lineCount', 'receivings.rows.*.actorDisplayName', 'receivings.nextCursor', 'receivings.previousCursor',
        ]],
        'inventory/ReceivingCreate' => ['*' => ['postingFrozen', 'zeroAllowed', ...self::CATEGORIES]],
        'inventory/Receiving' => [
            'owner' => [
                ...self::RECEIVING, 'lines.*.zeroNote', 'lines.*.evidenceId', 'lines.*.correctionNo', 'lines.*.corrections', 'lines.*.corrections.*', 'lines.*.corrections.*.correctionNo',
                'lines.*.corrections.*.oldAmount', 'lines.*.corrections.*.newAmount', 'lines.*.corrections.*.zeroNote', 'lines.*.corrections.*.reason', 'lines.*.corrections.*.recordedAt',
                'lines.*.corrections.*.actorDisplayName',
                // "Batalkan mutasi" per line (UXI-250; TASK-026).
                'lines.*.reversed', 'postingFrozen',
            ],
            'ops' => self::RECEIVING,
            'combined' => self::RECEIVING,
        ],
        // The manual issue pages (TASK-023), for every kind of account that CAP-13 opens them to:
        // no cost, since an allocation is the Owner's figure of the reports (ADR-008 section 6).
        'inventory/Issues' => ['*' => [
            'filters', 'filters.from', 'filters.to', 'filters.reason', 'postingFrozen',
            'issues', 'issues.rows', 'issues.rows.*', 'issues.rows.*.id', 'issues.rows.*.confirmedAt', 'issues.rows.*.reasonCode',
            'issues.rows.*.lineCount', 'issues.rows.*.actorDisplayName', 'issues.nextCursor', 'issues.previousCursor',
        ]],
        'inventory/IssueCreate' => ['*' => ['postingFrozen']],
        // The Owner's also: "Batalkan mutasi" per line (UXI-266; TASK-026).
        'inventory/Issue' => [
            'owner' => [...self::ISSUE, 'lines.*.reversed', 'postingFrozen'],
            'ops' => self::ISSUE,
            'combined' => self::ISSUE,
        ],
        // UXP-411, the Owner's alone (TASK-026): the movement to reverse, its exact inverse and the
        // stock now and after, never a cost.
        'inventory/Reversal' => ['owner' => [
            'source', 'source.movementId', 'source.type', 'source.quantity', 'source.inverse', 'source.baseUnit', 'source.quantityPrecision', 'source.recordedAt',
            'source.product', 'source.product.id', 'source.product.name', 'source.product.sku', 'source.documentId', 'source.stockNow', 'source.stockAfter',
            'source.reversed', 'postingFrozen', 'opener',
        ]],
        // The cost pages, the Owner's alone (TASK-025; CAP-19, CAP-20): RP-503's worklist with the
        // product of its filter, RP-504's cost source with its history, RP-505's valuation, cost
        // sources and corrections. No other role opens them.
        'reporting/CostWorklist' => ['owner' => [
            'filters', 'filters.product', 'filters.perPage', 'product', 'product.id', 'product.name', 'product.sku',
            'worklist', 'worklist.rows', 'worklist.rows.*', 'worklist.rows.*.evidenceId', 'worklist.rows.*.product', 'worklist.rows.*.product.id', 'worklist.rows.*.product.name',
            'worklist.rows.*.product.sku', 'worklist.rows.*.sourceType', 'worklist.rows.*.recordedAt', 'worklist.rows.*.unknown', 'worklist.rows.*.marked', 'worklist.nextCursor',
            'worklist.previousCursor',
        ]],
        'costing/Correction' => ['owner' => [
            'source', 'source.evidenceId', 'source.product', 'source.product.id', 'source.product.name', 'source.product.sku', 'source.movementId', 'source.sourceType',
            'source.recordedAt', 'source.quantity', 'source.baseUnit', 'source.quantityPrecision', 'source.cost', 'source.cost.status', 'source.cost.amount', 'source.zeroNote',
            'source.confirmedCost', 'source.confirmedCost.status', 'source.confirmedCost.amount', 'source.correctionNo', 'source.marked',
            'corrections', 'corrections.*', 'corrections.*.correctionNo', 'corrections.*.oldAmount', 'corrections.*.newAmount', 'corrections.*.zeroNote', 'corrections.*.reason',
            'corrections.*.recordedAt', 'corrections.*.actorDisplayName', 'opener',
        ]],
        'costing/CostHistory' => ['owner' => [
            'product', 'product.id', 'product.name', 'product.sku', 'product.baseUnit', 'product.quantityPrecision',
            'valuation', 'valuation.status', 'valuation.value', 'valuation.averageCost', 'valuation.onHand', 'marked',
            'evidence', 'evidence.*', 'evidence.*.evidenceId', 'evidence.*.movementId', 'evidence.*.sourceType', 'evidence.*.recordedAt', 'evidence.*.quantity', 'evidence.*.cost',
            'evidence.*.cost.status', 'evidence.*.cost.amount', 'evidence.*.zeroNote', 'evidence.*.correctionNo', 'evidence.*.marked',
            'corrections', 'corrections.*', 'corrections.*.evidenceId', 'corrections.*.correctionNo', 'corrections.*.sourceType', 'corrections.*.sourceRecordedAt',
            'corrections.*.oldAmount', 'corrections.*.newAmount', 'corrections.*.zeroNote', 'corrections.*.reason', 'corrections.*.recordedAt', 'corrections.*.actorDisplayName', 'opener',
        ]],
        // UXP-410, the Owner's alone (TASK-024): the first line's product as RD-01 in the context
        // `adjustment` gives it, with its version and stock, never a cost.
        'inventory/AdjustmentCreate' => ['owner' => [
            'postingFrozen', 'opener',
            'product', 'product.id', 'product.name', 'product.sku', 'product.baseUnit', 'product.quantityPrecision', 'product.price', 'product.price.amount',
            'product.price.revisionId', 'product.active', 'product.thumbnail', 'product.activeBarcode', 'product.version', 'product.stock', 'product.stock.onHand',
            'product.stock.minimum', 'product.stock.state',
        ]],
        // UXP-412, the Owner's alone (TASK-035): the onboarding state, the filter, one page of the
        // checklist — each row's cost as its status only, never an amount — and the counts of the release
        // review; `#empty` with an empty page.
        'inventory/Onboarding' => ['owner' => [...self::ONBOARDING, ...self::CHECKLIST_ROWS]],
        'inventory/Onboarding#empty' => ['owner' => self::ONBOARDING],
        // UXP-413, the Owner's alone (TASK-035): the onboarding version expected and the categories of
        // "Tambah produk"; `#product` with the product of "Catat ulang stok awal" as RD-01 in the context
        // `opening` gives it, with its version, stock and eligibility, never a cost.
        'inventory/OpeningEntry' => ['owner' => ['onboardingVersion', 'product', ...self::CATEGORIES]],
        'inventory/OpeningEntry#product' => ['owner' => [
            'onboardingVersion', ...self::CATEGORIES,
            'product', 'product.id', 'product.name', 'product.sku', 'product.baseUnit', 'product.quantityPrecision', 'product.price', 'product.price.amount',
            'product.price.revisionId', 'product.active', 'product.thumbnail', 'product.activeBarcode', 'product.version', 'product.stock', 'product.stock.onHand',
            'product.stock.minimum', 'product.stock.state', 'product.opening', 'product.opening.eligibility', 'product.opening.zeroCountId', 'product.opening.replacesLineId',
        ]],
        // UXP-414 and UXP-415, the Owner's alone (TASK-036): the incidents with their product, time and
        // state; one incident with what did not match and the blocked product, never a cost; `#empty` with
        // no row.
        'inventory/Incidents' => ['owner' => [
            'filters', 'filters.status', 'incidents', 'incidents.rows', 'incidents.nextCursor', 'incidents.previousCursor',
            'incidents.rows.*', 'incidents.rows.*.id', 'incidents.rows.*.detectedAt', 'incidents.rows.*.status', 'incidents.rows.*.product', 'incidents.rows.*.product.id', 'incidents.rows.*.product.name',
        ]],
        'inventory/Incidents#empty' => ['owner' => ['filters', 'filters.status', 'incidents', 'incidents.rows', 'incidents.nextCursor', 'incidents.previousCursor']],
        'inventory/Incident' => ['owner' => [
            'incident', 'incident.id', 'incident.detectedAt', 'incident.detailCode', 'incident.status', 'incident.reopenedAt',
            'incident.product', 'incident.product.id', 'incident.product.name', 'incident.product.sku',
        ]],
        // UXP-611, the Owner's alone (TASK-039): each item's state, the time and age of its evidence and its
        // sizes, and whether an incident is open; `#failed` with a read that failed. Never a path, an
        // address, a backup identifier, a hash or an operator's note.
        'operations/Status' => ['owner' => self::SYSTEM_STATUS],
        'operations/Status#failed' => ['owner' => ['status']],
        // UXP-502, the Owner's alone (TASK-040): the applied period, today, and the report's figures, completeness
        // and trend; `#failed` with a read that failed. Never a line, a product, a person or an allocation.
        'reporting/Finance' => ['owner' => [...self::FINANCE_PERIOD, ...self::FINANCE_REPORT]],
        'reporting/Finance#failed' => ['owner' => [...self::FINANCE_PERIOD, 'report']],
        // UXP-007 and UXP-501, the Owner's alone (TASK-041): Beranda carries nothing but its deferred panels; the daily
        // summary its date, today, and the day's figures, completeness and sessions, each with its own variance;
        // `#failed` with a read that failed. Never a line, a product, an allocation, a payment or a count's cash.
        'reporting/Home' => ['owner' => []],
        'reporting/Daily' => ['owner' => [...self::DAILY_DATE, ...self::DAILY_SUMMARY]],
        'reporting/Daily#failed' => ['owner' => [...self::DAILY_DATE, 'summary']],
        // UXP-612 and UXP-613, the Owner's alone (TASK-042): the filters, the accounts of "Pengguna", the chosen
        // product and one page; each event with its time, action, actor as frozen, reference and reason, and its
        // "Perubahan" as COPY_DECK section 11.15 approves it (TASK-051): rows of a copy key and a value, never a
        // field name of its change data; each entry with its type, actor, the account concerned, outcome and
        // address. Never a request identifier, a route, a command, a token or a password. The default with the
        // accounts' events alone, whose rows are values; `#product` with a product chosen, whose events add a table
        // of lines; `#changes` adds a change "lama → baru"; `#empty` with no row.
        'audit/Activity' => ['owner' => [...self::ACTIVITY, ...self::ACTIVITY_ROWS, ...self::CHANGE_ROWS]],
        'audit/Activity#product' => ['owner' => [...self::ACTIVITY, ...self::ACTIVITY_ROWS, ...self::CHANGE_ROWS, ...self::CHANGE_TABLE, 'product.id', 'product.name', 'product.sku']],
        'audit/Activity#changes' => ['owner' => [...self::ACTIVITY, ...self::ACTIVITY_ROWS, ...self::CHANGE_ROWS, ...self::CHANGE_TABLE, ...self::CHANGE_SIDES, 'product.id', 'product.name', 'product.sku']],
        'audit/Activity#empty' => ['owner' => self::ACTIVITY],
        'audit/SecurityLog' => ['owner' => [...self::SECURITY_LOG, ...self::SECURITY_LOG_ROWS]],
        'audit/SecurityLog#empty' => ['owner' => self::SECURITY_LOG],
    ];

    /** UXP-612 without its rows (TASK-042). */
    private const array ACTIVITY = [
        'filters', 'filters.from', 'filters.to', 'filters.user', 'filters.action', 'filters.product', 'filters.session', 'filters.reference', 'filters.perPage',
        'users', 'users.*', 'users.*.id', 'users.*.displayName', 'product', 'events', 'events.rows', 'events.nextCursor', 'events.previousCursor',
    ];

    /** The events of UXP-612 (TASK-042). */
    private const array ACTIVITY_ROWS = [
        'events.rows.*', 'events.rows.*.id', 'events.rows.*.occurredAt', 'events.rows.*.action', 'events.rows.*.actor', 'events.rows.*.actor.kind',
        'events.rows.*.actor.name', 'events.rows.*.reference', 'events.rows.*.reference.text', 'events.rows.*.reference.kind', 'events.rows.*.reference.id',
        'events.rows.*.reason', 'events.rows.*.changes',
    ];

    /**
     * The rows under "Perubahan" of UXP-612 (TASK-051; COPY_DECK section 11.15): each row's copy key, kind and
     * value — a value's kind, its number, date or text, the copy keys of a code, a quantity's precision and unit.
     */
    private const array CHANGE_ROWS = [
        'events.rows.*.changes.*', 'events.rows.*.changes.*.label', 'events.rows.*.changes.*.kind', 'events.rows.*.changes.*.value',
        'events.rows.*.changes.*.value.kind', 'events.rows.*.changes.*.value.text', 'events.rows.*.changes.*.value.keys', 'events.rows.*.changes.*.value.keys.*',
        'events.rows.*.changes.*.value.precision', 'events.rows.*.changes.*.value.unit', 'events.rows.*.changes.*.from', 'events.rows.*.changes.*.to',
        'events.rows.*.changes.*.columns', 'events.rows.*.changes.*.lines',
    ];

    /** A table of the lines that an event recorded: the columns' copy keys and one value per cell (TASK-051). */
    private const array CHANGE_TABLE = [
        'events.rows.*.changes.*.columns.*', 'events.rows.*.changes.*.lines.*', 'events.rows.*.changes.*.lines.*.*', 'events.rows.*.changes.*.lines.*.*.kind',
        'events.rows.*.changes.*.lines.*.*.text', 'events.rows.*.changes.*.lines.*.*.keys', 'events.rows.*.changes.*.lines.*.*.precision', 'events.rows.*.changes.*.lines.*.*.unit',
    ];

    /** Both sides of a change "lama → baru" (TASK-051). */
    private const array CHANGE_SIDES = [
        'events.rows.*.changes.*.from.kind', 'events.rows.*.changes.*.from.text', 'events.rows.*.changes.*.from.keys', 'events.rows.*.changes.*.from.precision', 'events.rows.*.changes.*.from.unit',
        'events.rows.*.changes.*.to.kind', 'events.rows.*.changes.*.to.text', 'events.rows.*.changes.*.to.keys', 'events.rows.*.changes.*.to.precision', 'events.rows.*.changes.*.to.unit',
    ];

    /** UXP-613 without its rows (TASK-042). */
    private const array SECURITY_LOG = [
        'filters', 'filters.from', 'filters.to', 'filters.type', 'filters.user', 'filters.perPage',
        'users', 'users.*', 'users.*.id', 'users.*.displayName', 'entries', 'entries.rows', 'entries.nextCursor', 'entries.previousCursor',
    ];

    /** The entries of UXP-613 (TASK-042). */
    private const array SECURITY_LOG_ROWS = [
        'entries.rows.*', 'entries.rows.*.id', 'entries.rows.*.occurredAt', 'entries.rows.*.type', 'entries.rows.*.actor', 'entries.rows.*.actor.kind',
        'entries.rows.*.actor.name', 'entries.rows.*.subject', 'entries.rows.*.outcome', 'entries.rows.*.address',
    ];

    /** The applied date of UXP-501 and today in Asia/Jakarta (TASK-041). */
    private const array DAILY_DATE = ['date', 'today'];

    /** The summary of UXP-501 with both of its lists of sessions (TASK-041). */
    private const array DAILY_SUMMARY = [
        'summary', 'summary.asOf', 'summary.date',
        'summary.figures', 'summary.figures.grossSales', 'summary.figures.refunds', 'summary.figures.netSales', 'summary.figures.saleCount', 'summary.figures.paymentsCash',
        'summary.figures.paymentsTransfer', 'summary.figures.refundPayoutsCash', 'summary.figures.refundPayoutsTransfer', 'summary.figures.quantitySold',
        'summary.figures.quantityReturned', 'summary.figures.cogs', 'summary.figures.grossProfit', 'summary.figures.margin',
        'summary.completeness', 'summary.completeness.complete', 'summary.completeness.unknownLines', 'summary.completeness.markedProducts', 'summary.completeness.lastCorrectionAt',
        'summary.empty',
        'summary.sessions', 'summary.sessions.*', 'summary.sessions.*.id', 'summary.sessions.*.number', 'summary.sessions.*.status', 'summary.sessions.*.registerCode',
        'summary.sessions.*.registerLabel', 'summary.sessions.*.responsible', 'summary.sessions.*.openedAt', 'summary.sessions.*.closedAt', 'summary.sessions.*.variance',
        'summary.sessions.*.crossesMidnight',
        'summary.active', 'summary.active.*', 'summary.active.*.id', 'summary.active.*.number', 'summary.active.*.status', 'summary.active.*.registerCode',
        'summary.active.*.registerLabel', 'summary.active.*.responsible', 'summary.active.*.openedAt', 'summary.active.*.closedAt', 'summary.active.*.variance',
        'summary.active.*.crossesMidnight',
    ];

    /** The three deferred panels of UXP-007, read together (TASK-041): today's four figures, the open sessions and the attention items' evidence. */
    private const array HOME_PANELS = [
        'today', 'today.asOf', 'today.netSales', 'today.saleCount', 'today.paymentsCash', 'today.paymentsTransfer',
        'openSessions', 'openSessions.*', 'openSessions.*.id', 'openSessions.*.registerLabel', 'openSessions.*.responsible', 'openSessions.*.openedAt',
        'attention', 'attention.restock', 'attention.restock.out', 'attention.restock.low', 'attention.costs', 'attention.incidents', 'attention.status', 'attention.onboarding',
    ];

    /** The applied period of UXP-502 and today in Asia/Jakarta (TASK-040). */
    private const array FINANCE_PERIOD = ['period', 'period.kind', 'period.from', 'period.to', 'today'];

    /** The report of UXP-502 (TASK-040). */
    private const array FINANCE_REPORT = [
        'report', 'report.asOf', 'report.period', 'report.period.kind', 'report.period.from', 'report.period.to',
        'report.figures', 'report.figures.grossSales', 'report.figures.refunds', 'report.figures.netSales', 'report.figures.saleCount', 'report.figures.paymentsCash',
        'report.figures.paymentsTransfer', 'report.figures.refundPayoutsCash', 'report.figures.refundPayoutsTransfer', 'report.figures.quantitySold',
        'report.figures.quantityReturned', 'report.figures.cogs', 'report.figures.grossProfit', 'report.figures.margin',
        'report.completeness', 'report.completeness.complete', 'report.completeness.unknownLines', 'report.completeness.markedProducts', 'report.completeness.lastCorrectionAt',
        'report.trend', 'report.trend.*', 'report.trend.*.date', 'report.trend.*.netSales', 'report.empty',
    ];

    /** The status of UXP-611 (TASK-039). */
    private const array SYSTEM_STATUS = [
        'status', 'status.incidentsOpen',
        'status.backup', 'status.backup.state', 'status.backup.at', 'status.backup.ageMinutes', 'status.backup.bytes', 'status.backup.totalBytes',
        'status.restore', 'status.restore.state', 'status.restore.at', 'status.restore.ageMinutes', 'status.restore.bytes', 'status.restore.totalBytes',
        'status.disk', 'status.disk.state', 'status.disk.at', 'status.disk.ageMinutes', 'status.disk.bytes', 'status.disk.totalBytes',
        'status.reconciliation', 'status.reconciliation.state', 'status.reconciliation.at', 'status.reconciliation.ageMinutes', 'status.reconciliation.bytes', 'status.reconciliation.totalBytes',
        'status.backupStore', 'status.backupStore.state', 'status.backupStore.at', 'status.backupStore.ageMinutes', 'status.backupStore.bytes', 'status.backupStore.totalBytes',
    ];

    /** RP-412 without the rows of its checklist (TASK-035). */
    private const array ONBOARDING = [
        'onboarding', 'onboarding.state', 'onboarding.version', 'onboarding.held', 'onboarding.startedAt', 'onboarding.releasedAt', 'filters', 'filters.filter',
        'checklist', 'checklist.rows', 'checklist.nextCursor', 'checklist.previousCursor', 'counts', 'counts.counted', 'counts.notCounted', 'counts.unknownCost',
    ];

    /** The rows of the checklist of RP-412 (TASK-035). */
    private const array CHECKLIST_ROWS = [
        'checklist.rows.*', 'checklist.rows.*.product', 'checklist.rows.*.product.id', 'checklist.rows.*.product.name', 'checklist.rows.*.product.sku',
        'checklist.rows.*.product.baseUnit', 'checklist.rows.*.product.quantityPrecision', 'checklist.rows.*.product.active', 'checklist.rows.*.state',
        'checklist.rows.*.quantity', 'checklist.rows.*.cost', 'checklist.rows.*.movementId', 'checklist.rows.*.zeroCountId',
    ];

    /** RD-02's answer, and the prop `stock` of RP-401 that holds its first page. */
    private const array STOCK_LIST = [
        'rows', 'rows.*', 'rows.*.id', 'rows.*.name', 'rows.*.sku', 'rows.*.baseUnit', 'rows.*.quantityPrecision', 'rows.*.onHand', 'rows.*.minimum', 'rows.*.state',
        'outCount', 'lowCount', 'asOf', 'nextCursor',
    ];

    private const array STOCK_LIST_PROP = [
        'stock', 'stock.rows', 'stock.rows.*', 'stock.rows.*.id', 'stock.rows.*.name', 'stock.rows.*.sku', 'stock.rows.*.baseUnit', 'stock.rows.*.quantityPrecision',
        'stock.rows.*.onHand', 'stock.rows.*.minimum', 'stock.rows.*.state', 'stock.outCount', 'stock.lowCount', 'stock.asOf', 'stock.nextCursor',
    ];

    /** One movement of RP-403. */
    private const array MOVEMENT = [
        'movement', 'movement.id', 'movement.type', 'movement.quantity', 'movement.baseUnit', 'movement.quantityPrecision', 'movement.recordedAt',
        'movement.product', 'movement.product.id', 'movement.product.name', 'movement.product.sku', 'movement.actorDisplayName', 'movement.reference',
        'movement.reasonCode', 'movement.source', 'movement.source.kind', 'movement.source.id', 'movement.source.at',
        // A Sale's number, null for another source; its key null outside the viewer's scope (UXI-224; TASK-031).
        'movement.source.number',
        // The reversal links (COPY_DECK section 9.4; TASK-026).
        'movement.reversedById', 'movement.reversedByAt', 'movement.reversesId', 'movement.reversesAt',
    ];

    /** One manual issue of RP-409 with its lines, never a cost. */
    private const array ISSUE = [
        'issue', 'issue.id', 'issue.confirmedAt', 'issue.reasonCode', 'issue.note', 'issue.lineCount', 'issue.actorDisplayName',
        'lines', 'lines.*', 'lines.*.lineNo', 'lines.*.product', 'lines.*.product.id', 'lines.*.product.name', 'lines.*.product.sku', 'lines.*.movementId',
        'lines.*.quantity', 'lines.*.baseUnit', 'lines.*.quantityPrecision',
    ];

    /** One document of RP-406 with its lines and their purchase cost. */
    private const array RECEIVING = [
        'document', 'document.id', 'document.confirmedAt', 'document.reference', 'document.documentDate', 'document.lineCount', 'document.actorDisplayName',
        'lines', 'lines.*', 'lines.*.lineNo', 'lines.*.product', 'lines.*.product.id', 'lines.*.product.name', 'lines.*.product.sku', 'lines.*.movementId',
        'lines.*.quantity', 'lines.*.baseUnit', 'lines.*.quantityPrecision', 'lines.*.cost', 'lines.*.cost.status', 'lines.*.cost.amount',
        // After the Owner's correction (D-047; TASK-025).
        'lines.*.corrected', 'lines.*.confirmedCost', 'lines.*.confirmedCost.status', 'lines.*.confirmedCost.amount',
    ];

    /** A register of UXP-609, with the responsible user of its OPEN session. */
    private const array REGISTER_ROW = ['registers.*.id', 'registers.*.code', 'registers.*.label', 'registers.*.active', 'registers.*.version', 'registers.*.openBy'];

    /**
     * UXP-205 (TASK-030): its filters and page size and one page of sessions, each with its register,
     * responsible user, opening and close times and variance; the lists of the Owner's filters, empty here.
     */
    private const array SESSION_LIST = [
        'filters', 'filters.status', 'filters.from', 'filters.to', 'filters.register', 'filters.responsible', 'filters.perPage',
        'sessions', 'sessions.rows', 'sessions.rows.*', 'sessions.rows.*.id', 'sessions.rows.*.number', 'sessions.rows.*.status', 'sessions.rows.*.registerCode',
        'sessions.rows.*.registerLabel', 'sessions.rows.*.responsible', 'sessions.rows.*.openedAt', 'sessions.rows.*.closedAt', 'sessions.rows.*.variance',
        'sessions.nextCursor', 'sessions.previousCursor', 'registers', 'responsibles',
    ];

    /** UXP-201 (TASK-031): its filters and page size and one page of Sales; the lists of the Owner's filters, empty here. */
    private const array SALE_LIST = [
        'filters', 'filters.from', 'filters.to', 'filters.number', 'filters.cashier', 'filters.register', 'filters.perPage',
        'sales', 'sales.rows', 'sales.rows.*', 'sales.rows.*.id', 'sales.rows.*.number', 'sales.rows.*.committedAt', 'sales.rows.*.total', 'sales.rows.*.method',
        'sales.rows.*.cashier', 'sales.nextCursor', 'sales.previousCursor', 'registers', 'cashiers',
    ];

    /** UXP-206 (TASK-030): the session and whether the viewer may close it here, own or, for the Owner, assisted (TASK-032). */
    private const array SESSION = [
        'session', 'session.id', 'session.number', 'session.status', 'session.registerCode', 'session.registerLabel', 'session.responsible',
        'session.openedAt', 'session.closedAt', 'session.canClose', 'session.canAssistedClose',
    ];

    /** A report's drawer-funded refunds beside the variance on UXP-206 (UXI-143; TASK-034). */
    private const array REPORT_REFUNDS = [
        'drawerRefunds', 'drawerRefunds.*', 'drawerRefunds.*.saleNumber', 'drawerRefunds.*.reference', 'drawerRefunds.*.amount', 'drawerRefunds.*.recordedAt', 'drawerRefunds.*.owner',
    ];

    /** RP-206P's report and issuer (TASK-031), before its refunds' rows (TASK-034). */
    private const array REPORT_PRINT = [
        'report', 'report.sessionId', 'report.number', 'report.registerCode', 'report.registerLabel', 'report.responsible', 'report.openedAt', 'report.cutoffAt', 'report.closedAt',
        'report.openingCash', 'report.saleCount', 'report.saleValue', 'report.cashPayments', 'report.transferPayments', 'report.drawerRefunds', 'report.expectedCash',
        'report.physicalCash', 'report.variance', 'report.closedBy', 'report.closeReason', 'report.notes', 'report.template', 'issuer', 'issuer.name', 'issuer.identity',
    ];

    /** UXP-202's Sale with its frozen lines and its payment (TASK-031). */
    private const array SALE_DETAIL = [
        'sale', 'sale.id', 'sale.number', 'sale.committedAt', 'sale.cashier', 'sale.customerName', 'sale.total', 'sale.sessionId', 'sale.sessionNumber',
        'lines', 'lines.*', 'lines.*.lineNo', 'lines.*.sku', 'lines.*.name', 'lines.*.unit', 'lines.*.quantity', 'lines.*.unitPrice', 'lines.*.lineTotal',
        'payment', 'payment.method', 'payment.tendered', 'payment.change', 'payment.reference',
    ];

    /** UXP-202's linked corrections, the Owner's (UXI-120; TASK-034): a drawer-funded one among them, with its session. */
    private const array CORRECTIONS = [
        'corrections', 'corrections.*', 'corrections.*.id', 'corrections.*.recordedAt', 'corrections.*.reason', 'corrections.*.actor', 'corrections.*.refund',
        'corrections.*.refund.amount', 'corrections.*.refund.method', 'corrections.*.refund.fundingSource', 'corrections.*.refund.reference', 'corrections.*.refund.drawer',
        'corrections.*.refund.drawer.sessionId', 'corrections.*.refund.drawer.sessionNumber', 'corrections.*.refund.drawer.registerCode', 'corrections.*.refund.drawer.registerLabel',
        'corrections.*.lines', 'corrections.*.lines.*', 'corrections.*.lines.*.saleLineId', 'corrections.*.lines.*.lineNo', 'corrections.*.lines.*.name', 'corrections.*.lines.*.unit',
        'corrections.*.lines.*.quantityPrecision', 'corrections.*.lines.*.refundAmount', 'corrections.*.lines.*.returnedSaleable', 'corrections.*.lines.*.returnedNotSaleable',
    ];

    /** A close preview's drawer-funded refunds, each row of UXI-101 and UXI-149 (TASK-034). */
    private const array PREVIEW_REFUNDS = ['preview.drawerRefunds.*', 'preview.drawerRefunds.*.saleNumber', 'preview.drawerRefunds.*.amount', 'preview.drawerRefunds.*.recordedAt'];

    /** UXP-206 (TASK-030): the running figures of an OPEN session or its report's, and the count, null fields while OPEN. */
    private const array SESSION_FIGURES = [
        'figures', 'figures.openingCash', 'figures.saleCount', 'figures.saleValue', 'figures.cashPayments', 'figures.transferPayments', 'figures.drawerRefunds',
        'figures.expectedCash', 'count', 'count.physicalCash', 'count.variance', 'count.closedBy', 'count.closeReason', 'count.notes',
    ];

    /** UXP-105's close preview (TASK-030), with its drawer-funded refunds' list (TASK-034). */
    private const array CLOSE_PREVIEW = [
        'preview', 'preview.sessionId', 'preview.activityVersion', 'preview.figures', 'preview.figures.openingCash', 'preview.figures.saleCount', 'preview.figures.saleValue',
        'preview.figures.cashPayments', 'preview.figures.transferPayments', 'preview.figures.drawerRefunds', 'preview.figures.expectedCash', 'preview.drawerRefunds', 'preview.unresolvedCheckouts',
    ];

    /** UXP-207's close preview (TASK-032), with its drawer-funded refunds' list (TASK-034). */
    private const array ASSISTED_PREVIEW = [
        'preview', 'preview.sessionId', 'preview.activityVersion', 'preview.figures', 'preview.figures.openingCash', 'preview.figures.saleCount', 'preview.figures.saleValue',
        'preview.figures.cashPayments', 'preview.figures.transferPayments', 'preview.figures.drawerRefunds', 'preview.figures.expectedCash', 'preview.drawerRefunds', 'preview.unresolvedCheckouts',
        'preview.unresolvedCheckouts.*', 'preview.unresolvedCheckouts.*.sourceIntentId', 'preview.unresolvedCheckouts.*.receivedAt',
    ];

    /** The categories of a catalogue page. */
    private const array CATEGORIES = ['categories', 'categories.*', 'categories.*.id', 'categories.*.name', 'categories.*.active', 'categories.*.version'];

    /** A product of UXP-302 and UXP-304. */
    private const array PRODUCT = [
        'product', 'product.id', 'product.sku', 'product.name', 'product.categoryId', 'product.categoryName', 'product.categoryActive', 'product.brand', 'product.baseUnit',
        'product.quantityPrecision', 'product.price', 'product.price.amount', 'product.price.revisionId', 'product.minimumStock', 'product.active', 'product.version', 'product.unitLocked', 'product.photo',
    ];

    /**
     * The deferred props of a page, which the page reads apart by a partial
     * reload, per page component and kind of account (TASK-030): the close
     * preview of UXP-105 — its session, the activity version, the running
     * figures and the user's unresolved checkouts; never a cost (BR-CASH-20).
     *
     * @var array<string, array<string, list<string>>>
     */
    public const array DEFERRED = [
        // TASK-034: the preview's drawer-funded refunds (UXI-101), an empty list without one, its rows apart.
        'cash/CloseSession' => ['*' => self::CLOSE_PREVIEW],
        'cash/CloseSession#refunds' => ['*' => [...self::CLOSE_PREVIEW, ...self::PREVIEW_REFUNDS]],
        // TASK-032: UXP-207's close preview, the Owner's alone, with the responsible user's unresolved
        // checkouts by intent, never a payload or an amount of them (ADR-009 section 2); UXP-206's review
        // notes of a CLOSED session, the Owner's alone, with their authors' frozen names. TASK-034: its
        // drawer-funded refunds (UXI-149), as UXP-105's.
        'cash/AssistedClose' => ['owner' => self::ASSISTED_PREVIEW],
        'cash/AssistedClose#refunds' => ['owner' => [...self::ASSISTED_PREVIEW, ...self::PREVIEW_REFUNDS]],
        'cash/Session' => ['owner' => ['notes', 'notes.*', 'notes.*.id', 'notes.*.text', 'notes.*.recordedAt', 'notes.*.author']],
        // TASK-039: UXP-611's status read again by name (UXI-374).
        'operations/Status' => ['owner' => self::SYSTEM_STATUS],
        // TASK-040: UXP-502's report read again by name ("Coba lagi", UXS-22).
        'reporting/Finance' => ['owner' => self::FINANCE_REPORT],
        // TASK-041: UXP-007's panels, each its own deferred prop, here read together; UXP-501's summary read again by name.
        'reporting/Home' => ['owner' => self::HOME_PANELS],
        'reporting/Daily' => ['owner' => self::DAILY_SUMMARY],
    ];

    /**
     * The JSON bodies of the reads and answers that are not pages, per route
     * name and kind of account.
     *
     * @var array<string, array<string, list<string>>>
     */
    public const array JSON = [
        'password.confirmation' => ['*' => ['confirmed']],
        // RD-04 with its rows (TASK-008): the actor's own, and with scope=all,
        // which only the Owner gets, every user's with the user.
        'data.requests' => ['*' => ['rows', 'rows.*', 'rows.*.operation', 'rows.*.family', 'rows.*.sourceIntentId', 'rows.*.idempotencyKey', 'rows.*.epoch', 'rows.*.receivedAt', 'rows.*.outcome', 'nextCursor', 'previousCursor']],
        'data.requests.all' => ['owner' => ['rows', 'rows.*', 'rows.*.operation', 'rows.*.family', 'rows.*.sourceIntentId', 'rows.*.idempotencyKey', 'rows.*.epoch', 'rows.*.receivedAt', 'rows.*.outcome', 'rows.*.user', 'rows.*.user.id', 'rows.*.user.displayName', 'nextCursor', 'previousCursor']],
        // RC-50 answered COMMITTED (TASK-008), and a command's answer.
        'commands.resolve' => ['*' => ['outcome', 'operation', 'commandId', 'result', 'result.type', 'result.id', 'result.location']],
        'commands.committed' => ['*' => ['outcome', 'operation', 'commandId', 'repeated', 'result', 'result.type', 'result.id', 'result.location']],
        // The answer that committed RC-35 or RC-41, with its link, the only channel
        // that ever carries one (SEC-ACC-05; TASK-011).
        'commands.committed.link' => ['owner' => ['outcome', 'operation', 'commandId', 'repeated', 'result', 'result.type', 'result.id', 'result.location', 'link', 'link.url', 'link.expiresAt']],
        // RC-27 to RC-29 and their status check: the mapping with its code (TASK-016).
        'commands.committed.barcode' => ['*' => ['outcome', 'operation', 'commandId', 'repeated', 'result', 'result.type', 'result.id', 'result.number', 'result.location']],
        'commands.resolve.barcode' => ['*' => ['outcome', 'operation', 'commandId', 'result', 'result.type', 'result.id', 'result.number', 'result.location']],
        // RC-44: the print request and whether it is a copy (DC-01; TASK-031).
        'commands.committed.print' => ['*' => ['outcome', 'operation', 'commandId', 'repeated', 'result', 'result.type', 'result.id', 'result.copy', 'result.location']],
        // RC-02 and its status check: the session with its number (TASK-027).
        'commands.committed.number' => ['*' => ['outcome', 'operation', 'commandId', 'repeated', 'result', 'result.type', 'result.id', 'result.number', 'result.location']],
        'commands.resolve.number' => ['*' => ['outcome', 'operation', 'commandId', 'result', 'result.type', 'result.id', 'result.number', 'result.location']],
        'commands.refused' => ['*' => ['outcome', 'code', 'messageKey', 'params', 'fields', 'lines']],
        // The refusal of a posting with the lines it concerns, each by its product (RT-07;
        // TASK-021).
        'commands.refused.lines' => ['*' => ['outcome', 'code', 'messageKey', 'params', 'fields', 'lines', 'lines.*', 'lines.*.productId']],
        // INSUFFICIENT_STOCK with each line concerned by its product and the stock available
        // (INTERACTION_CONTRACTS section 1.6; TASK-023).
        'commands.refused.stock' => ['*' => ['outcome', 'code', 'messageKey', 'params', 'fields', 'lines', 'lines.*', 'lines.*.productId', 'lines.*.available']],
        // PRICE_CHANGED of RC-01 with each changed line by its product, its price in force and that
        // price's revision (INTERACTION_CONTRACTS section 1.6; TASK-028).
        'commands.refused.price' => ['*' => ['outcome', 'code', 'messageKey', 'params', 'fields', 'lines', 'lines.*', 'lines.*.productId', 'lines.*.price', 'lines.*.price.amount', 'lines.*.price.revisionId']],
        // REFUND_BOUND_EXCEEDED and RETURN_BOUND_EXCEEDED of RC-05 and RC-06, with the first line's remainder
        // in the message and each line concerned with what remains refundable and returnable (UXS-35;
        // INTERACTION_CONTRACTS section 1.6; TASK-033).
        'commands.refused.refund_bound' => ['owner' => ['outcome', 'code', 'messageKey', 'params', 'params.uang', 'fields', 'lines', 'lines.*', 'lines.*.saleLineId', 'lines.*.remainingAmount', 'lines.*.remainingQuantity']],
        'commands.refused.return_bound' => ['owner' => ['outcome', 'code', 'messageKey', 'params', 'params.jumlah', 'fields', 'lines', 'lines.*', 'lines.*.saleLineId', 'lines.*.remainingAmount', 'lines.*.remainingQuantity']],
        // VALIDATION_FAILED of RC-05 and RC-06 for a Sale line named twice, each line that repeats it by
        // that Sale line (INTERACTION_CONTRACTS section 1.6; TASK-033).
        'commands.refused.sale_lines' => ['owner' => ['outcome', 'code', 'messageKey', 'params', 'fields', 'lines', 'lines.*', 'lines.*.saleLineId']],
        // DRAWER_CASH_INSUFFICIENT of RC-05 with the drawer and its expected cash for the message (UXS-36;
        // TASK-034).
        'commands.refused.drawer_short' => ['owner' => ['outcome', 'code', 'messageKey', 'params', 'params.laci', 'params.uang', 'fields', 'lines']],
        // RD-03, the shell's indicators (TASK-009), with the stock-attention count of the
        // badge, null for a cashier (TASK-022), the onboarding state for every role (TASK-035), and the
        // open incidents, null for every role but the Owner (TASK-036).
        'data.shell' => ['*' => ['unresolvedRequests', 'stockAttention', 'onboarding', 'openIncidents', 'asOf']],
        // RD-02, the stock list (TASK-022): no cost.
        'data.stock' => [
            'owner' => self::STOCK_LIST,
            'ops' => self::STOCK_LIST,
            'combined' => self::STOCK_LIST,
        ],
        // RD-01 in the context `receiving` (TASK-022): each row with its product's version, for
        // RC-07's expected versions.
        'data.products.search.receiving' => [
            'owner' => [...self::SEARCH_RESULT, 'rows.*.version'],
            'ops' => [...self::SEARCH_RESULT, 'rows.*.version'],
            'combined' => [...self::SEARCH_RESULT, 'rows.*.version'],
        ],
        // RD-01 in the context `issue` (TASK-023): the same, for RC-08's expected versions.
        'data.products.search.issue' => [
            'owner' => [...self::SEARCH_RESULT, 'rows.*.version'],
            'ops' => [...self::SEARCH_RESULT, 'rows.*.version'],
            'combined' => [...self::SEARCH_RESULT, 'rows.*.version'],
        ],
        // RD-01 in the context `adjustment`, the Owner's alone (TASK-024): the same, for RC-09's
        // expected versions.
        'data.products.search.adjustment' => ['owner' => [...self::SEARCH_RESULT, 'rows.*.version']],
        // RD-01 in the context `opening`, the Owner's alone (TASK-035): the same, for RC-11's and RC-48's
        // expected versions, with each row's eligibility of D-087.
        'data.products.search.opening' => ['owner' => [...self::SEARCH_RESULT, 'rows.*.version', 'rows.*.opening', 'rows.*.opening.eligibility', 'rows.*.opening.zeroCountId', 'rows.*.opening.replacesLineId']],
        // RD-01 in the context `till` (TASK-028), for every holder of CAP-21: each row with its price
        // revision, which RC-01 expects as reviewed, and the stock that the viewer's cell of CAP-14
        // allows — the quantity alone for a cashier, never a version or a cost.
        'data.products.search.till' => [
            'owner' => self::SEARCH_RESULT,
            'cashier' => self::SEARCH_RESULT_AT_CHECKOUT,
            'combined' => self::SEARCH_RESULT,
        ],
        // RD-01 in the catalog context and RD-06 (TASK-015): the Owner's, the
        // Operations admin's and the combined account's, never a cost, a
        // valuation or a margin (BR-CAT-26). RD-01 carries the stock per role
        // (TASK-021); RD-06 carries none.
        'data.products.search' => [
            'owner' => self::SEARCH_RESULT,
            'ops' => self::SEARCH_RESULT,
            'combined' => self::SEARCH_RESULT,
        ],
        // RR-01 (TASK-019): the import, its checksum, and every row with its errors.
        'products.import.preview' => [
            'owner' => self::IMPORT_PREVIEW,
            'ops' => self::IMPORT_PREVIEW,
            'combined' => self::IMPORT_PREVIEW,
        ],
        'data.products.check' => [
            'owner' => self::CHECK_RESULT,
            'ops' => self::CHECK_RESULT,
            'combined' => self::CHECK_RESULT,
        ],
        // RD-05, the Owner's alone (TASK-020): the token moved once, so that it holds every field.
        'data.barcodes.lookup' => ['owner' => [
            'token', 'kind', 'activeProduct', 'activeProduct.id', 'activeProduct.name',
            'retirements', 'retirements.*', 'retirements.*.productId', 'retirements.*.productName', 'retirements.*.reasonClass', 'retirements.*.retiredAt', 'retirements.*.actorDisplayName',
            'mapping', 'mapping.productId', 'mapping.productName', 'mapping.state', 'correctable',
        ]],
    ];

    /** One page of RD-01. */
    private const array SEARCH_RESULT = [
        'rows', 'rows.*', 'rows.*.id', 'rows.*.name', 'rows.*.sku', 'rows.*.baseUnit', 'rows.*.quantityPrecision',
        'rows.*.price', 'rows.*.price.amount', 'rows.*.price.revisionId', 'rows.*.active', 'rows.*.thumbnail', 'rows.*.activeBarcode',
        'rows.*.stock', 'rows.*.stock.onHand', 'rows.*.stock.minimum', 'rows.*.stock.state',
        'page', 'perPage', 'hasMore',
    ];

    /** RD-01 in the till for a cashier, whose cell of CAP-14 is the stock needed at checkout (TASK-028). */
    private const array SEARCH_RESULT_AT_CHECKOUT = [
        'rows', 'rows.*', 'rows.*.id', 'rows.*.name', 'rows.*.sku', 'rows.*.baseUnit', 'rows.*.quantityPrecision',
        'rows.*.price', 'rows.*.price.amount', 'rows.*.price.revisionId', 'rows.*.active', 'rows.*.thumbnail', 'rows.*.activeBarcode',
        'rows.*.stock', 'rows.*.stock.onHand',
        'page', 'perPage', 'hasMore',
    ];

    /** RD-06 with an exact barcode, an exact SKU and a similar name. */
    private const array IMPORT_PREVIEW = [
        'importId', 'fileSha256', 'dataRowCount', 'readyRows', 'errorRows',
        'rows', 'rows.*', 'rows.*.row', 'rows.*.sku', 'rows.*.name', 'rows.*.category', 'rows.*.sellingPrice',
        'rows.*.errors', 'rows.*.errors.*', 'rows.*.errors.*.key', 'rows.*.errors.*.params', 'rows.*.errors.*.params.kolom',
    ];

    private const array CHECK_RESULT = [
        'barcode', 'barcode.id', 'barcode.name', 'barcode.sku', 'barcode.baseUnit', 'barcode.quantityPrecision', 'barcode.price', 'barcode.price.amount', 'barcode.price.revisionId', 'barcode.active', 'barcode.thumbnail', 'barcode.activeBarcode',
        'sku', 'sku.id', 'sku.name', 'sku.sku', 'sku.baseUnit', 'sku.quantityPrecision', 'sku.price', 'sku.price.amount', 'sku.price.revisionId', 'sku.active', 'sku.thumbnail', 'sku.activeBarcode',
        'similarNames', 'similarNames.*', 'similarNames.*.id', 'similarNames.*.name', 'similarNames.*.sku', 'similarNames.*.baseUnit', 'similarNames.*.quantityPrecision',
        'similarNames.*.price', 'similarNames.*.price.amount', 'similarNames.*.price.revisionId', 'similarNames.*.active', 'similarNames.*.thumbnail', 'similarNames.*.activeBarcode',
    ];

    /**
     * The paths a page may carry for this kind of account, or null when the
     * page is not one this kind may open.
     *
     * @return list<string>|null
     */
    public static function page(string $component, string $actor): ?array
    {
        return self::pick(self::PAGES[$component] ?? null, $actor);
    }

    /**
     * @return list<string>|null
     */
    public static function json(string $route, string $actor): ?array
    {
        return self::pick(self::JSON[$route] ?? null, $actor);
    }

    /**
     * The paths that a page's deferred props may carry for this kind of
     * account, or null when the page has none that this kind may read.
     *
     * @return list<string>|null
     */
    public static function deferred(string $component, string $actor): ?array
    {
        return self::pick(self::DEFERRED[$component] ?? null, $actor);
    }

    /**
     * The list of this kind of account, or the list of every signed-in kind
     * (`*`), which a visitor without a sign-in session never gets.
     *
     * @param  array<string, list<string>>|null  $lists
     * @return list<string>|null
     */
    private static function pick(?array $lists, string $actor): ?array
    {
        if ($lists === null) {
            return null;
        }

        if (array_key_exists($actor, $lists)) {
            return $lists[$actor];
        }

        return $actor === 'guest' || ! array_key_exists('*', $lists) ? null : $lists['*'];
    }
}
