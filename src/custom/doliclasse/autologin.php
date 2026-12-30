<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Tunnel de choix de profil (Eleve / Enseignant / Admin) & Connexion auto
 * Licence : GNU GPL v3+
 */

// Autorise le chargement du moteur et de la session sans afficher l'ecran de login Dolibarr
if (!defined('NOLOGIN')) {
	define('NOLOGIN', '1');
}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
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

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once __DIR__.'/lib/doliclasse_profil.lib.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$url_bureau = dol_buildpath('/doliclasse/index.php', 1);
$url_login = DOL_URL_ROOT.'/index.php';
$url_tunnel = dol_buildpath('/doliclasse/autologin.php', 1);

// 2. Garde-fou reseau : uniquement depuis le poste local (cle USB)
$ip_client = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
if ($ip_client !== '127.0.0.1' && $ip_client !== '::1') {
	header('Location: '.$url_login);
	$db->close();
	exit;
}

// 3. Configure automatiquement la redirection apres deconnexion vers le tunnel de choix
$url_retour_deconnexion = $url_tunnel.'?choix=1';
if (getDolGlobalString('MAIN_LOGOUT_GOTO_URL', '') !== $url_retour_deconnexion) {
	dolibarr_set_const($db, 'MAIN_LOGOUT_GOTO_URL', $url_retour_deconnexion, 'chaine', 0, '', $conf->entity);
}

$forcer_choix = ((int) GETPOST('choix', 'int') === 1);

// 4. Si l'utilisateur demande explicitement le tunnel (?choix=1), on vide toute session residuelle
if ($forcer_choix && $_SERVER['REQUEST_METHOD'] !== 'POST') {
	unset($_SESSION['dol_login'], $_SESSION['dol_authmode'], $_SESSION['doliclasse_profil']);
	session_write_close();
}

// 4 bis. Si une session est deja ouverte et que l'utilisateur ne demande pas a changer de profil, on la garde intacte
if (!empty($_SESSION['dol_login']) && !$forcer_choix && $_SERVER['REQUEST_METHOD'] !== 'POST') {
	session_write_close();
	$db->close();
	header('Location: '.$url_bureau);
	exit;
}

/**
 * Ouvre officiellement la session Dolibarr pour le profil 'eleve' ou 'enseignant' puis redirige vers le Bureau.
 *
 * @param DoliDB $db         Base Dolibarr
 * @param Conf   $conf       Configuration Dolibarr
 * @param string $role       'eleve' ou 'enseignant'
 * @param string $url_bureau URL du Bureau DoliClasse
 * @param string $url_login  URL de secours en cas d'absence de compte
 * @return void
 */
function doliclasse_connecter_et_rediriger($db, $conf, $role, $url_bureau, $url_login)
{
	$login_cible = doliclasse_assurer_compte_role($db, $conf, $role);
	if ($login_cible === '') {
		$db->close();
		header('Location: '.$url_login);
		exit;
	}

	$_SESSION['dol_login'] = $login_cible;
	$_SESSION['dol_authmode'] = 'dolibarr';
	$_SESSION['dol_entity'] = !empty($conf->entity) ? (int) $conf->entity : 1;
	$_SESSION['doliclasse_profil'] = $role;

	session_write_close();
	$db->close();

	header('Location: '.$url_bureau);
	exit;
}

$config_enseignant = doliclasse_lire_config_enseignant();
$licence_enseignant_active = !empty($config_enseignant['active']);
$erreur_enseignant = '';

// 5. Traitement d'un choix effectue dans le tunnel
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$profil_choisi = strtolower(trim(GETPOST('profil', 'aZ09')));
	$memoriser = !empty($_POST['memoriser']);

	if ($profil_choisi === 'admin') {
		// Securite absolue : aucune connexion automatique en admin, mot de passe obligatoire
		unset($_SESSION['dol_login'], $_SESSION['dol_authmode'], $_SESSION['doliclasse_profil']);
		session_write_close();
		$db->close();
		header('Location: '.$url_login);
		exit;
	}

	if ($profil_choisi === 'eleve') {
		doliclasse_enregistrer_profil_memorise($db, $conf, $memoriser ? 'eleve' : '');
		doliclasse_connecter_et_rediriger($db, $conf, 'eleve', $url_bureau, $url_login);
	}

	if ($profil_choisi === 'enseignant') {
		$mdp_saisi = isset($_POST['mdp_enseignant']) ? (string) $_POST['mdp_enseignant'] : '';
		if (!$licence_enseignant_active) {
			$erreur_enseignant = "Le Mode Enseignant n'est pas activé sur cette clé USB.";
		} elseif (!doliclasse_verifier_mdp_enseignant($mdp_saisi)) {
			$erreur_enseignant = 'Mot de passe Enseignant incorrect.';
		} else {
			doliclasse_connecter_et_rediriger($db, $conf, 'enseignant', $url_bureau, $url_login);
		}
	}
}

