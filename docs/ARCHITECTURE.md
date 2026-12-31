# Architecture du plugin Centrale Fil-Pilote (`centralepilote`)

> Document de référence pour les développeurs. Rédigé à partir de la branche `dev`,
> version 1.8.9 (commit `723afe9`), septembre 2026.
> La documentation utilisateur reste le [README](../README.md).
> Les points d'attention (§11) ont été vérifiés sur le banc de test de jeedom-dev (§12).
> Les lots de corrections 1 à 6 (§13) sont appliqués sur jeedom-dev.
> Le lot 7 (dérogation temporaire, §5.4 et §13.14) ouvre la version 2.0.0-dev, en décembre 2026 ;
> le lot 16 (§13.24) la passe en 2.0.0.

## 1. Objet

Le plugin est une centrale de programmation pour radiateurs à fil pilote. Il ne pilote aucun
matériel directement : il orchestre des commandes déjà exposées par d'autres plugins Jeedom
(z2m, Zigbee, Z-Wave, virtuel, ...). Tout le code métier tient dans une seule classe PHP ;
il n'y a ni démon ni dépendance.

## 2. Arborescence

| Chemin | Rôle |
|---|---|
| `core/class/centralepilote.class.php` | Toute la logique : classes `centralepilote` (eqLogic) et `centralepiloteCmd` (cmd). |
| `core/class/centralepilotelog.class.php` | Simple wrapper de `log::add('centralepilote', ...)`. |
| `core/php/centralepilote.inc.php` | Point d'inclusion unique (core Jeedom + constantes + classes). |
| `core/php/centralepilote_const.inc.php` | `CP_VERSION`, à maintenir en phase avec `plugin_info/info.json`. |
| `core/ajax/centralepilote.ajax.php` | Actions ajax de la modale de programmation (`cpProgSave`, `cpProgLoad`, `cpProgList`, `cpProgDelete`, `cpProgClean`) et de la configuration (`cpFpSupportedList`, `cpModeGetList`). |
| `core/config/devices/*.inc.php` | Catalogue des équipements « fil pilote natif » (JSON dans des heredoc PHP). `fil_pilote_device_list.inc.php` agrège `device_list_z2m` et `device_list_virtual`. |
| `core/template/{dashboard,mobile}/` | Widgets custom : `centralepilote-radiateur` (radiateur **et** zone) et `centralepilote-centrale`. |
| `core/i18n/` | Traductions `fr_FR` / `en_US`. |
| `desktop/php/centralepilote.php` | Page de configuration ; inclut les panneaux `centralepilote_{centrale,radiateur,zone}.inc.php`, affichés selon le type. |
| `desktop/js/centralepilote.js` | Création des équipements typés, bascule des panneaux, sélection de commandes, choix de la nature. |
| `desktop/modal/modal.programmation.php` + `desktop/js/modal_programmation.js` | Éditeur visuel des programmes hebdomadaires. |
| `desktop/modal/modal.device_list.php` | Liste des équipements fil pilote natifs reconnus. |
| `plugin_info/install.php` | Install, migrations de versions, suppression. |
| `plugin_info/configuration.php` | Options globales (voir §9). |
| `tests/` | Tests automatisés hors Jeedom (voir §14). |

## 3. Modèle de données

### 3.1 Trois types d'équipements dans une seule classe

Chaque eqLogic `centralepilote` porte `configuration.type`. Presque toutes les méthodes
commencent par un garde du type `cpIsType(...)`.

| Type | Cardinalité | Rôle |
|---|---|---|
| `centrale` | exactement 1, créée par `cpCentraleCreateDefault()` à l'install et à chaque update | Stocke les programmes et les températures de référence ; porte les commandes de délestage global. |
| `radiateur` | n | Traduit un mode fil pilote en commandes sur les équipements physiques. |
| `zone` | n | Groupe de radiateurs pilotés ensemble. L'appartenance est portée par le radiateur (`configuration.zone = <id zone>`). |

### 3.2 Configuration des radiateurs et zones (`eqLogic.configuration`)

| Clé | Valeurs | Remarque |
|---|---|---|
| `pilotage` | `confort`, `confort_1`, `confort_2`, `eco`, `horsgel`, `off`, `auto` | Pilotage « admin » souhaité, conservé pendant les bypass et le pilotage par zone. |
| `programme_id` | id de programme | Utilisé quand `pilotage = auto`. |
| `support_<mode>` | `0` / `1` | Modes supportés par l'équipement. |
| `fallback_<mode>` | code de mode ou vide | Mode de repli si le mode demandé n'est pas supporté. Utilisé seulement s'il est lui-même supporté ; sinon, `cpModeAlternative()` choisit le mode supporté le plus proche (§13, C1). L'interface le laisse **vide** tant que l'utilisateur ne le choisit pas explicitement. |
| `bypass_type` / `bypass_mode` | `no`/`no`, `delestage`/(`delestage`\|`eco`\|`horsgel`), `open_window`/`off` | Surcharge temporaire du pilotage. |
| `delestage_sortie_time` | `Y-m-d-H-i` ou vide | Échéance de la temporisation de sortie de délestage (§5.3). Clé interne, non saisie. |
| `trigger_list` | `{'Y-m-d-H-i': {type:'trigger_time', mode, time, derogation?}}` | Changements de pilotage horodatés, triés par clé. `derogation` vaut 1 sur le trigger de fin d'une dérogation temporaire (§5.4). (L'en-tête de la classe mentionne `trigger_mode`, le code utilise `trigger_time`.) |
| `temperature` | `#id#` d'une commande info | Température mesurée (optionnel). |
| `radiateur_temperature_<mode>` / `zone_temperature_<mode>` | valeur ou `#id#` | Consigne locale ; vide, c'est la valeur de la centrale qui s'applique. |
| **Radiateur uniquement** | | |
| `zone` | id de zone ou `''` | |
| `nature_fil_pilote` | `virtuel`, `1_commutateur_c_o`, `1_commutateur_c_h`, `2_commutateur`, `fp_device` | Voir §4. |
| `lien_commutateur`, `lien_commutateur_a/_b`, `fp_device_id` | `#eqLogicXX#` | Équipements physiques liés, selon la nature. |
| `command_<mode>` | `#id# && #id#` | Commandes action à exécuter pour passer dans le mode. |
| `statut_<mode>` | expression Jeedom | Vaut 1 si les équipements physiques sont dans ce mode (peut être vide). |
| `delestage_sortie_delai` | minutes (0, 5, 30, 60, ...) | Temporisation de sortie de délestage (§5.3). **Ignoré pour un radiateur dans une zone** : c'est la zone qui porte la temporisation, et le champ est masqué dans l'interface. |
| `puissance`, `notes` | libre | Informatif. |

La classe maintient aussi `_pre_save_cache` (propriété PHP, non persistée) : `preSave*`
y photographie l'état en base (nom, isEnable, zone, nature, modes supportés) pour que
`postSave*` détecte ce qui a changé (§6.5).

### 3.3 Configuration de la centrale

| Clé | Contenu |
|---|---|
| `prog_list` | Tableau des programmes indexé par id (§7). |
| `temperature_<mode>` | Consignes de référence (19 / 18 / 17 / 15 / 3 par défaut). |

### 3.4 Commandes

**Radiateur et zone** (créées dans `postInsert`, plus `refresh` dans `postSave`) :

| logicalId | Type | Contenu |
|---|---|---|
| `confort`, `confort_1`, `confort_2`, `eco`, `horsgel`, `off`, `auto` | action/other | Changement de pilotage. |
| `etat` | info/string, historisée | **Libellé traduit** du mode effectif (`cpModeGetName()`, ex. « Hors-Gel »). Destiné à l'affichage et aux scénarios existants. |
| `mode_code` | info/string | **Code brut** du mode (`horsgel`). Source de référence lue par `cpModeGetFromCmd()`, stable quelle que soit la langue (§13, C19). |
| `pilotage` | info/string, historisée | `<mode>`, `auto`, `zone` ou `bypass`. |
| `programme`, `programme_id` | info/string | Programme courant. |
| `programme_select` | action/select | `listValue` régénérée par `cpCmdAllProgrammeSelectUpdate()`. |
| `trigger` | action/other | Options `trigger_type` = `trigger_time` (+ `mode`, `trigger_time` en timestamp Unix) ou `trigger_delete` (+ `id`). |
| `window_open`, `window_close`, `window_swap` | action/other | Bypass fenêtre ouverte. `window_close` ne lève que ce bypass, jamais un délestage (§13, C21). |
| `window_status` | info/string | `open` / `close`. |
| `delestage_exit` | action/other | Met fin à la temporisation de sortie de délestage. Visible uniquement pendant celle-ci. Sur une zone, libère aussi ses radiateurs. |
| `confort_temp`, `eco_temp` | action/other, masquées | Dérogation temporaire (§5.4) : le mode jusqu'au prochain changement de programme, puis retour en auto. Destinées aux scénarios et aux boutons physiques. |
| `refresh` | action/other | Appelle `cpRefresh()`. |

**Centrale** : actions `normal`, `delestage`, `eco`, `horsgel` ; info `etat`, qui stocke le **code**
(`normal`, `delestage`, `eco`, `horsgel`), contrairement aux radiateurs ; infos `temp_ref_<mode>`.

### 3.5 Modes

La liste des modes est codée en dur dans `cpModeGetList()` : `confort`, `confort_1`, `confort_2`,
`eco`, `horsgel`, `off`. Chaque mode a un nom traduit, une icône, une grande icône et une couleur.
`auto` n'est pas un mode mais un pilotage (`cpPilotageExist()`).

## 4. Abstraction centrale : la « nature » ramenée au modèle virtuel

C'est la décision de conception structurante. Quelle que soit la façon dont le fil pilote est
réalisé, `cpNatureChangeTo()` (appelée depuis `preSaveRadiateur()` quand la nature ou les liens
changent) génère les expressions `command_<mode>` et `statut_<mode>`. Le reste du code ne
connaît que ces expressions.

```mermaid
flowchart LR
    subgraph Config["Configuration du radiateur"]
        V[virtuel<br/>saisie manuelle]
        C1O[1_commutateur_c_o]
        C1H[1_commutateur_c_h]
        C2[2_commutateur]
        FP[fp_device<br/>catalogue JSON]
    end
    N[cpNatureChangeTo]
    M["command_*<br/>statut_*<br/>support_*"]
    X[cpExecuteVirtualCmd]
    E[jeedom::evaluateExpression]
    C1O & C1H & C2 & FP --> N --> M
    V --> M
    M -->|actions| X
    M -->|statuts| E
```

| Nature | Modes forcés | Construction |
|---|---|---|
| `1_commutateur_c_o` | confort, off | Confort = `Off` du commutateur, Off = `On` ; statut via la commande `Etat` (0/1). |
| `1_commutateur_c_h` | confort, horsgel | Confort = `Off`, Hors-gel = `On`. |
| `2_commutateur` | confort, eco, horsgel, off | Table A/B : confort = off/off, eco = on/on, horsgel = off/on, off = on/off. |
| `fp_device` | ceux décrits dans le catalogue | L'équipement est identifié par `search_by_config_value` et `search_by_command_name`, puis chaque commande est construite selon son type (`single_cmd`, `cmd_value`, `double_cmd`, `double_cmd_value_and/or`, `expression` avec `__HUMAN_NAME__`) et convertie par `cmd::humanReadableToCmd()`. |
| `virtuel` | choisis par l'utilisateur | Saisis directement dans l'interface. |

Les natures à commutateurs retrouvent les commandes **par leur nom** (`On`, `Off`, `Etat`, via
`cmd::byEqLogicIdCmdName`). Un équipement dont les commandes portent d'autres noms doit passer
par la nature `virtuel`.

## 5. Hiérarchie de pilotage

Le mode physique d'un radiateur résulte de plusieurs couches, de la plus prioritaire à la moins
prioritaire :

| Priorité | Couche | Source | Effet sur `pilotage` (info) |
|---|---|---|---|
| 1 | Bypass délestage | Commande de la centrale, appliquée à tous les radiateurs et zones | `bypass` |
| 2 | Bypass fenêtre ouverte | `window_*` (mémorisé pendant un délestage et appliqué à sa sortie, accepté pendant la temporisation de sortie ; `window_close` ne lève jamais un délestage) | `bypass` |
| 3 | Zone | `configuration.zone` non vide et zone **activée** (§5.2) | `zone` |
| 4 | Auto | `pilotage = auto` et programme hebdomadaire | `auto` |
| 5 | Manuel | `pilotage = <mode>` | `<mode>` |
| — | Triggers | `trigger_list` : changent le pilotage (4/5) à une date donnée | — |

À toutes les couches, `cpModeAlternative()` substitue ensuite un mode supporté quand le mode demandé
ne l'est pas (§13, C1).

Une demande de pilotage reçue pendant un bypass n'est plus perdue : elle est **mémorisée** comme
pilotage admin et appliquée à la sortie du bypass. Exception : une demande **manuelle** (widget ou
scénario) pendant la temporisation de sortie de délestage est appliquée immédiatement et met fin à
cette temporisation ; sur une zone, elle libère aussi ses radiateurs (§13, lot 2 et lot 3).

### 5.1 Méthodes d'entrée

```mermaid
flowchart TD
    UI[Widget / scénario<br/>centralepiloteCmd::execute] --> PCT[cpPilotageChangeTo]
    TICK[cpClockTick] -->|auto| ECT[cpEqClockTick] --> MCT
    TICK -->|triggers| TT[cpEqClockTriggerTick] --> PCT
    CEN[execute_centrale] --> BYP[cpPilotageChangeToBypass]
    WIN[window_*] --> BYP
    PCT -->|radiateur en zone| PZ[cpPilotageChangeToZone] --> MCT
    PCT -->|bypass actif| STOP((sortie sans effet))
    PCT -->|auto| PS[cpPilotageProgSelect] --> ECT
    PCT -->|manuel| MCT[cpModeChangeTo]
    BYP --> MCT
    BYP -->|type no / normal| EXB[cpPilotageExitFromBypass] --> PCT
    MCT -->|radiateur| EX[cpExecuteVirtualCmd] --> ETAT[(etat)]
    MCT -->|zone| MCT2[cpModeChangeTo de chaque radiateur de la zone]
```

Le rôle de chaque méthode :

- `cpPilotageChangeTo($pilotage, $force, $manual)` modifie le pilotage admin. Elle délègue à la zone si
  le radiateur en fait partie, mémorise la demande sans l'appliquer si un bypass est actif (voir §5),
  puis persiste `pilotage`,
  recalcule la visibilité des commandes (`cpCmdResetDisplay`), fait un `save()` et un `refreshWidget()`.
