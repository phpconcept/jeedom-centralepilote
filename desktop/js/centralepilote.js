
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */


$("#table_cmd").sortable({axis: "y", cursor: "move", items: ".cmd", placeholder: "ui-state-highlight", tolerance: "intersect", forcePlaceholderSize: true});
/*
 * Fonction pour l'ajout de commande, appellé automatiquement par plugin.template
 */
function addCmdToTable(_cmd) {
    if (!isset(_cmd)) {
        var _cmd = {configuration: {}};
    }
    if (!isset(_cmd.configuration)) {
        _cmd.configuration = {};
    }
    var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">';
    tr += '<td>';
    tr += '<span class="cmdAttr" data-l1key="id" style="display:none;"></span>';
    tr += '<input class="cmdAttr form-control input-sm" data-l1key="name" style="width : 140px;" placeholder="{{Nom}}">';
    tr += '</td>';
    tr += '<td>';
    tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>';
    tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>';
    tr += '</td>';
    tr += '<td>';
    if (is_numeric(_cmd.id)) {
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fa fa-cogs"></i></a> ';
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fa fa-rss"></i> {{Tester}}</a>';
        tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
    }
    tr += '<i class="fa fa-minus-circle pull-right cmdAction cursor" data-action="remove"></i>';
    tr += '</td>';
    tr += '</tr>';
    $('#table_cmd tbody').append(tr);
    $('#table_cmd tbody tr:last').setValues(_cmd, '.cmdAttr');
    if (isset(_cmd.type)) {
        $('#table_cmd tbody tr:last .cmdAttr[data-l1key=type]').value(init(_cmd.type));
    }
    jeedom.cmd.changeType($('#table_cmd tbody tr:last'), init(_cmd.subType));
}


/*
 * Display  list of the equipements in the plugin dashboard list
 */
var refresh_timeout;

function refreshDeviceList() {
  //console.log('refresh device list');
  $('#device_list').load('index.php?v=d&plugin=centralepilote&modal=modal.device_list');
}

/*
 * Display programmation modal
 */
function modal_programmation_display() {
  $('#md_modal').dialog({title: "{{Gestion des modèles de programmation}}"});
  $('#md_modal').load('index.php?v=d&plugin=centralepilote&modal=modal.programmation&prog_id=0').dialog('open');
}


// TBC : should not be used for now. May be for future use, if adding multiple centrale becomes an option
$('.eqLogicAction[data-action=cp_add_centrale]').off('click').on('click', function () {
  bootbox.prompt("{{Nom de la centrale ?}}", function (result) {
    if (result !== null) {
      jeedom.eqLogic.save({
        type: eqType,
        eqLogics: [{name: result,configuration: '{"type":"centrale"}'}],
        error: function (error) {
          $('#div_alert').showAlert({message: error.message, level: 'danger'});
        },
        success: function (_data) {
          var vars = getUrlVars();
          var url = 'index.php?';
          for (var i in vars) {
            if (i != 'id' && i != 'saveSuccessFull' && i != 'removeSuccessFull') {
              url += i + '=' + vars[i].replace('#', '') + '&';
            }
          }
          modifyWithoutSave = false;
          url += 'id=' + _data.id + '&saveSuccessFull=1';
          loadPage(url);
        }
      });
    }
  });
});

$('.eqLogicAction[data-action=cp_add_radiateur]').off('click').on('click', function () {
  bootbox.prompt("{{Nom du radiateur ?}}", function (result) {
    if (result !== null) {
      jeedom.eqLogic.save({
        type: eqType,
        eqLogics: [{name: result,configuration: '{"type":"radiateur"}'}],
        error: function (error) {
          $('#div_alert').showAlert({message: error.message, level: 'danger'});
        },
        success: function (_data) {
          var vars = getUrlVars();
          var url = 'index.php?';
          for (var i in vars) {
            if (i != 'id' && i != 'saveSuccessFull' && i != 'removeSuccessFull') {
              url += i + '=' + vars[i].replace('#', '') + '&';
            }
          }
          modifyWithoutSave = false;
          url += 'id=' + _data.id + '&saveSuccessFull=1';
          loadPage(url);
        }
      });
    }
  });
});

