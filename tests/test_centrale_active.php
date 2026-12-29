<?php
/** La centrale reste toujours active — lot 18. */
require_once __DIR__.'/harness.php';
class centralepilotelog { public static function log($l, $m) {} }
cp_build_class('
  public static $logs = array();
  public static $en_base = null;
  public static $centrale = null;
  public $id = "596";
  public $enable = 1;
  public $sauvegardes = 0;
  public $_pre_save_cache = null;
  public static function log($l, $m) { self::$logs[] = $l; }
  public static function byId($id) { return self::$en_base; }
  public static function cpCentraleGet() { return self::$centrale; }
  public function getId() { return $this->id; }
  public function getName() { return "Centrale"; }
  public function getIsEnable() { return $this->enable; }
  public function setIsEnable($v) { $this->enable = $v; }
  public function setConfiguration($k, $v) {}
  public function getCmd() { return array_fill(0, 11, 1); }
  public function save() { $this->sauvegardes++; }
', array('preSaveCentrale', 'cpCentraleCheckCmd'));

function centrale($p_enable) {
  centralepilote::$logs = array();
  centralepilote::$en_base = new centralepilote();
  $c = new centralepilote();
  $c->enable = $p_enable;
  return $c;
}

cp_test::suite('preSaveCentrale');
$c = centrale(0); $c->preSaveCentrale();
cp_test::eq('désactivation -> reste active, avec un avertissement', array(1, array('warning')), array($c->enable, centralepilote::$logs));
$c = centrale(1); $c->preSaveCentrale();
cp_test::eq('déjà active -> rien de signalé', array(1, array()), array($c->enable, centralepilote::$logs));
$c = centrale(0); $c->id = ''; $c->preSaveCentrale();
cp_test::eq('création désactivée -> active', 1, $c->enable);

cp_test::suite('cpCentraleCheckCmd (mise à jour du plugin)');
centralepilote::$centrale = centrale(0); centralepilote::cpCentraleCheckCmd();
cp_test::eq('centrale désactivée en base -> sauvegardée, donc réactivée', 1, centralepilote::$centrale->sauvegardes);
centralepilote::$centrale = centrale(1); centralepilote::cpCentraleCheckCmd();
cp_test::eq('centrale active et complète -> pas de sauvegarde', 0, centralepilote::$centrale->sauvegardes);

exit(cp_test::bilan());
