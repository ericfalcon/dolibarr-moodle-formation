-- Fiches de l'éditeur LHEO / EDOF embarqué (lheo.php) : une ligne par
-- fiche du catalogue, au format JSON de l'éditeur. fk_formation relie
-- une fiche à la formation Dolibarr dont elle a été pré-remplie.
CREATE TABLE llx_formation_lheo (
    rowid          INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity         INTEGER      DEFAULT 1 NOT NULL,
    fiche_id       VARCHAR(64)  NOT NULL,
    fk_formation   INTEGER      DEFAULT NULL,
    intitule       VARCHAR(255) DEFAULT NULL,
    data           MEDIUMTEXT   NOT NULL,
    position       INTEGER      DEFAULT 0 NOT NULL,
    date_creation  DATETIME     NOT NULL,
    tms            TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_modif  INTEGER      DEFAULT NULL
) ENGINE=innodb;
