<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePartnerApplicationRequest;
use App\Models\Partner;
use App\Models\PartnerAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PartnerApplyController extends Controller
{
    /**
     * Show the public partner invitation page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Public/BecomePartner', ['hasPartnerAccount' => $request->user('partner') !== null]);
    }

    public function register(Request $request): Response|RedirectResponse
    {
        $account = $request->user('partner');
        if ($account->application()->exists()) {
            return redirect()->route('agent.dashboard');
        }

        return Inertia::render('Public/PartnerRegister', ['account' => $account->only(['id', 'name', 'email'])]);
    }

    /**
     * Store a newly submitted partner application (stays pending until admin approves).
     */
    public function store(StorePartnerApplicationRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $paths = [];

        try {
            DB::transaction(function () use ($validated, $request, &$paths): void {
                $account = PartnerAccount::whereKey($request->user('partner')->id)->lockForUpdate()->firstOrFail();
                abort_if($account->application()->exists(), 403, 'Akun ini sudah memiliki pengajuan.');
                foreach (['nik_image', 'nib_document', 'npwp_document'] as $field) {
                    unset($validated[$field]);
                    if ($request->hasFile($field)) {
                        $path = $request->file($field)->store('partners/documents', 'local');
                        if ($path === false) {
                            throw new \RuntimeException('Gagal menyimpan dokumen pendaftaran.');
                        }
                        $paths[] = $path;
                        $validated[$field] = $path;
                    }
                }
                Partner::create([
                    ...$validated,
                    'partner_account_id' => $account->id,
                    'email' => $account->email,
                    'slug' => $this->uniqueSlug($validated['name']),
                    'status' => Partner::STATUS_PENDING,
                    'approved_at' => null,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        return redirect()->route('agent.dashboard')
            ->with('status', 'Pengajuan Anda telah diterima dan menunggu pemeriksaan admin.');
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'partner';
        $slug = $base;
        $counter = 2;

        while (Partner::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
