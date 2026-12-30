/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Indicateur de chargement global v1.1 (navigation + AJAX USB)
 * Licence : GNU GPL v3+
 */
(function () {
	'use strict';

	var DELAI_AFFICHAGE_MS = 150;
	var DELAI_BOUTON_MASQUER_MS = 4000;
	var DELAI_SECURITE_MAX_MS = 25000;
	var DELAI_AJAX_BAR_MS = 250;
	var DELAI_AJAX_MAX_MS = 20000;

	var overlay = null;
	var texteEl = null;
	var btnMasquer = null;
	var ajaxBar = null;

	var timerAffichage = null;
	var timerBouton = null;
	var timerSecurite = null;
	var timerAjaxAffichage = null;
	var timerAjaxSecurite = null;

	var loaderDemande = false;
	var ignorerUnloadJusqua = 0;
	var ajaxEnCours = 0;

	/**
	 * Cree l'element HTML du loader central une seule fois dans le corps de la page.
	 */
	function creerOverlay() {
		if (overlay || !document.body) {
			return;
		}
		overlay = document.createElement('div');
		overlay.id = 'dc-usb-loader';
		overlay.setAttribute('role', 'status');
		overlay.setAttribute('aria-live', 'polite');
		overlay.innerHTML =
			'<div class="dc-loader-box">' +
				'<div class="dc-loader-spinner" aria-hidden="true"></div>' +
				'<div class="dc-loader-text" id="dc-loader-text">Chargement en cours...</div>' +
				'<button type="button" class="dc-loader-cancel" id="dc-loader-cancel">Masquer</button>' +
			'</div>';

		document.body.appendChild(overlay);
		texteEl = document.getElementById('dc-loader-text');
		btnMasquer = document.getElementById('dc-loader-cancel');

		if (btnMasquer) {
			btnMasquer.addEventListener('click', function () {
				cacherLoader();
			});
		}
	}

	/**
	 * Cree la fine barre de progression non bloquante pour les requetes AJAX (Select2, filtres).
	 */
	function creerAjaxBar() {
		if (ajaxBar || !document.body) {
			return;
		}
		ajaxBar = document.createElement('div');
		ajaxBar.id = 'dc-ajax-bar';
		ajaxBar.setAttribute('aria-hidden', 'true');
		document.body.appendChild(ajaxBar);
	}

	/**
	 * Annule tous les minuteurs du loader principal.
	 */
	function nettoyerTimers() {
		if (timerAffichage) {
			clearTimeout(timerAffichage);
			timerAffichage = null;
		}
		if (timerBouton) {
			clearTimeout(timerBouton);
			timerBouton = null;
		}
		if (timerSecurite) {
			clearTimeout(timerSecurite);
			timerSecurite = null;
		}
	}

	/**
	 * Annule les minuteurs de la barre AJAX et la masque.
	 */
	function cacherAjaxBar() {
		if (timerAjaxAffichage) {
			clearTimeout(timerAjaxAffichage);
			timerAjaxAffichage = null;
		}
		if (timerAjaxSecurite) {
			clearTimeout(timerAjaxSecurite);
			timerAjaxSecurite = null;
		}
		if (ajaxBar) {
			ajaxBar.classList.remove('dc-ajax-active');
		}
	}

	/**
	 * Signale le demarrage d'une requete reseau en arriere-plan (AJAX / fetch).
	 */
	function debutAjax() {
		ajaxEnCours += 1;
		if (ajaxEnCours === 1 && !loaderDemande) {
			creerAjaxBar();
			if (timerAjaxAffichage) {
				clearTimeout(timerAjaxAffichage);
			}
			timerAjaxAffichage = setTimeout(function () {
				if (ajaxEnCours > 0 && !loaderDemande && ajaxBar) {
					ajaxBar.classList.add('dc-ajax-active');
				}
			}, DELAI_AJAX_BAR_MS);

			if (timerAjaxSecurite) {
				clearTimeout(timerAjaxSecurite);
			}
			timerAjaxSecurite = setTimeout(function () {
				ajaxEnCours = 0;
				cacherAjaxBar();
			}, DELAI_AJAX_MAX_MS);
		}
	}

	/**
	 * Signale la fin d'une requete reseau en arriere-plan.
	 */
	function finAjax() {
		ajaxEnCours = Math.max(0, ajaxEnCours - 1);
		if (ajaxEnCours === 0) {
			cacherAjaxBar();
		}
	}

	/**
	 * Programme l'affichage du loader apres le delai anti-clignotement (150 ms).
	 *
	 * @param {string} message Texte affiche sous la roue
	 */
	function declencherLoader(message) {
		creerOverlay();
		if (!overlay) {
			return;
		}

		loaderDemande = true;
		cacherAjaxBar();
		nettoyerTimers();

		if (texteEl) {
			texteEl.textContent = message || 'Chargement en cours...';
		}
		if (btnMasquer) {
			btnMasquer.classList.remove('dc-visible');
		}

		timerAffichage = setTimeout(function () {
			if (overlay && loaderDemande) {
				overlay.classList.add('dc-loader-active');
			}
		}, DELAI_AFFICHAGE_MS);

		timerBouton = setTimeout(function () {
			if (btnMasquer && loaderDemande) {
				btnMasquer.classList.add('dc-visible');
			}
		}, DELAI_BOUTON_MASQUER_MS);

		timerSecurite = setTimeout(function () {
			cacherLoader();
		}, DELAI_SECURITE_MAX_MS);
	}

	/**
	 * Masque immediatement le loader principal et la barre AJAX.
	 */
	function cacherLoader() {
		loaderDemande = false;
		nettoyerTimers();
		if (overlay) {
			overlay.classList.remove('dc-loader-active');
		}
		if (btnMasquer) {
			btnMasquer.classList.remove('dc-visible');
		}
		ajaxEnCours = 0;
		cacherAjaxBar();
	}

	/**
	 * Verifie si un lien doit etre exclu du loader (telechargements, ancres, modales Dolibarr).
	 *
	 * @param {HTMLAnchorElement} lien Balise <a> cliquee
	 * @returns {boolean}
	 */
	function estLienExclu(lien) {
		var href = (lien.getAttribute('href') || '').trim();
		if (!href || href === '#' || href.indexOf('#') === 0) {
			return true;
		}

		var hrefBas = href.toLowerCase();
		if (
			hrefBas.indexOf('javascript:') === 0 ||
			hrefBas.indexOf('mailto:') === 0 ||
			hrefBas.indexOf('tel:') === 0
		) {
			return true;
		}

		if (lien.hasAttribute('download')) {
			return true;
		}

		var target = (lien.getAttribute('target') || '').toLowerCase();
		if (target && target !== '_self') {
			return true;
		}

		var classes = ' ' + (lien.className || '').toLowerCase() + ' ';
		var classesExclues = [
			' documentpreview ',
			' pictopreview ',
			' butactionrefused ',
			' dropdown-toggle ',
			' ui-datepicker-'
		];
		for (var i = 0; i < classesExclues.length; i++) {
			if (classes.indexOf(classesExclues[i]) !== -1) {
				return true;
			}
		}

		if (
			hrefBas.indexOf('document.php') !== -1 ||
			hrefBas.indexOf('viewimage.php') !== -1 ||
			hrefBas.indexOf('download_template') !== -1 ||
			hrefBas.indexOf('attachment=1') !== -1 ||
			hrefBas.indexOf('/ajax/') !== -1
		) {
			return true;
		}

		var cheminPropre = hrefBas.split('?')[0].split('#')[0];
		if (/\.(pdf|xlsx|xls|csv|zip|ods|odt|doc|docx|png|jpg|jpeg|gif|svg)$/.test(cheminPropre)) {
			return true;
		}

		var onclickAttr = (lien.getAttribute('onclick') || '').toLowerCase();
		if (onclickAttr.indexOf('window.open') !== -1 || onclickAttr.indexOf('return false') !== -1) {
			return true;
		}

		return false;
	}

	/**
	 * Verifie si un formulaire doit etre exclu du loader (ouverture nouvel onglet ou telechargement).
	 *
	 * @param {HTMLFormElement} form Formulaire soumis
	 * @returns {boolean}
	 */
	function estFormulaireExclu(form) {
		var target = (form.getAttribute('target') || '').toLowerCase();
		if (target && target !== '_self') {
			return true;
		}
		var actionUrl = (form.getAttribute('action') || '').toLowerCase();
		if (
			actionUrl.indexOf('document.php') !== -1 ||
			actionUrl.indexOf('download_template') !== -1
		) {
			return true;
		}
		return false;
	}

	// 1. Interception des clics sur liens
	window.addEventListener('click', function (e) {
		if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
			return;
		}
		if (!e.target || typeof e.target.closest !== 'function') {
			return;
		}
		var lien = e.target.closest('a[href]');
		if (!lien) {
			return;
		}
		if (estLienExclu(lien)) {
			ignorerUnloadJusqua = Date.now() + 2000;
			return;
		}
		declencherLoader('Chargement en cours...');
	}, false);

	// 2. Interception des soumissions classiques de formulaires
	window.addEventListener('submit', function (e) {
		if (e.defaultPrevented || !e.target) {
			return;
		}
		var form = e.target;
		if (estFormulaireExclu(form)) {
			ignorerUnloadJusqua = Date.now() + 2000;
			return;
		}
		var actionUrl = (form.getAttribute('action') || '').toLowerCase();
		var msg = (actionUrl.indexOf('import_excel.php') !== -1)
			? 'Importation du fichier Excel en cours...'
			: 'Enregistrement en cours...';
		declencherLoader(msg);
	}, false);

	// 3. Filet de capture pour les redirections JS et soumissions programmees (ex: filtres Dolibarr)
	window.addEventListener('beforeunload', function () {
		if (loaderDemande || Date.now() < ignorerUnloadJusqua) {
			return;
		}
		declencherLoader('Chargement en cours...');
	}, false);

	// 4. Surveillance discrete des requetes AJAX (Select2, autocompletion, filtres dynamiques)
	if (window.XMLHttpRequest && window.XMLHttpRequest.prototype) {
		var origXhrSend = window.XMLHttpRequest.prototype.send;
		window.XMLHttpRequest.prototype.send = function () {
			debutAjax();
			var fini = false;
			function onFin() {
				if (!fini) {
					fini = true;
					finAjax();
				}
			}
			this.addEventListener('loadend', onFin, false);
			try {
				return origXhrSend.apply(this, arguments);
			} catch (err) {
				onFin();
				throw err;
			}
		};
	}

	if (typeof window.fetch === 'function') {
		var origFetch = window.fetch;
		window.fetch = function () {
			debutAjax();
			var promesse;
			try {
				promesse = origFetch.apply(this, arguments);
			} catch (err) {
				finAjax();
				throw err;
			}
			if (promesse && typeof promesse.finally === 'function') {
				return promesse.finally(finAjax);
			}
			if (promesse && typeof promesse.then === 'function') {
				promesse.then(finAjax, finAjax);
			} else {
				finAjax();
			}
			return promesse;
		};
	}

	// 5. Reinitialisation automatique au retour arriere (bfcache) ou via la touche Echap
	window.addEventListener('pageshow', cacherLoader, false);
	window.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			cacherLoader();
		}
	}, false);
})();