$('.eqLogicAction[data-action=cp_add_zone]').off('click').on('click', function () {
  bootbox.prompt("{{Nom de la zone ?}}", function (result) {
    if (result !== null) {
      jeedom.eqLogic.save({
        type: eqType,
        eqLogics: [{name: result,configuration: '{"type":"zone"}'}],
        error: function (error) {
          $('#div_alert').showAlert({message: error.message, level: 'danger'});
        },
        success: function (_data) {
          var vars = getUrlVars();
          var url = 'index.php?';
          for (var i in vars) {
            if (i != 'id' && i != 'saveSuccessFull' && i != 'removeSuccessFull') {
              url += i + '=' + vars[i].replace('#', '') + '&';
            }
          }
          modifyWithoutSave = false;
          url += 'id=' + _data.id + '&saveSuccessFull=1';
          loadPage(url);
        }
      });
    }
  });
});




/*
 * Fonction qui permet d'intercepter l'ouverture des propriétés d'un équipement
 * On va alors lancer l'appel d'une fonction d'initialisation qui va attendre
 * l'affichage de l'objet et en fonction du type de l'objet va pouvoir initialiser 
 * le display.
 * Upadte :
 *   using change() fonction is better. Each time the 'type' is changed the display is updated.
 *   Notice that 'type' is hidden so only the jeedom core is chnaging it when loading an object
 */

// ----- Compteur des cycles d'attente de cp_equipement_display_init(), remis a
//       zero a chaque ouverture d'equipement (cf. ARCHITECTURE.md §16).
var g_cp_count_selector = 0;

$("#cp_type").change( function() {
  //console.log('change type :'+$('#cp_type').value());
  if ($('#cp_type').value() != '') {
    //cp_equipement_display_init();
    // Need some delay for all the attributes of the objects to be loaded
    // ----- Remise a zero du compteur d'attente : sans cela il est cumulatif
    //       sur toute la vie de la page, et au bout d'une centaine de cycles
    //       toute nouvelle ouverture part directement en abandon.
    g_cp_count_selector = 0;
    setTimeout(cp_equipement_display_init, 100); // 100msec
  }
});

$(".li_eqLogic,.eqLogicDisplayCard").off('click').on('click', function () {
  //placeholder pour faire une action lors de l'ouverture, mais pb de délai pour mise à jour des valeurs de l'équipement
  
  //console.log('click display card');
  

  
  /*
  console.log('val : '+$('.eqLogicAttr[data-l1key=configuration][data-l2key=type]').value());
  
  // ----- Reset de la propriété de référence qui permet de s'assurer que le 
  // load de l'équipement est terminé par le core jeedom
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=type]').val('');
  
  // ----- Lancement de l'application d'init décalée
  setTimeout(cp_equipement_display_init, 100); // 100msec
  */
});

function cp_equipement_display_init() {
  var v_type = $('.eqLogicAttr[data-l1key=configuration][data-l2key=type]').value();
  
  // ----- Si la valeur de référence n'est toujours pas chargée, attendre encore un peu ...
  if (v_type == '') {
    //console.log('type is empty increment count');

    g_cp_count_selector++;
    if (g_cp_count_selector > 100) {
      // ----- Abandon au bout de 10s : masquer l'attente et le dire, plutot que
      //       de laisser la roue tourner indefiniment sans aucun message.
      $('.cp_panel_waiting').hide();
      $('#div_alert').showAlert({message: 'Le chargement de l\'equipement n\'a pas abouti. Fermez puis rouvrez la configuration.', level: 'danger'});
      return;
    }
    setTimeout(cp_equipement_display_init, 100);
    return;
  }

  //console.log('type is '+v_type);

  // ----- Initialisation du display. L'icone d'attente est masquee dans tous les
  //       cas (finally), y compris si l'initialisation leve une erreur : sinon la
  //       moindre erreur JS laisse la page bloquee sur la roue d'attente, sans
  //       rien dans l'interface. Cf. ARCHITECTURE.md §16.
  try {
    if (v_type == 'centrale') {
      cp_centrale_display_init();
    }
    else if (v_type == 'radiateur') {
      cp_radiateur_display_init();
    }
    else if (v_type == 'zone') {
      cp_zone_display_init();
    }
    else {
      $('#div_alert').showAlert({message: 'cp_equipement_display_init() : Type inconnu : '+v_type, level: 'warning'});
    }
  }
  finally {
    // ----- Cacher l'icone d'attente
    $('.cp_panel_waiting').hide();
  }

  //console.log('id:'+$('#cp_id').val()+'(count:'+g_cp_count_selector+')');
}
 

