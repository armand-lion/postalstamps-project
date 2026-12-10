<?php

declare(strict_types=1);

return [

    // RuntimeException-meldingen

    'De herstelrapportage bevat een ongeldige UUID.' => [
        'nl' => 'De herstelrapportage bevat een ongeldige UUID.',
        'en' => 'The reversion report contains an invalid UUID.',
        'de' => 'Der Wiederherstellungsbericht enthält eine ungültige UUID.',
        'fr' => 'Le rapport de réversion contient un UUID invalide.',
        'es' => 'El informe de reversión contiene un UUID no válido.',
    ],

    'De SHA256-hash van de herstelrapportage is ongeldig.' => [
        'nl' => 'De SHA256-hash van de herstelrapportage is ongeldig.',
        'en' => 'The SHA256 hash of the reversion report is invalid.',
        'de' => 'Der SHA256-Hash des Wiederherstellungsberichts ist ungültig.',
        'fr' => 'Le hachage SHA256 du rapport de réversion est invalide.',
        'es' => 'El hash SHA256 del informe de reversión no es válido.',
    ],

    'Er bestaat al een rapportmap voor deze herstelpoging.' => [
        'nl' => 'Er bestaat al een rapportmap voor deze herstelpoging.',
        'en' => 'A report directory already exists for this reversion attempt.',
        'de' => 'Für diesen Wiederherstellungsversuch existiert bereits ein Berichtsverzeichnis.',
        'fr' => 'Un répertoire de rapport existe déjà pour cette tentative de réversion.',
        'es' => 'Ya existe un directorio de informes para este intento de reversión.',
    ],

    'De tijdelijke herstelrapportmap kon niet worden aangemaakt.' => [
        'nl' => 'De tijdelijke herstelrapportmap kon niet worden aangemaakt.',
        'en' => 'The temporary reversion report directory could not be created.',
        'de' => 'Das temporäre Wiederherstellungsberichtsverzeichnis konnte nicht erstellt werden.',
        'fr' => 'Le répertoire temporaire du rapport de réversion n’a pas pu être créé.',
        'es' => 'No se pudo crear el directorio temporal del informe de reversión.',
    ],

    'De herstelrapportage behoort niet tot een actieve herstelpoging.' => [
        'nl' => 'De herstelrapportage behoort niet tot een actieve herstelpoging.',
        'en' => 'The reversion report does not belong to an active reversion attempt.',
        'de' => 'Der Wiederherstellungsbericht gehört zu keinem aktiven Wiederherstellungsversuch.',
        'fr' => 'Le rapport de réversion n’appartient à aucune tentative de réversion active.',
        'es' => 'El informe de reversión no pertenece a ningún intento de reversión activo.',
    ],

    'De herstelrapportage bevat onvolledige startgegevens.' => [
        'nl' => 'De herstelrapportage bevat onvolledige startgegevens.',
        'en' => 'The reversion report contains incomplete initial data.',
        'de' => 'Der Wiederherstellungsbericht enthält unvollständige Anfangsdaten.',
        'fr' => 'Le rapport de réversion contient des données initiales incomplètes.',
        'es' => 'El informe de reversión contiene datos iniciales incompletos.',
    ],

    'Het aantal herstelde timestamps komt niet overeen met de batchtellers.' => [
        'nl' => 'Het aantal herstelde timestamps komt niet overeen met de batchtellers.',
        'en' => 'The number of reverted timestamps does not match the batch counters.',
        'de' => 'Die Anzahl der zurückgesetzten Zeitstempel stimmt nicht mit den Batch-Zählern überein.',
        'fr' => 'Le nombre d’horodatages rétablis ne correspond pas aux compteurs du lot.',
        'es' => 'El número de marcas de tiempo revertidas no coincide con los contadores del lote.',
    ],

    'De herstelrapportage bevat een ongeldige timestamp.' => [
        'nl' => 'De herstelrapportage bevat een ongeldige timestamp.',
        'en' => 'The reversion report contains an invalid timestamp.',
        'de' => 'Der Wiederherstellungsbericht enthält einen ungültigen Zeitstempel.',
        'fr' => 'Le rapport de réversion contient un horodatage invalide.',
        'es' => 'El informe de reversión contiene una marca de tiempo no válida.',
    ],

    'De herstelrapportage bevat een dubbele timestamp.' => [
        'nl' => 'De herstelrapportage bevat een dubbele timestamp.',
        'en' => 'The reversion report contains a duplicate timestamp.',
        'de' => 'Der Wiederherstellungsbericht enthält einen doppelten Zeitstempel.',
        'fr' => 'Le rapport de réversion contient un horodatage en double.',
        'es' => 'El informe de reversión contiene una marca de tiempo duplicada.',
    ],

    'De herstelrapportage bevat afwijkende tabel- of recordtellers.' => [
        'nl' => 'De herstelrapportage bevat afwijkende tabel- of recordtellers.',
        'en' => 'The reversion report contains inconsistent table or record counters.',
        'de' => 'Der Wiederherstellungsbericht enthält abweichende Tabellen- oder Datensatzzähler.',
        'fr' => 'Le rapport de réversion contient des compteurs de tables ou d’enregistrements incohérents.',
        'es' => 'El informe de reversión contiene contadores de tablas o registros incoherentes.',
    ],

    'De herstelrapportage bevat ongeldige chronologiegegevens.' => [
        'nl' => 'De herstelrapportage bevat ongeldige chronologiegegevens.',
        'en' => 'The reversion report contains invalid chronology data.',
        'de' => 'Der Wiederherstellungsbericht enthält ungültige Chronologiedaten.',
        'fr' => 'Le rapport de réversion contient des données chronologiques invalides.',
        'es' => 'El informe de reversión contiene datos cronológicos no válidos.',
    ],

    'De herstelrapportage bevat een ontoelaatbare chronologische afwijking.' => [
        'nl' => 'De herstelrapportage bevat een ontoelaatbare chronologische afwijking.',
        'en' => 'The reversion report contains an unacceptable chronological deviation.',
        'de' => 'Der Wiederherstellungsbericht enthält eine unzulässige chronologische Abweichung.',
        'fr' => 'Le rapport de réversion contient un écart chronologique inacceptable.',
        'es' => 'El informe de reversión contiene una desviación cronológica inadmisible.',
    ],

    'De herstelrapportmap kon niet worden gelezen.' => [
        'nl' => 'De herstelrapportmap kon niet worden gelezen.',
        'en' => 'The reversion report directory could not be read.',
        'de' => 'Das Wiederherstellungsberichtsverzeichnis konnte nicht gelesen werden.',
        'fr' => 'Le répertoire du rapport de réversion n’a pas pu être lu.',
        'es' => 'No se pudo leer el directorio del informe de reversión.',
    ],

    'De herstelrapportmap bevat ontbrekende of onverwachte bestanden.' => [
        'nl' => 'De herstelrapportmap bevat ontbrekende of onverwachte bestanden.',
        'en' => 'The reversion report directory contains missing or unexpected files.',
        'de' => 'Das Wiederherstellungsberichtsverzeichnis enthält fehlende oder unerwartete Dateien.',
        'fr' => 'Le répertoire du rapport de réversion contient des fichiers manquants ou inattendus.',
        'es' => 'El directorio del informe de reversión contiene archivos faltantes o inesperados.',
    ],

    'Het JSON-herstelrapport kon niet worden gelezen.' => [
        'nl' => 'Het JSON-herstelrapport kon niet worden gelezen.',
        'en' => 'The JSON reversion report could not be read.',
        'de' => 'Der JSON-Wiederherstellungsbericht konnte nicht gelesen werden.',
        'fr' => 'Le rapport de réversion JSON n’a pas pu être lu.',
        'es' => 'No se pudo leer el informe de reversión JSON.',
    ],

    'De SHA256-hash van het herstelrapport komt niet overeen.' => [
        'nl' => 'De SHA256-hash van het herstelrapport komt niet overeen.',
        'en' => 'The SHA256 hash of the reversion report does not match.',
        'de' => 'Der SHA256-Hash des Wiederherstellungsberichts stimmt nicht überein.',
        'fr' => 'Le hachage SHA256 du rapport de réversion ne correspond pas.',
        'es' => 'El hash SHA256 del informe de reversión no coincide.',
    ],

    'Het herstelrapport bevat ongeldige documentmetadata.' => [
        'nl' => 'Het herstelrapport bevat ongeldige documentmetadata.',
        'en' => 'The reversion report contains invalid document metadata.',
        'de' => 'Der Wiederherstellungsbericht enthält ungültige Dokumentmetadaten.',
        'fr' => 'Le rapport de réversion contient des métadonnées de document invalides.',
        'es' => 'El informe de reversión contiene metadatos de documento no válidos.',
    ],

    'Het herstelrapport bevat ongeldige integriteitsmetadata.' => [
        'nl' => 'Het herstelrapport bevat ongeldige integriteitsmetadata.',
        'en' => 'The reversion report contains invalid integrity metadata.',
        'de' => 'Der Wiederherstellungsbericht enthält ungültige Integritätsmetadaten.',
        'fr' => 'Le rapport de réversion contient des métadonnées d’intégrité invalides.',
        'es' => 'El informe de reversión contiene metadatos de integridad no válidos.',
    ],

    'Het herstelrapport is tijdens de verificatie gewijzigd.' => [
        'nl' => 'Het herstelrapport is tijdens de verificatie gewijzigd.',
        'en' => 'The reversion report was modified during verification.',
        'de' => 'Der Wiederherstellungsbericht wurde während der Überprüfung geändert.',
        'fr' => 'Le rapport de réversion a été modifié pendant la vérification.',
        'es' => 'El informe de reversión se modificó durante la verificación.',
    ],

    'De definitieve herstelrapportmap bestaat al.' => [
        'nl' => 'De definitieve herstelrapportmap bestaat al.',
        'en' => 'The final reversion report directory already exists.',
        'de' => 'Das endgültige Wiederherstellungsberichtsverzeichnis existiert bereits.',
        'fr' => 'Le répertoire final du rapport de réversion existe déjà.',
        'es' => 'El directorio definitivo del informe de reversión ya existe.',
    ],

    'De herstelrapporten konden niet worden gepubliceerd.' => [
        'nl' => 'De herstelrapporten konden niet worden gepubliceerd.',
        'en' => 'The reversion reports could not be published.',
        'de' => 'Die Wiederherstellungsberichte konnten nicht veröffentlicht werden.',
        'fr' => 'Les rapports de réversion n’ont pas pu être publiés.',
        'es' => 'No se pudieron publicar los informes de reversión.',
    ],

    'De voltooide herstelregistratie is inconsistent.' => [
        'nl' => 'De voltooide herstelregistratie is inconsistent.',
        'en' => 'The completed reversion record is inconsistent.',
        'de' => 'Die abgeschlossene Wiederherstellungsregistrierung ist inkonsistent.',
        'fr' => 'L’enregistrement de réversion terminé est incohérent.',
        'es' => 'El registro de reversión completado es incoherente.',
    ],

    'Een correctielog behoort niet tot de herstelbatch.' => [
        'nl' => 'Een correctielog behoort niet tot de herstelbatch.',
        'en' => 'A correction log does not belong to the reversion batch.',
        'de' => 'Ein Korrekturprotokoll gehört nicht zum Wiederherstellungsbatch.',
        'fr' => 'Un journal de correction n’appartient pas au lot de réversion.',
        'es' => 'Un registro de corrección no pertenece al lote de reversión.',
    ],

    'Een hersteld correctielog is inconsistent.' => [
        'nl' => 'Een hersteld correctielog is inconsistent.',
        'en' => 'A reverted correction log is inconsistent.',
        'de' => 'Ein zurückgesetztes Korrekturprotokoll ist inkonsistent.',
        'fr' => 'Un journal de correction rétabli est incohérent.',
        'es' => 'Un registro de corrección revertido es incoherente.',
    ],

    'De herstelregistratie bevat een dubbele timestamp.' => [
        'nl' => 'De herstelregistratie bevat een dubbele timestamp.',
        'en' => 'The reversion record contains a duplicate timestamp.',
        'de' => 'Die Wiederherstellungsregistrierung enthält einen doppelten Zeitstempel.',
        'fr' => 'L’enregistrement de réversion contient un horodatage en double.',
        'es' => 'El registro de reversión contiene una marca de tiempo duplicada.',
    ],

    'De herstelde correctielogs komen niet overeen met de batchtellers.' => [
        'nl' => 'De herstelde correctielogs komen niet overeen met de batchtellers.',
        'en' => 'The reverted correction logs do not match the batch counters.',
        'de' => 'Die zurückgesetzten Korrekturprotokolle stimmen nicht mit den Batch-Zählern überein.',
        'fr' => 'Les journaux de correction rétablis ne correspondent pas aux compteurs du lot.',
        'es' => 'Los registros de corrección revertidos no coinciden con los contadores del lote.',
    ],

    'Het verificatiemoment van het herstelrapport is ongeldig.' => [
        'nl' => 'Het verificatiemoment van het herstelrapport is ongeldig.',
        'en' => 'The verification timestamp of the reversion report is invalid.',
        'de' => 'Der Verifizierungszeitpunkt des Wiederherstellungsberichts ist ungültig.',
        'fr' => 'L’horodatage de vérification du rapport de réversion est invalide.',
        'es' => 'La marca de tiempo de verificación del informe de reversión no es válida.',
    ],

    'Het herstelrapport komt niet overeen met de geregistreerde herstelgegevens.' => [
        'nl' => 'Het herstelrapport komt niet overeen met de geregistreerde herstelgegevens.',
        'en' => 'The reversion report does not match the recorded reversion data.',
        'de' => 'Der Wiederherstellungsbericht stimmt nicht mit den registrierten Wiederherstellungsdaten überein.',
        'fr' => 'Le rapport de réversion ne correspond pas aux données de réversion enregistrées.',
        'es' => 'El informe de reversión no coincide con los datos de reversión registrados.',
    ],

    // Rapporttitel en rapportlabels

    'HERSTEL HISTORISCHE TIMESTAMPCORRECTIES' => [
        'nl' => 'HERSTEL HISTORISCHE TIMESTAMPCORRECTIES',
        'en' => 'REVERSAL OF HISTORICAL TIMESTAMP CORRECTIONS',
        'de' => 'RÜCKGÄNGIGMACHUNG HISTORISCHER TIMESTAMP-KORREKTUREN',
        'fr' => 'ANNULATION DES CORRECTIONS HISTORIQUES DES HORODATAGES',
        'es' => 'REVERSIÓN DE CORRECCIONES HISTÓRICAS DE MARCAS DE TIEMPO',
    ],

    'Herstelpoging UUID:' => [
        'nl' => 'Herstelpoging UUID:',
        'en' => 'Reversion attempt UUID:',
        'de' => 'UUID des Wiederherstellungsversuchs:',
        'fr' => 'UUID de la tentative de réversion :',
        'es' => 'UUID del intento de reversión:',
    ],

    'Goedkeuring SHA256:' => [
        'nl' => 'Goedkeuring SHA256:',
        'en' => 'Approval SHA256:',
        'de' => 'Genehmigungs-SHA256:',
        'fr' => 'SHA256 de l’approbation :',
        'es' => 'SHA256 de la aprobación:',
    ],

    'Herstelbackup:' => [
        'nl' => 'Herstelbackup:',
        'en' => 'Reversion backup:',
        'de' => 'Wiederherstellungssicherung:',
        'fr' => 'Sauvegarde de réversion :',
        'es' => 'Copia de seguridad de reversión:',
    ],

    'Herstelbackup SHA256:' => [
        'nl' => 'Herstelbackup SHA256:',
        'en' => 'Reversion backup SHA256:',
        'de' => 'SHA256 der Wiederherstellungssicherung:',
        'fr' => 'SHA256 de la sauvegarde de réversion :',
        'es' => 'SHA256 de la copia de seguridad de reversión:',
    ],

    'Gestart op (UTC):' => [
        'nl' => 'Gestart op (UTC):',
        'en' => 'Started at (UTC):',
        'de' => 'Gestartet am (UTC):',
        'fr' => 'Démarré le (UTC) :',
        'es' => 'Iniciado el (UTC):',
    ],

    'Geverifieerd op (UTC):' => [
        'nl' => 'Geverifieerd op (UTC):',
        'en' => 'Verified at (UTC):',
        'de' => 'Verifiziert am (UTC):',
        'fr' => 'Vérifié le (UTC) :',
        'es' => 'Verificado el (UTC):',
    ],

    'Oorspronkelijk toegepast:' => [
        'nl' => 'Oorspronkelijk toegepast:',
        'en' => 'Originally applied:',
        'de' => 'Ursprünglich angewendet:',
        'fr' => 'Initialement appliqué :',
        'es' => 'Aplicado originalmente:',
    ],

    'Herstelde tabellen:' => [
        'nl' => 'Herstelde tabellen:',
        'en' => 'Reverted tables:',
        'de' => 'Zurückgesetzte Tabellen:',
        'fr' => 'Tables rétablies :',
        'es' => 'Tablas revertidas:',
    ],

    'Herstelde records:' => [
        'nl' => 'Herstelde records:',
        'en' => 'Reverted records:',
        'de' => 'Zurückgesetzte Datensätze:',
        'fr' => 'Enregistrements rétablis :',
        'es' => 'Registros revertidos:',
    ],

    'Herstelde timestamps:' => [
        'nl' => 'Herstelde timestamps:',
        'en' => 'Reverted timestamps:',
        'de' => 'Zurückgesetzte Zeitstempel:',
        'fr' => 'Horodatages rétablis :',
        'es' => 'Marcas de tiempo revertidas:',
    ],

    'Geverifieerde timestamps:' => [
        'nl' => 'Geverifieerde timestamps:',
        'en' => 'Verified timestamps:',
        'de' => 'Verifizierte Zeitstempel:',
        'fr' => 'Horodatages vérifiés :',
        'es' => 'Marcas de tiempo verificadas:',
    ],

    'HERSTELDE TIMESTAMPS' => [
        'nl' => 'HERSTELDE TIMESTAMPS',
        'en' => 'REVERTED TIMESTAMPS',
        'de' => 'ZURÜCKGESETZTE ZEITSTEMPEL',
        'fr' => 'HORODATAGES RÉTABLIS',
        'es' => 'MARCAS DE TIEMPO REVERTIDAS',
    ],

    'Hersteld (UTC):' => [
        'nl' => 'Hersteld (UTC):',
        'en' => 'Reverted (UTC):',
        'de' => 'Zurückgesetzt (UTC):',
        'fr' => 'Rétabli (UTC) :',
        'es' => 'Revertido (UTC):',
    ],

    'Unix-timestamp:' => [
        'nl' => 'Unix-timestamp:',
        'en' => 'Unix timestamp:',
        'de' => 'Unix-Zeitstempel:',
        'fr' => 'Horodatage Unix :',
        'es' => 'Marca de tiempo Unix:',
    ],

    'Gecontroleerde records:' => [
        'nl' => 'Gecontroleerde records:',
        'en' => 'Checked records:',
        'de' => 'Geprüfte Datensätze:',
        'fr' => 'Enregistrements contrôlés :',
        'es' => 'Registros comprobados:',
    ],

    'Uitgevoerde controles:' => [
        'nl' => 'Uitgevoerde controles:',
        'en' => 'Checks performed:',
        'de' => 'Durchgeführte Prüfungen:',
        'fr' => 'Contrôles effectués :',
        'es' => 'Comprobaciones realizadas:',
    ],

    'Dit rapport bevat de geverifieerde herstelwaarden.' => [
        'nl' => 'Dit rapport bevat de geverifieerde herstelwaarden.',
        'en' => 'This report contains the verified reversion values.',
        'de' => 'Dieser Bericht enthält die verifizierten Wiederherstellungswerte.',
        'fr' => 'Ce rapport contient les valeurs de réversion vérifiées.',
        'es' => 'Este informe contiene los valores de reversión verificados.',
    ],

    'Publicatie vindt uitsluitend plaats na bevestigde databasecommit.' => [
        'nl' => 'Publicatie vindt uitsluitend plaats na bevestigde databasecommit.',
        'en' => 'Publication takes place only after the database commit has been confirmed.',
        'de' => 'Die Veröffentlichung erfolgt ausschließlich nach bestätigtem Datenbank-Commit.',
        'fr' => 'La publication a lieu uniquement après confirmation de la validation de la transaction en base de données.',
        'es' => 'La publicación solo se realiza después de confirmar la confirmación de la transacción en la base de datos.',
    ],

    // Chronologiestatussen

    'Geldig' => [
        'nl' => 'Geldig',
        'en' => 'Valid',
        'de' => 'Gültig',
        'fr' => 'Valide',
        'es' => 'Válido',
    ],

    'Niet van toepassing' => [
        'nl' => 'Niet van toepassing',
        'en' => 'Not applicable',
        'de' => 'Nicht zutreffend',
        'fr' => 'Sans objet',
        'es' => 'No aplicable',
    ],

    'Bestaande afwijking' => [
        'nl' => 'Bestaande afwijking',
        'en' => 'Existing violation',
        'de' => 'Bestehende Abweichung',
        'fr' => 'Écart existant',
        'es' => 'Desviación existente',
    ],

    'Verbeterde afwijking' => [
        'nl' => 'Verbeterde afwijking',
        'en' => 'Improved violation',
        'de' => 'Verbesserte Abweichung',
        'fr' => 'Écart amélioré',
        'es' => 'Desviación mejorada',
    ],

    'Opgeloste afwijking' => [
        'nl' => 'Opgeloste afwijking',
        'en' => 'Resolved violation',
        'de' => 'Behobene Abweichung',
        'fr' => 'Écart résolu',
        'es' => 'Desviación resuelta',
    ],

    // Chronologietypen

    'Recordchronologie' => [
        'nl' => 'Recordchronologie',
        'en' => 'Record chronology',
        'de' => 'Datensatzchronologie',
        'fr' => 'Chronologie de l’enregistrement',
        'es' => 'Cronología del registro',
    ],

    'Geschiedenischronologie' => [
        'nl' => 'Geschiedenischronologie',
        'en' => 'History chronology',
        'de' => 'Verlaufschronologie',
        'fr' => 'Chronologie de l’historique',
        'es' => 'Cronología del historial',
    ],

];
