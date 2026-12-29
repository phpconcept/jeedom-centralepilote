<?php
/** Noms de programme et programme inexistant — lot 23. */
require_once __DIR__.'/harness.php';
function __($p_texte, $p_fichier) { return $p_texte; }
class centralepilotelog { public static function log($l, $m) {} }
class message { public static $liste = array(); public static function add($p, $m) { self::$liste[] = $m; } }

cp_build_class('
  public static $progs = array();
  public $conf = array("programme_id"=>"10");
  public $appels = array();
  public static function log($l, $m) {}
  public static function cpProgGetList() { return self::$progs; }
  public static function cpProgSaveList($l) { self::$progs = json_decode(json_encode($l), true); }
  public static function cpCmdAllProgrammeSelectUpdate() {}
  public static function cpClockTick() {}
  public function getName() { return "R"; }
  public function cpGetConf($k) { return $this->conf[$k] ?? ""; }
  public function refreshWidget() { $this->appels[] = "widget"; }
  public function cpPilotageProgSelect($id) { $this->appels[] = "programme:".$id; }
', array('cpProgExist', 'cpProgNomValide', 'cpProgValueList', 'cpProgSave', 'cpProgLoad', 'cpProgGetName', 'cpPilotageProgDemande'));

centralepilote::$progs = array(
  '0'  => array('id'=>'0', 'name'=>'Défaut', 'agenda'=>array()),
  '10' => array('id'=>'10', 'name'=>'Mode "vacances"; hiver', 'agenda'=>array()),
  '11' => array('id'=>'11', 'name'=>'Long', 'short_name'=>'Nuit|jour', 'agenda'=>array()));

cp_test::suite('Noms de programme');
cp_test::eq('séparateurs, guillemet et antislash remplacés', "a, b - c 'd' e/f", centralepilote::cpProgNomValide('a; b | c "d" e\\f'));
cp_test::eq('accents et apostrophe conservés', "Été d'Agathe", centralepilote::cpProgNomValide("Été d'Agathe"));
cp_test::eq('liste : anciens noms corrigés, un élément par programme', "0|Défaut;10|Mode 'vacances', hiver;11|Nuit-jour", centralepilote::cpProgValueList());
centralepilote::cpProgSave('', '{"id":"","name":"A;B","short_name":"\"C\"","agenda":{}}');
$v_dernier = end(centralepilote::$progs);
cp_test::eq('enregistrement : nom et nom court corrigés', array('A,B', "'C'"), array($v_dernier['name'], $v_dernier['short_name']));
centralepilote::cpProgSave('10', '{"id":"10","name":"Sans court","agenda":{}}');
cp_test::eq('enregistrement sans nom court', 'Sans court', centralepilote::$progs['10']['name']);

cp_test::suite('Programme demandé par une commande');
foreach (array('0', '10', 10) as $id) {
  $e = new centralepilote();
  cp_test::eq('programme '.var_export($id, true).' existant -> appliqué', array(true, array('programme:'.$id), 0), array($e->cpPilotageProgDemande($id), $e->appels, count(message::$liste)));
}
foreach (array('99', '') as $id) {
  $e = new centralepilote(); message::$liste = array();
  cp_test::eq("programme '".$id."' inexistant -> programme gardé, un message", array(false, array('widget'), '10', 1), array($e->cpPilotageProgDemande($id), $e->appels, $e->conf['programme_id'], count(message::$liste)));
}
cp_test::ok('le message nomme le radiateur, l\'id et le programme gardé', (strpos(message::$liste[0], "'R'") !== false) && (strpos(message::$liste[0], 'Sans court') !== false));

exit(cp_test::bilan());
