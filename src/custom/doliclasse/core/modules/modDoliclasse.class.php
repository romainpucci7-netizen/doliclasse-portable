<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Module d'interface pedagogique simplifiee
 * Licence : GNU GPL v3+
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Descripteur officiel du module externe DoliClasse.
 */
class modDoliclasse extends DolibarrModules
{
	/**
	 * Constructeur du module.
	 *
	 * @param DoliDB $db Gestionnaire de base de donnees Dolibarr
	 */
	public function __construct($db)
	{
		$this->db = $db;

		// Identifiant unique dans la plage reservee aux modules personnalises (>= 500000)
		$this->numero = 500100;
		$this->rights_class = 'doliclasse';
		$this->family = 'interface';
		$this->module_position = '10';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'Bureau pedagogique simplifie en tuiles pour la classe (DoliClasse Portable)';
		$this->descriptionlong = 'Ajoute un tableau de bord epure en tuiles et un parcours visuel de la chaine commerciale sans modifier le coeur de Dolibarr.';
		$this->editor_name = 'DoliClasse Portable';
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-th-large';

		// Chargement global du style de barre de menu et du hook de filtrage par role
		$this->module_parts = array(
			'css' => array('/doliclasse/css/doliclasse_global.css'),
			'hooks' => array('all'),
		);

		$this->dirs = array();
		$this->config_page_url = array();
		$this->hidden = false;
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('doliclasse@doliclasse');
		$this->phpmin = array(8, 0);
		$this->need_dolibarr_version = array(18, 0);

		$this->const = array();
		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->rights = array();

		// Ajout du bouton "Bureau DoliClasse" en premiere position dans la barre haute
		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => '',
			'type' => 'top',
			'titre' => 'DoliClasseTopMenu',
			'prefix' => img_picto('', 'fa-th-large', 'class="pictofixedwidth valignmiddle"'),
			'mainmenu' => 'doliclasse',
			'leftmenu' => '',
			'url' => '/doliclasse/index.php',
			'langs' => 'doliclasse@doliclasse',
			'position' => 10,
			'enabled' => 'isModEnabled("doliclasse")',
			'perms' => '1',
			'target' => '',
			'user' => 2,
		);
	}

	/**
	 * Activation du module.
	 *
	 * @param string $options Options d'initialisation
	 * @return int 1 si succes, <=0 sinon
	 */
	public function init($options = '')
	{
		return $this->_init(array(), $options);
	}

	/**
	 * Desactivation du module.
	 *
	 * @param string $options Options de desactivation
	 * @return int 1 si succes, <=0 sinon
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}