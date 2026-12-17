<?php

namespace Database\Seeders;

use App\Models\Partner;
use App\Models\PartnerAccount;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AgencyApplicationDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo applications may only be seeded locally or in tests.');
        }

        User::firstOrCreate(['email' => 'agency.admin@example.com'], [
            'firstname' => 'Demo',
            'lastname' => 'Agency Admin',
            'role' => 'admin',
            'phone' => '6200000000000',
            'status' => 'active',
            'password' => 'TravelDemo2026!',
        ]);

        $scenarios = [
            'pending' => ['Demo Bali Transfers', 'Denpasar'],
            'changes_requested' => ['Demo Lombok Travel', 'Mataram'],
            'rejected' => ['Demo Java Journey', 'Yogyakarta'],
            'active' => ['Demo Island Shuttle', 'Badung'],
        ];
        foreach ($scenarios as $status => [$name, $city]) {
            $email = 'agency.'.$status.'@example.com';
            if (PartnerAccount::where('email', $email)->exists()) {
                continue;
            }
            $files = [];
            try {
                DB::transaction(function () use ($email, $name, $city, $status, &$files): void {
                    $account = PartnerAccount::create(['name' => 'Demo Owner '.$city, 'email' => $email, 'password' => 'TravelDemo2026!']);
                    $documents = [];
                    foreach (['nik_image', 'nib_document', 'npwp_document'] as $field) {
                        $path = 'partners/documents/demo-'.$account->id.'-'.$field.'.png';
                        $files[] = $path;
                        if (! Storage::disk('local')->put($path, $this->document($name, $field))) {
                            throw new \RuntimeException('Unable to store demo document.');
                        }
                        $documents[$field] = $path;
                    }
                    $changes = $status === 'changes_requested' ? [
                        ['field' => 'business_address', 'message' => 'Please include the street name and office number.'],
                        ['field' => 'nib_document', 'message' => 'Please upload a clearer copy of the NIB document.'],
                    ] : null;
                    $submitted = now()->subDays(2);
                    $partner = Partner::create([
                        ...$documents, 'partner_account_id' => $account->id, 'type' => 'travel',
                        'slug' => 'demo-agency-'.$account->id, 'name' => $name, 'email' => $email, 'phone' => '620000'.str_pad((string) $account->id, 7, '0', STR_PAD_LEFT),
                        'description' => 'Demo agency application for local manual testing.',
                        'contact_name' => 'Demo Responsible Person', 'business_address' => 'Demo Street 123, '.$city,
                        'operating_city' => $city, 'nib' => '0000000000000', 'nik' => '0000000000000000', 'npwp' => '0000000000000000',
                        'status' => $status, 'application_version' => 1, 'submitted_at' => $submitted,
                        'requested_changes' => $changes, 'approved_at' => $status === 'active' ? now() : null,
                        'rejection_reason' => $status === 'rejected' ? 'Demo rejection: business details could not be verified.' : null,
                    ]);
                    $partner->reviews()->create(['application_version' => 1, 'partner_account_id' => $account->id, 'action' => 'submitted', 'from_status' => null, 'to_status' => 'pending', 'created_at' => $submitted, 'updated_at' => $submitted]);
                    if ($status !== 'pending') {
                        $partner->reviews()->create([
                            'application_version' => 1,
                            'action' => match ($status) {
                                'active' => 'approve', 'rejected' => 'reject', default => 'request_changes'
                            },
                            'from_status' => 'pending', 'to_status' => $status,
                            'requested_changes' => $changes, 'reason' => $partner->rejection_reason,
                        ]);
                    }
                });
            } catch (\Throwable $exception) {
                Storage::disk('local')->delete($files);
                throw $exception;
            }
        }
    }

    private function document(string $name, string $field): string
    {
        $image = imagecreatetruecolor(900, 500);
        $background = imagecolorallocate($image, 242, 245, 248);
        $text = imagecolorallocate($image, 35, 55, 70);
        imagefill($image, 0, 0, $background);
        imagestring($image, 5, 60, 100, 'DEMO DOCUMENT - NOT VALID', $text);
        imagestring($image, 5, 60, 170, $name, $text);
        imagestring($image, 5, 60, 220, strtoupper($field), $text);
        imagestring($image, 4, 60, 320, 'Local manual testing only. No real identity data.', $text);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
