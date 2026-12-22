<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { page } from '@inertiajs/svelte';
    import {
        ArrowUp,
        ArrowUpRight,
        Headphones,
        MessageCircle,
        Plus,
        X,
    } from 'lucide-svelte';
    import { config as chatConfig } from '@/routes/chat';
    import { store, rating, linkClick } from '@/routes/chat/messages';
    import {
        show,
        contact,
        close,
        handover,
    } from '@/routes/chat/conversations';
    import { contact as contactPage } from '@/routes';
    import ChatMessage, { type Message } from './ChatMessage.svelte';

    type Config = {
        enabled: boolean;
        locale: string;
        welcome: string;
        quick_questions: string[] | Record<string, string[]>;
        business_hours: string | { start: string; end: string };
        ai_enabled: boolean;
        admin_online?: boolean;
        company_phone?: string;
    };
    type Conversation = {
        id: string;
        status: string;
        assigned_admin_name?: string;
        needs_contact?: boolean;
        show_contact_form?: boolean;
        contact_required?: boolean;
        contact_submitted?: boolean;
        admin_online?: boolean;
    };
    let settings = $state<Config | null>(null);
    let conversation = $state<Conversation | null>(null);
    let messages = $state<Message[]>([]);
    let open = $state(false);
    let input = $state('');
    let pending = $state(false);
    let error = $state('');
    let failedMessage = $state('');
    let visitor = '';
    let refreshing = false;
    let lastRefresh = 0;
    let inputElement = $state<HTMLTextAreaElement>();
    let launcher = $state<HTMLButtonElement>();
    let closeButton = $state<HTMLButtonElement>();
    let panel = $state<HTMLDialogElement>();
    let list = $state<HTMLDivElement>();
    let name = $state('');
    let email = $state('');
    let whatsapp = $state('');
    let contactSaved = $state(false);
    let id = $derived(settings?.locale === 'id');
    let adminOnline = $derived(
        (conversation?.status !== 'closed'
            ? conversation?.admin_online
            : undefined) ??
            settings?.admin_online ??
            false,
    );
    let questions = $derived(
        Array.isArray(settings?.quick_questions)
            ? settings.quick_questions
            : (settings?.quick_questions?.[settings.locale] ?? []),
    );
    let phone = $derived(
        settings?.company_phone ||
            (page.props.settings as { company_phone?: string } | undefined)
                ?.company_phone ||
            '',
    );
    const visitorKey = 'siwride-chat-visitor';
    const conversationKey = 'siwride-chat-conversation';

    async function request<T>(
        route: { url: string; method: string },
        data?: object,
    ): Promise<T> {
        const response = await fetch(route.url, {
            method: route.method.toUpperCase(),
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Chat-Visitor': visitor,
                'X-CSRF-TOKEN':
                    document
                        .querySelector('meta[name="csrf-token"]')
                        ?.getAttribute('content') || '',
            },
            body: data === undefined ? undefined : JSON.stringify(data),
            keepalive:
                route.method === 'post' &&
                data !== undefined &&
                Object.keys(data).length === 0,
        });
        if (!response.ok) throw new Error(String(response.status));
        return response.json().catch(() => null);
    }

    function update(data: { conversation: Conversation; messages: Message[] }) {
        if (!data) return;
        if (conversation && conversation.id !== data.conversation.id)
            messages = [];
        const newMessages = data.messages.some(
            (message) =>
                !messages.some((existing) => existing.id === message.id),
        );
        conversation = data.conversation;
        if (settings && conversation.admin_online !== undefined) {
            settings.admin_online = conversation.admin_online;
        }
        contactSaved = !!conversation.contact_submitted;
        messages = [
            ...new Map(
                [...messages, ...data.messages].map((message) => [
                    message.id,
                    message,
                ]),
            ).values(),
        ];
        if (conversation.status === 'closed')
            localStorage.removeItem(conversationKey);
        else localStorage.setItem(conversationKey, conversation.id);
        if (newMessages)
            void tick().then(() => {
                if (list) list.scrollTop = list.scrollHeight;
            });
    }

    async function refresh(conversationId: string, after?: number) {
        if (refreshing) return;
        refreshing = true;
        lastRefresh = Date.now();
        try {
            const data = await request<{
                conversation: Conversation;
                messages: Message[];
            }>(show(conversationId, { query: after ? { after } : {} }));
            if (
                !pending &&
                localStorage.getItem(conversationKey) === conversationId
            )
                update(data);
        } catch (e) {
            if (
                (e as Error).message === '404' &&
                localStorage.getItem(conversationKey) === conversationId
            ) {
                localStorage.removeItem(conversationKey);
                conversation = null;
                messages = [];
            }
        } finally {
            refreshing = false;
        }
    }

    async function refreshConfig() {
        try {
            settings = await request<Config>(chatConfig());
        } catch {
            // Keep the last available configuration during a temporary outage.
        }
    }

    onMount(() => {
        visitor =
            localStorage.getItem(visitorKey) ||
            Array.from(crypto.getRandomValues(new Uint8Array(32)), (byte) =>
                byte.toString(16).padStart(2, '0'),
            ).join('');
        localStorage.setItem(visitorKey, visitor);
        void refreshConfig();
        const timer = setInterval(() => {
            if (
                open &&
                !document.hidden &&
                !pending &&
                conversation &&
                conversation.status !== 'closed' &&
                Date.now() - lastRefresh >=
                    (conversation.status === 'ai' ? 12000 : 3000)
            ) {
                void refresh(conversation.id, messages.at(-1)?.id);
            }
        }, 3000);
        const configurationTimer = setInterval(() => {
            if (
                open &&
                !document.hidden &&
                !pending &&
                (!conversation || conversation.status === 'closed')
            ) {
                void refreshConfig();
            }
        }, 15000);
        return () => {
            clearInterval(timer);
            clearInterval(configurationTimer);
        };
    });

    async function toggle() {
        open = !open;
        if (open) {
            if (!conversation || conversation.status === 'closed')
                void refreshConfig();
            await tick();
            panel?.showModal();
            if (matchMedia('(pointer: coarse)').matches) closeButton?.focus();
            else inputElement?.focus();
            const existing = localStorage.getItem(conversationKey);
            if (existing && !pending)
                await refresh(
                    existing,
                    conversation ? messages.at(-1)?.id : undefined,
                );
        } else {
            await tick();
            launcher?.focus();
        }
    }

    async function send(body = input) {
        if (pending || !body.trim() || body.length > 1000) return;
        pending = true;
        error = '';
        failedMessage = '';
        if (conversation?.status === 'closed') {
            conversation = null;
            messages = [];
        }
        input = '';
        try {
            update(
                await request(store(), {
                    conversation_id: conversation?.id,
                    body: body.trim(),
                    page: window.location.pathname,
                    locale_hint: id ? 'id' : 'en',
                }),
            );
        } catch {
            error = id
                ? 'Pesan gagal dikirim.'
                : 'Unable to send your message.';
            failedMessage = body;
        } finally {
            pending = false;
        }
    }

    async function newChat() {
        if (pending) return;
        try {
            if (conversation && conversation.status !== 'closed')
                await request(close(conversation.id), {});
            localStorage.removeItem(conversationKey);
            conversation = null;
            messages = [];
            contactSaved = false;
            error = '';
            failedMessage = '';
        } catch {
            error = id ? 'Tidak dapat menutup chat.' : 'Unable to close chat.';
        }
    }

    async function human() {
        if (pending || !conversation) return;
        pending = true;
        try {
            update(await request(handover(conversation.id), {}));
        } catch {
            error = id
                ? 'Gagal menghubungkan tim.'
                : 'Unable to connect to the team.';
        } finally {
            pending = false;
        }
    }

    async function saveContact(event: SubmitEvent) {
        event.preventDefault();
        if (!conversation || (!email && !whatsapp)) return;
        try {
            await request(contact(conversation.id), {
                name,
                email: email || null,
                whatsapp: whatsapp || null,
            });
            contactSaved = true;
        } catch {
            error = id
                ? 'Gagal menyimpan kontak.'
                : 'Unable to save contact details.';
        }
    }

    async function rate(id: number, value: number) {
        try {
            await request(rating(id), { rating: value });
            messages = messages.map((message) =>
                message.id === id ? { ...message, rating: value } : message,
            );
        } catch {
            error = 'Unable to save rating.';
        }
    }

    async function track(id: number, url: string, event: MouseEvent) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            void request(linkClick(id), {}).catch(() => {});
            return;
        }
        event.preventDefault();
        try {
            await request(linkClick(id), {});
        } catch {
            // Booking remains available if click tracking fails.
        } finally {
            window.location.assign(url);
        }
    }