/*
 * Fonction d'initialisation du display d'un centrale
 */
function cp_centrale_display_init() {
  
  // ----- Affichage du panel pour les radiateurs
  $('.cp_panel_radiateur').hide();
  $('.cp_panel_zone').hide();
  $('.cp_panel_radiateur_zone').hide();
  $('.cp_panel_centrale').show();

  // ----- La centrale ne peut pas etre supprimee : cacher le bouton du coeur
  $('#cp_style_centrale').attr('media', 'all');
  
  /*
  // ----- Remove all other Attr
  $('.cp_attr_radiateur').each(function () {
    if ($(this).hasClass('eqLogicAttr')) {
      $(this).removeClass('eqLogicAttr').addClass('eqLogicAttrOff');
    }
  });
  $('.cp_attr_zone').each(function () {
    if ($(this).hasClass('eqLogicAttr')) {
      $(this).removeClass('eqLogicAttr').addClass('eqLogicAttrOff');
    }
  });
  */
  

}

/*
 * Fonction d'initialisation du display d'un radiateur
 */
function cp_radiateur_display_init() {

  // ----- Affichage du panel pour les radiateurs
  $('.cp_panel_radiateur').show();
  $('.cp_panel_zone').hide();
  $('.cp_panel_radiateur_zone').show();
  $('.cp_panel_centrale').hide();
  $('#cp_style_centrale').attr('media', 'not all');

  // ----- Signaler les modes supportés qui n'ont pas de commande valide
  cp_alerte_commandes_display();

  // ----- Le délai de sortie de délestage est porté par la zone quand le radiateur est dans une zone
  cp_delestage_sortie_display();
  
  // ----- Rafraichi l'affichage initial des commandes
  v_mode = 'support_confort';
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_'+v_mode+'').show() : $('#cp_disp_'+v_mode+'').hide()); 
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_no'+v_mode+'').hide() : $('#cp_disp_no'+v_mode+'').show()); 
  v_mode = 'support_eco';
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_'+v_mode+'').show() : $('#cp_disp_'+v_mode+'').hide()); 
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_no'+v_mode+'').hide() : $('#cp_disp_no'+v_mode+'').show()); 
  v_mode = 'support_horsgel';
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_'+v_mode+'').show() : $('#cp_disp_'+v_mode+'').hide()); 
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_no'+v_mode+'').hide() : $('#cp_disp_no'+v_mode+'').show()); 
  v_mode = 'support_off';
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_'+v_mode+'').show() : $('#cp_disp_'+v_mode+'').hide()); 
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_no'+v_mode+'').hide() : $('#cp_disp_no'+v_mode+'').show()); 
  v_mode = 'support_confort_1';
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_'+v_mode+'').show() : $('#cp_disp_'+v_mode+'').hide()); 
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_no'+v_mode+'').hide() : $('#cp_disp_no'+v_mode+'').show()); 
  v_mode = 'support_confort_2';
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_'+v_mode+'').show() : $('#cp_disp_'+v_mode+'').hide()); 
  ($('.eqLogicAttr[data-l1key=configuration][data-l2key='+v_mode+']').value()==1 ? $('#cp_disp_no'+v_mode+'').hide() : $('#cp_disp_no'+v_mode+'').show()); 
  
    
}

/*
 * Modes supportés par le radiateur affiché, mais sans commande valide.
 * C'est le cas quand le commutateur lié n'a pas de commandes nommées 'On' et
 * 'Off' : le plugin ne les trouve pas et laisse la commande vide ou incomplète.
 */
