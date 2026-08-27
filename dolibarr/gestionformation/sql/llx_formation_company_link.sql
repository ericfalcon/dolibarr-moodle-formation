-- Mapping strict : 1 tiers Dolibarr = 1 Company IOMAD (cf. cahier des
-- charges section 5.5). Le statut permet de gérer la suspension/
-- suppression proposée (jamais automatique) quand un tiers est fermé.
CREATE TABLE llx_formation_company_link (
    rowid              INTEGER AUTO_INCREMENT PRIMARY KEY,
    entity             INTEGER   DEFAULT 1 NOT NULL,
    fk_soc             INTEGER   NOT NULL,
    fk_iomad_companyid INTEGER   NOT NULL,
    company_shortname  VARCHAR(255) DEFAULT NULL,
    statut             ENUM('actif','a_suspendre','suspendu','a_supprimer') NOT NULL DEFAULT 'actif',
    date_creation      DATETIME  NOT NULL,
    tms                TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat      INTEGER   NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_formation_company_link ADD UNIQUE INDEX uk_formationcompanylink_soc (fk_soc);
ALTER TABLE llx_formation_company_link ADD INDEX idx_formationcompanylink_companyid (fk_iomad_companyid);
