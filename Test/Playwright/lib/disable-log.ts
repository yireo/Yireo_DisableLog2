import {test, expect, Browser, BrowserContext, Locator, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const CUSTOMER_PASSWORD = 'P@ssw0rd1234x';
export const NEW_CUSTOMER_PASSWORD = 'N3wP@ssw0rd1234x';

export const COMPARE_PRODUCT = {
    sku: 'disablelog2-compare-product',
    name: 'DisableLog2 Compare Product',
    url_key: 'disablelog2-compare-product',
};

export type Customer = {id: number, email: string};

export type AdminUser = {username: string, password: string, email: string, firstname: string, lastname: string};

const env = (name: string): string => (process.env[name] ?? '').trim();

export const adminPath = (): string => env('ADMIN_PATH').replace(/^\/+|\/+$/g, '') || 'admin';

const uniqueEmail = (): string => `disablelog2-${Date.now()}-${Math.floor(Math.random() * 10000)}@example.com`;

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint resets the theme to Magento/luma whenever `theme` is missing, so the theme is passed with every call
 */
export async function configure(context: BrowserContext, theme: string, payload: Record<string, any> = {}): Promise<any> {
    const response = await context.request.post('/loki_functional_tests/index/configure?token=' + env('TEST_TOKEN'), {
        form: {config: JSON.stringify({...payload, theme})},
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

    return data.result ?? {};
}

export async function configureStore(page: Page, theme: string, keepCustomerLog: boolean = false) {
    await configure(page.context(), theme, {
        config: {
            'customer/disable_log2/keep_customer_log': keepCustomerLog ? 1 : 0,
            'customer/captcha/enable': 0,
            'customer/startup/redirect_dashboard': 1,
            'system/smtp/disable': 1,
        },
    });
}

export async function newContext(browser: Browser): Promise<BrowserContext> {
    return browser.newContext({baseURL: env('TEST_URL'), ignoreHTTPSErrors: true});
}

/**
 * Create a customer with a password, using a throwaway browser context, because the configure endpoint only returns
 * the customer ID when it logs the customer in
 */
export async function createCustomer(browser: Browser, theme: string): Promise<Customer> {
    const email = uniqueEmail();
    const context = await newContext(browser);
    try {
        const result = await configure(context, theme, {
            customer: {email, password: CUSTOMER_PASSWORD, firstname: 'Disable', lastname: 'Log', login: true},
        });
        const id = Number(result.customer?.entity_id ?? 0);
        expect(id, 'Customer ID').toBeGreaterThan(0);

        return {id, email};
    } finally {
        await context.close();
    }
}

export async function loginCustomer(page: Page, email: string, password: string = CUSTOMER_PASSWORD) {
    await page.goto('/customer/account/login/');
    const form = page.locator('form:has(input[name="login[username]"])').first();
    await form.locator('input[name="login[username]"]').fill(email);
    await form.locator('input[name="login[password]"]').fill(password);
    await form.locator('button[type="submit"]').first().click();

    await page.waitForURL(url => !url.pathname.includes('/customer/account/login'));
    await expectLoggedIn(page, email);
}

export async function logoutCustomer(page: Page) {
    await page.goto('/customer/account/logout/');
    await expectLoggedOut(page);
}

export async function expectLoggedIn(page: Page, email: string) {
    await page.goto('/customer/account/');
    await expect(page, 'Customer is logged in').toHaveURL(/\/customer\/account\/?(index\/?)?$/);
    await expect(page.locator('body')).toContainText(email);
}

/**
 * The request that detects an expired session redirects to the homepage, so the account page is opened twice
 */
export async function expectLoggedOut(page: Page) {
    await page.goto('/customer/account/');
    await page.goto('/customer/account/');
    await expect(page, 'Customer is logged out').toHaveURL(/\/customer\/account\/login\//);
}

/**
 * Change the password via the account information form, which makes the core log out all other sessions of the
 * customer (and the current session as well)
 */
export async function changePassword(page: Page, currentPassword: string, newPassword: string) {
    await page.goto('/customer/account/edit/');
    const form = page.locator('form.form-edit-account');
    await form.locator('input[name="change_password"]').check();
    await form.locator('input[name="current_password"]').fill(currentPassword);
    await form.locator('input[name="password"]').fill(newPassword);
    await form.locator('input[name="password_confirmation"]').fill(newPassword);
    await form.locator('button[type="submit"]').first().click();

    await page.waitForURL(/\/customer\/account\/login\//);
}

export async function addProductToCompareList(page: Page) {
    await page.goto('/' + COMPARE_PRODUCT.url_key + '.html');
    await expect(page.locator('h1')).toContainText(COMPARE_PRODUCT.name);

    const addToCompare = page.getByRole('link', {name: 'Add to Compare'})
        .or(page.getByRole('button', {name: 'Add to Compare'}))
        .first();
    const successMessage = page.getByText(/to the comparison list/).first();

    // Luma only handles the click once its JavaScript is initialized, and adding the same product twice is harmless
    await expect(async () => {
        await addToCompare.click();
        await expect(successMessage).toBeVisible({timeout: 3000});
    }).toPass();
}

export async function getCompareListContent(page: Page): Promise<Locator> {
    await page.goto('/catalog/product_compare/');
    const main = page.locator('#maincontent');
    await expect(main).toBeVisible();

    return main;
}

/**
 * Create the compare product once, and add a new product to the category product index, because the compare list
 * only shows indexed products and the indexers might run "Update by Schedule" without cron
 */
export async function configureCompareProduct(page: Page, theme: string) {
    const result = await configure(page.context(), theme, {product: {...COMPARE_PRODUCT, price: 10}});
    expect(result.product?.errors ?? [], 'Product errors').toEqual([]);
    expect(result.product?.sku).toBe(COMPARE_PRODUCT.sku);
    if (result.product?.created !== true) {
        return;
    }

    const reindex = runMagento(['indexer:reindex', 'catalog_category_product', 'catalog_product_category']);
    expect(reindex.status, reindex.output).toBe(0);
}

/**
 * Run bin/magento: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
export function runMagento(args: string[]): {status: number, output: string} {
    const magentoRoot = process.env.MAGENTO_ROOT || '/tmp/magento';
    const phpContainer = env('PHP_CONTAINER');
    const magentoArgs = ['-d', 'memory_limit=-1', magentoRoot + '/bin/magento', ...args, '--no-ansi'];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot, phpContainer, 'php', ...magentoArgs], {encoding: 'utf8'})
        : spawnSync('php', magentoArgs, {encoding: 'utf8', cwd: magentoRoot});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, output: (result.stdout ?? '') + (result.stderr ?? '')};
}

function getAdminUser(theme: string): AdminUser {
    const slug = theme.replace(/[^a-z0-9]+/gi, '_').toLowerCase();
    return {
        username: `disablelog2_${slug}`,
        password: env('DISABLE_LOG2_ADMIN_PASSWORD') || 'P@ssw0rd1234x',
        email: `disablelog2_${slug}@example.com`,
        firstname: 'DisableLog2',
        lastname: slug,
    };
}

/**
 * Log in to the Admin Panel with a dedicated admin user that has access to all resources
 */
export async function loginAsAdmin(page: Page, theme: string) {
    const adminUser = getAdminUser(theme);
    const result = await configure(page.context(), theme, {
        config: {'admin/security/use_form_key': 0},
        adminUser: {...adminUser, resources: ['Magento_Backend::all']},
    });
    expect(result.adminUser?.[0]?.errors ?? [], 'Configure admin user errors').toEqual([]);

    await page.goto('/' + adminPath() + '/');
    const usernameField = page.locator('#username');
    if (await usernameField.count() > 0) {
        await usernameField.fill(adminUser.username);
        await page.locator('#login').fill(adminUser.password);
        await page.locator('.action-login').click();
        await expect(page.locator('#login'), 'Admin login failed').toHaveCount(0);
    }

    await expect(page.locator('#nav')).toBeVisible();
}

/**
 * Return the text of the "Last Logged In" row on the Customer View tab of the customer edit page
 */
export async function getAdminLastLoggedIn(page: Page, customerId: number): Promise<string> {
    await page.goto(`/${adminPath()}/customer/index/edit/id/${customerId}/`);
    const row = page.locator('.customer-information tr').filter({hasText: 'Last Logged In:'}).first();
    await expect(row).toBeVisible();

    return (await row.locator('td').innerText()).trim();
}

/**
 * Return the emails of the "Now Online" grid, via the JSON data of its UI component
 */
export async function getOnlineCustomerEmails(page: Page): Promise<string[]> {
    const response = await page.request.get(`/${adminPath()}/mui/index/render/?namespace=customer_online_grid`, {
        headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
    });
    expect(response.status(), 'Now Online grid response').toBe(200);

    const data = await response.json();
    expect(Array.isArray(data.items), 'Now Online grid items').toBe(true);

    return data.items.map((item: any) => String(item.email ?? ''));
}