- `cpModeChangeTo($mode, $force)` applique un mode physique. Elle ne connaît ni les bypass ni le
  pilotage. Sur une zone, elle propage le mode à ses radiateurs activés. Sans `$force`, elle ne fait
  rien si `etat` indique déjà ce mode.
- `cpPilotageChangeToBypass($type, $mode, $force_exit)` et `cpPilotageExitFromBypass($immediate)`
  entrent dans les bypass et en sortent. Un `$type` à `no` ne lève le bypass que s'il s'agit d'une
  fenêtre ouverte, sauf si `$force_exit` est vrai — ce que font les seules sorties légitimes :
  centrale remise à `normal` (qui ne touche pas aux fenêtres ouvertes, §13.30), et réactivation d'un
  équipement. En sortie, c'est le `pilotage` admin mémorisé qui est restauré. Sans
  `$immediate`, la sortie d'un délestage peut être différée (§5.3).
- `cpEqBypassExitTick($now)` termine la temporisation quand son échéance est atteinte.

### 5.2 Zones

L'entrée dans une zone et la sortie sont détectées dans `postSaveRadiateur()`, par comparaison de
`configuration.zone` avec `_pre_save_cache`. Un radiateur en zone ne reçoit ni tick ni trigger :
`cpClockTick()` ne traite que les radiateurs de `cpRadHorsZoneList()`, et c'est la zone qui propage.

Une zone **désactivée** ne pilote pas : `cpPilotageIsZone()` rend alors `false`. Dès la sauvegarde,
`cpZoneDesactiveeReprise()` laisse à chaque radiateur son mode, en manuel, avec une dérogation (§5.4)
qui se termine en hors-gel environ 5 minutes plus tard. `cpZoneChangeToEnable()` les reprend (§13.30).

Une zone ne propage pas son mode à un radiateur qui est lui-même en bypass : le bypass du radiateur
reste prioritaire. Un radiateur en zone n'a pas de temporisation de sortie propre.

### 5.3 Délestage et sortie progressive

`execute_centrale()` met à jour l'`etat` de la centrale puis appelle `cpPilotageChangeToBypass()`
sur **les zones d'abord, puis les radiateurs** — l'ordre ne dépend donc pas de leurs noms.

En sortie (`normal`), un équipement dont `delestage_sortie_delai > 0` **reste en bypass** et note son
échéance dans `delestage_sortie_time`. À chaque `cron5`, `cpEqBypassExitTick()` compare l'échéance à
l'heure courante et termine la sortie le moment venu. Cela évite que tous les radiateurs redémarrent
en même temps.

La temporisation est portée par la **zone** pour les radiateurs qui en font partie, et par le
radiateur lui-même sinon. Quand une zone termine sa temporisation, elle fait d'abord sortir ses
radiateurs du bypass, puis leur applique son mode. Un nouveau délestage efface une échéance en
attente. Pendant la temporisation, le widget affiche « Fin de délestage à HH:MM » et un bouton
(commande `delestage_exit`) permet d'y mettre fin tout de suite.

### 5.4 Dérogation temporaire

Les commandes `confort_temp` et `eco_temp` passent l'équipement en confort ou en éco **manuel**,
jusqu'au prochain changement de mode de son programme, puis le remettent en `auto`. Elles sont
pensées pour des boutons physiques utilisés par des personnes qui ne connaissent pas Jeedom.

La dérogation n'ajoute pas d'état : elle réutilise les triggers (§3.2). `cpPilotageTempChangeTo()`
applique le mode par `cpPilotageChangeTo($mode, false, true)`, comme une demande manuelle, puis pose
un trigger `auto` marqué `derogation`.

| Règle | Mise en œuvre |
|---|---|
| Fin : prochain changement de mode du programme de l'équipement (deux créneaux identiques ne comptent pas), ramené entre +1 h et +24 h | `cpProgDerogationEndTime()`, `cpProgNextChangeTime()`, constantes `CP_DEROGATION_DUREE_MIN` / `_MAX`. Sans changement à venir : +24 h. |
| Retour en `auto` à la fin, quel que soit le pilotage d'origine | Trigger `auto`, appliqué par `cpEqClockTriggerTick()` au `cron5` qui suit l'échéance. |
| Une nouvelle dérogation remplace la précédente | `cpPilotageDerogationCancel()` avant de poser le nouveau trigger. |
| Un autre changement de pilotage annule la dérogation | Commande manuelle (mode ou `auto`) dans `execute()` ; trigger ordinaire qui se déclenche, dans `cpEqClockTriggerTick()`. |
| Les triggers posés depuis le widget ou un scénario sont conservés | Seuls les triggers marqués `derogation` sont retirés. |
| Refus, avec un message INFO : équipement désactivé, radiateur piloté par sa zone, équipement délesté | Gardes en tête de `cpPilotageTempChangeTo()`. Pendant la temporisation de sortie, la dérogation est acceptée : la demande manuelle lève déjà le bypass. |

L'annulation n'est **pas** branchée dans `cpPilotageChangeTo()` : cette méthode sert aussi à
restaurer le pilotage à la sortie d'un bypass (`cpPilotageExitFromBypass()`) et dans `postSave`.
Une dérogation y serait annulée à chaque fin de délestage ou de fenêtre ouverte.

Une fin de dérogation et un trigger ordinaire à la même minute sont gardés tous les deux : la fin de
dérogation prend la clé `<date>-d`, triée après. Le trigger ordinaire s'applique et met fin à la
dérogation.

Limite connue : pendant une fenêtre ouverte, le mode est mémorisé et le
trigger posé : si l'échéance tombe avant la fermeture, c'est `auto` qui est mémorisé (§13, lot 2).

## 6. Flux principaux

### 6.1 `cron5`

1. `cpRefresh()` sur chaque radiateur activé : si `statut_<mode attendu>` ne vaut pas 1, les
   `statut_*` sont évalués pour journaliser l'état réel, puis le mode attendu est réappliqué en force.
   Si aucun statut ne vaut 1 (équipement qui ne remonte pas son état), rien n'est fait.
   La réapplication passe par `cpModeChangeTo($mode, true)` : elle fonctionne aussi en bypass et en
   zone, et ne modifie pas le pilotage (§13, C3).
2. `cpClockTick()` :
   - fin des temporisations de sortie de délestage (`cpEqBypassExitTick()`), zones d'abord puis
     radiateurs hors zone ;
   - pour chaque zone, puis chaque radiateur hors zone, activé : `cpEqClockTick()` (ignoré si
     `pilotage` ≠ `auto`) puis `cpEqClockTriggerTick(now)`.

### 6.2 Exécution d'une commande

`centralepiloteCmd::execute()` aiguille selon le logicalId : `refresh`, puis les commandes de la
centrale, `programme_select`, `trigger`, `auto`, `window_*`, et enfin tout code de mode, qui
passe par `cpPilotageChangeTo()`. Il reste des commandes historiques (`manuel`, `prog_select`,
qui ne font que journaliser) et un raccourci de développement : une commande nommée `tick`
déclenche `cpClockTick()`.

### 6.3 Exécution physique (`cpExecuteVirtualCmd`)

`cpVirtualCmdCheck()` valide d'abord l'expression entière, sans rien exécuter : non vide, syntaxe
`#id#` ou `#id# && #id#…`, commandes existantes et de type action, équipements présents et activés.
Si la validation échoue, rien n'est exécuté, une ERROR précise la cause, et `etat` reste inchangé.
Sinon, chaque commande est exécutée ; une exception (`\Throwable`) interrompt la suite, avec une
ERROR qui indique combien de commandes étaient déjà parties. `cpModeChangeTo()` ne met `etat` à jour
que si l'exécution a réussi (§13, C2).

### 6.4 Programmes et triggers

`cpProgSave()` et `cpProgDelete()` réécrivent `prog_list` sur la centrale, régénèrent les listes
`programme_select` de tous les équipements, puis lancent un `cpClockTick()` immédiat. Supprimer un
programme ramène les équipements qui l'utilisaient sur le programme 0.

### 6.5 Sauvegarde d'un équipement

```
preSave → preSave{Radiateur,Zone,Centrale}
   ├─ nouvel équipement (id vide) : valeurs par défaut, _pre_save_cache = null
   └─ équipement existant : photographie de l'état en base dans _pre_save_cache
                            (radiateur : cpNatureChangeTo() si la nature ou les liens changent,
                             exception si fp_device sans fp_device_id)
postInsert → création des commandes selon le type
postSave → postSave{Radiateur,Zone,Centrale}
   ├─ nouvel équipement : création de la commande refresh
   └─ équipement existant : isEnable modifié → cpEqChangeToEnable()
                            modes supportés modifiés → visibilité + cpPilotageChangeTo(admin)
                            zone modifiée → cpPilotageChangeToZone() / cpPilotageExitFromZone()
                            centrale → mise à jour des temp_ref_*
```

Beaucoup de méthodes métier appellent elles-mêmes `$this->save()`. Une seule action utilisateur
peut donc repasser plusieurs fois par ce cycle, de façon réentrante depuis `postSave`.

## 7. Format d'un programme

```json
{
  "id": "12",
  "name": "Semaine bureau",
  "short_name": "Bureau",
  "mode_horaire": "horaire",
  "agenda": {
    "lundi":   { "0": "eco", "1": "eco", "...": "...", "23": "eco" },
    "...": {},
    "dimanche": { "0": "eco", "...": "..." }
  }
}
```

En mode `demiheure`, les clés horaires deviennent `"<H>_00"` et `"<H>_30"`. L'id `0` est le
programme par défaut, tout en eco, recréé si absent. Les nouveaux programmes reçoivent le premier
id libre à partir de 10. La liste est stockée comme tableau associatif dans la configuration de la
centrale, et relue (donc décodée) à chaque appel de `cpProgGetList()`.

## 8. Affichage

`toHtml()` renvoie le widget standard si l'option `standard_widget` est cochée. Sinon :
`toHtml_radiateur()` pour les radiateurs **et** les zones (dashboard comme mobile), et
`toHtml_centrale()` pour la centrale. `toHtml_mobile_radiateur()` existe mais n'est plus appelée.
Le widget calcule à la volée le prochain changement de programme
(`cpProgNextModeFromClockTick()`), la consigne (`cpEqGetTemperatureCible()`) et la température
mesurée. Les options `mode_icon_color` et `mode_icon_color_mobile` colorent les icônes de modes.

## 9. Cycle de vie du plugin

| Point d'entrée | Rôle |
|---|---|
| `centralepilote_install()` | Crée la centrale et le programme par défaut ; enregistre `config.version`. |
| `centralepilote_update()` | Recrée la centrale si besoin, sort les radiateurs des zones disparues, puis lance les migrations `centralepilote_update_v_X` selon `config.version` (comparées avec `version_compare()`). |
| `centralepilote::start()` | Au démarrage de Jeedom : si le flag `clean_stop` est absent (arrêt non propre), `cpRefresh()` de tous les radiateurs. |
| `centralepilote::stop()` | Positionne `clean_stop`. |

Options globales (`config`, plugin `centralepilote`) : `standard_widget`, `mode_icon_color`,
`mode_icon_color_mobile`, ainsi que `version` et `clean_stop`, qui sont internes.

En développement, un `git pull` dans `plugins/centralepilote` ne déclenche pas
`centralepilote_update()` : `config.version` reste à l'ancienne valeur (constaté en septembre
2026 : 1.8.5 en base pour un code en 1.8.9). Il faut donc penser à lancer la mise à jour à la main
avant de tester une migration.

## 10. Conventions de code

Les méthodes métier sont préfixées `cp` et groupées par domaine : `cpCentrale*`, `cpMode*`,
`cpProg*`, `cpPilotage*`, `cpRad*`, `cpZone*`, `cpEq*` (radiateur ou zone), `cpCmd*`. Les
variables locales sont préfixées `v_`, les paramètres `p_`. Chaque méthode est précédée d'un
cartouche « Method / Description / Parameters / Returned value ». Les `TBC` marquent des points
laissés en suspens.

Les journaux passent par `centralepilote::log()` ou `centralepilotelog::log()`, deux façades
équivalentes sur `log::add('centralepilote', ...)`.

Pour publier une version, il faut mettre `CP_VERSION` et `info.json` à jour ensemble. Les
branches `dev`, `beta` et `main` correspondent aux canaux Jeedom.

## 11. Points d'attention connus

Cette section a été relevée lors de la revue de septembre 2026, puis vérifiée sur le banc de test (§12).
Elle sera à mettre à jour au fil des corrections. Dans la colonne « Vérification », « T*n* » renvoie
au test du §12.2.

