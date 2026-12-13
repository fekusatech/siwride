<script lang="ts">
    import CurrencyPicker from '@/components/Template/CurrencyPicker.svelte';
    import CurrencyNotice from '@/components/Template/CurrencyNotice.svelte';
    import { page, useForm, router } from '@inertiajs/svelte';
    import { onMount, onDestroy } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Header from '@/components/Template/Header.svelte';
    import Footer from '@/components/Template/Footer.svelte';
    import Preloader from '@/components/Template/Preloader.svelte';
    import DatePicker from '@/components/DatePicker.svelte';
    import TimePicker from '@/components/TimePicker.svelte';
    import {
        getMinPickupTime,
        formatEarliestTime,
        formatTime12,
        isPickupTimeValid,
    } from '@/lib/pickupTime';
    import { formatMoney as formatRupiah } from '@/lib/currency';

    interface VehicleCategory {
        id: number;
        title: string;
        description: string;
        passenger_capacity: number | null;
        luggage_capacity: number | null;
        advantages: string[] | null;
        base_price: string;
        price_per_km: string;
        image_url: string;
        vehicle_type: string;
    }

    let { transfer, vehicleCategory, paymentProvider = 'xendit' } = $props<{
        transfer: {
            pickup: string;
            dropoff: string;
            date: string;
            time: string;
            passengers: string;
            trip_type?: string;
            return_date?: string;
            return_time?: string;
            pickup_lat?: number | string | null;
            pickup_lng?: number | string | null;
            dropoff_lat?: number | string | null;
            dropoff_lng?: number | string | null;
        };
        vehicleCategory: VehicleCategory | null;
        paymentProvider?: 'doku' | 'xendit';
    }>();

    const providerName = $derived(paymentProvider === 'doku' ? 'DOKU' : 'Xendit');
    let stepError = $state('');
    let isValidatingEmail = $state(false);
    let emailError = $state('');
    let showPassword = $state(false);
    let showConfirmPassword = $state(false);

    const settings = $derived(page.props.settings as any);
    const recaptchaEnabled = $derived(settings.recaptcha_enabled === '1');
    const EXTRAS = $derived(
        Array.isArray(settings.booking_extras)
            ? settings.booking_extras.map((e) => ({
                  ...e,
                  price: Number(e.price) || 0,
              }))
            : [],
    );

    // const EXTRAS = $derived(
    //     Array.isArray(settings.booking_extras)
    //         ? settings.booking_extras.map(e => ({ ...e, price: Number(e.price) || 0 }))
    //         : []
    // );

    let selectedExtras = $state<string[]>([]);
    let showNotes = $state(false);
    let showSummaryMobile = $state(false);

    // Phone is split into a country code and the local number, joined on submit.
    const COUNTRY_CODES = ['+62', '+61', '+65', '+60', '+44', '+1', '+86', '+81', '+82', '+91', '+49', '+33', '+31', '+7', '+971'];
    let phoneCode = $state('+62');
    let phoneLocal = $state('');

    const form = useForm({
        customer_name: '',
        email: '',
        customer_phone: '',
        pickup_address: transfer?.pickup || '',
        dropoff_address: transfer?.dropoff || '',
        pickup_latitude: '' as string | number,
        pickup_longitude: '' as string | number,
        dropoff_latitude: '' as string | number,
        dropoff_longitude: '' as string | number,
        date: transfer?.date || '',
        time: transfer?.time || '',
        passengers: transfer?.passengers || '1',
        vehicle_category_id: vehicleCategory?.id
            ? String(vehicleCategory.id)
            : '',
        vehicle_type: vehicleCategory?.vehicle_type || '',
        notes: '',
        extras: [] as { id: string; label: string; price: number }[],
        flight_number: '',
        create_account: false,
        password: '',
        password_confirmation: '',
        'g-recaptcha-response': '',
        trip_type: (transfer?.trip_type || 'one_way') as string,
        return_date: transfer?.return_date || '',
        return_time: transfer?.return_time || '',
    });

    const isRoundTrip = $derived(form.trip_type === 'round_trip');

    // Sync extras into form
    $effect(() => {
        form.extras = selectedExtras.map((id) => {
            const extra = EXTRAS.find((e) => e.id === id);
            return { id, label: extra?.label ?? id, price: extra?.price ?? 0 };
        });
    });

    // Pre-fill from auth customer — auto-fill when logged in
    let useProfileData = $state(false);

    // Auto-enable profile data if customer is logged in
    onMount(() => {
        if ((page.props as any).auth?.customer) {
            useProfileData = true;
        }
    });

    $effect(() => {
        if (useProfileData && (page.props as any).auth?.customer) {
            const c = (page.props as any).auth.customer;
            form.customer_name = c.name || '';
            form.email = c.email || '';
            if (c.phone) setPhone(c.phone);
        }
    });

    /** Splits a stored phone like "+62 812..." into the code picker and local part. */
    function setPhone(raw: string) {
        const value = raw.replace(/\s+/g, ' ').trim();
        const code = COUNTRY_CODES.filter((c) => value.startsWith(c)).sort((a, b) => b.length - a.length)[0];
        if (code) {
            phoneCode = code;
            phoneLocal = value.slice(code.length).trim();
        } else {
            phoneLocal = value.replace(/^0/, '');
        }
    }

    $effect(() => {
        const local = phoneLocal.replace(/[^0-9\s-]/g, '').replace(/^0+/, '').trim();
        form.customer_phone = local ? `${phoneCode} ${local}` : '';
    });

    // Keep what the customer typed if they refresh or step back to change the trip.
    const DRAFT_KEY = 'siwride.checkout.draft';
    onMount(() => {
        try {
            const draft = JSON.parse(sessionStorage.getItem(DRAFT_KEY) || 'null');
            if (draft && !(page.props as any).auth?.customer) {
                form.customer_name ||= draft.customer_name || '';
                form.email ||= draft.email || '';
                if (draft.phoneLocal && !phoneLocal) {
                    phoneCode = draft.phoneCode || '+62';
                    phoneLocal = draft.phoneLocal;
                }
            }
            if (draft) {
                form.flight_number ||= draft.flight_number || '';
                form.notes ||= draft.notes || '';
                showNotes = !!form.notes;
                if (Array.isArray(draft.selectedExtras)) selectedExtras = draft.selectedExtras;
            }
        } catch {
            /* ignore unreadable drafts */
        }
    });
    $effect(() => {
        const draft = {
            customer_name: form.customer_name,
            email: form.email,
            phoneCode,
            phoneLocal,
            flight_number: form.flight_number,
            notes: form.notes,
            selectedExtras,
        };
        try {
            sessionStorage.setItem(DRAFT_KEY, JSON.stringify(draft));
        } catch {
            /* storage unavailable */
        }
    });

    const isAirportPickup = $derived(/airport|bandara|\(DPS\)|\bDPS\b/i.test(form.pickup_address || ''));

    /** Estimated zone-based price returned by /booking/estimate-price (null = no zone match). */
    let estimatedBasePrice = $state<number | null>(null);
    let priceZoneInfo = $state<{
        pickup_zone: string | null;
        dropoff_zone: string | null;
        distance_km: number | null;
    }>({
        pickup_zone: null,
        dropoff_zone: null,
        distance_km: null,
    });
    let exactDistanceStr = $state<string | null>(null);
    let exactDurationStr = $state<string | null>(null);
    let isPricingLoaded = $state(false);
    let zoneError = $state<string | null>(null);

    let fullPickupAddress = $state<string | null>(null);
    let fullDropoffAddress = $state<string | null>(null);

    /** Geocodes an address string via the backend (Nominatim) and returns {lat, lng, formatted} or null. */
    async function geocodeAddress(
        address: string,
    ): Promise<{ lat: number; lng: number; formatted: string } | null> {
        try {
            const res = await fetch(
                `/locations/geocode?address=${encodeURIComponent(address)}`,
                {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );
            if (!res.ok) return null;
            const data = await res.json();
            return { lat: data.lat, lng: data.lng, formatted: data.formatted };
        } catch {
            return null;
        }
    }

    /** Calls the estimate-price API and stores the result. */
    async function fetchPriceEstimate(
        pLat: number,
        pLng: number,
        dLat: number,
        dLng: number,
    ) {
        try {
            const url = `/booking/estimate-price?pickup_latitude=${pLat}&pickup_longitude=${pLng}&dropoff_latitude=${dLat}&dropoff_longitude=${dLng}`;
            const res = await fetch(url, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!res.ok) {
                if (res.status === 422) {
                    const errData = await res.json();
                    zoneError = errData.error;
                }
                return;
            }
            zoneError = null;
            const data = await res.json();
            priceZoneInfo = {
                pickup_zone: data.pickup_zone,
                dropoff_zone: data.dropoff_zone,
                distance_km: data.distance_km,
            };
            if (data.distance_km != null) {
                exactDistanceStr = `${data.distance_km} km`;
            }
            if (data.duration_minutes != null) {
                exactDurationStr = `${data.duration_minutes} min`;
            }
            // Find price for the current vehicle category
            const match = data.prices?.find(
                (p: any) => p.id === vehicleCategory?.id,
            );
            if (match?.estimated_price != null) {
                estimatedBasePrice = match.estimated_price;
            }
        } catch {
            // silently ignore — will fall back to price_per_km × avg distance
        } finally {
            isPricingLoaded = true;
        }
    }

    /** Geocodes both addresses then fetches the price estimate. */
    async function geocodeAndEstimate() {
        const pickupAddr = transfer?.pickup;
        const dropoffAddr = transfer?.dropoff;
        if (!pickupAddr || !dropoffAddr) {
            isPricingLoaded = true;
            return;
        }

        const known = (lat: unknown, lng: unknown) =>
            lat != null && lng != null && lat !== '' && lng !== ''
                ? { lat: Number(lat), lng: Number(lng), formatted: '' }
                : null;
        // Reuse the coordinates chosen on the vehicle page so the price can't drift.
        const [pickupCoords, dropoffCoords] = await Promise.all([
            known(transfer?.pickup_lat, transfer?.pickup_lng) ?? geocodeAddress(pickupAddr),
            known(transfer?.dropoff_lat, transfer?.dropoff_lng) ?? geocodeAddress(dropoffAddr),
        ]);

        if (pickupCoords) {
            form.pickup_latitude = pickupCoords.lat;
            form.pickup_longitude = pickupCoords.lng;
            fullPickupAddress = pickupCoords.formatted || null;
        }
        if (dropoffCoords) {
            form.dropoff_latitude = dropoffCoords.lat;
            form.dropoff_longitude = dropoffCoords.lng;
            fullDropoffAddress = dropoffCoords.formatted || null;
        }

        if (pickupCoords && dropoffCoords) {
            await fetchPriceEstimate(
                pickupCoords.lat,
                pickupCoords.lng,
                dropoffCoords.lat,
                dropoffCoords.lng,
            );
        } else {
            zoneError = 'We could not locate this route. Please re-select your pickup and drop-off.';
            isPricingLoaded = true;
        }
    }

    // Computed totals
    let extrasTotal = $derived(
        selectedExtras.reduce((sum, id) => {
            const extra = EXTRAS.find((e) => e.id === id);
            return sum + (extra?.price ?? 0);
        }, 0),
    );
    /**
     * Base price: prefer zone-estimated price; fall back to price_per_km × 40 km average;
     * final fallback is 0 (shows 'Calculating...' until resolved).
     */
    let basePrice = $derived(estimatedBasePrice ?? 0);
    /**
     * Compute final price:
     * - One-way: basePrice + extrasTotal
     * - Round-trip: (basePrice + extrasTotal) x 2
     */
    const totalPrice = $derived.by(() => {
        const basePrice = estimatedBasePrice || 0;
        return isRoundTrip ? (basePrice + extrasTotal) * 2 : basePrice + extrasTotal;
    });

    /** Reactive clock — ticks every minute so the earliest-time notice stays fresh. */
    let now = $state(new Date());

    let clockInterval: ReturnType<typeof setInterval>;

    /** Minimum pickup time — recalculates every minute via the `now` clock. */
    const minTime = $derived(getMinPickupTime(form.date, now));

    const timeError = $derived.by(() => {
        if (form.time && !isPickupTimeValid(form.date, form.time, now)) {
            return `Please select a pickup time at least 30 minutes from now. Earliest available: ${formatEarliestTime(form.date, now)}`;
        }
        return null;
    });

    const returnDateError = $derived.by(() => {
        if (isRoundTrip && form.date && form.return_date && form.return_date < form.date) {
            return 'Return date cannot be before departure date.';
        }
        return null;
    });

    const returnMinTime = $derived.by(() => {
        if (!isRoundTrip || !form.date || !form.time || !form.return_date) return '';
        if (form.return_date === form.date) {
            const gapHours = 3;
            const [hours, minutes] = form.time.split(':').map(Number);
            const returnHours = hours + gapHours;
            if (returnHours >= 24) return '23:59';
            return `${String(returnHours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`;
        }
        return '';
    });

    const returnTimeError = $derived.by(() => {
        if (isRoundTrip && form.date && form.return_date === form.date && form.time && form.return_time) {
            if (returnMinTime && form.return_time < returnMinTime) {
                return `Return time must be at least ${returnMinTime}`;
            }
        }
        return null;
    });

    function formatDisplayDate(isoDate: string): string {
        if (!isoDate) return '';
        const [y, m, d] = isoDate.split('-').map(Number);
        const months = [
            'Jan',
            'Feb',
            'Mar',
            'Apr',
            'May',
            'Jun',
            'Jul',
            'Aug',
            'Sep',
            'Oct',
            'Nov',
            'Dec',
        ];
        return `${d} ${months[m - 1]} ${y}`;
    }

    const validateName = (e: Event) => {
        const t = e.target as HTMLInputElement;
        t.value = t.value.replace(/[^A-Za-z\s.'\-]/g, '');
        form.customer_name = t.value;
    };
    const validatePhone = (e: Event) => {
        const t = e.target as HTMLInputElement;
        t.value = t.value.replace(/[^0-9\s\-]/g, '');
        phoneLocal = t.value;
    };
    const validateEmailInput = (e: Event) => {
        const t = e.target as HTMLInputElement;
        t.value = t.value.replace(/\s/g, '');
        form.email = t.value;
        if (t.value.length > 0) {
            emailError = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(t.value)
                ? ''
                : 'Please enter a valid email address';
        } else {
            emailError = '';
        }
    };

    function editTransferDetails() {
        router.get('/booking/airport-transfer', {
            pickup: form.pickup_address,
            dropoff: form.dropoff_address,
            date: form.date,
            time: form.time,
            passengers: form.passengers,
            trip_type: form.trip_type,
            return_date: form.return_date,
            return_time: form.return_time,
        });
    }

    const canPay = $derived(isPricingLoaded && !zoneError && totalPrice > 0);

    /** Validates the whole page at once; returns the first problem or null. */
    async function validateAll(): Promise<string | null> {
        if (!form.pickup_address || !form.dropoff_address) return 'Please choose your pickup and drop-off.';
        if (!form.date) return 'Please select a transfer date.';
        if (!form.time) return 'Please select a pickup time.';
        if (timeError) return timeError;
        if (isRoundTrip && (!form.return_date || !form.return_time)) return 'Please add your return date and time.';
        if (returnDateError) return returnDateError;
        if (returnTimeError) return returnTimeError;
        if (!form.customer_name || form.customer_name.trim().length < 3) return 'Please enter your full name.';
        if (!form.email || emailError) return 'Please enter a valid email address.';
        if (phoneLocal.replace(/\D/g, '').length < 6) return 'Please enter a phone or WhatsApp number so your driver can reach you.';
        if (form.create_account && (!form.password || form.password.length < 8)) return 'Password must be at least 8 characters.';
        if (form.create_account && form.password !== form.password_confirmation) return 'Passwords do not match.';
        if (recaptchaEnabled && !form['g-recaptcha-response']) return 'Please complete the reCAPTCHA verification.';
        if (!(page.props as any).auth?.customer && form.create_account) {
            isValidatingEmail = true;
            try {
                const res = await fetch('/booking/validate-email', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    },
                    body: JSON.stringify({ email: form.email, create_account: form.create_account }),
                });
                const data = await res.json();
                if (!data.valid) return data.message || 'Email validation failed.';
            } catch {
                return 'Unable to validate email. Please try again.';
            } finally {
                isValidatingEmail = false;
            }
        }
        return null;
    }

    function submitForm() {
        form.transform((data) => {
            const combinedNotes = data.notes || '';

            let finalPickup = data.pickup_address;
            if (
                fullPickupAddress &&
                fullPickupAddress !== data.pickup_address
            ) {
                if (fullPickupAddress.startsWith(data.pickup_address)) {
                    finalPickup = fullPickupAddress;
                } else {
                    finalPickup = `${data.pickup_address}, ${fullPickupAddress}`;
                }
            }

            let finalDropoff = data.dropoff_address;
            if (
                fullDropoffAddress &&
                fullDropoffAddress !== data.dropoff_address
            ) {
                if (fullDropoffAddress.startsWith(data.dropoff_address)) {
                    finalDropoff = fullDropoffAddress;
                } else {
                    finalDropoff = `${data.dropoff_address}, ${fullDropoffAddress}`;
                }
            }

            return {
                ...data,
                pickup_address: finalPickup,
                dropoff_address: finalDropoff,
                notes: combinedNotes.trim(),
                flight_number: (data.flight_number || '').trim().toUpperCase(),
            };
        }).post('/orders', {
            onSuccess: () => {
                try {
                    sessionStorage.removeItem(DRAFT_KEY);
                } catch {
                    /* ignore */
                }
                form.reset();
            },
            onError: (errors) => {
                stepError = Object.values(errors)[0] as string;
                document.querySelector('.checkout-main')?.scrollIntoView({ behavior: 'smooth' });
            },
            onFinish: () => {
                form['g-recaptcha-response'] = '';
                if (
                    recaptchaEnabled &&
                    window.grecaptcha &&
                    recaptchaWidgetId !== null
                ) {
                    try {
                        window.grecaptcha.reset(recaptchaWidgetId);
                    } catch {
                        /* ignore */
                    }
                    recaptchaWidgetId = null;
                }
            },
        });
    }

    async function handleSubmit(e: Event) {
        e.preventDefault();
        stepError = '';
        if (!canPay) return;
        const problem = await validateAll();
        if (problem) {
            stepError = problem;
            document.querySelector('.checkout-main')?.scrollIntoView({ behavior: 'smooth' });
            return;
        }
        submitForm();
    }

    let recaptchaWidgetId = $state<number | null>(null);

    /**
     * Explicitly renders the reCAPTCHA widget inside #checkout-recaptcha-container.
     * Called once the page has mounted (the container is always rendered).
     */
    function renderRecaptchaWidget() {
        if (!recaptchaEnabled) return;
        const container = document.getElementById(
            'checkout-recaptcha-container',
        );
        if (!container) return;

        // Reset existing widget if already rendered
        if (recaptchaWidgetId !== null && window.grecaptcha) {
            try {
                window.grecaptcha.reset(recaptchaWidgetId);
            } catch {
                /* ignore */
            }
            return;
        }

        if (window.grecaptcha && window.grecaptcha.render) {
            recaptchaWidgetId = window.grecaptcha.render(container, {
                sitekey: settings.recaptcha_site_key,
                callback: (token: string) => {
                    form['g-recaptcha-response'] = token;
                },
                'expired-callback': () => {
                    form['g-recaptcha-response'] = '';
                },
            });
        } else {
            // Script not yet loaded — inject it with an onload callback
            if (!document.querySelector('script[src*="recaptcha/api.js"]')) {
                (window as any).onCheckoutRecaptchaLoad = () => {
                    const el = document.getElementById(
                        'checkout-recaptcha-container',
                    );
                    if (el && window.grecaptcha) {
                        recaptchaWidgetId = window.grecaptcha.render(el, {
                            sitekey: settings.recaptcha_site_key,
                            callback: (token: string) => {
                                form['g-recaptcha-response'] = token;
                            },
                            'expired-callback': () => {
                                form['g-recaptcha-response'] = '';
                            },
                        });
                    }
                };
                const script = document.createElement('script');
                script.src =
                    'https://www.google.com/recaptcha/api.js?onload=onCheckoutRecaptchaLoad&render=explicit';
                script.async = true;
                script.defer = true;
                document.head.appendChild(script);
            }
        }
    }

    onMount(() => {
        if (recaptchaEnabled) {
            setTimeout(() => renderRecaptchaWidget(), 50);
        }
    });

    onMount(() => {
        // Tick every 60 seconds so the "Earliest pickup" notice and validation
        // stay accurate while the customer fills in the form — no page refresh needed.
        clockInterval = setInterval(() => {
            now = new Date();
        }, 60_000);

        // Geocode pickup/dropoff and fetch zone-based price estimate
        geocodeAndEstimate();
    });

    onDestroy(() => {
        clearInterval(clockInterval);
    });
</script>

<AppHead title="Checkout - Siwride" />
<Preloader />

<div class="page-wrapper">
    <Header />

    <div class="co-head">
        <div class="container">
            <ol class="co-progress" aria-label="Booking progress">
                <li class="co-progress__done"><i class="fas fa-check"></i> Vehicle</li>
                <li class="co-progress__current" aria-current="step">Your details</li>
                <li>Payment</li>
            </ol>
            <h2 class="co-head__title">Complete your booking</h2>
        </div>
    </div>

    <section class="co-section">
        <div class="container">
            <!-- Mobile: collapsible order summary, like the total bar on Welcome Pickups -->
            <button
                type="button"
                class="co-mobile-summary"
                aria-expanded={showSummaryMobile}
                onclick={() => (showSummaryMobile = !showSummaryMobile)}
            >
                <span>
                    <strong>{vehicleCategory?.title ?? 'Transfer'}</strong>
                    <small>{form.date ? formatDisplayDate(form.date) : ''}{form.time ? ` · ${formatTime12(form.time)}` : ''}</small>
                </span>
                <span class="co-mobile-summary__total">
                    {#if !isPricingLoaded}
                        <i class="fas fa-spinner fa-spin"></i>
                    {:else}
                        {formatRupiah(totalPrice)}
                    {/if}
                    <i class="fas fa-chevron-{showSummaryMobile ? 'up' : 'down'}"></i>
                </span>
            </button>

            <div class="checkout-layout">
                <div class="checkout-main">
                    {#if stepError}
                        <div class="alert-error" role="alert">
                            <i class="fas fa-exclamation-circle"></i>
                            {stepError}
                        </div>
                    {/if}

                    <form onsubmit={handleSubmit} novalidate>
                        <!-- Trip: read-only summary, edit goes back to the vehicle page with everything filled -->
                        <div class="step-card">
                            <div class="step-card__header co-card-head">
                                <div>
                                    <h4>Your trip</h4>
                                    <p>{isRoundTrip ? 'Round-trip · outbound and return' : 'One-way transfer'}</p>
                                </div>
                                <button type="button" class="co-link-btn" onclick={editTransferDetails}>
                                    <i class="fas fa-pen"></i> Change
                                </button>
                            </div>
                            <div class="step-card__body">
                                <div class="co-trip">
                                    <div class="co-trip__route">
                                        <div class="sidebar-route-point">
                                            <span class="sidebar-route-dot sidebar-route-dot--from"></span>
                                            <span class="sidebar-route-text">{form.pickup_address || '—'}</span>
                                        </div>
                                        <div class="sidebar-route-line"></div>
                                        <div class="sidebar-route-point">
                                            <span class="sidebar-route-dot sidebar-route-dot--to"></span>
                                            <span class="sidebar-route-text">{form.dropoff_address || '—'}</span>
                                        </div>
                                    </div>
                                    <div class="co-trip__meta">
                                        <span><i class="fas fa-calendar-alt"></i> {form.date ? formatDisplayDate(form.date) : '—'}</span>
                                        <span><i class="fas fa-users"></i> {form.passengers} {Number(form.passengers) === 1 ? 'passenger' : 'passengers'}</span>
                                        {#if exactDistanceStr}
                                            <span><i class="fas fa-road"></i> {exactDistanceStr}{exactDurationStr ? ` · ${exactDurationStr}` : ''}</span>
                                        {/if}
                                    </div>
                                </div>

                                <div class="form-row co-trip__times">
                                    <div class="form-group">
                                        <label class="form-label" for="co_time">Pickup time *</label>
                                        <TimePicker
                                            id="co_time"
                                            bind:value={form.time}
                                            placeholder="Select pickup time"
                                            required
                                            {minTime}
                                        />
                                        {#if minTime}
                                            <p class="co-time-notice" style="font-size:13px;">
                                                <i class="fas fa-info-circle"></i>
                                                Earliest pickup today: <strong>{formatEarliestTime(form.date, now)}</strong>
                                            </p>
                                        {/if}
                                        {#if timeError}
                                            <p class="co-field-error"><i class="fas fa-exclamation-circle"></i> {timeError}</p>
                                        {/if}
                                    </div>
                                    {#if isAirportPickup}
                                        <div class="form-group">
                                            <label class="form-label" for="co_flight">Flight number</label>
                                            <input
                                                id="co_flight"
                                                type="text"
                                                bind:value={form.flight_number}
                                                class="premium-input"
                                                placeholder="e.g. GA 401"
                                                maxlength="20"
                                                autocomplete="off"
                                            />
                                            <small class="co-hint">Helps your driver plan around delays.</small>
                                        </div>
                                    {/if}
                                </div>

                                {#if isRoundTrip}
                                    <div class="co-return-trip-section">
                                        <div class="co-return-trip-header">
                                            <i class="fas fa-undo-alt"></i>
                                            Return: {form.dropoff_address || '—'} → {form.pickup_address || '—'}
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group">
                                                <label class="form-label" for="co_return_date">Return date *</label>
                                                <DatePicker
                                                    id="co_return_date"
                                                    bind:value={form.return_date}
                                                    placeholder="Select return date"
                                                    required={isRoundTrip}
                                                    minDate={form.date}
                                                />
                                                {#if returnDateError}
                                                    <p class="co-field-error"><i class="fas fa-exclamation-circle"></i> {returnDateError}</p>
                                                {/if}
                                            </div>
                                            <div class="form-group">
                                                <label class="form-label" for="co_return_time">Return pickup time *</label>
                                                <TimePicker
                                                    id="co_return_time"
                                                    bind:value={form.return_time}
                                                    placeholder="Select return time"
                                                    required={isRoundTrip}
                                                    minTime={returnMinTime}
                                                />
                                                {#if returnTimeError}
                                                    <p class="co-field-error"><i class="fas fa-exclamation-circle"></i> {returnTimeError}</p>
                                                {/if}
                                            </div>
                                        </div>
                                    </div>
                                {/if}
                            </div>
                        </div>

                        <!-- Contact -->
                        <div class="step-card">
                            <div class="step-card__header">
                                <h4>Your details</h4>
                                <p>We send your booking and driver details here.</p>
                            </div>
                            <div class="step-card__body">
                                {#if (page.props as any).auth?.customer}
                                    <div class="use-profile-box">
                                        <label class="checkbox-label">
                                            <input type="checkbox" bind:checked={useProfileData} />
                                            Use my saved profile information
                                        </label>
                                    </div>
                                {/if}
                                <div class="form-row">
                                    <div class="form-group">
                                        <label class="form-label" for="co_name">Full name *</label>
                                        <input
                                            id="co_name"
                                            type="text"
                                            value={form.customer_name}
                                            oninput={validateName}
                                            class="premium-input"
                                            placeholder="As on your passport or ID"
                                            minlength="3"
                                            maxlength="100"
                                            autocomplete="name"
                                            disabled={useProfileData}
                                        />
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="co_email">Email *</label>
                                        <input
                                            id="co_email"
                                            type="email"
                                            value={form.email}
                                            oninput={validateEmailInput}
                                            class="premium-input {emailError ? 'input-error' : ''}"
                                            placeholder="you@example.com"
                                            maxlength="100"
                                            autocomplete="email"
                                            disabled={useProfileData}
                                        />
                                        {#if emailError}<small class="error-text">{emailError}</small>{/if}
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="co_phone">Phone / WhatsApp *</label>
                                    <div class="co-phone">
                                        <select
                                            class="premium-input co-phone__code"
                                            bind:value={phoneCode}
                                            aria-label="Country code"
                                        >
                                            {#each COUNTRY_CODES as code}
                                                <option value={code}>{code}</option>
                                            {/each}
                                        </select>
                                        <input
                                            id="co_phone"
                                            type="tel"
                                            value={phoneLocal}
                                            oninput={validatePhone}
                                            class="premium-input"
                                            placeholder="812 3456 7890"
                                            maxlength="20"
                                            autocomplete="tel-national"
                                            inputmode="tel"
                                        />
                                    </div>
                                    <small class="co-hint">Your driver contacts you on this number on the day.</small>
                                </div>

                                {#if !(page.props as any).auth?.customer}
                                    <div class="create-account-box">
                                        <label class="checkbox-label">
                                            <input type="checkbox" bind:checked={form.create_account} />
                                            Create an account for faster booking next time
                                        </label>
                                        <span class="login-link">Already have an account? <a href="/customer/login">Log in</a></span>
                                    </div>
                                    {#if form.create_account}
                                        <div class="form-row" style="margin-top: 16px;">
                                            <div class="form-group">
                                                <label class="form-label" for="co_password">Password *</label>
                                                <div class="pw-wrap">
                                                    <input
                                                        id="co_password"
                                                        type={showPassword ? 'text' : 'password'}
                                                        bind:value={form.password}
                                                        class="premium-input"
                                                        placeholder="Min. 8 characters"
                                                        autocomplete="new-password"
                                                    />
                                                    <button type="button" class="pw-toggle" aria-label="Show password" onclick={() => (showPassword = !showPassword)}>
                                                        <i class="fas {showPassword ? 'fa-eye-slash' : 'fa-eye'}"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="form-label" for="co_password2">Confirm password *</label>
                                                <div class="pw-wrap">
                                                    <input
                                                        id="co_password2"
                                                        type={showConfirmPassword ? 'text' : 'password'}
                                                        bind:value={form.password_confirmation}
                                                        class="premium-input"
                                                        placeholder="Repeat password"
                                                        autocomplete="new-password"
                                                    />
                                                    <button type="button" class="pw-toggle" aria-label="Show password" onclick={() => (showConfirmPassword = !showConfirmPassword)}>
                                                        <i class="fas {showConfirmPassword ? 'fa-eye-slash' : 'fa-eye'}"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    {/if}
                                {/if}
                            </div>
                        </div>

                        <!-- Extras + notes -->
                            <div class="step-card">
                                <div class="step-card__header">
                                    <h4>Extras <span class="co-optional">optional</span></h4>
                                </div>
                                <div class="step-card__body">
                                    {#if EXTRAS.length > 0}
                                        <div class="extras-list">
                                            {#each EXTRAS as extra}
                                                {@const isOn = selectedExtras.includes(extra.id)}
                                                <label class="extra-card {isOn ? 'extra-card--selected' : ''}">
                                                    <input
                                                        type="checkbox"
                                                        class="extra-checkbox"
                                                        checked={isOn}
                                                        onchange={() => {
                                                            selectedExtras = isOn
                                                                ? selectedExtras.filter((id) => id !== extra.id)
                                                                : [...selectedExtras, extra.id];
                                                        }}
                                                    />
                                                    <div class="extra-card__content">
                                                        <div class="extra-card__top">
                                                            <span class="extra-label">{extra.label}</span>
                                                            {#if extra.price > 0}
                                                                <span class="extra-price">+{formatRupiah(isRoundTrip ? extra.price * 2 : extra.price)}</span>
                                                            {:else}
                                                                <span class="extra-price extra-price--free">Free</span>
                                                            {/if}
                                                        </div>
                                                        <p class="extra-desc">{extra.description}</p>
                                                    </div>
                                                    <div class="extra-check-icon {isOn ? 'visible' : ''}">
                                                        <i class="fas fa-check"></i>
                                                    </div>
                                                </label>
                                            {/each}
                                        </div>
                                    {/if}
                                    {#if showNotes}
                                        <div class="form-group" style="margin-top: 16px;">
                                            <label class="form-label" for="co_notes">Notes for the driver</label>
                                            <textarea
                                                id="co_notes"
                                                bind:value={form.notes}
                                                rows="3"
                                                class="premium-input"
                                                placeholder="Bulky luggage, surfboard, wheelchair, hotel tower or gate…"
                                                style="resize: vertical;"
                                            ></textarea>
                                        </div>
                                    {:else}
                                        <button type="button" class="co-link-btn co-add-notes" onclick={() => (showNotes = true)}>
                                            <i class="fas fa-plus"></i> Add notes for the driver
                                        </button>
                                    {/if}
                                </div>
                            </div>

                        <!-- Pay -->
                        <div class="step-card co-pay">
                            <div class="step-card__body">
                                {#if recaptchaEnabled}
                                    <div class="recaptcha-wrapper" style="margin-bottom: 16px;">
                                        <div id="checkout-recaptcha-container"></div>
                                        {#if form.errors['g-recaptcha-response']}
                                            <div class="error-text" style="margin-top: 6px;">{form.errors['g-recaptcha-response']}</div>
                                        {/if}
                                    </div>
                                {/if}

                                <div class="co-pay__total">
                                    <span>Total to pay</span>
                                    <strong>
                                        {#if !isPricingLoaded}
                                            <i class="fas fa-spinner fa-spin"></i>
                                        {:else}
                                            {formatRupiah(totalPrice)}
                                        {/if}
                                    </strong>
                                </div>

                                <button
                                    type="submit"
                                    class="btn-submit co-pay__btn"
                                    disabled={form.processing || isValidatingEmail || !canPay}
                                >
                                    {#if form.processing || isValidatingEmail}
                                        <i class="fas fa-spinner fa-spin"></i> Processing…
                                    {:else if !isPricingLoaded}
                                        <i class="fas fa-spinner fa-spin"></i> Calculating price…
                                    {:else}
                                        <i class="fas fa-lock"></i> Pay {formatRupiah(totalPrice)}
                                    {/if}
                                </button>

                                <p class="co-pay__legal">
                                    You'll pay on {providerName}'s secure page. By paying you agree to our
                                    <a href="/terms" target="_blank" rel="noopener">Terms &amp; Conditions</a>.
                                </p>

                                <ul class="co-trust">
                                    <li><i class="fas fa-tag"></i> Price is per vehicle, not per person</li>
                                    <li><i class="fas fa-undo"></i> Changed your mind? Cancel for free any time before you pay</li>
                                    {#if settings.company_phone}
                                        <li>
                                            <i class="fas fa-headset"></i>
                                            Questions? <a href="tel:{settings.company_phone}">{settings.company_phone}</a>
                                        </li>
                                    {/if}
                                </ul>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Order summary: sticky on desktop, opened from the summary bar on mobile -->
                <div class="checkout-sidebar" class:co-sidebar--open={showSummaryMobile}>
                    <div class="sidebar-card">
                        {#if vehicleCategory}
                            <div class="sidebar-vehicle">
                                <img src={vehicleCategory.image_url} alt={vehicleCategory.title} />
                                <div class="sidebar-vehicle-info">
                                    <h5>{vehicleCategory.title}</h5>
                                    <span>{vehicleCategory.passenger_capacity ?? '—'} pax · {vehicleCategory.luggage_capacity ?? '—'} bags</span>
                                </div>
                            </div>
                        {/if}

                        <div class="sidebar-divider"></div>

                        <div class="sidebar-box">
                            <h4 class="sidebar-title">Order Summary</h4>

                            {#if zoneError}
                                <div class="alert alert-danger p-3 mb-4 rounded-3 border-0">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    {zoneError}
                                </div>
                            {/if}

                            <div class="sidebar-info-grid">
                                <div class="sidebar-info-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    <div>
                                        <span class="sidebar-info-label">Date</span>
                                        <span class="sidebar-info-value">{form.date ? formatDisplayDate(form.date) : '—'}</span>
                                    </div>
                                </div>
                                <div class="sidebar-info-item">
                                    <i class="fas fa-clock"></i>
                                    <div>
                                        <span class="sidebar-info-label">Pickup time</span>
                                        <span class="sidebar-info-value">{form.time ? formatTime12(form.time) : '—'}</span>
                                    </div>
                                </div>
                                {#if isRoundTrip}
                                    <div class="sidebar-info-item">
                                        <i class="fas fa-undo-alt" style="color: #10b981;"></i>
                                        <div>
                                            <span class="sidebar-info-label">Return</span>
                                            <span class="sidebar-info-value">
                                                {form.return_date ? formatDisplayDate(form.return_date) : '—'}{form.return_time ? ` · ${formatTime12(form.return_time)}` : ''}
                                            </span>
                                        </div>
                                    </div>
                                {/if}
                                <div class="sidebar-info-item">
                                    <i class="fas fa-users"></i>
                                    <div>
                                        <span class="sidebar-info-label">Passengers</span>
                                        <span class="sidebar-info-value">{form.passengers}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="sidebar-divider"></div>

                            <div class="sidebar-section-title">Price</div>
                            <div class="mb-3"><CurrencyPicker /></div>
                            <div class="sidebar-row">
                                <span>
                                    {vehicleCategory?.title ?? 'Transfer'}
                                    {#if isRoundTrip}<span class="sidebar-row-sub">× 2 legs</span>{/if}
                                </span>
                                {#if !isPricingLoaded}
                                    <span class="price-calculating"><i class="fas fa-spinner fa-spin"></i></span>
                                {:else}
                                    <span>{formatRupiah(isRoundTrip ? basePrice * 2 : basePrice)}</span>
                                {/if}
                            </div>
                            {#each selectedExtras as id}
                                {@const extra = EXTRAS.find((e) => e.id === id)}
                                {#if extra && extra.price > 0}
                                    <div class="sidebar-row">
                                        <span>
                                            {extra.label}
                                            {#if isRoundTrip}<span class="sidebar-row-sub">× 2 legs</span>{/if}
                                        </span>
                                        <span>+{formatRupiah(isRoundTrip ? extra.price * 2 : extra.price)}</span>
                                    </div>
                                {/if}
                            {/each}

                            <div class="sidebar-divider"></div>
                            <div class="sidebar-total">
                                <span>Total</span>
                                {#if !isPricingLoaded}
                                    <span class="price-calculating"><i class="fas fa-spinner fa-spin"></i></span>
                                {:else}
                                    <span>{formatRupiah(totalPrice)}</span>
                                {/if}
                            </div>

                            <div class="mt-3">
                                <CurrencyNotice amount={totalPrice} />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Mobile: pay button always in reach -->
    <div class="co-mobile-pay">
        <div class="co-mobile-pay__info">
            <small>Total</small>
            <strong>{isPricingLoaded ? formatRupiah(totalPrice) : '…'}</strong>
        </div>
        <button
            type="button"
            class="btn-submit"
            disabled={form.processing || isValidatingEmail || !canPay}
            onclick={(e) => handleSubmit(e)}
        >
            {#if form.processing || isValidatingEmail}
                <i class="fas fa-spinner fa-spin"></i>
            {:else}
                <i class="fas fa-lock"></i> Pay
            {/if}
        </button>
    </div>

    <Footer />
</div>

<style>
    .checkout-layout {
        display: grid;
        grid-template-columns: 1fr 340px;
        gap: 28px;
        align-items: start;
    }
    @media (max-width: 1024px) {
        .checkout-layout {
            grid-template-columns: 1fr;
        }
    }

    /* Stepper */
    .stepper {
        display: flex;
        align-items: center;
        margin-bottom: 28px;
        background: #fff;
        border-radius: 14px;
        padding: 20px 24px;
        border: 1px solid #eaeef2;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04);
    }
    .stepper-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 6px;
    }
    .stepper-circle {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: #f1f5f9;
        color: #94a3b8;
        font-size: 16px;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s;
    }
    .stepper-item.active .stepper-circle {
        background: var(--travhub-base);
        color: #fff;
        box-shadow: 0 0 0 4px rgba(229, 32, 41, 0.15);
    }
    .stepper-item.completed .stepper-circle {
        background: #10b981;
        color: #fff;
    }
    .stepper-label {
        font-size: 12px;
        font-weight: 600;
        color: #94a3b8;
        white-space: nowrap;
    }
    .stepper-item.active .stepper-label {
        color: var(--travhub-base);
    }
    .stepper-item.completed .stepper-label {
        color: #10b981;
    }
    .stepper-line {
        flex: 1;
        height: 3px;
        background: #f1f5f9;
        margin: 0 6px;
        margin-bottom: 22px;
        border-radius: 2px;
        transition: all 0.3s;
    }
    .stepper-line.active {
        background: #10b981;
    }
    @media (max-width: 576px) {
        .stepper-label {
            display: none;
        }
        .stepper-circle {
            width: 32px;
            height: 32px;
            font-size: 13px;
        }
    }

    /* Step Card */
    .step-card {
        background: #fff;
        border-radius: 16px;
        border: 1px solid #eaeef2;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
        margin-bottom: 20px;
    }
    .step-card__header {
        padding: 24px 28px 10px;
        border-bottom: 1px solid #f0f4f8;
    }
    .step-card__header h4 {
        font-size: 20px;
        font-weight: 800;
        color: #1e293b;
        margin: 0;
    }
    .step-card__header p {
        font-size: 14px;
        color: #64748b;
        margin: 4px 0 0;
    }
    .step-card__body {
        padding: 28px;
    }

    /* Form */
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }
    @media (max-width: 640px) {
        .form-row {
            grid-template-columns: 1fr;
        }
    }
    .form-group {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .form-label {
        font-size: 13px;
        font-weight: 700;
        color: #334155;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .premium-input {
        width: 100%;
        padding: 13px 18px;
        border: 2px solid #e2e8f0;
        background: #f8fafc;
        border-radius: 10px;
        font-size: 15px;
        font-weight: 500;
        color: #1e293b;
        transition: all 0.2s;
        outline: none;
    }
    .premium-input:focus {
        border-color: var(--travhub-base);
        background: #fff;
        box-shadow: 0 0 0 4px rgba(229, 32, 41, 0.08);
    }
    .premium-input.input-error {
        border-color: #ef4444;
        background: #fef2f2;
    }
    .error-text {
        font-size: 12px;
        color: #ef4444;
        font-weight: 500;
    }
    .input-icon-wrap {
        position: relative;
    }
    .input-icon-r {
        position: absolute;
        right: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        pointer-events: none;
    }
    .helper-notice {
        padding: 12px 16px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        border-radius: 10px;
        font-size: 14px;
        color: #1d4ed8;
        display: flex;
        align-items: flex-start;
        gap: 10px;
        margin-bottom: 20px;
    }
    .helper-notice i {
        margin-top: 2px;
        flex-shrink: 0;
    }

    /* Account boxes */
    .use-profile-box,
    .create-account-box {
        padding: 14px 18px;
        background: #f0fdf4;
        border: 1.5px dashed #86efac;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 20px;
    }
    .create-account-box {
        background: #f8fafc;
        border-color: #cbd5e1;
    }
    .checkbox-label {
        display: flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 600;
        color: #334155;
        margin: 0;
    }
    .checkbox-label input {
        width: 18px;
        height: 18px;
        accent-color: var(--travhub-base);
        cursor: pointer;
    }
    .login-link {
        font-size: 13px;
        color: #64748b;
    }
    .login-link a {
        color: var(--travhub-base);
        font-weight: 700;
    }
    .pw-wrap {
        position: relative;
    }
    .pw-toggle {
        position: absolute;
        right: 14px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #94a3b8;
        cursor: pointer;
    }
    .pw-toggle:hover {
        color: var(--travhub-base);
    }

    /* Extras */
    .extras-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .extra-card {
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 16px 20px;
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        cursor: pointer;
        transition: all 0.2s;
        background: #fff;
    }
    .extra-card:hover {
        border-color: #94a3b8;
        background: #f8fafc;
    }
    .extra-card--selected {
        border-color: var(--travhub-base);
        background: rgba(229, 32, 41, 0.03);
    }
    .extra-checkbox {
        display: none;
    }
    .extra-card__content {
        flex: 1;
    }
    .extra-card__top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 4px;
    }
    .extra-label {
        font-size: 15px;
        font-weight: 700;
        color: #1e293b;
    }
    .extra-price {
        font-size: 15px;
        font-weight: 700;
        color: var(--travhub-base);
    }
    .extra-price--free {
        color: #10b981;
    }
    .extra-desc {
        font-size: 13px;
        color: #64748b;
        margin: 0;
    }
    .extra-check-icon {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #f1f5f9;
        color: #94a3b8;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    .extra-check-icon.visible {
        background: var(--travhub-base);
        color: #fff;
    }

    /* Summary */
    .summary-section {
        margin-bottom: 20px;
        padding-bottom: 20px;
        border-bottom: 1px solid #f0f4f8;
    }
    .summary-section:last-of-type {
        border-bottom: none;
    }
    .summary-section-title {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #94a3b8;
        margin-bottom: 12px;
    }
    .summary-row {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        padding: 6px 0;
    }
    .summary-label {
        font-size: 14px;
        color: #64748b;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .summary-value {
        font-size: 14px;
        font-weight: 600;
        color: #1e293b;
        text-align: right;
        max-width: 60%;
    }
    .summary-vehicle {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .summary-vehicle img {
        width: 80px;
        height: 60px;
        object-fit: contain;
        background: #f8fafc;
        border-radius: 8px;
        padding: 4px;
    }
    .summary-vehicle div {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 4px;
    }
    .summary-vehicle strong {
        font-size: 15px;
        font-weight: 700;
        color: #1e293b;
    }
    .summary-vehicle span {
        font-size: 13px;
        color: #64748b;
    }
    .summary-vehicle-price {
        font-size: 18px;
        font-weight: 800;
        color: #1e293b;
    }
    .summary-total {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 16px 0 0;
        border-top: 2px solid #1e293b;
        margin-top: 8px;
    }
    .summary-total span:first-child {
        font-size: 16px;
        font-weight: 700;
        color: #1e293b;
    }
    .total-amount {
        font-size: 28px;
        font-weight: 800;
        color: var(--travhub-base);
    }

    /* Navigation */
    .step-nav {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 24px;
    }
    .btn-next,
    .btn-submit {
        background: var(--travhub-base);
        color: #fff;
        padding: 14px 32px;
        border: none;
        border-radius: 50px;
        font-size: 16px;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.3s;
        box-shadow: 0 6px 20px rgba(229, 32, 41, 0.25);
    }
    .btn-next:hover:not(:disabled),
    .btn-submit:hover:not(:disabled) {
        background: #111;
        transform: translateY(-2px);
    }
    .btn-next:disabled,
    .btn-submit:disabled {
        background: #94a3b8;
        box-shadow: none;
        cursor: not-allowed;
    }
    .btn-back {
        background: #f1f5f9;
        color: #475569;
        padding: 14px 24px;
        border: none;
        border-radius: 50px;
        font-size: 15px;
        font-weight: 600;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s;
        text-decoration: none;
    }
    .btn-back:hover {
        background: #e2e8f0;
        color: #0f172a;
    }
    .alert-error {
        padding: 14px 18px;
        background: #fef2f2;
        border: 1px solid #fecaca;
        border-radius: 10px;
        font-size: 14px;
        color: #dc2626;
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 20px;
    }

    /* Sidebar */
    .checkout-sidebar {
        position: sticky;
        top: 100px;
    }
    .sidebar-card {
        background: #fff;
        border-radius: 16px;
        border: 1px solid #eaeef2;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
        padding: 24px;
    }
    .sidebar-vehicle {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .sidebar-vehicle img {
        width: 72px;
        height: 54px;
        object-fit: contain;
        background: #f8fafc;
        border-radius: 8px;
        padding: 4px;
        flex-shrink: 0;
    }
    .sidebar-vehicle-info h5 {
        font-size: 15px;
        font-weight: 700;
        color: #1e293b;
        margin: 0 0 3px;
    }
    .sidebar-vehicle-info span {
        font-size: 12px;
        color: #64748b;
    }
    .sidebar-divider {
        height: 1px;
        background: #f0f4f8;
        margin: 14px 0;
    }
    .sidebar-section-title {
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.7px;
        color: #94a3b8;
        margin-bottom: 10px;
    }

    .sidebar-zone-info {
        font-size: 11px;
        color: #64748b;
        background: #f8fafc;
        padding: 5px 8px;
        border-radius: 6px;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .sidebar-zone-info i {
        color: #94a3b8;
        font-size: 10px;
    }
    .price-calculating {
        color: #94a3b8;
        font-style: italic;
    }

    /* Route in sidebar */
    .sidebar-route {
        display: flex;
        flex-direction: column;
        gap: 0;
    }
    .sidebar-route-point {
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }
    .sidebar-route-dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        flex-shrink: 0;
        margin-top: 4px;
    }
    .sidebar-route-dot--from {
        background: var(--travhub-base);
    }
    .sidebar-route-dot--to {
        background: #10b981;
    }
    .sidebar-route-text {
        font-size: 13px;
        font-weight: 500;
        color: #1e293b;
        line-height: 1.4;
    }
    .sidebar-route-line {
        width: 2px;
        height: 14px;
        margin-left: 4px;
        background: repeating-linear-gradient(
            to bottom,
            #cbd5e1 0,
            #cbd5e1 3px,
            transparent 3px,
            transparent 6px
        );
    }

    /* Trip details grid */
    .sidebar-info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }
    .sidebar-info-item {
        display: flex;
        align-items: flex-start;
        gap: 7px;
        background: #f8fafc;
        border-radius: 8px;
        padding: 8px 10px;
    }
    .sidebar-info-item i {
        font-size: 12px;
        color: var(--travhub-base);
        margin-top: 2px;
        flex-shrink: 0;
    }
    .sidebar-info-item div {
        display: flex;
        flex-direction: column;
        gap: 1px;
        min-width: 0;
    }
    .sidebar-info-label {
        font-size: 10px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: #94a3b8;
    }
    .sidebar-info-value {
        font-size: 12px;
        font-weight: 700;
        color: #1e293b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Price rows */
    .sidebar-row {
        display: flex;
        justify-content: space-between;
        font-size: 13px;
        color: #475569;
        padding: 4px 0;
    }
    .sidebar-total {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 18px;
        font-weight: 800;
        color: #1e293b;
    }
    .sidebar-note {
        margin-top: 14px;
        font-size: 12px;
        color: #64748b;
        display: flex;
        align-items: center;
        gap: 7px;
    }
    .sidebar-note i {
        color: #10b981;
    }

    /* ── Step 5: Payment (flat + accordion) ── */

    /* Direct method cards (Akulaku, AstraPay, Indomaret, Uangme) */
    .pay-direct-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 12px;
        margin-bottom: 14px;
    }
    @media (max-width: 500px) {
        .pay-direct-grid {
            grid-template-columns: 1fr;
        }
    }
    .pay-direct-card {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 10px;
        padding: 14px 16px;
        border: 2px solid #e2e8f0;
        border-radius: 14px;
        background: #fff;
        cursor: pointer;
        transition: all 0.2s;
    }
    .pay-direct-card:hover {
        border-color: #94a3b8;
        background: #f8fafc;
        transform: translateY(-1px);
    }
    .pay-direct-card--selected {
        border-color: var(--travhub-base);
        background: rgba(229, 32, 41, 0.04);
        box-shadow: 0 0 0 3px rgba(229, 32, 41, 0.1);
    }
    .pay-direct-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .pay-direct-logo {
        height: 28px;
        max-width: 80px;
        object-fit: contain;
        border-radius: 4px;
    }
    .pay-direct-badge {
        font-size: 10px;
        font-weight: 700;
        padding: 3px 8px;
        border-radius: 20px;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        white-space: nowrap;
    }
    .pay-direct-info {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    .pay-direct-info strong {
        font-size: 14px;
        font-weight: 700;
        color: #1e293b;
    }
    .pay-direct-info span {
        font-size: 12px;
        color: #64748b;
    }

    /* VA Accordion */
    .va-accordion {
        border: 2px solid #e2e8f0;
        border-radius: 14px;
        overflow: hidden;
        margin-bottom: 14px;
        transition: border-color 0.2s;
    }
    .va-accordion--selected {
        border-color: var(--travhub-base);
        box-shadow: 0 0 0 3px rgba(229, 32, 41, 0.1);
    }
    .va-accordion-trigger {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 18px;
        background: #fff;
        border: none;
        cursor: pointer;
        transition: background 0.15s;
        text-align: left;
    }
    .va-accordion-trigger:hover {
        background: #f8fafc;
    }
    .va-trigger-left {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    .va-trigger-icon {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        background: #eff6ff;
        color: #3b82f6;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        flex-shrink: 0;
    }
    .va-accordion--selected .va-trigger-icon {
        background: rgba(229, 32, 41, 0.08);
        color: var(--travhub-base);
    }
    .va-trigger-text {
        display: flex;
        flex-direction: column;
        gap: 2px;
        min-width: 0;
    }
    .va-trigger-text strong {
        font-size: 14px;
        font-weight: 700;
        color: #1e293b;
    }
    .va-trigger-text span {
        font-size: 12px;
        color: #64748b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 280px;
    }
    .va-trigger-right {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
        margin-left: 12px;
    }
    .va-count-badge {
        font-size: 11px;
        font-weight: 700;
        padding: 3px 10px;
        border-radius: 20px;
        background: #f1f5f9;
        color: #475569;
    }
    .va-accordion--selected .va-count-badge {
        background: rgba(229, 32, 41, 0.1);
        color: var(--travhub-base);
    }
    .va-chevron {
        font-size: 12px;
        color: #94a3b8;
        transition: transform 0.2s;
    }
    .va-accordion-body {
        padding: 0 18px 18px;
        background: #fafafa;
        border-top: 1px solid #f0f4f8;
        animation: slideDown 0.18s ease;
    }
    @keyframes slideDown {
        from {
            opacity: 0;
            transform: translateY(-6px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    .va-accordion-note {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 12px;
        color: #92400e;
        padding: 10px 0 12px;
    }
    .va-accordion-note i {
        color: #d97706;
    }
    .xendit-methods {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
        gap: 12px;
        margin-bottom: 0;
    }
    .xendit-method-card {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        padding: 16px 12px;
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        background: #fff;
        cursor: pointer;
        transition: all 0.2s;
    }
    .xendit-method-card:hover {
        border-color: #94a3b8;
        background: #f8fafc;
    }
    .xendit-method-card--selected {
        border-color: var(--travhub-base);
        background: rgba(229, 32, 41, 0.04);
        box-shadow: 0 0 0 3px rgba(229, 32, 41, 0.1);
    }
    .method-radio {
        display: none;
    }
    .xendit-method-logo {
        width: 64px;
        height: 28px;
        object-fit: contain;
        border-radius: 4px;
        display: block;
    }
    .xendit-method-label {
        font-size: 12px;
        font-weight: 700;
        color: #334155;
        text-align: center;
    }
    .xendit-check {
        position: absolute;
        top: 6px;
        right: 6px;
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: #f1f5f9;
        color: #94a3b8;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 9px;
        transition: all 0.2s;
        opacity: 0;
    }
    .xendit-check.visible {
        background: var(--travhub-base);
        color: #fff;
        opacity: 1;
    }

    .pay-select-hint {
        font-size: 13px;
        color: #94a3b8;
        text-align: center;
        padding: 8px 0;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
    }

    .terms-box {
        padding: 16px 18px;
        background: #f8fafc;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        margin-bottom: 20px;
    }
    .terms-label {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 600;
        color: #1e293b;
        margin-bottom: 8px;
    }
    .terms-checkbox {
        width: 17px;
        height: 17px;
        accent-color: var(--travhub-base);
        cursor: pointer;
        flex-shrink: 0;
        margin-top: 2px;
    }
    .terms-label a {
        color: var(--travhub-base);
        text-decoration: underline;
    }
    .terms-provider {
        font-size: 12px;
        color: #94a3b8;
        margin: 0;
        padding-left: 27px;
        line-height: 1.6;
    }

    .security-badges {
        display: flex;
        justify-content: center;
        gap: 16px;
        flex-wrap: wrap;
        font-size: 12px;
        color: #94a3b8;
    }
    .security-badges span {
        display: flex;
        align-items: center;
        gap: 5px;
    }
    .security-badges i {
        color: #10b981;
    }

    .route-full-address {
        font-size: 11px;
        letter-spacing: 0.2px;
        line-height: 1.4;
    }

    /* ── Round-Trip UI ── */
    .co-round-trip-badge {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 16px;
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
        border: 1px solid #6ee7b7;
        border-radius: 10px;
        margin-bottom: 16px;
        font-size: 14px;
        color: #065f46;
    }
    .co-round-trip-badge i {
        color: #10b981;
        font-size: 16px;
        flex-shrink: 0;
    }
    .co-return-trip-section {
        margin-top: 20px;
        padding: 16px;
        background: #f0fdf4;
        border: 1.5px dashed #6ee7b7;
        border-radius: 12px;
    }
    .co-return-trip-header {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        font-weight: 700;
        color: #065f46;
        margin-bottom: 14px;
    }
    .co-return-trip-header i {
        color: #10b981;
    }
    .co-return-note {
        font-size: 12px;
        color: #64748b;
        margin-top: 10px;
        margin-bottom: 0;
        line-height: 1.5;
    }
    .co-return-note i {
        color: #10b981;
        margin-right: 4px;
    }
    .sidebar-round-trip-tag {
        display: inline-block;
        font-size: 10px;
        font-weight: 700;
        background: #10b981;
        color: #fff;
        padding: 1px 7px;
        border-radius: 50px;
        margin-left: 5px;
        vertical-align: middle;
        letter-spacing: 0.3px;
    }
    .sidebar-row-sub {
        font-size: 11px;
        color: #94a3b8;
        margin-left: 4px;
    }

    /* ── One-page checkout layout ── */
    .co-head { background: #f4f7f9; padding: 28px 0 0; }
    .co-head__title { font-size: 26px; font-weight: 800; color: #1e293b; margin: 8px 0 0; }
    .co-progress { display: flex; flex-wrap: wrap; gap: 6px 18px; list-style: none; padding: 0; margin: 0; font-size: 13px; color: #94a3b8; }
    .co-progress li { display: inline-flex; align-items: center; gap: 6px; }
    .co-progress li + li::before { content: '›'; margin-right: 12px; color: #cbd5e1; }
    .co-progress__done { color: #10b981; font-weight: 600; }
    .co-progress__current { color: #1e293b; font-weight: 700; }
    .co-section { padding: 24px 0 80px; background: #f4f7f9; }
    .checkout-main form { display: grid; gap: 20px; }
    .checkout-main .step-card { margin: 0; }
    .co-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
    .co-link-btn { background: none; border: 0; padding: 0; color: var(--travhub-base); font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; gap: 6px; align-items: center; }
    .co-link-btn:hover { text-decoration: underline; text-underline-offset: 3px; }
    .co-trip { display: flex; flex-wrap: wrap; gap: 16px 32px; align-items: center; margin-bottom: 20px; }
    .co-trip__route { flex: 1 1 280px; min-width: 0; }
    .co-trip__meta { display: flex; flex-wrap: wrap; gap: 8px; }
    .co-trip__meta span { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; background: #f4f7f9; border: 1px solid #eaeef2; font-size: 13px; font-weight: 600; color: #475569; white-space: nowrap; }
    .co-trip__meta i { color: var(--travhub-base); }
    .co-trip__times { margin-bottom: 0; }
    .co-field-error { color: #dc2626; font-size: 12px; margin-top: 4px; font-weight: 500; }
    .co-hint { display: block; margin-top: 6px; font-size: 12px; color: #64748b; }
    .co-optional { font-size: 12px; font-weight: 500; color: #94a3b8; margin-left: 6px; }
    .co-phone { display: grid; grid-template-columns: 104px minmax(0, 1fr); gap: 8px; }
    .co-phone__code { padding-right: 8px; }
    .co-add-notes { margin-top: 14px; }
    .co-pay__total { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 14px; }
    .co-pay__total span { color: #475569; font-weight: 600; }
    .co-pay__total strong { font-size: 26px; font-weight: 800; color: #1e293b; }
    .co-pay__btn { width: 100%; }
    .co-pay__legal { margin: 12px 0 0; font-size: 13px; color: #64748b; text-align: center; }
    .co-pay__legal a { color: var(--travhub-base); text-underline-offset: 3px; }
    .co-trust { list-style: none; padding: 16px 0 0; margin: 16px 0 0; border-top: 1px dashed #e2e8f0; display: grid; gap: 8px; font-size: 13px; color: #475569; }
    .co-trust li { display: flex; gap: 10px; align-items: baseline; }
    .co-trust i { color: #10b981; width: 14px; text-align: center; }
    .co-trust a { color: inherit; font-weight: 600; }
    .co-mobile-summary, .co-mobile-pay { display: none; }
    .checkout-sidebar { position: sticky; top: 100px; }

    @media (max-width: 1024px) {
        .co-mobile-summary {
            display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 12px;
            margin-bottom: 16px; padding: 14px 16px; border-radius: 14px;
            background: #fff; border: 1px solid #eaeef2; box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04);
            text-align: left; cursor: pointer;
        }
        .co-mobile-summary span:first-child { display: grid; min-width: 0; }
        .co-mobile-summary strong { color: #1e293b; }
        .co-mobile-summary small { color: #64748b; font-size: 12px; }
        .co-mobile-summary__total { display: inline-flex; align-items: center; gap: 8px; font-size: 18px; font-weight: 800; color: #1e293b; white-space: nowrap; }
        .co-mobile-summary__total i.fa-chevron-up, .co-mobile-summary__total i.fa-chevron-down { font-size: 12px; color: #64748b; }
        .checkout-sidebar { position: static; display: none; order: -1; }
        .checkout-sidebar.co-sidebar--open { display: block; }
        .page-wrapper { padding-bottom: 80px; }
        .co-mobile-pay {
            display: flex; align-items: center; gap: 12px;
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 50;
            padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
            background: #fff; border-top: 1px solid #eaeef2;
            box-shadow: 0 -10px 30px -18px rgba(15, 23, 42, 0.35);
        }
        .co-mobile-pay__info { flex: 1; display: grid; }
        .co-mobile-pay__info small { font-size: 12px; color: #64748b; }
        .co-mobile-pay__info strong { font-size: 20px; font-weight: 800; color: #1e293b; white-space: nowrap; }
        .co-mobile-pay .btn-submit { width: auto; padding: 0 24px; min-height: 48px; }
    }
    @media (max-width: 576px) {
        .co-head { padding-top: 18px; }
        .co-head__title { font-size: 22px; }
        .co-section { padding-top: 16px; }
    }
</style>
