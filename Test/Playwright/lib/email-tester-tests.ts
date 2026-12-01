import {
    test,
    expect,
    clickPreview,
    clickSend,
    createFixtures,
    field,
    fillField,
    loginAsAdmin,
    openForm,
    adminPath,
    Fixtures,
    DUMMY_RP_TOKEN,
    PRODUCT_NAME,
    RECIPIENT,
    SENDER,
} from './email-tester';

/**
 * Shared test cases for Luma and Hyva: the emails are rendered with the frontend theme of the selected store view
 */
export function defineEmailTesterTests(theme: string) {
    let fixtures: Fixtures;

    test.beforeAll(async function ({browser}) {
        fixtures = await createFixtures(browser, theme);
    });

    test.beforeEach(async function ({page}) {
        await loginAsAdmin(page);
    });

    test('opens the form via the Marketing menu', async function ({page}) {
        const errors: Error[] = [];
        page.on('pageerror', error => errors.push(error));

        await page.goto(adminPath() + '/admin/dashboard/');
        const href = await page.locator('#menu-magento-backend-marketing a').filter({hasText: /^\s*Yireo EmailTester\s*$/})
            .getAttribute('href');
        expect(href, 'Menu link').toContain('/emailtester/index/index/');
        await page.goto(href!);

        await expect(page.locator('h1.page-title')).toContainText('Yireo EmailTester');
        for (const fieldset of ['Generic Settings', 'Customer Options', 'Product Options', 'Order Options', 'Sales Documents (optional)']) {
            await expect(page.getByText(fieldset, {exact: true})).toBeVisible();
        }
        for (const label of ['Shipment', 'Invoice', 'Credit Memo']) {
            await expect(page.getByLabel(label, {exact: true})).toBeVisible();
            await expect(page.getByRole('button', {name: `Select ${label.toLowerCase()}`, exact: true})).toBeVisible();
        }
        await expect(page.getByRole('button', {name: 'Send Email'})).toBeVisible();
        await expect(page.getByRole('button', {name: 'Preview Email'})).toBeVisible();
        await expect(page.locator('.version')).toContainText(/Yireo EmailTester version \d+\.\d+\.\d+/);
        await expect(page.locator('body')).not.toContainText('Please add some');
        expect(errors, 'Uncaught page errors').toEqual([]);
    });

    test('prefills the form with the configured defaults', async function ({page}) {
        await openForm(page);

        await expect(field(page, 'mail_from')).toHaveValue(SENDER);
        await expect(field(page, 'mail_to')).toHaveValue(RECIPIENT);
        await expect(field(page, 'template')).toHaveValue('sales_email_order_template');
        await expect(field(page, 'customer_id')).toHaveValue(fixtures.customerId);
        await expect(field(page, 'product_id')).toHaveValue(fixtures.productId);
        await expect(field(page, 'order_id')).toHaveValue(fixtures.orderId);
    });

    test('only extends the form component with the EmailTester methods', async function ({page}) {
        await openForm(page);

        const methods = await page.evaluate(() => {
            return Array.from(document.querySelectorAll('[x-data]')).map(element => {
                const data = (element as any)._x_dataStack?.[0] ?? {};
                return {
                    name: element.getAttribute('x-data'),
                    preview: typeof data.preview,
                    send: typeof data.send,
                };
            });
        });

        const form = methods.find(component => component.name === 'LokiAdminFormComponent');
        expect(form?.preview, 'preview() of the form component').toBe('function');
        expect(form?.send, 'send() of the form component').toBe('function');

        const others = methods.filter(component => component.name !== 'LokiAdminFormComponent');
        expect(others.length, 'Other Alpine components on the page').toBeGreaterThan(0);
        for (const component of others) {
            expect(component.preview, `preview() of ${component.name}`).toBe('undefined');
            expect(component.send, `send() of ${component.name}`).toBe('undefined');
        }
    });

    test('shows an error instead of a preview when the recipient is missing', async function ({page}) {
        await openForm(page);
        await fillField(page, 'mail_to', '');

        let popupOpened = false;
        page.on('popup', () => {
            popupOpened = true;
        });
        await page.getByRole('button', {name: 'Preview Email'}).click();

        await expect(page.getByText('Please add a valid Recipient')).toBeVisible();
        expect(popupOpened, 'A preview window was opened').toBe(false);
    });

    test('opens the shipment picker', async function ({page}) {
        await openForm(page);
        const gridResponse = page.waitForResponse(response =>
            new URL(response.url()).searchParams.get('namespace') === 'sales_order_shipment_grid'
        );
        await page.getByRole('button', {name: 'Select shipment', exact: true}).click();

        const dialog = page.getByRole('dialog').filter({
            has: page.getByRole('heading', {name: 'Select shipment', exact: true}),
        });
        await expect(dialog.getByRole('textbox', {name: 'Search by keyword', exact: true})).toBeVisible();
        await expect(dialog.getByRole('table')).toBeVisible();
        const response = await gridResponse;
        expect(response.ok(), 'Shipment grid response').toBe(true);
        expect((await response.json()).items).toEqual(expect.any(Array));
    });

    test('previews the order email in a sandbox without sales documents', async function ({page}) {
        await openForm(page);
        const documentFields = ['shipment_id', 'invoice_id', 'creditmemo_id'];
        for (const name of documentFields) {
            await expect(field(page, name)).toHaveValue(/^0?$/);
        }
        const preview = await clickPreview(page);

        await expect(preview.locator('.meta-info')).toContainText('Subject:');
        await expect(preview.locator('body')).toContainText('Thank you for your order');
        await expect(preview.locator('body')).toContainText(PRODUCT_NAME);
        await expect(page.getByText(/^Please add a valid (Shipment|Invoice|Credit Memo)$/i)).not.toBeVisible();
        const params = new URL(preview.url()).searchParams;
        for (const name of documentFields) {
            expect(params.has(name), `Preview URL contains ${name}`).toBe(false);
        }

        const response = await page.request.get(preview.url());
        const headers = response.headers();
        expect(headers['content-security-policy']).toMatch(/^sandbox/);
        expect(headers['x-content-type-options']).toBe('nosniff');
        expect(headers['referrer-policy']).toBe('no-referrer');
    });

    test('renders the preview with the theme of the store view', async function ({page}) {
        await openForm(page);
        const preview = await clickPreview(page);

        const logo = preview.locator('img.logo, .logo img').first();
        await expect(logo).toHaveAttribute('src', new RegExp('/frontend/' + theme + '/'));
    });

    test('renders a theme-specific template variant', async function ({page}) {
        await openForm(page);
        const variant = await field(page, 'template').locator('option')
            .evaluateAll(options => options
                .map(option => (option as HTMLOptionElement).value)
                .find(value => /^sales_email_order_template\/[^/]+\/[^/]+$/.test(value)));
        test.skip(!variant, 'No theme provides a variant of the order email');

        await fillField(page, 'template', variant!);
        const preview = await clickPreview(page);

        await expect(preview.locator('.meta-info')).toContainText('Subject:');
        await expect(preview.locator('body')).not.toContainText('does not exist');
    });

    test('uses a dummy token in the password reset email', async function ({page}) {
        await openForm(page);
        await fillField(page, 'template', 'customer_password_forgot_email_template');
        const preview = await clickPreview(page);

        expect(await preview.content()).toContain(DUMMY_RP_TOKEN);
    });

    test('renders the stock alert grid with the ordered product', async function ({page}) {
        await openForm(page);
        await fillField(page, 'template', 'catalog_productalert_email_stock_template');
        const preview = await clickPreview(page);

        await expect(preview.locator('body')).toContainText('In stock alert!');
        await expect(preview.locator('body')).toContainText(PRODUCT_NAME);
    });

    test('sends the email and remembers the values', async function ({page}) {
        await openForm(page);
        await fillField(page, 'mail_to', 'other-recipient@example.com');
        const result = await clickSend(page);

        await expect(result.getByText('Message sent to other-recipient@example.com')).toBeVisible();

        await openForm(page);
        await expect(field(page, 'mail_to')).toHaveValue('other-recipient@example.com');
    });

    test('keeps the admin logged in after sending the email', async function ({page}) {
        await openForm(page);
        const result = await clickSend(page);

        await expect(result.getByText('Message sent to ' + RECIPIENT)).toBeVisible();
        await expect(result.locator('#username'), 'Login form after sending').toHaveCount(0);
        await expect(result.locator('h1.page-title')).toContainText('Yireo EmailTester');

        await page.goto(adminPath() + '/admin/dashboard/');
        await expect(page.locator('#username'), 'Login form after sending').toHaveCount(0);
        await expect(page.locator('h1.page-title')).toContainText('Dashboard');
    });

    test('rejects a sender that is not configured for the store', async function ({page}) {
        await openForm(page);
        await fillField(page, 'mail_from', 'ceo@attacker.example');
        const result = await clickSend(page);

        await expect(result.locator('.messages')).toContainText('is not one of the email addresses configured for this store');
        await expect(result.locator('.messages')).not.toContainText('Message sent to');
    });
}
