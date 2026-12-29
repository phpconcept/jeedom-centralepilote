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
  public static function cpPilotageExist($m) { return ($m == "auto") || self::cpModeExist($m); }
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
', array('cpTimestampLire', 'cpPilotageTempChangeTo', 'cpPilotageDerogationCancel', 'cpEqClockTriggerTick', 'cpPilotageDerogationEnd'));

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

cp_test::suite('cpPilotageDerogationEnd');
$e = eq();
cp_test::eq('aucun trigger -> pas de dérogation', 0, $e->cpPilotageDerogationEnd());

$e = eq();
$e->conf['trigger_list'] = 'pas un tableau';
cp_test::eq('trigger_list corrompue -> pas de dérogation', 0, $e->cpPilotageDerogationEnd());

$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'horsgel'),
              '2026-12-03-08-00' => trig('2026-12-03-08-00', 'confort')));
cp_test::eq('triggers ordinaires seuls -> pas de dérogation', 0, $e->cpPilotageDerogationEnd());

$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true)));
cp_test::eq('dérogation seule -> échéance en heure locale',
  mktime(20, 0, 0, 12, 1, 2026), $e->cpPilotageDerogationEnd());

$e = eq(array('2026-12-01-18-30' => trig('2026-12-01-18-30', 'horsgel'),
              '2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true),
              '2026-12-03-08-00' => trig('2026-12-03-08-00', 'confort')));
cp_test::eq('mélangée à des triggers ordinaires -> seule la dérogation est retenue',
  mktime(20, 0, 0, 12, 1, 2026), $e->cpPilotageDerogationEnd());

$v_casse = trig('2026-12-01-20-00', 'auto', true);
unset($v_casse['time']);
$e = eq(array('2026-12-01-20-00' => $v_casse));
cp_test::eq('dérogation sans date -> 0, sans erreur', 0, $e->cpPilotageDerogationEnd());

$e = eq(array('x' => array('type'=>'trigger_time', 'mode'=>'auto', 'time'=>'2026-12-01', 'derogation'=>1)));
cp_test::eq('date de dérogation mal formée -> 0, sans erreur', 0, $e->cpPilotageDerogationEnd());

// ----- Cohérence avec la pose : la date du trigger est à la minute, donc
//       l'échéance rendue est celle de cpProgDerogationEndTime() tronquée.
$e = eq();
$e->cpPilotageTempChangeTo('confort');
cp_test::eq('après cpPilotageTempChangeTo(), l\'échéance est lisible',
  $fin - ($fin % 60), $e->cpPilotageDerogationEnd());

$e->cpPilotageDerogationCancel();
cp_test::eq('après annulation, plus aucune échéance', 0, $e->cpPilotageDerogationEnd());

cp_test::suite('cpPilotageTempChangeTo : échéance illisible (erreur fatale en PHP 8)');
foreach (array('texte'=>'demain', 'heure'=>'12:30', 'tableau'=>array(1), 'négatif'=>'-5') as $v_nom => $v_val) {
  $e = eq();
  $v_ok = $e->cpPilotageTempChangeTo('confort', $v_val);
  cp_test::eq($v_nom.' -> dérogation posée, fin calculée d\'après le programme, un avertissement',
    array(true, array('pilotage:confort:manuel', 'trigger:auto:'.$fin.':derogation'), 1),
    array($v_ok, $e->appels, count(preg_grep('/^\[warning\]/', centralepilote::$logs))));
}
foreach (array('vide'=>'', 'zéro'=>'0', 'null'=>null) as $v_nom => $v_val) {
  $e = eq();
  $e->cpPilotageTempChangeTo('confort', $v_val);
  cp_test::eq($v_nom.' -> fin calculée, sans avertissement', array($cle_fin, 0),
    array(implode(',', cles($e)), count(preg_grep('/^\[warning\]/', centralepilote::$logs))));
}
$e = eq();
$e->cpPilotageTempChangeTo('confort', (string)(time() + 5000));
cp_test::eq('timestamp en texte -> accepté', 1, count(cles($e)));

cp_test::suite('cpPilotageTempChangeTo : échéance et mode de retour choisis');

// ----- Échéance imposée : elle remplace le calcul d'après le programme
$e = eq();
$v_dans_2h = time() + 7200;
cp_test::ok('dérogation posée avec une échéance choisie', $e->cpPilotageTempChangeTo('confort', $v_dans_2h));
cp_test::eq('le trigger porte l\'échéance demandée, pas celle du programme',
  array('pilotage:confort:manuel', 'trigger:auto:'.$v_dans_2h.':derogation'), $e->appels);

// ----- Mode de retour choisi : le trigger le porte, il n'est plus force a 'auto'
$e = eq();
cp_test::ok('dérogation posée avec un mode de retour', $e->cpPilotageTempChangeTo('confort', $v_dans_2h, 'horsgel'));
cp_test::eq('le trigger porte le mode de retour demandé',
  array('pilotage:confort:manuel', 'trigger:horsgel:'.$v_dans_2h.':derogation'), $e->appels);

// ----- Refus : echeance passee. Rien ne doit avoir ete applique ni detruit.
$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'horsgel')));
cp_test::ok('échéance déjà passée : refusée', !$e->cpPilotageTempChangeTo('confort', time() - 60));
cp_test::eq('échéance passée : aucun pilotage, aucun trigger touché',
  array(array(), array('2026-12-01-20-00')), array($e->appels, cles($e)));

// ----- Refus : mode de retour inconnu, meme controle
$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'horsgel')));
cp_test::ok('mode de retour inconnu : refusé', !$e->cpPilotageTempChangeTo('confort', $v_dans_2h, 'inexistant'));
cp_test::eq('mode de retour inconnu : aucun pilotage, aucun trigger touché',
  array(array(), array('2026-12-01-20-00')), array($e->appels, cles($e)));

// ----- Sans echeance ni mode de retour : comportement d'origine
$e = eq();
cp_test::ok('sans paramètre : dérogation posée', $e->cpPilotageTempChangeTo('eco'));
cp_test::eq('sans paramètre : échéance du programme et retour en auto',
  array('pilotage:eco:manuel', 'trigger:auto:'.$fin.':derogation'), $e->appels);

cp_test::suite('cpPilotageDerogationEnd : mode de retour');
$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'horsgel', true)));
$v_mode = 'inchange';
$e->cpPilotageDerogationEnd($v_mode);
cp_test::eq('le mode de retour du trigger est rendu', 'horsgel', $v_mode);

$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'horsgel')));
$v_mode = 'inchange';
cp_test::eq('sans dérogation : échéance nulle', 0, $e->cpPilotageDerogationEnd($v_mode));
cp_test::eq('sans dérogation : mode de retour vide', '', $v_mode);

$e = eq(array('2026-12-01-20-00' => trig('2026-12-01-20-00', 'auto', true)));
cp_test::eq('appel sans paramètre de sortie : toujours l\'échéance',
  mktime(20, 0, 0, 12, 1, 2026), $e->cpPilotageDerogationEnd());

exit(cp_test::bilan());
