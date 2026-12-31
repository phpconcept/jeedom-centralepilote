# Plug-In Jeedom Centrale Fil-Pilote (centralepilote)

Ce plugin apporte une centrale de programmation pour envoyer les ordres "fil-pilote" (Confort, Eco, Hors-Gel, ...) aux radiateurs supportant cette fonction et équipés des contacteurs connectés nécessaires.
Le plugin ne pilote pas des contacteurs connectés spécifiques, mais utilise une notion inspirée du plugin virtuel pour utiliser tout type de contacteurs (Zigbee, WiFi, Z-wave, EnOcean, ...) déjà gérés par Jeedom.


### Comprendre le fonctionnement d'un "Fil-Pilote"

En attendant une description dans cette page, vous pouvez aller voir : https://fr.wikipedia.org/wiki/Chauffage_%C3%A9lectrique#Fil_pilote

### Créer un Radiateur "Fil-Pilote"

Lors de la création d'un équipement de type "Radiateur", il va falloir indiquer comment est réalisé la fonction de fil-pilote pour ce radiateur. Autrement dit quels contacteurs sont utilisés pour envoyer les ordres fil-pilote au radiateur.
Le plugin offre actuellement 5 possibilités :
- La première permet de reconnaitre certains objets qui sont nativement "fil-pilote", il y a alors rien d'autre à faire que les sélectionner,
- Les 3 suivantes sont à base de contacteurs simples on/off, il faut alors choisir les bons contacteurs en fonction des schémas proposés,
- La 4ème est à base d'objets virtuels, et permet (normalement) de couvrir tous les autres cas d'objets connectés permettant d'envoyer une commande fil-pilote sans être des contacteurs simples.

- Constitution d'un fil-pilote avec un contacteur natif

Le plugin va automatiquemnet reconnaitre certains objets qui sont nativement fil pilote (comme le NodOn SIN-4-FP-21 par exemple) et les proposer dans une liste déroulante.
Si vous utiliser un type d'objet non reconnu, faites le nous savoir pour que nous puissions l'inclure, et utiliser le mode "vituel" en attendant. 

- Constitution du fil-pilote par deux commutateurs

Cette méthode permet de supporter les 4 modes : Confort, Eco, Hors-Gel et Off (délestage).
Il faut simplement configurer les noms des commutateurs utilisés.

![Programmation](docs/images/config_radiateur_1.png)

- Constitution du fil-pilote par un seul commutateur - mode Confort/Off

Lorsqu'un seul commutateur on/off est utilisé, alors seuls deux modes sont supportés. Les modes supportés, dépendent du sens dans lequel la diode de redressement a été branchée.
Pour supporter les modes Confort/Off, il faut que la diode laisse passer dans le sens contacteur vers radiateur.

![Programmation](docs/images/config_radiateur_2.png)

- Constitution du fil-pilote par un seul commutateur - mode Confort/Hors-Gel

Ce cas est similaire au précédent, mais la diode est inversée, ce qui fait que les modes supportés sont différents.

![Programmation](docs/images/config_radiateur_3.png)

- Constitution du fil-pilote par commandes virtuelles

Dans cette configuration, plus complexe, vous allez indiquer pour chaque mode que vous voulez supporter, les commandes à faire sur des équipements connectés, pour réaliser la commande fil-pilote.
Et vous allez aussi indiquer comment récupérer l'état des équipements connectés pour calculer le mode actuel du radiateur (à noter que ce champ peut être vide, car certains équipements ne savent pas retourner leur état).

Exemple pour le mode Confort :
![Programmation](docs/images/config_radiateur_4.png)

Explications de l'exemple : lorsque vous allez commander au radiateur de passer en mode "Confort", le plugin va automatiquement exécuter les commandes "Off" sur l'équipement "ContacteurA" et l'équipement "ContacteurB". Et de même lorsque vous allez demander à voir l'état du radiateur, le plugin va calculer celui-ci en lisant l'information "Etat" des deux contacteurs.

### Créer une Zone "Fil-Pilote"

Une "Zone" est simplement un regroupement de plusieurs radiateurs que vous voulez piloter en même temps. Cela peut par exemple être l'ensemble des radiateurs d'une même pièce. Ainsi si vous voulez passer la pièce en mode "Eco" vous pouvez le faire directement sans avoir à le faire pour chaque radiateur de la pièce.
Comme un radiateur, vous pouvez décider quelles commandes sont supportées ou non. Si vous choisissez un mode non supporté par l'un des radiateur de la zone, alors celui-ci utilisera le mode alternatif que vous avez configuré ou celui par défaut.

Une fois la zone créée, c'est au niveau des radiateurs que vous allez indiquer s'ils sont dans une zone ou non. Si le radiateur est dans une zone, il ne peut alors plus être commandé directement. 

### Affichage d'un radiateur ou d'une zone

Par défaut le plugin utilise des widget customizés, mais une option globale du plugin permet de repasser en plugin standard.

