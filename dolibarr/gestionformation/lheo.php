<?php
/**
 * Éditeur LHEO / EDOF embarqué (lheo/editeur-lheo-edof.html, copie figée
 * du projet editeur-LHEO, voir scripts/sync_editeur_lheo.sh).
 *
 * L'éditeur conserve son catalogue dans le localStorage du navigateur.
 * Cette page y recopie les fiches enregistrées en base avant de charger
 * l'éditeur, puis renvoie le catalogue en base à chaque modification
 * (enregistrement automatique) ou sur le bouton « Enregistrer ».
 *
 * Paramètres : formation=ID ouvre la fiche reliée à la formation, ou la
 * crée pré-remplie depuis la formation, ses sessions à venir et la
 * société. action=save (POST) enregistre le catalogue.
 */

if (isset($_POST['action']) && $_POST['action'] === 'save' && !defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', 1); // enregistrements successifs avec le même jeton
}

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/lheostore.class.php');
dol_include_once('/gestionformation/class/lheoprefill.class.php');

global $db, $langs, $user, $conf, $mysoc;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}
$canEdit = $user->hasRight('gestionformation', 'creer');

$store = new LheoStore($db, (int) $conf->entity);
$settingsDir = $conf->gestionformation->dir_output . '/lheo';
$settingsFile = $settingsDir . '/settings.json';

/**
 * Décode un champ POST encodé en base64 (évite le filtre anti-injection
 * de Dolibarr sur les textes libres des fiches) puis en JSON.
 *
 * @return mixed|null
 */
function gestionformation_lheo_post_json(string $name)
{
    if (!isset($_POST[$name]) || !is_string($_POST[$name]) || $_POST[$name] === '') {
        return null;
    }
    $raw = base64_decode($_POST[$name], true);
    return $raw === false ? null : json_decode($raw, true);
}

if (GETPOST('action', 'aZ09') === 'save') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$canEdit || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => $langs->transnoentities('NotEnoughPermissions')]);
        exit;
    }
    $catalogue = gestionformation_lheo_post_json('data');
    $known = json_decode((string) GETPOST('known', 'none'), true);
    $links = json_decode((string) GETPOST('links', 'none'), true);
    $known = is_array($known) ? array_values(array_filter($known, 'is_string')) : [];
    $cleanLinks = [];
    foreach (is_array($links) ? $links : [] as $ficheId => $fk) {
        if (is_string($ficheId) && preg_match(LheoStore::ID_PATTERN, $ficheId) && (int) $fk > 0) {
            $cleanLinks[$ficheId] = (int) $fk;
        }
    }
    $result = $store->save($catalogue, $known, $cleanLinks, (int) $user->id, $db->idate(dol_now()));
    if ($result === false) {
        dol_syslog('gestionformation lheo save: ' . $store->error, LOG_ERR);
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $langs->transnoentities(strpos($store->error, 'Lheo') === 0 ? $store->error : 'LheoErrorSave')]);
        exit;
    }
    // Habilitations et personnalisation PDF (logo compris) : fichier de
    // l'entité, la table des constantes étant limitée à 64 Ko.
    $settings = [];
    foreach (['hab', 'theme'] as $key) {
        $value = gestionformation_lheo_post_json($key);
        if (is_array($value)) {
            $settings[$key] = $value;
        }
    }
    if (dol_mkdir($settingsDir) < 0 || file_put_contents($settingsFile, json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
        dol_syslog('gestionformation lheo save: impossible d\'écrire ' . $settingsFile, LOG_ERR);
    }
    echo json_encode(['ok' => true] + $result);
    exit;
}

// Chargement du catalogue.
$rows = $store->loadAll();
if ($rows === false) {
    dol_syslog('gestionformation lheo load: ' . $store->error, LOG_ERR);
    setEventMessages($langs->trans('LheoErrorLoad'), null, 'errors');
    $rows = [];
}
$catalogue = array_column($rows, 'fiche');
$known = array_column($rows, 'fiche_id');
$settings = is_readable($settingsFile) ? json_decode((string) file_get_contents($settingsFile), true) : null;
$settings = is_array($settings) ? $settings : [];

