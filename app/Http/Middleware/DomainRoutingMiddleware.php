<?php

namespace App\Http\Middleware;

use App\Http\Controllers\LandingRenderController;
use App\Services\LandingBuilderService;
use App\Services\LandingCacheInvalidator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a landing on the domain parked for it.
 *
 * Requests to an admin host reach the application untouched. Every other host
 * is resolved to the landing parked on it, and that host may only reach the
 * landing itself, its chunks, the lead endpoint and the thanks page: the
 * panel, the preview and the token-protected render endpoint answer 404 so a
 * buyer's domain never exposes the admin.
 */
class DomainRoutingMiddleware
{
    public function __construct(
        private readonly LandingRenderController $renderController,
        private readonly LandingBuilderService $builder,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());

        /** @var list<string> $adminHosts */
        $adminHosts = config('services.app_routing.admin_hosts', ['localhost', '127.0.0.1']);

        if (in_array($host, $adminHosts, true)) {
            return $next($request);
        }

        $slug = LandingCacheInvalidator::slugForDomain($host);

        if ($slug === null) {
            abort(404);
        }

        if ($this->isLandingPath($request, $slug)) {
            return $next($request);
        }

        if ($request->is('/')) {
            return $this->renderController->renderForDomain($request, $slug, $this->builder);
        }

        abort(404);
    }

    /**
     * Paths that stay reachable on a parked domain.
     *
     * The chunk path is bound to the parked slug so the host cannot be used to
     * pull chunks of another landing.
     */
    private function isLandingPath(Request $request, string $slug): bool
    {
        return $request->is('api/leads')
            || $request->is('api/c/'.$slug.'/*')
            || $request->is('thanks/*');
    }
}
