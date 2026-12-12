<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import {
        ArrowLeft,
        ArrowRight,
        Check,
        FileText,
        ShieldCheck,
    } from 'lucide-svelte';
    import { tick } from 'svelte';
    import {
        create,
        store,
    } from '@/actions/App/Http/Controllers/PartnerApplyController';
    import AppHead from '@/components/AppHead.svelte';

    let {
        status,
        passwordRequirements,
    }: {
        status: string | null;
        passwordRequirements: {
            min: number;
            max: number | null;
            maxBytes: number | null;
            mixedCase: boolean;
            letters: boolean;
            numbers: boolean;
            symbols: boolean;
        };
    } = $props();
    const passwordHint = $derived(
        [
            `Minimal ${passwordRequirements.min} karakter`,
            ...(passwordRequirements.mixedCase
                ? ['huruf besar dan kecil']
                : passwordRequirements.letters
                  ? ['huruf']
                  : []),
            ...(passwordRequirements.numbers ? ['angka'] : []),
            ...(passwordRequirements.symbols ? ['simbol'] : []),
        ].join(', ') + '.',
    );
    let step = $state(0);
    let formElement: HTMLFormElement;
    let heading: HTMLHeadingElement;
    const form = useForm({
        type: 'travel',
        name: '',
        contact_name: '',
        business_address: '',
        operating_city: '',
        description: '',
        nik: '',
        nib: '',
        npwp: '',
        nik_image: null as File | null,
        nib_document: null as File | null,
        npwp_document: null as File | null,
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });
    const steps = [
        [
            'Profil usaha',
            'Nama dan area layanan',
            'Kenalkan agen travel dan layanan yang Anda tawarkan.',
        ],
        [
            'Penanggung jawab',
            'Kontak dan keamanan akun',
            'Lengkapi kontak penanggung jawab dan buat kata sandi akun Anda.',
        ],
        [
            'Legalitas usaha',
            'NIB, NIK, dan NPWP',
            'Masukkan nomor identitas sesuai dokumen usaha Anda.',
        ],
        [
            'Dokumen',
            'Unggah berkas pendukung',
            'Unggah NIB, KTP penanggung jawab, dan NPWP untuk pemeriksaan.',
        ],
        [
            'Periksa pengajuan',
            'Pastikan semua sudah sesuai',
            'Periksa kembali data sebelum dikirim ke tim Siwride.',
        ],
    ];
    const businessFields = [
        ['name', 'Nama agen travel'],
        ['operating_city', 'Kota/kabupaten operasional'],
        ['business_address', 'Alamat usaha'],
    ] as const;
    const accountFields = [
        ['contact_name', 'Nama penanggung jawab', 'text', 'name'],
        ['email', 'Email aktif', 'email', 'email'],
        ['phone', 'Nomor WhatsApp', 'tel', 'tel'],
        ['password', 'Kata sandi', 'password', 'new-password'],
        [
            'password_confirmation',
            'Ulangi kata sandi',
            'password',
            'new-password',
        ],
    ] as const;
    const legalFields = [
        ['nib', 'Nomor NIB', '13 digit', '[0-9]{13}'],
        ['nik', 'NIK penanggung jawab', '16 digit', '[0-9]{16}'],
        [
            'npwp',
            'Nomor NPWP',
            '15 atau 16 digit, tanpa tanda baca',
            '[0-9]{15,16}',
        ],
    ] as const;
    const documents = [
        ['nib_document', 'Dokumen NIB'],
        ['nik_image', 'KTP penanggung jawab'],
        ['npwp_document', 'Dokumen NPWP'],
    ] as const;
    const review = $derived([
        ...businessFields.map(([field, label]) => [label, form[field]]),
        ...accountFields
            .filter(([, , type]) => type !== 'password')
            .map(([field, label]) => [label, form[field]]),
        ...legalFields.map(([field, label]) => [label, form[field]]),
        ...documents.map(([field, label]) => [
            label,
            form[field]?.name || 'Belum diunggah',
        ]),
    ]);

    function fieldStep(field: string): number {
        if (documents.some(([name]) => name === field)) {
            return 3;
        }

        if (legalFields.some(([name]) => name === field)) {
            return 2;
        }

        return accountFields.some(([name]) => name === field) ? 1 : 0;
    }
    async function goTo(next: number) {
        step = next;
        await tick();
        heading?.focus();
    }
    function validateInput(
        input: HTMLInputElement | HTMLTextAreaElement,
    ): void {
        const value =
            input.type === 'password' ? input.value : input.value.trim();
        let message = '';

        if (input.required && !value.trim() && input.type !== 'file') {
            message = 'Kolom ini wajib diisi, tidak boleh hanya spasi.';
        } else if (
            input.maxLength >= 0 &&
            [...value].length > input.maxLength
        ) {
            message = `Maksimal ${input.maxLength} karakter.`;
        } else if (input.id === 'phone') {
            const digits = value.replace(/[+()\s.-]/g, '');
            const normalized = digits.startsWith('0')
                ? '62' + digits.slice(1)
                : digits;

            if (
                !/^\+?[0-9][0-9 ().-]*$/.test(value) ||
                !/^[1-9][0-9]{7,14}$/.test(normalized)
            ) {
                message =
                    'Gunakan nomor WhatsApp valid, misalnya 081234567890 atau +6281234567890.';
            }
        } else if (input.id === 'password') {
            const rules = passwordRequirements;

            if (value.includes('\0')) {
                message = 'Kata sandi mengandung karakter yang tidak didukung.';
            } else if (
                rules.maxBytes &&
                new TextEncoder().encode(value).length > rules.maxBytes
            ) {
                message = `Kata sandi maksimal ${rules.maxBytes} byte.`;
            } else if (
                [...value].length < rules.min ||
                (rules.mixedCase &&
                    (!/\p{Ll}/u.test(value) || !/\p{Lu}/u.test(value))) ||
                (rules.letters && !/\p{L}/u.test(value)) ||
                (rules.numbers && !/\p{N}/u.test(value)) ||
                (rules.symbols && !/[\p{Z}\p{S}\p{P}]/u.test(value))
            ) {
                message = passwordHint;
            }
        } else if (
            input.id === 'password_confirmation' &&
            value !==
                formElement.querySelector<HTMLInputElement>('#password')?.value
        ) {
            message = 'Konfirmasi kata sandi tidak sama.';
        }

        if (input instanceof HTMLInputElement && input.type === 'file') {
            const file = input.files?.[0];

            if (
                file &&
                (!/\.(pdf|jpe?g|png)$/i.test(file.name) ||
                    (file.type &&
                        ![
                            'application/pdf',
                            'image/jpeg',
                            'image/png',
                        ].includes(file.type)))
            ) {
                message = 'Gunakan berkas PDF, JPG, atau PNG.';
            } else if (
                file &&
                (file.size === 0 || file.size > 5 * 1024 * 1024)
            ) {
                message =
                    file.size === 0
                        ? 'Berkas tidak boleh kosong.'
                        : 'Ukuran berkas maksimum 5 MB.';
            }
        }

        input.setCustomValidity(message);
    }
    function selectDocument(
        event: Event,
        field: (typeof documents)[number][0],
    ) {
        const input = event.currentTarget as HTMLInputElement;
        form[field] = input.files?.[0] ?? null;
        form.clearErrors(field);
        validateInput(input);
        input.reportValidity();
    }
    async function submit(event: Event) {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        const fieldsets = [...formElement.querySelectorAll('fieldset')];
        const disabled = fieldsets.map((fieldset) => fieldset.disabled);

        if (step === 4) {
            fieldsets.forEach((fieldset) => (fieldset.disabled = false));
        }

        const inputs = [
            ...formElement.querySelectorAll<
                HTMLInputElement | HTMLTextAreaElement
            >('input,textarea'),
        ];

        for (const input of inputs) {
            validateInput(input);
        }

        const invalid = inputs.find((input) => !input.checkValidity());
        fieldsets.forEach(
            (fieldset, index) => (fieldset.disabled = disabled[index]),
        );

        if (invalid) {
            await goTo(fieldStep(invalid.id));
            invalid.reportValidity();

            return;
        }

        if (step < 4) {
            await goTo(step + 1);

            return;
        }

        form.post(store.url(), {
            preserveScroll: false,
            onSuccess: () => form.reset(),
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

<AppHead title="Pendaftaran Agen Travel" />
<main class="registration">
    <div class="registration-shell">
        <aside class="registration-sidebar">
            <p class="brand">SIWRIDE<span>KEMITRAAN AGEN TRAVEL</span></p>
            <Link href={create.url()} class="back-link"
                ><ArrowLeft size={15} aria-hidden="true" /> Informasi kemitraan</Link
            >
            {#if !status}
                <nav aria-label="Tahap pendaftaran" class="step-list">
                    {#each steps as [title, hint], index (title)}
                        <button
                            type="button"
                            class:current={step === index}
                            class:complete={step > index}
                            disabled={index >= step || form.processing}
                            aria-current={step === index ? 'step' : undefined}
                            onclick={() => goTo(index)}
                        >
                            <span class="step-number"
                                >{#if step > index}<Check
                                        size={16}
                                        aria-hidden="true"
                                    />{:else}{index + 1}{/if}</span
                            >
                            <span class="step-copy"
                                ><strong>{title}</strong><small>{hint}</small
                                ></span
                            >
                        </button>
                    {/each}
                </nav>
            {/if}
            <div class="sidebar-note">
                <ShieldCheck size={20} aria-hidden="true" />
                <p>
                    Data dan dokumen Anda disimpan privat untuk pemeriksaan tim
                    Siwride.
                </p>
            </div>
        </aside>
        <section
            class="form-card"
            aria-labelledby={status ? 'success-title' : 'form-title'}
            aria-busy={form.processing}
        >
            {#if status}
                <div class="success-card">
                    <span class="success-mark"
                        ><Check size={28} aria-hidden="true" /></span
                    >
                    <p class="eyebrow">PENGAJUAN TERKIRIM</p>
                    <h1 id="success-title">
                        Terima kasih sudah mendaftarkan agen Anda.
                    </h1>
                    <p role="status">{status}</p>
                    <p>
                        Hasil pemeriksaan disampaikan melalui WhatsApp yang Anda
                        daftarkan.
                    </p>
                    <Link href={create.url()} class="primary-button"
                        >Kembali ke informasi kemitraan <ArrowRight
                            size={17}
                            aria-hidden="true"
                        /></Link
                    >
                </div>
            {:else}
                <div class="form-heading">
                    <p class="eyebrow">
                        PENDAFTARAN AGEN TRAVEL <span
                            >LANGKAH {step + 1} / 5</span
                        >
                    </p>
                    <h1 id="form-title" tabindex="-1" bind:this={heading}>
                        {steps[step][0]}
                    </h1>
                    <p class="intro">{steps[step][2]}</p>
                </div>
                {#if Object.keys(form.errors).length}
                    <div class="error-summary" role="alert">
                        <strong>Periksa kembali pengajuan Anda.</strong>
                        {#each Object.entries(form.errors) as [field, error] (field)}<button
                                type="button"
                                onclick={async () => {
                                    await goTo(fieldStep(field));
                                    document.getElementById(field)?.focus();
                                }}>{error}</button
                            >{/each}
                    </div>
                {/if}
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
                        <legend class="sr-only">Profil usaha</legend>
                        {#each businessFields as [field, label] (field)}
                            <div
                                class:full-width={field === 'business_address'}
                            >
                                <label for={field}>{label} <span>*</span></label
                                ><input
                                    id={field}
                                    bind:value={form[field]}
                                    required
                                    maxlength={field === 'business_address'
                                        ? 2000
                                        : 255}
                                    aria-invalid={!!form.errors[field]}
                                    onblur={(event) =>
                                        validateInput(event.currentTarget)}
                                    oninput={() => form.clearErrors(field)}
                                />
                            </div>
                        {/each}
                        <div class="full-width">
                            <label for="description"
                                >Tentang layanan Anda <span class="optional"
                                    >opsional</span
                                ></label
                            ><textarea
                                id="description"
                                rows="2"
                                bind:value={form.description}
                                maxlength="2000"
                                onblur={(event) =>
                                    validateInput(event.currentTarget)}
                                oninput={() => form.clearErrors('description')}
                                placeholder="Ceritakan layanan yang ditawarkan agen Anda."
                            ></textarea>
                        </div>
                    </fieldset>
                    <fieldset
                        class="fields"
                        hidden={step !== 1}
                        disabled={step !== 1 || form.processing}
                    >
                        <legend class="sr-only"
                            >Penanggung jawab dan akun</legend
                        >
                        {#each accountFields as [field, label, type, autocomplete] (field)}
                            <div>
                                <label for={field}>{label} <span>*</span></label
                                ><input
                                    id={field}
                                    {type}
                                    {autocomplete}
                                    bind:value={form[field]}
                                    required
                                    minlength={type === 'password'
                                        ? passwordRequirements.min
                                        : undefined}
                                    maxlength={type === 'password'
                                        ? (passwordRequirements.max ??
                                          undefined)
                                        : field === 'phone'
                                          ? 50
                                          : 255}
                                    aria-invalid={!!form.errors[field]}
                                    onblur={(event) =>
                                        validateInput(event.currentTarget)}
                                    oninput={() => {
                                        form.clearErrors(field);
                                        formElement
                                            .querySelector<HTMLInputElement>(
                                                '#password_confirmation',
                                            )
                                            ?.setCustomValidity('');
                                    }}
                                />
                                {#if field === 'phone'}<small
                                        >Hasil pemeriksaan dikirim melalui
                                        WhatsApp.</small
                                    >{:else if field === 'password'}<small
                                        >{passwordHint}</small
                                    >{/if}
                            </div>
                        {/each}
                    </fieldset>
                    <fieldset
                        class="fields"
                        hidden={step !== 2}
                        disabled={step !== 2 || form.processing}
                    >
                        <legend class="sr-only">Legalitas usaha</legend>
                        <div class="privacy-note full-width">
                            <ShieldCheck size={20} aria-hidden="true" />Nomor
                            identitas hanya digunakan untuk pemeriksaan
                            pengajuan agen Anda.
                        </div>
                        {#each legalFields as [field, label, hint, pattern] (field)}
                            <div>
                                <label for={field}>{label} <span>*</span></label
                                ><input
                                    id={field}
                                    bind:value={form[field]}
                                    required
                                    inputmode="numeric"
                                    {pattern}
                                    maxlength={field === 'nib' ? 13 : 16}
                                    aria-describedby={`${field}-hint`}
                                    aria-invalid={!!form.errors[field]}
                                    onblur={(event) =>
                                        validateInput(event.currentTarget)}
                                    oninput={() => form.clearErrors(field)}
                                /><small id={`${field}-hint`}>{hint}</small>
                            </div>
                        {/each}
                    </fieldset>
                    <fieldset
                        class="document-grid"
                        hidden={step !== 3}
                        disabled={step !== 3 || form.processing}
                    >
                        <legend class="sr-only">Dokumen pendukung</legend>
                        <p id="upload-hint" class="privacy-note full-width">
                            PDF, JPG, atau PNG. Maksimum 5 MB per berkas.
                            Dokumen hanya dapat dibuka admin berwenang.
                        </p>
                        {#each documents as [field, label], index (field)}
                            <div class="document-card">
                                <FileText
                                    size={25}
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                /><label for={field}
                                    >{label} <span>*</span></label
                                ><small>Dokumen {index + 1} dari 3</small><input
                                    id={field}
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    required
                                    aria-describedby="upload-hint"
                                    aria-invalid={!!form.errors[field]}
                                    onchange={(event) =>
                                        selectDocument(event, field)}
                                />
                                <p class="file-name">
                                    {form[field]?.name ||
                                        'Belum ada berkas dipilih'}
                                </p>
                            </div>
                        {/each}
                    </fieldset>
                    {#if step === 4}
                        <dl class="review-list">
                            {#each review as [label, value] (label)}<div>
                                    <dt>{label}</dt>
                                    <dd>{value}</dd>
                                </div>{/each}
                        </dl>
                        {#if form.description}<details
                                class="review-description"
                            >
                                <summary>Deskripsi layanan</summary>
                                <p>{form.description}</p>
                            </details>{/if}
                        <p class="review-note">
                            Setelah dikirim, pengajuan menunggu pemeriksaan
                            admin.
                        </p>
                    {/if}
                    {#if form.progress}<progress
                            aria-label="Progres unggahan"
                            value={form.progress.percentage}
                            max="100">{form.progress.percentage}%</progress
                        >{/if}
                    <div class="form-actions">
                        <span class="required-note">* Wajib diisi</span
                        >{#if step > 0}<button
                                type="button"
                                class="secondary-button"
                                disabled={form.processing}
                                onclick={() => goTo(step - 1)}>Kembali</button
                            >{/if}<button
                            type="submit"
                            class="primary-button"
                            disabled={form.processing}
                            >{form.processing
                                ? 'Mengirim…'
                                : step === 4
                                  ? 'Kirim pengajuan'
                                  : 'Lanjutkan'}<ArrowRight
                                size={17}
                                aria-hidden="true"
                            /></button
                        >
                    </div>
                </form>
                <p class="bottom-note">
                    Data tersimpan selama halaman ini terbuka.
                </p>
            {/if}
        </section>
    </div>
</main>

<style>
    .registration {
        --travhub-font: 'Roboto', Arial, sans-serif;
        --travhub-heading-font: 'Geologica', Arial, sans-serif;
        font-family: var(--travhub-font);
        min-height: 100svh;
        background: #edf1f3;
        color: #20343f;
        padding: 20px;
        color-scheme: light;
    }
    .registration-shell {
        max-width: 1320px;
        min-height: calc(100svh - 40px);
        margin: 0 auto;
        display: grid;
        grid-template-columns: 262px minmax(0, 1fr);
        border-radius: 18px;
        overflow: clip;
        background: #fff;
        border: 1px solid #dfe6ea;
    }
    .registration-sidebar {
        padding: 28px 22px;
        background: #172f3a;
        color: #e3ebef;
        display: flex;
        flex-direction: column;
    }
    .brand {
        font-size: 23px;
        font-weight: 800;
        letter-spacing: 1.2px;
        color: #fff;
        margin: 0 0 24px;
        line-height: 1.3;
    }
    .brand > span {
        display: block;
        font-size: 9px;
        letter-spacing: 1.8px;
        color: #a7bbc5;
        margin-top: 8px;
        font-weight: 400;
    }
    .registration :global(.back-link) {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #b8cad3;
        font-size: 12px;
        text-decoration: none;
    }
    .registration :global(.back-link:hover) {
        color: #fff;
    }
    .step-list {
        display: grid;
        gap: 6px;
        margin: 28px -8px;
    }
    .step-list button {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px 8px;
        text-align: left;
        border: 1px solid transparent;
        background: transparent;
        border-radius: 10px;
        color: #a9bdc7;
    }
    .step-number {
        display: grid;
        place-items: center;
        width: 32px;
        height: 32px;
        flex-shrink: 0;
        border: 1px solid #56717e;
        border-radius: 50%;
        font-size: 12px;
    }
    .step-copy strong {
        display: block;
        font-size: 13px;
        font-weight: 500;
        line-height: 1.5;
    }
    .step-copy small {
        display: block;
        font-size: 10px;
        margin-top: 3px;
        color: #a9bdc7;
    }
    .step-list .current {
        background: #ffffff0d;
        border-color: #ffffff15;
        color: #fff;
    }
    .step-list .current .step-number {
        background: #c52222;
        border-color: #c52222;
        color: #fff;
    }
    .step-list .complete .step-number {
        border-color: #93b9a5;
        color: #a6d5bd;
    }
    .sidebar-note {
        display: flex;
        gap: 10px;
        margin-top: auto;
        padding-top: 24px;
        border-top: 1px solid #ffffff20;
        color: #a9bdc7;
    }
    .sidebar-note :global(svg) {
        flex-shrink: 0;
    }
    .sidebar-note p {
        font-size: 11px;
        line-height: 1.7;
        margin: 0;
    }
    .form-card {
        padding: 34px 40px 22px;
        min-width: 0;
    }
    .eyebrow {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        color: #8d3131;
        font-size: 10px;
        font-weight: 600;
        letter-spacing: 1.3px;
        margin: 0 0 16px;
    }
    .eyebrow > span {
        color: #778791;
        letter-spacing: 0.8px;
    }
    h1 {
        font-size: 29px;
        line-height: 1.25;
        color: #20343f;
        letter-spacing: -0.6px;
        margin: 0 0 10px;
    }
    h1:focus {
        outline: none;
    }
    .intro {
        color: #697d88;
        font-size: 13px;
        line-height: 1.6;
        margin: 0 0 28px;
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
        gap: 20px 24px;
    }
    .full-width {
        grid-column: 1 / -1;
    }
    label {
        display: block;
        color: #344b58;
        font-size: 12px;
        font-weight: 600;
        line-height: 1.5;
        margin: 0 0 7px;
    }
    label > span {
        color: #b91c1c;
    }
    label .optional {
        font-weight: 400;
        color: #84939b;
        font-size: 11px;
        margin-left: 6px;
    }
    input,
    textarea {
        display: block;
        width: 100%;
        min-width: 0;
        border: 1px solid #d8e0e5;
        border-radius: 8px;
        padding: 10px 12px;
        background: #fff;
        color: #20343f;
        font: inherit;
        font-size: 13px;
        line-height: 1.5;
    }
    textarea {
        resize: vertical;
    }
    input:focus,
    textarea:focus {
        outline: 2px solid #416778;
        outline-offset: 2px;
    }
    input[aria-invalid='true'] {
        border-color: #b91c1c;
    }
    small {
        display: block;
        color: #7c8d97;
        font-size: 10px;
        line-height: 1.6;
        margin-top: 5px;
    }
    .privacy-note {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 16px;
        border-radius: 8px;
        background: #f1f5f7;
        color: #57707f;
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
        border: 1px solid #dfe6ea;
        border-radius: 12px;
        padding: 20px 16px;
        background: #fbfcfd;
        min-width: 0;
    }
    .document-card > :global(svg) {
        color: #65808e;
        margin-bottom: 16px;
    }
    .document-card input {
        margin-top: 18px;
        font-size: 10px;
        padding: 10px 6px;
    }
    .document-card input::file-selector-button {
        border: 0;
        background: #e7edf1;
        color: #344b58;
        border-radius: 4px;
        padding: 6px;
        margin-right: 6px;
        cursor: pointer;
    }
    .file-name {
        font-size: 10px;
        color: #697d88;
        line-height: 1.5;
        overflow-wrap: anywhere;
        margin: 10px 0 0;
    }
    .form-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 12px;
        border-top: 1px solid #e7ecef;
        margin-top: 28px;
        padding-top: 22px;
    }
    .required-note {
        color: #82929b;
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
        border-radius: 8px;
        border: 1px solid transparent;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        line-height: 1.5;
    }
    .primary-button,
    .registration :global(a.primary-button) {
        background: #c52222;
        color: #fff;
        border-color: #c52222;
    }
    .primary-button:hover,
    .registration :global(a.primary-button:hover) {
        background: #a51b1b;
        color: #fff;
    }
    .secondary-button {
        background: #fff;
        color: #566c79;
        border-color: #d8e0e5;
    }
    button:disabled {
        cursor: default;
    }
    .form-actions button:disabled {
        opacity: 0.6;
    }
    .bottom-note {
        color: #82929b;
        font-size: 10px;
        text-align: right;
        margin: 12px 0 0;
    }
    .review-list {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px 24px;
        margin: 0;
    }
    .review-list > div {
        min-width: 0;
        padding-bottom: 10px;
        border-bottom: 1px solid #e7ecef;
    }
    dt {
        color: #7c8d97;
        font-size: 10px;
        font-weight: 400;
        margin-bottom: 4px;
    }
    dd {
        color: #344b58;
        font-size: 13px;
        line-height: 1.5;
        margin: 0;
        overflow-wrap: anywhere;
    }
    .review-description {
        margin-top: 16px;
        font-size: 12px;
        color: #57707f;
    }
    .review-description summary {
        cursor: pointer;
    }
    .review-description p {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        padding-top: 10px;
    }
    .review-note {
        color: #697d88;
        font-size: 11px;
        margin: 18px 0 0;
    }
    .error-summary {
        padding: 14px;
        background: #fff5f5;
        border: 1px solid #f0d2d2;
        border-radius: 8px;
        margin-bottom: 20px;
        color: #991b1b;
        font-size: 12px;
    }
    .error-summary button {
        display: block;
        border: 0;
        padding: 3px 0;
        background: transparent;
        color: inherit;
        text-align: left;
        text-decoration: underline;
    }
    progress {
        width: 100%;
        margin-top: 18px;
        accent-color: #c52222;
    }
    .success-card {
        max-width: 600px;
        padding: 50px 0;
        margin: 0 auto;
    }
    .success-card p:not(.eyebrow) {
        color: #697d88;
        font-size: 14px;
        line-height: 1.8;
    }
    .success-card :global(.primary-button) {
        margin-top: 20px;
    }
    .success-mark {
        display: grid;
        place-items: center;
        width: 56px;
        height: 56px;
        border-radius: 50%;
        background: #edf5f0;
        color: #287b40;
        margin-bottom: 24px;
    }
    @media (max-width: 1000px) {
        .registration-shell {
            grid-template-columns: 225px minmax(0, 1fr);
        }
        .registration-sidebar {
            padding: 28px 18px;
        }
        .form-card {
            padding: 30px 26px 22px;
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
        .review-list {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 760px) {
        .registration {
            padding: 12px;
        }
        .registration-shell {
            display: block;
            min-height: calc(100svh - 24px);
        }
        .registration-sidebar {
            padding: 20px;
        }
        .brand {
            font-size: 20px;
            margin: 0 0 14px;
        }
        .brand > span {
            display: inline;
            margin-left: 12px;
            font-size: 8px;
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
            font-size: 9px;
        }
        .step-copy small,
        .sidebar-note {
            display: none;
        }
        .step-number {
            width: 28px;
            height: 28px;
        }
        .form-card {
            padding: 26px 20px;
        }
        .fields,
        .document-grid {
            grid-template-columns: 1fr;
        }
        h1 {
            font-size: 25px;
        }
        .eyebrow {
            font-size: 8px;
        }
        .document-card {
            display: block;
            padding: 16px;
        }
        .document-card input {
            margin-top: 12px;
        }
        .review-list {
            gap: 16px;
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
</style>
