<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Interface simplifiee de gestion de la base Excel (.xlsx)
 * Licence : GNU GPL v3+
 */

// Evite de renouveler le jeton CSRF lors d'un simple telechargement de fichier
if (!empty($_GET['action']) && $_GET['action'] === 'download_template') {
	define('NOTOKENRENEWAL', 1);
}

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

require_once __DIR__.'/lib/doliclasse_excel.lib.php';
require_once __DIR__.'/lib/doliclasse_profil.lib.php';

$langs->loadLangs(array('doliclasse@doliclasse', 'main'));

$est_enseignant_ou_admin = doliclasse_est_enseignant_ou_admin($user);

$action = GETPOST('action', 'aZ09');
$vue = GETPOST('vue', 'aZ09');
if (!in_array($vue, array('menu', 'completer', 'remplacer', 'modele'), true)) {
	$vue = 'menu';
}
if ($vue === 'modele' && !$est_enseignant_ou_admin) {
	$vue = 'menu';
}

$etat_moteur = doliclasse_charger_phpspreadsheet();
$message_succes = '';
$message_erreur = '';
$rapport_import = null;

// 2. Action : Telechargement du classeur modele (.xlsx) + copie automatique sur la cle USB
if ($action === 'download_template') {
	if (!$etat_moteur['ok']) {
		$message_erreur = $etat_moteur['message'];
	} else {
		try {
			$spreadsheet = doliclasse_construire_gabarit_xlsx();
			$writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
			$nom_fichier = 'Modele_Base_DoliClasse.xlsx';

			$dossier_usb = doliclasse_dossier_modeles_usb();
			if (!empty($dossier_usb)) {
				$writer->save($dossier_usb.'/'.$nom_fichier);
			}

			while (ob_get_level() > 0) {
				ob_end_clean();
			}

			header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
			header('Content-Disposition: attachment; filename="'.$nom_fichier.'"');
			header('Cache-Control: max-age=0');
			$writer->save('php://output');
			$db->close();
			exit;
		} catch (\Throwable $e) {
			$message_erreur = 'Erreur lors de la génération du fichier Excel : '.$e->getMessage();
		}
	}
}

// 3. Action : Enregistrer uniquement la copie du modele sur la cle USB (Modeles_Excel/)
if ($action === 'save_usb_template') {
	$vue = 'modele';
	if (!$etat_moteur['ok']) {
		$message_erreur = $etat_moteur['message'];
	} else {
		try {
			$dossier_usb = doliclasse_dossier_modeles_usb();
			if (empty($dossier_usb)) {
				$message_erreur = 'Impossible d\'écrire dans le dossier Modeles_Excel à la racine de la clé USB.';
			} else {
				$spreadsheet = doliclasse_construire_gabarit_xlsx();
				$writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
				$chemin_final = $dossier_usb.'/Modele_Base_DoliClasse.xlsx';
				$writer->save($chemin_final);
				$message_succes = 'Le fichier modèle a bien été enregistré sur votre clé USB : '.str_replace('/', '\\', $chemin_final);
			}
		} catch (\Throwable $e) {
			$message_erreur = 'Erreur lors de l\'enregistrement sur la clé USB : '.$e->getMessage();
		}
	}
}

// 4. Action : Traitement de l'importation Excel (.xlsx) - sans mot de passe
if ($action === 'import_xlsx' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$mode_import = GETPOST('mode_import', 'aZ09');
	if ($mode_import !== 'remplacer') {
		$mode_import = 'completer';
	}
	$vue = $mode_import;

	if (!$etat_moteur['ok']) {
		$message_erreur = $etat_moteur['message'];
	} else {
		$confirme_reset = GETPOST('confirmer_remplacement', 'alpha');

		if ($mode_import === 'remplacer' && empty($confirme_reset)) {
			$message_erreur = 'Merci de cocher la case de confirmation avant de remplacer l\'entreprise actuelle.';
		} elseif (empty($_FILES['fichier_excel']['tmp_name']) || !empty($_FILES['fichier_excel']['error'])) {
			$message_erreur = 'Merci de choisir un fichier Excel (.xlsx) valide avant de valider.';
		} else {
			$nom_upload = isset($_FILES['fichier_excel']['name']) ? (string) $_FILES['fichier_excel']['name'] : '';
			$ext = strtolower(pathinfo($nom_upload, PATHINFO_EXTENSION));
			if ($ext !== 'xlsx') {
				$message_erreur = 'Format non pris en charge (« .'.$ext.' »). Utilisez un fichier Microsoft Excel (.xlsx).';
			} else {
				$rapport_import = doliclasse_executer_import_xlsx(
					$db,
					$conf,
					$user,
					$_FILES['fichier_excel']['tmp_name'],
					$mode_import
				);
				if ($rapport_import['ok']) {
					if ($rapport_import['entreprise_maj'] && isset($mysoc)) {
						$conf->setValues($db);
						$mysoc->setMysoc($conf);
					}
					$message_succes = 'Base mise à jour avec succès depuis « '.$nom_upload.' ».';
				} else {
					$message_erreur = !empty($rapport_import['erreurs']) ? $rapport_import['erreurs'][0] : 'Échec de l\'importation du fichier Excel.';
				}
			}
		}
	}
}

