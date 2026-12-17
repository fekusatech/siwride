import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';

// Opt-in local browser test: seeds must exist; creates a dummy application and an internal note.
// SIWRIDE_LOCAL_TESTS=1 node --test tests/AgencyApplicationLocal.test.mjs
test(
    'real local registration uploads admin review and correction validation',
    { skip: process.env.SIWRIDE_LOCAL_TESTS !== '1', timeout: 120000 },
    async () => {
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
                        request.reject(
                            new Error(JSON.stringify(message.error)),
                        );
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
                            JSON.parse(event.data).method ===
                            'Page.loadEventFired'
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

            const fill = async (selector, value) => {
                await evaluate(
                    `(() => { const input = document.querySelector(${JSON.stringify(selector)}); input.value = ${JSON.stringify(value)}; input.dispatchEvent(new Event('input', { bubbles: true })); input.dispatchEvent(new Event('change', { bubbles: true })); })()`,
                );
            };
            const submit = () =>
                evaluate("document.querySelector('form').requestSubmit()");
            const upload = (selector) =>
                evaluate(
                    `(() => { const bytes = Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a4WQAAAAASUVORK5CYII='), c => c.charCodeAt(0)); const data = new DataTransfer(); data.items.add(new File([bytes], 'demo-only.png', { type: 'image/png' })); const input = document.querySelector(${JSON.stringify(selector)}); input.files = data.files; input.dispatchEvent(new Event('change', { bubbles: true })); })()`,
                );
            const login = async (email, admin = false) => {
                await send('Network.clearBrowserCookies');
                await navigate(
                    `${base}${admin ? '/login-admin' : '/agent/login'}`,
                );
                await waitFor(
                    "document.querySelector('#email') && document.querySelector('#password')",
                );
                await fill('#email', email);
                await fill('#password', 'TravelDemo2026!');
                await submit();
                await waitFor(
                    admin
                        ? "location.pathname !== '/login-admin' && location.pathname !== '/login'"
                        : "location.pathname === '/agent'",
                );
            };
            const readPage = (path) =>
                evaluate(
                    `fetch(${JSON.stringify(path)}).then(async response => { if (!response.ok) throw new Error('HTTP ' + response.status); const html = new DOMParser().parseFromString(await response.text(), 'text/html'); return JSON.parse(html.querySelector('script[data-page]').textContent); })`,
                );
            const suffix = Date.now().toString();
            const email = `agency.browser.${suffix}@example.com`;
            await navigate(`${base}/agent/register`);
            await waitFor("document.querySelector('#name')");
            await fill('#name', 'Demo Browser Owner');
            await fill('#email', email);
            await fill('#password', 'TravelDemo2026!');
            await fill('#password_confirmation', 'TravelDemo2026!');
            await submit();
            await waitFor("location.pathname === '/agent'");
            await navigate(`${base}/become-partner/register`);
            await waitFor("document.querySelector('#form-title')");
            await fill('#name', `Demo Browser Travel ${suffix}`);
            await fill('#business_address', 'Demo Street 123, Denpasar');
            await fill('#operating_city', 'Denpasar');
            await submit();
            await waitFor(
                "!document.querySelector('#contact_name').closest('fieldset').disabled",
            );
            await fill('#contact_name', 'Demo Responsible Person');
            await fill('#phone', `620000${suffix.slice(-7)}`);
            await submit();
            await waitFor(
                "!document.querySelector('#nib').closest('fieldset').disabled",
            );
            await fill('#nib', '0000000000000');
            await fill('#nik', '0000000000000000');
            await fill('#npwp', '0000000000000000');
            await submit();
            await waitFor(
                "!document.querySelector('#nib_document').closest('fieldset').disabled",
            );

            for (const field of [
                'nik_image',
                'nib_document',
                'npwp_document',
            ]) {
                await upload(`#${field}`);
            }

            await submit();
            await waitFor("document.querySelector('.review-layout')");
            await submit();
            await waitFor("location.pathname === '/agent'");
            const applicationPage = await readPage('/agent/application');
            assert.equal(applicationPage.props.application.status, 'pending');
            assert.equal(
                applicationPage.props.application.application_version,
                1,
            );
            assert.equal(
                applicationPage.props.reviewHistory[0].action,
                'submitted',
            );
            assert.equal(applicationPage.props.canUseFeatures, false);
            const id = applicationPage.props.application.id;
            console.log(`Created local dummy application #${id}: ${email}`);

            await login('agency.admin@example.com', true);
            await navigate(`${base}/admin/agency-applications/${id}`);
            await waitFor("document.querySelector('.review-page')");
            assert.equal(
                await evaluate(
                    "document.querySelectorAll('.image-preview img').length",
                ),
                3,
            );
            await waitFor(
                "[...document.querySelectorAll('.image-preview img')].every(image => image.complete && image.naturalWidth > 0)",
            );
            await fill(
                '#internal-note',
                'Demo browser review note — internal only.',
            );
            await evaluate(
                "document.querySelector('.note-form').requestSubmit()",
            );
            await waitFor(
                "document.querySelector('.history').textContent.includes('Demo browser review note')",
            );
            await navigate(`${base}/admin/agency-applications/${id}`);
            await waitFor(
                "document.querySelector('.history')?.textContent.includes('Demo Agency Admin')",
            );
            const detail = await readPage(`/admin/agency-applications/${id}`);
            assert.equal(detail.props.reviews[0].actor, 'Demo Agency Admin');
            assert.equal(detail.props.reviews[0].action, 'note');
            const applications = await readPage('/admin/agency-applications');

            for (const status of [
                'pending',
                'changes_requested',
                'rejected',
                'active',
            ]) {
                assert.ok(applications.props.counts[status] >= 1);
            }

            await evaluate(
                "[...document.querySelectorAll('.decision-panel > button')].find(button => button.textContent === 'Request changes').click()",
            );
            await waitFor(
                "document.querySelector('dialog[aria-labelledby=decision-title]').open",
            );

            for (const field of ['business_address', 'nib_document']) {
                await evaluate(
                    `document.querySelector('input[type=checkbox][value=${field}]').click()`,
                );
                await fill(
                    `#instruction-${field}`,
                    'DEMO: please provide a clearer replacement.',
                );
            }

            await evaluate(
                "document.querySelector('dialog[aria-labelledby=decision-title] form').requestSubmit()",
            );
            await waitFor(
                "!document.querySelector('dialog[aria-labelledby=decision-title]').open",
            );
            assert.equal(
                (await readPage(`/admin/agency-applications/${id}`)).props
                    .application.status,
                'changes_requested',
            );

            await login(email);
            const privatePage = await readPage('/agent/application');
            assert.equal(privatePage.props.reviewHistory.length, 2);
            assert.ok(
                !JSON.stringify(privatePage.props).includes(
                    'Demo browser review note',
                ),
            );

            await navigate(`${base}/agent/application/corrections`);
            await waitFor(
                "document.querySelector('#correction-business_address')",
            );
            await viewport(390, 844);
            assert.ok(
                await evaluate(
                    'document.documentElement.scrollWidth <= innerWidth',
                ),
            );
            assert.equal(
                await evaluate(
                    "document.querySelectorAll('.correction-field').length",
                ),
                2,
            );
            await submit();
            await waitFor("document.querySelector('.field-error')");
            await fill(
                '#correction-business_address',
                'Demo Street 456, office 2',
            );
            await upload('#correction-nib_document');
            await submit();
            await waitFor("document.querySelector('.review-value')");
            await submit();
            await waitFor("location.pathname === '/agent/application'");
            const corrected = await readPage('/agent/application');
            assert.equal(corrected.props.application.status, 'pending');
            assert.equal(corrected.props.application.application_version, 2);
            assert.equal(
                corrected.props.reviewHistory[0].action,
                'resubmitted',
            );
            await login('agency.admin@example.com', true);
            await navigate(`${base}/admin/agency-applications/${id}`);
            await waitFor("document.querySelector('.review-page')");
            await evaluate(
                "[...document.querySelectorAll('.decision-panel > button')].find(button => button.textContent === 'Approve agency').click()",
            );
            await waitFor(
                "document.querySelector('dialog[aria-labelledby=decision-title]').open",
            );
            await evaluate(
                "document.querySelector('dialog[aria-labelledby=decision-title] form').requestSubmit()",
            );
            await waitFor(
                "!document.querySelector('dialog[aria-labelledby=decision-title]').open",
            );
            let approved;

            for (let attempt = 0; attempt < 30; attempt++) {
                approved = await readPage(`/admin/agency-applications/${id}`);

                if (
                    approved.props.reviews[0].notification_status === 'skipped'
                ) {
                    break;
                }

                await new Promise((resolve) => setTimeout(resolve, 200));
            }

            assert.equal(approved.props.application.status, 'active');
            assert.equal(
                approved.props.reviews[0].notification_status,
                'skipped',
            );
            assert.equal(approved.props.reviews[0].notification_attempts, 0);
            await login(email);
            const finalPage = await readPage('/agent/application');
            assert.equal(finalPage.props.application.status, 'active');
            assert.equal(finalPage.props.canUseFeatures, true);
            console.log(
                `Completed real browser correction and approval for dummy application #${id}.`,
            );

            assert.deepEqual(errors, []);
        } finally {
            socket?.close();
            const closed = new Promise((resolve) =>
                chrome.once('exit', resolve),
            );
            chrome.kill();
            await closed;
            await rm(profile, {
                recursive: true,
                force: true,
                maxRetries: 5,
                retryDelay: 100,
            });
        }
    },
);
