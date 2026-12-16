// Test du masquage de cp_panel_waiting et de la remise a zero du compteur
// d'attente : la vraie fonction cp_equipement_display_init() est executee sous
// node avec un faux DOM. Cf. ARCHITECTURE.md §16.
const fs  = require('fs');
const src = fs.readFileSync(__dirname + '/../../desktop/js/centralepilote.js', 'utf8');

// ----- Extraction : du premier des deux reperes (declaration du compteur ou
//       declencheur change()) jusqu'a la fin de cp_equipement_display_init(),
//       pour rester valable quel que soit l'ordre des deux dans le source.
const reperes = ['var g_cp_count_selector', '$("#cp_type").change(']
                  .map((s) => src.indexOf(s)).filter((i) => i >= 0);
const a = reperes.length === 2 ? Math.min.apply(null, reperes) : -1;
const f = src.indexOf('function cp_equipement_display_init');
let depth = 0, end = -1;
for (let k = src.indexOf('{', f); k >= 0 && k < src.length; k++) {
  if (src[k] === '{') { depth++; }
  else if (src[k] === '}') { depth--; if (depth === 0) { end = k + 1; break; } }
}
if (a < 0 || f < 0 || end < 0) {
  console.log('  ECHEC extraction du code source (declencheur ou fonction introuvable)');
  process.exit(1);
}
const code = src.slice(a, end);

// ----- Faux DOM
let g_type     = '';     // valeur rendue par le champ 'type'
let g_hidden   = false;  // cp_panel_waiting masque ?
let g_alerts   = [];     // alertes affichees
let g_calls    = [];     // cp_*_display_init appelees
let g_throw    = false;  // faire echouer l'initialisation
let g_timeouts = 0;      // rappels programmes
let g_change   = null;   // callback du change() sur #cp_type

global.setTimeout = function () { g_timeouts++; };
global.$ = function (sel) {
  if (sel === '#cp_type')          { return { change: (cb) => { g_change = cb; }, value: () => 'radiateur' }; }
  if (sel === '.cp_panel_waiting') { return { hide: () => { g_hidden = true; } }; }
  if (sel === '#div_alert')        { return { showAlert: (o) => g_alerts.push(o) }; }
  if (sel.indexOf('data-l2key=type') >= 0) { return { value: () => g_type }; }
  return { off: () => ({ on: () => {} }), hide: () => {}, show: () => {}, value: () => '' };
};
['centrale', 'radiateur', 'zone'].forEach(function (n) {
  global['cp_' + n + '_display_init'] = function () {
    g_calls.push(n);
    if (g_throw) { throw new Error('erreur simulee dans cp_' + n + '_display_init'); }
  };
});

// ----- Le suffixe expose la fonction et le compteur, declares par var dans l'eval
eval(code + ';global.__init = cp_equipement_display_init;'
          + 'global.__count = { get: function () { return g_cp_count_selector; },'
          + '                   set: function (v) { g_cp_count_selector = v; } };');

let ok = 0, ko = 0;
function check(label, cond) {
  if (cond) { ok++; console.log('   ok   ' + label); }
  else      { ko++; console.log('  ECHEC ' + label); }
}
function reset(type) {
  g_type = type; g_hidden = false; g_alerts = []; g_calls = []; g_timeouts = 0;
  __count.set(0);
}

console.log('== cp_equipement_display_init : masquage de l attente');

// ----- Les trois natures : init appelee, attente masquee
['centrale', 'radiateur', 'zone'].forEach(function (n) {
  reset(n); __init();
  check('nature ' + n + ' : init appelee et attente masquee', g_calls.join() === n && g_hidden);
});

// ----- Type inconnu : rien n'est initialise mais l'attente disparait
reset('inconnu'); __init();
check('type inconnu : attente masquee', g_hidden);
check('type inconnu : alerte affichee et aucune init appelee',
      g_alerts.length === 1 && g_calls.length === 0);

// ----- Equipement pas encore charge : l'attente doit rester affichee
reset(''); __init();
check('type non charge : attente conservee, rappel programme, compteur incremente',
      !g_hidden && g_timeouts === 1 && __count.get() === 1);

// ----- Abandon au bout du compteur
reset(''); __count.set(100); __init();
check('abandon sur compteur : attente masquee', g_hidden);
check('abandon sur compteur : message d erreur affiche',
      g_alerts.length === 1 && g_alerts[0].level === 'danger');
check('abandon sur compteur : plus aucun rappel programme', g_timeouts === 0);

// ----- Le cas qui motive le finally : une erreur pendant l'initialisation
reset('radiateur'); g_throw = true;
let v_leve = false;
try { __init(); } catch (e) { v_leve = true; }
g_throw = false;
check('erreur pendant l init : l exception remonte (donc diagnosticable)', v_leve);
check('erreur pendant l init : attente masquee quand meme', g_hidden);

// ----- Remise a zero du compteur a chaque ouverture d'equipement
check('declencheur change() enregistre', typeof g_change === 'function');
__count.set(42); g_timeouts = 0; g_change();
check('ouverture d un equipement : compteur remis a zero', __count.get() === 0);
check('ouverture d un equipement : initialisation programmee', g_timeouts === 1);

console.log('\n---- ' + ok + ' test(s) reussi(s), ' + ko + ' echec(s)');
process.exit(ko === 0 ? 0 : 1);
