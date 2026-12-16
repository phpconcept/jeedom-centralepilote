<?php
/**
 * Contrôles statiques sur les sources : syntaxe, et garde-fous contre le retour
 * de défauts déjà corrigés.
 */
require_once __DIR__.'/harness.php';
$racine = realpath(__DIR__.'/..');
$src    = file_get_contents(CP_SRC);

cp_test::suite('Syntaxe PHP de tous les fichiers');
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($racine));
$v_ko = array();
foreach ($it as $f) {
  if ($f->isFile() && substr($f->getFilename(), -4) === '.php' && strpos($f->getPathname(), '/.git/') === false) {
    exec('php -l '.escapeshellarg($f->getPathname()).' 2>&1', $o, $rc);
    if ($rc !== 0) { $v_ko[] = str_replace($racine.'/', '', $f->getPathname()); }
    $o = array();
  }
}
cp_test::eq('aucune erreur de syntaxe', array(), $v_ko);

cp_test::suite('Cohérence des versions');
preg_match("/define\('CP_VERSION',\s*'([^']+)'\)/", file_get_contents($racine.'/core/php/centralepilote_const.inc.php'), $m1);
$info = json_decode(file_get_contents($racine.'/plugin_info/info.json'), true);
cp_test::eq('CP_VERSION == info.json', $m1[1], $info['version'] ?? '(absent)');

cp_test::suite('Traductions');
$en = json_decode(file_get_contents($racine.'/core/i18n/en_US.json'), true);
cp_test::ok('en_US.json lisible par json_decode()', $en !== null);
cp_test::ok('clés préfixées par plugins/centralepilote/',
  $en !== null && count(array_filter(array_keys($en), function($k){ return strpos($k, 'plugins/centralepilote/') !== 0; })) === 0);

cp_test::suite('Défauts corrigés : non-régression statique');
$maj = file_get_contents($racine.'/plugin_info/install.php');
cp_test::ok('install.php compare les versions avec version_compare()',
  strpos($maj, "version_compare(\$v_version") !== false);
cp_test::ok('install.php ne compare plus les versions comme des chaînes',
  !preg_match("/\\\$v_version\s*<\s*'/", $maj));
cp_test::ok("cpCmdHide n'utilise plus la comparaison lâche == 0",
  strpos($src, 'cpCmdHide($v_mode, ($v_value==0))') === false);
cp_test::ok('round() de la température est protégé par is_numeric()',
  preg_match('/is_numeric\(\$v_value\)[^;]*\)\s*\{\s*return\(\x27\x27\);/s', $src) === 1
  || strpos($src, 'if (!is_numeric($v_value))') !== false);
cp_test::ok('postInsert de la centrale initialise temp_ref_*',
  strpos($src, "checkAndUpdateCmd('temp_ref_confort', 19)") !== false
  && strpos($src, "checkAndUpdateCmd('temperature_confort_1'") === false);
cp_test::ok('la sortie de bypass par "no" est conditionnée ($p_force_exit)',
  strpos($src, '$p_force_exit') !== false);
// eqLogic::remove() supprime les commandes AVANT d'appeler preRemove() : le refus
// doit donc être posé dans remove(), pas dans preRemove().
cp_test::ok('la suppression de la centrale est refusée dans remove()',
  preg_match('/function remove\(\).{0,200}cpIsType\(\x27centrale\x27\).{0,200}throw new Exception.{0,200}parent::remove\(\)/s', $src) === 1);
cp_test::ok('preRemove() ne porte plus ce refus (il serait trop tardif)',
  preg_match('/function preRemove\(\).{0,300}cpIsType\(\x27centrale\x27\)/s', $src) !== 1);
cp_test::ok('les commandes manquantes de la centrale sont recréées',
  strpos($src, 'function cpCentraleCheckCmd(') !== false
  && strpos(file_get_contents($racine.'/plugin_info/install.php'), 'cpCentraleCheckCmd()') !== false);
cp_test::ok('cron15() vide supprimée', strpos($src, 'function cron15(') === false);
cp_test::ok("raccourci de développement 'tick' supprimé",
  strpos($src, "getName() == 'tick'") === false);

cp_test::suite('Hygiène du source');
$nb = 0;
foreach (explode("\n", $src) as $l) { if (preg_match('#^\s*//\s*\$(this|v_|eq)#', $l)) $nb++; }
cp_test::eq('aucune ligne de code morte en commentaire //', 0, $nb);

cp_test::suite('Page de configuration : filtrage par panneau (saveEqLogic)');

