<?php

declare(strict_types=1);

return [

    'Een batch met herstelpogingen kan niet worden geannuleerd.' => [
        'nl' => 'Een batch met herstelpogingen kan niet worden geannuleerd.',
        'en' => 'A batch with recovery attempts cannot be cancelled.',
        'de' => 'Ein Batch mit Wiederherstellungsversuchen kann nicht storniert werden.',
        'fr' => 'Un lot comportant des tentatives de récupération ne peut pas être annulé.',
        'es' => 'No se puede cancelar un lote que contiene intentos de recuperación.',
    ],

    'Een goedgekeurd correctielog bevat inconsistente gegevens.' => [
        'nl' => 'Een goedgekeurd correctielog bevat inconsistente gegevens.',
        'en' => 'An approved correction log contains inconsistent data.',
        'de' => 'Ein genehmigtes Korrekturprotokoll enthält inkonsistente Daten.',
        'fr' => 'Un journal de correction approuvé contient des données incohérentes.',
        'es' => 'Un registro de corrección aprobado contiene datos incoherentes.',
    ],

    'Een geldige annuleringsreden is verplicht.' => [
        'nl' => 'Een geldige annuleringsreden is verplicht.',
        'en' => 'A valid cancellation reason is required.',
        'de' => 'Ein gültiger Stornierungsgrund ist erforderlich.',
        'fr' => 'Un motif d’annulation valide est obligatoire.',
        'es' => 'Se requiere un motivo de cancelación válido.',
    ],

    'Een geldige verantwoordelijke voor de annulering is verplicht.' => [
        'nl' => 'Een geldige verantwoordelijke voor de annulering is verplicht.',
        'en' => 'A valid person responsible for the cancellation is required.',
        'de' => 'Eine gültige verantwortliche Person für die Stornierung ist erforderlich.',
        'fr' => 'Une personne responsable valide pour l’annulation est obligatoire.',
        'es' => 'Se requiere una persona responsable válida para la cancelación.',
    ],

    'Een overgeslagen correctielog bevat inconsistente gegevens.' => [
        'nl' => 'Een overgeslagen correctielog bevat inconsistente gegevens.',
        'en' => 'A skipped correction log contains inconsistent data.',
        'de' => 'Ein übersprungenes Korrekturprotokoll enthält inkonsistente Daten.',
        'fr' => 'Un journal de correction ignoré contient des données incohérentes.',
        'es' => 'Un registro de corrección omitido contiene datos incoherentes.',
    ],

    'Een geregistreerd correctielog bevat onverwachte goedkeuringsgegevens.' => [
        'nl' => 'Een geregistreerd correctielog bevat onverwachte goedkeuringsgegevens.',
        'en' => 'A registered correction log contains unexpected approval data.',
        'de' => 'Ein registriertes Korrekturprotokoll enthält unerwartete Freigabedaten.',
        'fr' => 'Un journal de correction enregistré contient des données d’approbation inattendues.',
        'es' => 'Un registro de corrección registrado contiene datos de aprobación inesperados.',
    ],

    'Een correctielog bevat onverwachte uitvoeringsgegevens.' => [
        'nl' => 'Een correctielog bevat onverwachte uitvoeringsgegevens.',
        'en' => 'A correction log contains unexpected execution data.',
        'de' => 'Ein Korrekturprotokoll enthält unerwartete Ausführungsdaten.',
        'fr' => 'Un journal de correction contient des données d’exécution inattendues.',
        'es' => 'Un registro de corrección contiene datos de ejecución inesperados.',
    ],

    'Een correctielog heeft een status die annulering verhindert.' => [
        'nl' => 'Een correctielog heeft een status die annulering verhindert.',
        'en' => 'A correction log has a status that prevents cancellation.',
        'de' => 'Ein Korrekturprotokoll hat einen Status, der eine Stornierung verhindert.',
        'fr' => 'Un journal de correction possède un statut qui empêche son annulation.',
        'es' => 'Un registro de corrección tiene un estado que impide su cancelación.',
    ],

    'De annulering van de correctiebatch kon niet worden opgeslagen.' => [
        'nl' => 'De annulering van de correctiebatch kon niet worden opgeslagen.',
        'en' => 'The correction batch cancellation could not be saved.',
        'de' => 'Die Stornierung des Korrekturbatches konnte nicht gespeichert werden.',
        'fr' => 'L’annulation du lot de correction n’a pas pu être enregistrée.',
        'es' => 'No se pudo guardar la cancelación del lote de corrección.',
    ],

    'De correctiebatch bevat inconsistente registratiegegevens.' => [
        'nl' => 'De correctiebatch bevat inconsistente registratiegegevens.',
        'en' => 'The correction batch contains inconsistent registration data.',
        'de' => 'Der Korrekturbatch enthält inkonsistente Registrierungsdaten.',
        'fr' => 'Le lot de correction contient des données d’enregistrement incohérentes.',
        'es' => 'El lote de corrección contiene datos de registro incoherentes.',
    ],

    'De databaseomgeving komt niet overeen met de correctiebatch.' => [
        'nl' => 'De databaseomgeving komt niet overeen met de correctiebatch.',
        'en' => 'The database environment does not match the correction batch.',
        'de' => 'Die Datenbankumgebung stimmt nicht mit dem Korrekturbatch überein.',
        'fr' => 'L’environnement de base de données ne correspond pas au lot de correction.',
        'es' => 'El entorno de la base de datos no coincide con el lote de corrección.',
    ],

    'De databaseannulering is opgeslagen, maar de definitieve publicatie van de annuleringsdocumenten is mislukt. Herstel is noodzakelijk voor correctiebatch :uuid.' => [
        'nl' => 'De databaseannulering is opgeslagen, maar de definitieve publicatie van de annuleringsdocumenten is mislukt. Herstel is noodzakelijk voor correctiebatch :uuid.',
        'en' => 'The database cancellation has been saved, but the final publication of the cancellation documents failed. Recovery is required for correction batch :uuid.',
        'de' => 'Die Datenbankstornierung wurde gespeichert, aber die endgültige Veröffentlichung der Stornierungsdokumente ist fehlgeschlagen. Für den Korrekturbatch :uuid ist eine Wiederherstellung erforderlich.',
        'fr' => 'L’annulation dans la base de données a été enregistrée, mais la publication définitive des documents d’annulation a échoué. Une récupération est nécessaire pour le lot de correction :uuid.',
        'es' => 'La cancelación en la base de datos se ha guardado, pero ha fallado la publicación definitiva de los documentos de cancelación. Es necesario realizar una recuperación para el lote de corrección :uuid.',
    ],

    'De huidige batchstatus staat annulering niet toe.' => [
        'nl' => 'De huidige batchstatus staat annulering niet toe.',
        'en' => 'The current batch status does not allow cancellation.',
        'de' => 'Der aktuelle Batchstatus erlaubt keine Stornierung.',
        'fr' => 'Le statut actuel du lot ne permet pas son annulation.',
        'es' => 'El estado actual del lote no permite su cancelación.',
    ],

    'De goedgekeurde correctiebatch bevat inconsistente logstatussen.' => [
        'nl' => 'De goedgekeurde correctiebatch bevat inconsistente logstatussen.',
        'en' => 'The approved correction batch contains inconsistent log statuses.',
        'de' => 'Der genehmigte Korrekturbatch enthält inkonsistente Protokollstatus.',
        'fr' => 'Le lot de correction approuvé contient des statuts de journal incohérents.',
        'es' => 'El lote de corrección aprobado contiene estados de registro incoherentes.',
    ],

    'De geregistreerde correctiebatch bevat inconsistente logstatussen.' => [
        'nl' => 'De geregistreerde correctiebatch bevat inconsistente logstatussen.',
        'en' => 'The registered correction batch contains inconsistent log statuses.',
        'de' => 'Der registrierte Korrekturbatch enthält inkonsistente Protokollstatus.',
        'fr' => 'Le lot de correction enregistré contient des statuts de journal incohérents.',
        'es' => 'El lote de corrección registrado contiene estados de registro incoherentes.',
    ],

    'De integriteitshash van de annulering kon niet worden opgeslagen.' => [
        'nl' => 'De integriteitshash van de annulering kon niet worden opgeslagen.',
        'en' => 'The cancellation integrity hash could not be saved.',
        'de' => 'Der Integritäts-Hash der Stornierung konnte nicht gespeichert werden.',
        'fr' => 'Le hachage d’intégrité de l’annulation n’a pas pu être enregistré.',
        'es' => 'No se pudo guardar el hash de integridad de la cancelación.',
    ],

    'De te annuleren correctiebatch bestaat niet.' => [
        'nl' => 'De te annuleren correctiebatch bestaat niet.',
        'en' => 'The correction batch to be cancelled does not exist.',
        'de' => 'Der zu stornierende Korrekturbatch existiert nicht.',
        'fr' => 'Le lot de correction à annuler n’existe pas.',
        'es' => 'El lote de corrección que se va a cancelar no existe.',
    ],

    'Het aantal correctielogs komt niet overeen met de batchregistratie.' => [
        'nl' => 'Het aantal correctielogs komt niet overeen met de batchregistratie.',
        'en' => 'The number of correction logs does not match the batch registration.',
        'de' => 'Die Anzahl der Korrekturprotokolle stimmt nicht mit der Batchregistrierung überein.',
        'fr' => 'Le nombre de journaux de correction ne correspond pas à l’enregistrement du lot.',
        'es' => 'El número de registros de corrección no coincide con el registro del lote.',
    ],

    'Ongeldige UUID voor de correctiebatch.' => [
        'nl' => 'Ongeldige UUID voor de correctiebatch.',
        'en' => 'Invalid UUID for the correction batch.',
        'de' => 'Ungültige UUID für den Korrekturbatch.',
        'fr' => 'UUID invalide pour le lot de correction.',
        'es' => 'UUID no válido para el lote de corrección.',
    ],

];
