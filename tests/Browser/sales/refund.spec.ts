import AxeBuilder from '@axe-core/playwright';
import { expect as baseExpect, test, type Locator, type Page, type Route } from '@playwright/test';
import { ACCESS_TIMEOUT, ACCESS_WAIT, resetPeople, SECURE_LOCAL_ORIGIN, signIn } from '../support/access';
import { cashSession, type FixtureRegister, type FixtureSale } from '../support/cash';
import { envelopeOf, injected, prepareCommands } from '../support/commands';
import { measure } from '../support/measure';
import { contextAt, watch, WIDTHS } from '../support/specimen';

const expect = baseExpect.configure({ timeout: ACCESS_WAIT });

// UXP-203 "Pengembalian uang dan retur" and UXP-204 "Pengembalian tercatat", with the linked corrections of
// UXP-202 and the drawer-funded refunds of UXP-206 (AC-034-01 to AC-034-05, AC-034-07; COPY_DECK sections 7.7
// to 7.9, 7.11 and 14.1; INTERACTION_INVENTORY UXI-118, UXI-120, UXI-122 to UXI-134 and UXI-143;
// NAVIGATION_CONTRACTS UXP-203, UXP-204; UI_STATES UXS-11, UXS-14, UXS-30, UXS-36, UXS-45; WF-11; RACE-15;
// suites UX01 and RET02; TASK-034, L5). The Owner refunds part of a cashier's Sale in cash from her drawer at
// every width of KEY_SCREENS section 4 and 1440 px: the line with what remains on it, the method, the source
// with the drawer's expected cash and none chosen by default, the review with its drawer note, the password
// confirmation, and the instruction to take the cash now — the L5 critical path of the drawer-funded refund
// that every later pull request runs (EXECUTION_CONTEXT EXC-34). At the first width "Tinjau" says what is
// missing, the unsaved-changes guard asks once something is entered, and the refund stands in the Sale's
// detail and, once her session is closed, apart in its report. A second test loses the answer of a drawer
// refund after its commit: the panel says that no cash may leave the drawer, a new refund of the Sale waits,
// and the status check finds the refund, which stands once (RACE-15); the drawer, now at Rp0, refuses the next
// refund with its expected cash and the source stays as chosen, and "Dana Pemilik" records it; a session closed
// meanwhile is refused. Every session and Sale is the fixture's, through the Actions. Her session is closed at
// the end, so her home stays Buka sesi kas, and his own OPEN session, if any, is closed before he signs in; his
// home is Beranda (TASK-041).

test.describe.configure({ timeout: ACCESS_TIMEOUT });
test.use(SECURE_LOCAL_ORIGIN);

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];

const REASON = 'Pelanggan membatalkan sebagian pembelian.';

const DRAWER_COMMAND = '**/commands/sale_correction.drawer_funded';

const CORRECTION = /^\/sales\/\d+\/corrections\/\d+$/;

/** Waits until no transition of a finite length runs, so that axe reads the colours at rest (D-124). */
async function settled(page: Page): Promise<void> {
    await page.waitForFunction(
        () =>
            document.getAnimations().every((animation) => {
                const end = animation.effect?.getComputedTiming().endTime;

                return animation.playState !== 'running' || typeof end !== 'number' || end === Infinity;
            }),
        undefined,
        { timeout: ACCESS_WAIT },
    );
}

