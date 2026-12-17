import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';

// Run with Node 22+ and Chrome: node --test tests/AgencyApplicationDesign.test.mjs
// SIWRIDE_URL and CHROME_BIN may point to another local app or Chrome binary.
test('agency review and requested corrections work across desktop mobile and both portal languages', async () => {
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
        const navigate = async (url) => {
            const loaded = new Promise((resolve) => {
                const listener = (event) => {
                    if (
                        JSON.parse(event.data).method === 'Page.loadEventFired'
                    ) {
                        socket.removeEventListener('message', listener);
                        resolve();
                    }
                };
                socket.addEventListener('message', listener);
            });
            await send('Page.navigate', { url });
            await loaded;
        };
        await send('Runtime.enable');
        await send('Page.enable');
        await send('Emulation.setFocusEmulationEnabled', { enabled: true });
        await viewport(1280, 720);
        await navigate(`${base}/agent/register`);
        await waitFor("document.querySelector('#account-title')");
        const template = await evaluate(
            "fetch('/agent/register').then(response => response.text())",
        );
        const adminTemplate = await evaluate(
            "fetch('/login-admin').then(response => response.text())",
        );
        const scriptPattern =
            /(<script[^>]*data-page[^>]*>)([\s\S]*?)(<\/script>)/;
        const nativePage = JSON.parse(template.match(scriptPattern)[2]);
        const fields = {
            name: 'Business name',
            description: 'Description',
            business_address: 'Business address',
            operating_city: 'Operating city / regency',
            contact_name: 'Responsible person',
            phone: 'WhatsApp',
            nib: 'NIB number',
            nik: 'Responsible person ID number',
            npwp: 'NPWP number',
            nib_document: 'NIB document',
            nik_image: 'Responsible person ID document',
            npwp_document: 'NPWP document',
        };
        const account = {
            id: 1001,
            name: 'Agency Owner',
            email: 'owner@example.com',
        };
        const changes = [
            { field: 'phone', message: 'Use a reachable WhatsApp number.' },
            { field: 'nib_document', message: 'Upload a clear NIB document.' },
        ];
        const application = {
            id: 17,
            name: 'Nusantara Travel',
            email: 'owner@example.com',
            phone: '6281234567890',
            contact_name: 'Responsible Person',
            business_address: 'Bali office 1',
            operating_city: 'Denpasar',
            description: 'Airport transfers',
            nib: '1234567890123',
            nik: '1234567890123456',
            npwp: '1234567890123456',
            status: 'pending',
            application_version: 1,
            created_at: '2026-12-13T07:00:00Z',
            submitted_at: '2026-12-13T07:00:00Z',
            approved_at: null,
            rejection_reason: null,
            requested_changes: null,
            account,
        };
        let mode = 'index';
        let fixtureUrl = '/review-design/index';
        let historyRefreshed = false;
        const getRequests = [];
        let submitted = [];
        let requested = false;
        let notes = [];
        const fixture = () => ({
            ...nativePage,
            url: fixtureUrl,
            props: {
                ...nativePage.props,
                errors: {},
                auth: {
                    ...nativePage.props.auth,
                    user: {
                        id: 1,
                        name: 'Admin',
                        email: 'admin@example.com',
                        role: 'admin',
                    },
                },
                ...(mode === 'index'
                    ? {
                          applications: {
                              data: [application],
                              links: [],
                              total: 1,
                          },
                          filters: {
                              search:
                                  new URL(fixtureUrl, base).searchParams.get(
                                      'search',
                                  ) ?? '',
                              status:
                                  new URL(fixtureUrl, base).searchParams.get(
                                      'status',
                                  ) ?? '',
                          },
                          counts: { pending: 1 },
                      }
                    : mode === 'show'
                      ? {
                            application: {
                                ...application,
                                status: requested
                                    ? 'changes_requested'
                                    : 'pending',
                                requested_changes: requested ? changes : null,
                            },
                            documents: [
                                {
                                    field: 'nik_image',
                                    exists: true,
                                    mime: 'image/png',
                                },
                                {
                                    field: 'nib_document',
                                    exists: true,
                                    mime: 'application/pdf',
                                },
                                {
                                    field: 'npwp_document',
                                    exists: false,
                                    mime: null,
                                },
                            ],
                            fields,
                            reviews: notes,
                        }
                      : {
                            account,
                            application: {
                                ...application,
                                status: 'changes_requested',
                                requested_changes: changes,
                                values: {
                                    phone: '6281234567890',
                                    nib_document: null,
                                },
                                submitted_documents: { nib_document: true },
                            },
                            canUseFeatures: false,
                            feature: null,
                            section:
                                mode === 'corrections'
                                    ? 'corrections'
                                    : 'application',
                            correctionFields: fields,
                            reviewHistory: historyRefreshed
                                ? [
                                      {
                                          id: 8,
                                          action: 'resubmitted',
                                          application_version: 2,
                                          reason: 'New review history from refresh',
                                          created_at: '2026-12-13T09:00:00Z',
                                      },
                                  ]
                                : [],
                        }),
            },
            component:
                mode === 'index'
                    ? 'Admin/AgencyApplications/Index'
                    : mode === 'show'
                      ? 'Admin/AgencyApplications/Show'
                      : 'Public/PartnerPortal',
        });
        socket.addEventListener('message', async (event) => {
            const message = JSON.parse(event.data);

            if (message.method !== 'Fetch.requestPaused') {
                return;
            }

            const { requestId, request } = message.params;

            if (request.url.includes('/documents/')) {
                const png =
                    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a4WQAAAAASUVORK5CYII=';
                await send('Fetch.fulfillRequest', {
                    requestId,
                    responseCode: 200,
                    responseHeaders: [
                        {
                            name: 'Content-Type',
                            value: request.url.includes('nik_image')
                                ? 'image/png'
                                : 'application/pdf',
                        },
                    ],
                    body: request.url.includes('nik_image')
                        ? png
                        : Buffer.from('%PDF-1.4\n%%EOF').toString('base64'),
                });

                return;
            }

            const partial =
                Object.entries(request.headers).find(
                    ([key]) => key.toLowerCase() === 'x-inertia-partial-data',
                )?.[1] ?? '';

            if (request.method === 'GET') {
                const url = new URL(request.url);
                fixtureUrl = url.pathname + url.search;

                if (url.pathname === '/admin/agency-applications/17') {
                    mode = 'show';
                }

                if (url.pathname === '/admin/agency-applications') {
                    mode = 'index';
                }

                getRequests.push({ url: request.url, partial });

                if (mode === 'show' && partial === 'reviews') {
                    notes = notes.map((review) =>
                        review.notification_status === 'pending'
                            ? {
                                  ...review,
                                  notification_status: 'sent',
                                  notification_attempts: 1,
                              }
                            : review,
                    );
                }

                if (
                    mode === 'application' &&
                    partial.split(',').includes('reviewHistory')
                ) {
                    historyRefreshed = true;
                }
            }

            if (request.method !== 'GET') {
                submitted.push({ url: request.url, body: request.postData });

                if (request.url.endsWith('/request-changes')) {
                    requested = true;
                    notes = [
                        {
                            id: 3,
                            action: 'request_changes',
                            actor: 'Admin',
                            application_version: 1,
                            from_status: 'pending',
                            to_status: 'changes_requested',
                            reason: null,
                            created_at: '2026-12-13T08:00:00Z',
                            notification_status: 'pending',
                            notification_attempts: 0,
                            notification_error: null,
                            requested_changes: changes,
                            changed_fields: null,
                            can_retry: false,
                        },
                    ];
                }

                if (request.url.endsWith('/notes')) {
                    notes = [
                        {
                            id: 1,
                            action: 'note',
                            actor: 'Admin',
                            application_version: 1,
                            from_status: 'changes_requested',
                            to_status: 'changes_requested',
                            reason: 'Internal review note',
                            created_at: '2026-12-13T08:00:00Z',
                            notification_status: null,
                            notification_attempts: 0,
                            notification_error: null,
                            requested_changes: null,
                            changed_fields: null,
                            can_retry: false,
                        },
                    ];
                }

                if (request.url.includes('/agent/application/corrections')) {
                    mode = 'application';
                }
            }

            const page = fixture();

            if (partial) {
                page.props = Object.fromEntries(
                    Object.entries(page.props).filter(([key]) =>
                        partial.split(',').includes(key),
                    ),
                );
            }

            const inertia = Object.keys(request.headers).some(
                (name) => name.toLowerCase() === 'x-inertia',
            );
            const html = inertia
                ? JSON.stringify(page)
                : (mode === 'index' || mode === 'show'
                      ? adminTemplate
                      : template
                  ).replace(
                      scriptPattern,
                      (_, start, _json, end) =>
                          start +
                          JSON.stringify(page).replaceAll('<', '\\u003c') +
                          end,
                  );
            await send('Fetch.fulfillRequest', {
                requestId,
                responseCode: 200,
                responseHeaders: [
                    {
                        name: 'Content-Type',
                        value: inertia ? 'application/json' : 'text/html',
                    },
                    ...(inertia ? [{ name: 'X-Inertia', value: 'true' }] : []),
                ],
                body: Buffer.from(html).toString('base64'),
            });
        });
        await send('Fetch.enable', {
            patterns: [
                { urlPattern: '*/review-design/*', requestStage: 'Request' },
                {
                    urlPattern: '*/admin/agency-applications*',
                    requestStage: 'Request',
                },
                {
                    urlPattern: '*/admin/partners/17/*',
                    requestStage: 'Request',
                },
                {
                    urlPattern: '*/admin/agency-applications/17/*',
                    requestStage: 'Request',
                },
                {
                    urlPattern: '*/agent/application/corrections',
                    requestStage: 'Request',
                },
            ],
        });
        const click = (expression) => evaluate(`${expression}.click()`);
        const fill = async (selector, value) =>
            evaluate(
                `(()=>{const input=document.querySelector(${JSON.stringify(selector)});input.value=${JSON.stringify(value)};input.dispatchEvent(new Event('input',{bubbles:true}));})()`,
            );
        const snapshot = async (name) => {
            if (process.env.SIWRIDE_SCREENSHOTS) {
                const result = await send('Page.captureScreenshot', {
                    format: 'png',
                    captureBeyondViewport: false,
                });
                await writeFile(
                    join(process.env.SIWRIDE_SCREENSHOTS, name + '.png'),
                    Buffer.from(result.data, 'base64'),
                );
            }
        };

        for (const nextMode of [
            'index',
            'show',
            'application',
            'corrections',
        ]) {
            mode = nextMode;
            await viewport(1280, 900);
            await navigate(
                `${base}/review-design/${mode}${mode === 'index' ? '?page=2&status=pending&search=Travel' : ''}`,
            );
            await waitFor("document.querySelector('h1')");
            await waitFor(
                mode === 'index'
                    ? "getComputedStyle(document.querySelector('.applications-page')).paddingTop === '24px'"
                    : mode === 'show'
                      ? "getComputedStyle(document.querySelector('.review-grid')).display === 'grid'"
                      : "getComputedStyle(document.querySelector('.sidebar')).position !== 'static'",
            );

            for (const width of [1920, 1280, 390, 320]) {
                await viewport(width, 900);
                await evaluate(
                    'new Promise(resolve => setTimeout(resolve, 350))',
                );
                assert.ok(
                    await evaluate(
                        'document.documentElement.scrollWidth<=innerWidth',
                    ),
                    `${mode} fits ${width}px: ${await evaluate("JSON.stringify([...document.querySelectorAll('body *')].filter(el=>el.getBoundingClientRect().right>innerWidth && getComputedStyle(el).position!=='fixed').slice(0,8).map(el=>({tag:el.tagName,cls:el.className,right:el.getBoundingClientRect().right})))")}`,
                );
            }

            if (nextMode === 'show') {
                await click("document.querySelector('.decision-shortcut')");
                await waitFor(
                    "document.activeElement.id === 'review-decision'",
                );
                await waitFor(
                    "document.querySelector('#review-decision').getBoundingClientRect().top < innerHeight",
                );
            }

            await viewport(1280, 900);
            await evaluate('new Promise(resolve => setTimeout(resolve, 350))');
            await evaluate('window.scrollTo(0, 0)');
            await snapshot(`agency-review-${mode}`);

            if (mode === 'index') {
                const reviewUrl = await evaluate(
                    'document.querySelector(\'a[aria-label="Review Nusantara Travel"]\').href',
                );
                const params = new URL(reviewUrl).searchParams;
                assert.equal(params.get('list_page'), '2');
                assert.equal(params.get('list_status'), 'pending');
                assert.equal(params.get('list_search'), 'Travel');
                await click(
                    'document.querySelector(\'a[aria-label="Review Nusantara Travel"]\')',
                );
                await waitFor("document.querySelector('.review-page')");
                const backUrl = new URL(
                    await evaluate(
                        "document.querySelector('.review-page .back').href",
                    ),
                );
                assert.equal(backUrl.searchParams.get('page'), '2');
                assert.equal(backUrl.searchParams.get('status'), 'pending');
                assert.equal(backUrl.searchParams.get('search'), 'Travel');
                await click("document.querySelector('.review-page .back')");
                await waitFor("document.querySelector('#agency-search')");
                assert.equal(
                    await evaluate(
                        "document.querySelector('#agency-search').value",
                    ),
                    'Travel',
                );
            }

            if (nextMode === 'show') {
                assert.ok(
                    await evaluate(
                        "document.querySelector('.review-page').textContent.includes('Responsible Person')",
                    ),
                );
                assert.equal(
                    await evaluate(
                        "document.querySelectorAll('.document-card').length",
                    ),
                    3,
                );
                assert.ok(
                    await evaluate(
                        "document.querySelector('.missing').textContent.includes('Document unavailable')",
                    ),
                );
                await click("document.querySelector('.image-preview')");
                await waitFor(
                    "document.querySelector('.document-dialog').open",
                );
                await click(
                    "document.querySelector('.document-dialog button')",
                );
                await evaluate(
                    "[...document.querySelectorAll('.decision-panel>button')].find(button=>button.textContent==='Request changes').click()",
                );
                await waitFor(
                    "document.querySelector('dialog[aria-labelledby=decision-title]').open",
                );
                assert.equal(
                    await evaluate(
                        "document.querySelectorAll('.correction-option').length",
                    ),
                    12,
                );
                await evaluate(
                    "document.querySelector('input[type=checkbox][value=phone]').click()",
                );
                await fill(
                    '#instruction-phone',
                    'Use a reachable WhatsApp number.',
                );
                await click(
                    "document.querySelector('dialog[aria-labelledby=decision-title] button[type=submit],dialog[aria-labelledby=decision-title] .dialog-actions button:last-child')",
                );
                await waitFor(
                    "!document.querySelector('dialog[aria-labelledby=decision-title]').open && document.querySelector('.decision-panel').textContent.includes('Waiting for')",
                );
                assert.equal(submitted.length, 1);
                const payload = JSON.parse(submitted[0].body);
                assert.equal(payload.application_version, 1);
                assert.deepEqual(payload.requested_changes, [
                    {
                        field: 'phone',
                        message: 'Use a reachable WhatsApp number.',
                    },
                ]);
                await fill('#internal-note', 'Internal review note');
                await waitFor(
                    "document.querySelector('.history').textContent.includes('Accepted by WhatsApp provider')",
                );
                assert.equal(
                    await evaluate(
                        "document.querySelector('#internal-note').value",
                    ),
                    'Internal review note',
                );
                assert.ok(
                    getRequests.some(
                        (request) => request.partial === 'reviews',
                    ),
                );
                await waitFor(
                    "!document.querySelector('.notification-refresh button').disabled",
                );
                const refreshCount = getRequests.filter(
                    (request) => request.partial === 'reviews',
                ).length;
                await click(
                    "document.querySelector('.notification-refresh button')",
                );
                await waitFor(
                    "!document.querySelector('.notification-refresh button').disabled",
                );
                assert.ok(
                    getRequests.filter(
                        (request) => request.partial === 'reviews',
                    ).length > refreshCount,
                );
                await evaluate(
                    "document.querySelector('.note-form').requestSubmit()",
                );
                await waitFor(
                    "document.querySelector('.history').textContent.includes('Internal review note')",
                );
                assert.equal(submitted.length, 2);
            }

            if (nextMode === 'application') {
                await click("document.querySelector('button.refresh')");
                await waitFor(
                    "document.querySelector('.portal-review-history')?.textContent.includes('New review history from refresh')",
                );
                assert.ok(
                    getRequests.some((request) =>
                        request.partial.split(',').includes('reviewHistory'),
                    ),
                );
                assert.ok(
                    await evaluate(
                        "document.querySelector('#corrections-title').textContent.includes('Correct the marked')",
                    ),
                );
                await click(
                    "document.querySelector('button[data-language=id]')",
                );
                await waitFor(
                    "document.querySelector('#corrections-title').textContent.includes('Perbaiki')",
                );
                await click(
                    "document.querySelector('button[data-language=en]')",
                );
            }

            if (nextMode === 'corrections') {
                assert.equal(
                    await evaluate(
                        "document.querySelectorAll('.correction-field').length",
                    ),
                    2,
                );
                assert.equal(
                    await evaluate(
                        "document.querySelector('#correction-nik, #correction-name')",
                    ),
                    null,
                );
                await fill('#correction-phone', '08ab123!4567890');
                assert.equal(
                    await evaluate(
                        "document.querySelector('#correction-phone').value",
                    ),
                    '081234567890',
                );
                assert.equal(
                    await evaluate(
                        "document.querySelector('[data-summary-field=phone] dd').textContent",
                    ),
                    '081234567890',
                );
                assert.ok(
                    await evaluate(
                        "document.querySelector('[data-summary-field=phone] .changed-label') !== null",
                    ),
                );
                await evaluate(
                    'window.__leavePrompts = 0; window.confirm = () => { window.__leavePrompts++; return false; }',
                );
                await click("document.querySelector('.correction-actions a')");
                assert.equal(await evaluate('window.__leavePrompts'), 1);
                assert.ok(
                    await evaluate(
                        "document.querySelector('.correction-card') !== null",
                    ),
                );
                assert.equal(
                    await evaluate(
                        "window.dispatchEvent(new Event('beforeunload', { cancelable: true }))",
                    ),
                    false,
                );
                await click(
                    "document.querySelector('button[data-language=id]')",
                );
                await waitFor(
                    "document.querySelector('#correction-title').textContent.includes('Perbaiki')",
                );
                await evaluate(
                    "document.querySelector('.correction-card form').requestSubmit()",
                );
                await waitFor("document.querySelector('.field-error')");
                assert.ok(
                    await evaluate(
                        "document.querySelector('.field-error').textContent.includes('Pilih dokumen')",
                    ),
                );
                await click(
                    "document.querySelector('button[data-language=en]')",
                );
                await evaluate(
                    "(()=>{const data=new DataTransfer();data.items.add(new File(['invalid'],'wrong.txt',{type:'text/plain'}));const input=document.querySelector('#correction-nib_document');input.files=data.files;input.dispatchEvent(new Event('change',{bubbles:true}));})()",
                );
                assert.ok(
                    await evaluate(
                        "document.querySelector('.field-error').textContent.includes('PDF, JPG, or PNG')",
                    ),
                );
                await evaluate(
                    "(()=>{const bytes=Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a4WQAAAAASUVORK5CYII='),character=>character.charCodeAt(0));const data=new DataTransfer();data.items.add(new File([bytes],'replacement.png',{type:'image/png'}));const input=document.querySelector('#correction-nib_document');input.files=data.files;input.dispatchEvent(new Event('change',{bubbles:true}));})()",
                );
                await click("document.querySelector('.preview-button')");
                await waitFor("document.querySelector('dialog').open");
                await click("document.querySelector('dialog button')");
                await evaluate(
                    "document.querySelector('.correction-card form').requestSubmit()",
                );
                await waitFor(
                    "document.querySelector('#correction-title').textContent.includes('Review your corrections')",
                );
                assert.ok(
                    await evaluate(
                        "document.querySelector('.review-value').textContent.includes('081234567890')",
                    ),
                );
                await evaluate(
                    "document.querySelector('.correction-card form').requestSubmit()",
                );
                await waitFor("document.querySelector('#corrections-title')");
                assert.equal(await evaluate('window.__leavePrompts'), 1);
                assert.equal(submitted.length, 3);
                assert.ok(submitted[2].body.includes('name="phone"'));
                assert.ok(submitted[2].body.includes('name="nib_document"'));
                assert.ok(!submitted[2].body.includes('name="status"'));
            }
        }

        assert.deepEqual(errors, []);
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
