<script lang="ts">
    import { useForm, page } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import { updateGeneral } from '@/routes/admin/settings';

    let { setting } = $props();

    // svelte-ignore state_referenced_locally
    const form = useForm({
        business_name: setting.business_name,
        booking_notification_emails: setting.booking_notification_emails as string[],
        logo: null as File | null,
        recaptcha_enabled: setting.recaptcha_enabled === '1',
        recaptcha_site_key: setting.recaptcha_site_key ?? '',
        recaptcha_secret_key: setting.recaptcha_secret_key ?? '',
        xendit_enabled: setting.xendit_enabled === '1',
        xendit_secret_key: setting.xendit_secret_key ?? '',
        xendit_public_key: setting.xendit_public_key ?? '',
        xendit_webhook_token: setting.xendit_webhook_token ?? '',
        referral_commission_amount: setting.referral_commission_amount ?? '50000',
        referral_window_days: setting.referral_window_days ?? '30',
        dp_percent_default: setting.dp_percent_default ?? '30',
        platform_commission_percent: setting.platform_commission_percent ?? '10',
        min_withdrawal_amount: setting.min_withdrawal_amount ?? '100000',
    });

    let logoPreview = $derived(storagePreview(setting.logo));

    function storagePreview(path: string | null) {
        if (!path || path === '0' || path === 'false') {
            return null;
        }

        return `/storage/${path}?v=${new Date(setting.updated_at).getTime()}`;
    }

    function handleLogoChange(e: Event) {
        const file = (e.target as HTMLInputElement).files?.[0];

        if (file) {
            form.logo = file;
            const reader = new FileReader();
            reader.onload = (e) => (logoPreview = e.target?.result as string);
            reader.readAsDataURL(file);
        }
    }

    function submit(e: Event) {
        e.preventDefault();

        form.post(updateGeneral.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset('logo');
            },
        });
    }
</script>

<AppHead title="General Settings" />

