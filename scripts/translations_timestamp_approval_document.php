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

    'Er bestaat al een goedkeuringsmap voor deze correctiebatch.' => [
        'nl' => 'Er bestaat al een goedkeuringsmap voor deze correctiebatch.',
        'en' => 'An approval directory already exists for this correction batch.',
        'de' => 'Für diesen Korrekturbatch existiert bereits ein Freigabeverzeichnis.',
        'fr' => 'Un répertoire d’approbation existe déjà pour ce lot de correction.',
        'es' => 'Ya existe un directorio de aprobación para este lote de corrección.',
    ],

    'De tijdelijke goedkeuringsmap kon niet worden aangemaakt.' => [
        'nl' => 'De tijdelijke goedkeuringsmap kon niet worden aangemaakt.',
        'en' => 'The temporary approval directory could not be created.',
        'de' => 'Das temporäre Freigabeverzeichnis konnte nicht erstellt werden.',
        'fr' => 'Le répertoire temporaire d’approbation n’a pas pu être créé.',
        'es' => 'No se pudo crear el directorio temporal de aprobación.',
    ],

    'Het correctielog bevat geen geldige goedkeuringsbeslissing.' => [
        'nl' => 'Het correctielog bevat geen geldige goedkeuringsbeslissing.',
        'en' => 'The correction log does not contain a valid approval decision.',
        'de' => 'Das Korrekturprotokoll enthält keine gültige Freigabeentscheidung.',
        'fr' => 'Le journal de correction ne contient aucune décision d’approbation valide.',
        'es' => 'El registro de corrección no contiene una decisión de aprobación válida.',
    ],

    'De correctiebatch bevat geen geldige goedkeuring.' => [
        'nl' => 'De correctiebatch bevat geen geldige goedkeuring.',
        'en' => 'The correction batch does not contain a valid approval.',
        'de' => 'Der Korrekturbatch enthält keine gültige Freigabe.',
        'fr' => 'Le lot de correction ne contient aucune approbation valide.',
        'es' => 'El lote de corrección no contiene una aprobación válida.',
    ],

    'Het correctielog behoort niet tot deze correctiebatch.' => [
        'nl' => 'Het correctielog behoort niet tot deze correctiebatch.',
        'en' => 'The correction log does not belong to this correction batch.',
        'de' => 'Das Korrekturprotokoll gehört nicht zu diesem Korrekturbatch.',
        'fr' => 'Le journal de correction n’appartient pas à ce lot de correction.',
        'es' => 'El registro de corrección no pertenece a este lote de corrección.',
    ],

    'De goedkeuring bevat een dubbele recordidentiteit.' => [
        'nl' => 'De goedkeuring bevat een dubbele recordidentiteit.',
        'en' => 'The approval contains a duplicate record identity.',
        'de' => 'Die Freigabe enthält eine doppelte Datensatzidentität.',
        'fr' => 'L’approbation contient une identité d’enregistrement en double.',
        'es' => 'La aprobación contiene una identidad de registro duplicada.',
    ],

    'De goedkeuringsbeslissingen komen niet overeen met de batchtellers.' => [
        'nl' => 'De goedkeuringsbeslissingen komen niet overeen met de batchtellers.',
        'en' => 'The approval decisions do not match the batch counters.',
        'de' => 'Die Freigabeentscheidungen stimmen nicht mit den Batch-Zählern überein.',
        'fr' => 'Les décisions d’approbation ne correspondent pas aux compteurs du lot.',
        'es' => 'Las decisiones de aprobación no coinciden con los contadores del lote.',
    ],

    'Ongeldige goedkeuringsbeslissing.' => [
        'nl' => 'Ongeldige goedkeuringsbeslissing.',
        'en' => 'Invalid approval decision.',
        'de' => 'Ungültige Freigabeentscheidung.',
        'fr' => 'Décision d’approbation invalide.',
        'es' => 'Decisión de aprobación no válida.',
    ],

    'De goedkeuringsmap kon niet worden gelezen.' => [
        'nl' => 'De goedkeuringsmap kon niet worden gelezen.',
        'en' => 'The approval directory could not be read.',
        'de' => 'Das Freigabeverzeichnis konnte nicht gelesen werden.',
        'fr' => 'Le répertoire d’approbation n’a pas pu être lu.',
        'es' => 'No se pudo leer el directorio de aprobación.',
    ],

    'De goedkeuringsmap bevat ontbrekende of onverwachte bestanden.' => [
        'nl' => 'De goedkeuringsmap bevat ontbrekende of onverwachte bestanden.',
        'en' => 'The approval directory contains missing or unexpected files.',
        'de' => 'Das Freigabeverzeichnis enthält fehlende oder unerwartete Dateien.',
        'fr' => 'Le répertoire d’approbation contient des fichiers manquants ou inattendus.',
        'es' => 'El directorio de aprobación contiene archivos faltantes o inesperados.',
    ],

    'De verwachte goedkeuringshash is ongeldig.' => [
        'nl' => 'De verwachte goedkeuringshash is ongeldig.',
        'en' => 'The expected approval hash is invalid.',
        'de' => 'Der erwartete Freigabe-Hash ist ungültig.',
        'fr' => 'Le hachage d’approbation attendu est invalide.',
        'es' => 'El hash de aprobación esperado no es válido.',
    ],

    'Het JSON-goedkeuringsdocument kon niet worden gelezen.' => [
        'nl' => 'Het JSON-goedkeuringsdocument kon niet worden gelezen.',
        'en' => 'The JSON approval document could not be read.',
        'de' => 'Das JSON-Freigabedokument konnte nicht gelesen werden.',
        'fr' => 'Le document d’approbation JSON n’a pas pu être lu.',
        'es' => 'No se pudo leer el documento de aprobación JSON.',
    ],

    'De SHA256-hash van het goedkeuringsdocument komt niet overeen.' => [
        'nl' => 'De SHA256-hash van het goedkeuringsdocument komt niet overeen.',
        'en' => 'The SHA256 hash of the approval document does not match.',
        'de' => 'Der SHA256-Hash des Freigabedokuments stimmt nicht überein.',
        'fr' => 'Le hachage SHA256 du document d’approbation ne correspond pas.',
        'es' => 'El hash SHA256 del documento de aprobación no coincide.',
    ],

    'Het goedkeuringsdocument bevat ongeldige documentmetadata.' => [
        'nl' => 'Het goedkeuringsdocument bevat ongeldige documentmetadata.',
        'en' => 'The approval document contains invalid document metadata.',
        'de' => 'Das Freigabedokument enthält ungültige Dokumentmetadaten.',
        'fr' => 'Le document d’approbation contient des métadonnées de document invalides.',
        'es' => 'El documento de aprobación contiene metadatos de documento no válidos.',
    ],

    'Het goedkeuringsdocument bevat ongeldige integriteitsmetadata.' => [
        'nl' => 'Het goedkeuringsdocument bevat ongeldige integriteitsmetadata.',
        'en' => 'The approval document contains invalid integrity metadata.',
        'de' => 'Das Freigabedokument enthält ungültige Integritätsmetadaten.',
        'fr' => 'Le document d’approbation contient des métadonnées d’intégrité invalides.',
        'es' => 'El documento de aprobación contiene metadatos de integridad no válidos.',
    ],

    'Het goedkeuringsdocument is tijdens de verificatie gewijzigd.' => [
        'nl' => 'Het goedkeuringsdocument is tijdens de verificatie gewijzigd.',
        'en' => 'The approval document was modified during verification.',
        'de' => 'Das Freigabedokument wurde während der Überprüfung geändert.',
        'fr' => 'Le document d’approbation a été modifié pendant la vérification.',
        'es' => 'El documento de aprobación fue modificado durante la verificación.',
    ],

    'De definitieve goedkeuringsmap bestaat al.' => [
        'nl' => 'De definitieve goedkeuringsmap bestaat al.',
        'en' => 'The final approval directory already exists.',
        'de' => 'Das endgültige Freigabeverzeichnis existiert bereits.',
        'fr' => 'Le répertoire final d’approbation existe déjà.',
        'es' => 'El directorio final de aprobación ya existe.',
    ],

    'De goedkeuringsdocumenten konden niet worden gepubliceerd.' => [
        'nl' => 'De goedkeuringsdocumenten konden niet worden gepubliceerd.',
        'en' => 'The approval documents could not be published.',
        'de' => 'Die Freigabedokumente konnten nicht veröffentlicht werden.',
        'fr' => 'Les documents d’approbation n’ont pas pu être publiés.',
        'es' => 'No se pudieron publicar los documentos de aprobación.',
    ],

    'Het tijdelijke goedkeuringsdocument komt niet overeen met de geregistreerde correctiebatch en correctielogs.' => [
        'nl' => 'Het tijdelijke goedkeuringsdocument komt niet overeen met de geregistreerde correctiebatch en correctielogs.',
        'en' => 'The temporary approval document does not match the registered correction batch and correction logs.',
        'de' => 'Das temporäre Freigabedokument stimmt nicht mit dem registrierten Korrekturbatch und den Korrekturprotokollen überein.',
        'fr' => 'Le document temporaire d’approbation ne correspond pas au lot de correction et aux journaux de correction enregistrés.',
        'es' => 'El documento temporal de aprobación no coincide con el lote de corrección y los registros de corrección registrados.',
    ],

    'De opgeslagen goedkeuringshash ontbreekt of is ongeldig.' => [
        'nl' => 'De opgeslagen goedkeuringshash ontbreekt of is ongeldig.',
        'en' => 'The stored approval hash is missing or invalid.',
        'de' => 'Der gespeicherte Freigabe-Hash fehlt oder ist ungültig.',
        'fr' => 'Le hachage d’approbation enregistré est manquant ou invalide.',
        'es' => 'El hash de aprobación almacenado falta o no es válido.',
    ],

    'Het goedkeuringsdocument komt inhoudelijk niet overeen met de geregistreerde correctiebatch en correctielogs.' => [
        'nl' => 'Het goedkeuringsdocument komt inhoudelijk niet overeen met de geregistreerde correctiebatch en correctielogs.',
        'en' => 'The approval document does not match the registered correction batch and correction logs in content.',
        'de' => 'Das Freigabedokument stimmt inhaltlich nicht mit dem registrierten Korrekturbatch und den Korrekturprotokollen überein.',
        'fr' => 'Le contenu du document d’approbation ne correspond pas au lot de correction et aux journaux de correction enregistrés.',
        'es' => 'El contenido del documento de aprobación no coincide con el lote de corrección y los registros de corrección registrados.',
    ],

    'Alleen uitgevoerde correctiebatches komen in aanmerking voor historische goedkeuringsvalidatie.' => [
        'nl' => 'Alleen uitgevoerde correctiebatches komen in aanmerking voor historische goedkeuringsvalidatie.',
        'en' => 'Only applied correction batches are eligible for historical approval validation.',
        'de' => 'Nur ausgeführte Korrekturbatches können für eine historische Freigabevalidierung berücksichtigt werden.',
        'fr' => 'Seuls les lots de correction exécutés peuvent faire l’objet d’une validation historique de l’approbation.',
        'es' => 'Solo los lotes de corrección ejecutados pueden someterse a una validación histórica de aprobación.',
    ],

    'Het correctielog bevat geen geldige historische goedkeuringsbeslissing.' => [
        'nl' => 'Het correctielog bevat geen geldige historische goedkeuringsbeslissing.',
        'en' => 'The correction log does not contain a valid historical approval decision.',
        'de' => 'Das Korrekturprotokoll enthält keine gültige historische Freigabeentscheidung.',
        'fr' => 'Le journal de correction ne contient aucune décision historique d’approbation valide.',
        'es' => 'El registro de corrección no contiene una decisión histórica de aprobación válida.',
    ],

    'GOEDKEURING HISTORISCHE TIMESTAMPCORRECTIES' => [
        'nl' => 'GOEDKEURING HISTORISCHE TIMESTAMPCORRECTIES',
        'en' => 'APPROVAL OF HISTORICAL TIMESTAMP CORRECTIONS',
        'de' => 'FREIGABE HISTORISCHER ZEITSTEMPELKORREKTUREN',
        'fr' => 'APPROBATION DES CORRECTIONS D’HORODATAGES HISTORIQUES',
        'es' => 'APROBACIÓN DE CORRECCIONES DE MARCAS DE TIEMPO HISTÓRICAS',
    ],

    'Batch UUID:' => [
        'nl' => 'Batch UUID:',
        'en' => 'Batch UUID:',
        'de' => 'Batch-UUID:',
        'fr' => 'UUID du lot :',
        'es' => 'UUID del lote:',
    ],

    'Databaseverbinding:' => [
        'nl' => 'Databaseverbinding:',
        'en' => 'Database connection:',
        'de' => 'Datenbankverbindung:',
        'fr' => 'Connexion à la base de données :',
        'es' => 'Conexión a la base de datos:',
    ],

    'Database:' => [
        'nl' => 'Database:',
        'en' => 'Database:',
        'de' => 'Datenbank:',
        'fr' => 'Base de données :',
        'es' => 'Base de datos:',
    ],

    'Rapportidentificatie:' => [
        'nl' => 'Rapportidentificatie:',
        'en' => 'Report identifier:',
        'de' => 'Berichtskennung:',
        'fr' => 'Identifiant du rapport :',
        'es' => 'Identificador del informe:',
    ],

    'Rapport SHA256:' => [
        'nl' => 'Rapport SHA256:',
        'en' => 'Report SHA256:',
        'de' => 'Bericht-SHA256:',
        'fr' => 'SHA256 du rapport :',
        'es' => 'SHA256 del informe:',
    ],

    'Goedgekeurd door:' => [
        'nl' => 'Goedgekeurd door:',
        'en' => 'Approved by:',
        'de' => 'Genehmigt von:',
        'fr' => 'Approuvé par :',
        'es' => 'Aprobado por:',
    ],

    'Goedgekeurd op (UTC):' => [
        'nl' => 'Goedgekeurd op (UTC):',
        'en' => 'Approved on (UTC):',
        'de' => 'Genehmigt am (UTC):',
        'fr' => 'Approuvé le (UTC) :',
        'es' => 'Aprobado el (UTC):',
    ],

    'Opmerkingen:' => [
        'nl' => 'Opmerkingen:',
        'en' => 'Notes:',
        'de' => 'Anmerkungen:',
        'fr' => 'Remarques :',
        'es' => 'Observaciones:',
    ],

    'Geïnventariseerd:' => [
        'nl' => 'Geïnventariseerd:',
        'en' => 'Inventoried:',
        'de' => 'Inventarisiert:',
        'fr' => 'Inventorié :',
        'es' => 'Inventariado:',
    ],

    'Geselecteerd:' => [
        'nl' => 'Geselecteerd:',
        'en' => 'Selected:',
        'de' => 'Ausgewählt:',
        'fr' => 'Sélectionné :',
        'es' => 'Seleccionado:',
    ],

    'Goedgekeurd:' => [
        'nl' => 'Goedgekeurd:',
        'en' => 'Approved:',
        'de' => 'Genehmigt:',
        'fr' => 'Approuvé :',
        'es' => 'Aprobado:',
    ],

    'Overgeslagen:' => [
        'nl' => 'Overgeslagen:',
        'en' => 'Skipped:',
        'de' => 'Übersprungen:',
        'fr' => 'Ignoré :',
        'es' => 'Omitido:',
    ],

    'GOEDKEURINGSBESLISSINGEN' => [
        'nl' => 'GOEDKEURINGSBESLISSINGEN',
        'en' => 'APPROVAL DECISIONS',
        'de' => 'FREIGABEENTSCHEIDUNGEN',
        'fr' => 'DÉCISIONS D’APPROBATION',
        'es' => 'DECISIONES DE APROBACIÓN',
    ],

    'Identiteit:' => [
        'nl' => 'Identiteit:',
        'en' => 'Identity:',
        'de' => 'Identität:',
        'fr' => 'Identité :',
        'es' => 'Identidad:',
    ],

    'Voorstel SHA256:' => [
        'nl' => 'Voorstel SHA256:',
        'en' => 'Proposal SHA256:',
        'de' => 'Vorschlag-SHA256:',
        'fr' => 'SHA256 de la proposition :',
        'es' => 'SHA256 de la propuesta:',
    ],

    'Tabel:' => [
        'nl' => 'Tabel:',
        'en' => 'Table:',
        'de' => 'Tabelle:',
        'fr' => 'Table :',
        'es' => 'Tabla:',
    ],

    'Record:' => [
        'nl' => 'Record:',
        'en' => 'Record:',
        'de' => 'Datensatz:',
        'fr' => 'Enregistrement :',
        'es' => 'Registro:',
    ],

    'Kolom:' => [
        'nl' => 'Kolom:',
        'en' => 'Column:',
        'de' => 'Spalte:',
        'fr' => 'Colonne :',
        'es' => 'Columna:',
    ],

    'Oorspronkelijk (UTC):' => [
        'nl' => 'Oorspronkelijk (UTC):',
        'en' => 'Original (UTC):',
        'de' => 'Ursprünglich (UTC):',
        'fr' => 'Valeur d’origine (UTC) :',
        'es' => 'Original (UTC):',
    ],

    'Voorgesteld (UTC):' => [
        'nl' => 'Voorgesteld (UTC):',
        'en' => 'Proposed (UTC):',
        'de' => 'Vorgeschlagen (UTC):',
        'fr' => 'Valeur proposée (UTC) :',
        'es' => 'Propuesto (UTC):',
    ],

    'Verschil in seconden:' => [
        'nl' => 'Verschil in seconden:',
        'en' => 'Difference in seconds:',
        'de' => 'Differenz in Sekunden:',
        'fr' => 'Différence en secondes :',
        'es' => 'Diferencia en segundos:',
    ],

    'Reden:' => [
        'nl' => 'Reden:',
        'en' => 'Reason:',
        'de' => 'Begründung:',
        'fr' => 'Motif :',
        'es' => 'Motivo:',
    ],

    'Beslissing: ' => [
        'nl' => 'Beslissing: ',
        'en' => 'Decision: ',
        'de' => 'Entscheidung: ',
        'fr' => 'Décision : ',
        'es' => 'Decisión: ',
    ],

    'Goedgekeurd' => [
        'nl' => 'Goedgekeurd',
        'en' => 'Approved',
        'de' => 'Genehmigt',
        'fr' => 'Approuvé',
        'es' => 'Aprobado',
    ],

    'Overgeslagen' => [
        'nl' => 'Overgeslagen',
        'en' => 'Skipped',
        'de' => 'Übersprungen',
        'fr' => 'Ignoré',
        'es' => 'Omitido',
    ],

    'Opmerkingen: ' => [
        'nl' => 'Opmerkingen: ',
        'en' => 'Notes: ',
        'de' => 'Anmerkungen: ',
        'fr' => 'Remarques : ',
        'es' => 'Observaciones: ',
    ],

    'Overslagreden: ' => [
        'nl' => 'Overslagreden: ',
        'en' => 'Reason for skipping: ',
        'de' => 'Grund für das Überspringen: ',
        'fr' => 'Motif de l’omission : ',
        'es' => 'Motivo de la omisión: ',
    ],

    'Dit document registreert uitsluitend de goedkeuring.' => [
        'nl' => 'Dit document registreert uitsluitend de goedkeuring.',
        'en' => 'This document records the approval only.',
        'de' => 'Dieses Dokument dokumentiert ausschließlich die Freigabe.',
        'fr' => 'Ce document consigne uniquement l’approbation.',
        'es' => 'Este documento registra únicamente la aprobación.',
    ],

    'Er zijn hiermee nog geen historische timestamps gewijzigd.' => [
        'nl' => 'Er zijn hiermee nog geen historische timestamps gewijzigd.',
        'en' => 'No historical timestamps have been modified by this action.',
        'de' => 'Durch diesen Vorgang wurden noch keine historischen Zeitstempel geändert.',
        'fr' => 'Aucun horodatage historique n’a encore été modifié par cette opération.',
        'es' => 'Esta operación todavía no ha modificado ninguna marca de tiempo histórica.',
    ],

];
