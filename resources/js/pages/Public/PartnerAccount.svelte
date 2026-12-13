<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import {
        AlertCircle,
        ArrowLeft,
        ArrowRight,
        Eye,
        EyeOff,
        Check,
    } from 'lucide-svelte';
    import { onMount, untrack } from 'svelte';
    import type { HTMLInputAttributes } from 'svelte/elements';
    import {
        register,
        login,
        sendResetLink,
        resetPassword,
        showRegistration,
        showLogin,
        showForgotPassword,
    } from '@/actions/App/Http/Controllers/Auth/PartnerAccountAuthController';
    import { create } from '@/actions/App/Http/Controllers/PartnerApplyController';
    import AppHead from '@/components/AppHead.svelte';
    import PartnerLanguageSwitcher from '@/components/PartnerLanguageSwitcher.svelte';
    import { partnerLanguage, t } from '@/lib/partner-language.svelte';

    let {
        mode,
        email = '',
        token = '',
        status,
        passwordRequirements,
    }: {
        mode: 'register' | 'login' | 'forgot' | 'reset';
        email?: string;
        token?: string;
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
    const form = useForm({
        name: '',
        email: untrack(() => email),
        password: '',
        password_confirmation: '',
        token: untrack(() => token),
    });
    let revealed = $state<Record<string, boolean>>({});
    let formElement: HTMLFormElement;
    onMount(() => {
        formElement
            .querySelector<HTMLInputElement>('input:not([readonly])')
            ?.focus({ preventScroll: true });
    });
    const titles = $derived({
        register: t('Buat akun agen'),
        login: t('Masuk ke portal agen'),
        forgot: t('Lupa kata sandi?'),
        reset: t('Buat kata sandi baru'),
    });
    const intro = $derived({
        register: '',
        login: t('Lanjutkan pengajuan atau lihat hasil pemeriksaan agen Anda.'),
        forgot: t('Masukkan email akun Anda untuk menerima tautan pemulihan.'),
        reset: t('Gunakan kata sandi baru untuk mengamankan akun Anda.'),
    });
    const passwordLimit = $derived(
        Math.min(
            passwordRequirements.max ?? 128,
            passwordRequirements.maxBytes ?? 128,
        ),
    );
    const passwordHint = $derived(
        [
            t(`Minimal ${passwordRequirements.min} karakter`),
            ...(passwordRequirements.mixedCase
                ? [t('huruf besar dan kecil')]
                : passwordRequirements.letters
                  ? [t('huruf')]
                  : []),
            ...(passwordRequirements.numbers ? [t('angka')] : []),
            ...(passwordRequirements.symbols ? [t('simbol')] : []),
        ].join(', ') + '.',
    );
    const fields = $derived([
        ...(mode === 'register'
            ? [['name', t('Nama pemilik akun'), 'text', 'name']]
            : []),
        ['email', t('Email'), 'email', 'email'],
        ...(mode !== 'forgot'
            ? [
                  [
                      'password',
                      mode === 'reset' ? t('Kata sandi baru') : t('Kata sandi'),
                      'password',
                      mode === 'login' ? 'current-password' : 'new-password',
                  ],
              ]
            : []),
        ...(mode === 'register' || mode === 'reset'
            ? [
                  [
                      'password_confirmation',
                      t('Ulangi kata sandi'),
                      'password',
                      'new-password',
                  ],
              ]
            : []),
    ] as [Field, string, string, HTMLInputAttributes['autocomplete']][]);
    type Field = 'name' | 'email' | 'password' | 'password_confirmation';

    function validate(input: HTMLInputElement): boolean {
        const field = input.id as Field;
        const value = input.value;
        let message = '';

        if (!value.trim()) {
            message = t('Kolom ini wajib diisi.');
        } else if (value.length > input.maxLength) {
            message = t(`Maksimal ${input.maxLength} karakter.`);
        } else if (
            field === 'email' &&
            (input.validity.typeMismatch ||
                !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim()))
        ) {
            message = t('Masukkan email lengkap, misalnya nama@usaha.com.');
        } else if (field === 'password') {
            const rules = passwordRequirements;

            if (value.includes('\0')) {
                message = t('Karakter ini tidak didukung.');
            } else if (
                rules.maxBytes &&
                new TextEncoder().encode(value).length > rules.maxBytes
            ) {
                message = t(`Kata sandi maksimal ${rules.maxBytes} byte.`);
            } else if (
                mode !== 'login' &&
                (Array.from(value).length < rules.min ||
                    (rules.mixedCase &&
                        (!/\p{Ll}/u.test(value) || !/\p{Lu}/u.test(value))) ||
                    (rules.letters && !/\p{L}/u.test(value)) ||
                    (rules.numbers && !/\p{N}/u.test(value)) ||
                    (rules.symbols && !/[\p{Z}\p{S}\p{P}]/u.test(value)))
            ) {
                message = passwordHint;
            }
        } else if (
            field === 'password_confirmation' &&
            value !== form.password
        ) {
            message = t('Konfirmasi kata sandi tidak sama.');
        }

        if (message) {
            form.setError(field, message);
        } else {
            form.clearErrors(field);
        }

        return !message;
    }
    function changed(event: Event): void {
        const input = event.currentTarget as HTMLInputElement;
        const field = input.id as Field;
        input.value = input.value.slice(0, input.maxLength);
        form[field] = input.value;
        validate(input);

        if (field === 'password' && form.password_confirmation) {
            validate(
                formElement.querySelector<HTMLInputElement>(
                    '#password_confirmation',
                )!,
            );
        }
    }
    function submit(event: Event): void {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        let invalid: HTMLInputElement | undefined;

        for (const input of formElement.querySelectorAll<HTMLInputElement>(
            'input',
        )) {
            if (!validate(input) && !invalid) {
                invalid = input;
            }
        }

        if (invalid) {
            invalid.focus();

            return;
        }

        const action = {
            register,
            login,
            forgot: sendResetLink,
            reset: resetPassword,
        }[mode];
        form.post(action.url(), {
            onFinish: () => {
                const field = Object.keys(form.errors)[0];

                if (field) {
                    document.getElementById(field)?.focus();
                }
            },
            onSuccess: () => form.reset('password', 'password_confirmation'),
        });
    }
