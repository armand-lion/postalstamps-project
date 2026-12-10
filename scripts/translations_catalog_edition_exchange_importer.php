<?php

declare(strict_types=1);

return [

    ':field ontbreekt in tabblad :sheet, rij :row' => [
        'nl' => ':field ontbreekt in tabblad :sheet, rij :row',
        'en' => ':field is missing in sheet :sheet, row :row',
        'de' => ':field fehlt im Tabellenblatt :sheet, Zeile :row',
        'fr' => ':field est manquant dans la feuille :sheet, ligne :row',
        'es' => 'Falta :field en la hoja :sheet, fila :row',
    ],

    'Bestaande variant zonder bovenliggende postzegel: :value in tabblad :sheet, rij :row.' => [
        'nl' => 'Bestaande variant zonder bovenliggende postzegel: :value in tabblad :sheet, rij :row.',
        'en' => 'Existing variant without a parent stamp: :value in sheet :sheet, row :row.',
        'de' => 'Vorhandene Variante ohne übergeordnete Briefmarke: :value in Tabellenblatt :sheet, Zeile :row.',
        'fr' => 'Variante existante sans timbre parent :value dans la feuille :sheet, ligne :row.',
        'es' => 'Variante existente sin sello principal: :value en la hoja :sheet, fila :row.',
    ],

    'Bovenliggende postzegel niet gevonden voor parent_exchange_id :value in tabblad :sheet, rij :row.' => [
        'nl' => 'Bovenliggende postzegel niet gevonden voor parent_exchange_id :value in tabblad :sheet, rij :row.',
        'en' => 'Parent stamp not found for parent_exchange_id :value in sheet :sheet, row :row.',
        'de' => 'Übergeordnete Briefmarke für parent_exchange_id :value in Tabellenblatt :sheet, Zeile :row nicht gefunden.',
        'fr' => 'Timbre parent introuvable pour parent_exchange_id :value dans la feuille :sheet, ligne :row.',
        'es' => 'No se encontró el sello principal para parent_exchange_id :value en la hoja :sheet, fila :row.',
    ],

    'Catalogusnummer :value verwijst naar verschillende postzegels binnen dezelfde catalogus in tabblad :sheet, rij :row.' => [
        'nl' => 'Catalogusnummer :value verwijst naar verschillende postzegels binnen dezelfde catalogus in tabblad :sheet, rij :row.',
        'en' => 'Catalog number :value refers to different stamps within the same catalog in sheet :sheet, row :row.',
        'de' => 'Die Katalognummer :value verweist innerhalb desselben Katalogs auf verschiedene Briefmarken in Tabellenblatt :sheet, Zeile :row.',
        'fr' => 'Le numéro de catalogue :value fait référence à différents timbres dans le même catalogue, feuille :sheet, ligne :row.',
        'es' => 'El número de catálogo :value hace referencia a distintos sellos dentro del mismo catálogo en la hoja :sheet, fila :row.',
    ],

    'Conflicterende bovenliggende postzegel voor parent_exchange_id :value in rij :row' => [
        'nl' => 'Conflicterende bovenliggende postzegel voor parent_exchange_id :value in rij :row',
        'en' => 'Conflicting parent stamp for parent_exchange_id :value in row :row',
        'de' => 'Widersprüchliche übergeordnete Briefmarke für parent_exchange_id :value in Zeile :row',
        'fr' => 'Timbre parent en conflit pour parent_exchange_id :value à la ligne :row',
        'es' => 'Sello principal en conflicto para parent_exchange_id :value en la fila :row',
    ],

    'Conflicterende bovenliggende postzegels voor parent_exchange_id :value in tabblad :sheet, rij :row.' => [
        'nl' => 'Conflicterende bovenliggende postzegels voor parent_exchange_id :value in tabblad :sheet, rij :row.',
        'en' => 'Conflicting parent stamps for parent_exchange_id :value in sheet :sheet, row :row.',
        'de' => 'Widersprüchliche übergeordnete Briefmarken für parent_exchange_id :value in Tabellenblatt :sheet, Zeile :row.',
        'fr' => 'Timbres parents en conflit pour parent_exchange_id :value dans la feuille :sheet, ligne :row.',
        'es' => 'Sellos principales en conflicto para parent_exchange_id :value en la hoja :sheet, fila :row.',
    ],

    'Conflicterende country_iso_code voor country_slug :value in tabblad :sheet, rij :row' => [
        'nl' => 'Conflicterende country_iso_code voor country_slug :value in tabblad :sheet, rij :row',
        'en' => 'Conflicting country_iso_code for country_slug :value in sheet :sheet, row :row',
        'de' => 'Widersprüchlicher country_iso_code für country_slug :value in Tabellenblatt :sheet, Zeile :row',
        'fr' => 'country_iso_code en conflit pour country_slug :value dans la feuille :sheet, ligne :row',
        'es' => 'country_iso_code en conflicto para country_slug :value en la hoja :sheet, fila :row',
    ],

    'Conflicterende landgegevens voor country_slug :value in tabblad :sheet, rij :row' => [
        'nl' => 'Conflicterende landgegevens voor country_slug :value in tabblad :sheet, rij :row',
        'en' => 'Conflicting country data for country_slug :value in sheet :sheet, row :row',
        'de' => 'Widersprüchliche Länderangaben für country_slug :value in Tabellenblatt :sheet, Zeile :row',
        'fr' => 'Données de pays en conflit pour country_slug :value dans la feuille :sheet, ligne :row',
        'es' => 'Datos de país en conflicto para country_slug :value en la hoja :sheet, fila :row',
    ],

    'De cataloguseditie bestaat niet. Aanvullen of vervangen is daarom niet mogelijk.' => [
        'nl' => 'De cataloguseditie bestaat niet. Aanvullen of vervangen is daarom niet mogelijk.',
        'en' => 'The catalog edition does not exist. Therefore, adding to or replacing it is not possible.',
        'de' => 'Die Katalogausgabe existiert nicht. Daher ist das Ergänzen oder Ersetzen nicht möglich.',
        'fr' => 'L’édition du catalogue n’existe pas. Il est donc impossible de la compléter ou de la remplacer.',
        'es' => 'La edición del catálogo no existe. Por lo tanto, no es posible completarla ni reemplazarla.',
    ],

    'De catalogusnaam in het Excel-bestand komt niet overeen met de geselecteerde catalogus.' => [
        'nl' => 'De catalogusnaam in het Excel-bestand komt niet overeen met de geselecteerde catalogus.',
        'en' => 'The catalog name in the Excel file does not match the selected catalog.',
        'de' => 'Der Katalogname in der Excel-Datei stimmt nicht mit dem ausgewählten Katalog überein.',
        'fr' => 'Le nom du catalogue dans le fichier Excel ne correspond pas au catalogue sélectionné.',
        'es' => 'El nombre del catálogo en el archivo Excel no coincide con el catálogo seleccionado.',
    ],

    'Deze cataloguseditie bestaat al binnen de geselecteerde catalogus.' => [
        'nl' => 'Deze cataloguseditie bestaat al binnen de geselecteerde catalogus.',
        'en' => 'This catalog edition already exists within the selected catalog.',
        'de' => 'Diese Katalogausgabe existiert bereits im ausgewählten Katalog.',
        'fr' => 'Cette édition du catalogue existe déjà dans le catalogue sélectionné.',
        'es' => 'Esta edición del catálogo ya existe dentro del catálogo seleccionado.',
    ],

    'Dubbel catalogusnummer :value in tabblad :sheet, rij :row. Dit catalogusnummer komt al voor op rij :previous_row.' => [
        'nl' => 'Dubbel catalogusnummer :value in tabblad :sheet, rij :row. Dit catalogusnummer komt al voor op rij :previous_row.',
        'en' => 'Duplicate catalog number :value in sheet :sheet, row :row. This catalog number already appears in row :previous_row.',
        'de' => 'Doppelte Katalognummer :value in Tabellenblatt :sheet, Zeile :row. Diese Katalognummer kommt bereits in Zeile :previous_row vor.',
        'fr' => 'Numéro de catalogue :value en double dans la feuille :sheet, ligne :row. Ce numéro de catalogue apparaît déjà à la ligne :previous_row.',
        'es' => 'Número de catálogo duplicado :value en la hoja :sheet, fila :row. Este número de catálogo ya aparece en la fila :previous_row.',
    ],

    'Dubbele :field :value in tabblad :sheet, rij :row. Deze identificatie komt al voor op rij :previous_row.' => [
        'nl' => 'Dubbele :field :value in tabblad :sheet, rij :row. Deze identificatie komt al voor op rij :previous_row.',
        'en' => 'Duplicate :field :value in sheet :sheet, row :row. This identifier already appears in row :previous_row.',
        'de' => 'Doppelter :field :value in Tabellenblatt :sheet, Zeile :row. Diese Kennung kommt bereits in Zeile :previous_row vor.',
        'fr' => ':field :value en double dans la feuille :sheet, ligne :row. Cet identifiant apparaît déjà à la ligne :previous_row.',
        'es' => ':field :value duplicado en la hoja :sheet, fila :row. Este identificador ya aparece en la fila :previous_row.',
    ],

    'Gegevens van bestaande bovenliggende postzegel komen niet overeen met Excel voor parent_exchange_id :value in tabblad :sheet, rij :row.' => [
        'nl' => 'Gegevens van bestaande bovenliggende postzegel komen niet overeen met Excel voor parent_exchange_id :value in tabblad :sheet, rij :row.',
        'en' => 'Data of the existing parent stamp does not match Excel for parent_exchange_id :value in sheet :sheet, row :row.',
        'de' => 'Die Daten der vorhandenen übergeordneten Briefmarke stimmen für parent_exchange_id :value in Tabellenblatt :sheet, Zeile :row nicht mit Excel überein.',
        'fr' => 'Les données du timbre parent existant ne correspondent pas à Excel pour parent_exchange_id :value dans la feuille :sheet, ligne :row.',
        'es' => 'Los datos del sello principal existente no coinciden con Excel para parent_exchange_id :value en la hoja :sheet, fila :row.',
    ],

    'Het tabblad :sheet ontbreekt.' => [
        'nl' => 'Het tabblad :sheet ontbreekt.',
        'en' => 'The :sheet sheet is missing.',
        'de' => 'Das Tabellenblatt :sheet fehlt.',
        'fr' => 'La feuille :sheet est manquante.',
        'es' => 'Falta la hoja :sheet.',
    ],

    'Landnaam of ISO-code bestaat al voor country_slug :value in tabblad :sheet, rij :row' => [
        'nl' => 'Landnaam of ISO-code bestaat al voor country_slug :value in tabblad :sheet, rij :row',
        'en' => 'Country name or ISO code already exists for country_slug :value in sheet :sheet, row :row',
        'de' => 'Ländername oder ISO-Code existiert bereits für country_slug :value in Tabellenblatt :sheet, Zeile :row',
        'fr' => 'Le nom du pays ou le code ISO existe déjà pour country_slug :value dans la feuille :sheet, ligne :row',
        'es' => 'El nombre del país o el código ISO ya existe para country_slug :value en la hoja :sheet, fila :row',
    ],

    'Meerdere bestaande postzegelseries gevonden voor :value op rij :row in tabblad :sheet.' => [
        'nl' => 'Meerdere bestaande postzegelseries gevonden voor :value op rij :row in tabblad :sheet.',
        'en' => 'Multiple existing stamp series found for :value in row :row of sheet :sheet.',
        'de' => 'Mehrere vorhandene Briefmarkenserien für :value in Zeile :row des Tabellenblatts :sheet gefunden.',
        'fr' => 'Plusieurs séries de timbres existantes trouvées pour :value à la ligne :row dans la feuille :sheet.',
        'es' => 'Se encontraron varias series de sellos existentes para :value en la fila :row de la hoja :sheet.',
    ],

    'Onbekend land :value bij postzegelserie op rij :row' => [
        'nl' => 'Onbekend land :value bij postzegelserie op rij :row',
        'en' => 'Unknown country :value for stamp series in row :row',
        'de' => 'Unbekanntes Land :value bei der Briefmarkenserie in Zeile :row',
        'fr' => 'Pays inconnu :value pour la série de timbres à la ligne :row',
        'es' => 'País desconocido :value para la serie de sellos en la fila :row',
    ],

    'Onbekende :field :value in tabblad :sheet, rij :row' => [
        'nl' => 'Onbekende :field :value in tabblad :sheet, rij :row',
        'en' => 'Unknown :field :value in sheet :sheet, row :row',
        'de' => 'Unbekannte :field :value in Tabellenblatt :sheet, Zeile :row',
        'fr' => ':field :value inconnu dans la feuille :sheet, ligne :row',
        'es' => ':field :value desconocido en la hoja :sheet, fila :row',
    ],

    'Ongeldig :field in tabblad :sheet, rij :row' => [
        'nl' => 'Ongeldig :field in tabblad :sheet, rij :row',
        'en' => 'Invalid :field in sheet :sheet, row :row',
        'de' => 'Ungültiges :field in Tabellenblatt :sheet, Zeile :row',
        'fr' => ':field non valide dans la feuille :sheet, ligne :row',
        'es' => ':field no válido en la hoja :sheet, fila :row',
    ],

    'Ongeldige :field :value in tabblad :sheet, rij :row' => [
        'nl' => 'Ongeldige :field :value in tabblad :sheet, rij :row',
        'en' => 'Invalid :field :value in sheet :sheet, row :row',
        'de' => 'Ungültige :field :value in Tabellenblatt :sheet, Zeile :row',
        'fr' => ':field :value non valide dans la feuille :sheet, ligne :row',
        'es' => ':field :value no válido en la hoja :sheet, fila :row',
    ],

    'Ongeldige :field :value in tabblad :sheet, rij :row. Verwacht formaat: JJJJ-MM-DD.' => [
        'nl' => 'Ongeldige :field :value in tabblad :sheet, rij :row. Verwacht formaat: JJJJ-MM-DD.',
        'en' => 'Invalid :field :value in sheet :sheet, row :row. Expected format: YYYY-MM-DD.',
        'de' => 'Ungültige :field :value in Tabellenblatt :sheet, Zeile :row. Erwartetes Format: JJJJ-MM-TT.',
        'fr' => ':field :value non valide dans la feuille :sheet, ligne :row. Format attendu : AAAA-MM-JJ.',
        'es' => ':field :value no válido en la hoja :sheet, fila :row. Formato esperado: AAAA-MM-DD.',
    ],

    'Ongeldige :field in tabblad :sheet, rij :row' => [
        'nl' => 'Ongeldige :field in tabblad :sheet, rij :row',
        'en' => 'Invalid :field in sheet :sheet, row :row',
        'de' => 'Ungültige :field in Tabellenblatt :sheet, Zeile :row',
        'fr' => ':field non valide dans la feuille :sheet, ligne :row',
        'es' => ':field no válido en la hoja :sheet, fila :row',
    ],

    'Postzegelserie :value hoort niet bij country_slug :other_value in tabblad :sheet, rij :row' => [
        'nl' => 'Postzegelserie :value hoort niet bij country_slug :other_value in tabblad :sheet, rij :row',
        'en' => 'Stamp series :value does not belong to country_slug :other_value in sheet :sheet, row :row',
        'de' => 'Die Briefmarkenserie :value gehört nicht zu country_slug :other_value in Tabellenblatt :sheet, Zeile :row',
        'fr' => 'La série de timbres :value ne correspond pas à country_slug :other_value dans la feuille :sheet, ligne :row',
        'es' => 'La serie de sellos :value no pertenece a country_slug :other_value en la hoja :sheet, fila :row',
    ],

    'Veld :field overschrijdt de maximale lengte van :max tekens in tabblad :sheet, rij :row' => [
        'nl' => 'Veld :field overschrijdt de maximale lengte van :max tekens in tabblad :sheet, rij :row',
        'en' => 'Field :field exceeds the maximum length of :max characters in sheet :sheet, row :row',
        'de' => 'Das Feld :field überschreitet die maximale Länge von :max Zeichen in Tabellenblatt :sheet, Zeile :row',
        'fr' => 'Le champ :field dépasse la longueur maximale de :max caractères dans la feuille :sheet, ligne :row',
        'es' => 'El campo :field supera la longitud máxima de :max caracteres en la hoja :sheet, fila :row',
    ],

    'Veld face_value overschrijdt de maximale lengte van 50 tekens in tabblad :sheet, rij :row' => [
        'nl' => 'Veld face_value overschrijdt de maximale lengte van 50 tekens in tabblad :sheet, rij :row',
        'en' => 'Field face_value exceeds the maximum length of 50 characters in sheet :sheet, row :row',
        'de' => 'Das Feld face_value überschreitet die maximale Länge von 50 Zeichen in Tabellenblatt :sheet, Zeile :row',
        'fr' => 'Le champ face_value dépasse la longueur maximale de 50 caractères dans la feuille :sheet, ligne :row',
        'es' => 'El campo face_value supera la longitud máxima de 50 caracteres en la hoja :sheet, fila :row',
    ],

];
