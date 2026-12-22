<script lang="ts">
    import { Link, router, usePoll } from '@inertiajs/svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { index, show } from '@/routes/admin/live-chat';
    import Navigation from './Navigation.svelte';

    let {
        conversations,
        filters,
        waitingCount,
        adminOnline = false,
    } = $props();
    let query = $state('');
    let status = $state('');
    let channel = $state('');
    let date = $state('');
    $effect(() => {
        query = filters?.search || '';
        status = filters?.status || '';
        channel = filters?.channel || '';
        date = filters?.date || '';
    });
    usePoll(5000, {
        only: [
            'conversations',
            'adminOnline',
            'waitingCount',
            'chatWaitingCount',
        ],
    });

    const statuses = [
        { value: '', label: 'All' },
        { value: 'waiting_human', label: 'Waiting' },
        { value: 'human', label: 'Assigned' },
        { value: 'ai', label: 'With AI' },
        { value: 'closed', label: 'Closed' },
    ];

    function filter(event: SubmitEvent) {
        event.preventDefault();
        applyFilters(status);
    }

    function applyFilters(nextStatus: string) {
        router.get(
            index.url(),
            { search: query, status: nextStatus, channel, date },
            { preserveState: true, replace: true },
        );
    }
</script>

<AppHead title="Live Chat" />
<AdminLayout>
    <Navigation active="inbox" />
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 class="h5 mb-0">Conversations</h2>
        <span
            role="status"
            class="badge"
            class:bg-success={adminOnline}
            class:bg-secondary={!adminOnline}
        >
            {adminOnline ? 'Team online' : 'Team offline'}
        </span>
    </div>
    <div class="card">
        <div class="card-body">
            <div
                aria-label="Conversation status"
                class="mb-3 flex flex-wrap gap-2"
            >
                {#each statuses as item (item.value)}
                    <button
                        type="button"
                        class={`btn btn-sm ${item.value === status ? 'btn-primary' : 'btn-outline-secondary'}`}
                        aria-pressed={item.value === status}
                        onclick={() => applyFilters(item.value)}
                    >
                        {item.label}{item.value === 'waiting_human'
                            ? ` (${waitingCount})`
                            : ''}
                    </button>
                {/each}
            </div>
            <form onsubmit={filter} class="mb-4 flex flex-wrap items-end gap-3">
                <label class="min-w-[12rem] flex-1"
                    >Search<input
                        class="form-control"
                        placeholder="Message, booking, email"
                        maxlength="100"
                        bind:value={query}
                    /></label
                >
                <label
                    >Channel<select class="form-select" bind:value={channel}
                        ><option value="">All</option><option value="web"
                            >Web</option
                        ><option value="app">App</option></select
                    ></label
                >
                <label
                    >Date<input
                        type="date"
                        class="form-control"
                        bind:value={date}
                    /></label
                >
                <button type="submit" class="btn btn-primary"
                    >Apply filters</button
                >
                {#if filters?.search || filters?.channel || filters?.date}<Link
                        href={index.url({ query: status ? { status } : {} })}
                        class="btn btn-outline-secondary">Clear filters</Link
                    >{/if}
            </form>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead
                        ><tr
                            ><th>Conversation</th><th>Status</th><th>Channel</th
                            ><th>Last message</th><th></th></tr
                        ></thead
                    >
                    <tbody>
                        {#each conversations.data as conversation (conversation.id)}
                            <tr>
                                <td
                                    ><strong
                                        >{conversation.contact_name ||
                                            conversation.customer?.name ||
                                            'Visitor'}</strong
                                    >
                                    <div class="text-muted text-sm">
                                        {conversation.preview ||
                                            conversation.handover_summary ||
                                            'No messages yet'}
                                    </div></td
                                >
                                <td
                                    ><span
                                        class="badge"
                                        class:bg-warning={conversation.status ===
                                            'waiting_human'}
                                        class:text-dark={conversation.status ===
                                            'waiting_human'}
                                        class:bg-secondary={conversation.status !==
                                            'waiting_human'}
                                        >{statuses.find(
                                            (item) =>
                                                item.value ===
                                                conversation.status,
                                        )?.label || conversation.status}</span
                                    ></td
                                >
                                <td
                                    >{conversation.channel === 'app'
                                        ? 'App'
                                        : 'Web'}</td
                                >
                                <td
                                    >{conversation.last_message_at
                                        ? new Date(
                                              conversation.last_message_at,
                                          ).toLocaleString()
                                        : '—'}</td
                                >
                                <td
                                    ><Link
                                        class="btn btn-sm btn-outline-primary"
                                        href={show.url(conversation.id)}
                                        aria-label={`Open conversation with ${conversation.contact_name || conversation.customer?.name || 'visitor'}`}
                                        >Open</Link
                                    ></td
                                >
                            </tr>
                        {:else}<tr
                                ><td colspan="5" class="text-center py-5"
                                    >No conversations found.</td
                                ></tr
                            >{/each}
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap gap-2">
                {#each conversations.links || [] as link}
                    {#if link.url}<Link
                            href={link.url}
                            class={`btn btn-sm ${link.active ? 'btn-primary' : 'btn-outline-secondary'}`}
                            >{link.label
                                .replace('&laquo;', '«')
                                .replace('&raquo;', '»')}</Link
                        >{/if}
                {/each}
            </div>
        </div>
    </div>
</AdminLayout>
