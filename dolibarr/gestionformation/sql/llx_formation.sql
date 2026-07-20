-- Objet central : la formation, indépendante de Moodle.
-- Le lien Moodle (fk_moodle_course) est optionnel : une formation
-- 100% présentielle n'a jamais besoin d'appeler l'API Moodle.

CREATE TABLE llx_formation (
    rowid            INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity            INTEGER   DEFAULT 1 NOT NULL,
    ref               VARCHAR(64)  NOT NULL,
    label             VARCHAR(255) NOT NULL,
    modalite          ENUM('presentiel','distanciel','mixte') NOT NULL DEFAULT 'presentiel',
    fk_product        INTEGER   DEFAULT NULL,
    fk_moodle_course  INTEGER   DEFAULT NULL,
    description       TEXT,
    duree             VARCHAR(64) DEFAULT NULL,
    date_creation     DATETIME NOT NULL,
    tms               TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat     INTEGER   NOT NULL,
    fk_user_modif     INTEGER   DEFAULT NULL,
    statut            SMALLINT  DEFAULT 1 NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_formation ADD UNIQUE INDEX uk_formation_ref (ref, entity);
ALTER TABLE llx_formation ADD INDEX idx_formation_moodle_course (fk_moodle_course);
