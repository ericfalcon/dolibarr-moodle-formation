-- Type de contact "Stagiaire", sélectionnable sur l'onglet Contacts/
-- adresses d'une facture, pour désigner la personne réelle à inscrire
-- (distincte du tiers facturé — ex. une entreprise facture pour un
-- salarié). Utilisé par le trigger d'inscription automatique au paiement.
INSERT INTO llx_c_type_contact (element, source, code, libelle, active)
SELECT 'facture', 'external', 'STAGIAIRE', 'Stagiaire', 1
WHERE NOT EXISTS (
    SELECT 1 FROM llx_c_type_contact WHERE element = 'facture' AND source = 'external' AND code = 'STAGIAIRE'
);
