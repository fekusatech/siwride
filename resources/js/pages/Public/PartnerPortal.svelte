<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import {
        ArrowRight,
        LayoutDashboard,
        ClipboardList,
        FileText,
        Car,
        Users,
        ChartNoAxesColumn,
        LockKeyhole,
        LogOut,
        Check,
        Clock3,
        CircleX,
        RefreshCw,
    } from 'lucide-svelte';
    import { register } from '@/actions/App/Http/Controllers/PartnerApplyController';
    import AppHead from '@/components/AppHead.svelte';
    import { contact } from '@/routes';
    import {
        dashboard,
        application as applicationRoute,
        feature as featureRoute,
        logout,
    } from '@/routes/agent';
    let {
        account,
        application,
        canUseFeatures,
        feature,
        section = 'overview',
    }: {
        account: { id: number; name: string; email: string };
        application: null | {
            id: number;
            name: string;
            contact_name: string;
            email: string;
            phone: string;
            business_address: string;
            operating_city: string;
            status: 'pending' | 'active' | 'rejected';
            created_at: string;
            approved_at: string | null;
            rejection_reason: string | null;
        };
        canUseFeatures: boolean;
        feature: string | null;
        section?: 'overview' | 'application';
    } = $props();
    let refreshing = $state(false);
    const menus = [
        {
            key: 'orders',
            label: 'Pesanan',
            icon: ClipboardList,
            description: 'Pengelolaan pesanan perjalanan untuk agen Anda.',
        },
        {
            key: 'services',
            label: 'Layanan agen',
            icon: Car,
            description: 'Pengelolaan layanan perjalanan yang Anda tawarkan.',
        },
        {
            key: 'team',
            label: 'Tim',
            icon: Users,
            description: 'Pengelolaan anggota tim agen Anda.',
        },
        {
            key: 'reports',
            label: 'Laporan',
            icon: ChartNoAxesColumn,
            description: 'Ringkasan aktivitas dan kinerja usaha Anda.',
        },
    ];
    const selected = $derived(menus.find((menu) => menu.key === feature));
    const statusLabel = $derived(
        !application
            ? 'Belum diajukan'
            : {
                  pending: 'Menunggu pemeriksaan',
                  active: 'Disetujui',
                  rejected: 'Ditolak',
              }[application.status],
    );
    const explanation = $derived(
        !application
            ? 'Akun sudah siap. Lengkapi pengajuan agar usaha Anda dapat diperiksa tim Siwride.'
            : {
                  pending:
                      'Pengajuan berhasil dikirim. Tim Siwride sedang memeriksa data dan dokumen usaha Anda.',
                  active: 'Agen Anda resmi disetujui sebagai mitra Siwride.',
                  rejected:
                      'Pengajuan belum disetujui. Baca alasan penolakan dan langkah tindak lanjutnya.',
              }[application.status],
    );
    function date(value: string): string {
        return (
            new Intl.DateTimeFormat('id-ID', {
                dateStyle: 'medium',
                timeStyle: 'short',
                timeZone: 'Asia/Jakarta',
            }).format(new Date(value)) + ' WIB'
        );
    }
    function refresh(): void {
        router.reload({
            only: ['application', 'canUseFeatures'],
            onStart: () => (refreshing = true),
            onFinish: () => (refreshing = false),
        });
    }
</script>

<AppHead
    title={selected
        ? `${selected.label} · Portal Agen`
        : section === 'application'
          ? 'Pengajuan Agen'
          : 'Portal Agen'}
