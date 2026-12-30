<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Bibliotheque de generation et lecture Excel (.xlsx)
 * Licence : GNU GPL v3+
 */

require_once __DIR__.'/doliclasse_profil.lib.php';

/**
 * Verifie le mot de passe personnel Enseignant (licence RSA + PBKDF2) pour le mode Effacer et remplacer.
 *
 * @param string $saisie Mot de passe saisi dans le formulaire
 * @return bool
 */
function doliclasse_verifier_code_prof($saisie)
{
	return doliclasse_verifier_mdp_enseignant((string) $saisie);
}

/**
 * Charge le moteur PhpSpreadsheet embarque dans Dolibarr.
 *
 * @return array Tableau ['ok' => bool, 'message' => string]
 */
function doliclasse_charger_phpspreadsheet()
{
	if (class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
		return array('ok' => true, 'message' => 'Moteur Excel PhpSpreadsheet opérationnel.');
	}

	$chargeurs = array(
		DOL_DOCUMENT_ROOT.'/includes/phpoffice/phpspreadsheet/src/autoloader.php',
		DOL_DOCUMENT_ROOT.'/includes/Psr/autoloader.php',
		DOL_DOCUMENT_ROOT.'/includes/maennchen/ZipStream/src/autoloader.php',
		DOL_DOCUMENT_ROOT.'/includes/composer/autoload.php',
	);

	foreach ($chargeurs as $fichier) {
		if (file_exists($fichier)) {
			require_once $fichier;
		}
	}

	if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
		return array(
			'ok' => false,
			'message' => 'Bibliothèque PhpSpreadsheet introuvable dans '.DOL_DOCUMENT_ROOT.'/includes/phpoffice/.',
		);
	}

	if (!class_exists('ZipArchive')) {
		return array(
			'ok' => false,
			'message' => 'L\'extension PHP ZipArchive n\'est pas active (requise pour lire/créer des fichiers .xlsx).',
		);
	}

	return array('ok' => true, 'message' => 'Moteur Excel PhpSpreadsheet opérationnel.');
}

/**
 * Retourne le chemin du dossier Modeles_Excel a la racine de la cle USB si disponible.
 *
 * @return string Chemin absolu du dossier, ou chaine vide si non applicable
 */
function doliclasse_dossier_modeles_usb()
{
	$racine_usb = dirname(DOL_DOCUMENT_ROOT, 3);
	if (is_dir($racine_usb.'/_systeme')) {
		$dossier = $racine_usb.'/Modeles_Excel';
		if (!is_dir($dossier)) {
			@mkdir($dossier, 0777, true);
		}
		if (is_dir($dossier) && is_writable($dossier)) {
			return $dossier;
		}
	}
	return '';
}

/**
 * Applique un habillage professionnel (charte #263c5c) a un onglet du gabarit.
 *
 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet    Feuille Excel
 * @param string                                        $titre    Nom de l'onglet
 * @param array                                         $donnees  Lignes (ligne 0 = en-tetes)
 * @return void
 */
function doliclasse_formater_onglet($sheet, $titre, $donnees)
{
	$sheet->setTitle($titre);
	$sheet->fromArray($donnees, null, 'A1');

	$nb_colonnes = count($donnees[0]);
	$derniere_col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($nb_colonnes);
	$nb_lignes = count($donnees);

	// Style de la ligne d'en-tete (bleu marine Dolibarr)
	$sheet->getStyle('A1:'.$derniere_col.'1')->applyFromArray(array(
		'font' => array(
			'bold' => true,
			'color' => array('rgb' => 'FFFFFF'),
			'size' => 11,
		),
		'fill' => array(
			'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
			'startColor' => array('rgb' => '263C5C'),
		),
		'alignment' => array(
			'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
		),
	));
	$sheet->getRowDimension(1)->setRowHeight(24);

	// Bordures legeres sur toute la plage pre-remplie
	$sheet->getStyle('A1:'.$derniere_col.$nb_lignes)->applyFromArray(array(
		'borders' => array(
			'allBorders' => array(
				'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
				'color' => array('rgb' => 'D1D9E4'),
			),
		),
	));

	// Fige la premiere ligne pour garder les titres visibles au defilement
	$sheet->freezePane('A2');

	// Ajuste automatiquement la largeur de chaque colonne
	for ($col = 1; $col <= $nb_colonnes; $col++) {
		$lettre = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
		$sheet->getColumnDimension($lettre)->setAutoSize(true);
	}
}

/**
 * Construit le classeur modele Modele_Base_DoliClasse.xlsx avec ses 5 onglets facultatifs.
 *
 * @return \PhpOffice\PhpSpreadsheet\Spreadsheet
 */
