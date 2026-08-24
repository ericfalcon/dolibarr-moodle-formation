-- Session : porte les dates globales et, le cas échéant, le groupe Moodle.
-- Une session presentiel pure a fk_moodle_group = NULL.
CREATE TABLE llx_formation_session (
    rowid              INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity             INTEGER   DEFAULT 1 NOT NULL,
    fk_formation       INTEGER   NOT NULL,
    ref                VARCHAR(64) NOT NULL,
    date_debut_globale DATE      DEFAULT NULL,
    date_fin_globale   DATE      DEFAULT NULL,
    fk_moodle_group    INTEGER   DEFAULT NULL,
    moodle_group_name  VARCHAR(255) DEFAULT NULL,
    effectif_max       INTEGER   DEFAULT NULL,
    date_creation      DATETIME  NOT NULL,
    tms                TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat      INTEGER   NOT NULL,
    fk_user_modif      INTEGER   DEFAULT NULL,
    statut             SMALLINT  DEFAULT 1 NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_formation_session ADD INDEX idx_formationsession_formation (fk_formation);

-- Séance : occurrence physique d'une session (présentiel ou distanciel synchrone).
-- Une session peut avoir plusieurs séances (cf. session mixte avec plusieurs
-- regroupements présentiels autour d'un même groupe Moodle continu).
CREATE TABLE llx_formation_seance (
    rowid          INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity         INTEGER   DEFAULT 1 NOT NULL,
    fk_session     INTEGER   NOT NULL,
    numero_seance  INTEGER   NOT NULL DEFAULT 1,
    date_seance    DATE      NOT NULL,
    heure_debut    TIME      DEFAULT NULL,
    heure_fin      TIME      DEFAULT NULL,
    lieu           VARCHAR(255) DEFAULT NULL,
    fk_formateur   INTEGER   DEFAULT NULL,
    type_seance    ENUM('presentiel','distanciel_synchrone') NOT NULL DEFAULT 'presentiel',
    date_creation  DATETIME  NOT NULL,
    tms            TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat  INTEGER   NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_formation_seance ADD INDEX idx_formationseance_session (fk_session);

-- Inscription : le participant, avec lien Moodle optionnel selon la modalité.
CREATE TABLE llx_formation_inscription (
    rowid                  INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity                 INTEGER   DEFAULT 1 NOT NULL,
    fk_session             INTEGER   NOT NULL,
    fk_contact             INTEGER   DEFAULT NULL,
    email                  VARCHAR(255) NOT NULL,
    firstname              VARCHAR(128) DEFAULT NULL,
    lastname               VARCHAR(128) DEFAULT NULL,
    statut                 ENUM('inscrit','present','absent','abandon','termine') NOT NULL DEFAULT 'inscrit',
    fk_moodle_userid       INTEGER   DEFAULT NULL,
    fk_moodle_enrolment_id INTEGER   DEFAULT NULL,
    date_creation          DATETIME  NOT NULL,
    tms                    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat          INTEGER   NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_formation_inscription ADD INDEX idx_formationinscription_session (fk_session);
ALTER TABLE llx_formation_inscription ADD INDEX idx_formationinscription_contact (fk_contact);
