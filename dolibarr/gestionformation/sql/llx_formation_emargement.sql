-- Émargement : source de vérité factuelle des présences réelles.
-- date_heure_signature est un horodatage SERVEUR, jamais déclaratif —
-- c'est ce qui rend la table exploitable pour la conformité EDOF/LHEO
-- (cf. cahier des charges section 5.8).
CREATE TABLE llx_formation_emargement (
    rowid                INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity               INTEGER   DEFAULT 1 NOT NULL,
    fk_seance            INTEGER   NOT NULL,
    fk_inscription        INTEGER   NOT NULL,
    date_heure_signature DATETIME  NOT NULL,
    methode              ENUM('manuel_formateur','qrcode','distanciel_log') NOT NULL DEFAULT 'manuel_formateur',
    ip_signature          VARCHAR(64) DEFAULT NULL,
    fk_user_creat         INTEGER   NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_formation_emargement ADD INDEX idx_formationemargement_seance (fk_seance);
ALTER TABLE llx_formation_emargement ADD UNIQUE INDEX uk_formationemargement_seance_inscription (fk_seance, fk_inscription);
