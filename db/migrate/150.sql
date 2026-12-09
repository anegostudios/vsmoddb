USE `moddb`;

DELIMITER $$

CREATE OR REPLACE PROCEDURE upgrade_database()
BEGIN

IF NOT EXISTS( (SELECT * FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=(SELECT DATABASE()) AND
 TABLE_NAME='mods' AND INDEX_NAME='follows_id') ) THEN

  ALTER TABLE mods ADD INDEX `follows_id` (`follows`, `modId`);

END IF;


END $$

CALL upgrade_database() $$

DELIMITER ;