// Fiche de la formation demandée : existante, sinon pré-remplie.
$formation = null;
$openId = null;
$links = [];
$fkFormation = GETPOST('formation', 'int');
if ($fkFormation > 0) {
    $formation = new Formation($db);
    if ($formation->fetch($fkFormation) <= 0) {
        $formation = null;
    } else {
        $openId = $store->findByFormation((int) $formation->id);
        if ($openId === null && $canEdit) {
            $prixTtc = null;
            if (!empty($formation->fk_product)) {
                require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';
                $product = new Product($db);
                if ($product->fetch((int) $formation->fk_product) > 0) {
                    $prixTtc = $product->price_ttc;
                }
            }
            $sessions = [];
            $sql = 'SELECT date_debut_globale, date_fin_globale, effectif_max FROM ' . MAIN_DB_PREFIX . 'formation_session'
                . ' WHERE fk_formation = ' . ((int) $formation->id) . ' AND entity IN (' . getEntity('formation') . ')'
                . " AND date_debut_globale IS NOT NULL AND COALESCE(date_fin_globale, date_debut_globale) >= '" . $db->escape(dol_print_date(dol_now(), '%Y-%m-%d')) . "'"
                . ' ORDER BY date_debut_globale';
            $resql = $db->query($sql);
            while ($resql && ($obj = $db->fetch_object($resql))) {
                $sessions[] = ['date_debut' => $obj->date_debut_globale, 'date_fin' => $obj->date_fin_globale, 'places' => $obj->effectif_max];
            }
            $openId = 'f' . dol_now() . mt_rand(1000, 9999);
            $catalogue[] = LheoPrefill::build(
                [
                    'ref' => $formation->ref, 'label' => $formation->label, 'description' => $formation->description,
                    'modalite' => $formation->modalite, 'duree_heures' => $formation->duree_heures ?? null,
                    'nsf_code' => $formation->nsf_code ?? null, 'bpf_objectif' => $formation->bpf_objectif ?? null,
                    'prix_ttc' => $prixTtc,
                ],
                [
                    'siret' => $mysoc->idprof2, 'name' => $mysoc->name, 'nda' => getDolGlobalString('MOODLESYNC_NDA'),
                    'address' => $mysoc->address, 'zip' => $mysoc->zip, 'town' => $mysoc->town,
                    'phone' => $mysoc->phone, 'email' => $mysoc->email,
                ],
                $sessions,
                $openId
            );
            $links[$openId] = (int) $formation->id;
        }
    }
}

$editorVersion = trim((string) @file_get_contents(__DIR__ . '/lheo/VERSION'));
$bridge = [
    'catalogue' => $catalogue,
    'hab' => $settings['hab'] ?? null,
    'theme' => $settings['theme'] ?? null,
    'known' => $known,
    'links' => (object) $links,
    'open' => $openId,
    'canEdit' => $canEdit,
    'saveUrl' => dol_buildpath('/gestionformation/lheo.php', 1),
    'token' => newToken(),
    'msg' => [
        'saved' => $langs->transnoentities('LheoSaved'),
        'saving' => $langs->transnoentities('LheoSaving'),
        'dirty' => $langs->transnoentities('LheoUnsaved'),
        'error' => $langs->transnoentities('LheoErrorSave'),
        'readonly' => $langs->transnoentities('LheoReadOnly'),
    ],
];

llxHeader('', $langs->trans('LheoEditor'), '', '', 0, 0, '', '', '', 'mod-gestionformation page-lheo');

$crumbs = [['label' => $langs->trans('Formations'), 'url' => dol_buildpath('/gestionformation/list.php', 1)]];
if ($formation) {
    $crumbs[] = ['label' => $formation->ref, 'url' => dol_buildpath('/gestionformation/card.php', 1) . '?id=' . $formation->id];
}
$crumbs[] = ['label' => $langs->trans('LheoEditor'), 'url' => null];
gestionformation_breadcrumb($crumbs);

$morehtml = '<span id="gf-lheo-status" class="opacitymedium marginrightonly"></span>';
if ($canEdit) {
    $morehtml .= '<button type="button" id="gf-lheo-save" class="butAction">' . $langs->trans('LheoSaveToDolibarr') . '</button>';
}
print load_fiche_titre($langs->trans('LheoEditor') . ($editorVersion !== '' ? ' <span class="opacitymedium small">' . dol_escape_htmltag($editorVersion) . '</span>' : ''), $morehtml, 'generic');

if ($openId === null && $formation && !$canEdit) {
    print info_admin($langs->trans('LheoNoFicheForFormation'), 0, 0, 'warning');
}
print '<div class="opacitymedium small marginbottomonly">' . $langs->trans('LheoHelp') . '</div>';
print '<div id="gf-lheo-frame" style="height: calc(100vh - 190px); min-height: 520px; border: 1px solid #ccc;"></div>';

