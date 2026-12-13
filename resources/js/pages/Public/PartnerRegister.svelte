<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import {
        ArrowLeft,
        ArrowRight,
        Check,
        FileText,
        AlertCircle,
        Save,
        X,
    } from 'lucide-svelte';
    import { onMount, tick, untrack } from 'svelte';
    import { store } from '@/actions/App/Http/Controllers/PartnerApplyController';
    import AppHead from '@/components/AppHead.svelte';
    import PartnerLanguageSwitcher from '@/components/PartnerLanguageSwitcher.svelte';
    import { partnerLanguage, t } from '@/lib/partner-language.svelte';
    import { application as applicationRoute } from '@/routes/agent';

    let { account }: { account: { id: number; name: string; email: string } } =
        $props();
    let step = $state(0);
    let furthestStep = $state(0);
    let formElement = $state<HTMLFormElement>();
    let heading = $state<HTMLHeadingElement>();
    let draftMessage = $state('');
    let hasDraft = $state(false);
    let previewDialog: HTMLDialogElement;
    let preview = $state<{ label: string; url: string; type: string } | null>(
        null,
    );
    let documentUrls = $state<Record<string, string>>({});
    const draftKey = $derived(
        `siwride.travel-registration.draft.v2.${account.id}`,
    );
    const draftFields = [
        'name',
        'operating_city',
        'business_address',
        'description',
        'contact_name',
        'phone',
    ] as const;
    const form = useForm({
        type: 'travel',
        name: '',
        contact_name: untrack(() => account.name),
        business_address: '',
        operating_city: '',
        description: '',
        nik: '',
        nib: '',
        npwp: '',
        nik_image: null as File | null,
        nib_document: null as File | null,
        npwp_document: null as File | null,
        email: untrack(() => account.email),
        phone: '',
    });
    const steps = $derived([
        [
            t('Profil usaha'),
            t('Nama dan area layanan'),
            t('Kenalkan agen travel dan layanan yang Anda tawarkan.'),
        ],
        [
            t('Penanggung jawab'),
            t('Kontak usaha'),
            t(
                'Lengkapi kontak penanggung jawab agen. Email menggunakan akun Anda.',
            ),
        ],
        [
            t('Legalitas usaha'),
            t('NIB, NIK, dan NPWP'),
            t('Masukkan nomor identitas sesuai dokumen usaha Anda.'),
        ],
        [
            t('Dokumen'),
            t('Unggah berkas pendukung'),
            t('Unggah NIB, KTP penanggung jawab, dan NPWP untuk pemeriksaan.'),
        ],
        [
            t('Periksa pengajuan'),
            t('Pastikan semua sudah sesuai'),
            t('Periksa kembali data sebelum dikirim ke tim Siwride.'),
        ],
    ]);
    const businessFields = $derived([
        ['name', t('Nama agen travel')],
        ['operating_city', t('Kota/kabupaten operasional')],
        ['business_address', t('Alamat usaha')],
    ] as const);
    const accountFields = $derived([
        ['contact_name', t('Nama penanggung jawab'), 'text', 'name'],
        ['email', t('Email aktif'), 'email', 'email'],
        ['phone', t('Nomor WhatsApp'), 'tel', 'tel'],
    ] as const);
    const legalFields = $derived([
        ['nib', t('Nomor NIB'), t('13 digit'), '[0-9]{13}'],
        ['nik', t('NIK penanggung jawab'), t('16 digit'), '[0-9]{16}'],
        [
            'npwp',
            t('Nomor NPWP'),
            t('15 atau 16 digit, tanpa tanda baca'),
            '[0-9]{15,16}',
        ],
    ] as const);
    const documents = $derived([
        ['nib_document', t('Dokumen NIB')],
        ['nik_image', t('KTP penanggung jawab')],
        ['npwp_document', t('Dokumen NPWP')],
    ] as const);
    type Field = keyof ReturnType<typeof form.data>;
    type TextField = Exclude<Field, 'type' | (typeof documents)[number][0]>;
    const limits = $derived({
        name: 255,
        operating_city: 255,
        business_address: 2000,
        description: 2000,
        contact_name: 255,
        email: 255,
        phone: 16,
        nib: 13,
        nik: 16,
        npwp: 16,
    });
    const reviewGroups = $derived([
        { title: t('Profil usaha'), step: 0, fields: businessFields },
        {
            title: t('Penanggung jawab'),
            step: 1,
            fields: accountFields.map(
                ([field, label]) => [field, label] as const,
            ),
        },
        {
            title: t('Legalitas usaha'),
            step: 2,
            fields: legalFields.map(
                ([field, label]) => [field, label] as const,
            ),
        },
    ]);

    onMount(() => {
        try {
            const raw = localStorage.getItem(draftKey);

            if (!raw) {
                return;
            }

            const draft = JSON.parse(raw);

            if (
                !draft ||
                !Number.isFinite(draft.savedAt) ||
                Date.now() - draft.savedAt > 7 * 86400000 ||
                !draft.data ||
                typeof draft.data !== 'object'
            ) {
                localStorage.removeItem(draftKey);

                return;
            }

            for (const field of draftFields) {
                if (typeof draft.data[field] === 'string') {
                    form[field] = draft.data[field].slice(0, limits[field]);
                }
            }

            form.phone = form.phone.replace(/(?!^)\+|[^0-9+]/g, '');
            hasDraft = true;
            draftMessage = t('Draft dipulihkan. Lengkapi isian yang tersisa.');
        } catch {
            draftMessage = t('Draft tidak dapat dipulihkan di browser ini.');
        }
    });

    onMount(focusStep);

    function focusStep(): void {
        const input = formElement?.querySelector<
            HTMLInputElement | HTMLTextAreaElement
        >(
            'fieldset:not([hidden]) input:enabled:not([readonly]), fieldset:not([hidden]) textarea:enabled',
        );
        (input ?? heading)?.focus({ preventScroll: true });
    }

    function saveDraft(): void {
        try {
            localStorage.setItem(
                draftKey,
                JSON.stringify({
                    savedAt: Date.now(),
                    data: Object.fromEntries(
                        draftFields.map((field) => [
                            field,
                            form[field].slice(0, limits[field]),
                        ]),
                    ),
                }),
            );
            hasDraft = true;
            draftMessage = t('Draft tersimpan (7 hari).');
        } catch {
            draftMessage = t(
                'Draft gagal disimpan. Tetap buka halaman ini agar isian tidak hilang.',
            );
        }
    }
    function removeDraft(): void {
        try {
            localStorage.removeItem(draftKey);
            hasDraft = false;
            draftMessage = t(
                'Draft tersimpan dihapus. Isian saat ini tetap ada.',
            );
        } catch {
            draftMessage = t('Draft tidak dapat dihapus di browser ini.');
        }
    }
    function documentError(file: File | null): string {
        if (!file) {
            return t('Pilih dokumen yang akan diunggah.');
        }

        if (
            !/\.(pdf|jpe?g|png)$/i.test(file.name) ||
            !['application/pdf', 'image/jpeg', 'image/png'].includes(file.type)
        ) {
            return t('Gunakan berkas PDF, JPG, atau PNG.');
        }

        if (!file.size) {
            return t('Berkas tidak boleh kosong.');
        }

        return file.size > 5 * 1024 * 1024
            ? t('Ukuran berkas maksimum 5 MB.')
            : '';
    }
    $effect(() => {
        const urls: Record<string, string> = {};

        for (const field of [
            'nib_document',
            'nik_image',
            'npwp_document',
        ] as const) {
            const file = form[field];

            if (file && !documentError(file)) {
                urls[field] = URL.createObjectURL(file);
            }
        }

        documentUrls = urls;

        return () =>
            Object.values(urls).forEach((url) => URL.revokeObjectURL(url));
    });
    function openPreview(
        field: (typeof documents)[number][0],
        label: string,
    ): void {
        const file = form[field];

        if (!file || !documentUrls[field]) {
            return;
        }

        preview = { label, url: documentUrls[field], type: file.type };
        previewDialog.showModal();
    }

    function fieldStep(field: string): number {
        if (documents.some(([name]) => name === field)) {
            return 3;
        }

        if (legalFields.some(([name]) => name === field)) {
            return 2;
        }

        return accountFields.some(([name]) => name === field) ? 1 : 0;
    }
    async function goTo(next: number): Promise<void> {
        step = next;
        furthestStep = Math.max(furthestStep, next);
        await tick();
        focusStep();
    }
    function validateInput(
        input: HTMLInputElement | HTMLTextAreaElement,
    ): boolean {
        const field = input.id as Field;
        const value = input.value.trim();
        let message = '';

        if (input.type === 'file') {
            message = documentError(
                form[field as (typeof documents)[number][0]],
            );
        } else if (input.required && !value.trim()) {
            message = t('Kolom ini wajib diisi.');
        } else if (
            input.maxLength >= 0 &&
            [...input.value].length > input.maxLength
        ) {
            message = t(`Maksimal ${input.maxLength} karakter.`);
        } else if (
            field === 'email' &&
            (input.validity.typeMismatch ||
                !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value))
        ) {
            message = t('Masukkan email lengkap, misalnya nama@usaha.com.');
        } else if (field === 'phone') {
            const digits = value.replace(/^\+/, '');
            const normalized = digits.startsWith('0')
                ? '62' + digits.slice(1)
                : digits;

            if (
                !/^\+?[0-9]+$/.test(value) ||
                !/^[1-9][0-9]{7,14}$/.test(normalized)
            ) {
                message = t(
                    'Masukkan nomor WhatsApp valid, misalnya 081234567890 atau +6281234567890.',
                );
            }
        } else if (field === 'nib' && !/^[0-9]{13}$/.test(value)) {
            message = t('Nomor NIB harus tepat 13 digit.');
        } else if (field === 'nik' && !/^[0-9]{16}$/.test(value)) {
            message = t('NIK harus tepat 16 digit.');
        } else if (field === 'npwp' && !/^[0-9]{15,16}$/.test(value)) {
            message = t('Nomor NPWP harus 15 atau 16 digit.');
        }

        if (message) {
            form.setError(field, message);
        } else {
            form.clearErrors(field);
        }

        return !message;
    }
    function restrictNumeric(event: InputEvent): void {
        if (
            !event.data ||
            event.isComposing ||
            event.inputType === 'insertFromPaste' ||
            event.inputType === 'insertFromDrop'
        ) {
            return;
        }

        const input = event.currentTarget as HTMLInputElement;
        const next =
            input.value.slice(0, input.selectionStart ?? 0) +
            event.data +
            input.value.slice(input.selectionEnd ?? input.value.length);

        if (!(input.id === 'phone' ? /^\+?[0-9]*$/ : /^[0-9]*$/).test(next)) {
            event.preventDefault();
        }
    }
    function inputChanged(event: Event): void {
        const input = event.currentTarget as
            | HTMLInputElement
            | HTMLTextAreaElement;
        const field = input.id as TextField;

        if (field === 'phone' || ['nik', 'nib', 'npwp'].includes(field)) {
            input.value =
                field === 'phone'
                    ? input.value.replace(/(?!^)\+|[^0-9+]/g, '')
                    : input.value.replace(/[^0-9]/g, '');
        }

        input.value = input.value.slice(0, limits[field]);
        form[field] = input.value;

        if (hasDraft && draftFields.some((name) => name === field)) {
            draftMessage = t('Ada perubahan belum disimpan.');
        }

        validateInput(input);
    }
    function selectDocument(
        event: Event,
        field: (typeof documents)[number][0],
    ): void {
        const input = event.currentTarget as HTMLInputElement;
        form[field] = input.files?.[0] ?? null;
        validateInput(input);
    }
    async function submit(event: Event): Promise<void> {
        event.preventDefault();

        if (form.processing || !formElement) {
            return;
        }

        const inputs = [
            ...formElement.querySelectorAll<
                HTMLInputElement | HTMLTextAreaElement
            >('input,textarea'),
        ].filter((input) => step === 4 || fieldStep(input.id) === step);
        let invalid: HTMLInputElement | HTMLTextAreaElement | undefined;

        for (const input of inputs) {
            if (!validateInput(input) && !invalid) {
                invalid = input;
            }
        }

        if (invalid) {
            await goTo(fieldStep(invalid.id));
            invalid.focus();

            return;
        }

        if (step < 4) {
            await goTo(step + 1);

            return;
        }

        form.post(store.url(), {
            preserveScroll: false,
            onSuccess: () => {
                removeDraft();
                form.reset();
            },
            onError: async (errors) => {
                const field = Object.keys(errors).sort(
                    (a, b) => fieldStep(a) - fieldStep(b),
                )[0];
                await goTo(fieldStep(field));
            },
            onFinish: async () => {
                await tick();
                const field = Object.keys(form.errors).find(
                    (name) => fieldStep(name) === step,
                );

                if (field) {
                    document.getElementById(field)?.focus();
                }
            },
        });
    }
