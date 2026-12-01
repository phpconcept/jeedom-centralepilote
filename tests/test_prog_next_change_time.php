<?php
/** Heure du prochain changement de programme et fin de dérogation (lot 7b). */
require_once __DIR__.'/harness.php';
date_default_timezone_set('Europe/Paris');
cp_build_class('
  const CP_DEROGATION_DUREE_MIN = 3600;
  const CP_DEROGATION_DUREE_MAX = 86400;
  public static $logs = array();
  public static $prog = null;
  public static function log($l, $m) { self::$logs[] = "[$l] $m"; }
  public static function cpProgLoad($p_id) { return self::$prog; }
', array('cpProgNextModeFromClockTick', 'cpProgNextChangeTime', 'cpProgDerogationEndTime'));

$jours = array('lundi','mardi','mercredi','jeudi','vendredi','samedi','dimanche');

function prog($p_mode, array $p_set = array()) {
  global $jours;
  $v = array('id'=>99, 'mode_horaire'=>$p_mode, 'agenda'=>array());
  foreach ($jours as $j) {
    for ($h = 0; $h < 24; $h++) {
      if ($p_mode == 'demiheure') { $v['agenda'][$j][$h.'_00'] = 'eco'; $v['agenda'][$j][$h.'_30'] = 'eco'; }
      else { $v['agenda'][$j][(string)$h] = 'eco'; }
    }
  }
  foreach ($p_set as $k => $m) { list($j, $c) = explode('|', $k); $v['agenda'][$j][$c] = $m; }
  return $v;
}
function t($p_str) { return strtotime($p_str); }
function d($p_ts) { return ($p_ts === false ? false : date('Y-m-d H:i', $p_ts)); }
function next_change($p_prog, $p_now) {
  centralepilote::$prog = $p_prog;
  return d(centralepilote::cpProgNextChangeTime(99, t($p_now)));
}
function fin($p_prog, $p_now) {
  centralepilote::$prog = $p_prog;
  return d(centralepilote::cpProgDerogationEndTime(99, t($p_now)));
}

// Le vendredi 4 décembre 2026 sert de référence.
$alt = prog('horaire');
foreach ($jours as $j) for ($h = 0; $h < 24; $h += 2) $alt['agenda'][$j][(string)$h] = 'confort';

cp_test::suite('cpProgNextChangeTime');
cp_test::eq('horaire alterné, vendredi 15h07 -> 16h00', '2026-12-04 16:00', next_change($alt, '2026-12-04 15:07'));
cp_test::eq('pile au début d\'un créneau, 14h00 -> 15h00', '2026-12-04 15:00', next_change($alt, '2026-12-04 14:00'));
cp_test::eq('créneaux identiques ignorés : changement samedi 10h',
  '2026-12-05 10:00', next_change(prog('horaire', array('samedi|10'=>'confort')), '2026-12-04 15:07'));
cp_test::eq('passage de minuit', '2026-12-05 00:00',
  next_change(prog('horaire', array('samedi|0'=>'confort')), '2026-12-04 23:20'));
cp_test::eq('passage dimanche -> lundi', '2026-12-07 01:00',
  next_change(prog('horaire', array('lundi|1'=>'confort')), '2026-12-06 23:07'));
cp_test::eq('demi-heure, créneau suivant', '2026-12-04 15:30',
  next_change(prog('demiheure', array('vendredi|15_30'=>'confort')), '2026-12-04 15:07'));
cp_test::eq('demi-heure, depuis la seconde moitié d\'heure', '2026-12-04 16:00',
  next_change(prog('demiheure', array('vendredi|16_00'=>'confort')), '2026-12-04 15:40'));
cp_test::eq('passage à l\'heure d\'été (28/03/2027, 2h -> 3h)', '2027-03-28 03:00',
  next_change(prog('horaire', array('dimanche|3'=>'confort')), '2027-03-28 01:30'));
cp_test::eq('programme uniforme -> false', false, next_change(prog('horaire'), '2026-12-04 15:07'));
cp_test::eq('programme inconnu -> false', false, next_change(null, '2026-12-04 15:07'));

cp_test::suite('cpProgDerogationEndTime');
cp_test::eq('transition dans moins d\'1h -> au moins 1h', '2026-12-04 22:58',
  fin(prog('horaire', array('vendredi|22'=>'confort')), '2026-12-04 21:58'));
cp_test::eq('transition entre 1h et 24h -> la transition', '2026-12-05 10:00',
  fin(prog('horaire', array('samedi|10'=>'confort')), '2026-12-04 15:07'));
cp_test::eq('transition au-delà de 24h -> plafonnée à 24h', '2026-12-05 15:07',
  fin(prog('horaire', array('lundi|6'=>'confort')), '2026-12-04 15:07'));
cp_test::eq('aucune transition -> 24h', '2026-12-05 15:07', fin(prog('horaire'), '2026-12-04 15:07'));
cp_test::eq('programme inconnu -> 24h', '2026-12-05 15:07', fin(null, '2026-12-04 15:07'));

cp_test::suite('cpProgNextModeFromClockTick, compatibilité');
centralepilote::$prog = $alt;
$m = ''; $j = ''; $h = '';
$r = centralepilote::cpProgNextModeFromClockTick(99, $m, $j, $h, 'vendredi', '15', '07');
cp_test::eq('appel sans le nouveau paramètre', array(true, 'confort', '', '16h'), array($r, $m, $j, $h));

exit(cp_test::bilan());
