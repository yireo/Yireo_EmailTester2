import {Response} from '@playwright/test';
import {
    test,
    expect,
    createFixtures,
    loginAsAdmin,
    openForm,
    placeGuestOrder,
    LUMA_THEME,
} from './lib/email-tester';

test.use({trace: 'off', video: 'off', screenshot: 'off'});

const isOrderGridResponse = (response: Response) =>
    new URL(response.url()).searchParams.get('namespace') === 'sales_order_grid';

async function getCreatedAtValues(response: Response): Promise<string[]> {
    expect(response.ok(), 'Order grid response').toBe(true);
    const items: Array<{created_at: string}> = (await response.json()).items;
    expect(items.length, 'Number of orders in the picker').toBeGreaterThan(1);

    return items.map(item => item.created_at);
}

const ascending = (values: string[]) => [...values].sort((a, b) => (a < b ? -1 : a > b ? 1 : 0));
const descending = (values: string[]) => ascending(values).reverse();

test.describe('EmailTester order picker', function () {
    test.beforeAll(async function ({browser}) {
        const fixtures = await createFixtures(browser, LUMA_THEME);
        const context = await browser.newContext({baseURL: process.env.TEST_URL, ignoreHTTPSErrors: true});
        try {
            await placeGuestOrder(await context.newPage(), fixtures.sku);
        } finally {
            await context.close();
        }
    });

    test.beforeEach(async function ({page}) {
        await loginAsAdmin(page);
    });

    test('lists the newest orders first and sorts by a clicked column', async function ({page}) {
        await openForm(page);

        const initialResponse = page.waitForResponse(isOrderGridResponse);
        await page.getByRole('button', {name: 'Select order', exact: true}).click();
        const response = await initialResponse;
        expect(new URL(response.url()).searchParams.get('sorting[field]')).toBe('created_at');
        expect(new URL(response.url()).searchParams.get('sorting[direction]')).toBe('desc');
        const createdAtValues = await getCreatedAtValues(response);
        expect(createdAtValues).toEqual(descending(createdAtValues));

        const dialog = page.getByRole('dialog').filter({
            has: page.getByRole('heading', {name: 'Select order', exact: true}),
        });
        const header = dialog.locator('th[data-column="created_at"]');
        await expect(header).toHaveClass(/_descend/);

        const ascResponse = page.waitForResponse(isOrderGridResponse);
        await header.click();
        const ascCreatedAtValues = await getCreatedAtValues(await ascResponse);
        expect(ascCreatedAtValues).toEqual(ascending(ascCreatedAtValues));
        await expect(header).toHaveClass(/_ascend/);

        const descResponse = page.waitForResponse(isOrderGridResponse);
        await header.click();
        const descCreatedAtValues = await getCreatedAtValues(await descResponse);
        expect(descCreatedAtValues).toEqual(descending(descCreatedAtValues));
        await expect(header).toHaveClass(/_descend/);
    });
});
