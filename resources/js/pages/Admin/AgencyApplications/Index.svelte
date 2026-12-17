<script lang="ts">
    import { Link, router, page } from '@inertiajs/svelte';
    import {
        index,
        show,
    } from '@/actions/App/Http/Controllers/Admin/AgencyApplicationController';
    import AppHead from '@/components/AppHead.svelte';
    import Pagination from '@/components/Pagination.svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    type Application = {
        id: number;
        name: string;
        email: string;
        phone: string;
        operating_city: string;
        status: string;
        application_version: number;
        submitted_at: string | null;
        created_at: string;
        account: { name: string; email: string } | null;
    };
    let {
        applications,
        filters,
        counts,
    }: {
        applications: {
            data: Application[];
            links: { url: string | null; label: string; active: boolean }[];
            total: number;
        };
        filters: { search: string; status: string };
        counts: Record<string, number>;
    } = $props();
    let search = $derived(filters.search);
    const listPage = $derived(
        new URLSearchParams(page.url.split('?')[1] ?? '').get('page') ?? '1',
    );
    const statuses = {
        pending: 'Pending review',
        changes_requested: 'Changes requested',
        rejected: 'Rejected',
        active: 'Approved',
    };
    function filter(status: string) {
        router.get(
            index.url(),
            { search, status },
            { preserveState: true, replace: true },
        );
    }
    function date(value: string) {
        return (
            new Intl.DateTimeFormat('en-GB', {
                dateStyle: 'medium',
                timeStyle: 'short',
                timeZone: 'Asia/Jakarta',
            }).format(new Date(value)) + ' WIB'
        );
    }
</script>

<AppHead title="Agency Applications" />
<AdminLayout>
    <div class="applications-page">
        <header>
            <div>
                <h1>Agency Applications</h1>
                <p>
                    Review business details, verify documents, and follow up
                    with agency owners.
                </p>
            </div>
            <span>{applications.total} applications</span>
        </header>
        <div class="status-filters" aria-label="Application status filters">
            <button class:selected={!filters.status} onclick={() => filter('')}
                >All <strong
                    >{Object.values(counts).reduce(
                        (sum, value) => sum + Number(value),
                        0,
                    )}</strong
                ></button
            >
            {#each Object.entries(statuses) as [status, label] (status)}<button
                    class:selected={filters.status === status}
                    onclick={() => filter(status)}
                    >{label} <strong>{counts[status] ?? 0}</strong></button
                >{/each}
        </div>
        <section
            class="applications-card"
            aria-label="Agency application queue"
        >
            <form
                onsubmit={(event) => {
                    event.preventDefault();
                    filter(filters.status);
                }}
            >
                <label for="agency-search">Search applications</label>
                <div>
                    <input
                        id="agency-search"
                        type="search"
                        bind:value={search}
                        maxlength="255"
                        placeholder="Business, owner, email, or WhatsApp"
                    /><button class="btn btn-primary" type="submit"
                        >Search</button
                    >
                </div>
            </form>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead
                        ><tr
                            ><th>Agency / owner</th><th>Contact</th><th
                                >Operating city</th
                            ><th>Last submitted</th><th>Status</th><th></th></tr
                        ></thead
                    ><tbody>
                        {#each applications.data as application (application.id)}<tr
                                ><td
                                    ><strong>{application.name}</strong><small
                                        >{application.account?.name ??
                                            'Owner account unavailable'}</small
                                    ></td
                                ><td
                                    ><span>{application.email}</span><small
                                        >{application.phone}</small
                                    ></td
                                ><td>{application.operating_city || '—'}</td><td
                                    >{date(
                                        application.submitted_at ??
                                            application.created_at,
                                    )}<small
                                        >Version {application.application_version}
                                        · #{application.id}</small
                                    ></td
                                ><td
                                    ><span
                                        class="status"
                                        class:pending={application.status ===
                                            'pending'}
                                        >{statuses[
                                            application.status as keyof typeof statuses
                                        ] ?? application.status}</span
                                    ></td
                                ><td
                                    ><Link
                                        href={show.url(application.id, {
                                            query: {
                                                list_status: filters.status,
                                                list_search: filters.search,
                                                list_page: listPage,
                                            },
                                        })}
                                        class="btn btn-outline-primary btn-sm"
                                        aria-label={`Review ${application.name}`}
                                        >Review</Link
                                    ></td
                                ></tr
                            >
                        {:else}<tr
                                ><td colspan="6" class="text-center py-5"
                                    >No agency applications match these filters.</td
                                ></tr
                            >{/each}
                    </tbody>
                </table>
            </div>
            <Pagination links={applications.links} />
        </section>
    </div>
</AdminLayout>

<style>
    .applications-page {
        padding: 24px 0;
        color: #25313d;
    }
    header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
        margin-bottom: 24px;
    }
    h1 {
        font-size: 28px;
        margin: 0 0 8px;
    }
    p {
        font-size: 15px;
        color: #596775;
        margin: 0;
    }
    header > span {
        white-space: nowrap;
        color: #596775;
    }
    .status-filters {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 24px;
    }
    .status-filters button {
        padding: 12px 16px;
        border: 1px solid #dce3e9;
        border-radius: 8px;
        background: white;
        color: #455563;
    }
    .status-filters .selected {
        border-color: #315e64;
        color: #244d52;
        box-shadow: 0 0 0 2px #315e6415;
    }
    .status-filters strong {
        margin-left: 8px;
    }
    .applications-card {
        background: #fff;
        border: 1px solid #e0e6eb;
        border-radius: 12px;
        box-shadow: 0 4px 20px #1d354710;
        overflow: hidden;
    }
    form {
        padding: 24px;
        border-bottom: 1px solid #e4e9ed;
    }
    label {
        display: block;
        font-weight: 600;
        margin-bottom: 8px;
    }
    form > div {
        display: flex;
        gap: 12px;
    }
    input {
        width: 100%;
        max-width: 520px;
        border: 1px solid #aebbc5;
        padding: 12px;
        border-radius: 6px;
        color: #25313d;
        background: #fff;
    }
    input:focus {
        outline: none;
        border-color: #315e64;
        box-shadow: 0 0 0 3px #315e6420;
    }
    th,
    td {
        padding: 18px 24px;
        white-space: nowrap;
    }
    th {
        background: #f6f8fa;
        color: #52616b;
    }
    td > strong,
    td > span {
        display: block;
    }
    small {
        display: block;
        color: #61717e;
        margin-top: 5px;
    }
    .status {
        font-size: 12px;
        padding: 6px 10px;
        background: #f1f4f7;
        border-radius: 6px;
        color: #455563;
    }
    .status.pending {
        color: #86611d;
        background: #fff7e7;
    }
    @media (max-width: 600px) {
        header {
            align-items: start;
            flex-direction: column;
        }
        h1 {
            font-size: 24px;
        }
        form {
            padding: 20px;
        }
        .status-filters button {
            flex: 1;
            font-size: 13px;
        }
    }
</style>
