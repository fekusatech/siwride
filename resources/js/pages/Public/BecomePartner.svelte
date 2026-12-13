<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import { ArrowRight } from 'lucide-svelte';
    import { register } from '@/actions/App/Http/Controllers/PartnerApplyController';
    import AppHead from '@/components/AppHead.svelte';
    import Footer from '@/components/Template/Footer.svelte';
    import Header from '@/components/Template/Header.svelte';

    const benefits = [
        [
            '01',
            'Bawa keahlian lokal Anda',
            'Hadirkan pengalaman perjalanan yang lebih personal lewat layanan dan pengetahuan lokal usaha Anda.',
        ],
        [
            '02',
            'Perkenalkan usaha Anda',
            'Profil mitra yang disetujui tampil di katalog Siwride agar wisatawan dapat mengenal layanan Anda.',
        ],
        [
            '03',
            'Bangun kerja sama',
            'Bergabung dengan jaringan agen travel yang diperiksa oleh tim Siwride.',
        ],
    ];
    const steps = [
        [
            'Lengkapi profil',
            'Ceritakan usaha, area layanan, dan kontak penanggung jawab Anda.',
        ],
        [
            'Kirim pengajuan',
            'Untuk agen travel, siapkan NIB, KTP penanggung jawab, dan NPWP.',
        ],
        [
            'Pemeriksaan tim',
            'Tim Siwride memeriksa pengajuan dan menyampaikan hasilnya melalui WhatsApp.',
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
            'Belum. Setiap pengajuan diperiksa admin terlebih dahulu. Hasil pemeriksaan disampaikan melalui WhatsApp yang Anda daftarkan.',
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
                        <p class="eyebrow">TUMBUH BERSAMA SIWRIDE</p>
                        <h1>Perjalanan hebat dimulai dari mitra lokal.</h1>
                        <p class="lead-copy">
                            Punya agen travel? Mari hadirkan pengalaman
                            perjalanan yang berkesan bersama Siwride.
                        </p>
                        <Link href={register.url()} class="partner-button"
                            >Daftarkan agen Anda <ArrowRight
                                size={18}
                                aria-hidden="true"
                            /></Link
                        >
                        <p class="hero-note">Khusus pendaftaran agen travel.</p>
                    </div>
                    <div class="col-lg-6">
                        <img
                            class="hero-image"
                            src="/assets/images/services/intercity-travel.webp"
                            alt="Perjalanan menjelajahi Bali"
                        />
                    </div>
                </div>
            </div>
        </section>

        <section class="partner-section">
            <div class="container">
                <p class="eyebrow">RUANG UNTUK BERKEMBANG</p>
                <h2>
                    Usaha Anda. Keahlian Anda.<br />Jaringan yang lebih luas.
                </h2>
                <div class="row g-4 mt-3">
                    {#each benefits as [number, title, text] (number)}
                        <div class="col-md-4">
                            <article class="benefit-card">
                                <span class="card-number">{number}</span>
                                <h3>{title}</h3>
                                <p>{text}</p>
                            </article>
                        </div>
                    {/each}
                </div>
            </div>
        </section>

        <section class="partner-section partner-process">
            <div class="container">
                <div class="row g-5">
                    <div class="col-lg-5">
                        <p class="eyebrow">MULAI DARI SINI</p>
                        <h2>Tiga langkah untuk bergabung.</h2>
                        <p>
                            Pendaftaran dibuat bertahap agar Anda bisa
                            melengkapi pengajuan dengan lebih nyaman.
                        </p>
                    </div>
                    <div class="col-lg-7">
                        {#each steps as [title, text], index (title)}
                            <div class="process-step">
                                <span>{index + 1}</span>
                                <div>
                                    <h3>{title}</h3>
                                    <p>{text}</p>
                                </div>
                            </div>
                        {/each}
                    </div>
                </div>
            </div>
        </section>

        <section class="partner-section">
            <div class="container faq-container">
                <p class="eyebrow">SEBELUM MENDAFTAR</p>
                <h2>Hal yang perlu Anda tahu.</h2>
                {#each faqs as [question, answer] (question)}
                    <details>
                        <summary>{question}</summary>
                        <p>{answer}</p>
                    </details>
                {/each}
            </div>
        </section>

        <section class="partner-section pt-0">
            <div class="container">
                <div class="closing-cta">
                    <div class="closing-copy">
                        <p class="eyebrow">MITRA PERJALANAN BERIKUTNYA</p>
                        <h2>
                            Usaha lokal Anda.<br />Peluang baru bersama Siwride.
                        </h2>
                        <p>
                            Siapkan profil usaha dan dokumen legalitas. Tim kami
                            akan memeriksa pengajuan Anda.
                        </p>
                    </div>
                    <div class="closing-action">
                        <Link href={register.url()} class="partner-button"
                            >Daftarkan agen Anda <ArrowRight
                                size={18}
                                aria-hidden="true"
                            /></Link
                        >
                        <span>Pendaftaran diperiksa oleh tim Siwride.</span>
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
        color: #292929;
    }
    .partner-hero {
        padding: 90px 0;
        background: #f1f5f5;
    }
    .eyebrow {
        color: #b91c1c;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 2px;
        margin-bottom: 20px;
    }
    h1 {
        font-size: clamp(38px, 4.6vw, 64px);
        line-height: 1.1;
        letter-spacing: -2px;
        margin-bottom: 24px;
    }
    .lead-copy {
        font-size: 18px;
        line-height: 1.8;
        max-width: 490px;
        margin-bottom: 30px;
    }
    .hero-note {
        font-size: 13px;
        color: #56636b;
        margin-top: 16px;
    }
    .hero-image {
        width: 100%;
        height: 460px;
        object-fit: cover;
        border-radius: 24px 24px 100px 24px;
    }
    .partner-section {
        padding: 85px 0;
    }
    h2 {
        font-size: clamp(28px, 3vw, 42px);
        line-height: 1.2;
        letter-spacing: -1px;
        margin-bottom: 24px;
    }
    h3 {
        font-size: 21px;
        line-height: 1.35;
        margin-bottom: 12px;
    }
    .benefit-card {
        height: 100%;
        border: 1px solid #e2e8eb;
        border-radius: 16px;
        padding: 30px;
    }
    .benefit-card p,
    .process-step p {
        color: #56636b;
        margin: 0;
        line-height: 1.8;
    }
    .card-number {
        display: block;
        color: #b91c1c;
        margin-bottom: 30px;
        font-size: 14px;
    }
    .partner-process {
        background: #f4f6f7;
    }
    .process-step {
        display: flex;
        gap: 22px;
        padding: 22px 0;
        border-bottom: 1px solid #dce3e6;
    }
    .process-step:first-child {
        padding-top: 0;
    }
    .process-step > span {
        flex: 0 0 40px;
        height: 40px;
        border-radius: 50%;
        background: #fff;
        display: grid;
        place-items: center;
        color: #b91c1c;
        font-weight: 700;
    }
    .faq-container {
        max-width: 860px;
    }
    details {
        padding: 24px 0;
        border-bottom: 1px solid #e2e8eb;
    }
    summary {
        cursor: pointer;
        font-weight: 600;
        font-size: 18px;
    }
    details p {
        color: #56636b;
        padding-top: 16px;
        margin: 0;
    }
    .partner-landing :global(.partner-button) {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 22px;
        min-height: 54px;
        padding: 16px 24px;
        border: 1px solid #c52222;
        border-radius: 10px;
        background: #c52222;
        color: #fff;
        font-size: 15px;
        font-weight: 600;
        line-height: 1.4;
        text-decoration: none;
        transition:
            background 0.15s,
            box-shadow 0.15s;
    }
    .partner-landing :global(.partner-button:hover) {
        background: #a51b1b;
        color: #fff;
        box-shadow: 0 6px 18px #142b3515;
    }
    .partner-landing :global(.partner-button:focus-visible) {
        outline: 3px solid #c52222;
        outline-offset: 4px;
    }
    .closing-cta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 40px;
        background: #172f3a;
        padding: 52px;
        border-radius: 20px;
    }
    .closing-cta .eyebrow {
        color: #b9cbd2;
    }
    .closing-cta h2 {
        color: #fff;
        margin: 0 0 18px;
        max-width: 640px;
    }
    .closing-copy > p:last-child {
        color: #c3d0d6;
        font-size: 15px;
        max-width: 560px;
        margin: 0;
    }
    .closing-action {
        flex-shrink: 0;
    }
    .closing-action :global(.partner-button) {
        background: #fff;
        border-color: #fff;
        color: #172f3a;
    }
    .closing-action :global(.partner-button:hover) {
        background: #e9eff2;
    }
    .closing-action > span {
        display: block;
        color: #c3d0d6;
        font-size: 11px;
        margin-top: 14px;
        text-align: center;
    }
    @media (max-width: 991px) {
        .closing-cta {
            align-items: flex-start;
            flex-direction: column;
            padding: 36px 28px;
            gap: 28px;
        }
    }
    @media (max-width: 767px) {
        .partner-hero,
        .partner-section {
            padding: 55px 0;
        }
        .hero-image {
            height: 300px;
        }
    }
</style>