#### Description générale du Widget Custom

![Widget custom](docs/images/radiateur_show_3.png) ![Widget custom](docs/images/radiateur_show_4.png)

La première ligne contient les boutons de commandes des modes, avec comme dernier bouton 'auto'. Le bouton du pilotage actif est en vert.

Le bouton 'auto' permet de mettre le radiateur en mode de programmation automatique. Lorsque le radiateur est en pilotage 'auto' le bouton est en vert, le mode actif est en vert. Pour sortir du pilotage 'auto' il faut simplement choisir l'un des autres modes de pilotage manuels (Confort, Eco, ...).

La seconde partie contient :
- dans une première colonne les boutons de configurations spécifiques :
  - ![selection de la programmation](docs/images/bouton_trigger.png) : Configuration du déclenchement programmé. Il est en bleu si un mode déclenchement a été programmé.
  - ![selection de la programmation](docs/images/bouton_fenetre.png) : Configuration du mode "fenêtre ouvert", qui permet de mettre le radiateur en mode "bypass" le temps de l'ouverture, puis de revenir à son mode d'origine.
  - ![selection de la programmation](docs/images/bouton_programme.png) : Configuration du programme utilisé lorsque le radiateur est en mode 'auto'
- dans la colonne du milieu, un pictogramme illustant le mode actif. Sous le radiateur est indiqué l'heure et le mode du prochain changement, si le radiateur est en pilotage 'auto'
- dans le colonne de droite des informations complémentaires, comme le mode actuel du radiateur, la température cible (si elle est connue), la température mesurée (si une mesure de température a été associée au radiateur).
 
#### Sélection du programme automatique

En utilisant le bouton en bas à gauche ![selection de la programmation](docs/images/bouton_programme.png), une fenêtre additionnelle apparait et permet de configurer le programme associé au radiateur.

![Widget custom](docs/images/radiateur_show_select_prog.png) ![Widget custom](docs/images/radiateur_show_select_prog_2.png)

Le bouton illustré par une clé à mollette permet d'ouvrir la fenêtre de configuration des programmes afin soit de vérifier rapidement la nature du programme configuré, soit de modifier celui-ci.

#### Déclenchements unitaires programmés et Dérogation temporaire

En utilisant le bouton en haut à gauche ![configuration trigger](docs/images/bouton_trigger.png), vous allez pouvoir créer des déclenchements unitaires programmés ou une dérogation temporaire. 

![Configuration trigger](docs/images/radiateur_show_trigger_4.png)

Lorsqu'un déclencheur existe, le bouton devient bleu.

![Configuration trigger](docs/images/radiateur_show_trigger_2.png)

Vous pouvez aussi créer une dérogation temporaire pour une durée déterminée. A la fin de cette durée le mode de sortie sera appliqué.

![Configuration trigger](docs/images/radiateur_show_trigger_5.png)

Lorsqu'une dérogation temporaire existe, un bouton orange permet de l'intérrompre :

![Configuration trigger](docs/images/radiateur_show_trigger_6.png)

Un click sur le bouton bleu, permet de visualiser les programmations prévues, de les supprimer, ou d'en ajouter de nouvelles. Il visualise aussi l'éventuelle dérogation temporaire.

![Configuration trigger](docs/images/radiateur_show_trigger_7.png)

Notez que les déclenchements ne sont pas persistant (ou récurrent), ils sont automatiquement supprimés une fois la date passée.

Si une dérogation temporaire est en court, mais qu'une programmation unitaire est déclenchée avant la fin de la dérogation, cette dernière est annulée au profit de la programmation unitaire. 

#### Commandes (cachées) de dérogation temporaire (boutons physiques, scénarios)

Deux commandes, « Confort temporaire » et « Eco temporaire », passent un radiateur ou une zone en
confort ou en éco jusqu'au prochain changement de son programme, puis le remettent automatiquement
en mode auto. Elles sont pensées pour un bouton physique (interrupteur Zigbee, par exemple) que
n'importe qui peut utiliser : « j'ai froid maintenant », et la programmation reprend d'elle-même.

- La fin est au prochain changement de mode du programme, mais jamais moins d'une heure ni plus de
  24 heures après l'appui.
- La fin prévue apparaît comme un déclenchement programmé (bouton bleu du widget).
- Toute autre commande (un autre mode, Auto, un déclenchement programmé qui arrive) annule la
  dérogation. Un nouvel appui la remplace.
- La dérogation est refusée pendant un délestage, et sur un radiateur qui appartient à une zone :
  c'est alors la zone qu'il faut piloter.

Ces commandes sont masquées sur le widget. Exemple de scénario pour un interrupteur à 4 boutons :
déclencheur sur la commande du bouton, puis « Confort temporaire » pour `1_single`, « Eco
temporaire » pour `2_single`, « Auto » pour `3_single`, « HorsGel » pour `4_single`.

