-- Type de contact "Stagiaire" natif, rattaché à l'élément
-- 'formation_session' (correspond exactement à FormationSession::$element,
-- qui hérite de CommonObject et supporte donc nativement add_contact()/
-- liste_contact()/delete_contact() sans code supplémentaire).
--
-- Permet de pré-déclarer, sur une session ouverte, la personne attendue
-- pour un client entreprise — avant même que la facture ne soit payée.
-- Le trigger de paiement (BILL_PAYED) cherche ce contact pré-déclaré
-- plutôt que de deviner une identité depuis la facture, sauf pour un
-- client particulier où le tiers facturé fait directement foi.
INSERT INTO llx_c_type_contact (element, source, code, libelle, active)
SELECT 'formation_session', 'external', 'STAGIAIRE', 'Stagiaire', 1
WHERE NOT EXISTS (
    SELECT 1 FROM llx_c_type_contact WHERE element = 'formation_session' AND source = 'external' AND code = 'STAGIAIRE'
);