</script>

{#snippet mascot()}
    <img
        src="/assets/images/siwi-chat-avatar.webp"
        alt=""
        width="44"
        height="44"
        class="size-11 shrink-0 rounded-full border border-white/25 object-cover"
    />
{/snippet}

{#if settings?.enabled}
    <button
        bind:this={launcher}
        type="button"
        onclick={toggle}
        aria-label={id ? 'Buka chat dengan Siwi' : 'Open chat with Siwi'}
        aria-expanded={open}
        aria-controls={open ? 'siwride-chat-panel' : undefined}
        class="fixed right-4 z-[1000] flex items-center gap-2.5 rounded-full! border border-white/15 bg-[#1c1718] p-1.5 pr-4 text-white shadow-[0_8px_28px_rgba(40,15,18,0.24)] hover:bg-[#392326] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#a91722] sm:bottom-6 sm:right-6"
        class:bottom-24={page.url.includes('/checkout') ||
            page.url.includes('/booking')}
        class:bottom-4={!page.url.includes('/checkout') &&
            !page.url.includes('/booking')}
    >
        {@render mascot()}
        <span
            class="font-(family-name:--travhub-heading-font) text-sm font-semibold"
            >{id ? 'Chat dengan Siwi' : 'Chat with Siwi'}</span
        >
        <MessageCircle
            size={16}
            aria-hidden="true"
            class="hidden text-[#ffaaa4] sm:block"
        />
    </button>
    {#if open}
        <dialog
            bind:this={panel}
            oncancel={(event) => {
                event.preventDefault();
                void toggle();
            }}
            id="siwride-chat-panel"
            aria-label="Siwride live chat"
            class="fixed inset-0 m-0 h-dvh w-full max-h-none max-w-none flex-col overflow-hidden p-0 open:flex backdrop:bg-black/20 bg-[#fcfaf9] text-[#241b1d] shadow-[0_24px_70px_rgba(36,15,18,0.25)] sm:inset-auto sm:right-6 sm:bottom-6 sm:h-[min(680px,calc(100dvh-7.5rem))] sm:w-[414px] sm:rounded-[24px] sm:border sm:border-[#eadede]"
        >
            <header
                class="flex shrink-0 items-center gap-3 border-b border-white/10 bg-linear-to-br from-[#1c1718] via-[#2c1a1e] to-[#5b1f26] px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-4 text-white"
            >
                {@render mascot()}
                <div class="min-w-0 flex-1">
                    <h2
                        class="m-0 font-(family-name:--travhub-heading-font) text-lg font-semibold text-white"
                    >
                        Siwi
                    </h2>
                    <p class="m-0 text-xs text-[#fae1de]">
                        {id ? 'Asisten AI SIWRIDE' : 'SIWRIDE AI assistant'}
                    </p>
                    <p
                        role="status"
                        class="m-0 mt-1 flex items-center gap-1.5 text-xs text-[#fae1de]"
                    >
                        <span
                            aria-hidden="true"
                            class="size-2 shrink-0 rounded-full"
                            class:bg-emerald-400={adminOnline}
                            class:bg-slate-400={!adminOnline}
                        ></span>
                        {adminOnline
                            ? id
                                ? 'Tim SIWRIDE online'
                                : 'SIWRIDE team online'
                            : id
                              ? 'Tim SIWRIDE offline'
                              : 'SIWRIDE team offline'}
                    </p>
                </div>
                <button
                    type="button"
                    title={id ? 'Mulai chat baru' : 'Start a new chat'}
                    aria-label={id ? 'Mulai chat baru' : 'Start a new chat'}
                    class="grid size-11 place-items-center rounded-xl text-white hover:bg-white/15 focus-visible:outline-white disabled:opacity-50"
                    disabled={pending || !conversation}
                    onclick={newChat}><Plus size={20} /></button
                >
                <button
                    bind:this={closeButton}
                    type="button"
                    aria-label={id ? 'Tutup chat' : 'Close chat'}
                    class="grid size-11 place-items-center rounded-xl text-white hover:bg-white/15 focus-visible:outline-white"
                    onclick={toggle}
                >
                    <X size={21} />
                </button>
            </header>
            {#if conversation?.status === 'waiting_human' || conversation?.status === 'human'}
                <div
                    role="status"
                    class="flex shrink-0 items-center gap-2 border-b border-[#f0ded5] bg-[#fff1e9] px-4 py-2.5 text-sm text-[#783927]"
                >
                    <Headphones size={16} aria-hidden="true" />
                    {conversation.status === 'human'
                        ? (id ? 'Terhubung dengan ' : 'Connected with ') +
                          (conversation.assigned_admin_name || 'Siwride')
                        : id
                          ? 'Menunggu tim SIWRIDE'
                          : 'Waiting for the SIWRIDE team'}
                </div>
            {/if}
            <div
                bind:this={list}
                role="log"
                aria-live="polite"
                class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain px-4 py-5 sm:px-5"
            >
                {#if !messages.length}
                    <div
                        class="rounded-2xl border border-[#f2dcd8] bg-linear-to-br from-white to-[#fff0ec] px-4 py-4"
                    >
                        <p
                            class="mb-1 font-(family-name:--travhub-heading-font) text-base font-semibold text-[#411c22]"
                        >
                            {id
                                ? 'Mau ke mana di Bali?'
                                : 'Where are you headed in Bali?'}
                        </p>
                        <p class="m-0 text-sm leading-relaxed text-[#645458]">
                            {settings.welcome}
                        </p>
                    </div>
                    {#if questions.length}
                        <div class="grid gap-2">
                            {#each questions as question}
                                <button
                                    type="button"
                                    class="flex min-h-11 items-center justify-between gap-3 rounded-xl! border border-[#eadede] bg-white px-3.5 py-2 text-left text-sm font-medium text-[#4a282d] hover:border-[#c26063] hover:bg-[#fff3f1] focus-visible:outline-[#a91722] disabled:opacity-50"
                                    disabled={pending}
                                    onclick={() => send(question)}
                                    ><span>{question}</span><ArrowUpRight
                                        size={15}
                                        class="shrink-0 text-[#a91722]"
                                        aria-hidden="true"
                                    /></button
                                >
                            {/each}
                        </div>
                    {/if}
                {/if}
                {#each messages as message (message.id)}
                    <ChatMessage
                        {message}
                        locale={settings.locale}
                        companyPhone={phone}
                        {rate}
                        linkClick={track}
                    />
                {/each}
                {#if pending}
                    <p
                        class="w-fit rounded-xl border border-[#eadede] bg-white px-3 py-2 text-sm text-[#645458] motion-safe:animate-pulse"
                    >
                        {id ? 'Siwi sedang mengetik...' : 'Siwi is typing...'}
                    </p>
                {/if}
                {#if conversation && (conversation.needs_contact || conversation.show_contact_form || conversation.contact_required) && !contactSaved}
                    <form
                        class="flex flex-col gap-2 rounded-2xl border border-[#eadede] bg-white p-4 text-sm"
                        onsubmit={saveContact}
                    >
                        <p>
                            {id
                                ? 'Tinggalkan kontak agar tim dapat menghubungi Anda.'
                                : 'Leave your contact details so our team can follow up.'}
                        </p>
                        <input
                            placeholder={id ? 'Nama' : 'Name'}
                            aria-label={id ? 'Nama' : 'Name'}
                            autocomplete="name"
                            class="min-h-11 rounded-lg border border-[#d9cbcc] px-3 text-base focus-visible:outline-[#a91722]"
                            bind:value={name}
                            required
                        />
                        <input
                            type="email"
                            placeholder="Email"
                            aria-label="Email"
                            autocomplete="email"
                            class="min-h-11 rounded-lg border border-[#d9cbcc] px-3 text-base focus-visible:outline-[#a91722]"
                            bind:value={email}
                            required={!whatsapp}
                        />
                        <input
                            type="tel"
                            placeholder="WhatsApp"
                            aria-label="WhatsApp"
                            autocomplete="tel"
                            class="min-h-11 rounded-lg border border-[#d9cbcc] px-3 text-base focus-visible:outline-[#a91722]"
                            bind:value={whatsapp}
                            required={!email}
                        />
                        <button
                            class="min-h-11 rounded-lg bg-[#a91722] px-3 text-white hover:bg-[#86131d]"
                            type="submit"
                            >{id ? 'Simpan kontak' : 'Save contact'}</button
                        >
                    </form>
                {/if}
                {#if error}
                    <div
                        role="alert"
                        class="rounded bg-red-50 p-3 text-sm text-red-900"
                    >
                        {error}
                        {#if failedMessage}<button
                                class="underline"
                                onclick={() => send(failedMessage)}
                                >{id ? 'Coba lagi' : 'Try again'}</button
                            >{/if}
                        <a href={contactPage.url()} class="underline"
                            >{id ? 'Kontak' : 'Contact'}</a
                        >
                    </div>
                {/if}
            </div>
            <div
                class="shrink-0 border-t border-[#eadede] bg-white px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"
            >
                <form
                    class="flex items-end gap-2 rounded-2xl border border-[#d9cbcc] bg-[#fcfaf9] p-1.5 focus-within:border-[#b74248]"
                    onsubmit={(event) => {
                        event.preventDefault();
                        void send();
                    }}
                >
                    <textarea
                        bind:this={inputElement}
                        bind:value={input}
                        aria-label={id ? 'Pesan' : 'Message'}
                        placeholder={id
                            ? 'Tulis pesan untuk Siwi...'
                            : 'Message Siwi...'}
                        onkeydown={(event) => {
                            if (
                                event.key === 'Enter' &&
                                !event.shiftKey &&
                                !event.isComposing &&
                                matchMedia('(pointer: fine)').matches
                            ) {
                                event.preventDefault();
                                void send();
                            }
                        }}
                        maxlength="1000"
                        rows="2"
                        class="min-h-11 min-w-0 flex-1 resize-none border-0 bg-transparent px-2 py-1 text-base leading-5 text-[#241b1d] placeholder:text-[#796c6e] focus:outline-none"
                    ></textarea>
                    <button
                        type="submit"
                        aria-label={id ? 'Kirim pesan' : 'Send message'}
                        disabled={pending || !input.trim()}
                        class="grid size-11 shrink-0 place-items-center rounded-xl! bg-[#a91722] text-white hover:bg-[#86131d] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a91722] disabled:bg-[#e8d5d5] disabled:text-[#826166]"
                        ><ArrowUp size={21} /></button
                    >
                </form>
                <div
                    class="mt-2 flex flex-wrap items-center justify-between gap-x-2 text-xs leading-relaxed text-[#695b5d]"
                >
                    <span
                        >{id
                            ? 'Percakapan dapat dijawab AI dan disimpan.'
                            : 'Chat may be answered by AI and stored.'}</span
                    >
                    {#if input.length >= 800}
                        <span>{input.length}/1000</span>
                    {:else if conversation?.status === 'ai'}
                        <button
                            type="button"
                            class="inline-flex min-h-8 items-center gap-1 font-semibold text-[#a91722] hover:underline"
                            disabled={pending}
                            onclick={human}
                        >
                            <Headphones size={14} aria-hidden="true" />
                            {id ? 'Hubungi tim' : 'Talk to our team'}
                        </button>
                    {/if}
                </div>
            </div>
        </dialog>
    {/if}
{/if}
