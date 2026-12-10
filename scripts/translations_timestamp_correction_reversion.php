<?php

declare(strict_types=1);

return [
    'De exclusieve databasevergrendeling ontbreekt.' => [
        'nl' => 'De exclusieve databasevergrendeling ontbreekt.',
        'en' => 'The exclusive database lock is missing.',
        'de' => 'Die exklusive Datenbanksperre fehlt.',
        'fr' => 'Le verrou exclusif de la base de données est manquant.',
        'es' => 'Falta el bloqueo exclusivo de la base de datos.',
    ],

    'De herstelde timestamp voor :table, record :record, kolom :column, wijkt af van de oorspronkelijke waarde.' => [
        'nl' => 'De herstelde timestamp voor :table, record :record, kolom :column, wijkt af van de oorspronkelijke waarde.',
        'en' => 'The reverted timestamp for :table, record :record, column :column, differs from the original value.',
        'de' => 'Der wiederhergestellte Zeitstempel für :table, Datensatz :record, Spalte :column, weicht vom ursprünglichen Wert ab.',
        'fr' => 'L’horodatage restauré pour :table, enregistrement :record, colonne :column, diffère de la valeur d’origine.',
        'es' => 'La marca de tiempo revertida para :table, registro :record, columna :column, difiere del valor original.',
    ],

    'De herstelopmerkingen zijn te lang.' => [
        'nl' => 'De herstelopmerkingen zijn te lang.',
        'en' => 'The reversion notes are too long.',
        'de' => 'Die Wiederherstellungsbemerkungen sind zu lang.',
        'fr' => 'Les remarques de restauration sont trop longues.',
        'es' => 'Las observaciones de reversión son demasiado largas.',
    ],

    'De herstelselectie bevat een dubbele timestamp.' => [
        'nl' => 'De herstelselectie bevat een dubbele timestamp.',
        'en' => 'The reversion selection contains a duplicate timestamp.',
        'de' => 'Die Wiederherstellungsauswahl enthält einen doppelten Zeitstempel.',
        'fr' => 'La sélection de restauration contient un horodatage en double.',
        'es' => 'La selección de reversión contiene una marca de tiempo duplicada.',
    ],

    'De herstelselectie bevat een ongeldig voorstel.' => [
        'nl' => 'De herstelselectie bevat een ongeldig voorstel.',
        'en' => 'The reversion selection contains an invalid proposal.',
        'de' => 'Die Wiederherstellungsauswahl enthält einen ungültigen Vorschlag.',
        'fr' => 'La sélection de restauration contient une proposition invalide.',
        'es' => 'La selección de reversión contiene una propuesta no válida.',
    ],

    'De uitvoerder van de herstelprocedure is ongeldig.' => [
        'nl' => 'De uitvoerder van de herstelprocedure is ongeldig.',
        'en' => 'The reversion operator is invalid.',
        'de' => 'Der Ausführende des Wiederherstellungsverfahrens ist ungültig.',
        'fr' => 'L’opérateur de la procédure de restauration est invalide.',
        'es' => 'El operador del procedimiento de reversión no es válido.',
    ],

    'Er zijn geen herstelvoorstellen beschikbaar.' => [
        'nl' => 'Er zijn geen herstelvoorstellen beschikbaar.',
        'en' => 'No reversion proposals are available.',
        'de' => 'Es sind keine Wiederherstellungsvorschläge verfügbar.',
        'fr' => 'Aucune proposition de restauration n’est disponible.',
        'es' => 'No hay propuestas de reversión disponibles.',
    ],

    'Het aantal geverifieerde timestamps komt niet overeen met het aantal teruggezette timestamps.' => [
        'nl' => 'Het aantal geverifieerde timestamps komt niet overeen met het aantal teruggezette timestamps.',
        'en' => 'The number of verified timestamps does not match the number of reverted timestamps.',
        'de' => 'Die Anzahl der verifizierten Zeitstempel stimmt nicht mit der Anzahl der zurückgesetzten Zeitstempel überein.',
        'fr' => 'Le nombre d’horodatages vérifiés ne correspond pas au nombre d’horodatages restaurés.',
        'es' => 'El número de marcas de tiempo verificadas no coincide con el número de marcas de tiempo revertidas.',
    ],

    'Het aantal herstelde timestamps komt niet overeen met de herstelselectie.' => [
        'nl' => 'Het aantal herstelde timestamps komt niet overeen met de herstelselectie.',
        'en' => 'The number of reverted timestamps does not match the reversion selection.',
        'de' => 'Die Anzahl der wiederhergestellten Zeitstempel stimmt nicht mit der Wiederherstellungsauswahl überein.',
        'fr' => 'Le nombre d’horodatages restaurés ne correspond pas à la sélection de restauration.',
        'es' => 'El número de marcas de tiempo revertidas no coincide con la selección de reversión.',
    ],

    'Het herstelde record :table, record :record, bestaat niet meer.' => [
        'nl' => 'Het herstelde record :table, record :record, bestaat niet meer.',
        'en' => 'The reverted record :table, record :record, no longer exists.',
        'de' => 'Der wiederhergestellte Datensatz :table, Datensatz :record, existiert nicht mehr.',
        'fr' => 'L’enregistrement restauré :table, enregistrement :record, n’existe plus.',
        'es' => 'El registro revertido :table, registro :record, ya no existe.',
    ],

    'Het timestampherstel voor :table, record :record, heeft niet exact één record gewijzigd.' => [
        'nl' => 'Het timestampherstel voor :table, record :record, heeft niet exact één record gewijzigd.',
        'en' => 'The timestamp reversion for :table, record :record, did not modify exactly one record.',
        'de' => 'Die Zeitstempelwiederherstellung für :table, Datensatz :record, hat nicht genau einen Datensatz geändert.',
        'fr' => 'La restauration des horodatages pour :table, enregistrement :record, n’a pas modifié exactement un enregistrement.',
        'es' => 'La reversión de marcas de tiempo para :table, registro :record, no modificó exactamente un registro.',
    ],

    'Het timestampherstel is succesvol opgeslagen, maar de rapportpublicatie kon niet worden bevestigd. Voer het herstel niet opnieuw uit. Herstelcontrole is noodzakelijk.' => [
        'nl' => 'Het timestampherstel is succesvol opgeslagen, maar de rapportpublicatie kon niet worden bevestigd. Voer het herstel niet opnieuw uit. Herstelcontrole is noodzakelijk.',
        'en' => 'The timestamp reversion was saved successfully, but report publication could not be confirmed. Do not run the reversion again. A recovery review is required.',
        'de' => 'Die Zeitstempelwiederherstellung wurde erfolgreich gespeichert, aber die Veröffentlichung des Berichts konnte nicht bestätigt werden. Führen Sie die Wiederherstellung nicht erneut aus. Eine Wiederherstellungsprüfung ist erforderlich.',
        'fr' => 'La restauration des horodatages a été enregistrée avec succès, mais la publication du rapport n’a pas pu être confirmée. Ne relancez pas la restauration. Une vérification de restauration est nécessaire.',
        'es' => 'La reversión de marcas de tiempo se guardó correctamente, pero no se pudo confirmar la publicación del informe. No vuelva a ejecutar la reversión. Es necesaria una revisión de recuperación.',
    ],

    'Het herstel is teruggedraaid, maar de foutregistratie kon niet worden bevestigd. Herstelcontrole is noodzakelijk.' => [
        'nl' => 'Het herstel is teruggedraaid, maar de foutregistratie kon niet worden bevestigd. Herstelcontrole is noodzakelijk.',
        'en' => 'The reversion was rolled back, but the failure registration could not be confirmed. A recovery review is required.',
        'de' => 'Die Wiederherstellung wurde zurückgerollt, aber die Fehlerregistrierung konnte nicht bestätigt werden. Eine Wiederherstellungsprüfung ist erforderlich.',
        'fr' => 'La restauration a été annulée, mais l’enregistrement de l’échec n’a pas pu être confirmé. Une vérification de restauration est nécessaire.',
        'es' => 'La reversión se revirtió, pero no se pudo confirmar el registro del fallo. Es necesaria una revisión de recuperación.',
    ],

    'Ongeldige timestampkolom voor herstelverificatie.' => [
        'nl' => 'Ongeldige timestampkolom voor herstelverificatie.',
        'en' => 'Invalid timestamp column for reversion verification.',
        'de' => 'Ungültige Zeitstempelspalte für die Wiederherstellungsprüfung.',
        'fr' => 'Colonne d’horodatage invalide pour la vérification de restauration.',
        'es' => 'Columna de marca de tiempo no válida para la verificación de reversión.',
    ],

    'Timestampherstel vereist een actieve vergrendelde UTC-transactie.' => [
        'nl' => 'Timestampherstel vereist een actieve vergrendelde UTC-transactie.',
        'en' => 'Timestamp reversion requires an active locked UTC transaction.',
        'de' => 'Die Zeitstempelwiederherstellung erfordert eine aktive gesperrte UTC-Transaktion.',
        'fr' => 'La restauration des horodatages nécessite une transaction UTC verrouillée et active.',
        'es' => 'La reversión de marcas de tiempo requiere una transacción UTC bloqueada y activa.',
    ],

    'Het herstel is mislukt en de hersteltransactie is volledig teruggedraaid.' => [
        'nl' => 'Het herstel is mislukt en de hersteltransactie is volledig teruggedraaid.',
        'en' => 'The reversion failed and the reversion transaction was completely rolled back.',
        'de' => 'Die Wiederherstellung ist fehlgeschlagen und die Wiederherstellungstransaktion wurde vollständig zurückgerollt.',
        'fr' => 'La restauration a échoué et la transaction de restauration a été entièrement annulée.',
        'es' => 'La reversión falló y la transacción de reversión se revirtió por completo.',
    ],
];