| # | Sujet | Vérification |
|---|---|---|
| 1 | Supprimer une zone laisse ses radiateurs avec un `zone` orphelin (pas de `preRemove`). Le pilotage affiché reste « zone », les commandes sont ignorées (seulement une ligne DEBUG « Unexpected missing zone object ») et les ticks les excluent. Par lecture du code : après un délestage, un radiateur orphelin resterait en off indéfiniment. | **Corrigé** (lot 1, C4) |
| 2 | `cpRefresh()` réapplique le mode via `cpPilotageChangeTo()`. En bypass, rien n'est corrigé, alors que le WARNING annonce « Force l'état attendu ». Hors bypass, la conf `pilotage` est réécrite avec le mode effectif (après repli). | **Corrigé** (lot 1, C3) |
| 3 | La sortie de délestage traite les équipements par ordre alphabétique de nom, les zones après leurs radiateurs dans le cas testé. Un radiateur en zone avec délai ne crée pas son trigger (« in zone pilotage ») et reçoit immédiatement le mode de la zone : pas de sortie progressive. Son `pilotage` reste affiché « bypass » durablement. Les radiateurs en zone qui sortent avant leur zone reprennent d'abord le mode délesté. | **Corrigé** (lot 2 et lot 3) |
| 4 | L'`etat` des radiateurs et zones stocke un libellé traduit, relu pour retrouver le mode. Un libellé inconnu devenait `eco` sans alerte. | **Corrigé** (lot 5) |
| 5 | `cpProgSave()` : `$p_id === 0` est toujours faux depuis l'ajax (chaîne `"0"`), donc le programme par défaut est modifiable. Un JSON invalide provoque une `Error` fatale. | **Corrigé** (lot 4) |
| 6 | Un trigger qui se déclenche pendant une fenêtre ouverte est supprimé sans être appliqué. À la fermeture, le radiateur revient à l'ancien pilotage. Le log annonce à tort une sortie du bypass. | **Corrigé** (lot 2) |
| 7 | `cpProgNextModeFromClockTick()` : la limite de 250 itérations est inférieure aux 336 créneaux d'une semaine en demi-heure. Au-delà de 125 h, aucun prochain changement n'est affiché. En horaire, la détection « semaine complète » ne marche qu'à la minute 00, d'où un faux « Loop detected ». | **Corrigé** (lot 4) |
| 8 | `postInsert` de la centrale initialise `temperature_confort_1`… au lieu de `temp_ref_confort_1`… | **Corrigé** (lot 4) |
| 9 | `cpEqGetTemperatureActuelle()` : `round('')` lève une `TypeError` en PHP 8 si le capteur n'a pas de valeur. Sans effet sur jeedom-dev (PHP 7.4). | **Corrigé** (lot 4) |
| 10 | Changer de nature ne vide pas les `command_*` et `statut_*` des modes devenus inutiles. Ils continuent de viser l'ancien équipement lié et faussent le diagnostic de `cpRefresh()`. Recocher un de ces modes dans l'interface réactiverait ces commandes. | **Corrigé** (lot 4) |
| 11 | `install.php` compare des versions sous forme de chaînes (`$v_version < '1.2'`). `'1.10' < '1.2'` est vrai : les anciennes migrations se relanceront à partir de la version 1.10. | **Corrigé** (lot 2) |
| 12 | Performance. Mesures sur jeedom-dev (16 équipements) : `eqLogic::byType()` coûte 17 ms au premier appel puis 0,07 ms, `cpCentraleGet()` et `cpProgGetList()` 0,15 ms, un `cron5` complet moins d'une seconde. Le rechargement de `cpCentraleGet()` n'est donc **pas un problème en pratique** et ne justifie pas de mémoïsation. Seul `cpCmdResetDisplay()` écrivait 21 commandes à chaque changement de pilotage, y compris sans changement réel. | **Requalifié et corrigé en partie** (lot 5) |
| 13 | Encodages hétérogènes : `install.php` et `core/config/devices/*.inc.php` sont en ISO-8859-1 avec des fins de ligne CRLF, le reste est en UTF-8. Les accents ne sont que dans les commentaires. | Constaté |
| 14 | `core/i18n/en_US.json` était illisible (ISO-8859-1 et erreur de syntaxe). | **Corrigé** le 11/09/2026 |
| 15 | « Dupliquer » un radiateur : `eqLogic::copy()` fait `setId('')` puis `save()`, donc `preSaveRadiateur()` le traite comme un nouvel équipement. Sont réinitialisés : nature (→ `virtuel`), pilotage, programme, triggers, consignes, délai de délestage, modes supportés et capteur de température. Le lien vers l'équipement et les commandes sont conservés : **la copie, active, pilote le même équipement physique que l'original**, et les deux se contredisent à chaque cron5. | **Corrigé** (lot 2, T7 rejoué le 12/09) |
| 16 | Un `etat` vide (radiateur neuf, copie) est interprété comme `eco` par `cpModeGetFromCmd()`. La première demande `eco`, ou un pilotage `eco` déjà positionné, est ignorée (« already in mode 'eco', skip »). Le radiateur n'est commandé qu'au premier `cpRefresh()`, et seulement s'il a des statuts. | **Corrigé** (lot 2) |
| 17 | `cpModeAlternative()` n'applique qu'un seul niveau de repli et ne vérifie pas que le mode de repli est supporté. Sans repli ou avec un repli non supporté, `cpModeChangeTo()` exécute une commande vide (WARNING) **et met quand même `etat` à jour** : l'état affiché est faux. `cpRefresh()` réessaie ensuite à chaque cron5. Conséquences constatées : un C/O en hors-gel reste en confort, et un C/H **continue de chauffer pendant un délestage**. | **Corrigé** (lot 1, C1 et C2) |
| 18 | `cpProgNextModeFromClockTick()` : quand le prochain changement tombe le même jour de la semaine mais la semaine suivante, le jour n'est pas renseigné. Le widget affiche alors l'heure comme si c'était aujourd'hui. | **Corrigé** (lot 4) |
| 19 | Page de configuration : `saveEqLogic()` filtrait les attributs enregistrés d'après une liste codée en dur, à tenir à jour à la main. Un attribut absent de la liste n'était **jamais enregistré, sans aucun message** (`utils::a2o()` applique la configuration clé par clé, donc une clé absente garde sa valeur). C'était le cas du champ **Notes de la centrale**, affiché mais impossible à enregistrer. | **Corrigé** (lot 8, §15) |
| 20 | Page de configuration : l'icône d'attente (`cp_panel_waiting`) n'était masquée qu'à la **dernière ligne** de `cp_equipement_display_init()`. Trois chemins laissaient donc la roue tourner indéfiniment, sans aucun message : une erreur JS dans une des trois fonctions d'initialisation, l'abandon au bout du compteur d'attente, et surtout **le compteur `g_cp_count_selector` jamais remis à zéro** — cumulatif sur toute la vie de la page, il finissait par faire partir en abandon immédiat toute nouvelle ouverture d'équipement. | **Corrigé** (lot 9, §16) |
| 21 | Widget : la fin d'une dérogation temporaire apparaissait dans la liste des triggers (panneau réveil) comme un trigger ordinaire « Auto à 17h00 », et y était supprimable. La supprimer retirait l'échéance **sans repasser en automatique** : le radiateur restait en manuel pour une durée indéterminée. Par ailleurs, pendant une dérogation le pilotage ne vaut pas `auto`, donc la ligne « Ensuite … » disparaît : rien n'indiquait l'état dérogé ni son échéance. | **Corrigé** (lot 10, §17) |
| 22 | La liste des équipements, fragment rechargé en ajax, se terminait par un `include_file()` de `plugin.template.js` et du JS du plugin, que la page principale charge déjà. Les écouteurs de `plugin.template.js` ne sont pas protégés contre un second chargement : chacun s'ajoutait, et un clic sur « Configuration » ouvrait autant de fenêtres superposées — **roue d'attente sans fin**. Présent dès l'ouverture de la page, qui appelle `refreshDeviceList()`, et aggravé à chaque retour à la liste. | **Corrigé** (lot 13, §18) |
| 23 | Changer les modes alternatifs, les modes supportés ou le commutateur d'un radiateur n'appliquait pas le résultat. Les modes alternatifs n'étaient pas surveillés du tout. Pour les modes supportés, `cpPilotageChangeTo()` s'arrêtait aussitôt hors zone, le pilotage demandé étant déjà le pilotage courant. En manuel, le radiateur restait bloqué dans l'ancien mode ; en auto, il se corrigeait au `cron5` suivant. | **Corrigé** (lot 17, §13.25) |
| 24 | La centrale pouvait être désactivée depuis « Configuration avancée ». Jeedom refuse alors ses commandes : plus de délestage possible. | **Corrigé** (lot 18, §13.26) |
| 25 | Interface : l'assistant de température ajoutait la commande à l'ancienne valeur ; un nom vide affichait le contenu interne de l'objet ; modifier le programme par défaut était refusé sans le dire ; des commandes `On` / `Off` introuvables n'étaient signalées que dans le log, à l'exécution. | **Corrigé** (lot 19, §13.27) |
| 26 | Une température de référence saisie en chiffres (`18`) était prise pour l'id d'une commande : `cmd::byId('18')->execCmd()`. Si la commande n° 18 est une action, elle était **exécutée à chaque affichage du widget** ; si c'est une info, sa valeur remplaçait la température. | **Corrigé** (lot 20, §13.28) |
| 27 | Un ordre refusé (commutateur désactivé, absent ou en erreur) était perdu en manuel, en zone manuelle et en délestage : le pilotage était mis à jour, pas le mode, et rien ne le retentait. Redemander le même mode ne faisait rien. Un délestage pouvait donc laisser un radiateur chauffer. | **Corrigé** (lot 21, §13.29) |
| 28 | Quatre cas d'enchaînement : un radiateur en zone, désactivé pendant un délestage, restait délesté à sa réactivation ; les radiateurs d'une zone désactivée restaient figés et refusaient les ordres ; la remise à `normal` de la centrale rallumait le chauffage fenêtre ouverte ; une fin de dérogation effaçait un trigger ordinaire posé à la même minute. | **Corrigé** (lot 22, §13.30) |
| 29 | Interface : un nom de programme contenant `"` bloquait le widget de tous les équipements en auto, `;` et `\|` abîmaient la liste ; « Auto » disparaissait du panneau horloge après un aller-retour vers « Jusqu'à » (défaut du lot 12) ; « Annuler » sur le choix d'un équipement natif pouvait garder le premier de la liste ; `programme_select` avec un programme supprimé basculait sur le programme par défaut sans le dire. | **Corrigé** (lot 23, §13.31) |
| 30 | PHP 8 : une heure illisible (`demain`) passée à `date()` provoque une erreur fatale. Dans une dérogation, elle arrivait **après** l'application du mode : l'équipement y restait sans retour prévu. PHP 7.4 donnait un simple avertissement. | **Corrigé** (lot 25, §13.33) |
| 31 | À sa première activation, un radiateur dont les commandes de programme sont vides (radiateur dupliqué) passait au programme par défaut, et la configuration était écrasée. | **Corrigé** (lot 26, §13.34) |
| 32 | Une zone dupliquée était prise pour une zone neuve : réglages remis aux valeurs par défaut, et copie active avec des commandes de programme vides. | **Corrigé** (lot 27, §13.35) |

## 12. Banc de test (jeedom-dev)

### 12.1 Composition

Tout est rangé dans l'objet « Tests ». Les simulateurs sont des équipements du plugin `virtual` dont
chaque action met à jour l'info d'état : la boucle commande → statut est fermée, ce qui permet de
vérifier `cpRefresh()`.

| id | Équipement | Configuration |
|---|---|---|
| 676 | TB Zone Jour | zone, auto sur TB Horaire |
| 678 | TB Rad CO | 1_commutateur_c_o sur Commutateur-1-A, manuel eco |
| 679 | TB Rad CH | 1_commutateur_c_h sur Commutateur-1-B, zone Jour |
| 680 | TB Rad 2C | 2_commutateur sur Commutateur-2-A/2-B, zone Jour, délai de sortie de délestage 30 min |
| 681 | TB Rad FP6 | fp_device sur Modele FilPilote (6 ordres), auto sur TB Horaire, capteur de TB Capteurs (675). Délai de sortie de délestage à 30 min lors des tests de septembre, à 0 en décembre 2026. |
| 682 | TB Rad FP4 | fp_device sur Modele FilPilote 4orders, manuel confort |
| 683 | TB Rad Virtuel | créé en `virtuel` sur Commutateur-3-A/3-B, puis passé en 1_commutateur_c_o sur 3-A (T6). Orphelin de la zone 677 après T8, sorti de la zone par `cpZoneCleanOrphans()`. Délai de sortie de délestage : 5 min (le seul du banc en décembre 2026). |
| 684 | TB Rad UI | fp_device sur Modele FilPilote 4orders B, créé entièrement par l'interface (replis vides). Hors zone. |
| 685 | TB Rad FP6 copie | copie de 681 (T7), désactivée |

Programmes : TB Horaire (id 10, confort aux heures paires, eco aux impaires) et TB Demi-heure (id 11,
tout en eco sauf le jeudi 12h30–13h00). Les radiateurs 678 à 683 ont reçu des replis explicites
(confort → eco, eco → confort, horsgel → eco, off → eco, confort_1/2 → confort). Les anciens
radiateurs Chambre, Salon et Bureau (597 à 599) sont désactivés.

### 12.2 Tests réalisés le 11/09/2026

| Test | Scénario | Points |
|---|---|---|
| T1 | TB Rad UI → `confort_1` (sans repli) ; TB Rad CO → `horsgel` (repli non supporté) ; puis `refresh` | 17, 2 |
| T2 | Délestage sur la centrale ; dérive manuelle du simulateur de FP4 puis `refresh` | 17, 2 |
| T3 | Sortie de délestage : 2C (zone + délai) comparé à FP6 (hors zone + délai) | 3 |
| T4 | Trigger eco à +10 min sur FP4, fenêtre ouverte avant l'échéance | 6 |
| T5 | Code réel de `cpProgNextModeFromClockTick()` exécuté isolément avec les programmes du banc et un programme synthétique | 7, 18 |
| T6 | TB Rad Virtuel : `virtuel` → `1_commutateur_c_o`, puis dérive et `refresh` | 10 |
| T7 | Duplication de TB Rad FP6 par l'interface | 15 |
| T8 | Suppression de TB Zone Jetable par l'interface, puis commande sur TB Rad Virtuel | 1 |

### 12.3 Outillage

Les tests passent par l'API JSON-RPC locale (`core/api/jeeApi.php`), qui s'exécute en `www-data` et
suit le même cycle `preSave`/`postSave` que l'interface. Le client utilisé (`/tmp/tb/lib.php`)
déchiffre la clé API à chaque appel et ne la stocke pas. Il se trouve dans `/tmp`, donc il n'est pas
persistant. Deux précautions :

- `eqLogic::save` enchaîne deux `save()` à la création. Il faut créer un radiateur avec son seul
  `type`, puis le configurer par un second appel, comme le fait l'interface.
- Les tâches différées lancées par SSH doivent être détachées avec `setsid`, sinon elles peuvent être
  tuées à la fermeture de la session.

## 13. Corrections

### 13.1 Lot 1 (11/09/2026) : repli, exécution des commandes, resynchronisation, zones

Appliqué sur jeedom-dev à 17h11, non commité. Fichiers : `core/class/centralepilote.class.php`
(+135/−76) et `plugin_info/install.php` (+3, encodage ISO-8859-1 et CRLF conservés).

| # | Méthode(s) | Correction | Points |
|---|---|---|---|
| C1 | `cpModeAlternative()` | 1. mode supporté : gardé ; 2. repli configuré, **seulement s'il est supporté** ; 3. sinon, mode supporté le plus proche dans l'ordre confort → confort_1 → confort_2 → eco → horsgel → off, et celui qui chauffe le moins à égalité (INFO dans le log) ; 4. aucun mode supporté : retourne `''` avec un WARNING, rien n'est exécuté. | 17 |
| C2 | `cpModeChangeTo()`, `cpExecuteVirtualCmd()`, nouvelle `cpVirtualCmdCheck()` | Validation complète de l'expression avant toute exécution (§6.3). En cas d'erreur : rien n'est exécuté, ERROR explicite, `etat` inchangé. Capture de `\Throwable` à l'exécution. `etat` n'est mis à jour qu'en cas de succès. | 17 |
| C3 | `cpRefresh()` | Réapplication par `cpModeChangeTo($v_mode, true)` au lieu de `cpPilotageChangeTo()`. Fonctionne en bypass et en zone, et ne modifie plus le pilotage. Message : « Réapplique l'état attendu ». | 2 |
| C4 | `preRemove()`, nouvelle `cpZoneCleanOrphans()`, `centralepilote_update()` | À la suppression d'une zone, ses radiateurs en sortent (via `postSaveRadiateur()` → `cpPilotageExitFromZone()`). `cpZoneCleanOrphans()` répare les orphelins existants ; elle est appelée par `centralepilote_update()` et peut être lancée à la main dans un bloc Code de scénario. | 1 |

