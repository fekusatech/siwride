<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import {
        update,
        index,
        document as partnerDocument,
    } from '@/actions/App/Http/Controllers/Admin/PartnerController';
    import AppHead from '@/components/AppHead.svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';

    let { partner, documents } = $props();

    let form = useForm({
        _method: 'put',
        type: partner.type,
        name: partner.name,
        email: partner.email,
        phone: partner.phone,
        description: partner.description || '',
        status: partner.status,
        rejection_reason: partner.rejection_reason || '',
    });

    function submit(event: Event) {
        event.preventDefault();
        form.post(update.url(partner.id));
    }
</script>

<AppHead title="Edit Partner" />

<AdminLayout>
    <div class="py-3">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h4 class="mb-0">Edit Partner</h4>
                <p class="text-muted mb-0">{partner.name}</p>
            </div>
            <Link
                href={index.url()}
                class="btn btn-outline-secondary d-flex align-items-center gap-1"
            >
                <i class="ti ti-arrow-left fs-18"></i>
                Back to Partners
            </Link>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body">
                {#if Object.keys(form.errors).length > 0}
                    <div class="alert alert-danger" role="alert">
                        {#each Object.entries(form.errors) as [field, error] (field)}
                            <div>{error}</div>
                        {/each}
                    </div>
                {/if}

                {#if partner.type === 'travel'}
                    <dl>
                        {#each [['Penanggung jawab', partner.contact_name], ['Alamat usaha', partner.business_address], ['Kota/kabupaten operasional', partner.operating_city], ['NIB', partner.nib], ['NIK', partner.nik], ['NPWP', partner.npwp]] as [label, value] (label)}
                            <dt>{label}</dt>
                            <dd>{value || 'Belum tersedia (data lama)'}</dd>
                        {/each}
                    </dl>
                {/if}
                {#each documents as document (document)}
                    <a
                        class="btn btn-outline-primary me-2 mb-3"
                        href={partnerDocument.url({
                            partner: partner.id,
                            document,
                        })}
                        >Unduh {document === 'nik_image'
                            ? 'KTP'
                            : document === 'nib_document'
                              ? 'NIB'
                              : 'NPWP'}</a
                    >
                {/each}
                <form onsubmit={submit}>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="type" class="form-label"
                                >Partner Type</label
                            >
                            <select
                                class="form-select"
                                id="type"
                                bind:value={form.type}
                            >
                                <option value="travel">Travel Partner</option>
                                <option value="guide">Tour Guide</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="status" class="form-label">Status</label
                            >
                            <select
                                class="form-select"
                                id="status"
                                bind:value={form.status}
                            >
                                <option value="pending">Pending</option>
                                <option value="active">Active</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="name" class="form-label"
                                >Name / Business Name</label
                            >
                            <input
                                type="text"
                                class="form-control"
                                id="name"
                                bind:value={form.name}
                                required
                            />
                        </div>
                        <div class="col-md-6">
                            <label for="phone" class="form-label">Phone</label>
                            <input
                                type="tel"
                                class="form-control"
                                id="phone"
                                bind:value={form.phone}
                                required
                            />
                        </div>
                        <div class="col-12">
                            <label for="email" class="form-label">Email</label>
                            <input
                                type="email"
                                class="form-control"
                                id="email"
                                bind:value={form.email}
                                required
                            />
                        </div>
                        <div class="col-12">
                            <label for="description" class="form-label"
                                >About / Description</label
                            >
                            <textarea
                                class="form-control"
                                rows="4"
                                id="description"
                                bind:value={form.description}
                            ></textarea>
                        </div>
                        {#if form.status === 'rejected'}
                            <div class="col-12">
                                <label for="rejection_reason" class="form-label"
                                    >Alasan penolakan</label
                                >
                                <textarea
                                    id="rejection_reason"
                                    class="form-control"
                                    bind:value={form.rejection_reason}
                                    required={form.type === 'travel' ||
                                        partner.type === 'travel'}
                                    maxlength="2000"
                                ></textarea>
                            </div>
                        {/if}
                        <div class="col-12">
                            <button
                                type="submit"
                                class="btn btn-primary"
                                disabled={form.processing}
                            >
                                {form.processing ? 'Saving...' : 'Save Changes'}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</AdminLayout>
