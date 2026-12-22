<script lang="ts">
    import CurrencyPicker from '@/components/Template/CurrencyPicker.svelte';
    import { page, router } from '@inertiajs/svelte';
    import { onMount, onDestroy } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Header from '@/components/Template/Header.svelte';
    import Footer from '@/components/Template/Footer.svelte';
    import Preloader from '@/components/Template/Preloader.svelte';
    import LocationSearchInput from '@/components/LocationSearchInput.svelte';
    import DatePicker from '@/components/DatePicker.svelte';
    import TimePicker from '@/components/TimePicker.svelte';
    import {
        getMinPickupTime,
        formatEarliestTime,
        isPickupTimeValid,
    } from '@/lib/pickupTime';
    import { formatTime12 } from '@/lib/pickupTime';
    import { formatMoney as formatRupiah } from '@/lib/currency';

    /** Reactive clock — ticks every minute so earliest-time notices stay fresh. */
    let now = $state(new Date());

    interface VehicleCategory {
        id: number;
        slug: string;
        title: string;
        description: string;
        capacity: string;
        passenger_capacity: number | null;
        luggage_capacity: number | null;
        advantages: string[] | null;
        base_price: string;
        price_per_km: string;
        image_url: string;
        vehicle_type: string;
        examples: string | null;
    }

    let {
        prefill,
        vehicleCategories = [],
        allVehicleCategories = [],
    } = $props<{
        prefill: {
            pickup: string;
            dropoff: string;
            date: string;
            time: string;
            passengers: string;
            trip_type?: string;
            return_date?: string;
            return_time?: string;
            vehicle_category_id?: number | null;
            pickup_lat?: string;
            pickup_lng?: string;
            dropoff_lat?: string;
            dropoff_lng?: string;
        };
        vehicleCategories: VehicleCategory[];
        allVehicleCategories: VehicleCategory[];
    }>();

    // Route form state
    let pickup = $state(prefill?.pickup || '');
    let dropoff = $state(prefill?.dropoff || '');
    let date = $state(prefill?.date || '');
    let time = $state(prefill?.time || '');
    let passengerCount = $state(parseInt(prefill?.passengers || '1'));
    let tripType = $state<'one_way' | 'round_trip'>(
        (prefill?.trip_type as 'one_way' | 'round_trip') || 'one_way',
    );
    let returnDate = $state(prefill?.return_date || '');
    let returnTime = $state(prefill?.return_time || '');

    const isRoundTrip = $derived(tripType === 'round_trip');

    let pickupAddress = $state<string>('');
    let dropoffAddress = $state<string>('');
    function prefillCoordinate(value: string | undefined, limit: number): number | null {
        if (value === undefined || value === null || value === '') return null;
        const coordinate = Number(value);
        return Number.isFinite(coordinate) && Math.abs(coordinate) <= limit ? coordinate : null;
    }

    let pickupLat = $state<number | null>(prefillCoordinate(prefill.pickup_lat, 90));
    let pickupLng = $state<number | null>(prefillCoordinate(prefill.pickup_lng, 180));
    let dropoffLat = $state<number | null>(prefillCoordinate(prefill.dropoff_lat, 90));
    let dropoffLng = $state<number | null>(prefillCoordinate(prefill.dropoff_lng, 180));

    // Compute minimum time based on current time + buffer
    const minTime = $derived.by(() => {
        if (!date || !now) return '';
        const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        
        if (date === todayStr) {
            // Buffer in minutes
            const bufferMinutes = 30;
            const target = new Date(now.getTime() + bufferMinutes * 60000);
            return `${String(target.getHours()).padStart(2, '0')}:${String(target.getMinutes()).padStart(2, '0')}`;
        }
        return '';
    });

    // Compute minimum return time based on departure time + safe gap (e.g. 3 hours)
    const returnMinTime = $derived.by(() => {
        if (!isRoundTrip || !date || !time || !returnDate) return '';
        
        if (returnDate === date) {
            // If returning on the same day, enforce a safe gap
            const gapHours = 3;
            const [hours, minutes] = time.split(':').map(Number);
            const returnHours = hours + gapHours;
            if (returnHours >= 24) {
                // If it pushes to next day, maybe they shouldn't return same day, 
                // but we cap it at 23:59 for safety in the picker.
                return '23:59';
            }
            return `${String(returnHours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`;
        }
        return '';
    });

    const returnDateError = $derived.by(() => {
        if (isRoundTrip && date && returnDate && returnDate < date) {
            return 'Return date cannot be before departure date.';
        }
        return null;
    });

    const timeError = $derived.by(() => {
        if (time && !isPickupTimeValid(date, time, now)) {
            return `Please select a pickup time at least 30 minutes from now. Earliest available: ${formatEarliestTime(date, now)}`;
        }
        return null;
    });

    const returnTimeError = $derived.by(() => {
        if (isRoundTrip && date && returnDate === date && time && returnTime) {
            if (returnMinTime && returnTime < returnMinTime) {
                return `Return time must be at least ${returnMinTime}`;
            }
        }
        return null;
    });

    // Filtered categories (reactive to passengerCount)
    let filteredCategories = $state<VehicleCategory[]>(vehicleCategories);

    $effect(() => {
        filteredCategories = allVehicleCategories.filter((cat) => {
            if (!cat.passenger_capacity) return true;
            return cat.passenger_capacity >= passengerCount;
        });
    });

    // Dynamic Pricing state
    let estimatedPrices = $state<Record<number, number>>({});
    let isPricingLoaded = $state(false);
    let priceZoneInfo = $state<{
        pickup_zone: string | null;
        dropoff_zone: string | null;
        distance_km: number | null;
    }>({
        pickup_zone: null,
        dropoff_zone: null,
        distance_km: null,
    });

    // Dynamic route info
    let exactDistanceStr = $state<string | null>(null);
    let exactDurationStr = $state<string | null>(null);

    let zoneError = $state<string | null>(null);

    /** Geocodes an address string via the backend (Nominatim) and returns {lat, lng} or null. */
    async function geocodeAddress(
        address: string,
    ): Promise<{ lat: number; lng: number } | null> {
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
            return { lat: data.lat, lng: data.lng };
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

            const newPrices: Record<number, number> = {};
            if (data.prices) {
                data.prices.forEach((p: any) => {
                    if (p.estimated_price != null) {
                        newPrices[p.id] = p.estimated_price;
                    }
                });
            }
            estimatedPrices = newPrices;
        } catch {
            // silently ignore
        } finally {
            isPricingLoaded = true;
        }
    }

    /** Resolves both addresses to coordinates (reusing a prior selection if available) then fetches the price estimate. */
    async function geocodeAndEstimate() {
        if (!pickup || !dropoff) {
            isPricingLoaded = true;
            return;
        }

        isPricingLoaded = false;

        // The common path: LocationSearchInput already resolved coordinates on selection.
        const [pickupCoords, dropoffCoords] = await Promise.all([
            pickupLat != null && pickupLng != null
                ? { lat: pickupLat, lng: pickupLng }
                : geocodeAddress(pickup),
            dropoffLat != null && dropoffLng != null
                ? { lat: dropoffLat, lng: dropoffLng }
                : geocodeAddress(dropoff),
        ]);

        resolvedCoords = pickupCoords && dropoffCoords ? { pickup: pickupCoords, dropoff: dropoffCoords } : null;

        if (pickupCoords && dropoffCoords) {
            await fetchPriceEstimate(
                pickupCoords.lat,
                pickupCoords.lng,
                dropoffCoords.lat,
                dropoffCoords.lng,
            );
        } else {
            isPricingLoaded = true;
        }
    }

    /** Coordinates the shown prices were computed from; passed to checkout so the price can't drift. */
    let resolvedCoords = $state<{ pickup: { lat: number; lng: number }; dropoff: { lat: number; lng: number } } | null>(null);

    // Call geocode whenever pickup or dropoff changes (debounced)
    let debounceTimer: ReturnType<typeof setTimeout>;
    $effect(() => {
        const p = pickup;
        const d = dropoff;
        if (p && d) {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                geocodeAndEstimate();
            }, 300);
        }
    });

    onMount(() => {
        if (pickup && dropoff) {
            geocodeAndEstimate();
        }
    });

    function getBasePrice(category: VehicleCategory): number {
        if (!pickup || !dropoff) return 0;
        if (estimatedPrices[category.id] !== undefined) {
            return estimatedPrices[category.id];
        }
        return 0; // Default to 0 instead of average if not loaded
    }

    // Badges steer the choice: "Popular" on the one-step upgrade, "Best per person" on the cheapest seat.
    let priced = $derived(
        isPricingLoaded
            ? filteredCategories
                  .filter((cat) => getBasePrice(cat) > 0)
                  .sort((a, b) => getBasePrice(a) - getBasePrice(b))
            : [],
    );
    let popularId = $derived(priced.length >= 3 ? priced[1].id : null);
    let bestPerPersonId = $derived.by(() => {
        const withSeats = priced.filter((cat) => (cat.passenger_capacity ?? 0) > 1);
        if (withSeats.length < 2) return null;
        return withSeats.reduce((best, cat) =>
            perPerson(cat) < perPerson(best) ? cat : best,
        ).id;
    });

    function perPerson(category: VehicleCategory): number {
        return getBasePrice(category) / (category.passenger_capacity || 1);
    }

    function handleRouteSearch(e: Event) {
        e.preventDefault();
        if (!pickup || !dropoff || !date) return;
        // Errors are shown inline next to their fields.
        if (timeError || returnDateError || returnTimeError) return;
        editorOpen = false;

        // Re-fetch page with new params to filter vehicles
        router.get(
            '/booking/airport-transfer',
            {
                pickup,
                dropoff,
                date,
                time,
                passengers: String(passengerCount),
                trip_type: tripType,
                return_date: returnDate,
                return_time: returnTime,
            },
            { preserveScroll: true, replace: true },
        );
    }

    // ── Selection & trip editor ─────────────────────────────────
    let editorOpen = $state(!pickup || !dropoff || !date);
    let selectedId = $state<number | null>(prefill.vehicle_category_id ?? null);
    let tripEl = $state<HTMLElement | null>(null);

    // Cheapest first once prices arrive; unpriced categories keep their place at the end.
    const displayCategories = $derived(
        priced.length
            ? [...priced, ...filteredCategories.filter((cat) => getBasePrice(cat) <= 0)]
            : filteredCategories,
    );
    const selectedCategory = $derived(
        displayCategories.find((cat) => cat.id === selectedId) ?? displayCategories[0] ?? null,
    );

    /** What still stops the customer from continuing, if anything. */
    const missingStep = $derived.by(() => {
        if (!pickup || !dropoff || !date) return 'Add your route and date';
        if (!time) return 'Add pickup time';
        if (isRoundTrip && (!returnDate || !returnTime)) return 'Add return date and time';
        if (timeError || returnDateError || returnTimeError || zoneError) return 'Check your trip details';
        return null;
    });

    function openEditor() {
        editorOpen = true;
        tripEl?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function continueBooking() {
        if (missingStep || !selectedCategory) {
            openEditor();
            return;
        }
        selectVehicle(selectedCategory);
    }

    function shortDate(isoDate: string): string {
        if (!isoDate) return '';
        const [y, m, d] = isoDate.split('-').map(Number);
        return new Date(y, m - 1, d).toLocaleDateString('en-GB', {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
        });
    }

    function priceFor(category: VehicleCategory): number {
        return getBasePrice(category) * (isRoundTrip ? 2 : 1);
    }

    function selectVehicle(category: VehicleCategory) {
        router.get('/booking/checkout', {
            vehicle_category_id: String(category.id),
            pickup,
            dropoff,
            date,
            time,
            passengers: String(passengerCount),
            trip_type: tripType,
            return_date: returnDate,
            return_time: returnTime,
            ...(resolvedCoords
                ? {
                      pickup_lat: String(resolvedCoords.pickup.lat),
                      pickup_lng: String(resolvedCoords.pickup.lng),
                      dropoff_lat: String(resolvedCoords.dropoff.lat),
                      dropoff_lng: String(resolvedCoords.dropoff.lng),
                  }
                : {}),
        });
    }

    // ── Track Booking ────────────────────────────────────────────
    const authCustomer = $derived((page.props as any).auth?.customer ?? null);

    let trackCode = $state('');
    let trackResult = $state<null | {
        found: boolean;
        order?: any;
        message?: string;
    }>(null);
    let isTracking = $state(false);

    const formatStatus = (status: string) => {
        switch (status) {
            case 'pending':
                return { text: 'Pending', bg: '#fff3cd', color: '#856404' };
            case 'confirmed':
                return { text: 'Confirmed', bg: '#d1ecf1', color: '#0c5460' };
            case 'completed':
                return { text: 'Completed', bg: '#d4edda', color: '#155724' };
            case 'cancelled':
                return { text: 'Cancelled', bg: '#f8d7da', color: '#721c24' };
            default:
                return { text: status, bg: '#e2e3e5', color: '#383d41' };
        }
    };

    async function trackBooking(e: Event) {
        e.preventDefault();
        const code = trackCode.trim().toUpperCase();
        if (!code) return;
        isTracking = true;
        trackResult = null;
        try {
            const res = await fetch(
                `/booking/track?code=${encodeURIComponent(code)}`,
                {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );
            if (res.ok) {
                const data = await res.json();
                trackResult = { found: true, order: data.order };
            } else {
                trackResult = {
                    found: false,
                    message:
                        'Booking not found. Please check your booking code.',
                };
            }
        } catch {
            trackResult = {
                found: false,
                message: 'Unable to fetch booking. Please try again.',
            };
        } finally {
            isTracking = false;
        }
    }

    let clockInterval: ReturnType<typeof setInterval>;

    onMount(() => {
        // Tick every 60 seconds so the "Earliest pickup" notice stays accurate
        // while the customer fills in the form — no page refresh needed.
        clockInterval = setInterval(() => {
            now = new Date();
        }, 60_000);

        geocodeAndEstimate();
    });

    onDestroy(() => {
        clearInterval(clockInterval);
    });
</script>

<AppHead title="Book a Transfer - Siwride" />
<Preloader />

<div class="page-wrapper">
    <Header />

    <!-- Simple Service Header -->
    <div
        class="service-simple-header"
        style="padding: 40px 0 10px; background: #f4f7f9; border-bottom: 1px solid #eaeef2;"
    >
        <div class="container">
            <h2 style="font-size: 26px; font-weight: 800; color: #1e293b; margin: 0;">Airport Transfer Booking</h2>
            <p style="color: #64748b; margin: 6px 0 0; font-size: 15px;">Book a private vehicle for your airport transfer or city trip.</p>
        </div>
    </div>

    <!-- Main Booking Section -->
    <section
        class="booking-main"
        style="padding: 40px 0 10px; background: #f4f7f9;"
    >
        <div class="container">
            <!-- SECTION A: Route Form -->
            <div class="booking-card mb-4 trip-card" bind:this={tripEl}>
                <div class="booking-card__header trip-card__header">
                    <div class="step-badge">1</div>
                    <div class="trip-card__heading">
                        <h4 class="booking-card__title">
                            Your Transfer Details
                        </h4>
                        <p class="booking-card__subtitle">
                            {editorOpen
                                ? 'Enter your route and travel information'
                                : 'Check your trip, then pick a vehicle below'}
                        </p>
                    </div>
                    {#if pickup && dropoff && date}
                        <button
                            type="button"
                            class="trip-type-btn trip-card__toggle"
                            aria-expanded={editorOpen}
                            onclick={() => (editorOpen ? (editorOpen = false) : openEditor())}
                        >
                            <i class="fas {editorOpen ? 'fa-chevron-up' : 'fa-pen'}"></i>
                            {editorOpen ? 'Close' : 'Edit trip'}
                        </button>
                    {/if}
                </div>

                {#if !editorOpen}
                    <div class="booking-card__body trip-summary">
                        {#if zoneError}
                            <div class="alert alert-danger p-3 mb-3 rounded-3 border-0 w-100">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                {zoneError}
                            </div>
                        {/if}
                        <div class="trip-route">
                            <div class="trip-route__row">
                                <span class="route-dot route-dot--from"></span>
                                <span class="trip-route__place">{pickup}</span>
                            </div>
                            <div class="trip-route__row">
                                <span class="route-dot route-dot--to"></span>
                                <span class="trip-route__place">{dropoff}</span>
                            </div>
                            <span class="trip-route__meta">
                                {#if !isPricingLoaded}
                                    <i class="fas fa-spinner fa-spin"></i> Calculating route…
                                {:else if exactDistanceStr}
                                    {exactDistanceStr}{exactDurationStr ? ` · about ${exactDurationStr}` : ''}
                                {/if}
                            </span>
                        </div>
                        <div class="trip-chips">
                            <span class="trip-chip">
                                <i class="fas fa-calendar-alt"></i>
                                {shortDate(date)}
                            </span>
                            <button
                                type="button"
                                class="trip-chip"
                                class:trip-chip--warn={!time || !!timeError}
                                onclick={openEditor}
                            >
                                <i class="fas fa-clock"></i>
                                {time ? formatTime12(time) : 'Add pickup time'}
                            </button>
                            {#if isRoundTrip}
                                <button
                                    type="button"
                                    class="trip-chip"
                                    class:trip-chip--warn={!returnDate || !returnTime || !!returnDateError || !!returnTimeError}
                                    onclick={openEditor}
                                >
                                    <i class="fas fa-exchange-alt"></i>
                                    {returnDate && returnTime
                                        ? `Return ${shortDate(returnDate)} · ${formatTime12(returnTime)}`
                                        : 'Add return date & time'}
                                </button>
                            {/if}
                            <span class="trip-chip">
                                <i class="fas fa-users"></i>
                                {passengerCount}
                                {passengerCount === 1 ? 'passenger' : 'passengers'}
                            </span>
                            <span class="trip-chip">
                                {isRoundTrip ? 'Round-trip' : 'One-way'}
                            </span>
                        </div>
                    </div>
                {:else}
                <div class="booking-card__body">
                    <!-- Error / Notice -->
                    {#if zoneError}
                        <div
                            class="alert alert-danger p-3 mb-4 rounded-3 border-0"
                        >
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            {zoneError}
                        </div>
                    {/if}

                    <!-- One-Way / Round-Trip Toggle -->
                    <div class="trip-type-toggle">
                        <button
                            type="button"
                            class="trip-type-btn {tripType === 'one_way' ? 'trip-type-btn--active' : ''}"
                            onclick={() => (tripType = 'one_way')}
                        >
                            <i class="fas fa-long-arrow-alt-right"></i>
                            One-Way
                        </button>
                        <button
                            type="button"
                            class="trip-type-btn {tripType === 'round_trip' ? 'trip-type-btn--active' : ''}"
                            onclick={() => (tripType = 'round_trip')}
                        >
                            <i class="fas fa-exchange-alt"></i>
                            Round-Trip
                        </button>
                        {#if isRoundTrip}
                            <span class="round-trip-info-badge">
                                <i class="fas fa-info-circle"></i>
                                Return route is automatically reversed
                            </span>
                        {/if}
                    </div>

                    <form onsubmit={handleRouteSearch}>
                        <!-- Row 1: Address fields — full width each -->
                        <div class="route-form-row route-form-row--locations">
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-map-marker-alt text-danger"
                                    ></i>
                                    Pickup Location *
                                </label>
                                <LocationSearchInput
                                    id="booking_pickup"
                                    bind:value={pickup}
                                    bind:fullAddress={pickupAddress}
                                    bind:lat={pickupLat}
                                    bind:lng={pickupLng}
                                    placeholder="Hotel, airport, landmark..."
                                    variant="premium"
                                    required
                                />
                            </div>
                            <div class="form-group">
                                <label class="form-label">
                                    <i
                                        class="fas fa-flag-checkered text-success"
                                    ></i>
                                    Drop-off Location *
                                </label>
                                <LocationSearchInput
                                    id="booking_dropoff"
                                    bind:value={dropoff}
                                    bind:fullAddress={dropoffAddress}
                                    bind:lat={dropoffLat}
                                    bind:lng={dropoffLng}
                                    placeholder="Beach, temple, area..."
                                    variant="premium"
                                    required
                                />
                            </div>
                        </div>

                        <!-- Row 2: Date | Time | Passengers | Search -->
                        <div class="route-form-row route-form-row--search">
                            <div class="form-group form-group--date">
                                <label class="form-label">
                                    <i
                                        class="fas fa-calendar-alt"
                                        style="color: var(--travhub-base);"
                                    ></i>
                                    Departure Date *
                                </label>
                                <DatePicker
                                    id="booking_date"
                                    bind:value={date}
                                    placeholder="Select date"
                                    required
                                />
                            </div>
                            <div class="form-group form-group--time">
                                <label class="form-label">
                                    <i
                                        class="fas fa-clock"
                                        style="color: var(--travhub-base);"
                                    ></i>
                                    Departure Time *
                                </label>
                                <TimePicker
                                    id="booking_time"
                                    bind:value={time}
                                    placeholder="Select time"
                                    required
                                    {minTime}
                                />
                                {#if minTime}
                                    <p class="booking-time-notice">
                                        <i class="fas fa-info-circle"></i>
                                        Earliest pickup today:
                                        <strong
                                            >{formatEarliestTime(
                                                date,
                                                now,
                                            )}</strong
                                        >
                                    </p>
                                {/if}
                                {#if timeError}
                                    <p style="color: #dc2626; font-size: 12px; margin-top: 4px; font-weight: 500;"><i class="fas fa-exclamation-circle"></i> {timeError}</p>
                                {/if}
                            </div>
                            {#if isRoundTrip}
                                <div class="form-group form-group--date">
                                    <label class="form-label">
                                        <i
                                            class="fas fa-calendar-check"
                                            style="color: var(--travhub-base);"
                                        ></i>
                                        Return Date *
                                    </label>
                                    <DatePicker
                                        id="booking_return_date"
                                        bind:value={returnDate}
                                        placeholder="Select return date"
                                        required={isRoundTrip}
                                        minDate={date}
                                    />
                                    {#if returnDateError}
                                        <p style="color: #dc2626; font-size: 12px; margin-top: 4px; font-weight: 500;"><i class="fas fa-exclamation-circle"></i> {returnDateError}</p>
                                    {/if}
                                </div>
                            {/if}
                            
                            {#if isRoundTrip}
                                <div class="form-group form-group--time">
                                    <label class="form-label">
                                        <i
                                            class="fas fa-clock"
                                            style="color: #10b981;"
                                        ></i>
                                        Return Time *
                                    </label>
                                    <TimePicker
                                        id="booking_return_time"
                                        bind:value={returnTime}
                                        placeholder="Select return time"
                                        required={isRoundTrip}
                                        minTime={returnMinTime}
                                    />
                                    {#if returnTimeError}
                                        <p style="color: #dc2626; font-size: 12px; margin-top: 4px; font-weight: 500;"><i class="fas fa-exclamation-circle"></i> {returnTimeError}</p>
                                    {/if}
                                </div>
                            {/if}
                            <div class="form-group">
                                <label class="form-label">
                                    <i
                                        class="fas fa-users"
                                        style="color: var(--travhub-base);"
                                    ></i>
                                    Passengers
                                </label>
                                <div class="passenger-counter">
                                    <button
                                        type="button"
                                        class="counter-btn"
                                        onclick={() => {
                                            if (passengerCount > 1)
                                                passengerCount--;
                                        }}
                                        aria-label="Decrease passengers"
                                    >
                                        <i class="fas fa-minus"></i>
                                    </button>
                                    <span class="counter-value">
                                        <i class="fas fa-user counter-icon"></i>
                                        {passengerCount}
                                    </span>
                                    <button
                                        type="button"
                                        class="counter-btn"
                                        onclick={() => {
                                            if (passengerCount < 50)
                                                passengerCount++;
                                        }}
                                        aria-label="Increase passengers"
                                    >
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="form-group form-group--action">
                                <label
                                    class="form-label form-label--hidden"
                                    id="btnlabel"
                                    aria-hidden="true">&nbsp;</label 
                                >
                                <button type="submit" class="search-btn">
                                    <i class="fas fa-search"></i>
                                    Search Vehicles
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
                {/if}
            </div>

            <!-- SECTION 2: Vehicle list + order summary -->
            <div class="vehicle-layout">
                <div class="booking-card vehicle-panel">
                <div
                    class="booking-card__header flex-column flex-md-row flex-wrap align-items-start align-items-md-center justify-content-between"
                >
                    <div class="d-flex align-items-center gap-3">
                        <div class="step-badge">2</div>
                        <div>
                            <h4 class="booking-card__title">
                                Choose Your Vehicle
                            </h4>
                            <p class="booking-card__subtitle">
                                {#if passengerCount > 1}
                                    Showing vehicles for {passengerCount} passengers
                                {:else}
                                    Select the vehicle that suits your needs
                                {/if}
                            </p>
                        </div>
                    </div>
                    <CurrencyPicker />
                </div>
                    <div class="booking-card__body">
                        {#if filteredCategories.length === 0}
                            <div class="no-vehicles">
                                <i class="fas fa-car-crash"></i>
                                <h5>
                                    No vehicles available for {passengerCount} passengers
                                </h5>
                                <p>
                                    Please reduce the passenger count or contact us
                                    for a custom arrangement.
                                </p>
                            </div>
                        {:else}
                            <div class="vehicle-list" role="radiogroup" aria-label="Vehicle">
                                {#each displayCategories as category (category.id)}
                                    {@const price = priceFor(category)}
                                    {@const isSelected = selectedCategory?.id === category.id}
                                    <label class="vehicle-row" class:vehicle-row--selected={isSelected}>
                                        <input
                                            type="radio"
                                            name="vehicle_category"
                                            value={category.id}
                                            checked={isSelected}
                                            onchange={() => (selectedId = category.id)}
                                        />
                                        <span class="vehicle-row__image">
                                            <img src={category.image_url} alt={category.title} loading="lazy" />
                                        </span>
                                        <span class="vehicle-row__body">
                                            <span class="vehicle-row__title">
                                                <span class="vehicle-card__title">{category.title}</span>
                                                {#if category.id === popularId}
                                                    <span class="vehicle-badge vehicle-badge--premium">Popular</span>
                                                {:else if category.id === bestPerPersonId}
                                                    <span class="vehicle-badge vehicle-badge--eco">Best per person</span>
                                                {/if}
                                            </span>
                                            <span class="vehicle-card__specs">
                                                <span class="spec-item">
                                                    <i class="fas fa-users"></i>
                                                    <span>{category.passenger_capacity ?? '—'} Passengers</span>
                                                </span>
                                                <span class="spec-item">
                                                    <i class="fas fa-suitcase"></i>
                                                    <span>{category.luggage_capacity ?? '—'} Luggage</span>
                                                </span>
                                            </span>
                                            {#if category.examples}
                                                <span class="vehicle-row__examples">{category.examples} or similar</span>
                                            {/if}
                                        </span>
                                        <span class="vehicle-row__price">
                                            {#if !isPricingLoaded}
                                                <span class="price-amount price-calculating"><i class="fas fa-spinner fa-spin"></i></span>
                                            {:else if price > 0}
                                                <span class="price-amount">{formatRupiah(price)}</span>
                                                {#if isRoundTrip}
                                                    <span class="price-each-way">{formatRupiah(getBasePrice(category))} × 2</span>
                                                {:else if (category.passenger_capacity ?? 0) > 1}
                                                    <span class="price-each-way">≈ {formatRupiah(Math.ceil(perPerson(category) / 1000) * 1000)} / person</span>
                                                {/if}
                                            {:else}
                                                <span class="price-each-way">Add your route to see the price</span>
                                            {/if}
                                        </span>
                                        <span class="vehicle-row__radio" aria-hidden="true"></span>
                                    </label>
                                {/each}
                            </div>
                        {/if}

                        {#if !pickup || !dropoff || !date}
                            <div class="fill-route-notice">
                                <i class="fas fa-info-circle"></i>
                                Please fill in your pickup location, destination, and
                                date above to select a vehicle.
                            </div>
                        {/if}
                    </div>
                </div>

                {#if selectedCategory}
                    <aside class="booking-card order-summary" aria-label="Booking summary">
                        <h4 class="booking-card__title">Your transfer</h4>
                        <dl class="order-summary__list">
                            <dt>Date</dt>
                            <dd>{date ? shortDate(date) : '—'}</dd>
                            <dt>Pickup time</dt>
                            <dd class:order-summary__warn={!time}>{time ? formatTime12(time) : 'Not set'}</dd>
                            {#if isRoundTrip}
                                <dt>Return</dt>
                                <dd class:order-summary__warn={!returnDate || !returnTime}>
                                    {returnDate && returnTime ? `${shortDate(returnDate)} · ${formatTime12(returnTime)}` : 'Not set'}
                                </dd>
                            {/if}
                            <dt>Passengers</dt>
                            <dd>{passengerCount}</dd>
                            <dt>Vehicle</dt>
                            <dd>{selectedCategory.title}</dd>
                        </dl>
                        <div class="order-summary__total">
                            <span>Total</span>
                            <strong>
                                {#if !isPricingLoaded}
                                    <i class="fas fa-spinner fa-spin"></i>
                                {:else if priceFor(selectedCategory) > 0}
                                    {formatRupiah(priceFor(selectedCategory))}
                                {:else}
                                    —
                                {/if}
                            </strong>
                        </div>
                        <p class="order-summary__note">{isRoundTrip ? 'Round-trip' : 'One-way'} · price per vehicle</p>
                        <button type="button" class="search-btn" onclick={continueBooking}>
                            {#if missingStep}
                                <i class="fas fa-pen"></i> {missingStep}
                            {:else}
                                Continue <i class="fas fa-arrow-right"></i>
                            {/if}
                        </button>
                        <p class="order-summary__foot">No payment yet. You review everything before paying.</p>
                    </aside>
                {/if}
            </div>
        </div>
    </section>

    <!-- Track Booking + Order History Section -->
    <section style="padding: 10px 0 100px; background: #f4f7f9;">
        <div class="container">
            <div class="track-history-grid">
                <!-- Track Booking Card -->
                <div class="booking-card track-card">
                    <div class="booking-card__header">
                        <div class="track-icon-badge">
                            <i class="fas fa-search-location"></i>
                        </div>
                        <div>
                            <h4 class="booking-card__title">
                                Track Your Booking
                            </h4>
                            <p class="booking-card__subtitle">
                                Enter your booking code to check the status
                            </p>
                        </div>
                    </div>
                    <div class="booking-card__body">
                        <form class="track-form" onsubmit={trackBooking}>
                            <div class="track-input-row">
                                <input
                                    id="track_booking_code"
                                    type="text"
                                    class="track-input"
                                    bind:value={trackCode}
                                    placeholder="e.g. SWABC123"
                                    maxlength="20"
                                    oninput={(e) => {
                                        trackCode = e.currentTarget.value
                                            .toUpperCase()
                                            .replace(/[^A-Z0-9]/g, '');
                                    }}
                                />
                                <button
                                    type="submit"
                                    class="track-btn"
                                    disabled={isTracking || !trackCode.trim()}
                                >
                                    {#if isTracking}
                                        <i class="fas fa-spinner fa-spin"></i> Tracking...
                                    {:else}
                                        <i class="fas fa-search"></i> Track
                                    {/if}
                                </button>
                            </div>
                        </form>

                        {#if trackResult}
                            {#if trackResult.found && trackResult.order}
                                {@const order = trackResult.order}
                                {@const statusInfo = formatStatus(order.status)}
                                <div class="track-result">
                                    <div class="track-result__header">
                                        <span class="track-booking-code"
                                            >{order.booking_code}</span
                                        >
                                        <span
                                            class="track-status-badge"
                                            style="background-color: {statusInfo.bg}; color: {statusInfo.color};"
                                        >
                                            {statusInfo.text}
                                        </span>
                                    </div>
                                    <div class="track-result__body">
                                        <div class="track-info-row">
                                            <i class="fas fa-user"></i>
                                            <span>{order.customer_name}</span>
                                        </div>
                                        <div class="track-info-row">
                                            <i
                                                class="fas fa-map-marker-alt text-danger"
                                            ></i>
                                            <span class="track-addr"
                                                >{order.pickup_address}</span
                                            >
                                        </div>
                                        <div class="track-info-row">
                                            <i
                                                class="fas fa-flag-checkered text-success"
                                            ></i>
                                            <span class="track-addr"
                                                >{order.dropoff_address}</span
                                            >
                                        </div>
                                        <div class="track-info-row">
                                            <i
                                                class="fas fa-calendar-alt"
                                                style="color: var(--travhub-base);"
                                            ></i>
                                            <span
                                                >{order.date} · {order.time
                                                    ? formatTime12(order.time)
                                                    : '—'}</span
                                            >
                                        </div>
                                        {#if order.driver_name}
                                            <div class="track-info-row">
                                                <i
                                                    class="fas fa-id-badge"
                                                    style="color: var(--travhub-base);"
                                                ></i>
                                                <span
                                                    >Driver: <strong
                                                        >{order.driver_name}</strong
                                                    ></span
                                                >
                                            </div>
                                        {/if}
                                    </div>
                                    <a
                                        href="/booking/{order.booking_code}"
                                        class="track-detail-link"
                                    >
                                        View Full Details <i
                                            class="fas fa-chevron-right"
                                        ></i>
                                    </a>
                                </div>
                            {:else}
                                <div class="track-not-found">
                                    <i class="fas fa-exclamation-circle"></i>
                                    {trackResult.message}
                                </div>
                            {/if}
                        {/if}
                    </div>
                </div>

                <!-- Order History Shortcut -->
                <div class="history-shortcut-card">
                    {#if authCustomer}
                        <div class="history-card history-card--loggedin">
                            <div class="booking-card__header">

                                <div class="history-card__info">
                                    <p class="history-card__greeting">
                                        Hello, <strong
                                            >{authCustomer.name.split(
                                                ' ',
                                            )[0]}</strong
                                        > 👋
                                    </p>
                                    <p class="history-card__sub">
                                        View all your past and upcoming rides in one
                                        place.
                                    </p>
                                </div>
                            </div>
                            <div class="booking-card__body"> 
                                <a
                                    href="/customer/profile"
                                    class="history-card__btn"
                                >
                                    <i class="fas fa-history"></i> My Order History
                                </a>
                            </div>
                        </div>
                    {:else}
                        <div class="history-card history-card--guest">
                            <div class="booking-card__header">
                                <div class="track-icon-badge">
                                    <i class="fas fa-clipboard-list"></i>
                                </div>
                                <div>
                                    <h4 class="booking-card__title">
                                        Track all your rides
                                    </h4>
                                    <p class="booking-card__subtitle">
                                        Log in to your account to access your full
                                    order history.
                                    </p>
                                </div>
                            </div>
                            <div class="booking-card__body"> 
                                <div class="history-card__actions">
                                    <a
                                        href="/customer/login"
                                        class="history-btn history-btn--primary"
                                    >
                                        <i class="fas fa-sign-in-alt"></i> Log In
                                    </a>
                                    <a
                                        href="/customer/register"
                                        class="history-btn history-btn--secondary"
                                    >
                                        <i class="fas fa-user-plus"></i> Register
                                    </a>
                                </div>
                            </div>
                        </div>
                    {/if}
                </div>
            </div>
        </div>
    </section>


    {#if selectedCategory}
        <div class="mobile-cta" aria-label="Selected vehicle">
            <div class="mobile-cta__info">
                <small>{selectedCategory.title} · {passengerCount} {passengerCount === 1 ? 'passenger' : 'passengers'}</small>
                <strong>
                    {isPricingLoaded && priceFor(selectedCategory) > 0 ? formatRupiah(priceFor(selectedCategory)) : '—'}
                </strong>
            </div>
            <button type="button" class="search-btn" onclick={continueBooking}>
                {missingStep ?? 'Continue'}
            </button>
        </div>
    {/if}
    <Footer />
</div>
<style>
    /* ── Booking Card ── */
    .booking-card {
        background: #fff;
        border-radius: 16px;
        border: 1px solid #eaeef2;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
        overflow: visible;
    }
    .booking-card__header {
        width: 100%;
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 20px 28px;
        border-bottom: 1px solid #f0f4f8;
    }
    .step-badge {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background: var(--travhub-base, #e52029);
        color: #fff;
        font-size: 16px;
        font-weight: 800;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .booking-card__title {
        font-size: 18px;
        font-weight: 800;
        color: #1e293b;
        margin: 0;
    }
    .booking-card__subtitle {
        font-size: 13px;
        color: #64748b;
        margin: 2px 0 0;
    }
    .booking-card__body {
        padding: 24px 28px;
    }
    @media (max-width: 768px) {
        .booking-card__header,
        .booking-card__body {
            padding: 16px;
        }
    }

    /* ── Route Form — Two rows ── */

    /* Row 1: Pickup | Drop-off (equal halves, full width) */
    .route-form-row--locations {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
        margin-bottom: 16px;
    }

    .form-group--time {
        max-width: 250px;
        flex: 1;
    }
    .form-group--date {
        min-width: 250px;
        flex: 1;
    }

    /* Row 2: Date | Time | Passengers | Button (compact horizontal) */
    .route-form-row--search {
        display: flex;
        flex-wrap: wrap;
        gap: 16px;
        align-items: flex-start; /* changed from flex-end to allow errors to grow downwards */
    }
    .route-form-row--search > .form-group {
        flex: 1;
        min-width: 200px;
    }
    .route-form-row--search > .form-group--action {
        flex: 0 0 auto;
    }

    /* Tablet: let row 2 wrap to 2 columns */
    @media (max-width: 1024px) {
        .route-form-row--search > .form-group {
            min-width: calc(50% - 16px);
        }
        /* .form-group--action {
            grid-column: span 2;
        } */
        /* Button is now on its own row — no label offset needed */
        .search-btn {
            margin-top: 0;
        }
    }

    /* Mobile: everything stacks */
    @media (max-width: 640px) {
        .route-form-row--locations {
            grid-template-columns: 1fr;
        }
        .route-form-row--search > .form-group {
            min-width: 100%;
            max-width: none;
        }
        .form-group--action {
            grid-column: span 1;
        }
        /* Cancel the label-offset margin when stacked */
        .search-btn {
            margin-top: 0 !important;
        }
        #btnlabel {
            display: none;
        }
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .form-group--action {
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
    }
    .form-label {
        font-size: 11px;
        font-weight: 700;
        color: #334155;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        display: flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
        /* Fixed label height so all controls' inputs start at the same vertical position */
        min-height: 18px;
    }
    .form-label--hidden {
        visibility: hidden;
    }

    /* ── Passenger Counter — compact ── */
    .passenger-counter {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 13px 12px; /* same vertical padding as .dp-input / .tp-input */
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        background: #f8fafc;
        box-sizing: border-box;
    }
    .counter-btn {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        border: 1.5px solid #cbd5e1;
        background: #fff;
        color: #475569;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 10px;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    .counter-btn:hover {
        border-color: var(--travhub-base);
        color: var(--travhub-base);
    }
    .counter-value {
        font-size: 15px;
        font-weight: 700;
        color: #1e293b;
        flex: 1;
        text-align: center;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
    }
    .counter-icon {
        color: #64748b;
        font-size: 13px;
    }

    /* ── Search Button ── */
    .search-btn {
        width: 100%;
        padding: 13px 20px; /* same vertical padding as .dp-input / .tp-input */
        background: var(--travhub-base);
        color: #fff;
        border: none;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        transition: all 0.3s;
        box-shadow: 0 4px 16px rgba(229, 32, 41, 0.25);
        white-space: nowrap;
        box-sizing: border-box;
        /* Offset by label height + gap so the button face aligns with the inputs */
        /* margin-top: calc(18px + 6px); */
        margin-top: 0;
    }
    .search-btn:hover {
        background: #111;
        transform: translateY(-1px);
    }

    /* ── Route Info Card ── */
    .route-info-card {
        display: flex;
        gap: 28px;
        align-items: stretch;
        flex-wrap: wrap;
    }
    .route-info-route {
        flex: 1;
        min-width: 220px;
        display: flex;
        flex-direction: column;
        gap: 0;
    }
    .route-full-address {
        font-size: 11px;
        letter-spacing: 0.2px;
        line-height: 1.4;
    }

    /* ≤450px: stack route + stats vertically */
    @media (max-width: 450px) {
        .route-info-card {
            flex-direction: column;
            gap: 16px;
        }
        .route-info-route {
            min-width: 0;
            flex: none;
        }
        .route-info-stats {
            flex: none;
            width: 100%;
        }
    }
    .route-point {
        display: flex;
        align-items: flex-start;
        gap: 12px;
    }
    .route-dot {
        width: 12px;
        height: 12px;
        border-radius: 50%;
        flex-shrink: 0;
        margin-top: 4px;
    }
    .route-dot--from {
        background: var(--travhub-base);
    }
    .route-dot--to {
        background: #10b981;
    }
    .route-point-text {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    .route-label {
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: #94a3b8;
    }
    .route-address {
        font-size: 14px;
        font-weight: 600;
        color: #1e293b;
        line-height: 1.4;
    }
    .route-connector {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 4px 0 4px 5px;
    }
    .route-line-v {
        width: 2px;
        height: 14px;
        background: repeating-linear-gradient(
            to bottom,
            #cbd5e1 0,
            #cbd5e1 4px,
            transparent 4px,
            transparent 8px
        );
    }
    .route-car-badge {
        background: #f1f5f9;
        border-radius: 20px;
        padding: 3px 10px;
        font-size: 12px;
        color: #64748b;
    }

    /* ── Route Stats ── */
    .route-info-stats {
        flex: 2;
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        background: #f8fafc;
        border-radius: 12px;
        border: 1px solid #eef2f5;
        overflow: hidden;
    }
    .route-stat {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 16px 20px;
    }
    .route-stat i {
        font-size: 20px;
        color: var(--travhub-base);
        flex-shrink: 0;
    }
    .route-stat div {
        display: flex;
        flex-direction: column;
        gap: 1px;
    }
    .stat-label {
        font-size: 11px;
        color: #94a3b8;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .stat-value {
        font-size: 15px;
        font-weight: 700;
        color: #1e293b;
    }
    .stat-value--price {
        color: var(--travhub-base);
    }

    /* Vertical dividers between cells on desktop — right border on all but last */
    .route-stat:not(:last-child) {
        border-right: 1px solid #e2e8f0;
    }

    /* Below 1200px: 2×2 grid */
    @media (max-width: 1200px) {
        .route-info-stats {
            grid-template-columns: repeat(2, 1fr);
        }
        /* Reset right borders, use bottom borders for row separation */
        .route-stat:not(:last-child) {
            border-right: none;
        }
        /* Right border on odd cells (left column) */
        .route-stat:nth-child(odd) {
            border-right: 1px solid #e2e8f0;
        }
        /* Bottom border on top row cells */
        .route-stat:nth-child(-n + 2) {
            border-bottom: 1px solid #e2e8f0;
        }
    }

    /* Mobile: single column */
    @media (max-width: 768px) {
        .route-info-stats {
            grid-template-columns: 1fr;
            padding: 0;
        }
        .route-stat {
            padding: 12px 14px;
            gap: 10px;
        }
        .route-stat:nth-child(odd) {
            border-right: none;
        }
        .route-stat:nth-child(-n + 2) {
            border-bottom: none;
        }
        .route-stat:not(:last-child) {
            border-bottom: 1px solid #e2e8f0;
        }
        .route-stat i {
            font-size: 16px;
        }
        .stat-label {
            font-size: 10px;
        }
        .stat-value {
            font-size: 13px;
        }
    }

    /* ≤450px: 2×2 grid (Distance+Travel Time / Price From+Transfer Date) */
    @media (max-width: 450px) {
        .route-info-stats {
            grid-template-columns: repeat(2, 1fr);
        }
        /* Reset single-column bottom borders */
        .route-stat:not(:last-child) {
            border-bottom: none;
            border-right: none;
        }
        /* Right border on left-column cells */
        .route-stat:nth-child(odd) {
            border-right: 1px solid #e2e8f0;
        }
        /* Bottom border between the two rows */
        .route-stat:nth-child(-n + 2) {
            border-bottom: 1px solid #e2e8f0;
        }
    }

    /* ── Vehicle Grid ── */
    .vehicle-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        gap: 24px;
    }
    .vehicle-card {
        border: 2px solid #eaeef2;
        border-radius: 16px;
        overflow: hidden;
        background: #fff;
        transition: all 0.3s;
        display: flex;
        flex-direction: column;
    }
    .vehicle-card:hover {
        border-color: var(--travhub-base);
        box-shadow: 0 12px 35px rgba(229, 32, 41, 0.1);
        transform: translateY(-4px);
    }
    .vehicle-card__image {
        position: relative;
        height: 200px;
        background: #f8fafc;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .vehicle-card__image img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        transition: transform 0.4s;
    }
    .vehicle-card:hover .vehicle-card__image img {
        transform: scale(1.05);
    }
    .vehicle-badge {
        position: absolute;
        top: 12px;
        right: 12px;
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .vehicle-badge--premium {
        background: #fef3c7;
        color: #92400e;
    }
    .vehicle-badge--eco {
        background: #d1fae5;
        color: #065f46;
    }
    .vehicle-card__body {
        padding: 20px;
        flex: 1;
    }
    .vehicle-card__title {
        font-size: 18px;
        font-weight: 800;
        color: #1e293b;
        margin: 0 0 12px;
    }

    /* ── Vehicle title row + tooltip ── */
    .vehicle-card__title-row {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        margin-bottom: 12px;
    }
    .vehicle-card__title-row .vehicle-card__title {
        margin-bottom: 0;
        flex: 1;
    }
    .vehicle-tooltip-wrap {
        position: relative;
        flex-shrink: 0;
        margin-top: 3px; /* optical alignment with title baseline */
    }
    .vehicle-tooltip-btn {
        background: none;
        border: none;
        padding: 0;
        cursor: pointer;
        color: #94a3b8;
        font-size: 15px;
        line-height: 1;
        display: flex;
        align-items: center;
        transition: color 0.2s;
    }
    .vehicle-tooltip-btn:hover {
        color: var(--travhub-base);
    }
    .vehicle-tooltip {
        display: none;
        position: absolute;
        top: calc(100% + 8px);
        right: 0;
        z-index: 100;
        background: #1e293b;
        color: #fff;
        border-radius: 10px;
        padding: 10px 14px;
        min-width: 180px;
        max-width: 240px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18);
        pointer-events: none;
        /* Arrow */
        &::before {
            content: '';
            position: absolute;
            top: -6px;
            right: 6px;
            border-left: 6px solid transparent;
            border-right: 6px solid transparent;
            border-bottom: 6px solid #1e293b;
        }
    }
    .vehicle-tooltip__label {
        display: block;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        color: #94a3b8;
        margin-bottom: 4px;
    }
    .vehicle-tooltip__value {
        display: block;
        font-size: 13px;
        font-weight: 500;
        color: #f1f5f9;
        line-height: 1.4;
    }
    /* Show on hover/focus */
    .vehicle-tooltip-wrap:hover .vehicle-tooltip,
    .vehicle-tooltip-btn:focus + .vehicle-tooltip {
        display: block;
    }
    .vehicle-card__specs {
        display: flex;
        gap: 16px;
        margin-bottom: 14px;
    }
    .spec-item {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 14px;
        font-weight: 600;
        color: #475569;
    }
    .spec-item i {
        color: var(--travhub-base);
        font-size: 14px;
    }
    .vehicle-card__advantages {
        list-style: none;
        padding: 0;
        margin: 0;
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .vehicle-card__advantages li {
        font-size: 13px;
        color: #64748b;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .vehicle-card__advantages li i {
        color: #10b981;
        font-size: 12px;
    }
    .vehicle-card__footer {
        padding: 16px 20px;
        border-top: 1px solid #f0f4f8;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: #fafbfc;
    }
    .vehicle-card__price {
        display: flex;
        flex-direction: column;
    }
    .price-from {
        font-size: 11px;
        color: #94a3b8;
        font-weight: 600;
        text-transform: uppercase;
    }
    .price-amount {
        font-size: 24px;
        font-weight: 800;
        color: #1e293b;
        line-height: 1;
    }
    .select-btn {
        padding: 10px 20px;
        background: var(--travhub-base);
        color: #fff;
        border: none;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.2s;
        white-space: nowrap;
    }
    .select-btn:hover:not(:disabled) {
        background: #111;
    }
    .select-btn:disabled {
        background: #cbd5e1;
        cursor: not-allowed;
    }

    /* ── Notices ── */
    .no-vehicles {
        text-align: center;
        padding: 60px 20px;
        color: #94a3b8;
    }
    .no-vehicles i {
        font-size: 48px;
        margin-bottom: 16px;
        display: block;
    }
    .no-vehicles h5 {
        font-size: 18px;
        font-weight: 700;
        color: #475569;
        margin-bottom: 8px;
    }
    .fill-route-notice {
        margin-top: 20px;
        padding: 14px 20px;
        background: #fffbeb;
        border: 1px solid #fde68a;
        border-radius: 10px;
        font-size: 14px;
        color: #92400e;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .fill-route-notice i {
        color: #f59e0b;
        font-size: 16px;
    }
    .booking-time-notice {
        margin-top: 1px;
        font-size: 11px;
        color: #92400e;
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 5px;
        margin-bottom: 0;
    }
    .booking-time-notice i {
        color: #d97706;
        font-size: 11px;
    }
    .booking-time-notice strong {
        font-weight: 800;
        color: #78350f;
    }

    /* ── Track + History Grid ── */
    .track-history-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 24px;
        margin-top: 24px;
    }
    @media (max-width: 900px) {
        .track-history-grid {
            grid-template-columns: 1fr;
        }
    }

    /* Track icon badge */
    .track-icon-badge {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background: var(--travhub-base);
        color: #fff;
        font-size: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    /* Track Form */
    .track-form {
        margin-bottom: 0;
    }
    .track-input-row {
        display: flex;
        gap: 10px;
    }
    .track-input {
        flex: 1;
        padding: 12px 16px;
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        font-size: 15px;
        font-weight: 700;
        letter-spacing: 2px;
        text-transform: uppercase;
        background: #f8fafc;
        color: #1e293b;
        transition: border-color 0.2s;
        outline: none;
    }
    .track-input:focus {
        border-color: var(--travhub-base);
        background: #fff;
    }
    .track-input::placeholder {
        font-weight: 400;
        letter-spacing: 0.5px;
        color: #94a3b8;
    }
    .track-btn {
        padding: 12px 22px;
        background: var(--travhub-base);
        color: #fff;
        border: none;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
        display: flex;
        align-items: center;
        gap: 7px;
        transition: all 0.2s;
        box-shadow: 0 4px 16px rgba(229, 32, 41, 0.25);
    }
    .track-btn:hover:not(:disabled) {
        background: #111;
        transform: translateY(-1px);
    }
    .track-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    /* Track Result */
    .track-result {
        margin-top: 20px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        overflow: hidden;
        animation: fadeInUp 0.3s ease;
    }
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(8px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    .track-result__header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 12px 16px;
        background: #1e293b;
        gap: 10px;
    }
    .track-booking-code {
        font-size: 15px;
        font-weight: 800;
        color: #fff;
        letter-spacing: 1.5px;
    }
    .track-status-badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        flex-shrink: 0;
    }
    .track-result__body {
        padding: 14px 16px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .track-info-row {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        font-size: 14px;
        color: #334155;
    }
    .track-info-row i {
        width: 16px;
        flex-shrink: 0;
        margin-top: 2px;
        font-size: 13px;
    }
    .track-addr {
        line-height: 1.4;
        font-size: 13px;
    }
    .track-detail-link {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 10px 16px;
        background: #fff;
        border-top: 1px solid #e2e8f0;
        font-size: 13px;
        font-weight: 700;
        color: var(--travhub-base);
        text-decoration: none;
        transition: background 0.2s;
    }
    .track-detail-link:hover {
        background: #f1f5f9;
    }
    .track-not-found {
        margin-top: 16px;
        padding: 14px 16px;
        background: #fef3f3;
        border: 1px solid #fecaca;
        border-radius: 10px;
        font-size: 14px;
        color: #dc2626;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .track-not-found i {
        font-size: 16px;
        flex-shrink: 0;
    }

    /* ── History Shortcut ── */
    .history-shortcut-card {
        display: flex;
        flex-direction: column;
    }

    .history-card {
        background: #fff;
        border-radius: 16px;
        border: 1px solid #eaeef2;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
        /* padding: 28px; */
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        /* gap: 20px; */
        height: 100%;
    }

    /* Logged-in state */
    .history-card--loggedin {
        background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
        border-color: transparent;
    }
    .history-card__avatar {
        width: 54px;
        height: 54px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--travhub-base), #ff6b6b);
        color: #fff;
        font-size: 22px;
        font-weight: 800;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .history-card__greeting {
        font-size: 18px;
        font-weight: 600;
        color: #e2e8f0;
        margin: 0 0 4px;
    }
    .history-card__greeting strong {
        color: #fff;
    }
    .history-card--loggedin .history-card__sub {
        color: #94a3b8;
        font-size: 14px;
        margin: 0;
    }
    .history-card__btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 24px;
        background: var(--travhub-base);
        color: #fff;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
        transition: all 0.2s;
        box-shadow: 0 4px 16px rgba(229, 32, 41, 0.35);
    }
    .history-card__btn:hover {
        background: #c81a22;
        transform: translateY(-2px);
    }

    /* Guest state */
    .history-card--guest {
        background: #fff;
    }
    .history-card__icon {
        width: 54px;
        height: 54px;
        border-radius: 14px;
        background: rgba(229, 32, 41, 0.1);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .history-card__icon i {
        font-size: 24px;
        color: var(--travhub-base);
    }
    .history-card__title {
        font-size: 18px;
        font-weight: 800;
        color: #1e293b;
        margin: 0 0 8px;
    }
    .history-card__sub {
        font-size: 14px;
        color: #64748b;
        margin: 0;
        margin-top: -10px !important;
        line-height: 1.6;
    }
    .history-card__actions {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
    }
    .history-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 11px 20px;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
        transition: all 0.2s;
    }
    .history-btn--primary {
        background: var(--travhub-base);
        color: #fff;
        box-shadow: 0 4px 16px rgba(229, 32, 41, 0.25);
    }
    .history-btn--primary:hover {
        background: #c81a22;
        transform: translateY(-1px);
    }
    .history-btn--secondary {
        background: #f1f5f9;
        color: #334155;
        border: 2px solid #e2e8f0;
    }
    .history-btn--secondary:hover {
        background: #e2e8f0;
    }

    /* ── Trip Type Toggle ── */
    .trip-type-toggle {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 18px;
        flex-wrap: wrap;
    }
    .trip-type-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 18px;
        border-radius: 50px;
        border: 1.5px solid #e2e8f0;
        background: #f8fafc;
        color: #64748b;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    .trip-type-btn:hover {
        border-color: var(--travhub-base, #e52029);
        color: var(--travhub-base, #e52029);
    }
    .trip-type-btn--active {
        background: var(--travhub-base, #e52029);
        border-color: var(--travhub-base, #e52029);
        color: #fff;
        box-shadow: 0 4px 12px rgba(229, 32, 41, 0.25);
    }
    .round-trip-info-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 12px;
        color: #0369a1;
        background: #e0f2fe;
        padding: 4px 12px;
        border-radius: 50px;
        border: 1px solid #bae6fd;
    }
    .price-each-way {
        display: block;
        font-size: 12px;
        color: #64748b;
        margin-top: 2px;
    }

    /* ── Layout rework: summary bar, vehicle list, order summary ── */
    .trip-card { scroll-margin-top: 96px; }
    .trip-card__header { flex-wrap: wrap; }
    .trip-card__heading { flex: 1; min-width: 0; }
    .trip-card__toggle { margin-left: auto; }
    .trip-summary { display: flex; flex-wrap: wrap; align-items: center; gap: 16px 24px; }
    .trip-route { display: grid; gap: 6px; flex: 1 1 320px; min-width: 0; }
    .trip-route__row { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .trip-route__row .route-dot { flex: none; }
    .trip-route__place { font-weight: 600; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .trip-route__meta { font-size: 13px; color: #64748b; padding-left: 24px; }
    .trip-chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .trip-chip {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 7px 12px; border-radius: 999px;
        background: #f4f7f9; border: 1px solid #eaeef2;
        font-size: 13px; font-weight: 600; color: #475569; white-space: nowrap;
    }
    .trip-chip i { color: var(--travhub-base); }
    button.trip-chip { cursor: pointer; }
    .trip-chip--warn { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }

    .vehicle-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 24px; align-items: start; }
    .vehicle-list { display: grid; gap: 12px; }
    .vehicle-row {
        position: relative; display: grid; grid-template-columns: 150px minmax(0, 1fr) auto 22px;
        align-items: center; gap: 18px; margin: 0;
        padding: 12px 18px 12px 12px; border: 1.5px solid #eaeef2; border-radius: 16px;
        background: #fff; cursor: pointer;
        transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
    }
    .vehicle-row:hover { border-color: #cbd5e1; box-shadow: 0 8px 24px -12px rgba(15, 23, 42, 0.25); }
    .vehicle-row--selected, .vehicle-row--selected:hover { border-color: var(--travhub-base); background: #fff7f7; }
    .vehicle-row input { position: absolute; opacity: 0; pointer-events: none; }
    .vehicle-row:has(input:focus-visible) { outline: 2px solid var(--travhub-base); outline-offset: 2px; }
    .vehicle-row__image { background: #f8fafc; border-radius: 12px; aspect-ratio: 16 / 10; display: grid; place-items: center; overflow: hidden; }
    .vehicle-row__image img { width: 92%; height: auto; object-fit: contain; }
    .vehicle-row__body { display: grid; gap: 6px; min-width: 0; }
    .vehicle-row__title { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .vehicle-row__title .vehicle-card__title { margin: 0; }
    .vehicle-row .vehicle-badge { position: static; }
    .vehicle-row .vehicle-card__specs { margin: 0; display: flex; flex-wrap: wrap; gap: 6px 14px; }
    .vehicle-row .spec-item { white-space: nowrap; }
    .vehicle-row__examples { font-size: 13px; color: #64748b; }
    .vehicle-row__price { display: grid; justify-items: end; gap: 4px; text-align: right; }
    .vehicle-row__price .price-amount { white-space: nowrap; }
    .vehicle-row__price .price-each-way { white-space: nowrap; }
    .vehicle-row__radio { width: 22px; height: 22px; border-radius: 50%; border: 2px solid #cbd5e1; display: grid; place-items: center; }
    .vehicle-row--selected .vehicle-row__radio { border-color: var(--travhub-base); }
    .vehicle-row--selected .vehicle-row__radio::after { content: ''; width: 10px; height: 10px; border-radius: 50%; background: var(--travhub-base); }

    .order-summary { position: sticky; top: 100px; padding: 24px; }
    .order-summary__list { display: grid; grid-template-columns: auto 1fr; gap: 10px 16px; margin: 16px 0 0; font-size: 14px; }
    .order-summary__list dt { color: #64748b; font-weight: 400; }
    .order-summary__list dd { margin: 0; text-align: right; font-weight: 600; color: #1e293b; }
    .order-summary__list dd.order-summary__warn { color: #b91c1c; }
    .order-summary__total { display: flex; justify-content: space-between; align-items: baseline; margin-top: 16px; padding-top: 16px; border-top: 1px dashed #e2e8f0; }
    .order-summary__total span { color: #475569; }
    .order-summary__total strong { font-size: 24px; font-weight: 800; color: #1e293b; }
    .order-summary__note { margin: 4px 0 16px; font-size: 12px; color: #64748b; text-align: right; }
    .order-summary__foot { margin: 12px 0 0; font-size: 13px; color: #64748b; text-align: center; }

    .mobile-cta { display: none; }

    @media (max-width: 991px) {
        .vehicle-layout { grid-template-columns: minmax(0, 1fr); }
        .order-summary { display: none; }
        .page-wrapper { padding-bottom: 84px; }
        .mobile-cta {
            display: flex; align-items: center; gap: 12px;
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 50;
            padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
            background: #fff; border-top: 1px solid #eaeef2;
            box-shadow: 0 -10px 30px -18px rgba(15, 23, 42, 0.35);
        }
        .mobile-cta__info { flex: 1; min-width: 0; }
        .mobile-cta__info small { display: block; font-size: 12px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .mobile-cta__info strong { font-size: 20px; font-weight: 800; color: #1e293b; white-space: nowrap; }
        .mobile-cta .search-btn { width: auto; padding: 0 20px; height: 48px; white-space: nowrap; }
    }
    @media (max-width: 575px) {
        .trip-card__heading { flex-basis: calc(100% - 52px); }
        .trip-card__toggle { margin-left: 52px; padding: 6px 14px; }
        .trip-chip { padding: 5px 10px; font-size: 12px; }
        .vehicle-row { grid-template-columns: 96px minmax(0, 1fr) 22px; gap: 4px 12px; padding: 12px; }
        .vehicle-row__image { grid-row: span 2; }
        .vehicle-row__radio { grid-column: 3; grid-row: 1; }
        .vehicle-row__price { grid-column: 2 / span 2; justify-items: start; text-align: left; display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 8px; }
        .vehicle-row__price .price-amount { font-size: 18px; }
        .vehicle-row__examples { display: none; }
        .vehicle-row .vehicle-card__title { font-size: 16px; }
        .vehicle-row .spec-item { font-size: 13px; }
    }
</style>
