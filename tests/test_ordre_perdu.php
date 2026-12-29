<?php
/** Ordre non exécuté : nouvelle tentative au contrôle périodique et sur demande — lot 21. */
require_once __DIR__.'/harness.php';

class centralepilotelog { public static function log($l, $m) {} }
class jeedom { public static function evaluateExpression($e) { return ($e === 'vrai') ? 1 : 0; } }

cp_build_class('
  public $conf = array();
  public $mode = "confort";
  public $demande = "confort";
  public $pilotage = "confort";
  public $appels = array();
  public static function log($l, $m) {}
  public static function cpModeSupported($m) { return true; }
  public function cpIsType($t) { return in_array("radiateur", (array)$t); }
  public function getIsEnable() { return 1; }
  public function getName() { return "EQ"; }
  public function cpGetConf($k) { return $this->conf[$k] ?? ""; }
  public function getConfiguration($k, $d = "") { return $this->conf[$k] ?? $d; }
  public function setConfiguration($k, $v) {}
  public function save() {}
  public function refreshWidget() {}
  public function cpCmdResetDisplay() {}
  public function checkAndUpdateCmd($k, $v) { if ($k == "pilotage") $this->pilotage = $v; }
  public function cpCmdGetValue($k) { return $this->pilotage; }
  public function cpPilotageIsZone() { return false; }
  public function cpPilotageGetAdminValue() { return $this->demande; }
  public function cpModeGetFromCmd() { return $this->mode; }
  public function cpModeDemande() { return $this->demande; }
  public function cpModeAlternative($m) { return ($m == "eco") ? "horsgel" : $m; }
  public function cpModeChangeTo($m, $f = false) { $this->appels[] = $m.($f ? ":force" : ""); }
', array('cpRefresh', 'cpPilotageChangeTo', 'cpModeReapply'));

function rad($p_mode, $p_demande, array $p_conf = array()) {
  $e = new centralepilote();
  $e->mode = $p_mode; $e->demande = $p_demande; $e->conf = $p_conf;
  return $e;
}
function controle($e) { $e->cpRefresh(); return $e->appels; }

cp_test::suite('cpRefresh : contrôle périodique');
cp_test::eq('mode voulu, statut conforme -> rien', array(), controle(rad('confort', 'confort', array('statut_confort'=>'vrai'))));
cp_test::eq('mode voulu, sans statut -> rien', array(), controle(rad('confort', 'confort')));
cp_test::eq('ordre non exécuté, sans statut -> nouvelle tentative', array('off'), controle(rad('confort', 'off')));
cp_test::eq('ordre non exécuté, statut de l\'ancien mode conforme -> nouvelle tentative',
  array('off'), controle(rad('confort', 'off', array('statut_confort'=>'vrai'))));
cp_test::eq('ordre passé malgré une erreur -> nouvel ordre, l\'ancien mode n\'est pas réappliqué',
  array('off'), controle(rad('confort', 'off', array('statut_off'=>'vrai'))));
cp_test::eq('mode non supporté, repli déjà appliqué -> rien', array(), controle(rad('horsgel', 'eco')));
cp_test::eq('mode voulu, commutateur changé à la main -> forcé comme avant',
  array('confort:force'), controle(rad('confort', 'confort', array('statut_off'=>'vrai'))));
cp_test::eq('mode demandé inconnu -> rien', array(), controle(rad('confort', '')));

cp_test::suite('cpPilotageChangeTo : même demande répétée');
$e = rad('eco', 'confort'); $e->cpPilotageChangeTo('confort', false, true);
cp_test::eq('demande manuelle -> le mode est vérifié, sans forcer', array('confort'), $e->appels);
$e = rad('eco', 'confort'); $e->cpPilotageChangeTo('confort');
cp_test::eq('demande interne -> rien, comme avant', array(), $e->appels);

exit(cp_test::bilan());
