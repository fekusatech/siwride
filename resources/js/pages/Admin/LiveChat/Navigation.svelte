<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import { index, usage } from '@/routes/admin/live-chat';
    import { edit } from '@/routes/admin/live-chat/settings';

    let { active }: { active: 'inbox' | 'usage' | 'settings' } = $props();

    const links = [
        { id: 'inbox', label: 'Inbox', href: index.url() },
        { id: 'usage', label: 'AI Usage', href: usage.url() },
        { id: 'settings', label: 'Settings', href: edit.url() },
    ];
</script>

<div class="pt-4">
    <h1 class="h3 mb-3">Live Chat</h1>
    <nav aria-label="Live Chat" class="nav nav-tabs mb-4">
        {#each links as link (link.id)}
            <Link
                href={link.href}
                class={`nav-link ${active === link.id ? 'active' : ''}`}
                aria-current={active === link.id ? 'page' : undefined}
                >{link.label}</Link
            >
        {/each}
    </nav>
</div>
