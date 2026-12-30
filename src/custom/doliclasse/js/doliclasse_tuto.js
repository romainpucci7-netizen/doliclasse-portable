/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Tutoriels interactifs contextuels (Driver.js hors-ligne)
 * Couvre le Bureau 5S, l'import Excel et les 7 points fragiles Dolibarr (toutes formations)
 * Licence : GNU GPL v3+
 */
(function () {
	'use strict';

	var CLE_STOCKAGE = 'doliclasse_tuto_masque';
	var CLE_VUE_ENSEIGNANT = 'doliclasse_vue_enseignant';
	// Passer a true pour n'afficher la bascule Vue Enseignant qu'aux comptes Enseignant / Admin
	var RESTREINDRE_BASCULE_PROFIL = true;

	var vueEnseignantMemoire = null;
	var instanceDriverCourante = null;

	/**
	 * Lit le profil connecte transmis par actions_doliclasse.class.php (eleve, enseignant, admin).
	 *
	 * @returns {string}
	 */
	function obtenirProfilConnecte() {
		var scriptTag = document.getElementById('dc-tuto-script');
		return scriptTag ? (scriptTag.getAttribute('data-profil') || 'eleve').toLowerCase() : 'eleve';
	}

	/**
	 * Indique si l'interrupteur Vue Eleve / Vue Enseignant doit etre propose a l'utilisateur.
	 *
	 * @returns {boolean}
	 */
	function peutActiverVueEnseignant() {
		if (!RESTREINDRE_BASCULE_PROFIL) {
			return true;
		}
		return obtenirProfilConnecte() !== 'eleve';
	}

	/**
	 * Retourne true si la Vue Enseignant est activee (Vue Eleve par defaut).
	 *
	 * @returns {boolean}
	 */
	function estVueEnseignant() {
		if (!peutActiverVueEnseignant()) {
			return false;
		}
		try {
			var pref = window.localStorage.getItem(CLE_VUE_ENSEIGNANT);
			if (pref !== null) {
				vueEnseignantMemoire = (pref === '1');
				return vueEnseignantMemoire;
			}
		} catch (e) {
			// Ignore si localStorage est indisponible
		}
		return vueEnseignantMemoire === true;
	}

	/**
	 * Enregistre le choix Vue Eleve (false) / Vue Enseignant (true) dans localStorage.
	 *
	 * @param {boolean} actif True pour Vue Enseignant, false pour Vue Eleve
	 */
	function definirVueEnseignant(actif) {
		var valeur = Boolean(actif) && peutActiverVueEnseignant();
		vueEnseignantMemoire = valeur;
		try {
			window.localStorage.setItem(CLE_VUE_ENSEIGNANT, valeur ? '1' : '0');
		} catch (e) {
			// Repli memoire sur la page courante si localStorage est verrouille
		}
	}

	/**
	 * Normalise un texte (minuscules, sans accents) pour reconnaitre les libelles de boutons.
	 *
	 * @param {string} str Chaine brute
	 * @returns {string}
	 */
	function normaliser(str) {
		return (str || '')
			.toLowerCase()
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '')
			.replace(/\s+/g, ' ')
			.trim();
	}

	/**
	 * Verifie si un element DOM est reellement visible a l'ecran.
	 *
	 * @param {Element|null} el Element a tester
	 * @returns {boolean}
	 */
	function estVisible(el) {
		if (!el) {
			return false;
		}
		var rect = el.getBoundingClientRect();
		return rect.width > 0 && rect.height > 0;
	}

	/**
	 * Resout le premier element visible parmi une liste de selecteurs CSS.
	 * Prend en charge automatiquement les menus deroulants transformes par Select2.
	 *
	 * @param {Array<string>} selecteurs Liste de selecteurs par ordre de priorite
	 * @returns {Element|null}
	 */
	function resoudreElement(selecteurs) {
		if (!selecteurs || !selecteurs.length) {
			return null;
		}
		for (var i = 0; i < selecteurs.length; i++) {
			var sel = String(selecteurs[i] || '').trim();
			if (!sel) {
				continue;
			}
			var el = null;
			try {
				el = document.querySelector(sel);
			} catch (errSel) {
				el = null;
			}
			if (!el) {
				continue;
			}
			// Si Dolibarr a masque un <select> derriere Select2, on cible son conteneur visible
			if (el.tagName === 'SELECT') {
				var suivant = el.nextElementSibling;
				if (suivant && suivant.classList && suivant.classList.contains('select2') && estVisible(suivant)) {
					return suivant;
				}
			}
			if (estVisible(el)) {
				return el;
			}
		}
		return null;
	}

	/**
	 * Recherche un bouton d'action Dolibarr (barre basse .tabsAction ou formulaire) par son texte.
	 *
	 * @param {Array<string>} motsCles Sous-chaines recherchees (sans accents)
	 * @returns {Element|null}
	 */
	function trouverBoutonAction(motsCles) {
		var candidats = document.querySelectorAll('.tabsAction a, .tabsAction button, .tabsAction span.butAction, input[type="submit"], button[type="submit"]');
		for (var i = 0; i < candidats.length; i++) {
			var el = candidats[i];
			if (!estVisible(el)) {
				continue;
			}
			var txt = normaliser(el.tagName === 'INPUT' ? el.value : el.textContent);
			for (var j = 0; j < motsCles.length; j++) {
				if (txt.indexOf(normaliser(motsCles[j])) !== -1) {
					return el;
				}
			}
		}
		return null;
	}

	var cacheGuideMetier = null;
	var promesseGuideMetier = null;

	/**
	 * Echappe une chaine pour l'inserer proprement dans un attribut ou un bloc HTML.
	 *
	 * @param {string} str Texte brut
	 * @returns {string}
	 */
	function echapperHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	/**
	 * Construit la description HTML enrichie d'une etape v2.0 (4 blocs Eleve + bloc Enseignant conditionnel + signalement).
	 *
	 * @param {Object}        item              Etape issue de guide_metier.min.json
	 * @param {Array<string>} [competencesMod]  Competences du referentiel (affichees en Vue Enseignant)
	 * @param {boolean}       [afficherBascule] Affiche le bouton discret de bascule dans la bulle Driver.js
	 * @returns {string}
	 */
	function formaterDescriptionPedagogique(item, competencesMod, afficherBascule) {
		var blocQuoi = item.sur_quoi_je_clique || {};
		var blocPourquoi = item.pourquoi_je_clique || {};
		var quoi = blocQuoi.texte || '';
		var libelleExact = blocQuoi.libelle_dolibarr_exact || '';
		var pourquoi = blocPourquoi.texte || '';
		var piege = item.piege_a_eviter || '';
		var resultat = item.resultat_attendu || '';
		var repereProf = item.repere_enseignant || '';
		var cleSignal = item.signalement_erreur && item.signalement_erreur.cle_signalement
			? item.signalement_erreur.cle_signalement
			: '';
		var vueProf = estVueEnseignant();
		var listeComp = (vueProf && Array.isArray(competencesMod) && competencesMod.length) ? competencesMod : [];

		var html = '';
		if (quoi) {
			var badgeExact = libelleExact
				? '<span class="dc-tuto-libelle-exact">' + echapperHtml(libelleExact) + '</span>'
				: '';
			html += '<div class="dc-tuto-bloc dc-tuto-bloc-quoi">' +
				'<span class="dc-tuto-bloc-titre"><span>Sur quoi je clique</span>' + badgeExact + '</span>' +
				'<div>' + echapperHtml(quoi) + '</div></div>';
		}
		if (pourquoi) {
			html += '<div class="dc-tuto-bloc dc-tuto-bloc-pourquoi">' +
				'<span class="dc-tuto-bloc-titre"><span>Pourquoi je clique</span></span>' +
				'<div>' + echapperHtml(pourquoi) + '</div></div>';
		}
		if (piege) {
			html += '<div class="dc-tuto-bloc dc-tuto-bloc-piege">' +
				'<span class="dc-tuto-bloc-titre"><span>Piège à éviter</span></span>' +
				'<div>' + echapperHtml(piege) + '</div></div>';
		}
		if (resultat) {
			html += '<div class="dc-tuto-bloc dc-tuto-bloc-resultat">' +
				'<span class="dc-tuto-bloc-titre"><span>Résultat attendu</span></span>' +
				'<div>' + echapperHtml(resultat) + '</div></div>';
		}
		if (vueProf && (repereProf || listeComp.length)) {
			html += '<div class="dc-tuto-bloc dc-tuto-bloc-enseignant">' +
				'<span class="dc-tuto-bloc-titre"><span>Repère enseignant / CCF</span></span>';
			if (repereProf) {
				html += '<div>' + echapperHtml(repereProf) + '</div>';
			}
			if (listeComp.length) {
				html += '<ul class="dc-tuto-comp-list">';
				for (var c = 0; c < listeComp.length; c++) {
					html += '<li>' + echapperHtml(listeComp[c]) + '</li>';
				}
				html += '</ul>';
			}
			html += '</div>';
		}

		var avecBascule = Boolean(afficherBascule) && peutActiverVueEnseignant();
		if (cleSignal || avecBascule) {
			html += '<div class="dc-tuto-signal">';
			html += cleSignal
				? '<span>Repère : <code>' + echapperHtml(cleSignal) + '</code></span>'
				: '<span></span>';
			html += '<span class="dc-tuto-signal-actions">';
			if (avecBascule) {
				var clsMode = vueProf ? 'dc-tuto-mode-btn dc-mode-actif' : 'dc-tuto-mode-btn';
				var txtMode = vueProf ? 'Vue Enseignant : ON' : 'Vue Enseignant';
				html += '<button type="button" class="' + clsMode + '" aria-pressed="' + (vueProf ? 'true' : 'false') + '">' + txtMode + '</button>';
			}
			if (cleSignal) {
				html += '<button type="button" class="dc-tuto-signal-btn" data-cle-signal="' + echapperHtml(cleSignal) + '">Signaler une erreur</button>';
			}
			html += '</span></div>';
		}
		return html;
	}

	/**
	 * Retourne l'URL locale de guide_metier.min.json via l'attribut du script ou le chemin relatif.
	 *
	 * @returns {string}
	 */
	function obtenirUrlGuideMetier() {
		var scriptTag = document.getElementById('dc-tuto-script');
		if (scriptTag && scriptTag.src) {
			return scriptTag.src.replace(/\/js\/doliclasse_tuto\.js(?:\?.*)?$/i, '/data/guide_metier.min.json');
		}
		return '../data/guide_metier.min.json';
	}

	/**
	 * Charge guide_metier.min.json une seule fois en local (hors-ligne).
	 *
	 * @returns {Promise<Object|null>}
	 */
	function chargerGuideMetier() {
		if (cacheGuideMetier) {
			return Promise.resolve(cacheGuideMetier);
		}
		if (promesseGuideMetier) {
			return promesseGuideMetier;
		}
		if (typeof window.fetch !== 'function') {
			return Promise.resolve(null);
		}
		promesseGuideMetier = window.fetch(obtenirUrlGuideMetier(), { cache: 'no-store' })
			.then(function (rep) {
				if (!rep || !rep.ok) {
					return null;
				}
				return rep.json();
			})
			.then(function (data) {
				cacheGuideMetier = (data && Array.isArray(data.modules)) ? data : null;
				return cacheGuideMetier;
			})
			.catch(function () {
				return null;
			});
		return promesseGuideMetier;
	}

	/**
	 * Detecte l'etat reel de l'ecran Dolibarr courant (list, payment, create, draft, validated).
	 *
	 * @param {string} chemin window.location.pathname en minuscules
	 * @param {string} query  window.location.search en minuscules
	 * @returns {string}
	 */
	function detecterContextePage(chemin, query) {
		if (chemin.indexOf('paiement.php') !== -1) {
			return 'payment';
		}
		if (/list\.php$/i.test(chemin)) {
			return 'list';
		}
		if (/(?:^|[?&])action=create(?:&|$)/i.test(query)) {
			return 'create';
		}
		var formAjout = document.querySelector('form input[name="action"][value="add"]');
		var barreActions = document.querySelector('.tabsAction');
		if (formAjout && (!barreActions || !estVisible(barreActions))) {
			return 'create';
		}
		var indicBrouillon = resoudreElement([
			'a.butAction[href*="action=valid"]',
			'.tabsAction a[href*="action=valid"]',
			'#addline',
			'input[name="addline"]'
		]);
		if (indicBrouillon) {
			return 'draft';
		}
		var zoneRef = document.querySelector('.arearef, .refid, .fichehead');
		if (zoneRef && /\(PROV\d*\)|\bPROV\d+\b/i.test(zoneRef.textContent || '')) {
			return 'draft';
		}
		return 'validated';
	}

	/**
	 * Recherche un bouton ou lien visible par mots-cles normalises (niveau 2 du ciblage v2.0).
	 * Ignore les boutons internes du dock DoliClasse et des bulles Driver.js.
	 *
	 * @param {Array<string>} motsCles Liste de libelles recherches
	 * @returns {Element|null}
	 */
	function trouverBoutonParMotsCles(motsCles) {
		if (!Array.isArray(motsCles) || !motsCles.length) {
			return null;
		}
		var motsNorm = [];
		for (var m = 0; m < motsCles.length; m++) {
			var norm = normaliser(motsCles[m]);
			if (norm) {
				motsNorm.push(norm);
			}
		}
		if (!motsNorm.length) {
			return null;
		}

		var groupes = [
			'a.butAction, .tabsAction a, .tabsAction button, .tabsAction span.butAction, input[type="submit"], button, a.btnTitle',
			'div.tabs a, div.vmenu a'
		];

		for (var g = 0; g < groupes.length; g++) {
			var candidats = document.querySelectorAll(groupes[g]);
			for (var i = 0; i < candidats.length; i++) {
				var el = candidats[i];
				if (!estVisible(el)) {
					continue;
				}
				if (el.closest && (el.closest('#dc-tuto-dock') || el.closest('.driver-popover') || el.closest('#dc-manual-drawer'))) {
					continue;
				}
				var texteBrut = (el.tagName === 'INPUT' ? el.value : el.textContent) +
					' ' + (el.getAttribute('title') || '') +
					' ' + (el.getAttribute('aria-label') || '');
				var txt = normaliser(texteBrut);
				for (var j = 0; j < motsNorm.length; j++) {
					if (txt.indexOf(motsNorm[j]) !== -1) {
						return el;
					}
				}
			}
		}
		return null;
	}

	/**
	 * Resout la cible DOM d'une etape v2.0 selon les 3 niveaux de secours.
	 *
	 * @param {Object} ciblage Objet etape.ciblage
	 * @returns {{element: Element|null, conserver: boolean}}
	 */
	function resoudreCibleEtape(ciblage) {
		var cfg = ciblage || {};
		var selectors = Array.isArray(cfg.selectors) ? cfg.selectors : [];
		var keywords = Array.isArray(cfg.button_keywords) ? cfg.button_keywords : [];
		var fallbackCenter = cfg.fallback_center === true;

		// Niveau 1 : selecteurs CSS ordonnes (avec gestion Select2)
		var el = resoudreElement(selectors);
		if (el) {
			return { element: el, conserver: true };
		}

		// Niveau 2 : recherche par texte/titre de bouton visible
		el = trouverBoutonParMotsCles(keywords);
		if (el) {
			return { element: el, conserver: true };
		}

		// Niveau 3 : bulle centree si autorisee, sinon omission silencieuse
		if (fallbackCenter) {
			return { element: null, conserver: true };
		}
		return { element: null, conserver: false };
	}

	/**
	 * Trouve l'ecran correspondant dans guide_metier.min.json en privilegiant l'url_pattern le plus specifique.
	 *
	 * @param {Object|null} guide  Donnees guide_metier.min.json
	 * @param {string}      chemin window.location.pathname en minuscules
	 * @returns {{module: Object, ecran: Object}|null}
	 */
	function trouverEcranGuide(guide, chemin) {
		if (!guide || !Array.isArray(guide.modules)) {
			return null;
		}
		var meilleur = null;
		var meilleureLongueur = 0;

		for (var m = 0; m < guide.modules.length; m++) {
			var mod = guide.modules[m];
			if (!mod || !Array.isArray(mod.ecrans)) {
				continue;
			}
			for (var e = 0; e < mod.ecrans.length; e++) {
				var ecran = mod.ecrans[e];
				var motif = String((ecran && ecran.url_pattern) || '').toLowerCase().trim();
				if (!motif) {
					continue;
				}
				if (chemin.indexOf(motif) !== -1 && motif.length > meilleureLongueur) {
					meilleureLongueur = motif.length;
					meilleur = { module: mod, ecran: ecran };
				}
			}
		}
		return meilleur;
	}

	/**
	 * Construit les etapes Driver.js depuis guide_metier.min.json (schema v2.0) pour la page et l'etat courants.
	 *
	 * @param {Object|null} guide  Donnees guide_metier.min.json
	 * @param {string}      chemin window.location.pathname en minuscules
	 * @param {string}      query  window.location.search en minuscules
	 * @returns {{nom: string, etapes: Array<Object>}|null}
	 */
	function obtenirScenarioGuideJson(guide, chemin, query) {
		var match = trouverEcranGuide(guide, chemin);
		if (!match) {
			return null;
		}
		var mod = match.module;
		var ecran = match.ecran;
		var contexteActuel = detecterContextePage(chemin, query);

		var rawEtapes = Array.isArray(ecran.etapes_driverjs) ? ecran.etapes_driverjs.slice() : [];
		rawEtapes.sort(function (a, b) {
			return (Number(a && a.ordre) || 999) - (Number(b && b.ordre) || 999);
		});

		var etapesFiltrees = [];
		for (var k = 0; k < rawEtapes.length; k++) {
			var item = rawEtapes[k] || {};
			var ctxEtape = String(item.contexte_page || 'all').toLowerCase().trim();
			if (ctxEtape !== 'all' && ctxEtape !== contexteActuel) {
				continue;
			}

			var ciblage = item.ciblage || {};
			var resolution = resoudreCibleEtape(ciblage);
			if (!resolution.conserver) {
				continue;
			}

			var compEtape = (etapesFiltrees.length === 0 && Array.isArray(mod.competences_referentiel))
				? mod.competences_referentiel
				: null;
			var pop = {
				title: item.titre || 'Étape de guidage',
				description: formaterDescriptionPedagogique(item, compEtape, true)
			};
			if (resolution.element) {
				if (ciblage.side) {
					pop.side = ciblage.side;
				}
				if (ciblage.align) {
					pop.align = ciblage.align;
				}
			}

			var etapeObj = { popover: pop };
			if (resolution.element) {
				etapeObj.element = resolution.element;
			}
			etapesFiltrees.push(etapeObj);
		}

		if (etapesFiltrees.length > 0) {
			return {
				nom: ecran.titre_ecran || mod.libelle || 'Tutoriel métier',
				etapes: etapesFiltrees
			};
		}
		return null;
	}

  /**
   * Construit une etape Driver.js propre (cible un element si present, sinon bulle centree).
   *
   * @param {Element|null} el          Element DOM a surligner (ou null pour bulle centree)
   * @param {string}       titre       Titre de l'etape
   * @param {string}       description Explication pedagogique concise
   * @param {string}       [cote]      Position preferee ('top', 'bottom', 'left', 'right')
   * @returns {Object}
   */
  function creerEtape(el, titre, description, cote) {
          var etape = {
                  popover: {
                          title: titre,
                          description: description
                  }
          };
          if (el && estVisible(el)) {
                  etape.element = el;
                  if (cote) {
                          etape.popover.side = cote;
                  }
          }
          return etape;
  }
	/**
	 * Construit la liste des etapes contextuelles selon la page Dolibarr affichee.
	 *
	 * @returns {{nom: string, etapes: Array<Object>}}
	 */
	function obtenirScenarioPage() {
		var chemin = (window.location.pathname || '').toLowerCase();
		var query = (window.location.search || '').toLowerCase();
		var estCreation = query.indexOf('action=create') !== -1;

		// 0. Bureau DoliClasse
		if (chemin.indexOf('/custom/doliclasse/index.php') !== -1 || chemin.endsWith('/custom/doliclasse/')) {
			var premierPole = resoudreElement(['.dc-theme']);
			var premiereCarte = resoudreElement(['.dc-card']);
			var actionsCarte = resoudreElement(['.dc-card-actions']);
			var carteExcel = resoudreElement(['a[href*="import_excel.php"]']);

			return {
				nom: 'Bureau DoliClasse',
				etapes: [
					creerEtape(null, 'Bienvenue sur le Bureau DoliClasse', 'Cet écran regroupe tous les modules du PGI rangés par pôles métiers selon une approche 5S. Vous pouvez revenir ici à tout moment en cliquant sur « Bureau DoliClasse » dans la barre supérieure.'),
					creerEtape(premierPole, 'Des activités classées par pôles', 'Chaque section rassemble les opérations d\'un même domaine : Ventes, Achats/Catalogue, Trésorerie, Accueil/Organisation, puis Base Excel et Aide.', 'bottom'),
					creerEtape(premiereCarte, 'Deux raccourcis sur chaque carte', 'Cliquez sur « Ouvrir » pour consulter la liste existante, ou directement sur « + Nouveau » pour créer une nouvelle fiche sans étape intermédiaire.', 'bottom'),
					creerEtape(actionsCarte || carteExcel, 'Charger une entreprise ou consulter l\'aide', 'Tout en bas du Bureau, la section « Base de données & Aide » vous permet d\'importer un fichier Excel envoyé par votre enseignant ou de relire les 7 fiches réflexes.', 'top')
				]
			};
		}

		// 0 bis. Module Base Excel
		if (chemin.indexOf('/custom/doliclasse/import_excel.php') !== -1) {
			var cartesChoix = resoudreElement(['.dc-choice-grid', '.dc-focused-card']);
			return {
				nom: 'Base de données Excel',
				etapes: [
					creerEtape(cartesChoix, 'Choisir la bonne opération Excel', 'Action 1 (Compléter) ajoute ou met à jour des données sans rien effacer. Action 2 (Remplacer) efface l\'ancienne entreprise pour charger un tout nouveau cas transmis par votre enseignant. L\'Action 3 fournit le classeur vierge.', 'top')
				]
			};
		}

		// POINT FRAGILE 1 : Clients & Fournisseurs (Societe)
		if (chemin.indexOf('/societe/card.php') !== -1) {
			var champNom = resoudreElement(['input[name="name"]', '#name']);
			var champClient = resoudreElement(['#customerprospect', 'select[name="client"]']);
			var champFourn = resoudreElement(['select[name="fournisseur"]', '#fournisseur']);
			var champCode = resoudreElement(['input[name="code_client"]', '#customer_code']);
			var btnSave = trouverBoutonAction(['creer tiers', 'enregistrer', 'modifier']);

			var etapesTiers = [
				creerEtape(null, 'Point de vigilance — Fiche Tiers', 'Avant d\'établir un devis, une commande ou un achat, le client ou le fournisseur doit être correctement qualifié dans cette fiche.')
			];
			if (champNom) {
				etapesTiers.push(creerEtape(champNom, '1. Nom du tiers', 'Saisissez la raison sociale exacte de l\'entreprise (ou le nom du particulier).', 'bottom'));
			}
			etapesTiers.push(creerEtape(champClient, '2. Statut Client / Prospect (Point critique !)', 'Erreur fréquente : si ce champ reste sur « Ni prospect, ni client », ce tiers n\'apparaîtra jamais dans la liste lors de la création d\'un devis ou d\'une facture !', 'bottom'));
			if (champFourn) {
				etapesTiers.push(creerEtape(champFourn, '3. Statut Fournisseur', 'Passez ce champ sur « Oui » uniquement si vous achetez des marchandises ou prestations auprès de ce tiers.', 'bottom'));
			}
			if (champCode) {
				etapesTiers.push(creerEtape(champCode, '4. Code tiers libre', 'Vous pouvez saisir librement un code pédagogique simple (ex. CL001, FR001) ou laisser Dolibarr le gérer.', 'bottom'));
			}
			if (btnSave) {
				etapesTiers.push(creerEtape(btnSave, '5. Enregistrer la fiche', 'N\'oubliez pas de valider le formulaire en bas de page pour créer la fiche dans la base.', 'top'));
			}
			return { nom: 'Clients & Fournisseurs', etapes: etapesTiers };
		}

		if (chemin.indexOf('/societe/list.php') !== -1) {
			var btnNouveauTiers = resoudreElement(['a[href*="societe/card.php"][href*="create"]', '.butActionNew']);
			return {
				nom: 'Liste des Tiers',
				etapes: [
					creerEtape(null, 'Annuaire Clients & Fournisseurs', 'Cliquez sur le nom d\'un tiers dans le tableau pour ouvrir sa fiche, vérifier ses coordonnées ou consulter son historique commercial.'),
					creerEtape(btnNouveauTiers, 'Créer une nouvelle fiche', 'Utilisez ce bouton (ou « + Nouveau » sur le Bureau) pour enregistrer un nouveau client, prospect ou fournisseur. Pensez toujours à bien choisir son statut Client / Fournisseur !', 'bottom')
				]
			};
		}

		// POINTS FRAGILES 2, 3, 4, 5 : Devis clients (Propal)
		if (chemin.indexOf('/comm/propal/card.php') !== -1) {
			if (estCreation) {
				var selClientDevis = resoudreElement(['#socid', 'select[name="socid"]']);
				var btnCreerBrouillon = trouverBoutonAction(['creer brouillon', 'creer']);
				return {
					nom: 'Création d\'un devis',
					etapes: [
						creerEtape(null, 'Étape 1 sur 2 : Créer l\'en-tête du devis', 'Dans Dolibarr, un devis se crée toujours en deux temps : d\'abord l\'en-tête (client, date, conditions), puis les lignes de produits sur l\'écran suivant.'),
						creerEtape(selClientDevis, 'Choisir le client', 'Sélectionnez le client concerné. S\'il n\'apparaît pas, vérifiez dans sa fiche Tiers qu\'il est bien qualifié comme « Client » ou « Prospect ».', 'bottom'),
						creerEtape(btnCreerBrouillon, 'Créer le brouillon', 'Cliquez ici pour ouvrir la fiche devis au statut Brouillon (numéro PROV...) et ajouter vos articles.', 'top')
					]
				};
			}

			var blocAjoutLigne = resoudreElement(['#idprod', '#search_idprod', 'select[name="idprod"]', 'textarea[name="dp_desc"]']);
			var btnAjouterLigne = resoudreElement(['#addline', 'input[name="addline"]']);
			var btnValiderDevis = trouverBoutonAction(['valider']);
			var btnTransfoDevis = trouverBoutonAction(['creer commande', 'creer facture', 'signer', 'classer signe']);
			var blocPdfDevis = resoudreElement(['#builddoc_form', 'form[name="builddoc"]', '.linkedfiles']);

			var etapesDevis = [
				creerEtape(null, 'Fiche Devis — Les 4 réflexes essentiels', 'Ce tutoriel vérifie les points sensibles : ajout des lignes, validation officielle, transformation sans ressaisie et récupération du PDF.')
			];
			if (blocAjoutLigne || btnAjouterLigne) {
				etapesDevis.push(creerEtape(blocAjoutLigne, '1. Saisir les lignes d\'articles', 'Sélectionnez un produit/service prédéfini (ou saisissez une ligne libre), indiquez la quantité et la remise éventuelle.', 'top'));
				etapesDevis.push(creerEtape(btnAjouterLigne, '2. Cliquer sur « Ajouter » (Point critique !)', 'Erreur la plus fréquente : tant que vous n\'avez pas cliqué sur « Ajouter », la ligne saisie n\'est pas enregistrée dans le devis !', 'left'));
			}
			if (btnValiderDevis) {
				etapesDevis.push(creerEtape(btnValiderDevis, '3. Valider le brouillon', 'Tant que le numéro commence par PROV, le devis est un brouillon. Cliquez sur « Valider » pour lui attribuer son numéro officiel et retirer le filigrane Brouillon du PDF.', 'top'));
			}
			if (btnTransfoDevis) {
				etapesDevis.push(creerEtape(btnTransfoDevis, '4. Transformer sans jamais ressaisir', 'Quand le client accepte le devis, utilisez les boutons d\'action ici (Signer, puis Créer commande ou Créer facture) : toutes les lignes et la TVA sont reprises automatiquement !', 'top'));
			}
			etapesDevis.push(creerEtape(blocPdfDevis, '5. Récupérer le PDF du devis', 'Le document PDF prêt à remettre au client se trouve dans ce bloc « Fichiers joints ». Cliquez sur son nom pour l\'ouvrir ou sur « Générer » après une modification.', 'top'));

			return { nom: 'Devis client', etapes: etapesDevis };
		}

		// POINTS FRAGILES 2, 3, 4, 5 : Commandes clients
		if (chemin.indexOf('/commande/card.php') !== -1) {
			if (estCreation) {
				var selClientCmd = resoudreElement(['#socid', 'select[name="socid"]']);
				var btnCreerCmd = trouverBoutonAction(['creer brouillon', 'creer']);
				return {
					nom: 'Création d\'une commande',
					etapes: [
						creerEtape(null, 'Astuce PGI avant de créer à la main', 'Si un devis accepté existe déjà pour ce client, ouvrez plutôt le devis et cliquez sur « Créer commande » pour éviter toute ressaisie !'),
						creerEtape(selClientCmd, 'Sélectionner le client', 'Choisissez le client qui passe commande, vérifiez la date, puis cliquez sur « Créer brouillon ».', 'bottom'),
						creerEtape(btnCreerCmd, 'Valider l\'en-tête', 'Vous pourrez ensuite ajouter les articles ligne par ligne.', 'top')
					]
				};
			}

			var btnAddCmd = resoudreElement(['#addline', 'input[name="addline"]']);
			var btnValCmd = trouverBoutonAction(['valider']);
			var btnFactCmd = trouverBoutonAction(['creer facture', 'creer expedition']);
			var blocPdfCmd = resoudreElement(['#builddoc_form', 'form[name="builddoc"]']);

			var etapesCmd = [
				creerEtape(null, 'Suivi d\'une commande client', 'Vérifiez vos lignes d\'articles, validez la commande pour déclencher sa numérotation officielle, puis générez directement la facture.')
			];
			if (btnAddCmd) {
				etapesCmd.push(creerEtape(btnAddCmd, 'Bouton « Ajouter » obligatoire', 'Cliquez toujours sur « Ajouter » après chaque ligne d\'article saisie.', 'left'));
			}
			if (btnValCmd) {
				etapesCmd.push(creerEtape(btnValCmd, 'Valider la commande', 'Passe la commande du statut Brouillon (PROV) au statut Validée.', 'top'));
			}
			if (btnFactCmd) {
				etapesCmd.push(creerEtape(btnFactCmd, 'Transformer en facture', 'Cliquez ici pour facturer directement cette commande sans ressaisir les produits.', 'top'));
			}
			etapesCmd.push(creerEtape(blocPdfCmd, 'Bon de commande PDF', 'Téléchargez ici le PDF officiel après validation.', 'top'));
			return { nom: 'Commande client', etapes: etapesCmd };
		}

		// POINTS FRAGILES 2, 3, 5, 6 : Factures clients
		if (chemin.indexOf('/compta/facture/card.php') !== -1) {
			if (estCreation) {
				var selClientFac = resoudreElement(['#socid', 'select[name="socid"]']);
				var btnCreerFac = trouverBoutonAction(['creer brouillon', 'creer']);
				return {
					nom: 'Création d\'une facture',
					etapes: [
						creerEtape(null, 'Astuce PGI : partir du devis ou de la commande', 'Si un devis signé ou une commande existe déjà, ouvrez-le et cliquez sur « Créer facture » plutôt que de tout ressaisir ici.'),
						creerEtape(selClientFac, 'Client à facturer', 'Sélectionnez le client, vérifiez la date de facturation et les conditions de règlement.', 'bottom'),
						creerEtape(btnCreerFac, 'Créer le brouillon de facture', 'La facture démarre en brouillon (PROV) pour vous laisser contrôler les montants HT / TVA / TTC avant validation définitive.', 'top')
					]
				};
			}

			var btnAddFac = resoudreElement(['#addline', 'input[name="addline"]']);
			var btnValFac = trouverBoutonAction(['valider']);
			var btnReglerFac = trouverBoutonAction(['saisir reglement', 'reglement']);
			var btnAvoirFac = trouverBoutonAction(['creer avoir', 'avoir']);
			var blocPdfFac = resoudreElement(['#builddoc_form', 'form[name="builddoc"]']);

			var etapesFac = [
				creerEtape(null, 'Facture client & Piste d\'audit', 'Règle légale : une fois validée, une facture reçoit un numéro chronologique définitif (FA...) et ne se supprime plus. En cas d\'erreur, on émet une facture d\'avoir.')
			];
			if (btnAddFac) {
				etapesFac.push(creerEtape(btnAddFac, '1. Ajouter chaque ligne', 'Après avoir choisi le produit et la quantité, cliquez impérativement sur « Ajouter » avant de valider la facture.', 'left'));
			}
			if (btnValFac) {
				etapesFac.push(creerEtape(btnValFac, '2. Valider la facture (irréversible)', 'Contrôlez bien les totaux HT, TVA et TTC avant de cliquer sur « Valider » : le numéro officiel FA... sera alors attribué.', 'top'));
			}
			if (btnReglerFac) {
				etapesFac.push(creerEtape(btnReglerFac, '3. Encaisser un règlement client', 'Lorsque le client paie, cliquez ici pour enregistrer le virement, le chèque ou la carte bancaire sur le bon compte bancaire.', 'top'));
			}
			if (btnAvoirFac) {
				etapesFac.push(creerEtape(btnAvoirFac, '4. Corriger une erreur après validation', 'Pour annuler ou corriger une facture déjà validée, utilisez « Créer avoir » afin de respecter la piste d\'audit comptable.', 'top'));
			}
			etapesFac.push(creerEtape(blocPdfFac, '5. Télécharger la facture PDF définitive', 'Une fois la facture validée, cliquez sur le fichier .pdf dans ce bloc (vérifiez l\'absence du filigrane Brouillon).', 'top'));

			return { nom: 'Facture client', etapes: etapesFac };
		}

		// POINT FRAGILE 6 : Ecran de saisie d'un reglement
		if (chemin.indexOf('/compta/paiement.php') !== -1) {
			var champDateP = resoudreElement(['#re', 'input[name="re"]']);
			var champModeP = resoudreElement(['#selectpaiementcode', 'select[name="paiementcode"]']);
			var champCompteP = resoudreElement(['#selectaccountid', 'select[name="accountid"]']);
			var champMontantP = resoudreElement(['input[name^="amount_"]', '.amount']);
			var btnSaveP = trouverBoutonAction(['payer', 'enregistrer', 'valider']);

			return {
				nom: 'Saisie d\'un règlement',
				etapes: [
					creerEtape(null, 'Enregistrer un règlement', 'Quatre informations doivent être vérifiées pour que le règlement apparaisse correctement en banque et que la facture passe au statut « Payée ».'),
					creerEtape(champDateP, '1. Date du règlement', 'Vérifiez la date réelle de réception du paiement (virement, chèque ou espèces).', 'bottom'),
					creerEtape(champModeP, '2. Mode de règlement (Point critique !)', 'Sélectionnez impérativement le moyen de paiement utilisé (Virement, Chèque, Carte bancaire...).', 'bottom'),
					creerEtape(champCompteP, '3. Compte bancaire', 'Choisissez le compte bancaire de l\'entreprise qui reçoit l\'argent (sans cela, le suivi de trésorerie reste incomplet).', 'bottom'),
					creerEtape(champMontantP, '4. Montant encaissé', 'Saisissez le montant payé par le client (vous pouvez cliquer sur le reste à payer pour le recopier automatiquement), puis validez.', 'top'),
					creerEtape(btnSaveP, '5. Confirmer le règlement', 'Cliquez sur « Payer » puis confirmez sur l\'écran récapitulatif suivant.', 'top')
				]
			};
		}

		// POINT FRAGILE 7A : Agenda & Appels (Relation client)
		if (chemin.indexOf('/comm/action/') !== -1) {
			var champLibelleAg = resoudreElement(['input[name="label"]', '#label']);
			var champTiersAg = resoudreElement(['#socid', 'select[name="socid"]']);
			return {
				nom: 'Agenda & Appels',
				etapes: [
					creerEtape(null, 'Tracer un échange client (Relation client)', 'Chaque appel, rendez-vous ou relance consigné ici alimente l\'historique de l\'entreprise.'),
					creerEtape(champLibelleAg, '1. Objet clair et précis', 'Indiquez un intitulé professionnel (ex. « Relance devis DEV-01 » ou « Appel client — délai livraison »).', 'bottom'),
					creerEtape(champTiersAg, '2. Rattacher au Tiers (Point critique !)', 'Erreur fréquente : n\'oubliez jamais de sélectionner le client concerné ici, sinon l\'événement n\'apparaîtra pas dans sa fiche client !', 'bottom')
				]
			};
		}

		// POINT FRAGILE 7B : Reclamations / Tickets (SAV & Suivi)
		if (chemin.indexOf('/ticket/') !== -1) {
			var champSujetTk = resoudreElement(['input[name="subject"]', '#subject']);
			var champTiersTk = resoudreElement(['#socid', 'select[name="socid"]']);
			var champGraviteTk = resoudreElement(['select[name="severity_code"]', 'select[name="type_code"]']);
			return {
				nom: 'Réclamations / Tickets',
				etapes: [
					creerEtape(null, 'Suivre une demande ou un litige client (SAV & Suivi)', 'Un ticket permet de qualifier une réclamation, d\'en assurer le suivi jusqu\'à sa clôture et de garder une preuve écrite.'),
					creerEtape(champTiersTk, '1. Rattacher au client (Point critique !)', 'Reliez systématiquement la réclamation à la fiche du client concerné pour assurer la traçabilité CRM.', 'bottom'),
					creerEtape(champGraviteTk || champSujetTk, '2. Qualifier la demande et son urgence', 'Précisez le type de demande, le niveau d\'urgence et rédigez un résumé factuel et courtois.', 'bottom')
				]
			};
		}

		// Catalogue Produits & Services
		if (chemin.indexOf('/product/card.php') !== -1) {
			var champRefP = resoudreElement(['input[name="ref"]', '#ref']);
			var champLabelP = resoudreElement(['input[name="label"]', '#label']);
			var champPrixP = resoudreElement(['input[name="price"]', '#price']);
			return {
				nom: 'Fiche Produit / Service',
				etapes: [
					creerEtape(null, 'Créer ou modifier un article du catalogue', 'Les articles enregistrés ici seront proposés automatiquement dans vos devis, commandes et factures.'),
					creerEtape(champRefP, '1. Référence unique', 'Utilisez une codification claire et cohérente (ex. ART-001 pour un produit, SRV-001 pour une prestation).', 'bottom'),
					creerEtape(champLabelP, '2. Libellé commercial', 'C\'est ce libellé qui s\'imprimera sur les devis et factures envoyés aux clients.', 'bottom'),
					creerEtape(champPrixP, '3. Prix de vente HT et TVA', 'Indiquez le prix hors taxes et le taux de TVA applicable (20 %, 10 %, 5,5 % ou 0 %) : Dolibarr calcule le TTC automatiquement.', 'bottom')
				]
			};
		}

		// Repli generique pour tous les autres ecrans Dolibarr (Listes, Achats, Banque, Compta...)
		var lienBureauTop = resoudreElement(['#mainmenutd_doliclasse a', 'a[href*="custom/doliclasse/index.php"]']);
		var scriptTag = document.getElementById('dc-tuto-script');
		var urlAide = scriptTag ? scriptTag.getAttribute('data-aide-url') : '';
		var lienAideHtml = urlAide
			? ' Pour revoir les 7 fiches réflexes détaillées, ouvrez <a href="' + urlAide + '" style="color:#263c5c;font-weight:700;text-decoration:underline;">le Mode d\'emploi intégré</a>.'
			: '';

		return {
			nom: 'Repères rapides',
			etapes: [
				creerEtape(lienBureauTop, 'Revenir à tout moment sur le Bureau', 'Cliquez sur « Bureau DoliClasse » dans la barre bleu marine en haut pour retrouver toutes vos activités classées par pôles.', 'bottom'),
				creerEtape(null, 'Besoin d\'aide sur un module ?', 'Les tutoriels pas-à-pas complets se déclenchent directement à l\'intérieur des fiches (Clients/Fournisseurs, Devis, Commandes, Factures, Règlements, Agenda et Tickets).' + lienAideHtml)
			]
		};
	}

	/**
	 * Ecoute les clics sur « Signaler une erreur » et sur la bascule Vue Enseignant dans les bulles Driver.js.
	 */
	document.addEventListener('click', function (ev) {
		var btnMode = ev.target && ev.target.closest ? ev.target.closest('.dc-tuto-mode-btn') : null;
		if (btnMode && peutActiverVueEnseignant()) {
			var idxActif = 0;
			if (instanceDriverCourante && typeof instanceDriverCourante.getActiveIndex === 'function') {
				var cur = instanceDriverCourante.getActiveIndex();
				if (typeof cur === 'number' && cur >= 0) {
					idxActif = cur;
				}
			}
			definirVueEnseignant(!estVueEnseignant());
			synchroniserModeEnseignantManuel();
			if (instanceDriverCourante && typeof instanceDriverCourante.destroy === 'function') {
				instanceDriverCourante.destroy();
			}
			demarrerTutoriel(idxActif);
			return;
		}

		var cible = ev.target && ev.target.closest ? ev.target.closest('.dc-tuto-signal-btn') : null;
		if (!cible) {
			return;
		}
		var cle = cible.getAttribute('data-cle-signal') || '';
		if (!cle) {
			return;
		}
		try {
			if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
				navigator.clipboard.writeText(cle).catch(function () {});
			}
		} catch (e) {}

		document.dispatchEvent(new CustomEvent('doliclasse:signaler_erreur_tuto', {
			bubbles: true,
			detail: {
				cle_signalement: cle,
				url: window.location.pathname + window.location.search
			}
		}));

		cible.textContent = 'Repère noté (' + cle + ')';
	});

	/**
	 * Lance la visite guidee Driver.js pour la page courante (guide_metier.min.json v2.0 en priorite, repli local sinon).
	 *
	 * @param {number} [indexDepart] Index d'etape de depart (utile lors d'un basculement de vue en direct)
	 */
	function demarrerTutoriel(indexDepart) {
		fermerManuel();
		if (!window.driver || !window.driver.js || typeof window.driver.js.driver !== 'function') {
			return;
		}
		var chemin = (window.location.pathname || '').toLowerCase();
		var query = (window.location.search || '').toLowerCase();

		chargerGuideMetier().then(function (guide) {
			var scenario = obtenirScenarioGuideJson(guide, chemin, query);
			if (!scenario || !scenario.etapes || !scenario.etapes.length) {
				scenario = obtenirScenarioPage();
			}
			if (!scenario || !scenario.etapes || !scenario.etapes.length) {
				return;
			}

			var idx = (typeof indexDepart === 'number' && indexDepart >= 0 && indexDepart < scenario.etapes.length)
				? indexDepart
				: 0;

			instanceDriverCourante = window.driver.js.driver({
				showProgress: true,
				progressText: 'Étape {{current}} sur {{total}}',
				nextBtnText: 'Suivant →',
				prevBtnText: '← Précédent',
				doneBtnText: 'Terminer',
				allowClose: true,
				overlayOpacity: 0.42,
				stagePadding: 6,
				popoverClass: 'dc-driver-popover',
				steps: scenario.etapes,
				onDestroyed: function () {
					instanceDriverCourante = null;
				}
			});
			instanceDriverCourante.drive(idx);
		});
	}

	/**
	 * Lit ou enregistre la preference Mode Guide / Mode Autonome (CCF) dans localStorage.
	 * Par defaut : deploye pour Eleve (entrainement formatif), reduit pour Enseignant/Admin (videoprojecteur).
	 */
	function estMasque() {
		try {
			var pref = window.localStorage.getItem(CLE_STOCKAGE);
			if (pref !== null) {
				return pref === '1';
			}
		} catch (e) {
			// Ignore si le stockage local est indisponible
		}
		var scriptTag = document.getElementById('dc-tuto-script');
		var profil = scriptTag ? (scriptTag.getAttribute('data-profil') || 'eleve') : 'eleve';
		return profil !== 'eleve';
	}

	function definirMasque(valeur) {
		try {
			window.localStorage.setItem(CLE_STOCKAGE, valeur ? '1' : '0');
		} catch (e) {
			// Ignore si le stockage local est indisponible
		}
	}

	// =========================================================================
	// ETAPE B : TIROIR LATERAL DE MANUEL CONTEXTUEL & RECHERCHE HORS-LIGNE
	// =========================================================================

	var manuelEtat = {
		ouvert: false,
		guide: null,
		indexRecherche: null,
		modulesTries: [],
		moduleId: '',
		ecranId: '',
		ecranCourantId: '',
		moduleCourantId: '',
		contexteCourant: 'all',
		onglet: 'procedures',
		requete: '',
		sectionWikiCible: '',
		backdrop: null,
		drawer: null,
		btnModeProf: null,
		inputRecherche: null,
		btnClearRecherche: null,
		selectEcran: null,
		btnIci: null,
		tabsBar: null,
		tabProf: null,
		bodyEl: null
	};

	/**
	 * Trie les modules du guide par ordre_affichage sans muter l'objet d'origine.
	 *
	 * @param {Object} guide Donnees guide_metier.min.json
	 * @returns {Array<Object>}
	 */
	function obtenirModulesTries(guide) {
		if (!guide || !Array.isArray(guide.modules)) {
			return [];
		}
		return guide.modules.slice().sort(function (a, b) {
			return (Number(a && a.ordre_affichage) || 999) - (Number(b && b.ordre_affichage) || 999);
		});
	}

	/**
	 * Retrouve un couple {module, ecran} par leurs identifiants.
	 *
	 * @param {string} moduleId Identifiant du module
	 * @param {string} ecranId  Identifiant de l'ecran
	 * @returns {{module: Object, ecran: Object}|null}
	 */
	function trouverSelectionManuel(moduleId, ecranId) {
		for (var m = 0; m < manuelEtat.modulesTries.length; m++) {
			var mod = manuelEtat.modulesTries[m];
			if (!mod || (moduleId && mod.id_module !== moduleId)) {
				continue;
			}
			var ecrans = Array.isArray(mod.ecrans) ? mod.ecrans : [];
			for (var e = 0; e < ecrans.length; e++) {
				if (ecrans[e] && ecrans[e].id_ecran === ecranId) {
					return { module: mod, ecran: ecrans[e] };
				}
			}
			if (ecrans.length > 0 && moduleId) {
				return { module: mod, ecran: ecrans[0] };
			}
		}
		if (manuelEtat.modulesTries.length > 0) {
			var premierMod = manuelEtat.modulesTries[0];
			if (premierMod && Array.isArray(premierMod.ecrans) && premierMod.ecrans.length > 0) {
				return { module: premierMod, ecran: premierMod.ecrans[0] };
			}
		}
		return null;
	}

	/**
	 * Construit une fois l'index de recherche hors-ligne sur les 8 modules du JSON v2.0.
	 * Les reperes enseignants/CCF sont balises reserveEnseignant pour rester masques en Vue Eleve.
	 *
	 * @param {Object} guide Donnees guide_metier.min.json
	 * @returns {Array<Object>}
	 */
	function construireIndexRecherche(guide) {
		var index = [];
		var modules = obtenirModulesTries(guide);

		for (var m = 0; m < modules.length; m++) {
			var mod = modules[m];
			if (!mod) {
				continue;
			}
			var ecrans = Array.isArray(mod.ecrans) ? mod.ecrans : [];
			var premierEcranId = (ecrans.length > 0 && ecrans[0]) ? ecrans[0].id_ecran : '';

			if (Array.isArray(mod.competences_referentiel) && mod.competences_referentiel.length) {
				var compTxt = mod.competences_referentiel.join(' — ');
				var cadreArr = (mod.references_officielles && Array.isArray(mod.references_officielles.cadre_reglementaire))
					? mod.references_officielles.cadre_reglementaire
					: [];
				index.push({
					type: 'Référentiel',
					reserveEnseignant: true,
					moduleId: mod.id_module,
					moduleLibelle: mod.libelle || mod.id_module,
					ecranId: premierEcranId,
					onglet: 'enseignant',
					sectionWiki: '',
					titre: 'Référentiel & cadre — ' + (mod.libelle || mod.id_module),
					extrait: compTxt,
					titreNorm: normaliser((mod.libelle || '') + ' referentiel competences'),
					texteNorm: normaliser((mod.libelle || '') + ' ' + compTxt + ' ' + cadreArr.join(' '))
				});
			}

			for (var e = 0; e < ecrans.length; e++) {
				var ec = ecrans[e];
				if (!ec) {
					continue;
				}
				var motsClesTxt = Array.isArray(ec.mots_cles) ? ec.mots_cles.join(' ') : '';
				index.push({
					type: 'Écran',
					reserveEnseignant: false,
					moduleId: mod.id_module,
					moduleLibelle: mod.libelle || mod.id_module,
					ecranId: ec.id_ecran,
					onglet: 'procedures',
					sectionWiki: '',
					titre: ec.titre_ecran || ec.id_ecran,
					extrait: ec.resume_metier || '',
					titreNorm: normaliser((ec.titre_ecran || '') + ' ' + motsClesTxt),
					texteNorm: normaliser((mod.libelle || '') + ' ' + (ec.titre_ecran || '') + ' ' + (ec.resume_metier || '') + ' ' + motsClesTxt + ' ' + (ec.url_pattern || ''))
				});

				var procs = Array.isArray(ec.procedures_pas_a_pas) ? ec.procedures_pas_a_pas : [];
				for (var p = 0; p < procs.length; p++) {
					var pr = procs[p];
					if (!pr) {
						continue;
					}
					var etapesTxt = Array.isArray(pr.etapes_resumees) ? pr.etapes_resumees.join(' ') : '';
					index.push({
						type: 'Procédure',
						reserveEnseignant: false,
						moduleId: mod.id_module,
						moduleLibelle: mod.libelle || mod.id_module,
						ecranId: ec.id_ecran,
						onglet: 'procedures',
						sectionWiki: '',
						titre: pr.titre || ec.titre_ecran,
						extrait: etapesTxt,
						titreNorm: normaliser(pr.titre || ''),
						texteNorm: normaliser((pr.titre || '') + ' ' + etapesTxt + ' ' + (ec.titre_ecran || '') + ' ' + motsClesTxt)
					});
				}

				var champs = Array.isArray(ec.champs_cles) ? ec.champs_cles : [];
				for (var c = 0; c < champs.length; c++) {
					var ch = champs[c];
					if (!ch) {
						continue;
					}
					var libChamp = ch.libelle_dolibarr_exact || ch.libelle_dolibarr || ch.id_champ;
					index.push({
						type: 'Champ clé',
						reserveEnseignant: false,
						moduleId: mod.id_module,
						moduleLibelle: mod.libelle || mod.id_module,
						ecranId: ec.id_ecran,
						onglet: 'champs',
						sectionWiki: '',
						titre: libChamp + ' (' + (ec.titre_ecran || '') + ')',
						extrait: (ch.role || '') + (ch.exemple_saisie ? ' Ex. : ' + ch.exemple_saisie : ''),
						titreNorm: normaliser(libChamp + ' ' + (ch.libelle_dolibarr || '')),
						texteNorm: normaliser(libChamp + ' ' + (ch.libelle_dolibarr || '') + ' ' + (ch.role || '') + ' ' + (ch.exemple_saisie || '') + ' ' + (ec.titre_ecran || ''))
					});
				}

				var etapes = Array.isArray(ec.etapes_driverjs) ? ec.etapes_driverjs : [];
				for (var s = 0; s < etapes.length; s++) {
					var st = etapes[s];
					if (!st) {
						continue;
					}
					var qTxt = st.sur_quoi_je_clique && st.sur_quoi_je_clique.texte ? st.sur_quoi_je_clique.texte : '';
					var pqTxt = st.pourquoi_je_clique && st.pourquoi_je_clique.texte ? st.pourquoi_je_clique.texte : '';
					var pgTxt = st.piege_a_eviter || '';
					index.push({
						type: 'Étape guidée',
						reserveEnseignant: false,
						moduleId: mod.id_module,
						moduleLibelle: mod.libelle || mod.id_module,
						ecranId: ec.id_ecran,
						onglet: 'procedures',
						sectionWiki: '',
						titre: st.titre || 'Étape',
						extrait: qTxt || pqTxt,
						titreNorm: normaliser(st.titre || ''),
						texteNorm: normaliser((st.titre || '') + ' ' + qTxt + ' ' + pqTxt + ' ' + pgTxt + ' ' + (st.resultat_attendu || '') + ' ' + (ec.titre_ecran || ''))
					});

					if (st.repere_enseignant) {
						index.push({
							type: 'Repère Enseignant',
							reserveEnseignant: true,
							moduleId: mod.id_module,
							moduleLibelle: mod.libelle || mod.id_module,
							ecranId: ec.id_ecran,
							onglet: 'enseignant',
							sectionWiki: '',
							titre: (st.titre || 'Repère CCF') + ' — Repère Enseignant',
							extrait: st.repere_enseignant,
							titreNorm: normaliser((st.titre || '') + ' ccf enseignant'),
							texteNorm: normaliser((st.titre || '') + ' ' + st.repere_enseignant + ' ' + (ec.titre_ecran || ''))
						});
					}
				}
			}

			var wikis = Array.isArray(mod.sources_wiki) ? mod.sources_wiki : [];
			for (var w = 0; w < wikis.length; w++) {
				var wk = wikis[w];
				if (!wk || !Array.isArray(wk.sections_nettoyees)) {
					continue;
				}
				for (var secIdx = 0; secIdx < wk.sections_nettoyees.length; secIdx++) {
					var sec = wk.sections_nettoyees[secIdx];
					if (!sec || !sec.contenu) {
						continue;
					}
					var cleSection = (wk.page_title || '') + '::' + (sec.titre || '');
					index.push({
						type: 'WikiDoli',
						reserveEnseignant: false,
						moduleId: mod.id_module,
						moduleLibelle: mod.libelle || mod.id_module,
						ecranId: premierEcranId,
						onglet: 'wiki',
						sectionWiki: cleSection,
						titre: (sec.titre || 'Section') + ' — ' + (wk.page_title || ''),
						extrait: sec.contenu,
						titreNorm: normaliser((sec.titre || '') + ' ' + (wk.page_title || '')),
						texteNorm: normaliser((wk.page_title || '') + ' ' + (sec.titre || '') + ' ' + (sec.contenu || '') + ' ' + (mod.libelle || ''))
					});
				}
			}

			var tips = Array.isArray(mod.infobulles_natives_dolibarr) ? mod.infobulles_natives_dolibarr : [];
			for (var t = 0; t < tips.length; t++) {
				var tip = tips[t];
				if (!tip || !tip.texte) {
					continue;
				}
				index.push({
					type: 'Aide Dolibarr',
					reserveEnseignant: false,
					moduleId: mod.id_module,
					moduleLibelle: mod.libelle || mod.id_module,
					ecranId: premierEcranId,
					onglet: 'wiki',
					sectionWiki: '__INFOBULLES__',
					titre: tip.cle_lang || 'Infobulle Dolibarr 24.0.3',
					extrait: tip.texte,
					titreNorm: normaliser(tip.cle_lang || ''),
					texteNorm: normaliser((tip.cle_lang || '') + ' ' + (tip.texte || '') + ' ' + (mod.libelle || ''))
				});
			}
		}

		return index;
	}

	/**
	 * Execute une recherche multi-mots instantanee dans l'index en memoire.
	 * Filtre automatiquement les entrees enseignant lorsque la Vue Eleve est active.
	 *
	 * @param {string} requete Chaine saisie par l'utilisateur
	 * @returns {Array<Object>}
	 */
	function rechercherDansGuide(requete) {
		if (!manuelEtat.indexRecherche) {
			return [];
		}
		var reqNorm = normaliser(requete);
		if (!reqNorm || reqNorm.length < 2) {
			return [];
		}
		var termes = reqNorm.split(' ').filter(function (mot) {
			return mot.length > 0;
		});
		if (!termes.length) {
			return [];
		}

		var vueProf = estVueEnseignant();
		var resultats = [];
		for (var i = 0; i < manuelEtat.indexRecherche.length; i++) {
			var entree = manuelEtat.indexRecherche[i];
			if (entree.reserveEnseignant && !vueProf) {
				continue;
			}
			var ok = true;
			var score = 0;
			for (var j = 0; j < termes.length; j++) {
				var mot = termes[j];
				if (entree.texteNorm.indexOf(mot) === -1) {
					ok = false;
					break;
				}
				score += (entree.titreNorm.indexOf(mot) !== -1) ? 5 : 1;
			}
			if (ok) {
				if (entree.ecranId && entree.ecranId === manuelEtat.ecranCourantId) {
					score += 3;
				}
				resultats.push({ item: entree, score: score });
			}
		}

		resultats.sort(function (a, b) {
			return b.score - a.score;
		});

		return resultats.slice(0, 25).map(function (r) {
			return r.item;
		});
	}

	/**
	 * Traduit un code contexte Dolibarr en libelle clair pour l'eleve.
	 *
	 * @param {string} ctx Code contexte
	 * @returns {string}
	 */
	function libelleContexte(ctx) {
		var map = {
			all: 'Tous états',
			list: 'Liste',
			create: 'Création',
			draft: 'Brouillon',
			validated: 'Validé',
			payment: 'Règlement'
		};
		return map[ctx] || ctx;
	}

	/**
	 * Tronque proprement un texte long pour les extraits de recherche.
	 *
	 * @param {string} texte Texte source
	 * @param {number} max   Longueur maximale
	 * @returns {string}
	 */
	function tronquerTexte(texte, max) {
		var propre = String(texte || '').replace(/\s+/g, ' ').trim();
		if (propre.length <= max) {
			return propre;
		}
		return propre.slice(0, max - 1).trim() + '…';
	}

	/**
	 * Synchronise l'interrupteur Vue Eleve / Vue Enseignant et la visibilite du 4e onglet dans le tiroir.
	 */
	function synchroniserModeEnseignantManuel() {
		var autorise = peutActiverVueEnseignant();
		var vueProf = estVueEnseignant();

		if (manuelEtat.btnModeProf) {
			manuelEtat.btnModeProf.style.display = autorise ? 'inline-flex' : 'none';
			manuelEtat.btnModeProf.classList.toggle('dc-mode-prof', vueProf);
			manuelEtat.btnModeProf.setAttribute('aria-pressed', vueProf ? 'true' : 'false');
			manuelEtat.btnModeProf.innerHTML = '<span class="dc-mode-dot" aria-hidden="true"></span><span>' +
				(vueProf ? 'Vue Enseignant' : 'Vue Élève') + '</span>';
		}

		if (manuelEtat.tabProf) {
			manuelEtat.tabProf.classList.toggle('dc-hidden', !vueProf);
		}

		if (!vueProf && manuelEtat.onglet === 'enseignant') {
			manuelEtat.onglet = 'procedures';
		}
	}

	/**
	 * Construit le squelette DOM du tiroir lateral une seule fois (chargement paresseux).
	 */
	function creerDomManuel() {
		if (manuelEtat.drawer || !document.body) {
			return;
		}

		var backdrop = document.createElement('div');
		backdrop.id = 'dc-manual-backdrop';
		backdrop.setAttribute('aria-hidden', 'true');
		backdrop.addEventListener('click', fermerManuel);

		var drawer = document.createElement('aside');
		drawer.id = 'dc-manual-drawer';
		drawer.setAttribute('role', 'dialog');
		drawer.setAttribute('aria-label', 'Manuel contextuel DoliClasse');
		drawer.setAttribute('aria-hidden', 'true');

		drawer.innerHTML =
			'<div class="dc-manual-header">' +
				'<div>' +
					'<h2 class="dc-manual-title">Manuel métier DoliClasse</h2>' +
					'<p class="dc-manual-subtitle">Guide opérationnel hors-ligne — Dolibarr 24.0.3</p>' +
				'</div>' +
				'<div class="dc-manual-header-actions">' +
					'<button type="button" class="dc-mode-switch" id="dc-manual-mode-btn" aria-pressed="false" title="Basculer entre Vue Élève et Vue Enseignant (CCF / Référentiel)"></button>' +
					'<button type="button" class="dc-manual-close" aria-label="Fermer le manuel">×</button>' +
				'</div>' +
			'</div>' +
			'<div class="dc-manual-tools">' +
				'<div class="dc-manual-search-row">' +
					'<input type="search" class="dc-manual-search-input" id="dc-manual-search" placeholder="Rechercher (ex. avoir, PROV, TVA, 512, rapprochement)...">' +
					'<button type="button" class="dc-manual-search-clear" id="dc-manual-search-clear" title="Effacer la recherche">Effacer</button>' +
				'</div>' +
				'<div class="dc-manual-nav-row">' +
					'<select class="dc-manual-select" id="dc-manual-select" aria-label="Choisir un module et un écran"></select>' +
					'<button type="button" class="dc-manual-btn-ici" id="dc-manual-btn-ici" title="Revenir à la fiche de l\'écran affiché">Cet écran</button>' +
				'</div>' +
			'</div>' +
			'<div class="dc-manual-tabs" id="dc-manual-tabs">' +
				'<button type="button" class="dc-manual-tab dc-active" data-tab="procedures">Procédures</button>' +
				'<button type="button" class="dc-manual-tab" data-tab="champs">Champs clés</button>' +
				'<button type="button" class="dc-manual-tab" data-tab="wiki">Aide Dolibarr &amp; Wiki</button>' +
				'<button type="button" class="dc-manual-tab dc-manual-tab-prof dc-hidden" id="dc-manual-tab-prof" data-tab="enseignant">Repères Enseignant</button>' +
			'</div>' +
			'<div class="dc-manual-body" id="dc-manual-body"></div>';

		document.body.appendChild(backdrop);
		document.body.appendChild(drawer);

		manuelEtat.backdrop = backdrop;
		manuelEtat.drawer = drawer;
		manuelEtat.btnModeProf = drawer.querySelector('#dc-manual-mode-btn');
		manuelEtat.inputRecherche = drawer.querySelector('#dc-manual-search');
		manuelEtat.btnClearRecherche = drawer.querySelector('#dc-manual-search-clear');
		manuelEtat.selectEcran = drawer.querySelector('#dc-manual-select');
		manuelEtat.btnIci = drawer.querySelector('#dc-manual-btn-ici');
		manuelEtat.tabsBar = drawer.querySelector('#dc-manual-tabs');
		manuelEtat.tabProf = drawer.querySelector('#dc-manual-tab-prof');
		manuelEtat.bodyEl = drawer.querySelector('#dc-manual-body');

		drawer.querySelector('.dc-manual-close').addEventListener('click', fermerManuel);

		if (manuelEtat.btnModeProf) {
			manuelEtat.btnModeProf.addEventListener('click', function () {
				definirVueEnseignant(!estVueEnseignant());
				synchroniserModeEnseignantManuel();
				afficherContenuManuel();
			});
		}

		manuelEtat.inputRecherche.addEventListener('input', function () {
			manuelEtat.requete = manuelEtat.inputRecherche.value || '';
			manuelEtat.sectionWikiCible = '';
			afficherContenuManuel();
		});

		manuelEtat.btnClearRecherche.addEventListener('click', function () {
			manuelEtat.requete = '';
			manuelEtat.inputRecherche.value = '';
			manuelEtat.sectionWikiCible = '';
			afficherContenuManuel();
			manuelEtat.inputRecherche.focus();
		});

		manuelEtat.selectEcran.addEventListener('change', function () {
			var parts = (manuelEtat.selectEcran.value || '').split('||');
			if (parts.length === 2) {
				manuelEtat.moduleId = parts[0];
				manuelEtat.ecranId = parts[1];
				manuelEtat.requete = '';
				manuelEtat.inputRecherche.value = '';
				manuelEtat.sectionWikiCible = '';
				afficherContenuManuel();
			}
		});

		manuelEtat.btnIci.addEventListener('click', function () {
			if (manuelEtat.moduleCourantId && manuelEtat.ecranCourantId) {
				manuelEtat.moduleId = manuelEtat.moduleCourantId;
				manuelEtat.ecranId = manuelEtat.ecranCourantId;
				manuelEtat.requete = '';
				manuelEtat.inputRecherche.value = '';
				manuelEtat.sectionWikiCible = '';
				manuelEtat.onglet = 'procedures';
				synchroniserSelecteurManuel();
				afficherContenuManuel();
			}
		});

		manuelEtat.tabsBar.addEventListener('click', function (ev) {
			var btn = ev.target && ev.target.closest ? ev.target.closest('.dc-manual-tab') : null;
			if (!btn) {
				return;
			}
			var cibleTab = btn.getAttribute('data-tab') || 'procedures';
			if (cibleTab === 'enseignant' && !estVueEnseignant()) {
				return;
			}
			manuelEtat.onglet = cibleTab;
			manuelEtat.requete = '';
			manuelEtat.inputRecherche.value = '';
			afficherContenuManuel();
		});

		manuelEtat.bodyEl.addEventListener('click', function (ev) {
			var btnTuto = ev.target && ev.target.closest ? ev.target.closest('.dc-manual-btn-tuto') : null;
			if (btnTuto) {
				demarrerTutoriel();
				return;
			}
			var resBtn = ev.target && ev.target.closest ? ev.target.closest('.dc-search-item') : null;
			if (resBtn) {
				manuelEtat.moduleId = resBtn.getAttribute('data-mod') || '';
				manuelEtat.ecranId = resBtn.getAttribute('data-ecran') || '';
				manuelEtat.onglet = resBtn.getAttribute('data-tab') || 'procedures';
				manuelEtat.sectionWikiCible = resBtn.getAttribute('data-wiki') || '';
				manuelEtat.requete = '';
				manuelEtat.inputRecherche.value = '';
				synchroniserSelecteurManuel();
				afficherContenuManuel();
			}
		});

		synchroniserModeEnseignantManuel();
	}

	/**
	 * Remplit la liste deroulante des 8 modules / 24 ecrans et selectionne la fiche active.
	 */
	function synchroniserSelecteurManuel() {
		if (!manuelEtat.selectEcran) {
			return;
		}
		if (!manuelEtat.selectEcran.options.length) {
			var htmlOpts = '';
			for (var m = 0; m < manuelEtat.modulesTries.length; m++) {
				var mod = manuelEtat.modulesTries[m];
				if (!mod || !Array.isArray(mod.ecrans) || !mod.ecrans.length) {
					continue;
				}
				htmlOpts += '<optgroup label="' + echapperHtml(mod.libelle || mod.id_module) + '">';
				for (var e = 0; e < mod.ecrans.length; e++) {
					var ec = mod.ecrans[e];
					var val = mod.id_module + '||' + ec.id_ecran;
					var marqueur = (ec.id_ecran === manuelEtat.ecranCourantId) ? ' ★ (écran actuel)' : '';
					htmlOpts += '<option value="' + echapperHtml(val) + '">' + echapperHtml((ec.titre_ecran || ec.id_ecran) + marqueur) + '</option>';
				}
				htmlOpts += '</optgroup>';
			}
			manuelEtat.selectEcran.innerHTML = htmlOpts;
		}
		manuelEtat.selectEcran.value = manuelEtat.moduleId + '||' + manuelEtat.ecranId;
		if (manuelEtat.btnIci) {
			manuelEtat.btnIci.style.display = (manuelEtat.ecranCourantId && manuelEtat.ecranId !== manuelEtat.ecranCourantId) ? 'inline-block' : 'none';
		}
	}

	/**
	 * Met a jour l'etat visuel des onglets du tiroir.
	 */
	function synchroniserOngletsManuel() {
		if (!manuelEtat.tabsBar) {
			return;
		}
		var boutons = manuelEtat.tabsBar.querySelectorAll('.dc-manual-tab');
		for (var i = 0; i < boutons.length; i++) {
			var estActif = boutons[i].getAttribute('data-tab') === manuelEtat.onglet;
			boutons[i].classList.toggle('dc-active', estActif);
		}
	}

	/**
	 * Genere l'en-tete contextuel de l'ecran affiche dans le tiroir.
	 *
	 * @param {Object} mod   Module selectionne
	 * @param {Object} ecran Ecran selectionne
	 * @returns {string}
	 */
	function rendreEnteteEcranManuel(mod, ecran) {
		var estEcranCourant = ecran.id_ecran === manuelEtat.ecranCourantId;
		var html = '';

		if (!manuelEtat.ecranCourantId) {
			html += '<div class="dc-manual-banner-info">' +
				'Cet écran Dolibarr ne possède pas de fiche dédiée dans le manuel v2.0. Utilisez la liste ci-dessus ou la barre de recherche pour consulter les 8 modules métiers.' +
				'</div>';
		}

		html += '<div class="dc-manual-screen-head">' +
			'<div class="dc-manual-screen-mod">' + echapperHtml(mod.libelle || mod.id_module) + '</div>' +
			'<h3 class="dc-manual-screen-title">' + echapperHtml(ecran.titre_ecran || ecran.id_ecran) + '</h3>' +
			'<p class="dc-manual-screen-resume">' + echapperHtml(ecran.resume_metier || '') + '</p>';

		if (estEcranCourant && window.driver && window.driver.js && typeof window.driver.js.driver === 'function') {
			html += '<div class="dc-manual-screen-actions">' +
				'<button type="button" class="dc-manual-btn-tuto">Lancer la visite guidée de cet écran</button>' +
				'<span class="dc-manual-badge dc-badge-ctx">État détecté : ' + echapperHtml(libelleContexte(manuelEtat.contexteCourant)) + '</span>' +
				'</div>';
		}

		if (Array.isArray(ecran.mots_cles) && ecran.mots_cles.length) {
			html += '<div class="dc-manual-tags">';
			for (var i = 0; i < ecran.mots_cles.length; i++) {
				html += '<span class="dc-manual-tag">' + echapperHtml(ecran.mots_cles[i]) + '</span>';
			}
			html += '</div>';
		}
		html += '</div>';
		return html;
	}

	/**
	 * Rend l'onglet « Procedures pas a pas » (procedures + synthese des etapes guidees).
	 */
	function rendreOngletProcedures(ecran) {
		var html = '';
		var procs = Array.isArray(ecran.procedures_pas_a_pas) ? ecran.procedures_pas_a_pas : [];
		var estEcranCourant = ecran.id_ecran === manuelEtat.ecranCourantId;

		html += '<div class="dc-manual-section-titre">Procédures pas à pas</div>';
		if (!procs.length) {
			html += '<div class="dc-manual-vide">Aucune procédure enregistrée pour cet écran.</div>';
		} else {
			for (var p = 0; p < procs.length; p++) {
				var pr = procs[p];
				var ctxs = Array.isArray(pr.contextes_concernes) ? pr.contextes_concernes : [];
				var estConcernee = estEcranCourant && (ctxs.indexOf('all') !== -1 || ctxs.indexOf(manuelEtat.contexteCourant) !== -1);
				var badge = estConcernee ? '<span class="dc-manual-badge dc-badge-actif">En cours</span>' : '';

				html += '<div class="dc-manual-card">' +
					'<div class="dc-manual-card-head">' +
						'<h4 class="dc-manual-card-title">' + echapperHtml(pr.titre || 'Procédure') + '</h4>' +
						badge +
					'</div>';
				if (Array.isArray(pr.etapes_resumees) && pr.etapes_resumees.length) {
					html += '<ol class="dc-manual-steps-list">';
					for (var k = 0; k < pr.etapes_resumees.length; k++) {
						var texteEtape = String(pr.etapes_resumees[k] || '').replace(/^\d+\.\s*/, '');
						html += '<li>' + echapperHtml(texteEtape) + '</li>';
					}
					html += '</ol>';
				}
				html += '</div>';
			}
		}

		var etapes = Array.isArray(ecran.etapes_driverjs) ? ecran.etapes_driverjs.slice() : [];
		etapes.sort(function (a, b) {
			return (Number(a && a.ordre) || 999) - (Number(b && b.ordre) || 999);
		});

		if (etapes.length) {
			html += '<div class="dc-manual-section-titre">Points clés détaillés (' + etapes.length + ')</div>';
			for (var s = 0; s < etapes.length; s++) {
				var st = etapes[s];
				var ctxLabel = libelleContexte(st.contexte_page || 'all');
				var openAttr = (estEcranCourant && (st.contexte_page === 'all' || st.contexte_page === manuelEtat.contexteCourant)) ? ' open' : '';
				html += '<details class="dc-manual-details"' + openAttr + '>' +
					'<summary>' + echapperHtml((st.titre || 'Étape') + ' [' + ctxLabel + ']') + '</summary>' +
					'<div class="dc-manual-details-body">' + formaterDescriptionPedagogique(st, null, false) + '</div>' +
					'</details>';
			}
		}
		return html;
	}

	/**
	 * Rend l'onglet « Champs cles ».
	 */
	function rendreOngletChamps(ecran) {
		var champs = Array.isArray(ecran.champs_cles) ? ecran.champs_cles : [];
		if (!champs.length) {
			return '<div class="dc-manual-vide">Aucun champ clé documenté pour cet écran.</div>';
		}
		var html = '<div class="dc-manual-section-titre">Dictionnaire des champs (' + champs.length + ')</div>';
		for (var i = 0; i < champs.length; i++) {
			var ch = champs[i];
			var libelle = ch.libelle_dolibarr_exact || ch.libelle_dolibarr || ch.id_champ;
			var badge = ch.obligatoire
				? '<span class="dc-manual-badge dc-badge-oblig">Obligatoire</span>'
				: '<span class="dc-manual-badge dc-badge-opt">Facultatif</span>';
			html += '<div class="dc-manual-card">' +
				'<div class="dc-manual-card-head">' +
					'<h4 class="dc-manual-card-title">' + echapperHtml(libelle) + '</h4>' +
					badge +
				'</div>' +
				'<div>' + echapperHtml(ch.role || '') + '</div>';
			if (ch.exemple_saisie) {
				html += '<div class="dc-manual-exemple"><strong>Exemple :</strong> ' + echapperHtml(ch.exemple_saisie) + '</div>';
			}
			html += '</div>';
		}
		return html;
	}

	/**
	 * Rend l'onglet « Aide Dolibarr & Wiki » (infobulles natives 24.0.3 + sections WikiDoli).
	 */
	function rendreOngletWiki(mod) {
		var html = '';
		var wikis = Array.isArray(mod.sources_wiki) ? mod.sources_wiki : [];
		var tips = Array.isArray(mod.infobulles_natives_dolibarr) ? mod.infobulles_natives_dolibarr : [];
		var cible = manuelEtat.sectionWikiCible || '';

		if (wikis.length) {
			html += '<div class="dc-manual-section-titre">Documentation officielle WikiDoli</div>';
			var premiereSection = true;
			for (var w = 0; w < wikis.length; w++) {
				var wk = wikis[w];
				var sections = Array.isArray(wk.sections_nettoyees) ? wk.sections_nettoyees : [];
				for (var s = 0; s < sections.length; s++) {
					var sec = sections[s];
					if (!sec || !sec.contenu || !String(sec.contenu).trim()) {
						continue;
					}
					var cleSection = (wk.page_title || '') + '::' + (sec.titre || '');
					var ouvrir = cible ? (cible === cleSection) : premiereSection;
					premiereSection = false;
					html += '<details class="dc-manual-details"' + (ouvrir ? ' open' : '') + '>' +
						'<summary>' + echapperHtml((sec.titre || 'Section') + ' — ' + (wk.page_title || '')) + '</summary>' +
						'<div class="dc-manual-details-body">' + echapperHtml(sec.contenu) + '</div>' +
						'</details>';
				}
			}
		}

		if (tips.length) {
			var ouvrirTips = (cible === '__INFOBULLES__') || !wikis.length;
			html += '<div class="dc-manual-section-titre">Infobulles natives Dolibarr 24.0.3 (' + tips.length + ')</div>' +
				'<details class="dc-manual-details"' + (ouvrirTips ? ' open' : '') + '>' +
				'<summary>Afficher les aides intégrées du module (' + tips.length + ')</summary>' +
				'<div class="dc-manual-details-body">';
			for (var t = 0; t < tips.length; t++) {
				var tip = tips[t];
				html += '<div class="dc-manual-card">' +
					'<div class="dc-manual-card-title" style="font-size:12px;color:#475569;margin-bottom:4px;">' + echapperHtml(tip.cle_lang || '') + '</div>' +
					'<div>' + echapperHtml(tip.texte || '') + '</div>' +
					'</div>';
			}
			html += '</div></details>';
		}

		if (!wikis.length && !tips.length) {
			html += '<div class="dc-manual-vide">Aucune ressource WikiDoli ou infobulle pour ce module.</div>';
		}

		html += '<div class="dc-manual-credit">' +
			'Sources hors-ligne : Documentation WikiDoli (licence CC BY-SA 4.0) et chaînes officielles Dolibarr 24.0.3 (GNU GPL v3+).' +
			'</div>';
		return html;
	}

	/**
	 * Rend le 4e onglet « Reperes Enseignant » (competences referentiel, points CCF, cadre reglementaire).
	 */
	function rendreOngletEnseignant(mod, ecran) {
		var html = '';
		var comps = Array.isArray(mod.competences_referentiel) ? mod.competences_referentiel : [];
		var refs = mod.references_officielles || {};
		var cadres = Array.isArray(refs.cadre_reglementaire) ? refs.cadre_reglementaire : [];
		var portails = Array.isArray(refs.portails_sources) ? refs.portails_sources : [];
		var etapes = Array.isArray(ecran.etapes_driverjs) ? ecran.etapes_driverjs.slice() : [];
		etapes.sort(function (a, b) {
			return (Number(a && a.ordre) || 999) - (Number(b && b.ordre) || 999);
		});

		html += '<div class="dc-manual-section-titre">Compétences du référentiel visées</div>';
		if (comps.length) {
			html += '<div class="dc-prof-card"><ul class="dc-prof-list">';
			for (var c = 0; c < comps.length; c++) {
				html += '<li>' + echapperHtml(comps[c]) + '</li>';
			}
			html += '</ul></div>';
		} else {
			html += '<div class="dc-manual-vide">Aucune compétence renseignée pour ce module.</div>';
		}

		html += '<div class="dc-manual-section-titre">Points de vigilance CCF &amp; préparation (cet écran)</div>';
		var nbReperes = 0;
		for (var s = 0; s < etapes.length; s++) {
			var st = etapes[s];
			if (!st || !st.repere_enseignant) {
				continue;
			}
			nbReperes += 1;
			html += '<div class="dc-prof-card">' +
				'<div class="dc-manual-card-head">' +
					'<h4 class="dc-prof-card-title">' + echapperHtml(st.titre || 'Étape') + '</h4>' +
					'<span class="dc-manual-badge dc-badge-ctx">' + echapperHtml(libelleContexte(st.contexte_page || 'all')) + '</span>' +
				'</div>' +
				'<div>' + echapperHtml(st.repere_enseignant) + '</div>' +
				'</div>';
		}
		if (nbReperes === 0) {
			html += '<div class="dc-manual-vide">Aucun repère enseignant spécifique sur cet écran.</div>';
		}

		if (cadres.length) {
			html += '<div class="dc-manual-section-titre">Cadre réglementaire &amp; comptable</div>' +
				'<div class="dc-manual-card"><ul class="dc-prof-list">';
			for (var r = 0; r < cadres.length; r++) {
				html += '<li>' + echapperHtml(cadres[r]) + '</li>';
			}
			html += '</ul></div>';
		}

		if (portails.length) {
			html += '<div class="dc-manual-section-titre">Portails officiels de référence (consultation avec Internet)</div>';
			for (var p = 0; p < portails.length; p++) {
				var pt = portails[p];
				html += '<div class="dc-prof-portal">' +
					'<div class="dc-prof-portal-org">' + echapperHtml(pt.organisme || 'Source officielle') + '</div>' +
					'<div>' + echapperHtml(pt.intitule || '') + '</div>' +
					(pt.url ? '<code class="dc-prof-portal-url">' + echapperHtml(pt.url) + '</code>' : '') +
					'</div>';
			}
		}

		return html;
	}

	/**
	 * Rend la vue de resultats de recherche instantanee hors-ligne.
	 */
	function rendreResultatsRecherche() {
		var res = rechercherDansGuide(manuelEtat.requete);
		if (!res.length) {
			return '<div class="dc-manual-vide">Aucun résultat pour « ' + echapperHtml(manuelEtat.requete) + ' ». Essayez un mot plus court (ex. <strong>avoir</strong>, <strong>TVA</strong>, <strong>512</strong>, <strong>stock</strong>).</div>';
		}
		var html = '<div class="dc-search-count">' + res.length + ' résultat(s) hors-ligne dans les 8 modules :</div>';
		for (var i = 0; i < res.length; i++) {
			var item = res[i];
			html += '<button type="button" class="dc-search-item" ' +
				'data-mod="' + echapperHtml(item.moduleId) + '" ' +
				'data-ecran="' + echapperHtml(item.ecranId) + '" ' +
				'data-tab="' + echapperHtml(item.onglet) + '" ' +
				'data-wiki="' + echapperHtml(item.sectionWiki) + '">' +
				'<div class="dc-search-meta">' +
					'<span>' + echapperHtml(item.moduleLibelle) + '</span>' +
					'<span class="dc-manual-badge dc-badge-opt">' + echapperHtml(item.type) + '</span>' +
				'</div>' +
				'<div class="dc-search-titre">' + echapperHtml(item.titre) + '</div>' +
				'<div class="dc-search-extrait">' + echapperHtml(tronquerTexte(item.extrait, 155)) + '</div>' +
				'</button>';
		}
		return html;
	}

	/**
	 * Met a jour le contenu principal du tiroir (recherche active ou fiche selectionnee).
	 */
	function afficherContenuManuel() {
		if (!manuelEtat.bodyEl) {
			return;
		}
		synchroniserModeEnseignantManuel();
		synchroniserOngletsManuel();
		synchroniserSelecteurManuel();

		var reqTrim = String(manuelEtat.requete || '').trim();
		if (reqTrim.length >= 2) {
			manuelEtat.bodyEl.innerHTML = rendreResultatsRecherche();
			manuelEtat.bodyEl.scrollTop = 0;
			return;
		}

		var sel = trouverSelectionManuel(manuelEtat.moduleId, manuelEtat.ecranId);
		if (!sel) {
			manuelEtat.bodyEl.innerHTML = '<div class="dc-manual-vide">Le fichier <code>guide_metier.min.json</code> n\'a pas pu être chargé.</div>';
			return;
		}

		var html = rendreEnteteEcranManuel(sel.module, sel.ecran);
		if (manuelEtat.onglet === 'champs') {
			html += rendreOngletChamps(sel.ecran);
		} else if (manuelEtat.onglet === 'wiki') {
			html += rendreOngletWiki(sel.module);
		} else if (manuelEtat.onglet === 'enseignant' && estVueEnseignant()) {
			html += rendreOngletEnseignant(sel.module, sel.ecran);
		} else {
			html += rendreOngletProcedures(sel.ecran);
		}
		manuelEtat.bodyEl.innerHTML = html;
		manuelEtat.bodyEl.scrollTop = 0;
	}

	/**
	 * Ouvre le tiroir lateral contextuel sur la fiche de l'ecran Dolibarr courant.
	 */
	function ouvrirManuel() {
		creerDomManuel();
		if (!manuelEtat.drawer) {
			return;
		}

		manuelEtat.ouvert = true;
		manuelEtat.backdrop.classList.add('dc-open');
		manuelEtat.backdrop.setAttribute('aria-hidden', 'false');
		manuelEtat.drawer.classList.add('dc-open');
		manuelEtat.drawer.setAttribute('aria-hidden', 'false');
		manuelEtat.bodyEl.innerHTML = '<div class="dc-manual-vide">Chargement du manuel hors-ligne...</div>';

		chargerGuideMetier().then(function (guide) {
			if (!guide) {
				manuelEtat.bodyEl.innerHTML = '<div class="dc-manual-vide">Impossible de charger <code>guide_metier.min.json</code>.</div>';
				return;
			}
			if (manuelEtat.guide !== guide) {
				manuelEtat.guide = guide;
				manuelEtat.modulesTries = obtenirModulesTries(guide);
				manuelEtat.indexRecherche = construireIndexRecherche(guide);
			}

			var chemin = (window.location.pathname || '').toLowerCase();
			var query = (window.location.search || '').toLowerCase();
			manuelEtat.contexteCourant = detecterContextePage(chemin, query);

			var match = trouverEcranGuide(guide, chemin);
			if (match) {
				manuelEtat.moduleCourantId = match.module.id_module;
				manuelEtat.ecranCourantId = match.ecran.id_ecran;
				if (!manuelEtat.ecranId) {
					manuelEtat.moduleId = match.module.id_module;
					manuelEtat.ecranId = match.ecran.id_ecran;
				}
			} else {
				manuelEtat.moduleCourantId = '';
				manuelEtat.ecranCourantId = '';
				if (!manuelEtat.ecranId && manuelEtat.modulesTries.length && manuelEtat.modulesTries[0].ecrans.length) {
					manuelEtat.moduleId = manuelEtat.modulesTries[0].id_module;
					manuelEtat.ecranId = manuelEtat.modulesTries[0].ecrans[0].id_ecran;
				}
			}

			afficherContenuManuel();
		});
	}

	/**
	 * Ferme le tiroir lateral sans perturber la saisie en cours sur la page Dolibarr.
	 */
	function fermerManuel() {
		if (!manuelEtat.ouvert || !manuelEtat.drawer) {
			return;
		}
		manuelEtat.ouvert = false;
		manuelEtat.drawer.classList.remove('dc-open');
		manuelEtat.drawer.setAttribute('aria-hidden', 'true');
		if (manuelEtat.backdrop) {
			manuelEtat.backdrop.classList.remove('dc-open');
			manuelEtat.backdrop.setAttribute('aria-hidden', 'true');
		}
	}

	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape' && manuelEtat.ouvert) {
			fermerManuel();
		}
	});

	/**
	 * Injecte le dock flottant discret en bas a droite (Tutoriel + Manuel + Reduire).
	 */
	function initialiserDock() {
		if (!document.body || document.getElementById('dc-tuto-dock')) {
			return;
		}
		var driverDispo = !!(window.driver && window.driver.js && typeof window.driver.js.driver === 'function');

		var dock = document.createElement('div');
		dock.id = 'dc-tuto-dock';
		if (estMasque()) {
			dock.classList.add('dc-tuto-minimized');
		}

		var btnManuel = document.createElement('button');
		btnManuel.type = 'button';
		btnManuel.className = 'dc-manual-launch';
		btnManuel.title = 'Ouvrir le manuel métier contextuel hors-ligne';
		btnManuel.innerHTML = '<span class="dc-manual-ico">M</span><span>Manuel</span>';

		var btnLaunch = document.createElement('button');
		btnLaunch.type = 'button';
		btnLaunch.className = 'dc-tuto-launch';
		btnLaunch.title = 'Lancer le tutoriel interactif de cette page';
		btnLaunch.innerHTML = '<span class="dc-tuto-q">?</span><span class="dc-tuto-label">Tutoriel</span>';

		var btnHide = document.createElement('button');
		btnHide.type = 'button';
		btnHide.className = 'dc-tuto-hide';
		btnHide.title = 'Réduire les aides (Mode autonome / CCF)';
		btnHide.setAttribute('aria-label', 'Réduire les aides');
		btnHide.textContent = '×';

		btnManuel.addEventListener('click', function () {
			if (manuelEtat.ouvert) {
				fermerManuel();
			} else {
				ouvrirManuel();
			}
		});

		btnLaunch.addEventListener('click', function () {
			if (dock.classList.contains('dc-tuto-minimized')) {
				dock.classList.remove('dc-tuto-minimized');
				definirMasque(false);
			}
			demarrerTutoriel();
		});

		btnHide.addEventListener('click', function () {
			fermerManuel();
			dock.classList.add('dc-tuto-minimized');
			definirMasque(true);
		});

		dock.appendChild(btnManuel);
		if (driverDispo) {
			dock.appendChild(btnLaunch);
		}
		dock.appendChild(btnHide);
		document.body.appendChild(dock);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initialiserDock);
	} else {
		initialiserDock();
	}
})();