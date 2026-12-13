import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../resources/js/', import.meta.url));
const bilingualPages = new Set([
    'PartnerAccount.svelte',
    'PartnerPortal.svelte',
    'PartnerRegister.svelte',
]);

test('public pages keep built-in copy and date labels in English', () => {
    for (const directory of [
        'pages/customer',
        'pages/Public',
        'pages/RideSharing',
        'pages/TourPackage',
        'components/Template',
    ]) {
        for (const file of readdirSync(join(root, directory), {
            recursive: true,
        })) {
            if (!file.endsWith('.svelte') || bilingualPages.has(file)) {
                continue;
            }

            const source = readFileSync(join(root, directory, file), 'utf8');
            assert.doesNotMatch(
                source,
                /\b(Belum|Silakan|Masukkan|Tersalin|Salin|Diskon|belanja|kedaluwarsa|Penumpang|Diperbarui|Jelajahi|Menunggu|Klaim|Memproses|Pesan Sekarang|Tidak tersedia)\b/,
                `${directory}/${file} contains Indonesian interface copy`,
            );
            assert.doesNotMatch(
                source,
                /toLocaleDateString\(['"]id-ID['"]/,
                `${directory}/${file} uses Indonesian date labels`,
            );
        }
    }
});

test('empty promotions provide a clear English message', () => {
    const source = readFileSync(
        join(root, 'pages/customer/promos.svelte'),
        'utf8',
    );
    assert.ok(
        source.includes(
            'There are no active promotions right now. Please check back later.',
        ),
    );
});
