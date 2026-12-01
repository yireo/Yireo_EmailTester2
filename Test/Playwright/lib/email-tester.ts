import {test, expect, Browser, Page} from '@playwright/test';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const PRODUCT_NAME = 'EmailTester2 Product';
export const SENDER = 'sales@example.com';
export const RECIPIENT = 'recipient@example.com';
export const DUMMY_RP_TOKEN = 'emailtester-dummy-token';

export type AdminUser = {
    username: string;
    password: string;
    email: string;
    resources: string[];
};

const password = process.env.EMAILTESTER2_ADMIN_PASSWORD || 'P@ssw0rd1234x';

export const FULL_ADMIN: AdminUser = {
    username: 'emailtester2_admin',
    password,
    email: 'emailtester2_admin@example.com',
    resources: ['Magento_Backend::all'],
};

const emailTesterParents = [
    'Magento_Backend::admin',
    'Magento_Backend::marketing',
    'Magento_Backend::marketing_communications',
    'Yireo_EmailTester2::index',
];

export const PREVIEW_ADMIN: AdminUser = {
    username: 'emailtester2_preview',
    password,
    email: 'emailtester2_preview@example.com',
    resources: [...emailTesterParents, 'Yireo_EmailTester2::preview'],
};

export const INDEX_ADMIN: AdminUser = {
    username: 'emailtester2_index',
    password,
    email: 'emailtester2_index@example.com',
    resources: emailTesterParents,
};

export type Fixtures = {
    customerId: string;
    productId: string;
    orderId: string;
    sku: string;
};

const address = {
    firstname: 'John',
    lastname: 'Doe',
    street: ['Main Street 1'],
    city: 'Amsterdam',
    postcode: '1000AA',
    country_id: 'NL',
    telephone: '0123456789',
    email: 'john.doe@example.com',
};

export const adminPath = (): string => '/' + ((process.env.MAGENTO_BACKEND_FRONTNAME ?? '').trim().replace(/^\/+|\/+$/g, '') || 'admin');