$src = dol_buildpath('/gestionformation/lheo/editeur-lheo-edof.html', 1) . '?v=' . rawurlencode($editorVersion);
?>
<script>
(function () {
    'use strict';
    var GF = <?php echo json_encode($bridge, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
    var KEYS = {cat: 'lheo_v7', hab: 'lheo_hab', theme: 'lheo_pdf_theme'};
    var status = document.getElementById('gf-lheo-status');
    var button = document.getElementById('gf-lheo-save');
    var frame;

    function put(key, value) {
        if (value === null || value === undefined) { localStorage.removeItem(key); } else { localStorage.setItem(key, JSON.stringify(value)); }
    }
    function snapshot() {
        return [KEYS.cat, KEYS.hab, KEYS.theme].map(function (k) { return localStorage.getItem(k) || ''; }).join('\u0001');
    }
    function b64(str) {
        var bytes = new TextEncoder().encode(str || ''), bin = '';
        for (var i = 0; i < bytes.length; i += 0x8000) { bin += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000)); }
        return btoa(bin);
    }
    function setStatus(text) { status.textContent = text; }

    // Le catalogue en base remplace celui du navigateur.
    put(KEYS.cat, GF.catalogue);
    put(KEYS.hab, GF.hab);
    put(KEYS.theme, GF.theme);
    var saved = Object.keys(GF.links).length ? '' : snapshot();
    var saving = false, timer = null;

    function collectOpenFiche() {
        try {
            var L = frame && frame.contentWindow && frame.contentWindow._lheo;
            if (L && L.curId && frame.contentWindow.document.getElementById('J_main').querySelector('.ed')) { L.doSave(L.curId, true); }
        } catch (e) { /* éditeur pas encore prêt */ }
    }

    function save() {
        if (!GF.canEdit || saving) { return; }
        var snap = snapshot();
        if (snap === saved) { return; }
        saving = true;
        setStatus(GF.msg.saving);
        var body = new FormData();
        body.append('token', GF.token);
        body.append('action', 'save');
        body.append('data', b64(localStorage.getItem(KEYS.cat) || '[]'));
        body.append('hab', b64(localStorage.getItem(KEYS.hab) || ''));
        body.append('theme', b64(localStorage.getItem(KEYS.theme) || ''));
        body.append('known', JSON.stringify(GF.known));
        body.append('links', JSON.stringify(GF.links));
        fetch(GF.saveUrl, {method: 'POST', body: body, credentials: 'same-origin'})
            .then(function (r) { return r.json().catch(function () { return {ok: false}; }); })
            .then(function (res) {
                if (!res.ok) { throw new Error(res.error || GF.msg.error); }
                saved = snap;
                var cat = JSON.parse(snap.split('\u0001')[0] || '[]');
                GF.known = cat.map(function (f) { return f.id; });
                GF.links = {};
                setStatus(GF.msg.saved + ' ' + new Date().toTimeString().slice(0, 5));
            })
            .catch(function (e) { setStatus(e.message || GF.msg.error); })
            .then(function () { saving = false; });
    }

    // L'éditeur écrit dans le localStorage à chaque action (ajout, suppression,
    // enregistrement d'une fiche) : on renvoie alors le catalogue en base.
    var seen = saved;
    setInterval(function () {
        var snap = snapshot();
        if (snap === saved) { return; }
        if (!GF.canEdit) { setStatus(GF.msg.readonly); return; }
        if (snap !== seen || !timer) {
            // Nouvelle modification : on attend 1,5 s sans autre changement.
            seen = snap;
            setStatus(GF.msg.dirty);
            clearTimeout(timer);
            timer = setTimeout(function () { timer = null; save(); }, 1500);
        }
    }, 1000);

    if (button) {
        button.addEventListener('click', function () { collectOpenFiche(); save(); });
    }
    window.addEventListener('beforeunload', function (e) {
        collectOpenFiche();
        if (GF.canEdit && snapshot() !== saved) { e.preventDefault(); e.returnValue = ''; }
    });

    frame = document.createElement('iframe');
    frame.src = <?php echo json_encode($src, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES); ?>;
    frame.title = 'LHEO';
    frame.style.cssText = 'width:100%;height:100%;border:0;display:block';
    var formTimer = null;
    frame.addEventListener('load', function () {
        var L = frame.contentWindow && frame.contentWindow._lheo;
        if (L && GF.open) { L.openEditor(GF.open); GF.open = null; }
        // Saisie dans le formulaire d'une fiche : l'éditeur ne l'enregistre
        // que sur son bouton ; on le fait pour l'utilisateur après une pause.
        if (GF.canEdit) {
            ['input', 'change'].forEach(function (type) {
                frame.contentWindow.document.addEventListener(type, function (e) {
                    if (!e.target.closest || !e.target.closest('#J_main')) { return; }
                    setStatus(GF.msg.dirty);
                    clearTimeout(formTimer);
                    formTimer = setTimeout(collectOpenFiche, 3000);
                }, true);
            });
        }
    });
    document.getElementById('gf-lheo-frame').appendChild(frame);
})();
</script>
<?php
llxFooter();
$db->close();
