-- Données de test du module pour les tests d'intégration (PostgreSQL).
-- Fictives : une formation, trois sessions (sous-traitance reçue, donnée,
-- propre), des séances, des inscriptions et des émargements.
INSERT INTO llx_societe (rowid, nom, entity, client, fournisseur, status, datec) VALUES
  (1, 'Organisme Donneur', 1, 1, 0, 1, '2026-01-01 00:00:00'),
  (2, 'Sous-traitant Formation', 1, 0, 1, 1, '2026-01-01 00:00:00');

INSERT INTO llx_formation (rowid, entity, ref, label, modalite, description, duree, date_creation, fk_user_creat, statut, duree_heures, bpf_objectif, nsf_code, nsf_libelle) VALUES
  (1, 1, 'EXCEL1', 'Excel avancé', 'presentiel', '<p>Tableaux croisés</p>', '2 jours', '2026-01-01 00:00:00', 1, 1, 14, 'rs', '326', 'Informatique');

INSERT INTO llx_formation_session (rowid, entity, fk_formation, ref, date_debut_globale, date_fin_globale, effectif_max, date_creation, fk_user_creat, statut, bpf_activite, fk_soc_donneur_ordre, fk_soc_soustraitant, montant_soustraitance_ht) VALUES
  (1, 1, 1, 'S-RECUE', '2026-03-01', '2026-03-31', NULL, '2026-01-01 00:00:00', 1, 1, 'soustraitance_recue', 1, NULL, NULL),
  (2, 1, 1, 'S-DONNEE', '2026-05-01', '2026-05-31', NULL, '2026-01-01 00:00:00', 1, 1, 'soustraitance_donnee', NULL, 2, 1500),
  (3, 1, 1, 'S-PROPRE', '2026-06-01', '2026-06-30', 10, '2026-01-01 00:00:00', 1, 1, 'propre', NULL, NULL, NULL);

INSERT INTO llx_formation_seance (rowid, entity, fk_session, numero_seance, date_seance, heure_debut, heure_fin, lieu, type_seance, date_creation, fk_user_creat) VALUES
  (1, 1, 1, 1, '2026-03-02', '08:30:00', '18:00:00', 'Salle A', 'presentiel', '2026-01-01 00:00:00', 1),
  (2, 1, 3, 1, '2026-06-02', '09:00:00', '12:30:00', 'Salle A', 'presentiel', '2026-01-01 00:00:00', 1),
  (3, 1, 3, 2, '2026-06-03', '09:30:00', '11:30:00', 'Salle B', 'presentiel', '2026-01-01 00:00:00', 1);

INSERT INTO llx_formation_inscription (rowid, entity, fk_session, email, firstname, lastname, statut, date_creation, fk_user_creat, bpf_activite, fk_soc_donneur_ordre, bpf_financement, montant_ht, token) VALUES
  (1, 1, 1, 'camille.martin@example.com', 'Camille', 'Martin', 'present', '2026-01-01 00:00:00', 1, NULL, NULL, NULL, 700, 'tok1camillemartin00000000000000000000000000000000'),
  (2, 1, 2, 'ines.petit@example.com', 'Inès', 'Petit', 'inscrit', '2026-01-01 00:00:00', 1, NULL, NULL, NULL, NULL, 'tok2inespetit000000000000000000000000000000000000'),
  (5, 1, 3, 'lea.durand@example.com', 'Léa', 'Durand', 'present', '2026-01-01 00:00:00', 1, NULL, NULL, 'opco_plan', 900, 'tok5leadurand00000000000000000000000000000000000'),
  (6, 1, 3, 'nathan.moreau@example.com', 'Nathan', 'Moreau', 'present', '2026-01-01 00:00:00', 1, 'soustraitance_recue', 1, NULL, 450.5, 'tok6nathanmoreau0000000000000000000000000000000');

INSERT INTO llx_formation_emargement (rowid, entity, fk_seance, fk_inscription, date_heure_signature, methode, ip_signature, fk_user_creat) VALUES
  (1, 1, 2, 5, '2026-06-02 09:05:00', 'manuel_formateur', '127.0.0.1', 1),
  (2, 1, 2, 6, '2026-06-02 09:05:00', 'manuel_formateur', '127.0.0.1', 1),
  (3, 1, 3, 5, '2026-06-03 09:35:00', 'manuel_formateur', '127.0.0.1', 1),
  (4, 1, 1, 1, '2026-03-02 08:35:00', 'manuel_formateur', '127.0.0.1', 1);

SELECT setval(pg_get_serial_sequence('llx_societe', 'rowid'), (SELECT MAX(rowid) FROM llx_societe));
SELECT setval(pg_get_serial_sequence('llx_formation', 'rowid'), (SELECT MAX(rowid) FROM llx_formation));
SELECT setval(pg_get_serial_sequence('llx_formation_session', 'rowid'), (SELECT MAX(rowid) FROM llx_formation_session));
SELECT setval(pg_get_serial_sequence('llx_formation_seance', 'rowid'), (SELECT MAX(rowid) FROM llx_formation_seance));
SELECT setval(pg_get_serial_sequence('llx_formation_inscription', 'rowid'), (SELECT MAX(rowid) FROM llx_formation_inscription));
SELECT setval(pg_get_serial_sequence('llx_formation_emargement', 'rowid'), (SELECT MAX(rowid) FROM llx_formation_emargement));
