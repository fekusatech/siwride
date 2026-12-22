<script lang="ts">
    import { Link, router, usePoll, page } from '@inertiajs/svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import {
        index,
        takeOver,
        messages as sendMessage,
        returnToAi,
        close,
        flag,
    } from '@/routes/admin/live-chat';

    let { conversation, messages, quickReplies = [] } = $props();
    let draft = $state('');
    let error = $state('');
    let pending = $state(false);
    let flagged = $state<number | null>(null);
    let note = $state('');
    let own = $derived(
        conversation.status === 'human' &&
            Number(conversation.assigned_admin_id) ===
                Number((page.props.auth as any)?.user?.id),
    );
    usePoll(3000, { only: ['conversation', 'messages'] });

    function action(
        route: { url: string; method: 'post' },
        payload: Record<string, any> = {},
        success = () => {},
    ) {
        pending = true;
        error = '';
        router.post(route.url, payload, {
            preserveScroll: true,
            onSuccess: success,
            onError: (errors) => {
                error = Object.values(errors).join(' ');
            },
            onFinish: () => {
                pending = false;
            },
        });
    }
    function takeover() {
        const force = conversation.status === 'human' && !own;
        if (
            force &&
            !window.confirm(
                'Take over from ' +
                    (conversation.assigned_admin?.name || 'another admin') +
                    '?',
            )
        )
            return;
        action(takeOver(conversation.id), {
            force,
            expected_admin_id: conversation.assigned_admin_id,
        });
    }
</script>

<AppHead title="Live Chat Conversation" />
<AdminLayout>
    <div class="flex flex-wrap items-center justify-between gap-3 py-4">
        <div>
            <Link href={index.url()} class="text-primary">← Live Chat</Link>
            <h1 class="h3 mt-2">
                Conversation <span class="badge bg-secondary"
                    >{conversation.status}</span
                >
            </h1>
        </div>
        <div class="flex flex-wrap gap-2">
            {#if !own && conversation.status !== 'closed'}<button
                    class="btn btn-primary"
                    disabled={pending}
                    onclick={takeover}
                    >{conversation.status === 'human'
                        ? 'Take over from ' +
                          (conversation.assigned_admin?.name || 'admin')
                        : 'Take over'}</button
                >{/if}
            {#if own}
                <button
                    class="btn btn-outline-primary"
                    disabled={pending}
                    onclick={() => action(returnToAi(conversation.id))}
                    >Return to AI</button
                >
                <button
                    class="btn btn-outline-danger"
                    disabled={pending}
                    onclick={() => {
                        if (confirm('Close this conversation?'))
                            action(close(conversation.id));
                    }}>Close</button
                >
            {/if}
        </div>
    </div>
    {#if error}<div class="alert alert-danger" role="alert">{error}</div>{/if}
    <div class="grid gap-3 lg:grid-cols-[2fr_1fr]">
        <div class="card flex flex-col">
            <div
                class="card-body flex max-h-[65vh] flex-col gap-3 overflow-y-auto"
                role="log"
                aria-live="polite"
            >
                {#each messages as message (message.id)}
                    {#if message.role === 'tool'}
                        <details class="rounded border p-2 text-sm">
                            <summary>{message.tool_name || 'AI tool'}</summary>
                            <pre class="whitespace-pre-wrap">{JSON.stringify(
                                    message.meta ||
                                        message.api_content ||
                                        message.body,
                                    null,
                                    2,
                                )}</pre>
                        </details>
                    {:else}
                        <div
                            class="rounded-lg border p-3"
                            class:ms-5={message.role === 'visitor'}
                        >
                            <div
                                class="flex flex-wrap justify-between gap-2 text-xs text-muted"
                            >
                                <strong class="uppercase"
                                    >{message.sender_name ||
                                        message.role}</strong
                                ><span
                                    >{new Date(
                                        message.created_at,
                                    ).toLocaleString()}</span
                                >
                            </div>
                            <p class="mb-1 whitespace-pre-wrap break-words">
                                {message.body}
                            </p>
                            {#if message.role === 'ai'}
                                <button
                                    class="btn btn-sm btn-outline-warning"
                                    onclick={() => {
                                        flagged = message.id;
                                        note = '';
                                    }}>Flag incorrect answer</button
                                >
                                {#if flagged === message.id}
                                    <form
                                        class="mt-2 flex gap-2"
                                        onsubmit={(event) => {
                                            event.preventDefault();
                                            action(
                                                flag(message.id),
                                                { note },
                                                () => {
                                                    flagged = null;
                                                },
                                            );
                                        }}
                                    >
                                        <input
                                            class="form-control"
                                            aria-label="Flag note"
                                            placeholder="What was incorrect?"
                                            required
                                            bind:value={note}
                                        />
                                        <button
                                            class="btn btn-warning"
                                            disabled={pending}>Save</button
                                        >
                                    </form>
                                {/if}
                            {/if}
                            {#if message.tool_calls?.length}<details
                                    class="mt-1 text-xs"
                                >
                                    <summary>Tool calls</summary>
                                    <pre
                                        class="whitespace-pre-wrap">{JSON.stringify(
                                            message.tool_calls,
                                            null,
                                            2,
                                        )}</pre>
                                </details>{/if}
                            {#if message.flag_note}<p class="text-warning">
                                    Flagged: {message.flag_note}
                                </p>{/if}
                        </div>
                    {/if}
                {/each}
            </div>
            <div class="card-footer">
                {#if own}
                    <div class="mb-2 flex flex-wrap gap-2">
                        {#each Array.isArray(quickReplies) ? quickReplies : quickReplies[conversation.locale || 'en'] || [] as reply}<button
                                class="btn btn-sm btn-outline-secondary"
                                onclick={() => {
                                    draft =
                                        typeof reply === 'string'
                                            ? reply
                                            : reply.text;
                                }}
                                >{typeof reply === 'string'
                                    ? reply
                                    : reply.text}</button
                            >{/each}
                    </div>
                    <form
                        onsubmit={(event) => {
                            event.preventDefault();
                            action(
                                sendMessage(conversation.id),
                                { body: draft },
                                () => {
                                    draft = '';
                                },
                            );
                        }}
                        class="flex gap-2"
                    >
                        <textarea
                            class="form-control"
                            placeholder="Reply to visitor"
                            aria-label="Reply"
                            rows="3"
                            maxlength="1000"
                            bind:value={draft}
                        ></textarea>
                        <button
                            class="btn btn-primary"
                            disabled={pending || !draft.trim()}>Send</button
                        >
                    </form>
                {:else}<p class="mb-0 text-muted">
                        Take over this conversation to reply.
                    </p>{/if}
            </div>
        </div>
        <div class="card h-fit">
            <div class="card-header">
                <h2 class="h5 mb-0">Visitor details</h2>
            </div>
            <div class="card-body">
                <dl class="mb-0">
                    {#each [['Channel', conversation.channel], ['Language', conversation.locale || conversation.language], ['Last page', conversation.last_page], ['Customer', conversation.customer?.name || conversation.customer_id], ['Name', conversation.contact_name], ['Email', conversation.contact_email], ['WhatsApp', conversation.contact_whatsapp], ['Handover reason', conversation.handover_reason], ['Handover summary', conversation.handover_summary], ['Assigned to', conversation.assigned_admin?.name]] as [label, value]}
                        <dt>{label}</dt>
                        <dd class="break-words">{value || '—'}</dd>
                    {/each}
                </dl>
            </div>
        </div>
    </div>
</AdminLayout>
