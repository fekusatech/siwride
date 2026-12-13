<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import {
        ArrowRight,
        BadgeCheck,
        Check,
        MapPinned,
        Store,
        ShieldCheck,
    } from 'lucide-svelte';
    import {
        showRegistration,
        showLogin,
    } from '@/actions/App/Http/Controllers/Auth/PartnerAccountAuthController';
    import AppHead from '@/components/AppHead.svelte';
    import Footer from '@/components/Template/Footer.svelte';
    import Header from '@/components/Template/Header.svelte';
    import { dashboard } from '@/routes/agent';

    let { hasPartnerAccount = false }: { hasPartnerAccount?: boolean } =
        $props();

    const benefits = [
        [
            MapPinned,
            'Layanan lokal, lebih dikenal',
            'Hadirkan pengalaman perjalanan yang lebih personal lewat layanan dan pengetahuan lokal usaha Anda.',
        ],
        [
            Store,
            'Perkenalkan usaha Anda',
            'Profil mitra yang disetujui tampil di katalog Siwride agar wisatawan dapat mengenal layanan Anda.',
        ],
        [
            BadgeCheck,
            'Mitra yang terverifikasi',
            'Bergabung dengan jaringan agen travel yang diperiksa oleh tim Siwride.',
        ],
    ] as const;
    const steps = [
        [
            'Buat akun, lengkapi profil',
            'Buat akun pemilik, lalu lengkapi profil usaha dan kontak agen Anda di portal.',
        ],
        [
            'Kirim pengajuan',
            'Siapkan NIB, KTP penanggung jawab, dan NPWP untuk pemeriksaan.',
        ],
        [
            'Pemeriksaan tim',
            'Pantau status dan hasil pemeriksaan di portal agen. Notifikasi juga dikirim melalui WhatsApp.',
        ],
    ];
    const faqs = [
        [
            'Siapa yang bisa bergabung?',
            'Agen travel dapat mengajukan diri sebagai mitra Siwride.',
        ],
        [
            'Apa yang perlu disiapkan?',
            'Siapkan email aktif dan nomor WhatsApp. Agen travel juga perlu data usaha, NIB, KTP penanggung jawab, dan NPWP. Berkas dapat berupa PDF, JPG, atau PNG, maksimum 5 MB per berkas.',
        ],
        [
            'Apakah langsung aktif setelah mendaftar?',
            'Belum. Setiap pengajuan diperiksa admin terlebih dahulu. Status dan hasil pemeriksaan tersedia di portal agen. Notifikasi juga dikirim melalui WhatsApp.',
        ],
        [
            'Apakah dokumen usaha tampil untuk umum?',
            'Tidak. Dokumen identitas dan legalitas disimpan secara privat dan hanya dapat diakses admin berwenang.',
        ],
    ];
</script>

<AppHead title="Jadi Mitra Siwride" />

