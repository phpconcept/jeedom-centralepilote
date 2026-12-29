<?php
/** Fenêtre ouverte et délestage, zone désactivée, trigger et dérogation à la même minute — lot 22. */
require_once __DIR__.'/harness.php';

function __($p_texte, $p_fichier) { return $p_texte; }
class centralepilotelog { public static function log($l, $m) {} }
class message { public static $liste = array(); public static function add($p, $m) { self::$liste[] = $m; } }
class eqLogic {
  public static $eq = array();
  public static function byId($p_id) { return self::$eq[$p_id] ?? false; }
}

cp_build_class('
  public $conf = array();
  public $type = "radiateur";
  public $nom = "R";
  public $enable = 1;
  public $status = "close";
  public $pilotage = "";
  public $id = "";
  public function getId() { return $this->id; }
  public function cpModeGetFromCmd() { return "confort"; }
  public $appels = array();
  public static $logs = array();
  public static function log($l, $m) { self::$logs[] = "[$l] $m"; }
  public static function cpPilotageExist($m) { return true; }
  public static function cpRadList($f = array()) {
    return array_values(array_filter(eqLogic::$eq, function ($e) use ($f) {
      return ($e->type == "radiateur") && (!isset($f["_isEnable"]) || $e->enable) && (!isset($f["zone"]) || $e->cpGetConf("zone") == $f["zone"]);
    }));
  }
  public function cpIsType($t) { return in_array($this->type, (array)$t); }
  public function getName() { return $this->nom; }
  public function getIsEnable() { return $this->enable; }
  public function cpGetConf($k) { return $this->conf[$k] ?? (($k == "bypass_type") ? "no" : (($k == "trigger_list") ? array() : "")); }
  public function setConfiguration($k, $v) { $this->conf[$k] = $v; }
  public function save() {}
  public function refreshWidget() {}
  public function cpCmdResetDisplay() {}
  public function checkAndUpdateCmd($k, $v) { if ($k == "window_status") $this->status = $v; if ($k == "pilotage") $this->pilotage = $v; }
  public function cpRadGetZoneName() { return "Z"; }
  public function cpPilotageGetAdminValue() { return $this->cpGetConf("pilotage"); }
  public function cpModeChangeTo($m, $f = false) { $this->appels[] = "mode:".$m; }
  public function cpPilotageChangeTo($m, $f = false, $man = false) { $this->appels[] = "pilotage:".$m; }
', array('cpPilotageChangeToBypass', 'cpPilotageExitFromBypass', 'cpPilotageOpenWindowSwap', 'cpPilotageIsZone',
         'cpZoneDesactiveeATraiter', 'cpZoneDesactiveeCheck', 'cpZoneDesactiveeReprise', 'cpEqChangeToDisable', 'cpRadHorsZoneList', 'cpPilotageSetTriggerTime', 'cpPilotageRemoveTrigger', 'cpTimestampLire'));

function eq(array $p_conf = array(), $p_nom = 'R', $p_type = 'radiateur') {
  $e = new centralepilote();
  $e->conf = array_merge(array('pilotage'=>'confort'), $p_conf); $e->nom = $p_nom; $e->type = $p_type;
  return $e;
}
function fait($e) { $a = $e->appels; $e->appels = array(); return $a; }

cp_test::suite('Fenêtre ouverte et délestage');
$e = eq(); $e->cpPilotageChangeToBypass('open_window'); $e->cpPilotageChangeToBypass('delestage', 'eco'); fait($e);
cp_test::eq('ouverte avant le délestage : délestage appliqué, fenêtre toujours signalée ouverte', array('delestage', 'open'), array($e->cpGetConf('bypass_type'), $e->status));
$e->cpPilotageChangeToBypass('no', 'no', true);
cp_test::eq('retour à la normale : reste éteint, fenêtre ouverte', array(array('mode:off'), 'open_window', 'open'), array(fait($e), $e->cpGetConf('bypass_type'), $e->status));
$e->cpPilotageChangeToBypass('no');
cp_test::eq('fermeture : pilotage repris', array(array('pilotage:confort'), 'no', 'close'), array(fait($e), $e->cpGetConf('bypass_type'), $e->status));