function cp_modes_sans_commande() {
  var v_noms = {'confort'   : "{{Confort}}",
                'confort_1' : "{{Confort -1}}",
                'confort_2' : "{{Confort -2}}",
                'eco'       : "{{Eco}}",
                'horsgel'   : "{{Hors-Gel}}",
                'off'       : "{{Off}}"};
  var v_liste = [];
  for (var v_mode in v_noms) {
    if ($('.eqLogicAttr[data-l1key=configuration][data-l2key=support_'+v_mode+']').value() != 1) {
      continue;
    }
    // ----- Attendu : #commande# ou #commande# && #commande#
    var v_cmd = $('.eqLogicAttr[data-l1key=configuration][data-l2key=command_'+v_mode+']').value();
    if (!/^\s*#[^#]+#\s*(&&\s*#[^#]+#\s*)*$/.test(v_cmd)) {
      v_liste.push(v_noms[v_mode]);
    }
  }
  return v_liste;
}

function cp_alerte_commandes_display() {
  var v_liste = cp_modes_sans_commande();
  $('#cp_alerte_commandes_modes').text(v_liste.join(', '));
  (v_liste.length > 0) ? $('#cp_alerte_commandes').show() : $('#cp_alerte_commandes').hide();
}

/*
 * Affiche ou masque le délai de sortie de délestage d'un radiateur :
 * il est ignoré (et porté par la zone) quand le radiateur est dans une zone.
 */
function cp_delestage_sortie_display() {
  if ($('.eqLogicAttr[data-l1key=configuration][data-l2key=zone]').value() != '') {
    $('.cp_delestage_sortie_delai').hide();
    $('.cp_delestage_sortie_zone').show();
  }
  else {
    $('.cp_delestage_sortie_delai').show();
    $('.cp_delestage_sortie_zone').hide();
  }
}

$('body').on('change', '.eqLogicAttr[data-l1key=configuration][data-l2key=zone]', function() {
  cp_delestage_sortie_display();
});

/*
 * Fonction d'initialisation du display d'un zone
 */
function cp_zone_display_init() {
  
  // ----- Affichage du panel pour les radiateurs
  $('.cp_panel_radiateur').hide();
  $('.cp_panel_zone').show();
  $('.cp_panel_radiateur_zone').show();
  $('.cp_panel_centrale').hide();
  $('#cp_style_centrale').attr('media', 'not all');

  // ----- Une zone porte toujours son propre délai de sortie de délestage
  $('.cp_delestage_sortie_delai').show();
  $('.cp_delestage_sortie_zone').hide();
  
  /*
  $('.cp_attr_radiateur[data-l1key=configuration]').each(function () {
    var v_elt = $(this);
    v_elt.data('data-l2key', '');
  });
  
  $('.cp_attr_centrale[data-l1key=configuration]').each(function () {
    var v_elt = $(this);
    v_elt.data('data-l2key', '');
  });
  */
  
  
}


/*
 * Fonction qui permet d'intercepter tout changement d'état des checkbox des modes de chauffage supportés
 */
$('.cp_support_mode').off('click').on('click', function () {
  var v_elt = $(this);
  var v_mode = v_elt.data('l2key');
  
  if (this.checked) {
    //alert('mode '+v_mode+' selectionné');
    $('#cp_disp_'+v_mode+'').show();
    $('#cp_disp_no'+v_mode+'').hide();
  }
  else {
    //alert('mode '+v_mode+' déselectionné');
    // ----- Check at list 2 checked
    var count = 0;
    $('.cp_support_mode').each(function() { if (this.checked) count++; });
    if (count < 2) {
      //alert('Au moins 2 modes selectionnés !!');
      $('#div_alert').showAlert({message: '{{Au minimum 2 modes doivent être selectionnés}}', level: 'warning'});
      this.checked = true;
    }
    else {
      $('#cp_disp_'+v_mode+'').hide();
      $('#cp_disp_no'+v_mode+'').show();
    }
    
  }  
});




/*
 * Fonction qui permet de lancer le modal de selection d'une commande
 * et mettre le résultat dans un textarea
 */
$(".cp_modal_select_command").off('click').on('click', function () {
  // ----- Stockage de l'element appelant
  var v_elt = $(this);

  // ----- Ouverture du modal et récupération du resultat
  jeedom.cmd.getSelectModal({cmd: {type: 'action'}}, function (result) {
    // ----- Récupération du textarea à remplir
    // Dans mon element, le champ "data-input" contient le nom
    var v_textarea = $('.eqLogicAttr[data-l1key=configuration][data-l2key=' + v_elt.data('input') + ']');
    
    // ----- Insertion de la valeur au pointeur courant
    v_textarea.atCaret('insert', result.human);
  });
});

