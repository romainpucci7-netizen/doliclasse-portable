<?php
/*
 * Copyright (C) 2026 Romain PUCCI
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DoliClasse Portable - Gestion des 3 profils (Eleve / Enseignant / Admin) et memorisation USB
 * Licence : GNU GPL v3+
 */

if (!defined('DOLICLASSE_CLE_PUBLIQUE_RSA_PEM')) {
	define(
		'DOLICLASSE_CLE_PUBLIQUE_RSA_PEM',
		"-----BEGIN PUBLIC KEY-----\n"
		."MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAsvvKb9birFG+f/1DFrZ/\n"
		."7ZM317e4Io1F0klf+7ikC6233Sqy8UT93lKyl+VuU9KeGuuSnnJuNCoYGD288a+/\n"
		."R6Mw6GB/okDqQwyfoF8ERtNitPPcBRrD8pb5xe7YNjtNhL7Kw85QpnSv439cvXCG\n"
		."MAmTh/t2lAk35PkgwOcV4r3yb0JjW2IIo+obezHv8IPRZlz23UL8lxhLWenKFHWJ\n"
		."CNPi3PZgNnybmAB118bleGsbvxdALNDYeEZ3f7qvKrRpNK4/lKcTp49XhcAyCkjy\n"
		."6B3xFB3dlHoX92t0VG5SvSHEtXxo3RYe9j0nwOHdHMc2YKbaiwOuZqfdOuDBRYj3\n"
		."3wIDAQAB\n"
		."-----END PUBLIC KEY-----"
	);
}

/**
 * Retourne le chemin vers _systeme/config_enseignant.json depuis le module custom.
 *
 * @return string
 */
function doliclasse_chemin_config_enseignant()
{
	return dirname(__DIR__, 5).'/config_enseignant.json';
}

/**
 * Decode une chaine Base64 URL-safe sans padding.
 *
 * @param string $txt Chaine encodee
 * @return string|false
 */
function doliclasse_b64url_decode($txt)
{
	$str = strtr((string) $txt, '-_', '+/');
	$pad = strlen($str) % 4;
	if ($pad > 0) {
		$str .= str_repeat('=', 4 - $pad);
	}
	return base64_decode($str, true);
}

/**
 * Verifie hors-ligne la signature RSA-SHA256 d'une cle DC1.<payload>.<signature>.
 *
 * @param string $cle_brute Cle d'activation
 * @return array|false Tableau ['email' => string, 'date' => string] ou false
 */
function doliclasse_verifier_cle_licence_rsa($cle_brute)
{
	if (!function_exists('openssl_verify')) {
		return false;
	}
	$cle_propre = preg_replace('/\s+/', '', (string) $cle_brute);
	$parties = explode('.', $cle_propre);
	if (count($parties) !== 3 || $parties[0] !== 'DC1') {
		return false;
	}

	$sig_bytes = doliclasse_b64url_decode($parties[2]);
	$payload_raw = doliclasse_b64url_decode($parties[1]);
	if ($sig_bytes === false || $payload_raw === false || $sig_bytes === '') {
		return false;
	}

	$bloc_a_signer = 'DC1.'.$parties[1];
	$ok_sig = openssl_verify($bloc_a_signer, $sig_bytes, DOLICLASSE_CLE_PUBLIQUE_RSA_PEM, OPENSSL_ALGO_SHA256);
	if ($ok_sig !== 1) {
		return false;
	}

	$payload = json_decode($payload_raw, true);
	if (!is_array($payload) || (int) ($payload['v'] ?? 0) !== 1) {
		return false;
	}
	$email = strtolower(trim((string) ($payload['e'] ?? '')));
	if ($email === '' || strpos($email, '@') === false) {
		return false;
	}

	return array(
		'email' => $email,
		'date' => trim((string) ($payload['d'] ?? '')),
	);
}

/**
 * Lit et controle _systeme/config_enseignant.json (licence RSA + structure PBKDF2).
 *
 * @return array Tableau ['active' => bool, 'email' => string, 'date_emission' => string]
 */
