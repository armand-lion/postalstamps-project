<?php

namespace App\Http\Middleware;

use App\Services\ApplicationLocaleService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetInitialLocale
{
    public function __construct(
        private readonly ApplicationLocaleService $localeService
    ) {}

    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $this->localeService->apply($request);

        return $next($request);
    }
}
