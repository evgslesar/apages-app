<?php

namespace App\Http\Controllers;

use App\Jobs\SendLeadToNetworkJob;
use App\Models\Landing;
use App\Models\Lead;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class LeadController extends Controller
{
    /**
     * Locales the thanks page is translated into.
     *
     * @var list<string>
     */
    private const THANKS_LOCALES = ['de', 'en', 'ru', 'sl'];

    public function store(Request $request): JsonResponse
    {
        if ($request->filled('website')) {
            return response()->json(['ok' => true, 'redirect' => '/']);
        }

        $validated = $request->validate([
            'landing_id' => ['required', 'integer', 'exists:landings,id'],
            'name' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'min:6', 'max:32'],
            'subid' => ['nullable', 'string', 'max:255'],
        ]);

        $landing = Landing::query()->whereKey($validated['landing_id'])->firstOrFail();

        $lead = Lead::query()->create([
            'landing_id' => $landing->id,
            'offer_id' => $landing->offer_id,
            'name' => $validated['name'] ?? null,
            'phone' => $validated['phone'],
            'subid' => $validated['subid'] ?? null,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'extra_data' => $request->except(['landing_id', 'name', 'phone', 'subid', 'website']),
            'status' => 'pending',
        ]);

        SendLeadToNetworkJob::dispatch($lead);

        $thanksUrl = URL::temporarySignedRoute(
            'landing.thanks',
            now()->addHours(2),
            ['lead' => $lead->id],
        );

        return response()->json([
            'ok' => true,
            'redirect' => $thanksUrl,
        ]);
    }

    public function thanks(Request $request, Lead $lead): View
    {
        if (! $request->hasValidSignature()) {
            abort(403);
        }

        $lead->loadMissing('offer');

        return view('landing.thanks', [
            'lead' => $lead,
            'locale' => $this->thanksLocale((string) $lead->offer->language),
            'thanksScripts' => $lead->offer->thanks_scripts ?? '',
        ]);
    }

    /**
     * Speak the language of the offer; anything untranslated falls back to
     * English instead of the Russian default baked into the old view.
     */
    private function thanksLocale(string $language): string
    {
        $normalized = strtolower(substr($language, 0, 2));

        return in_array($normalized, self::THANKS_LOCALES, true) ? $normalized : 'en';
    }
}
