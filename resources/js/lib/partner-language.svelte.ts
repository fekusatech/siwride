export const partnerLanguage = $state<{ value: 'en' | 'id' }>({ value: 'en' });

const translations: Record<string, string> = {
    Diperbarui: 'Updated',
    'Perbaikan belum dikirim. Tinggalkan halaman ini? Isian akan hilang dan dokumen perlu dipilih ulang.':
        'Your corrections have not been submitted. Leave this page? Your edits will be lost and replacement documents must be selected again.',
    'Perbaikan baru tersimpan setelah dikirim. Jika meninggalkan halaman, dokumen pengganti perlu dipilih ulang.':
        'Corrections are saved after submission. If you leave this page, replacement documents must be selected again.',

    'Pengajuan telah berubah. Muat ulang untuk melihat versi terbaru.':
        'This application has changed. Reload to review its latest version.',
    'Pengajuan sudah berubah. Muat ulang sebelum membuat keputusan.':
        'This application has already changed. Reload before making a decision.',
    'Hanya kolom yang diminta yang dapat diperbaiki.':
        'Only requested fields can be corrected.',
    'Kolom ini tidak diminta untuk diperbaiki.':
        'This field was not requested for correction.',
    'Dokumen gagal disimpan. Silakan coba lagi.':
        'Unable to save the document. Please try again.',
    'Perbaikan Anda telah dikirim untuk diperiksa.':
        'Your corrections have been submitted for review.',
    'Nomor NIB': 'NIB number',
    'Nomor NPWP': 'NPWP number',
    'Kota/kabupaten operasional': 'Operating city / regency',
    'Alamat usaha': 'Business address',

    'Dokumen identitas penanggung jawab': 'Responsible person ID document',
    'Nomor identitas penanggung jawab': 'Responsible person ID number',
    Deskripsi: 'Description',
    'Nama usaha': 'Business name',
    'Ringkasan usaha': 'Business summary',
    'Kembali ke pengajuan': 'Back to application',
    'Periksa perbaikan': 'Review corrections',
    'Kirim ulang pengajuan': 'Resubmit application',
    'Ubah perbaikan': 'Edit corrections',
    'Dokumen belum tersedia. Unggah pengganti.':
        'Document unavailable. Upload a replacement.',
    'Dokumen sebelumnya tetap tersimpan sampai perbaikan dikirim.':
        'The previous document is kept until your corrections are submitted.',
    'Gunakan PDF, JPG, atau PNG maksimal 5 MB.':
        'Use PDF, JPG, or PNG files up to 5 MB.',
    'Masukkan nomor WhatsApp yang valid.': 'Enter a valid WhatsApp number.',
    'NPWP harus 15 atau 16 digit.': 'NPWP must contain 15 or 16 digits.',
    'Nomor identitas belum lengkap.':
        'Enter the complete identification number.',
    'Karakter terlalu panjang.': 'The value exceeds the maximum length.',
    'Pilih dokumen pengganti.': 'Select a replacement document.',
    'Perlu diperbaiki': 'Correction required',
    'Data lainnya tetap tersimpan. Akun, email, dan dokumen yang tidak diminta tidak berubah.':
        'Your other details are saved. Your account, email, and documents not requested for correction remain unchanged.',
    'Periksa perbaikan Anda': 'Review your corrections',
    'PERBAIKAN PENGAJUAN': 'APPLICATION CORRECTIONS',
    Versi: 'Version',
    'Pengajuan dibuka kembali': 'Application reopened',
    'Perbaikan dikirim': 'Corrections submitted',
    'Riwayat pengajuan': 'Application history',
    'Lihat perbaikan yang diminta': 'View requested corrections',
    'Perbaiki pengajuan': 'Make corrections',
    'Perbaiki bagian yang ditandai': 'Correct the marked details',
    'Admin meminta perbaikan. Perbarui hanya bagian yang ditandai lalu kirim ulang pengajuan.':
        'The admin has requested corrections. Update only the marked fields, then resubmit your application.',
    'Perubahan diminta': 'Changes requested',
    'Tidak perlu mengirim ulang. Satu akun hanya memiliki satu pengajuan agen.':
        'No need to submit again. Each account has one agency application.',
    'Hasil akan tampil di portal dan dikirim melalui WhatsApp.':
        'Your result will appear in the portal and be sent via WhatsApp.',
    'Baca catatan pemeriksaan dan hubungi tim kami.':
        'Read the review feedback and contact our team.',
    'Pemeriksaan selesai': 'Review completed',
    'Tim Siwride sedang memeriksa pengajuan Anda.':
        'The Siwride team is reviewing your application.',
    'Isi data usaha dan unggah dokumen.':
        'Enter your business details and upload your documents.',
    'HASIL PEMERIKSAAN': 'REVIEW RESULT',
    'Belum selesai? Simpan draft dan lanjutkan di perangkat yang sama.':
        'Need a break? Save a draft and continue on the same device.',
    'Nomor serta berkas NIB, KTP, dan NPWP. PDF, JPG, atau PNG, maksimal 5 MB per berkas.':
        'NIB, KTP, and NPWP numbers and files. PDF, JPG, or PNG, up to 5 MB per file.',
    'Dokumen legalitas': 'Business documents',
    'Nama lengkap dan nomor WhatsApp yang dapat dihubungi.':
        'Full name and a reachable WhatsApp number.',
    'Nama usaha, alamat, dan kota/kabupaten operasional.':
        'Your business name, address, and operating city or regency.',
    'Lengkapi lima tahap formulir, lalu periksa kembali sebelum mengirim pengajuan.':
        'Complete five steps, then review your application before submitting.',
    'Siapkan informasi dan dokumen usaha.': 'Get your business details ready.',
    'SEBELUM MENGAJUKAN': 'BEFORE YOU APPLY',
    'Nama lengkap': 'Full name',
    'Dikirim pada': 'Submitted on',
    'Data yang diajukan': 'Submitted information',
    'MULAI KEMITRAAN': 'START YOUR PARTNERSHIP',
    LANGKAH: 'STEP',
    'sedang disiapkan.': 'coming soon.',
    'Data pengajuan': 'Application details',

    'Buat akun agen': 'Create an agent account',
    'Masuk ke portal agen': 'Sign in to the agent portal',
    'Lupa kata sandi?': 'Forgot password?',
    'Buat kata sandi baru': 'Set a new password',
    'Lanjutkan pengajuan atau lihat hasil pemeriksaan agen Anda.':
        'Continue your application or check its review status.',
    'Masukkan email akun Anda untuk menerima tautan pemulihan.':
        'Enter your account email to receive a password reset link.',
    'Gunakan kata sandi baru untuk mengamankan akun Anda.':
        'Choose a new password to secure your account.',
    'Nama pemilik akun': 'Account owner name',
    Email: 'Email',
    'Kata sandi baru': 'New password',
    'Kata sandi': 'Password',
    'Ulangi kata sandi': 'Confirm password',
    'Kolom ini wajib diisi.': 'This field is required.',
    'Masukkan email lengkap, misalnya nama@usaha.com.':
        'Enter a complete email address, for example name@company.com.',
    'Karakter ini tidak didukung.': 'This character is not supported.',
    'Konfirmasi kata sandi tidak sama.': 'Passwords do not match.',
    'huruf besar dan kecil': 'uppercase and lowercase letters',
    huruf: 'letters',
    angka: 'numbers',
    simbol: 'symbols',
    Sembunyikan: 'Hide',
    Tampilkan: 'Show',
    'PORTAL AGEN SIWRIDE': 'SIWRIDE AGENT PORTAL',
    'Kemitraan Agen Travel': 'Travel Agency Partnership',
    'Ajukan agen travel dan pantau pemeriksaannya dalam satu tempat.':
        'Apply as a travel agency and track your application in one place.',
    'Buat akun pemilik': 'Create an owner account',
    'Lengkapi pengajuan agen': 'Complete your agency application',
    'Pantau hasil pemeriksaan': 'Track your review status',
    'Informasi kemitraan': 'Partnership information',
    'Buat akun': 'Create account',
    Masuk: 'Sign in',
    'Kirim tautan pemulihan': 'Send reset link',
    'Simpan kata sandi': 'Save password',
    'Memproses…': 'Processing…',
    'Sudah punya akun?': 'Already have an account?',
    'Masuk ke portal': 'Sign in to the portal',
    'Belum punya akun?': 'New to Siwride?',
    'Kembali ke halaman masuk': 'Back to sign in',
    Pesanan: 'Orders',
    'Layanan agen': 'Agency services',
    Tim: 'Team',
    Laporan: 'Reports',
    'Pengelolaan pesanan perjalanan untuk agen Anda.':
        'Manage travel bookings for your agency.',
    'Pengelolaan layanan perjalanan yang Anda tawarkan.':
        'Manage the travel services you offer.',
    'Pengelolaan anggota tim agen Anda.': 'Manage your agency team members.',
    'Ringkasan aktivitas dan kinerja usaha Anda.':
        'Review your agency activity and performance.',
    'Belum diajukan': 'Not submitted',
    'Menunggu pemeriksaan': 'Under review',
    Disetujui: 'Approved',
    Ditolak: 'Rejected',
    'Akun sudah siap. Lengkapi pengajuan agar usaha Anda dapat diperiksa tim Siwride.':
        'Your account is ready. Complete your application so the Siwride team can review your agency.',
    'Pengajuan berhasil dikirim. Tim Siwride sedang memeriksa data dan dokumen usaha Anda.':
        'Application submitted. The Siwride team is reviewing your business details and documents.',
    'Agen Anda resmi disetujui sebagai mitra Siwride.':
        'Your agency has been approved as a Siwride partner.',
    'Pengajuan belum disetujui. Baca alasan penolakan dan langkah tindak lanjutnya.':
        'Your application was not approved. Read the review feedback and next steps.',
    'Portal Agen': 'Agent Portal',
    'Pengajuan Agen': 'Agency Application',
    'Portal agen travel': 'Travel agent portal',
    'Menu portal agen': 'Agent portal navigation',
    Ringkasan: 'Overview',
    Pengajuan: 'Application',
    'Daftarkan agen Anda': 'Register your agency',
    'KELOLA AGEN': 'MANAGE AGENCY',
    'Segera hadir': 'Coming soon',
    'Tersedia setelah pengajuan disetujui':
        'Available once your application is approved',
    Keluar: 'Sign out',
    'PORTAL AGEN TRAVEL': 'TRAVEL AGENT PORTAL',
    'Pengajuan agen': 'Agency application',
    'Ringkasan kemitraan': 'Partnership overview',
    'Memuat…': 'Loading…',
    'Perbarui status': 'Refresh status',
    'SEGERA HADIR': 'COMING SOON',
    'Fitur ini belum tersedia untuk digunakan.':
        'This feature is not available yet.',
    'Kembali ke ringkasan': 'Back to overview',
    'STATUS PENGAJUAN': 'APPLICATION STATUS',
    'Akun pemilik agen': 'Agency owner account',
    'LANGKAH BERIKUTNYA': 'NEXT STEP',
    'Lengkapi data usaha Anda.': 'Complete your business details.',
    'Tunggu hasil pemeriksaan.': 'Wait for your review result.',
    'Hubungi tim Siwride.': 'Contact the Siwride team.',
    'Akun siap. Fitur segera hadir.': 'Account ready. Features coming soon.',
    'Siapkan NIB, KTP penanggung jawab, dan NPWP. Anda dapat menyimpan draft selama mengisi formulir.':
        'Prepare your business registration (NIB), responsible person’s ID (KTP), and tax registration (NPWP). You can save a draft as you fill in the form.',
    'Lengkapi pengajuan': 'Complete application',
    'Tidak perlu mengirim ulang. Hasil pemeriksaan akan tampil di portal ini dan diberitahukan melalui WhatsApp.':
        'No need to submit again. Your review result will appear here and be sent via WhatsApp.',
    'Menu agen terkunci sampai pengajuan disetujui.':
        'Agency menus are locked until your application is approved.',
    'Alasan penolakan': 'Reason for rejection',
    'Hubungi tim Siwride untuk rincian hasil pemeriksaan.':
        'Contact the Siwride team for details about the review.',
    'Pengajuan ulang belum tersedia. Hubungi tim kami untuk tindak lanjut.':
        'Resubmission is not available yet. Contact our team for the next steps.',
    'Hubungi tim Siwride': 'Contact Siwride',
    'Menu agen sudah terbuka. Pesanan, layanan, tim, dan laporan masih dalam pengembangan dan belum dapat digunakan.':
        'Agency menus are unlocked. Orders, services, team, and reports are still in development and cannot be used yet.',
    'Lihat ruang kerja agen': 'Explore agency workspace',
    'Progres kemitraan': 'Partnership progress',
    'Progres pengajuan': 'Application progress',
    'Akun dibuat': 'Account created',
    'Siap digunakan': 'Ready to use',
    'Pengajuan dikirim': 'Application submitted',
    'Langkah Anda berikutnya': 'Your next step',
    'Pengajuan ditolak': 'Application rejected',
    'Agen disetujui': 'Agency approved',
    'Pemeriksaan admin': 'Admin review',
    'Perlu tindak lanjut': 'Follow-up needed',
    'Sedang berlangsung': 'In progress',
    'Setelah pengajuan dikirim': 'After you submit',
    'Lihat rincian': 'View details',
    'Nama agen': 'Agency name',
    'Penanggung jawab': 'Responsible person',
    WhatsApp: 'WhatsApp',
    'Kota/kabupaten': 'City / regency',
    'Disiapkan untuk agen Anda': 'Coming to your agency workspace',
    'Profil usaha': 'Business profile',
    'Nama dan area layanan': 'Name and service area',
    'Kenalkan agen travel dan layanan yang Anda tawarkan.':
        'Introduce your travel agency and the services you offer.',
    'Kontak usaha': 'Business contacts',
    'Lengkapi kontak penanggung jawab agen. Email menggunakan akun Anda.':
        'Add the responsible person’s contact details. Your account email is used for this application.',
    'Legalitas usaha': 'Business registration',
    'NIB, NIK, dan NPWP': 'NIB, NIK, and NPWP',
    'Masukkan nomor identitas sesuai dokumen usaha Anda.':
        'Enter identification numbers exactly as shown on your business documents.',
    Dokumen: 'Documents',
    'Unggah berkas pendukung': 'Upload supporting files',
    'Unggah NIB, KTP penanggung jawab, dan NPWP untuk pemeriksaan.':
        'Upload your NIB, responsible person’s ID (KTP), and NPWP for review.',
    'Periksa pengajuan': 'Review application',
    'Pastikan semua sudah sesuai': 'Check everything is correct',
    'Periksa kembali data sebelum dikirim ke tim Siwride.':
        'Check your details before submitting to the Siwride team.',
    'Nama agen travel': 'Travel agency name',
    'Nama penanggung jawab': 'Responsible person’s name',
    'Email aktif': 'Account email',
    'Nomor WhatsApp': 'WhatsApp number',
    '13 digit': '13 digits',
    'NIK penanggung jawab': 'Responsible person’s NIK',
    '16 digit': '16 digits',
    '15 atau 16 digit, tanpa tanda baca':
        '15 or 16 digits, without punctuation',
    'Dokumen NIB': 'NIB document',
    'KTP penanggung jawab': 'Responsible person’s ID (KTP)',
    'Dokumen NPWP': 'NPWP document',
    'Draft dipulihkan. Lengkapi isian yang tersisa.':
        'Draft restored. Complete the remaining fields.',
    'Draft tidak dapat dipulihkan di browser ini.':
        'Your draft could not be restored in this browser.',
    'Draft tersimpan (7 hari).': 'Draft saved (7 days).',
    'Draft gagal disimpan. Tetap buka halaman ini agar isian tidak hilang.':
        'Draft could not be saved. Keep this page open to avoid losing your details.',
    'Draft tersimpan dihapus. Isian saat ini tetap ada.':
        'Saved draft deleted. Your current entries are kept.',
    'Draft tidak dapat dihapus di browser ini.':
        'The draft could not be deleted in this browser.',
    'Ada perubahan belum disimpan.': 'You have unsaved changes.',
    'Pilih dokumen yang akan diunggah.': 'Choose a document to upload.',
    'Gunakan berkas PDF, JPG, atau PNG.': 'Use a PDF, JPG, or PNG file.',
    'Berkas tidak boleh kosong.': 'The file must not be empty.',
    'Ukuran berkas maksimum 5 MB.': 'Maximum file size is 5 MB.',
    'Masukkan nomor WhatsApp valid, misalnya 081234567890 atau +6281234567890.':
        'Enter a valid WhatsApp number, for example 081234567890 or +6281234567890.',
    'Nomor NIB harus tepat 13 digit.': 'NIB must contain exactly 13 digits.',
    'NIK harus tepat 16 digit.': 'NIK must contain exactly 16 digits.',
    'Nomor NPWP harus 15 atau 16 digit.': 'NPWP must contain 15 or 16 digits.',
    'Pendaftaran Agen Travel': 'Travel Agency Application',
    'Program kemitraan': 'Partnership program',
    'Tahap pendaftaran': 'Application steps',
    'Simpan draft': 'Save draft',
    'Hapus draft tersimpan': 'Delete saved draft',
    'Disimpan di perangkat ini, tanpa sandi, nomor identitas, dan berkas.':
        'Saved on this device. Passwords, identity numbers, and files are excluded.',
    'PENDAFTARAN AGEN TRAVEL': 'TRAVEL AGENCY APPLICATION',
    'Tentang layanan Anda': 'About your services',
    opsional: 'optional',
    'Ceritakan layanan yang ditawarkan agen Anda.':
        'Describe the services your agency offers.',
    'Penanggung jawab dan akun': 'Responsible person and account',
    'Dokumen pendukung': 'Supporting documents',
    'PDF, JPG, atau PNG. Maksimum 5 MB per berkas.':
        'PDF, JPG, or PNG. Maximum 5 MB per file.',
    'Berkas dipilih': 'File selected',
    'Belum ada berkas dipilih': 'No file selected',
    Ubah: 'Edit',
    'Deskripsi layanan': 'Service description',
    'Dokumen terunggah': 'Uploaded documents',
    dokumen: 'documents',
    'Belum diunggah': 'Not uploaded',
    'Lihat dokumen': 'Preview document',
    'Pengajuan dikirim untuk pemeriksaan admin.':
        'Your application will be submitted for admin review.',
    'Progres unggahan': 'Upload progress',
    '* Wajib diisi': '* Required',
    Kembali: 'Back',
    'Mengirim…': 'Submitting…',
    'Kirim pengajuan': 'Submit application',
    Lanjutkan: 'Continue',
    'Tutup preview dokumen': 'Close document preview',
    'Email sudah terdaftar. Silakan masuk atau gunakan lupa kata sandi.':
        'This email is already registered. Sign in or reset your password.',
    'Email sudah terdaftar. Silakan masuk.':
        'This email is already registered. Please sign in.',
    'Email atau kata sandi tidak sesuai.':
        'The email or password is incorrect.',
    'Tautan pemulihan belum dapat dikirim. Silakan coba lagi nanti.':
        'The reset link could not be sent. Please try again later.',
    'Jika email terdaftar, tautan pemulihan kata sandi akan dikirim.':
        'If this email is registered, a password reset link will be sent.',
    'Tautan pemulihan tidak valid atau sudah kedaluwarsa.':
        'The reset link is invalid or has expired.',
    'Kata sandi diperbarui. Silakan masuk.':
        'Password updated. Please sign in.',
    'Nomor WhatsApp sudah terdaftar.':
        'This WhatsApp number is already registered.',
};
const indonesian = Object.fromEntries(
    Object.entries(translations).map(([id, en]) => [en, id]),
);