function doliclasse_construire_gabarit_xlsx()
{
	$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
	$spreadsheet->getProperties()
		->setCreator('DoliClasse Portable')
		->setTitle('Modèle de base pédagogique DoliClasse')
		->setSubject('Importation PGI Dolibarr (Excel / Google Sheets)');

	// 1. Onglet Entreprise (2 colonnes Champ / Valeur pour une lecture immediate)
	$sheet_ent = $spreadsheet->getActiveSheet();
	$donnees_entreprise = array(
		array('Champ', 'Valeur'),
		array('Raison_Sociale', 'PédaGogIe Services'),
		array('Adresse', '14 rue des Artisans'),
		array('Code_Postal', '91410'),
		array('Ville', 'Dourdan'),
		array('Telephone', '01 64 59 00 42'),
		array('Email', 'contact@pedagogie-services.fr'),
		array('Forme_Juridique', 'SARL'),
		array('Capital', '25000'),
		array('SIRET', '89421563000018'),
		array('Code_NAF', '4666Z'),
		array('Numero_TVA', 'FR42894215630'),
		array('Assujetti_TVA', 'Oui'),
	);
	doliclasse_formater_onglet($sheet_ent, 'Entreprise', $donnees_entreprise);

	// 2. Onglet Clients_Fournisseurs
	$sheet_tiers = $spreadsheet->createSheet();
	$donnees_tiers = array(
		array('Code_Tiers', 'Nom', 'Type', 'Adresse', 'Code_Postal', 'Ville', 'Telephone', 'Email'),
		array('CL001', 'Lycée Technique Val-de-Loire', 'Client', '8 avenue de la République', '91410', 'Dourdan', '01 64 59 11 20', 'intendance@valdeloire.fr'),
		array('CL002', 'Cabinet Moreau & Associés', 'Client', '22 boulevard Carnot', '78120', 'Rambouillet', '01 34 83 45 10', 'accueil@cabinet-moreau.fr'),
		array('PR001', 'Atelier Bois & Design', 'Prospect', '5 zone artisanale Nord', '91150', 'Étampes', '01 69 92 30 12', 'contact@bois-design.fr'),
		array('FR001', 'Papeterie Centrale France', 'Fournisseur', '104 rue de l\'Industrie', '91000', 'Évry-Courcouronnes', '01 60 77 88 90', 'commandes@papeterie-centrale.fr'),
	);
	doliclasse_formater_onglet($sheet_tiers, 'Clients_Fournisseurs', $donnees_tiers);

	// 3. Onglet Produits_Services
	$sheet_prod = $spreadsheet->createSheet();
	$donnees_produits = array(
		array('Reference', 'Libelle', 'Type', 'Prix_HT', 'Taux_TVA', 'Description'),
		array('ART-001', 'Ramette papier A4 80g (carton de 5)', 'Produit', 24.50, 20, 'Papier blanc recyclé certifié Ecolabel'),
		array('ART-002', 'Fauteuil de bureau ergonomique', 'Produit', 189.00, 20, 'Assise réglable avec soutien lombaire'),
		array('ART-003', 'Toner laser noir haute capacité', 'Produit', 68.00, 20, 'Rendement estimé 4 000 pages'),
		array('SRV-001', 'Forfait installation et mise en service', 'Service', 95.00, 20, 'Intervention sur site d\'une demi-journée'),
	);
	doliclasse_formater_onglet($sheet_prod, 'Produits_Services', $donnees_produits);

	// 4. Onglet Devis (Palier 2 - plusieurs lignes avec le meme Ref_Document forment un meme devis)
	$sheet_devis = $spreadsheet->createSheet();
	$donnees_devis = array(
		array('Ref_Document', 'Code_Client', 'Date', 'Ref_Produit', 'Libelle_Ligne', 'Quantite', 'Prix_Unitaire_HT', 'Remise_Pourcent', 'Taux_TVA', 'Statut'),
		array('DEV-01', 'CL001', '15/11/2026', 'ART-002', 'Fauteuil de bureau ergonomique', 4, 189.00, 5, 20, 'Validé'),
		array('DEV-01', 'CL001', '15/11/2026', 'SRV-001', 'Forfait installation et mise en service', 1, 95.00, 0, 20, 'Validé'),
		array('DEV-02', 'PR001', '20/11/2026', 'ART-001', 'Ramette papier A4 80g (carton de 5)', 10, 24.50, 0, 20, 'Brouillon'),
	);
	doliclasse_formater_onglet($sheet_devis, 'Devis', $donnees_devis);

	// 5. Onglet Factures (Palier 2)
	$sheet_factures = $spreadsheet->createSheet();
	$donnees_factures = array(
		array('Ref_Document', 'Code_Client', 'Date', 'Ref_Produit', 'Libelle_Ligne', 'Quantite', 'Prix_Unitaire_HT', 'Remise_Pourcent', 'Taux_TVA', 'Statut'),
		array('FAC-01', 'CL002', '10/11/2026', 'ART-001', 'Ramette papier A4 80g (carton de 5)', 6, 24.50, 0, 20, 'Validée'),
		array('FAC-01', 'CL002', '10/11/2026', 'ART-003', 'Toner laser noir haute capacité', 2, 68.00, 0, 20, 'Validée'),
	);
	doliclasse_formater_onglet($sheet_factures, 'Factures', $donnees_factures);

	$spreadsheet->setActiveSheetIndex(0);
	return $spreadsheet;
}

/**
 * Nettoie une valeur de cellule Excel sans declencher d'avertissement PHP 8.2 sur null.
 *
 * @param mixed $valeur Valeur brute de la cellule
 * @return string
 */
function doliclasse_str($valeur)
{
	if ($valeur === null) {
		return '';
	}
	return trim((string) $valeur);
}

/**
 * Normalise une chaine (minuscules, sans accents, underscores) pour reconnaitre les en-tetes.
 *
 * @param mixed $texte Texte a normaliser
 * @return string
 */
function doliclasse_normaliser_cle($texte)
{
	$s = doliclasse_str($texte);
	$table = array(
		'À' => 'a', 'Á' => 'a', 'Â' => 'a', 'Ä' => 'a', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a',
		'È' => 'e', 'É' => 'e', 'Ê' => 'e', 'Ë' => 'e', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
		'Ì' => 'i', 'Í' => 'i', 'Î' => 'i', 'Ï' => 'i', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
		'Ò' => 'o', 'Ó' => 'o', 'Ô' => 'o', 'Ö' => 'o', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
		'Ù' => 'u', 'Ú' => 'u', 'Û' => 'u', 'Ü' => 'u', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
		'Ç' => 'c', 'ç' => 'c', 'Œ' => 'oe', 'œ' => 'oe',
	);
	$s = strtolower(strtr($s, $table));
	$s = preg_replace('/[^a-z0-9]+/', '_', $s);
	return trim((string) $s, '_');
}

/**
 * Convertit une valeur numerique Excel (virgule ou point, symbole euro ou %) en float.
 *
 * @param mixed $valeur Valeur brute
 * @param float $defaut Valeur par defaut si vide
 * @return float
 */
function doliclasse_nombre($valeur, $defaut = 0.0)
{
	$s = doliclasse_str($valeur);
	if ($s === '') {
		return (float) $defaut;
	}
	$s = str_replace(array(' ', "\xc2\xa0", '€', '%'), '', $s);
	$s = str_replace(',', '.', $s);
	return is_numeric($s) ? (float) $s : (float) $defaut;
}

/**
 * Recherche un onglet par son nom de maniere insensible a la casse et aux accents.
 *
 * @param \PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet Classeur charge
 * @param string                                $nom_attendu Nom cible
 * @return \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet|null
 */
function doliclasse_trouver_onglet($spreadsheet, $nom_attendu)
{
	$cible = doliclasse_normaliser_cle($nom_attendu);
	foreach ($spreadsheet->getSheetNames() as $nom_reel) {
		if (doliclasse_normaliser_cle($nom_reel) === $cible) {
			return $spreadsheet->getSheetByName($nom_reel);
		}
	}
	return null;
}

/**
 * Lit un onglet tableau (ligne 1 = en-tetes) et retourne un tableau associatif par ligne.
 *
 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet|null $sheet Feuille Excel
 * @return array Liste de tableaux ['ligne_excel' => int, 'valeurs' => array]
 */
function doliclasse_lire_tableau_onglet($sheet)
{
	if ($sheet === null) {
		return array();
	}

	$brut = $sheet->toArray(null, true, false, false);
	if (count($brut) < 2) {
		return array();
	}

	$entetes = array();
	foreach ($brut[0] as $idx => $titre) {
		$cle = doliclasse_normaliser_cle($titre);
		if ($cle !== '') {
			$entetes[$idx] = $cle;
		}
	}

	$resultats = array();
	$nb_lignes = count($brut);
	for ($i = 1; $i < $nb_lignes; $i++) {
		$ligne = $brut[$i];
		$assoc = array();
		$non_vide = false;

		foreach ($entetes as $idx => $cle) {
			$val = isset($ligne[$idx]) ? doliclasse_str($ligne[$idx]) : '';
			$assoc[$cle] = $val;
			if ($val !== '') {
				$non_vide = true;
			}
		}

		if ($non_vide) {
			$resultats[] = array(
				'ligne_excel' => $i + 1,
				'valeurs' => $assoc,
			);
		}
	}

	return $resultats;
}

