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

// ----- Panneau horloge : 'Auto' retire pour une derogation, remis pour un changement programme
const nul = new Proxy(function () {}, { get: (o, k) => (k === 'length') ? 0 : () => nul });
['dashboard', 'mobile'].forEach((v) => {
  const tpl = fs.readFileSync(__dirname + '/../../core/template/' + v + '/centralepilote-radiateur.template.html', 'utf8');
  let liste = ['-', 'confort', 'eco', 'auto'], retour = '';
  global.g_cp_opt_auto_U = null;
  global.$ = function (sel) {
    if (sel.endsWith('.cp_trigger_mode')) return {
      css() {}, value() {}, append(o) { liste.push(o); }, html: () => liste.join(),
      find: () => ({ length: liste.includes('auto') ? 1 : 0, is: () => false, detach() { liste = liste.filter((m) => m != 'auto'); return 'auto'; } })
    };
    if (sel.endsWith('.cp_trigger_mode option')) return { not: () => ({ clone: () => liste.join() }) };
    if (sel.endsWith('.cp_trigger_mode_retour')) return { length: retour ? 1 : 0, toggle() {}, value() {}, children: () => retour ? [1] : [], append(o) { retour = o; } };
    if (sel.endsWith('.cp_trigger_mode_retour_div')) return { toggle() {}, html(o) { retour = o; } };
    return nul;
  };
  (0, eval)(bloc(tpl, 'function cp_trigger_set_type_').replace(/#uid#/g, 'U').replace(/#cmd_auto_logicalid#/g, 'auto').replace(/#derogation_defaut_[hm]#/g, ''));
  cp_trigger_set_type_U(true);
  check(v + " : 'Auto' absent des modes d une derogation, present au retour", [liste.join(), retour.includes('auto')], ['-,confort,eco', true]);
  cp_trigger_set_type_U(false);
  check(v + " : 'Auto' de nouveau propose pour un changement programme", liste.join(), '-,confort,eco,auto');
  cp_trigger_set_type_U(true); cp_trigger_set_type_U(true); cp_trigger_set_type_U(false); cp_trigger_set_type_U(false);
  check(v + " : 'Auto' present une seule fois apres plusieurs bascules", liste.filter((m) => m == 'auto').length, 1);
});

// ----- Choix de l'equipement natif
let champ = '', options = [];
global.$ = function (sel) {
  return {
    hide() {}, show() {},
    html(h) { options = [...h.matchAll(/value="([^"]*)"( selected)?/g)].map((m) => [m[1], !!m[2]]); },
    val(x) {
      if (sel == '#cp_fp_device_selected') { if (x === undefined) return champ; champ = x; return; }
      const s = options.find((o) => o[1]) || options[0]; return s && s[0];
    }
  };
};
$.ajax = (o) => o.success({ state: 'ok', result: JSON.stringify([{ human_name: '[S][FP A]' }, { human_name: '[C][FP B]' }]) });
['cp_fp_device_list_open', 'cp_fp_device_cancel_select', 'cp_fp_device_select'].forEach((f) => (0, eval)(bloc(page, 'function ' + f)));
[['present dans la liste', '#[C][FP B]#'], ['champ vide', ''], ['absent de la liste', '#[B][Ancien]#']].forEach(([l, v]) => {
  champ = v; cp_fp_device_list_open(v); cp_fp_device_cancel_select();
  check('equipement ' + l + ' : Annuler garde la valeur', champ, v);
  cp_fp_device_list_open(v); cp_fp_device_select($('#cp_fp_device_list').val());
  check('equipement ' + l + ' : Valider sans choisir garde la valeur', champ, v);
});
champ = ''; cp_fp_device_list_open(''); cp_fp_device_select('#[S][FP A]#');
check('equipement choisi : enregistre dans le champ', champ, '#[S][FP A]#');

console.log('\n---- ' + ok + ' test(s) reussi(s), ' + ko + ' echec(s)');
process.exit(ko === 0 ? 0 : 1);
