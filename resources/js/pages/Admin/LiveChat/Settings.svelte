<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { knowledgePreview, purge } from '@/routes/admin/live-chat';
    import { edit, test, update } from '@/routes/admin/live-chat/settings';

    import Navigation from './Navigation.svelte';

    let {
        settings,
        defaults = {},
        section,
        providerModels,
        configuredProviders,
    } = $props();
    const sections = [
        { id: 'assistant', label: 'AI Models' },
        { id: 'knowledge', label: 'Knowledge' },
        { id: 'operations', label: 'Chat Operations' },
    ];
    let values = $state<Record<string, any>>({});
    let busy = $state(false);
    let apiKey = $state('');
    let fallbackApiKey = $state('');
    let testing = $state(false);
    let connection = $state('');
    let saved = $state(false);
    const providerChanged = $derived(
        values.chat_provider !== settings.chat_provider ||
            values.chat_model !== settings.chat_model ||
            !!apiKey,
    );

    async function testConnection() {
        testing = true;
        connection = '';
        try {
            const cookie = document.cookie
                .split('; ')
                .find((item) => item.startsWith('XSRF-TOKEN='));
            const result = await fetch(test.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
                },
            });
            connection =
                (await result.json()).message ?? 'Could not test connection.';
        } catch {
            connection = 'Could not test connection.';
        } finally {
            testing = false;
        }
    }
    let errors = $state<Record<string, string>>({});
    let quickQuestions = $state('');
    let quickReplies = $state('');
    let hours = $state('');
    let preview = $state('');
    let tokens = $state<number>();
    function purgeExpired() {
        if (window.confirm('Permanently delete expired chat records?')) {
            router.post(purge.url(), {}, { preserveScroll: true });
        }
    }
    async function fetchPreview() {
        try {
            const result = await fetch(knowledgePreview.url(), {
                headers: { Accept: 'application/json' },
            });
            if (!result.ok) throw new Error();
            const data = await result.json();
            preview = data.knowledge;
            tokens = data.estimated_tokens;
        } catch {
            errors = { preview: 'Unable to load knowledge preview.' };
        }
    }
    $effect(() => {
        values = {
            chat_fallback_enabled: true,
            chat_fallback_provider: 'groq',
            chat_fallback_model: 'openai/gpt-oss-120b',
            chat_custom_knowledge: '',
            ...defaults,
            ...settings,
        };
        const initial = { ...defaults, ...settings };
        quickQuestions = JSON.stringify(
            initial.chat_quick_questions ?? {},
            null,
            2,
        );
        quickReplies = JSON.stringify(
            initial.chat_quick_replies ?? [],
            null,
            2,
        );
        hours =
            typeof initial.chat_business_hours === 'string'
                ? initial.chat_business_hours
                : JSON.stringify(initial.chat_business_hours ?? {}, null, 2);
    });
    function save(event: SubmitEvent) {
        event.preventDefault();
        errors = {};
        connection = '';
        saved = false;
        let payload;
        try {
            if (section === 'assistant') {
                payload = {
                    chat_provider: values.chat_provider,
                    chat_model: values.chat_model,
                    chat_api_key: apiKey || null,
                    chat_effort: values.chat_effort,
                    chat_fallback_enabled: values.chat_fallback_enabled,
                    chat_fallback_provider: values.chat_fallback_provider,
                    chat_fallback_model: values.chat_fallback_model,
                    chat_fallback_api_key: fallbackApiKey || null,
                    chat_daily_budget_usd: values.chat_daily_budget_usd,
                };
            } else if (section === 'knowledge') {
                payload = {
                    chat_extra_instructions: values.chat_extra_instructions,
                    chat_custom_knowledge: values.chat_custom_knowledge,
                };
            } else {
                payload = {
                    chat_enabled: values.chat_enabled,
                    chat_web_enabled: values.chat_web_enabled,
                    chat_app_enabled: values.chat_app_enabled,
                    chat_ai_enabled: values.chat_ai_enabled,
                    chat_notify_whatsapp_group:
                        values.chat_notify_whatsapp_group,
                    chat_retention_days: values.chat_retention_days,
                    chat_handover_timeout_min: values.chat_handover_timeout_min,
                    chat_business_hours: JSON.parse(hours),
                    chat_quick_questions: JSON.parse(quickQuestions),
                    chat_quick_replies: JSON.parse(quickReplies),
                    chat_welcome_en: values.chat_welcome_en,
                    chat_welcome_id: values.chat_welcome_id,
                };
            }
        } catch {
            errors = {
                json: 'Check business hours and quick questions/replies JSON.',
            };
            return;
        }
        busy = true;
        router.put(update.url(), payload, {
            preserveScroll: true,
            onSuccess: () => {
                apiKey = '';
                fallbackApiKey = '';
                saved = true;
                preview = '';
            },
            onError: (value) => {
                errors = value;
            },
            onFinish: () => {
                busy = false;
            },
        });
    }
</script>

