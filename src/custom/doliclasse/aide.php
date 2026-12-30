<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Mode d'emploi integre, page A propos et retours utilisateurs
 * Licence : GNU GPL v3+
 */

// ============================================================================
// PARAMETRES GENERAUX DU MODULE
// ============================================================================
define('DOLICLASSE_VERSION', '1.0');
define('DOLICLASSE_URL_FORM_RETOUR', 'https://forms.gle/n9u4d5edoN6gL3na6');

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

require_once __DIR__.'/lib/doliclasse_profil.lib.php';

$langs->loadLangs(array('doliclasse@doliclasse', 'main'));

$est_enseignant_ou_admin = doliclasse_est_enseignant_ou_admin($user);

$vue = GETPOST('vue', 'aZ09');
if (!in_array($vue, array('guide', 'apropos'), true)) {
	$vue = 'guide';
}

$url_bureau = dol_buildpath('/doliclasse/index.php', 1);
$url_page = dol_buildpath('/doliclasse/aide.php', 1);
$url_excel = dol_buildpath('/doliclasse/import_excel.php', 1);
$url_logo = dol_buildpath('/doliclasse/img/logo_doliclasse.svg', 1);

// 2. Affichage dans la charte sobre DoliClasse
llxHeader('', 'Mode d\'emploi & À propos — DoliClasse', '', '', 0, 0, array(), array('/doliclasse/css/doliclasse.css'));
?>

