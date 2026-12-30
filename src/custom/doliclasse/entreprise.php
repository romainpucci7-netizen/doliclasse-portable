<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Fiche Identite de l'entreprise (acces Enseignant et Admin)
 * Licence : GNU GPL v3+
 */

// 1. Chargement securise du moteur Dolibarr
$res = 0;
if (!$res && file_exists('../main.inc.php')) {
	$res = @include '../main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res) {
	die('Impossible de charger le moteur Dolibarr (main.inc.php).');
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once __DIR__.'/lib/doliclasse_profil.lib.php';
require_once __DIR__.'/lib/doliclasse_excel.lib.php';

$langs->loadLangs(array('doliclasse@doliclasse', 'main'));

$url_bureau = dol_buildpath('/doliclasse/index.php', 1);
$url_page = dol_buildpath('/doliclasse/entreprise.php', 1);

// Protection d'acces : reserve aux profils Enseignant et Admin
if (!doliclasse_est_enseignant_ou_admin($user)) {
	header('Location: '.$url_bureau);
	$db->close();
	exit;
}

$action = GETPOST('action', 'aZ09');
$message_succes = '';
$message_erreur = '';

// 2. Traitement de l'enregistrement des coordonnees de l'entreprise
if ($action === 'save_company' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$raison_sociale = trim(GETPOST('raison_sociale', 'restricthtml'));
	if ($raison_sociale === '') {
		$message_erreur = 'La raison sociale de l\'entreprise est obligatoire.';
	} else {
		$champs = array(
			'MAIN_INFO_SOCIETE_NOM' => $raison_sociale,
			'MAIN_INFO_SOCIETE_ADDRESS' => trim(GETPOST('adresse', 'restricthtml')),
			'MAIN_INFO_SOCIETE_ZIP' => trim(GETPOST('code_postal', 'alphanohtml')),
			'MAIN_INFO_SOCIETE_TOWN' => trim(GETPOST('ville', 'restricthtml')),
			'MAIN_INFO_SOCIETE_TEL' => trim(GETPOST('telephone', 'alphanohtml')),
			'MAIN_INFO_SOCIETE_MAIL' => trim(GETPOST('email', 'alphanohtml')),
			'MAIN_INFO_CAPITAL' => trim(GETPOST('capital', 'alphanohtml')),
			'MAIN_INFO_APE' => trim(GETPOST('code_naf', 'alphanohtml')),
			'MAIN_INFO_TVAINTRA' => trim(GETPOST('numero_tva', 'alphanohtml')),
		);

		foreach ($champs as $const_nom => $val) {
			dolibarr_set_const($db, $const_nom, $val, 'chaine', 0, '', $conf->entity);
		}

		$siret_propre = preg_replace('/\s+/', '', trim(GETPOST('siret', 'alphanohtml')));
		dolibarr_set_const($db, 'MAIN_INFO_SIRET', $siret_propre, 'chaine', 0, '', $conf->entity);
		if (strlen($siret_propre) >= 9) {
			dolibarr_set_const($db, 'MAIN_INFO_SIREN', substr($siret_propre, 0, 9), 'chaine', 0, '', $conf->entity);
		}

		$tva_option = (GETPOST('assujetti_tva', 'aZ09') === '1') ? '1' : '0';
		dolibarr_set_const($db, 'FACTURE_TVAOPTION', $tva_option, 'chaine', 0, '', $conf->entity);

		$fj_code = trim(GETPOST('forme_juridique', 'alphanohtml'));
		if ($fj_code !== '') {
			dolibarr_set_const($db, 'MAIN_INFO_SOCIETE_FORME_JURIDIQUE', $fj_code, 'chaine', 0, '', $conf->entity);
		}

		if (empty($conf->global->MAIN_INFO_SOCIETE_COUNTRY)) {
			$id_fr = doliclasse_id_france($db);
			dolibarr_set_const($db, 'MAIN_INFO_SOCIETE_COUNTRY', $id_fr.':FR:France', 'chaine', 0, '', $conf->entity);
		}

		// Rafraichissement immediat en memoire
		$conf->setValues($db);
		if (isset($mysoc) && is_object($mysoc)) {
			$mysoc->setMysoc($conf);
		}

		$message_succes = 'L\'identité de l\'entreprise « '.$raison_sociale.' » a été enregistrée. Elle apparaîtra immédiatement sur le Bureau et sur les nouveaux documents PDF.';
	}
}

// 3. Lecture des valeurs actuelles et de la liste des formes juridiques francaises
$val_nom = getDolGlobalString('MAIN_INFO_SOCIETE_NOM', '');
$val_adr = getDolGlobalString('MAIN_INFO_SOCIETE_ADDRESS', '');
$val_cp = getDolGlobalString('MAIN_INFO_SOCIETE_ZIP', '');
$val_ville = getDolGlobalString('MAIN_INFO_SOCIETE_TOWN', '');
$val_tel = getDolGlobalString('MAIN_INFO_SOCIETE_TEL', '');
$val_mail = getDolGlobalString('MAIN_INFO_SOCIETE_MAIL', '');
$val_cap = getDolGlobalString('MAIN_INFO_CAPITAL', '');
$val_siret = getDolGlobalString('MAIN_INFO_SIRET', '');
$val_naf = getDolGlobalString('MAIN_INFO_APE', '');
$val_tva = getDolGlobalString('MAIN_INFO_TVAINTRA', '');
$val_assuj = getDolGlobalString('FACTURE_TVAOPTION', '1');
$val_fj = getDolGlobalString('MAIN_INFO_SOCIETE_FORME_JURIDIQUE', '');

$formes_juridiques = array();
$id_fr = doliclasse_id_france($db);
$res_fj = $db->query("SELECT code, libelle FROM ".$db->prefix()."c_forme_juridique WHERE fk_pays = ".((int) $id_fr)." AND active = 1 ORDER BY libelle ASC");
if ($res_fj) {
	while ($obj_fj = $db->fetch_object($res_fj)) {
		$formes_juridiques[$obj_fj->code] = $obj_fj->libelle;
	}
}

$token_csrf = newToken();

llxHeader('', 'Identité de l\'entreprise — DoliClasse', '', '', 0, 0, array(), array('/doliclasse/css/doliclasse.css'));
?>

<div class="dc-wrap">
	<div class="dc-header">
		<div class="dc-header-left">
			<h1>Identité de l'entreprise</h1>
			<p class="dc-header-meta">
				Personnalisez rapidement les informations de votre entreprise fictive (utilisées sur les devis, commandes et factures PDF).
			</p>
		</div>
		<div class="dc-admin-links">
			<a class="dc-link-admin" href="<?php echo $url_bureau; ?>">&larr; Bureau DoliClasse</a>
		</div>
	</div>

	<?php if (!empty($message_succes)) : ?>
	<div class="dc-alert dc-alert-ok"><?php echo dol_escape_htmltag($message_succes); ?></div>
	<?php endif; ?>

	<?php if (!empty($message_erreur)) : ?>
	<div class="dc-alert dc-alert-err"><?php echo dol_escape_htmltag($message_erreur); ?></div>
	<?php endif; ?>

	<div class="dc-focused-card" style="max-width:860px;">
		<span class="dc-choice-badge">Outil Enseignant</span>
		<h2>Coordonnées et mentions légales</h2>
		<p class="dc-panel-desc">
			Modifiez directement les champs ci-dessous ou importez-les automatiquement depuis l'onglet <code>Entreprise</code> de votre fichier Excel.
		</p>

		<form method="post" action="<?php echo $url_page; ?>" class="dc-form">
			<input type="hidden" name="token" value="<?php echo dol_escape_htmltag($token_csrf); ?>">
			<input type="hidden" name="action" value="save_company">

			<div class="dc-form-grid">
				<div class="dc-field">
					<label for="raison_sociale" class="dc-label">Raison sociale *</label>
					<input type="text" id="raison_sociale" name="raison_sociale" required class="dc-input-full" value="<?php echo dol_escape_htmltag($val_nom); ?>">
				</div>

				<div class="dc-field">
					<label for="forme_juridique" class="dc-label">Forme juridique</label>
					<select id="forme_juridique" name="forme_juridique" class="dc-input-full">
						<option value="">— Sélectionner —</option>
						<?php foreach ($formes_juridiques as $code => $lib) : ?>
						<option value="<?php echo dol_escape_htmltag($code); ?>" <?php echo ((string) $val_fj === (string) $code) ? 'selected' : ''; ?>>
							<?php echo dol_escape_htmltag($lib); ?>
						</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="dc-field dc-field-wide">
					<label for="adresse" class="dc-label">Adresse postale</label>
					<input type="text" id="adresse" name="adresse" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_adr); ?>">
				</div>

				<div class="dc-field">
					<label for="code_postal" class="dc-label">Code postal</label>
					<input type="text" id="code_postal" name="code_postal" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_cp); ?>">
				</div>

				<div class="dc-field">
					<label for="ville" class="dc-label">Ville</label>
					<input type="text" id="ville" name="ville" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_ville); ?>">
				</div>

				<div class="dc-field">
					<label for="telephone" class="dc-label">Téléphone</label>
					<input type="text" id="telephone" name="telephone" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_tel); ?>">
				</div>

				<div class="dc-field">
					<label for="email" class="dc-label">Adresse e-mail</label>
					<input type="email" id="email" name="email" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_mail); ?>">
				</div>

				<div class="dc-field">
					<label for="siret" class="dc-label">SIRET (14 chiffres)</label>
					<input type="text" id="siret" name="siret" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_siret); ?>">
				</div>

				<div class="dc-field">
					<label for="code_naf" class="dc-label">Code NAF / APE</label>
					<input type="text" id="code_naf" name="code_naf" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_naf); ?>">
				</div>

				<div class="dc-field">
					<label for="capital" class="dc-label">Capital social (€)</label>
					<input type="text" id="capital" name="capital" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_cap); ?>">
				</div>

				<div class="dc-field">
					<label for="numero_tva" class="dc-label">Numéro de TVA intracommunautaire</label>
					<input type="text" id="numero_tva" name="numero_tva" class="dc-input-full" value="<?php echo dol_escape_htmltag($val_tva); ?>">
				</div>

				<div class="dc-field dc-field-wide">
					<label for="assujetti_tva" class="dc-label">Régime TVA</label>
					<select id="assujetti_tva" name="assujetti_tva" class="dc-input-full" style="max-width:340px;">
						<option value="1" <?php echo ($val_assuj === '1') ? 'selected' : ''; ?>>Assujetti à la TVA (cas général)</option>
						<option value="0" <?php echo ($val_assuj === '0') ? 'selected' : ''; ?>>Franchise en base de TVA (non assujetti)</option>
					</select>
				</div>
			</div>

			<div class="dc-panel-actions" style="margin-top:20px;">
				<button type="submit" class="dc-btn-primary">Enregistrer l'identité de l'entreprise</button>
				<a class="dc-link-admin" href="<?php echo $url_bureau; ?>">Retour au Bureau</a>
			</div>
		</form>
	</div>
</div>

<?php
llxFooter();
$db->close();