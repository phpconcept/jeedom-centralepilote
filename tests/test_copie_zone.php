<?php
/** Duplication d'une zone : eqLogic::copy() sauvegarde un clone sans id — lot 27. */
require_once __DIR__.'/harness.php';
class centralepilotelog { public static function log($l, $m) {} }

cp_build_class('
  public $_pre_save_cache = "x";
  public $id = "";
  public $enable = 1;
  public $conf = array();
  public static $logs = array();
  public static $base = null;
  public static function log($l, $m) { self::$logs[] = "[$l] $m"; }
  public static function byId($p_id) { return self::$base; }
  public function getId() { return $this->id; }
  public function getName() { return "Z"; }
  public function getIsEnable() { return $this->enable; }
  public function setIsEnable($v) { $this->enable = $v; }
  public function getConfiguration($k = "", $d = "") { return (isset($this->conf[$k]) && ($this->conf[$k] !== "")) ? $this->conf[$k] : $d; }
  public function setConfiguration($k, $v) { $this->conf[$k] = $v; }
', array('preSaveZone'));

$v_zone = array('type'=>'zone', 'nature_fil_pilote'=>'virtuel', 'support_confort'=>'1', 'support_confort_1'=>'1', 'support_eco'=>'0',
  'pilotage'=>'auto', 'programme_id'=>'10', 'zone_temperature_confort'=>'20', 'temperature'=>'#12#', 'bypass_type'=>'delestage',
  'bypass_mode'=>'eco', 'trigger_list'=>array('x'=>array('mode'=>'eco')));

cp_test::suite('Zone dupliquée');
$e = new centralepilote(); $e->conf = $v_zone; $e->preSaveZone();
cp_test::eq('réglages conservés ; température, délestage et déclencheurs vidés',
  array_merge($v_zone, array('temperature'=>'', 'bypass_type'=>'no', 'bypass_mode'=>'no', 'trigger_list'=>array())), $e->conf);
cp_test::eq('copie désactivée, traitée comme nouvelle par postSaveZone()', array(0, null), array($e->enable, $e->_pre_save_cache));
cp_test::eq('un avertissement', 1, count(preg_grep('/^\\[warning\\]/', centralepilote::$logs)));

cp_test::suite('Zone neuve');
$e = new centralepilote(); $e->conf = array('type'=>'zone'); centralepilote::$logs = array(); $e->preSaveZone();
cp_test::eq('valeurs par défaut', array('eco', '0', '1', '0', 'virtuel', 'no'), array($e->conf['pilotage'], $e->conf['programme_id'],
  $e->conf['support_confort'], $e->conf['support_confort_1'], $e->conf['nature_fil_pilote'], $e->conf['bypass_type']));
cp_test::eq('activation inchangée, sans avertissement', array(1, 0), array($e->enable, count(centralepilote::$logs)));

cp_test::suite('Zone existante');
$e = new centralepilote(); $e->id = '5'; $e->conf = $v_zone; centralepilote::$base = $e; $e->preSaveZone();
cp_test::eq('rien de changé', array($v_zone, 1), array($e->conf, $e->enable));

exit(cp_test::bilan());
