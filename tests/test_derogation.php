<?php
/** Dérogation temporaire — lot 7c. */
require_once __DIR__.'/harness.php';
cp_build_class('
  public static $logs = array();
  public static $fin = 1765000000;
  public $conf = array();
  public $enable = 1;
  public $in_zone = false;
  public $appels = array();
  public static function log($l, $m) { self::$logs[] = "[$l] $m"; }
  public static function cpModeExist($m) { return in_array($m, array("confort","confort_1","confort_2","eco","horsgel","off")); }
  public static function cpProgDerogationEndTime($p_id, $p_now = 0) { return self::$fin; }
  public function cpIsType($t) { return true; }
  public function getName() { return "EQ"; }
  public function getIsEnable() { return $this->enable; }
  public function cpPilotageIsZone() { return $this->in_zone; }
  public function cpGetConf($k) { return $this->conf[$k] ?? ""; }
  public function setConfiguration($k, $v) { $this->conf[$k] = $v; }
  public function save() { $this->appels[] = "save"; }
  public function refreshWidget() {}
  public function cpPilotageChangeTo($m, $f = false, $man = false) { $this->appels[] = "pilotage:".$m.($man ? ":manuel" : ""); }
  public function cpPilotageSetTriggerTime($m, $t, $d = false) {
    $this->appels[] = "trigger:".$m.":".$t.($d ? ":derogation" : "");
    $l = $this->conf["trigger_list"] ?? array();
    $k = date("Y-m-d-H-i", $t);
    $l[$k] = array("type"=>"trigger_time", "mode"=>$m, "time"=>$k);
    if ($d) $l[$k]["derogation"] = 1;
    $this->conf["trigger_list"] = $l;
  }
', array('cpPilotageTempChangeTo', 'cpPilotageDerogationCancel', 'cpEqClockTriggerTick'));

function eq(array $p_triggers = array()) {
  $e = new centralepilote();
  $e->conf['trigger_list'] = $p_triggers;
  $e->conf['programme_id'] = '10';
  centralepilote::$logs = array();
  return $e;
}
function trig($p_date, $p_mode, $p_derog = false) {
  $v = array('type'=>'trigger_time', 'mode'=>$p_mode, 'time'=>$p_date);
  if ($p_derog) $v['derogation'] = 1;
  return $v;
}
function cles($e) { return array_keys($e->conf['trigger_list']); }
$fin = centralepilote::$fin;
$cle_fin = date('Y-m-d-H-i', $fin);

cp_test::suite('cpPilotageTempChangeTo');
$e = eq();
cp_test::ok('dérogation posée', $e->cpPilotageTempChangeTo('confort'));
cp_test::eq('mode appliqué en manuel, puis trigger auto marqué',
  array('pilotage:confort:manuel', 'trigger:auto:'.$fin.':derogation'), $e->appels);

$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true),
              '2026-12-03-08-00' => trig('2026-12-03-08-00', 'horsgel')));
$e->cpPilotageTempChangeTo('eco');
cp_test::eq('nouvelle dérogation : l\'ancienne est remplacée, le trigger ordinaire conservé',
  array('2026-12-03-08-00', $cle_fin), cles($e));

foreach (array(
  'mode inconnu'           => function ($e) { return 'zzz'; },
  'équipement désactivé'   => function ($e) { $e->enable = 0; return 'confort'; },
  'radiateur dans une zone'=> function ($e) { $e->in_zone = true; return 'confort'; },
  'délestage en cours'     => function ($e) { $e->conf['bypass_type'] = 'delestage'; return 'confort'; },
) as $v_label => $v_prepare) {
  $e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true)));
  $v_mode = $v_prepare($e);
  $r = $e->cpPilotageTempChangeTo($v_mode);
  cp_test::eq($v_label.' -> refus, rien appliqué, dérogation existante intacte',
    array(false, array(), array('2026-12-01-20-00')), array($r, $e->appels, cles($e)));
}
$e = eq();
$e->conf['bypass_type'] = 'delestage';
$e->conf['delestage_sortie_time'] = '2026-12-01-19-30';
cp_test::ok('temporisation de sortie de délestage -> acceptée', $e->cpPilotageTempChangeTo('confort'));

cp_test::suite('cpPilotageDerogationCancel');
$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true),
              '2026-12-03-08-00' => trig('2026-12-03-08-00', 'horsgel')));
cp_test::eq('retire seulement la dérogation', array(1, array('2026-12-03-08-00')),
  array($e->cpPilotageDerogationCancel(), cles($e)));
$e = eq(array('2026-12-03-08-00' => trig('2026-12-03-08-00', 'horsgel')));
cp_test::eq('sans dérogation -> rien, pas de sauvegarde', array(0, array()),
  array($e->cpPilotageDerogationCancel(), $e->appels));

cp_test::suite('cpEqClockTriggerTick et dérogation');
$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true)));
$e->cpEqClockTriggerTick('2026-12-01-20-05');
cp_test::eq('fin de dérogation échue -> retour en auto', array(array('pilotage:auto'), array()),
  array(array_values(array_diff($e->appels, array('save'))), cles($e)));

$e = eq(array('2026-12-01-18-00' => trig('2026-12-01-18-00', 'horsgel'),
              '2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true)));
$e->cpEqClockTriggerTick('2026-12-01-18-05');
cp_test::eq('trigger ordinaire échu -> appliqué, et la dérogation en attente est annulée',
  array(array('pilotage:horsgel'), array()),
  array(array_values(array_diff($e->appels, array('save'))), cles($e)));

$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true),
              '2026-12-03-08-00' => trig('2026-12-03-08-00', 'horsgel')));
$e->cpEqClockTriggerTick('2026-12-01-18-05');
cp_test::eq('rien d\'échu -> tout est conservé', array('2026-12-01-20-00', '2026-12-03-08-00'), cles($e));

exit(cp_test::bilan());
