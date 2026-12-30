<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Bureau pedagogique en tuiles par poles metiers (Approche 5S)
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

require_once __DIR__.'/lib/doliclasse_profil.lib.php';

$langs->loadLangs(array('doliclasse@doliclasse', 'main'));

// 2. Icones SVG sobres (100 % hors-ligne)
$svg_icons = array(
	'users' => '<svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
	'quote' => '<svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
	'cart' => '<svg viewBox="0 0 24 24"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>',
	'invoice' => '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="9" x2="17" y2="9"/><line x1="7" y1="13" x2="13" y2="13"/><line x1="7" y1="17" x2="11" y2="17"/></svg>',
	'box' => '<svg viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
	'truck' => '<svg viewBox="0 0 24 24"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>',
	'bank' => '<svg viewBox="0 0 24 24"><line x1="3" y1="22" x2="21" y2="22"/><line x1="6" y1="18" x2="6" y2="11"/><line x1="10" y1="18" x2="10" y2="11"/><line x1="14" y1="18" x2="14" y2="11"/><line x1="18" y1="18" x2="18" y2="11"/><polygon points="12 2 20 7 4 7"/></svg>',
	'calc' => '<svg viewBox="0 0 24 24"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="8" y1="11" x2="10" y2="11"/><line x1="14" y1="11" x2="16" y2="11"/><line x1="8" y1="16" x2="10" y2="16"/><line x1="14" y1="16" x2="16" y2="16"/></svg>',
	'folder' => '<svg viewBox="0 0 24 24"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
	'briefcase' => '<svg viewBox="0 0 24 24"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>',
	'cog' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.09a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h.09a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.09a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
	'idcard' => '<svg viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><circle cx="8" cy="11" r="2.5"/><path d="M14 10h4"/><path d="M14 14h4"/><path d="M5 17c.5-1.5 2-2.5 3-2.5s2.5 1 3 2.5"/></svg>',
	'calendar' => '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
	'ticket' => '<svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
	'excel' => '<svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/><line x1="12" y1="11" x2="12" y2="19"/></svg>',
	'building' => '<svg viewBox="0 0 24 24"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><line x1="9" y1="22" x2="9" y2="18"/><line x1="15" y1="22" x2="15" y2="18"/><line x1="8" y1="6" x2="10" y2="6"/><line x1="14" y1="6" x2="16" y2="6"/><line x1="8" y1="10" x2="10" y2="10"/><line x1="14" y1="10" x2="16" y2="10"/><line x1="8" y1="14" x2="10" y2="14"/><line x1="14" y1="14" x2="16" y2="14"/></svg>',
	'sliders' => '<svg viewBox="0 0 24 24"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>',
	'shield' => '<svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
	'book' => '<svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
);

// 3. Catalogue organise par poles (un theme disparait si aucune de ses cartes n'est active)
$profil_courant = doliclasse_get_profil($user);
$est_admin = ($profil_courant === 'admin');
$est_enseignant_ou_admin = doliclasse_est_enseignant_ou_admin($user);