$e = eq(); $e->cpPilotageChangeToBypass('delestage', 'delestage'); $e->cpPilotageChangeToBypass('open_window'); fait($e);
cp_test::eq('ouverte pendant le délestage : mémorisée, le délestage reste', array('delestage', 'open'), array($e->cpGetConf('bypass_type'), $e->status));
$e->cpPilotageChangeToBypass('no', 'no', true);
cp_test::eq('retour à la normale : reste éteint', 'open_window', $e->cpGetConf('bypass_type'));

$e = eq(); $e->cpPilotageChangeToBypass('open_window'); $e->cpPilotageChangeToBypass('delestage', 'eco'); $e->cpPilotageChangeToBypass('no'); fait($e);
cp_test::eq('fermée pendant le délestage : le délestage reste', array('delestage', 'close'), array($e->cpGetConf('bypass_type'), $e->status));
$e->cpPilotageChangeToBypass('no', 'no', true);
cp_test::eq('retour à la normale : pilotage repris', array('pilotage:confort'), fait($e));

$e = eq(array('delestage_sortie_delai'=>30)); $e->cpPilotageChangeToBypass('open_window'); $e->cpPilotageChangeToBypass('delestage', 'eco'); $e->cpPilotageChangeToBypass('no', 'no', true);
cp_test::eq('sortie progressive et fenêtre ouverte : éteint tout de suite, pas de temporisation', array('open_window', ''), array($e->cpGetConf('bypass_type'), $e->cpGetConf('delestage_sortie_time')));

$e = eq(); $e->cpPilotageChangeToBypass('delestage', 'eco'); $e->cpPilotageOpenWindowSwap(); $v_1 = $e->status; $e->cpPilotageOpenWindowSwap();
cp_test::eq('bascule de fenêtre pendant un délestage', array('open', 'close', 'delestage'), array($v_1, $e->status, $e->cpGetConf('bypass_type')));

cp_test::suite('Zone désactivée');
function modes($e) { $r = array(); foreach ($e->cpGetConf('trigger_list') as $c => $v) { $r[$c] = $v['mode'].(empty($v['derogation']) ? '' : ':d'); } return $r; }
$z = eq(array(), 'Z', 'zone');
$r1 = eq(array('zone'=>'1', 'pilotage'=>'eco', 'trigger_list'=>array('x'=>array('mode'=>'off'))), 'R1');
$r2 = eq(array('zone'=>'1', 'pilotage'=>'eco', 'bypass_type'=>'delestage'), 'R2');
$r3 = eq(array(), 'R3'); $r4 = eq(array('zone'=>'1'), 'R4'); $r4->enable = 0;
eqLogic::$eq = array('1'=>$z, '2'=>$r1, '3'=>$r2, '4'=>$r3, '5'=>$r4);
$z->id = '1';
centralepilote::cpZoneDesactiveeCheck();
cp_test::eq('zone active : rien', array('eco', 0), array($r1->cpGetConf('pilotage'), count(message::$liste)));
cp_test::eq('pilotage autonome : seulement le radiateur sans zone', array($r3), centralepilote::cpRadHorsZoneList());
$z->enable = 0;
$v_avant = time();
$z->cpEqChangeToDisable();
$v_cles = array_keys($r1->cpGetConf('trigger_list'));
$p = explode('-', $v_cles[0]); $v_fin = mktime($p[3], $p[4], 0, $p[1], $p[2], $p[0]);
cp_test::eq('désactivation : mode en cours gardé en manuel, sans envoyer d\'ordre', array('confort', 'confort', array()), array($r1->cpGetConf('pilotage'), $r1->pilotage, fait($r1)));
cp_test::eq('dérogation finissant en hors-gel, ancien trigger retiré', array('horsgel:d'), array_values(modes($r1)));
cp_test::ok('échéance dans 2 à 8 minutes, multiple de 5', ($v_fin - $v_avant >= 120) && ($v_fin - $v_avant <= 480) && ($p[4] % 5 == 0));
cp_test::eq('radiateur délesté : hors-gel mémorisé, pas de dérogation', array('horsgel', array(), array()), array($r2->cpGetConf('pilotage'), modes($r2), fait($r2)));
cp_test::eq('radiateur désactivé : non touché', array('confort', ''), array($r4->cpGetConf('pilotage'), $r4->cpGetConf('zone_desactivee')));
cp_test::eq('pas de message à la sauvegarde (désactivation du plugin)', 0, count(message::$liste));
centralepilote::cpZoneDesactiveeCheck();
cp_test::ok('contrôle suivant : un seul message, avec la zone et les radiateurs', (count(message::$liste) == 1) && (strpos(message::$liste[0], "'Z'") !== false) && (strpos(message::$liste[0], 'R1, R2') !== false));
cp_test::eq('la dérogation n\'est pas repoussée', $v_cles, array_keys($r1->cpGetConf('trigger_list')));
centralepilote::cpZoneDesactiveeCheck();
cp_test::eq('contrôle d\'après : rien de plus', 1, count(message::$liste));
cp_test::eq('après reprise : pilotage autonome', array($r1, $r2, $r3), centralepilote::cpRadHorsZoneList());
$r5 = eq(array('zone'=>'1'), 'R5'); eqLogic::$eq['6'] = $r5;
centralepilote::cpZoneDesactiveeCheck();
cp_test::eq('radiateur non repris à la désactivation : repris et signalé au contrôle', array(array('horsgel:d'), 2), array(array_values(modes($r5)), count(message::$liste)));

