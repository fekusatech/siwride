<?php

namespace App\Console\Commands;

use App\Models\Partner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PrivatizePartnerDocuments extends Command
{
    protected $signature = 'partners:privatize-documents';

    protected $description = 'Move legacy partner identity documents from public to private storage';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $failed = false;

        foreach (Partner::whereNotNull('nik_image')->cursor() as $partner) {
            $partner->refresh();
            $source = $partner->nik_image;
            if (str_starts_with($source, 'partners/documents/')) {
                continue;
            }
            try {
                if (! $public->exists($source)) {
                    throw new \RuntimeException('Legacy document missing');
                }
                $destination = 'partners/documents/'.Str::uuid().'.'.pathinfo($source, PATHINFO_EXTENSION);
                $contents = $public->get($source);
                if (! $private->put($destination, $contents) || $private->get($destination) !== $contents) {
                    $private->delete($destination);
                    throw new \RuntimeException('Private copy failed verification');
                }
                try {
                    Partner::where('nik_image', $source)->update(['nik_image' => $destination]);
                } catch (\Throwable $exception) {
                    $private->delete($destination);
                    throw $exception;
                }
                if (! $public->delete($source)) {
                    Partner::where('nik_image', $destination)->update(['nik_image' => $source]);
                    $private->delete($destination);
                    throw new \RuntimeException('Public copy could not be removed');
                }
            } catch (\Throwable $exception) {
                $failed = true;
                $this->error("Partner {$partner->id}: {$exception->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