// Les champs des trois natures coexistent dans le DOM, panneaux masqués compris :
// getJeeValues() les ramasse tous, et deux champs de même clé seraient sauvés en
// tableau. saveEqLogic() filtre d'après les panneaux ; ces contrôles vérifient que
// la page reste compatible avec ce filtrage. Cf. ARCHITECTURE.md §15.
$v_pages = array('desktop/php/centralepilote.php',
                 'desktop/php/centralepilote_radiateur.inc.php',
                 'desktop/php/centralepilote_zone.inc.php',
                 'desktop/php/centralepilote_centrale.inc.php');
$v_html = '';
foreach ($v_pages as $v_page) {
  $v_html .= file_get_contents($racine.'/'.$v_page);
}
$v_js = file_get_contents($racine.'/desktop/js/centralepilote.js');

// ----- 1. Une clé de configuration ne doit pas apparaître deux fois : getJeeValues()
//          en ferait un tableau, et la valeur serait inexploitable.
$v_cles = array();
preg_match_all('/<(?:input|select|textarea)\b[^>]*>/i', $v_html, $m_tags);
foreach ($m_tags[0] as $v_tag) {
  if (strpos($v_tag, 'eqLogicAttr') === false) continue;
  if (strpos($v_tag, 'data-l1key="configuration"') === false) continue;
  if (!preg_match('/data-l2key="([^"]+)"/', $v_tag, $m_k)) continue;
  $v_cles[$m_k[1]] = (isset($v_cles[$m_k[1]]) ? $v_cles[$m_k[1]] : 0) + 1;
}
cp_test::ok('des champs de configuration sont trouvés dans la page', count($v_cles) > 10);
$v_doublons = array();
foreach ($v_cles as $v_cle => $v_nb) {
  if ($v_nb > 1) $v_doublons[] = $v_cle;
}
cp_test::eq('aucune clé de configuration en double dans la page', array(), $v_doublons);

// ----- 2. Tout panneau cp_panel_* de la page doit être déclaré dans la table des
//          natures : sinon ses champs seraient enregistrés pour toutes les natures.
$v_declares = array();
if (preg_match('/var g_cp_nature_panels\s*=\s*\{(.*?)\};/s', $v_js, $m_tab)) {
  preg_match_all("/'(cp_panel_[a-z_]+)'/", $m_tab[1], $m_p);
  $v_declares = array_unique($m_p[1]);
}
cp_test::ok('la table g_cp_nature_panels est trouvée dans le JS', count($v_declares) > 0);
preg_match_all('/cp_panel_[a-z_]+/', $v_html, $m_used);
$v_exceptions = array('cp_panel_waiting');   // panneau d'attente, ne porte aucun champ
cp_test::eq('tout panneau de la page est déclaré dans g_cp_nature_panels', array(),
  array_values(array_diff(array_unique($m_used[0]), $v_declares, $v_exceptions)));

// ----- 3. Le filtrage ne repose plus sur une liste d'attributs à maintenir à la main
//          (un attribut oublié n'était alors jamais enregistré, sans message).
cp_test::ok('saveEqLogic() filtre par panneau et non par liste blanche',
  strpos($v_js, 'v_att_to_save') === false
  && strpos($v_js, 'g_cp_nature_panels[v_type]') !== false);

cp_test::suite('Widget : dérogation temporaire visible et annulable');

$v_racine = dirname(__DIR__);
$v_classe = file_get_contents($v_racine.'/core/class/centralepilote.class.php');

// ----- 1. La fin de dérogation ne doit pas réapparaître dans la liste des triggers du
//          widget : l'y supprimer retirerait l'échéance sans repasser en automatique.
//          Les points de la regex tiennent lieu de $ et d'apostrophe.
$v_debut = strpos($v_classe, 'public function toHtml_radiateur(');
$v_fin   = strpos($v_classe, 'public function toHtml_mobile_radiateur(');
cp_test::ok('toHtml_radiateur() est localisée', $v_debut !== false && $v_fin > $v_debut);
$v_tohtml = substr($v_classe, $v_debut, $v_fin - $v_debut);
cp_test::ok('la liste des triggers du widget exclut la fin de dérogation',
  preg_match('/empty\(.v_trigger\[.derogation.\]\)/', $v_tohtml) === 1);
cp_test::ok('la ligne de dérogation est alimentée par toHtml_radiateur()',
  strpos($v_tohtml, '#derogation_text#') !== false
  && strpos($v_tohtml, 'cpPilotageDerogationEnd(') !== false);

