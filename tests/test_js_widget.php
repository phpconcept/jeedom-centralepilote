<?php
/**
 * Le script des widgets doit rester syntaxiquement valide une fois les substitutions
 * #...# remplacées. Les libellés traduits contiennent des apostrophes : placé dans une
 * chaîne JavaScript, un tel libellé la referme et interrompt tout le script, donc plus
 * aucun panneau n'est masqué (cf. §17). Un contrôle de présence ne voyait pas ce défaut.
 * node n'est pas garanti sur toutes les box : son absence n'est pas un échec.
 */
require_once __DIR__.'/harness.php';

cp_build_class('', array('cpWidgetText'));

cp_test::suite('cpWidgetText');
cp_test::eq('apostrophe remplacée par son entité',
  'Jusqu&#39;à 8h40', centralepilote::cpWidgetText("Jusqu'à 8h40"));
cp_test::eq('guillemet remplacé', 'il dit &quot;oui&quot;', centralepilote::cpWidgetText('il dit "oui"'));
cp_test::eq('antislash remplacé', 'C:&#92;temp', centralepilote::cpWidgetText('C:\\temp'));
cp_test::eq('texte ordinaire inchangé', 'Hors-Gel', centralepilote::cpWidgetText('Hors-Gel'));
cp_test::eq('chaîne vide inchangée', '', centralepilote::cpWidgetText(''));

// ----- Règle : tout libellé affecté à une substitution de toHtml_radiateur() passe par
//       cpWidgetText(). Plus simple à tenir qu'une liste des substitutions qui finissent
//       dans une chaîne JavaScript, et vérifiable à chaque ajout (cf. §17.1).
cp_test::suite('Widgets : les libellés sont protégés à la source');
$v_classe = file_get_contents(dirname(__DIR__).'/core/class/centralepilote.class.php');
$v_d = strpos($v_classe, 'public function toHtml_radiateur(');
$v_f = strpos($v_classe, 'public function toHtml_mobile_radiateur(');
cp_test::ok('toHtml_radiateur() est localisée', $v_d !== false && $v_f > $v_d);
$v_tohtml = substr($v_classe, $v_d, $v_f - $v_d);

$v_oublis = array();
foreach (explode("\n", $v_tohtml) as $v_l) {
  if (preg_match('/^\s*\/\//', $v_l)) { continue; }
  if (!preg_match('/\$replace\[[^\]]+\]\s*\.?=\s*(.+);\s*$/', $v_l, $v_m)) { continue; }
  if (strpos($v_m[1], '__(') === false && strpos($v_m[1], 'GetName(') === false) { continue; }
  if (strpos($v_m[1], 'cpWidgetText(') !== false) { continue; }
  $v_oublis[] = trim($v_l);
}
cp_test::eq('aucun libellé affecté sans passer par cpWidgetText()', array(), $v_oublis);

// Le nom de mode de la liste des triggers est concaténé, non affecté directement.
cp_test::ok('le nom de mode de la liste des triggers est protégé',
  strpos($v_tohtml, 'cpWidgetText(centralepilote::cpPilotageGetName(') !== false);

cp_test::suite('Widgets : le script reste valide une fois les substitutions faites');

$v_out = array(); $v_rc = 0;
exec('command -v node 2>/dev/null', $v_out, $v_rc);
if ($v_rc !== 0) {
  echo "   (node absent : suite non exécutée)\n";
  cp_test::ok('node absent, suite ignorée', true);
  exit(cp_test::bilan());
}

// ----- Libellé piégeux : celui réellement produit par toHtml_radiateur()
$v_piege = array('#derogation_text#' => "Jusqu'à 18h32, puis automatique");

function cp_js_du_widget($p_fichier, $p_piege, $p_casser = false) {
  $v_html = file_get_contents($p_fichier);
  if ($p_casser) {
    $v_html = str_replace("if ('#derogation_actif#' != '1') {", "if ('#derogation_text#' == '') {", $v_html);
  }
  if (!preg_match_all('/<script[^>]*>(.*?)<\/script>/s', $v_html, $m)) {
    return(false);
  }
  $v_js = implode("\n", $m[1]);
  $v_js = str_replace(array_keys($p_piege), array_values($p_piege), $v_js);
  // ----- Toute autre substitution devient une valeur neutre
  $v_js = preg_replace('/#[A-Za-z0-9_]+#/', '1', $v_js);
  $v_tmp = tempnam(sys_get_temp_dir(), 'cpjs').'.js';
  file_put_contents($v_tmp, $v_js);
  $v_o = array(); $v_r = 0;
  exec('node --check '.escapeshellarg($v_tmp).' 2>&1', $v_o, $v_r);
  unlink($v_tmp);
  return($v_r === 0);
}

foreach (array('dashboard', 'mobile') as $v_version) {
  $v_f = dirname(__DIR__).'/core/template/'.$v_version.'/centralepilote-radiateur.template.html';
  cp_test::ok($v_version.' : script valide avec un libellé contenant une apostrophe',
    cp_js_du_widget($v_f, $v_piege) === true);
}

// ----- Contre-épreuve : le contrôle doit savoir repérer le défaut d'origine
$v_f = dirname(__DIR__).'/core/template/dashboard/centralepilote-radiateur.template.html';
cp_test::ok('le contrôle détecte bien une comparaison sur le libellé traduit',
  cp_js_du_widget($v_f, $v_piege, true) === false);

exit(cp_test::bilan());