cp_test::suite('Changement programmé et fin de dérogation à la même minute');
$t = mktime(8, 0, 0, 12, 30, 2026); $k = '2026-12-30-08-00';
$e = eq(); $e->cpPilotageSetTriggerTime('off', $t); $e->cpPilotageSetTriggerTime('auto', $t, true);
cp_test::eq('dérogation posée après : les deux gardés, le changement d\'abord', array($k=>'off', $k.'-d'=>'auto:d'), modes($e));
$e = eq(); $e->cpPilotageSetTriggerTime('auto', $t, true); $e->cpPilotageSetTriggerTime('off', $t);
cp_test::eq('dérogation posée avant : même résultat', array($k=>'off', $k.'-d'=>'auto:d'), modes($e));
$e = eq(); $e->cpPilotageSetTriggerTime('off', $t); $e->cpPilotageSetTriggerTime('eco', $t);
cp_test::eq('deux changements programmés : le second remplace le premier, comme avant', array($k=>'eco'), modes($e));

cp_test::suite('Heure de changement programmé (PHP 8 : date() refuse un texte)');
foreach (array('texte'=>'demain', 'heure'=>'12:30', 'vide'=>'', 'zéro'=>0, 'null'=>null) as $v_nom => $v_val) {
  $e = eq(array('trigger_list'=>array('x'=>array('type'=>'trigger_time', 'mode'=>'eco', 'time'=>'x')))); centralepilote::$logs = array();
  $e->cpPilotageSetTriggerTime('off', $v_val);
  cp_test::eq($v_nom.' -> refusée avec un avertissement, liste intacte', array(array('x'), 1),
    array(array_keys($e->cpGetConf('trigger_list')), count(preg_grep('/^\[warning\]/', centralepilote::$logs))));
}
$e = eq(); $e->cpPilotageSetTriggerTime('off', (string)$t);
cp_test::eq('timestamp en texte -> accepté', array($k=>'off'), modes($e));
$e = eq(); $e->cpPilotageSetTriggerTime('off', $t.'.5');
cp_test::eq('timestamp décimal -> accepté', array($k=>'off'), modes($e));

cp_test::suite('cpPilotageRemoveTrigger : liste absente');
foreach (array('vide'=>array(), 'texte'=>'', 'null'=>null) as $v_nom => $v_val) {
  $e = eq(); $e->conf['trigger_list'] = $v_val; $e->cpPilotageRemoveTrigger('x');
  cp_test::eq($v_nom.' -> rien', $v_val, $e->conf['trigger_list']);
}
$e = eq(); $e->cpPilotageSetTriggerTime('off', $t); $e->cpPilotageRemoveTrigger($k);
cp_test::eq('trigger existant -> retiré', array(), $e->cpGetConf('trigger_list'));

exit(cp_test::bilan());
