<script lang="ts">
    import { Link, router, page } from '@inertiajs/svelte';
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
    import PartnerCorrectionForm from '@/components/PartnerCorrectionForm.svelte';
    import PartnerLanguageSwitcher from '@/components/PartnerLanguageSwitcher.svelte';
    import { partnerLanguage, t } from '@/lib/partner-language.svelte';
    import { contact } from '@/routes';
    import {
        dashboard,
        application as applicationRoute,
        feature as featureRoute,
        logout,
    } from '@/routes/agent';
    import { corrections } from '@/routes/agent/application';
    let {
        account,
        application,
        canUseFeatures,
        feature,
        section = 'overview',
        correctionFields = {},
        reviewHistory = [],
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
            status: 'pending' | 'active' | 'rejected' | 'changes_requested';
            application_version?: number;
            submitted_at?: string | null;
            requested_changes?: { field: string; message: string }[] | null;
            values?: Record<string, string | null>;
            submitted_documents?: Record<string, boolean>;
            created_at: string;
            approved_at: string | null;
            rejection_reason: string | null;
        };
        canUseFeatures: boolean;
        feature: string | null;
        section?: 'overview' | 'application' | 'corrections';
        correctionFields?: Record<string, string>;
        reviewHistory?: {
            id: number;
            action: string;
            application_version: number;
            reason: string | null;
            created_at: string;
        }[];
    } = $props();
    const flash = $derived(
        (page.props.flash ?? {}) as { success?: string; error?: string },
    );
    let refreshing = $state(false);
    const menus = $derived([
        {
            key: 'orders',
            label: t('Pesanan'),
            icon: ClipboardList,
            description: t('Pengelolaan pesanan perjalanan untuk agen Anda.'),
        },
        {
            key: 'services',
            label: t('Layanan agen'),
            icon: Car,
            description: t(
                'Pengelolaan layanan perjalanan yang Anda tawarkan.',
            ),
        },
        {
            key: 'team',
            label: t('Tim'),
            icon: Users,
            description: t('Pengelolaan anggota tim agen Anda.'),
        },
        {
            key: 'reports',
            label: t('Laporan'),
            icon: ChartNoAxesColumn,
            description: t('Ringkasan aktivitas dan kinerja usaha Anda.'),
        },
    ]);
    const selected = $derived(menus.find((menu) => menu.key === feature));
    const statusLabel = $derived(
        !application
            ? t('Belum diajukan')
            : {
                  changes_requested: t('Perubahan diminta'),
                  pending: t('Menunggu pemeriksaan'),
                  active: t('Disetujui'),
                  rejected: t('Ditolak'),
              }[application.status],
    );
    const explanation = $derived(
        !application
            ? t(
                  'Akun sudah siap. Lengkapi pengajuan agar usaha Anda dapat diperiksa tim Siwride.',
              )
            : {
                  changes_requested: t(
                      'Admin meminta perbaikan. Perbarui hanya bagian yang ditandai lalu kirim ulang pengajuan.',
                  ),
                  pending: t(
                      'Pengajuan berhasil dikirim. Tim Siwride sedang memeriksa data dan dokumen usaha Anda.',
                  ),
                  active: t('Agen Anda resmi disetujui sebagai mitra Siwride.'),
                  rejected: t(
                      'Pengajuan belum disetujui. Baca alasan penolakan dan langkah tindak lanjutnya.',
                  ),
              }[application.status],
    );
    const correctionLabels: Record<string, string> = {
        name: 'Business name',
        description: 'Description',
        business_address: 'Business address',
        operating_city: 'Operating city / regency',
        contact_name: 'Responsible person',
        phone: 'WhatsApp',
        nib: 'NIB number',
        nik: 'Responsible person ID number',
        npwp: 'NPWP number',
        nib_document: 'NIB document',
        nik_image: 'Responsible person ID document',
        npwp_document: 'NPWP document',
    };
    function date(value: string): string {
        return (
            new Intl.DateTimeFormat(
                partnerLanguage.value === 'en' ? 'en-GB' : 'id-ID',
                {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                    timeZone: 'Asia/Jakarta',
                },
            ).format(new Date(value)) + ' WIB'
        );
    }
    function refresh(): void {
        router.reload({
            only: ['application', 'canUseFeatures', 'reviewHistory'],
            onStart: () => (refreshing = true),
            onFinish: () => (refreshing = false),
        });
    }