// 6. Action optionnelle : reinitialiser le choix memorise sans se connecter tout de suite
if (GETPOST('action', 'aZ09') === 'oublier_choix') {
	doliclasse_enregistrer_profil_memorise($db, $conf, '');
}

$profil_memorise = doliclasse_lire_profil_memorise($db);

// 7. Connexion immediate uniquement pour le profil Eleve memorise (Enseignant exige toujours son mot de passe)
if (!$forcer_choix && $_SERVER['REQUEST_METHOD'] !== 'POST' && $profil_memorise === 'eleve') {
	doliclasse_connecter_et_rediriger($db, $conf, 'eleve', $url_bureau, $url_login);
}

// 8. Affichage du tunnel 5S
$nom_entreprise = getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Entreprise pédagogique');
$url_logo_svg = dol_buildpath('/doliclasse/img/logo_doliclasse.svg', 1);
$url_favicon = dol_buildpath('/doliclasse/img/favicon.ico', 1);
$db->close();
?><!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>DoliClasse Portable — Choisir votre espace</title>
	<link rel="icon" type="image/x-icon" href="<?php echo dol_escape_htmltag($url_favicon); ?>">
	<style>
		* { box-sizing: border-box; }
		body {
			margin: 0;
			min-height: 100vh;
			background: #f5f7fa;
			color: #1f2937;
			font-family: "Segoe UI", Arial, sans-serif;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 28px 20px;
		}
		.dc-tunnel-wrap {
			width: 100%;
			max-width: 1040px;
		}
		.dc-tunnel-header {
			text-align: center;
			margin-bottom: 26px;
		}
		.dc-tunnel-brand {
			display: inline-block;
			padding: 5px 14px;
			border-radius: 999px;
			background: #e9eef5;
			color: #263c5c;
			font-size: 12.5px;
			font-weight: 700;
			letter-spacing: 0.4px;
			margin-bottom: 10px;
		}
		.dc-tunnel-header h1 {
			margin: 0 0 8px 0;
			font-size: 26px;
			font-weight: 700;
			color: #263c5c;
		}
		.dc-tunnel-header p {
			margin: 0;
			font-size: 14.5px;
			color: #5b6b7f;
		}
		.dc-tunnel-grid {
			display: grid;
			grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
			gap: 18px;
		}
		.dc-tunnel-card {
			appearance: none;
			-webkit-appearance: none;
			width: 100%;
			text-align: left;
			font-family: inherit;
			background: #ffffff;
			border: 1px solid #dce2ea;
			border-top: 4px solid #263c5c;
			border-radius: 10px;
			padding: 24px 22px;
			color: #1f2937;
			cursor: pointer;
			display: flex;
			flex-direction: column;
			justify-content: space-between;
			gap: 20px;
			box-shadow: 0 2px 8px rgba(38, 60, 92, 0.06);
			transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
		}
		.dc-tunnel-card:hover {
			transform: translateY(-3px);
			box-shadow: 0 12px 24px rgba(38, 60, 92, 0.12);
			border-color: #263c5c;
		}
		.dc-tunnel-card-admin {
			border-top-color: #64748b;
		}
		.dc-tunnel-card-admin:hover {
			border-color: #475569;
		}
		.dc-tunnel-top {
			display: flex;
			justify-content: space-between;
			align-items: center;
			margin-bottom: 16px;
		}
		.dc-tunnel-icon {
			width: 48px;
			height: 48px;
			border-radius: 10px;
			background: #edf1f7;
			color: #263c5c;
			display: inline-flex;
			align-items: center;
			justify-content: center;
		}
		.dc-tunnel-icon svg {
			width: 24px;
			height: 24px;
			stroke: currentColor;
			fill: none;
			stroke-width: 2;
			stroke-linecap: round;
			stroke-linejoin: round;
		}
		.dc-tunnel-icon-admin {
			background: #f1f5f9;
			color: #475569;
		}
		.dc-tunnel-badge {
			display: inline-block;
			padding: 4px 10px;
			border-radius: 999px;
			font-size: 12px;
			font-weight: 600;
			background: #edf1f7;
			color: #263c5c;
		}
		.dc-tunnel-badge-admin {
			background: #f1f5f9;
			color: #475569;
		}
		.dc-tunnel-card h2 {
			margin: 0 0 8px 0;
			font-size: 18px;
			font-weight: 700;
			color: #1e293b;
		}
		.dc-tunnel-card p {
			margin: 0;
			font-size: 13.5px;
			line-height: 1.5;
			color: #5b6b7f;
		}
		.dc-tunnel-cta {
			display: block;
			text-align: center;
			padding: 11px 14px;
			border-radius: 6px;
			background: #edf1f7;
			color: #263c5c;
			font-size: 13.5px;
			font-weight: 600;
			transition: background 0.15s ease, color 0.15s ease;
		}
		.dc-tunnel-card:hover .dc-tunnel-cta {
			background: #263c5c;
			color: #ffffff;
		}
		.dc-tunnel-cta-admin {
			background: #f1f5f9;
			color: #334155;
		}
		.dc-tunnel-card-admin:hover .dc-tunnel-cta-admin {
			background: #475569;
			color: #ffffff;
		}
		.dc-tunnel-options {
			margin-top: 22px;
			background: #ffffff;
			border: 1px solid #dce2ea;
			border-radius: 10px;
			padding: 16px 20px;
			display: flex;
			justify-content: space-between;
			align-items: center;
			flex-wrap: wrap;
			gap: 12px;
		}
		.dc-tunnel-check {
			display: flex;
			align-items: center;
			gap: 10px;
			font-size: 14px;
			font-weight: 600;
			color: #263c5c;
			cursor: pointer;
		}
		.dc-tunnel-check input[type="checkbox"] {
			width: 17px;
			height: 17px;
			accent-color: #263c5c;
			cursor: pointer;
		}
		.dc-tunnel-hint {
			font-size: 12.5px;
			color: #64748b;
		}
		.dc-tunnel-reset {
			color: #263c5c;
			font-weight: 600;
			text-decoration: underline;
			margin-left: 8px;
		}
		.dc-tunnel-card-static {
                  cursor: default;
          }
          .dc-tunnel-pwd {
                  width: 100%;
                  padding: 10px 12px;
                  margin-top: 12px;
                  border: 1px solid #cbd5e1;
                  border-radius: 6px;
                  font-size: 13.5px;
                  font-family: inherit;
          }
          .dc-tunnel-err {
                  margin-top: 8px;
                  font-size: 12.5px;
                  font-weight: 600;
                  color: #b91c1c;
          }
          button.dc-tunnel-cta {
                  width: 100%;
                  border: 0;
                  font-family: inherit;
                  cursor: pointer;
          }
          .dc-tunnel-footer {
                  text-align: center;
                  margin-top: 18px;
                  font-size: 12.5px;
                  color: #64748b;
                  line-height: 1.5;
          }
  </style>
