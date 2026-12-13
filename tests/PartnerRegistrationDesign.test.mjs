import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';

// Run with Node 22+ and Chrome: node --test tests/PartnerRegistrationDesign.test.mjs
// SIWRIDE_URL and CHROME_BIN may point to another local app or Chrome binary.
test('partner pages validate input, restore safe drafts, and keep reached steps accessible', async () => {
    const profile = await mkdtemp(join(tmpdir(), 'siwride-design-'));
    const chrome = spawn(
        process.env.CHROME_BIN || '/opt/google/chrome/chrome',
        [
            '--headless',
            '--no-sandbox',
            '--disable-gpu',
            '--remote-debugging-port=0',
            `--user-data-dir=${profile}`,
            'about:blank',
        ],
        { stdio: ['ignore', 'ignore', 'pipe'] },
    );
    let socket;

    try {
        const endpoint = await new Promise((resolve, reject) => {
            let output = '';
            const timeout = setTimeout(
                () => reject(new Error('Chrome startup timeout')),
                15000,
            );
            chrome.on('error', reject);
            chrome.stderr.on('data', (chunk) => {
                output += chunk;
                const match = output.match(
                    /DevTools listening on (ws:\/\/[^\s]+)/,
                );

                if (match) {
                    clearTimeout(timeout);
                    resolve(match[1]);
                }
            });
        });
        const targets = await fetch(
            `${endpoint.replace('ws:', 'http:').split('/devtools/')[0]}/json/list`,
        ).then((r) => r.json());
        socket = new WebSocket(
            targets.find((target) => target.type === 'page')
                .webSocketDebuggerUrl,
        );
        await new Promise((resolve) =>
            socket.addEventListener('open', resolve, { once: true }),
        );
        let sequence = 0;
        const pending = new Map();
        const errors = [];
        socket.addEventListener('message', (event) => {
            const message = JSON.parse(event.data);

            if (message.method === 'Runtime.exceptionThrown') {
                errors.push(message.params.exceptionDetails.text);
            }

            const request = pending.get(message.id);

            if (request) {
                pending.delete(message.id);

                if (message.error) {
                    request.reject(new Error(JSON.stringify(message.error)));
                } else {
                    request.resolve(message.result);
                }
            }
        });
        const send = (method, params = {}) =>
            new Promise((resolve, reject) => {
                const id = ++sequence;
                pending.set(id, { resolve, reject });
                socket.send(JSON.stringify({ id, method, params }));
            });
        const evaluate = async (expression) => {
            const result = await send('Runtime.evaluate', {
                expression,
                returnByValue: true,
                awaitPromise: true,
            });
            assert.ok(
                !result.exceptionDetails,
                JSON.stringify(result.exceptionDetails),
            );

            return result.result.value;
        };
        const waitFor = async (expression) => {
            for (let attempt = 0; attempt < 100; attempt++) {
                if (await evaluate(`Boolean(${expression})`)) {
                    return;
                }

                await new Promise((resolve) => setTimeout(resolve, 100));
            }

            throw new Error(`Timed out: ${expression}`);
        };
        const base = process.env.SIWRIDE_URL || 'http://127.0.0.1:8000';
        const viewport = (width, height) =>
            send('Emulation.setDeviceMetricsOverride', {
                width,
                height,
                deviceScaleFactor: 1,
                mobile: false,
            });
        const screenshot = async (name) => {
            if (!process.env.SIWRIDE_SCREENSHOTS) {
                return;
            }

            const { data } = await send('Page.captureScreenshot', {
                format: 'png',
            });
            await writeFile(
                join(process.env.SIWRIDE_SCREENSHOTS, `${name}.png`),
                Buffer.from(data, 'base64'),
            );
        };
        await send('Runtime.enable');
        await send('Page.enable');
        await send('Emulation.setFocusEmulationEnabled', { enabled: true });
        await viewport(1366, 768);
        await send('Page.navigate', { url: `${base}/become-partner` });
        await waitFor(
            "document.querySelector('.partner-button') && document.querySelector('.hero-image')?.complete",
        );
        assert.equal(
            await evaluate(
                "new URL(document.querySelector('.partner-button').href).pathname",
            ),
            '/agent/register',
        );
        assert.ok(
            await evaluate(
                "document.querySelector('.hero-image').naturalWidth > 0",
            ),
        );
        assert.deepEqual(
            await evaluate(
                "[...document.querySelectorAll('.partner-button')].map(link => ({text:link.textContent.trim(),path:new URL(link.href).pathname}))",
            ),
            Array(2).fill({
                text: 'Register your agency',
                path: '/agent/register',
            }),
        );
        assert.deepEqual(
            await evaluate(
                "[...document.querySelectorAll('.account-login a')].map(link => ({text:link.textContent.trim(),path:new URL(link.href).pathname}))",
            ),
            Array(2).fill({
                text: 'Sign in to the portal',
                path: '/agent/login',
            }),
        );
        assert.equal(
            await evaluate(
                'document.querySelector(\'.hero-copy .process-link, a[href="#proses-kemitraan"]\')',
            ),
            null,
        );
        await screenshot('partner-landing');
        const sectionColors = await evaluate(
            `['.partner-benefits','.partner-process','.partner-faq','.partner-closing'].map(selector => getComputedStyle(document.querySelector(selector)).backgroundColor)`,
        );
        assert.notEqual(sectionColors[0], sectionColors[1]);
        assert.notEqual(sectionColors[1], sectionColors[2]);
        assert.notEqual(sectionColors[2], sectionColors[3]);
        assert.equal(
            await evaluate(
                "document.querySelectorAll('.document-panel li').length",
            ),
            3,
        );
        await evaluate(
            "window.scrollTo({top:document.querySelector('.partner-benefits').offsetTop - 72,behavior:'instant'})",
        );
        await screenshot('partner-benefits');
        await evaluate(
            "window.scrollTo({top:document.querySelector('.partner-process').offsetTop - 72,behavior:'instant'})",
        );
        await screenshot('partner-process');
        await evaluate(
            "window.scrollTo({top:document.querySelector('.partner-faq').offsetTop - 72,behavior:'instant'})",
        );
        await screenshot('partner-faq');
        await evaluate(
            "window.scrollTo({top:document.querySelector('.partner-closing').offsetTop - 72,behavior:'instant'})",
        );
        await screenshot('partner-closing');

        await evaluate("document.querySelector('summary').click()");
        assert.ok(await evaluate("document.querySelector('details').open"));

        for (const width of [1366, 768, 390, 320]) {
            await viewport(width, 800);
            assert.ok(
                await evaluate(
                    'document.documentElement.scrollWidth <= innerWidth',
                ),
                `Landing overflow at ${width}px`,
            );
        }

        await viewport(1280, 720);
        const fill = (values) =>
            evaluate(
                `(() => { for (const [id,value] of Object.entries(${JSON.stringify(values)})) { const input = document.getElementById(id); input.value = value; input.dispatchEvent(new Event('input', {bubbles:true})); } })()`,
            );
        await send('Page.navigate', { url: `${base}/agent/register` });
        await waitFor("document.querySelector('#password_confirmation')");
        const switchLanguage = async (language) => {
            await evaluate(
                `document.querySelector('button[data-language="${language}"]').click()`,
            );
            await waitFor(`document.querySelector('[lang="${language}"]')`);
            assert.equal(
                await evaluate(
                    `document.querySelector('button[data-language="${language}"]').getAttribute('aria-pressed')`,
                ),
                'true',
            );
            assert.equal(
                await evaluate(
                    `document.querySelector('select[aria-label="Language"]') === null`,
                ),
                true,
            );
            assert.equal(
                await evaluate(
                    `(() => { const toggle = document.querySelector('.language-switcher'); const sidebar = toggle.closest('aside'); return !sidebar.querySelector('nav') || Boolean(sidebar.querySelector('nav').compareDocumentPosition(toggle) & Node.DOCUMENT_POSITION_FOLLOWING); })()`,
                ),
                true,
            );
        };
        assert.equal(
            await evaluate(
                "document.querySelector('#account-title').textContent",
            ),
            'Create an agent account',
        );
        assert.equal(
            await evaluate(
                `(() => { const previous = document.activeElement; const button = document.querySelector('button[data-language="en"]'); button.focus(); const focused = document.activeElement === button; previous?.focus(); return focused; })()`,
            ),
            true,
        );
        await fill({ name: 'Preserved owner', email: 'preserved@example.com' });
        await switchLanguage('id');
        assert.equal(
            await evaluate("document.querySelector('#name').value"),
            'Preserved owner',
        );
        assert.equal(
            await evaluate("document.querySelector('#email').value"),
            'preserved@example.com',
        );
        await fill({ name: 'Pemilik Travel', email: '' });
        await switchLanguage('en');
        assert.ok(
            await evaluate(
                "document.querySelector('#email-feedback').textContent.includes('This field is required.')",
            ),
        );
        await switchLanguage('id');
        assert.ok(
            await evaluate(
                "document.querySelector('#email-feedback').textContent.includes('Kolom ini wajib diisi.')",
            ),
        );
        assert.ok(
            await evaluate(
                "[...document.querySelectorAll('a')].some(link => new URL(link.href).pathname === '/agent/login' && link.textContent.trim() === 'Masuk ke portal')",
            ),
        );
        assert.equal(
            await evaluate(
                "document.querySelector('.aside-copy h2').textContent.trim()",
            ),
            'Kemitraan Agen Travel',
        );
        assert.equal(
            await evaluate(
                "document.querySelector('.aside-copy .eyebrow').textContent.trim()",
            ),
            'PORTAL AGEN SIWRIDE',
        );
        assert.equal(
            await evaluate(
                "document.querySelector('.account-form .eyebrow, .account-form .intro')",
            ),
            null,
        );
        assert.equal(await evaluate('document.activeElement.id'), 'name');
        await waitFor(
            "getComputedStyle(document.querySelector('#name')).borderColor === 'rgb(49, 94, 100)'",
        );
        const focusedBorder = await evaluate(
            "getComputedStyle(document.querySelector('#name')).borderColor",
        );
        await evaluate("document.querySelector('#email').focus()");
        await waitFor(
            `getComputedStyle(document.querySelector('#name')).borderColor !== ${JSON.stringify(focusedBorder)}`,
        );
        await screenshot('partner-account');
        assert.ok(
            await evaluate(
                "[...document.querySelectorAll('input')].every(input => input.maxLength > 0)",
            ),
        );
        await fill({ email: 'invalid-email' });
        assert.equal(
            await evaluate(
                "document.querySelector('#email').getAttribute('aria-invalid')",
            ),
            'true',
        );
        await fill({ email: 'travel@example.com' });
        assert.equal(
            await evaluate(
                "document.querySelector('#email').getAttribute('aria-invalid')",
            ),
            'false',
        );
        await fill({ password: 'short', password_confirmation: 'different' });
        assert.ok(
            await evaluate(
                "document.querySelector('#password').getAttribute('aria-invalid') === 'true' && document.querySelector('#password_confirmation').getAttribute('aria-invalid') === 'true'",
            ),
        );

        for (const field of ['password', 'password_confirmation']) {
            await evaluate(
                `document.querySelector('#${field}').parentElement.querySelector('.toggle').click()`,
            );
            assert.equal(
                await evaluate(`document.getElementById('${field}').type`),
                'text',
            );
            await evaluate(
                `document.querySelector('#${field}').parentElement.querySelector('.toggle').click()`,
            );
            assert.equal(
                await evaluate(`document.getElementById('${field}').type`),
                'password',
            );
        }

        const template = await evaluate(
            "fetch('/agent/register').then(response => response.text())",
        );
        const scriptPattern =
            /(<script[^>]*data-page[^>]*>)([\s\S]*?)(<\/script>)/;
        const nativePage = JSON.parse(template.match(scriptPattern)[2]);
        let fixtureAccountId = 1001;
        const account = () => ({
            id: fixtureAccountId,
            name: 'Pemilik Travel',
            email: 'travel@example.com',
        });
        const applicationPage = () => ({
            ...nativePage,
            component: 'Public/PartnerRegister',
            url: '/become-partner/register',
            props: { ...nativePage.props, errors: {}, account: account() },
        });
        let portalState = 'pending';
        const portalPage = (url) => ({
            ...nativePage,
            component: 'Public/PartnerPortal',
            url,
            props: {
                ...nativePage.props,
                errors: {},
                account: account(),
                application:
                    portalState === 'empty'
                        ? null
                        : {
                              id: 17,
                              name: 'Nusantara Travel',
                              contact_name: 'Pemilik Travel',
                              email: 'travel@example.com',
                              phone: '6281234567890',
                              business_address: 'Jalan Merdeka 10',
                              operating_city: 'Denpasar',
                              status: portalState,
                              created_at: '2026-12-13T07:00:00.000Z',
                              approved_at:
                                  portalState === 'active'
                                      ? '2026-12-13T08:00:00.000Z'
                                      : null,
                              rejection_reason:
                                  portalState === 'rejected'
                                      ? 'NIB tidak sesuai'
                                      : null,
                          },
                canUseFeatures: portalState === 'active',
                feature: url.includes('/features/') ? 'orders' : null,
                section:
                    url === '/agent/application' ? 'application' : 'overview',
            },
        });
        // Authenticated UI fixtures avoid writes to the development database.
        // Real authentication/authorization/submission run in isolated Pest tests.
        socket.addEventListener('message', async (event) => {
            const message = JSON.parse(event.data);

            if (
                message.method !== 'Fetch.requestPaused' ||
                message.params.request.method !== 'GET'
            ) {
                return;
            }

            const request = message.params.request;
            const url = new URL(request.url);
            const fixture =
                url.pathname === '/become-partner/register'
                    ? applicationPage()
                    : portalPage(url.pathname);
            const html = template.replace(
                scriptPattern,
                (_, open, body, close) =>
                    open +
                    JSON.stringify(fixture).replaceAll('<', '\\u003c') +
                    close,
            );
            await send('Fetch.fulfillRequest', {
                requestId: message.params.requestId,
                responseCode: 200,
                responseHeaders: [{ name: 'Content-Type', value: 'text/html' }],
                body: Buffer.from(html).toString('base64'),
            });
        });
        await send('Fetch.enable', {
            patterns: [
                {
                    urlPattern: '*/become-partner/register',
                    requestStage: 'Request',
                },
                { urlPattern: '*/become-partner', requestStage: 'Request' },
                {
                    urlPattern: '*/agent*',
                    resourceType: 'Document',
                    requestStage: 'Request',
                },
            ],
        });

        await send('Page.navigate', { url: `${base}/become-partner/register` });
        await waitFor(
            "document.querySelector('#name') && document.querySelector('.step-list button')",
        );
        assert.equal(
            await evaluate(
                "document.querySelectorAll('header, footer').length",
            ),
            0,
        );
        assert.equal(
            await evaluate(
                "document.querySelectorAll('.step-list button').length",
            ),
            5,
        );
        const next = async (heading) => {
            await evaluate(
                "document.querySelector('button[type=submit]').click()",
            );
            await waitFor(
                `document.querySelector('h1')?.textContent.trim() === ${JSON.stringify(heading)}`,
            );
            const english = {
                'Profil usaha': 'Business profile',
                'Penanggung jawab': 'Responsible person',
                'Legalitas usaha': 'Business registration',
                Dokumen: 'Documents',
                'Periksa pengajuan': 'Review application',
            };
            await switchLanguage('en');
            await waitFor(
                `document.querySelector('h1')?.textContent.trim() === ${JSON.stringify(english[heading])}`,
            );
            assert.ok(
                await evaluate(
                    'document.documentElement.scrollHeight <= innerHeight + 1',
                ),
                `English ${heading} needs desktop scrolling`,
            );
            await screenshot(
                `partner-step-${Object.keys(english).indexOf(heading)}-en`,
            );

            for (const width of [390, 320]) {
                await viewport(width, 844);
                assert.ok(
                    await evaluate(
                        'document.documentElement.scrollWidth <= innerWidth',
                    ),
                    `English ${heading} overflow at ${width}px`,
                );
            }

            await viewport(1280, 720);

            await switchLanguage('id');
        };
        const assertLayout = async (name) => {
            const activeInput = await evaluate(
                "document.querySelector('fieldset:not([hidden]) input:not([readonly])')?.id",
            );

            if (activeInput) {
                await evaluate(
                    `document.getElementById(${JSON.stringify(activeInput)}).focus({preventScroll:true})`,
                );
                assert.ok(
                    await evaluate(
                        `getComputedStyle(document.getElementById(${JSON.stringify(activeInput)})).boxShadow !== 'none'`,
                    ),
                );
            }

            assert.ok(
                await evaluate(
                    'document.documentElement.scrollWidth <= innerWidth',
                ),
                `${name} horizontal overflow`,
            );
            assert.ok(
                await evaluate(
                    'document.documentElement.scrollHeight <= innerHeight + 1',
                ),
                `${name} needs desktop scrolling: ${await evaluate('document.documentElement.scrollHeight')}`,
            );
            assert.ok(
                await evaluate(
                    "document.querySelector('button[type=submit]').getBoundingClientRect().bottom <= innerHeight",
                ),
                `${name} submit clipped`,
            );

            for (const width of [768, 390, 320]) {
                await viewport(width, 844);
                assert.ok(
                    await evaluate(
                        'document.documentElement.scrollWidth <= innerWidth',
                    ),
                    `${name} overflow at ${width}px`,
                );
            }

            await viewport(1280, 720);
        };
        const atStep = async (index, title) => {
            await evaluate(
                `document.querySelectorAll('.step-list button')[${index}].click()`,
            );
            await waitFor(
                `document.querySelector('h1')?.textContent.trim() === ${JSON.stringify(title)}`,
            );
        };
        assert.ok(
            await evaluate(
                "[...document.querySelectorAll('input:not([type=file]),textarea')].every(input => input.maxLength > 0)",
            ),
        );
        await evaluate(
            "HTMLInputElement.prototype.reportValidity = () => { throw new Error('Native tooltip must not be used'); }",
        );
        assert.equal(await evaluate('document.activeElement.id'), 'name');
        await viewport(1920, 1080);
        assert.ok(
            await evaluate(
                "document.querySelector('.registration-shell').getBoundingClientRect().width === document.documentElement.clientWidth",
            ),
        );
        assert.ok(
            await evaluate(
                "getComputedStyle(document.querySelector('.form-card')).boxShadow !== 'none' && getComputedStyle(document.querySelector('.form-card')).backgroundColor === 'rgb(255, 255, 255)' && getComputedStyle(document.querySelector('.registration')).backgroundColor === 'rgb(237, 241, 245)'",
            ),
        );
        await viewport(1280, 720);
        await screenshot('partner-form');
        await assertLayout('Business');
        await evaluate("document.querySelector('button[type=submit]').click()");
        assert.equal(
            await evaluate("document.querySelector('h1').textContent.trim()"),
            'Profil usaha',
        );
        assert.equal(await evaluate('document.activeElement.id'), 'name');
        assert.ok(
            await evaluate(
                "document.querySelector('#name-feedback .field-error').textContent.includes('wajib')",
            ),
        );
        await fill({ name: ' '.repeat(3) });
        assert.ok(
            await evaluate(
                "document.querySelector('#name').getAttribute('aria-invalid') === 'true'",
            ),
        );
        await fill({
            name: 'x'.repeat(300),
            business_address: 'x'.repeat(2100),
            description: 'x'.repeat(2100),
        });
        assert.deepEqual(
            await evaluate(
                "['name','business_address','description'].map(id => document.getElementById(id).value.length)",
            ),
            [255, 2000, 2000],
        );
        await fill({
            name: 'Nusantara Travel',
            operating_city: 'Denpasar',
            business_address: 'Jalan Merdeka 10',
            description: 'Layanan perjalanan dan antar kota.',
        });
        await next('Penanggung jawab');
        assert.equal(
            await evaluate('document.activeElement.id'),
            'contact_name',
        );
        await assertLayout('Contact');
        assert.ok(await evaluate("document.querySelector('#email').readOnly"));
        assert.equal(
            await evaluate("document.querySelector('#email').value"),
            'travel@example.com',
        );
        assert.equal(
            await evaluate("document.querySelector('#password')"),
            null,
        );
        await evaluate("document.querySelector('#phone').focus()");
        await send('Input.insertText', { text: 'letters' });
        assert.equal(
            await evaluate("document.querySelector('#phone').value"),
            '',
        );
        await fill({ phone: '08abc12-345 67890' });
        assert.equal(
            await evaluate("document.querySelector('#phone').value"),
            '081234567890',
        );
        await fill({
            contact_name: 'Pemilik Travel',
            phone: '081234567890',
        });
        await next('Legalitas usaha');
        assert.equal(await evaluate('document.activeElement.id'), 'nib');
        await assertLayout('Legal');

        for (const field of ['nib', 'nik', 'npwp']) {
            await evaluate(`document.getElementById('${field}').focus()`);
            await send('Input.insertText', { text: 'letters' });
            assert.equal(
                await evaluate(`document.getElementById('${field}').value`),
                '',
            );
            await fill({ [field]: '012abc34' });
            assert.equal(
                await evaluate(`document.getElementById('${field}').value`),
                '01234',
            );
            assert.ok(
                await evaluate(
                    `document.querySelector('#${field}-feedback .field-error') !== null`,
                ),
            );
        }

        await fill({
            nib: '1234567890123',
            nik: '1234567890123456',
            npwp: '1234567890123456',
        });
        await next('Dokumen');
        assert.equal(
            await evaluate('document.activeElement.id'),
            'nib_document',
        );
        await assertLayout('Documents');
        await atStep(0, 'Profil usaha');
        await atStep(1, 'Penanggung jawab');
        await atStep(2, 'Legalitas usaha');
        await atStep(3, 'Dokumen');

        for (const field of ['nib_document', 'nik_image', 'npwp_document']) {
            for (const [name, type, size] of [
                ['fake.svg', 'image/svg+xml', 10],
                ['fake.pdf', 'text/plain', 10],
                ['empty.pdf', 'application/pdf', 0],
                ['large.pdf', 'application/pdf', 5 * 1024 * 1024 + 1],
            ]) {
                await evaluate(
                    `(() => { const input=document.getElementById('${field}'); const transfer=new DataTransfer(); transfer.items.add(new File([new Uint8Array(${size})],${JSON.stringify(name)},{type:${JSON.stringify(type)}})); input.files=transfer.files; input.dispatchEvent(new Event('change',{bubbles:true})); })()`,
                );
                assert.ok(
                    await evaluate(
                        `document.querySelector('#${field}-feedback .field-error') !== null`,
                    ),
                    `${field}: ${name}`,
                );
            }
        }

        await evaluate(
            `(() => { for (const id of ['nib_document','nik_image','npwp_document']) { const input=document.getElementById(id); const transfer=new DataTransfer(); const isImage=id==='nik_image'; const content=isImage?Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII='),c=>c.charCodeAt(0)):'%PDF-1.4'; transfer.items.add(new File([content], id+(isImage?'.png':'.pdf'), {type:isImage?'image/png':'application/pdf'})); input.files=transfer.files; input.dispatchEvent(new Event('change',{bubbles:true})); } })()`,
        );
        await waitFor(
            "document.querySelectorAll('.document-card.uploaded').length === 3",
        );
        await screenshot('partner-documents');
        await next('Periksa pengajuan');
        assert.equal(await evaluate('document.activeElement.id'), 'form-title');
        await screenshot('partner-review');
        await assertLayout('Review');
        assert.equal(
            await evaluate("document.querySelectorAll('.review-group').length"),
            3,
        );
        assert.equal(
            await evaluate(
                "document.querySelectorAll('.document-preview').length",
            ),
            3,
        );
        await evaluate(
            "document.querySelectorAll('.document-preview')[0].click()",
        );
        await waitFor(
            "document.querySelector('dialog').open && document.querySelector('dialog iframe')?.src.startsWith('blob:')",
        );
        await evaluate(
            "document.querySelector('.preview-heading button').click()",
        );
        await evaluate(
            "document.querySelectorAll('.document-preview')[1].click()",
        );
        await waitFor(
            "document.querySelector('dialog').open && document.querySelector('.preview-image')?.naturalWidth > 0",
        );
        await screenshot('partner-image-preview');
        await evaluate(
            "document.querySelector('.preview-heading button').click()",
        );
        assert.ok(await evaluate("!document.querySelector('dialog').open"));

        let submissions = 0;
        const page = await evaluate(
            "JSON.parse(document.getElementById('app')?.getAttribute('data-page') || document.querySelector('script[data-page]').textContent)",
        );
        socket.addEventListener('message', async (event) => {
            const message = JSON.parse(event.data);

            if (
                message.method !== 'Fetch.requestPaused' ||
                message.params.request.method !== 'POST'
            ) {
                return;
            }

            submissions++;
            await send('Fetch.fulfillRequest', {
                requestId: message.params.requestId,
                responseCode: 200,
                responseHeaders: [
                    { name: 'Content-Type', value: 'application/json' },
                    { name: 'X-Inertia', value: 'true' },
                ],
                body: Buffer.from(
                    JSON.stringify({
                        ...page,
                        props: {
                            ...page.props,
                            errors: {
                                phone: 'Nomor WhatsApp sudah terdaftar.',
                            },
                        },
                    }),
                ).toString('base64'),
            });
        });
        await fill({ name: '' });
        await next('Profil usaha');
        assert.equal(submissions, 0);
        await fill({ name: 'Nusantara Travel' });
        await atStep(4, 'Periksa pengajuan');
        await next('Penanggung jawab');
        assert.equal(submissions, 1);
        await waitFor(
            "document.querySelector('#phone-feedback .field-error')?.textContent.includes('sudah terdaftar') && document.activeElement.id === 'phone'",
        );
        await fill({ phone: '081234567891' });
        assert.equal(
            await evaluate(
                "document.querySelector('#phone-feedback .field-error')",
            ),
            null,
        );
        await atStep(4, 'Periksa pengajuan');

        for (const width of [768, 390, 320]) {
            await viewport(width, 844);
            assert.ok(
                await evaluate(
                    'document.documentElement.scrollWidth <= innerWidth',
                ),
                `Form overflow at ${width}px`,
            );
        }

        await screenshot('partner-mobile');
        await viewport(1280, 720);
        await evaluate(
            "window.originalSetItem = Storage.prototype.setItem; Storage.prototype.setItem = () => { throw new DOMException('Blocked', 'SecurityError'); }; document.querySelector('.draft-save').click()",
        );
        assert.ok(
            await evaluate(
                "document.querySelector('.draft-status').textContent.includes('gagal')",
            ),
        );
        assert.equal(
            await evaluate("document.querySelector('#name').value"),
            'Nusantara Travel',
        );
        await evaluate('Storage.prototype.setItem = window.originalSetItem');
        await evaluate("document.querySelector('.draft-save').click()");
        await waitFor(
            "document.querySelector('.draft-status')?.textContent.includes('tersimpan')",
        );
        const saved = await evaluate(
            "JSON.parse(localStorage.getItem('siwride.travel-registration.draft.v2.1001'))",
        );
        assert.equal(saved.data.name, 'Nusantara Travel');
        assert.equal(saved.data.email, undefined);
        assert.deepEqual(
            Object.keys(saved.data).sort(),
            [
                'name',
                'operating_city',
                'business_address',
                'description',
                'contact_name',
                'phone',
            ].sort(),
        );
        await assertLayout('Saved draft');
        await switchLanguage('en');
        await assertLayout('Saved draft English');
        await switchLanguage('id');
        await send('Page.reload');
        await waitFor(
            "document.querySelector('.draft-status')?.textContent.includes('dipulihkan')",
        );
        assert.ok(
            await evaluate(
                "['nik','nib','npwp','nik_image','nib_document','npwp_document'].every(id => !document.getElementById(id).value)",
            ),
        );
        await assertLayout('Restored draft');
        await evaluate("document.querySelector('.draft-delete').click()");
        assert.equal(
            await evaluate(
                "localStorage.getItem('siwride.travel-registration.draft.v2.1001')",
            ),
            null,
        );
        assert.equal(
            await evaluate("document.querySelector('#name').value"),
            'Nusantara Travel',
        );
        await evaluate(
            "localStorage.setItem('siwride.travel-registration.draft.v2.1001',JSON.stringify({savedAt:Date.now()-8*86400000,data:{name:'Expired travel'}}))",
        );
        await send('Page.reload');
        await waitFor(
            "document.querySelector('#name')?.value === '' && !localStorage.getItem('siwride.travel-registration.draft.v2.1001')",
        );
        assert.equal(
            await evaluate("document.querySelector('#name').value"),
            '',
        );
        assert.equal(
            await evaluate(
                "localStorage.getItem('siwride.travel-registration.draft.v2.1001')",
            ),
            null,
        );
        await fill({ name: 'Private account draft' });
        await evaluate("document.querySelector('.draft-save').click()");
        await waitFor(
            "document.querySelector('.draft-status')?.textContent.includes('tersimpan')",
        );
        fixtureAccountId = 1002;
        await send('Page.reload');
        await waitFor(
            "document.querySelector('#name')?.value === '' && document.querySelector('#contact_name')?.value === 'Pemilik Travel'",
        );

        for (const state of ['empty', 'pending', 'rejected', 'active']) {
            portalState = state;
            await send('Page.navigate', {
                url: `${base}/agent?state=${state}`,
            });
            await waitFor("document.querySelector('.status-card')");
            await switchLanguage('en');
            assert.equal(
                await evaluate(
                    "document.querySelector('#status-title').textContent.trim()",
                ),
                {
                    empty: 'Not submitted',
                    pending: 'Under review',
                    active: 'Approved',
                    rejected: 'Rejected',
                }[state],
            );
            assert.ok(
                await evaluate(
                    "document.querySelector('nav').textContent.includes('Overview') && document.querySelector('nav').textContent.includes('Application')",
                ),
            );
            await screenshot(`partner-portal-${state}-en`);

            for (const width of [390, 320]) {
                await viewport(width, 844);
                assert.ok(
                    await evaluate(
                        'document.documentElement.scrollWidth <= innerWidth',
                    ),
                    `English portal ${state} overflow at ${width}px`,
                );
            }

            await viewport(1280, 720);
            await switchLanguage('id');

            assert.equal(
                await evaluate(
                    "document.querySelectorAll('nav button.locked:disabled').length",
                ),
                state === 'active' ? 0 : 4,
            );
            assert.equal(
                await evaluate("!!document.querySelector('.primary-action')"),
                state === 'empty',
            );

            if (state === 'rejected') {
                assert.ok(
                    await evaluate(
                        "document.querySelector('.rejection-reason').textContent.includes('NIB tidak sesuai')",
                    ),
                );
            }

            if (state === 'active') {
                assert.equal(
                    await evaluate(
                        "document.querySelectorAll('nav a[href*=features]').length",
                    ),
                    4,
                );
            }

            const expectedStatus = {
                empty: 'Belum diajukan',
                pending: 'Menunggu pemeriksaan',
                rejected: 'Ditolak',
                active: 'Disetujui',
            };
            assert.equal(
                await evaluate(
                    "document.querySelector('#status-title').textContent.trim()",
                ),
                expectedStatus[state],
            );
            assert.ok(
                await evaluate(
                    "document.querySelector('#next-title').textContent.trim().length > 0",
                ),
            );
            assert.ok(
                await evaluate(
                    "[...document.querySelectorAll('.status-card,.next-step,.progress-section,.application-details,.upcoming-grid article')].every(element => getComputedStyle(element).backgroundColor === 'rgb(255, 255, 255)')",
                ),
            );
            assert.ok(
                await evaluate(
                    "[...document.querySelectorAll('.status-card,.next-step,.progress-section,.application-details,.upcoming-grid article')].every(element => getComputedStyle(element).boxShadow !== 'none' && getComputedStyle(element).backgroundColor !== getComputedStyle(document.querySelector('.portal')).backgroundColor)",
                ),
            );
            assert.ok(
                await evaluate(
                    "parseFloat(getComputedStyle(document.querySelector('.status-description')).fontSize) >= 16 && parseFloat(getComputedStyle(document.querySelector('.application-progress li')).fontSize) >= 14 && parseFloat(getComputedStyle(document.querySelector('.section-title h2')).fontSize) >= 20",
                ),
            );
            await viewport(1920, 1080);
            assert.equal(
                await evaluate(
                    "document.querySelector('.portal > aside').getBoundingClientRect().left",
                ),
                0,
            );
            assert.equal(
                await evaluate(
                    "getComputedStyle(document.querySelector('.portal > aside')).marginLeft",
                ),
                '0px',
            );
            assert.ok(
                await evaluate(
                    "Math.abs(document.querySelector('main').getBoundingClientRect().right-document.documentElement.clientWidth) <= 1 && document.querySelector('main').getBoundingClientRect().width > 1600",
                ),
            );
            await viewport(1280, 720);
            assert.equal(
                await evaluate(
                    "document.querySelectorAll('.application-progress li').length",
                ),
                3,
            );

            if (state === 'pending') {
                assert.ok(
                    await evaluate(
                        "document.querySelector('.next-step').textContent.includes('Tidak perlu mengirim ulang')",
                    ),
                );
                assert.ok(
                    await evaluate(
                        "document.querySelector('.application-progress li:last-child').classList.contains('current')",
                    ),
                );
            }

            if (state !== 'empty') {
                assert.equal(
                    await evaluate(
                        "document.querySelector('.application-details').open",
                    ),
                    false,
                );
                await evaluate(
                    "document.querySelector('.application-details summary').focus()",
                );
                await send('Input.dispatchKeyEvent', {
                    type: 'keyDown',
                    text: '\r',
                    key: 'Enter',
                    code: 'Enter',
                    windowsVirtualKeyCode: 13,
                });
                await send('Input.dispatchKeyEvent', {
                    type: 'keyUp',
                    key: 'Enter',
                    code: 'Enter',
                    windowsVirtualKeyCode: 13,
                });
                await waitFor(
                    "document.querySelector('.application-details').open",
                );
                assert.equal(
                    await evaluate(
                        "document.querySelectorAll('.application-details dd').length",
                    ),
                    6,
                );
                await evaluate(
                    "document.querySelector('.application-details summary').click()",
                );
            }

            await evaluate("window.scrollTo({top:0,behavior:'instant'})");
            await screenshot(`partner-portal-${state}`);

            for (const width of [1280, 768, 390, 320]) {
                await viewport(width, 844);
                assert.ok(
                    await evaluate(
                        'document.documentElement.scrollWidth <= innerWidth',
                    ),
                    `Portal ${state} overflow at ${width}px`,
                );
            }

            await screenshot(`partner-portal-${state}-mobile`);
            await viewport(1280, 720);
            assert.equal(
                await evaluate(
                    "document.querySelector('nav a[href$=\"/agent/application\"]').textContent.includes('Pengajuan')",
                ),
                true,
            );
            await send('Page.navigate', { url: `${base}/agent/application` });
            await waitFor(
                "document.querySelector('h1')?.textContent === 'Pengajuan agen'",
            );
            assert.equal(
                await evaluate(
                    "new URL(document.querySelector('nav a[aria-current=page]').href).pathname",
                ),
                '/agent/application',
            );
            assert.equal(
                await evaluate("document.querySelector('.upcoming')"),
                null,
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('#status-title').textContent.trim()",
                ),
                expectedStatus[state],
            );
            assert.equal(
                await evaluate(
                    '!!document.querySelector(\'a.primary-action[href$="/become-partner/register"]\')',
                ),
                state === 'empty',
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('.overview-grid, .application-details, .progress-section')",
                ),
                null,
            );
            assert.equal(
                await evaluate(
                    "document.querySelectorAll('.review-timeline li').length",
                ),
                3,
            );
            assert.equal(
                await evaluate(
                    "document.querySelectorAll('.submitted-profile dd').length",
                ),
                state === 'empty' ? 0 : 6,
            );
            assert.equal(
                await evaluate(
                    "document.querySelectorAll('.preparation li').length",
                ),
                state === 'empty' ? 3 : 0,
            );
            assert.equal(
                await evaluate(
                    "Boolean(document.querySelector('.review-feedback'))",
                ),
                state === 'rejected',
            );
            if (state === 'rejected') {
                assert.ok(
                    await evaluate(
                        "document.querySelector('.review-reason').textContent.includes('NIB tidak sesuai')",
                    ),
                );
                assert.ok(
                    await evaluate(
                        "document.querySelector('.review-feedback a').getAttribute('href')",
                    ),
                );
            }
            if (state === 'pending') {
                assert.ok(
                    await evaluate(
                        "document.querySelector('.review-timeline li:nth-child(2)').classList.contains('current')",
                    ),
                );
                assert.ok(
                    await evaluate(
                        "document.querySelector('.tracker-note').textContent.includes('Tidak perlu mengirim ulang')",
                    ),
                );
            }
            if (state === 'active') {
                assert.equal(
                    await evaluate(
                        "document.querySelectorAll('.review-timeline .complete').length",
                    ),
                    3,
                );
            }
            assert.ok(
                await evaluate(
                    "[...document.querySelectorAll('.application-panel')].every(element => getComputedStyle(element).backgroundColor === 'rgb(255, 255, 255)' && getComputedStyle(element).boxShadow !== 'none')",
                ),
            );
            await switchLanguage('en');
            assert.equal(
                await evaluate(
                    "document.querySelector('#status-title').textContent.trim()",
                ),
                {
                    empty: 'Not submitted',
                    pending: 'Under review',
                    rejected: 'Rejected',
                    active: 'Approved',
                }[state],
            );
            assert.ok(
                await evaluate(
                    "document.querySelector('#tracker-title').textContent.includes('Application progress')",
                ),
            );
            assert.ok(
                await evaluate(
                    "document.querySelector('#submitted-title, #preparation-title').textContent.includes('Submitted information') || document.querySelector('#preparation-title')?.textContent.includes('Get your business details ready.')",
                ),
            );
            await switchLanguage('id');
            if (state !== 'empty') {
                assert.ok(
                    await evaluate(
                        "[...document.querySelectorAll('.submitted-profile dd')].every(element => element.getBoundingClientRect().width >= 180)",
                    ),
                    'Submitted values have readable desktop width',
                );
            }
            assert.ok(
                await evaluate(`(() => {
                const toggle = document.querySelector('.sidebar-language');
                const account = document.querySelector('.sidebar-bottom > span');
                const rect = toggle.getBoundingClientRect();
                const label = toggle.querySelector('.language-switcher > span');
                return rect.top >= 0 && rect.bottom <= innerHeight && rect.bottom <= account.getBoundingClientRect().top && label.textContent === 'Language' && label.getBoundingClientRect().height < 25;
            })()`),
                'Language toggle visible above account within desktop viewport',
            );
            await evaluate(
                "window.scrollTo({top:document.body.scrollHeight,behavior:'instant'})",
            );
            assert.ok(
                await evaluate(
                    "document.querySelector('.sidebar-language').getBoundingClientRect().bottom <= innerHeight && document.querySelector('.sidebar-language').getBoundingClientRect().top >= 0",
                ),
                'Language toggle stays visible while application scrolls',
            );
            await evaluate("window.scrollTo({top:0,behavior:'instant'})");
            await screenshot(`partner-application-${state}`);

            for (const width of [390, 320]) {
                await viewport(width, 844);
                assert.ok(
                    await evaluate(
                        'document.documentElement.scrollWidth <= innerWidth',
                    ),
                    `Application ${state} overflow at ${width}px`,
                );
            }

            await viewport(1280, 720);
        }

        await send('Page.navigate', { url: `${base}/agent/features/orders` });
        await waitFor(
            "document.querySelector('#coming-soon-title')?.textContent.includes('sedang disiapkan')",
        );
        await screenshot('partner-portal-feature');
        await send('Fetch.disable');
        await switchLanguage('en');

        for (const [path, english, indonesian] of [
            [
                '/agent/login',
                'Sign in to the agent portal',
                'Masuk ke portal agen',
            ],
            ['/agent/forgot-password', 'Forgot password?', 'Lupa kata sandi?'],
            [
                '/agent/reset-password',
                'Set a new password',
                'Buat kata sandi baru',
            ],
        ]) {
            await send('Page.navigate', { url: `${base}${path}` });
            await waitFor(
                `document.querySelector('#account-title')?.textContent === ${JSON.stringify(english)}`,
            );
            await switchLanguage('id');
            assert.equal(
                await evaluate(
                    "document.querySelector('#account-title').textContent",
                ),
                indonesian,
            );
            await switchLanguage('en');

            for (const width of [1280, 390, 320]) {
                await viewport(width, 844);
                assert.ok(
                    await evaluate(
                        'document.documentElement.scrollWidth <= innerWidth',
                    ),
                    `${path} overflow at ${width}px`,
                );
            }

            await viewport(1280, 720);
        }

        await switchLanguage('id');
        await send('Page.navigate', { url: `${base}/become-partner` });
        await waitFor(
            "document.querySelector('.partner-button')?.textContent.trim() === 'Register your agency'",
        );
        assert.equal(
            await evaluate(
                "document.querySelector('.partner-landing').getAttribute('lang')",
            ),
            'en',
        );

        assert.deepEqual(errors, []);
        // POST response is mocked; test never creates partner records.
    } finally {
        socket?.close();
        const closed = new Promise((resolve) => chrome.once('exit', resolve));
        chrome.kill();
        await closed;
        await rm(profile, {
            recursive: true,
            force: true,
            maxRetries: 5,
            retryDelay: 100,
        });
    }
});
