-- ---------------------------------------------------------------
-- Migration : photo de couverture des évènements (events.cover_image)
--
-- À exécuter UNE FOIS sur une base existante, sans la réinitialiser :
--   mysql -u USER -p events_db < sql/migrate_cover_image.sql
--
-- Sûr sur une base existante :
--   - ajoute uniquement la colonne cover_image si elle est absente ;
--   - ne supprime, ne modifie et ne réinitialise aucune donnée ;
--   - peut être relancé sans effet (idempotent).
-- Ensuite, pour créer les couvertures des évènements existants :
--   php scripts/generate_event_covers.php
-- ---------------------------------------------------------------

USE events_db;

SET @cover_column_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'events'
      AND COLUMN_NAME  = 'cover_image'
);

SET @migration_sql := IF(
    @cover_column_exists = 0,
    'ALTER TABLE events ADD COLUMN cover_image VARCHAR(255) NULL DEFAULT NULL AFTER description',
    'SELECT ''cover_image existe déjà : aucune modification'' AS resultat'
);

PREPARE migration_stmt FROM @migration_sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;
