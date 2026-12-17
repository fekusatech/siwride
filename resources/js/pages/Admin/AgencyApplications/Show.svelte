<script lang="ts">
    import { Link, router, useForm, page, usePoll } from '@inertiajs/svelte';
    import { untrack, tick } from 'svelte';
    import {
        index,
        requestChanges,
        note,
        retry,
    } from '@/actions/App/Http/Controllers/Admin/AgencyApplicationController';
    import {
        approve,
        reject,
        document as documentRoute,
    } from '@/actions/App/Http/Controllers/Admin/PartnerController';
    import AppHead from '@/components/AppHead.svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    type Change = { field: string; message: string };
    type Review = {
        id: number;
        action: string;
        actor: string;
        application_version: number;
        from_status: string | null;
        to_status: string;
        reason: string | null;
        requested_changes: Change[] | null;
        changed_fields: string[] | null;
        created_at: string;
        notification_status: string | null;
        notification_attempts: number;
        notification_error: string | null;
        can_retry: boolean;
    };
    type Application = {
        id: number;
        name: string;
        email: string;
        phone: string;
        status: string;
        application_version: number;
        submitted_at: string | null;
        created_at: string;
        account: { name: string; email: string } | null;
        contact_name: string;
        business_address: string;
        operating_city: string;
        description: string | null;
        nik: string | null;
        nib: string | null;
        npwp: string | null;
        rejection_reason: string | null;
        requested_changes: Change[] | null;
    };
    let {
        application,
        documents,
        fields,
        reviews,
    }: {
        application: Application;
        documents: { field: string; exists: boolean; mime: string | null }[];
        fields: Record<string, string>;
        reviews: Review[];
    } = $props();
    let decision = $state<'approve' | 'reject' | 'request_changes' | null>(
        null,
    );
    let notificationRefreshing = $state(false);
    let decisionPanel: HTMLElement;
    const waitingForNotification = $derived(
        reviews.some((review) => review.notification_status === 'pending'),
    );
    const returnUrl = $derived.by(() => {
        const params = new URLSearchParams(page.url.split('?')[1] ?? '');
        const query: Record<string, string> = {};
        const status = params.get('list_status') ?? '';
        const search = params.get('list_search') ?? '';
        const listPage = params.get('list_page') ?? '';

        if (
            ['pending', 'changes_requested', 'rejected', 'active'].includes(
                status,
            )
        ) {
            query.status = status;
        }

        if (search) {
            query.search = search.slice(0, 255);
        }

        if (/^[1-9]\d*$/.test(listPage)) {
            query.page = listPage;
        }

        return index.url({ query });
    });
    const notificationReloadOptions = {
        only: ['reviews'],
        preserveScroll: true,
        onBefore: () =>
            decision === null &&
            !form.processing &&
            !notes.processing &&
            retrying === null &&
            !notificationRefreshing,
        onStart: () => {
            notificationRefreshing = true;
        },
        onFinish: () => {
            notificationRefreshing = false;
        },
    };
    const notificationPoll = usePoll(3000, notificationReloadOptions, {
        autoStart: false,
    });
    $effect(() => {
        if (waitingForNotification) {
            notificationPoll.start();
        } else {
            notificationPoll.stop();
        }
    });
    function refreshNotifications() {
        router.reload(notificationReloadOptions);
    }
    function jumpToDecision(event: MouseEvent) {
        event.preventDefault();
        decisionPanel.scrollIntoView({
            block: 'start',
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)')
                .matches
                ? 'auto'
                : 'smooth',
        });
        decisionPanel.focus({ preventScroll: true });
    }
    let selected = $state<string[]>([]);
    let retrying = $state<number | null>(null);
    let failedDocuments = $state<string[]>([]);
    const notificationLabels: Record<string, string> = {
        pending: 'Waiting for processing',
        sent: 'Accepted by WhatsApp provider (delivery/read not confirmed)',
        failed: 'Failed — retry available for the latest decision',
        skipped: 'Not sent',
    };
    let instructions = $state<Record<string, string>>({});
    let dialog: HTMLDialogElement;
    let previewDialog: HTMLDialogElement;
    let preview = $state<{ field: string; mime: string | null } | null>(null);
    const form = useForm({
        application_version: untrack(() => application.application_version),
        rejection_reason: '',
        requested_changes: [] as Change[],
    });
    const notes = useForm({
        application_version: untrack(() => application.application_version),
        note: '',
    });
    const pageErrors = $derived(
        (page.props.errors ?? {}) as Record<string, string>,
    );
    const flash = $derived(
        (page.props.flash ?? {}) as { success?: string; error?: string },
    );
    const labels: Record<string, string> = {
        pending: 'Pending review',
        active: 'Approved',
        rejected: 'Rejected',
        changes_requested: 'Changes requested',
    };
    const actions: Record<string, string> = {
        submitted: 'Application submitted',
        resubmitted: 'Corrections submitted',
        approve: 'Approved',
        reject: 'Rejected',
        request_changes: 'Corrections requested',
        reopened: 'Application reopened',
        note: 'Internal note',
    };
    function date(value: string) {
        return (
            new Intl.DateTimeFormat('en-GB', {
                dateStyle: 'medium',
                timeStyle: 'short',
                timeZone: 'Asia/Jakarta',
            }).format(new Date(value)) + ' WIB'
        );
    }
    function openDecision(action: typeof decision) {
        decision = action;
        form.clearErrors();
        selected = [];
        instructions = {};
        form.rejection_reason = '';
        dialog.showModal();
    }
    function submit(event: SubmitEvent) {
        event.preventDefault();
        form.application_version = application.application_version;
        form.transform(() => ({
            application_version: application.application_version,
            ...(decision === 'reject'
                ? { rejection_reason: form.rejection_reason }
                : {}),
            ...(decision === 'request_changes'
                ? {
                      requested_changes: selected.map((field) => ({
                          field,
                          message: instructions[field] ?? '',
                      })),
                  }
                : {}),
        }));
        const endpoint =
            decision === 'approve'
                ? approve
                : decision === 'reject'
                  ? reject
                  : requestChanges;
        form.patch(endpoint.url(application.id), {
            preserveScroll: true,
            onSuccess: () => dialog.close(),
            onError: async () => {
                await tick();
                dialog.querySelector<HTMLElement>('[role=alert]')?.focus();
            },
        });
    }
    function retryNotification(reviewId: number) {
        if (retrying !== null) {
            return;
        }

        retrying = reviewId;
        router.post(
            retry.url({ partner: application.id, review: reviewId }),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    retrying = null;
                },
            },
        );
    }
    function addNote(event: SubmitEvent) {
        event.preventDefault();
        notes.application_version = application.application_version;
        notes.post(note.url(application.id), {
            preserveScroll: true,
            onSuccess: () => notes.reset('note'),
        });
    }
    function viewDocument(document: { field: string; mime: string | null }) {
        preview = document;
        previewDialog.showModal();
    }
