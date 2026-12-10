<?php

declare(strict_types=1);

return [

    'De uitvoeringsvalidatie vereist een actieve UTC-transactie.' => [
        'nl' => 'De uitvoeringsvalidatie vereist een actieve UTC-transactie.',
        'en' => 'Execution validation requires an active UTC transaction.',
        'de' => 'Die Ausführungsvalidierung erfordert eine aktive UTC-Transaktion.',
        'fr' => 'La validation de l’exécution nécessite une transaction UTC active.',
        'es' => 'La validación de la ejecución requiere una transacción UTC activa.',
    ],

    'De correctiebatch heeft een ongeldige UUID.' => [
        'nl' => 'De correctiebatch heeft een ongeldige UUID.',
        'en' => 'The correction batch has an invalid UUID.',
        'de' => 'Der Korrekturbatch hat eine ungültige UUID.',
        'fr' => 'Le lot de correction possède un UUID invalide.',
        'es' => 'El lote de corrección tiene un UUID no válido.',
    ],

    'De correctiebatch bestaat niet.' => [
        'nl' => 'De correctiebatch bestaat niet.',
        'en' => 'The correction batch does not exist.',
        'de' => 'Der Korrekturbatch existiert nicht.',
        'fr' => 'Le lot de correction n’existe pas.',
        'es' => 'El lote de corrección no existe.',
    ],

    'Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.' => [
        'nl' => 'Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.',
        'en' => 'Only approved correction batches may be executed.',
        'de' => 'Nur genehmigte Korrekturbatches dürfen ausgeführt werden.',
        'fr' => 'Seuls les lots de correction approuvés peuvent être exécutés.',
        'es' => 'Solo se pueden ejecutar los lotes de corrección aprobados.',
    ],

    'De gestarte correctiebatch heeft een ongeldige status.' => [
        'nl' => 'De gestarte correctiebatch heeft een ongeldige status.',
        'en' => 'The started correction batch has an invalid status.',
        'de' => 'Der gestartete Korrekturbatch hat einen ungültigen Status.',
        'fr' => 'Le lot de correction démarré possède un statut invalide.',
        'es' => 'El lote de corrección iniciado tiene un estado no válido.',
    ],

    'De databaseomgeving komt niet overeen met de correctiebatch.' => [
        'nl' => 'De databaseomgeving komt niet overeen met de correctiebatch.',
        'en' => 'The database environment does not match the correction batch.',
        'de' => 'Die Datenbankumgebung stimmt nicht mit dem Korrekturbatch überein.',
        'fr' => 'L’environnement de base de données ne correspond pas au lot de correction.',
        'es' => 'El entorno de la base de datos no coincide con el lote de corrección.',
    ],

    'De correctiebatch bevat inconsistente aantallen.' => [
        'nl' => 'De correctiebatch bevat inconsistente aantallen.',
        'en' => 'The correction batch contains inconsistent counts.',
        'de' => 'Der Korrekturbatch enthält inkonsistente Anzahlen.',
        'fr' => 'Le lot de correction contient des nombres incohérents.',
        'es' => 'El lote de corrección contiene cantidades incoherentes.',
    ],

    'De correctiebatch bevat ongeldige uitvoeringsgegevens.' => [
        'nl' => 'De correctiebatch bevat ongeldige uitvoeringsgegevens.',
        'en' => 'The correction batch contains invalid execution data.',
        'de' => 'Der Korrekturbatch enthält ungültige Ausführungsdaten.',
        'fr' => 'Le lot de correction contient des données d’exécution invalides.',
        'es' => 'El lote de corrección contiene datos de ejecución no válidos.',
    ],

    'De correctiebatch komt niet overeen met de startregistratie.' => [
        'nl' => 'De correctiebatch komt niet overeen met de startregistratie.',
        'en' => 'The correction batch does not match the start registration.',
        'de' => 'Der Korrekturbatch stimmt nicht mit der Startregistrierung überein.',
        'fr' => 'Le lot de correction ne correspond pas à l’enregistrement du démarrage.',
        'es' => 'El lote de corrección no coincide con el registro de inicio.',
    ],

    'De correctiebatch bevat eerdere herstelpogingen.' => [
        'nl' => 'De correctiebatch bevat eerdere herstelpogingen.',
        'en' => 'The correction batch contains previous recovery attempts.',
        'de' => 'Der Korrekturbatch enthält frühere Wiederherstellungsversuche.',
        'fr' => 'Le lot de correction contient des tentatives de récupération antérieures.',
        'es' => 'El lote de corrección contiene intentos de recuperación anteriores.',
    ],

    'Het aantal correctielogs komt niet overeen met de batch.' => [
        'nl' => 'Het aantal correctielogs komt niet overeen met de batch.',
        'en' => 'The number of correction logs does not match the batch.',
        'de' => 'Die Anzahl der Korrekturprotokolle stimmt nicht mit dem Batch überein.',
        'fr' => 'Le nombre de journaux de correction ne correspond pas au lot.',
        'es' => 'El número de registros de corrección no coincide con el lote.',
    ],

    'Een correctielog bevat eerdere uitvoeringsgegevens.' => [
        'nl' => 'Een correctielog bevat eerdere uitvoeringsgegevens.',
        'en' => 'A correction log contains previous execution data.',
        'de' => 'Ein Korrekturprotokoll enthält frühere Ausführungsdaten.',
        'fr' => 'Un journal de correction contient des données d’exécution antérieures.',
        'es' => 'Un registro de corrección contiene datos de ejecución anteriores.',
    ],

    'Een goedgekeurd correctielog is inconsistent.' => [
        'nl' => 'Een goedgekeurd correctielog is inconsistent.',
        'en' => 'An approved correction log is inconsistent.',
        'de' => 'Ein genehmigtes Korrekturprotokoll ist inkonsistent.',
        'fr' => 'Un journal de correction approuvé est incohérent.',
        'es' => 'Un registro de corrección aprobado es incoherente.',
    ],

    'Een overgeslagen correctielog is inconsistent.' => [
        'nl' => 'Een overgeslagen correctielog is inconsistent.',
        'en' => 'A skipped correction log is inconsistent.',
        'de' => 'Ein übersprungenes Korrekturprotokoll ist inkonsistent.',
        'fr' => 'Un journal de correction ignoré est incohérent.',
        'es' => 'Un registro de corrección omitido es incoherente.',
    ],

    'Een correctielog heeft een ongeldige uitvoeringsstatus.' => [
        'nl' => 'Een correctielog heeft een ongeldige uitvoeringsstatus.',
        'en' => 'A correction log has an invalid execution status.',
        'de' => 'Ein Korrekturprotokoll hat einen ungültigen Ausführungsstatus.',
        'fr' => 'Un journal de correction possède un statut d’exécution invalide.',
        'es' => 'Un registro de corrección tiene un estado de ejecución no válido.',
    ],

    'De logstatussen komen niet overeen met de batchaantallen.' => [
        'nl' => 'De logstatussen komen niet overeen met de batchaantallen.',
        'en' => 'The log statuses do not match the batch counts.',
        'de' => 'Die Protokollstatuswerte stimmen nicht mit den Batch-Anzahlen überein.',
        'fr' => 'Les statuts des journaux ne correspondent pas aux nombres du lot.',
        'es' => 'Los estados de los registros no coinciden con las cantidades del lote.',
    ],

    'De correctiebatch bevat dubbele identiteiten.' => [
        'nl' => 'De correctiebatch bevat dubbele identiteiten.',
        'en' => 'The correction batch contains duplicate identities.',
        'de' => 'Der Korrekturbatch enthält doppelte Identitäten.',
        'fr' => 'Le lot de correction contient des identités en double.',
        'es' => 'El lote de corrección contiene identidades duplicadas.',
    ],

    'Het rapport bevat een dubbele geregistreerde identiteit.' => [
        'nl' => 'Het rapport bevat een dubbele geregistreerde identiteit.',
        'en' => 'The report contains a duplicate registered identity.',
        'de' => 'Der Bericht enthält eine doppelte registrierte Identität.',
        'fr' => 'Le rapport contient une identité enregistrée en double.',
        'es' => 'El informe contiene una identidad registrada duplicada.',
    ],

    'Niet alle geregistreerde correctievoorstellen zijn teruggevonden.' => [
        'nl' => 'Niet alle geregistreerde correctievoorstellen zijn teruggevonden.',
        'en' => 'Not all registered correction proposals were found.',
        'de' => 'Nicht alle registrierten Korrekturvorschläge wurden gefunden.',
        'fr' => 'Toutes les propositions de correction enregistrées n’ont pas été retrouvées.',
        'es' => 'No se han encontrado todas las propuestas de corrección registradas.',
    ],

    'De uitvoeringsback-up komt niet overeen met de startregistratie.' => [
        'nl' => 'De uitvoeringsback-up komt niet overeen met de startregistratie.',
        'en' => 'The execution backup does not match the start registration.',
        'de' => 'Die Ausführungssicherung stimmt nicht mit der Startregistrierung überein.',
        'fr' => 'La sauvegarde d’exécution ne correspond pas à l’enregistrement du démarrage.',
        'es' => 'La copia de seguridad de ejecución no coincide con el registro de inicio.',
    ],

];