/*
 * Fonction qui permet de lancer le modal de selection d'une commande
 * et mettre le résultat dans un textarea
 */
$(".cp_modal_select_cmd_info").off('click').on('click', function () {
  // ----- Stockage de l'element appelant
  var v_elt = $(this);

  // ----- Ouverture du modal et récupération du resultat
  jeedom.cmd.getSelectModal({cmd: {type: 'info'}}, function (result) {
    // ----- Récupération du textarea à remplir
    // Dans mon element, le champ "data-input" contient le nom
    var v_textarea = $('.eqLogicAttr[data-l1key=configuration][data-l2key=' + v_elt.data('input') + ']');
    
    // ----- Une température est une valeur unique : la commande remplace l'ancienne.
    //       Un statut est une expression : la commande s'insère au pointeur courant.
    if (v_elt.data('input').indexOf('temperature') != -1) {
      v_textarea.value(result.human);
    }
    else {
      v_textarea.atCaret('insert', result.human);
    }
  });
});

/*
 * Fonction qui permet de lancer le modal de selection d'un équipement
 * et mettre le résultat dans un textarea
 */
$(".cp_modal_select_equipement").off('click').on('click', function () {
  // ----- Stockage de l'element appelant
  var v_elt = $(this);

  // ----- Ouverture du modal et récupération du resultat
  jeedom.eqLogic.getSelectModal({}, function (result) {
    // ----- Récupération du textarea à remplir
    // Dans mon element, le champ "data-input" contient le nom
    var v_textarea = $('.eqLogicAttr[data-l1key=configuration][data-l2key=' + v_elt.data('input') + ']');
    
    // ----- Insertion de la valeur au pointeur courant
    v_textarea.value(result.human);
  });
});

/*
 * Fonction qui permet de lancer le modal de selection d'un équipement
 * et mettre le résultat dans un textarea
 */
$(".cp_modal_select_equipement_append").off('click').on('click', function () {
  // ----- Stockage de l'element appelant
  var v_elt = $(this);

  // ----- Ouverture du modal et récupération du resultat
  jeedom.eqLogic.getSelectModal({}, function (result) {
    // ----- Récupération du textarea à remplir
    // Dans mon element, le champ "data-input" contient le nom
    var v_textarea = $('.eqLogicAttr[data-l1key=configuration][data-l2key=' + v_elt.data('input') + ']');
    
    // ----- Insertion de la valeur au pointeur courant
    v_textarea.atCaret('insert', result.human);
  });
});


/*
 * Fonction qui affiche/cache les objets en fonction des options choisies 
 * pour la nature du fil pilote
 */