/**
 * Retourne l'identifiant Dolibarr du pays France dans llx_c_country.
 *
 * @param DoliDB $db Base Dolibarr
 * @return int
 */
function doliclasse_id_france($db)
{
	static $id_fr = null;
	if ($id_fr !== null) {
		return $id_fr;
	}
	$id_fr = 1;
	$resql = $db->query("SELECT rowid FROM ".$db->prefix()."c_country WHERE code = 'FR' LIMIT 1");
	if ($resql && ($obj = $db->fetch_object($resql))) {
		$id_fr = (int) $obj->rowid;
	}
	return $id_fr;
}

/**
 * Verifie si une table SQL existe dans la base active.
 *
 * @param DoliDB $db  Base Dolibarr
 * @param string $nom Nom complet de la table (avec prefixe)
 * @return bool
 */
function doliclasse_table_existe($db, $nom)
{
	$resql = $db->query("SHOW TABLES LIKE '".$db->escape($nom)."'");
	return ($resql && $db->num_rows($resql) > 0);
}

/**
 * Vide recursivement le contenu d'un sous-dossier metier sans supprimer le dossier racine.
 *
 * @param string $dossier Chemin absolu du sous-dossier
 * @return void
 */
function doliclasse_vider_dossier_contenu($dossier)
{
	if (!is_dir($dossier)) {
		return;
	}
	$elements = @scandir($dossier);
	if (!is_array($elements)) {
		return;
	}
	foreach ($elements as $el) {
		if ($el === '.' || $el === '..' || $el === '.htaccess' || $el === 'install.lock') {
			continue;
		}
		$chemin = $dossier.'/'.$el;
		if (is_dir($chemin)) {
			doliclasse_vider_dossier_contenu($chemin);
			@rmdir($chemin);
		} else {
			@unlink($chemin);
		}
	}
}

/**
 * Nettoyage chirurgical des donnees metier uniquement.
 * Preserve les comptes utilisateurs, groupes, modules, dictionnaires TVA,
 * mentions PDF (llx_const), comptes bancaires et paramétrage comptable PCG
 * (plan comptable, exercices, journaux).
 *
 * @param DoliDB $db Base Dolibarr
 * @return array ['tables_videes' => int, 'erreurs' => array]
 */
function doliclasse_nettoyer_donnees_metier($db)
{
  $prefix = $db->prefix();
  $tables_metier = array(
          // Flux ventes et paiements clients
          'paiement_facture', 'paiement',
          'facturedet', 'facture_extrafields', 'facture',
          'expeditiondet', 'expedition_extrafields', 'expedition',
          'commandedet', 'commande_extrafields', 'commande',
          'propaldet', 'propal_extrafields', 'propal',
          // Flux achats fournisseurs
          'paiementfourn_facturefourn', 'paiementfourn',
          'facture_fourn_det', 'facture_fourn_extrafields', 'facture_fourn',
          'commande_fournisseurdet', 'commande_fournisseur_extrafields', 'commande_fournisseur',
          'supplier_proposaldet', 'supplier_proposal',
          // Ecritures bancaires et comptables (llx_bank_account et le parametrage PCG restent intacts)
          'accounting_bookkeeping_tmp', 'accounting_bookkeeping',
          'bank_url', 'bank',
          // Produits et stocks
          'stock_mouvement', 'product_stock', 'product_price',
          'product_fournisseur_price', 'product_extrafields', 'product',
          // Tiers et contacts
          'socpeople_extrafields', 'socpeople', 'societe_rib', 'societe_extrafields', 'societe',
          // Agenda, tickets, projets et liens documentaires
          'actioncomm_resources', 'actioncomm_extrafields', 'actioncomm',
          'ticket_extrafields', 'ticket',
          'projet_task_time', 'projet_task', 'projet_extrafields', 'projet',
          'element_element', 'ecm_files',
  );

  $tables_videes = 0;
  $erreurs = array();

  $db->query('SET FOREIGN_KEY_CHECKS = 0');
  try {
          foreach ($tables_metier as $suffixe) {
                  $nom_complet = $prefix.$suffixe;
                  if (doliclasse_table_existe($db, $nom_complet)) {
                          if ($db->query('TRUNCATE TABLE '.$nom_complet)) {
                                  $tables_videes++;
                          } else {
                                  $erreurs[] = 'Impossible de vider la table '.$nom_complet.' : '.$db->lasterror();
                          }
                  }
          }
  } finally {
          $db->query('SET FOREIGN_KEY_CHECKS = 1');
  }

  // Nettoyage des PDF/documents metier et exports comptables generes precedemment (sans toucher a install.lock ni mycompany)
  $sous_dossiers_docs = array(
          'propale', 'commande', 'facture', 'societe', 'produit',
          'fournisseur', 'expedition', 'ticket', 'projet', 'accountancy',
  );
  foreach ($sous_dossiers_docs as $sd) {
          doliclasse_vider_dossier_contenu(DOL_DATA_ROOT.'/'.$sd);
  }

	return array(
		'tables_videes' => $tables_videes,
		'erreurs' => $erreurs,
	);
}

/**
 * Importe l'onglet Entreprise dans les parametres officiels de Dolibarr.
 *
 * @param DoliDB                                        $db    Base Dolibarr
 * @param Conf                                          $conf  Configuration Dolibarr
 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet Onglet Entreprise
 * @return array ['ok' => bool, 'nb_champs' => int, 'nom' => string, 'notes' => array]
 */