#### Mode fenêtre ouverte

Lorsque l'on appuie sur le bouton ![selection de la programmation](docs/images/bouton_fenetre.png) on passe en pilotage "fenêtre ouverte". Le radiateur passe en mode éteint, le bouton devient vert, et le bouton du mode actif devient bleu. Pour revenir en mode normal, il faut simplement appuyer sur le même bouton.

![Configuration trigger](docs/images/radiateur_show_window.png)

#### Affichage en mode "Délestage"

Le mode "délestage" est une fonction globale, configurable au niveau de l'objet "Centrale Fil-Pilote", et qui met l'ensemble de toute l'installation dans un mode forcé de type "Off", "Eco" ou Hors-Gel".

![Delestage](docs/images/radiateur_show_delestage.png)

Lorsque l'on sort du mode "délestage", les radiateurs reprennent leur mode précédent. Si des déclenchements étaient programmés, les déclenchements programmés sont tous joués instantanement afin que le radiateur se retrouve dans l'état attendu à l'instant donné.

#### Affichage d'une zone

Un widget de zone se comporte de façon similaire à un radiateur.

![Affichage zone](docs/images/zone_show_1.png)

Les radiateurs associés à une zone, ne sont plus pilotables individuellement, ils affichent simplement leur état. 

![Affichage zone](docs/images/zone_show_2.png)
 
Il est possible de leur retirer leur visibilité, dans la configuration standard de l'objet, pour ne pas surcharger le panel d'une pièce.

Il est fortement recommandé de mettre dans une zone des radiateurs de même "capacité" (ayant les mêmes modes). Cependant si un radiateur n'a pas le bon mode qu'impose la zone, il utilisera son mode alternatif, tel que configuré dans les propriétés de l'objet.

Exemple d'un radiateur ne supportant pas le mode "Eco" et pour lequel le mode "Hors-Gel" a été configuré comme mode alternatif :

![Affichage zone](docs/images/zone_show_3.png)

#### Widget Standard

Le widget standard est bien plus basique, mais il contient toutes les informations nécessaires. 

Notez cependant qu'il ne permet pas de configurer le mode de déclenchement unitaire, ni la gestion de la fenêtre ouverte.

Radiateur en mode manuel (Confort, Eco, etc... ) :

![Programmation](docs/images/radiateur_show_1.png)

Radiateur en mode programmé :

![Programmation](docs/images/radiateur_show_2.png)

Notez que l'affichage des informations de programmation est en deux parties : 
- L'information "Programme" qui indique quel est le programme actif.
- Le menu de sélection "Programme Select" qui permet de changer le programme actif. Il présente par défaut le texte "Aucun" qui ne peut pas être modifié (limitation du widget standard).

### Configurations des programmations horaires

Les configurations de plages horaires sont globales au plugin. Elles se configurent depuis la panneau de configuration du plugin, en utilisant le bouton "Programmations" :
![Programmation](docs/images/config_programmation_1.png)

Le plugin arrive avec une programmation par défaut qu'il n'est pas possible de supprimer et que l'on ne doit pas modifier (il pourra être automatiquement réinitialisé ultérieurement).

Il est ensuite possible de créer des programmations personnalisées.

La configuration des modes de chauffage en fonction des heures se fait simplement en cliquant sur les icônes des modes. A chaque click le mode suivant est proposé. Il est aussi possible de choisir le mode par les boutons se trouvant dans l'entête du tableau, puis de clicker sur les plages horaires.

La liste des modes affichés est automatiquement crée et correspond aux modes réellement activés dans les radiateurs. Cela permet d'alléger l'utilisation, en particulier pour ceux qui n'utilisent pas par exemple les modes confort -1 et confort -2. 

N'oublez pas de sauvegarder avant de quitter.

Configuration des plages horaires :

![Programmation](docs/images/programmation_1.png)

Deux modes horaires sont possibles : soit par incrément de 1h, soit par incrément d'une 1/2 heure. Il est possible de passer de l'un à l'autre. Cependant lorsque l'on passe du mode 1/2h vers le mode 1h, la valeur retenue est celle de la première 1/2h, la seconde étant alors perdue.

Configuration des plages horaires en mode 1/2h :

![Programmation](docs/images/programmation_2.png)

Pour ne pas avoir à refaire toutes les journées, une par une, un menu "d'outils" est disponible à droite du nom de chaque jour, il permet de copier la programmation d'une ligne déjà faite. Ou de réinitialiser toute la ligne.

![Programmation](docs/images/programmation_3.png)

Il est possible aussi de réinitialiser tous les jours d'un coup :

![Programmation](docs/images/programmation_4.png)


### Utilisation des plages horaires

La configuration d'un radiateur ou d'une zone pour qu'elle utilise une plage de programmation horaire ne se fait pas dans la configuration de l'équipement, mais en utilisant des commandes. Cela permet à une personne néofite de facilement passer un radiateur d'un mode manuel à un mode auto. Cela permet aussi à d'autres équipements ou scénarii de changer le mode de pilotage des radiateurs.

