<?php
/**
 * Fiche formation — création, consultation, édition.
 * Le champ fk_moodle_course reste toujours optionnel : une formation
 * presentiel pur ne l'affiche même pas en saisie obligatoire.
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/bpfcalculator.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$id = GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');

$object = new Formation($db);

if ($id > 0) {
    $result = $object->fetch($id);
    if ($result <= 0) {
        setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
    }
}

/**
 * Champs BPF de la formation (durée en heures, objectif, spécialité NSF).
 *
 * @param Formation $object Formation à compléter depuis le formulaire
 * @return void
 */
function gestionformation_read_bpf_fields(Formation $object)
{
    $heures = str_replace(',', '.', GETPOST('duree_heures', 'alphanohtml'));
    $object->duree_heures = is_numeric($heures) ? (float) $heures : null;
    $objectif = GETPOST('bpf_objectif', 'aZ09');
    $object->bpf_objectif = in_array($objectif, BpfCalculator::OBJECTIFS, true) ? $objectif : null;
    $object->nsf_code = GETPOST('nsf_code', 'alphanohtml') ?: null;
    $object->nsf_libelle = GETPOST('nsf_libelle', 'alphanohtml') ?: null;
}

// Création
if ($action == 'add' && $user->hasRight('gestionformation', 'creer')) {
    $object->ref = GETPOST('ref', 'alpha');
    $object->label = GETPOST('label', 'alpha');
    $object->modalite = GETPOST('modalite', 'alpha');
    $object->fk_product = GETPOST('fk_product', 'int') ?: null;
    // Volontairement optionnel : seulement pris en compte si non vide.
    $object->fk_moodle_course = GETPOSTISSET('fk_moodle_course') && GETPOST('fk_moodle_course', 'int')
        ? GETPOST('fk_moodle_course', 'int') : null;
    $object->description = GETPOST('description', 'restricthtml');
    $object->duree = GETPOST('duree', 'alpha');
    gestionformation_read_bpf_fields($object);
    $object->statut = 1;

    $result = $object->create($user);
    if ($result > 0) {
        header('Location: card.php?id=' . $object->id);
        exit;
    } else {
        setEventMessages($object->error, $object->errors, 'errors');
        $action = 'create';
    }
}

// Mise à jour
if ($action == 'update' && $user->hasRight('gestionformation', 'creer')) {
    $object->ref = GETPOST('ref', 'alpha');
    $object->label = GETPOST('label', 'alpha');
    $object->modalite = GETPOST('modalite', 'alpha');
    $object->fk_product = GETPOST('fk_product', 'int') ?: null;
    $object->fk_moodle_course = GETPOSTISSET('fk_moodle_course') && GETPOST('fk_moodle_course', 'int')
        ? GETPOST('fk_moodle_course', 'int') : null;
    $object->description = GETPOST('description', 'restricthtml');
    $object->duree = GETPOST('duree', 'alpha');
    gestionformation_read_bpf_fields($object);

    $result = $object->update($user);
    if ($result > 0) {
        header('Location: card.php?id=' . $object->id);
        exit;
    } else {
        setEventMessages($object->error, $object->errors, 'errors');
    }
}

// Suppression d'une formation : bloquée si des sessions existent
// (jamais de cascade automatique qui effacerait sessions/inscriptions/
// émargements sans que ce soit explicitement voulu).
if ($action == 'delete' && $user->hasRight('gestionformation', 'creer') && $object->id > 0) {
    $sqlcheck = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'formation_session WHERE fk_formation = ' . (int) $object->id;
    $resqlcheck = $db->query($sqlcheck);
    $nbsessions = $resqlcheck ? (int) $db->fetch_object($resqlcheck)->nb : 0;

    if ($nbsessions > 0) {
        setEventMessages($langs->trans('CannotDeleteFormationHasSessions', $nbsessions), null, 'errors');
    } else {
        $result = $object->delete($user);
        if ($result > 0) {
            setEventMessages($langs->trans('FormationDeleted'), null);
            header('Location: list.php');
            exit;
        } else {
            setEventMessages($object->error, $object->errors, 'errors');
        }
    }
}

