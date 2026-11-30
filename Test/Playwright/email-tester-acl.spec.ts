import {
    test,
    expect,
    adminPath,
    clickPreview,
    createFixtures,
    loginAsAdmin,
    openForm,
    Fixtures,
    INDEX_ADMIN,
    LUMA_THEME,
    PREVIEW_ADMIN,
    RECIPIENT,
} from './lib/email-tester';

test.use({trace: 'off', video: 'off', screenshot: 'off'});

test.describe('EmailTester access control', function () {
    let fixtures: Fixtures;

    test.beforeAll(async function ({browser}) {
        fixtures = await createFixtures(browser, LUMA_THEME);
    });

    test('an admin with only the preview right can preview but not send', async function ({page}) {
        await loginAsAdmin(page, PREVIEW_ADMIN);
        await openForm(page);

        await expect(page.getByRole('button', {name: 'Send Email'})).toHaveCount(0);
        const preview = await clickPreview(page);
        await expect(preview.locator('.meta-info')).toContainText('Subject:');

        const formKey = await page.evaluate(() => (window as any).FORM_KEY);
        const response = await page.request.post(adminPath() + '/emailtester/index/send/', {
            form: {
                form_key: formKey,
                template: 'sales_email_order_template',
                store_id: '1',
                mail_to: RECIPIENT,
                customer_id: fixtures.customerId,
                product_id: fixtures.productId,
                order_id: fixtures.orderId,
            },
        });
        expect(await response.text()).not.toContain('Message sent to');

        await openForm(page);
        await expect(page.locator('body')).not.toContainText('Message sent to');
    });

    test('an admin without preview and send rights sees no buttons', async function ({page}) {
        await loginAsAdmin(page, INDEX_ADMIN);
        await openForm(page);

        await expect(page.getByRole('button', {name: 'Send Email'})).toHaveCount(0);
        await expect(page.getByRole('button', {name: 'Preview Email'})).toHaveCount(0);
    });

    test('an anonymous visitor can not open the preview', async function ({page}) {
        const query = new URLSearchParams({
            template: 'sales_email_order_template',
            store_id: '1',
            customer_id: fixtures.customerId,
            product_id: fixtures.productId,
            order_id: fixtures.orderId,
        });
        await page.goto(adminPath() + '/emailtester/index/preview/?' + query.toString());

        await expect(page.locator('#username')).toBeVisible();
        expect(await page.content()).not.toContain('meta-info');
    });
});