Une fois le radiateur (ou la zone) mis en mode "Auto", la selection du programme se fait depuis le widget du radiateur. Voir ci-dessus les différentes possibilités offertes par le widget.


### Objet "Centrale Fil-Pilote"

Cet objet unique permet des actions globales sur les radiateurs. C'est lui aussi qui mémorise les différentes programmations (même si celles-ci sont accessibles par un bouton dédié).

La centrale permet en particulier de réaliser une fonction de délestage (ou bypass - contournement), en imposant un mode à tous les radiateurs d'un coup et en les figeant dans ce mode jusqu'au retour à la normal.
Le délestage se fait par des commandes 'delestage', 'horsgel' et 'eco'. Pour sortir de ce mode, une commande 'normal' est à utiliser.

Cas d'usages :
- Le premier cas d'usage est celui du délestage à proprement parler. Il permet de couper tous les radiateurs et donc de réaliser un délestage sur les chauffages. Il peut être utilisé par les scénarii et de ce fait être couplé à EcoWatt.
- Le second cas d'usage est celui du départ en congés (ou pour une longue absence), le mode 'horsgel' permet de mettre toute la maison dans ce mode.
- Le troisième cas d'usage est celui d'un départ moins long de la maison (journée ?) et permet de mettre celle-ci d'un coup en mode 'eco'.

Widget de l'objet "Central Fil-Pilote" :

![Centrale](docs/images/centrale_show_1.png)

Il s'agit d'un widgeet standard, qui devrait évoluer dans le temps vers un widget custom apportant plus d'information sur l'état global de l'installation.

#### Sortie de délestage différé
La sortie d'un mode "Délestage" (mode Off), vers un mode "Normal" peut-être assez violent pour votre installation électrique et potentiellement faire disjoncter celle-ci. 
En effet si tous les radiateurs se rallument en même temps ils peuvent solliciter votre compteur au delà des KVA qu'il peut supporter.
Cela est ennuyeux lorsque jsutement on est à distance et que l'on veut rallumer son chauffage avant de rentrer.
Afin de permettre une sortie du delestage plus progressive, il est possible de configurer un radiateur ou une zone avec un délai de sortie du délestage.

![Centrale](docs/images/config_radiateur_sortie_delestage.png)

Lorsque le délestage est remis en mode "normal", les radiateurs/zones, ayant un délai de configuré, vont rester dans le mode du délestage (eco, hors-gel ou off), mais un mécanisme interne est mis en place avec le délai configuré pour qu'il reprenne sont pilotage mémorisé au bout de ce délai.

De plus, à partir du moment où le délestage n'est plus actif, il est possible d'arrêter le délai de sortie et reprendre la main sur les radiateurs. 


---
## Aspects Techniques

### Change Logs

Release v2.0.2 (en développement) :
- Bug corrections :
  - Avec PHP 8 (Debian 12), une dérogation demandée par un scénario avec une heure de fin
    invalide laissait le radiateur dans le mode demandé, sans retour prévu. La fin est maintenant
    calculée d'après le programme, avec un avertissement dans le log.
  - Un changement programmé demandé avec une heure invalide est refusé, avec un avertissement.
  - Un radiateur dupliqué garde son programme quand on l'active. Il repassait au programme par
    défaut.
  - Une zone dupliquée garde ses réglages, sauf sa commande de température. Elle est créée
    désactivée, comme un radiateur dupliqué. Elle repartait des valeurs par défaut, déjà active.

Release v2.0.1-beta :
- Bug corrections :
  - Changer les modes supportés, un mode alternatif ou le commutateur d'un radiateur
    s'applique maintenant dès la sauvegarde. Jusqu'ici, un radiateur en mode manuel pouvait
    rester bloqué dans un mode qui venait d'être décoché.
  - L'équipement « centrale » ne peut plus être désactivé, ce qui rendait le délestage
    impossible. S'il l'était, il est réactivé à la mise à jour du plugin.
  - Une température de référence saisie en chiffres (par exemple 18), dans un radiateur ou une
    zone, pouvait être prise pour un numéro de commande et déclencher l'équipement correspondant
    à chaque affichage du widget. Un nombre est maintenant toujours une température.
  - Un ordre refusé parce que le commutateur était indisponible était perdu, y compris un
    délestage. Il est maintenant retenté toutes les 5 minutes, ou en appuyant de nouveau sur le
    bouton. L'erreur n'est signalée qu'une fois dans le log.
  - Quand une zone est désactivée, ses radiateurs ne restent plus figés dans leur dernier mode.
    Ils redeviennent pilotables, gardent leur mode environ 5 minutes, puis passent en Hors-Gel.
    Le widget l'annonce, et choisir un autre mode l'annule. La zone reprend ses radiateurs quand
    elle est réactivée. Attention : cela vaut aussi, dès la mise à jour, pour une zone déjà
    désactivée.
  - Un radiateur dont la fenêtre est ouverte ne se rallume plus à la fin d'un délestage, ou
    quand la centrale est remise en mode normal. Il attend la fermeture de la fenêtre.
  - Un radiateur en zone, désactivé pendant un délestage puis réactivé après, ne reste plus
    bloqué en délestage.
  - Une dérogation qui se termine à la même minute qu'un changement programmé ne l'efface plus.
  - Un guillemet dans un nom de programme bloquait le widget des radiateurs en mode auto. Les
    caractères " ; | et \ sont maintenant remplacés dans ces noms.
  - Dans le panneau de l'horloge, « Auto » disparaissait de la liste des modes après un passage
    par « Jusqu'à ».
  - « Annuler » dans le choix d'un équipement fil-pilote garde bien l'équipement précédent.
  - Un scénario qui demande un programme supprimé ne change plus le programme du radiateur : un
    message le signale.
  - L'assistant de sélection d'une température remplace l'ancienne valeur, au lieu de s'y ajouter.
