<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewPartnerApplicationRequest;
use App\Http\Requests\UpdatePartnerRequest;
use App\Models\Partner;
use App\Services\PartnerApplicationWorkflow;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartnerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $search = $request->query('search');

        $partners = Partner::query()
            ->when(in_array($status, [Partner::STATUS_PENDING, Partner::STATUS_ACTIVE, Partner::STATUS_REJECTED], true), fn ($q) => $q->where('status', $status))
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->withCount('orders')
            ->latest()
            ->paginate(10)
            ->withQueryString()->through(fn (Partner $partner) => $partner->setAttribute('is_agency_application', $partner->isAgencyApplication()));

        return Inertia::render('Admin/Partners/Index', [
            'partners' => $partners,
            'filters' => [
                'status' => in_array($status, [Partner::STATUS_PENDING, Partner::STATUS_ACTIVE, Partner::STATUS_REJECTED], true) ? $status : '',
                'search' => $search ?? '',
            ],
        ]);
    }

    /**
     * Approve a pending partner application.
     */
    public function approve(ReviewPartnerApplicationRequest $request, Partner $partner, WhatsAppService $wa, PartnerApplicationWorkflow $workflow): RedirectResponse
    {
        if ($partner->isAgencyApplication()) {
            $workflow->decide($partner, $request->user(), 'approve', $request->validated());

            return back()->with('success', 'Agency approved. Notification delivery is tracked below.');
        }
        $partner->approve();

        $this->notifyStatus($partner, $wa);

        return redirect()->back()->with('success', "Partner {$partner->name} approved.");
    }

    /**
     * Reject a pending partner application.
     */
    public function reject(ReviewPartnerApplicationRequest $request, Partner $partner, WhatsAppService $wa, PartnerApplicationWorkflow $workflow): RedirectResponse
    {
        if ($partner->isAgencyApplication()) {
            $workflow->decide($partner, $request->user(), 'reject', $request->validated());

            return back()->with('success', 'Agency rejected. Notification delivery is tracked below.');
        }
        $partner->reject($request->validated('rejection_reason'));

        $this->notifyStatus($partner, $wa);

        return redirect()->back()->with('success', "Partner {$partner->name} rejected.");
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Partner $partner): Response|RedirectResponse
    {
        if ($partner->isAgencyApplication()) {
            return redirect()->route('admin.agency-applications.show', $partner);
        }

        return Inertia::render('Admin/Partners/Edit', [
            'partner' => $partner->makeVisible(['nik', 'nib', 'npwp', 'contact_name', 'business_address', 'rejection_reason']),
            'documents' => collect(['nik_image', 'nib_document', 'npwp_document'])->filter(fn (string $field): bool => filled($partner->{$field}))->values(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePartnerRequest $request, Partner $partner, WhatsAppService $wa): RedirectResponse
    {
        $validated = $request->validated();

        if ($request->hasFile('image')) {
            if ($partner->image) {
                Storage::disk('public')->delete($partner->image);
            }
            $validated['image'] = $request->file('image')->store('partners/images', 'public');
        } else {
            unset($validated['image']);
        }

        $oldStatus = $partner->status;
        $wasActive = $partner->isActive();
        $isActive = $validated['status'] === Partner::STATUS_ACTIVE;

        if ($isActive && ! $wasActive) {
            $validated['approved_at'] = $partner->approved_at ?? now();
        }

        if ($validated['status'] !== Partner::STATUS_ACTIVE) {
            $validated['approved_at'] = null;
        }
        if ($validated['status'] !== Partner::STATUS_REJECTED) {
            $validated['rejection_reason'] = null;
        }

        $partner->update($validated);
        if ($oldStatus !== $partner->status) {
            $this->notifyStatus($partner, $wa);
        }

        return redirect()->route('admin.partners.index')
            ->with('success', 'Partner updated successfully.');
    }

    private function notifyStatus(Partner $partner, WhatsAppService $wa): void
    {
        $portalNote = $partner->type === Partner::TYPE_TRAVEL ? "\n\nLihat status pengajuan di portal agen: ".route('agent.dashboard') : '';
        if ($partner->status === Partner::STATUS_ACTIVE) {
            $typeLabel = $partner->type_label;
            $message = "Halo {$partner->name},\n\n"
                ."Selamat! Aplikasi {$typeLabel} Anda di Siwride telah DISETUJUI.\n\n"
                ."Profil Anda sudah tampil di katalog publik:\n"
                .route('partners.show', $partner->slug)."\n\n"
                ."Silakan hubungi tim kami jika ada pertanyaan.\n"
                .'Terima kasih sudah bergabung!'.$portalNote;

            $wa->sendPrivateMessage($partner->phone, $message);

        } elseif ($partner->status === Partner::STATUS_REJECTED) {
            $wa->sendPrivateMessage(
                $partner->phone,
                "Halo {$partner->name},\n\n"
                ."Terima kasih sudah melamar sebagai {$partner->type_label} di Siwride. "
                .'Untuk saat ini kami belum dapat melanjutkan aplikasi Anda. '
                .($partner->rejection_reason ? "Alasan: {$partner->rejection_reason}\n\n" : "\n")
                .'Terima kasih.'.$portalNote
            );

        }
    }

    public function document(Request $request, Partner $partner, string $document): StreamedResponse
    {
        abort_unless(in_array($document, ['nik_image', 'nib_document', 'npwp_document'], true), 404);
        $path = $partner->{$document};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $method = $request->boolean('preview') ? 'response' : 'download';

        return Storage::disk('local')->{$method}($path, $document.'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Partner $partner): RedirectResponse
    {
        abort_if($partner->isAgencyApplication(), 403, 'Agency applications retain their review history.');
        if ($partner->nik_image) {
            Storage::disk('local')->delete($partner->nik_image);
        }

        foreach (['nib_document', 'npwp_document'] as $field) {
            if ($partner->{$field}) {
                Storage::disk('local')->delete($partner->{$field});
            }
        }

        if ($partner->image) {
            Storage::disk('public')->delete($partner->image);
        }

        $partner->delete();

        return redirect()->route('admin.partners.index')
            ->with('success', 'Partner deleted successfully.');
    }
}
