<?php
/**
 * Interface du lot 19 (JavaScript sous node, avec un faux DOM) : assistant de
 * sélection, modes sans commande valide, programme par défaut.
 * node n'est pas garanti sur toutes les box : son absence n'est pas un échec.
 */
require_once __DIR__.'/harness.php';

cp_test::suite('Interface : assistant, programme par défaut, modes sans commande (JS sous node)');

$v_out = array(); $v_rc = 0;
exec('command -v node 2>/dev/null', $v_out, $v_rc);
if ($v_rc !== 0) {
  echo "   (node absent : suite non exécutée)\n";
  cp_test::ok('node absent, suite ignorée', true);
  exit(cp_test::bilan());
}

$v_out = array();
exec('node '.escapeshellarg(__DIR__.'/js/interface.test.js').' 2>&1', $v_out, $v_rc);
foreach ($v_out as $v_l) {
  if (trim($v_l) !== '' && strpos($v_l, '----') === false && strpos($v_l, '==') !== 0) {
    echo '   '.trim($v_l)."\n";
  }
}
cp_test::ok('le comportement JS est conforme', $v_rc === 0);
exit(cp_test::bilan());