</script>

<AppHead title={titles[mode]} />
<main class="account-page" lang={partnerLanguage.value}>
    <div class="account-shell">
        <aside class="account-aside">
            <Link href={create.url()} class="brand"
                ><img
                    src="/assets/images/siwride_logo.png"
                    width="34"
                    height="34"
                    alt=""
                />SIWRIDE</Link
            >
            <div class="aside-copy">
                <p class="eyebrow">{t('PORTAL AGEN SIWRIDE')}</p>
                <h2>{t('Kemitraan Agen Travel')}</h2>
                <p>
                    {t(
                        'Ajukan agen travel dan pantau pemeriksaannya dalam satu tempat.',
                    )}
                </p>
            </div>
            <ol>
                {#each [t('Buat akun pemilik'), t('Lengkapi pengajuan agen'), t('Pantau hasil pemeriksaan')] as text, index (text)}<li
                    >
                        <span>{index + 1}</span>{text}
                    </li>{/each}
            </ol>
            <PartnerLanguageSwitcher dark />
        </aside>
        <section class="account-form" aria-labelledby="account-title">
            <Link href={create.url()} class="back"
                ><ArrowLeft size={15} aria-hidden="true" />{t(
                    'Informasi kemitraan',
                )}</Link
            >
            <h1 id="account-title">{titles[mode]}</h1>
            {#if intro[mode]}<p class="intro">{intro[mode]}</p>{/if}
            {#if status}<p class="status-message" role="status">
                    <Check size={17} aria-hidden="true" />{t(status)}
                </p>{/if}
            <form onsubmit={submit} bind:this={formElement} novalidate>
                {#each fields as [field, label, type, autocomplete] (field)}
                    <div class="field">
                        <label for={field}>{label}</label>
                        <div class:password-input={type === 'password'}>
                            <input
                                id={field}
                                type={type === 'password' && revealed[field]
                                    ? 'text'
                                    : type}
                                {autocomplete}
                                bind:value={form[field]}
                                required
                                maxlength={type === 'password'
                                    ? passwordLimit
                                    : 255}
                                readonly={mode === 'reset' && field === 'email'}
                                disabled={form.processing}
                                aria-invalid={!!form.errors[field]}
                                aria-describedby={`${field}-feedback${field === 'password' && mode !== 'login' ? ' password-hint' : ''}`}
                                oninput={changed}
                                onblur={(event) =>
                                    validate(event.currentTarget)}
                            />
                            {#if type === 'password'}<button
                                    type="button"
                                    class="toggle"
                                    disabled={form.processing}
                                    aria-label={`${revealed[field] ? t('Sembunyikan') : t('Tampilkan')} ${label.toLowerCase()}`}
                                    aria-pressed={!!revealed[field]}
                                    onclick={() =>
                                        (revealed[field] = !revealed[field])}
                                    >{#if revealed[field]}<EyeOff
                                            size={18}
                                            aria-hidden="true"
                                        />{:else}<Eye
                                            size={18}
                                            aria-hidden="true"
                                        />{/if}</button
                                >{/if}
                        </div>
                        {#if field === 'password' && mode !== 'login'}<small
                                id="password-hint">{passwordHint}</small
                            >{/if}
                        <div
                            id={`${field}-feedback`}
                            class="feedback"
                            aria-live="polite"
                        >
                            {#if form.errors[field]}<p class="error">
                                    <AlertCircle
                                        size={14}
                                        aria-hidden="true"
                                    />{t(form.errors[field])}
                                </p>{/if}
                        </div>
                    </div>
                {/each}
                {#if mode === 'login'}<Link
                        href={showForgotPassword.url()}
                        class="forgot-link">{t('Lupa kata sandi?')}</Link
                    >{/if}
                <button class="submit" type="submit" disabled={form.processing}
                    >{form.processing
                        ? t('Memproses…')
                        : {
                              register: t('Buat akun'),
                              login: t('Masuk'),
                              forgot: t('Kirim tautan pemulihan'),
                              reset: t('Simpan kata sandi'),
                          }[mode]}<ArrowRight
                        size={17}
                        aria-hidden="true"
                    /></button
                >
            </form>
            <p class="switch-link">
                {#if mode === 'register'}{t('Sudah punya akun?')}
                    <Link href={showLogin.url()}>{t('Masuk ke portal')}</Link
                    >{:else if mode === 'login'}{t('Belum punya akun?')}
                    <Link href={showRegistration.url()}
                        >{t('Buat akun agen')}</Link
                    >{:else}<Link href={showLogin.url()}
                        >{t('Kembali ke halaman masuk')}</Link
                    >{/if}
            </p>
        </section>
    </div>
</main>

<style>
    .account-page {
        --travhub-font: 'Roboto', Arial, sans-serif;
        --travhub-heading-font: 'Geologica', Arial, sans-serif;
        font-family: var(--travhub-font);
        background: #f4f5f6;
        color: #252a30;
        min-height: 100svh;
        padding: 24px;
        color-scheme: light;
        display: grid;
        place-items: center;
    }
    .account-shell {
        display: grid;
        grid-template-columns: 0.9fr 1.1fr;
        width: 100%;
        max-width: 1040px;
        background: #fff;
        border: 1px solid #e0e3e6;
        border-radius: 8px;
        overflow: clip;
    }
    .account-aside {
        background: #263a3d;
        padding: 40px;
        display: flex;
        flex-direction: column;
    }
    .account-aside :global(.brand) {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        font-size: 23px;
        font-weight: 700;
        color: #fff;
        text-decoration: none;
    }
    .aside-copy {
        margin-top: 64px;
    }
    .eyebrow {
        font-size: 10px;
        font-weight: 600;
        letter-spacing: 1.4px;
        color: #9f2428;
        margin: 28px 0 16px;
    }
    .account-aside .eyebrow {
        color: #b9ceca;
        margin: 0 0 20px;
    }
    h2 {
        color: #fff;
        font: 500 36px/1.3 var(--travhub-heading-font);
        letter-spacing: -1px;
        margin: 0 0 22px;
    }
    .aside-copy > p:last-child {
        font-size: 14px;
        line-height: 1.8;
        color: #c5d3d4;
        max-width: 290px;
        margin: 0;
    }
    ol {
        padding: 32px 0 0;
        margin: auto 0 0;
        list-style: none;
        display: grid;
        gap: 16px;
    }
    li {
        display: flex;
        align-items: center;
        gap: 14px;
        color: #d8e2e2;
        font-size: 12px;
    }
    li span {
        border: 1px solid #657b7d;
        border-radius: 50%;
        width: 26px;
        height: 26px;
        display: grid;
        place-items: center;
        font-size: 11px;
    }
    .account-form {
        padding: 36px 48px;
        min-width: 0;
    }
    .account-form :global(.back) {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #69737d;
        font-size: 12px;
        text-decoration: none;
    }
    h1 {
        font: 500 27px/1.3 var(--travhub-heading-font);
        letter-spacing: -0.6px;
        color: #252a30;
        margin: 28px 0 24px;
    }
    .intro {
        font-size: 14px;
        color: #69737d;
        line-height: 1.7;
        margin: 0 0 24px;
    }
    .field {
        margin-bottom: 12px;
    }
    label {
        font-size: 13px;
        font-weight: 500;
        color: #353d46;
        display: block;
        margin-bottom: 7px;
    }
    input {
        width: 100%;
        border: 1px solid #939fa9;
        border-radius: 6px;
        padding: 10px 12px;
        font: 14px/1.5 var(--travhub-font);
        background: #f7f9fa;
        color: #252a30;
        transition:
            border-color 150ms,
            background-color 150ms,
            box-shadow 150ms;
    }
    input:hover:not(:disabled):not(:focus) {
        border-color: #53646a;
    }
    input:focus {
        border-color: #315e64;
        background: #fff;
        box-shadow: 0 0 0 3px #315e6426;
        outline: 2px solid transparent;
        outline-offset: 2px;
    }
    .field:focus-within label {
        color: #24494e;
    }
    input[readonly] {
        background: #f4f5f6;
    }
    input[aria-invalid='true'] {
        border-color: #b82429;
        background: #fffafa;
    }
    input[aria-invalid='true']:focus {
        border-color: #b82429;
        box-shadow: 0 0 0 3px #b8242926;
    }
    button:focus-visible,
    .account-page :global(a:focus-visible) {
        outline: 2px solid #8f2930;
        outline-offset: 3px;
    }
    .password-input {
        position: relative;
    }
    .password-input input {
        padding-right: 44px;
    }
    .toggle {
        position: absolute;
        top: 1px;
        right: 1px;
        width: 42px;
        height: 41px;
        border: 0;
        border-radius: 5px;
        background: transparent;
        color: #69737d;
        display: grid;
        place-items: center;
    }
    .toggle:hover {
        background: #f1f3f4;
    }
    small {
        display: block;
        font-size: 11px;
        color: #69737d;
        margin-top: 6px;
        line-height: 1.6;
    }
    .feedback {
        margin-top: 4px;
        min-height: 4px;
    }
    .error {
        display: flex;
        gap: 6px;
        margin: 0;
        color: #a2222c;
        font-size: 12px;
        line-height: 1.5;
    }
    .error :global(svg) {
        flex-shrink: 0;
        margin-top: 2px;
    }
    .submit {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        width: 100%;
        min-height: 46px;
        padding: 12px 18px;
        background: #b82429;
        color: #fff;
        border: 0;
        border-radius: 6px;
        font-size: 13px;
        font-weight: 600;
        margin-top: 20px;
    }
    .submit:hover {
        background: #981d22;
    }
    button:disabled {
        opacity: 0.6;
        cursor: default;
    }
    .switch-link {
        color: #69737d;
        font-size: 12px;
        text-align: center;
        margin: 20px 0 0;
    }
    .switch-link :global(a),
    .account-form :global(.forgot-link) {
        color: #9f2428;
        text-decoration: underline;
        font-size: 12px;
    }
    .account-form :global(.forgot-link) {
        display: block;
        width: fit-content;
        margin-left: auto;
    }
    .status-message {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 12px;
        border: 1px solid #c4d8cd;
        border-radius: 6px;
        color: #355b48;
        background: #f4f9f6;
        font-size: 13px;
        line-height: 1.7;
    }
    .status-message :global(svg) {
        flex-shrink: 0;
        margin-top: 3px;
    }
    @media (max-width: 760px) {
        .account-page {
            padding: 12px;
        }
        .account-shell {
            grid-template-columns: 1fr;
            max-width: 540px;
        }
        .account-aside {
            padding: 24px;
        }
        .aside-copy,
        ol {
            display: none;
        }
        .account-form {
            padding: 24px;
        }
        input {
            font-size: 16px;
        }
        h1 {
            font-size: 25px;
        }
    }
</style>
