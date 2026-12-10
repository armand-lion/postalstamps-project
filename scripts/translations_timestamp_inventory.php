<?php

return [
    'De chunkgrootte moet een geheel getal tussen 1 en 10000 zijn.' => [
        'nl' => 'De chunkgrootte moet een geheel getal tussen 1 en 10000 zijn.',
        'en' => 'The chunk size must be an integer between 1 and 10000.',
        'de' => 'Die Chunkgröße muss eine Ganzzahl zwischen 1 und 10000 sein.',
        'fr' => 'La taille du lot doit être un entier compris entre 1 et 10000.',
        'es' => 'El tamaño del bloque debe ser un número entero entre 1 y 10000.',
    ],

    'Niet-ondersteunde timestampkolom: :column' => [
        'nl' => 'Niet-ondersteunde timestampkolom: :column',
        'en' => 'Unsupported timestamp column: :column',
        'de' => 'Nicht unterstützte Zeitstempelspalte: :column',
        'fr' => 'Colonne d’horodatage non prise en charge : :column',
        'es' => 'Columna de marca de tiempo no compatible: :column',
    ],

    'Ongeldige Unix-timestamp: :table.:column' => [
        'nl' => 'Ongeldige Unix-timestamp: :table.:column',
        'en' => 'Invalid Unix timestamp: :table.:column',
        'de' => 'Ungültiger Unix-Zeitstempel: :table.:column',
        'fr' => 'Horodatage Unix non valide : :table.:column',
        'es' => 'Marca de tiempo Unix no válida: :table.:column',
    ],

    'Alleen MariaDB via de MySQL- of MariaDB-driver wordt ondersteund.' => [
        'nl' => 'Alleen MariaDB via de MySQL- of MariaDB-driver wordt ondersteund.',
        'en' => 'Only MariaDB using the MySQL or MariaDB driver is supported.',
        'de' => 'Nur MariaDB über den MySQL- oder MariaDB-Treiber wird unterstützt.',
        'fr' => 'Seule MariaDB via le pilote MySQL ou MariaDB est prise en charge.',
        'es' => 'Solo se admite MariaDB mediante el controlador MySQL o MariaDB.',
    ],

    'De actieve database komt niet overeen met de geconfigureerde database.' => [
        'nl' => 'De actieve database komt niet overeen met de geconfigureerde database.',
        'en' => 'The active database does not match the configured database.',
        'de' => 'Die aktive Datenbank stimmt nicht mit der konfigurierten Datenbank überein.',
        'fr' => 'La base de données active ne correspond pas à la base de données configurée.',
        'es' => 'La base de datos activa no coincide con la base de datos configurada.',
    ],

    'De database is geen MariaDB-installatie.' => [
        'nl' => 'De database is geen MariaDB-installatie.',
        'en' => 'The database is not a MariaDB installation.',
        'de' => 'Die Datenbank ist keine MariaDB-Installation.',
        'fr' => 'La base de données n’est pas une installation MariaDB.',
        'es' => 'La base de datos no es una instalación de MariaDB.',
    ],

    'De lijst met toegestane tabellen is leeg.' => [
        'nl' => 'De lijst met toegestane tabellen is leeg.',
        'en' => 'The list of allowed tables is empty.',
        'de' => 'Die Liste der zulässigen Tabellen ist leer.',
        'fr' => 'La liste des tables autorisées est vide.',
        'es' => 'La lista de tablas permitidas está vacía.',
    ],

    'De lijst met toegestane tabellen bevat dubbele tabelnamen.' => [
        'nl' => 'De lijst met toegestane tabellen bevat dubbele tabelnamen.',
        'en' => 'The list of allowed tables contains duplicate table names.',
        'de' => 'Die Liste der zulässigen Tabellen enthält doppelte Tabellennamen.',
        'fr' => 'La liste des tables autorisées contient des noms de tables en double.',
        'es' => 'La lista de tablas permitidas contiene nombres de tablas duplicados.',
    ],

    'De lijst met toegestane kolommen is leeg of bevat dubbele kolomnamen.' => [
        'nl' => 'De lijst met toegestane kolommen is leeg of bevat dubbele kolomnamen.',
        'en' => 'The list of allowed columns is empty or contains duplicate column names.',
        'de' => 'Die Liste der zulässigen Spalten ist leer oder enthält doppelte Spaltennamen.',
        'fr' => 'La liste des colonnes autorisées est vide ou contient des noms de colonnes en double.',
        'es' => 'La lista de columnas permitidas está vacía o contiene nombres de columnas duplicados.',
    ],

    'Databaseschemavalidatie mislukt:' => [
        'nl' => 'Databaseschemavalidatie mislukt:',
        'en' => 'Database schema validation failed:',
        'de' => 'Die Validierung des Datenbankschemas ist fehlgeschlagen:',
        'fr' => 'La validation du schéma de la base de données a échoué :',
        'es' => 'La validación del esquema de la base de datos ha fallado:',
    ],

    'Ongeldige primaire sleutelwaarde: :table.:column' => [
        'nl' => 'Ongeldige primaire sleutelwaarde: :table.:column',
        'en' => 'Invalid primary key value: :table.:column',
        'de' => 'Ungültiger Primärschlüsselwert: :table.:column',
        'fr' => 'Valeur de clé primaire non valide : :table.:column',
        'es' => 'Valor de clave primaria no válido: :table.:column',
    ],

    'Primaire sleutelwaarde buiten bereik: :table.:column' => [
        'nl' => 'Primaire sleutelwaarde buiten bereik: :table.:column',
        'en' => 'Primary key value out of range: :table.:column',
        'de' => 'Primärschlüsselwert außerhalb des zulässigen Bereichs: :table.:column',
        'fr' => 'Valeur de clé primaire hors limites : :table.:column',
        'es' => 'Valor de clave primaria fuera de rango: :table.:column',
    ],

    'UTC-sessie vereist een MySQL/MariaDB-verbinding.' => [
        'nl' => 'UTC-sessie vereist een MySQL/MariaDB-verbinding.',
        'en' => 'A UTC session requires a MySQL/MariaDB connection.',
        'de' => 'Eine UTC-Sitzung erfordert eine MySQL/MariaDB-Verbindung.',
        'fr' => 'Une session UTC nécessite une connexion MySQL/MariaDB.',
        'es' => 'Una sesión UTC requiere una conexión MySQL/MariaDB.',
    ],

    'De databaseverbinding kon niet op UTC worden ingesteld.' => [
        'nl' => 'De databaseverbinding kon niet op UTC worden ingesteld.',
        'en' => 'The database connection could not be set to UTC.',
        'de' => 'Die Datenbankverbindung konnte nicht auf UTC eingestellt werden.',
        'fr' => 'La connexion à la base de données n’a pas pu être réglée sur UTC.',
        'es' => 'No se pudo configurar la conexión de la base de datos en UTC.',
    ],

    'De huidige sessie tijdzone kon niet worden vastgesteld.' => [
        'nl' => 'De huidige sessie tijdzone kon niet worden vastgesteld.',
        'en' => 'The current session time zone could not be determined.',
        'de' => 'Die aktuelle Sitzungszeitzone konnte nicht ermittelt werden.',
        'fr' => 'Le fuseau horaire actuel de la session n’a pas pu être déterminé.',
        'es' => 'No se pudo determinar la zona horaria actual de la sesión.',
    ],

    'De oorspronkelijke sessie tijdzone kon niet worden hersteld.' => [
        'nl' => 'De oorspronkelijke sessie tijdzone kon niet worden hersteld.',
        'en' => 'The original session time zone could not be restored.',
        'de' => 'Die ursprüngliche Sitzungszeitzone konnte nicht wiederhergestellt werden.',
        'fr' => 'Le fuseau horaire initial de la session n’a pas pu être restauré.',
        'es' => 'No se pudo restaurar la zona horaria original de la sesión.',
    ],

    'De applicatietijdzone moet UTC zijn tijdens de inventarisatie.' => [
        'nl' => 'De applicatietijdzone moet UTC zijn tijdens de inventarisatie.',
        'en' => 'The application time zone must be UTC during inventory.',
        'de' => 'Die Anwendungszeitzone muss während der Inventarisierung UTC sein.',
        'fr' => 'Le fuseau horaire de l’application doit être UTC pendant l’inventaire.',
        'es' => 'La zona horaria de la aplicación debe ser UTC durante el inventario.',
    ],

    'De UTC-inventarisatie mag niet binnen een bestaande transactie worden uitgevoerd.' => [
        'nl' => 'De UTC-inventarisatie mag niet binnen een bestaande transactie worden uitgevoerd.',
        'en' => 'The UTC inventory must not be executed inside an existing transaction.',
        'de' => 'Die UTC-Inventarisierung darf nicht innerhalb einer bestehenden Transaktion ausgeführt werden.',
        'fr' => 'L’inventaire UTC ne doit pas être exécuté dans une transaction existante.',
        'es' => 'El inventario UTC no debe ejecutarse dentro de una transacción existente.',
    ],

    'De oorspronkelijke inventarisatiesessie is niet meer beschikbaar.' => [
        'nl' => 'De oorspronkelijke inventarisatiesessie is niet meer beschikbaar.',
        'en' => 'The original inventory session is no longer available.',
        'de' => 'Die ursprüngliche Inventarisierungssitzung ist nicht mehr verfügbar.',
        'fr' => 'La session d’inventaire d’origine n’est plus disponible.',
        'es' => 'La sesión de inventario original ya no está disponible.',
    ],

    'De tijdzone van de inventarisatiesessie is gewijzigd.' => [
        'nl' => 'De tijdzone van de inventarisatiesessie is gewijzigd.',
        'en' => 'The time zone of the inventory session has changed.',
        'de' => 'Die Zeitzone der Inventarisierungssitzung wurde geändert.',
        'fr' => 'Le fuseau horaire de la session d’inventaire a changé.',
        'es' => 'La zona horaria de la sesión de inventario ha cambiado.',
    ],

    'Afzonderlijke read/write-verbindingen worden niet ondersteund tijdens de inventarisatie.' => [
        'nl' => 'Afzonderlijke read/write-verbindingen worden niet ondersteund tijdens de inventarisatie.',
        'en' => 'Separate read/write connections are not supported during inventory.',
        'de' => 'Getrennte Lese-/Schreibverbindungen werden während der Inventarisierung nicht unterstützt.',
        'fr' => 'Les connexions de lecture/écriture séparées ne sont pas prises en charge pendant l’inventaire.',
        'es' => 'Las conexiones de lectura/escritura independientes no son compatibles durante el inventario.',
    ],

    'De tijdelijke inventarisatieverbinding heeft een niet-ondersteund verbindingstype.' => [
        'nl' => 'De tijdelijke inventarisatieverbinding heeft een niet-ondersteund verbindingstype.',
        'en' => 'The temporary inventory connection has an unsupported connection type.',
        'de' => 'Die temporäre Inventarisierungsverbindung hat einen nicht unterstützten Verbindungstyp.',
        'fr' => 'La connexion temporaire d’inventaire utilise un type de connexion non pris en charge.',
        'es' => 'La conexión temporal de inventario tiene un tipo de conexión no compatible.',
    ],

    'Automatisch opnieuw verbinden tijdens de inventarisatie is niet toegestaan.' => [
        'nl' => 'Automatisch opnieuw verbinden tijdens de inventarisatie is niet toegestaan.',
        'en' => 'Automatic reconnection during inventory is not allowed.',
        'de' => 'Eine automatische Wiederverbindung während der Inventarisierung ist nicht zulässig.',
        'fr' => 'La reconnexion automatique pendant l’inventaire n’est pas autorisée.',
        'es' => 'No se permite la reconexión automática durante el inventario.',
    ],

    'Alleen tijdelijke inventarisatieverbindingen mogen worden verwijderd.' => [
        'nl' => 'Alleen tijdelijke inventarisatieverbindingen mogen worden verwijderd.',
        'en' => 'Only temporary inventory connections may be removed.',
        'de' => 'Nur temporäre Inventarisierungsverbindungen dürfen entfernt werden.',
        'fr' => 'Seules les connexions temporaires d’inventaire peuvent être supprimées.',
        'es' => 'Solo se pueden eliminar las conexiones temporales de inventario.',
    ],

    'Tegenstrijdige tabelconfiguratie: :table' => [
        'nl' => 'Tegenstrijdige tabelconfiguratie: :table',
        'en' => 'Conflicting table configuration: :table',
        'de' => 'Widersprüchliche Tabellenkonfiguration: :table',
        'fr' => 'Configuration de table contradictoire : :table',
        'es' => 'Configuración de tabla contradictoria: :table',
    ],

    'Tabel ontbreekt: :table' => [
        'nl' => 'Tabel ontbreekt: :table',
        'en' => 'Table is missing: :table',
        'de' => 'Tabelle fehlt: :table',
        'fr' => 'Table manquante : :table',
        'es' => 'Falta la tabla: :table',
    ],

    'Tabel gebruikt geen InnoDB: :table' => [
        'nl' => 'Tabel gebruikt geen InnoDB: :table',
        'en' => 'Table does not use InnoDB: :table',
        'de' => 'Tabelle verwendet nicht InnoDB: :table',
        'fr' => 'La table n’utilise pas InnoDB : :table',
        'es' => 'La tabla no utiliza InnoDB: :table',
    ],

    'Ongeldige primaire sleutelstructuur: :table' => [
        'nl' => 'Ongeldige primaire sleutelstructuur: :table',
        'en' => 'Invalid primary key structure: :table',
        'de' => 'Ungültige Primärschlüsselstruktur: :table',
        'fr' => 'Structure de clé primaire non valide : :table',
        'es' => 'Estructura de clave primaria no válida: :table',
    ],

    'Ongeldig datatype of AUTO_INCREMENT ontbreekt: :table.id' => [
        'nl' => 'Ongeldig datatype of AUTO_INCREMENT ontbreekt: :table.id',
        'en' => 'Invalid data type or AUTO_INCREMENT is missing: :table.id',
        'de' => 'Ungültiger Datentyp oder AUTO_INCREMENT fehlt: :table.id',
        'fr' => 'Type de données non valide ou AUTO_INCREMENT manquant : :table.id',
        'es' => 'Tipo de datos no válido o falta AUTO_INCREMENT: :table.id',
    ],

    'Tegenstrijdige kolomconfiguratie: :table.:column' => [
        'nl' => 'Tegenstrijdige kolomconfiguratie: :table.:column',
        'en' => 'Conflicting column configuration: :table.:column',
        'de' => 'Widersprüchliche Spaltenkonfiguration: :table.:column',
        'fr' => 'Configuration de colonne contradictoire : :table.:column',
        'es' => 'Configuración de columna contradictoria: :table.:column',
    ],

    'Verplichte kolom ontbreekt: :table.:column' => [
        'nl' => 'Verplichte kolom ontbreekt: :table.:column',
        'en' => 'Required column is missing: :table.:column',
        'de' => 'Erforderliche Spalte fehlt: :table.:column',
        'fr' => 'Colonne obligatoire manquante : :table.:column',
        'es' => 'Falta la columna obligatoria: :table.:column',
    ],

    'Kolom :table.:column is geen TIMESTAMP.' => [
        'nl' => 'Kolom :table.:column is geen TIMESTAMP.',
        'en' => 'Column :table.:column is not a TIMESTAMP.',
        'de' => 'Spalte :table.:column ist kein TIMESTAMP.',
        'fr' => 'La colonne :table.:column n’est pas de type TIMESTAMP.',
        'es' => 'La columna :table.:column no es de tipo TIMESTAMP.',
    ],

    'Niet-ondersteunde timestampstructuur: :table.:column' => [
        'nl' => 'Niet-ondersteunde timestampstructuur: :table.:column',
        'en' => 'Unsupported timestamp structure: :table.:column',
        'de' => 'Nicht unterstützte Zeitstempelstruktur: :table.:column',
        'fr' => 'Structure d’horodatage non prise en charge : :table.:column',
        'es' => 'Estructura de marca de tiempo no compatible: :table.:column',
    ],
];