$themes = array(
	array(
		'titre' => 'Ventes & Relation Clients',
		'sous_titre' => 'Gérer le dossier des clients et suivre la chaîne commerciale, du devis jusqu\'à la facturation.',
		'tuiles' => array(
			array(
				'titre' => 'Clients & Fournisseurs',
				'desc' => 'Créer ou mettre à jour une fiche client, prospect ou fournisseur (coordonnées, contacts, conditions de règlement) avant d\'établir un document.',
				'actif' => isModEnabled('societe'),
				'url_liste' => DOL_URL_ROOT.'/societe/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/societe/card.php?action=create',
				'icone' => 'users',
			),
			array(
				'titre' => 'Devis clients',
				'desc' => 'Chiffrer une demande client, appliquer d\'éventuelles remises et générer la proposition commerciale au format PDF pour validation.',
				'actif' => isModEnabled('propal'),
				'url_liste' => DOL_URL_ROOT.'/comm/propal/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/comm/propal/card.php?action=create',
				'icone' => 'quote',
			),
			array(
				'titre' => 'Commandes clients',
				'desc' => 'Enregistrer l\'accord ferme du client (à partir d\'un devis accepté ou en saisie directe) pour déclencher la préparation.',
				'actif' => (isModEnabled('order') || isModEnabled('commande')),
				'url_liste' => DOL_URL_ROOT.'/commande/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/commande/card.php?action=create',
				'icone' => 'cart',
			),
			array(
				'titre' => 'Factures clients',
				'desc' => 'Émettre la facture définitive ou un avoir, contrôler le calcul de la TVA (HT / TTC) et suivre les échéances de paiement.',
				'actif' => (isModEnabled('invoice') || isModEnabled('facture')),
				'url_liste' => DOL_URL_ROOT.'/compta/facture/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/compta/facture/card.php?action=create',
				'icone' => 'invoice',
			),
		),
	),
	array(
		'titre' => 'Achats, Catalogue & Production',
		'sous_titre' => 'Référencer les articles vendus, approvisionner l\'entreprise auprès des fournisseurs et piloter la fabrication.',
		'tuiles' => array(
			array(
				'titre' => 'Produits & Services',
				'desc' => 'Consulter ou enrichir le catalogue : références articles, prix de vente HT, taux de TVA applicables et suivi des stocks.',
				'actif' => (isModEnabled('product') || isModEnabled('service')),
				'url_liste' => DOL_URL_ROOT.'/product/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/product/card.php?action=create',
				'icone' => 'box',
			),
			array(
				'titre' => 'Achats Fournisseurs',
				'desc' => 'Passer une commande d\'approvisionnement auprès d\'un fournisseur et saisir la facture d\'achat reçue après contrôle.',
				'actif' => (isModEnabled('fournisseur') || isModEnabled('supplier_order') || isModEnabled('supplier_invoice')),
				'url_liste' => DOL_URL_ROOT.'/fourn/facture/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/fourn/commande/card.php?action=create',
				'icone' => 'truck',
			),
			array(
				'titre' => 'GPAO / Production',
				'desc' => 'Définir les nomenclatures de composants et suivre l\'avancement des ordres de fabrication en atelier.',
				'actif' => isModEnabled('mrp'),
				'url_liste' => DOL_URL_ROOT.'/mrp/mo_list.php',
				'url_nouveau' => DOL_URL_ROOT.'/mrp/mo_card.php?action=create',
				'icone' => 'cog',
			),
		),
	),
	array(
		'titre' => 'Trésorerie & Comptabilité',
		'sous_titre' => 'Suivre les mouvements bancaires de l\'entreprise et assurer la traçabilité comptable des opérations.',
		'tuiles' => array(
			array(
				'titre' => 'Banques & Règlements',
				'desc' => 'Consulter le solde des comptes bancaires, enregistrer les encaissements clients ou paiements fournisseurs et effectuer le rapprochement.',
				'actif' => (isModEnabled('bank') || isModEnabled('banque')),
				'url_liste' => DOL_URL_ROOT.'/compta/bank/list.php',
				'url_nouveau' => '',
				'icone' => 'bank',
			),
			array(
                          'titre' => 'Comptabilité',
                          'desc' => 'Accéder aux journaux comptables, vérifier l\'imputation des écritures et consulter le grand livre ou la balance.',
                          'actif' => (isModEnabled('accounting') || isModEnabled('comptabilite')),
                          'url_liste' => isModEnabled('accounting') ? DOL_URL_ROOT.'/accountancy/bookkeeping/list.php' : DOL_URL_ROOT.'/accountancy/index.php',
                          'url_nouveau' => '',
                          'icone' => 'calc',
                  ),
		),
	),
	array(
		'titre' => 'Accueil, Organisation & Équipe',
		'sous_titre' => 'Tracer les échanges quotidiens, traiter les demandes clients, classer les documents et gérer l\'organisation interne.',
		'tuiles' => array(
			array(
				'titre' => 'Agenda & Appels',
				'desc' => 'Planifier un rendez-vous, consigner le compte rendu d\'un appel téléphonique et programmer une relance client.',
				'actif' => isModEnabled('agenda'),
				'url_liste' => DOL_URL_ROOT.'/comm/action/index.php',
				'url_nouveau' => DOL_URL_ROOT.'/comm/action/card.php?action=create',
				'icone' => 'calendar',
			),
			array(
				'titre' => 'Réclamations / Tickets',
				'desc' => 'Enregistrer une demande ou un litige client, qualifier son niveau d\'urgence et assurer le suivi jusqu\'à sa clôture.',
				'actif' => isModEnabled('ticket'),
				'url_liste' => DOL_URL_ROOT.'/ticket/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/ticket/card.php?action=create',
				'icone' => 'ticket',
			),
			array(
				'titre' => 'Projets',
				'desc' => 'Centraliser les tâches, les échéances et les pièces rattachées à un dossier ou à un événement d\'entreprise.',
				'actif' => (isModEnabled('project') || isModEnabled('projet')),
				'url_liste' => DOL_URL_ROOT.'/projet/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/projet/card.php?action=create',
				'icone' => 'briefcase',
			),
			array(
				'titre' => 'Documents (GED)',
				'desc' => 'Classer, rechercher et partager les fichiers numériques internes de l\'entreprise dans un espace structuré.',
				'actif' => isModEnabled('ecm'),
				'url_liste' => DOL_URL_ROOT.'/ecm/index.php',
				'url_nouveau' => '',
				'icone' => 'folder',
			),
			array(
				'titre' => 'Ressources Humaines',
				'desc' => 'Traiter les demandes de congés, suivre les notes de frais et consulter les dossiers du personnel.',
				'actif' => (isModEnabled('holiday') || isModEnabled('expensereport') || isModEnabled('hrm')),
				'url_liste' => DOL_URL_ROOT.'/hrm/index.php',
				'url_nouveau' => '',
				'icone' => 'idcard',
			),
		),
	),
	array(
		'titre' => $est_admin
			? 'Base de données, Enseignant & Administration'
			: ($est_enseignant_ou_admin ? 'Outils Enseignant, Base Excel & Aide' : 'Base de données & Aide'),
		'sous_titre' => $est_admin
			? 'Gérer les scénarios Excel, personnaliser l\'entreprise et administrer les modules ou comptes Dolibarr.'
			: ($est_enseignant_ou_admin
				? 'Préparer vos cas d\'entreprise depuis Excel, personnaliser l\'entreprise fictive et consulter les repères enseignants.'
				: 'Charger un fichier Excel transmis par votre enseignant et consulter le mode d\'emploi du PGI.'),
		'tuiles' => array(
			array(
				'titre' => 'Gérer la base Excel',
				'desc' => $est_enseignant_ou_admin
					? 'Compléter la base actuelle, remplacer l\'entreprise par un nouveau fichier Excel ou récupérer le classeur modèle.'
					: 'Compléter la base actuelle ou remplacer l\'entreprise à partir d\'un fichier Excel transmis en cours.',
				'actif' => true,
				'url_liste' => dol_buildpath('/doliclasse/import_excel.php', 1),
				'url_nouveau' => '',
				'icone' => 'excel',
			),
			array(
				'titre' => 'Préparer un scénario (Modèle Excel)',
				'desc' => 'Télécharger le classeur modèle vierge (compatible Excel et Google Sheets) pour concevoir un nouveau cas d\'entreprise.',
				'actif' => $est_enseignant_ou_admin,
				'url_liste' => dol_buildpath('/doliclasse/import_excel.php', 1).'?vue=modele',
				'url_nouveau' => '',
				'icone' => 'quote',
			),
			array(
				'titre' => 'Identité de l\'entreprise',
				'desc' => 'Modifier rapidement la raison sociale, l\'adresse, le capital, le SIRET, le code NAF et le régime TVA de l\'entreprise fictive.',
				'actif' => $est_enseignant_ou_admin,
				'url_liste' => $est_admin ? (DOL_URL_ROOT.'/admin/company.php') : dol_buildpath('/doliclasse/entreprise.php', 1),
				'url_nouveau' => '',
				'icone' => 'building',
			),
			array(
				'titre' => 'Mode d\'emploi & À propos',
				'desc' => 'Consulter le guide de prise en main, les 7 points de vigilance du PGI, les mentions légales et envoyer un retour.',
				'actif' => true,
				'url_liste' => dol_buildpath('/doliclasse/aide.php', 1),
				'url_nouveau' => '',
				'icone' => 'book',
			),
			array(
				'titre' => 'Modules & Applications',
				'desc' => 'Activer ou désactiver les fonctionnalités métier disponibles dans Dolibarr et sur le Bureau DoliClasse.',
				'actif' => $est_admin,
				'url_liste' => DOL_URL_ROOT.'/admin/modules.php',
				'url_nouveau' => '',
				'icone' => 'sliders',
			),
			array(
				'titre' => 'Comptes utilisateurs',
				'desc' => 'Créer et gérer les identifiants enseignants ou élèves ainsi que leurs autorisations sur le PGI.',
				'actif' => $est_admin,
				'url_liste' => DOL_URL_ROOT.'/user/list.php',
				'url_nouveau' => DOL_URL_ROOT.'/user/card.php?action=create',
				'icone' => 'shield',
			),
		),
	),
);