/>
<div class="portal">
    <aside class="sidebar">
        <Link href={dashboard.url()} class="brand"
            ><img
                src="/assets/images/siwride_logo.png"
                alt=""
                width="30"
                height="30"
            /><span>SIWRIDE<small>Portal agen travel</small></span></Link
        >
        <nav aria-label="Menu portal agen">
            <Link
                href={dashboard.url()}
                class={`nav-link ${!feature && section === 'overview' ? 'selected' : ''}`}
                aria-current={!feature && section === 'overview'
                    ? 'page'
                    : undefined}
                ><LayoutDashboard size={18} aria-hidden="true" />Ringkasan</Link
            >
            <Link
                href={applicationRoute.url()}
                class={`nav-link ${section === 'application' ? 'selected' : ''}`}
                aria-current={section === 'application' ? 'page' : undefined}
                ><FileText size={18} aria-hidden="true" /><span
                    >Pengajuan<small
                        >{application
                            ? statusLabel
                            : 'Daftarkan agen Anda'}</small
                    ></span
                ></Link
            >
            <p class="menu-label">KELOLA AGEN</p>
            {#each menus as menu (menu.key)}
                {#if canUseFeatures}<Link
                        href={featureRoute.url(menu.key)}
                        class={`nav-link ${feature === menu.key ? 'selected' : ''}`}
                        aria-current={feature === menu.key ? 'page' : undefined}
                        ><menu.icon size={18} aria-hidden="true" /><span
                            >{menu.label}<small>Segera hadir</small></span
                        ></Link
                    >
                {:else}<button
                        type="button"
                        class="nav-link locked"
                        disabled
                        title="Tersedia setelah pengajuan disetujui"
                        ><menu.icon size={18} aria-hidden="true" /><span
                            >{menu.label}<small>Segera hadir</small></span
                        ><LockKeyhole size={13} aria-hidden="true" /></button
                    >{/if}
            {/each}
        </nav>
        <div class="sidebar-bottom">
            <span>{account.name}</span><small>{account.email}</small><button
                type="button"
                onclick={() => router.post(logout.url())}
                ><LogOut size={16} aria-hidden="true" />Keluar</button
            >
        </div>
    </aside>
    <main>
        <header>
            <div>
                <p class="eyebrow">PORTAL AGEN TRAVEL</p>
                <h1>
                    {selected?.label ||
                        (section === 'application'
                            ? 'Pengajuan agen'
                            : 'Ringkasan kemitraan')}
                </h1>
            </div>
            {#if !feature}<button
                    class="refresh"
                    type="button"
                    disabled={refreshing}
                    onclick={refresh}
                    ><RefreshCw size={15} aria-hidden="true" />{refreshing
                        ? 'Memuat…'
                        : 'Perbarui status'}</button
                >{/if}
        </header>
        {#if selected}
            <section class="coming-soon" aria-labelledby="coming-soon-title">
                <span class="feature-icon"
                    ><selected.icon
                        size={32}
                        strokeWidth={1.5}
                        aria-hidden="true"
                    /></span
                >
                <p class="eyebrow">SEGERA HADIR</p>
                <h2 id="coming-soon-title">
                    {selected.label} sedang disiapkan.
                </h2>
                <p>
                    {selected.description} Fitur ini belum tersedia untuk digunakan.
                </p>
                <Link href={dashboard.url()} class="text-link"
                    >Kembali ke ringkasan <ArrowRight
                        size={16}
                        aria-hidden="true"
                    /></Link
                >
            </section>
        {:else}
            <div class="overview-grid">
                <section
                    class="status-card"
                    class:approved={application?.status === 'active'}
                    class:rejected={application?.status === 'rejected'}
                    aria-labelledby="status-title"
                >
                    <div class="status-heading">
                        <p class="card-label">STATUS PENGAJUAN</p>
                        <span class="status-icon">
                            {#if application?.status === 'active'}<Check
                                    size={22}
                                    aria-hidden="true"
                                />
                            {:else if application?.status === 'rejected'}<CircleX
                                    size={22}
                                    aria-hidden="true"
                                />
                            {:else}<Clock3 size={22} aria-hidden="true" />{/if}
                        </span>
                    </div>
                    <h2 id="status-title">{statusLabel}</h2>
                    <p class="status-description">{explanation}</p>
                    <div class="agency-reference">
                        <span>{application?.name || account.name}</span>
                        <small
                            >{application
                                ? `Pengajuan #${application.id} · ${application.operating_city}`
                                : 'Akun pemilik agen'}</small
                        >
                    </div>
                </section>
                <section class="next-step" aria-labelledby="next-title">
                    <p class="card-label">LANGKAH BERIKUTNYA</p>
                    <h2 id="next-title">
                        {!application
                            ? 'Lengkapi data usaha Anda.'
                            : application.status === 'pending'
                              ? 'Tunggu hasil pemeriksaan.'
                              : application.status === 'rejected'
                                ? 'Hubungi tim Siwride.'
                                : 'Akun siap. Fitur segera hadir.'}
                    </h2>
                    {#if !application}
                        <p>
                            Siapkan NIB, KTP penanggung jawab, dan NPWP. Anda
                            dapat menyimpan draft selama mengisi formulir.
                        </p>
                        <Link href={register.url()} class="primary-action"
                            >Lengkapi pengajuan <ArrowRight
                                size={17}
                                aria-hidden="true"
                            /></Link
                        >
                    {:else if application.status === 'pending'}
                        <p>
                            Tidak perlu mengirim ulang. Hasil pemeriksaan akan
                            tampil di portal ini dan diberitahukan melalui
                            WhatsApp.
                        </p>
                        <div class="access-note">
                            <LockKeyhole size={16} aria-hidden="true" /><span
                                >Menu agen terkunci sampai pengajuan disetujui.</span
                            >
                        </div>
                    {:else if application.status === 'rejected'}
                        <div class="rejection-reason">
                            <h3>Alasan penolakan</h3>
                            <p>
                                {application.rejection_reason ||
                                    'Hubungi tim Siwride untuk rincian hasil pemeriksaan.'}
                            </p>
                        </div>
                        <p>
                            Pengajuan ulang belum tersedia. Hubungi tim kami
                            untuk tindak lanjut.
                        </p>
                        <Link href={contact.url()} class="next-link"
                            >Hubungi tim Siwride <ArrowRight
                                size={16}
                                aria-hidden="true"
                            /></Link
                        >
                    {:else}
                        <p>
                            Menu agen sudah terbuka. Pesanan, layanan, tim, dan
                            laporan masih dalam pengembangan dan belum dapat
                            digunakan.
                        </p>
                        <Link
                            href={featureRoute.url('orders')}
                            class="next-link"
                            >Lihat ruang kerja agen <ArrowRight
                                size={16}
                                aria-hidden="true"
                            /></Link
                        >
                    {/if}
                </section>
            </div>
            <section class="progress-section" aria-labelledby="progress-title">
                <h2 id="progress-title">Progres kemitraan</h2>
                <ol class="application-progress" aria-label="Progres pengajuan">
                    <li class="done">
                        <span><Check size={14} aria-hidden="true" /></span>
                        <div>Akun dibuat<small>Siap digunakan</small></div>
                    </li>
                    <li class:done={!!application} class:current={!application}>
                        <span
                            >{#if application}<Check
                                    size={14}
                                    aria-hidden="true"
                                />{:else}2{/if}</span
                        >
                        <div>
                            {application
                                ? 'Pengajuan dikirim'
                                : 'Lengkapi pengajuan'}<small
                                >{application
                                    ? date(application.created_at)
                                    : 'Langkah Anda berikutnya'}</small
                            >
                        </div>
                    </li>
                    <li
                        class:done={application?.status === 'active'}
                        class:current={application?.status === 'pending'}
                        class:failed={application?.status === 'rejected'}
                    >
                        <span
                            >{#if application?.status === 'active'}<Check
                                    size={14}
                                    aria-hidden="true"
                                />{:else if application?.status === 'rejected'}<CircleX
                                    size={14}
                                    aria-hidden="true"
                                />{:else}3{/if}</span
                        >
                        <div>
                            {application?.status === 'rejected'
                                ? 'Pengajuan ditolak'
                                : application?.status === 'active'
                                  ? 'Agen disetujui'
                                  : 'Pemeriksaan admin'}<small
                                >{application?.approved_at
                                    ? date(application.approved_at)
                                    : application?.status === 'rejected'
                                      ? 'Perlu tindak lanjut'
                                      : application
                                        ? 'Sedang berlangsung'
                                        : 'Setelah pengajuan dikirim'}</small
                            >
                        </div>
                    </li>
                </ol>
            </section>
            {#if application}
                <details class="application-details">
                    <summary
                        ><span
                            ><strong>{application.name}</strong><small
                                >Data pengajuan #{application.id}</small
                            ></span
                        ><span class="details-toggle"
                            >Lihat rincian <ArrowRight
                                size={16}
                                aria-hidden="true"
                            /></span
                        ></summary
                    >
                    <dl>
                        {#each [['Nama agen', application.name], ['Penanggung jawab', application.contact_name], ['Email', application.email], ['WhatsApp', application.phone], ['Kota/kabupaten', application.operating_city], ['Alamat usaha', application.business_address]] as [label, value] (label)}<div
                            >
                                <dt>{label}</dt>
                                <dd>{value || '—'}</dd>
                            </div>{/each}
                    </dl>
                </details>
            {/if}
            {#if section === 'overview'}<section
                    class="upcoming"
                    aria-labelledby="upcoming-title"
                >
                    <div class="section-title">
                        <h2 id="upcoming-title">Disiapkan untuk agen Anda</h2>
                        <span>Segera hadir</span>
                    </div>
                    <div class="upcoming-grid">
                        {#each menus as menu (menu.key)}<article>
                                <menu.icon
                                    size={21}
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                                <h3>{menu.label}</h3>
                                <p>{menu.description}</p>
                                <span
                                    >{#if !canUseFeatures}<LockKeyhole
                                            size={12}
                                            aria-hidden="true"
                                        />{/if}Segera hadir</span
                                >
                            </article>{/each}
                    </div>
                </section>{/if}
        {/if}
    </main>
</div>

<style>
    .portal {
        --travhub-font: 'Roboto', Arial, sans-serif;
        --travhub-heading-font: 'Geologica', Arial, sans-serif;
        font-family: var(--travhub-font);
        color-scheme: light;
        color: #252a30;
        background: #edf1f5;
        min-height: 100svh;
        display: grid;
        grid-template-columns: 240px minmax(0, 1fr);
    }
    .sidebar {
        margin: 0;
        background: #fff;
        border-right: 1px solid #e0e5e7;
        padding: 30px 20px;
        display: flex;
        flex-direction: column;
    }
    .sidebar :global(.brand) {
        display: flex;
        align-items: center;
        gap: 10px;
        color: #252a30;
        font-size: 20px;
        font-weight: 700;
        text-decoration: none;
        margin-bottom: 40px;
    }
    .sidebar :global(.brand small) {
        display: block;
        font-size: 11px;
        color: #69737d;
        font-weight: 400;
        margin-top: 4px;
    }
    nav {
        display: grid;
        gap: 6px;
    }
    .sidebar :global(.nav-link) {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px;
        border: 1px solid transparent;
        border-radius: 6px;
        background: transparent;
        color: #5c6670;
        text-decoration: none;
        text-align: left;
        font-size: 13px;
        line-height: 1.5;
        width: 100%;
    }
    .sidebar :global(.nav-link > span) {
        flex: 1;
    }
    .sidebar :global(.nav-link small) {
        display: block;
        font-size: 10px;
        font-weight: 400;
        color: #52616b;
        margin-top: 2px;
    }
    .sidebar :global(.nav-link.selected) {
        color: #9f2428;
        background: #faf3f2;
        border-color: #eedbd8;
        font-weight: 500;
    }
    .sidebar :global(.nav-link:hover:not(.locked)) {
        background: #fff;
    }
    .sidebar .locked {
        color: #52616b;
        cursor: default;
    }
    .menu-label {
        font-size: 9px;
        font-weight: 600;
        letter-spacing: 1.3px;
        color: #52616b;
        margin: 24px 12px 8px;
    }
    .sidebar-bottom {
        margin-top: auto;
        padding: 40px 12px 0;
        overflow-wrap: anywhere;
    }
    .sidebar-bottom > span {
        display: block;
        font-size: 13px;
        font-weight: 500;
    }
    .sidebar-bottom > small {
        display: block;
        color: #52616b;
        font-size: 11px;
        margin-top: 5px;
    }
    .sidebar-bottom button {
        display: flex;
        align-items: center;
        gap: 10px;
        background: transparent;
        border: 0;
        color: #69737d;
        font-size: 12px;
        padding: 20px 0 0;
    }
    main {
        width: 100%;
        padding: 36px 40px 48px;
        min-width: 0;
    }
    header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 24px;
        margin-bottom: 28px;
    }
    .eyebrow {
        font-size: 12px;
        color: #9f2428;
        letter-spacing: 1.3px;
        font-weight: 600;
        margin: 0 0 12px;
    }
    h1 {
        font: 500 34px/1.3 var(--travhub-heading-font);
        letter-spacing: -0.7px;
        color: #252a30;
        margin: 0;
    }
    .refresh {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: 1px solid #d6dce0;
        border-radius: 6px;
        padding: 10px 14px;
        background: #fff;
        color: #69737d;
        font-size: 14px;
        flex-shrink: 0;
    }
    .status-card,
    .next-step,
    .progress-section,
    .application-details,
    .coming-soon,
    .upcoming-grid article {
        box-shadow:
            0 3px 8px #1d35470a,
            0 12px 28px #1d35470d;
    }
    .overview-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
        gap: 24px;
        margin-bottom: 28px;
    }
    .status-card {
        background: #fff;
        color: #252a30;
        border: 1px solid #d5dfe1;
        border-top: 3px solid #315e64;
        border-radius: 10px;
        padding: 32px;
        display: flex;
        flex-direction: column;
        min-width: 0;
    }
    .status-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 24px;
    }
    .card-label {
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 1.4px;
        margin: 0;
        color: #425950;
    }
    .status-card .card-label {
        color: #315e64;
    }
    .status-icon {
        display: grid;
        place-items: center;
        width: 44px;
        height: 44px;
        border: 1px solid #c0d5d7;
        border-radius: 50%;
        color: #315e64;
        background: #eaf4f3;
        flex-shrink: 0;
    }
    .status-card h2 {
        font: 500 clamp(30px, 2.6vw, 40px)/1.2 var(--travhub-heading-font);
        letter-spacing: -0.7px;
        color: #252a30;
        margin: 0 0 14px;
    }
    .status-description {
        font-size: 16px;
        line-height: 1.75;
        color: #46535b;
        margin: 0 0 28px;
    }
    .agency-reference {
        border-top: 1px solid #dce4e6;
        padding-top: 18px;
        margin-top: auto;
        overflow-wrap: anywhere;
    }
    .agency-reference span {
        display: block;
        font-size: 16px;
        font-weight: 500;
    }
    .agency-reference small {
        display: block;
        font-size: 13px;
        color: #46535b;
        margin-top: 6px;
    }
    .status-card.approved {
        border-top-color: #28724b;
    }
    .status-card.rejected {
        border-top-color: #b82429;
    }
    .rejected .card-label,
    .rejected .status-icon {
        color: #a2353b;
    }
    .rejected .status-icon {
        background: #fff1f1;
        border-color: #ebc5c7;
    }
    .next-step {
        background: #fff;
        border: 1px solid #d5dfe1;
        border-radius: 10px;
        padding: 32px;
        min-width: 0;
    }
    .next-step h2 {
        font: 500 clamp(24px, 1.8vw, 28px)/1.35 var(--travhub-heading-font);
        letter-spacing: -0.4px;
        color: #303b39;
        margin: 24px 0 12px;
    }
    .next-step > p:not(.card-label) {
        color: #58625e;
        font-size: 15px;
        line-height: 1.8;
        margin: 0;
    }
    .access-note {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        border-top: 1px solid #dce4e6;
        margin-top: 24px;
        padding-top: 18px;
        font-size: 14px;
        line-height: 1.6;
        color: #58625e;
    }
    .access-note :global(svg) {
        flex-shrink: 0;
        margin-top: 2px;
    }
    .portal :global(.primary-action),
    .portal :global(.next-link) {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 16px;
        font-size: 15px;
        font-weight: 500;
        margin-top: 24px;
    }
    .portal :global(.primary-action) {
        background: #b82429;
        color: #fff;
        padding: 12px 18px;
        border-radius: 6px;
        text-decoration: none;
    }
    .portal :global(.primary-action:hover) {
        background: #981d22;
    }
    .portal :global(.next-link) {
        color: #354d46;
        text-underline-offset: 4px;
    }
    .progress-section {
        background: #fff;
        border: 1px solid #e0e5e7;
        border-radius: 8px;
        padding: 28px 32px;
        margin-bottom: 20px;
    }
    .progress-section h2 {
        font-size: 18px;
        font-weight: 600;
        color: #353d46;
        margin: 0 0 22px;
    }
    .application-progress {
        list-style: none;
        padding: 0;
        margin: 0;
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 20px;
    }
    .application-progress li {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        font-size: 14px;
        color: #52616b;
    }
    .application-progress li > span {
        display: grid;
        place-items: center;
        width: 36px;
        height: 36px;
        border-radius: 50%;
        border: 1px solid #d1d9de;
        font-size: 13px;
        flex-shrink: 0;
    }
    .application-progress li > div {
        padding-top: 4px;
    }
    .application-progress small {
        display: block;
        font-size: 12px;
        line-height: 1.6;
        margin-top: 5px;
        font-weight: 400;
        color: #52616b;
    }
    .application-progress .done > span {
        background: #edf5f0;
        border-color: #bfd6c8;
        color: #37684c;
    }
    .application-progress .current {
        color: #294e48;
        font-weight: 600;
    }
    .application-progress .current > span {
        background: #315e54;
        border-color: #315e54;
        color: #fff;
    }
    .application-progress .failed > span {
        color: #a2353b;
        border-color: #e0c1c3;
        background: #fbf2f2;
    }
    .application-details {
        background: #fff;
        border: 1px solid #e0e5e7;
        border-radius: 8px;
        margin-bottom: 32px;
    }
    summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        padding: 24px 32px;
        list-style: none;
        cursor: pointer;
    }
    summary::-webkit-details-marker {
        display: none;
    }
    summary strong {
        display: block;
        font-size: 15px;
        font-weight: 500;
        overflow-wrap: anywhere;
    }
    summary small {
        display: block;
        font-size: 13px;
        color: #52616b;
        margin-top: 5px;
    }
    .details-toggle {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        color: #53656a;
        flex-shrink: 0;
    }
    details[open] .details-toggle :global(svg) {
        transform: rotate(90deg);
    }
    dl {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 20px 24px;
        margin: 0 28px 24px;
        padding-top: 24px;
        border-top: 1px solid #e4e8eb;
    }
    dl > div {
        min-width: 0;
    }
    dt {
        font-size: 13px;
        color: #52616b;
        font-weight: 400;
        margin: 0 0 6px;
    }
    dd {
        font-size: 15px;
        line-height: 1.6;
        color: #353d46;
        margin: 0;
        overflow-wrap: anywhere;
    }
    .section-title {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
        margin-bottom: 18px;
    }
    .section-title h2 {
        font-size: 20px;
        font-weight: 500;
        color: #252a30;
        margin: 0;
    }
    .section-title > span {
        color: #52616b;
        font-size: 13px;
    }
    .upcoming-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 20px;
    }
    article {
        background: #fff;
        border: 1px solid #ccd8dc;
        border-radius: 6px;
        padding: 24px;
        color: #315e64;
    }
    article h3 {
        font-size: 18px;
        color: #252a30;
        font-weight: 500;
        margin: 12px 0 8px;
    }
    article p {
        font-size: 15px;
        line-height: 1.7;
        color: #46535b;
        margin: 0 0 18px;
    }
    article > span {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        color: #42545f;
    }
    .rejection-reason {
        border-left: 2px solid #a84a50;
        padding: 0 0 0 14px;
        margin: 0 0 18px;
    }
    .rejection-reason h3 {
        font-size: 13px;
        color: #8e3036;
        margin: 0 0 6px;
    }
    .rejection-reason p {
        font-size: 16px;
        line-height: 1.6;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        color: #353d46;
        margin: 0;
    }
    .coming-soon {
        background: #fff;
        border: 1px solid #e0e5e7;
        border-radius: 8px;
        padding: 72px 32px;
        text-align: center;
    }
    .feature-icon {
        display: grid;
        place-items: center;
        width: 72px;
        height: 72px;
        margin: 0 auto 28px;
        background: #f1f4f4;
        border-radius: 12px;
        color: #657878;
    }
    .coming-soon h2 {
        font-size: 26px;
        color: #353d46;
        margin: 0 0 16px;
    }
    .coming-soon > p:not(.eyebrow) {
        color: #69737d;
        font-size: 16px;
        line-height: 1.8;
        max-width: 440px;
        margin: 0 auto 28px;
    }
    .portal :global(.text-link) {
        display: inline-flex;
        align-items: center;
        gap: 14px;
        color: #9f2428;
        font-size: 15px;
    }
    summary:focus-visible,
    button:focus-visible,
    .portal :global(a:focus-visible) {
        outline: 2px solid #8f2930;
        outline-offset: 3px;
    }
    button:disabled {
        cursor: default;
    }
    @media (max-width: 1100px) {
        main {
            padding: 32px;
        }
        .upcoming-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (min-width: 761px) and (max-width: 1050px) {
        .overview-grid {
            grid-template-columns: 1fr;
        }
    }
    @media (max-width: 760px) {
        .portal {
            grid-template-columns: 1fr;
        }
        .sidebar {
            padding: 18px 20px;
            border-right: 0;
            border-bottom: 1px solid #e0e5e7;
        }
        .sidebar :global(.brand) {
            margin-bottom: 20px;
        }
        nav {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 4px;
        }
        .sidebar :global(.nav-link) {
            flex-direction: column;
            gap: 6px;
            padding: 8px 2px;
            font-size: 12px;
            text-align: center;
        }
        .sidebar :global(.nav-link small),
        .menu-label,
        .locked > :global(svg:last-child) {
            display: none;
        }
        .sidebar-bottom {
            padding: 18px 0 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .sidebar-bottom > small {
            display: none;
        }
        .sidebar-bottom button {
            padding: 0;
        }
        main {
            padding: 24px 16px;
        }
        header {
            align-items: flex-start;
            flex-direction: column;
            gap: 16px;
        }
        h1 {
            font-size: 28px;
        }
        .overview-grid {
            grid-template-columns: 1fr;
            gap: 14px;
        }
        .status-card,
        .next-step,
        .progress-section {
            padding: 24px;
        }
        summary {
            padding: 20px;
        }
        dl {
            margin: 0 20px 20px;
        }
        .status-card h2 {
            font-size: 30px;
        }
        .application-progress {
            grid-template-columns: 1fr;
            gap: 18px;
        }
        dl {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }
        .upcoming-grid {
            gap: 18px;
        }
        .coming-soon {
            padding: 48px 20px;
        }
        .coming-soon h2 {
            font-size: 23px;
        }
    }
    @media (max-width: 380px) {
        dl {
            grid-template-columns: 1fr;
        }
        summary {
            align-items: flex-start;
            flex-direction: column;
            gap: 14px;
        }
        .upcoming-grid {
            grid-template-columns: 1fr;
        }
    }
</style>
