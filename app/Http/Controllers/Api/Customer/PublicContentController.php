<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Services\DisplayCurrency;
use App\Services\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class PublicContentController extends Controller
{
    public function __invoke(SiteSettings $settings, DisplayCurrency $currency): JsonResponse
    {
        $public = Arr::only($settings->all(), [
            'business_name', 'company_description', 'company_phone', 'company_email', 'company_address',
            'why_choose_us_title', 'why_choose_us_features', 'faq_items', 'customer_testimonials',
            'popular_destinations', 'destinations_title', 'destinations_subtitle', 'terms_content', 'privacy_content',
        ]);

        foreach (['terms_content', 'privacy_content'] as $key) {
            $html = (string) ($public[$key] ?? '');
            $paragraphs = preg_replace('~</(?:h[1-6]|p|li)>|<br\s*/?>~i', "\n\n", $html);
            $public[$key] = trim(html_entity_decode(strip_tags($paragraphs ?? $html)));
        }

        return response()->json(['data' => [
            ...$public,
            'currency' => $currency->context(),
            'partners' => Partner::query()->active()->orderBy('name')->get()
                ->map(fn (Partner $partner): array => $partner->only(['name', 'description', 'type', 'slug'])),
        ]]);
    }
}