async function checked(page: Page): Promise<void> {
    await settled(page);
    const results = await new AxeBuilder({ page }).withTags(TAGS).analyze();

    expect(results.violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => `${node.target.join(' ')} ${node.failureSummary ?? ''}`).join(', ')}`)).toEqual([]);

    const measured = await measure(page);

    expect(measured.overflow.scrollWidth, 'no sideways scrolling of the page').toBeLessThanOrEqual(measured.overflow.innerWidth);
    expect(measured.smallTargets).toEqual([]);
    expect(measured.texts.filter((text) => text.ratio < (text.large ? 3 : 4.5))).toEqual([]);
}

function reviewButton(page: Page): Locator {
    return page.getByRole('button', { name: /^Tinjau/ });
}

function reviewDialog(page: Page): Locator {
    return page.getByRole('dialog', { name: 'Tinjau pengembalian uang dan retur' });
}

function leaveDialog(page: Page): Locator {
    return page.getByRole('dialog', { name: 'Perubahan belum disimpan' });
}

function amountField(page: Page): Locator {
    return page.getByLabel('Uang dikembalikan', { exact: true });
}

function reasonField(page: Page): Locator {
    return page.getByLabel('Alasan', { exact: true });
}

function cashMethod(page: Page): Locator {
    return page.getByRole('radio', { name: 'Tunai', exact: true });
}

/** Her drawer as UXI-124 names it, with its expected cash now. */
function drawerSource(page: Page, register: FixtureRegister, expected: string): Locator {
    return page.getByRole('radio', { name: `${register.label} · Rina · uang seharusnya ${expected}`, exact: true });
}

/** The section of a page under its heading, the nearest one. */
function sectionOf(page: Page, level: 2 | 3, name: string): Locator {
    return page.getByRole('heading', { level, name, exact: true }).locator('xpath=ancestor::section[1]');
}

/** The recent-authentication dialog, the first time in a sign-in session (UXS-11). */
async function confirmPassword(page: Page, password: string): Promise<void> {
    const dialog = page.getByRole('dialog', { name: 'Konfirmasi kata sandi' });

    await expect(dialog).toBeVisible();
    await dialog.getByLabel('Kata sandi', { exact: true }).fill(password);
    await dialog.getByRole('button', { name: 'Konfirmasi' }).click();
}

/** UXP-202 of the Sale to UXP-203 by "Pengembalian uang dan retur" (UXI-118). */
async function gotoRefund(page: Page, sale: FixtureSale): Promise<void> {
    await page.goto(`/sales/${String(sale.id)}`);
    await expect(page.getByRole('heading', { level: 1, name: 'Detail penjualan' })).toBeVisible();
    await Promise.all([
        page.waitForURL((url) => url.pathname === `/sales/${String(sale.id)}/refund`),
        page.getByRole('link', { name: 'Pengembalian uang dan retur', exact: true }).click(),
    ]);
    await expect(page.getByRole('heading', { level: 1, name: 'Pengembalian uang dan retur' })).toBeVisible();
    await expect(page.getByRole('main')).toContainText(`Pilih barang dan uang yang dikembalikan untuk penjualan ${sale.number}. Penjualan asli tidak berubah.`);
}

/** The refund of money on the Sale's one line, in cash from a source, with the reason; the review opened. */
async function reviewed(page: Page, amount: string, source: Locator): Promise<void> {
    await amountField(page).fill(amount);
    await cashMethod(page).click();
    await source.click();
    await reasonField(page).fill(REASON);
    await reviewButton(page).click();
    await expect(reviewDialog(page).getByRole('button', { name: /^Kembali ubah/ })).toBeFocused();
}

test('the Owner refunds part of a Sale in cash from the cashier’s drawer and is told to take the cash now (AC-034-01, AC-034-02, AC-034-07, EXC-34)', async ({ browser }) => {
    test.setTimeout(ACCESS_TIMEOUT * 8);

    for (const [index, width] of WIDTHS.entries()) {
        const first = index === 0;
        const context = await contextAt(browser, width);
        const page = await context.newPage();
        const watched = await watch(page);
        const accounts = await resetPeople(context, ['Hendra']);

        await prepareCommands(context, ['Hendra', 'Rina']);
        await cashSession(context, 'Hendra');
        const { session, register, sales } = await cashSession(context, 'Rina', { open: '0', sales: ['CASH'] });
        const sale = sales[0];

        if (session === null || register === null || sale === undefined) {
            throw new Error('The fixture opens a session with a Sale.');
        }

        try {
            await signIn(page, accounts.Hendra);
            const main = page.getByRole('main');

            // UXI-118 to UXP-203: the line with what remains on it to refund and to return (UXI-122).
            await gotoRefund(page, sale);
            await expect(main).toContainText('Sisa bisa dikembalikan: Rp50.000');
            await expect(main).toContainText('Sisa bisa diretur: 1 pcs');
            await expect(page.getByRole('link', { name: 'Kembali ke Detail penjualan' })).toHaveAttribute('href', `/sales/${String(sale.id)}`);

            if (first) {
                await checked(page);

                // UXI-127 with nothing entered opens no review and says what is missing.
                await reviewButton(page).click();
                await expect(page.getByRole('dialog')).toHaveCount(0);
                await expect(main).toContainText('Isi jumlah barang yang diretur atau uang yang dikembalikan, lalu lengkapi isian yang wajib.');
            }

            // UXI-123 and UXI-124: Tunai, then the OPEN sessions' drawers with their expected cash and "Dana
            // Pemilik", none chosen by default (BR-RFD-06, BR-RFD-16); the reason (UXI-126). Enter sends nothing.
            await amountField(page).fill('20000');
            await expect(cashMethod(page)).toHaveAttribute('aria-checked', 'false');
            await cashMethod(page).click();
            const drawer = drawerSource(page, register, 'Rp50.000');
            await expect(drawer).toHaveAttribute('aria-checked', 'false');
            await expect(page.getByRole('radio', { name: 'Dana Pemilik', exact: true })).toHaveAttribute('aria-checked', 'false');
            await expect(main).toContainText('Pilih satu sumber uang. Tidak ada pilihan otomatis, dan satu pengembalian tidak dibagi ke beberapa sumber.');
            await drawer.click();
            await reasonField(page).fill(REASON);
            await reasonField(page).press('Enter');
            await expect(page.getByRole('dialog')).toHaveCount(0);
            await checked(page);

            if (first) {
                // UXI-131 with something entered asks first, and the page stays as it was (UXS-45).
                await page.getByRole('link', { name: 'Batal', exact: true }).click();
                await expect(leaveDialog(page)).toBeVisible();
                await leaveDialog(page).getByRole('button', { name: 'Tetap di halaman ini' }).click();
                await expect(leaveDialog(page)).toHaveCount(0);
                await expect(reasonField(page)).toHaveValue(REASON);
                await expect(drawer).toHaveAttribute('aria-checked', 'true');
            }

            // UXI-128: the total, the method, the source and the reason, with the drawer note; "Kembali ubah"
            // first (UXI-129).
            await reviewButton(page).click();
            const review = reviewDialog(page);
            await expect(review.getByRole('button', { name: /^Kembali ubah/ })).toBeFocused();
            await expect(review).toContainText('Total dikembalikan: Rp20.000');
            await expect(review).toContainText('Cara: Tunai');
            await expect(review).toContainText(`Sumber uang: ${register.label} · Rina · uang seharusnya Rp50.000`);
            await expect(review).toContainText(`Alasan: ${REASON}`);
            await expect(review).toContainText('Ambil uang dari laci hanya setelah pengembalian ini tercatat.');
            await checked(page);

            // "Konfirmasi pengembalian" asks for the password first (UXS-11), then UXP-204 says to take the
            // cash now from her drawer (UXI-133; D-068), with the reference that the server made (D-087).
            await review.getByRole('button', { name: /^Konfirmasi pengembalian/ }).click();
            await Promise.all([page.waitForURL((url) => CORRECTION.test(url.pathname)), confirmPassword(page, accounts.Hendra.password)]);
            await expect(page.getByRole('heading', { level: 1, name: 'Pengembalian tercatat' })).toBeVisible();
            await expect(main).toContainText(`Ambil Rp20.000 dari ${register.label} sekarang dan serahkan kepada pelanggan.`);
            await expect(main).toContainText('Serahkan sebelum modal awal sesi berikutnya di laci kas ini dihitung.');
            await expect(main).toContainText(`${sale.number}/1`);
            await expect(main).toContainText(`Sesi kas ${session.number}`);
            await expect(main).toContainText(`Alasan: ${REASON}`);
            await checked(page);

            // UXI-134 to UXP-202, where the refund stands with its method and drawer beside the Sale (UXI-120).
            await Promise.all([page.waitForURL((url) => url.pathname === `/sales/${String(sale.id)}`), page.getByRole('link', { name: 'Kembali ke Detail penjualan', exact: true }).click()]);
            const corrections = sectionOf(page, 2, 'Pengembalian uang dan retur');
            await expect(corrections).toContainText(`Rp20.000 · Tunai · ${register.label} · `);
            await expect(corrections).toContainText(`Alasan: ${REASON}`);

            if (first) {
                await checked(page);

                // Scope item 2, AC-034-02: once her session is closed, its report lists the refund apart, with
                // the Owner who made it (UXI-143; DC-02).
                await cashSession(context, 'Rina');
                await page.goto(`/cash-sessions/${String(session.id)}`);
                await expect(page.getByRole('heading', { level: 1, name: 'Detail sesi kas' })).toBeVisible();
                const refunds = sectionOf(page, 3, 'Pengembalian dari laci kas');
                await expect(refunds).toContainText(`Rp20.000 · penjualan ${sale.number} · `);
                await expect(refunds).toContainText(' · oleh Hendra');
                await checked(page);
            }

            expect(injected(watched.problems), width.name).toEqual([]);
        } finally {
            // Her session never stays OPEN for a later test (tests/Browser/support/access.ts).
            await cashSession(context, 'Rina');
            await context.close();
        }
    }
});

test('a lost answer is checked before any cash leaves the drawer and never replaced, a drawer at Rp0 refuses the next refund, "Dana Pemilik" records it, and a closed session is refused (AC-034-03 to AC-034-05; RACE-15; UXS-14, UXS-30, UXS-36)', async ({ browser }) => {
    test.setTimeout(ACCESS_TIMEOUT * 4);
    const context = await contextAt(browser, WIDTHS[0]!);
    const page = await context.newPage();
    const watched = await watch(page);
    const accounts = await resetPeople(context, ['Hendra']);
    const main = page.getByRole('main');
    const uncertainPanel = main.getByRole('alert').filter({ hasText: 'Status belum pasti' });

    await prepareCommands(context, ['Hendra', 'Rina']);
    await cashSession(context, 'Hendra');
    // Rp50.000 in her drawer, and two Sales by bank transfer, which add no cash to it.
    const { session, register, sales } = await cashSession(context, 'Rina', { open: '50000', sales: ['BANK_TRANSFER', 'BANK_TRANSFER'] });
    const [lost, short] = sales;

    if (session === null || register === null || lost === undefined || short === undefined) {
        throw new Error('The fixture opens a session with two Sales.');
    }

    try {
        await signIn(page, accounts.Hendra);

        // RACE-15, UXS-14: the answer of a refund of all of her drawer's cash is lost after its commit. The
        // panel says that no cash may leave the drawer and no new refund be made, the form stays frozen, and
        // UXI-118 of the Sale waits in another tab (NC-13); "Cek status" finds the refund, and only then does
        // UXP-204 say to take the cash (AC-034-04).
        await gotoRefund(page, lost);
        let dropped = false;
        await page.route(DRAWER_COMMAND, async (route: Route) => {
            const response = await route.fetch();

            // The answer that asks for the password reaches the page; the refund's own answer is lost once.
            if (dropped || !response.ok()) {
                await route.fulfill({ response });

                return;
            }

            dropped = true;
            await route.abort();
        });
        await reviewed(page, '50000', drawerSource(page, register, 'Rp50.000'));
        await reviewDialog(page).getByRole('button', { name: /^Konfirmasi pengembalian/ }).click();
        await confirmPassword(page, accounts.Hendra.password);
        await expect(uncertainPanel).toContainText('Jangan ambil uang dari laci sampai pengembalian ini tercatat. Jangan buat pengembalian baru.');
        await expect(reviewButton(page)).toHaveAttribute('aria-disabled', 'true');
        await expect(amountField(page)).toBeDisabled();
        await expect(main).not.toContainText('sekarang dan serahkan kepada pelanggan.');
        await checked(page);

        const other = await context.newPage();
        await other.goto(`/sales/${String(lost.id)}`);
        await expect(other.getByRole('main')).toContainText('Ada pengembalian uang yang statusnya belum pasti. Cek statusnya dulu.');
        await expect(other.getByRole('button', { name: 'Pengembalian uang dan retur', exact: true })).toHaveAttribute('aria-disabled', 'true');
        await other.close();

        await Promise.all([page.waitForURL((url) => CORRECTION.test(url.pathname)), uncertainPanel.getByRole('button', { name: 'Cek status' }).click()]);
        await page.unroute(DRAWER_COMMAND);
        await expect(main).toContainText(`Ambil Rp50.000 dari ${register.label} sekarang dan serahkan kepada pelanggan.`);
        await expect(main).toContainText(`${lost.number}/1`);
        await Promise.all([page.waitForURL((url) => url.pathname === `/sales/${String(lost.id)}`), page.getByRole('link', { name: 'Kembali ke Detail penjualan', exact: true }).click()]);
        await expect(sectionOf(page, 2, 'Pengembalian uang dan retur').getByText(/^Rp50\.000 · Tunai · /)).toHaveCount(1);

        // AC-034-03, BR-RFD-15, BR-RFD-16, UXS-36: her drawer now holds Rp0, reached and never passed. A refund
        // of Rp10.000 from it is refused with its expected cash and nothing written; the source stays as
        // chosen, never switched by the page.
        await gotoRefund(page, short);
        const empty = drawerSource(page, register, 'Rp0');
        await reviewed(page, '10000', empty);
        await reviewDialog(page).getByRole('button', { name: /^Konfirmasi pengembalian/ }).click();
        const shortNotice = main.getByRole('alert').filter({ hasText: 'Uang seharusnya di laci tidak cukup' });
        await expect(shortNotice).toContainText(`Uang seharusnya di ${register.label} hanya Rp0, kurang dari pengembalian ini. Tidak ada yang disimpan. Jangan ambil uang dari laci. Pilih sesi kas lain yang cukup, atau Dana Pemilik.`);
        await expect(empty).toHaveAttribute('aria-checked', 'true');
        await expect(amountField(page)).toHaveValue('10.000');
        expect(new URL(page.url()).pathname).toBe(`/sales/${String(short.id)}/refund`);
        await checked(page);

        // UXI-124, UXI-125 (AC-034-01): "Dana Pemilik" with the reference typed, which needs no drawer; UXP-204
        // says the refund recorded, with no cash to take from a drawer.
        await page.getByRole('radio', { name: 'Dana Pemilik', exact: true }).click();
        await page.getByLabel('Referensi pengembalian uang', { exact: true }).fill('DANA-PEMILIK-01');
        await reviewButton(page).click();
        const review = reviewDialog(page);
        await expect(review.getByRole('button', { name: /^Kembali ubah/ })).toBeFocused();
        await expect(review).toContainText('Sumber uang: Dana Pemilik');
        await expect(review).not.toContainText('Ambil uang dari laci hanya setelah pengembalian ini tercatat.');
        await Promise.all([page.waitForURL((url) => CORRECTION.test(url.pathname)), review.getByRole('button', { name: /^Konfirmasi pengembalian/ }).click()]);
        await expect(main).toContainText('Pengembalian uang Rp10.000 tercatat.');
        await expect(main).toContainText('DANA-PEMILIK-01');
        await expect(main).not.toContainText('sekarang dan serahkan kepada pelanggan.');
        await checked(page);

        // AC-034-02, AC-034-05, UXS-30: a session closed meanwhile, here by her own close through the fixture,
        // refuses the refund with nothing written; the sessions are read again without it, and no source is
        // chosen for the Owner.
        await Promise.all([page.waitForURL((url) => url.pathname === `/sales/${String(short.id)}`), page.getByRole('link', { name: 'Kembali ke Detail penjualan', exact: true }).click()]);
        await Promise.all([
            page.waitForURL((url) => url.pathname === `/sales/${String(short.id)}/refund`),
            page.getByRole('link', { name: 'Pengembalian uang dan retur', exact: true }).click(),
        ]);
        await reviewed(page, '10000', drawerSource(page, register, 'Rp0'));
        await cashSession(context, 'Rina');
        await reviewDialog(page).getByRole('button', { name: /^Konfirmasi pengembalian/ }).click();
        await expect(main.getByRole('alert').filter({ hasText: 'Sesi kas sudah ditutup' })).toContainText(
            'Sesi kas yang dipilih sudah ditutup. Tidak ada yang disimpan dan tidak ada uang yang boleh diambil dari lacinya. Pilih sumber uang lain.',
        );
        await expect(drawerSource(page, register, 'Rp0')).toHaveCount(0);
        await expect(page.getByRole('radio', { name: 'Dana Pemilik', exact: true })).toHaveAttribute('aria-checked', 'false');
        await checked(page);

        await page.goto(`/sales/${String(short.id)}`);
        await expect(sectionOf(page, 2, 'Pengembalian uang dan retur').getByText(/^Rp10\.000 · Tunai · Dana Pemilik · /)).toHaveCount(1);
        await expect(sectionOf(page, 2, 'Pengembalian uang dan retur').getByText(/^Rp10\.000 · /)).toHaveCount(1);

        expect(injected(watched.problems)).toEqual([]);
    } finally {
        await cashSession(context, 'Rina');
        await context.close();
    }
});

/** A line of RP-203 as the page reads it (resources/js/lib/sales/refunds.ts, RefundLine). */
interface PageLine {
    readonly saleLineId: number;
    readonly name: string;
    readonly remainingAmount: string;
    readonly remainingQuantity: string;
    readonly [key: string]: unknown;
}

/** A line of RC-05's payload as the page sends it (SentLine). */
interface SentLine {
    readonly saleLineId: number;
    readonly refundAmount: string;
    readonly returnedSaleable: string;
    readonly returnedNotSaleable: string;
}

/** A line's fields on UXP-203, under its product's name (UXI-122). */
function lineGroup(page: Page, name: string): Locator {
    return page.getByRole('group', { name, exact: true });
}

test('the focus never falls to the document on the paths of TASK-034 review R-10, the payload stays exact, and a draft and the review survive the width crossing 600 px both ways (AC-052-02, AC-052-03; UXA-02, UXA-08; RET02, UX02)', async ({ browser }) => {
    test.setTimeout(ACCESS_TIMEOUT * 4);
    const context = await contextAt(browser, WIDTHS[0]!);
    const page = await context.newPage();
    const watched = await watch(page);
    const accounts = await resetPeople(context, ['Hendra']);
    const main = page.getByRole('main');

    await prepareCommands(context, ['Hendra', 'Rina']);
    await cashSession(context, 'Hendra');
    const { session, register, sales } = await cashSession(context, 'Rina', { open: '0', sales: ['CASH'] });
    const sale = sales[0];

    if (session === null || register === null || sale === undefined) {
        throw new Error('The fixture opens a session with a Sale.');
    }

    try {
        await signIn(page, accounts.Hendra);
        await gotoRefund(page, sale);
        const first = (await page.locator('legend.bk-h3').first().textContent()) ?? '';
        const one = lineGroup(page, first);
        const firstAmount = one.getByLabel('Uang dikembalikan', { exact: true });
        const firstQuantity = one.getByLabel('Jumlah barang diretur', { exact: true });

        // Every refund that the page sends is answered here, so nothing is written: four bounds refused — the
        // money of the Sale's line, the Sale's own bound that names no line, the Sale's line again and the
        // Sale's own bound — each read again by the lines, as after a refund made meanwhile in another tab.
        // The first read again also gives a second line, with money left on it, so that a refusal can name
        // one line and not the other; every later read leaves nothing on either line.
        const sent: SentLine[][] = [];
        const named = [true, false, true, false];
        await page.route(DRAWER_COMMAND, async (route: Route) => {
            const lines = (envelopeOf(route.request()).payload.lines ?? []) as SentLine[];
            const head = lines[0];
            const index = sent.length;

            sent.push(lines);
            const refused = named[index] === true && head !== undefined ? { '0': { saleLineId: head.saleLineId, remainingAmount: '0', remainingQuantity: '0' } } : {};
            await route.fulfill({ status: 422, json: { outcome: 'REJECTED', code: 'REFUND_BOUND_EXCEEDED', messageKey: 'ux.state.refund_bound.money', params: { uang: 'Rp0' }, fields: {}, lines: refused } });
        });
        let reads = 0;
        const second = 'Buku Contoh Retur';
        // The first read again waits until the test lets it go, so that a field emptied while it is out is
        // kept by its reason alone once the lines arrive (review R-02 of this Task).
        let release: () => void = () => undefined;
        const firstRead = new Promise<void>((resolve) => {
            release = resolve;
        });
        await page.route(
            (url) => url.pathname === `/sales/${String(sale.id)}/refund`,
            async (route) => {
                if (route.request().headers()['x-inertia-partial-data'] !== 'lines') {
                    await route.fallback();

                    return;
                }

                if (reads === 0) {
                    await firstRead;
                }

                const response = await route.fetch();
                const body = (await response.json()) as { props: { lines?: PageLine[] } };
                const lines = body.props.lines ?? [];
                const extra: PageLine = { ...(lines[0] ?? {}), saleLineId: 2_000_000_001, lineNo: 2, name: second, sku: `BKC-${String(reads + 1)}`, lineTotal: '20000', remainingAmount: reads === 0 ? '20000' : '0', remainingQuantity: '0' };

                reads += 1;
                body.props.lines = [...lines.map((line) => ({ ...line, remainingAmount: '0', remainingQuantity: '0' })), extra];
                await route.fulfill({ response, json: body });
            },
        );

        // The draft: the line's money and its goods, in cash from her drawer, with the reason.
        await firstAmount.fill('50000');
        await firstQuantity.fill('1');
        await one.getByRole('radio', { name: 'Layak jual', exact: true }).click();
        await cashMethod(page).click();
        const drawer = drawerSource(page, register, 'Rp50.000');
        await drawer.click();
        await reasonField(page).fill(REASON);

        // AC-052-02 (C-02): the width crosses 600 px both ways; the page stays mounted, so the draft held in
        // its memory stays, while the layout follows the width (UXA-02, UXA-03).
        await page.setViewportSize({ width: 390, height: 844 });
        await expect(page.getByRole('button', { name: 'Buka menu' })).toBeVisible();
        await expect(page.getByRole('navigation', { name: 'Menu utama' })).toHaveCount(0);
        await expect(firstAmount).toHaveValue('50.000');
        await expect(firstQuantity).toHaveValue('1');
        await expect(drawer).toHaveAttribute('aria-checked', 'true');
        await expect(reasonField(page)).toHaveValue(REASON);
        await page.setViewportSize({ width: 1440, height: 900 });
        await expect(page.getByRole('navigation', { name: 'Menu utama' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Buka menu' })).toHaveCount(0);
        await expect(firstAmount).toHaveValue('50.000');
        await expect(reasonField(page)).toHaveValue(REASON);

        // An open review survives the same crossing, both ways, with what it shows.
        await reviewButton(page).click();
        const review = reviewDialog(page);
        await expect(review.getByRole('button', { name: /^Kembali ubah/ })).toBeFocused();
        await page.setViewportSize({ width: 390, height: 844 });
        await expect(review).toBeVisible();
        await expect(review).toContainText('Total dikembalikan: Rp50.000');
        await page.setViewportSize({ width: 1440, height: 900 });
        await expect(review).toBeVisible();
        await expect(review).toContainText(`Alasan: ${REASON}`);

        // Refused for the line's money, which the refusal names; its goods were over their bound too. The
        // Owner empties the amount while the lines are read again, which then arrive with nothing left on the
        // line, and a second line with money left: the emptied amount is kept by its reason alone. The first
        // confirmation of the sign-in session asks for the password first (UXS-11); the later ones do not.
        await review.getByRole('button', { name: /^Konfirmasi pengembalian/ }).click();
        await confirmPassword(page, accounts.Hendra.password);
        const bound = main.getByRole('alert').filter({ hasText: 'Melebihi batas pengembalian' });
        await expect(bound).toBeVisible();
        await expect(one.locator('.bk-error')).toContainText('Sisa bisa dikembalikan: Rp0');
        await firstAmount.fill('');
        await expect(firstAmount).toBeFocused();
        release();
        const two = lineGroup(page, second);
        const secondAmount = two.getByLabel('Uang dikembalikan', { exact: true });
        await expect(secondAmount).toBeVisible();
        expect(reads).toBe(1);
        await expect(one).toContainText('Sisa bisa dikembalikan: Rp0');
        await expect(firstAmount).toBeFocused();
        await checked(page);

        // R-10, Ctrl+Enter from a field kept only by its reason: the review, which ends the refusal, returns
        // the focus to that field when it closes (UXA-08, UXA-09). The goods still make the draft valid.
        await page.keyboard.press('Control+Enter');
        await expect(review).toBeVisible();
        await expect(review).toContainText('Total dikembalikan: Rp0');
        await page.keyboard.press('Escape');
        await expect(review).toHaveCount(0);
        await expect(firstAmount).toBeFocused();

        // R-10, a line over both bounds, the money refused first: its goods field is kept only by its value,
        // and stays, with the focus, as the Owner empties it.
        await firstQuantity.fill('');
        await expect(firstQuantity).toBeFocused();
        await expect(firstQuantity).toHaveValue('');
        await secondAmount.fill('10000');

        // R-10, after a valid "Tinjau" and "Kembali ubah": the field, kept only by its value, stays with the
        // focus as the Owner empties it.
        await firstAmount.fill('50000');
        await reviewButton(page).click();
        await review.getByRole('button', { name: /^Kembali ubah/ }).click();
        await expect(review).toHaveCount(0);
        await firstAmount.fill('');
        await expect(firstAmount).toBeFocused();

        // R-10, under the Sale's own bound, which names no line: read again, nothing left on either line, each
        // amount kept only by its value.
        await firstAmount.fill('50000');
        await reviewButton(page).click();
        await review.getByRole('button', { name: /^Konfirmasi pengembalian/ }).click();
        await expect(bound).toBeVisible();
        await expect.poll(() => reads).toBe(2);
        await expect(two).toContainText('BKC-2');
        await expect(two).toContainText('Sisa bisa dikembalikan: Rp0');
        await expect(firstQuantity).toHaveCount(0);
        await firstAmount.fill('');
        await expect(firstAmount).toBeFocused();

        // R-10, a line that the refusal does not name: the refusal names the first line, and the second line's
        // amount, kept only by its value, stays with the focus as the Owner empties it.
        await firstAmount.fill('50000');
        await reviewButton(page).click();
        await review.getByRole('button', { name: /^Konfirmasi pengembalian/ }).click();
        await expect.poll(() => reads).toBe(3);
        // The lines of the third read again have arrived: the second line's code says which read gave it.
        await expect(two).toContainText('BKC-3');
        await expect(one.locator('.bk-error')).toContainText('Sisa bisa dikembalikan: Rp0');
        await secondAmount.fill('');
        await expect(secondAmount).toBeFocused();

        // The draft and its payload stay exact (RET02): each request sent what the fields held, and an emptied
        // field that the page keeps sends nothing.
        await reviewButton(page).click();
        await expect(review).toContainText('Total dikembalikan: Rp50.000');
        await expect(review).not.toContainText(second);
        await review.getByRole('button', { name: /^Konfirmasi pengembalian/ }).click();
        await expect.poll(() => sent.length).toBe(4);
        const id = sent[0]?.[0]?.saleLineId;
        const both = [
            { saleLineId: id, refundAmount: '50000', returnedSaleable: '0', returnedNotSaleable: '0' },
            { saleLineId: 2_000_000_001, refundAmount: '10000', returnedSaleable: '0', returnedNotSaleable: '0' },
        ];
        expect(sent).toEqual([[{ saleLineId: id, refundAmount: '50000', returnedSaleable: '1', returnedNotSaleable: '0' }], both, both, [both[0]]]);

        expect(injected(watched.problems)).toEqual([]);
    } finally {
        await cashSession(context, 'Rina');
        await context.close();
    }
});