function doliclasse_importer_onglet_entreprise($db, $conf, $sheet)
{
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

	$lignes = doliclasse_lire_tableau_onglet($sheet);
	$valeurs = array();
	foreach ($lignes as $item) {
		$champ = isset($item['valeurs']['champ']) ? doliclasse_normaliser_cle($item['valeurs']['champ']) : '';
		$val = isset($item['valeurs']['valeur']) ? $item['valeurs']['valeur'] : '';
		if ($champ !== '' && $val !== '') {
			$valeurs[$champ] = $val;
		}
	}

	if (empty($valeurs)) {
		return array('ok' => false, 'nb_champs' => 0, 'nom' => '', 'notes' => array());
	}

	$correspondances = array(
		'raison_sociale' => 'MAIN_INFO_SOCIETE_NOM',
		'adresse' => 'MAIN_INFO_SOCIETE_ADDRESS',
		'code_postal' => 'MAIN_INFO_SOCIETE_ZIP',
		'ville' => 'MAIN_INFO_SOCIETE_TOWN',
		'telephone' => 'MAIN_INFO_SOCIETE_TEL',
		'email' => 'MAIN_INFO_SOCIETE_MAIL',
		'capital' => 'MAIN_INFO_CAPITAL',
		'code_naf' => 'MAIN_INFO_APE',
		'numero_tva' => 'MAIN_INFO_TVAINTRA',
	);

	$nb_champs = 0;
	$notes = array();

	foreach ($correspondances as $cle_excel => $const_dolibarr) {
		if (isset($valeurs[$cle_excel])) {
			dolibarr_set_const($db, $const_dolibarr, $valeurs[$cle_excel], 'chaine', 0, '', $conf->entity);
			$nb_champs++;
		}
	}

	// SIRET + extraction automatique du SIREN (9 premiers chiffres)
	if (isset($valeurs['siret'])) {
		$siret_propre = preg_replace('/\s+/', '', $valeurs['siret']);
		dolibarr_set_const($db, 'MAIN_INFO_SIRET', $siret_propre, 'chaine', 0, '', $conf->entity);
		if (strlen($siret_propre) >= 9) {
			dolibarr_set_const($db, 'MAIN_INFO_SIREN', substr($siret_propre, 0, 9), 'chaine', 0, '', $conf->entity);
		}
		$nb_champs++;
	}

	// Assujettissement TVA
	if (isset($valeurs['assujetti_tva'])) {
		$norm_tva = doliclasse_normaliser_cle($valeurs['assujetti_tva']);
		$est_assujetti = in_array($norm_tva, array('oui', 'yes', '1', 'true', 'vrai'), true) ? '1' : '0';
		dolibarr_set_const($db, 'FACTURE_TVAOPTION', $est_assujetti, 'chaine', 0, '', $conf->entity);
		$nb_champs++;
	}

	// Forme juridique (recherche dans le dictionnaire francais Dolibarr)
	if (isset($valeurs['forme_juridique'])) {
		$id_fr = doliclasse_id_france($db);
		$fj_esc = $db->escape($valeurs['forme_juridique']);
		$sql = "SELECT code FROM ".$db->prefix()."c_forme_juridique"
			." WHERE fk_pays = ".((int) $id_fr)
			." AND active = 1"
			." AND (libelle LIKE '".$fj_esc."%' OR libelle LIKE '%".$fj_esc."%')"
			." ORDER BY LENGTH(libelle) ASC LIMIT 1";
		$resql = $db->query($sql);
		if ($resql && ($obj = $db->fetch_object($resql))) {
			dolibarr_set_const($db, 'MAIN_INFO_SOCIETE_FORME_JURIDIQUE', $obj->code, 'chaine', 0, '', $conf->entity);
			$nb_champs++;
		} else {
			$notes[] = 'Forme juridique « '.$valeurs['forme_juridique'].' » non reconnue automatiquement (modifiable dans Configuration > Société).';
		}
	}

	// Pays par defaut : France si non encore defini
	if (empty($conf->global->MAIN_INFO_SOCIETE_COUNTRY)) {
		$id_fr = doliclasse_id_france($db);
		dolibarr_set_const($db, 'MAIN_INFO_SOCIETE_COUNTRY', $id_fr.':FR:France', 'chaine', 0, '', $conf->entity);
	}

	return array(
		'ok' => ($nb_champs > 0),
		'nb_champs' => $nb_champs,
		'nom' => isset($valeurs['raison_sociale']) ? $valeurs['raison_sociale'] : '',
		'notes' => $notes,
	);
}

/**
 * Importe l'onglet Clients_Fournisseurs via la classe native Societe de Dolibarr.
 *
 * @param DoliDB                                        $db    Base Dolibarr
 * @param User                                          $user  Utilisateur courant
 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet Onglet Clients_Fournisseurs
 * @return array ['crees' => int, 'maj' => int, 'erreurs' => array]
 */
function doliclasse_importer_onglet_tiers($db, $user, $sheet)
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

	$crees = 0;
	$maj = 0;
	$erreurs = array();

	if (!isModEnabled('societe')) {
		return array(
			'crees' => 0,
			'maj' => 0,
			'erreurs' => array('Le module Tiers n\'est pas activé dans Dolibarr : onglet Clients_Fournisseurs ignoré.'),
		);
	}

	// Bascule automatiquement sur le module officiel "Leopard" (codes libres) pour accepter CL001, FR001, etc.
	$addon_actuel = getDolGlobalString('SOCIETE_CODECLIENT_ADDON', 'mod_codeclient_monkey');
	if ($addon_actuel !== 'mod_codeclient_leopard' && file_exists(DOL_DOCUMENT_ROOT.'/core/modules/societe/mod_codeclient_leopard.php')) {
		dolibarr_set_const($db, 'SOCIETE_CODECLIENT_ADDON', 'mod_codeclient_leopard', 'chaine', 0, '', $conf->entity);
		$conf->global->SOCIETE_CODECLIENT_ADDON = 'mod_codeclient_leopard';
		$addon_actuel = 'mod_codeclient_leopard';
	}

	$id_fr = doliclasse_id_france($db);
	$lignes = doliclasse_lire_tableau_onglet($sheet);

	foreach ($lignes as $item) {
		$num_ligne = $item['ligne_excel'];
		$v = $item['valeurs'];

		$nom = isset($v['nom']) ? $v['nom'] : '';
		if ($nom === '') {
			$erreurs[] = 'Clients_Fournisseurs (ligne '.$num_ligne.') : colonne Nom vide, ligne ignorée.';
			continue;
		}

		$code_tiers = isset($v['code_tiers']) ? $v['code_tiers'] : '';
		$type_norm = doliclasse_normaliser_cle(isset($v['type']) ? $v['type'] : 'client');

		$code_client_type = 1; // Client par defaut
		$est_fournisseur = 0;
		if (strpos($type_norm, 'fournisseur') !== false && (strpos($type_norm, 'client') !== false || strpos($type_norm, 'prospect') !== false)) {
			$code_client_type = (strpos($type_norm, 'prospect') !== false) ? 3 : 1;
			$est_fournisseur = 1;
		} elseif (strpos($type_norm, 'fournisseur') !== false) {
			$code_client_type = 0;
			$est_fournisseur = 1;
		} elseif (strpos($type_norm, 'prospect') !== false && strpos($type_norm, 'client') !== false) {
			$code_client_type = 3;
		} elseif (strpos($type_norm, 'prospect') !== false) {
			$code_client_type = 2;
		}

		// Recherche d'un tiers existant par Code_Tiers ou par Nom exact
		$id_existant = 0;
		$conds = array();
		if ($code_tiers !== '') {
			$esc_code = $db->escape($code_tiers);
			$conds[] = "code_client = '".$esc_code."'";
			$conds[] = "code_fournisseur = '".$esc_code."'";
		}
		$conds[] = "nom = '".$db->escape($nom)."'";
		$sql = "SELECT rowid FROM ".$db->prefix()."societe WHERE entity IN (".getEntity('societe').") AND (".implode(' OR ', $conds).") LIMIT 1";
		$resql = $db->query($sql);
		if ($resql && ($obj = $db->fetch_object($resql))) {
			$id_existant = (int) $obj->rowid;
		}

		$soc = new Societe($db);
		if ($id_existant > 0 && $soc->fetch($id_existant) > 0) {
			$soc->name = $nom;
			$soc->client = $code_client_type;
			$soc->fournisseur = $est_fournisseur;
			if ($code_tiers !== '') {
				if ($code_client_type > 0) {
					$soc->code_client = $code_tiers;
				}
				if ($est_fournisseur > 0) {
					$soc->code_fournisseur = $code_tiers;
				}
			}
			$soc->address = isset($v['adresse']) ? $v['adresse'] : '';
			$soc->zip = isset($v['code_postal']) ? $v['code_postal'] : '';
			$soc->town = isset($v['ville']) ? $v['ville'] : '';
			$soc->phone = isset($v['telephone']) ? $v['telephone'] : '';
			$soc->email = isset($v['email']) ? $v['email'] : '';
			if (empty($soc->country_id)) {
				$soc->country_id = $id_fr;
			}

			$res_up = $soc->update($soc->id, $user, 1, 1, 1);
			if ($res_up > 0) {
				$maj++;
			} else {
				$erreurs[] = 'Clients_Fournisseurs (ligne '.$num_ligne.' — '.$nom.') : échec mise à jour ('.($soc->error ?: implode(', ', $soc->errors)).').';
			}
		} else {
			$valeur_auto = ($addon_actuel === 'mod_codeclient_leopard') ? '' : -1;
			$soc->name = $nom;
			$soc->client = $code_client_type;
			$soc->fournisseur = $est_fournisseur;
			if ($code_client_type > 0) {
				$soc->code_client = ($code_tiers !== '') ? $code_tiers : $valeur_auto;
			}
			if ($est_fournisseur > 0) {
				$soc->code_fournisseur = ($code_tiers !== '') ? $code_tiers : $valeur_auto;
			}
			$soc->address = isset($v['adresse']) ? $v['adresse'] : '';
			$soc->zip = isset($v['code_postal']) ? $v['code_postal'] : '';
			$soc->town = isset($v['ville']) ? $v['ville'] : '';
			$soc->phone = isset($v['telephone']) ? $v['telephone'] : '';
			$soc->email = isset($v['email']) ? $v['email'] : '';
			$soc->country_id = $id_fr;
			$soc->status = 1;
			$soc->tva_assuj = 1;

			$res_cr = $soc->create($user);
			if ($res_cr > 0) {
				$crees++;
			} else {
				$erreurs[] = 'Clients_Fournisseurs (ligne '.$num_ligne.' — '.$nom.') : échec création ('.($soc->error ?: implode(', ', $soc->errors)).').';
			}
		}
	}

	return array('crees' => $crees, 'maj' => $maj, 'erreurs' => $erreurs);
}

