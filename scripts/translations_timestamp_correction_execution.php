<?php

declare(strict_types=1);

return [

    'De uitvoering is mislukt en de correctietransactie is volledig teruggedraaid.' => [
        'nl' => 'De uitvoering is mislukt en de correctietransactie is volledig teruggedraaid.',
        'en' => 'The execution failed and the correction transaction was fully rolled back.',
        'de' => 'Die Ausführung ist fehlgeschlagen und die Korrekturtransaktion wurde vollständig zurückgerollt.',
        'fr' => 'L’exécution a échoué et la transaction de correction a été entièrement annulée.',
        'es' => 'La ejecución ha fallado y la transacción de corrección se ha revertido por completo.',
    ],

    'De correctie is teruggedraaid, maar de foutregistratie kon niet worden bevestigd. Herstelcontrole is noodzakelijk.' => [
        'nl' => 'De correctie is teruggedraaid, maar de foutregistratie kon niet worden bevestigd. Herstelcontrole is noodzakelijk.',
        'en' => 'The correction was rolled back, but the failure registration could not be confirmed. Recovery verification is required.',
        'de' => 'Die Korrektur wurde zurückgerollt, aber die Fehlerregistrierung konnte nicht bestätigt werden. Eine Wiederherstellungsprüfung ist erforderlich.',
        'fr' => 'La correction a été annulée, mais l’enregistrement de l’échec n’a pas pu être confirmé. Une vérification de récupération est nécessaire.',
        'es' => 'La corrección se ha revertido, pero no se pudo confirmar el registro del fallo. Es necesaria una verificación de recuperación.',
    ],

    'Timestampcorrecties vereisen een actieve vergrendelde UTC-transactie.' => [
        'nl' => 'Timestampcorrecties vereisen een actieve vergrendelde UTC-transactie.',
        'en' => 'Timestamp corrections require an active locked UTC transaction.',
        'de' => 'Zeitstempelkorrekturen erfordern eine aktive, gesperrte UTC-Transaktion.',
        'fr' => 'Les corrections d’horodatage nécessitent une transaction UTC active et verrouillée.',
        'es' => 'Las correcciones de marcas de tiempo requieren una transacción UTC activa y bloqueada.',
    ],

    'De exclusieve databasevergrendeling ontbreekt.' => [
        'nl' => 'De exclusieve databasevergrendeling ontbreekt.',
        'en' => 'The exclusive database lock is missing.',
        'de' => 'Die exklusive Datenbanksperre fehlt.',
        'fr' => 'Le verrou exclusif de la base de données est manquant.',
        'es' => 'Falta el bloqueo exclusivo de la base de datos.',
    ],

    'Er zijn geen correctievoorstellen beschikbaar.' => [
        'nl' => 'Er zijn geen correctievoorstellen beschikbaar.',
        'en' => 'No correction proposals are available.',
        'de' => 'Es sind keine Korrekturvorschläge verfügbar.',
        'fr' => 'Aucune proposition de correction n’est disponible.',
        'es' => 'No hay propuestas de corrección disponibles.',
    ],

    'De correctieselectie bevat een ongeldig voorstel.' => [
        'nl' => 'De correctieselectie bevat een ongeldig voorstel.',
        'en' => 'The correction selection contains an invalid proposal.',
        'de' => 'Die Korrekturauswahl enthält einen ungültigen Vorschlag.',
        'fr' => 'La sélection de corrections contient une proposition invalide.',
        'es' => 'La selección de correcciones contiene una propuesta no válida.',
    ],

    'De correctieselectie bevat een dubbele timestamp.' => [
        'nl' => 'De correctieselectie bevat een dubbele timestamp.',
        'en' => 'The correction selection contains a duplicate timestamp.',
        'de' => 'Die Korrekturauswahl enthält einen doppelten Zeitstempel.',
        'fr' => 'La sélection de corrections contient un horodatage en double.',
        'es' => 'La selección de correcciones contiene una marca de tiempo duplicada.',
    ],

    'De timestampcorrectie voor :table, record :record, heeft niet exact één record gewijzigd.' => [
        'nl' => 'De timestampcorrectie voor :table, record :record, heeft niet exact één record gewijzigd.',
        'en' => 'The timestamp correction for :table, record :record, did not modify exactly one record.',
        'de' => 'Die Zeitstempelkorrektur für :table, Datensatz :record, hat nicht genau einen Datensatz geändert.',
        'fr' => 'La correction de l’horodatage pour :table, enregistrement :record, n’a pas modifié exactement un enregistrement.',
        'es' => 'La corrección de la marca de tiempo para :table, registro :record, no modificó exactamente un registro.',
    ],

    'Ongeldige timestampkolom voor uitvoeringsverificatie.' => [
        'nl' => 'Ongeldige timestampkolom voor uitvoeringsverificatie.',
        'en' => 'Invalid timestamp column for execution verification.',
        'de' => 'Ungültige Zeitstempelspalte für die Ausführungsüberprüfung.',
        'fr' => 'Colonne d’horodatage invalide pour la vérification de l’exécution.',
        'es' => 'Columna de marca de tiempo no válida para la verificación de la ejecución.',
    ],

    'Het gecorrigeerde record :table, record :record, bestaat niet meer.' => [
        'nl' => 'Het gecorrigeerde record :table, record :record, bestaat niet meer.',
        'en' => 'The corrected record :table, record :record, no longer exists.',
        'de' => 'Der korrigierte Datensatz :table, Datensatz :record, existiert nicht mehr.',
        'fr' => 'L’enregistrement corrigé :table, enregistrement :record, n’existe plus.',
        'es' => 'El registro corregido :table, registro :record, ya no existe.',
    ],

    'De gecorrigeerde timestamp voor :table, record :record, kolom :column, wijkt af van het correctievoorstel.' => [
        'nl' => 'De gecorrigeerde timestamp voor :table, record :record, kolom :column, wijkt af van het correctievoorstel.',
        'en' => 'The corrected timestamp for :table, record :record, column :column, differs from the correction proposal.',
        'de' => 'Der korrigierte Zeitstempel für :table, Datensatz :record, Spalte :column, weicht vom Korrekturvorschlag ab.',
        'fr' => 'L’horodatage corrigé pour :table, enregistrement :record, colonne :column, diffère de la proposition de correction.',
        'es' => 'La marca de tiempo corregida para :table, registro :record, columna :column, difiere de la propuesta de corrección.',
    ],

    'Het aantal gecorrigeerde timestamps komt niet overeen met de correctieselectie.' => [
        'nl' => 'Het aantal gecorrigeerde timestamps komt niet overeen met de correctieselectie.',
        'en' => 'The number of corrected timestamps does not match the correction selection.',
        'de' => 'Die Anzahl der korrigierten Zeitstempel stimmt nicht mit der Korrekturauswahl überein.',
        'fr' => 'Le nombre d’horodatages corrigés ne correspond pas à la sélection de corrections.',
        'es' => 'El número de marcas de tiempo corregidas no coincide con la selección de correcciones.',
    ],

    'Het aantal geverifieerde timestamps komt niet overeen met het aantal uitgevoerde correcties.' => [
        'nl' => 'Het aantal geverifieerde timestamps komt niet overeen met het aantal uitgevoerde correcties.',
        'en' => 'The number of verified timestamps does not match the number of corrections performed.',
        'de' => 'Die Anzahl der überprüften Zeitstempel stimmt nicht mit der Anzahl der durchgeführten Korrekturen überein.',
        'fr' => 'Le nombre d’horodatages vérifiés ne correspond pas au nombre de corrections effectuées.',
        'es' => 'El número de marcas de tiempo verificadas no coincide con el número de correcciones realizadas.',
    ],

];
