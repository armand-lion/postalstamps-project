<?php

namespace App\Imports\Exchange;

use App\Exceptions\CatalogEditionExchangeException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

class CatalogEditionExchangeValidator
{
    private const REQUIRED_SHEETS = [
        'Metadata',
        'Catalogus',
        'Editie',
        'Landen',
        'Landvertalingen',
        'Waarderingsregels',
        'Postzegelseries',
        'Serievertalingen',
        'Postzegels',
        'BovenliggendePostzegels',
        'Postzegelvertalingen',
        'Cataloguswaarden',
        'Themas',
        'Themavertalingen',
        'Postzegelthemas',
        'Waarderingscategorieen',
        'Waarderingsvertalingen',
        'Seriecataloguswaarden',
    ];

    public function validate(string $filePath): void
    {
        try {
            $reader = IOFactory::createReaderForFile($filePath);

            $reader->setReadDataOnly(true);

            $spreadsheet = $reader->load($filePath);
        } catch (\Throwable $exception) {
            throw new CatalogEditionExchangeException(
                'Het Excel-bestand kan niet worden geopend.',
                previous: $exception
            );
        }

        try {
            $sheetNames = $spreadsheet->getSheetNames();

            $missingSheets = array_diff(
                self::REQUIRED_SHEETS,
                $sheetNames
            );

            if ($missingSheets !== []) {
                throw new CatalogEditionExchangeException(
                    'De volgende verplichte tabbladen ontbreken: :sheets',
                    [
                        'sheets' => implode(', ', $missingSheets),
                    ]
                );
            }

            // Controleer het uitwisselingsformaat en de formaatversie.
            $metadata = $spreadsheet->getSheetByName('Metadata');

            $format = trim((string) $metadata->getCell('B2')->getValue());
            $version = trim((string) $metadata->getCell('B3')->getValue());

            if ($format !== 'postalstamps-catalog-exchange') {
                throw new CatalogEditionExchangeException(
                    'Ongeldig Excel-uitwisselingsformaat.'
                );
            }

            if ($version !== '1.1') {
                throw new CatalogEditionExchangeException(
                    'Niet-ondersteunde Excel-formaatversie: :version',
                    [
                        'version' => $version,
                    ]
                );
            }

            // Controleer de kolomnamen en hun volgorde.
            foreach (CatalogEditionExchangeSchema::HEADERS as $sheetName => $expectedHeaders) {
                $sheet = $spreadsheet->getSheetByName($sheetName);

                // Bepaal welke aanvullende kolommen voor dit tabblad zijn toegestaan.
                $optionalHeaders = CatalogEditionExchangeSchema::OPTIONAL_TRAILING_HEADERS[$sheetName] ?? [];

                // Bepaal het werkelijke aantal kolommen in het Excel-tabblad.
                $actualColumnCount = Coordinate::columnIndexFromString(
                    $sheet->getHighestDataColumn()
                );

                // Bepaal het aantal aanwezige optionele kolommen.
                $optionalColumnCount = $actualColumnCount - count($expectedHeaders);

                // Voeg uitsluitend toegestane optionele kolommen toe aan de verwachte structuur.
                if (
                    $optionalColumnCount > 0 &&
                    $optionalColumnCount <= count($optionalHeaders)
                ) {
                    $expectedHeaders = array_merge(
                        $expectedHeaders,
                        array_slice($optionalHeaders, 0, $optionalColumnCount)
                    );
                }

                $columnCount = count($expectedHeaders);

                $actualHeaders = $sheet->rangeToArray(
                    'A1:'.Coordinate::stringFromColumnIndex($columnCount).'1',
                    null,
                    false,
                    false
                )[0];

                if ($actualHeaders !== $expectedHeaders) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad: :sheet',
                        [
                            'sheet' => $sheetName,
                            'field' => 'kolomstructuur',
                        ]
                    );
                }

                if ($sheet->getHighestDataColumn() !==
                    Coordinate::stringFromColumnIndex($columnCount)) {
                    throw new CatalogEditionExchangeException(
                        'Onverwacht aantal kolommen in tabblad: :sheet',
                        [
                            'sheet' => $sheetName,
                        ]
                    );
                }
            }

            // Controleer de catalogusgegevens.
            $catalogSheet = $spreadsheet->getSheetByName('Catalogus');

            // Het werkblad Catalogus mag maximaal één gegevensrij bevatten.
            if ($catalogSheet->getHighestDataRow() > 2) {
                throw new CatalogEditionExchangeException(
                    'Meerdere gegevensrijen in tabblad :sheet zijn niet toegestaan',
                    [
                        'sheet' => 'Catalogus',
                    ]
                );
            }

            // Lees de catalogusnaam uit cel A2.
            $catalogName = trim(
                (string) $catalogSheet->getCell('A2')->getValue()
            );