</script>

<AppHead title={`Review ${application.name}`} />
<AdminLayout>
    <div class="review-page">
        <header>
            <div>
                <Link href={returnUrl} class="back">← Agency Applications</Link>
                <h1>{application.name}</h1>
                <p>
                    Application #{application.id} · Version {application.application_version}
                    · {labels[application.status]}
                </p>
            </div>
            <span class="status-badge">{labels[application.status]}</span>
        </header>
        <a
            class="decision-shortcut"
            href="#review-decision"
            onclick={jumpToDecision}>Jump to review decision ↓</a
        >
        {#if flash.success}<p class="alert alert-success" role="status">
                {flash.success}
            </p>{/if}
        {#each Object.entries(pageErrors) as [field, error] (field)}<p
                class="error"
                role="alert"
            >
                {error}
            </p>{/each}
        <div class="review-grid">
            <div class="review-main">
                <section class="review-panel">
                    <h2>Application details</h2>
                    <p class="muted">
                        Last submitted {date(
                            application.submitted_at ?? application.created_at,
                        )}
                    </p>
                    <h3>Owner account</h3>
                    <dl>
                        <div>
                            <dt>Name</dt>
                            <dd>
                                {application.account?.name ?? 'Unavailable'}
                            </dd>
                        </div>
                        <div>
                            <dt>Account email</dt>
                            <dd>
                                {application.account?.email ?? 'Unavailable'}
                            </dd>
                        </div>
                    </dl>
                    <h3>Business and responsible person</h3>
                    <dl>
                        {#each [['Business name', application.name], ['Description', application.description], ['Business address', application.business_address], ['Operating city / regency', application.operating_city], ['Responsible person', application.contact_name], ['Business email', application.email], ['WhatsApp', application.phone]] as [label, value] (label)}<div
                            >
                                <dt>{label}</dt>
                                <dd>{value || '—'}</dd>
                            </div>{/each}
                    </dl>
                </section>
                <section class="review-panel">
                    <h2>Business documents</h2>
                    <p class="muted">
                        Compare each registration number with its document.
                    </p>
                    <div class="document-grid">
                        {#each documents as document (document.field)}{@const number =
                                document.field === 'nik_image'
                                    ? 'nik'
                                    : document.field === 'nib_document'
                                      ? 'nib'
                                      : 'npwp'}
                            <article class="document-card">
                                <h3>{fields[document.field]}</h3>
                                <p class="document-number">
                                    {application[number] ||
                                        'Number not provided'}
                                </p>
                                {#if document.exists && !failedDocuments.includes(document.field)}{#if document.mime?.startsWith('image/')}<button
                                            class="image-preview"
                                            onclick={() =>
                                                viewDocument(document)}
                                            aria-label={`Enlarge ${fields[document.field]}`}
                                            ><img
                                                src={documentRoute.url(
                                                    {
                                                        partner: application.id,
                                                        document:
                                                            document.field,
                                                    },
                                                    {
                                                        query: {
                                                            preview: true,
                                                        },
                                                    },
                                                )}
                                                alt={fields[document.field]}
                                                onerror={() => {
                                                    failedDocuments = [
                                                        ...failedDocuments,
                                                        document.field,
                                                    ];
                                                }}
                                            /></button
                                        >{:else}<iframe
                                            src={documentRoute.url(
                                                {
                                                    partner: application.id,
                                                    document: document.field,
                                                },
                                                { query: { preview: true } },
                                            )}
                                            title={fields[document.field]}
                                        ></iframe>{/if}
                                    <div class="document-actions">
                                        <button
                                            class="btn btn-sm btn-outline-primary"
                                            onclick={() =>
                                                viewDocument(document)}
                                            >Open preview</button
                                        ><a
                                            class="btn btn-sm btn-light"
                                            href={documentRoute.url({
                                                partner: application.id,
                                                document: document.field,
                                            })}>Download</a
                                        >
                                    </div>{:else}<p
                                        class="missing"
                                        role="status"
                                    >
                                        Document unavailable or preview could
                                        not be loaded. You may request a
                                        replacement; approval remains the
                                        admin’s decision.
                                    </p>{/if}
                            </article>{/each}
                    </div>
                </section>
                <section class="review-panel">
                    <h2>Review history</h2>
                    <div class="notification-refresh">
                        <p class="muted" role="status">
                            {notificationRefreshing
                                ? 'Updating notification status…'
                                : waitingForNotification
                                  ? 'Notification status updates automatically while waiting for processing.'
                                  : 'Notification status is up to date with the last refresh.'}
                        </p>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary"
                            disabled={notificationRefreshing ||
                                form.processing ||
                                notes.processing ||
                                retrying !== null ||
                                decision !== null}
                            onclick={refreshNotifications}
                            >Refresh notifications</button
                        >
                    </div>
                    <p class="muted">
                        History records events after this review workflow was
                        introduced. Earlier decisions may not be recorded.
                    </p>
                    <ol class="history">
                        {#each reviews as review (review.id)}<li>
                                <div class="history-title">
                                    <strong
                                        >{actions[review.action] ??
                                            review.action}</strong
                                    ><span
                                        >Version {review.application_version}</span
                                    >
                                </div>
                                <small
                                    >{review.actor} · {date(
                                        review.created_at,
                                    )}</small
                                >{#if review.reason}<p class="review-text">
                                        {review.reason}
                                    </p>{/if}{#if review.requested_changes}<ul>
                                        {#each review.requested_changes as change (change.field)}<li
                                            >
                                                <strong
                                                    >{fields[
                                                        change.field
                                                    ]}</strong
                                                >: {change.message}
                                            </li>{/each}
                                    </ul>{/if}{#if review.changed_fields?.length}<p
                                    >
                                        Updated: {review.changed_fields
                                            .map(
                                                (field) =>
                                                    fields[field] ?? field,
                                            )
                                            .join(', ')}
                                    </p>{/if}{#if review.notification_status}<div
                                        class="notification"
                                    >
                                        <span
                                            >WhatsApp: {notificationLabels[
                                                review.notification_status
                                            ] ?? review.notification_status}
                                            · {review.notification_attempts} attempts</span
                                        >{#if review.notification_error}<small
                                                >{review.notification_error}</small
                                            >{/if}{#if review.can_retry}<button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                disabled={retrying !== null}
                                                onclick={() =>
                                                    retryNotification(
                                                        review.id,
                                                    )}
                                                >Retry notification</button
                                            >{/if}
                                    </div>{/if}
                            </li>{:else}<li>
                                No review events recorded yet.
                            </li>{/each}
                    </ol>
                </section>
            </div>
            <aside
                class="review-panel decision-panel"
                id="review-decision"
                aria-labelledby="review-decision-heading"
                tabindex="-1"
                bind:this={decisionPanel}
            >
                <h2 id="review-decision-heading">Review decision</h2>
                {#if application.status === 'pending'}<p>
                        Review the business details and supporting documents
                        before making a decision.
                    </p>
                    <button
                        class="btn btn-success w-100"
                        onclick={() => openDecision('approve')}
                        >Approve agency</button
                    ><button
                        class="btn btn-outline-primary w-100"
                        onclick={() => openDecision('request_changes')}
                        >Request changes</button
                    ><button
                        class="btn btn-outline-danger w-100"
                        onclick={() => openDecision('reject')}
                        >Reject application</button
                    >{:else if application.status === 'rejected'}<p>
                        {application.rejection_reason}
                    </p>
                    <button
                        class="btn btn-outline-primary w-100"
                        onclick={() => openDecision('request_changes')}
                        >Reopen and request changes</button
                    >{:else if application.status === 'changes_requested'}<p>
                        Waiting for the agency owner to submit the requested
                        corrections.
                    </p>
                    {#each application.requested_changes ?? [] as change (change.field)}<div
                            class="requested-item"
                        >
                            <strong>{fields[change.field]}</strong>
                            <p>{change.message}</p>
                        </div>{/each}{:else}<p>
                        This agency is approved. Further operational changes are
                        outside this application review.
                    </p>{/if}
                <form onsubmit={addNote} class="note-form">
                    <label for="internal-note">Internal note</label>
                    <p class="muted">Visible to admins only.</p>
                    <textarea
                        id="internal-note"
                        bind:value={notes.note}
                        rows="4"
                        maxlength="2000"
                        required

                    ></textarea>{#each Object.values(notes.errors) as error (error)}<p
                            class="error"
                            role="alert"
                        >
                            {error}
                        </p>{/each}<button
                        class="btn btn-outline-secondary"
                        disabled={notes.processing}>Add note</button
                    >
                </form>
            </aside>
        </div>
    </div>
    <dialog
        bind:this={dialog}
        aria-labelledby="decision-title"
        onclose={() => (decision = null)}
        oncancel={(event) => {
            if (form.processing) {
                event.preventDefault();
            }
        }}
    >
        <form onsubmit={submit}>
            <div class="dialog-heading">
                <h2 id="decision-title">
                    {decision === 'approve'
                        ? 'Approve agency'
                        : decision === 'reject'
                          ? 'Reject application'
                          : 'Request corrections'}
                </h2>
                <button
                    type="button"
                    class="close-dialog"
                    aria-label="Close decision dialog"
                    disabled={form.processing}
                    onclick={() => dialog.close()}>×</button
                >
            </div>
            {#if decision === 'approve'}<p>
                    The agency will be approved and its portal menus unlocked.
                    Features marked coming soon remain unavailable.
                </p>{:else if decision === 'reject'}<label
                    for="rejection-reason">Reason shown to the agency</label
                ><textarea
                    id="rejection-reason"
                    bind:value={form.rejection_reason}
                    maxlength="2000"
                    rows="5"
                    required
                ></textarea>{:else}<p>
                    Select only the details that need correction. The agency can
                    edit those fields only.
                </p>
                {#each Object.entries(fields) as [field, label] (field)}<div
                        class="correction-option"
                    >
                        <label
                            ><input
                                type="checkbox"
                                value={field}
                                bind:group={selected}
                            />{label}</label
                        >{#if selected.includes(field)}<label
                                class="instruction-label"
                                for={`instruction-${field}`}
                                >What needs to change?</label
                            ><textarea
                                id={`instruction-${field}`}
                                bind:value={instructions[field]}
                                maxlength="2000"
                                rows="2"
                                required
                            ></textarea>{/if}
                    </div>{/each}{/if}
            {#each Object.entries(form.errors) as [field, error] (field)}<p
                    class="error"
                    role="alert"
                    tabindex="-1"
                >
                    {error}
                </p>{/each}
            <div class="dialog-actions">
                <button
                    type="button"
                    class="btn btn-light"
                    disabled={form.processing}
                    onclick={() => dialog.close()}>Cancel</button
                ><button
                    class="btn btn-primary"
                    disabled={form.processing ||
                        (decision === 'request_changes' && !selected.length)}
                    >{form.processing ? 'Saving…' : 'Confirm decision'}</button
                >
            </div>
        </form>
    </dialog>
    <dialog
        bind:this={previewDialog}
        class="document-dialog"
        aria-label="Document preview"
        onclose={() => (preview = null)}
    >
        <button class="btn btn-light mb-3" onclick={() => previewDialog.close()}
            >Close preview</button
        >{#if preview}{#if preview.mime?.startsWith('image/')}<img
                    src={documentRoute.url(
                        { partner: application.id, document: preview.field },
                        { query: { preview: true } },
                    )}
                    alt={fields[preview.field]}
                />{:else}<iframe
                    src={documentRoute.url(
                        { partner: application.id, document: preview.field },
                        { query: { preview: true } },
                    )}
                    title={fields[preview.field]}
                ></iframe>{/if}{/if}
    </dialog>
</AdminLayout>

<style>
    .decision-shortcut {
        display: none;
    }
    .decision-panel {
        scroll-margin-top: 100px;
    }
    .decision-panel:focus-visible {
        outline: 2px solid #315e64;
        outline-offset: 4px;
    }
    .notification-refresh {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px;
    }
    .notification-refresh p {
        margin: 0;
    }
    .review-page {
        padding: 24px 0;
        color: #25313d;
    }
    header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        margin-bottom: 28px;
    }
    h1 {
        font-size: 28px;
        margin: 16px 0 8px;
        overflow-wrap: anywhere;
    }
    header p,
    .muted {
        color: #62717d;
        font-size: 14px;
        line-height: 1.7;
    }
    .review-page :global(.back) {
        color: #315e64;
        text-decoration: none;
    }
    .status-badge {
        background: #fff;
        border: 1px solid #dce4e9;
        padding: 10px 14px;
        border-radius: 8px;
        white-space: nowrap;
    }
    .review-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 330px;
        gap: 24px;
        align-items: start;
    }
    .review-main {
        display: grid;
        gap: 24px;
        min-width: 0;
    }
    .review-panel {
        padding: 28px;
        background: #fff;
        border: 1px solid #e0e6eb;
        border-radius: 12px;
        box-shadow: 0 4px 20px #1d354710;
        min-width: 0;
    }
    h2 {
        font-size: 21px;
        margin: 0 0 12px;
    }
    h3 {
        font-size: 17px;
        margin: 24px 0 14px;
    }
    p {
        line-height: 1.7;
        overflow-wrap: anywhere;
    }
    dl {
        margin: 0;
        display: grid;
        gap: 16px;
    }
    dl > div {
        display: grid;
        grid-template-columns: 170px minmax(0, 1fr);
        gap: 20px;
    }
    dt {
        color: #61717e;
        font-weight: 400;
    }
    dd {
        margin: 0;
        overflow-wrap: anywhere;
        white-space: pre-wrap;
    }
    .document-grid {
        display: grid;
        gap: 20px;
    }
    .document-card {
        padding: 20px;
        border: 1px solid #e0e6eb;
        border-radius: 8px;
    }
    .document-card h3 {
        margin-top: 0;
    }
    .document-number {
        font-size: 17px;
        font-weight: 600;
    }
    .image-preview {
        padding: 0;
        background: #f4f6f8;
        border: 0;
        width: 100%;
        cursor: zoom-in;
    }
    .image-preview img {
        width: 100%;
        height: 240px;
        object-fit: contain;
    }
    iframe {
        border: 1px solid #dce4e9;
        width: 100%;
        height: 300px;
    }
    .document-actions {
        display: flex;
        gap: 12px;
        margin-top: 16px;
    }
    .missing,
    .error {
        color: #a32935;
        background: #fff5f5;
        padding: 12px;
        border-radius: 6px;
    }
    .history {
        list-style: none;
        padding: 0;
        margin: 20px 0 0;
    }
    .history > li {
        padding: 20px 0;
        border-top: 1px solid #e0e6eb;
    }
    .history-title {
        display: flex;
        justify-content: space-between;
        gap: 12px;
    }
    .history small {
        display: block;
        color: #62717d;
        margin: 6px 0;
    }
    .review-text,
    .requested-item p,
    .history ul {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .history ul {
        padding-left: 20px;
    }
    .notification {
        padding: 12px;
        border: 1px solid #dce4e9;
        border-radius: 6px;
        margin-top: 12px;
        font-size: 13px;
    }
    .notification button {
        margin-top: 8px;
    }
    .decision-panel > button {
        margin-top: 12px;
    }
    .note-form {
        border-top: 1px solid #e0e6eb;
        padding-top: 24px;
        margin-top: 28px;
    }
    label {
        display: block;
        font-weight: 600;
        margin-bottom: 8px;
    }
    textarea {
        width: 100%;
        background: #fff;
        border: 1px solid #aebbc5;
        border-radius: 6px;
        padding: 12px;
        color: #25313d;
    }
    textarea:focus {
        outline: none;
        border-color: #315e64;
        box-shadow: 0 0 0 3px #315e6420;
    }
    .note-form button {
        margin-top: 12px;
    }
    dialog {
        padding: 28px;
        border: 1px solid #dce4e9;
        border-radius: 12px;
        width: min(640px, calc(100vw - 32px));
        max-height: 85svh;
        color: #25313d;
        overflow: auto;
    }
    dialog::backdrop {
        background: #152a3a88;
    }
    .dialog-heading,
    .dialog-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
    }
    .dialog-heading {
        margin-bottom: 20px;
    }
    .close-dialog {
        border: 0;
        background: transparent;
        font-size: 28px;
    }
    .dialog-actions {
        justify-content: flex-end;
        margin-top: 24px;
    }
    .correction-option {
        padding: 14px 0;
        border-top: 1px solid #e0e6eb;
    }
    .correction-option label {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0;
    }
    .correction-option input {
        width: 18px;
        height: 18px;
    }
    .correction-option .instruction-label {
        font-size: 13px;
        margin: 12px 0 8px;
    }
    .requested-item {
        padding-top: 14px;
    }
    .document-dialog {
        width: min(1100px, calc(100vw - 32px));
    }
    .document-dialog img {
        display: block;
        max-width: 100%;
        max-height: 70svh;
        margin: auto;
        object-fit: contain;
    }
    .document-dialog iframe {
        height: 65svh;
    }
    @media (max-width: 1100px) {
        .decision-shortcut {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 10px 14px;
            margin-bottom: 20px;
            border: 1px solid #315e64;
            border-radius: 6px;
            color: #315e64;
        }
        .review-grid {
            grid-template-columns: minmax(0, 1fr);
        }
    }
    @media (max-width: 600px) {
        header {
            align-items: start;
            flex-direction: column;
        }
        .review-panel {
            padding: 20px;
        }
        dl > div {
            grid-template-columns: minmax(0, 1fr);
            gap: 4px;
        }
        dialog {
            padding: 20px;
        }
        .history-title {
            flex-direction: column;
            gap: 4px;
        }
    }
</style>
