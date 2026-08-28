-- Trace un rollover (reconduction) d'une session vers une nouvelle,
-- pour historique/audit. Les inscriptions de la session source ne sont
-- JAMAIS modifiées rétroactivement (cahier des charges section 5/IOMAD
-- avancé) : seule la nouvelle session reçoit les inscriptions reportées.
CREATE TABLE llx_formation_session_rollover (
    rowid             INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity            INTEGER   DEFAULT 1 NOT NULL,
    fk_session_source INTEGER   NOT NULL,
    fk_session_cible  INTEGER   NOT NULL,
    date_rollover     DATETIME  NOT NULL,
    fk_user_action    INTEGER   NOT NULL,
    nb_inscriptions_reportees INTEGER DEFAULT 0
) ENGINE=innodb;

ALTER TABLE llx_formation_session_rollover ADD INDEX idx_formationsessionrollover_source (fk_session_source);
ALTER TABLE llx_formation_session_rollover ADD INDEX idx_formationsessionrollover_cible (fk_session_cible);