<AdminLayout>
    <div class="py-3">
        <div class="mb-4">
            <h4 class="mb-0">General Settings</h4>
            <p class="text-muted mb-0">
                Customize your business identity and branding
            </p>
        </div>

        {#if page.props.flash?.success}
            <div
                class="alert alert-success alert-dismissible fade show"
                role="alert"
            >
                <i class="ti ti-circle-check me-2"></i>
                {page.props.flash.success}
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Close"
                ></button>
            </div>
        {/if}

        {#if page.props.flash?.error}
            <div
                class="alert alert-danger alert-dismissible fade show"
                role="alert"
            >
                <i class="ti ti-alert-triangle me-2"></i>
                {page.props.flash.error}
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Close"
                ></button>
            </div>
        {/if}

        <div class="row">
            <div class="col-lg-8">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom py-3">
                        <h5
                            class="card-title mb-0 d-flex align-items-center gap-2"
                        >
                            <i class="ti ti-settings fs-20 text-primary"></i>
                            Business Identity
                        </h5>
                    </div>
                    <div class="card-body p-4">
                        <form onsubmit={submit}>
                            <!-- Business Name -->
                            <div class="mb-4">
                                <label
                                    for="business_name"
                                    class="form-label fw-bold"
                                    >Business Name</label
                                >
                                <div class="input-group">
                                    <span class="input-group-text"
                                        ><i class="ti ti-building"></i></span
                                    >
                                    <input
                                        type="text"
                                        id="business_name"
                                        name="business_name"
                                        class="form-control"
                                        bind:value={form.business_name}
                                        placeholder="Enter your business name"
                                        required
                                    />
                                </div>
                                {#if form.errors.business_name}
                                    <div class="text-danger small mt-1">
                                        {form.errors.business_name}
                                    </div>
                                {/if}
                                <small class="text-muted mt-1 d-block"
                                    >This name will appear in the sidebar, tab
                                    title, and reports.</small
                                >
                            </div>

                            <hr class="my-4 opacity-50" />

                            <!-- Logo Upload -->
                            <div class="mb-4">
                                <label
                                    for="logo_input"
                                    class="form-label fw-bold d-block"
                                    >Business Logo</label
                                >
                                <div
                                    class="d-flex align-items-start gap-4 flex-column flex-md-row"
                                >
                                    <div
                                        class="logo-preview-container bg-light rounded-3 d-flex align-items-center justify-content-center border overflow-hidden p-3"
                                        style="width: 200px; height: 120px;"
                                    >
                                        {#if logoPreview}
                                            <img
                                                src={logoPreview}
                                                alt="Logo Preview"
                                                class="img-fluid"
                                                style="max-height: 100%;"
                                            />
                                        {:else}
                                            <div class="text-center text-muted">
                                                <i
                                                    class="ti ti-photo fs-32 d-block mb-1"
                                                ></i>
                                                <small>No Logo</small>
                                            </div>
                                        {/if}
                                    </div>
                                    <div class="flex-grow-1">
                                        <input
                                            id="logo_input"
                                            name="logo"
                                            type="file"
                                            class="form-control mb-2"
                                            accept="image/*"
                                            onchange={handleLogoChange}
                                        />
                                        <div class="text-muted small">
                                            <i class="ti ti-info-circle"></i> Recommended
                                            size: 250x100px. Max size: 2MB.
                                        </div>
                                        {#if form.errors.logo}
                                            <div class="text-danger small mt-1">
                                                {form.errors.logo}
                                            </div>
                                        {/if}
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4 opacity-50" />

                            <fieldset class="mb-4">
                                <legend class="form-label fw-bold">Booking Email Notifications</legend>
                                <p class="text-muted small">
                                    Each recipient gets a separate email when a customer pays in full or pays a deposit.
                                </p>
                                {#each form.booking_notification_emails as _, index (index)}
                                    {@const error = form.errors[`booking_notification_emails.${index}`]}
                                    <div class="mb-2">
                                        <label class="visually-hidden" for="recipient-{index}">Recipient {index + 1}</label>
                                        <div class="input-group">
                                            <input
                                                id="recipient-{index}"
                                                class="form-control"
                                                type="email"
                                                required
                                                maxlength="254"
                                                placeholder="name@example.com"
                                                bind:value={form.booking_notification_emails[index]}
                                                aria-invalid={!!error}
                                                aria-describedby={error ? `recipient-error-${index}` : undefined}
                                            />
                                            <button
                                                type="button"
                                                class="btn btn-outline-danger"
                                                aria-label="Remove recipient {index + 1}"
                                                disabled={form.booking_notification_emails.length === 1}
                                                onclick={() => {
                                                    form.booking_notification_emails = form.booking_notification_emails.filter((_, i) => i !== index);
                                                    form.clearErrors();
                                                }}
                                            >Remove</button>
                                        </div>
                                        {#if error}
                                            <div id="recipient-error-{index}" class="text-danger small" role="alert">{error}</div>
                                        {/if}
                                    </div>
                                {/each}
                                {#if form.errors.booking_notification_emails}
                                    <div class="text-danger small" role="alert">{form.errors.booking_notification_emails}</div>
                                {/if}
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm"
                                    disabled={form.booking_notification_emails.length >= 100}
                                    onclick={() => form.booking_notification_emails = [...form.booking_notification_emails, '']}
                                >Add Email</button>
                            </fieldset>

                            <hr class="my-4 opacity-50" />

                            <div class="mb-4">
                                <div
                                    class="d-flex align-items-center justify-content-between gap-3 flex-wrap mb-3"
                                >
                                    <div>
                                        <div class="form-label fw-bold mb-1">
                                            Google reCAPTCHA v2
                                        </div>
                                        <div class="text-muted small">
                                            Enable checkbox verification on
                                            admin and customer login pages.
                                        </div>
                                    </div>
                                    <div class="form-check form-switch m-0">
                                        <input
                                            id="recaptcha_enabled"
                                            name="recaptcha_enabled"
                                            type="checkbox"
                                            class="form-check-input"
                                            bind:checked={
                                                form.recaptcha_enabled
                                            }
                                        />
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label
                                            for="recaptcha_site_key"
                                            class="form-label fw-bold"
                                            >Site Key</label
                                        >
                                        <input
                                            id="recaptcha_site_key"
                                            name="recaptcha_site_key"
                                            type="text"
                                            class="form-control"
                                            bind:value={form.recaptcha_site_key}
                                            placeholder="Enter Google reCAPTCHA site key"
                                        />
                                        {#if form.errors.recaptcha_site_key}
                                            <div class="text-danger small mt-1">
                                                {form.errors.recaptcha_site_key}
                                            </div>
                                        {/if}
                                    </div>
                                    <div class="col-md-6">
                                        <label
                                            for="recaptcha_secret_key"
                                            class="form-label fw-bold"
                                            >Secret Key</label
                                        >
                                        <input
                                            id="recaptcha_secret_key"
                                            name="recaptcha_secret_key"
                                            type="text"
                                            class="form-control"
                                            bind:value={
                                                form.recaptcha_secret_key
                                            }
                                            placeholder="Enter Google reCAPTCHA secret key"
                                        />
                                        {#if form.errors.recaptcha_secret_key}
                                            <div class="text-danger small mt-1">
                                                {form.errors
                                                    .recaptcha_secret_key}
                                            </div>
                                        {/if}
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4 opacity-50" />

                            <!-- Online Payment Gateway -->
                            <div class="mb-4">
                                <div
                                    class="d-flex align-items-center justify-content-between gap-3 flex-wrap mb-3"
                                >
                                    <div>
                                        <div class="form-label fw-bold mb-1">
                                            Online Payment Gateway
                                        </div>
                                        <div class="text-muted small">
                                            Enable online invoice payments. Get your keys from the payment provider dashboard.
                                        </div>
                                    </div>
                                    <div class="form-check form-switch m-0">
                                        <input
                                            id="xendit_enabled"
                                            name="xendit_enabled"
                                            type="checkbox"
                                            class="form-check-input"
                                            bind:checked={form.xendit_enabled}
                                        />
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-12">
                                        <label
                                            for="xendit_secret_key"
                                            class="form-label fw-bold"
                                            >Secret Key</label
                                        >
                                        <input
                                            id="xendit_secret_key"
                                            name="xendit_secret_key"
                                            type="text"
                                            class="form-control"
                                            bind:value={form.xendit_secret_key}
                                            placeholder="xnd_production_..."
                                        />
                                        {#if form.errors.xendit_secret_key}
                                            <div class="text-danger small mt-1">
                                                {form.errors.xendit_secret_key}
                                            </div>
                                        {/if}
                                    </div>
                                    <div class="col-12">
                                        <label
                                            for="xendit_public_key"
                                            class="form-label fw-bold"
                                            >Public Key</label
                                        >
                                        <input
                                            id="xendit_public_key"
                                            name="xendit_public_key"
                                            type="text"
                                            class="form-control"
                                            bind:value={form.xendit_public_key}
                                            placeholder="xnd_public_production_..."
                                        />
                                        {#if form.errors.xendit_public_key}
                                            <div class="text-danger small mt-1">
                                                {form.errors.xendit_public_key}
                                            </div>
                                        {/if}
                                    </div>
                                    <div class="col-12">
                                        <label
                                            for="xendit_webhook_token"
                                            class="form-label fw-bold"
                                            >Webhook Verification Token</label
                                        >
                                        <input
                                            id="xendit_webhook_token"
                                            name="xendit_webhook_token"
                                            type="text"
                                            class="form-control"
                                            bind:value={form.xendit_webhook_token}
                                            placeholder="Enter payment webhook callback token"
                                        />
                                        {#if form.errors.xendit_webhook_token}
                                            <div class="text-danger small mt-1">
                                                {form.errors.xendit_webhook_token}
                                            </div>
                                        {/if}
                                        <small class="text-muted mt-1 d-block">
                                            Found in payment provider dashboard → Settings → Webhooks → Verification Token
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4 opacity-50" />

                            <!-- Payments -->
                            <div class="mb-4">
                                <div class="form-label fw-bold mb-1">Payments</div>
                                <div class="text-muted small mb-3">
                                    Configure service booking deposits, platform commission, and driver withdrawal limits.
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label for="dp_percent_default" class="form-label fw-bold">Default DP (%)</label>
                                        <input
                                            id="dp_percent_default"
                                            name="dp_percent_default"
                                            type="number"
                                            min="10"
                                            max="100"
                                            step="0.01"
                                            class="form-control"
                                            bind:value={form.dp_percent_default}
                                        />
                                        {#if form.errors.dp_percent_default}
                                            <div class="text-danger small mt-1">{form.errors.dp_percent_default}</div>
                                        {/if}
                                        <small class="text-muted mt-1 d-block">Allowed range: 10%–100%.</small>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="platform_commission_percent" class="form-label fw-bold">Platform Commission (%)</label>
                                        <input
                                            id="platform_commission_percent"
                                            name="platform_commission_percent"
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            class="form-control"
                                            bind:value={form.platform_commission_percent}
                                        />
                                        {#if form.errors.platform_commission_percent}
                                            <div class="text-danger small mt-1">{form.errors.platform_commission_percent}</div>
                                        {/if}
                                        <small class="text-muted mt-1 d-block">Allowed range: 0%–100%.</small>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="min_withdrawal_amount" class="form-label fw-bold">Minimum Withdrawal (IDR)</label>
                                        <input
                                            id="min_withdrawal_amount"
                                            name="min_withdrawal_amount"
                                            type="number"
                                            min="0"
                                            step="1000"
                                            class="form-control"
                                            bind:value={form.min_withdrawal_amount}
                                        />
                                        {#if form.errors.min_withdrawal_amount}
                                            <div class="text-danger small mt-1">{form.errors.min_withdrawal_amount}</div>
                                        {/if}
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4 opacity-50" />

                            <!-- Driver Referrals -->
                            <div class="mb-4">
                                <div class="form-label fw-bold mb-1">Driver Referrals</div>
                                <div class="text-muted small mb-3">
                                    Commission drivers earn when a booking is made through one of their published guide articles.
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="referral_commission_amount" class="form-label fw-bold">Commission per Booking (IDR)</label>
                                        <input
                                            id="referral_commission_amount"
                                            name="referral_commission_amount"
                                            type="number"
                                            min="0"
                                            class="form-control"
                                            bind:value={form.referral_commission_amount}
                                        />
                                        {#if form.errors.referral_commission_amount}
                                            <div class="text-danger small mt-1">{form.errors.referral_commission_amount}</div>
                                        {/if}
                                    </div>
                                    <div class="col-md-6">
                                        <label for="referral_window_days" class="form-label fw-bold">Attribution Window (days)</label>
                                        <input
                                            id="referral_window_days"
                                            name="referral_window_days"
                                            type="number"
                                            min="1"
                                            class="form-control"
                                            bind:value={form.referral_window_days}
                                        />
                                        {#if form.errors.referral_window_days}
                                            <div class="text-danger small mt-1">{form.errors.referral_window_days}</div>
                                        {/if}
                                        <small class="text-muted mt-1 d-block">
                                            How long after reading a guide a booking still counts as referred.
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div
                            >
                                <button
                                    type="submit"
                                    class="btn btn-primary px-4 d-flex align-items-center gap-2"
                                    disabled={form.processing}
                                >
                                    {#if form.processing}
                                        <span
                                            class="spinner-border spinner-border-sm"
                                            role="status"
                                            aria-hidden="true"
                                        ></span>
                                        Saving...
                                    {:else}
                                        <i class="ti ti-device-floppy fs-18"
                                        ></i>
                                        Save Settings
                                    {/if}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card shadow-sm border-0 bg-primary-subtle">
                    <div class="card-body p-4 text-center">
                        <div
                            class="bg-primary text-white rounded-circle mx-auto d-flex align-items-center justify-content-center mb-3"
                            style="width: 60px; height: 60px;"
                        >
                            <i class="ti ti-bulb fs-32"></i>
                        </div>
                        <h5 class="text-primary fw-bold">Branding Tip</h5>
                        <p class="text-primary fs-14 mb-0">
                            Custom logos and business names help build trust
                            with your customers. Make sure to use high-quality
                            transparent PNGs for your logo to match both light
                            and dark modes perfectly.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</AdminLayout>

<style>
    .logo-preview-container {
        border-style: dashed !important;
        border-width: 2px !important;
    }
</style>
