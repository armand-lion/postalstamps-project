<?php

declare(strict_types=1);

return [

    'Chronologiecontrole vereist een actieve UTC-transactie.' => [
        'nl' => 'Chronologiecontrole vereist een actieve UTC-transactie.',
        'en' => 'Chronology validation requires an active UTC transaction.',
        'de' => 'Die Chronologieprüfung erfordert eine aktive UTC-Transaktion.',
        'fr' => 'La vérification chronologique nécessite une transaction UTC active.',
        'es' => 'La validación cronológica requiere una transacción UTC activa.',
    ],

    'De databasesessie gebruikt geen UTC.' => [
        'nl' => 'De databasesessie gebruikt geen UTC.',
        'en' => 'The database session is not using UTC.',
        'de' => 'Die Datenbanksitzung verwendet nicht UTC.',
        'fr' => 'La session de base de données n’utilise pas UTC.',
        'es' => 'La sesión de la base de datos no utiliza UTC.',
    ],

    'De exclusieve databasevergrendeling ontbreekt.' => [
        'nl' => 'De exclusieve databasevergrendeling ontbreekt.',
        'en' => 'The exclusive database lock is missing.',
        'de' => 'Die exklusive Datenbanksperre fehlt.',
        'fr' => 'Le verrouillage exclusif de la base de données est manquant.',
        'es' => 'Falta el bloqueo exclusivo de la base de datos.',
    ],

    'De tabel :table is niet geschikt voor chronologiecontrole.' => [
        'nl' => 'De tabel :table is niet geschikt voor chronologiecontrole.',
        'en' => 'The table :table is not suitable for chronology validation.',
        'de' => 'Die Tabelle :table ist nicht für die Chronologieprüfung geeignet.',
        'fr' => 'La table :table ne convient pas à la vérification chronologique.',
        'es' => 'La tabla :table no es adecuada para la validación cronológica.',
    ],

    'Het record :table, record :id, ontbreekt bij de chronologiecontrole.' => [
        'nl' => 'Het record :table, record :id, ontbreekt bij de chronologiecontrole.',
        'en' => 'The record :id in table :table is missing during chronology validation.',
        'de' => 'Der Datensatz :id in Tabelle :table fehlt bei der Chronologieprüfung.',
        'fr' => 'L’enregistrement :id de la table :table est absent lors de la vérification chronologique.',
        'es' => 'El registro :id de la tabla :table no existe durante la validación cronológica.',
    ],

    'Een geschiedenislog heeft geen bijbehorende batch.' => [
        'nl' => 'Een geschiedenislog heeft geen bijbehorende batch.',
        'en' => 'A history log does not have an associated batch.',
        'de' => 'Ein Verlaufsprotokoll hat keinen zugehörigen Batch.',
        'fr' => 'Une entrée de journal historique ne possède aucun lot associé.',
        'es' => 'Un registro del historial no tiene un lote asociado.',
    ],

    'De chronologiecontrole bevat geen correctievoorstellen.' => [
        'nl' => 'De chronologiecontrole bevat geen correctievoorstellen.',
        'en' => 'The chronology validation contains no correction proposals.',
        'de' => 'Die Chronologieprüfung enthält keine Korrekturvorschläge.',
        'fr' => 'La vérification chronologique ne contient aucune proposition de correction.',
        'es' => 'La validación cronológica no contiene propuestas de corrección.',
    ],

    'De chronologiecontrole bevat een ongeldig correctievoorstel.' => [
        'nl' => 'De chronologiecontrole bevat een ongeldig correctievoorstel.',
        'en' => 'The chronology validation contains an invalid correction proposal.',
        'de' => 'Die Chronologieprüfung enthält einen ungültigen Korrekturvorschlag.',
        'fr' => 'La vérification chronologique contient une proposition de correction invalide.',
        'es' => 'La validación cronológica contiene una propuesta de corrección no válida.',
    ],

    'Een correctievoorstel is ongeschikt voor chronologiecontrole.' => [
        'nl' => 'Een correctievoorstel is ongeschikt voor chronologiecontrole.',
        'en' => 'A correction proposal is unsuitable for chronology validation.',
        'de' => 'Ein Korrekturvorschlag ist für die Chronologieprüfung ungeeignet.',
        'fr' => 'Une proposition de correction ne convient pas à la vérification chronologique.',
        'es' => 'Una propuesta de corrección no es adecuada para la validación cronológica.',
    ],

    'De chronologiecontrole bevat een dubbele timestamp.' => [
        'nl' => 'De chronologiecontrole bevat een dubbele timestamp.',
        'en' => 'The chronology validation contains a duplicate timestamp.',
        'de' => 'Die Chronologieprüfung enthält einen doppelten Zeitstempel.',
        'fr' => 'La vérification chronologique contient un horodatage en double.',
        'es' => 'La validación cronológica contiene una marca de tiempo duplicada.',
    ],

    'De toegepaste timestamp wijkt af van het herstelvoorstel.' => [
        'nl' => 'De toegepaste timestamp wijkt af van het herstelvoorstel.',
        'en' => 'The applied timestamp differs from the reversion proposal.',
        'de' => 'Der angewendete Zeitstempel weicht vom Rückgängigmachungsvorschlag ab.',
        'fr' => 'L’horodatage appliqué diffère de la proposition de rétablissement.',
        'es' => 'La marca de tiempo aplicada difiere de la propuesta de reversión.',
    ],

    'De oorspronkelijke timestamp wijkt af van het correctievoorstel.' => [
        'nl' => 'De oorspronkelijke timestamp wijkt af van het correctievoorstel.',
        'en' => 'The original timestamp differs from the correction proposal.',
        'de' => 'Der ursprüngliche Zeitstempel weicht vom Korrekturvorschlag ab.',
        'fr' => 'L’horodatage d’origine diffère de la proposition de correction.',
        'es' => 'La marca de tiempo original difiere de la propuesta de corrección.',
    ],

    'De bijbehorende geschiedenisbatch ontbreekt.' => [
        'nl' => 'De bijbehorende geschiedenisbatch ontbreekt.',
        'en' => 'The associated history batch is missing.',
        'de' => 'Der zugehörige Verlaufsbatch fehlt.',
        'fr' => 'Le lot d’historique associé est manquant.',
        'es' => 'Falta el lote de historial asociado.',
    ],

    'De chronologiecontroles komen niet overeen.' => [
        'nl' => 'De chronologiecontroles komen niet overeen.',
        'en' => 'The chronology checks do not match.',
        'de' => 'Die Chronologieprüfungen stimmen nicht überein.',
        'fr' => 'Les vérifications chronologiques ne correspondent pas.',
        'es' => 'Las comprobaciones cronológicas no coinciden.',
    ],

    'De timestampcorrectie veroorzaakt een ontoelaatbare chronologische afwijking voor :table, record :id.' => [
        'nl' => 'De timestampcorrectie veroorzaakt een ontoelaatbare chronologische afwijking voor :table, record :id.',
        'en' => 'The timestamp correction causes an unacceptable chronological inconsistency for :table, record :id.',
        'de' => 'Die Zeitstempelkorrektur verursacht eine unzulässige chronologische Abweichung für :table, Datensatz :id.',
        'fr' => 'La correction de l’horodatage entraîne une incohérence chronologique inadmissible pour :table, enregistrement :id.',
        'es' => 'La corrección de la marca de tiempo provoca una inconsistencia cronológica inadmisible para :table, registro :id.',
    ],

    'De opgeslagen situatie wijkt af van de vooraf gecontroleerde chronologische situatie.' => [
        'nl' => 'De opgeslagen situatie wijkt af van de vooraf gecontroleerde chronologische situatie.',
        'en' => 'The stored state differs from the previously validated chronological state.',
        'de' => 'Der gespeicherte Zustand weicht vom zuvor geprüften chronologischen Zustand ab.',
        'fr' => 'L’état enregistré diffère de l’état chronologique précédemment vérifié.',
        'es' => 'El estado almacenado difiere del estado cronológico validado previamente.',
    ],

];
