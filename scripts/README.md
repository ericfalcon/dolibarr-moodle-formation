# Scripts de build

Deux scripts distincts, car les deux composants du monorepo s'installent différemment.

## `build_dolibarr_module.sh`

Génère `dist/module_gestionformation-x.y.z.zip`, au format exact attendu par le
déployeur de modules Dolibarr (`nomdumodule-x[.y.z].zip`, avec le dossier
`gestionformation/` à la racine de l'archive).

**Ne jamais utiliser le zip "Download ZIP" de GitHub pour installer le
module dans Dolibarr** : ce zip contient tout le monorepo
(`dolibarr-moodle-formation-main.zip`), pas seulement le module, et
Dolibarr rejettera le nom de fichier et la structure.

```bash
./scripts/build_dolibarr_module.sh
# -> dist/module_gestionformation-0.15.0.zip
```

Installation : Dolibarr → Configuration → Modules/Applications →
Déployer/installer un module externe → uploader ce zip.

## `build_moodle_plugin.sh`

Génère `dist/local_dolibarrsync-x.y.z.zip`, avec le dossier
`local_dolibarrsync/` à la racine (contrainte du plugin manager Moodle).

Ce zip est également embarqué directement dans le module Dolibarr, sous
`dolibarr/gestionformation/moodle_plugin/current/`, pour être proposé au
téléchargement depuis l'écran de configuration du module.

```bash
./scripts/build_moodle_plugin.sh
# -> dist/local_dolibarrsync-0.9.0.zip
```

Installation : Moodle → Administration du site → Plugins → Installer un
plugin → uploader ce zip.

## `sync_editeur_lheo.sh`

Copie l'[éditeur LHEO / EDOF](https://github.com/ericfalcon/editeur-LHEO) dans `dolibarr/gestionformation/lheo/`, à une version figée (étiquette Git, `v2.9.0` par défaut) :

```bash
./scripts/sync_editeur_lheo.sh          # version par défaut
./scripts/sync_editeur_lheo.sh v2.10.0  # autre version
```

Le dépôt de l'éditeur n'est pas modifié. La copie est adaptée par le script, de façon reproductible : relais `lheo_proxy.php` du module à la place du Worker Cloudflare (qui n'accepte que `ericfalcon.github.io`), suivi Matomo retiré, mode d'emploi ouvert dans un nouvel onglet. Le script s'arrête si l'éditeur a changé au point que ces adaptations ne s'appliquent plus.

Après une mise à jour, lancer `vendor/bin/phpunit` : `LheoTest` vérifie que les fiches pré-remplies par le module ont toujours les mêmes champs que celles de l'éditeur.

## Après une modification de version

Si tu changes `$plugin->release` (Moodle) ou `$this->version` (Dolibarr),
pense à :

1. Relancer le script de build correspondant.
2. Si c'est le plugin Moodle : mettre à jour
   `dolibarr/gestionformation/moodle_plugin/version.json` et
   `changelog.md`, puis recopier le nouveau zip dans
   `moodle_plugin/current/` (en supprimant l'ancien).
