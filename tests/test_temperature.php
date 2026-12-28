<?php
/** Températures de référence et mesurée — lot 20. */
require_once __DIR__.'/harness.php';

class cmd {
  public static $liste = array();
  public $id, $type, $valeur, $lectures = 0;
  public function __construct($p_id, $p_type, $p_valeur) { $this->id = $p_id; $this->type = $p_type; $this->valeur = $p_valeur; self::$liste[$p_id] = $this; }
  public static function byId($p_id) { return self::$liste[$p_id] ?? false; }
  public function getId() { return $this->id; }
  public function getType() { return $this->type; }
  public function execCmd() { $this->lectures++; return $this->valeur; }
}
cp_build_class('
  public $conf = array();
  public $type = "radiateur";
  public static function cpCentraleGetConfig($k) { return ($k == "temperature_confort") ? "21" : ""; }
  public function cpModeGetFromCmd() { return "confort"; }
  public function cpGetType() { return $this->type; }
  public function cpGetConf($k) { return $this->conf[$k] ?? ""; }
', array('cpCmdInfoFromRef', 'cpEqGetTemperatureCible', 'cpEqGetTemperatureActuelle', 'cpEqGetTemperatureActuelleCmdId'));

$v_action  = new cmd('18', 'action', null);
$v_info19  = new cmd('19', 'info', '55');
$v_sonde   = new cmd('500', 'info', '19.46');
$v_zero    = new cmd('501', 'info', 0);
$v_vide    = new cmd('502', 'info', '');

function cible($p_ref, $p_type = 'radiateur') {
  $e = new centralepilote();
  $e->type = $p_type;
  $e->conf[$p_type.'_temperature_confort'] = $p_ref;
  return $e->cpEqGetTemperatureCible();
}

cp_test::suite('Température de référence');
cp_test::eq('18, id d\'une commande action -> 18 °C', 18.0, cible('18'));
cp_test::eq('et la commande n\'est pas exécutée', 0, $v_action->lectures);
cp_test::eq('19, id d\'une commande info -> 19 °C, pas sa valeur', 19.0, cible('19'));
cp_test::eq('zone : même règle', 18.0, cible('18', 'zone'));
cp_test::eq('décimale avec virgule', 19.5, cible('19,5'));
cp_test::eq('commande info -> sa valeur arrondie', 19.5, cible('#500#'));
cp_test::eq('commande info valant 0 -> 0, pas la valeur de la centrale', 0.0, cible('#501#'));
cp_test::eq('commande info sans valeur -> valeur de la centrale', 21.0, cible('#502#'));
cp_test::eq('champ vide -> valeur de la centrale', 21.0, cible(''));
cp_test::eq('commande supprimée -> rien', '', cible('#999#'));
cp_test::eq('commande action choisie explicitement -> rien', '', cible('#18#'));
cp_test::eq('toujours pas exécutée', 0, $v_action->lectures);

cp_test::suite('Température mesurée');
$e = new centralepilote();
$e->conf['temperature'] = '#500#';
cp_test::eq('sonde -> valeur et id', array(19.5, '500'), array($e->cpEqGetTemperatureActuelle(), $e->cpEqGetTemperatureActuelleCmdId()));
$e->conf['temperature'] = '#18#';
cp_test::eq('commande action -> rien', array('', ''), array($e->cpEqGetTemperatureActuelle(), $e->cpEqGetTemperatureActuelleCmdId()));
cp_test::eq('jamais exécutée', 0, $v_action->lectures);

exit(cp_test::bilan());
