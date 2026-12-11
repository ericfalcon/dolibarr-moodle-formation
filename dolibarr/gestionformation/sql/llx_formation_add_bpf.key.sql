-- Données du bilan pédagogique et financier (BPF) portées par la
-- formation : durée en heures (la colonne duree reste un texte libre),
-- objectif général (cadre F-3) et spécialité NSF (cadre F-4).
ALTER TABLE llx_formation ADD COLUMN duree_heures DECIMAL(8,2) DEFAULT NULL;
ALTER TABLE llx_formation ADD COLUMN bpf_objectif VARCHAR(32) DEFAULT NULL;
ALTER TABLE llx_formation ADD COLUMN nsf_code VARCHAR(8) DEFAULT NULL;
ALTER TABLE llx_formation ADD COLUMN nsf_libelle VARCHAR(128) DEFAULT NULL;
