<?php
/**
 * Masquage de l'icone d'attente (cp_panel_waiting) et remise a zero du compteur
 * d'attente, executes sous node avec un faux DOM. Cf. §16.
 * node n'est pas garanti sur toutes les box : son absence n'est pas un échec.
 */
require_once __DIR__.'/harness.php';

cp_test::suite('cp_equipement_display_init : masquage de l\'attente (JS sous node)');

$v_out = array(); $v_rc = 0;
exec('command -v node 2>/dev/null', $v_out, $v_rc);
if ($v_rc !== 0) {
  echo "   (node absent : suite non exécutée)\n";
  cp_test::ok('node absent, suite ignorée', true);
  exit(cp_test::bilan());
}

$v_out = array();
exec('node '.escapeshellarg(__DIR__.'/js/display_init.test.js').' 2>&1', $v_out, $v_rc);
foreach ($v_out as $v_l) {
  if (trim($v_l) !== '' && strpos($v_l, '----') === false && strpos($v_l, '==') !== 0) {
    echo '   '.trim($v_l)."\n";
  }
}
cp_test::ok('l\'attente est masquée dans tous les cas de sortie', $v_rc === 0);
exit(cp_test::bilan());