/**
 * Importe l'onglet Produits_Services via la classe native Product de Dolibarr.
 *
 * @param DoliDB                                        $db    Base Dolibarr
 * @param User                                          $user  Utilisateur courant
 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet Onglet Produits_Services
 * @return array ['crees' => int, 'maj' => int, 'erreurs' => array]
 */
function doliclasse_importer_onglet_produits($db, $user, $sheet)
{
	require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

	$crees = 0;
	$maj = 0;
	$erreurs = array();

	if (!isModEnabled('product') && !isModEnabled('service')) {
		return array(
			'crees' => 0,
			'maj' => 0,
			'erreurs' => array('Les modules Produits/Services ne sont pas activés : onglet Produits_Services ignoré.'),
		);
	}

	$lignes = doliclasse_lire_tableau_onglet($sheet);

	foreach ($lignes as $item) {
		$num_ligne = $item['ligne_excel'];
		$v = $item['valeurs'];

		$ref = isset($v['reference']) ? $v['reference'] : '';
		$libelle = isset($v['libelle']) ? $v['libelle'] : '';
		if ($ref === '' || $libelle === '') {
			$erreurs[] = 'Produits_Services (ligne '.$num_ligne.') : Reference et Libelle sont obligatoires, ligne ignorée.';
			continue;
		}

		$type_norm = doliclasse_normaliser_cle(isset($v['type']) ? $v['type'] : 'produit');
		$type_code = (strpos($type_norm, 'service') !== false) ? Product::TYPE_SERVICE : Product::TYPE_PRODUCT;
		$prix_ht = doliclasse_nombre(isset($v['prix_ht']) ? $v['prix_ht'] : 0, 0.0);
		$taux_tva = doliclasse_nombre(isset($v['taux_tva']) ? $v['taux_tva'] : 20, 20.0);
		$description = isset($v['description']) ? $v['description'] : '';

		$prod = new Product($db);
		$res_fetch = $prod->fetch(0, $ref);

		if ($res_fetch > 0) {
			$prod->label = $libelle;
			$prod->description = $description;
			$prod->type = $type_code;
			$prod->status = 1;
			$prod->status_buy = 1;

			$res_up = $prod->update($prod->id, $user);
			if ($res_up > 0) {
				$prod->updatePrice($prix_ht, 'HT', $user, $taux_tva);
				$maj++;
			} else {
				$erreurs[] = 'Produits_Services (ligne '.$num_ligne.' — '.$ref.') : échec mise à jour ('.($prod->error ?: implode(', ', $prod->errors)).').';
			}
		} else {
			$prod->ref = $ref;
			$prod->label = $libelle;
			$prod->description = $description;
			$prod->type = $type_code;
			$prod->price = $prix_ht;
			$prod->price_base_type = 'HT';
			$prod->tva_tx = $taux_tva;
			$prod->status = 1;
			$prod->status_buy = 1;

			$res_cr = $prod->create($user);
			if ($res_cr > 0) {
				$prod->updatePrice($prix_ht, 'HT', $user, $taux_tva);
				$crees++;
			} else {
				$erreurs[] = 'Produits_Services (ligne '.$num_ligne.' — '.$ref.') : échec création ('.($prod->error ?: implode(', ', $prod->errors)).').';
			}
		}
	}

	return array('crees' => $crees, 'maj' => $maj, 'erreurs' => $erreurs);
}

/**
 * Convertit une date Excel (nombre serie, JJ/MM/AAAA ou AAAA-MM-JJ) en timestamp UNIX a midi.
 *
 * @param mixed $valeur Valeur brute de la cellule Date
 * @return int Timestamp UNIX
 */
function doliclasse_parser_date($valeur)
{
	$s = doliclasse_str($valeur);
	if ($s === '') {
		return dol_now();
	}

	// 1. Numero de serie Excel / Google Sheets (ex: 46341)
	$num = str_replace(',', '.', $s);
	if (is_numeric($num)) {
		$f = (float) $num;
		if ($f > 20000 && $f < 100000 && class_exists('\PhpOffice\PhpSpreadsheet\Shared\Date')) {
			$ts = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToTimestamp($f);
			return dol_mktime(12, 0, 0, (int) gmdate('m', $ts), (int) gmdate('d', $ts), (int) gmdate('Y', $ts));
		}
	}

	// 2. Format francais JJ/MM/AAAA (ou JJ-MM-AAAA, JJ.MM.AAAA)
	if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $s, $m)) {
		return dol_mktime(12, 0, 0, (int) $m[2], (int) $m[1], (int) $m[3]);
	}

	// 3. Format ISO AAAA-MM-JJ (ou AAAA/MM/JJ)
	if (preg_match('/^(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})$/', $s, $m)) {
		return dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
	}

	$ts_fallback = strtotime($s);
	return ($ts_fallback !== false) ? $ts_fallback : dol_now();
}

