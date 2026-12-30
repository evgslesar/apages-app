<?php

namespace App\Http\Controllers;

use App\Models\Landing;
use App\Services\LandingBuilderService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class LandingRenderController extends Controller
{
    public function preview(Request $request, string $slug, LandingBuilderService $builder): Response
    {
        $landing = Landing::query()->where('slug', $slug)->firstOrFail();

        return $this->respond($request, $slug, $landing, $this->payload($request, $landing, $builder), apiBase: '');
    }

    public function render(Request $request, string $slug, LandingBuilderService $builder): Response
    {
        $this->ensureRenderToken($request);

        $landing = Landing::query()->where('slug', $slug)->firstOrFail();
        $apiBase = rtrim((string) config('app.url'), '/');

        return $this->respond($request, $slug, $landing, $this->payload($request, $landing, $builder), $apiBase);
    }

    /**
     * Serve a landing parked on its own domain.
     *
     * The buyer's host serves the page, the chunks, the lead endpoint and the
     * thanks page, so every URL stays relative and no token is involved. A
     * `?fresh=1` parameter is ignored here: rebuilding spawns the Tailwind CLI
     * and must stay behind the token-protected render endpoint.
     */
    public function renderForDomain(Request $request, string $slug, LandingBuilderService $builder): Response
    {
        $landing = Landing::query()->where('slug', $slug)->firstOrFail();

        return $this->respond($request, $slug, $landing, $this->payload($request, $landing, $builder, honourFresh: false), apiBase: '');
    }

    public function chunk(Request $request, string $slug, int $index, LandingBuilderService $builder): Response
    {
        $data = Cache::get($builder->cacheKey($slug));

        if (! is_array($data)) {
            abort(404);
        }

        $landingId = $data['landing_id'] ?? null;
        $offerId = $data['offer_id'] ?? null;

        if (! is_int($landingId) || ! is_int($offerId)) {
            $landing = Landing::query()->select(['id', 'offer_id'])->where('slug', $slug)->first();

            if (! $landing instanceof Landing) {
                abort(404);
            }

            $landingId = $landing->id;
            $offerId = $landing->offer_id;
        }

        $data = $this->withRuntimeMacros($data, $request, $landingId, $offerId);
        $chunks = $data['chunks'] ?? null;

        if (! is_array($chunks)) {
            abort(404);
        }

        $chunk = $chunks[$index] ?? null;

        if (! is_string($chunk)) {
            abort(404);
        }

        return response($chunk, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function ensureRenderToken(Request $request): void
    {
        $expected = config('services.keitaro.render_token');
        $provided = $request->header('X-Render-Token');

        if (! is_string($expected) || $expected === '' || ! is_string($provided) || ! hash_equals($expected, $provided)) {
            abort(403, 'Forbidden');
        }
    }

    /**
     * Resolve the compiled payload from the cache, rebuilding it when needed.
     *
     * @return array<string, mixed>
     */
    private function payload(Request $request, Landing $landing, LandingBuilderService $builder, bool $honourFresh = true): array
    {
        if ($honourFresh && $request->boolean('fresh')) {
            return $builder->build($landing);
        }

        $cached = Cache::get($builder->cacheKey($landing->slug));

        return is_array($cached) ? $cached : $builder->build($landing);
    }

    /**
     * Render the landing shell for a resolved payload.
     *
     * @param  array<string, mixed>  $data
     */
    private function respond(Request $request, string $slug, Landing $landing, array $data, string $apiBase): Response
    {
        return response()
            ->view('landing.render', [
                'slug' => $slug,
                'landingId' => $landing->id,
                'subid' => $this->macroValue($request->query('subid')),
                'apiBase' => $apiBase,
                'data' => $this->withRuntimeMacros($data, $request, $landing->id, $landing->offer_id),
            ])
            ->header('Cache-Control', 'no-store, max-age=0');
    }

    /**
     * Substitute the tracker macros that change on every visit.
     *
     * Request values are reduced to letters, digits and a small set of URL
     * characters before they are written into the HTML, so a crafted subid
     * cannot break out of markup or a script.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withRuntimeMacros(array $data, Request $request, int $landingId, int $offerId): array
    {
        $replacements = [
            '{{landing_id}}' => (string) ($data['landing_id'] ?? $landingId),
            '{{offer_id}}' => (string) ($data['offer_id'] ?? $offerId),
            '{{subid}}' => $this->macroValue($request->query('subid')),
            '{{pixel}}' => $this->macroValue($request->query('pixel')),
            '{{city}}' => $this->macroValue($request->query('city')),
            '{{media_base}}' => $this->mediaBase($request),
        ];

        $search = array_keys($replacements);
        $replace = array_values($replacements);

        foreach (['head_scripts', 'body_scripts'] as $key) {
            $value = $data[$key] ?? '';
            $data[$key] = is_string($value) ? str_replace($search, $replace, $value) : '';
        }

        $chunks = $data['chunks'] ?? [];

        $data['chunks'] = is_array($chunks)
            ? array_map(
                static fn (mixed $chunk): string => is_string($chunk) ? str_replace($search, $replace, $chunk) : '',
                $chunks,
            )
            : [];

        return $data;
    }

    /**
     * Prefix for landing media, resolved per delivery context.
     *
     * A parked domain serves its own images, so the prefix stays empty and
     * every URL resolves against the buyer's host. The Keitaro render endpoint
     * returns markup that runs on the tracker's domain, where a relative path
     * would 404, so it points back at the platform (or at LANDING_MEDIA_BASE
     * when media is served from a CDN).
     */
    private function mediaBase(Request $request): string
    {
        $configured = config('services.app_routing.media_base');

        if (is_string($configured) && $configured !== '') {
            return rtrim($configured, '/');
        }

        if (! $this->servesPlatformMarkup($request)) {
            return '';
        }

        return rtrim($this->platformOrigin($request), '/');
    }

    /**
     * Platform hosts deliver markup that is executed on another origin: the
     * tracker for `/render`, the local preview domain during development.
     */
    private function servesPlatformMarkup(Request $request): bool
    {
        $host = strtolower($request->getHost());

        /** @var list<string> $adminHosts */
        $adminHosts = array_map('strtolower', (array) config('services.app_routing.admin_hosts', []));

        return in_array($host, $adminHosts, true) || $host === $this->appHost();
    }

    /**
     * Prefer the canonical APP_URL, but fall back to the host that served the
     * request so a preview on a local domain still finds its own images.
     */
    private function platformOrigin(Request $request): string
    {
        if ($this->appHost() === strtolower($request->getHost())) {
            return (string) config('app.url');
        }

        return $request->getSchemeAndHttpHost();
    }

    private function appHost(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    private function macroValue(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $sanitized = preg_replace('/[^\p{L}\p{N} \-_.:@\/]/u', '', $value) ?? '';

        return mb_substr(trim($sanitized), 0, 255);
    }
}