- Améliorations :
  - La configuration d'un radiateur signale les modes qui n'ont pas de commande valide, par
    exemple quand les commandes du commutateur ne s'appellent pas « On » et « Off ».
  - Un message explique pourquoi le programme par défaut ne peut pas être modifié. Les
    changements restent à l'écran et peuvent être dupliqués.
  - Message plus clair quand le nom d'un équipement est vide.

Release v2.0.0 :
- Nouveautés :
  - Dérogation temporaire : nouvelles commandes « Confort temporaire » et « Eco
    temporaire ». Le radiateur ou la zone passe dans ce mode jusqu'au prochain
    changement de son programme (au moins une heure, au plus 24 heures), puis revient
    en mode auto. Idéal pour un bouton physique utilisé par toute la maison. Voir la
    section « Dérogation temporaire ».
  - Le widget affiche la dérogation en cours (« Jusqu'à 17h30, puis Auto ») et un bouton
    permet d'y mettre fin tout de suite. Jusqu'ici, une dérogation posée par un scénario
    ou par un bouton physique n'était signalée nulle part.
  - Une dérogation peut maintenant se poser depuis le widget, par le bouton horloge :
    on choisit le mode, l'heure de fin et le mode à appliquer ensuite. L'heure proposée
    par défaut est celle du prochain changement du programme.
  - Le mode de retour n'est plus forcément « Auto ». On peut demander « Confort jusqu'à
    18h, puis Hors-Gel » avant de partir pour la soirée.
  - Le panneau de l'horloge réunit les deux formes : « À telle heure » pour un changement
    programmé, « Jusqu'à telle heure » pour une dérogation. La dérogation en cours
    apparaît en tête de la liste, et peut y être terminée.
  - Si un changement programmé tombe pendant une dérogation, il s'applique et met fin à
    celle-ci : avec une dérogation jusqu'à 13h30 et une programmation à 13h15, c'est la
    programmation qui l'emporte.
  - Icônes du plugin, du radiateur et de la zone passées au bleu de la palette Jeedom,
    au format carré 256x256. Les dessins sont inchangés.

- Bug corrections :
  - Les notes de l'équipement « centrale » ne pouvaient pas être enregistrées : le champ
    était affiché mais son contenu était perdu à la sauvegarde, sans message.
  - La page de configuration du plugin pouvait rester bloquée sur la roue d'attente après
    plusieurs ouvertures d'équipements. Elle affiche désormais un message explicite si le
    chargement n'aboutit pas, au lieu de tourner indéfiniment.
  - Le bouton « Configuration » de la page du plugin ouvrait plusieurs fenêtres superposées,
    donnant une roue d'attente sans fin. Le défaut apparaissait dès l'ouverture de la page et
    s'aggravait à chaque retour à la liste des équipements.

Release v1.9.0 :
- Nouveautés :
  - Sortie de délestage différée : pour un radiateur appartenant à une zone, c'est
    désormais la zone qui porte le délai de sortie. Les radiateurs d'une même zone
    redémarrent donc ensemble, et le délai propre au radiateur est ignoré (le champ
    est masqué dans sa configuration tant qu'il est dans une zone).
  - Pendant la temporisation de fin de délestage, le widget affiche « Fin de délestage
    à HH:MM » et un bouton vert permet d'y mettre fin immédiatement. Une nouvelle
    commande « Fin Temporisation Delestage » permet de faire la même chose depuis un
    scénario.
  - Un ordre donné pendant un délestage ou une fenêtre ouverte n'est plus perdu : il
    est mémorisé et appliqué dès la sortie. Un ordre donné à la main pendant la
    temporisation de fin de délestage est, lui, appliqué tout de suite et met fin à
    cette temporisation.
  - Nouvelle commande de type 'info' « Mode », qui contient le code du mode (confort,
    eco, horsgel, ...) indépendamment de la langue. Elle est plus fiable que la
    commande « Etat » pour écrire des scénarios, « Etat » restant inchangée.

- Bug corrections :
  - Délestage : un radiateur ne supportant pas le mode demandé (par exemple un
    radiateur commutateur confort/hors-gel pendant un délestage en « off ») pouvait
    continuer à chauffer. Le plugin choisit maintenant un mode supporté qui ne chauffe
    pas davantage que celui demandé.
  - Un mode non supporté pouvait laisser le radiateur dans son état précédent tout en
    affichant un autre état. L'état affiché correspond désormais à la réalité, et une
    commande mal configurée génère une erreur explicite dans le log au lieu d'une
    exécution partielle.
  - La fermeture d'une fenêtre ne lève plus un délestage en cours.
  - Les déclenchements unitaires programmés qui tombaient pendant une fenêtre ouverte
    étaient perdus ; ils sont maintenant appliqués à la fermeture.
  - Widget : le prochain changement de programme ne s'affichait pas lorsqu'il était à
    plus de cinq jours, ni pour un programme entièrement dans le même mode. De plus,
    un changement tombant le même jour de la semaine suivante s'affichait comme s'il
    était le jour même.
  - Le programme par défaut n'est plus modifiable, conformément à ce qui était prévu,
    et une programmation invalide est refusée au lieu d'être enregistrée.
  - Dupliquer un radiateur créait une copie active qui pilotait le même équipement
    physique que l'original, les deux se contredisant toutes les cinq minutes. La copie
    est maintenant créée désactivée et sans équipement lié : il suffit de choisir le
    nouvel équipement puis de l'activer.
  - Supprimer une zone laissait ses radiateurs inutilisables (ni pilotables, ni
    programmés). Ils en sortent désormais proprement, et les radiateurs déjà dans ce
    cas sont réparés lors de la mise à jour.
  - L'équipement « Centrale Fil-Pilote » ne peut plus être supprimé : il contient la
    liste des programmes.
  - Changer la nature fil-pilote d'un radiateur laissait des commandes pointant vers
    l'équipement précédent.
  - Un radiateur venant d'être créé n'était réellement commandé qu'au bout de cinq
    minutes.
  - Correction du fichier de traduction anglais, qui était illisible : les traductions
    anglaises ne s'appliquaient pas.
  - Divers : initialisation des températures de référence à la création de la centrale,
    affichage de la température lorsque le capteur associé n'a pas encore de valeur,
    et suppression d'une tâche planifiée inutile.

- Note de mise à jour :
  - La mise à jour ajoute automatiquement deux commandes aux radiateurs et aux zones.
    Aucune action n'est nécessaire.
    
Release v1.8.9 :
- Nouveautés :
  - Ajout de commandes de type 'info' pour récupérer par programmation les valeurs des températures de référence, configurées dans l'objet "Centrale fil-pilote" 
  - Ajout d'une configuration globale (mode_icon_color) permettant d'afficher les icônes des modes (confort, eco, etc) en couleur. Particulièrement interessant pour les modes confort-1 et confort-2 qui utilisent le même icône que confort.
  - Ajouté la possibilité de selectionner l'affichage de la couleur des icones de mode pour le tableau de bord et/ou pour le mobile.
  
- Bug corrections :
  - Lorsqu'un radiateur utilisait un objet connecté natif fil-pilote, l'identifiant de celui-ci n'était pas afficher correctement lorsque l'on revenait sur la page de configuration. Le mode de selection des objets a été modifié pour corriger cela et aussi pour optimiser le code listant les objets compatibles.
  - Lorsque l'on était dans la vue de configuration d'un objet le retour par la petite flèche de gauche ne déclenchait pas le réaffichage de la liste des objets. Cela est maintenant le cas.
  - Ajout de l'affichage en couleur aussi pour le mode mobile

Release v1.8.4 :
- Nouveautés :
  - Ajout d'un bouton dans le widget d'un radiateur pour pouvoir directement accéder au dialogue de configuration des programmations sans avoir à aller dans la configuration du plugin.
  - Lorsque le dialogue de configuration des programmes est ouvert depuis le widget d'un radiateur, le programme sélectionné pour le radiateur est automatiquement affiché au lieu du programme par défaut.
  - Ajout des modes confort-1 et confort-2 dans les programmations des radiateurs.
  - L'affichage des modes (en particulier confort-1 et confort-2) ne se feront que si au moins un radiateur utilise ces modes. Cela dans l'objectif d'alléger le nombre de boutons pour les autres.
- Bug corrections :
  - utilisation d'une variable non définie
  - mise en "public static" des fonctions start() et stop() 
  - Modification des messages de warning/info pour donner plus d'information lors du démarrage / arrêt correct ou non du plugin.
  
Release v1.7 :
- Passage release stable

Release v1.6 (dev) :
- Bug corrections :
  - Correction de l'affichage du widget avec les zone show/hide. Et meilleur support pour le core 4.4

Release v1.5 (beta) :
- Bug corrections :
  - Correction de la fonction d'update vers la version 1.3 qui échouait sans que cela soit visible.
  - Amélioration du code pour limiter l'appel trop souvent à la recherche des équipements natifs fil-pilote supportés.
  
  
Release v1.4 (beta) :
- Nouveautés :
  - Ajout du support natif de l'équipement fil-pilote NodOn SIN-4-FP-21 et équivalent Leroy-Merlin/Adeo SIN-4-FP-21-EQU
  - Ajout d'un mécanisme générique permettant d'ajouter à terme pas simple description JSON tout type d'équipement fil-pilote venant de tout type de plugin
  
  
Release v1.3 :
- Nouveautés :
  - Programmation : possibilité de dupliquer une programmation existante.
  - Programmation : possibilité de dupliquer une ligne de programmation d'un jour sur l'autre.
  - Programmation : possibilité de remettre à zéro une ligne de programmation.
  - Programmation : ajout d'un nom court optionnel.
  - Programmation : ajout d'un bouton annuler, permettant de revenir à la dernière sauvegarde faite.
  - Programmation : possibilité de définir la précision des plages horaires à l'heure ou à la demi-heure.
  - Température de référence : possibilité d'indiquer une température de référence, ou un lien vers une commande info avec cette température, par radiateur ou par zone.
  
- Bug corrections :
  - Réalignement de l'icône "Central Fil-Pilote" dans le menu de gestion du plugin.
  - A l'installation du plugin la centrale prend bien la valeur par defaut 'normal' de sa commande d'état.

Release v1.2 (beta) :
- Bug corrections :
  - La liste des programmations s'affiche correctement dans les scenarii. A noter cependant que la valeur "Aucun" est affichée par défaut, si elle est selectionnée alors c'est le programme par defaut qui est selectionné.
  - Amélioration de l'affichage du pilotage centralisé de tous les radiateurs. Lorsqu'il s'agit d'un délestage (off), affichage du message "Délestage Centralisé", sinon affichage du message "Pilotage Centralisé".

Release v1.1 :
- Nouveautés :
  - Changement de couleur des boutons lorsque l'on sélectionne le mode "auto" : le bouton "auto" devient vert, le bouton du mode réellement actif du à la programmation devient "bleu". En effet cela était incohérent que le bouton en vert ne soit pas le mode choisit par l'utilisateur.
  - Ajout des commandes "window_open", "window_close" et "window_swap" qui permettent respectivement d'activer le mode fenêtre ouverte, de le désactiver et de passer de l'un à l'autre. Le fait de créer 3 commandes pour cela devrait permettre de simplifier l'appel des commandes par des scénarii externes.
  - Le mode "fenêtre ouverte" est désormais disponible grâce à l'utilisation de la commande "window_swap". Pour en sortir il faut recliquer sur le bouton de la fenêtre.
  - Ajout sur le widget dashboard de l'information du prochain mode programmé et de l'heure de celui-ci. Si aucun mode nouveau sur une semaine, aucun affichage.
  - Ajout du paramètre de configuration "delestage_sortie_delai", qui permet de configurer une sortie du mode delestage décalée par radiateur ou par zone. Cette fonction permet en particulier de ne pas rallumer tout d'un coup et risquer de dépasser la capacité du compteur électrique et donc de disjoncter.
  - Le calcul des modes pour le pilotage 'auto' ou pour les déclenchements est déplacé d'un cron toutes les 15 minutes à un cron toutes les 5 minutes.

- Bug corrections :
  - Lorsqu'un équipement est activé/désactivé les modes de bypass sont correctement pris en compte : le mode opan_window est remis à zéro (close) lors de l'activation d'un équipement. Le mode de délestage de la centrale est appliqué à l'équipement qui redevient actif.


Release v1.0 :
- Première version classée "stable". 

Release v0.8 (beta) :
- Nouveautés :
  - Suppression de la configuration globale du plugIn "Affichage des modes", qui n'était pas réellement implémenté.
  - Lors du refresh d'un radiateur, celui-ci va vérifier l'état des commutateurs associés, si l'état n'est pas le même il va être forcé.
  - Un refresh des radiateurs est fait toutes les 5 minutes par une tache cron.
  - Mise en place d'un mécanisme de détection d'un arrêt non propre du plugin (genre coupure de courant), et capacité à détecter cet arrêt au redémarrage. C'est important pour les coupures de courant, qui peuvent avoir remis à zéro les états de commutateurs associés aux radiateurs.
  
- Bug corrections :
  - Code optimisation : changement du mode de stockage des programmes dans les configurations jeedom de la centrale.

Release v0.7 (beta) :
- Bug corrections :
  - Lorsqu'une température est associée au radiateur, la valeur est maintenant mise à jour dynamiquement sur le widet du radiateur.

Release v0.6 (beta) :
- Nouveautés :
  - Extension à 24h des créneaux pour la création des déclencheurs.

- Bug corrections :
  - Sur app mobile, le mode déclenchement ne prenait pas les bons horaires pour les créneaux en 15,30 ou 45 minutes.
  - Sur app mobile, lors de la création d'un déclenchement, tous les modes étaient affichés et non pas seulement les modes supportés par le radiateur.
  - Sur app mobile, lors de la création d'un déclenchement, affichage par défaut de "Choisir ..." au lieu d'une zone vide.

Release v0.5 (beta) :
- Bug corrections :
  - Aucun affichage de widget custom sur mobile

Release v0.4 (beta) :
- Nouveautés :
  - Ajout d'un widget "custom" pour les radiateurs et les zones.
  - Possibilité de choisir le widget custom ou le widget système par configuration globale
  - Ajout d'une notion de déclenchement (trigger) par radiateur/zone.
  - Ajout de la gestion des modes "confort -1" et "confort -2" qui n'étaient pas correctement pris en compte.
  
- Bug corrections :
  - Lors de la création initiale, l'état de l'équipement "centrale" n'est pas correctement affiché.
  - Ajout du contrôle que au minimum 2 modes sont sélectionnés
  - Lors du changement de la programmation sur un horaire en cours, la mise à jour est maintenant prise en compte immédiatement et au prochain 'clock-tick'

Release v0.3 (beta) :
- Ajout de la fonction de délestage (bypass) au niveau de l'objet "Centrale". Cela permet d'envoyer un ordre centralisé obligatoire à tous les radiateurs (Off, Hors-Gel ou Eco). Les radiateurs resteront dans ce mode jusqu'à l'odre de retour à la normal. Ils reprendront alors le mode de pilotage dans lequel ils étaient.

Release v0.2 (beta) :
- Migration automatique depuis la v0.1 vers la v0.2 pas complètement transparente. En particulier : perte des programmations, la commande 'pilotage' peut afficher la valeur 'manuel', mais cela sera updater à la prochaine transition. L'ordre des commandes peut aussi être perturbée.
- Modification du concept de pilotage manuel/auto qui était séparé des modes de chaleur. Un seul concept de "pilotage" reste pouvant prendre comme valeurs les modes de chauffage 'confort', 'confort_1', 'confort_2', 'eco', 'horsgel', 'off' et 'auto'. Cela allège l'utilisation et le code sous-jacent. 
- Conséquence : Suppression des commandes "prog_select" et "manuel". Renommage de la commande 'mode' en commande 'etat'.
- Sélection des programmes du mode auto par un 'select'. Ajout des commandes "programme_select" (action) et "programme_id" (info) qui viennent compléter la commande "programme" (info) qui contient le nom du programme selectionné.
- Ajout d'une information sur la puissance des radiateurs (pour usage futur de mesures ou d'analyses).
- Changement du stockage des programmations : ils étaient dans la configuration du plugin (ce qui était un problème car perte lors de la desactivation), ils sont maintenant dans la configuration de l'objet (unique) 'Centrale'.

Release v0.1 (beta) :
- Première version



### Questions Fréquentes (FAQ) et Problèmes connus

- Lorsqu'un contacteur est changé directement, sans passer par l'équipement "radiateur fil-pilote", l'état de ce dernier n'est pas automatiquement mis à jour.
- Les commandes avec des options (select) ne sont pas encore bien gérées pour les retours d'état des contacteurs.
- Il ne faut surtout pas détruire ou désactiver l'objet "Centrale". Le PlugIn essaie de l'empêcher, mais tout n'est pas encore contrôlé.
- La fonction de déclenchement n'est pas possible avec le widget standard.
- Lorsqu'une page ou un widget est redimensionné par l'utilisateur, les widget en mode custom (mode par défaut) ne se rafraichissent pas bien lors de la sortie du mode redimensionnement. Recharger simplement la page pour résoudre le problème.
- Lorsqu'un radiateur fait parti d'une zone et que l'on modifie la configuration du mode alternatif correspondant à l'état actuel de la zone, le mode alternatif n'est pas tout de suite pris en compte. Il faut soit le frocer manuellement (en reforçant le mode de la zone), soit attendre le tick d'horloge en mode 'auto'.


### Aspirations & Idées & Evolutions

Une petite liste d'idées ou de fonctions que l'on pourrait rajouter dans Centrale Fil-Pilote :

- Détection automatique de fenêtre ouverte
- Améliorer la précision horaire : ajouter une programmation au 1/4 d'heure
- Ajouter le cas d'un radiateur ne supportant pas le fil-pilote (mode on/off = confort/off).
- Ajouter un nom court aux programmations
- Utiliser les informations (optionnelles) de température de la pièce et de la puissance du radiateur pour proposer des analyses ou des audits.