function doliclasse_lire_config_enseignant()
{
	static $cache = null;
	if ($cache !== null) {
		return $cache;
	}

	$vide = array('active' => false, 'email' => '', 'date_emission' => '');
	$chemin = doliclasse_chemin_config_enseignant();
	if (!is_file($chemin) || !is_readable($chemin)) {
		$cache = $vide;
		return $cache;
	}

	$brut = @file_get_contents($chemin);
	$data = is_string($brut) ? json_decode($brut, true) : null;
	if (!is_array($data)) {
		$cache = $vide;
		return $cache;
	}

	$infos_rsa = doliclasse_verifier_cle_licence_rsa((string) ($data['licence'] ?? ''));
	if ($infos_rsa === false) {
		$cache = $vide;
		return $cache;
	}

	$sel_hex = (string) ($data['sel_hex'] ?? '');
	$hash_hex = (string) ($data['hash_hex'] ?? '');
	$iterations = (int) ($data['iterations'] ?? 0);
	if (strlen($sel_hex) < 32 || (strlen($sel_hex) % 2) !== 0 || !ctype_xdigit($sel_hex)) {
		$cache = $vide;
		return $cache;
	}
	if (strlen($hash_hex) !== 64 || !ctype_xdigit($hash_hex) || $iterations < 100000) {
		$cache = $vide;
		return $cache;
	}

	$cache = array(
		'active' => true,
		'email' => $infos_rsa['email'],
		'date_emission' => $infos_rsa['date'],
		'sel_hex' => $sel_hex,
		'hash_hex' => strtolower($hash_hex),
		'iterations' => $iterations,
	);
	return $cache;
}

/**
 * Verifie le mot de passe personnel Enseignant (PBKDF2-HMAC-SHA256) apres controle RSA.
 *
 * @param string $saisie Mot de passe saisi
 * @return bool
 */
function doliclasse_verifier_mdp_enseignant($saisie)
{
	if (!is_string($saisie) || $saisie === '') {
		return false;
	}
	$cfg = doliclasse_lire_config_enseignant();
	if (empty($cfg['active'])) {
		return false;
	}
	$sel_bytes = @hex2bin($cfg['sel_hex']);
	if ($sel_bytes === false || strlen($sel_bytes) < 16) {
		return false;
	}
	$hash_calcule = hash_pbkdf2('sha256', $saisie, $sel_bytes, (int) $cfg['iterations'], 0, false);
	return is_string($hash_calcule) && hash_equals($cfg['hash_hex'], strtolower($hash_calcule));
}

/**
 * Retourne le profil pedagogique courant : 'admin', 'enseignant' ou 'eleve'.
 *
 * @param User|null $user Utilisateur Dolibarr connecte
 * @return string
 */
function doliclasse_get_profil($user)
{
	if (is_object($user) && !empty($user->admin)) {
		return 'admin';
	}

	$cfg = doliclasse_lire_config_enseignant();
	if (!empty($cfg['active'])) {
		if (is_object($user) && strtolower((string) $user->login) === 'enseignant') {
			return 'enseignant';
		}

		if (!empty($_SESSION['doliclasse_profil']) && $_SESSION['doliclasse_profil'] === 'enseignant') {
			return 'enseignant';
		}
	}

	return 'eleve';
}

/**
 * Indique si l'utilisateur courant dispose des outils Enseignant (profil Enseignant ou Admin).
 *
 * @param User|null $user Utilisateur Dolibarr connecte
 * @return bool
 */
function doliclasse_est_enseignant_ou_admin($user)
{
	return in_array(doliclasse_get_profil($user), array('enseignant', 'admin'), true);
}

/**
 * Lit le profil memorise sur la cle USB dans llx_const ('eleve', 'enseignant' ou '').
 *
 * @param DoliDB $db Base Dolibarr
 * @return string
 */
function doliclasse_lire_profil_memorise($db)
{
  $sql = "SELECT value FROM ".$db->prefix()."const"
          ." WHERE name = 'DOLICLASSE_DEFAULT_PROFILE' AND value <> '' ORDER BY entity DESC LIMIT 1";
  $resql = $db->query($sql);
  if ($resql && ($obj = $db->fetch_object($resql))) {
          $val = strtolower(trim((string) $obj->value));
          if (in_array($val, array('eleve', 'enseignant'), true)) {
                  return $val;
          }
  }
  return '';
}

/**
 * Enregistre ou efface le profil memorise dans llx_const (100 % portable sur cle USB).
 * Le profil 'admin' n'est jamais memorise afin de toujours imposer le mot de passe.
 *
 * @param DoliDB $db     Base Dolibarr
 * @param Conf   $conf   Configuration Dolibarr
 * @param string $profil 'eleve', 'enseignant' ou '' pour effacer
 * @return void
 */
function doliclasse_enregistrer_profil_memorise($db, $conf, $profil)
{
  require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

  $val = in_array($profil, array('eleve', 'enseignant'), true) ? $profil : '';
  // Supprime toutes les occurrences (entity 0, 1, ...) pour eviter tout blocage fantome
  $db->query("DELETE FROM ".$db->prefix()."const WHERE name = 'DOLICLASSE_DEFAULT_PROFILE'");
  if ($val !== '') {
          $entity = !empty($conf->entity) ? (int) $conf->entity : 1;
          dolibarr_set_const($db, 'DOLICLASSE_DEFAULT_PROFILE', $val, 'chaine', 0, '', $entity);
  }
}