/**
 * Retourne un utilisateur dote des droits de creation/validation pour les imports de pieces.
 * Si l'utilisateur connecte est non-admin, delegue la validation au compte administrateur actif.
 *
 * @param DoliDB $db   Base Dolibarr
 * @param User   $user Utilisateur connecte
 * @return User
 */
function doliclasse_utilisateur_import($db, $user)
{
	if (!empty($user->admin)) {
		return $user;
	}

	$sql = "SELECT rowid FROM ".$db->prefix()."user WHERE admin = 1 AND statut = 1 ORDER BY rowid ASC LIMIT 1";
	$resql = $db->query($sql);
	if ($resql && ($obj = $db->fetch_object($resql))) {
		$u_admin = new User($db);
		if ($u_admin->fetch((int) $obj->rowid) > 0) {
			if (method_exists($u_admin, 'loadRights')) {
				$u_admin->loadRights();
			} elseif (method_exists($u_admin, 'getrights')) {
				$u_admin->getrights();
			}
			return $u_admin;
		}
	}

	return $user;
}

/**
 * Recherche l'identifiant (rowid) d'un client par son Code_Tiers ou son Nom exact.
 *
 * @param DoliDB $db          Base Dolibarr
 * @param string $code_client Code_Client ou Nom saisi dans Excel
 * @return int Identifiant du tiers, ou 0 si introuvable
 */
function doliclasse_trouver_client_id($db, $code_client)
{
	$cle = doliclasse_str($code_client);
	if ($cle === '') {
		return 0;
	}

	$esc = $db->escape($cle);
	$sql = "SELECT rowid FROM ".$db->prefix()."societe"
		." WHERE entity IN (".getEntity('societe').")"
		." AND (code_client = '".$esc."' OR nom = '".$esc."')"
		." LIMIT 1";
	$resql = $db->query($sql);
	if ($resql && ($obj = $db->fetch_object($resql))) {
		return (int) $obj->rowid;
	}

	return 0;
}

/**
 * Regroupe les lignes Excel d'un onglet commercial par Ref_Document.
 *
 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet Feuille Devis ou Factures
 * @param string                                        $label Nom de l'onglet pour les messages d'erreur
 * @return array ['groupes' => array, 'erreurs' => array]
 */
function doliclasse_grouper_lignes_document($sheet, $label)
{
	$lignes = doliclasse_lire_tableau_onglet($sheet);
	$groupes = array();
	$erreurs = array();

	foreach ($lignes as $item) {
		$num_ligne = $item['ligne_excel'];
		$v = $item['valeurs'];

		$ref_doc = isset($v['ref_document']) ? $v['ref_document'] : '';
		$code_client = isset($v['code_client']) ? $v['code_client'] : '';

		if ($ref_doc === '') {
			$erreurs[] = $label.' (ligne '.$num_ligne.') : colonne Ref_Document vide, ligne ignorée.';
			continue;
		}

		if (!isset($groupes[$ref_doc])) {
			$groupes[$ref_doc] = array(
				'ref_doc' => $ref_doc,
				'code_client' => $code_client,
				'date' => isset($v['date']) ? $v['date'] : '',
				'statut' => isset($v['statut']) ? $v['statut'] : '',
				'premiere_ligne' => $num_ligne,
				'lignes' => array(),
			);
		} else {
			// Complete les informations d'en-tete si seules certaines lignes les portent
			if ($groupes[$ref_doc]['code_client'] === '' && $code_client !== '') {
				$groupes[$ref_doc]['code_client'] = $code_client;
			}
			if ($groupes[$ref_doc]['date'] === '' && !empty($v['date'])) {
				$groupes[$ref_doc]['date'] = $v['date'];
			}
			if ($groupes[$ref_doc]['statut'] === '' && !empty($v['statut'])) {
				$groupes[$ref_doc]['statut'] = $v['statut'];
			}
		}

		$groupes[$ref_doc]['lignes'][] = array(
			'ligne_excel' => $num_ligne,
			'valeurs' => $v,
		);
	}

	return array('groupes' => $groupes, 'erreurs' => $erreurs);
}

/**
 * Prepare les parametres propres d'une ligne commerciale (produit lie ou ligne libre).
 *
 * @param DoliDB $db Base Dolibarr
 * @param array  $v  Valeurs normalisees de la ligne Excel
 * @return array ['fk_product' => int, 'desc' => string, 'qty' => float, 'pu_ht' => float, 'tva' => float, 'remise' => float]
 */
function doliclasse_preparer_ligne_commerciale($db, $v)
{
	require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

	$ref_prod = isset($v['ref_produit']) ? $v['ref_produit'] : '';
	$libelle = isset($v['libelle_ligne']) ? $v['libelle_ligne'] : '';
	$pu_brut = isset($v['prix_unitaire_ht']) ? $v['prix_unitaire_ht'] : '';
	$tva_brut = isset($v['taux_tva']) ? $v['taux_tva'] : '';

	$fk_product = 0;
	$prix_defaut = 0.0;
	$tva_defaut = 20.0;

	if ($ref_prod !== '') {
		$prod = new Product($db);
		if ($prod->fetch(0, $ref_prod) > 0) {
			$fk_product = (int) $prod->id;
			$prix_defaut = (float) $prod->price;
			$tva_defaut = (float) $prod->tva_tx;
			if ($libelle === '') {
				$libelle = $prod->label;
			}
		}
	}

	$qty = doliclasse_nombre(isset($v['quantite']) ? $v['quantite'] : 1, 1.0);
	if ($qty <= 0) {
		$qty = 1.0;
	}

	$pu_ht = ($pu_brut !== '') ? doliclasse_nombre($pu_brut, $prix_defaut) : $prix_defaut;
	$tva = ($tva_brut !== '') ? doliclasse_nombre($tva_brut, $tva_defaut) : $tva_defaut;
	$remise = doliclasse_nombre(isset($v['remise_pourcent']) ? $v['remise_pourcent'] : 0, 0.0);
	if ($remise < 0) {
		$remise = 0.0;
	} elseif ($remise > 100) {
		$remise = 100.0;
	}

	return array(
		'fk_product' => $fk_product,
		'desc' => $libelle,
		'qty' => $qty,
		'pu_ht' => $pu_ht,
		'tva' => $tva,
		'remise' => $remise,
	);
}

/**
 * Importe l'onglet Devis via la classe native Propal de Dolibarr.
 *
 * @param DoliDB                                        $db    Base Dolibarr
 * @param User                                          $user  Utilisateur connecte
 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet Onglet Devis
 * @return array ['crees' => int, 'ignores' => int, 'erreurs' => array]
 */