export async function configure(page: Page, theme: string, payload: Record<string, any> = {}) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + process.env.TEST_TOKEN, {
        form: {
            config: JSON.stringify({
                theme,
                adminUser: [FULL_ADMIN, PREVIEW_ADMIN, INDEX_ADMIN],
                ...payload,
                config: {
                    'admin/security/use_form_key': 0,
                    'carriers/flatrate/active': 1,
                    'payment/checkmo/active': 1,
                    'system/smtp/disable': 1,
                    'trans_email/ident_general/email': 'general@example.com',
                    'trans_email/ident_sales/email': SENDER,
                    'emailtester2/settings/default_sender': SENDER,
                    'emailtester2/settings/default_email': RECIPIENT,
                    'emailtester2/settings/default_transactional': 'sales_email_order_template',
                    ...(payload.config ?? {}),
                },
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    expect(data.error, 'Configure error').toBeFalsy();

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);

    for (const adminUser of data.result?.adminUser ?? []) {
        expect(adminUser.errors ?? [], `Admin user ${adminUser.username}`).toEqual([]);
    }

    return data.result ?? {};
}

async function rest(page: Page, path: string, data: Record<string, any> = {}) {
    const response = await page.request.post('/rest/default/V1/' + path, {data});
    const body = await response.text();
    expect(response.ok(), `REST ${path} failed: ${body.slice(0, 500)}`).toBeTruthy();

    return JSON.parse(body);
}

/**
 * Create a customer and a guest order, and configure their IDs as defaults of the EmailTester form
 */
export async function createFixtures(browser: Browser, theme: string): Promise<Fixtures> {
    const context = await browser.newContext({baseURL: process.env.TEST_URL, ignoreHTTPSErrors: true});
    const page = await context.newPage();

    try {
        const sku = `emailtester2-product-${Date.now()}`;
        const result = await configure(page, theme, {
            product: {sku, name: PRODUCT_NAME, price: 10, qty: 100, tax_class_id: 0},
        });
        const productId = String(result.product?.id ?? '');
        expect(productId, 'Product ID').toMatch(/^\d+$/);

        const customer = await rest(page, 'customers', {
            customer: {email: `emailtester2-${Date.now()}@example.com`, firstname: 'Emma', lastname: 'Tester'},
            password: 'P@ssw0rd1234x',
        });

        const orderId = await placeGuestOrder(page, sku);

        const fixtures = {customerId: String(customer.id), productId, orderId, sku};
        await configure(page, theme, {config: defaultIds(fixtures)});

        return fixtures;
    } finally {
        await context.close();
    }
}

export async function placeGuestOrder(page: Page, sku: string): Promise<string> {
    const cartId = await rest(page, 'guest-carts');
    await rest(page, `guest-carts/${cartId}/items`, {cartItem: {sku, qty: 1, quote_id: cartId}});
    await rest(page, `guest-carts/${cartId}/shipping-information`, {
        addressInformation: {
            shipping_address: address,
            billing_address: address,
            shipping_carrier_code: 'flatrate',
            shipping_method_code: 'flatrate',
        },
    });
    const orderId = await rest(page, `guest-carts/${cartId}/payment-information`, {
        email: address.email,
        paymentMethod: {method: 'checkmo'},
        billingAddress: address,
    });

    return String(orderId);
}

export function defaultIds(fixtures: Fixtures): Record<string, string> {
    return {
        'emailtester2/settings/default_customer': fixtures.customerId,
        'emailtester2/settings/default_product': fixtures.productId,
        'emailtester2/settings/default_order': fixtures.orderId,
    };
}

export async function loginAsAdmin(page: Page, adminUser: AdminUser = FULL_ADMIN) {
    await page.goto(adminPath() + '/');
    await page.locator('#username').fill(adminUser.username);
    await page.locator('#login').fill(adminUser.password);
    await page.locator('.action-login').click();
    await page.waitForLoadState('domcontentloaded');

    test.skip(/\/tfa\//.test(page.url()), 'Two-factor authentication is enabled for the Magento Admin');
    await expect(page.locator('#username'), 'Admin login failed').toHaveCount(0);
}

export async function openForm(page: Page) {
    await page.goto(adminPath() + '/emailtester/index/index/form_id/0/');
    await expect(page.locator('h1.page-title')).toContainText('Yireo EmailTester');
    await expect(page.locator('#item-mail-to')).toBeVisible();
    await page.waitForLoadState('networkidle');
}

export const field = (page: Page, name: string) => page.locator('#item-' + name.replace(/_/g, '-'));

export const fieldValue = (page: Page, name: string) => page.locator(`input[type="hidden"][data-name="${name}"]`);

export const comboboxOptions = (page: Page, name: string) =>
    page.locator('#item-' + name.replace(/_/g, '-') + '-listbox [role="option"]');

export async function selectComboboxOption(page: Page, name: string, value: string) {
    const input = field(page, name);
    await input.click();
    await input.fill(value);
    await comboboxOptions(page, name).and(page.locator(`[data-value="${value}"]`)).click();

    await expect(fieldValue(page, name)).toHaveValue(value);
    await expect(input).toHaveAttribute('aria-expanded', 'false');
}

export async function fillField(page: Page, name: string, value: string) {
    const input = field(page, name);
    if (await input.getAttribute('role') === 'combobox') {
        await selectComboboxOption(page, name, value);
        return;
    }

    if (await input.evaluate(element => element.tagName === 'SELECT')) {
        await input.selectOption(value);
    } else {
        await input.fill(value);
        await input.dispatchEvent('change');
    }

    await expect(input).toHaveValue(value);
}

export async function clickPreview(page: Page): Promise<Page> {
    const popupPromise = page.waitForEvent('popup');
    await page.getByRole('button', {name: 'Preview Email'}).click();
    const popup = await popupPromise;
    await popup.waitForLoadState();

    return popup;
}

export async function clickSend(page: Page): Promise<Page> {
    const popupPromise = page.waitForEvent('popup');
    await page.getByRole('button', {name: 'Send Email'}).click();
    const popup = await popupPromise;
    await popup.waitForLoadState();

    return popup;
}
