<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePartnerApplicationRequest;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PartnerApplyController extends Controller
{
    /**
     * Show the public partner invitation page.
     */
    public function create(): Response
    {
        return Inertia::render('Public/BecomePartner');
    }

    public function register(Request $request): Response
    {
        return Inertia::render('Public/PartnerRegister', [
            'status' => $request->session()->get('status'),
            'passwordRequirements' => [
                ...Arr::only(Password::default()->appliedRules(), ['min', 'max', 'mixedCase', 'letters', 'numbers', 'symbols']),
                'maxBytes' => config('hashing.driver', 'bcrypt') === 'bcrypt' ? 72 : null,
            ],
        ]);
    }

    /**
     * Store a newly submitted partner application (stays pending until admin approves).
     */
    public function store(StorePartnerApplicationRequest $request): RedirectResponse
    {
        $validated = $request->safe()->except('password_confirmation');
        $paths = [];

        try {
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
            DB::transaction(function () use ($validated): void {
                Partner::create([
                    ...$validated,
                    'slug' => $this->uniqueSlug($validated['name']),
                    'status' => Partner::STATUS_PENDING,
                    'approved_at' => null,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        return redirect()->route('partners.register')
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
