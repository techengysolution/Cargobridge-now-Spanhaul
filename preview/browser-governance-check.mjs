import { chromium } from 'playwright';

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
const page = await context.newPage();
const failures = [];
let checks = 0;
const consoleErrors = [];
page.on('pageerror', error => consoleErrors.push(error.message));
page.on('console', message => { if (message.type() === 'error') consoleErrors.push(message.text()); });

async function check(label, condition) {
    checks++;
    if (await condition) console.log(`  ✓ ${label}`);
    else { console.log(`  ✗ ${label}`); failures.push(label); }
}

async function login(host, email) {
    await page.goto(`http://${host}.localhost:8000/login`, { waitUntil: 'networkidle' });
    await page.getByLabel('Email').fill(email);
    await page.locator('input[name="password"]').fill('ChangeMe!2026');
    await page.getByRole('button', { name: /sign in/i }).click();
    await page.waitForLoadState('networkidle');
    if (page.url().includes('/login')) {
        throw new Error(`Login failed for ${email}: ${(await page.locator('body').innerText()).slice(0, 500)}`);
    }
}

console.log('\nPublic health endpoints');
for (const host of ['track', 'staff', 'control']) {
    const response = await page.goto(`http://${host}.localhost:8000/health`, { waitUntil: 'domcontentloaded' });
    const body = JSON.parse(await page.locator('body').innerText());
    await check(`${host} health is database-aware and privacy-safe`, response.status() === 200 && body.status === 'ok' && body.service === 'spanhaul' && Object.keys(body).length === 2);
}

console.log('\nOwner governance interfaces');
await login('control', 'owner@techengysolutions.com');
await page.goto('http://control.localhost:8000/monitoring', { waitUntil: 'networkidle' });
await check('monitoring page renders configuration and health URLs', (await page.getByText('Operational monitoring').count()) === 1 && (await page.locator('.external-health-list code').count()) === 3);
await check('physical-device workflow is present but not pre-claimed', (await page.getByText('Physical-device acceptance').count()) === 1 && (await page.getByRole('button', { name: /record device test/i }).count()) === 1);
await check('monitoring desktop view has no horizontal overflow', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));

await page.goto('http://control.localhost:8000/integrations/whatsapp', { waitUntil: 'networkidle' });
await check('WhatsApp page exposes launch approvals and all gates', (await page.getByText('Launch approvals & ownership').count()) === 1 && (await page.locator('.template-readiness > div').count()) >= 6);
const activateButton = page.getByRole('button', { name: 'Activate live delivery' });
await check('live WhatsApp activation is locked without genuine evidence', (await activateButton.count()) === 1 && await activateButton.isDisabled());

console.log('\nCustomer finance and mobile presentation');
await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: 'http://track.localhost:8000' });
await page.setViewportSize({ width: 360, height: 800 });
await page.goto('http://track.localhost:8000/login', { waitUntil: 'networkidle' });
await page.getByLabel(/Phone number, or your ID/).fill('+233 20 1000000');
await page.getByRole('button', { name: /Continue securely/ }).click();
await page.waitForLoadState('networkidle');
await page.getByLabel(/Your PIN/).fill('123456');
await Promise.all([
    page.waitForURL(/\/dashboard$/),
    page.getByRole('button', { name: /Open my shipments/ }).click(),
]);
await page.waitForLoadState('networkidle');
await check('customer is greeted by the full name they registered with', (await page.getByRole('heading', { name: 'Hello, Adjoa Mensah' }).count()) === 1);
const visibleWarehouseBlock = await page.locator('.customer-address-block').innerText();
await page.getByRole('button', { name: 'Copy full address' }).click();
const clipboardWarehouseBlock = await page.evaluate(() => navigator.clipboard.readText());
await check('customer sees a complete personalized mark, contact and address block',
    /^Mark: TCL\(ADJOA-ACCRA-001\)\nContact: \+86/.test(visibleWarehouseBlock)
    && visibleWarehouseBlock.endsWith('TCL(ADJOA-ACCRA-001)') && !visibleWarehouseBlock.includes('FIRST NAME AND LOCATION'));
await check('customer copy action copies exactly the block displayed', clipboardWarehouseBlock === visibleWarehouseBlock);
await check('customer sees confirmed charge, paid and outstanding amounts', (await page.getByText('BROWSER-FINANCE').count()) === 1 && (await page.getByText('1,000.00').count()) >= 1 && (await page.getByText('350.00').count()) >= 1 && (await page.getByText('650.00').count()) >= 1);
await check('customer finance does not expose rates or staff notes', (await page.getByText(/Rate per CBM/i).count()) === 0 && (await page.getByText(/Private receipt/i).count()) === 0);
const customerLogoLocator = page.locator('.customer-header .logo, .customer-header svg').first();
const customerLogo = await customerLogoLocator.count() ? await customerLogoLocator.boundingBox() : null;
await check('customer logo fits the mobile viewport', customerLogo && customerLogo.x >= 0 && customerLogo.x + customerLogo.width <= 360);
await check('customer mobile view has no horizontal overflow', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));

console.log('\nStaff referral, billing and role visibility');
await context.clearCookies();
await page.setViewportSize({ width: 1280, height: 900 });
await login('staff', 'admin@techengysolutions.com');
await page.goto('http://staff.localhost:8000/company-settings', { waitUntil: 'networkidle' });
const inviteValue = await page.getByLabel('Importer invite link').inputValue();
await check('staff referral link points to the customer tracking host', inviteValue.startsWith('http://track.localhost:8000/join/'));
await check('company has structured receiver-prefix, China-contact and physical-address fields',
    (await page.getByLabel('Warehouse receiver prefix').inputValue()) === 'TCL'
    && (await page.getByLabel('China warehouse contact number').inputValue()).startsWith('+86')
    && (await page.getByLabel('Physical China warehouse address').count()) === 1);
