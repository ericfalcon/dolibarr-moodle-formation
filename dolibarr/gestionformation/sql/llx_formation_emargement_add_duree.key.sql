-- Ajout de la durée de connexion (en secondes) sur un émargement
-- distanciel, en complément de l'horodatage ponctuel déjà existant.
-- NULL pour les émargements présentiels (methode='manuel_formateur'),
-- où la notion de durée de connexion n'a pas de sens.
ALTER TABLE llx_formation_emargement ADD COLUMN duree_secondes INTEGER DEFAULT NULL;