function cp_nature_change(event) {
  //alert('Hello :'+event.target.value);

  // ----- Change display depending on selection
  /*
  (event.target.value == '1_commutateur_c_o') ? $('#cp_disp_1_commutateur').show() : $('#cp_disp_1_commutateur').hide();
  (event.target.value == '1_commutateur_h_g') ? $('#cp_disp_1_commutateur').show() : $('#cp_disp_1_commutateur').hide();
  (event.target.value == '2_commutateur') ? $('#cp_disp_2_commutateur').show() : $('#cp_disp_2_commutateur').hide();
  (event.target.value == 'virtuel') ? $('#cp_disp_virtuel').show() : $('#cp_disp_virtuel').hide();
  */

  $('#cp_disp_1_commutateur').hide();
  $('#cp_disp_2_commutateur').hide();
  $('#cp_disp_virtuel').hide();
  $('#cp_disp_fp_device').hide();
  
  
  if (event.target.value == '1_commutateur_c_o') {
    
    // ----- Select only ther right ones
    $('.cp_support_mode').each(function() { 
      if (($(this).data('l2key') == 'support_confort') || (($(this).data('l2key') == 'support_off'))) {
        this.checked = true;
      }
      else {
        this.checked = false;
      }
    });
    
    $('#cp_disp_1_commutateur').show();
    $('#img_1_commutateur_c_o').show();
    $('#img_1_commutateur_c_h').hide();
    
  }
  
  else if (event.target.value == '1_commutateur_c_h') {
    // ----- Select only ther right ones
    $('.cp_support_mode').each(function() { 
      if (($(this).data('l2key') == 'support_confort') || (($(this).data('l2key') == 'support_horsgel'))) {
        this.checked = true;
      }
      else {
        this.checked = false;
      }
    });

    $('#cp_disp_1_commutateur').show();
    $('#img_1_commutateur_c_h').show();
    $('#img_1_commutateur_c_o').hide();
  }
  
  else if (event.target.value == '2_commutateur') {
    // ----- Select only ther right ones
    $('.cp_support_mode').each(function() { 
      if (    ($(this).data('l2key') == 'support_confort') || (($(this).data('l2key') == 'support_eco'))
           || (($(this).data('l2key') == 'support_horsgel')) || (($(this).data('l2key') == 'support_off'))) {
        this.checked = true;
      }
      else {
        this.checked = false;
      }
    });

    $('#cp_disp_2_commutateur').show();
  }
  
  else if (event.target.value == 'virtuel') {
    $('#cp_disp_virtuel').show();
  }
  
  else if (event.target.value == 'fp_device') {
    // ----- Afficher le div
    $('#cp_disp_fp_device').show();
    
    /*
    if ($('#cp_fp_device_selected').val() == '') {
      cp_fp_device_list_open();
    }
    */
  }
  
}

function cp_fp_update_list_DEPRECATED(p_id='') {

  $.ajax({
    type: "POST",
    url: "plugins/centralepilote/core/ajax/centralepilote.ajax.php",
    data: {
      action: "cpFpSupportedList"
    },
    dataType: 'json',
    error: function (request, status, error) {
      handleAjaxError(request, status, error);
    },
    success: function (data) {
      if (data.state != 'ok') {
        $('#div_alert').showAlert({message: data.result, level: 'danger'});
        return;
      }
      v_val = data.result;
      v_data = JSON.parse(v_val);
      
      var v_html = '';
      for (var i in v_data) {
        var v_item = "#"+v_data[i]['human_name']+"#";
        if (v_item == p_id) {
          v_html += '<option value="'+v_item+'" selected>'+v_item+'</option>';
        }
        else {
          v_html += '<option value="'+v_item+'">'+v_item+'</option>';
        }
      }
    
      $('#cp_fp_device_list').html(v_html);

    }
  });
  
}

function cp_fp_device_list_open(p_id='') {

  $('#cp_fp_device_selected').hide();
  $('#cp_fp_device_list_open_span').hide();

  $('#cp_fp_device_list').show();
  $('#cp_fp_device_select_span').show();
  
  $.ajax({
    type: "POST",
    url: "plugins/centralepilote/core/ajax/centralepilote.ajax.php",
    data: {
      action: "cpFpSupportedList"
    },
    dataType: 'json',
    error: function (request, status, error) {
      handleAjaxError(request, status, error);
    },
    success: function (data) {
      if (data.state != 'ok') {
        $('#div_alert').showAlert({message: data.result, level: 'danger'});
        return;
      }
      v_val = data.result;
      v_data = JSON.parse(v_val);
      
      var v_html = '';
      for (var i in v_data) {
        var v_item = "#"+v_data[i]['human_name']+"#";
        if (v_item == p_id) {
          v_html += '<option value="'+v_item+'" selected>'+v_item+'</option>';
        }
        else {
          v_html += '<option value="'+v_item+'">'+v_item+'</option>';
        }
      }
    
      // ----- Equipement actuel absent de la liste (ou champ vide) : ne rien présélectionner
      if (v_html.indexOf('" selected>') == -1) {
        v_html = '<option value="" selected>{{Choisir ...}}</option>'+v_html;
      }
      $('#cp_fp_device_list').html(v_html);
      // ----- Le champ n'est modifié qu'au choix ou à la validation : 'Annuler' le laisse tel quel

    }
  });
  
}


function cp_fp_device_change(event) {
  //alert('target :'+event.target.value);
  //$('#cp_fp_device_selected').val(event.target.value);
  
  cp_fp_device_select(event.target.value);
  
  
}

