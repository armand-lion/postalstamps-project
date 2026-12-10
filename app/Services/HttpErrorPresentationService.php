<?php

namespace App\Services;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class HttpErrorPresentationService
{
    public const SUPPORTED_STATUS_CODES = [
        401,
        402,
        403,
        404,
        419,
        429,
        500,
        503,
    ];

    public const SUPPORTED_JSON_STATUS_CODES = [
        401,
        402,
        403,
        404,
        419,
        422,
        429,
        500,
        503,
    ];

    public function supports(int $statusCode): bool
    {
        return in_array(
            $statusCode,
            self::SUPPORTED_STATUS_CODES,
            true
        );
    }

    public function supportsJson(int $statusCode): bool
    {
        return in_array(
            $statusCode,
            self::SUPPORTED_JSON_STATUS_CODES,
            true
        );
    }

    public function title(int $statusCode): string
    {
        return match ($statusCode) {
            401 => __('Unauthorized'),
            402 => __('Payment Required'),
            403 => __('Forbidden'),
            404 => __('Not Found'),
            419 => __('Page Expired'),
            422 => __('Unprocessable Content'),
            429 => __('Too Many Requests'),
            503 => __('Service Unavailable'),
            default => __('Server Error'),
        };
    }

    public function description(int $statusCode): string
    {
        return match ($statusCode) {
            401 => __('Je moet ingelogd zijn om deze pagina te bekijken.'),
            402 => __('Voor toegang tot deze pagina is een betaling vereist.'),
            403 => __('Je hebt geen toestemming om deze pagina te bekijken.'),
            404 => __('De pagina die je zoekt bestaat niet of is verplaatst.'),
            419 => __('Je sessie of aanvraag is verlopen. Open de pagina opnieuw en probeer het nogmaals.'),
            422 => __('De aanvraag kon niet worden verwerkt. Controleer de ingevoerde gegevens.'),
            429 => __('Je hebt in korte tijd te veel verzoeken verstuurd. Probeer het later opnieuw.'),
            503 => __('De applicatie is tijdelijk niet beschikbaar. Probeer het later opnieuw.'),
            default => __('Er is een onverwachte fout opgetreden. Probeer het later opnieuw.'),
        };
    }

    public function illustration(int $statusCode): ?string
    {
        if (! $this->supports($statusCode)) {
            return null;
        }

        foreach (['webp', 'png', 'svg'] as $extension) {
            $path = "images/errors/{$statusCode}.{$extension}";

            if (is_file(public_path($path))) {
                return $path;
            }
        }

        return null;
    }

    public function safeBackUrl(
        Request $request,
        string $homeUrl
    ): string {
        $referer = $request->headers->get('referer');

        if (
            ! is_string($referer)
            || $referer === ''
            || preg_match('/[\x00-\x20\x7f]/', $referer) === 1
            || str_contains($referer, '\\')
            || filter_var($referer, FILTER_VALIDATE_URL) === false
        ) {
            return $homeUrl;
        }

        $refererParts = parse_url($referer);
        $currentParts = parse_url(
            $request->getSchemeAndHttpHost()
        );

        if (
            ! is_array($refererParts)
            || ! is_array($currentParts)
            || isset($refererParts['user'])
            || isset($refererParts['pass'])
        ) {
            return $homeUrl;
        }

        $refererScheme = strtolower(
            $refererParts['scheme'] ?? ''
        );

        $currentScheme = strtolower(
            $currentParts['scheme'] ?? ''
        );

        if (
            ! in_array($refererScheme, ['http', 'https'], true)
            || $refererScheme !== $currentScheme
        ) {
            return $homeUrl;
        }

        $refererHost = strtolower(
            $refererParts['host'] ?? ''
        );

        $currentHost = strtolower(
            $currentParts['host'] ?? ''
        );

        if (
            $refererHost === ''
            || $refererHost !== $currentHost
        ) {
            return $homeUrl;
        }

        $defaultPort = $refererScheme === 'https' ? 443 : 80;

        if (
            ($refererParts['port'] ?? $defaultPort)
            !== ($currentParts['port'] ?? $defaultPort)
        ) {
            return $homeUrl;
        }

        $path = $refererParts['path'] ?? '/';

        if (
            ! str_starts_with($path, '/')
            || str_starts_with($path, '//')
        ) {
            return $homeUrl;
        }

        $target = $request->getSchemeAndHttpHost().$path;

        if (isset($refererParts['query'])) {
            $target .= '?'.$refererParts['query'];
        }

        if ($target === $request->fullUrl()) {
            return $homeUrl;
        }

        return $target;
    }

    public function localizeJsonResponse(
        Response $response,
        Throwable $exception
    ): Response {
        if (! $response instanceof JsonResponse) {
            return $response;
        }

        if (
            $exception instanceof ValidationException
            || $exception instanceof HttpResponseException
            || $exception instanceof Responsable
            || method_exists($exception, 'render')
        ) {
            return $response;
        }

        if (config('app.debug')) {
            return $response;
        }

        $statusCode = $response->getStatusCode();

        if (! $this->supportsJson($statusCode)) {
            return $response;
        }

        $content = $response->getContent();

        if (! is_string($content)) {
            return $response;
        }

        $data = json_decode($content, true);

        if (
            ! is_array($data)
            || array_keys($data) !== ['message']
            || ! is_string($data['message'])
        ) {
            return $response;
        }

        $data['message'] = $this->jsonMessage(
            $statusCode,
            $exception
        );

        $response->setData($data);

        $response->headers->remove('Content-Length');

        return $response;
    }

    public function jsonMessage(
        int $statusCode,
        Throwable $exception
    ): string {
        if (
            $statusCode === 401
            && $exception instanceof AuthenticationException
        ) {
            return $this->title(401);
        }

        if (
            $statusCode === 403
            && $exception instanceof HttpExceptionInterface
            && $this->isKnownAuthorizationMessage(
                $exception->getMessage()
            )
        ) {
            return $this->description(403);
        }

        return $this->title($statusCode);
    }

    private function isKnownAuthorizationMessage(
        string $message
    ): bool {
        foreach (ApplicationLocaleService::SUPPORTED_LOCALES as $locale) {
            $translation = __(
                'Je hebt geen toestemming om deze pagina te bekijken.',
                [],
                $locale
            );

            if ($message === $translation) {
                return true;
            }
        }

        return false;
    }
}