/**
 * S'assure que le compte non-admin cible ('eleve' ou 'enseignant') existe avec les bons droits.
 * Si le compte n'existe pas encore, il est cree en clonant les droits du compte non-admin de reference.
 *
 * @param DoliDB $db    Base Dolibarr
 * @param Conf   $conf  Configuration Dolibarr
 * @param string $role  'eleve' ou 'enseignant'
 * @return string Login Dolibarr pret a l'emploi, ou chaine vide si impossible
 */
function doliclasse_assurer_compte_role($db, $conf, $role)
{
	$login_cible = ($role === 'enseignant') ? 'enseignant' : 'eleve';

	// 1. Verifie si le compte exact existe deja et est actif (non-admin)
	$sql_ex = "SELECT login FROM ".$db->prefix()."user"
		." WHERE LOWER(login) = '".$db->escape($login_cible)."' AND admin = 0 AND statut = 1 LIMIT 1";
	$res_ex = $db->query($sql_ex);
	if ($res_ex && ($obj_ex = $db->fetch_object($res_ex))) {
		return (string) $obj_ex->login;
	}

	// 2. Recherche un compte non-admin actif existant (ex: Jean) comme modele de droits
	$ref_id = 0;
	$ref_login = '';
	$sql_ref = "SELECT rowid, login FROM ".$db->prefix()."user"
		." WHERE admin = 0 AND statut = 1 ORDER BY rowid ASC LIMIT 1";
	$res_ref = $db->query($sql_ref);
	if ($res_ref && ($obj_ref = $db->fetch_object($res_ref))) {
		$ref_id = (int) $obj_ref->rowid;
		$ref_login = (string) $obj_ref->login;
	}

	// 3. Verifie qu'aucun compte (meme inactif) ne porte deja ce login avant de creer
	$sql_dup = "SELECT rowid FROM ".$db->prefix()."user WHERE LOWER(login) = '".$db->escape($login_cible)."' LIMIT 1";
	$res_dup = $db->query($sql_dup);
	if ($res_dup && $db->num_rows($res_dup) > 0) {
		return $ref_login;
	}

	// 4. Charge un compte SuperAdmin actif pour creer proprement le compte via la classe native User
	$sql_adm = "SELECT rowid FROM ".$db->prefix()."user WHERE admin = 1 AND statut = 1 ORDER BY rowid ASC LIMIT 1";
	$res_adm = $db->query($sql_adm);
	if (!$res_adm || !($obj_adm = $db->fetch_object($res_adm))) {
		return $ref_login;
	}

	require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';

	$u_admin = new User($db);
	if ($u_admin->fetch((int) $obj_adm->rowid) <= 0) {
		return $ref_login;
	}
	if (method_exists($u_admin, 'loadRights')) {
		$u_admin->loadRights();
	} elseif (method_exists($u_admin, 'getrights')) {
		$u_admin->getrights();
	}

	$u_new = new User($db);
	$u_new->login = $login_cible;
	$u_new->firstname = 'Espace';
	$u_new->lastname = ($role === 'enseignant') ? 'Enseignant' : 'Élève';
	$u_new->admin = 0;
	$u_new->statut = 1;
	$u_new->status = 1;
	$u_new->entity = !empty($conf->entity) ? (int) $conf->entity : 1;
	$u_new->pass = 'Dc#'.substr(md5(uniqid((string) mt_rand(), true)), 0, 14);

	$new_id = $u_new->create($u_admin);
	if ($new_id > 0) {
		if ($ref_id > 0) {
			// Clone integralement les permissions et groupes du compte de reference deja valide
			$db->query(
				"INSERT IGNORE INTO ".$db->prefix()."user_rights (entity, fk_user, fk_id)"
				." SELECT entity, ".((int) $new_id).", fk_id FROM ".$db->prefix()."user_rights"
				." WHERE fk_user = ".((int) $ref_id)
			);
			$db->query(
				"INSERT IGNORE INTO ".$db->prefix()."usergroup_user (entity, fk_user, fk_usergroup)"
				." SELECT entity, ".((int) $new_id).", fk_usergroup FROM ".$db->prefix()."usergroup_user"
				." WHERE fk_user = ".((int) $ref_id)
			);
		} else {
			// Repli si aucun compte non-admin n'existait encore : accorde les droits standards
			$u_new->addrights(0, 'all');
		}
		return $login_cible;
	}

	// Repli de securite absolu : retourne le compte non-admin existant (ex: Jean)
	return $ref_login;
}