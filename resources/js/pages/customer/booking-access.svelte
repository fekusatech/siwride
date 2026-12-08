<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import { store } from '@/routes/booking/access';
    import { Form } from '@inertiajs/svelte';

    let { kind, bookingCode }: { kind: string; bookingCode: string } = $props();
</script>

<AppHead title="Verify your booking" />

<main class="container py-5">
    <h1>Verify your booking</h1>
    <p>Enter the email used for booking {bookingCode}.</p>

    <Form action={store.url({ kind, bookingCode })} method="post">
        {#snippet children({ errors, processing })}
            <label for="email" class="form-label">Booking email</label>
            <input id="email" name="email" type="email" autocomplete="email" class="form-control" required />
            {#if errors.email}
                <p class="text-danger" role="alert">{errors.email}</p>
            {/if}
            <button type="submit" class="btn btn-primary mt-3" disabled={processing}>Open booking</button>
        {/snippet}
    </Form>
</main>
