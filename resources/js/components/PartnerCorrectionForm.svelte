<script lang="ts">
    import { Link, router, useForm } from '@inertiajs/svelte';
    import { onMount, onDestroy, tick, untrack } from 'svelte';
    import { t } from '@/lib/partner-language.svelte';
    import { application as applicationRoute } from '@/routes/agent';
    import { resubmit } from '@/routes/agent/application';
    type Change = { field: string; message: string };
    let {
        application,
        fields,
    }: {
        application: {
            id: number;
            name: string;
            email?: string;
            contact_name?: string;
            business_address?: string;
            operating_city?: string;
            phone?: string;
            application_version?: number;
            requested_changes?: Change[] | null;
            values?: Record<string, string | null>;
            submitted_documents?: Record<string, boolean>;
        };
        fields: Record<string, string>;
    } = $props();
    const changes = $derived(application.requested_changes ?? []);
    const documents = ['nik_image', 'nib_document', 'npwp_document'];
    const limits: Record<string, number> = {
        name: 255,
        description: 2000,
        business_address: 2000,
        operating_city: 255,
        contact_name: 255,
        phone: 16,
        nib: 13,
        nik: 16,
        npwp: 16,
    };
    const form = useForm<Record<string, string | File | null | number>>(
        untrack(() => ({
            application_version: application.application_version ?? 1,
            ...Object.fromEntries(
                (application.requested_changes ?? []).map((change) => [
                    change.field,
                    application.values?.[change.field] ?? '',
                ]),
            ),
        })),
    );
    let reviewing = $state(false);
    let formElement: HTMLFormElement;
    let previewDialog: HTMLDialogElement;
    let previews = $state<
        Record<string, { url: string; type: string; name: string }>
    >({});
    let selectedPreview = $state<string | null>(null);
    let submitting = false;
    let submitted = false;
    const summaryFields = [
        ['name', 'Nama agen'],
        ['email', 'Email'],
        ['contact_name', 'Penanggung jawab'],
        ['business_address', 'Alamat usaha'],
        ['operating_city', 'Kota/kabupaten'],
        ['phone', 'WhatsApp'],
    ];
    function summaryValue(field: string): string {
        return String(
            changes.some((change) => change.field === field)
                ? (form[field] ?? '')
                : ((application as Record<string, unknown>)[field] ?? ''),
        );
    }
    function wasChanged(field: string): boolean {
        const original =
            application.values?.[field] ??
            (application as Record<string, unknown>)[field] ??
            '';

        return (
            changes.some((change) => change.field === field) &&
            summaryValue(field) !== String(original)
        );
    }
    onMount(() => {
        formElement
            .querySelector<
                HTMLInputElement | HTMLTextAreaElement
            >('input,textarea')
            ?.focus();
        const removeBefore = router.on('before', (event) => {
            const ownSubmission =
                submitting &&
                event.detail.visit.method === 'post' &&
                event.detail.visit.url.pathname ===
                    resubmit.url().split('?')[0];

            if (!form.isDirty || submitted || ownSubmission) {
                return;
            }

            if (
                !window.confirm(
                    t(
                        'Perbaikan belum dikirim. Tinggalkan halaman ini? Isian akan hilang dan dokumen perlu dipilih ulang.',
                    ),
                )
            ) {
                event.preventDefault();
            }
        });
        const beforeUnload = (event: BeforeUnloadEvent) => {
            if (form.isDirty && !submitted) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', beforeUnload);

        return () => {
            removeBefore();
            window.removeEventListener('beforeunload', beforeUnload);
        };
    });
    onDestroy(() =>
        Object.values(previews).forEach((preview) =>
            URL.revokeObjectURL(preview.url),
        ),
    );
    function isDocument(field: string) {
        return documents.includes(field);
    }
    function input(field: string, event: Event) {
        const element = event.currentTarget as HTMLInputElement;
        let value = element.value;

        if (['nik', 'nib', 'npwp'].includes(field)) {
            value = value.replace(/\D/g, '');
        }

        if (field === 'phone') {
            value = value.replace(/(?!^)\+|[^0-9+]/g, '');
        }

        form[field] = value.slice(0, limits[field]);
        element.value = String(form[field]);
        validate(field);
    }
    function validate(field: string): boolean {
        const value = form[field];
        let error = '';

        if (isDocument(field)) {
            if (!(value instanceof File)) {
                error = t('Pilih dokumen pengganti.');
            }
        } else {
            const text = String(value ?? '').trim();

            if (!text && field !== 'description') {
                error = t('Kolom ini wajib diisi.');
            } else if (text.length > (limits[field] ?? 255)) {
                error = t('Karakter terlalu panjang.');
            } else if (
                ['nik', 'nib'].includes(field) &&
                !new RegExp(`^\\d{${field === 'nik' ? 16 : 13}}$`).test(text)
            ) {
                error = t('Nomor identitas belum lengkap.');
            } else if (field === 'npwp' && !/^\d{15,16}$/.test(text)) {
                error = t('NPWP harus 15 atau 16 digit.');
            } else if (
                field === 'phone' &&
                !/^(?:\+?[1-9]\d{7,14}|0\d{8,14})$/.test(text)
            ) {
                error = t('Masukkan nomor WhatsApp yang valid.');
            }
        }

        if (error) {
            form.setError(field, error);
        } else {
            form.clearErrors(field);
        }

        return !error;
    }
    function upload(field: string, event: Event) {
        const element = event.currentTarget as HTMLInputElement;
        const file = element.files?.[0];

        if (previews[field]) {
            URL.revokeObjectURL(previews[field].url);
            delete previews[field];
        }

        form[field] = null;

        if (!file) {
            validate(field);

            return;
        }

        if (
            !/\.(pdf|jpe?g|png)$/i.test(file.name) ||
            !['application/pdf', 'image/jpeg', 'image/png'].includes(
                file.type,
            ) ||
            file.size > 5 * 1024 * 1024
        ) {
            form.setError(
                field,
                t('Gunakan PDF, JPG, atau PNG maksimal 5 MB.'),
            );
            element.value = '';

            return;
        }

        form[field] = file;
        previews[field] = {
            url: URL.createObjectURL(file),
            type: file.type,
            name: file.name,
        };
        form.clearErrors(field);
    }
    async function submit(event: SubmitEvent) {
        event.preventDefault();
        const invalid = changes
            .map((change) => change.field)
            .filter((field) => !validate(field));

        if (invalid.length) {
            reviewing = false;
            await tick();
            document.getElementById(`correction-${invalid[0]}`)?.focus();

            return;
        }

        if (!reviewing) {
            reviewing = true;

            return;
        }

        submitting = true;
        form.post(resubmit.url(), {
            forceFormData: true,
            preserveScroll: false,
            onSuccess: () => {
                submitted = true;
            },
            onFinish: () => {
                submitting = false;
            },
            onError: async () => {
                reviewing = false;
                await tick();
                const field = Object.keys(form.errors)[0];
                document.getElementById(`correction-${field}`)?.focus();
            },
        });
    }
</script>

<section class="correction-card" aria-labelledby="correction-title">
    <div class="correction-heading">
        <p class="eyebrow">
            {t('PERBAIKAN PENGAJUAN')} · #{application.id} · {t('Versi')}
            {application.application_version}
        </p>
        <h2 id="correction-title">
            {reviewing
                ? t('Periksa perbaikan Anda')
                : t('Perbaiki bagian yang ditandai')}
        </h2>
        <p>
            {t(
                'Data lainnya tetap tersimpan. Akun, email, dan dokumen yang tidak diminta tidak berubah.',
            )}
        </p>
    </div>
    <p class="document-note">
        {t(
            'Perbaikan baru tersimpan setelah dikirim. Jika meninggalkan halaman, dokumen pengganti perlu dipilih ulang.',
        )}
    </p>
    <form
        bind:this={formElement}
        onsubmit={submit}
        novalidate
        aria-busy={form.processing}
    >
        {#each changes as change (change.field)}<div class="correction-field">
                <div class="field-heading">
                    <label for={`correction-${change.field}`}
                        >{t(fields[change.field] ?? change.field)}</label
                    ><span>{t('Perlu diperbaiki')}</span>
                </div>
                <p class="instruction">{change.message}</p>
                {#if reviewing}<p class="review-value">
                        {isDocument(change.field)
                            ? previews[change.field]?.name
                            : String(form[change.field] ?? '') || '—'}
                    </p>
                {:else if isDocument(change.field)}<p class="document-note">
                        {application.submitted_documents?.[change.field]
                            ? t(
                                  'Dokumen sebelumnya tetap tersimpan sampai perbaikan dikirim.',
                              )
                            : t('Dokumen belum tersedia. Unggah pengganti.')} PDF
                        / JPG / PNG · 5 MB
                    </p>
                    <input
                        id={`correction-${change.field}`}
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                        onchange={(event) => upload(change.field, event)}
                        aria-invalid={!!form.errors[change.field]}
                        aria-describedby={`error-${change.field}`}
                    />
                {:else if ['description', 'business_address'].includes(change.field)}<textarea
                        id={`correction-${change.field}`}
                        value={String(form[change.field] ?? '')}
                        oninput={(event) => input(change.field, event)}
                        maxlength={limits[change.field]}
                        rows="3"
                        aria-invalid={!!form.errors[change.field]}
                        aria-describedby={`error-${change.field}`}
                    ></textarea>
                {:else}<input
                        id={`correction-${change.field}`}
                        type={change.field === 'phone' ? 'tel' : 'text'}
                        inputmode={['phone', 'nik', 'nib', 'npwp'].includes(
                            change.field,
                        )
                            ? 'numeric'
                            : 'text'}
                        value={String(form[change.field] ?? '')}
                        oninput={(event) => input(change.field, event)}
                        maxlength={limits[change.field]}
                        aria-invalid={!!form.errors[change.field]}
                        aria-describedby={`error-${change.field}`}
                    />{/if}
                {#if previews[change.field]}<button
                        type="button"
                        class="preview-button"
                        onclick={() => {
                            selectedPreview = change.field;
                            previewDialog.showModal();
                        }}>{t('Pratinjau dokumen')}</button
                    >{/if}
                <div id={`error-${change.field}`} aria-live="polite">
                    {#if form.errors[change.field]}<p class="field-error">
                            {t(form.errors[change.field])}
                        </p>{/if}
                </div>
            </div>{/each}
        {#each Object.entries(form.errors).filter(([field]) => !changes.some((change) => change.field === field)) as [field, error] (field)}<p
                class="field-error"
                role="alert"
            >
                {t(error)}
            </p>{/each}
        <section class="unchanged-summary">
            <h3>{t('Ringkasan usaha')}</h3>
            <dl>
                {#each summaryFields as [field, label] (field)}<div
                        class:changed={wasChanged(field)}
                        data-summary-field={field}
                    >
                        <dt>
                            {t(label)}{#if wasChanged(field)}
                                <span class="changed-label"
                                    >{t('Diperbarui')}</span
                                >{/if}
                        </dt>
                        <dd>{summaryValue(field) || '—'}</dd>
                    </div>{/each}
                <div>
                    <dt>{t('Status')}</dt>
                    <dd>{t('Perubahan diminta')}</dd>
                </div>
            </dl>
        </section>
        <div class="correction-actions">
            <Link href={applicationRoute.url()}
                >{t('Kembali ke pengajuan')}</Link
            >
            <div>
                {#if reviewing}<button
                        type="button"
                        class="secondary"
                        disabled={form.processing}
                        onclick={() => (reviewing = false)}
                        >{t('Ubah perbaikan')}</button
                    >{/if}<button
                    type="submit"
                    class="primary"
                    disabled={form.processing}
                    >{form.processing
                        ? t('Mengirim…')
                        : reviewing
                          ? t('Kirim ulang pengajuan')
                          : t('Periksa perbaikan')}</button
                >
            </div>
        </div>
    </form>
</section>
<dialog
    bind:this={previewDialog}
    aria-label={t('Pratinjau dokumen')}
    onclose={() => (selectedPreview = null)}
>
    <button type="button" onclick={() => previewDialog.close()}
        >{t('Tutup')}</button
    >{#if selectedPreview && previews[selectedPreview]}{@const preview =
            previews[
                selectedPreview
            ]}{#if preview.type === 'application/pdf'}<iframe
                src={preview.url}
                title={t('Pratinjau dokumen')}
            ></iframe>{:else}<img
                src={preview.url}
                alt={t('Pratinjau dokumen')}
            />{/if}{/if}
</dialog>

<style>
    .correction-card {
        padding: 32px;
        background: #fff;
        border: 1px solid #dfe5e9;
        border-radius: 12px;
        box-shadow:
            0 3px 8px #1d35470a,
            0 12px 28px #1d35470d;
        color: #25313d;
    }
    .eyebrow {
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 1px;
        color: #315e64;
        margin: 0 0 12px;
    }
    h2 {
        font-size: 26px;
        margin: 0 0 12px;
    }
    p {
        font-size: 16px;
        line-height: 1.7;
        color: #52616b;
    }
    .correction-heading {
        padding-bottom: 24px;
    }
    .correction-field {
        padding: 24px 0;
        border-top: 1px solid #e0e6eb;
    }
    .field-heading {
        display: flex;
        justify-content: space-between;
        gap: 16px;
        align-items: center;
    }
    label {
        font-size: 17px;
        font-weight: 600;
        color: #25313d;
    }
    .field-heading span {
        font-size: 12px;
        color: #8b6221;
    }
    .instruction {
        border-left: 3px solid #b38b40;
        padding-left: 14px;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .document-note {
        font-size: 14px;
    }
    input,
    textarea {
        width: 100%;
        padding: 13px;
        border: 1px solid #a4b1bd;
        border-radius: 7px;
        background: #fff;
        color: #25313d;
        font-size: 16px;
    }
    input:focus,
    textarea:focus {
        outline: none;
        border-color: #315e64;
        box-shadow: 0 0 0 3px #315e6422;
    }
    input[aria-invalid='true'],
    textarea[aria-invalid='true'] {
        border-color: #b82429;
    }
    .field-error {
        font-size: 14px;
        color: #a32935;
        margin-top: 8px;
        padding: 10px 12px;
        background: #fff5f5;
        border-radius: 6px;
    }
    .preview-button {
        margin-top: 14px;
        border: 0;
        padding: 0;
        background: transparent;
        color: #315e64;
        text-decoration: underline;
    }
    .review-value {
        color: #25313d;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .unchanged-summary {
        padding: 24px;
        border: 1px solid #e0e6eb;
        border-radius: 8px;
        margin: 24px 0;
    }
    h3 {
        font-size: 18px;
        margin: 0 0 16px;
    }
    dl {
        display: grid;
        gap: 12px;
        margin: 0;
    }
    dl > div {
        display: grid;
        grid-template-columns: 180px minmax(0, 1fr);
        gap: 16px;
    }
    dt {
        font-weight: 400;
        color: #52616b;
    }
    dd {
        margin: 0;
        overflow-wrap: anywhere;
    }
    .changed-label {
        display: inline-block;
        margin-left: 6px;
        color: #315e64;
        font-size: 12px;
        font-weight: 600;
    }
    .changed dd {
        font-weight: 600;
    }
    .correction-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
    }
    .correction-actions > div {
        display: flex;
        gap: 12px;
    }
    .correction-actions :global(a) {
        color: #315e64;
    }
    .primary,
    .secondary {
        padding: 12px 18px;
        border-radius: 6px;
        font-size: 15px;
        border: 1px solid #b82429;
        background: #b82429;
        color: #fff;
    }
    .secondary {
        border-color: #c9d3dc;
        background: #fff;
        color: #25313d;
    }
    button:disabled {
        opacity: 0.6;
    }
    button:focus-visible {
        outline: 2px solid #315e64;
        outline-offset: 3px;
    }
    dialog {
        border: 1px solid #dfe5e9;
        border-radius: 12px;
        padding: 24px;
        width: min(1000px, calc(100vw - 32px));
        max-height: 90svh;
    }
    dialog::backdrop {
        background: #152a3a88;
    }
    dialog > button {
        display: block;
        margin-bottom: 16px;
        padding: 8px 16px;
        border: 1px solid #c9d3dc;
        border-radius: 6px;
        background: white;
    }
    dialog img {
        max-width: 100%;
        max-height: 70svh;
        display: block;
        margin: auto;
        object-fit: contain;
    }
    iframe {
        width: 100%;
        height: 65svh;
        border: 0;
    }
    @media (max-width: 600px) {
        .correction-card {
            padding: 24px 20px;
        }
        .correction-actions,
        .correction-actions > div {
            flex-direction: column;
            align-items: stretch;
        }
        .correction-actions > div {
            width: 100%;
        }
        dl > div {
            grid-template-columns: 1fr;
            gap: 4px;
        }
        .field-heading {
            align-items: start;
        }
    }
</style>