</head>
<body>
	<div class="dc-tunnel-wrap">
		<div class="dc-tunnel-header">
			<div style="margin-bottom:10px;">
				<img src="<?php echo dol_escape_htmltag($url_logo_svg); ?>" alt="DoliClasse Portable" style="height:56px;width:auto;max-width:100%;">
			</div>
			<span class="dc-tunnel-brand">Entreprise active : <?php echo dol_escape_htmltag($nom_entreprise); ?></span>
			<h1>Choisissez votre espace de travail</h1>
			<p>Sélectionnez votre profil pour ouvrir directement le Bureau DoliClasse adapté à votre usage.</p>
		</div>

		<form method="post" action="<?php echo dol_escape_htmltag($url_tunnel); ?>">
			<div class="dc-tunnel-grid">
				<!-- CARTE 1 : ELEVE -->
				<button type="submit" name="profil" value="eleve" class="dc-tunnel-card">
					<div>
						<div class="dc-tunnel-top">
							<span class="dc-tunnel-icon">
								<svg viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
							</span>
							<span class="dc-tunnel-badge">Accès direct</span>
						</div>
						<h2>Élève</h2>
						<p>Travailler sur le PGI avec le Bureau épuré, charger les fichiers Excel de la classe et bénéficier des tutoriels interactifs activés par défaut.</p>
					</div>
					<span class="dc-tunnel-cta">Ouvrir l'espace Élève &rarr;</span>
				</button>

				<?php if ($licence_enseignant_active) : ?>
                          <!-- CARTE 2 : ENSEIGNANT (VISIBLE UNIQUEMENT APRES ACTIVATION LICENCE RSA) -->
                          <div class="dc-tunnel-card dc-tunnel-card-static">
                                  <div>
                                          <div class="dc-tunnel-top">
                                                  <span class="dc-tunnel-icon">
                                                          <svg viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                                                  </span>
                                                  <span class="dc-tunnel-badge">Mot de passe personnel</span>
                                          </div>
                                          <h2>Enseignant</h2>
                                          <p>Accéder aux outils de préparation : modèle Excel, personnalisation de l'entreprise et import de remplacement.</p>
                                          <input
                                                  type="password"
                                                  name="mdp_enseignant"
                                                  class="dc-tunnel-pwd"
                                                  placeholder="Mot de passe Enseignant"
                                                  autocomplete="current-password"
                                                  onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('btn-profil-enseignant').click();}">
                                          <?php if ($erreur_enseignant !== '') : ?>
                                                  <div class="dc-tunnel-err"><?php echo dol_escape_htmltag($erreur_enseignant); ?></div>
                                          <?php endif; ?>
                                  </div>
                                  <button type="submit" id="btn-profil-enseignant" name="profil" value="enseignant" class="dc-tunnel-cta">Ouvrir l'espace Enseignant &rarr;</button>
                          </div>
                          <?php endif; ?>

                          <!-- CARTE 3 : ADMIN (MOT DE PASSE OBLIGATOIRE) -->
                          <button type="submit" name="profil" value="admin" class="dc-tunnel-card dc-tunnel-card-admin">
                                  <div>
                                          <div class="dc-tunnel-top">
                                                  <span class="dc-tunnel-icon dc-tunnel-icon-admin">
                                                          <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                                  </span>
                                                  <span class="dc-tunnel-badge dc-tunnel-badge-admin">Mot de passe requis</span>
                                          </div>
                                          <h2>Administrateur</h2>
                                          <p>Paramétrage technique complet de Dolibarr (modules, utilisateurs). Connexion manuelle obligatoire — accès réservé à l'administrateur de l'environnement.</p>
                                  </div>
                                  <span class="dc-tunnel-cta dc-tunnel-cta-admin">Aller à l'écran de connexion &rarr;</span>
                          </button>
                  </div>

                  <div class="dc-tunnel-options">
                          <label class="dc-tunnel-check">
                                  <input type="checkbox" name="memoriser" value="1" <?php echo ($profil_memorise === 'eleve') ? 'checked' : ''; ?>>
                                  <span>Ouvrir directement l'espace Élève aux prochains lancements sur cette clé</span>
                          </label>
                          <span class="dc-tunnel-hint">
                                  <?php if ($profil_memorise === 'eleve') : ?>
                                          Mémorisé actuellement : <strong>Élève</strong>
                                          <a class="dc-tunnel-reset" href="<?php echo dol_escape_htmltag($url_tunnel); ?>?choix=1&action=oublier_choix">Ne plus mémoriser</a>
                                  <?php else : ?>
                                          Case décochée : ce choix vous sera proposé à chaque ouverture.
                                  <?php endif; ?>
                          </span>
                  </div>
          </form>

          <div class="dc-tunnel-footer">
                  Pour changer de profil à tout moment, cliquez sur l'icône utilisateur en haut à droite puis sur <strong>Déconnexion</strong>.
                  <?php if (!$licence_enseignant_active) : ?>
                          <br><strong>Vous êtes enseignant ?</strong> Activez le Mode Enseignant depuis le menu <strong>Espace Enseignant</strong> en haut de la fenêtre.
                  <?php endif; ?>
          </div>

			<div class="dc-tunnel-options">
				<label class="dc-tunnel-check">
					<input type="checkbox" name="memoriser" value="1" <?php echo ($profil_memorise !== '') ? 'checked' : ''; ?>>
					<span>Mémoriser mon choix (Élève ou Enseignant) pour les prochaines ouvertures sur cette clé</span>
				</label>
				<span class="dc-tunnel-hint">
					<?php if ($profil_memorise !== '') : ?>
						Mémorisé actuellement : <strong><?php echo ($profil_memorise === 'enseignant') ? 'Enseignant' : 'Élève'; ?></strong>
						<a class="dc-tunnel-reset" href="<?php echo dol_escape_htmltag($url_tunnel); ?>?choix=1&action=oublier_choix">Ne plus mémoriser</a>
					<?php else : ?>
						Case décochée : ce choix vous sera proposé à chaque ouverture.
					<?php endif; ?>
				</span>
			</div>
		</form>

		<div class="dc-tunnel-footer">
			Pour changer de profil à tout moment, cliquez sur l'icône utilisateur en haut à droite puis sur <strong>Déconnexion</strong>.
		</div>
	</div>
</body>
</html>