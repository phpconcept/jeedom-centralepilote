<?php
/** Réapplication du mode après un changement de configuration du radiateur — lot 17. */
require_once __DIR__.'/harness.php';

class centralepilotelog { public static function log($l, $m) {} }
class eqLogic {
  public static $zones = array();
  public static function byId($p_id) { return self::$zones[$p_id] ?? false; }
}
class zone_bouchon {
  public $mode;
  public function __construct($p_mode) { $this->mode = $p_mode; }
  public function cpModeGetFromCmd() { return $this->mode; }
}

cp_build_class('
  public $conf = array();
  public $enable = 1;
  public $mode = "confort";
  public $appels = array();
  public $_pre_save_cache = null;
  public $resauve = false;
  public static function log($l, $m) {}
  public function cpIsType($t) { return in_array("radiateur", (array)$t); }
  public function getIsEnable() { return $this->enable; }
  public function cpGetConf($k) { return $this->conf[$k] ?? ""; }
  public function getConfiguration($k, $d = "") { return $this->conf[$k] ?? $d; }
  public $zone_inactive = false;
  public function cpPilotageIsZone() { return ($this->cpGetConf("zone") != "") && !$this->zone_inactive; }
  public function cpZoneDesactiveeATraiter() { return $this->zone_inactive; }
  public function cpPilotageGetAdminValue() { return $this->cpGetConf("pilotage"); }
  public function cpModeGetFromCmd() { return $this->mode; }
  public function cpModeChangeTo($m, $f = false) { $this->appels[] = "mode:".$m.($f ? ":force" : ""); }
  public static function cpProgModeFromClockTick($id, $j, $h, $mn) { return "eco"; }
  public function cpCmdResetDisplay() { $this->appels[] = "affichage"; }
  public function cpEqChangeToEnable() {
    $this->appels[] = "activation";
    if ($this->resauve) { $this->_pre_save_cache = cache_de($this); }
  }
  public function cpEqChangeToDisable() {}
  public function cpPilotageExitFromZone() { $this->appels[] = "sortie_zone"; }
  public function cpPilotageChangeToZone() { $this->appels[] = "entree_zone"; }
', array('cpModeDemande', 'cpModeReapply', 'postSaveRadiateur'));

const MODES = array('confort','confort_1','confort_2','eco','horsgel','off');

/** Même contenu que le cache construit par preSaveRadiateur() */
function cache_de($e) {
  $c = array('isEnable'=>$e->enable, 'zone'=>$e->cpGetConf('zone'), 'support_modes'=>'', 'fallbacks'=>array(), 'commands'=>array());
  foreach (MODES as $m) {
    $c['support_modes'] .= $e->getConfiguration('support_'.$m).',';
    $c['fallbacks'][$m] = $e->getConfiguration('fallback_'.$m);
    $c['commands'][$m] = $e->getConfiguration('command_'.$m);
  }
  return $c;
}
function rad(array $p_conf = array()) {
  $e = new centralepilote();
  $e->conf = array('pilotage'=>'confort', 'bypass_type'=>'no', 'bypass_mode'=>'no');
  foreach (MODES as $m) { $e->conf['support_'.$m] = '1'; $e->conf['command_'.$m] = '#1#'; $e->conf['fallback_'.$m] = ''; }
  $e->conf = array_merge($e->conf, $p_conf);
  return $e;
}
/** Simule une sauvegarde : cache pris avant, modification, puis postSave */
function sauve($e, array $p_modif) {
  $e->_pre_save_cache = cache_de($e);
  $e->conf = array_merge($e->conf, $p_modif);
  $e->postSaveRadiateur();
  return $e->appels;
}

cp_test::suite('cpModeReapply : quel mode réappliquer');
eqLogic::$zones = array('676' => new zone_bouchon('horsgel'), '677' => new zone_bouchon(''));
foreach (array(
  'manuel -> mode demandé'                        => array(array(), array('mode:confort')),
  'auto -> programme'                             => array(array('pilotage'=>'auto'), array('mode:eco')),
  'zone -> mode de la zone, pas celui du radiateur' => array(array('zone'=>'676'), array('mode:horsgel')),
  'zone sans mode connu -> rien'                  => array(array('zone'=>'677'), array()),
  'zone disparue -> rien, sans erreur'            => array(array('zone'=>'999'), array()),
  'délestage -> off'                              => array(array('bypass_type'=>'delestage','bypass_mode'=>'delestage'), array('mode:off')),
  'délestage eco -> eco'                          => array(array('bypass_type'=>'delestage','bypass_mode'=>'eco'), array('mode:eco')),
  'délestage prioritaire sur la zone'             => array(array('bypass_type'=>'delestage','bypass_mode'=>'horsgel','zone'=>'676'), array('mode:horsgel')),
  'délestage prioritaire sur auto'                => array(array('bypass_type'=>'delestage','bypass_mode'=>'delestage','pilotage'=>'auto'), array('mode:off')),
  'fenêtre ouverte -> off'                        => array(array('bypass_type'=>'open_window','bypass_mode'=>'off'), array('mode:off')),
) as $v_label => $v) {
  $e = rad($v[0]);
  $e->cpModeReapply();
  cp_test::eq($v_label, $v[1], $e->appels);
}
$e = rad(); $e->enable = 0; $e->cpModeReapply(true);
cp_test::eq('équipement désactivé -> rien', array(), $e->appels);
$e = rad(array('zone'=>'676', 'pilotage'=>'confort')); $e->zone_inactive = true; $e->mode = 'eco'; $e->cpModeReapply();
cp_test::eq('zone désactivée, pas encore reprise -> mode en cours conservé', array('mode:eco'), $e->appels);
$e = rad(array('pilotage'=>'auto')); $e->cpModeReapply(true);
cp_test::eq('le forçage est transmis en auto', array('mode:eco:force'), $e->appels);

cp_test::suite('postSaveRadiateur : quand réappliquer');
cp_test::eq('rien de changé -> rien', array(), sauve(rad(), array()));
cp_test::eq('champ sans rapport -> rien', array(), sauve(rad(), array('puissance'=>'1000')));
cp_test::eq('mode alternatif modifié -> réappliqué, sans forcer',
  array('mode:confort'), sauve(rad(), array('fallback_confort'=>'off')));
cp_test::eq('mode décoché -> affichage puis mode',
  array('affichage', 'mode:confort'), sauve(rad(), array('support_confort'=>'0')));
cp_test::eq('commande du mode en cours modifiée -> réexécutée',
  array('mode:confort:force'), sauve(rad(), array('command_confort'=>'#2#')));
cp_test::eq('commande d\'un autre mode modifiée -> pas de réexécution forcée',
  array('mode:confort'), sauve(rad(), array('command_off'=>'#2#')));
cp_test::eq('en zone, mode alternatif modifié -> mode de la zone',
  array('mode:horsgel'), sauve(rad(array('zone'=>'676')), array('fallback_horsgel'=>'off')));

// ----- L'activation sauvegarde à nouveau l'équipement : le cache d'origine doit servir
$e = rad();
$e->resauve = true;
$e->_pre_save_cache = cache_de($e);
$e->_pre_save_cache['isEnable'] = 0;
$e->conf['support_confort'] = '0';
$e->postSaveRadiateur();
cp_test::eq('activation et mode décoché ensemble -> les deux sont traités',
  array('activation', 'affichage', 'mode:confort'), $e->appels);

exit(cp_test::bilan());
