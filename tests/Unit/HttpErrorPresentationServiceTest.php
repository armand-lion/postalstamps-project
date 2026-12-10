<?php

use App\Services\HttpErrorPresentationService;
use Illuminate\Http\Request;

test('de juiste HTML- en JSON-foutcodes worden ondersteund', function (
    int $statusCode,
    bool $supportsHtml,
    bool $supportsJson
) {
    $service = new HttpErrorPresentationService;

    expect($service->supports($statusCode))
        ->toBe($supportsHtml);

    expect($service->supportsJson($statusCode))
        ->toBe($supportsJson);
})->with([
    [200, false, false],
    [301, false, false],
    [400, false, false],
    [401, true, true],
    [402, true, true],
    [403, true, true],
    [404, true, true],
    [405, false, false],
    [419, true, true],
    [422, false, true],
    [429, true, true],
    [500, true, true],
    [502, false, false],
    [503, true, true],
    [504, false, false],
]);

test('de teruglink accepteert uitsluitend gecontroleerde interne URLs', function (
    ?string $referer,
    string $expectedUrl
) {
    $request = Request::create(
        'https://example.test/error'
    );

    if ($referer !== null) {
        $request->headers->set(
            'referer',
            $referer
        );
    }

    $service = new HttpErrorPresentationService;

    expect(
        $service->safeBackUrl(
            $request,
            'https://example.test/'
        )
    )->toBe($expectedUrl);
})->with([
    'geldige interne pagina' => [
        'https://example.test/catalogs',
        'https://example.test/catalogs',
    ],
    'interne pagina met query' => [
        'https://example.test/catalogs?page=2',
        'https://example.test/catalogs?page=2',
    ],
    'fragment wordt verwijderd' => [
        'https://example.test/catalogs#section',
        'https://example.test/catalogs',
    ],
    'expliciete standaardpoort' => [
        'https://example.test:443/catalogs',
        'https://example.test/catalogs',
    ],
    'hoofdletters in hostnaam' => [
        'https://EXAMPLE.TEST/catalogs',
        'https://example.test/catalogs',
    ],
    'ontbrekende referer' => [
        null,
        'https://example.test/',
    ],
    'lege referer' => [
        '',
        'https://example.test/',
    ],
    'externe website' => [
        'https://external.test/catalogs',
        'https://example.test/',
    ],
    'misleidende hostnaam' => [
        'https://example.test.external.test/catalogs',
        'https://example.test/',
    ],
    'subdomein' => [
        'https://sub.example.test/catalogs',
        'https://example.test/',
    ],
    'ander protocol' => [
        'http://example.test/catalogs',
        'https://example.test/',
    ],
    'andere poort' => [
        'https://example.test:8443/catalogs',
        'https://example.test/',
    ],
    'protocolrelatieve URL' => [
        '//external.test/catalogs',
        'https://example.test/',
    ],
    'relatief pad' => [
        '/catalogs',
        'https://example.test/',
    ],
    'javascript URL' => [
        'javascript:alert(1)',
        'https://example.test/',
    ],
    'data URL' => [
        'data:text/html,test',
        'https://example.test/',
    ],
    'gebruikersgegevens' => [
        'https://user:password@example.test/catalogs',
        'https://example.test/',
    ],
    'misleidende gebruikersgegevens' => [
        'https://example.test@external.test/catalogs',
        'https://example.test/',
    ],
    'dubbele slash in pad' => [
        'https://example.test//external.test',
        'https://example.test/',
    ],
    'backslash in pad' => [
        'https://example.test/\\external.test',
        'https://example.test/',
    ],
    'spatie in URL' => [
        'https://example.test/invalid path',
        'https://example.test/',
    ],
    'controleteken in URL' => [
        "https://example.test/catalogs\n",
        'https://example.test/',
    ],
    'ongeldige URL' => [
        'not-a-valid-url',
        'https://example.test/',
    ],
    'dezelfde foutpagina' => [
        'https://example.test/error',
        'https://example.test/',
    ],
    'dezelfde foutpagina met fragment' => [
        'https://example.test/error#section',
        'https://example.test/',
    ],
]);
