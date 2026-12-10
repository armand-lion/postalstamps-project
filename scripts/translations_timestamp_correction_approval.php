<?php

declare(strict_types=1);

return [

    'De correctiebatch heeft een ongeldige UUID.' => [
        'nl' => 'De correctiebatch heeft een ongeldige UUID.',
        'en' => 'The correction batch has an invalid UUID.',
        'de' => 'Der Korrekturbatch hat eine ungültige UUID.',
        'fr' => 'Le lot de correction possède un UUID invalide.',
        'es' => 'El lote de corrección tiene un UUID no válido.',
    ],

    'Een geldige verantwoordelijke voor de goedkeuring is verplicht.' => [
        'nl' => 'Een geldige verantwoordelijke voor de goedkeuring is verplicht.',
        'en' => 'A valid person responsible for the approval is required.',
        'de' => 'Eine gültige verantwortliche Person für die Freigabe ist erforderlich.',
        'fr' => 'Une personne responsable valide pour l’approbation est obligatoire.',
        'es' => 'Se requiere una persona responsable válida para la aprobación.',
    ],

    'Het aantal correctielogs komt niet overeen met de geregistreerde selectie.' => [
        'nl' => 'Het aantal correctielogs komt niet overeen met de geregistreerde selectie.',
        'en' => 'The number of correction logs does not match the registered selection.',
        'de' => 'Die Anzahl der Korrekturprotokolle stimmt nicht mit der registrierten Auswahl überein.',
        'fr' => 'Le nombre de journaux de correction ne correspond pas à la sélection enregistrée.',
        'es' => 'El número de registros de corrección no coincide con la selección registrada.',
    ],

    'De goedkeuringsselectie bevat een onbekend correctielog.' => [
        'nl' => 'De goedkeuringsselectie bevat een onbekend correctielog.',
        'en' => 'The approval selection contains an unknown correction log.',
        'de' => 'Die Freigabeauswahl enthält ein unbekanntes Korrekturprotokoll.',
        'fr' => 'La sélection d’approbation contient un journal de correction inconnu.',
        'es' => 'La selección de aprobación contiene un registro de corrección desconocido.',
    ],

    'Het rapport bevat een dubbele geregistreerde identiteit.' => [
        'nl' => 'Het rapport bevat een dubbele geregistreerde identiteit.',
        'en' => 'The report contains a duplicate registered identity.',
        'de' => 'Der Bericht enthält eine doppelte registrierte Identität.',
        'fr' => 'Le rapport contient une identité enregistrée en double.',
        'es' => 'El informe contiene una identidad registrada duplicada.',
    ],

    'Niet alle geregistreerde correctielogs zijn teruggevonden in het rapport.' => [
        'nl' => 'Niet alle geregistreerde correctielogs zijn teruggevonden in het rapport.',
        'en' => 'Not all registered correction logs were found in the report.',
        'de' => 'Nicht alle registrierten Korrekturprotokolle wurden im Bericht gefunden.',
        'fr' => 'Tous les journaux de correction enregistrés n’ont pas été retrouvés dans le rapport.',
        'es' => 'No se encontraron todos los registros de corrección registrados en el informe.',
    ],

    'De integriteitshash van de goedkeuring kon niet worden opgeslagen.' => [
        'nl' => 'De integriteitshash van de goedkeuring kon niet worden opgeslagen.',
        'en' => 'The approval integrity hash could not be saved.',
        'de' => 'Der Integritäts-Hash der Freigabe konnte nicht gespeichert werden.',
        'fr' => 'Le hachage d’intégrité de l’approbation n’a pas pu être enregistré.',
        'es' => 'No se pudo guardar el hash de integridad de la aprobación.',
    ],

    'De databasegoedkeuring is opgeslagen, maar de definitieve publicatie van de goedkeuringsdocumenten is mislukt. Herstel is noodzakelijk voor correctiebatch :uuid.' => [
        'nl' => 'De databasegoedkeuring is opgeslagen, maar de definitieve publicatie van de goedkeuringsdocumenten is mislukt. Herstel is noodzakelijk voor correctiebatch :uuid.',
        'en' => 'The database approval has been saved, but the final publication of the approval documents failed. Recovery is required for correction batch :uuid.',
        'de' => 'Die Datenbankfreigabe wurde gespeichert, aber die endgültige Veröffentlichung der Freigabedokumente ist fehlgeschlagen. Für den Korrekturbatch :uuid ist eine Wiederherstellung erforderlich.',
        'fr' => 'L’approbation en base de données a été enregistrée, mais la publication finale des documents d’approbation a échoué. Une récupération est nécessaire pour le lot de correction :uuid.',
        'es' => 'La aprobación en la base de datos se ha guardado, pero ha fallado la publicación definitiva de los documentos de aprobación. Es necesaria una recuperación para el lote de corrección :uuid.',
    ],

    'Minimaal één correctievoorstel moet worden goedgekeurd.' => [
        'nl' => 'Minimaal één correctievoorstel moet worden goedgekeurd.',
        'en' => 'At least one correction proposal must be approved.',
        'de' => 'Mindestens ein Korrekturvorschlag muss genehmigt werden.',
        'fr' => 'Au moins une proposition de correction doit être approuvée.',
        'es' => 'Se debe aprobar al menos una propuesta de corrección.',
    ],

    'De goedkeuringsselectie bevat een ongeldige identiteitshash.' => [
        'nl' => 'De goedkeuringsselectie bevat een ongeldige identiteitshash.',
        'en' => 'The approval selection contains an invalid identity hash.',
        'de' => 'Die Freigabeauswahl enthält einen ungültigen Identitäts-Hash.',
        'fr' => 'La sélection d’approbation contient un hachage d’identité invalide.',
        'es' => 'La selección de aprobación contiene un hash de identidad no válido.',
    ],

    'De goedkeuringsselectie bevat een dubbele identiteitshash.' => [
        'nl' => 'De goedkeuringsselectie bevat een dubbele identiteitshash.',
        'en' => 'The approval selection contains a duplicate identity hash.',
        'de' => 'Die Freigabeauswahl enthält einen doppelten Identitäts-Hash.',
        'fr' => 'La sélection d’approbation contient un hachage d’identité en double.',
        'es' => 'La selección de aprobación contiene un hash de identidad duplicado.',
    ],

    'De opgegeven correctiebatch bestaat niet.' => [
        'nl' => 'De opgegeven correctiebatch bestaat niet.',
        'en' => 'The specified correction batch does not exist.',
        'de' => 'Der angegebene Korrekturbatch existiert nicht.',
        'fr' => 'Le lot de correction spécifié n’existe pas.',
        'es' => 'El lote de corrección especificado no existe.',
    ],

    'Uitsluitend een wachtende correctiebatch kan worden goedgekeurd' => [
        'nl' => 'Uitsluitend een wachtende correctiebatch kan worden goedgekeurd.',
        'en' => 'Only a pending correction batch can be approved.',
        'de' => 'Nur ein ausstehender Korrekturbatch kann genehmigt werden.',
        'fr' => 'Seul un lot de correction en attente peut être approuvé.',
        'es' => 'Solo se puede aprobar un lote de corrección pendiente.',
    ],

    'De correctiebatch behoort tot een andere databaseomgeving.' => [
        'nl' => 'De correctiebatch behoort tot een andere databaseomgeving.',
        'en' => 'The correction batch belongs to a different database environment.',
        'de' => 'Der Korrekturbatch gehört zu einer anderen Datenbankumgebung.',
        'fr' => 'Le lot de correction appartient à un autre environnement de base de données.',
        'es' => 'El lote de corrección pertenece a un entorno de base de datos diferente.',
    ],

    'De correctiebatch bevat inconsistente registratiegegevens.' => [
        'nl' => 'De correctiebatch bevat inconsistente registratiegegevens.',
        'en' => 'The correction batch contains inconsistent registration data.',
        'de' => 'Der Korrekturbatch enthält inkonsistente Registrierungsdaten.',
        'fr' => 'Le lot de correction contient des données d’enregistrement incohérentes.',
        'es' => 'El lote de corrección contiene datos de registro incoherentes.',
    ],

    'Een correctielog bevat een ongeldige status of uitvoeringsgegevens.' => [
        'nl' => 'Een correctielog bevat een ongeldige status of uitvoeringsgegevens.',
        'en' => 'A correction log contains an invalid status or execution data.',
        'de' => 'Ein Korrekturprotokoll enthält einen ungültigen Status oder Ausführungsdaten.',
        'fr' => 'Un journal de correction contient un statut ou des données d’exécution invalides.',
        'es' => 'Un registro de corrección contiene un estado o datos de ejecución no válidos.',
    ],

    'Het correctielog kon niet worden goedgekeurd.' => [
        'nl' => 'Het correctielog kon niet worden goedgekeurd.',
        'en' => 'The correction log could not be approved.',
        'de' => 'Das Korrekturprotokoll konnte nicht genehmigt werden.',
        'fr' => 'Le journal de correction n’a pas pu être approuvé.',
        'es' => 'No se pudo aprobar el registro de corrección.',
    ],

    'Het overgeslagen correctielog kon niet worden opgeslagen.' => [
        'nl' => 'Het overgeslagen correctielog kon niet worden opgeslagen.',
        'en' => 'The skipped correction log could not be saved.',
        'de' => 'Das übersprungene Korrekturprotokoll konnte nicht gespeichert werden.',
        'fr' => 'Le journal de correction ignoré n’a pas pu être enregistré.',
        'es' => 'No se pudo guardar el registro de corrección omitido.',
    ],

    'De goedkeuringsaantallen zijn inconsistent.' => [
        'nl' => 'De goedkeuringsaantallen zijn inconsistent.',
        'en' => 'The approval counts are inconsistent.',
        'de' => 'Die Freigabezahlen sind inkonsistent.',
        'fr' => 'Les nombres d’approbations sont incohérents.',
        'es' => 'Los recuentos de aprobaciones son incoherentes.',
    ],

    'De correctiebatch kon niet worden goedgekeurd.' => [
        'nl' => 'De correctiebatch kon niet worden goedgekeurd.',
        'en' => 'The correction batch could not be approved.',
        'de' => 'Der Korrekturbatch konnte nicht genehmigt werden.',
        'fr' => 'Le lot de correction n’a pas pu être approuvé.',
        'es' => 'No se pudo aprobar el lote de corrección.',
    ],

];