// Création de la fiche produit service associée (pour vendre la formation).
// N'écrase jamais un fk_product déjà renseigné.
if ($action == 'createproduct' && $user->hasRight('gestionformation', 'creer') && empty($object->fk_product)) {
    require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';

    $product = new Product($db);
    $product->ref = $object->ref;
    $product->label = $object->label;
    $product->description = $object->description;
    $product->type = Product::TYPE_SERVICE;
    $product->status = 1;   // à vendre
    $product->status_buy = 0; // pas à acheter

    $result = $product->create($user);
    if ($result > 0) {
        $object->fk_product = $product->id;
        $result2 = $object->update($user);
        if ($result2 > 0) {
            setEventMessages($langs->trans('ProductCreated'), null);
        } else {
            setEventMessages($object->error, $object->errors, 'errors');
        }
    } else {
        setEventMessages($product->error, $product->errors, 'errors');
    }

    header('Location: card.php?id=' . $object->id);
    exit;
}

llxHeader('', $langs->trans('Formation'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => ($action == 'create') ? $langs->trans('NewFormation') : ($object->ref ?? ''), 'url' => null],
]);

if ($action == 'create' || $action == 'edit') {
    $isedit = ($action == 'edit');
    print load_fiche_titre($isedit ? ($object->ref . ' — ' . $langs->trans('Modify')) : $langs->trans('NewFormation'), '', 'generic');

    // Pré-remplissage si on arrive depuis l'écran d'import du catalogue Moodle
    // (moodle_import.php) : évite toute saisie manuelle d'ID de cours.
    // Ignoré en édition, où les valeurs existantes de l'objet font foi.
    $prefill_label = $isedit ? $object->label : GETPOST('moodle_label', 'alpha');
    $prefill_moodle_courseid = $isedit ? $object->fk_moodle_course : GETPOST('moodle_courseid', 'int');

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . ($isedit ? '?id=' . $object->id : '') . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="' . ($isedit ? 'update' : 'add') . '">';

    print '<table class="border centpercent">';

    print '<tr><td class="fieldrequired">' . $langs->trans('Ref') . '</td><td><input type="text" name="ref" value="' . ($isedit ? dol_escape_htmltag($object->ref) : '') . '" required></td></tr>';
    print '<tr><td class="fieldrequired">' . $langs->trans('Label') . '</td><td><input type="text" name="label" class="minwidth300" value="' . dol_escape_htmltag($prefill_label) . '" required></td></tr>';

    print '<tr><td class="fieldrequired">' . $langs->trans('Modalite') . '</td><td>';
    print '<select name="modalite" id="modalite">';
    print '<option value="presentiel"' . ($isedit && $object->modalite == 'presentiel' ? ' selected' : '') . '>' . $langs->trans('ModalitePresentiel') . '</option>';
    print '<option value="distanciel"' . (($isedit && $object->modalite == 'distanciel') || (!$isedit && !empty($prefill_moodle_courseid)) ? ' selected' : '') . '>' . $langs->trans('ModaliteDistanciel') . '</option>';
    print '<option value="mixte"' . ($isedit && $object->modalite == 'mixte' ? ' selected' : '') . '>' . $langs->trans('ModaliteMixte') . '</option>';
    print '</select></td></tr>';

    // Champ Moodle : si on vient de l'import, la valeur est pré-remplie et
    // en lecture seule (le cours a été choisi par nom sur l'écran précédent,
    // pas de ressaisie d'ID à la main). En édition, champ libre modifiable.
    print '<tr id="row_moodle_course"><td>' . $langs->trans('MoodleCourseId') . ' <span class="opacitymedium">(optionnel)</span></td>';
    if (!$isedit && !empty($prefill_moodle_courseid)) {
        print '<td><input type="number" name="fk_moodle_course" value="' . (int) $prefill_moodle_courseid . '" readonly class="minwidth100">';
        print ' <span class="opacitymedium">(' . $langs->trans('SelectedFromMoodleCatalog') . ')</span></td>';
    } else {
        print '<td><input type="number" name="fk_moodle_course" value="' . ($isedit && $object->fk_moodle_course ? (int) $object->fk_moodle_course : '') . '" placeholder="' . $langs->trans('LeaveEmptyIfNotApplicable') . '">';
        print ' <span class="opacitymedium"><a href="' . gestionformation_url('moodle_import.php') . '">' . $langs->trans('BrowseMoodleCatalogInstead') . '</a></span></td>';
    }
    print '</tr>';

    print '<tr><td>' . $langs->trans('Duree') . '</td><td><input type="text" name="duree" value="' . ($isedit ? dol_escape_htmltag($object->duree) : '') . '"></td></tr>';
    print '<tr><td>' . $langs->trans('DureeHeures') . '</td><td><input type="number" step="0.5" min="0" name="duree_heures" class="width75" value="' . ($isedit && $object->duree_heures !== null ? (float) $object->duree_heures : '') . '"> <span class="opacitymedium">' . $langs->trans('DureeHeuresHelp') . '</span></td></tr>';
    print '<tr><td>' . $langs->trans('BpfObjectif') . '</td><td><select name="bpf_objectif"><option value="">&nbsp;</option>';
    foreach (BpfCalculator::OBJECTIFS as $code) {
        print '<option value="' . $code . '"' . ($isedit && $object->bpf_objectif === $code ? ' selected' : '') . '>' . $langs->trans('BpfObjectif_' . $code) . '</option>';
    }
    print '</select></td></tr>';
    print '<tr><td>' . $langs->trans('NsfSpecialite') . '</td><td>';
    print '<input type="text" name="nsf_code" class="width75" maxlength="8" placeholder="326" value="' . ($isedit ? dol_escape_htmltag($object->nsf_code) : '') . '"> ';
    print '<input type="text" name="nsf_libelle" class="minwidth300" maxlength="128" placeholder="' . dol_escape_htmltag($langs->trans('NsfLibellePlaceholder')) . '" value="' . ($isedit ? dol_escape_htmltag($object->nsf_libelle) : '') . '">';
    print '</td></tr>';
    print '<tr><td>' . $langs->trans('Description') . '</td><td><textarea name="description" class="centpercent" rows="4">' . ($isedit ? dol_escape_htmltag($object->description) : '') . '</textarea></td></tr>';

    print '</table>';

    print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans($isedit ? 'Save' : 'Create') . '"></div>';
    print '</form>';

    // Petite aide visuelle : masque le champ Moodle si modalité = présentiel.
    print '<script>
    document.getElementById("modalite").addEventListener("change", function() {
        document.getElementById("row_moodle_course").style.display =
            (this.value === "presentiel") ? "none" : "";
    });
    </script>';
} elseif ($object->id > 0) {
    print load_fiche_titre($object->ref . ' — ' . $object->label, '', 'generic');

    print '<table class="border centpercent">';
    print '<tr><td class="titlefield">' . $langs->trans('Ref') . '</td><td>' . dol_escape_htmltag($object->ref) . '</td></tr>';
    print '<tr><td>' . $langs->trans('Label') . '</td><td>' . dol_escape_htmltag($object->label) . '</td></tr>';
    print '<tr><td>' . $langs->trans('Modalite') . '</td><td>' . $langs->trans('Modalite' . ucfirst($object->modalite)) . '</td></tr>';

    print '<tr><td>' . $langs->trans('MoodleCourseId') . '</td><td>';
    if (empty($object->fk_moodle_course)) {
        print '<span class="opacitymedium">' . $langs->trans('None') . '</span>';
    } else {
        // Nom court + companies IOMAD, plutôt qu'un simple ID brut.
        dol_include_once('/gestionformation/class/moodleapi.class.php');
        $moodleapi = new MoodleApi($db);
        $courseinfo = $moodleapi->getCourseInfo($object->fk_moodle_course);

        print 'id ' . (int) $object->fk_moodle_course;
        if ($courseinfo !== false && !empty($courseinfo['found'])) {
            print ' — <strong>' . dol_escape_htmltag($courseinfo['shortname']) . '</strong>';
            print ' <span class="opacitymedium">(' . dol_escape_htmltag($courseinfo['fullname']) . ')</span>';
            if (!empty($courseinfo['companies'])) {
                $companynames = array_map(function ($c) {
                    return $c['name'];
                }, $courseinfo['companies']);
                print '<br><span class="opacitymedium">' . $langs->trans('SharedWithCompanies') . ' : ' . dol_escape_htmltag(implode(', ', $companynames)) . '</span>';
            }
        } elseif ($courseinfo === false) {
            print ' — <span class="error">' . dol_escape_htmltag($moodleapi->error) . '</span>';
        } else {
            print ' — <span class="opacitymedium">' . $langs->trans('CourseNotFoundOnMoodle') . '</span>';
        }
    }
    print '</td></tr>';

    print '<tr><td>' . $langs->trans('Duree') . '</td><td>' . dol_escape_htmltag($object->duree)
        . ($object->duree_heures !== null && $object->duree_heures !== '' ? ' <span class="opacitymedium">(' . price2num($object->duree_heures) . ' h)</span>' : '') . '</td></tr>';
    print '<tr><td>' . $langs->trans('BpfObjectif') . '</td><td>' . ($object->bpf_objectif ? $langs->trans('BpfObjectif_' . $object->bpf_objectif) : '<span class="opacitymedium">' . $langs->trans('BpfNotSet') . '</span>') . '</td></tr>';
    print '<tr><td>' . $langs->trans('NsfSpecialite') . '</td><td>' . ($object->nsf_code ? dol_escape_htmltag($object->nsf_code . ' — ' . $object->nsf_libelle) : '<span class="opacitymedium">' . $langs->trans('BpfNotSet') . '</span>') . '</td></tr>';
    print '<tr><td>' . $langs->trans('Description') . '</td><td>' . dol_htmlentitiesbr($object->description) . '</td></tr>';

    print '<tr><td>' . $langs->trans('Product') . '</td><td>';
    if (!empty($object->fk_product)) {
        require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';
        $linkedproduct = new Product($db);
        if ($linkedproduct->fetch($object->fk_product) > 0) {
            print $linkedproduct->getNomUrl(1);
            print ' — ' . price($linkedproduct->price) . ' ' . $conf->currency;
        } else {
            print '<span class="opacitymedium">' . $langs->trans('ProductNotFound') . '</span>';
        }
    } else {
        print '<span class="opacitymedium">' . $langs->trans('NoProductLinked') . '</span>';
    }
    print '</td></tr>';

    print '</table>';

    print '<div class="tabsAction">';
    print '<a class="butAction" href="session.php?id=' . $object->id . '">' . $langs->trans('Sessions') . '</a>';
    if ($user->hasRight('gestionformation', 'creer')) {
        print '<a class="butAction" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=edit">' . $langs->trans('Modify') . '</a>';
    }
    print '<a class="butAction" href="' . dol_buildpath('/gestionformation/lheo.php', 1) . '?formation=' . $object->id . '">' . $langs->trans('LheoFiche') . '</a>';
    if (empty($object->fk_product) && $user->hasRight('gestionformation', 'creer')) {
        print '<a class="butAction" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=createproduct&token=' . newToken() . '">' . $langs->trans('CreateLinkedProduct') . '</a>';
    }
    if ($user->hasRight('gestionformation', 'creer')) {
        print '<a class="butActionDelete" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=delete&token=' . newToken() . '" onclick="return confirm(\'' . dol_escape_js($langs->trans('ConfirmDeleteFormation')) . '\');">' . $langs->trans('Delete') . '</a>';
    }
    print '</div>';
} else {
    header('Location: list.php');
    exit;
}

llxFooter();
$db->close();