function doliclasse_importer_onglet_devis($db, $user, $sheet)
{
	require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';

	$crees = 0;
	$ignores = 0;
	$erreurs = array();

	if (!isModEnabled('propal')) {
		return array(
			'crees' => 0,
			'ignores' => 0,
			'erreurs' => array('Le module Propositions commerciales (Devis) n\'est pas activé : onglet Devis ignoré.'),
		);
	}

	$pack = doliclasse_grouper_lignes_document($sheet, 'Devis');
	$erreurs = array_merge($erreurs, $pack['erreurs']);
	$user_exec = doliclasse_utilisateur_import($db, $user);

	foreach ($pack['groupes'] as $ref_doc => $doc) {
		// Anti-doublon sur ref_client en mode Completer (respect de la piste d'audit)
		$sql_chk = "SELECT rowid FROM ".$db->prefix()."propal"
			." WHERE entity IN (".getEntity('propal').")"
			." AND ref_client = '".$db->escape($ref_doc)."' LIMIT 1";
		$res_chk = $db->query($sql_chk);
		if ($res_chk && $db->num_rows($res_chk) > 0) {
			$ignores++;
			continue;
		}

		$socid = doliclasse_trouver_client_id($db, $doc['code_client']);
		if ($socid <= 0) {
			$erreurs[] = 'Devis '.$ref_doc.' (ligne '.$doc['premiere_ligne'].') : client « '.$doc['code_client'].' » introuvable dans Dolibarr.';
			continue;
		}

		$ts_date = doliclasse_parser_date($doc['date']);

		$propal = new Propal($db);
		$propal->socid = $socid;
		$propal->date = $ts_date;
		$propal->duree_validite = 15;
		$propal->fin_validite = $ts_date + (15 * 86400);
		$propal->ref_client = $ref_doc;

		$id_propal = $propal->create($user_exec);
		if ($id_propal <= 0) {
			$erreurs[] = 'Devis '.$ref_doc.' : échec création ('.($propal->error ?: implode(', ', $propal->errors)).').';
			continue;
		}

		$nb_lignes_ok = 0;
		foreach ($doc['lignes'] as $ligne_item) {
			$p = doliclasse_preparer_ligne_commerciale($db, $ligne_item['valeurs']);
			if ($p['fk_product'] === 0 && $p['desc'] === '') {
				$erreurs[] = 'Devis '.$ref_doc.' (ligne '.$ligne_item['ligne_excel'].') : ni Ref_Produit ni Libelle_Ligne renseigné, ligne ignorée.';
				continue;
			}

			$res_line = $propal->addline(
				$p['desc'],
				$p['pu_ht'],
				$p['qty'],
				$p['tva'],
				0.0,
				0.0,
				$p['fk_product'],
				$p['remise']
			);

			if ($res_line > 0) {
				$nb_lignes_ok++;
			} else {
				$erreurs[] = 'Devis '.$ref_doc.' (ligne '.$ligne_item['ligne_excel'].') : échec ajout ligne ('.($propal->error ?: implode(', ', $propal->errors)).').';
			}
		}

		// Validation officielle si demandee dans la colonne Statut
		$statut_norm = doliclasse_normaliser_cle($doc['statut']);
		$doit_valider = (
			strpos($statut_norm, 'valide') !== false
			|| strpos($statut_norm, 'ouvert') !== false
			|| strpos($statut_norm, 'signe') !== false
			|| strpos($statut_norm, 'accepte') !== false
		);

		if ($nb_lignes_ok > 0 && $doit_valider) {
			$propal->fetch($id_propal);
			$res_val = $propal->valid($user_exec);
			if ($res_val < 0) {
				$erreurs[] = 'Devis '.$ref_doc.' créé en brouillon mais non validé ('.($propal->error ?: implode(', ', $propal->errors)).').';
			} elseif (
				(strpos($statut_norm, 'signe') !== false || strpos($statut_norm, 'accepte') !== false)
				&& method_exists($propal, 'closeProposal')
			) {
				$propal->closeProposal($user_exec, Propal::STATUS_SIGNED, '', 0);
			}
		}

		$crees++;
	}

	return array('crees' => $crees, 'ignores' => $ignores, 'erreurs' => $erreurs);
}

/**
 * Importe l'onglet Factures via la classe native Facture de Dolibarr.
 *
 * @param DoliDB                                        $db    Base Dolibarr
 * @param User                                          $user  Utilisateur connecte
 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet Onglet Factures
 * @return array ['crees' => int, 'ignores' => int, 'erreurs' => array]
 */
function doliclasse_importer_onglet_factures($db, $user, $sheet)
{
	require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';

	$crees = 0;
	$ignores = 0;
	$erreurs = array();

	if (!isModEnabled('invoice') && !isModEnabled('facture')) {
		return array(
			'crees' => 0,
			'ignores' => 0,
			'erreurs' => array('Le module Factures n\'est pas activé : onglet Factures ignoré.'),
		);
	}

	$pack = doliclasse_grouper_lignes_document($sheet, 'Factures');
	$erreurs = array_merge($erreurs, $pack['erreurs']);
	$user_exec = doliclasse_utilisateur_import($db, $user);

	foreach ($pack['groupes'] as $ref_doc => $doc) {
		// Anti-doublon sur ref_client en mode Completer (respect de la piste d'audit)
		$sql_chk = "SELECT rowid FROM ".$db->prefix()."facture"
			." WHERE entity IN (".getEntity('facture').")"
			." AND ref_client = '".$db->escape($ref_doc)."' LIMIT 1";
		$res_chk = $db->query($sql_chk);
		if ($res_chk && $db->num_rows($res_chk) > 0) {
			$ignores++;
			continue;
		}

		$socid = doliclasse_trouver_client_id($db, $doc['code_client']);
		if ($socid <= 0) {
			$erreurs[] = 'Facture '.$ref_doc.' (ligne '.$doc['premiere_ligne'].') : client « '.$doc['code_client'].' » introuvable dans Dolibarr.';
			continue;
		}

		$ts_date = doliclasse_parser_date($doc['date']);

		$facture = new Facture($db);
		$facture->socid = $socid;
		$facture->date = $ts_date;
		$facture->type = Facture::TYPE_STANDARD;
		$facture->ref_client = $ref_doc;

		$id_facture = $facture->create($user_exec);
		if ($id_facture <= 0) {
			$erreurs[] = 'Facture '.$ref_doc.' : échec création ('.($facture->error ?: implode(', ', $facture->errors)).').';
			continue;
		}

		$nb_lignes_ok = 0;
		foreach ($doc['lignes'] as $ligne_item) {
			$p = doliclasse_preparer_ligne_commerciale($db, $ligne_item['valeurs']);
			if ($p['fk_product'] === 0 && $p['desc'] === '') {
				$erreurs[] = 'Facture '.$ref_doc.' (ligne '.$ligne_item['ligne_excel'].') : ni Ref_Produit ni Libelle_Ligne renseigné, ligne ignorée.';
				continue;
			}

			$res_line = $facture->addline(
				$p['desc'],
				$p['pu_ht'],
				$p['qty'],
				$p['tva'],
				0.0,
				0.0,
				$p['fk_product'],
				$p['remise']
			);

			if ($res_line > 0) {
				$nb_lignes_ok++;
			} else {
				$erreurs[] = 'Facture '.$ref_doc.' (ligne '.$ligne_item['ligne_excel'].') : échec ajout ligne ('.($facture->error ?: implode(', ', $facture->errors)).').';
			}
		}

		// Validation officielle (attribution du numero legal FA...) si demandee dans Statut
		$statut_norm = doliclasse_normaliser_cle($doc['statut']);
		$doit_valider = (
			strpos($statut_norm, 'valide') !== false
			|| strpos($statut_norm, 'impaye') !== false
			|| strpos($statut_norm, 'emis') !== false
		);

		if ($nb_lignes_ok > 0 && $doit_valider) {
			$facture->fetch($id_facture);
			$res_val = $facture->validate($user_exec);
			if ($res_val < 0) {
				$erreurs[] = 'Facture '.$ref_doc.' créée en brouillon mais non validée ('.($facture->error ?: implode(', ', $facture->errors)).').';
			}
		}

		$crees++;
	}

	return array('crees' => $crees, 'ignores' => $ignores, 'erreurs' => $erreurs);
}

