-- Journal des détections et actions de synchronisation (tiers fermés,
-- sessions expirées, suspensions de company) — traçabilité de qui a
-- validé quoi et quand (cahier des charges section 5.5/7).
CREATE TABLE llx_formation_sync_log (
    rowid           INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity          INTEGER   DEFAULT 1 NOT NULL,
    type_action     VARCHAR(64) NOT NULL,
    fk_objet_source INTEGER   DEFAULT NULL,
    fk_objet_cible  INTEGER   DEFAULT NULL,
    fk_user         INTEGER   DEFAULT NULL,
    date_action     DATETIME  NOT NULL,
    resultat        TEXT      DEFAULT NULL
) ENGINE=innodb;

ALTER TABLE llx_formation_sync_log ADD INDEX idx_formationsynclog_type (type_action);
