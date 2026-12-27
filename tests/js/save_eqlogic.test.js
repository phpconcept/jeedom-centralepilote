// Test de la logique de saveEqLogic() avec un faux DOM : les champs sont decrits
// par leur cle et les panneaux qui les contiennent.
const fs = require('fs');
const src = fs.readFileSync(__dirname + '/../../desktop/js/centralepilote.js', 'utf8');
const i = src.indexOf('var g_cp_nature_panels');
const code = src.slice(i);   // table + fonction saveEqLogic

let g_fields = [];
function wrap(f) {
  return { attr: () => f.key, closest: (sel) => ({ length: f.panels.includes(sel.slice(1)) ? 1 : 0 }) };
}
let alerts = [];
global.$ = function (arg) {
  if (typeof arg === 'object') return wrap(arg);
  if (arg === '#div_alert') return { showAlert: (o) => alerts.push(o.message) };
  return { each: (cb) => g_fields.forEach(f => cb.call(f)) };
};
eval(code);

// --- structure reelle de la page (cf. ARCHITECTURE.md §15.1)
const PAGE = [
  { key: 'type',  panels: [] },
  { key: 'notes', panels: [] },
  { key: 'zone',      panels: ['cp_panel_radiateur'] },
  { key: 'puissance', panels: ['cp_panel_radiateur'] },
  { key: 'nature_fil_pilote', panels: ['cp_panel_radiateur'] },
  { key: 'support_eco',  panels: ['cp_panel_radiateur_zone'] },
  { key: 'temperature',  panels: ['cp_panel_radiateur_zone'] },
  { key: 'zone_temperature_eco', panels: ['cp_panel_zone'] },
  { key: 'temperature_externe',  panels: ['cp_panel_centrale'] },
];
let ok = 0, ko = 0;
function check(label, got, exp) {
  const a = JSON.stringify(got.sort()), b = JSON.stringify(exp.sort());
  if (a === b) { ok++; console.log('   ok   ' + label); }
  else { ko++; console.log('  ECHEC ' + label + '\n        attendu : ' + b + '\n        obtenu  : ' + a); }
}
function run(type, fields) {
  g_fields = fields;
  const conf = {}; fields.forEach(f => conf[f.key] = 'x'); conf.type = type;
  return Object.keys(saveEqLogic({ configuration: conf }).configuration);
}
console.log('== saveEqLogic : filtrage par panneau');
check('radiateur garde ses champs et ceux partages',
  run('radiateur', PAGE),
  ['type','notes','zone','puissance','nature_fil_pilote','support_eco','temperature']);
check('zone garde les champs partages, pas ceux du radiateur',
  run('zone', PAGE),
  ['type','notes','support_eco','temperature','zone_temperature_eco']);
check('centrale garde ses champs et les champs communs (dont notes)',
  run('centrale', PAGE),
  ['type','notes','temperature_externe']);
// --- robustesse : une cle presente a la fois hors panneau et dans un panneau etranger
check('une cle commune n est pas retiree a cause d un homonyme etranger',
  run('centrale', PAGE.concat([{ key: 'notes', panels: ['cp_panel_radiateur'] }])),
  ['type','notes','temperature_externe']);
// --- type inconnu : on ne touche a rien
g_fields = PAGE; alerts = [];
const brut = saveEqLogic({ configuration: { type: 'inconnu', zone: 'x', notes: 'y' } });
check('type inconnu : configuration inchangee', Object.keys(brut.configuration), ['type','zone','notes']);
check('type inconnu : alerte affichee', [alerts.length > 0], [true]);
console.log('\n---- ' + ok + ' test(s) reussi(s), ' + ko + ' echec(s)');
process.exit(ko === 0 ? 0 : 1);
