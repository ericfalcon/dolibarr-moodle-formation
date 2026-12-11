-- BPF par inscription. bpf_activite et fk_soc_donneur_ordre NULL =
-- valeur de la session. heures_realisees NULL = calcul à partir des
-- émargements (ou de la durée de la formation sans séance).
ALTER TABLE llx_formation_inscription ADD COLUMN bpf_activite VARCHAR(24) DEFAULT NULL;
ALTER TABLE llx_formation_inscription ADD COLUMN fk_soc_donneur_ordre INTEGER DEFAULT NULL;
ALTER TABLE llx_formation_inscription ADD COLUMN bpf_type_stagiaire VARCHAR(24) DEFAULT NULL;
ALTER TABLE llx_formation_inscription ADD COLUMN bpf_financement VARCHAR(32) DEFAULT NULL;
ALTER TABLE llx_formation_inscription ADD COLUMN montant_ht DOUBLE(24,8) DEFAULT NULL;
ALTER TABLE llx_formation_inscription ADD COLUMN heures_realisees DECIMAL(8,2) DEFAULT NULL;
