<?php

declare(strict_types=1);

return [

    'De correctiebatch behoort niet tot de actieve databaseomgeving.' => [
        'nl' => 'De correctiebatch behoort niet tot de actieve databaseomgeving.',
        'en' => 'The correction batch does not belong to the active database environment.',
        'de' => 'Der Korrekturbatch gehört nicht zur aktiven Datenbankumgebung.',
        'fr' => 'Le lot de correction ne fait pas partie de l’environnement de base de données actif.',
        'es' => 'El lote de corrección no pertenece al entorno de base de datos activo.',
    ],

    'Het aantal geregistreerde correctielogs is inconsistent.' => [
        'nl' => 'Het aantal geregistreerde correctielogs is inconsistent.',
        'en' => 'The number of registered correction logs is inconsistent.',
        'de' => 'Die Anzahl der registrierten Korrekturprotokolle ist inkonsistent.',
        'fr' => 'Le nombre de journaux de correction enregistrés est incohérent.',
        'es' => 'El número de registros de corrección registrados es incoherente.',
    ],

    'Een geregistreerde correctie-identiteit komt dubbel voor.' => [
        'nl' => 'Een geregistreerde correctie-identiteit komt dubbel voor.',
        'en' => 'A registered correction identity occurs more than once.',
        'de' => 'Eine registrierte Korrekturidentität kommt mehrfach vor.',
        'fr' => 'Une identité de correction enregistrée apparaît plusieurs fois.',
        'es' => 'Una identidad de corrección registrada aparece más de una vez.',
    ],

    'Een correctielog heeft een onverwachte status.' => [
        'nl' => 'Een correctielog heeft een onverwachte status.',
        'en' => 'A correction log has an unexpected status.',
        'de' => 'Ein Korrekturprotokoll hat einen unerwarteten Status.',
        'fr' => 'Un journal de correction possède un statut inattendu.',
        'es' => 'Un registro de corrección tiene un estado inesperado.',
    ],

    'Niet alle geregistreerde timestamps konden worden geverifieerd.' => [
        'nl' => 'Niet alle geregistreerde timestamps konden worden geverifieerd.',
        'en' => 'Not all registered timestamps could be verified.',
        'de' => 'Nicht alle registrierten Zeitstempel konnten überprüft werden.',
        'fr' => 'Tous les horodatages enregistrés n’ont pas pu être vérifiés.',
        'es' => 'No se pudieron verificar todas las marcas de tiempo registradas.',
    ],

    'Een actieve uitvoeringsbatch bevat onverwachte herstelpogingen.' => [
        'nl' => 'Een actieve uitvoeringsbatch bevat onverwachte herstelpogingen.',
        'en' => 'An active execution batch contains unexpected recovery attempts.',
        'de' => 'Ein aktiver Ausführungsbatch enthält unerwartete Wiederherstellungsversuche.',
        'fr' => 'Un lot d’exécution actif contient des tentatives de récupération inattendues.',
        'es' => 'Un lote de ejecución activo contiene intentos de recuperación inesperados.',
    ],

    'Er is geen unieke actieve herstelpoging gevonden.' => [
        'nl' => 'Er is geen unieke actieve herstelpoging gevonden.',
        'en' => 'No unique active recovery attempt was found.',
        'de' => 'Es wurde kein eindeutiger aktiver Wiederherstellungsversuch gefunden.',
        'fr' => 'Aucune tentative de récupération active et unique n’a été trouvée.',
        'es' => 'No se encontró ningún intento de recuperación activo y único.',
    ],

    'De startdatum van de herstelpoging ontbreekt.' => [
        'nl' => 'De startdatum van de herstelpoging ontbreekt.',
        'en' => 'The recovery attempt start date is missing.',
        'de' => 'Das Startdatum des Wiederherstellungsversuchs fehlt.',
        'fr' => 'La date de début de la tentative de récupération est manquante.',
        'es' => 'Falta la fecha de inicio del intento de recuperación.',
    ],

    'De documentidentificatie is ongeldig.' => [
        'nl' => 'De documentidentificatie is ongeldig.',
        'en' => 'The document identifier is invalid.',
        'de' => 'Die Dokumentidentifikation ist ungültig.',
        'fr' => 'L’identifiant du document est invalide.',
        'es' => 'El identificador del documento no es válido.',
    ],

    'Zowel de tijdelijke als de definitieve documentmap bestaat. Handmatige controle is noodzakelijk.' => [
        'nl' => 'Zowel de tijdelijke als de definitieve documentmap bestaat. Handmatige controle is noodzakelijk.',
        'en' => 'Both the temporary and final document directories exist. Manual inspection is required.',
        'de' => 'Sowohl das temporäre als auch das endgültige Dokumentverzeichnis existiert. Eine manuelle Prüfung ist erforderlich.',
        'fr' => 'Le répertoire temporaire et le répertoire définitif des documents existent tous les deux. Une vérification manuelle est nécessaire.',
        'es' => 'Existen tanto el directorio temporal como el directorio definitivo de documentos. Es necesaria una comprobación manual.',
    ],

    'De tijdelijke en definitieve documenten ontbreken.' => [
        'nl' => 'De tijdelijke en definitieve documenten ontbreken.',
        'en' => 'The temporary and final documents are missing.',
        'de' => 'Die temporären und endgültigen Dokumente fehlen.',
        'fr' => 'Les documents temporaires et définitifs sont manquants.',
        'es' => 'Faltan los documentos temporales y definitivos.',
    ],

    'De voltooide herstelpogingen zijn inconsistent.' => [
        'nl' => 'De voltooide herstelpogingen zijn inconsistent.',
        'en' => 'The completed recovery attempts are inconsistent.',
        'de' => 'Die abgeschlossenen Wiederherstellungsversuche sind inkonsistent.',
        'fr' => 'Les tentatives de récupération terminées sont incohérentes.',
        'es' => 'Los intentos de recuperación completados son incoherentes.',
    ],

    'De gegevens voor de herstelcontrole zijn ongeldig.' => [
        'nl' => 'De gegevens voor de herstelcontrole zijn ongeldig.',
        'en' => 'The recovery verification data is invalid.',
        'de' => 'Die Daten für die Wiederherstellungsprüfung sind ungültig.',
        'fr' => 'Les données de vérification de récupération sont invalides.',
        'es' => 'Los datos de verificación de recuperación no son válidos.',
    ],

    'Voor deze batchstatus is geen herstelprocedure beschikbaar.' => [
        'nl' => 'Voor deze batchstatus is geen herstelprocedure beschikbaar.',
        'en' => 'No recovery procedure is available for this batch status.',
        'de' => 'Für diesen Batchstatus ist kein Wiederherstellungsverfahren verfügbar.',
        'fr' => 'Aucune procédure de récupération n’est disponible pour ce statut de lot.',
        'es' => 'No hay ningún procedimiento de recuperación disponible para este estado del lote.',
    ],

    'Alle oorspronkelijke timestamps zijn geverifieerd.' => [
        'nl' => 'Alle oorspronkelijke timestamps zijn geverifieerd.',
        'en' => 'All original timestamps have been verified.',
        'de' => 'Alle ursprünglichen Zeitstempel wurden überprüft.',
        'fr' => 'Tous les horodatages d’origine ont été vérifiés.',
        'es' => 'Se han verificado todas las marcas de tiempo originales.',
    ],

    'Alle gecorrigeerde timestamps zijn geverifieerd.' => [
        'nl' => 'Alle gecorrigeerde timestamps zijn geverifieerd.',
        'en' => 'All corrected timestamps have been verified.',
        'de' => 'Alle korrigierten Zeitstempel wurden überprüft.',
        'fr' => 'Tous les horodatages corrigés ont été vérifiés.',
        'es' => 'Se han verificado todas las marcas de tiempo corregidas.',
    ],

    'Herstelcontrole: :finding
            Verantwoordelijke: :operator
            Toelichting: :notes' => [
        'nl' => 'Herstelcontrole: :finding
    Verantwoordelijke: :operator
    Toelichting: :notes',
        'en' => 'Recovery verification: :finding
    Responsible person: :operator
    Explanation: :notes',
        'de' => 'Wiederherstellungsprüfung: :finding
    Verantwortliche Person: :operator
    Erläuterung: :notes',
        'fr' => 'Vérification de récupération : :finding
    Responsable : :operator
    Explication : :notes',
        'es' => 'Verificación de recuperación: :finding
    Responsable: :operator
    Explicación: :notes',
    ],

];
