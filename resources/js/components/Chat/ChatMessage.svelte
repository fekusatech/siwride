<script module lang="ts">
    export type Message = {
        id: number;
        role: string;
        body: string;
        sender_name?: string | null;
        created_at: string;
        can_rate?: boolean;
        rating?: number | null;
        links?: { label: string; url: string; kind: string }[];
    };
</script>

<script lang="ts">
    let {
        message,
        companyPhone = '',
        locale = 'en',
        rate,
        linkClick,
    }: {
        message: Message;
        companyPhone?: string;
        locale?: string;
        rate?: (id: number, rating: number) => void;
        linkClick?: (id: number, url: string, event: MouseEvent) => void;
    } = $props();

    function allowed(url: string): boolean {
        try {
            const parsed = new URL(url, window.location.origin);
            return (
                !parsed.username &&
                !parsed.password &&
                (parsed.origin === window.location.origin ||
                    (parsed.protocol === 'https:' &&
                        parsed.hostname === 'wa.me' &&
                        !!companyPhone &&
                        parsed.pathname ===
                            '/' + companyPhone.replace(/\D/g, '')))
            );
        } catch {
            return false;
        }
    }

    function parts(line: string) {
        return line.split(
            /(\*\*[^*]+\*\*|\[[^\]]+\]\([^)]+\)|https?:\/\/[^\s<]+)/g,
        );
    }
</script>

<div
    class="flex min-w-0 flex-col gap-1"
    class:items-end={message.role === 'visitor'}
>
    <span class="px-1 text-xs font-medium text-[#695b5d]"
        >{message.role === 'visitor'
            ? locale === 'id'
                ? 'Anda'
                : 'You'
            : message.sender_name ||
              (message.role === 'ai' ? 'Siwi' : 'SIWRIDE')}</span
    >
    <div
        class="max-w-[92%] rounded-2xl border border-[#eadede] px-3.5 py-2.5 text-sm leading-relaxed wrap-anywhere"
        class:bg-white={message.role !== 'visitor'}
        class:bg-[#a91722]={message.role === 'visitor'}
        class:text-white={message.role === 'visitor'}
        class:rounded-tr-sm={message.role === 'visitor'}
        class:rounded-tl-sm={message.role !== 'visitor'}
    >
        {#each message.body.split('\n') as line}
            <div>
                {#each parts(line.replace(/^[-*] /, '• ')) as part}
                    {@const match = part.match(/^\[([^\]]+)\]\(([^)]+)\)$/)}
                    {#if part.startsWith('**') && part.endsWith('**')}
                        <strong>{part.slice(2, -2)}</strong>
                    {:else if match && allowed(match[2])}
                        <a href={match[2]} class="underline">{match[1]}</a>
                    {:else if /^https?:\/\//.test(part) && allowed(part)}
                        <a href={part} class="underline">{part}</a>
                    {:else}
                        {part}
                    {/if}
                {/each}
            </div>
        {/each}
        {#each message.links || [] as link}
            {#if allowed(link.url)}
                <a
                    href={link.url}
                    onclick={(event) =>
                        link.kind === 'booking' &&
                        linkClick?.(message.id, link.url, event)}
                    class="mt-2 block rounded-lg bg-[#a91722] px-3 py-2 text-center font-semibold text-white hover:bg-[#86131d]"
                    >{link.label}</a
                >
            {/if}
        {/each}
    </div>
    {#if message.can_rate && rate}
        <div
            class="flex gap-2"
            aria-label={locale === 'id' ? 'Nilai balasan' : 'Rate response'}
        >
            <button
                type="button"
                aria-label={locale === 'id' ? 'Membantu' : 'Helpful'}
                aria-pressed={message.rating === 1}
                class="grid size-8 place-items-center rounded-lg border border-[#eadede] bg-white text-sm hover:bg-[#fff3f1] aria-pressed:border-[#a91722] aria-pressed:bg-[#fff3f1]"
                onclick={() => rate?.(message.id, 1)}>👍</button
            >
            <button
                type="button"
                aria-label={locale === 'id' ? 'Tidak membantu' : 'Not helpful'}
                aria-pressed={message.rating === -1}
                class="grid size-8 place-items-center rounded-lg border border-[#eadede] bg-white text-sm hover:bg-[#fff3f1] aria-pressed:border-[#a91722] aria-pressed:bg-[#fff3f1]"
                onclick={() => rate?.(message.id, -1)}>👎</button
            >
        </div>
    {/if}
</div>