function cp_fp_device_select(p_value) {
  //alert('target :'+event.target.value);
  // ----- 'Choisir ...' validé tel quel : garder la valeur actuelle
  if (p_value != '') {
    $('#cp_fp_device_selected').val(p_value);
  }
  
  $('#cp_fp_device_selected').show();
  $('#cp_fp_device_list_open_span').show();

  $('#cp_fp_device_list').hide();
  $('#cp_fp_device_select_span').hide();
 
}

function cp_fp_device_cancel_select() {
  
  $('#cp_fp_device_selected').show();
  $('#cp_fp_device_list_open_span').show();

  $('#cp_fp_device_list').hide();
  $('#cp_fp_device_select_span').hide();
 
}



/*
 * saveEqLogic callback called by plugin.template before saving an eqLogic
 *
 * getJeeValues() ramasse TOUS les champs .eqLogicAttr de la page, panneaux
 * masques compris : sans filtrage, enregistrer un radiateur ecrirait aussi les
 * cles des panneaux de la zone et de la centrale (a vide).
 *
 * Le filtrage est deduit du DOM, et non d'une liste d'attributs a maintenir :
 * chaque nature declare les panneaux qui lui appartiennent, et on retire les
 * cles de configuration qui n'apparaissent QUE dans les panneaux d'une autre
 * nature. Ajouter un champ ne demande donc aucune mise a jour ici, a condition
 * de le placer dans le bon panneau.
 * Cf. docs/ARCHITECTURE.md §15.
 */

// ----- Panneaux de la page appartenant a chaque nature d'equipement. Toute
//       classe cp_panel_* utilisee dans les pages doit figurer ici : c'est
//       verifie par tests/test_statique.php.
var g_cp_nature_panels = {
  'radiateur' : ['cp_panel_radiateur', 'cp_panel_radiateur_zone'],
  'zone'      : ['cp_panel_zone',      'cp_panel_radiateur_zone'],
  'centrale'  : ['cp_panel_centrale']
};

function saveEqLogic(_eqLogic) {

  if (!_eqLogic.configuration) {
    return _eqLogic;
  }

  // ----- Nature de l'equipement : 'radiateur', 'zone' ou 'centrale'
  var v_type = _eqLogic.configuration.type;
  if (!g_cp_nature_panels[v_type]) {
    $('#div_alert').showAlert({message: 'saveEqLogic() : Type inconnu : '+v_type, level: 'warning'});
    return _eqLogic;
  }

  // ----- Panneaux appartenant aux autres natures
  var v_own_panels = g_cp_nature_panels[v_type];
  var v_foreign_panels = [];
  for (var v_nature in g_cp_nature_panels) {
    g_cp_nature_panels[v_nature].forEach(function (v_panel) {
      if ((v_own_panels.indexOf(v_panel) == -1) && (v_foreign_panels.indexOf(v_panel) == -1)) {
        v_foreign_panels.push(v_panel);
      }
    });
  }

  // ----- Classement des champs de configuration de la page : ceux qui sont
  //       dans un panneau d'une autre nature, et ceux qui sont ailleurs
  //       (hors panneau, ou dans un panneau de la nature en cours).
  var v_in_foreign = {};
  var v_elsewhere  = {};
  $('.eqLogicAttr[data-l1key=configuration][data-l2key]').each(function () {
    var v_elt = $(this);
    var v_key = v_elt.attr('data-l2key');
    var v_is_foreign = false;
    for (var v_i = 0; v_i < v_foreign_panels.length; v_i++) {
      if (v_elt.closest('.' + v_foreign_panels[v_i]).length > 0) {
        v_is_foreign = true;
        break;
      }
    }
    if (v_is_foreign) {
      v_in_foreign[v_key] = 1;
    }
    else {
      v_elsewhere[v_key] = 1;
    }
  });

  // ----- Une cle n'est retiree que si TOUTES ses occurrences sont dans des
  //       panneaux d'une autre nature : un champ commun reste donc sauvegarde
  //       meme si la meme cle apparaissait aussi dans un panneau etranger.
  for (var v_key in v_in_foreign) {
    if (!v_elsewhere[v_key]) {
      delete _eqLogic.configuration[v_key];
    }
  }

  return _eqLogic;
}