</script>

{#snippet feedback(field: Field)}
    <div id={`${field}-feedback`} class="field-feedback" aria-live="polite">
        {#if form.errors[field]}<p class="field-error">
                <AlertCircle size={14} aria-hidden="true" />{t(
                    form.errors[field],
                )}
            </p>
        {:else if field in limits}<span class="character-count"
                >{form[field] && typeof form[field] === 'string'
                    ? form[field].length
                    : 0}/{limits[field as TextField]}</span
            >{/if}
    </div>
{/snippet}

<AppHead title={t('Pendaftaran Agen Travel')} />
<main class="registration" lang={partnerLanguage.value}>
    <div class="registration-shell">
        <aside class="registration-sidebar">
            <div class="brand">
                <img
                    src="/assets/images/siwride_logo.png"
                    alt=""
                    width="30"
                    height="30"
                />
                <div>SIWRIDE<span>{t('Program kemitraan')}</span></div>
            </div>
            <Link href={applicationRoute.url()} class="back-link"
                ><ArrowLeft size={15} aria-hidden="true" />{t(
                    'Pengajuan agen',
                )}</Link
            >
            <p class="sidebar-title">{t('Daftarkan agen Anda')}</p>
            <nav aria-label={t('Tahap pendaftaran')} class="step-list">
                {#each steps as [title, hint], index (title)}
                    <button
                        type="button"
                        class:current={step === index}
                        class:complete={furthestStep > index}
                        disabled={index > furthestStep || form.processing}
                        aria-current={step === index ? 'step' : undefined}
                        onclick={() => goTo(index)}
                    >
                        <span class="step-number"
                            >{#if furthestStep > index}<Check
                                    size={16}
                                    aria-hidden="true"
                                />{:else}{index + 1}{/if}</span
                        >
                        <span class="step-copy"
                            ><strong>{title}</strong><small>{hint}</small></span
                        >
                    </button>
                {/each}
            </nav>
            <div class="draft-controls">
                <div class="draft-buttons">
                    <button
                        type="button"
                        class="draft-save"
                        disabled={form.processing}
                        onclick={saveDraft}
                        ><Save size={16} aria-hidden="true" />{t(
                            'Simpan draft',
                        )}</button
                    >
                    {#if hasDraft}<button
                            type="button"
                            class="draft-delete"
                            aria-label={t('Hapus draft tersimpan')}
                            disabled={form.processing}
                            onclick={removeDraft}
                            ><X size={16} aria-hidden="true" /></button
                        >{/if}
                </div>
                <p>
                    {t(
                        'Disimpan di perangkat ini, tanpa sandi, nomor identitas, dan berkas.',
                    )}
                </p>
                {#if draftMessage}<p class="draft-status" role="status">
                        {t(draftMessage)}
                    </p>{/if}
                <PartnerLanguageSwitcher />
            </div>
        </aside>
        <section
            class="form-card"
            aria-labelledby="form-title"
            aria-busy={form.processing}
        >
            <div class="form-heading">
                <p class="eyebrow">
                    {t('PENDAFTARAN AGEN TRAVEL')}<span
                        >{t('LANGKAH')} {step + 1} / 5</span
                    >
                </p>
                <h1 id="form-title" tabindex="-1" bind:this={heading}>
                    {steps[step][0]}
                </h1>
                <p class="intro">{steps[step][2]}</p>
            </div>
            <form
                bind:this={formElement}
                onsubmit={submit}
                enctype="multipart/form-data"
                novalidate
            >
                <fieldset
                    class="fields"
                    hidden={step !== 0}
                    disabled={step !== 0 || form.processing}
                >
                    <legend class="sr-only">{t('Profil usaha')}</legend>
                    {#each businessFields as [field, label] (field)}
                        <div class:full-width={field === 'business_address'}>
                            <label for={field}>{label} <span>*</span></label
                            ><input
                                id={field}
                                bind:value={form[field]}
                                required
                                maxlength={limits[field]}
                                aria-invalid={!!form.errors[field]}
                                aria-describedby={`${field}-feedback`}
                                onblur={(event) =>
                                    validateInput(event.currentTarget)}
                                oninput={inputChanged}
                            />
                            {@render feedback(field)}
                        </div>
                    {/each}
                    <div class="full-width">
                        <label for="description"
                            >{t('Tentang layanan Anda')}<span class="optional"
                                >{t('opsional')}</span
                            ></label
                        ><textarea
                            id="description"
                            rows="2"
                            bind:value={form.description}
                            maxlength="2000"
                            onblur={(event) =>
                                validateInput(event.currentTarget)}
                            oninput={inputChanged}
                            aria-invalid={!!form.errors.description}
                            aria-describedby="description-feedback"
                            placeholder={t(
                                'Ceritakan layanan yang ditawarkan agen Anda.',
                            )}
                        ></textarea>
                        {@render feedback('description')}
                    </div>
                </fieldset>
                <fieldset
                    class="fields"
                    hidden={step !== 1}
                    disabled={step !== 1 || form.processing}
                >
                    <legend class="sr-only"
                        >{t('Penanggung jawab dan akun')}</legend
                    >
                    {#each accountFields as [field, label, type, autocomplete] (field)}
                        <div>
                            <label for={field}>{label} <span>*</span></label>
                            <input
                                id={field}
                                {type}
                                {autocomplete}
                                bind:value={form[field]}
                                required
                                maxlength={limits[field]}
                                readonly={field === 'email'}
                                inputmode={field === 'phone'
                                    ? 'tel'
                                    : undefined}
                                aria-invalid={!!form.errors[field]}
                                aria-describedby={`${field}-feedback`}
                                onblur={(event) =>
                                    validateInput(event.currentTarget)}
                                onbeforeinput={field === 'phone'
                                    ? restrictNumeric
                                    : undefined}
                                oninput={inputChanged}
                            />
                            {@render feedback(field)}
                        </div>
                    {/each}
                </fieldset>
                <fieldset
                    class="fields"
                    hidden={step !== 2}
                    disabled={step !== 2 || form.processing}
                >
                    <legend class="sr-only">{t('Legalitas usaha')}</legend>
                    {#each legalFields as [field, label, hint, pattern] (field)}
                        <div>
                            <label for={field}>{label} <span>*</span></label
                            ><input
                                id={field}
                                bind:value={form[field]}
                                required
                                inputmode="numeric"
                                {pattern}
                                maxlength={limits[field]}
                                onbeforeinput={restrictNumeric}
                                aria-invalid={!!form.errors[field]}
                                aria-describedby={`${field}-feedback`}
                                onblur={(event) =>
                                    validateInput(event.currentTarget)}
                                oninput={inputChanged}
                            />
                            <small>{hint}</small>
                            {@render feedback(field)}
                        </div>
                    {/each}
                </fieldset>
                <fieldset
                    class="document-grid"
                    hidden={step !== 3}
                    disabled={step !== 3 || form.processing}
                >
                    <legend class="sr-only">{t('Dokumen pendukung')}</legend>
                    <p id="upload-hint" class="privacy-note full-width">
                        {t('PDF, JPG, atau PNG. Maksimum 5 MB per berkas.')}
                    </p>
                    {#each documents as [field, label], index (field)}
                        <div
                            class="document-card"
                            class:uploaded={!!form[field] &&
                                !form.errors[field]}
                        >
                            <FileText
                                size={25}
                                strokeWidth={1.5}
                                aria-hidden="true"
                            /><label for={field}>{label} <span>*</span></label
                            ><small
                                >{form[field]
                                    ? t('Berkas dipilih')
                                    : t(`Dokumen ${index + 1} dari 3`)}</small
                            ><input
                                id={field}
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                required
                                aria-invalid={!!form.errors[field]}
                                aria-describedby={`${field}-feedback`}
                                onchange={(event) =>
                                    selectDocument(event, field)}
                            />
                            {@render feedback(field)}
                            <p class="file-name">
                                {form[field]?.name ||
                                    t('Belum ada berkas dipilih')}
                            </p>
                        </div>
                    {/each}
                </fieldset>
                {#if step === 4}
                    <div class="review-layout">
                        <div class="review-data">
                            {#each reviewGroups as group (group.title)}
                                <section
                                    class="review-group"
                                    aria-label={group.title}
                                >
                                    <div class="review-group-heading">
                                        <h2>{group.title}</h2>
                                        <button
                                            type="button"
                                            onclick={() => goTo(group.step)}
                                            >{t('Ubah')}<span class="sr-only">
                                                {group.title.toLowerCase()}</span
                                            ></button
                                        >
                                    </div>
                                    <dl>
                                        {#each group.fields as [field, label] (field)}<div
                                            >
                                                <dt>{label}</dt>
                                                <dd>{form[field]}</dd>
                                            </div>{/each}
                                    </dl>
                                    {#if group.step === 0 && form.description}<details
                                            class="review-description"
                                        >
                                            <summary
                                                >{t(
                                                    'Deskripsi layanan',
                                                )}</summary
                                            >
                                            <p>{form.description}</p>
                                        </details>{/if}
                                </section>
                            {/each}
                        </div>
                        <section
                            class="review-documents"
                            aria-label={t('Dokumen terunggah')}
                        >
                            <div class="review-group-heading">
                                <h2>{t('Dokumen terunggah')}</h2>
                                <button type="button" onclick={() => goTo(3)}
                                    >{t('Ubah')}<span class="sr-only"
                                        >{t('dokumen')}</span
                                    ></button
                                >
                            </div>
                            {#each documents as [field, label] (field)}
                                <button
                                    type="button"
                                    class="document-preview"
                                    disabled={!documentUrls[field]}
                                    onclick={() => openPreview(field, label)}
                                >
                                    <span class="document-thumbnail"
                                        >{#if form[field]?.type.startsWith('image/') && documentUrls[field]}<img
                                                src={documentUrls[field]}
                                                alt=""
                                            />{:else}<FileText
                                                size={28}
                                                strokeWidth={1.5}
                                                aria-hidden="true"
                                            />{/if}</span
                                    >
                                    <span class="document-preview-copy"
                                        ><strong>{label}</strong><span
                                            >{form[field]?.name ||
                                                t('Belum diunggah')}</span
                                        ><small>{t('Lihat dokumen')}</small
                                        ></span
                                    >
                                </button>
                            {/each}
                            <p class="review-note">
                                {t(
                                    'Pengajuan dikirim untuk pemeriksaan admin.',
                                )}
                            </p>
                        </section>
                    </div>
                {/if}
                {#if form.progress}<progress
                        aria-label={t('Progres unggahan')}
                        value={form.progress.percentage}
                        max="100">{form.progress.percentage}%</progress
                    >{/if}
                <div class="form-actions">
                    <span class="required-note">{t('* Wajib diisi')}</span
                    >{#if step > 0}<button
                            type="button"
                            class="secondary-button"
                            disabled={form.processing}
                            onclick={() => goTo(step - 1)}
                            >{t('Kembali')}</button
                        >{/if}<button
                        type="submit"
                        class="primary-button"
                        disabled={form.processing}
                        >{form.processing
                            ? t('Mengirim…')
                            : step === 4
                              ? t('Kirim pengajuan')
                              : t('Lanjutkan')}<ArrowRight
                            size={17}
                            aria-hidden="true"
                        /></button
                    >
                </div>
            </form>
        </section>
    </div>
</main>

<dialog
    bind:this={previewDialog}
    class="preview-dialog"
    onclose={() => {
        if (!previewDialog.open) {
            preview = null;
        }
    }}
    aria-labelledby="preview-title"
>
    {#if preview}
        <div class="preview-heading">
            <h2 id="preview-title">{preview.label}</h2>
            <button
                type="button"
                aria-label={t('Tutup preview dokumen')}
                onclick={() => previewDialog.close()}
                ><X size={20} aria-hidden="true" /></button
            >
        </div>
        {#if preview.type.startsWith('image/')}<img
                class="preview-image"
                src={preview.url}
                alt={preview.label}
            />{:else}<iframe src={preview.url} title={preview.label}
            ></iframe>{/if}
    {/if}
</dialog>

<style>
    .registration {
        --travhub-font: 'Roboto', Arial, sans-serif;
        --travhub-heading-font: 'Geologica', Arial, sans-serif;
        font-family: var(--travhub-font);
        min-height: 100svh;
        background: #edf1f5;
        color: #252a30;
        color-scheme: light;
    }
    .registration-shell {
        min-height: 100svh;
        width: 100%;
        display: grid;
        grid-template-columns: 240px minmax(0, 1fr);
    }
    .registration-sidebar {
        padding: 20px;
        border-right: 1px solid #e0e3e6;
        background: #fff;
        color: #252a30;
        display: flex;
        flex-direction: column;
    }
    .brand {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 20px;
        font-weight: 700;
        letter-spacing: 0.5px;
        color: #292e34;
        margin-bottom: 18px;
        line-height: 1.3;
    }
    .brand img {
        object-fit: contain;
    }
    .brand span {
        display: block;
        font-size: 11px;
        letter-spacing: 0;
        color: #69717a;
        margin-top: 4px;
        font-weight: 400;
    }
    .sidebar-title {
        color: #353d46;
        font-size: 15px;
        font-weight: 600;
        margin: 16px 0 0;
    }
    .registration :global(.back-link) {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #626a73;
        font-size: 12px;
        text-decoration: none;
    }
    .registration :global(.back-link:hover) {
        color: #b82429;
    }
    .step-list {
        display: grid;
        gap: 4px;
        margin: 10px -10px 12px;
    }
    .step-list button {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 5px 10px;
        text-align: left;
        border: 1px solid transparent;
        background: transparent;
        border-radius: 6px;
        color: #69717a;
    }
    .step-number {
        display: grid;
        place-items: center;
        width: 32px;
        height: 32px;
        flex-shrink: 0;
        border: 1px solid #cdd2d7;
        border-radius: 50%;
        font-size: 12px;
    }
    .step-copy strong {
        display: block;
        font-size: 15px;
        font-weight: 500;
        line-height: 1.5;
    }
    .step-copy small {
        display: block;
        font-size: 11px;
        margin-top: 3px;
        color: #69717a;
    }
    .step-list .current {
        background: #fff;
        border-color: #dfe3e7;
        color: #252a30;
    }
    .step-list .current .step-number {
        background: #b82429;
        border-color: #b82429;
        color: #fff;
    }
    .step-list .complete .step-number {
        border-color: #abc4b2;
        color: #37684c;
    }
    .form-card {
        background: #fff;
        border: 1px solid #dce3e7;
        border-radius: 10px;
        box-shadow:
            0 3px 8px #1d35470a,
            0 12px 28px #1d35470d;
        margin: 24px 40px;
        padding: 24px 32px;
        min-width: 0;
        align-self: start;
        min-height: calc(100svh - 48px);
    }
    .eyebrow {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        color: #8e3036;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 1.3px;
        margin: 0 0 16px;
    }
    .eyebrow > span {
        color: #727a83;
        letter-spacing: 0.8px;
    }
    h1 {
        font-family: var(--travhub-heading-font);
        font-size: 34px;
        font-weight: 500;
        line-height: 1.25;
        color: #252a30;
        letter-spacing: -0.6px;
        margin: 0 0 10px;
    }
    h1:focus {
        outline: none;
    }
    .intro {
        color: #626b75;
        font-size: 16px;
        line-height: 1.6;
        margin: 0 0 16px;
    }
    fieldset {
        min-width: 0;
        border: 0;
        padding: 0;
        margin: 0;
    }
    fieldset[hidden] {
        display: none;
    }
    .fields {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px 24px;
    }
    .full-width {
        grid-column: 1 / -1;
    }
    label {
        display: block;
        color: #353d46;
        font-size: 15px;
        font-weight: 500;
        line-height: 1.5;
        margin: 0 0 7px;
    }
    label > span {
        color: #b91c1c;
    }
    label .optional {
        font-weight: 400;
        color: #737b84;
        font-size: 12px;
        margin-left: 6px;
    }
    input,
    textarea {
        display: block;
        width: 100%;
        min-width: 0;
        border: 1px solid #939fa9;
        border-radius: 6px;
        padding: 10px 12px;
        background: #fff;
        color: #252a30;
        font: inherit;
        font-size: 16px;
        line-height: 1.5;
    }
    textarea {
        resize: vertical;
    }
    input,
    textarea {
        transition:
            border-color 150ms,
            box-shadow 150ms;
    }
    input:hover:not(:disabled):not(:focus),
    textarea:hover:not(:disabled):not(:focus) {
        border-color: #53646a;
    }
    input:focus,
    textarea:focus {
        border-color: #315e64;
        box-shadow: 0 0 0 3px #315e6426;
        outline: 2px solid transparent;
        outline-offset: 2px;
    }
    .fields > div:focus-within > label {
        color: #24494e;
    }
    input[aria-invalid='true']:focus,
    textarea[aria-invalid='true']:focus {
        border-color: #b82429;
        box-shadow: 0 0 0 3px #b8242926;
    }
    input[aria-invalid='true'] {
        border-color: #b91c1c;
    }
    small {
        display: block;
        color: #69727c;
        font-size: 11px;
        line-height: 1.6;
        margin-top: 5px;
    }
    .privacy-note {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 16px;
        border-radius: 6px;
        background: #f5f6f7;
        color: #606b75;
        font-size: 12px;
        line-height: 1.7;
        margin: 0;
    }
    .privacy-note :global(svg) {
        flex-shrink: 0;
    }
    .document-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
    }
    .document-card {
        box-shadow: 0 2px 8px #1d35470a;
        border: 1px solid #e0e3e6;
        border-radius: 6px;
        padding: 20px 16px;
        background: #fff;
        min-width: 0;
    }
    .document-card.uploaded {
        border-color: #91b39b;
        background: #fff;
    }
    .document-card.uploaded > :global(svg) {
        color: #37684c;
    }
    .document-card > :global(svg) {
        color: #79838d;
        margin-bottom: 16px;
    }
    .document-card input {
        margin-top: 18px;
        font-size: 13px;
        padding: 10px 8px;
    }
    .document-card input::file-selector-button {
        border: 0;
        background: #eef0f2;
        color: #353d46;
        border-radius: 4px;
        padding: 6px;
        margin-right: 6px;
        cursor: pointer;
    }
    .file-name {
        font-size: 10px;
        color: #626b75;
        line-height: 1.5;
        overflow-wrap: anywhere;
        margin: 10px 0 0;
    }
    .form-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 12px;
        border-top: 1px solid #e5e8eb;
        margin-top: 16px;
        padding-top: 16px;
    }
    .required-note {
        color: #69737d;
        font-size: 10px;
        margin-right: auto;
    }
    .primary-button,
    .secondary-button,
    .registration :global(a.primary-button) {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 18px;
        padding: 12px 20px;
        min-height: 44px;
        border-radius: 6px;
        border: 1px solid transparent;
        font-size: 15px;
        font-weight: 600;
        text-decoration: none;
        line-height: 1.5;
    }
    .primary-button,
    .registration :global(a.primary-button) {
        background: #b82429;
        color: #fff;
        border-color: #b82429;
    }
    .primary-button:hover,
    .registration :global(a.primary-button:hover) {
        background: #981d22;
        color: #fff;
    }
    .secondary-button {
        background: #fff;
        color: #555f69;
        border-color: #cfd5da;
    }
    button:focus-visible {
        outline: 2px solid #8f2930;
        outline-offset: 3px;
    }
    .secondary-button:hover {
        background: #f5f6f7;
    }
    button:disabled {
        cursor: default;
    }
    .form-actions button:disabled {
        opacity: 0.6;
    }
    .review-description {
        font-size: 12px;
        color: #606b75;
        margin-top: 8px;
    }
    .review-description summary {
        cursor: pointer;
    }
    .review-description p {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        padding-top: 8px;
        margin: 0;
    }
    .review-note {
        color: #69737d;
        font-size: 12px;
        line-height: 1.7;
        margin: 18px 0 0;
    }
    progress {
        width: 100%;
        margin-top: 18px;
        accent-color: #b82429;
    }
    @media (max-width: 1000px) {
        .registration-shell {
            grid-template-columns: 225px minmax(0, 1fr);
        }
        .registration-sidebar {
            padding: 28px 18px;
        }
        .form-card {
            margin: 24px;
            padding: 24px;
            min-height: calc(100svh - 48px);
        }
        .document-grid {
            grid-template-columns: 1fr;
        }
        .document-card {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px 16px;
            padding: 14px;
        }
        .document-card > :global(svg),
        .document-card small,
        .file-name {
            display: none;
        }
        .document-card label {
            align-self: center;
            margin: 0;
        }
        .document-card input {
            margin: 0;
        }
        .review-layout {
            grid-template-columns: 1fr;
        }
    }
    @media (max-width: 760px) {
        .registration-shell {
            display: block;
            min-height: 100svh;
        }
        .registration-sidebar {
            padding: 20px;
            border-right: 0;
            border-bottom: 1px solid #e0e3e6;
        }
        .brand {
            font-size: 20px;
            margin: 0 0 14px;
        }
        .brand span {
            font-size: 10px;
        }
        .sidebar-title {
            display: none;
        }
        .step-list {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            margin: 22px 0 0;
            gap: 6px;
        }
        .step-list button {
            flex-direction: column;
            align-items: center;
            gap: 8px;
            padding: 7px 2px;
            text-align: center;
        }
        .step-copy strong {
            font-size: 10px;
        }
        .step-copy small {
            display: none;
        }
        .step-number {
            width: 28px;
            height: 28px;
        }
        .form-card {
            margin: 20px 16px;
            padding: 24px 20px;
            min-height: auto;
        }
        .fields,
        .document-grid {
            grid-template-columns: 1fr;
        }
        h1 {
            font-size: 28px;
        }
        .eyebrow {
            font-size: 10px;
        }
        .document-card {
            display: block;
            padding: 16px;
        }
        .document-card input {
            margin-top: 12px;
        }
        .review-group dl > div {
            grid-template-columns: 1fr;
            gap: 3px;
        }
        .form-actions {
            gap: 8px;
        }
        .primary-button,
        .secondary-button {
            padding: 11px 14px;
            gap: 10px;
        }
    }
    @media (max-width: 480px) {
        input,
        textarea {
            font-size: 16px;
        }
    }
    .field-feedback {
        min-height: 18px;
        margin-top: 4px;
    }
    .field-error {
        display: flex;
        align-items: flex-start;
        gap: 6px;
        margin: 0;
        color: #a2222c;
        font-size: 12px;
        line-height: 1.5;
    }
    .field-error :global(svg) {
        flex-shrink: 0;
        margin-top: 2px;
    }
    .character-count {
        display: block;
        text-align: right;
        font-size: 10px;
        color: #727b84;
        font-variant-numeric: tabular-nums;
    }
    input[aria-invalid='true'],
    textarea[aria-invalid='true'] {
        border-color: #b82429;
        background: #fffafa;
    }
    input[readonly] {
        background: #f4f5f6;
        color: #69737d;
    }
    .draft-controls {
        margin-top: auto;
        padding-top: 16px;
    }
    .draft-save {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        min-height: 40px;
        width: 100%;
        border: 1px solid #cfd5da;
        border-radius: 6px;
        background: #fff;
        color: #353d46;
        font-size: 12px;
        font-weight: 500;
    }
    .draft-controls p {
        color: #69737d;
        font-size: 11px;
        line-height: 1.7;
        margin: 10px 0 0;
    }
    .draft-controls .draft-status {
        color: #355b48;
    }
    .draft-buttons {
        display: flex;
        gap: 8px;
    }
    .draft-delete {
        display: grid;
        place-items: center;
        flex: 0 0 36px;
        border: 1px solid #cfd5da;
        border-radius: 6px;
        background: #fff;
        color: #69737d;
    }
    .review-layout {
        display: grid;
        grid-template-columns: 1.35fr 1fr;
        gap: 28px;
    }
    .review-data {
        display: grid;
        gap: 8px;
    }
    .review-group {
        border-bottom: 1px solid #e5e8eb;
        padding-bottom: 10px;
        min-width: 0;
    }
    .review-group:last-child {
        border: 0;
        padding-bottom: 0;
    }
    .review-group-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        margin-bottom: 8px;
    }
    .review-group-heading h2 {
        font-size: 16px;
        font-weight: 600;
        margin: 0;
        color: #252a30;
    }
    .review-group-heading button {
        border: 0;
        background: transparent;
        color: #a2222c;
        font-size: 12px;
        padding: 2px 0;
        text-decoration: underline;
    }
    .review-group dl {
        display: grid;
        gap: 4px;
        margin: 0;
    }
    .review-group dl > div {
        display: grid;
        grid-template-columns: 160px minmax(0, 1fr);
        gap: 12px;
    }
    dt {
        font-size: 12px;
        line-height: 1.5;
        color: #69737d;
        font-weight: 400;
        margin: 0;
    }
    dd {
        font-size: 15px;
        line-height: 1.5;
        color: #353d46;
        margin: 0;
        overflow-wrap: anywhere;
    }
    .review-documents {
        box-shadow: 0 2px 8px #1d35470a;
        background: #fff;
        border: 1px solid #e5e8eb;
        border-radius: 6px;
        padding: 18px;
        align-self: start;
        min-width: 0;
    }
    .document-preview {
        display: flex;
        align-items: center;
        gap: 12px;
        width: 100%;
        padding: 14px 0;
        text-align: left;
        border: 0;
        border-bottom: 1px solid #e0e3e6;
        background: transparent;
        color: #353d46;
    }
    .document-thumbnail {
        display: grid;
        place-items: center;
        flex: 0 0 48px;
        height: 56px;
        background: #fff;
        border: 1px solid #e0e3e6;
        border-radius: 4px;
        overflow: hidden;
        color: #69737d;
    }
    .document-thumbnail img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .document-preview-copy {
        min-width: 0;
    }
    .document-preview-copy strong {
        display: block;
        font-size: 12px;
        font-weight: 500;
    }
    .document-preview-copy > span {
        display: block;
        font-size: 11px;
        color: #69737d;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 160px;
        margin-top: 4px;
    }
    .document-preview-copy small {
        font-size: 11px;
        color: #a2222c;
        text-decoration: underline;
        margin-top: 4px;
    }
    .document-preview:hover .document-thumbnail {
        border-color: #a2222c;
    }
    .preview-dialog {
        width: min(900px, calc(100vw - 32px));
        max-height: calc(100svh - 32px);
        padding: 0;
        border: 1px solid #dfe3e6;
        border-radius: 8px;
        margin: auto;
        background: #fff;
        color: #252a30;
    }
    .preview-dialog::backdrop {
        background: #18212999;
    }
    .preview-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        padding: 16px 20px;
        border-bottom: 1px solid #e5e8eb;
    }
    .preview-heading h2 {
        font-size: 16px;
        margin: 0;
    }
    .preview-heading button {
        display: grid;
        place-items: center;
        width: 36px;
        height: 36px;
        border: 0;
        border-radius: 4px;
        color: #353d46;
        background: #f1f3f4;
    }
    .preview-image {
        display: block;
        max-width: 100%;
        max-height: calc(100svh - 130px);
        object-fit: contain;
        margin: auto;
        padding: 16px;
    }
    .preview-dialog iframe {
        display: block;
        width: 100%;
        height: calc(100svh - 130px);
        border: 0;
    }
    @media (max-width: 1000px) {
        .document-card .field-feedback {
            grid-column: 2;
        }
        .review-layout {
            grid-template-columns: 1fr;
        }
    }
    @media (max-width: 760px) {
        .review-group dl > div {
            grid-template-columns: 1fr;
            gap: 3px;
        }
        .draft-controls {
            padding-top: 18px;
        }
        .draft-save {
            width: auto;
            padding: 8px 12px;
        }
        .review-layout {
            gap: 20px;
        }
    }
</style>