</script>

<AppHead
    title={selected
        ? `${selected.label} · ${t('Portal Agen')}`
        : section === 'application' || section === 'corrections'
          ? t('Pengajuan Agen')
          : t('Portal Agen')}
/>
<div class="portal" lang={partnerLanguage.value}>
    <aside class="sidebar">
        <Link href={dashboard.url()} class="brand"
            ><img
                src="/assets/images/siwride_logo.png"
                alt=""
                width="30"
                height="30"
            /><span>SIWRIDE<small>{t('Portal agen travel')}</small></span></Link
        >
        <nav aria-label={t('Menu portal agen')}>
            <Link
                href={dashboard.url()}
                class={`nav-link ${!feature && section === 'overview' ? 'selected' : ''}`}
                aria-current={!feature && section === 'overview'
                    ? 'page'
                    : undefined}
                ><LayoutDashboard size={18} aria-hidden="true" />{t(
                    'Ringkasan',
                )}</Link
            >
            <Link
                href={applicationRoute.url()}
                class={`nav-link ${section === 'application' || section === 'corrections' ? 'selected' : ''}`}
                aria-current={section === 'application' ||
                section === 'corrections'
                    ? 'page'
                    : undefined}
                ><FileText size={18} aria-hidden="true" /><span
                    >{t('Pengajuan')}<small
                        >{application
                            ? statusLabel
                            : t('Daftarkan agen Anda')}</small
                    ></span
                ></Link
            >
            <p class="menu-label">{t('KELOLA AGEN')}</p>
            {#each menus as menu (menu.key)}
                {#if canUseFeatures}<Link
                        href={featureRoute.url(menu.key)}
                        class={`nav-link ${feature === menu.key ? 'selected' : ''}`}
                        aria-current={feature === menu.key ? 'page' : undefined}
                        ><menu.icon size={18} aria-hidden="true" /><span
                            >{menu.label}<small>{t('Segera hadir')}</small
                            ></span
                        ></Link
                    >
                {:else}<button
                        type="button"
                        class="nav-link locked"
                        disabled
                        title={t('Tersedia setelah pengajuan disetujui')}
                        ><menu.icon size={18} aria-hidden="true" /><span
                            >{menu.label}<small>{t('Segera hadir')}</small
                            ></span
                        ><LockKeyhole size={13} aria-hidden="true" /></button
                    >{/if}
            {/each}
        </nav>
        <div class="sidebar-bottom">
            <div class="sidebar-language"><PartnerLanguageSwitcher /></div>
            <span>{account.name}</span><small>{account.email}</small><button
                type="button"
                onclick={() => router.post(logout.url())}
                ><LogOut size={16} aria-hidden="true" />{t('Keluar')}</button
            >
        </div>
    </aside>
    <main>
        <header>
            <div>
                <p class="eyebrow">{t('PORTAL AGEN TRAVEL')}</p>
                <h1>
                    {selected?.label ||
                        (section === 'application' || section === 'corrections'
                            ? t('Pengajuan agen')
                            : t('Ringkasan kemitraan'))}
                </h1>
            </div>
            {#if !feature}<button
                    class="refresh"
                    type="button"
                    disabled={refreshing}
                    onclick={refresh}
                    ><RefreshCw size={15} aria-hidden="true" />{refreshing
                        ? t('Memuat…')
                        : t('Perbarui status')}</button
                >{/if}
        </header>
        {#if flash.success}<p class="application-panel" role="status">
                {t(flash.success)}
            </p>{/if}
        {#if flash.error}<p class="application-panel" role="alert">
                {t(flash.error)}
            </p>{/if}
        {#if selected}
            <section class="coming-soon" aria-labelledby="coming-soon-title">
                <span class="feature-icon"
                    ><selected.icon
                        size={32}
                        strokeWidth={1.5}
                        aria-hidden="true"
                    /></span
                >
                <p class="eyebrow">{t('SEGERA HADIR')}</p>
                <h2 id="coming-soon-title">
                    {selected.label}
                    {t('sedang disiapkan.')}
                </h2>
                <p>
                    {selected.description}
                    {t('Fitur ini belum tersedia untuk digunakan.')}
                </p>
                <Link href={dashboard.url()} class="text-link"
                    >{t('Kembali ke ringkasan')}<ArrowRight
                        size={16}
                        aria-hidden="true"
                    /></Link
                >
            </section>
        {:else if section === 'corrections' && application}
            <PartnerCorrectionForm {application} fields={correctionFields} />
        {:else if section === 'application'}
            <div class="application-page">
                <section
                    class="application-banner application-panel"
                    aria-labelledby="status-title"
                >
                    <div>
                        <p class="card-label">
                            {application
                                ? `${t('Pengajuan')} #${application.id}`
                                : t('MULAI KEMITRAAN')}
                        </p>
                        <h2 id="status-title">{statusLabel}</h2>
                        <p>{explanation}</p>
                    </div>
                    <span
                        class="application-seal"
                        class:approved={application?.status === 'active'}
                        class:rejected={application?.status === 'rejected'}
                    >
                        {#if application?.status === 'active'}<Check
                                size={28}
                                aria-hidden="true"
                            />
                        {:else if application?.status === 'rejected'}<CircleX
                                size={28}
                                aria-hidden="true"
                            />
                        {:else if application}<Clock3
                                size={28}
                                aria-hidden="true"
                            />
                        {:else}<FileText size={28} aria-hidden="true" />{/if}
                    </span>
                </section>
                {#if application?.status === 'changes_requested'}
                    <section
                        class="application-panel"
                        aria-labelledby="corrections-title"
                    >
                        <h2 id="corrections-title">
                            {t('Perbaiki bagian yang ditandai')}
                        </h2>
                        <ul class="requested-corrections">
                            {#each application.requested_changes ?? [] as change (change.field)}<li
                                >
                                    <strong
                                        >{t(
                                            correctionLabels[change.field] ??
                                                change.field,
                                        )}</strong
                                    >
                                    <p>{change.message}</p>
                                </li>{/each}
                        </ul>
                        <Link class="primary-action" href={corrections.url()}
                            >{t('Perbaiki pengajuan')}<ArrowRight
                                size={17}
                                aria-hidden="true"
                            /></Link
                        >
                    </section>
                {/if}
                <div class="application-columns">
                    <div class="application-content">
                        {#if application?.status === 'rejected'}
                            <section
                                class="application-panel review-feedback"
                                aria-labelledby="feedback-title"
                            >
                                <p class="card-label">
                                    {t('HASIL PEMERIKSAAN')}
                                </p>
                                <h2 id="feedback-title">
                                    {t('Alasan penolakan')}
                                </h2>
                                <p class="review-reason">
                                    {application.rejection_reason ||
                                        t(
                                            'Hubungi tim Siwride untuk rincian hasil pemeriksaan.',
                                        )}
                                </p>
                                <p>
                                    {t(
                                        'Pengajuan ulang belum tersedia. Hubungi tim kami untuk tindak lanjut.',
                                    )}
                                </p>
                                <Link href={contact.url()} class="next-link"
                                    >{t('Hubungi tim Siwride')}<ArrowRight
                                        size={16}
                                        aria-hidden="true"
                                    /></Link
                                >
                            </section>
                        {/if}
                        {#if application}
                            <section
                                class="application-panel submitted-profile"
                                aria-labelledby="submitted-title"
                            >
                                <div class="application-section-heading">
                                    <FileText size={22} aria-hidden="true" />
                                    <div>
                                        <h2 id="submitted-title">
                                            {t('Data yang diajukan')}
                                        </h2>
                                        <p>
                                            {t('Dikirim pada')}
                                            {date(
                                                application.submitted_at ??
                                                    application.created_at,
                                            )}
                                        </p>
                                    </div>
                                </div>
                                <h3>{t('Profil usaha')}</h3>
                                <dl>
                                    {#each [[t('Nama agen'), application.name], [t('Kota/kabupaten'), application.operating_city], [t('Alamat usaha'), application.business_address]] as [label, value] (label)}
                                        <div>
                                            <dt>{label}</dt>
                                            <dd>{value || '—'}</dd>
                                        </div>
                                    {/each}
                                </dl>
                                <h3>{t('Penanggung jawab')}</h3>
                                <dl>
                                    {#each [[t('Nama lengkap'), application.contact_name], [t('Email'), application.email], [t('WhatsApp'), application.phone]] as [label, value] (label)}
                                        <div>
                                            <dt>{label}</dt>
                                            <dd>{value || '—'}</dd>
                                        </div>
                                    {/each}
                                </dl>
                            </section>
                        {:else}
                            <section
                                class="application-panel preparation"
                                aria-labelledby="preparation-title"
                            >
                                <p class="card-label">
                                    {t('SEBELUM MENGAJUKAN')}
                                </p>
                                <h2 id="preparation-title">
                                    {t('Siapkan informasi dan dokumen usaha.')}
                                </h2>
                                <p>
                                    {t(
                                        'Lengkapi lima tahap formulir, lalu periksa kembali sebelum mengirim pengajuan.',
                                    )}
                                </p>
                                <ul>
                                    {#each [[t('Profil usaha'), t('Nama usaha, alamat, dan kota/kabupaten operasional.')], [t('Penanggung jawab'), t('Nama lengkap dan nomor WhatsApp yang dapat dihubungi.')], [t('Dokumen legalitas'), t('Nomor serta berkas NIB, KTP, dan NPWP. PDF, JPG, atau PNG, maksimal 5 MB per berkas.')]] as [title, description] (title)}
                                        <li>
                                            <FileText
                                                size={20}
                                                aria-hidden="true"
                                            />
                                            <div>
                                                <h3>{title}</h3>
                                                <p>{description}</p>
                                            </div>
                                        </li>
                                    {/each}
                                </ul>
                                <div class="application-start">
                                    <Link
                                        href={register.url()}
                                        class="primary-action"
                                        >{t('Lengkapi pengajuan')}<ArrowRight
                                            size={17}
                                            aria-hidden="true"
                                        /></Link
                                    >
                                    <p>
                                        {t(
                                            'Belum selesai? Simpan draft dan lanjutkan di perangkat yang sama.',
                                        )}
                                    </p>
                                </div>
                            </section>
                        {/if}
                    </div>
                    <aside
                        class="application-panel review-tracker"
                        aria-labelledby="tracker-title"
                    >
                        <h2 id="tracker-title">{t('Progres pengajuan')}</h2>
                        <ol class="review-timeline">
                            <li
                                class:complete={!!application}
                                class:current={!application}
                            >
                                <span
                                    >{#if application}<Check
                                            size={16}
                                            aria-hidden="true"
                                        />{:else}1{/if}</span
                                >
                                <div>
                                    <h3>
                                        {application
                                            ? t('Pengajuan dikirim')
                                            : t('Lengkapi pengajuan')}
                                    </h3>
                                    <p>
                                        {application
                                            ? date(
                                                  application.submitted_at ??
                                                      application.created_at,
                                              )
                                            : t(
                                                  'Isi data usaha dan unggah dokumen.',
                                              )}
                                    </p>
                                </div>
                            </li>
                            <li
                                class:complete={application?.status ===
                                    'active' ||
                                    application?.status === 'rejected'}
                                class:current={application?.status ===
                                    'pending'}
                            >
                                <span
                                    >{#if application && application.status !== 'pending'}<Check
                                            size={16}
                                            aria-hidden="true"
                                        />{:else}2{/if}</span
                                >
                                <div>
                                    <h3>{t('Pemeriksaan admin')}</h3>
                                    <p>
                                        {application?.status === 'pending'
                                            ? t(
                                                  'Tim Siwride sedang memeriksa pengajuan Anda.',
                                              )
                                            : application
                                              ? t('Pemeriksaan selesai')
                                              : t('Setelah pengajuan dikirim')}
                                    </p>
                                </div>
                            </li>
                            <li
                                class:complete={application?.status ===
                                    'active'}
                                class:failed={application?.status ===
                                    'rejected'}
                            >
                                <span
                                    >{#if application?.status === 'active'}<Check
                                            size={16}
                                            aria-hidden="true"
                                        />{:else if application?.status === 'rejected'}<CircleX
                                            size={16}
                                            aria-hidden="true"
                                        />{:else}3{/if}</span
                                >
                                <div>
                                    <h3>
                                        {application?.status === 'active'
                                            ? t('Agen disetujui')
                                            : application?.status === 'rejected'
                                              ? t('Pengajuan ditolak')
                                              : application?.status ===
                                                  'changes_requested'
                                                ? t('Perubahan diminta')
                                                : t('Hasil pemeriksaan')}
                                    </h3>
                                    <p>
                                        {application?.approved_at
                                            ? date(application.approved_at)
                                            : application?.status === 'rejected'
                                              ? t(
                                                    'Baca catatan pemeriksaan dan hubungi tim kami.',
                                                )
                                              : t(
                                                    'Hasil akan tampil di portal dan dikirim melalui WhatsApp.',
                                                )}
                                    </p>
                                </div>
                            </li>
                        </ol>
                        {#if application?.status === 'pending'}
                            <div class="tracker-note">
                                <LockKeyhole size={18} aria-hidden="true" />
                                <p>
                                    {t(
                                        'Tidak perlu mengirim ulang. Satu akun hanya memiliki satu pengajuan agen.',
                                    )}
                                </p>
                            </div>
                        {:else if application?.status === 'active'}
                            <Link href={dashboard.url()} class="next-link"
                                >{t('Kembali ke ringkasan')}<ArrowRight
                                    size={16}
                                    aria-hidden="true"
                                /></Link
                            >
                        {/if}
                    </aside>
                </div>
            </div>
            {#if reviewHistory.length}<section
                    class="application-panel portal-review-history"
                >
                    <h2>{t('Riwayat pengajuan')}</h2>
                    <ol>
                        {#each reviewHistory as review (review.id)}<li>
                                <strong
                                    >{t(
                                        (
                                            {
                                                submitted: 'Pengajuan dikirim',
                                                resubmitted:
                                                    'Perbaikan dikirim',
                                                approve: 'Disetujui',
                                                reject: 'Ditolak',
                                                request_changes:
                                                    'Perubahan diminta',
                                                reopened:
                                                    'Pengajuan dibuka kembali',
                                            } as Record<string, string>
                                        )[review.action] ?? review.action,
                                    )}</strong
                                >
                                <p>
                                    {t('Versi')}
                                    {review.application_version} · {date(
                                        review.created_at,
                                    )}
                                </p>
                                {#if review.reason}<p>{review.reason}</p>{/if}
                            </li>{/each}
                    </ol>
                </section>{/if}
        {:else}
            <div class="overview-grid">
                <section
                    class="status-card"
                    class:approved={application?.status === 'active'}
                    class:rejected={application?.status === 'rejected'}
                    aria-labelledby="status-title"
                >
                    <div class="status-heading">
                        <p class="card-label">{t('STATUS PENGAJUAN')}</p>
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
                                ? `${t('Pengajuan')} #${application.id} · ${application.operating_city}`
                                : t('Akun pemilik agen')}</small
                        >
                    </div>
                </section>
                <section class="next-step" aria-labelledby="next-title">
                    <p class="card-label">{t('LANGKAH BERIKUTNYA')}</p>
                    <h2 id="next-title">
                        {!application
                            ? t('Lengkapi data usaha Anda.')
                            : application.status === 'changes_requested'
                              ? t('Perbaiki bagian yang ditandai')
                              : application.status === 'pending'
                                ? t('Tunggu hasil pemeriksaan.')
                                : application.status === 'rejected'
                                  ? t('Hubungi tim Siwride.')
                                  : t('Akun siap. Fitur segera hadir.')}
                    </h2>
                    {#if !application}
                        <p>
                            {t(
                                'Siapkan NIB, KTP penanggung jawab, dan NPWP. Anda dapat menyimpan draft selama mengisi formulir.',
                            )}
                        </p>
                        <Link href={register.url()} class="primary-action"
                            >{t('Lengkapi pengajuan')}<ArrowRight
                                size={17}
                                aria-hidden="true"
                            /></Link
                        >
                    {:else if application.status === 'changes_requested'}
                        <p>
                            {t(
                                'Admin meminta perbaikan. Perbarui hanya bagian yang ditandai lalu kirim ulang pengajuan.',
                            )}
                        </p>
                        <Link href={applicationRoute.url()} class="next-link"
                            >{t('Lihat perbaikan yang diminta')}<ArrowRight
                                size={16}
                                aria-hidden="true"
                            /></Link
                        >
                    {:else if application.status === 'pending'}
                        <p>
                            {t(
                                'Tidak perlu mengirim ulang. Hasil pemeriksaan akan tampil di portal ini dan diberitahukan melalui WhatsApp.',
                            )}
                        </p>
                        <div class="access-note">
                            <LockKeyhole size={16} aria-hidden="true" /><span
                                >{t(
                                    'Menu agen terkunci sampai pengajuan disetujui.',
                                )}</span
                            >
                        </div>
                    {:else if application.status === 'rejected'}
                        <div class="rejection-reason">
                            <h3>{t('Alasan penolakan')}</h3>
                            <p>
                                {application.rejection_reason ||
                                    t(
                                        'Hubungi tim Siwride untuk rincian hasil pemeriksaan.',
                                    )}
                            </p>
                        </div>
                        <p>
                            {t(
                                'Pengajuan ulang belum tersedia. Hubungi tim kami untuk tindak lanjut.',
                            )}
                        </p>
                        <Link href={contact.url()} class="next-link"
                            >{t('Hubungi tim Siwride')}<ArrowRight
                                size={16}
                                aria-hidden="true"
                            /></Link
                        >
                    {:else}
                        <p>
                            {t(
                                'Menu agen sudah terbuka. Pesanan, layanan, tim, dan laporan masih dalam pengembangan dan belum dapat digunakan.',
                            )}
                        </p>
                        <Link
                            href={featureRoute.url('orders')}
                            class="next-link"
                            >{t('Lihat ruang kerja agen')}<ArrowRight
                                size={16}
                                aria-hidden="true"
                            /></Link
                        >
                    {/if}
                </section>
            </div>
            <section class="progress-section" aria-labelledby="progress-title">
                <h2 id="progress-title">{t('Progres kemitraan')}</h2>
                <ol
                    class="application-progress"
                    aria-label={t('Progres pengajuan')}
                >
                    <li class="done">
                        <span><Check size={14} aria-hidden="true" /></span>
                        <div>
                            {t('Akun dibuat')}<small
                                >{t('Siap digunakan')}</small
                            >
                        </div>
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
                                ? t('Pengajuan dikirim')
                                : t('Lengkapi pengajuan')}<small
                                >{application
                                    ? date(
                                          application.submitted_at ??
                                              application.created_at,
                                      )
                                    : t('Langkah Anda berikutnya')}</small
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
                                ? t('Pengajuan ditolak')
                                : application?.status === 'active'
                                  ? t('Agen disetujui')
                                  : t('Pemeriksaan admin')}<small
                                >{application?.approved_at
                                    ? date(application.approved_at)
                                    : application?.status === 'rejected'
                                      ? t('Perlu tindak lanjut')
                                      : application
                                        ? t('Sedang berlangsung')
                                        : t('Setelah pengajuan dikirim')}</small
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
                                >{t('Data pengajuan')} #{application.id}</small
                            ></span
                        ><span class="details-toggle"
                            >{t('Lihat rincian')}<ArrowRight
                                size={16}
                                aria-hidden="true"
                            /></span
                        ></summary
                    >
                    <dl>
                        {#each [[t('Nama agen'), application.name], [t('Penanggung jawab'), application.contact_name], [t('Email'), application.email], [t('WhatsApp'), application.phone], [t('Kota/kabupaten'), application.operating_city], [t('Alamat usaha'), application.business_address]] as [label, value] (label)}<div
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
                        <h2 id="upcoming-title">
                            {t('Disiapkan untuk agen Anda')}
                        </h2>
                        <span>{t('Segera hadir')}</span>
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
                                        />{/if}{t('Segera hadir')}</span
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
        padding: 16px 12px 0;
        flex-shrink: 0;
        overflow-wrap: anywhere;
    }
    .sidebar-language {
        grid-column: 1 / -1;
        margin-bottom: 16px;
    }
    .sidebar-language :global(.language-switcher) {
        margin-top: 0;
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
    .requested-corrections,
    .portal-review-history ol {
        padding-left: 20px;
        margin: 20px 0;
    }
    .requested-corrections li,
    .portal-review-history li {
        padding: 12px 0;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .portal-review-history {
        margin-top: 24px;
    }
    .application-page {
        display: grid;
        gap: 24px;
    }
    .application-panel {
        background: #fff;
        border: 1px solid #dfe5e9;
        border-radius: 12px;
        padding: 32px;
        box-shadow:
            0 3px 8px #1d35470a,
            0 12px 28px #1d35470d;
        min-width: 0;
    }
    .application-panel h2 {
        font: 500 24px/1.4 var(--travhub-heading-font);
        color: #252a30;
        margin: 0 0 12px;
    }
    .application-panel p {
        font-size: 16px;
        line-height: 1.7;
        color: #52616b;
        margin: 0;
    }
    .application-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 24px;
        border-left: 4px solid #315e64;
    }
    .application-banner .card-label {
        font-size: 12px;
        margin-bottom: 12px;
    }
    .application-banner h2 {
        font-size: 30px;
    }
    .application-seal {
        display: grid;
        place-items: center;
        width: 64px;
        height: 64px;
        flex-shrink: 0;
        background: #edf1f5;
        border-radius: 50%;
        color: #315e64;
    }
    .application-seal.approved {
        color: #21613f;
    }
    .application-seal.rejected {
        color: #a52b32;
    }
    .application-columns {
        display: grid;
        grid-template-columns: minmax(0, 1.65fr) minmax(300px, 1fr);
        gap: 24px;
        align-items: start;
    }
    .application-content {
        display: grid;
        gap: 24px;
        min-width: 0;
    }
    .application-section-heading {
        display: flex;
        align-items: center;
        gap: 16px;
        padding-bottom: 24px;
        border-bottom: 1px solid #e4e9ed;
        color: #315e64;
    }
    .application-section-heading h2 {
        margin-bottom: 4px;
    }
    .application-section-heading p {
        font-size: 14px;
    }
    .submitted-profile h3 {
        font-size: 18px;
        color: #252a30;
        margin: 28px 0 16px;
    }
    .submitted-profile dl {
        margin: 0;
        padding: 0;
        border: 0;
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 16px;
    }
    .submitted-profile dl > div {
        display: grid;
        grid-template-columns: 160px minmax(0, 1fr);
        gap: 24px;
    }
    .submitted-profile dt {
        font-size: 15px;
        color: #52616b;
        font-weight: 400;
    }
    .submitted-profile dd {
        font-size: 16px;
        line-height: 1.6;
        margin: 0;
        color: #252a30;
        overflow-wrap: anywhere;
    }
    .preparation ul {
        list-style: none;
        padding: 0;
        margin: 28px 0;
    }
    .preparation li {
        display: flex;
        gap: 16px;
        padding: 20px 0;
        border-top: 1px solid #e4e9ed;
    }
    .preparation li > :global(svg) {
        flex-shrink: 0;
        margin-top: 3px;
        color: #315e64;
    }
    .preparation h3,
    .review-timeline h3 {
        font-size: 17px;
        line-height: 1.5;
        color: #252a30;
        margin: 0 0 6px;
    }
    .application-start {
        border-top: 1px solid #e4e9ed;
        padding-top: 24px;
    }
    .application-start p {
        margin-top: 16px;
        font-size: 14px;
    }
    .review-timeline {
        list-style: none;
        padding: 0;
        margin: 28px 0 0;
    }
    .review-timeline li {
        display: flex;
        gap: 16px;
        position: relative;
        padding-bottom: 32px;
    }
    .review-timeline li:last-child {
        padding-bottom: 0;
    }
    .review-timeline li:not(:last-child)::before {
        content: '';
        position: absolute;
        left: 17px;
        top: 36px;
        bottom: 0;
        width: 1px;
        background: #d8e0e5;
    }
    .review-timeline li > span {
        width: 36px;
        height: 36px;
        display: grid;
        place-items: center;
        flex-shrink: 0;
        border: 1px solid #cdd6dd;
        border-radius: 50%;
        background: #fff;
        color: #52616b;
        font-size: 14px;
    }
    .review-timeline .current > span {
        border-color: #315e64;
        box-shadow: 0 0 0 4px #315e6412;
        color: #315e64;
    }
    .review-timeline .complete > span {
        background: #315e64;
        border-color: #315e64;
        color: #fff;
    }
    .review-timeline .failed > span {
        border-color: #a52b32;
        color: #a52b32;
    }
    .review-timeline p {
        font-size: 14px;
    }
    .tracker-note {
        display: flex;
        gap: 12px;
        border-top: 1px solid #e4e9ed;
        padding-top: 24px;
        margin-top: 24px;
    }
    .tracker-note > :global(svg) {
        flex-shrink: 0;
        margin-top: 3px;
        color: #52616b;
    }
    .tracker-note p {
        font-size: 14px;
    }
    .review-feedback .review-reason {
        color: #252a30;
        border-left: 3px solid #a52b32;
        padding-left: 16px;
        margin: 20px 0;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .review-tracker > :global(.next-link) {
        margin-top: 24px;
    }
    @media (max-width: 1100px) {
        .application-columns {
            grid-template-columns: minmax(0, 1fr);
        }
    }
    @media (max-width: 600px) {
        .application-panel {
            padding: 24px 20px;
        }
        .application-banner {
            align-items: start;
            gap: 12px;
        }
        .application-banner h2 {
            font-size: 24px;
        }
        .application-seal {
            width: 44px;
            height: 44px;
        }
        .submitted-profile dl > div {
            grid-template-columns: minmax(0, 1fr);
            gap: 4px;
        }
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
    @media (min-width: 761px) {
        .sidebar {
            position: sticky;
            top: 0;
            height: 100svh;
            align-self: start;
            padding-top: 24px;
            padding-bottom: 24px;
        }
        .sidebar :global(.brand) {
            margin-bottom: 24px;
            flex-shrink: 0;
        }
        nav {
            min-height: 0;
            overflow-y: auto;
            align-content: start;
            gap: 4px;
        }
        .sidebar :global(.nav-link) {
            padding: 10px;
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
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 12px;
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