export function t(text: string | undefined): string {
    if (!text) {
        return '';
    }

    const translated =
        partnerLanguage.value === 'en' ? translations[text] : indonesian[text];

    if (translated) {
        return translated;
    }

    // Keep existing validation feedback readable when switching languages.
    if (
        /^(At least \d+ characters|Minimal \d+ karakter)/.test(text) &&
        text.endsWith('.')
    ) {
        return (
            text
                .slice(0, -1)
                .split(', ')
                .map((part) => t(part))
                .join(', ') + '.'
        );
    }

    const patterns: [RegExp, string, string][] = [
        [
            /^At least (\d+) characters$/,
            'At least $1 characters',
            'Minimal $1 karakter',
        ],
        [/^Document (\d+) of 3$/, 'Document $1 of 3', 'Dokumen $1 dari 3'],

        [
            /^Maksimal (\d+) karakter\.$/,
            'Maximum $1 characters.',
            'Maksimal $1 karakter.',
        ],
        [
            /^Maximum (\d+) characters\.$/,
            'Maximum $1 characters.',
            'Maksimal $1 karakter.',
        ],
        [
            /^Kata sandi maksimal (\d+) byte\.$/,
            'Password must not exceed $1 bytes.',
            'Kata sandi maksimal $1 byte.',
        ],
        [
            /^Password must not exceed (\d+) bytes\.$/,
            'Password must not exceed $1 bytes.',
            'Kata sandi maksimal $1 byte.',
        ],
        [
            /^Minimal (\d+) karakter$/,
            'At least $1 characters',
            'Minimal $1 karakter',
        ],
        [/^Dokumen (\d+) dari 3$/, 'Document $1 of 3', 'Dokumen $1 dari 3'],
    ];

    for (const [pattern, en, id] of patterns) {
        if (pattern.test(text)) {
            return text.replace(
                pattern,
                partnerLanguage.value === 'en' ? en : id,
            );
        }
    }

    if (partnerLanguage.value === 'id') {
        const rules: [RegExp, string][] = [
            [/^The (.+?)(?: field)? is required\.$/, 'Kolom $1 wajib diisi.'],
            [/^The (.+?) has already been taken\.$/, '$1 sudah terdaftar.'],
            [
                /^The (.+?) field must be a valid email address\.$/,
                'Kolom $1 harus berupa alamat email yang valid.',
            ],
            [
                /^The (.+?) field confirmation does not match\.$/,
                'Konfirmasi $1 tidak sama.',
            ],
            [
                /^The (.+?) field must be at least (\d+) characters\.$/,
                '$1 minimal $2 karakter.',
            ],
            [
                /^The (.+?) field must not be greater than (\d+) characters\.$/,
                '$1 maksimal $2 karakter.',
            ],
            [
                /^The (.+?) field must be (\d+) digits\.$/,
                '$1 harus terdiri dari $2 digit.',
            ],
            [/^The (.+?) field format is invalid\.$/, 'Format $1 tidak valid.'],
            [
                /^The (.+?) field must be a file of type: (.+)\.$/,
                '$1 harus berupa berkas dengan format: $2.',
            ],
            [
                /^The (.+?) field must not be greater than (\d+) kilobytes\.$/,
                'Ukuran $1 maksimal $2 kilobyte.',
            ],
            [/^The (.+?) failed to upload\.$/, '$1 gagal diunggah.'],
        ];

        for (const [pattern, replacement] of rules) {
            if (pattern.test(text)) {
                return text.replace(pattern, replacement);
            }
        }
    }

    return text;
}