Effets des replis automatiques (C1) quand aucun repli n'est configuré :

| Nature | confort_1 | confort_2 | eco | horsgel | off |
|---|---|---|---|---|---|
| 1_commutateur_c_o | confort | confort | off | off | off |
| 1_commutateur_c_h | confort | horsgel | horsgel | horsgel | horsgel |

### 13.2 Vérifications du lot 1

| Test | Résultat |
|---|---|
| T1 rejoué | TB Rad UI : confort_1 → confort. TB Rad CO : horsgel → off. États cohérents, pilotage conservé, `refresh` sans écart. |
| T2 rejoué | TB Rad CH en hors-gel pendant le délestage. Dérive de FP4 corrigée pendant le délestage, pilotage admin conservé. |
| C2 | `#530# && #99999#` et `#530# &&` : rien d'exécuté, ERROR explicite, état inchangé. |
| T8 rejoué | Suppression de TB Zone Jetable 2 par l'interface : TB Rad UI sort de la zone et reprend son pilotage eco. |
| Orphelin | Avant nettoyage, TB Rad Virtuel restait bloqué en off après un délestage (conséquence du point 1). `cpZoneCleanOrphans()` l'a sorti de la zone : pilotage eco, confort par repli. |
| Non-régression | Cron5 (refresh, ticks, triggers) sans erreur ; trigger de sortie de délestage de FP6 exécuté à 17h45 (retour en auto). |

Restent ouverts : points 3 à 16 et 18, hors 14 (déjà corrigé).

### 13.3 Lot 2 (11/09/2026) : duplication, bypass, sortie de délestage, versions

| # | Méthode(s) | Correction | Points |
|---|---|---|---|
| C5 | `preSaveRadiateur()` | Une copie (id vide mais nature déjà renseignée) est **désactivée**, ses liens physiques, commandes, statuts, capteur, triggers et bypass sont effacés. Le reste de la configuration est conservé. | 15 |
| C6 | `cpModeGetFromCmd()`, `cpRefresh()` | Un `etat` vide vaut « inconnu » et non plus `eco` : la première demande d'un équipement neuf est exécutée, et `cpRefresh()` applique le pilotage attendu. | 16 |
| C7 | `cpPilotageChangeTo()` | Une demande reçue pendant un bypass est mémorisée puis appliquée à la sortie. Une demande manuelle pendant la temporisation de sortie est appliquée tout de suite et met fin à la temporisation ; sur une zone, elle libère aussi ses radiateurs. | 6, 3 |
| C8 | `cpZoneModeChangeTo()`, `execute_centrale()`, `cpPilotageExitFromBypass()`, `cpClockTick()` | Une zone ne commande pas ses radiateurs en bypass ; les zones sont traitées avant les radiateurs ; la temporisation garde le bypass jusqu'à son échéance, via `delestage_sortie_time` et `cpEqBypassExitTick()`. | 3 |
| C9 | `centralepilote_update()` | `version_compare()` au lieu d'une comparaison de chaînes. | 11 |

### 13.4 Lot 3 (12/09/2026) : la zone maîtresse du délestage, temporisation visible

| # | Fichier(s) | Correction |
|---|---|---|
| C10 | `centralepilote.class.php` | Un radiateur dans une zone n'a pas de temporisation propre : `cpPilotageExitFromBypass()` ne pose une échéance que hors zone. Une zone peut en porter une, et elle fait sortir ses radiateurs à son échéance. `cpClockTick()` traite les zones puis les radiateurs hors zone. |
| C11 | `centralepilote.class.php`, widgets dashboard et mobile | Nouvelle commande action `delestage_exit`, visible uniquement pendant la temporisation. Le bandeau affiche « Fin de délestage à HH:MM », et un bouton vert (icône `mdi-lock-clock`, infobulle « Forcer la sortie du délestage ») placé sous celui de la fenêtre permet d'y mettre fin. Utilisable aussi en scénario. |
| C12 | `centralepilote.php`, `centralepilote.js` | Le champ « Sortie délestage » est remplacé par « Défini par la zone » dès qu'une zone est choisie, et réapparaît sinon. La valeur enregistrée est conservée. |
| C13 | `install.php` | Migration `centralepilote_update_v_1_9_0()` : crée `delestage_exit` sur les radiateurs et zones existants. |