/**
 * Orchestre l'importation complete d'un classeur .xlsx (Paliers 1 et 2 : Entreprise, Tiers, Produits, Devis, Factures).
 *
 * @param DoliDB $db             Base Dolibarr
 * @param Conf   $conf           Configuration Dolibarr
 * @param User   $user           Utilisateur connecte
 * @param string $chemin_xlsx    Chemin temporaire du fichier .xlsx uploade
 * @param string $mode           'completer' ou 'remplacer'
 * @return array Rapport structure de l'importation
 */
function doliclasse_executer_import_xlsx($db, $conf, $user, $chemin_xlsx, $mode = 'completer')
{
	global $mysoc;

	$rapport = array(
		'ok' => false,
		'mode' => $mode,
		'nettoyage_tables' => 0,
		'entreprise_maj' => false,
		'entreprise_nom' => '',
		'tiers_crees' => 0,
		'tiers_maj' => 0,
		'produits_crees' => 0,
		'produits_maj' => 0,
		'devis_crees' => 0,
		'devis_ignores' => 0,
		'factures_crees' => 0,
		'factures_ignores' => 0,
		'notes' => array(),
		'erreurs' => array(),
	);

	try {
		$reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
		$reader->setReadDataOnly(true);
		$spreadsheet = $reader->load($chemin_xlsx);
	} catch (\Throwable $e) {
		$rapport['erreurs'][] = 'Impossible de lire ce fichier Excel (.xlsx) : '.$e->getMessage();
		return $rapport;
	}

	$sheet_ent = doliclasse_trouver_onglet($spreadsheet, 'Entreprise');
	$sheet_tiers = doliclasse_trouver_onglet($spreadsheet, 'Clients_Fournisseurs');
	$sheet_prod = doliclasse_trouver_onglet($spreadsheet, 'Produits_Services');
	$sheet_devis = doliclasse_trouver_onglet($spreadsheet, 'Devis');
	$sheet_factures = doliclasse_trouver_onglet($spreadsheet, 'Factures');

	if (
		$sheet_ent === null
		&& $sheet_tiers === null
		&& $sheet_prod === null
		&& $sheet_devis === null
		&& $sheet_factures === null
	) {
		$rapport['erreurs'][] = 'Aucun onglet reconnu (Entreprise, Clients_Fournisseurs, Produits_Services, Devis ou Factures) dans ce classeur. Utilisez le fichier modèle.';
		return $rapport;
	}

	// 1. Nettoyage chirurgical si mode Effacer et remplacer
	if ($mode === 'remplacer') {
		$res_clean = doliclasse_nettoyer_donnees_metier($db);
		$rapport['nettoyage_tables'] = $res_clean['tables_videes'];
		if (!empty($res_clean['erreurs'])) {
			$rapport['erreurs'] = array_merge($rapport['erreurs'], $res_clean['erreurs']);
		}
	}

	// 2. Import de l'onglet Entreprise + rafraichissement immediat de la TVA en memoire
	if ($sheet_ent !== null) {
		$res_ent = doliclasse_importer_onglet_entreprise($db, $conf, $sheet_ent);
		$rapport['entreprise_maj'] = $res_ent['ok'];
		$rapport['entreprise_nom'] = $res_ent['nom'];
		if (!empty($res_ent['notes'])) {
			$rapport['notes'] = array_merge($rapport['notes'], $res_ent['notes']);
		}
		if ($rapport['entreprise_maj']) {
			$conf->setValues($db);
			if (isset($mysoc) && is_object($mysoc)) {
				$mysoc->setMysoc($conf);
			}
		}
	}

	// 3. Import de l'onglet Clients_Fournisseurs
	if ($sheet_tiers !== null) {
		$res_tiers = doliclasse_importer_onglet_tiers($db, $user, $sheet_tiers);
		$rapport['tiers_crees'] = $res_tiers['crees'];
		$rapport['tiers_maj'] = $res_tiers['maj'];
		if (!empty($res_tiers['erreurs'])) {
			$rapport['erreurs'] = array_merge($rapport['erreurs'], $res_tiers['erreurs']);
		}
	}

	// 4. Import de l'onglet Produits_Services
	if ($sheet_prod !== null) {
		$res_prod = doliclasse_importer_onglet_produits($db, $user, $sheet_prod);
		$rapport['produits_crees'] = $res_prod['crees'];
		$rapport['produits_maj'] = $res_prod['maj'];
		if (!empty($res_prod['erreurs'])) {
			$rapport['erreurs'] = array_merge($rapport['erreurs'], $res_prod['erreurs']);
		}
	}

	// 5. Import de l'onglet Devis (Palier 2)
	if ($sheet_devis !== null) {
		$res_devis = doliclasse_importer_onglet_devis($db, $user, $sheet_devis);
		$rapport['devis_crees'] = $res_devis['crees'];
		$rapport['devis_ignores'] = $res_devis['ignores'];
		if (!empty($res_devis['erreurs'])) {
			$rapport['erreurs'] = array_merge($rapport['erreurs'], $res_devis['erreurs']);
		}
	}

	// 6. Import de l'onglet Factures (Palier 2)
	if ($sheet_factures !== null) {
		$res_fac = doliclasse_importer_onglet_factures($db, $user, $sheet_factures);
		$rapport['factures_crees'] = $res_fac['crees'];
		$rapport['factures_ignores'] = $res_fac['ignores'];
		if (!empty($res_fac['erreurs'])) {
			$rapport['erreurs'] = array_merge($rapport['erreurs'], $res_fac['erreurs']);
		}
	}

	$rapport['ok'] = true;
	return $rapport;
}