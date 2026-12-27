// Lot 19 : assistant de selection, programme par defaut, modes sans commande.
// Les vraies fonctions du source sont executees avec un faux DOM.
const fs = require('fs');
const lire = (f) => fs.readFileSync(__dirname + '/../../desktop/js/' + f, 'utf8');
function bloc(src, repere) {
  const a = src.indexOf(repere);
  if (a < 0) { console.log('  ECHEC introuvable : ' + repere); process.exit(1); }
  let d = 0;
  for (let k = src.indexOf('{', a); k < src.length; k++) {
    if (src[k] === '{') d++;
    else if (src[k] === '}' && --d === 0) return src.slice(a, k + 1);
  }
}
let ok = 0, ko = 0;
function check(label, got, exp) {
  const a = JSON.stringify(exp), b = JSON.stringify(got);
  if (a === b) { ok++; console.log('   ok   ' + label); }
  else { ko++; console.log('  ECHEC ' + label + ' : attendu ' + a + ', obtenu ' + b); }
}

// ----- Assistant de selection d'une commande info
let clic = null, champs = {}, appels = [];
const page = lire('centralepilote.js');
global.jeedom = { cmd: { getSelectModal: (o, cb) => cb({ human: '#[S][T][Temp]#' }) } };
global.$ = function (sel) {
  if (typeof sel === 'object') return { data: () => sel.input };
  if (sel === '.cp_modal_select_cmd_info') return { off: () => ({ on: (e, cb) => { clic = cb; } }) };
  const cle = (sel.match(/data-l2key=([a-z_0-9]+)/) || [])[1];
  return {
    value: function (v) { if (v === undefined) return champs[cle] || ''; champs[cle] = v; },
    atCaret: (a, v) => { champs[cle] = (champs[cle] || '') + v; }
  };
};
eval(bloc(page, '$(".cp_modal_select_cmd_info")') + ');');
function choisir(cle, avant) { champs = {}; champs[cle] = avant; clic.call({ input: cle }); return champs[cle]; }
['temperature', 'temperature_externe', 'radiateur_temperature_eco', 'zone_temperature_confort'].forEach((c) =>
  check(c + ' : remplace l ancienne valeur', choisir(c, '19'), '#[S][T][Temp]#'));
check('statut_eco : s insere dans l expression', choisir('statut_eco', '1 == '), '1 == #[S][T][Temp]#');

// ----- Modes supportes sans commande valide
eval(bloc(page, 'function cp_modes_sans_commande') + ';global.sans = cp_modes_sans_commande;');
function modes(cmds) {
  champs = {};
  for (const m in cmds) { champs['support_' + m] = 1; champs['command_' + m] = cmds[m]; }
  return sans();
}
check('commandes valides, simples et doubles', modes({ confort: '#[a][b][Off]#', eco: '#[a][b][On]# && #[a][c][On]#' }), []);
check('commande vide', modes({ confort: '', off: '#[a][b][On]#' }), ['{{Confort}}']);
check('commande incomplete (second commutateur introuvable)', modes({ off: '#[a][b][On]# && ' }), ['{{Off}}']);
champs = { support_eco: 0, command_eco: '' };
check('mode non supporte : ignore', sans(), []);

// ----- Sauvegarde du programme par defaut
let save = null, id = '';
global.$ = function (sel) {
  if (sel === '.cp_mode_save') return { off: () => ({ on: (e, cb) => { save = cb; } }) };
  if (sel === '#div_alert') return { showAlert: (o) => appels.push('alerte:' + o.level) };
  return { val: () => id, html: () => {} };
};
global.cp_prog_update_agenda = () => '{}';
global.cp_prog_save = (i) => appels.push('save:' + i);
eval(bloc(lire('modal_programmation.js'), '$(".cp_mode_save")') + ');');
function sauver(i) { id = i; appels = []; save(); return appels; }
check('programme 0 : avertissement, rien d envoye', sauver('0'), ['alerte:warning']);
check('programme 10 : enregistre', sauver('10'), ['save:10']);
check('nouveau programme (id vide) : enregistre', sauver(''), ['save:']);

console.log('\n---- ' + ok + ' test(s) reussi(s), ' + ko + ' echec(s)');
process.exit(ko === 0 ? 0 : 1);
