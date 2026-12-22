<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Navigation from './Navigation.svelte';

    let { stats, modelUsage = [] } = $props();
    const integer = new Intl.NumberFormat('en-US');
    const dollars = new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        maximumFractionDigits: 6,
    });
</script>

<AppHead title="Live Chat - AI usage" />
<AdminLayout>
    <Navigation active="usage" />
    <h2 class="h5 mb-3">Performance and costs</h2>
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        {#each [['Conversations today', integer.format(stats.today)], ['AI resolution (7 days)', stats.ai_only_percent + '%'], ['Estimated cost today', dollars.format(stats.cost_today)], ['Estimated cost this month', dollars.format(stats.cost_month)]] as [label, value] (label)}
            <div class="card p-3">
                <span class="text-muted text-sm">{label}</span>
                <strong class="text-xl">{value}</strong>
            </div>
        {/each}
    </div>
    <div class="card">
        <div class="card-header">
            <h2 class="h5 mb-0">AI usage by model — this month</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead
                    ><tr
                        ><th>Model</th><th class="text-end">Requests</th><th
                            class="text-end">Input tokens</th
                        ><th class="text-end">Output tokens</th><th
                            class="text-end">Cached tokens</th
                        ><th class="text-end">Cost (USD)</th></tr
                    ></thead
                >
                <tbody>
                    {#each modelUsage as usage (usage.model)}
                        <tr>
                            <td class="font-medium">{usage.model}</td>
                            <td class="text-end"
                                >{integer.format(usage.requests)}</td
                            >
                            <td class="text-end"
                                >{integer.format(usage.input_tokens)}</td
                            >
                            <td class="text-end"
                                >{integer.format(usage.output_tokens)}</td
                            >
                            <td class="text-end"
                                >{integer.format(usage.cached_tokens)}</td
                            >
                            <td class="text-end"
                                >{dollars.format(usage.cost_usd)}</td
                            >
                        </tr>
                    {:else}<tr
                            ><td colspan="6" class="text-center py-4 text-muted"
                                >No AI requests recorded this month.</td
                            ></tr
                        >{/each}
                </tbody>
            </table>
        </div>
    </div>
    <div class="grid gap-3 md:grid-cols-2">
        {#each [{ label: 'Service performance', metrics: [['Conversations (7 days)', stats.seven_days], ['Handover (7 days)', stats.handover_percent + '%'], ['Average AI response', integer.format(stats.average_latency_ms) + ' ms'], ['AI errors today', stats.errors]] }, { label: 'Feedback and bookings', metrics: [['Positive ratings', stats.positive_ratings], ['Negative ratings', stats.negative_ratings], ['Booking link clicks', stats.booking_clicks], ['Attributed bookings', stats.attributed_bookings]] }] as group (group.label)}
            <div class="card">
                <div class="card-header">
                    <h2 class="h6 mb-0">{group.label}</h2>
                </div>
                <dl class="card-body mb-0">
                    {#each group.metrics as [label, value] (label)}
                        <div
                            class="flex justify-between gap-3 border-b py-2 last:border-b-0"
                        >
                            <dt class="text-muted fw-normal">{label}</dt>
                            <dd class="mb-0 text-end fw-semibold">
                                {typeof value === 'number'
                                    ? integer.format(value)
                                    : value}
                            </dd>
                        </div>
                    {/each}
                </dl>
            </div>
        {/each}
    </div>
</AdminLayout>
