# Scripts de build

Deux scripts distincts, car les deux composants du monorepo s'installent différemment.

## `build_dolibarr_module.sh`

Génère `dist/gestionformation-x.y.z.zip`, au format exact attendu par le
déployeur de modules Dolibarr (`nomdumodule-x[.y.z].zip`, avec le dossier
`gestionformation/` à la racine de l'archive).

**Ne jamais utiliser le zip "Download ZIP" de GitHub pour installer le
module dans Dolibarr** : ce zip contient tout le monorepo
(`dolibarr-moodle-formation-main.zip`), pas seulement le module, et
Dolibarr rejettera le nom de fichier et la structure.

```bash
./scripts/build_dolibarr_module.sh
# -> dist/gestionformation-0.9.0.zip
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

## Après une modification de version

Si tu changes `$plugin->release` (Moodle) ou `$this->version` (Dolibarr),
pense à :

1. Relancer le script de build correspondant.
2. Si c'est le plugin Moodle : mettre à jour
   `dolibarr/gestionformation/moodle_plugin/version.json` et
   `changelog.md`, puis recopier le nouveau zip dans
   `moodle_plugin/current/` (en supprimant l'ancien).