<AppHead title="Live Chat Settings" />
<AdminLayout>
    <Navigation active="settings" />
    <nav aria-label="Live Chat settings" class="mb-3 flex flex-wrap gap-2">
        {#each sections as item (item.id)}
            <Link
                href={edit.url({ query: { section: item.id } })}
                class={`btn btn-sm ${item.id === section ? 'btn-primary' : 'btn-outline-secondary'}`}
                aria-current={item.id === section ? 'page' : undefined}
                >{item.label}</Link
            >
        {/each}
    </nav>
    <form class="card" onsubmit={save}>
        <div class="card-header">
            <h2 class="h5 mb-0">
                {sections.find((item) => item.id === section)?.label}
            </h2>
        </div>
        <div class="card-body grid gap-4 md:grid-cols-2">
            {#if section === 'assistant'}
                <div class="md:col-span-2 grid gap-3 md:grid-cols-2">
                    <label>
                        AI provider
                        <select
                            class="form-select"
                            bind:value={values.chat_provider}
                            onchange={() => {
                                values.chat_model =
                                    providerModels[values.chat_provider][0];
                                apiKey = '';
                                fallbackApiKey = '';
                                connection = '';
                            }}
                        >
                            {#each Object.keys(providerModels) as provider}
                                <option value={provider}
                                    >{provider === 'groq'
                                        ? 'Groq (free tier available)'
                                        : 'Anthropic'}</option
                                >
                            {/each}
                        </select>
                    </label>
                    <label>
                        Model
                        <select
                            class="form-select"
                            bind:value={values.chat_model}
                            required
                        >
                            {#each providerModels[values.chat_provider] ?? [] as model}
                                <option value={model}>{model}</option>
                            {/each}
                        </select>
                    </label>
                    <label>
                        API key
                        <input
                            class="form-control"
                            type="password"
                            bind:value={apiKey}
                            autocomplete="new-password"
                            placeholder={configuredProviders[
                                values.chat_provider
                            ]
                                ? 'Configured · enter a replacement if needed'
                                : 'Enter provider API key'}
                        />
                    </label>
                    <button
                        type="button"
                        class="btn btn-outline-primary self-start"
                        onclick={testConnection}
                        disabled={testing ||
                            providerChanged ||
                            !configuredProviders[values.chat_provider]}
                    >
                        {testing ? 'Testing…' : 'Test saved connection'}
                    </button>
                    <div role="status">
                        {connection ||
                            (providerChanged
                                ? 'Save these settings before testing.'
                                : '')}
                    </div>
                    {#if values.chat_provider === 'anthropic'}
                        <label>
                            Effort
                            <select
                                class="form-select"
                                bind:value={values.chat_effort}
                            >
                                <option>low</option><option>medium</option
                                ><option>high</option>
                            </select>
                        </label>
                    {/if}
                    <label
                        >Daily cost limit (USD)
                        <input
                            class="form-control"
                            type="number"
                            min="0"
                            step="0.01"
                            bind:value={values.chat_daily_budget_usd}
                            required
                        />
                    </label>
                </div>
                <fieldset class="md:col-span-2 rounded border p-3">
                    <legend class="h6">Fallback AI provider</legend>
                    <label class="form-check mb-3">
                        <input
                            type="checkbox"
                            class="form-check-input"
                            bind:checked={values.chat_fallback_enabled}
                            onchange={() => {
                                if (!values.chat_fallback_enabled)
                                    fallbackApiKey = '';
                            }}
                        />
                        Enable fallback when primary AI fails
                    </label>
                    <div class="grid gap-3 md:grid-cols-2">
                        <label
                            >Provider
                            <select
                                class="form-select"
                                bind:value={values.chat_fallback_provider}
                                disabled={!values.chat_fallback_enabled}
                                onchange={() => {
                                    values.chat_fallback_model =
                                        providerModels[
                                            values.chat_fallback_provider
                                        ]?.[0] ?? '';
                                    fallbackApiKey = '';
                                }}
                            >
                                {#each Object.keys(providerModels) as provider}
                                    <option value={provider}
                                        >{provider === 'groq'
                                            ? 'Groq'
                                            : 'Anthropic'}</option
                                    >
                                {/each}
                            </select>
                        </label>
                        <label
                            >Model
                            <select
                                class="form-select"
                                bind:value={values.chat_fallback_model}
                                disabled={!values.chat_fallback_enabled}
                                required={values.chat_fallback_enabled}
                            >
                                {#each providerModels[values.chat_fallback_provider] ?? [] as model}
                                    <option value={model}>{model}</option>
                                {/each}
                            </select>
                        </label>
                    </div>
                    {#if values.chat_fallback_enabled && values.chat_fallback_provider !== values.chat_provider}
                        <label class="block mt-3">
                            Fallback API key
                            <input
                                class="form-control"
                                type="password"
                                bind:value={fallbackApiKey}
                                autocomplete="new-password"
                                placeholder={configuredProviders[
                                    values.chat_fallback_provider
                                ]
                                    ? 'Configured · enter a replacement if needed'
                                    : 'Enter fallback provider API key'}
                            />
                        </label>
                    {/if}
                    {#if values.chat_fallback_enabled}
                        <p
                            class="text-sm mt-2 mb-0"
                            class:text-success={configuredProviders[
                                values.chat_fallback_provider
                            ]}
                            class:text-warning={!configuredProviders[
                                values.chat_fallback_provider
                            ]}
                        >
                            {values.chat_fallback_provider ===
                            values.chat_provider
                                ? 'Uses the primary provider API key.'
                                : configuredProviders[
                                        values.chat_fallback_provider
                                    ]
                                  ? 'Provider credential configured'
                                  : 'Provider credential missing'}
                        </p>
                    {/if}
                </fieldset>
            {:else if section === 'knowledge'}
                <label class="md:col-span-2"
                    >AI instructions<textarea
                        class="form-control"
                        rows="5"
                        maxlength="3000"
                        bind:value={values.chat_extra_instructions}
                    ></textarea></label
                >
                <label class="md:col-span-2">
                    Custom knowledge
                    <textarea
                        class="form-control"
                        rows="9"
                        maxlength="12000"
                        bind:value={values.chat_custom_knowledge}
                        placeholder="Additional service details, policies, and answers the assistant should know."
                    ></textarea>
                    <span class="text-muted text-sm"
                        >{(values.chat_custom_knowledge || '').length}/12000
                        characters</span
                    >
                </label>
            {:else}
                <div class="flex flex-col gap-2">
                    {#each [['chat_enabled', 'Enable live chat'], ['chat_web_enabled', 'Enable website chat'], ['chat_app_enabled', 'Enable app chat'], ['chat_ai_enabled', 'Enable AI responses'], ['chat_notify_whatsapp_group', 'Notify WhatsApp admin group']] as [key, label]}
                        <label class="form-check"
                            ><input
                                type="checkbox"
                                class="form-check-input"
                                bind:checked={values[key]}
                            />{label}</label
                        >
                    {/each}
                </div>
                <div class="grid gap-3">
                    <label
                        >Handover timeout (minutes)<input
                            class="form-control"
                            type="number"
                            min="1"
                            max="120"
                            bind:value={values.chat_handover_timeout_min}
                            required
                        /></label
                    >
                    <label
                        >Retention (days)<input
                            class="form-control"
                            type="number"
                            min="1"
                            max="3650"
                            bind:value={values.chat_retention_days}
                            required
                        /></label
                    >
                </div>
                <label
                    >Business hours (WITA)<textarea
                        class="form-control font-mono"
                        rows="3"
                        bind:value={hours}
                    ></textarea></label
                >
                <label
                    >Quick questions (JSON)<textarea
                        class="form-control font-mono"
                        rows="6"
                        bind:value={quickQuestions}
                    ></textarea></label
                >
                <label
                    >Welcome — English<textarea
                        class="form-control"
                        rows="3"
                        bind:value={values.chat_welcome_en}
                    ></textarea></label
                >
                <label
                    >Welcome — Indonesian<textarea
                        class="form-control"
                        rows="3"
                        bind:value={values.chat_welcome_id}
                    ></textarea></label
                >
                <label class="md:col-span-2"
                    >Quick replies (JSON)<textarea
                        class="form-control font-mono"
                        rows="4"
                        bind:value={quickReplies}
                    ></textarea></label
                >
            {/if}
        </div>
        {#if Object.keys(errors).length}<div class="alert alert-danger">
                {Object.values(errors).join(' ')}
            </div>{/if}
        <div class="card-footer flex items-center gap-3">
            {#if saved}<span role="status" class="text-success"
                    >Settings saved.</span
                >{/if}
            <button class="btn btn-primary" disabled={busy}
                >Save settings</button
            >
        </div>
    </form>
    {#if section === 'knowledge'}
        <div class="card">
            <div
                class="card-header flex flex-wrap items-center justify-between gap-2"
            >
                <h2 class="h5 mb-0">Saved knowledge preview</h2>
                <button
                    type="button"
                    onclick={fetchPreview}
                    class="btn btn-sm btn-outline-primary"
                    >{preview ? 'Refresh preview' : 'Show preview'}</button
                >
            </div>
            {#if preview}
                <div class="card-body">
                    <p>{tokens} estimated tokens</p>
                    <pre
                        class="max-h-[50vh] overflow-auto whitespace-pre-wrap">{preview}</pre>
                </div>
            {/if}
        </div>
    {:else if section === 'operations'}
        <div class="card">
            <div
                class="card-body flex flex-wrap items-center justify-between gap-3"
            >
                <div>
                    <h2 class="h6">Expired conversations</h2>
                    <p class="text-muted mb-0">
                        Remove chats past the retention period currently saved.
                    </p>
                </div>
                <button
                    type="button"
                    class="btn btn-outline-danger"
                    onclick={purgeExpired}>Delete expired chats</button
                >
            </div>
        </div>
    {/if}
</AdminLayout>
