import {
    test,
    expect,
    configureStore,
    configureCompareProduct,
    createCustomer,
    loginCustomer,
    logoutCustomer,
    expectLoggedIn,
    expectLoggedOut,
    changePassword,
    addProductToCompareList,
    getCompareListContent,
    loginAsAdmin,
    getAdminLastLoggedIn,
    getOnlineCustomerEmails,
    newContext,
    COMPARE_PRODUCT,
    CUSTOMER_PASSWORD,
    NEW_CUSTOMER_PASSWORD,
} from './disable-log';

/**
 * Scenarios shared by the Luma and Hyva spec files
 */
export function defineDisableLogTests(theme: string) {
    test('does not log the last login of a customer', async function ({page, browser}) {
        await configureStore(page, theme);
        const customer = await createCustomer(browser, theme);

        await loginCustomer(page, customer.email);
        await logoutCustomer(page);

        await loginAsAdmin(page, theme);
        expect(await getAdminLastLoggedIn(page, customer.id)).toContain('Never');
    });

    test('logs the last login of a customer when the customer log is kept', async function ({page, browser}) {
        await configureStore(page, theme, true);
        const customer = await createCustomer(browser, theme);

        await loginCustomer(page, customer.email);
        await logoutCustomer(page);

        await loginAsAdmin(page, theme);
        expect(await getAdminLastLoggedIn(page, customer.id)).not.toContain('Never');
    });

    test('removes Now Online from the admin menu and does not list logged in customers', async function ({page, browser}) {
        await configureStore(page, theme);
        const customer = await createCustomer(browser, theme);

        const customerContext = await newContext(browser);
        try {
            await loginCustomer(await customerContext.newPage(), customer.email);
        } finally {
            await customerContext.close();
        }

        await loginAsAdmin(page, theme);
        const navigation = page.locator('#nav');
        await expect(navigation.locator('a[href*="/customer/index/"]').first()).toBeAttached();
        await expect(navigation.locator('a[href*="/customer/online/"]')).toHaveCount(0);

        expect(await getOnlineCustomerEmails(page)).not.toContain(customer.email);
    });

    test('keeps the compare list of a guest per session and moves it to the customer on login', async function ({page, browser}) {
        await configureStore(page, theme);
        await configureCompareProduct(page, theme);
        const customer = await createCustomer(browser, theme);

        await addProductToCompareList(page);
        await expect(await getCompareListContent(page)).toContainText(COMPARE_PRODUCT.name);

        const otherGuestContext = await newContext(browser);
        try {
            const otherGuest = await otherGuestContext.newPage();
            const otherCompareList = await getCompareListContent(otherGuest);
            await expect(otherCompareList).toContainText('You have no items to compare.');
            await expect(otherCompareList).not.toContainText(COMPARE_PRODUCT.name);
        } finally {
            await otherGuestContext.close();
        }

        await loginCustomer(page, customer.email);
        await expect(await getCompareListContent(page)).toContainText(COMPARE_PRODUCT.name);

        const customerContext = await newContext(browser);
        try {
            const customerPage = await customerContext.newPage();
            await loginCustomer(customerPage, customer.email);
            await expect(await getCompareListContent(customerPage)).toContainText(COMPARE_PRODUCT.name);
        } finally {
            await customerContext.close();
        }
    });

    test('logs out other sessions of a customer after a password change', async function ({page, browser}) {
        await configureStore(page, theme);
        const customer = await createCustomer(browser, theme);

        const otherContext = await newContext(browser);
        try {
            const otherPage = await otherContext.newPage();
            await loginCustomer(otherPage, customer.email);
            const otherLoginTime = Date.now();

            await loginCustomer(page, customer.email);

            // The core compares timestamps in seconds, so the password change must happen in a later second
            await expect.poll(() => Date.now(), {intervals: [250]}).toBeGreaterThan(otherLoginTime + 1100);
            await changePassword(page, CUSTOMER_PASSWORD, NEW_CUSTOMER_PASSWORD);

            await expectLoggedOut(otherPage);

            await loginCustomer(page, customer.email, NEW_CUSTOMER_PASSWORD);
            await expectLoggedIn(page, customer.email);
        } finally {
            await otherContext.close();
        }
    });
}
