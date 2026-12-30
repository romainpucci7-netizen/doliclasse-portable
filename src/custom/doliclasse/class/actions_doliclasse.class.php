<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Hook global de filtrage de la barre de menu
 * Licence : GNU GPL v3+
 */

/**
 * Classe de hooks du module DoliClasse.
 */
class ActionsDoliclasse
{
	/**
	 * @var DoliDB Gestionnaire de base de donnees
	 */
	public $db;

	/**
	 * @var string Code HTML/CSS injecte dans l'en-tete
	 */
	public $resprints = '';

	/**
	 * Constructeur.
	 *
	 * @param DoliDB $db Base de donnees Dolibarr
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Masque les menus superflus pour tout utilisateur non-SuperAdmin (Profs et Eleves).
	 *
	 * @param array        $parameters  Parametres du hook
	 * @param object       $object      Objet courant
	 * @param string       $action      Action courante
	 * @param HookManager  $hookmanager Gestionnaire de hooks
	 * @return int                      0 pour laisser Dolibarr poursuivre normalement
	 */
	public function addHtmlHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		static $deja_injecte = false;
		if ($deja_injecte) {
			return 0;
		}
		$deja_injecte = true;

		// Ajuste la barre pour tous les utilisateurs, masque les menus superflus aux non-SuperAdmin et charge le loader USB
		if (!empty($user->id)) {
			$css = '#id-top, #id-top .tmenudiv { height: auto !important; min-height: 58px !important; }'
				. '#id-top li#mainmenutd_home, #id-top li#mainmenutd_doliclasse { max-width: none !important; width: auto !important; padding: 4px 14px !important; }'
				. '#id-top li#mainmenutd_home > div, #id-top li#mainmenutd_doliclasse > div,'
				. '#id-top li#mainmenutd_home .tmenucenter, #id-top li#mainmenutd_doliclasse .tmenucenter,'
				. '#id-top li#mainmenutd_home a.tmenulabel, #id-top li#mainmenutd_doliclasse a.tmenulabel,'
				. '#id-top li#mainmenutd_home .mainmenuaspan, #id-top li#mainmenutd_doliclasse .mainmenuaspan {'
				. ' max-width: none !important; width: auto !important; overflow: visible !important; text-overflow: clip !important; white-space: nowrap !important; text-align: center !important;'
				. '}'
				. '#id-top li#mainmenutd_home a.tmenuimage, #id-top li#mainmenutd_doliclasse a.tmenuimage { margin: 0 auto !important; }'
				. '#dc-usb-loader { position: fixed; inset: 0; z-index: 99999; display: flex; align-items: center; justify-content: center; background: rgba(245, 247, 250, 0.68); backdrop-filter: blur(1.5px); opacity: 0; visibility: hidden; pointer-events: none; transition: opacity 0.15s ease, visibility 0.15s ease; font-family: "Segoe UI", Arial, sans-serif; }'
				. '#dc-usb-loader.dc-loader-active { opacity: 1; visibility: visible; pointer-events: all; }'
				. '.dc-loader-box { background: #ffffff; border: 1px solid #dce2ea; border-top: 4px solid #263c5c; border-radius: 10px; padding: 20px 28px; box-shadow: 0 10px 28px rgba(38, 60, 92, 0.16); display: flex; flex-direction: column; align-items: center; gap: 12px; min-width: 220px; }'
				. '.dc-loader-spinner { width: 34px; height: 34px; border: 3.5px solid #dce2ea; border-top-color: #263c5c; border-radius: 50%; animation: dc-spin 0.75s linear infinite; }'
				. '.dc-loader-text { font-size: 13.5px; font-weight: 600; color: #263c5c; }'
				. '.dc-loader-cancel { display: none; margin-top: 2px; padding: 4px 12px; font-size: 12px; font-weight: 600; color: #5b6b7f; background: #edf1f7; border: 1px solid #cfd8e3; border-radius: 5px; cursor: pointer; }'
				. '.dc-loader-cancel.dc-visible { display: inline-block; }'
				. '.dc-loader-cancel:hover { background: #dce3ee; color: #263c5c; }'
				. '@keyframes dc-spin { to { transform: rotate(360deg); } }'
				. '#dc-ajax-bar { position: fixed; top: 0; left: 0; right: 0; height: 3px; z-index: 99998; pointer-events: none; opacity: 0; transition: opacity 0.15s ease; background: rgba(50, 130, 200, 0.18); overflow: hidden; }'
				. '#dc-ajax-bar.dc-ajax-active { opacity: 1; }'
				. '#dc-ajax-bar::after { content: ""; position: absolute; top: 0; left: -40%; width: 40%; height: 100%; background: linear-gradient(90deg, #263c5c, #3282c8, #4da3e8); animation: dc-ajax-slide 1s ease-in-out infinite; }'
				. '@keyframes dc-ajax-slide { 0% { left: -40%; } 100% { left: 100%; } }';

			if (empty($user->admin)) {
				$css .= '#id-top li[id^="mainmenutd_"]:not(#mainmenutd_home):not(#mainmenutd_doliclasse):not(#mainmenutd_menu) { display: none !important; }';
			}

			$url_loader_js = dol_buildpath('/doliclasse/js/doliclasse_loader.js', 1).'?v=1.1';
			$dossier_module = dirname(__DIR__);
			$html_assets = '<style id="doliclasse-role-menu">' . $css . '</style>' . "\n";

			if (file_exists($dossier_module.'/img/favicon.ico')) {
				$url_fav = dol_buildpath('/doliclasse/img/favicon.ico', 1).'?v=1.0';
				$html_assets .= '<link rel="icon" type="image/x-icon" href="' . $url_fav . '">' . "\n";
			}

			$html_assets .= '<script defer src="' . $url_loader_js . '"></script>' . "\n";

			// Charge les tutoriels interactifs hors-ligne (Driver.js) uniquement si les fichiers sont presents
			if (
				file_exists($dossier_module.'/js/driver.js.iife.js')
				&& file_exists($dossier_module.'/js/driver.css')
				&& file_exists($dossier_module.'/js/doliclasse_tuto.js')
			) {
				$url_driver_css = dol_buildpath('/doliclasse/js/driver.css', 1).'?v=1.3.1';
				$url_tuto_css = dol_buildpath('/doliclasse/css/doliclasse_tuto.css', 1).'?v=2.3';
				$url_driver_js = dol_buildpath('/doliclasse/js/driver.js.iife.js', 1).'?v=1.3.1';
				$url_tuto_js = dol_buildpath('/doliclasse/js/doliclasse_tuto.js', 1).'?v=2.3';
				require_once $dossier_module.'/lib/doliclasse_profil.lib.php';
				$profil_tuto = doliclasse_get_profil($user);
				$url_aide = dol_buildpath('/doliclasse/aide.php', 1);

				$html_assets .= '<link rel="stylesheet" href="' . $url_driver_css . '">' . "\n"
					. '<link rel="stylesheet" href="' . $url_tuto_css . '">' . "\n"
					. '<script defer src="' . $url_driver_js . '"></script>' . "\n"
					. '<script defer id="dc-tuto-script" data-aide-url="' . dol_escape_htmltag($url_aide) . '" data-profil="' . dol_escape_htmltag($profil_tuto) . '" src="' . $url_tuto_js . '"></script>' . "\n";
			}

			$this->resprints = $html_assets;
		}

		return 0;
	}
}