            // De catalogusnaam is verplicht.
            if ($catalogName === '') {
                throw new CatalogEditionExchangeException(
                    'Ontbrekende :field in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Catalogus',
                        'field' => 'name',
                    ]
                );
            }

            // De catalogusnaam mag maximaal 150 tekens bevatten.
            if (mb_strlen($catalogName) > 150) {
                throw new CatalogEditionExchangeException(
                    ':field is langer dan 150 tekens in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Catalogus',
                        'field' => 'name',
                    ]
                );
            }

            // Lees de optionele catalogusafkorting uit cel B2.
            $catalogAbbreviation = trim(
                (string) $catalogSheet->getCell('B2')->getValue()
            );

            // De catalogusafkorting mag maximaal 30 tekens bevatten.
            if (mb_strlen($catalogAbbreviation) > 30) {
                throw new CatalogEditionExchangeException(
                    ':field is langer dan 30 tekens in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Catalogus',
                        'field' => 'abbreviation',
                    ]
                );
            }

            // Lees de optionele uitgever uit cel C2.
            $catalogPublisher = trim(
                (string) $catalogSheet->getCell('C2')->getValue()
            );

            // De uitgever mag maximaal 150 tekens bevatten.
            if (mb_strlen($catalogPublisher) > 150) {
                throw new CatalogEditionExchangeException(
                    ':field is langer dan 150 tekens in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Catalogus',
                        'field' => 'publisher',
                    ]
                );
            }

            // Lees de optionele website uit cel D2.
            $catalogWebsite = trim(
                (string) $catalogSheet->getCell('D2')->getValue()
            );

            // De website mag maximaal 255 tekens bevatten.
            if (mb_strlen($catalogWebsite) > 255) {
                throw new CatalogEditionExchangeException(
                    ':field is langer dan 255 tekens in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Catalogus',
                        'field' => 'website',
                    ]
                );
            }

            // Een ingevulde website moet een geldige URL zijn.
            if (
                $catalogWebsite !== ''
                && filter_var($catalogWebsite, FILTER_VALIDATE_URL) === false
            ) {
                throw new CatalogEditionExchangeException(
                    'Ongeldige :field in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Catalogus',
                        'field' => 'website',
                    ]
                );
            }

            // Lees de optionele catalogusbeschrijving uit cel E2.
            $catalogDescription = $catalogSheet->getCell('E2')->getValue();

            // De catalogusbeschrijving moet tekst zijn wanneer deze is ingevuld.
            if (
                $catalogDescription !== null
                && $catalogDescription !== ''
                && ! is_string($catalogDescription)
            ) {
                throw new CatalogEditionExchangeException(
                    'Ongeldige :field in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Catalogus',
                        'field' => 'description',
                    ]
                );
            }

            // Controleer de verplichte naam van de cataloguseditie.
            $editionSheet = $spreadsheet->getSheetByName('Editie');

            // Het werkblad Editie mag maximaal één gegevensrij bevatten.
            if ($editionSheet->getHighestDataRow() > 2) {
                throw new CatalogEditionExchangeException(
                    'Meerdere gegevensrijen in tabblad :sheet zijn niet toegestaan',
                    [
                        'sheet' => 'Editie',
                    ]
                );
            }

            // Lees de naam van de cataloguseditie uit rij 2.
            $editionName = trim(
                (string) $editionSheet->getCell('A2')->getValue()
            );

            // De naam van de cataloguseditie is verplicht.
            if ($editionName === '') {
                throw new CatalogEditionExchangeException(
                    'Ontbrekende :field in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Editie',
                        'field' => 'edition_name',
                    ]
                );
            }

            // De naam van de cataloguseditie mag maximaal 150 tekens bevatten.
            if (mb_strlen($editionName) > 150) {
                throw new CatalogEditionExchangeException(
                    ':field is langer dan 150 tekens in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Editie',
                        'field' => 'edition_name',
                    ]
                );
            }

            // Lees het editiejaar uit cel B2.
            $editionYear = trim(
                (string) $editionSheet->getCell('B2')->getValue()
            );

            // Het editiejaar is verplicht.
            if ($editionYear === '') {
                throw new CatalogEditionExchangeException(
                    'Ontbrekende :field in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Editie',
                        'field' => 'edition_year',
                    ]
                );
            }

            // Het editiejaar moet een geheel getal zijn.
            if (! ctype_digit($editionYear)) {
                throw new CatalogEditionExchangeException(
                    'Ongeldige :field in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Editie',
                        'field' => 'edition_year',
                    ]
                );
            }

            // Het editiejaar mag maximaal 65535 zijn.
            if (strlen($editionYear) > 5 || (int) $editionYear > 65535) {
                throw new CatalogEditionExchangeException(
                    ':field is hoger dan 65535 in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Editie',
                        'field' => 'edition_year',
                    ]
                );
            }

            // Lees de publicatiedatum uit cel C2.
            $publicationDate = trim(
                (string) $editionSheet->getCell('C2')->getValue()
            );

            // De publicatiedatum is optioneel.
            // Als deze is ingevuld, moet het een geldige datum zijn in YYYY-MM-DD.
            if ($publicationDate !== '') {
                $date = \DateTimeImmutable::createFromFormat(
                    '!Y-m-d',
                    $publicationDate
                );

                $dateErrors = \DateTimeImmutable::getLastErrors();

                if (
                    ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $publicationDate)
                    || $date === false
                    || (
                        $dateErrors !== false
                        && (
                            $dateErrors['warning_count'] > 0
                            || $dateErrors['error_count'] > 0
                        )
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij 2',
                        [
                            'sheet' => 'Editie',
                            'field' => 'publication_date',
                        ]
                    );
                }
            }

            // Lees de optionele valutacode uit cel D2.
            $editionCurrency = trim(
                (string) $editionSheet->getCell('D2')->getValue()
            );

            // Een ingevulde valutacode moet uit precies drie hoofdletters bestaan.
            if (
                $editionCurrency !== ''
                && ! preg_match('/^[A-Z]{3}$/', $editionCurrency)
            ) {
                throw new CatalogEditionExchangeException(
                    'Ongeldige :field in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Editie',
                        'field' => 'currency',
                    ]
                );
            }

            // Lees de optionele opmerkingen uit cel E2.
            $editionNotes = $editionSheet->getCell('E2')->getValue();

            // Ingevulde opmerkingen moeten tekst zijn.
            if (
                $editionNotes !== null
                && ! is_string($editionNotes)
            ) {
                throw new CatalogEditionExchangeException(
                    'Ongeldige :field in tabblad :sheet, rij 2',
                    [
                        'sheet' => 'Editie',
                        'field' => 'notes',
                    ]
                );
            }

            // Controleer ontbrekende en dubbele postzegelidentificaties.
            $stampsSheet = $spreadsheet->getSheetByName('Postzegels');

            $exchangeStampIds = [];
            $stampCatalogNumbers = [];
            $stampParentReferences = [];

            for ($row = 2; $row <= $stampsSheet->getHighestDataRow(); $row++) {
                $exchangeStampId = trim(
                    (string) $stampsSheet->getCell('A'.$row)->getValue()
                );

                if ($exchangeStampId === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegels',
                            'field' => 'exchange_stamp_id',
                        ]
                    );
                }

                if (isset($exchangeStampIds[$exchangeStampId])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegels',
                            'field' => 'exchange_stamp_id',
                        ]
                    );
                }

                $exchangeStampIds[$exchangeStampId] = true;

                // Controleer de verplichte naam van de postzegel.
                $stampName = trim(
                    (string) $stampsSheet->getCell('G'.$row)->getValue()
                );

                if ($stampName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegels',
                            'field' => 'name',
                        ]
                    );
                }

                // De postzegelnaam mag maximaal 200 tekens bevatten.
                if (mb_strlen($stampName) > 200) {
                    throw new CatalogEditionExchangeException(
                        ':field is langer dan 200 tekens in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegels',
                            'field' => 'name',
                        ]
                    );
                }

                // Controleer het verplichte uitgiftejaar van de postzegel.
                $stampIssueYear = trim(
                    (string) $stampsSheet->getCell('I'.$row)->getValue()
                );

                if ($stampIssueYear === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegels',
                            'field' => 'issue_year',
                        ]
                    );
                }

                // Controleer of het uitgiftejaar een geldig geheel getal is.
                if (! ctype_digit($stampIssueYear)) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegels',
                            'field' => 'issue_year',
                        ]
                    );
                }

                // Het uitgiftejaar mag niet hoger zijn dan 65535.
                if (
                    strlen($stampIssueYear) > 5 ||
                    (int) $stampIssueYear > 65535
                ) {
                    throw new CatalogEditionExchangeException(
                        ':field is hoger dan 65535 in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegels',
                            'field' => 'issue_year',
                        ]
                    );
                }

                // Lees de optionele uitgiftedatum van de postzegel.
                $stampIssueDate = trim(
                    (string) $stampsSheet->getCell('J'.$row)->getValue()
                );

                // Een ingevulde uitgiftedatum moet geldig zijn in YYYY-MM-DD.
                if ($stampIssueDate !== '') {
                    $date = \DateTimeImmutable::createFromFormat(
                        '!Y-m-d',
                        $stampIssueDate
                    );

                    $dateErrors = \DateTimeImmutable::getLastErrors();

                    if (
                        ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $stampIssueDate)
                        || $date === false
                        || (
                            $dateErrors !== false
                            && (
                                $dateErrors['warning_count'] > 0
                                || $dateErrors['error_count'] > 0
                            )
                        )
                    ) {
                        throw new CatalogEditionExchangeException(
                            'Ongeldige :field in tabblad :sheet, rij :row',
                            [
                                'row' => $row,
                                'sheet' => 'Postzegels',
                                'field' => 'issue_date',
                            ]
                        );
                    }
                }

                // Lees de optionele nominale waarde als tekst.
                // Historische waarden zoals 7½, 12½ en 1½ zijn toegestaan.
                $stampFaceValue = trim(
                    (string) $stampsSheet->getCell('K'.$row)->getValue()
                );

                // De nominale waarde mag maximaal 50 tekens bevatten.
                if (mb_strlen($stampFaceValue) > 50) {
                    throw new CatalogEditionExchangeException(
                        ':field is langer dan 50 tekens in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegels',
                            'field' => 'face_value',
                        ]
                    );
                }

                // Bewaar het catalogusnummer van deze postzegel.
                $stampCatalogNumbers[$exchangeStampId] = trim(
                    (string) $stampsSheet->getCell('C'.$row)->getValue()
                );

                // Bewaar eventuele verwijzingen naar bovenliggende postzegels.
                $parentExchangeStampId = trim(
                    (string) $stampsSheet->getCell('B'.$row)->getValue()
                );

                if ($parentExchangeStampId !== '') {
                    $stampParentReferences[$exchangeStampId] = $parentExchangeStampId;
                }
            }

            // Controleer interne verwijzingen naar bovenliggende postzegels.
            foreach ($stampParentReferences as $exchangeStampId => $parentExchangeStampId) {

                // Controleer of de bovenliggende postzegel bestaat.
                if (! isset($exchangeStampIds[$parentExchangeStampId])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende parent_exchange_stamp_id voor exchange_stamp_id :value in tabblad :sheet',
                        [
                            'value' => $exchangeStampId,
                            'sheet' => 'Postzegels',
                        ]
                    );
                }

                // Een postzegel mag niet zijn eigen bovenliggende postzegel zijn.
                if ((string) $exchangeStampId === (string) $parentExchangeStampId) {
                    throw new CatalogEditionExchangeException(
                        'Postzegel :value kan niet zijn eigen bovenliggende postzegel zijn.',
                        [
                            'value' => $exchangeStampId,
                        ]
                    );
                }
            }

            // Controleer op circulaire ouder-kindrelaties binnen Postzegels.
            foreach ($stampParentReferences as $exchangeStampId => $parentExchangeStampId) {

                $visitedStampIds = [];
                $currentStampId = (string) $exchangeStampId;

                // Volg de ouderverwijzingen totdat er geen bovenliggende postzegel meer is.
                while (isset($stampParentReferences[$currentStampId])) {

                    // Een eerder bezochte postzegel betekent dat er een cirkel bestaat.
                    if (isset($visitedStampIds[$currentStampId])) {
                        throw new CatalogEditionExchangeException(
                            'Circulaire ouder-kindrelatie gevonden voor exchange_stamp_id :value in tabblad :sheet',
                            [
                                'value' => $exchangeStampId,
                                'sheet' => 'Postzegels',
                            ]
                        );
                    }

                    // Registreer de huidige postzegel.
                    $visitedStampIds[$currentStampId] = true;

                    // Ga naar de bovenliggende postzegel.
                    $currentStampId = (string) $stampParentReferences[$currentStampId];
                }
            }

            // Controleer verwijzingen naar bovenliggende en onderliggende postzegels.
            $parentStampsSheet = $spreadsheet->getSheetByName('BovenliggendePostzegels');

            $parentChildRelations = [];
            $childParentRelations = [];

            // Houd bij welke externe bovenliggende postzegels in Excel voorkomen.
            $externalParentStampIds = [];

            // Houd de serieverwijzingen van externe bovenliggende postzegels bij.
            $parentStampSeriesReferences = [];

            for ($row = 2; $row <= $parentStampsSheet->getHighestDataRow(); $row++) {

                // Controleer de identificatie van de bovenliggende postzegel.
                $parentExchangeId = trim(
                    (string) $parentStampsSheet->getCell('A'.$row)->getValue()
                );

                if ($parentExchangeId === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'BovenliggendePostzegels',
                            'field' => 'parent_exchange_id',
                        ]
                    );
                }

                // Lees de optionele nominale waarde als tekst.
                // Historische waarden zoals 7½, 12½ en 1½ zijn toegestaan.
                $parentFaceValue = trim(
                    (string) $parentStampsSheet->getCell('I'.$row)->getValue()
                );

                // De nominale waarde mag maximaal 50 tekens bevatten.
                if (mb_strlen($parentFaceValue) > 50) {
                    throw new CatalogEditionExchangeException(
                        ':field is langer dan 50 tekens in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'BovenliggendePostzegels',
                            'field' => 'face_value',
                        ]
                    );
                }

                // Lees de optionele identificatie van de postzegelserie.
                $parentSeriesExchangeId = trim(
                    (string) $parentStampsSheet->getCell('O'.$row)->getValue()
                );

                // Controleer of dezelfde hoofdpostzegel tegenstrijdige serieverwijzingen heeft.
                if (
                    isset($parentStampSeriesReferences[$parentExchangeId]) &&
                    $parentStampSeriesReferences[$parentExchangeId]['series_id'] !== $parentSeriesExchangeId
                ) {
                    throw new CatalogEditionExchangeException(
                        'Tegenstrijdige exchange_series_id voor parent_exchange_id :value in tabblad :sheet, rij :row',
                        [
                            'value' => $parentExchangeId,
                            'row' => $row,
                            'sheet' => 'BovenliggendePostzegels',
                        ]
                    );
                }

                // Registreer de serieverwijzing en het oorspronkelijke Excel-rijnummer.
                if (! isset($parentStampSeriesReferences[$parentExchangeId])) {
                    $parentStampSeriesReferences[$parentExchangeId] = [
                        'series_id' => $parentSeriesExchangeId,
                        'row' => $row,
                    ];
                }

                // Controleer de identificatie van de onderliggende postzegel.
                $childExchangeStampId = trim(
                    (string) $parentStampsSheet->getCell('B'.$row)->getValue()
                );

                if ($childExchangeStampId === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'BovenliggendePostzegels',
                            'field' => 'child_exchange_stamp_id',
                        ]
                    );
                }

                // Controleer of de onderliggende postzegel bestaat.
                if (! isset($exchangeStampIds[$childExchangeStampId])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'BovenliggendePostzegels',
                            'field' => 'child_exchange_stamp_id',
                        ]
                    );
                }

                // Voorkom tegenstrijdige ouderverwijzingen tussen beide tabbladen.
                if (isset($stampParentReferences[$childExchangeStampId])) {
                    throw new CatalogEditionExchangeException(
                        'Tegenstrijdige ouderverwijzing voor child_exchange_stamp_id in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'BovenliggendePostzegels',
                        ]
                    );
                }

                // Controleer of dezelfde ouder-kindkoppeling al bestaat.
                if (isset($parentChildRelations[$parentExchangeId][$childExchangeStampId])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele ouder-kindkoppeling in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'BovenliggendePostzegels',
                        ]
                    );
                }

                // Controleer of de onderliggende postzegel al een andere ouder heeft.
                if (isset($childParentRelations[$childExchangeStampId])) {
                    throw new CatalogEditionExchangeException(
                        'Meerdere bovenliggende postzegels voor dezelfde child_exchange_stamp_id in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'BovenliggendePostzegels',
                        ]
                    );
                }

                // Registreer de geldige koppelingen.
                $parentChildRelations[$parentExchangeId][$childExchangeStampId] = true;
                $childParentRelations[$childExchangeStampId] = $parentExchangeId;

                // Registreer de identificatie voor de validatie van postzegelvertalingen.
                $externalParentStampIds[$parentExchangeId] = true;
            }

            // Controleer de vertalingen van de postzegels.
            $stampTranslationsSheet = $spreadsheet->getSheetByName('Postzegelvertalingen');

            $seenStampTranslations = [];

            for ($row = 2; $row <= $stampTranslationsSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van de postzegel.
                $translationStampId = trim(
                    (string) $stampTranslationsSheet->getCell('A'.$row)->getValue()
                );

                // De identificatie moet verwijzen naar een postzegel uit de editie
                // of naar een externe bovenliggende postzegel.
                if (
                    $translationStampId === '' ||
                    (
                        ! isset($exchangeStampIds[$translationStampId]) &&
                        ! isset($externalParentStampIds[$translationStampId])
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationStampId,
                            'row' => $row,
                            'sheet' => 'Postzegelvertalingen',
                            'field' => 'exchange_stamp_id',
                        ]
                    );
                }

                // Lees het catalogusnummer van de postzegelvertaling.
                $translationCatalogNumber = trim(
                    (string) $stampTranslationsSheet->getCell('B'.$row)->getValue()
                );

                // Controleer of het om een externe bovenliggende postzegel gaat.
                $isExternalParentStamp = isset(
                    $externalParentStampIds[$translationStampId]
                );

                // Externe bovenliggende postzegels hebben geen catalogusnummer.
                // Gewone postzegels moeten hun oorspronkelijke catalogusnummer behouden.
                $expectedCatalogNumber = $isExternalParentStamp
                    ? ''
                    : $stampCatalogNumbers[$translationStampId];

                if ($translationCatalogNumber !== $expectedCatalogNumber) {
                    throw new CatalogEditionExchangeException(
                        'Afwijkend catalog_number voor exchange_stamp_id :value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationStampId,
                            'row' => $row,
                            'sheet' => 'Postzegelvertalingen',
                        ]
                    );
                }

                // Controleer de taalcode van de postzegelvertaling.
                $stampTranslationLocale = trim(
                    (string) $stampTranslationsSheet->getCell('C'.$row)->getValue()
                );

                // Alleen de vijf ondersteunde talen zijn toegestaan.
                if (
                    ! in_array(
                        $stampTranslationLocale,
                        ['nl', 'en', 'de', 'fr', 'es'],
                        true
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $stampTranslationLocale,
                            'row' => $row,
                            'sheet' => 'Postzegelvertalingen',
                            'field' => 'locale',
                        ]
                    );
                }

                // Controleer of deze postzegelvertaling al voorkomt.
                $stampTranslationKey = $translationStampId.'|'.$stampTranslationLocale;

                if (isset($seenStampTranslations[$stampTranslationKey])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele postzegelvertaling voor exchange_stamp_id :value en locale :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationStampId,
                            'other_value' => $stampTranslationLocale,
                            'row' => $row,
                            'sheet' => 'Postzegelvertalingen',
                        ]
                    );
                }

                $seenStampTranslations[$stampTranslationKey] = true;

                // Controleer de vertaalde naam van de postzegel.
                $stampTranslationName = trim(
                    (string) $stampTranslationsSheet->getCell('D'.$row)->getValue()
                );

                // De vertaalde naam is verplicht.
                if ($stampTranslationName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegelvertalingen',
                            'field' => 'name',
                        ]
                    );
                }

                // Controleer de optionele vertaalde beschrijving.
                $stampTranslationDescription = $stampTranslationsSheet
                    ->getCell('E'.$row)
                    ->getValue();

                // Alleen tekst of een lege waarde is toegestaan.
                if (
                    $stampTranslationDescription !== null &&
                    ! is_string($stampTranslationDescription)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegelvertalingen',
                            'field' => 'description',
                        ]
                    );
                }
            }

            // Controleer de thema's.
            $themesSheet = $spreadsheet->getSheetByName('Themas');

            $availableThemeSlugs = [];

            for ($row = 2; $row <= $themesSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van het thema.
                $themeSlug = trim(
                    (string) $themesSheet->getCell('A'.$row)->getValue()
                );

                // Een thema moet een identificatie hebben.
                if ($themeSlug === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Themas',
                            'field' => 'theme_slug',
                        ]
                    );
                }

                // Een theme_slug mag maar één keer voorkomen.
                if (isset($availableThemeSlugs[$themeSlug])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $themeSlug,
                            'row' => $row,
                            'sheet' => 'Themas',
                            'field' => 'theme_slug',
                        ]
                    );
                }

                // Registreer het thema voor latere controles.
                $availableThemeSlugs[$themeSlug] = true;

                // Controleer de naam van het thema.
                $themeName = trim(
                    (string) $themesSheet->getCell('B'.$row)->getValue()
                );

                // De naam van het thema is verplicht.
                if ($themeName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Themas',
                            'field' => 'name',
                        ]
                    );
                }

                // Controleer de optionele beschrijving van het thema.
                $themeDescription = $themesSheet
                    ->getCell('C'.$row)
                    ->getValue();

                // Alleen tekst of een lege waarde is toegestaan.
                if (
                    $themeDescription !== null &&
                    ! is_string($themeDescription)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Themas',
                            'field' => 'description',
                        ]
                    );
                }
            }

            // Controleer de vertalingen van de thema's.
            $themeTranslationsSheet = $spreadsheet->getSheetByName('Themavertalingen');

            $seenThemeTranslations = [];

            for ($row = 2; $row <= $themeTranslationsSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van het thema.
                $translationThemeSlug = trim(
                    (string) $themeTranslationsSheet->getCell('A'.$row)->getValue()
                );

                // De identificatie moet verwijzen naar een bestaand thema.
                if (
                    $translationThemeSlug === '' ||
                    ! isset($availableThemeSlugs[$translationThemeSlug])
                ) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationThemeSlug,
                            'row' => $row,
                            'sheet' => 'Themavertalingen',
                            'field' => 'theme_slug',
                        ]
                    );
                }

                // Controleer de taalcode van de themavertaling.
                $themeTranslationLocale = trim(
                    (string) $themeTranslationsSheet->getCell('B'.$row)->getValue()
                );

                // Alleen de vijf ondersteunde talen zijn toegestaan.
                if (
                    ! in_array(
                        $themeTranslationLocale,
                        ['nl', 'en', 'de', 'fr', 'es'],
                        true
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $themeTranslationLocale,
                            'row' => $row,
                            'sheet' => 'Themavertalingen',
                            'field' => 'locale',
                        ]
                    );
                }

                // Controleer of deze themavertaling al voorkomt.
                $themeTranslationKey = $translationThemeSlug.'|'.$themeTranslationLocale;

                if (isset($seenThemeTranslations[$themeTranslationKey])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele themavertaling voor theme_slug :value en locale :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationThemeSlug,
                            'other_value' => $themeTranslationLocale,
                            'row' => $row,
                            'sheet' => 'Themavertalingen',
                        ]
                    );
                }

                // Registreer de combinatie van thema en taal.
                $seenThemeTranslations[$themeTranslationKey] = true;

                // Controleer de vertaalde naam van het thema.
                $themeTranslationName = trim(
                    (string) $themeTranslationsSheet->getCell('C'.$row)->getValue()
                );

                // De vertaalde naam is verplicht.
                if ($themeTranslationName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Themavertalingen',
                            'field' => 'name',
                        ]
                    );
                }

                // Controleer de optionele beschrijving van de themavertaling.
                $themeTranslationDescription = $themeTranslationsSheet
                    ->getCell('D'.$row)
                    ->getValue();

                // Alleen tekst of een lege waarde is toegestaan.
                if (
                    $themeTranslationDescription !== null &&
                    ! is_string($themeTranslationDescription)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Themavertalingen',
                            'field' => 'description',
                        ]
                    );
                }
            }

            // Controleer de koppelingen tussen postzegels en thema's.
            $stampThemesSheet = $spreadsheet->getSheetByName('Postzegelthemas');

            $seenStampThemes = [];

            for ($row = 2; $row <= $stampThemesSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van de postzegel.
                $stampThemeExchangeId = trim(
                    (string) $stampThemesSheet->getCell('A'.$row)->getValue()
                );

                // De identificatie moet verwijzen naar een postzegel uit de editie
                // of naar een externe bovenliggende postzegel.
                if (
                    $stampThemeExchangeId === '' ||
                    (
                        ! isset($exchangeStampIds[$stampThemeExchangeId]) &&
                        ! isset($externalParentStampIds[$stampThemeExchangeId])
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $stampThemeExchangeId,
                            'row' => $row,
                            'sheet' => 'Postzegelthemas',
                            'field' => 'exchange_stamp_id',
                        ]
                    );
                }
                // Lees de identificatie van het thema.
                $stampThemeSlug = trim(
                    (string) $stampThemesSheet->getCell('B'.$row)->getValue()
                );

                // De identificatie moet verwijzen naar een bestaand thema.
                if (
                    $stampThemeSlug === '' ||
                    ! isset($availableThemeSlugs[$stampThemeSlug])
                ) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $stampThemeSlug,
                            'row' => $row,
                            'sheet' => 'Postzegelthemas',
                            'field' => 'theme_slug',
                        ]
                    );
                }

                // Controleer of deze postzegel-themakoppeling al voorkomt.
                $stampThemeKey = $stampThemeExchangeId.'|'.$stampThemeSlug;

                if (isset($seenStampThemes[$stampThemeKey])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele postzegel-themakoppeling voor exchange_stamp_id :value en theme_slug :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $stampThemeExchangeId,
                            'other_value' => $stampThemeSlug,
                            'row' => $row,
                            'sheet' => 'Postzegelthemas',
                        ]
                    );
                }

                // Registreer de combinatie van postzegel en thema.
                $seenStampThemes[$stampThemeKey] = true;
            }

            // Verzamel de beschikbare waarderingscategorieën.
            $conditionsSheet = $spreadsheet->getSheetByName('Waarderingscategorieen');

            $availableConditionSlugs = [];

            for ($row = 2; $row <= $conditionsSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van de waarderingscategorie.
                $conditionSlug = trim(
                    (string) $conditionsSheet->getCell('A'.$row)->getValue()
                );

                // Een waarderingscategorie moet een identificatie hebben.
                if ($conditionSlug === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingscategorieen',
                            'field' => 'condition_slug',
                        ]
                    );
                }

                // Dezelfde waarderingscategorie mag niet meerdere keren voorkomen.
                if (isset($availableConditionSlugs[$conditionSlug])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingscategorieen',
                            'field' => 'condition_slug',
                        ]
                    );
                }

                // Registreer de beschikbare waarderingscategorie.
                $availableConditionSlugs[$conditionSlug] = true;
            }

            // Controleer de vertalingen van de waarderingscategorieën.
            $conditionTranslationsSheet = $spreadsheet->getSheetByName('Waarderingsvertalingen');

            $seenConditionTranslations = [];

            for ($row = 2; $row <= $conditionTranslationsSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van de waarderingscategorie.
                $translationConditionSlug = trim(
                    (string) $conditionTranslationsSheet->getCell('A'.$row)->getValue()
                );

                // De identificatie moet verwijzen naar een bestaande waarderingscategorie.
                if (
                    $translationConditionSlug === '' ||
                    ! isset($availableConditionSlugs[$translationConditionSlug])
                ) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationConditionSlug,
                            'row' => $row,
                            'sheet' => 'Waarderingsvertalingen',
                            'field' => 'condition_slug',
                        ]
                    );
                }

                // Controleer de taalcode van de waarderingsvertaling.
                $conditionTranslationLocale = trim(
                    (string) $conditionTranslationsSheet->getCell('B'.$row)->getValue()
                );

                // Alleen de vijf ondersteunde talen zijn toegestaan.
                if (
                    ! in_array(
                        $conditionTranslationLocale,
                        ['nl', 'en', 'de', 'fr', 'es'],
                        true
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $conditionTranslationLocale,
                            'row' => $row,
                            'sheet' => 'Waarderingsvertalingen',
                            'field' => 'locale',
                        ]
                    );
                }

                // Controleer of deze waarderingsvertaling al voorkomt.
                $conditionTranslationKey = $translationConditionSlug.'|'.$conditionTranslationLocale;

                if (isset($seenConditionTranslations[$conditionTranslationKey])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele waarderingsvertaling voor condition_slug :value en locale :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationConditionSlug,
                            'other_value' => $conditionTranslationLocale,
                            'row' => $row,
                            'sheet' => 'Waarderingsvertalingen',
                        ]
                    );
                }

                // Registreer de combinatie van waarderingscategorie en taal.
                $seenConditionTranslations[$conditionTranslationKey] = true;

                // Controleer de vertaalde naam van de waarderingscategorie.
                $conditionTranslationName = trim(
                    (string) $conditionTranslationsSheet->getCell('C'.$row)->getValue()
                );

                // De vertaalde naam is verplicht.
                if ($conditionTranslationName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingsvertalingen',
                            'field' => 'name',
                        ]
                    );
                }

                // Controleer de optionele beschrijving van de waarderingscategorie.
                $conditionTranslationDescription = $conditionTranslationsSheet
                    ->getCell('D'.$row)
                    ->getValue();

                // Een ingevulde beschrijving moet tekst zijn.
                if (
                    $conditionTranslationDescription !== null &&
                    ! is_string($conditionTranslationDescription)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingsvertalingen',
                            'field' => 'description',
                        ]
                    );
                }
            }

            // Verzamel de beschikbare landen en bijbehorende ISO-codes.
            $countriesSheet = $spreadsheet->getSheetByName('Landen');

            $availableCountrySlugs = [];

            for ($row = 2; $row <= $countriesSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van het land.
                $countrySlug = trim(
                    (string) $countriesSheet->getCell('G'.$row)->getValue()
                );

                // Lees de naam van het land.
                $countryName = trim(
                    (string) $countriesSheet->getCell('A'.$row)->getValue()
                );

                // Een land moet een naam hebben.
                if ($countryName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'name',
                        ]
                    );
                }

                // Een landnaam mag maximaal 100 tekens bevatten.
                if (mb_strlen($countryName) > 100) {
                    throw new CatalogEditionExchangeException(
                        'Te lange :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'name',
                        ]
                    );
                }

                // Lees het type land of gebied.
                $entityType = trim(
                    (string) $countriesSheet->getCell('C'.$row)->getValue()
                );

                // Toegestane typen landen en gebieden.
                $allowedEntityTypes = [
                    'country',
                    'historical_state',
                    'territory',
                    'colonial_territory',
                    'other_issuer',
                ];

                // Controleer of het type is ingevuld en toegestaan.
                if (! in_array($entityType, $allowedEntityTypes, true)) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'entity_type',
                        ]
                    );
                }

                // Een land moet een unieke identificatie hebben.
                if ($countrySlug === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'country_slug',
                        ]
                    );
                }

                // Een landidentificatie mag maximaal 120 tekens bevatten.
                if (mb_strlen($countrySlug) > 120) {
                    throw new CatalogEditionExchangeException(
                        'Te lange :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'country_slug',
                        ]
                    );
                }

                // Controleer of de landidentificatie al voorkomt.
                if (isset($availableCountrySlugs[$countrySlug])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'country_slug',
                        ]
                    );
                }

                // Lees de ISO-code van het land.
                $countryIsoCode = trim(
                    (string) $countriesSheet->getCell('B'.$row)->getValue()
                );

                // Lees het beginjaar en eindjaar van het land.
                $startYear = trim(
                    (string) $countriesSheet->getCell('D'.$row)->getValue()
                );

                $endYear = trim(
                    (string) $countriesSheet->getCell('E'.$row)->getValue()
                );

                // Controleer het beginjaar wanneer dit is ingevuld.
                if ($startYear !== '' && (
                    ! ctype_digit($startYear) ||
                    (int) $startYear > 9999
                )) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldig :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'start_year',
                        ]
                    );
                }

                // Controleer het eindjaar wanneer dit is ingevuld.
                if ($endYear !== '' && (
                    ! ctype_digit($endYear) ||
                    (int) $endYear > 9999
                )) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldig :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'end_year',
                        ]
                    );
                }

                // Het eindjaar mag niet vóór het beginjaar liggen.
                if (
                    $startYear !== '' &&
                    $endYear !== '' &&
                    (int) $endYear < (int) $startYear
                ) {
                    throw new CatalogEditionExchangeException(
                        'end_year ligt vóór start_year in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                        ]
                    );
                }

                // Lees de actieve status van het land.
                $isActive = $countriesSheet->getCell('F'.$row)->getValue();

                // Alleen de numerieke waarden 0 en 1 zijn toegestaan.
                if (! in_array($isActive, [0, 1], true)) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'is_active',
                        ]
                    );
                }

                // Lees de beschrijving van het land.
                $description = $countriesSheet->getCell('H'.$row)->getValue();

                // Een beschrijving is optioneel, maar moet tekst bevatten wanneer ingevuld.
                if ($description !== null && ! is_string($description)) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'description',
                        ]
                    );
                }

                // Een ISO-code is optioneel, maar mag maximaal 3 tekens bevatten.
                if ($countryIsoCode !== '' && mb_strlen($countryIsoCode) > 3) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landen',
                            'field' => 'country_iso_code',
                        ]
                    );
                }

                // Registreer het land met de bijbehorende ISO-code.
                $availableCountrySlugs[$countrySlug] = $countryIsoCode;
            }

            // Controleer de landidentificaties in het tabblad Landvertalingen.
            $countryTranslationsSheet = $spreadsheet->getSheetByName('Landvertalingen');

            $seenCountryTranslations = [];

            for ($row = 2; $row <= $countryTranslationsSheet->getHighestDataRow(); $row++) {

                // Lees de landidentificatie van de vertaling.
                $countrySlug = trim(
                    (string) $countryTranslationsSheet->getCell('A'.$row)->getValue()
                );

                // Iedere landvertaling moet een landidentificatie hebben.
                if ($countrySlug === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landvertalingen',
                            'field' => 'country_slug',
                        ]
                    );
                }

                // Controleer of het land voorkomt in het tabblad Landen.
                if (! isset($availableCountrySlugs[$countrySlug])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $countrySlug,
                            'row' => $row,
                            'sheet' => 'Landvertalingen',
                            'field' => 'country_slug',
                        ]
                    );
                }

                // Lees de ISO-code van de landvertaling.
                $countryIsoCode = trim(
                    (string) $countryTranslationsSheet->getCell('B'.$row)->getValue()
                );

                // Haal de verwachte ISO-code op uit het tabblad Landen.
                $expectedIsoCode = $availableCountrySlugs[$countrySlug];

                // De ISO-code moet overeenkomen met die van het bijbehorende land.
                if ($countryIsoCode !== $expectedIsoCode) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field :value voor country_slug :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $countryIsoCode,
                            'other_value' => $countrySlug,
                            'row' => $row,
                            'sheet' => 'Landvertalingen',
                            'field' => 'country_iso_code',
                        ]
                    );
                }

                // Lees de taalcode van de landvertaling.
                $locale = trim(
                    (string) $countryTranslationsSheet->getCell('C'.$row)->getValue()
                );

                // Toegestane talen voor landvertalingen.
                $allowedLocales = ['nl', 'en', 'de', 'fr', 'es'];

                // Iedere landvertaling moet een geldige taalcode hebben.
                if (! in_array($locale, $allowedLocales, true)) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $locale,
                            'row' => $row,
                            'sheet' => 'Landvertalingen',
                            'field' => 'locale',
                        ]
                    );
                }

                // Maak een unieke sleutel voor de combinatie van land en taal.
                $translationKey = $countrySlug.'|'.$locale;

                // Controleer of deze landvertaling al voorkomt.
                if (isset($seenCountryTranslations[$translationKey])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele combinatie country_slug :value en locale :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $countrySlug,
                            'other_value' => $locale,
                            'row' => $row,
                            'sheet' => 'Landvertalingen',
                        ]
                    );
                }

                // Registreer de combinatie van land en taal.
                $seenCountryTranslations[$translationKey] = true;

                // Lees de vertaalde naam van het land.
                $translatedName = trim(
                    (string) $countryTranslationsSheet->getCell('D'.$row)->getValue()
                );

                // Iedere landvertaling moet een naam bevatten.
                if ($translatedName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landvertalingen',
                            'field' => 'name',
                        ]
                    );
                }

                // Een vertaalde landnaam mag maximaal 100 tekens bevatten.
                if (mb_strlen($translatedName) > 100) {
                    throw new CatalogEditionExchangeException(
                        'Te lange :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landvertalingen',
                            'field' => 'name',
                        ]
                    );
                }

                // Lees de beschrijving van de landvertaling.
                $translatedDescription = $countryTranslationsSheet
                    ->getCell('E'.$row)
                    ->getValue();

                // Een beschrijving is optioneel, maar moet tekst zijn wanneer ingevuld.
                if ($translatedDescription !== null && ! is_string($translatedDescription)) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Landvertalingen',
                            'field' => 'description',
                        ]
                    );
                }
            }

            // Controleer de identificaties van de postzegelseries.
            $stampSeriesSheet = $spreadsheet->getSheetByName('Postzegelseries');

            $availableSeriesIds = [];

            for ($row = 2; $row <= $stampSeriesSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van de postzegelserie.
                $exchangeSeriesId = trim(
                    (string) $stampSeriesSheet->getCell('A'.$row)->getValue()
                );

                // Een serie moet een positief geheel getal als identificatie hebben.
                if (
                    $exchangeSeriesId === '' ||
                    ! ctype_digit($exchangeSeriesId) ||
                    (int) $exchangeSeriesId < 1
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegelseries',
                            'field' => 'exchange_series_id',
                        ]
                    );
                }

                // Controleer of de serie-identificatie al voorkomt.
                if (isset($availableSeriesIds[$exchangeSeriesId])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $exchangeSeriesId,
                            'row' => $row,
                            'sheet' => 'Postzegelseries',
                            'field' => 'exchange_series_id',
                        ]
                    );
                }

                // Registreer de beschikbare postzegelserie.
                $availableSeriesIds[$exchangeSeriesId] = true;

                // Lees de landidentificatie van de postzegelserie.
                $seriesCountrySlug = trim(
                    (string) $stampSeriesSheet->getCell('B'.$row)->getValue()
                );

                // Iedere postzegelserie moet aan een land gekoppeld zijn.
                if ($seriesCountrySlug === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegelseries',
                            'field' => 'country_slug',
                        ]
                    );
                }

                // Controleer of het land voorkomt in het tabblad Landen.
                if (! isset($availableCountrySlugs[$seriesCountrySlug])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $seriesCountrySlug,
                            'row' => $row,
                            'sheet' => 'Postzegelseries',
                            'field' => 'country_slug',
                        ]
                    );
                }

                // Lees de ISO-code van het land van de postzegelserie.
                $seriesCountryIsoCode = trim(
                    (string) $stampSeriesSheet->getCell('C'.$row)->getValue()
                );

                // Haal de verwachte ISO-code op uit het tabblad Landen.
                $expectedSeriesCountryIsoCode = $availableCountrySlugs[$seriesCountrySlug];

                // De ISO-code moet overeenkomen met die van het gekoppelde land.
                if ($seriesCountryIsoCode !== $expectedSeriesCountryIsoCode) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field :value voor country_slug :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $seriesCountryIsoCode,
                            'other_value' => $seriesCountrySlug,
                            'row' => $row,
                            'sheet' => 'Postzegelseries',
                            'field' => 'country_iso_code',
                        ]
                    );
                }

                // Lees de naam van de postzegelserie.
                $seriesName = trim(
                    (string) $stampSeriesSheet->getCell('D'.$row)->getValue()
                );

                // Iedere postzegelserie moet een naam bevatten.
                if ($seriesName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegelseries',
                            'field' => 'name',
                        ]
                    );
                }

                // Lees het uitgiftejaar van de postzegelserie.
                $seriesIssueYear = trim(
                    (string) $stampSeriesSheet->getCell('E'.$row)->getValue()
                );

                // Het uitgiftejaar is optioneel, maar moet een geheel getal
                // tussen 0 en 9999 zijn wanneer het is ingevuld.
                if (
                    $seriesIssueYear !== '' &&
                    (
                        ! ctype_digit($seriesIssueYear) ||
                        (int) $seriesIssueYear > 9999
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegelseries',
                            'field' => 'issue_year',
                        ]
                    );
                }

                // Controleer de optionele beschrijving van de postzegelserie.
                $seriesDescription = $stampSeriesSheet->getCell('F'.$row)->getValue();

                if (
                    $seriesDescription !== null &&
                    ! is_string($seriesDescription)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Postzegelseries',
                            'field' => 'description',
                        ]
                    );
                }
            }

            // Controleer de serieverwijzingen van externe bovenliggende postzegels.
            foreach ($parentStampSeriesReferences as $reference) {
                $parentSeriesExchangeId = $reference['series_id'];

                // Een bovenliggende postzegel hoeft niet aan een serie gekoppeld te zijn.
                if ($parentSeriesExchangeId === '') {
                    continue;
                }

                // Een ingevulde serie-identificatie moet voorkomen in Postzegelseries.
                if (! isset($availableSeriesIds[$parentSeriesExchangeId])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $parentSeriesExchangeId,
                            'row' => $reference['row'],
                            'sheet' => 'BovenliggendePostzegels',
                            'field' => 'exchange_series_id',
                        ]
                    );
                }
            }

            // Controleer de vertalingen van de postzegelseries.
            $seriesTranslationsSheet = $spreadsheet->getSheetByName('Serievertalingen');

            $seenSeriesTranslations = [];

            for ($row = 2; $row <= $seriesTranslationsSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van de postzegelserie.
                $translationSeriesId = trim(
                    (string) $seriesTranslationsSheet->getCell('A'.$row)->getValue()
                );

                // De identificatie moet verwijzen naar een bestaande serie.
                if (
                    $translationSeriesId === '' ||
                    ! isset($availableSeriesIds[$translationSeriesId])
                ) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationSeriesId,
                            'row' => $row,
                            'sheet' => 'Serievertalingen',
                            'field' => 'exchange_series_id',
                        ]
                    );
                }

                // Controleer de taalcode van de serievertaling.
                $seriesTranslationLocale = trim(
                    (string) $seriesTranslationsSheet->getCell('B'.$row)->getValue()
                );

                // Alleen de vijf ondersteunde talen zijn toegestaan.
                if (
                    ! in_array(
                        $seriesTranslationLocale,
                        ['nl', 'en', 'de', 'fr', 'es'],
                        true
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $seriesTranslationLocale,
                            'row' => $row,
                            'sheet' => 'Serievertalingen',
                            'field' => 'locale',
                        ]
                    );
                }

                // Controleer of deze serievertaling al voorkomt.
                $seriesTranslationKey = $translationSeriesId.'|'.$seriesTranslationLocale;

                if (isset($seenSeriesTranslations[$seriesTranslationKey])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele serievertaling voor exchange_series_id :value en locale :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $translationSeriesId,
                            'other_value' => $seriesTranslationLocale,
                            'row' => $row,
                            'sheet' => 'Serievertalingen',
                        ]
                    );
                }

                $seenSeriesTranslations[$seriesTranslationKey] = true;

                // Controleer de vertaalde naam van de postzegelserie.
                $seriesTranslationName = trim(
                    (string) $seriesTranslationsSheet->getCell('C'.$row)->getValue()
                );

                // De vertaalde naam is verplicht.
                if ($seriesTranslationName === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Serievertalingen',
                            'field' => 'name',
                        ]
                    );
                }

                // Controleer de optionele vertaalde beschrijving.
                $seriesTranslationDescription = $seriesTranslationsSheet
                    ->getCell('D'.$row)
                    ->getValue();

                if (
                    $seriesTranslationDescription !== null &&
                    ! is_string($seriesTranslationDescription)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Serievertalingen',
                            'field' => 'description',
                        ]
                    );
                }
            }

            // Controleer de waarderingscategorieën in de waarderingsregels.
            $conditionRulesSheet = $spreadsheet->getSheetByName('Waarderingsregels');

            for ($row = 2; $row <= $conditionRulesSheet->getHighestDataRow(); $row++) {

                // Lees de landidentificatie van de waarderingsregel.
                $countrySlug = trim(
                    (string) $conditionRulesSheet->getCell('A'.$row)->getValue()
                );

                // Controleer of een ingevuld land bestaat.
                if ($countrySlug !== '' && ! isset($availableCountrySlugs[$countrySlug])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $countrySlug,
                            'row' => $row,
                            'sheet' => 'Waarderingsregels',
                            'field' => 'country_slug',
                        ]
                    );
                }

                // Lees de ISO-code van de waarderingsregel.
                $countryIsoCode = trim(
                    (string) $conditionRulesSheet->getCell('B'.$row)->getValue()
                );

                // Een algemene waarderingsregel mag geen landgebonden ISO-code hebben.
                if ($countrySlug === '' && $countryIsoCode !== '') {
                    throw new CatalogEditionExchangeException(
                        'country_iso_code zonder country_slug in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingsregels',
                        ]
                    );
                }

                // Controleer of de ISO-code overeenkomt met het geselecteerde land.
                if ($countrySlug !== '') {

                    $expectedIsoCode = $availableCountrySlugs[$countrySlug];

                    if ($countryIsoCode !== $expectedIsoCode) {
                        throw new CatalogEditionExchangeException(
                            'Ongeldige :field :value voor country_slug :other_value in tabblad :sheet, rij :row',
                            [
                                'value' => $countryIsoCode,
                                'other_value' => $countrySlug,
                                'row' => $row,
                                'sheet' => 'Waarderingsregels',
                                'field' => 'country_iso_code',
                            ]
                        );
                    }
                }

                // Lees de waarderingscategorie van de regel.
                $conditionSlug = trim(
                    (string) $conditionRulesSheet->getCell('C'.$row)->getValue()
                );

                // Een waarderingsregel moet een waarderingscategorie hebben.
                if ($conditionSlug === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingsregels',
                            'field' => 'condition_slug',
                        ]
                    );
                }

                // Controleer of de waarderingscategorie bestaat.
                if (! isset($availableConditionSlugs[$conditionSlug])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $conditionSlug,
                            'row' => $row,
                            'sheet' => 'Waarderingsregels',
                            'field' => 'condition_slug',
                        ]
                    );
                }

                // Lees het beginjaar en eindjaar van de waarderingsregel.
                $issueYearFrom = trim(
                    (string) $conditionRulesSheet->getCell('D'.$row)->getValue()
                );

                $issueYearTo = trim(
                    (string) $conditionRulesSheet->getCell('E'.$row)->getValue()
                );

                // Controleer het beginjaar wanneer dit is ingevuld.
                if ($issueYearFrom !== '' && (
                    ! ctype_digit($issueYearFrom) ||
                    (int) $issueYearFrom > 9999
                )) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldig :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingsregels',
                            'field' => 'issue_year_from',
                        ]
                    );
                }

                // Controleer het eindjaar wanneer dit is ingevuld.
                if ($issueYearTo !== '' && (
                    ! ctype_digit($issueYearTo) ||
                    (int) $issueYearTo > 9999
                )) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldig :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingsregels',
                            'field' => 'issue_year_to',
                        ]
                    );
                }

                // Het eindjaar mag niet vóór het beginjaar liggen.
                if (
                    $issueYearFrom !== '' &&
                    $issueYearTo !== '' &&
                    (int) $issueYearTo < (int) $issueYearFrom
                ) {
                    throw new CatalogEditionExchangeException(
                        'issue_year_to ligt vóór issue_year_from in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingsregels',
                        ]
                    );
                }

                // Lees de sorteervolgorde van de waarderingsregel.
                $sortOrder = trim(
                    (string) $conditionRulesSheet->getCell('F'.$row)->getValue()
                );

                // De sorteervolgorde is verplicht en moet tussen 1 en 9999 liggen.
                if (
                    $sortOrder === '' ||
                    ! ctype_digit($sortOrder) ||
                    (int) $sortOrder < 1 ||
                    (int) $sortOrder > 9999
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Waarderingsregels',
                            'field' => 'sort_order',
                        ]
                    );
                }
            }

            // Controleer ontbrekende en dubbele cataloguswaarden.
            $catalogValuesSheet = $spreadsheet->getSheetByName('Cataloguswaarden');

            $catalogValueCombinations = [];

            for ($row = 2; $row <= $catalogValuesSheet->getHighestDataRow(); $row++) {

                // Identificatie van de postzegel.
                $exchangeStampId = trim(
                    (string) $catalogValuesSheet->getCell('A'.$row)->getValue()
                );

                if ($exchangeStampId === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                            'field' => 'exchange_stamp_id',
                        ]
                    );
                }

                // Controleer of de postzegel bestaat.
                if (! isset($exchangeStampIds[$exchangeStampId])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                            'field' => 'exchange_stamp_id',
                        ]
                    );
                }

                // Lees het catalogusnummer van de cataloguswaarde.
                $catalogValueCatalogNumber = trim(
                    (string) $catalogValuesSheet->getCell('B'.$row)->getValue()
                );

                // Het catalogusnummer moet overeenkomen met de oorspronkelijke postzegel.
                if (
                    $catalogValueCatalogNumber !==
                    $stampCatalogNumbers[$exchangeStampId]
                ) {
                    throw new CatalogEditionExchangeException(
                        'Afwijkend catalog_number voor exchange_stamp_id :value in tabblad :sheet, rij :row',
                        [
                            'value' => $exchangeStampId,
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                        ]
                    );
                }

                // Waarderingscategorie.
                $conditionSlug = trim(
                    (string) $catalogValuesSheet->getCell('C'.$row)->getValue()
                );

                if ($conditionSlug === '') {
                    throw new CatalogEditionExchangeException(
                        'Ontbrekende :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                            'field' => 'condition_slug',
                        ]
                    );
                }

                // Controleer of de waarderingscategorie bestaat.
                if (! isset($availableConditionSlugs[$conditionSlug])) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $conditionSlug,
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                            'field' => 'condition_slug',
                        ]
                    );
                }

                // Controleer of deze combinatie al voorkomt.
                if (isset($catalogValueCombinations[$exchangeStampId][$conditionSlug])) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele cataloguswaarde voor exchange_stamp_id :value en condition_slug :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $exchangeStampId,
                            'other_value' => $conditionSlug,
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                        ]
                    );
                }

                // Lees de optionele cataloguswaarde van de postzegel.
                $catalogValue = trim(
                    (string) $catalogValuesSheet->getCell('D'.$row)->getValue()
                );

                // Een ingevulde cataloguswaarde mag maximaal tien cijfers vóór
                // de decimale punt en maximaal twee cijfers erachter bevatten.
                if (
                    $catalogValue !== '' &&
                    ! preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $catalogValue)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                            'field' => 'catalog_value',
                        ]
                    );
                }

                // Lees de optionele valutacode van de cataloguswaarde.
                $catalogCurrency = $catalogValuesSheet
                    ->getCell('E'.$row)
                    ->getValue();

                // Een ingevulde valutacode moet uit drie hoofdletters bestaan.
                if (
                    $catalogCurrency !== null &&
                    ! preg_match('/^[A-Z]{3}$/', (string) $catalogCurrency)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                            'field' => 'currency',
                        ]
                    );
                }

                // Lees de optionele opmerkingen bij de cataloguswaarde.
                $catalogNotes = $catalogValuesSheet
                    ->getCell('F'.$row)
                    ->getValue();

                // Ingevulde opmerkingen moeten tekst zijn.
                if (
                    $catalogNotes !== null &&
                    ! is_string($catalogNotes)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                            'field' => 'notes',
                        ]
                    );
                }

                // Lees de indicator voor handmatige controle.
                $needsReview = $catalogValuesSheet
                    ->getCell('G'.$row)
                    ->getValue();

                // Alleen 0 en 1 zijn toegestaan.
                if (! in_array($needsReview, [0, 1, '0', '1'], true)) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Cataloguswaarden',
                            'field' => 'needs_review',
                        ]
                    );
                }

                // Registreer de geldige combinatie.
                $catalogValueCombinations[$exchangeStampId][$conditionSlug] = true;

            }

            // Controleer de cataloguswaarden van postzegelseries.
            $seriesCatalogValuesSheet = $spreadsheet->getSheetByName('Seriecataloguswaarden');

            // Houd bestaande combinaties van serie en waarderingscategorie bij.
            $seriesCatalogValueCombinations = [];

            for ($row = 2; $row <= $seriesCatalogValuesSheet->getHighestDataRow(); $row++) {

                // Lees de identificatie van de postzegelserie.
                $seriesCatalogExchangeId = trim(
                    (string) $seriesCatalogValuesSheet->getCell('A'.$row)->getValue()
                );

                // De identificatie moet verwijzen naar een bestaande postzegelserie.
                if (
                    $seriesCatalogExchangeId === '' ||
                    ! isset($availableSeriesIds[$seriesCatalogExchangeId])
                ) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $seriesCatalogExchangeId,
                            'row' => $row,
                            'sheet' => 'Seriecataloguswaarden',
                            'field' => 'exchange_series_id',
                        ]
                    );
                }
                // Lees de waarderingscategorie van de seriecataloguswaarde.
                $seriesCatalogConditionSlug = trim(
                    (string) $seriesCatalogValuesSheet->getCell('B'.$row)->getValue()
                );

                // Een ingevulde waarderingscategorie moet bestaan.
                if (
                    $seriesCatalogConditionSlug !== '' &&
                    ! isset($availableConditionSlugs[$seriesCatalogConditionSlug])
                ) {
                    throw new CatalogEditionExchangeException(
                        'Onbekende :field :value in tabblad :sheet, rij :row',
                        [
                            'value' => $seriesCatalogConditionSlug,
                            'row' => $row,
                            'sheet' => 'Seriecataloguswaarden',
                            'field' => 'condition_slug',
                        ]
                    );
                }

                // Controleer of deze combinatie al voorkomt.
                if (
                    isset(
                        $seriesCatalogValueCombinations[$seriesCatalogExchangeId][$seriesCatalogConditionSlug]
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Dubbele seriecataloguswaarde voor exchange_series_id :value en condition_slug :other_value in tabblad :sheet, rij :row',
                        [
                            'value' => $seriesCatalogExchangeId,
                            'other_value' => $seriesCatalogConditionSlug,
                            'row' => $row,
                            'sheet' => 'Seriecataloguswaarden',
                        ]
                    );
                }

                // Registreer de combinatie van serie en waarderingscategorie.
                $seriesCatalogValueCombinations[$seriesCatalogExchangeId][$seriesCatalogConditionSlug] = true;

                // Lees het optionele catalogusnummer van de postzegelserie.
                $seriesCatalogNumber = $seriesCatalogValuesSheet
                    ->getCell('C'.$row)
                    ->getValue();

                // Een ingevuld catalogusnummer moet tekst zijn en mag maximaal 100 tekens bevatten.
                if (
                    $seriesCatalogNumber !== null &&
                    (
                        ! is_string($seriesCatalogNumber) ||
                        mb_strlen($seriesCatalogNumber) > 100
                    )
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Seriecataloguswaarden',
                            'field' => 'catalog_number',
                        ]
                    );
                }

                // Lees de optionele cataloguswaarde van de postzegelserie.
                $seriesCatalogValue = trim(
                    (string) $seriesCatalogValuesSheet->getCell('D'.$row)->getValue()
                );

                // Een ingevulde cataloguswaarde mag maximaal tien cijfers vóór
                // de decimale punt en maximaal twee cijfers erachter bevatten.
                if (
                    $seriesCatalogValue !== '' &&
                    ! preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $seriesCatalogValue)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Seriecataloguswaarden',
                            'field' => 'catalog_value',
                        ]
                    );
                }

                // Lees de optionele valutacode van de seriecataloguswaarde.
                $seriesCatalogCurrency = $seriesCatalogValuesSheet
                    ->getCell('E'.$row)
                    ->getValue();

                // Een ingevulde valutacode moet uit drie hoofdletters bestaan.
                if (
                    $seriesCatalogCurrency !== null &&
                    ! preg_match('/^[A-Z]{3}$/', (string) $seriesCatalogCurrency)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Seriecataloguswaarden',
                            'field' => 'currency',
                        ]
                    );
                }

                // Lees de optionele opmerkingen bij de seriecataloguswaarde.
                $seriesCatalogNotes = $seriesCatalogValuesSheet
                    ->getCell('F'.$row)
                    ->getValue();

                // Ingevulde opmerkingen moeten tekst zijn.
                if (
                    $seriesCatalogNotes !== null &&
                    ! is_string($seriesCatalogNotes)
                ) {
                    throw new CatalogEditionExchangeException(
                        'Ongeldige :field in tabblad :sheet, rij :row',
                        [
                            'row' => $row,
                            'sheet' => 'Seriecataloguswaarden',
                            'field' => 'notes',
                        ]
                    );
                }
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }
}