**À faire avant publication :** la migration se déclenche pour toute version antérieure à 1.9.0 alors
que `CP_VERSION` vaut 1.8.9 ; elle se relancera donc à chaque mise à jour (sans effet, car elle
vérifie l'existence de la commande) tant que la version n'aura pas été portée à **1.9.0**.

### 13.5 Vérifications des lots 2 et 3

| Test | Résultat |
|---|---|
| T7 rejoué (duplication par l'interface) | Copie créée désactivée, sans équipement fil pilote ni commandes ; l'original n'est plus perturbé. |
| T4 rejoué | Trigger posé pendant une fenêtre ouverte : mémorisé, puis appliqué à la fermeture. |
| Demande manuelle pendant un délestage | Mémorisée, appliquée au retour à normal. |
| Radiateur neuf (`TB Rad Neuf`) | Commandé dès sa création, `etat` renseigné. |
| Temporisation zone 5 min / radiateurs 30 min | Seules la zone et les radiateurs hors zone portent une échéance ; à l'échéance, la zone et ses radiateurs repartent ensemble. |
| Forçage manuel pendant la temporisation | Appliqué immédiatement, échéance annulée. |
| Bouton `delestage_exit` | Sur la zone : libère la zone et ses radiateurs. Sur un radiateur hors zone : lui seul. Hors temporisation : sans effet, message dans le log. |
| Interface et widgets | Vérifiés visuellement dans le navigateur. |
| Non-régression | Une nuit de `cron5` sans erreur ni warning. |

Restent ouverts : points 4, 5, 7, 8, 9, 10, 12, 13 et 18.

### 13.6 Lot 4 (12/09/2026) : programmes, robustesse

| # | Méthode(s) | Correction | Points |
|---|---|---|---|
| C14 | `cpProgNextModeFromClockTick()` | Réécriture : parcours d'exactement une semaine de créneaux (168 en horaire, 336 en demi-heure) sur des index entiers, au lieu d'une boucle horaire plafonnée à 250 tours comparant des chaînes. Le jour n'est renseigné que si le changement dépasse 24 h. | 7, 18 |
| C15 | `cpProgSave()` | Le programme par défaut est protégé quel que soit le type reçu (`0`, `"0"`, `0.0`). `json_decode()` est testé sur son retour (le `try/catch` ne servait à rien), une programmation sans `agenda` est refusée, et un nom absent ne provoque plus d'erreur. | 5 |
| C16 | `postInsert()` centrale | logicalId corrigés : `temp_ref_*` au lieu de `temperature_*`. | 8 |
| C17 | `cpEqGetTemperatureActuelle()` | `is_numeric()` avant `round()` : plus de `TypeError` en PHP 8 avec un capteur sans valeur. | 9 |
| C18 | `cpNatureChangeTo()` | Les six couples `command_*`/`statut_*` sont vidés avant régénération (sauf nature `virtuel`, saisie par l'utilisateur) : plus d'expression visant un équipement délié. | 10 |

### 13.7 Vérifications du lot 4

| Test | Résultat |
|---|---|
| Prochain changement (code réel, 10 cas isolés + 3 programmes du banc) | TB Demi-heure donne « confort jeudi 12h30 » là où l'ancien code répondait « Loop detected ». Programme tout en eco : « Full week with same mode ». Le jour s'affiche pour un changement à plus de 24 h, pas en deçà. Passages de minuit et de dimanche à lundi corrects. |
| `cpProgSave()` | Programme par défaut refusé avec `'0'` comme avec `0`, et inchangé en base. JSON invalide, JSON sans agenda et JSON tableau refusés avec une ERROR explicite. Les autres programmes restent intacts. |
| Capteur de température | Capteur vide → `''` ; valeur 19.37 → 19.4. |
| Changement de nature | C/O → 2 commutateurs → C/O : les `command_*`/`statut_*` d'eco et hors-gel sont vidés au retour, alors qu'ils visaient encore l'ancien commutateur. |
| Centrale | Les `temp_ref_*` sont cohérents ; aucune commande `temperature_*` résiduelle. |
| Non-régression | `cron5` complet (8 `cpRefresh`, ticks, triggers) sans erreur ni warning. |

Restent ouverts : points 4, 12 et 13.

### 13.8 Lot 5 (12/09/2026) : code du mode, écritures inutiles

| # | Méthode(s) | Correction | Points |
|---|---|---|---|
| C19 | `postInsert()`, `cpModeChangeTo()`, `cpModeGetFromCmd()`, `cpModeGetCodeFromName()`, `cpPilotageChangeToZone()`, widgets, migration `1_9_0` | Nouvelle commande info `mode_code` (masquée, non historisée) contenant le **code brut** du mode, écrite en même temps que `etat`. `cpModeGetFromCmd()` lit `mode_code` en priorité et se replie sur `etat` tant qu'il est vide. `cpModeGetCodeFromName()` retourne `''` et journalise un WARNING sur un libellé inconnu, au lieu de retomber sur `eco`. La zone et les widgets déterminent le mode par `mode_code`. La migration crée la commande et l'initialise depuis l'`etat` courant. `etat` reste inchangé : libellé traduit, historisé, compatible avec les scénarios existants. | 4 |
| C20 | `cpCmdHide()` | N'écrit en base que si la visibilité change réellement. | 12 |

### 13.9 Vérifications du lot 5

| Test | Résultat |
|---|---|
| Migration | `mode_code` créée sur les 15 radiateurs et zones, initialisée depuis `etat`. |
| Changement de mode | `etat` et `mode_code` cohérents sur un radiateur, sur une zone, et sur les radiateurs pilotés par la zone. |
| Langue changée (`etat` forcé à un libellé inconnu) | `mode_code` prend le relais : le mode demandé est appliqué correctement, sans repli sur `eco`. |
| `mode_code` vidé **et** `etat` inconnu | WARNING « Libellé de mode inconnu », au lieu d'un repli silencieux. |
| `cpCmdHide()` | `cpCmdResetDisplay()` : 1,08 ms au premier appel, 0,02 ms ensuite quand rien ne change. |
| Non-régression | `cron5` complet sans erreur ni warning. |

Restent ouverts : point 13 (encodages), traité séparément.

### 13.10 Piège d'environnement rencontré

Jeedom stocke les valeurs des commandes dans des fichiers de cache (`FileCache`,
`/tmp/jeedom/cache/cmdCacheAttr<id>`). Un script lancé en ligne de commande sous l'utilisateur
`claude` avec un umask 022 y crée des fichiers `claude:www-data` en 644 : **Apache ne peut alors
plus les réécrire**, et `checkAndUpdateCmd()` échoue silencieusement pour ces commandes, alors que
la même opération fonctionne en CLI. Symptôme observé : `etat` se met à jour mais `mode_code` non,
uniquement via l'API. Les scripts de test doivent donc être lancés avec `umask 002`
(`sg www-data -c 'umask 002; php ...'`).

### 13.11 Lot 6 (12/09/2026) : priorité du délestage, robustesse, nettoyage

Issu d'une relecture complète du plugin après les lots 1 à 5.

| # | Méthode(s) | Correction | Gravité |
|---|---|---|---|
| C21 | `cpPilotageChangeToBypass()`, `execute_centrale()`, `cpRadChangeToEnable()`, `cpZoneChangeToEnable()` | `window_close` (et tout appel avec le type `no`) ne lève plus un délestage : le radiateur restait sinon en chauffe alors que le délestage central était actif. Nouveau paramètre `$p_force_exit` pour les sorties légitimes. | 🔴 |
| C22 | `remove()`, deux appels à `cpCentraleGet()` | La suppression de la centrale est refusée (elle porte la liste des programmes). Les deux appels non gardés ne provoquent plus d'erreur fatale si la centrale manque. Voir §13.13 : le refus a d'abord été posé au mauvais endroit. | 🟠 |
| C23 | `cpEqClockTriggerTick()`, widgets | Chaque trigger est validé (tableau, `mode` présent, `type` égal à `trigger_time`) ; une entrée invalide est retirée avec un WARNING. Le `type` est désormais réellement vérifié, et l'`explode` des widgets est gardé. | 🟡 |
| C24 | `cpCmdHide()` (6 appels) | `$v_value != 1` au lieu de `== 0` : avec un `support_*` absent, l'affichage ne dépend plus de la version de PHP (`'' == 0` diffère entre 7 et 8). | 🟡 |

Nettoyage du même lot : suppression de `cron15()` vide (Jeedom planifiait une tâche inutile toutes
les 15 minutes), de 9 blocs de code désactivés par commentaire, de 27 lignes de code mortes en `//`,
et des branches obsolètes de `execute()` (raccourci de développement `tick`, commandes `manuel` et
`prog_select`). La classe passe de 4990 à 4936 lignes.

**Piège de relecture** : la garde « radiateur dans une zone » de `cpPilotageChangeToBypass()` était
commentée, et une extraction qui filtre les lignes de commentaire la faisait passer pour du code
actif. Un radiateur dans une zone prend bien son propre bypass ; c'est maintenant écrit en clair à
cet endroit. Ne jamais auditer le flot de contrôle avec un filtre qui masque les délimiteurs
`/* */`.

### 13.12 Vérifications du lot 6

| Test | Résultat |
|---|---|
| `window_close` pendant un délestage | Refusé, le radiateur reste délesté, `window_status` remis à `close`. |
| Retour de la centrale à `normal` | Sortie effective de tous les équipements (régression détectée en cours de test puis corrigée : `execute_centrale` passe par le type `no`, d'où le paramètre `$p_force_exit`). |
| `window_open` puis `window_close` hors délestage | Fonctionnent normalement. |
| `window_swap` | Bascule correctement dans les deux sens. |
| Suppression de la centrale | Refusée avec message ; les 3 programmes sont intacts. |
| Triggers | Pose, tick non échu (conservé), tick échu (appliqué puis retiré). Entrées invalides ou de type inconnu retirées avec WARNING (6 cas testés isolément). |
| `cron15` et branches obsolètes | Absentes. |
| Non-régression | `cron5` complet sans erreur ni warning. |

### 13.13 Correctif C22 bis (12/09/2026) : le refus de suppression était posé trop tard

Le refus de supprimer la centrale avait d'abord été placé dans `preRemove()`. Or `eqLogic::remove()`
procède dans cet ordre :

```php
foreach (($this->getCmd()) as $cmd) { $cmd->remove(); }   // les commandes sont détruites ici
...
return DB::remove($this);                                  // preRemove() n'est appelé qu'ici
```

L'exception arrivait donc **après** la suppression des commandes : l'équipement survivait, vidé.
Symptôme : le widget de la centrale affichait les substitutions `#cmd_*#` non résolues, faute de
commandes à référencer. La protection était ainsi pire que son absence, puisqu'elle laissait un
équipement à moitié détruit sans message clair.

| Correction | Détail |
|---|---|
| `remove()` | La classe surcharge `remove()` et lève l'exception **avant** `parent::remove()`. Le refus de `preRemove()` est retiré ; cette méthode garde sa logique de sortie de zone. |
| `cpCentraleCheckCmd()` | Nouvelle méthode appelée par `centralepilote_update()` : si la centrale a moins de 11 commandes, `postInsert()` (idempotent) les recrée, puis un `save()` restaure les `temp_ref_*` depuis la configuration. |
| `tests/test_statique.php` | Le contrôle vérifiait la présence du refus dans `preRemove()` et serait resté vert malgré le défaut. Il vérifie maintenant que le refus est dans `remove()` avec `parent::remove()`, **et** qu'il n'est plus dans `preRemove()`. |

Vérifié : 11 commandes avant tentative de suppression, refus, 11 commandes après, programmes intacts.
Les programmes n'ont jamais été menacés : ils sont stockés dans la configuration de l'équipement,
pas dans ses commandes.

**Leçon** : un test qui vérifie qu'une opération est refusée doit aussi vérifier **ce qui n'a pas été
détruit**, et pas seulement que l'exception a été levée. Un test destructif exécuté sur le banc doit
par ailleurs être considéré comme destructif tant que l'inverse n'est pas prouvé.

### 13.14 Lot 7 (01/12/2026) : dérogation temporaire, version 2.0.0-dev

Première évolution fonctionnelle après les lots de correction. Besoin : piloter des radiateurs avec
des interrupteurs Zigbee à 4 boutons, utilisables par des personnes qui ignorent qu'il y a un
Jeedom (voir §5.4 pour les règles).

| Sous-lot | Contenu |
|---|---|
| 7a | `CP_VERSION` et `info.json` en `2.0.0-dev`. `version_compare('2.0.0-dev', '2.0.0', '<')` est vrai : la migration `2.0.0` se rejoue à chaque mise à jour jusqu'à la publication, d'où son idempotence. |
| 7b | `cpProgNextModeFromClockTick()` gagne un paramètre de sortie optionnel `$p_next_delta` (délai en minutes ; la minute est relevée avant l'arrondi du mode demi-heure). Nouvelles `cpProgNextChangeTime()` (timestamp, calculé en heure locale par `mktime()`, juste aux changements d'heure) et `cpProgDerogationEndTime()`. |
| 7c | Commandes `confort_temp` / `eco_temp`, `cpPilotageTempChangeTo()`, `cpPilotageDerogationCancel()`, marque `derogation` posée par `cpPilotageSetTriggerTime()`, annulation dans `execute()` et `cpEqClockTriggerTick()`, migration `centralepilote_update_v_2_0_0()` (`install.php` garde ses fins de ligne CRLF). |
| 7d | Cette documentation, et le changelog du README. |

**Choix de conception.** La règle « jusqu'à minuit » a été écartée : un appui à 23h50 n'aurait duré
que dix minutes. La fin tient compte de toutes les transitions, hors-gel et off compris : une
dérogation ne doit pas faire chauffer une pièce pendant un créneau que la programmation a voulu
vide. La première idée de durée minimale (« prendre la transition suivante si la prochaine est
trop proche ») a été abandonnée en revue : un confort demandé à 21h58 aurait duré jusqu'au
lendemain matin. L'encadrement entre +1 h et +24 h la remplace, et évite aussi un confort oublié
tout un week-end.

### 13.15 Vérifications du lot 7

| Test | Résultat |
|---|---|
| Migration | `config.version` 1.9.0 → 2.0.0-dev ; `confort_temp` et `eco_temp` créées, masquées, sur les 15 radiateurs et zones. |
| Calcul de la fin, dans Jeedom | À 18h34 : TB Horaire → 19h34 (transition à 19h00, portée à 1 h) ; TB Demi-heure → +24 h (transition à plus de 24 h) ; programme par défaut → +24 h. |
| Dérogation sur TB Rad FP6 | Confort manuel, trigger `auto` marqué. Échéance avancée puis tick : retour en auto. |
| Annulation | Dérogation puis `horsgel` manuel : trigger retiré. |
| Délestage | Refusée pendant le délestage ; acceptée pendant la temporisation de sortie de TB Rad Virtuel, le bypass étant levé avant la pose du trigger. |
| Zone | Refusée sur TB Rad CH (en zone) ; acceptée sur TB Zone Jour, propagée à ses radiateurs. |
| Widget | Badge de trigger et prochain changement vérifiés visuellement dans le navigateur. |
| Non-régression | `cron5` complet sans warning ni erreur. |

### 13.16 Lot 8 (06/12/2026) : filtrage de la page de configuration déduit du DOM

Jusqu'ici `saveEqLogic()` reconstruisait `configuration` à partir d'une liste blanche
d'attributs codée en dur (39 pour le radiateur, 14 pour la zone, 6 pour la centrale). Le
filtrage lui-même était correct, mais chaque champ ajouté à la page devait être reporté dans
cette liste, et un oubli était **silencieux** : la valeur saisie était simplement ignorée.

Le risque s'était déjà réalisé : `notes`, affiché hors panneau donc pour les trois natures,
figurait dans les listes `radiateur` et `zone` mais pas dans `centrale`. **Les notes de la
centrale ne pouvaient pas être enregistrées**, et la clé était absente de sa configuration en
base alors qu'elle existait sur tous les autres équipements.

| Correction | Détail |
|---|---|
| `saveEqLogic()` | Le filtrage est déduit du DOM (§15) : plus de liste d'attributs à maintenir. |
| `tests/test_statique.php` | Trois contrôles : pas de clé de configuration en double, tout panneau déclaré, et filtrage par panneau et non par liste blanche. |

**Équivalence vérifiée avant application**, en assemblant la page et ses trois inclusions puis
en calculant les clés envoyées par nature selon les deux méthodes :

| Nature | Ancienne liste | Nouvelle règle | Écart |
|---|---|---|---|
| radiateur | 40 | 40 | identique |
| zone | 15 | 15 | identique |
| centrale | 7 | 8 | `notes` ajouté |

Aucune clé n'est perdue : le changement reproduit le comportement existant et corrige le seul
écart constaté.

### 13.17 Lot 9 (07/12/2026) : l'icône d'attente masquée dans tous les cas

Contexte : symptôme d'« attente infinie » à l'ouverture de la page de configuration, d'abord
attribué à un `include` fautif (point 2 de la relecture du 06/12) et classé sans cause
identifiée, aucune anomalie d'`include` n'ayant été trouvée. La relecture du chemin
d'initialisation en a donné trois causes, toutes réelles.

**1. Le compteur d'attente n'était jamais remis à zéro.** `cp_equipement_display_init()` attend
que le core ait renseigné le champ caché `type`, en se rappelant toutes les 100 ms, et abandonne
au-delà de 100 cycles. `g_cp_count_selector` était déclaré une fois au chargement du fichier et
seulement incrémenté : il cumulait les cycles de **toutes** les ouvertures d'équipement de la
page. Passé une centaine de cycles cumulés, toute nouvelle ouverture partait directement en
abandon, donc en roue perpétuelle. C'est l'explication la plus probable du symptôme observé, et
elle rend compte de son caractère erratique : il faut plusieurs ouvertures lentes pour
l'atteindre. Le compteur est désormais remis à zéro par le déclencheur `change()` sur `#cp_type`,
à chaque ouverture.

**2. L'abandon était muet.** Le `return` de la branche d'abandon laissait l'icône affichée sans
rien signaler (`// TBC : error impossible d'afficher ...`). Il masque maintenant l'attente et
affiche une alerte `danger` invitant à rouvrir la configuration.

**3. Une erreur d'initialisation sautait le masquage.** Le `hide()` étant la dernière
instruction, toute exception levée par `cp_centrale_display_init()`,
`cp_radiateur_display_init()` ou `cp_zone_display_init()` laissait la page figée sur la roue. Le
masquage est passé dans un `finally` : l'exception continue de remonter, donc reste visible en
console, mais la page redevient utilisable.

Le masquage n'a **pas** été simplement remonté en tête de fonction : c'est l'initialisation qui
masque les panneaux des autres natures (§15), et masquer l'attente avant elle afficherait
brièvement les trois natures en même temps.

Au passage, la branche du type inconnu, jusque-là silencieuse (`// TBC : valeur non supportée`),
affiche une alerte `warning`.

Vérification : les 14 cas de `tests/test_js_display_init.php` sont verts sur la version corrigée,
et 5 d'entre eux échouent sur la version d'avant le lot — les 9 autres, qui portent sur des
comportements inchangés, restent verts. Les tests mesurent donc bien le correctif.

### 13.18 Lot 10 (11/12/2026) : la dérogation temporaire visible dans le widget

Les commandes `confort_temp` / `eco_temp` du lot 7 sont invisibles (`isVisible => 0`) et destinées
aux scénarios et aux interrupteurs Zigbee. Une dérogation était donc déclenchée le plus souvent
**hors du widget**, et celui-ci n'en montrait rien.

**La ligne « Ensuite … » disparaît pendant une dérogation.** Elle n'est alimentée que si le
pilotage vaut `auto`, or `cpPilotageTempChangeTo()` applique le mode comme une demande manuelle. Le
widget affichait « Confort » comme s'il était permanent, sans aucune échéance. Il n'y avait donc
rien à masquer : la nouvelle ligne occupe la place laissée vide.

**Aucune commande nouvelle n'était nécessaire.** Le trigger de fin porte toujours le mode `auto`,
et `execute()` appelle `cpPilotageDerogationCancel()` avant d'appliquer un mode. Le bouton de
retour exécute donc la commande `auto` existante : le trigger disparaît et l'équipement repasse en
automatique, exactement ce qui se serait produit à l'échéance. Ni migration, ni modification
d'`execute()`.

**Le trigger de fin était supprimable à la main.** La liste des triggers du widget parcourait
`trigger_list` sans filtrer la marque `derogation`. Supprimer cette entrée retirait le retour prévu
sans repasser en automatique, laissant l'équipement en manuel sans terme. Elle est désormais exclue
de la liste, puisqu'elle a sa propre ligne et son propre bouton.

Ajouts : `cpPilotageDerogationEnd()` (échéance en cours, ou 0), la substitution `#derogation_text#`,
une ligne d'information et un bouton orange `cp_derogation_cancel` dans les deux widgets. Le libellé
évite le mot « dérogation », propre au plugin : « Jusqu'à 17h, puis automatique ». Au passage, le
séparateur `|` de la liste des triggers était ajouté **avant** le filtrage des entrées invalides, ce
qui pouvait produire un séparateur en trop, et une affectation morte `$v_name =` a été retirée.

Les zones en bénéficient sans rien de plus : `toHtml()` leur renvoie `toHtml_radiateur()`.

**Limite connue.** `toHtml_mobile_radiateur()` contient une copie du bloc des triggers mais n'est
plus appelée : son appel est commenté dans `toHtml()`, qui sert le template mobile depuis
`toHtml_radiateur()`. Elle n'a pas été modifiée ; la remettre en service imposerait d'y reporter le
filtrage.

**Défaut corrigé avant livraison : l'apostrophe du libellé.** La première version comparait le
libellé en JavaScript, `if ('#derogation_text#' == '')`. Une fois la substitution faite, cela
donnait `if ('Jusqu'à 18h32, …' == '')` : l'apostrophe de « Jusqu'à » referme la chaîne, le script
s'interrompt à cette ligne, et **aucun** `hide()` suivant ne s'exécute. Le widget affichait alors
tous ses panneaux, dont « Pilotage Centralisé » et « Pilotage par Zone » sur un équipement qui
n'était ni délesté ni rattaché à une zone. Un seul caractère produisait donc un symptôme sans
ressemblance avec sa cause. Le script teste désormais un drapeau `#derogation_actif#` valant `0` ou
`1`, et jamais le texte (§17.3).

Vérification : 9 cas ajoutés à `test_derogation.php` et 10 contrôles à `test_statique.php`, ces
derniers vérifiés négativement (7 des 8 contrôles d'origine échouent sur la version d'avant le lot,
le huitième étant un simple repère de localisation). Les contrôles de présence ne voyaient pas le
défaut d'apostrophe : la suite `test_js_widget.php` substitue les variables puis passe le script à
`node --check`, et porte sa propre contre-épreuve. Le rendu lui-même se vérifie dans un navigateur,
`toHtml()` ne produisant rien hors contexte web.

### 13.19 Lot 11 (14/12/2026) : les libellés des widgets protégés à la source

Prolongement du défaut rencontré au lot 10 : l'audit a montré que le problème dépassait de loin le
libellé de la dérogation.

**Méthode.** Chaque substitution reçoit tour à tour une valeur contenant une apostrophe, les autres
une valeur neutre, et le script est passé à `node --check`. Le classement par origine, essayé
d'abord, était faux : il ratait `#programme_next_mode#`, dont l'affectation réelle se trouve bien
après son initialisation à vide. Un contrôle empirique vaut mieux qu'une lecture du code quand la
question est « cette valeur atterrit-elle dans une chaîne ? ».

**Résultat.** 18 substitutions du dashboard et 28 du mobile se trouvent à l'intérieur d'une chaîne
JavaScript. La plupart sont des identifiants, des températures ou des valeurs techniques, mais
treize portent du texte traduit : `#cmd_trigger_list#` (qui contient des noms de modes),
`#programme_next_mode#`, `#title_missing_mode#`, `#title_Mode#`, `#title_a_min#`, `#title_Choisir#`
et les sept `#cmd_*_name#`. Les widgets de la centrale sont indemnes, leur seule substitution dans
une chaîne étant `#uid#`.

**Choix.** Plutôt que de protéger ces treize, la règle retenue est uniforme : tout libellé affecté à
une substitution de `toHtml_radiateur()` passe par `cpWidgetText()`, soit 27 affectations, plus le
nom de mode concaténé dans la liste des triggers. Une règle sans exception se tient mieux qu'une
liste à ré-auditer, et elle se vérifie automatiquement (§17.3).

Vérification : 5 cas sur `cpWidgetText()` et 3 contrôles de la règle, éprouvés en neutralisant les
enveloppes sur une copie — les 28 oublis sont alors tous listés.

Laissé de côté sciemment : `#cmd_trigger_list#` sépare ses entrées par `,` et `|`, donc un nom de
mode contenant une virgule casserait le découpage. Les modes étant définis par le plugin, le risque
est théorique.

### 13.20 Lot 12 (14/12/2026) : déclencher une dérogation depuis le widget

Le lot 10 rendait la dérogation visible ; celui-ci permet de la poser, avec une échéance et un mode
de retour choisis.

**Le modèle n'a pas changé.** Le trigger de fin portait déjà son mode : `cpPilotageTempChangeTo()`
lui passait simplement `'auto'` en dur. La méthode accepte désormais `$p_end` et `$p_mode_retour`,
et sans eux le comportement d'origine est conservé — c'est ce dont `confort_temp` et `eco_temp` ont
besoin, puisque personne ne choisit d'heure derrière un interrupteur Zigbee. Ni migration, ni
changement de structure de données.

**L'API était déjà extensible.** `execute()` aiguillait sur `trigger_type` ; une valeur
`trigger_derogation` s'y range, avec `mode`, et optionnellement `trigger_time` et `mode_retour`.

**Le formulaire plutôt que des boutons.** Ajouter « Confort temporaire » et « Eco temporaire » à la
rangée des modes aurait chargé une carte qui occupe déjà trois lignes avec sept modes. Le panneau de
l'horloge accueille les deux formes : deux boutons à gauche choisissent entre « À telle heure »
(changement programmé) et « Jusqu'à telle heure » (dérogation). Cela évite une ligne de sélecteur de
type, et le type actif reste visible. Les étiquettes « Mode » ont été retirées : le sélecteur affiche
déjà « Choisir … », et la place gagnée permet de mettre le mode et le mode de retour sur une ligne,
séparés par « puis ».

Le formulaire propose l'échéance de la prochaine transition du programme, arrondie au quart d'heure
supérieur — mieux vaut dépasser de quelques minutes que raccourcir sous le plancher d'une heure.
Sans programme, rien n'est proposé : `cpProgDerogationEndTime()` rend alors son plafond de 24 h, qui
n'est pas une transition, et le sélecteur garde son défaut, l'heure courante + 1. Le script
n'applique la valeur que si elle figure dans la liste, faute de quoi le sélecteur se retrouverait
vide.

`auto` est retiré des modes proposés en dérogation — c'est le retour, pas la dérogation — et rendu
au mode programmé si l'on rebascule. L'option est détachée et mémorisée, non supprimée, sinon elle
serait perdue jusqu'au rechargement ; et le retrait intervient après la construction du sélecteur de
retour, qui est cloné depuis celui des modes et doit, lui, conserver `auto`.

**Mise en forme.** Les panneaux secondaires sont encadrés d'un liseré gris semi-transparent, visible
sur les deux thèmes là où un noir disparaîtrait sur fond sombre. Trois réglages ont été nécessaires :
`clearfix`, sans quoi le panneau n'englobe pas ses colonnes flottantes et la bordure entoure du vide ;
des marges latérales de 15 px pour compenser celles, négatives, de la `.row` parente sur le dashboard
(et `margin:0` sur le mobile, où le panneau **est** la `.row`) ; et la suppression du `<br>` ouvrant
chaque colonne, remplacé par 6 px de padding, la tuile ayant une hauteur fixe où tout ajout en haut
pousse le bas hors du cadre. Les sélecteurs d'heure passent en `width:auto`, leur contenu étant de
longueur fixe, tandis que les modes gardent un pourcentage, leurs libellés étant longs et variables.

Vérification : 14 cas ajoutés à `test_derogation.php`, dont deux refus (échéance passée, mode de
retour inconnu) qui contrôlent aussi qu'aucun trigger existant n'a été détruit. Le chemin complet a
été éprouvé en conditions réelles sur jeedom-dev, puis le parcours dans l'interface par l'utilisateur.

### 13.21 Lot 13 (14/12/2026) : plus aucun script chargé par un fragment ajax

Signalé par Vincent, qui avait identifié le même défaut dans son plugin `arubaiotmqtt`
(D-2026-11-24-03) : les deux viennent du modèle openmqttgateway, qui a ce défaut.

`desktop/modal/modal.device_list.php` se terminait par un `include_file()` de
`desktop/js/centralepilote.js` et de `core/js/plugin.template.js`, que `desktop/php/centralepilote.php`
charge déjà (lignes 330-331). Or ce fichier n'est pas une fenêtre modale malgré son emplacement :
`refreshDeviceList()` l'injecte dans la page par `$('#device_list').load(…)`.

Le détail qui rend le défaut immédiat : `refreshDeviceList()` est appelé **au chargement de la
page**. Dès la première ouverture, `plugin.template.js` est donc chargé deux fois, et un clic sur
« Configuration » ouvre deux fenêtres superposées. Chaque retour à la liste depuis la fiche d'un
équipement (le bouton flèche porte `onClick="refreshDeviceList();"`) en ajoute une.

Correctif : plus aucun include dans le fragment, et le champ `in_searchEqlogic` remonté dans la page
principale — c'était la seule raison de ce second chargement, le cœur branchant la recherche au
chargement de la page (§18).

À ne pas confondre avec la roue d'attente du lot 9, qui était dans la **fiche** d'un équipement et
venait du compteur d'attente cumulatif. Les deux coexistaient en 1.9.0, ce qui n'aidait pas au
diagnostic.

Vérification : 8 contrôles dans `test_statique.php`, dont 4 échouent sur la version d'avant le lot.
Le reste se voit à l'écran : une seule fenêtre à l'ouverture de la configuration, recherche et clics
sur les cartes inchangés.

### 13.22 Lot 14 (16/12/2026) : icônes recolorées et remises au format

Les icônes étaient en `#3F48CC` (le bleu par défaut de Paint) et faisaient **309x348**, ni
carrées ni à une taille standard : Jeedom les affiche dans un cadre carré, donc déformées ou
recadrées sans contrôle. Elles pesaient 20 à 23 Ko pour un aplat et du blanc.

**Convention retenue : 256x256, `#039BE5`** (Material Light Blue 600, celui d'`arubaiotmqtt`),
PNG en palette, quelques kilo-octets.

Les dessins sont inchangés, seule la couleur l'est. La recolorisation est sélective : les pixels
situés sur l'axe `#3F48CC → blanc` (le fond et son anticrénelage) sont remis sur l'axe de la
nouvelle couleur, les bleus sombres sont réalignés sur la nouvelle teinte à saturation constante,
et le rouge et le vert des pictos de mode sont laissés intacts — un décalage de teinte global les
aurait abîmés.

Le passage au carré ne déforme rien : un fond carré arrondi est reconstruit à la nouvelle couleur,
le dessin y est posé à ses proportions d'origine. Étirer de 309 à 348 aurait transformé les cercles
de mode en ovales.

Les schémas de câblage `desktop/images/fp_*.png` gardent l'ancien bleu : ce sont des illustrations,
pas des icônes, et ils ont leurs propres dimensions.

### 13.23 Lot 15 (16/12/2026) : version 2.0.0-beta

`CP_VERSION` et `plugin_info/info.json` passent ensemble à `2.0.0-beta`.

`version_compare('2.0.0-beta', '2.0.0', '<')` est vrai, comme l'était `2.0.0-dev` : la migration
`centralepilote_update_v_2_0_0()` continue donc de se rejouer à chaque mise à jour, et son
idempotence reste nécessaire jusqu'à la publication de `2.0.0` sans suffixe. Une box déjà en
`2.0.0-dev` voit bien une mise à jour, `version_compare('2.0.0-dev', '2.0.0-beta', '<')` étant vrai
lui aussi.

`info.json` est en CRLF, comme `install.php` (§13.14) : y modifier la version se fait octet à octet,
sous peine de convertir tout le fichier en LF.

### 13.24 Lot 16 (27/12/2026) : version 2.0.0

`CP_VERSION`, `plugin_info/info.json` et le titre du changelog perdent leur suffixe. Aucun autre
changement de code depuis `2.0.0-beta`.

La migration `centralepilote_update_v_2_0_0()` cesse de se rejouer une fois `2.0.0` enregistrée. Ce
cas ne pouvait pas être observé en beta. Vérifié sur jeedom-dev avec un radiateur jetable dont les
commandes `confort_temp` et `eco_temp` étaient supprimées avant chaque passage :

| Version enregistrée avant | Commandes recréées |
|---|---|
| `1.9.0` | oui |
| `2.0.0-beta` | oui |
| `2.0.0` | non, la migration n'est plus jouée |

Les 16 autres équipements sont restés identiques (configuration et identifiants de commandes).

Piège de test : un script qui inclut `install.php` directement trouve `CP_VERSION` non définie. Dans
Jeedom, c'est `plugin::byId()`, appelé par `core/php/jeePlugin.php`, qui la charge. Pour rejouer une
mise à jour, passer par ce point d'entrée :
`php core/php/jeePlugin.php plugin_id=centralepilote function=update callInstallFunction=1`.

### 13.25 Lot 17 (27/12/2026) : le mode réappliqué après un changement de configuration

Ouvre la version `2.0.1-dev` (corrections seules, aucune migration).

Corrige le point 23. `preSaveRadiateur()` mémorise aussi les `fallback_*` et `command_*` d'avant la
sauvegarde. `postSaveRadiateur()` appelle `cpModeReapply()` si l'un d'eux, ou un `support_*`, a changé.

`cpModeReapply()` recalcule le mode réel **sans toucher au pilotage**, dans l'ordre de priorité du §5 :
bypass, zone, programme, mode manuel. Elle ne sauvegarde pas l'équipement, donc pas de boucle.
L'exécution n'est forcée que si la commande **du mode en cours** a changé (autre commutateur) :
modifier la commande d'un autre mode n'envoie rien au radiateur.

L'activation d'un équipement le sauvegarde à nouveau, et `preSave()` remplace alors
`_pre_save_cache`. `postSaveRadiateur()` travaille donc sur une copie locale, sans quoi un mode
décoché en même temps que l'activation passait inaperçu.

Vérifié sur jeedom-dev avec des radiateurs, une zone et des commutateurs virtuels jetables :

| Changement | Avant | Après |
|---|---|---|
| Mode alternatif `eco` → `off`, hors zone et en zone | reste en `eco` | `off` |
| `confort` décoché, radiateur en confort manuel | reste en `confort` | mode alternatif |
| `confort` recoché | reste en mode alternatif | `confort` |
| Autre commutateur | piloté au `cron5` suivant | piloté tout de suite |
| `off` décoché pendant un délestage | non testé | mode alternatif, bypass conservé |

### 13.26 Lot 18 (27/12/2026) : la centrale reste toujours active

Corrige le point 24. `preSaveCentrale()` remet `isEnable` à 1 et l'écrit dans le log (WARNING).
**Pas d'exception** : quand on désactive le plugin, Jeedom désactive et sauvegarde chacun de ses
équipements, centrale comprise. Elle reste donc active en base pendant que le plugin est désactivé ;
ses commandes sont alors sans effet, la classe du plugin n'étant plus chargée.

Une centrale désactivée avant ce lot est réactivée à la mise à jour du plugin, par
`cpCentraleCheckCmd()`.

Vérifié sur jeedom-dev par une désactivation puis une réactivation complètes du plugin : les 16
équipements retrouvent leur activation, leur visibilité, leur configuration et leurs valeurs.

Piège de test : `plugin::setIsEnable()` ne se rejoue pas n'importe comment en ligne de commande.
- La désactivation se termine par la suppression de `/tmp/jeedom/<plugin>`. Si ce dossier appartient à
  un autre compte, `rrmdir()` appelle `sudo` et attend un mot de passe : le plugin reste à moitié
  désactivé. S'il n'existe pas, `getTmpFolder()` le crée et appelle aussi `sudo`. Créer d'abord ce
  dossier sous son propre compte, et limiter la durée (`timeout`).
- Ne pas relancer une désactivation interrompue : elle écraserait `previousIsEnable`, qui sert à
  rétablir les équipements. Mettre `active` à 0 en base, puis réactiver **dans un autre processus**
  (`config` garde sa valeur en cache).
- La réactivation remet le niveau de log du plugin à sa valeur par défaut.

### 13.27 Lot 19 (27/12/2026) : l'interface dit ce qui ne va pas

Corrige le point 25.

| Sujet | Correction |
|---|---|
| Assistant de sélection | Pour un champ dont la clé contient `temperature`, la commande **remplace** la valeur. Pour les `statut_*`, qui sont des expressions, elle s'insère toujours au curseur. |
| Nom vide | `save()` est surchargée et refuse avec un message court. Vaut pour la création, le renommage et tout appel par le code. |
| Programme par défaut | Avertissement au clic sur « Sauvegarder », sans appel au serveur. La saisie reste à l'écran et peut être dupliquée. Le refus côté serveur (point 5) est conservé. |
| Modes sans commande | Bandeau en tête de la configuration du radiateur : modes supportés dont la commande est vide ou incomplète (`#a# && `). Calculé à l'ouverture de l'équipement, donc aussi après une sauvegarde. |
| Bouton « Supprimer » | Caché dans la fenêtre « Configuration avancée » du cœur quand la centrale est affichée, par la feuille de style `cp_style_centrale` activée via son attribut `media`. Elle est dans la page du plugin et disparaît avec elle. |

Limite du dernier point : la même fenêtre ouverte depuis le dashboard ou l'analyse des équipements
garde son bouton, le code du plugin n'y étant pas chargé. La suppression reste refusée (§13.13).

### 13.28 Lot 20 (27/12/2026) : un nombre est une température, pas une commande

Corrige le point 26, trouvé lors de la revue de code du 27/12/2026.

`cpEqGetTemperatureCible()` teste d'abord si la valeur est un nombre (point ou virgule). Sinon, elle
doit être une référence `#id#`, résolue par `cpCmdInfoFromRef()`, qui **refuse les commandes action** :
`execCmd()` lit une info mais exécute une action. `cpEqGetTemperatureActuelle()` et
`cpEqGetTemperatureActuelleCmdId()` passent par la même méthode.

Au passage, une commande info valant `0` donne bien 0 °C : sous PHP 7, `0 == ''` est vrai et la valeur
de la centrale la remplaçait.

**Règle : ne jamais appeler `execCmd()` sur une commande choisie par l'utilisateur sans avoir vérifié
son type.**

### 13.29 Lot 21 (28/12/2026) : un ordre refusé est retenté

Corrige le point 27. `cpModeDemande()`, extraite de `cpModeReapply()`, donne le mode que
l'équipement devrait avoir maintenant (bypass, zone, programme, puis manuel).

| Où | Ce qui change |
|---|---|
| `cpRefresh()` (`cron5` et commande `refresh`) | Si le mode demandé, après repli, diffère du mode enregistré, il est appliqué, et la comparaison aux statuts est sautée : elle remettrait l'ancien mode. |
| `cpPilotageChangeTo()` | Une demande **manuelle** du pilotage déjà en cours appelle `cpModeReapply()`. Rien n'est envoyé si le mode est déjà le bon, donc un scénario qui répète le même ordre ne génère pas de trafic. |
| `cpEchecLog()` | Un échec est retenté toutes les 5 minutes : la même erreur n'est signalée qu'une fois, puis en DEBUG. Le retour à la normale est signalé en INFO. Le dernier échec est gardé dans le cache de l'équipement. |
| `cpModeAlternative()` | Le repli implicite passe d'INFO à DEBUG, la méthode étant appelée à chaque contrôle. Le mode demandé est indiqué dans le message du changement effectif. |

Vérifié sur jeedom-dev avec un commutateur désactivé puis réactivé : manuel, bouton de nouveau
appuyé, délestage, radiateur d'une zone. Sur les 8 radiateurs actifs du banc, le mode attendu est
égal au mode en cours : la mise à jour ne provoque aucun changement.

Limite : un ordre accepté par Jeedom mais perdu en route n'est vu que si le radiateur a des
expressions de statut (`cpRefresh()` compare alors l'état réel, comme avant).

### 13.30 Lot 22 (29/12/2026) : zones désactivées, fenêtres ouvertes, dérogation

Corrige le point 28.

| Cas | Comportement |
|---|---|
| Activation d'un radiateur ou d'une zone | `cpBypassSynchro()` aligne d'abord le bypass sur l'état de la centrale, **aussi pour un radiateur en zone**. |
| Zone désactivée | Ses radiateurs restent actifs. Ils gardent leur mode, en manuel, avec une dérogation qui se termine en **hors-gel** environ 5 minutes plus tard. Leurs commandes et le délestage refonctionnent. Leurs anciens triggers sont retirés. La zone les reprend quand elle est réactivée. |
| Centrale à `normal`, fenêtre ouverte | Le radiateur reste éteint jusqu'à `window_close`. Une fenêtre ouverte avant ou pendant un délestage est mémorisée (`fenetre_ouverte`) et appliquée à sa sortie, sans temporisation. `window_status` reste à `open`. |
| Fin de dérogation et trigger à la même minute | Les deux sont gardés (§5.4). |

**Choix de Vincent** : hors-gel plutôt que reprendre l'ancien pilotage du radiateur, que personne n'a
plus en tête. Désactiver aussi les radiateurs a été écarté : cela ne les éteint pas, et les met hors
de portée du délestage.

**La dérogation est une idée de Vincent**, à la place d'un passage direct en hors-gel au `cron5`. Le
changement à venir est visible tout de suite sur le widget (« Jusqu'à 12h15, puis Hors-Gel »), le
bouton orange l'avance, et choisir un autre mode l'annule. L'info-bulle de ce bouton nomme maintenant
le mode de retour quand ce n'est pas `auto`.

Aucun ordre n'est envoyé à la sauvegarde de la zone : désactiver le plugin désactive aussi les zones.
Pour la même raison, le message Jeedom part du `cron5` suivant (`cpZoneDesactiveeCheck()`), qui ne
tourne pas quand le plugin est désactivé. `zone_desactivee` vaut 1 quand le radiateur est repris, 2
quand l'utilisateur est prévenu. Vérifié par un cycle complet de désactivation et réactivation du
plugin : aucun ordre à la désactivation, même état après.

Radiateur en délestage ou fenêtre ouverte : pas de dérogation, le hors-gel est mémorisé et appliqué à
la sortie du bypass.

Conséquence à la mise à jour : si une zone était déjà désactivée, `cpZoneDesactiveeCheck()` reprend
ses radiateurs actifs au premier `cron5`, de la même façon.

Limite : pendant un délestage en éco ou en hors-gel, une fenêtre ouverte n'éteint pas le radiateur, le
délestage restant prioritaire (§5).

### 13.31 Lot 23 (29/12/2026) : les derniers défauts d'interface de la revue

Corrige le point 29, et termine la revue de code du 27/12/2026 (points 26 à 29).

| Sujet | Correction |
|---|---|
| Noms de programme | `cpProgNomValide()` remplace `"` `;` `\|` `\` par `'` `,` `-` `/`, à l'enregistrement et dans `cpProgValueList()` pour les noms déjà enregistrés. |
| « Auto » dans le panneau horloge | Le bloc qui retire et remet l'option était **dans** le `if (p_derog)` : son `else` ne pouvait pas s'exécuter. Il en est sorti, dans les deux widgets. |
| Choix d'un équipement natif | Le champ n'est modifié qu'au choix ou à la validation. Sans équipement actuel dans la liste, « Choisir ... » est affiché au lieu du premier équipement. |
| Programme supprimé | `cpPilotageProgDemande()` garde le programme en cours, avec un WARNING et un message Jeedom. **Choix de Vincent** : un scénario périmé ne doit pas changer le chauffage. Les appels internes à `cpPilotageProgSelect()` gardent le repli sur le programme par défaut. |

### 13.32 Lot 24 (29/12/2026) : version 2.0.1-beta

`CP_VERSION`, `plugin_info/info.json` et le titre du changelog passent à `2.0.1-beta`. Contenu : lots 17
à 23. Aucune migration. À la mise à jour, deux effets à connaître :

- une centrale désactivée est réactivée (§13.26) ;
- les radiateurs actifs d'une zone désactivée passent en hors-gel après quelques minutes (§13.30).

À vérifier sur du matériel réel avant la 2.0.1 : les lots 17, 21 et 22 changent le moment où les ordres
partent, et n'ont été testés que sur des commutateurs virtuels.

### 13.33 Lot 25 (29/12/2026) : compatibilité PHP 8, ouverture de la 2.0.2

Ouvre la version `2.0.2-dev`, pour que `dev` ne porte pas le numéro d'une version déjà taguée. Aucune
migration. Corrige le point 30.

| Sujet | Choix |
|---|---|
| Heure reçue de l'extérieur | `cpTimestampLire()` rend le timestamp, `0` si rien n'est demandé, `false` si la valeur est illisible. À utiliser avant tout `date()` sur une valeur de scénario ou de widget. |
| Dérogation | Heure illisible : WARNING, et fin calculée d'après le programme. L'heure est lue **avant** d'appliquer le mode. |
| Changement programmé | Heure absente ou illisible : WARNING, rien n'est programmé. PHP 7.4 posait un trigger sans date valable. |
| `cpPilotageRemoveTrigger()` | `is_array()` au lieu de `sizeof()`, qui refuse un texte en PHP 8. Protection seulement : Jeedom rend déjà la valeur par défaut pour une clé vide. |

**Contrôle sous PHP 8.3** (version 2.0.1-beta, hors Jeedom) : syntaxe des 38 fichiers, suites de tests sans
avertissement, analyse PHPStan de niveau 5 avec le cœur 4.6.1, sans régression entre 7.4 et 8.3. **Non
couvert** : un vrai Jeedom sous PHP 8 (widgets, base, mise à jour du plugin).

### 13.34 Lot 26 (31/12/2026) : programme d'un radiateur dupliqué

Corrige le point 31, trouvé en copiant les équipements de jeedom-dev sur un Raspberry Pi.
`cpPilotageProgInit()` remplace le `cpPilotageProgSelect(0)` des deux méthodes `cp...ChangeToEnable()` :
les commandes vides sont remplies avec le programme de la configuration, ou le programme par défaut s'il
n'existe pas.

**Vrai Jeedom sous PHP 8** : la 2.0.1-beta a été essayée sur un Raspberry Pi 4 (Debian 12, PHP 8.2.37,
Jeedom 4.6.3) avec 8 radiateurs, une zone et des commutateurs virtuels. Ordres, zone, délestage et sortie
retardée, fenêtre ouverte, dérogation et mode auto sont corrects, sans avertissement PHP ; écrans vérifiés
par Vincent.

### 13.35 Lot 27 (31/12/2026) : duplication d'une zone

Corrige le point 32. `preSaveZone()` reconnaît une copie comme `preSaveRadiateur()` : id vide mais
`nature_fil_pilote` déjà remplie.

| Sujet | Choix |
|---|---|
| Conservé | Modes supportés, pilotage, programme, températures de référence. |
| Vidé | Commande de température, déclencheurs, délestage en cours. |
| Activation | Copie désactivée (**choix de Vincent**), avec un WARNING. À l'activation, `cpPilotageProgInit()` remplit les commandes de programme (§13.34). |
| Radiateurs | Ils restent dans la zone d'origine : la copie n'en a aucun. |

## 14. Tests automatisés

### 14.1 Lancer les tests

```
cd /var/www/html/plugins/centralepilote
php tests/run_all.php
```

Aucune dépendance : ni Jeedom, ni base de données, ni réseau. Les tests peuvent donc être lancés
sur jeedom-dev comme sur un poste de développement, avant chaque commit. Le code de retour vaut 0
si tout passe, 1 sinon. Pour ne lancer qu'une suite :

```
php tests/test_prog_next_mode.php
```

### 14.2 Principe

Les méthodes testées sont **extraites telles quelles du fichier source** par
`tests/harness.php` (`cp_extract_methods()`), puis injectées dans une classe bouchon qui ne fournit
que les dépendances nécessaires (`cp_build_class()`). C'est le code réellement livré qui est
exécuté, pas une copie.

L'extraction s'appuie sur la convention d'indentation du fichier : une méthode se termine par une
ligne contenant exactement quatre espaces puis `}`. Si cette convention change, l'extraction lève
une exception explicite plutôt que de tester un code tronqué.

Chaque suite s'exécute dans son propre processus, car toutes définissent une classe `centralepilote`
et une classe ne peut être déclarée qu'une fois par processus. C'est le rôle de `run_all.php`.

### 14.3 Les suites

| Fichier | Couvre | Points |
|---|---|---|
| `test_prog_next_mode.php` | `cpProgNextModeFromClockTick()` : alternance horaire, changement au-delà de 125 h, programme uniforme, passage de minuit et de dimanche à lundi, mode demi-heure, jour renseigné ou non, agenda vide | 7, 18 |
| `test_mode_alternative.php` | `cpModeAlternative()` : repli configuré, repli non supporté, mode supporté le plus proche, aucun mode supporté | 17 |
| `test_virtual_cmd.php` | `cpVirtualCmdCheck()` et `cpExecuteVirtualCmd()` : syntaxe, commande absente, type info, équipement désactivé ou absent, exception et `Error` à l'exécution, et surtout qu'une expression invalide n'exécute **rien** | 17 (C2) |
| `test_mode_code.php` | `cpModeGetFromCmd()` et `cpModeGetCodeFromName()` : priorité de `mode_code`, repli sur `etat`, équipement neuf, langue changée avec et sans `mode_code` | 4, 16 |
| `test_triggers.php` | `cpEqClockTriggerTick()` : trigger échu, à venir, `time` absent, `mode` absent, type inconnu, valeur non tabulaire | C23 |
| `test_prog_next_change_time.php` | `cpProgNextChangeTime()` et `cpProgDerogationEndTime()` : transitions proches, lointaines, absentes, créneaux identiques ignorés, passages de minuit et de dimanche à lundi, mode demi-heure, passage à l'heure d'été, encadrement 1 h / 24 h, compatibilité de `cpProgNextModeFromClockTick()` sans le nouveau paramètre | lot 7 |
| `test_derogation.php` | `cpPilotageTempChangeTo()`, `cpPilotageDerogationCancel()` et `cpEqClockTriggerTick()` avec dérogation : ordre des appels, remplacement, refus sans effet de bord (dérogation existante intacte), conservation des triggers ordinaires, annulation par un trigger ordinaire ; échéance et mode de retour choisis, refus d'une échéance passée ou d'un mode de retour inconnu ; `cpPilotageDerogationEnd()` : liste absente ou corrompue, triggers ordinaires seuls, dérogation seule ou mêlée à d'autres, date absente ou mal formée, cohérence avec la pose et l'annulation | lot 7, 21, 30 |
| `test_mode_reapply.php` | `cpModeReapply()` : mode retenu en manuel, auto, zone, délestage et fenêtre ouverte, zone absente ou sans mode, équipement désactivé ; `postSaveRadiateur()` : ce qui déclenche ou non une réapplication, forçage réservé à la commande du mode en cours, activation simultanée | 23 |
| `test_centrale_active.php` | `preSaveCentrale()` : désactivation annulée avec un avertissement, sans exception ; `cpCentraleCheckCmd()` : centrale désactivée en base réactivée, pas de sauvegarde inutile sinon | 24 |
| `test_js_interface.php` | JavaScript sous node avec un faux DOM : l'assistant remplace une température et insère dans un statut ; `cp_modes_sans_commande()` ; sauvegarde du programme par défaut refusée ; « Auto » dans le panneau horloge des deux widgets ; choix, validation et annulation d'un équipement natif. Suite ignorée si `node` est absent. | 25 |
| `test_temperature.php` | `cpEqGetTemperatureCible()` : nombre jamais pris pour un id, virgule, commande info, valeur 0, sans valeur, supprimée ; `cpEqGetTemperatureActuelle()` ; une commande action n'est jamais exécutée | 26 |
| `test_ordre_perdu.php` | `cpRefresh()` : nouvelle tentative d'un ordre non exécuté, avec ou sans statut, sans réappliquer l'ancien mode ; `cpPilotageChangeTo()` : demande manuelle répétée | 27 |
| `test_bypass_zone.php` | Fenêtre ouverte avant ou pendant un délestage, fermeture, temporisation ; zone désactivée : mode gardé, dérogation vers hors-gel, message différé et unique, triggers retirés, radiateur délesté ; fin de dérogation et trigger à la même minute ; heure de trigger illisible, retrait dans une liste absente | 28, 30 |
| `test_programme.php` | `cpProgNomValide()`, `cpProgValueList()` et `cpProgSave()` : caractères remplacés, un élément par programme ; `cpPilotageProgDemande()` : programme inexistant, programme gardé et message ; `cpPilotageProgInit()` : programme de la première activation | 29, 31 |
| `test_copie_zone.php` | `preSaveZone()` : zone dupliquée (réglages conservés, états vidés, désactivée), zone neuve, zone existante | 32 |
| `test_js_save_eqlogic.php` | `saveEqLogic()` (JavaScript, exécuté sous node avec un faux DOM) : champs gardés et retirés pour chacune des trois natures, clé commune homonyme d'un champ d'un panneau étranger, type inconnu sans effet. Suite ignorée si `node` est absent. | 19, §15 |
| `test_js_display_init.php` | `cp_equipement_display_init()` (JavaScript sous node avec un faux DOM) : masquage de `cp_panel_waiting` pour les trois natures, pour un type inconnu, à l'abandon sur compteur, et **même quand l'initialisation lève une erreur** ; attente conservée tant que l'équipement n'est pas chargé ; remise à zéro du compteur à chaque ouverture. Suite ignorée si `node` est absent. | 20, §16 |
| `test_js_widget.php` | `cpWidgetText()` (apostrophe, guillemet, antislash, texte ordinaire, chaîne vide) ; la règle « tout libellé affecté à une substitution de `toHtml_radiateur()` passe par `cpWidgetText()` » vérifiée sur le source. Le script des deux widgets reste syntaxiquement valide une fois les substitutions `#...#` remplacées, avec un libellé contenant une apostrophe. Porte sa propre contre-épreuve : le contrôle doit échouer si l'on rétablit la comparaison sur le libellé traduit. Suite ignorée si `node` est absent. | 21, §17.3 |
| `test_statique.php` | Contrôles sur les sources : syntaxe de tous les fichiers PHP, `CP_VERSION` égal à `info.json`, `en_US.json` décodable et clés préfixées, et garde-fous contre le retour des défauts corrigés (`version_compare`, `!= 1` dans `cpCmdHide`, `is_numeric` avant `round`, `temp_ref_*`, `$p_force_exit`, refus de suppression de la centrale, absence de `cron15` et du raccourci `tick`, aucune ligne de code morte en `//`, aucune clé de configuration en double dans la page, tout panneau déclaré dans `g_cp_nature_panels`, dérogation présente et annulable dans les deux widgets, fin de dérogation exclue de la liste des triggers, libellés traduits sous la clé du fichier qui les émet, script testant un drapeau et non un libellé traduit, aucun script chargé par un fragment ajax) | 5, 8, 9, 11, 12, 13, 14, 19, 21, C21-C24 |

Total : 279 tests répartis en 19 suites.

Le bouchon de `test_prog_next_change_time.php` redéclare `CP_DEROGATION_DUREE_MIN` / `_MAX` : les
modifier dans la classe impose de les modifier aussi dans le test.

### 14.4 Ce que les tests ne couvrent pas

Ils valident la logique métier isolée, pas l'intégration avec Jeedom. Restent à vérifier à la main
sur le banc (§12) : les enchaînements de bypass et de délestage, la propagation par les zones, les
temporisations de sortie, le rendu des widgets, et les écrans de configuration. Les scénarios
correspondants sont décrits aux §12.2, §13.2, §13.5, §13.7, §13.9 et §13.12.

### 14.5 Ajouter une suite

Créer `tests/test_<sujet>.php` : `run_all.php` le détecte automatiquement (`glob` sur `test_*.php`).
Le squelette tient en trois lignes : `require_once __DIR__.'/harness.php';`, puis `cp_build_class()`
avec les bouchons nécessaires et la liste des méthodes à extraire, puis les appels à
`cp_test::eq()` / `cp_test::ok()`. Terminer par `exit(cp_test::bilan());`.

## 15. Page de configuration : trois natures dans un seul DOM

La page d'un équipement contient les champs des **trois natures** (radiateur, zone, centrale) :
les panneaux des autres natures sont simplement masqués en CSS, mais ils restent dans le DOM.

Deux comportements du cœur en découlent :

- `getJeeValues()` (`core/dom/dom.utils.js`) ramasse **tous** les `.eqLogicAttr` de la page,
  sans filtre de visibilité. Deux champs de même `data-l2key` sont empilés dans un **tableau**,
  et la valeur devient inexploitable.
- `utils::a2o()` applique la configuration **clé par clé** : une clé absente du tableau envoyé
  **garde sa valeur en base** au lieu d'être supprimée. Filtrer est donc sans danger pour les
  clés internes (`pilotage`, `trigger_list`, `prog_list`…), qui ne sont pas dans la page — mais
  un champ filtré par erreur n'est jamais enregistré, et sans message.

### 15.1 Structure des panneaux

| Emplacement | Clés | Natures |
|---|---|---|
| hors panneau | `type`, `notes` | les trois |
| `cp_panel_radiateur` | nature fil-pilote, liens, `command_*`, `statut_*`, `fallback_*`, consignes `radiateur_*`, `puissance`, `zone` | radiateur |
| `cp_panel_radiateur_zone` | `support_*`, `temperature`, `delestage_sortie_delai` | radiateur + zone |
| `cp_panel_zone` | consignes `zone_temperature_*` | zone |
| `cp_panel_centrale` | `temperature_externe`, consignes `temperature_*` | centrale |

Les champs de catégorie utilisent `data-l1key="category"` : ils sont hors du périmètre de
`saveEqLogic()`, qui ne touche que `configuration`.

### 15.2 Règle de filtrage

`saveEqLogic()` (`desktop/js/centralepilote.js`) déclare, dans `g_cp_nature_panels`, les
panneaux appartenant à chaque nature. Il retire ensuite de `configuration` les clés qui
n'apparaissent **que** dans des panneaux d'une autre nature.

La condition « que » importe : un champ commun reste enregistré même si la même clé apparaît
aussi dans un panneau étranger. Le filtrage ne peut donc pas supprimer par erreur un champ
partagé.

**Pour ajouter un champ**, il suffit de le placer dans le bon panneau — il n'y a aucune liste
à mettre à jour. Deux règles à respecter :

1. un champ spécifique à une nature va dans le panneau de cette nature ;
2. une clé `data-l2key` ne doit jamais apparaître deux fois dans la page.

Les deux sont vérifiées par `tests/test_statique.php`, suite « Page de configuration :
filtrage par panneau ». Un nouveau panneau doit être ajouté à `g_cp_nature_panels`, sinon le
test échoue.

## 16. Icône d'attente de la page de configuration

La page de configuration affiche un panneau d'attente (`cp_panel_waiting`, dans
`desktop/php/centralepilote.php`) tant que l'équipement n'est pas chargé et son affichage
initialisé : les trois natures partagent un seul DOM (§15), donc la page n'est présentable
qu'une fois masqués les panneaux des autres natures.

Déroulement :

1. le core Jeedom charge l'équipement et renseigne le champ caché `type` ;
2. le `change()` sur `#cp_type` remet `g_cp_count_selector` à zéro et programme
   `cp_equipement_display_init()` à 100 ms ;
3. celle-ci attend que `type` soit renseigné, en se rappelant toutes les 100 ms, jusqu'à
   100 fois (10 s) ;
4. elle appelle l'initialisation propre à la nature, puis masque l'attente dans un `finally`.

**Règle : toute sortie de `cp_equipement_display_init()` doit masquer `cp_panel_waiting`**, sauf
celle qui reprogramme un rappel. Une sortie qui l'oublie ne produit aucun message d'erreur mais
une page définitivement figée sur la roue d'attente — le symptôme le plus coûteux à diagnostiquer,
puisque rien ne le signale ni dans l'interface ni dans les logs.

C'est la raison du `finally` plutôt qu'un `hide()` en fin de fonction, et la raison pour laquelle
le compteur d'attente doit être remis à zéro à chaque ouverture et non seulement incrémenté
(§13.17). Les sorties et la remise à zéro sont couvertes par `tests/test_js_display_init.php`.

## 17. Widget : la dérogation temporaire

Une dérogation est un mode appliqué comme une demande manuelle, plus un trigger de retour à
l'échéance, portant la marque `derogation` (§13.14). Ce n'est donc pas un mode de plus : aucun
bouton ne lui correspond dans la rangée des modes, et le bouton allumé pendant une dérogation est
celui du mode appliqué.

Le trigger de fin porte le mode à appliquer à l'échéance, qui n'est pas forcément `auto` (§13.20).

### 17.1 Ce que le widget affiche

- `cpPilotageDerogationEnd(&$p_mode_retour)` donne l'échéance et le mode de retour, ou 0 et `''`.
  La date du trigger étant au format `Y-m-d-H-i`, la précision est la minute.
- `#derogation_text#` porte « Jusqu'à 17h, puis Auto » pour la carte, `#derogation_ligne#` la même
  chose précédée du mode en cours pour le panneau, qui n'affiche pas l'état. Le jour est ajouté
  quand l'échéance n'est pas aujourd'hui, une dérogation pouvant courir jusqu'à 24 h.
- `#derogation_actif#` vaut `0` ou `1` : c'est **lui** que le script teste, jamais le texte (§17.2).
- Le bouton exécute `#derogation_retour_cmd_id#`, la commande du mode de retour mémorisé. **Ne pas
  lui substituer une commande d'annulation dédiée** : `cpPilotageDerogationCancel()` seule retire le
  trigger sans changer le mode, et laisserait l'équipement en manuel sans terme.
- La fin de dérogation est exclue de la liste des triggers, pour la même raison : l'y supprimer
  aurait retiré l'échéance sans appliquer le retour. Elle figure en tête du panneau, avec l'icône du
  retour et non une corbeille, parce que ce n'est pas une suppression mais une exécution anticipée.
- Le bouton vit dans un conteneur `cp_derogation_box` de type bloc, et c'est ce conteneur que le
  script affiche ou masque. Il donne au bouton sa propre ligne dans la colonne, et ne laisse aucune
  place vide en l'absence de dérogation. `cp_delestage_exit`, lui, partage sa ligne avec le bouton
  fenêtre : ajouté de la même façon, le bouton de retour se serait retrouvé à côté de celui-ci.

Pendant un délestage, le JS retire tous les boutons de la zone sauf la sortie de délestage : le
bouton de retour disparaît donc, ce qui est cohérent, `cpPilotageTempChangeTo()` refusant une
dérogation sur un équipement délesté.

### 17.2 Priorité entre une dérogation et un changement programmé

Si un trigger ordinaire tombe pendant une dérogation, il s'applique **et met fin à la dérogation**
(`cpEqClockTriggerTick()`). Une dérogation jusqu'à 13h30 avec un changement programmé à 13h15 se
termine donc à 13h15.

Ce n'est pas un effet de bord toléré mais la seule règle cohérente : sans elle, le retour de
dérogation se déclencherait à 13h30 et écraserait, un quart d'heure plus tard, le mode que
l'utilisateur venait d'obtenir par sa programmation. **Le prochain événement programmé reprend la
main.**

Deux variantes ont été écartées. Supprimer les triggers intermédiaires à la pose d'une dérogation
détruirait un réglage délibéré au profit d'un geste passager. Refuser une programmation pendant une
dérogation inverserait la hiérarchie, l'exception bloquant le réglage de fond. Les deux ajoutent des
cas limites (trigger posé par un scénario, dérogation posée alors qu'un trigger existe) pour une
situation rare. Le lot 12 répond autrement : les deux figurent désormais dans la même liste, donc le
conflit est visible et l'utilisateur arbitre.

Les contrôles sont dans `tests/test_statique.php`, suite « Widget : dérogation temporaire visible et
annulable », et la logique dans `tests/test_derogation.php`.

### 17.3 Libellés traduits et JavaScript

Les substitutions `#...#` sont faites par `str_replace()`, sans aucun échappement : la valeur est
insérée telle quelle, dans du HTML comme dans du JavaScript. Un libellé traduit placé entre
apostrophes dans le script devient donc dangereux dès qu'il contient une apostrophe, ce qui est
courant en français.

Le symptôme ne ressemble pas à la cause : le script s'arrête à la ligne fautive, donc tous les
`hide()` qui suivent sont sautés et le widget affiche des panneaux sans rapport, comme s'il était
délesté ou rattaché à une zone.

**Règle : dans le script d'un widget, ne jamais comparer ni affecter un libellé traduit. Prévoir une
substitution séparée portant un drapeau ou une valeur sûre, et réserver le texte au HTML**, où une
apostrophe est inoffensive.

**La protection est posée à la source.** `cpWidgetText()` remplace `\`, `'` et `"` par leur entité
HTML, et **tout libellé affecté à une substitution dans `toHtml_radiateur()` passe par elle**. Cette
règle uniforme a été préférée à la liste des substitutions qui finissent dans une chaîne
JavaScript : cette liste comptait treize entrées, imposait un audit à chaque ajout, et la moindre
omission restait silencieuse jusqu'au prochain widget mort.

L'entité convient aux deux contextes : dans le HTML le navigateur l'affiche comme une apostrophe, et
dans une chaîne JavaScript elle ne contient aucun caractère de délimitation, `.html()` la restituant
correctement. Sa limite est qu'un libellé injecté par `.text()` afficherait l'entité telle quelle —
dégradation visible, mais sans commune mesure avec un script interrompu.

`tests/test_js_widget.php` vérifie la règle sur le source et éprouve `cpWidgetText()` lui-même.

## 18. Fragments rechargés en ajax

La liste des équipements de la page du plugin est un fragment, `desktop/modal/modal.device_list.php`,
injecté par `refreshDeviceList()` (`$('#device_list').load(…)`). Malgré son emplacement dans
`desktop/modal/`, ce n'est pas une fenêtre modale.

**Règle : un fragment rechargé en ajax ne doit charger aucun script.**

`core/js/plugin.template.js` protège son objet par `if (!jeeFrontEnd.pluginTemplate)`, mais `init()`
et surtout `document.getElementById('div_pageContainer').addEventListener('click', …)` sont en
dehors de cette garde. Chaque chargement ajoute donc un écouteur de clic de plus sur le conteneur de
page, et un clic sur « Configuration » (`data-action="gotoPluginConf"`) ouvre autant de fenêtres
`jee_modal` superposées : l'attente ne se termine jamais.

Le JS du plugin ne vaut pas mieux : `$("#cp_type").change(…)` n'est protégé par aucun `.off()`.

Le champ `in_searchEqlogic` vit dans la page principale, et non dans le fragment : c'était la seule
raison d'y charger le script, le cœur branchant la recherche au chargement de la page. Le filtrage
porte malgré tout sur les cartes injectées ensuite, le cœur relisant le DOM à chaque frappe.

Limite assumée : le mode d'affichage « en tableau » du cœur ne s'applique qu'aux cartes présentes au
chargement de la page.

`desktop/js/modal_programmation.js`, chargé par l'autre fragment, est sans danger : tous ses
écouteurs sont posés en `.off('click').on('click', …)`, donc ils se remplacent au lieu de
s'accumuler. C'est précisément la protection qui manque à `plugin.template.js`.

Les contrôles sont dans `tests/test_statique.php`, suite « Fragments ajax : aucun script rechargé ».