// ----- 2. Les deux widgets doivent porter la ligne, le bouton et son action.
foreach (array('dashboard', 'mobile') as $v_version) {
  $v_tpl = file_get_contents($v_racine.'/core/template/'.$v_version.'/centralepilote-radiateur.template.html');
  cp_test::ok($v_version.' : ligne et bouton de dérogation présents',
    strpos($v_tpl, 'cp_derogation"') !== false
    && strpos($v_tpl, 'cp_derogation_cancel') !== false
    && strpos($v_tpl, '#derogation_text#') !== false);
  // Le bouton exécute la commande 'auto' : c'est elle qui retire le trigger ET
  // repasse en automatique. Une commande dédiée ne ferait que la moitié du travail.
  // Le bouton applique le mode de retour mémorisé, qui n'est plus forcément 'auto' :
  // la commande correspondante retire le trigger de fin au passage.
  cp_test::ok($v_version.' : le bouton de retour exécute le mode de retour mémorisé',
    preg_match('/cp_derogation_cancel.{0,120}on\(.click.{0,400}derogation_retour_cmd_id/s', $v_tpl) === 1);
  // Le libellé traduit contient une apostrophe (« Jusqu'à ... ») : le comparer dans une
  // chaîne JavaScript refermait la chaîne et interrompait tout le script du widget.
  // Le bouton vit dans un conteneur de type bloc : c'est lui qui lui donne sa propre
  // ligne dans la colonne, et qui ne laisse aucune trace quand il est masqué.
  cp_test::ok($v_version.' : le bouton de retour occupe sa propre ligne',
    preg_match('/<div class="cp_area_button cp_derogation_box" style="display:none;">\\s*<a [^>]*cp_derogation_cancel/s', $v_tpl) === 1
    && strpos($v_tpl, "cp_derogation_box').show()") !== false
    && strpos($v_tpl, "cp_derogation_cancel').show()") === false);
  cp_test::ok($v_version.' : le JS teste le drapeau, jamais le libellé traduit',
    strpos($v_tpl, "'#derogation_text#'") === false
    && strpos($v_tpl, "'#derogation_actif#'") !== false);
}

// ----- 3. Les libellés doivent être traduits sous la clé du fichier qui les émet,
//          sinon la traduction est silencieusement ignorée.
$v_i18n = json_decode(file_get_contents($v_racine.'/core/i18n/en_US.json'), true);
$v_cle  = 'plugins/centralepilote/core/class/centralepilote.class.php';
cp_test::ok('les libellés de la dérogation sont traduits dans la bonne section',
  isset($v_i18n[$v_cle]['Jusqu\'à %s, puis %s'])
  && isset($v_i18n[$v_cle]['%s jusqu\'à %s, puis %s'])
  && isset($v_i18n[$v_cle]['Jusqu\'à'])
  && isset($v_i18n[$v_cle]['puis'])
  && isset($v_i18n[$v_cle]['Changer de mode à une heure donnée'])
  && isset($v_i18n[$v_cle]['Changer de mode jusqu\'à une heure donnée'])
  && isset($v_i18n[$v_cle]['Revenir en automatique maintenant']));

cp_test::suite('Fragments ajax : aucun script rechargé');

// ----- Un fragment rechargé en ajax ne doit charger ni plugin.template.js ni le JS du
//       plugin : leurs écouteurs ne sont pas protégés contre un second chargement, et
//       s'accumuleraient à chaque rechargement (§18). La page principale les charge.
foreach (glob(dirname(__DIR__).'/desktop/modal/*.php') as $v_f) {
  $v_src = file_get_contents($v_f);
  cp_test::ok(basename($v_f).' : pas de plugin.template.js',
    strpos($v_src, "'plugin.template'") === false);
  cp_test::ok(basename($v_f).' : pas du JS principal du plugin',
    preg_match("/include_file\s*\(\s*'desktop'\s*,\s*'centralepilote'\s*,\s*'js'/", $v_src) === 0);
}

// ----- Le champ de recherche doit rester dans la page principale : c'est le coeur qui
//       le branche au chargement, et c'était la seule raison de recharger le script.
$v_page = file_get_contents(dirname(__DIR__).'/desktop/php/centralepilote.php');
cp_test::ok('le champ de recherche est dans la page principale',
  strpos($v_page, 'in_searchEqlogic') !== false);
cp_test::ok('le champ de recherche n\'est plus dans le fragment',
  strpos(file_get_contents(dirname(__DIR__).'/desktop/modal/modal.device_list.php'), 'in_searchEqlogic') === false);

exit(cp_test::bilan());
