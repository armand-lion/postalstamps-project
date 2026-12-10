@php
    $presentation = app(\App\Services\HttpErrorPresentationService::class);

    $errorTitle = $presentation->title($statusCode);
    $errorDescription = $presentation->description($statusCode);
    $illustration = $presentation->illustration($statusCode);

    $homeUrl = url('/');
    $backUrl = $presentation->safeBackUrl(request(), $homeUrl);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">

        <title>{{ $statusCode }} — {{ $errorTitle }} - {{ config('app.name') }}</title>

        <style>
            :root {
                color-scheme: light;

                --brown-1: #371402;
                --brown-2: #402a1e;
                --brown-3: #8c644d;
                --brown-4: #8a6e57;
                --brown-5: #bfa288;
                --brown-6: #e6d9cb;

                --theme-accent-1: #402a1e;
                --theme-accent-2: #1c120d;
                --theme-accent-3: #2b1c14;

                --page-background: var(--brown-5);
                --panel-background: var(--brown-6);
                --text-color: #171717;
                --heading-color: var(--brown-1);
            }

            *,
            *::before,
            *::after {
                box-sizing: border-box;
            }

            body {
                min-height: 100vh;
                min-height: 100dvh;
                margin: 0;
                padding: 1.5rem;

                display: flex;
                align-items: center;
                justify-content: center;

                background-color: var(--page-background);
                color: var(--text-color);

                font-family: system-ui, -apple-system, BlinkMacSystemFont,
                    "Segoe UI", sans-serif;

                line-height: 1.6;
            }

            .error-panel {
                width: 100%;
                max-width: 46rem;

                padding: clamp(1.5rem, 5vw, 3.5rem);

                background-color: var(--panel-background);
                border: 1px solid var(--theme-accent-1);
                border-radius: 0.875rem;

                box-shadow: 0 8px 24px rgb(28 18 13 / 15%);

                text-align: center;
            }

            .error-brand {
                margin: 0 0 1.5rem;

                color: var(--heading-color);

                font-size: 1rem;
                font-weight: 600;
                overflow-wrap: anywhere;
            }

            .error-code {
                margin: 0;

                color: var(--heading-color);

                font-size: clamp(4.5rem, 14vw, 8rem);
                font-weight: 700;
                line-height: 1.1;
                letter-spacing: -0.035em;
            }

            .error-title {
                margin: 1rem 0;

                color: var(--heading-color);

                font-size: clamp(1.5rem, 5vw, 2rem);
                font-weight: 600;
                line-height: 1.3;
                overflow-wrap: anywhere;
            }

            .error-description {
                max-width: 34rem;
                margin: 0 auto;

                font-size: 1rem;
                overflow-wrap: anywhere;
            }

            .error-divider {
                width: 5rem;
                height: 2px;

                margin: 1.75rem auto;

                border: 0;
                background-color: var(--brown-3);
            }

            .error-illustration {
                display: block;

                width: auto;
                max-width: 100%;
                max-height: 15rem;

                margin: 1.5rem auto;

                object-fit: contain;
            }

            .error-actions {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: center;

                gap: 0.75rem;
                margin-top: 2rem;
            }

            .error-button {
                display: inline-flex;
                align-items: center;
                justify-content: center;

                gap: 0.625rem;
                min-height: 2.75rem;
                padding: 0.75rem 1.25rem;

                border: 1px solid var(--theme-accent-3);
                border-radius: 0.5rem;

                background-color: var(--brown-5);
                color: var(--text-color);

                font-size: 0.95rem;
                font-weight: 600;
                line-height: 1.4;

                text-decoration: none;
                cursor: pointer;
            }

            .error-button:hover {
                background-color: var(--brown-6);
            }

            .error-button-secondary {
                background-color: var(--brown-6);
            }

            .error-button-secondary:hover {
                background-color: var(--brown-5);
            }

            .error-button:focus-visible {
                outline: 3px solid var(--brown-1);
                outline-offset: 3px;
            }

            .error-button svg {
                flex-shrink: 0;
                width: 1.25rem;
                height: 1.25rem;
            }

            @media (prefers-color-scheme: dark) {
                :root {
                    color-scheme: dark;

                    --page-background: var(--theme-accent-2);
                }
            }

            @media (max-width: 480px) {
                body {
                    padding: 1rem;
                }

                .error-actions {
                    flex-direction: column;
                    align-items: stretch;
                }

                .error-button {
                    width: 100%;
                }
            }
        </style>
    </head>

    <body>
        <main class="error-panel" aria-labelledby="error-title">

            <p class="error-brand">
                {{ config('app.name') }}
            </p>

            <p class="error-code">
                {{ $statusCode }}
            </p>

            @if ($illustration !== null)
                <img class="error-illustration" src="{{ asset($illustration) }}" alt="">
            @endif

            <h1 id="error-title" class="error-title">
                {{ $errorTitle }}
            </h1>

            <hr class="error-divider">

            <p class="error-description">
                {{ $errorDescription }}
            </p>

            <nav class="error-actions" aria-label="{{ __('Navigation') }}">

                <a href="{{ $backUrl }}" class="error-button">

                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                        focusable="false">
                        <path d="M19 12H5" />
                        <path d="m12 19-7-7 7-7" />
                    </svg>

                    {{ __('Terug') }}

                </a>

                <a href="{{ $homeUrl }}" class="error-button error-button-secondary">

                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                        focusable="false">
                        <path d="m3 10 9-7 9 7" />
                        <path d="M5 9v12h14V9" />
                        <path d="M9 21v-8h6v8" />
                    </svg>

                    {{ __('Naar de startpagina') }}

                </a>

            </nav>

        </main>
    </body>

</html>