$themes_actifs = array();
foreach ($themes as $theme) {
	$tuiles_filtrees = array();
	foreach ($theme['tuiles'] as $t) {
		if ($t['actif']) {
			$tuiles_filtrees[] = $t;
		}
	}
	if (!empty($tuiles_filtrees)) {
		$theme['tuiles'] = $tuiles_filtrees;
		$themes_actifs[] = $theme;
	}
}

$nom_entreprise = !empty($mysoc->name) ? $mysoc->name : 'Entreprise non configurée';
$nom_utilisateur = trim($user->getFullName($langs));
if (empty($nom_utilisateur)) {
	$nom_utilisateur = $user->login;
}
$url_embleme = dol_buildpath('/doliclasse/img/icon_doliclasse.svg', 1);

// 4. Affichage avec CSS de la page Bureau
llxHeader('', 'Bureau DoliClasse', '', '', 0, 0, array(), array('/doliclasse/css/doliclasse.css'));
?>

<div class="dc-wrap">
	<div class="dc-header">
		<div class="dc-header-left" style="display:flex;align-items:center;gap:14px;">
			<img src="<?php echo dol_escape_htmltag($url_embleme); ?>" alt="DoliClasse" style="width:44px;height:44px;flex-shrink:0;">
			<div>
				<h1>Bureau DoliClasse</h1>
				<p class="dc-header-meta">
					<strong><?php echo dol_escape_htmltag($nom_entreprise); ?></strong>
					&nbsp;&middot;&nbsp;
					<?php echo dol_escape_htmltag($nom_utilisateur); ?>
				</p>
			</div>
		</div>
	</div>

	<?php if (empty($themes_actifs)) : ?>
	<div class="dc-empty">
		<h3>Aucun module actif</h3>
		<p>Activez au moins un module métier dans la configuration pour afficher les pôles d'activités correspondants.</p>
	</div>
	<?php else : ?>
		<?php foreach ($themes_actifs as $theme) : ?>
			<?php $nb_tuiles = count($theme['tuiles']); ?>
			<section class="dc-theme">
				<div class="dc-theme-header">
					<div>
						<h2 class="dc-theme-title"><?php echo dol_escape_htmltag($theme['titre']); ?></h2>
						<p class="dc-theme-subtitle"><?php echo dol_escape_htmltag($theme['sous_titre']); ?></p>
					</div>
					<span class="dc-theme-count"><?php echo $nb_tuiles . ' ' . ($nb_tuiles > 1 ? 'activités' : 'activité'); ?></span>
				</div>
				<div class="dc-grid">
					<?php foreach ($theme['tuiles'] as $t) : ?>
					<div class="dc-card">
						<div class="dc-card-top">
							<div class="dc-icon"><?php echo $svg_icons[$t['icone']]; ?></div>
							<div>
								<h3 class="dc-card-title"><?php echo dol_escape_htmltag($t['titre']); ?></h3>
								<p class="dc-card-desc"><?php echo dol_escape_htmltag($t['desc']); ?></p>
							</div>
						</div>
						<div class="dc-card-actions">
							<a class="dc-btn-open" href="<?php echo $t['url_liste']; ?>">Ouvrir</a>
							<?php if (!empty($t['url_nouveau'])) : ?>
							<a class="dc-btn-new" href="<?php echo $t['url_nouveau']; ?>">+ Nouveau</a>
							<?php endif; ?>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endforeach; ?>
	<?php endif; ?>

	<details class="dc-legal-box">
		<summary>⚖️ À propos, Licence libre (GNU GPL v3+) &amp; Conditions d'utilisation</summary>
		<div class="dc-legal-body">
			<p><strong>Paternité :</strong> DoliClasse Portable v1.1 — Conçu et maintenu par <strong>Romain PUCCI</strong> (enseignant en Économie-Gestion).</p>
			<p><strong>Licences :</strong> Code source libre <strong>GNU GPL v3+</strong> (<a href="https://github.com/romainpucci7-netizen/doliclasse-portable" target="_blank" rel="noopener noreferrer">dépôt GitHub officiel</a>) &bull; Ressources documentaires WikiDoli <strong>CC BY-SA 4.0</strong> &bull; Détails dans <code>NOTICE.txt</code> et <code>THIRD_PARTY_LICENSES.txt</code>.</p>
			<p><strong>Clause d'usage &amp; non-garantie :</strong> Logiciel pédagogique gratuit fourni « en l'état », sans garantie. Usage strictement éducatif (les pièces générées sont sans valeur fiscale ni comptable). Pensez à exporter régulièrement vos travaux et à fermer proprement la fenêtre avant d'éjecter la clé USB.</p>
			<p><strong>Redistribution :</strong> Toute redistribution doit conserver la mention de l'auteur, la licence GNU GPL v3+ et signaler clairement les éventuelles modifications.</p>
		</div>
	</details>
</div>

<?php
llxFooter();
$db->close();