$url_bureau = dol_buildpath('/doliclasse/index.php', 1);
$url_page = dol_buildpath('/doliclasse/import_excel.php', 1);
$token_csrf = newToken();

// Icones SVG autonomes (100 % hors-ligne)
$ico_plus = '<svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>';
$ico_replace = '<svg viewBox="0 0 24 24"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>';
$ico_download = '<svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';

// 5. Affichage dans la charte DoliClasse
llxHeader('', 'Gérer la base Excel — DoliClasse', '', '', 0, 0, array(), array('/doliclasse/css/doliclasse.css'));
?>

<div class="dc-wrap">
	<div class="dc-header">
		<div class="dc-header-left">
			<h1>Gérer la base Excel</h1>
			<p class="dc-header-meta">
				Choisissez l'opération souhaitée pour mettre à jour ou remplacer l'entreprise dans DoliClasse.
			</p>
		</div>
		<div class="dc-admin-links">
			<?php if ($vue !== 'menu' || (!empty($rapport_import) && $rapport_import['ok'])) : ?>
			<a class="dc-link-admin" href="<?php echo $url_page; ?>">&larr; Changer d'action</a>
			<?php endif; ?>
			<a class="dc-link-admin" href="<?php echo $url_bureau; ?>">&larr; Bureau DoliClasse</a>
		</div>
	</div>

	<?php if (!$etat_moteur['ok']) : ?>
	<div class="dc-alert dc-alert-err"><?php echo dol_escape_htmltag($etat_moteur['message']); ?></div>
	<?php endif; ?>

	<?php if (!empty($message_succes)) : ?>
	<div class="dc-alert dc-alert-ok"><?php echo dol_escape_htmltag($message_succes); ?></div>
	<?php endif; ?>

	<?php if (!empty($message_erreur)) : ?>
	<div class="dc-alert dc-alert-err"><?php echo dol_escape_htmltag($message_erreur); ?></div>
	<?php endif; ?>

	<?php if (!empty($rapport_import) && $rapport_import['ok']) : ?>
	<!-- ECRAN RESULTAT APRES IMPORT REUSSI -->
	<div class="dc-focused-card dc-report">
		<h2>Importation terminée</h2>
		<p class="dc-panel-desc">
			Vos données sont immédiatement disponibles dans le PGI.
		</p>

		<div class="dc-report-grid">
			<div class="dc-stat">
				<span class="dc-stat-val"><?php echo $rapport_import['entreprise_maj'] ? 'Oui' : '—'; ?></span>
				<span class="dc-stat-label">Entreprise<?php echo !empty($rapport_import['entreprise_nom']) ? ' : '.dol_escape_htmltag($rapport_import['entreprise_nom']) : ''; ?></span>
			</div>
			<div class="dc-stat">
				<span class="dc-stat-val"><?php echo (int) $rapport_import['tiers_crees']; ?> / <?php echo (int) $rapport_import['tiers_maj']; ?></span>
				<span class="dc-stat-label">Clients &amp; Fournisseurs (créés / mis à jour)</span>
			</div>
			<div class="dc-stat">
				<span class="dc-stat-val"><?php echo (int) $rapport_import['produits_crees']; ?> / <?php echo (int) $rapport_import['produits_maj']; ?></span>
				<span class="dc-stat-label">Produits &amp; Services (créés / mis à jour)</span>
			</div>
			<div class="dc-stat">
				<span class="dc-stat-val"><?php echo (int) $rapport_import['devis_crees']; ?> / <?php echo (int) $rapport_import['devis_ignores']; ?></span>
				<span class="dc-stat-label">Devis clients (créés / déjà présents)</span>
			</div>
			<div class="dc-stat">
				<span class="dc-stat-val"><?php echo (int) $rapport_import['factures_crees']; ?> / <?php echo (int) $rapport_import['factures_ignores']; ?></span>
				<span class="dc-stat-label">Factures clients (créées / déjà présentes)</span>
			</div>
		</div>

		<?php if (!empty($rapport_import['erreurs'])) : ?>
		<div class="dc-report-errors">
			<strong>Lignes ignorées ou à vérifier :</strong>
			<ul>
				<?php foreach ($rapport_import['erreurs'] as $err) : ?>
				<li><?php echo dol_escape_htmltag($err); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php endif; ?>

		<div class="dc-panel-actions" style="margin-top:22px;">
			<a class="dc-btn-primary" href="<?php echo $url_bureau; ?>">Retourner sur le Bureau DoliClasse</a>
			<a class="dc-link-admin" href="<?php echo $url_page; ?>">Faire une autre opération Excel</a>
		</div>
	</div>

	<?php elseif ($vue === 'menu') : ?>
	<!-- ECRAN D'ACCUEIL : 3 GROS BOUTONS D'ACTION -->
	<div class="dc-choice-grid">
		<a class="dc-choice-card" href="<?php echo $url_page; ?>?vue=completer">
			<div>
				<div class="dc-choice-top">
					<span class="dc-choice-icon"><?php echo $ico_plus; ?></span>
					<span class="dc-choice-badge">Action 1</span>
				</div>
				<h2>Compléter la base actuelle</h2>
				<p>Ajouter ou mettre à jour des clients, des produits ou des données à partir d'un fichier Excel, sans effacer le travail déjà enregistré.</p>
			</div>
			<span class="dc-choice-cta">Compléter avec un fichier Excel &rarr;</span>
		</a>

		<a class="dc-choice-card dc-choice-card-danger" href="<?php echo $url_page; ?>?vue=remplacer">
			<div>
				<div class="dc-choice-top">
					<span class="dc-choice-icon dc-choice-icon-danger"><?php echo $ico_replace; ?></span>
					<span class="dc-choice-badge dc-choice-badge-danger">Action 2</span>
				</div>
				<h2>Remplacer par une nouvelle base</h2>
				<p>Effacer l'ancienne entreprise et charger un tout nouveau fichier Excel transmis par votre enseignant.</p>
			</div>
			<span class="dc-choice-cta dc-choice-cta-danger">Effacer et charger un nouveau fichier &rarr;</span>
		</a>

		<?php if ($est_enseignant_ou_admin) : ?>
		<a class="dc-choice-card" href="<?php echo $url_page; ?>?vue=modele">
			<div>
				<div class="dc-choice-top">
					<span class="dc-choice-icon"><?php echo $ico_download; ?></span>
					<span class="dc-choice-badge">Enseignant</span>
				</div>
				<h2>Télécharger le fichier modèle</h2>
				<p>Récupérer le classeur Excel prêt à remplir (compatible Microsoft Excel et Google Sheets) pour préparer un nouveau cas d'entreprise.</p>
			</div>
			<span class="dc-choice-cta">Récupérer le modèle (.xlsx) &rarr;</span>
		</a>
		<?php endif; ?>
	</div>

	<?php elseif ($vue === 'completer') : ?>
	<!-- ECRAN FOCALISE 1 : COMPLETER LA BASE -->
	<div class="dc-focused-card">
		<span class="dc-choice-badge">Action 1</span>
		<h2>Compléter la base actuelle</h2>
		<p class="dc-panel-desc">
			Sélectionnez le fichier Excel (<code>.xlsx</code>) fourni. Les nouvelles fiches seront ajoutées et celles portant déjà le même code seront mises à jour automatiquement, sans rien supprimer.
		</p>

		<?php if ($etat_moteur['ok']) : ?>
		<form method="post" action="<?php echo $url_page; ?>" enctype="multipart/form-data" class="dc-form">
			<input type="hidden" name="token" value="<?php echo dol_escape_htmltag($token_csrf); ?>">
			<input type="hidden" name="action" value="import_xlsx">
			<input type="hidden" name="mode_import" value="completer">
			<input type="hidden" name="vue" value="completer">

			<div class="dc-field">
				<label for="fichier_excel" class="dc-label">1. Sélectionner votre fichier Excel (.xlsx)</label>
				<input type="file" id="fichier_excel" name="fichier_excel" accept=".xlsx" required class="dc-file-input">
			</div>

			<div class="dc-panel-actions" style="margin-top:20px;">
				<button type="submit" class="dc-btn-primary">2. Compléter la base maintenant</button>
				<a class="dc-link-admin" href="<?php echo $url_page; ?>">Annuler</a>
			</div>
		</form>
		<?php endif; ?>
	</div>

	<?php elseif ($vue === 'remplacer') : ?>
	<!-- ECRAN FOCALISE 2 : REMPLACER LA BASE (SANS MOT DE PASSE) -->
	<div class="dc-focused-card dc-focused-danger">
		<span class="dc-choice-badge dc-choice-badge-danger">Action 2</span>
		<h2>Remplacer par une nouvelle base</h2>
		<p class="dc-panel-desc">
			Sélectionnez le nouveau fichier Excel (<code>.xlsx</code>) transmis par votre enseignant pour repartir sur une nouvelle entreprise.
		</p>

		<div class="dc-warning-box">
			<strong>Attention :</strong> les clients, produits et pièces de l'entreprise actuelle seront effacés avant le chargement du nouveau fichier. Vos comptes de connexion et les réglages de DoliClasse restent intacts.
		</div>

		<?php if ($etat_moteur['ok']) : ?>
		<form method="post" action="<?php echo $url_page; ?>" enctype="multipart/form-data" class="dc-form">
			<input type="hidden" name="token" value="<?php echo dol_escape_htmltag($token_csrf); ?>">
			<input type="hidden" name="action" value="import_xlsx">
			<input type="hidden" name="mode_import" value="remplacer">
			<input type="hidden" name="vue" value="remplacer">

			<div class="dc-field">
				<label for="fichier_excel" class="dc-label">1. Sélectionner le nouveau fichier Excel (.xlsx)</label>
				<input type="file" id="fichier_excel" name="fichier_excel" accept=".xlsx" required class="dc-file-input">
			</div>

			<div class="dc-field">
				<label class="dc-checkbox-box">
					<input type="checkbox" id="confirmer_remplacement" name="confirmer_remplacement" value="1" required>
					<span>2. Je confirme vouloir effacer l'ancienne entreprise et la remplacer par ce fichier Excel.</span>
				</label>
			</div>

			<div class="dc-panel-actions" style="margin-top:20px;">
				<button type="submit" class="dc-btn-danger">3. Effacer et charger la nouvelle base</button>
				<a class="dc-link-admin" href="<?php echo $url_page; ?>">Annuler</a>
			</div>
		</form>
		<?php endif; ?>
	</div>

	<?php elseif ($vue === 'modele') : ?>
	<!-- ECRAN FOCALISE 3 : TELECHARGER LE MODELE EXCEL -->
	<div class="dc-focused-card">
		<span class="dc-choice-badge">Enseignant</span>
		<h2>Télécharger le fichier modèle Excel</h2>
		<p class="dc-panel-desc">
			Ce classeur contient un exemple prêt à modifier sous Microsoft Excel ou Google Sheets (<em>Fichier &rarr; Télécharger &rarr; Microsoft Excel .xlsx</em>). Laissez simplement vides les onglets dont vous n'avez pas besoin, sans renommer les titres de colonnes.
		</p>

		<?php if ($etat_moteur['ok']) : ?>
		<div class="dc-panel-actions" style="margin-bottom:22px;">
			<a class="dc-btn-primary" href="<?php echo $url_page; ?>?action=download_template&vue=modele&token=<?php echo urlencode($token_csrf); ?>">Télécharger le modèle (.xlsx)</a>
			<a class="dc-link-admin" href="<?php echo $url_page; ?>?action=save_usb_template&vue=modele&token=<?php echo urlencode($token_csrf); ?>">Enregistrer une copie sur la clé USB</a>
		</div>
		<?php endif; ?>

		<table class="dc-table">
			<thead>
				<tr>
					<th>Onglet du classeur</th>
					<th>Données importées dans le PGI</th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><code>Entreprise</code></td>
					<td>Identité de la société, adresse, capital, SIRET et régime TVA.</td>
				</tr>
				<tr>
					<td><code>Clients_Fournisseurs</code></td>
					<td>Liste des clients, prospects et fournisseurs avec leurs coordonnées.</td>
				</tr>
				<tr>
					<td><code>Produits_Services</code></td>
					<td>Catalogue articles et prestations (référence, prix HT, TVA, description).</td>
				</tr>
				<tr>
					<td><code>Devis</code></td>
					<td>Propositions commerciales multi-lignes (calcul automatique HT / TVA / TTC et statut Brouillon ou Validé).</td>
				</tr>
				<tr>
					<td><code>Factures</code></td>
					<td>Factures clients multi-lignes (numérotation légale, calcul automatique de TVA et statut Brouillon ou Validée).</td>
				</tr>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</div>

<?php
llxFooter();
$db->close();