const whatsappShareHref = await page.getByRole('link', { name: /Share on WhatsApp/ }).getAttribute('href');
await check('public importer invite has a direct WhatsApp share action containing the tracking-host URL',
    whatsappShareHref.startsWith('https://wa.me/') && decodeURIComponent(whatsappShareHref).includes(inviteValue));
await check('company sees honest WhatsApp and importer-payment rollout notices', (await page.getByText(/Automatic WhatsApp updates are coming soon/).count()) >= 1 && (await page.getByText(/send confirmed bills and receive importer payments directly/).count()) >= 1);
await check('Paystack onboarding remains locked while the platform integration is disabled', (await page.getByText('Paystack onboarding is coming soon').count()) === 1 && (await page.getByRole('button', { name: /Verify and connect settlement/ }).count()) === 0);
await page.setViewportSize({ width: 360, height: 800 });
await check('company settings fit a physical-phone-sized viewport', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));

await page.setViewportSize({ width: 1280, height: 900 });
await page.goto('http://staff.localhost:8000/consolidations', { waitUntil: 'networkidle' });
let financeRow = page.getByRole('row').filter({ hasText: 'BROWSER-FINANCE' });
await check('company administrator sees shared paid and outstanding totals', (await financeRow.getByText(/GHS\s*350\.00/).count()) >= 1 && (await financeRow.getByText(/GHS\s*650\.00/).count()) >= 1);
await Promise.all([
    page.waitForURL(/\/consolidations\/\d+$/),
    financeRow.click(),
]);
await page.waitForLoadState('networkidle');
await check('company administrator can send bills and correct verified settlements', (await page.getByRole('button', { name: /Send bill to importer/ }).count()) === 1 && (await page.getByRole('button', { name: /Save verified settlement/ }).count()) === 1);

await context.clearCookies();
await login('staff', 'browser-china@example.com');
await page.goto('http://staff.localhost:8000/consolidations', { waitUntil: 'networkidle' });
financeRow = page.getByRole('row').filter({ hasText: 'BROWSER-FINANCE' });
await check('China operations sees the same payment totals', (await financeRow.getByText(/GHS\s*350\.00/).count()) >= 1 && (await financeRow.getByText(/GHS\s*650\.00/).count()) >= 1);
await Promise.all([
    page.waitForURL(/\/consolidations\/\d+$/),
    financeRow.click(),
]);
await page.waitForLoadState('networkidle');
await check('China operations has read-only finance access', (await page.getByText(/Read-only for this role/).count()) === 1 && (await page.getByRole('button', { name: /Send bill to importer/ }).count()) === 0);

await context.clearCookies();
await login('staff', 'browser-ghana@example.com');
await page.goto('http://staff.localhost:8000/consolidations', { waitUntil: 'networkidle' });
financeRow = page.getByRole('row').filter({ hasText: 'BROWSER-FINANCE' });
await check('Ghana operations sees the same payment totals', (await financeRow.getByText(/GHS\s*350\.00/).count()) >= 1 && (await financeRow.getByText(/GHS\s*650\.00/).count()) >= 1);
await Promise.all([
    page.waitForURL(/\/consolidations\/\d+$/),
    financeRow.click(),
]);
await page.waitForLoadState('networkidle');
await check('Ghana operations can send the bill and payment reminder', (await page.getByRole('button', { name: /Send bill to importer/ }).count()) === 1 && (await page.getByRole('button', { name: /Send payment reminder/ }).count()) === 1);

console.log('\nStaff shipment correction audit');
await context.clearCookies();
await login('staff', 'admin@techengysolutions.com');
await page.goto('http://staff.localhost:8000/shipments', { waitUntil: 'networkidle' });
const correctionRow = page.getByRole('row').filter({ hasText: 'BROWSER-CORRECTION' });
await correctionRow.getByRole('button', { name: /Actions for BROWSER-CORRECTION/ }).click();
await page.getByRole('button', { name: /View audit trail/ }).click();
await check('shipment audit displays old/new state, reason and correction badge', (await page.getByText(/in transit → loaded/i).count()) === 1 && (await page.getByText(/wrong flight manifest/i).count()) === 1 && (await page.getByText('Correction', { exact: true }).count()) === 1);
await check('shipment audit identifies the operator', (await page.getByText(/Admin User|Company Admin|admin/i).count()) >= 1);

await page.setViewportSize({ width: 360, height: 800 });
await page.goto(inviteValue, { waitUntil: 'networkidle' });
await check('public invite requires name, WhatsApp number, city/location and personal PIN',
    (await page.getByLabel('Full name').getAttribute('required')) !== null
    && (await page.getByLabel('Phone / WhatsApp number').getAttribute('required')) !== null
    && (await page.getByLabel('City / location').getAttribute('required')) !== null
    && (await page.getByLabel('Choose your PIN (4–8 digits)').getAttribute('required')) !== null);
await check('public invite form fits a physical-phone-sized viewport', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
await page.goto('http://track.localhost:8000/', { waitUntil: 'networkidle' });
const trackingLogo = await page.locator('header svg, .tracking-header svg, .brand svg').first().boundingBox();
await check('public tracking logo fits at 360px', trackingLogo && trackingLogo.x >= 0 && trackingLogo.x + trackingLogo.width <= 360);
await check('tracking mobile view has no horizontal overflow', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
await check('browser console has no application errors', consoleErrors.length === 0);

await browser.close();
console.log(`\n${checks - failures.length}/${checks} browser checks passed.`);
if (failures.length) {
    console.error(`Failures: ${failures.join('; ')}`);
    if (consoleErrors.length) console.error(`Console: ${consoleErrors.join(' | ')}`);
    process.exit(1);
}