<div class="dc-wrap">
	<div class="dc-header">
		<div class="dc-header-left">
			<h1>Mode d'emploi &amp; À propos</h1>
			<p class="dc-header-meta">
				Guide pratique pour prendre en main DoliClasse Portable en classe, sans prérequis technique.
			</p>
		</div>
		<div class="dc-admin-links">
			<a class="dc-link-admin" href="<?php echo $url_bureau; ?>">&larr; Bureau DoliClasse</a>
		</div>
	</div>

	<!-- Navigation par 2 onglets clairs -->
	<div class="dc-tabs">
		<a class="dc-tab <?php echo ($vue === 'guide') ? 'dc-tab-active' : ''; ?>" href="<?php echo $url_page; ?>?vue=guide">
			1. Mode d'emploi (Élèves &amp; Enseignants)
		</a>
		<a class="dc-tab <?php echo ($vue === 'apropos') ? 'dc-tab-active' : ''; ?>" href="<?php echo $url_page; ?>?vue=apropos">
			2. À propos, Licence &amp; Retours
		</a>
	</div>

	<?php if ($vue === 'guide') : ?>
	<!-- VUE 1 : MODE D'EMPLOI INTEGRE -->
	<div class="dc-panel">
		<h2>Bien démarrer sur clé USB (les 3 règles d'or)</h2>
		<div class="dc-guide-grid">
			<div class="dc-guide-box">
				<span class="dc-choice-badge">Sécurité USB</span>
				<h3>Fermer proprement avant de débrancher</h3>
				<p>Fermez toujours la fenêtre avec la croix rouge <strong>[X]</strong> en haut à droite et attendez le message de confirmation. Une sauvegarde automatique est alors créée sur votre clé avant l'arrêt de la base de données.</p>
			</div>
			<div class="dc-guide-box">
				<span class="dc-choice-badge">Scénarios Excel</span>
				<h3>Charger un cas d'entreprise en 2 clics</h3>
				<p>Depuis la carte <a href="<?php echo $url_excel; ?>"><strong>Gérer la base Excel</strong></a>, choisissez <em>Compléter</em> pour ajouter des données en cours, ou <em>Remplacer</em> pour charger un tout nouveau fichier Excel transmis par votre enseignant.</p>
			</div>
			<div class="dc-guide-box">
				<span class="dc-choice-badge">Entraînement &amp; CCF</span>
				<h3>Rendre son travail ou préparer un contrôle</h3>
				<p>En séance formative, votre progression s'enregistre automatiquement. Pour un rendu ou une évaluation certificative, utilisez le menu supérieur <strong>Mon Travail &rarr; Rendre mon travail au professeur</strong>.</p>
			</div>
		</div>
	</div>

	<div class="dc-panel">
		<h2>Les 7 points de vigilance dans le PGI (Fiche réflexe)</h2>
		<p class="dc-panel-desc">
			Cliquez sur une situation ci-dessous pour afficher immédiatement la bonne pratique professionnelle, quelle que soit votre filière de formation.
		</p>

		<div class="dc-accordion-list">
			<details class="dc-accordion">
				<summary>1. Mon client ou fournisseur n'apparaît pas quand je crée un document</summary>
				<div class="dc-accordion-body">
					Vérifiez dans sa fiche (<em>Clients &amp; Fournisseurs</em>) que le champ <strong>Prospect / Client</strong> ou <strong>Fournisseur</strong> est bien positionné sur <strong>Oui</strong>. Un tiers qui n'est pas déclaré comme « Client » ne sera pas proposé lors de la création d'un devis ou d'une facture.
				</div>
			</details>

			<details class="dc-accordion">
				<summary>2. Différence entre « Brouillon » et « Validé » (Piste d'audit)</summary>
				<div class="dc-accordion-body">
					Tant qu'un devis ou une facture porte un numéro provisoire (<code>PROV...</code>), il reste modifiable. Dès que vous cliquez sur <strong>Valider</strong>, Dolibarr attribue un numéro officiel définitif. En gestion professionnelle, une facture validée ne se supprime jamais : en cas d'erreur, créez une <strong>facture d'avoir</strong>.
				</div>
			</details>

			<details class="dc-accordion">
				<summary>3. Ma ligne de produit a disparu sur un devis ou une facture</summary>
				<div class="dc-accordion-body">
					Après avoir sélectionné l'article prédéfini, la quantité et la remise éventuelle en bas du document, cliquez impérativement sur le bouton <strong>Ajouter</strong> à droite de la ligne avant de quitter la page ou de valider la pièce.
				</div>
			</details>

			<details class="dc-accordion">
				<summary>4. Ne ressaisissez jamais une commande ou une facture à la main</summary>
				<div class="dc-accordion-body">
					Un PGI relie les pièces entre elles : ouvrez le devis accepté (ou la commande validée) et cliquez en bas de la fiche sur <strong>Créer commande</strong> ou <strong>Créer facture</strong>. Toutes les lignes, remises et taux de TVA sont repris automatiquement sans risque d'erreur de saisie.
				</div>
			</details>

			<details class="dc-accordion">
				<summary>5. Générer et récupérer le PDF officiel (sans filigrane Brouillon)</summary>
				<div class="dc-accordion-body">
					Une fois la pièce validée, descendez dans le bloc <strong>Fichiers joints</strong> en bas à gauche de la fiche, puis cliquez sur le nom du fichier <code>.pdf</code> (ou sur le bouton <em>Générer</em> si vous venez de modifier une information).
				</div>
			</details>

			<details class="dc-accordion">
				<summary>6. Enregistrer un règlement client ou fournisseur</summary>
				<div class="dc-accordion-body">
					Ouvrez la facture validée puis cliquez sur <strong>Saisir règlement</strong>. Renseignez la date, le <strong>mode de règlement</strong> (virement, chèque, carte bancaire), le <strong>compte bancaire</strong> destinataire et le montant encaissé avant de valider.
				</div>
			</details>

			<details class="dc-accordion">
				<summary>7. Tracer un appel, un rendez-vous ou une réclamation client</summary>
				<div class="dc-accordion-body">
					Dans <em>Agenda &amp; Appels</em> ou <em>Réclamations / Tickets</em>, rattachez toujours votre fiche au <strong>Tiers (client)</strong> concerné. Cela permet à toute l'équipe de retrouver immédiatement l'historique complet des échanges dans la fiche client.
				</div>
			</details>
		</div>
	</div>

	<?php if ($est_enseignant_ou_admin) : ?>
	<div class="dc-panel">
		<h2>Repères pour l'enseignant</h2>
		<ul class="dc-clean-list">
			<li><strong>Préparer une évaluation (CCF / Contrôle) :</strong> utilisez le menu supérieur <strong>Espace Enseignant &rarr; Gérer la situation de départ</strong> pour figer un sujet vierge et remettre une clé à zéro avant l'épreuve.</li>
			<li><strong>Changer de profil (Élève / Enseignant / Admin) :</strong> cliquez sur le profil en haut à droite puis sur <strong>Déconnexion</strong> pour revenir sur l'écran de choix à 3 boutons.</li>
			<li><strong>Éditer un scénario sous Google Sheets :</strong> utilisez la carte <em>Préparer un scénario (Modèle Excel)</em>, importez le fichier dans Google Sheets pour travailler en équipe, puis exportez via <em>Fichier &rarr; Télécharger &rarr; Microsoft Excel (.xlsx)</em>.</li>
		</ul>
	</div>
	<?php endif; ?>

	<?php else : ?>
	<!-- VUE 2 : A PROPOS, LICENCE & RETOURS -->
	<div class="dc-panel">
		<div class="dc-panel-top">
			<div>
				<div style="margin-bottom:12px;">
					<img src="<?php echo dol_escape_htmltag($url_logo); ?>" alt="DoliClasse Portable" style="height:50px;width:auto;max-width:100%;">
				</div>
				<h2>DoliClasse Portable — Version <?php echo dol_escape_htmltag(DOLICLASSE_VERSION); ?></h2>
				<p class="dc-panel-desc" style="margin-bottom:0;">
					Environnement PGI pédagogique portable sur clé USB, pensé selon une approche ergonomique <strong>5S</strong> pour toutes les formations en gestion, commerce, administration, relation client, logistique ou entrepreneuriat (lycée, BTS, BUT, CFA, enseignement supérieur et formation continue).
				</p>
			</div>
			<span class="dc-status dc-status-ok">100 % hors-ligne &middot; Conforme RGPD</span>
		</div>

		<div class="dc-rgpd-note">
			<strong>Respect strict de la vie privée (Éducation Nationale) :</strong> DoliClasse Portable fonctionne entièrement en local sur votre clé USB (<code>127.0.0.1</code>). Aucune donnée élève, aucune statistique d'utilisation et aucune télémétrie cachée n'est envoyée sur Internet.
		</div>
	</div>

	<div class="dc-panel">
		<h2>Contribuer à DoliClasse Portable</h2>
		<p class="dc-panel-desc">
			Ce logiciel fonctionne 100 % hors-ligne. Si vous disposez d'un accès Internet sur votre poste et souhaitez signaler un bug, suggérer une idée ou partager un retour d'usage en classe (démarche volontaire, anonyme et conforme RGPD) :
		</p>
		<div class="dc-panel-actions" style="margin-top:14px;">
			<a class="dc-btn-primary" href="<?php echo dol_escape_htmltag(DOLICLASSE_URL_FORM_RETOUR); ?>" target="_blank" rel="noopener noreferrer">
				Ouvrir le formulaire de retours (1 min) &rarr;
			</a>
		</div>
	</div>

	<div class="dc-panel">
		<h2>Licences libres &amp; composants embarqués</h2>
		<p class="dc-panel-desc" style="margin-bottom:0;">
			DoliClasse Portable s'appuie sur le progiciel de gestion intégré libre <strong>Dolibarr ERP &amp; CRM</strong> (distribué sous licence <strong>GNU GPL v3+</strong>), ainsi que sur les briques open-source <strong>Apache HTTP Server</strong>, <strong>PHP</strong>, <strong>MariaDB</strong>, <strong>PhpSpreadsheet</strong>, <strong>Driver.js</strong> (licence MIT) et <strong>pywebview</strong>. Le module externe <code>doliclasse</code> et le lanceur sont publiés sous licence libre <strong>GNU GPL v3+</strong>.
		</p>
	</div>
	<?php endif; ?>
</div>

<?php
llxFooter();
$db->close();