<div class="page-wrapper partner-landing">
    <Header />
    <main>
        <section class="partner-hero">
            <div class="container">
                <div class="row align-items-center g-5">
                    <div class="col-lg-6">
                        <p class="eyebrow">KEMITRAAN AGEN TRAVEL</p>
                        <h1>
                            Mitra lokal untuk<br />perjalanan yang lebih baik.
                        </h1>
                        <p class="lead-copy">
                            Kenalkan agen travel Anda kepada wisatawan.
                            Bergabung sebagai mitra Siwride dan hadirkan layanan
                            perjalanan dari orang yang mengenal daerahnya.
                        </p>
                        <Link
                            href={hasPartnerAccount
                                ? dashboard.url()
                                : showRegistration.url()}
                            class="partner-button"
                            >{hasPartnerAccount
                                ? 'Buka portal agen'
                                : 'Daftarkan agen'}
                            <ArrowRight size={18} aria-hidden="true" /></Link
                        >
                        {#if !hasPartnerAccount}<p class="account-login">
                                Sudah punya akun? <Link href={showLogin.url()}
                                    >Masuk ke portal</Link
                                >
                            </p>{/if}
                    </div>
                    <div class="col-lg-6 hero-visual">
                        <img
                            class="hero-image"
                            src="/assets/images/services/intercity-travel.webp"
                            alt="Minibus travel di jalan pesisir"
                            width="1820"
                            height="1024"
                        />
                    </div>
                </div>
            </div>
        </section>

        <section class="partner-section partner-benefits">
            <div class="container">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">MENGAPA SIWRIDE</p>
                        <h2>
                            Keahlian lokal Anda.<br />Jangkauan yang lebih luas.
                        </h2>
                    </div>
                    <p>
                        Anda mengenal tujuan dan kebutuhan perjalanan di daerah
                        Anda. Kami membantu wisatawan mengenal layanan agen
                        Anda.
                    </p>
                </div>
                <div class="row g-4">
                    {#each benefits as [Icon, title, text], index (title)}
                        <div class="col-md-4">
                            <article class="benefit-card">
                                <div class="benefit-top">
                                    <span class="benefit-icon"
                                        ><Icon
                                            size={26}
                                            strokeWidth={1.5}
                                            aria-hidden="true"
                                        /></span
                                    ><span class="card-number"
                                        >0{index + 1}</span
                                    >
                                </div>
                                <h3>{title}</h3>
                                <p>{text}</p>
                            </article>
                        </div>
                    {/each}
                </div>
            </div>
        </section>

        <section id="proses-kemitraan" class="partner-section partner-process">
            <div class="container">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">PROSES KEMITRAAN</p>
                        <h2>Dari pengajuan<br />hingga menjadi mitra.</h2>
                    </div>
                    <p>
                        Setiap agen melalui pemeriksaan yang sama. Lengkapi data
                        usaha dan dokumen Anda sebelum mengirim pengajuan.
                    </p>
                </div>
                <div class="process-layout">
                    <aside
                        class="document-panel"
                        aria-labelledby="document-title"
                    >
                        <span class="panel-icon"
                            ><ShieldCheck
                                size={28}
                                strokeWidth={1.5}
                                aria-hidden="true"
                            /></span
                        >
                        <h3 id="document-title">
                            Siapkan sebelum<br />Anda mulai.
                        </h3>
                        <p>
                            Tiga dokumen untuk pemeriksaan legalitas agen travel
                            Anda.
                        </p>
                        <ul>
                            {#each ['NIB usaha', 'KTP penanggung jawab', 'NPWP'] as document (document)}
                                <li>
                                    <Check
                                        size={17}
                                        aria-hidden="true"
                                    />{document}
                                </li>
                            {/each}
                        </ul>
                        <small>PDF, JPG, atau PNG · Maks. 5 MB per berkas</small
                        >
                    </aside>
                    <div class="process-steps">
                        {#each steps as [title, text], index (title)}
                            <div class="process-step">
                                <span>0{index + 1}</span>
                                <div>
                                    <h3>{title}</h3>
                                    <p>{text}</p>
                                </div>
                            </div>
                        {/each}
                        <p class="process-footnote">
                            <ShieldCheck size={16} aria-hidden="true" />Dokumen
                            disimpan privat dan hanya dibuka admin berwenang.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section class="partner-section partner-faq">
            <div class="container faq-layout">
                <div class="faq-heading">
                    <p class="eyebrow">TANYA JAWAB</p>
                    <h2>Sebelum<br />Anda bergabung.</h2>
                    <p>
                        Kenali persyaratan dan proses pemeriksaan mitra Siwride.
                    </p>
                </div>
                <div class="faq-list">
                    {#each faqs as [question, answer] (question)}
                        <details>
                            <summary>{question}</summary>
                            <p>{answer}</p>
                        </details>
                    {/each}
                </div>
            </div>
        </section>

        <section class="partner-section partner-closing">
            <div class="container">
                <div class="closing-cta">
                    <div class="closing-copy">
                        <p class="eyebrow">BERGABUNG SEBAGAI MITRA</p>
                        <h2>
                            Langkah berikutnya<br />untuk agen Anda.
                        </h2>
                        <p>
                            Siapkan profil usaha dan dokumen legalitas. Tim kami
                            akan memeriksa pengajuan Anda.
                        </p>
                    </div>
                    <div class="closing-action">
                        <Link
                            href={hasPartnerAccount
                                ? dashboard.url()
                                : showRegistration.url()}
                            class="partner-button"
                            >{hasPartnerAccount
                                ? 'Buka portal agen'
                                : 'Daftarkan agen'}
                            <ArrowRight size={18} aria-hidden="true" /></Link
                        >
                        {#if !hasPartnerAccount}<p class="account-login">
                                Sudah punya akun? <Link href={showLogin.url()}
                                    >Masuk ke portal</Link
                                >
                            </p>{/if}
                    </div>
                </div>
            </div>
        </section>
    </main>
    <Footer />
</div>

<style>
    .partner-landing {
        --travhub-font: 'Roboto', Arial, sans-serif;
        --travhub-heading-font: 'Geologica', Arial, sans-serif;
        font-family: var(--travhub-font);
        background: #fff;
        color: #262b30;
    }
    .account-login {
        font-size: 13px;
        color: #61676d;
        margin: 16px 0 0;
    }
    .account-login :global(a) {
        color: #9f2428;
        text-decoration: underline;
    }
    .partner-hero {
        padding: 72px 0 80px;
        border-bottom: 1px solid #e5e7e9;
    }
    .eyebrow {
        color: #9f2428;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 1.6px;
        margin: 0 0 24px;
    }
    h1,
    h2,
    h3 {
        font-family: var(--travhub-heading-font);
        font-weight: 500;
        color: #262b30;
    }
    h1 {
        font-size: clamp(34px, 3.5vw, 50px);
        line-height: 1.18;
        letter-spacing: -1.8px;
        margin: 0 0 24px;
    }
    .lead-copy {
        color: #61676d;
        font-size: 16px;
        line-height: 1.85;
        max-width: 440px;
        margin: 0 0 30px;
    }
    .hero-image {
        width: 100%;
        height: 440px;
        object-fit: cover;
        object-position: 62% center;
        border-radius: 4px;
        display: block;
    }
    .partner-landing :global(.partner-button) {
        display: inline-flex;
        align-items: center;
        justify-content: space-between;
        gap: 32px;
        min-height: 50px;
        padding: 14px 20px;
        border: 1px solid #b82429;
        border-radius: 5px;
        background: #b82429;
        color: #fff;
        font-size: 14px;
        font-weight: 600;
        line-height: 1.5;
        text-decoration: none;
        transition: background 0.15s;
    }
    .partner-landing :global(.partner-button:hover) {
        background: #981d22;
        border-color: #981d22;
    }
    .partner-landing :global(.partner-button:focus-visible),
    summary:focus-visible {
        outline: 2px solid #b82429;
        outline-offset: 5px;
    }
    .partner-section {
        padding: 80px 0;
    }
    h2 {
        font-size: clamp(27px, 2.6vw, 36px);
        line-height: 1.3;
        letter-spacing: -1px;
        margin: 0 0 24px;
    }
    h3 {
        font-size: 18px;
        line-height: 1.4;
        letter-spacing: -0.3px;
        margin: 0 0 12px;
    }
    .section-heading {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 48px;
        margin-bottom: 40px;
    }
    .section-heading h2 {
        margin-bottom: 0;
    }
    .section-heading > p {
        color: #61676d;
        max-width: 360px;
        font-size: 15px;
        line-height: 1.8;
        margin: 0 0 3px;
    }
    .partner-benefits {
        background: #edf1f2;
    }
    .benefit-card {
        height: 100%;
        background: #fff;
        border: 1px solid #e0e5e7;
        border-radius: 8px;
        padding: 30px;
        box-shadow: 0 4px 16px #24343b04;
    }
    .benefit-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 32px;
    }
    .benefit-icon {
        display: grid;
        place-items: center;
        width: 48px;
        height: 48px;
        background: #f5f0ed;
        color: #9f382d;
        border-radius: 6px;
    }
    .card-number {
        color: #8b9399;
        font-size: 12px;
        font-variant-numeric: tabular-nums;
    }
    .benefit-card p,
    .process-step p {
        color: #61676d;
        font-size: 15px;
        margin: 0;
        line-height: 1.8;
    }
    .partner-process {
        scroll-margin-top: 100px;
    }
    .process-layout {
        display: grid;
        grid-template-columns: 0.85fr 1.4fr;
        gap: 64px;
        align-items: center;
    }
    .document-panel {
        background: #263a3d;
        color: #d2dfe0;
        padding: 36px;
        border-radius: 8px;
    }
    .panel-icon {
        color: #bad0c8;
        display: block;
        margin-bottom: 24px;
    }
    .document-panel h3 {
        color: #fff;
        font-size: 26px;
        line-height: 1.35;
        letter-spacing: -0.6px;
        margin-bottom: 16px;
    }
    .document-panel p {
        color: #c4d1d2;
        font-size: 14px;
        line-height: 1.8;
        margin: 0;
    }
    .document-panel ul {
        list-style: none;
        padding: 24px 0;
        margin: 0;
        display: grid;
        gap: 14px;
    }
    .document-panel li {
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 14px;
        color: #f2f5f5;
    }
    .document-panel li :global(svg) {
        color: #bad0c8;
        flex-shrink: 0;
    }
    .document-panel small {
        display: block;
        border-top: 1px solid #ffffff26;
        padding-top: 18px;
        font-size: 11px;
        color: #b9ccce;
        line-height: 1.7;
    }
    .process-step {
        display: flex;
        gap: 24px;
        padding: 26px 0;
        border-bottom: 1px solid #e1e6e8;
    }
    .process-step:first-child {
        padding-top: 0;
    }
    .process-step > span {
        flex: 0 0 46px;
        height: 46px;
        display: grid;
        place-items: center;
        border: 1px solid #dfe5e7;
        border-radius: 50%;
        color: #9f2428;
        font-size: 13px;
        font-variant-numeric: tabular-nums;
    }
    .process-footnote {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        margin: 22px 0 0;
        color: #717c81;
        font-size: 12px;
        line-height: 1.7;
    }
    .process-footnote :global(svg) {
        flex-shrink: 0;
        margin-top: 2px;
    }
    .partner-faq {
        background: #f5f6f6;
        border-top: 1px solid #e6eaec;
    }
    .faq-layout {
        display: grid;
        grid-template-columns: 0.85fr 1.4fr;
        gap: 64px;
    }
    .faq-heading > p:last-child {
        max-width: 290px;
        color: #61676d;
        font-size: 15px;
        line-height: 1.8;
        margin: 0;
    }
    .faq-list {
        border: 1px solid #dfe4e6;
        background: #fff;
        border-radius: 8px;
        padding: 0 28px;
    }
    details + details {
        border-top: 1px solid #e3e7e9;
    }
    summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 24px;
        padding: 22px 0;
        cursor: pointer;
        list-style: none;
        font-weight: 500;
        font-size: 16px;
    }
    summary::-webkit-details-marker {
        display: none;
    }
    summary::after {
        content: '+';
        color: #73797f;
        font-size: 23px;
        font-weight: 400;
    }
    details[open] summary::after {
        content: '−';
    }
    details p {
        color: #61676d;
        font-size: 15px;
        line-height: 1.8;
        padding: 0 40px 24px 0;
        margin: 0;
    }
    .partner-closing {
        background: #263a3d;
    }
    .partner-closing .eyebrow {
        color: #b8ceca;
    }
    .partner-closing h2 {
        color: #fff;
        font-size: clamp(32px, 3.3vw, 46px);
    }
    .closing-action :global(.partner-button) {
        background: #fff;
        color: #263a3d;
        border-color: #fff;
    }
    .closing-action :global(.partner-button:hover) {
        background: #e4ecea;
        border-color: #e4ecea;
    }
    .closing-action :global(.partner-button:focus-visible) {
        outline-color: #fff;
    }
    .closing-cta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 48px;
        padding: 0;
    }
    .closing-cta h2 {
        margin-bottom: 16px;
    }
    .closing-copy > p:last-child {
        color: #c4d1d2;
        font-size: 15px;
        line-height: 1.8;
        max-width: 480px;
        margin: 0;
    }
    .closing-action {
        flex-shrink: 0;
    }
    .closing-action .account-login {
        color: #c4d1d2;
        font-size: 12px;
        margin-top: 14px;
    }
    .closing-action .account-login :global(a) {
        color: #fff;
    }
    @media (max-width: 991px) {
        .process-layout,
        .faq-layout {
            grid-template-columns: 1fr 1.3fr;
            gap: 32px;
        }
        .section-heading {
            gap: 32px;
        }
        .document-panel {
            padding: 28px;
        }
        .benefit-card {
            padding: 24px;
        }

        .partner-hero {
            padding-top: 48px;
        }
        .hero-image {
            height: 380px;
        }
        .closing-cta {
            align-items: flex-start;
            flex-direction: column;
            gap: 28px;
        }
    }
    @media (max-width: 767px) {
        .partner-hero,
        .partner-section {
            padding: 48px 0;
        }
        h1 {
            letter-spacing: -1px;
        }
        .hero-image {
            height: 300px;
        }
        .section-heading {
            display: block;
            margin-bottom: 28px;
        }
        .section-heading > p {
            margin-top: 20px;
        }
        .process-layout,
        .faq-layout {
            grid-template-columns: 1fr;
            gap: 32px;
        }
        .benefit-top {
            margin-bottom: 24px;
        }
        .faq-list {
            padding: 0 20px;
        }
        .document-panel {
            padding: 28px;
        }
        .closing-cta {
            gap: 28px;
        }
    }
</style>
