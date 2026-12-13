import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';

// Run with Node 22+ and Chrome: node --test tests/CurrencyPickerDesign.test.mjs
// SIWRIDE_URL and CHROME_BIN may point to another local app or Chrome binary.
test('currency picker stays compact and explains unavailable reference rates in an accessible tooltip', async () => {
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
        await navigate(`${base}/booking/tour`);
        await waitFor("document.querySelector('.currency-picker')");
        const template = await evaluate(
            "fetch('/booking/tour').then(response => response.text())",
        );
        const scriptPattern =
            /(<script[^>]*data-page[^>]*>)([\s\S]*?)(<\/script>)/;
        const nativePage = JSON.parse(template.match(scriptPattern)[2]);
        let available = false;
        let selected = 'IDR';
        let submissions = 0;
        socket.addEventListener('message', async (event) => {
            const message = JSON.parse(event.data);

            if (message.method !== 'Fetch.requestPaused') {
                return;
            }

            const { requestId, request } = message.params;

            if (request.method === 'PUT') {
                selected = JSON.parse(request.postData).currency;
                submissions++;
                await send('Fetch.fulfillRequest', {
                    requestId,
                    responseCode: 303,
                    responseHeaders: [
                        {
                            name: 'Location',
                            value: '/booking/tour?currency-test=1',
                        },
                    ],
                });

                return;
            }

            const fixture = {
                ...nativePage,
                url: '/booking/tour?currency-test=1',
                props: {
                    ...nativePage.props,
                    errors: {},
                    currency: {
                        selected,
                        settlement: 'IDR',
                        date: available ? '2026-12-11' : null,
                        rates: available
                            ? {
                                  IDR: '1',
                                  USD: '0.000054375000',
                                  GBP: '0.000041964000',
                              }
                            : { IDR: '1' },
                    },
                },
            };
            const inertia = Object.keys(request.headers).some(
                (name) => name.toLowerCase() === 'x-inertia',
            );
            const content = inertia
                ? JSON.stringify(fixture)
                : template.replace(
                      scriptPattern,
                      (_, start, _json, end) =>
                          start +
                          JSON.stringify(fixture).replaceAll('<', '\\u003c') +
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
                body: Buffer.from(content).toString('base64'),
            });
        });
        await send('Fetch.enable', {
            patterns: [
                {
                    urlPattern: '*/booking/tour?currency-test=1',
                    requestStage: 'Request',
                },
                { urlPattern: '*/display-currency', requestStage: 'Request' },
            ],
        });

        for (const hasRates of [false, true]) {
            available = hasRates;
            selected = 'IDR';
            await navigate(`${base}/booking/tour?currency-test=1`);
            await waitFor(
                "document.querySelector('.currency-picker input[value=IDR]:checked')",
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('.currency-picker input[value=USD]').disabled",
                ),
                !hasRates,
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('.currency-picker input[value=GBP]').disabled",
                ),
                !hasRates,
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('.currency-picker__help')",
                ),
                null,
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('.currency-picker__status').textContent.trim()",
                ),
                '',
            );
            const before = await evaluate(
                "document.querySelector('.currency-picker').getBoundingClientRect().height",
            );
            assert.ok(before < 100, `Currency picker height ${before}px`);
            const trigger = "document.querySelector('.currency-picker__info')";
            await evaluate(
                `${trigger}.scrollIntoView({block:'center',behavior:'instant'}); new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)))`,
            );
            await evaluate(`${trigger}.focus({preventScroll:true})`);
            await waitFor("document.querySelector('[role=tooltip]')");
            assert.ok(
                await evaluate(
                    "document.querySelector('[role=tooltip]').textContent.includes('USD/GBP are estimates. Payments in IDR.')",
                ),
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('[role=tooltip]').textContent.replace(/\\s+/g,' ').includes('reference rates are missing or expired')",
                ),
                !hasRates,
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('.currency-picker').getBoundingClientRect().height",
                ),
                before,
            );
            await send('Input.dispatchKeyEvent', {
                type: 'keyDown',
                key: 'Escape',
                code: 'Escape',
                windowsVirtualKeyCode: 27,
            });
            await send('Input.dispatchKeyEvent', {
                type: 'keyUp',
                key: 'Escape',
                code: 'Escape',
                windowsVirtualKeyCode: 27,
            });
            await waitFor("!document.querySelector('[role=tooltip]')");

            for (const width of [390, 320]) {
                await viewport(width, 844);
                await evaluate(`${trigger}.click()`);
                await waitFor("document.querySelector('[role=tooltip]')");
                assert.ok(
                    await evaluate(
                        "(() => { const rect = document.querySelector('[role=tooltip]').getBoundingClientRect(); return rect.left >= 0 && rect.right <= innerWidth; })()",
                    ),
                    `Tooltip fits ${width}px`,
                );
                assert.equal(
                    await evaluate(
                        "document.querySelector('.currency-picker').getBoundingClientRect().height",
                    ),
                    before,
                );
                await evaluate(`${trigger}.click()`);
                await waitFor("!document.querySelector('[role=tooltip]')");
            }

            await viewport(1280, 720);

            if (hasRates) {
                for (const currency of ['USD', 'GBP', 'IDR']) {
                    await evaluate(
                        `document.querySelector('.currency-picker input[value=${currency}]').click()`,
                    );
                    await waitFor(
                        `document.querySelector('.currency-picker input[value=${currency}]:checked') && !document.querySelector('.currency-picker').disabled`,
                    );
                }
            }
        }

        assert.equal(submissions, 3);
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
