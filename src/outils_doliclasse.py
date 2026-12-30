# Copyright (C) 2026 Romain PUCCI
# SPDX-License-Identifier: GPL-3.0-or-later
import base64
import ctypes
import hashlib
import hmac
import html as html_lib
import json
import os
import re
import secrets
import shutil
import subprocess
import unicodedata
import zipfile
from datetime import datetime
from pathlib import Path


def _calculer_sha256(chemin):
    """Calcule l'empreinte SHA-256 d'un fichier par blocs de 1 Mo."""
    h = hashlib.sha256()
    with open(chemin, "rb") as f:
        for bloc in iter(lambda: f.read(1024 * 1024), b""):
            h.update(bloc)
    return h.hexdigest()


def _finaliser_zip_atomique(archive_tmp, archive_finale):
    """Force l'ecriture disque (fsync), verifie l'archive (testzip) puis la renomme."""
    try:
        with open(archive_tmp, "rb+") as f:
            f.flush()
            os.fsync(f.fileno())
    except OSError:
        pass

    with zipfile.ZipFile(archive_tmp, "r") as zf_verif:
        fichier_corrompu = zf_verif.testzip()
        if fichier_corrompu is not None:
            raise zipfile.BadZipFile(f"Archive corrompue detectee sur : {fichier_corrompu}")

    archive_tmp.replace(archive_finale)


def generer_dump_sql(mariadb_bin_dir, port_sql, conf_php_path, fichier_sortie):
    """Exporte la base Dolibarr en SQL lisible avant l'arret de MariaDB."""
    bin_dir = Path(mariadb_bin_dir)
    exe_dump = bin_dir / "mariadb-dump.exe"
    if not exe_dump.exists():
        exe_dump = bin_dir / "mysqldump.exe"
    if not exe_dump.exists() or not port_sql:
        return False

    nom_bdd = "dolibarr"
    try:
        conf_txt = Path(conf_php_path).read_text(encoding="utf-8", errors="ignore")
        m = re.search(r"\$dolibarr_main_db_name\s*=\s*['\"]([^'\"]+)['\"]", conf_txt)
        if m:
            nom_bdd = m.group(1).strip()
    except OSError:
        pass

    cmd = [
        str(exe_dump),
        "--single-transaction",
        "--default-character-set=utf8mb4",
        "--host=127.0.0.1",
        f"--port={int(port_sql)}",
        "-u",
        "root",
        nom_bdd,
    ]
    try:
        with open(fichier_sortie, "wb") as out_f:
            res = subprocess.run(
                cmd,
                stdout=out_f,
                stderr=subprocess.PIPE,
                timeout=90,
                creationflags=CREATION_FLAGS,
            )
        if res.returncode == 0 and Path(fichier_sortie).stat().st_size > 0:
            return True
    except Exception as exc:
        print(f"[INFO] Dump SQL ignore ({exc}).")

    try:
        Path(fichier_sortie).unlink(missing_ok=True)
    except OSError:
        pass
    return False

# ==============================================================================
# DOLICLASSE PORTABLE - OUTILS ELEVE & ESPACE ENSEIGNANT (PHASE 2 - 2.3)
# ==============================================================================

CREATION_FLAGS = getattr(subprocess, "CREATE_NO_WINDOW", 0)
PBKDF2_ITERATIONS = 600_000
_DIGEST_INFO_SHA256 = bytes.fromhex("3031300d060960864801650304020105000420")

CLE_PUBLIQUE_RSA_PEM = """-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAsvvKb9birFG+f/1DFrZ/
7ZM317e4Io1F0klf+7ikC6233Sqy8UT93lKyl+VuU9KeGuuSnnJuNCoYGD288a+/
R6Mw6GB/okDqQwyfoF8ERtNitPPcBRrD8pb5xe7YNjtNhL7Kw85QpnSv439cvXCG
MAmTh/t2lAk35PkgwOcV4r3yb0JjW2IIo+obezHv8IPRZlz23UL8lxhLWenKFHWJ
CNPi3PZgNnybmAB118bleGsbvxdALNDYeEZ3f7qvKrRpNK4/lKcTp49XhcAyCkjy
6B3xFB3dlHoX92t0VG5SvSHEtXxo3RYe9j0nwOHdHMc2YKbaiwOuZqfdOuDBRYj3
3wIDAQAB
-----END PUBLIC KEY-----"""


def _lire_tlv(data, pos):
    """Lit un champ ASN.1 DER (Tag, Longueur, Valeur)."""
    tag = data[pos]
    pos += 1
    b = data[pos]
    pos += 1
    if b < 0x80:
        longueur = b
    else:
        nb = b & 0x7F
        longueur = int.from_bytes(data[pos : pos + nb], "big")
        pos += nb
    return tag, data[pos : pos + longueur], pos + longueur


def _extraire_cle_publique_rsa(pem_str):
    """Extrait (n, e, taille_octets) depuis une cle publique RSA au format PEM SPKI."""
    lignes = [l.strip() for l in pem_str.strip().splitlines() if not l.strip().startswith("-----")]
    der = base64.b64decode("".join(lignes))
    tag, spki, _ = _lire_tlv(der, 0)
    if tag != 0x30:
        raise ValueError("Structure PEM invalide.")
    _, _, pos = _lire_tlv(spki, 0)
    tag_bs, bitstring, _ = _lire_tlv(spki, pos)
    if tag_bs != 0x03 or not bitstring or bitstring[0] != 0x00:
        raise ValueError("BitString RSA invalide.")
    tag_rsa, rsa_seq, _ = _lire_tlv(bitstring[1:], 0)
    if tag_rsa != 0x30:
        raise ValueError("Sequence RSAPublicKey invalide.")
    tag_n, n_bytes, pos2 = _lire_tlv(rsa_seq, 0)
    tag_e, e_bytes, _ = _lire_tlv(rsa_seq, pos2)
    if tag_n != 0x02 or tag_e != 0x02:
        raise ValueError("Parametres n/e RSA invalides.")
    n = int.from_bytes(n_bytes, "big")
    e = int.from_bytes(e_bytes, "big")
    return n, e, (n.bit_length() + 7) // 8


_RSA_N, _RSA_E, _RSA_K = _extraire_cle_publique_rsa(CLE_PUBLIQUE_RSA_PEM)


def _b64url_decode(txt):
    """Decode une chaine Base64 URL-safe sans padding."""
    pad = "=" * (-len(txt) % 4)
    return base64.urlsafe_b64decode((txt + pad).encode("ascii"))


def verifier_cle_licence_rsa(cle_brute):
    """Verifie hors-ligne la signature RSA-SHA256 d'une cle DC1.<payload>.<signature>."""
    cle_propre = re.sub(r"\s+", "", str(cle_brute or ""))
    parties = cle_propre.split(".")
    if len(parties) != 3 or parties[0] != "DC1":
        return False, "Format de clé invalide (la clé doit commencer par DC1.)."

    payload_b64, sig_b64 = parties[1], parties[2]
    try:
        sig_bytes = _b64url_decode(sig_b64)
        if len(sig_bytes) != _RSA_K:
            return False, "Signature cryptographique invalide."
        s = int.from_bytes(sig_bytes, "big")
        if s <= 0 or s >= _RSA_N:
            return False, "Signature cryptographique hors bornes."

        bloc_a_signer = f"DC1.{payload_b64}".encode("utf-8")
        digest = hashlib.sha256(bloc_a_signer).digest()
        t = _DIGEST_INFO_SHA256 + digest
        ps_len = _RSA_K - len(t) - 3
        if ps_len < 8:
            return False, "Clé publique incompatible."
        em_attendu = b"\x00\x01" + (b"\xff" * ps_len) + b"\x00" + t
        em_calcule = pow(s, _RSA_E, _RSA_N).to_bytes(_RSA_K, "big")
        if not hmac.compare_digest(em_calcule, em_attendu):
            return False, "Clé d'activation non authentique ou altérée."

        payload = json.loads(_b64url_decode(payload_b64).decode("utf-8"))
        if payload.get("v") != 1:
            return False, "Version de licence non prise en charge."
        email = str(payload.get("e") or "").strip().lower()
        date_em = str(payload.get("d") or "").strip()
        if "@" not in email:
            return False, "Contenu de licence incomplet."
        return True, {"email": email, "date": date_em, "licence": cle_propre}
    except Exception:
        return False, "Impossible de lire cette clé d'activation."


def lire_config_enseignant(config_path):
    """Retourne l'etat d'activation de _systeme/config_enseignant.json apres controle RSA."""
    chemin = Path(config_path)
    if not chemin.exists():
        return {"active": False, "email": "", "date_emission": ""}
    try:
        data = json.loads(chemin.read_text(encoding="utf-8"))
        ok, infos = verifier_cle_licence_rsa(data.get("licence", ""))
        if not ok:
            return {"active": False, "email": "", "date_emission": ""}
        sel_hex = str(data.get("sel_hex") or "")
        hash_hex = str(data.get("hash_hex") or "")
        iterations = int(data.get("iterations") or 0)
        if len(sel_hex) < 32 or len(hash_hex) != 64 or iterations < 100_000:
            return {"active": False, "email": "", "date_emission": ""}
        return {"active": True, "email": infos["email"], "date_emission": infos["date"]}
    except Exception:
        return {"active": False, "email": "", "date_emission": ""}


def activer_config_enseignant(config_path, cle_licence, mot_de_passe, confirmation):
    """Valide la cle RSA et cree _systeme/config_enseignant.json avec un mot de passe PBKDF2."""
    ok_rsa, res_rsa = verifier_cle_licence_rsa(cle_licence)
    if not ok_rsa:
        return {"ok": False, "erreur": res_rsa}

    if not isinstance(mot_de_passe, str) or len(mot_de_passe) < 8 or not mot_de_passe.strip():
        return {"ok": False, "erreur": "Choisissez un mot de passe personnel d'au moins 8 caractères."}
    if mot_de_passe != confirmation:
        return {"ok": False, "erreur": "Les deux mots de passe saisis ne correspondent pas."}

    sel = secrets.token_bytes(16)
    empreinte = hashlib.pbkdf2_hmac(
        "sha256", mot_de_passe.encode("utf-8"), sel, PBKDF2_ITERATIONS
    ).hex()

    contenu = {
        "version": 1,
        "licence": res_rsa["licence"],
        "email": res_rsa["email"],
        "date_emission": res_rsa["date"],
        "date_activation": datetime.now().strftime("%Y-%m-%dT%H:%M:%S"),
        "algo_mdp": "pbkdf2_sha256",
        "iterations": PBKDF2_ITERATIONS,
        "sel_hex": sel.hex(),
        "hash_hex": empreinte,
    }
    chemin = Path(config_path)
    chemin.parent.mkdir(parents=True, exist_ok=True)
    chemin_tmp = chemin.with_suffix(".json.tmp")
    chemin_tmp.write_text(json.dumps(contenu, indent=2, ensure_ascii=False), encoding="utf-8")
    chemin_tmp.replace(chemin)
    return {"ok": True, "email": res_rsa["email"]}


def verifier_mot_de_passe(saisie, config_path):
    """Verifie la licence RSA et le mot de passe personnel PBKDF2-HMAC-SHA256."""
    if not isinstance(saisie, str) or not saisie:
        return False
    chemin = Path(config_path)
    if not chemin.exists():
        return False
    try:
        data = json.loads(chemin.read_text(encoding="utf-8"))
        ok_rsa, _ = verifier_cle_licence_rsa(data.get("licence", ""))
        if not ok_rsa:
            return False
        sel = bytes.fromhex(str(data.get("sel_hex") or ""))
        hash_stocke = str(data.get("hash_hex") or "")
        iterations = int(data.get("iterations") or 0)
        if len(sel) < 16 or len(hash_stocke) != 64 or iterations < 100_000:
            return False
        hash_calcule = hashlib.pbkdf2_hmac(
            "sha256", saisie.encode("utf-8"), sel, iterations
        ).hex()
        return hmac.compare_digest(hash_calcule, hash_stocke)
    except Exception:
        return False


def obtenir_bureau_windows():
    """Recupere le vrai chemin du Bureau Windows (meme si redirige vers OneDrive)."""
    try:
        buf = ctypes.create_unicode_buffer(260)
        # CSIDL_DESKTOPDIRECTORY = 0x0010
        if ctypes.windll.shell32.SHGetFolderPathW(0, 0x0010, 0, 0, buf) == 0 and buf.value:
            chemin = Path(buf.value)
            if chemin.exists():
                return chemin
    except Exception:
        pass

    fallback = Path.home() / "Desktop"
    return fallback if fallback.exists() else None


def nettoyer_nom_fichier(texte):
    """Supprime les accents et caracteres speciaux pour creer un nom de fichier propre."""
    normalise = unicodedata.normalize("NFKD", str(texte).strip())
    sans_accents = normalise.encode("ascii", "ignore").decode("ascii")
    propre = re.sub(r"[^A-Za-z0-9]+", "_", sans_accents).strip("_")
    return propre or "Inconnu"


def infos_snapshot(snapshot_zip):
    """Retourne l'etat actuel de l'Instantane Maitre (existe, date, taille)."""
    if not snapshot_zip.exists():
        return {"existe": False, "date": "Aucun modele enregistre", "taille_mo": "0"}
    stat = snapshot_zip.stat()
    dt = datetime.fromtimestamp(stat.st_mtime).strftime("%d/%m/%Y a %Hh%M")
    taille_mo = f"{stat.st_size / (1024 * 1024):.1f} Mo"
    return {"existe": True, "date": dt, "taille_mo": taille_mo}


def executer_export_eleve(
    nom,
    prenom,
    classe,
    data_sql_dir,
    documents_dir,
    exports_usb_dir,
    emails_dir=None,
    dump_sql_path=None,
    devoir="",
    notifier_cb=None,
):
    """Genere une archive ZIP verifiee (base a froid + dump SQL + PDF + e-mails + SHA-256)."""
    def _notifier(etape, pct, msg):
        if callable(notifier_cb):
            try:
                notifier_cb(etape, pct, msg)
            except Exception:
                pass

    nom_brut = (nom or "").strip()
    prenom_brut = (prenom or "").strip()
    classe_brut = (classe or "").strip()
    devoir_brut = (devoir or "").strip()

    if not nom_brut or not prenom_brut:
        return {"ok": False, "erreur": "Merci de renseigner au minimum votre nom et votre prenom."}

    nom_propre = nettoyer_nom_fichier(nom_brut).upper()[:30]
    prenom_propre = nettoyer_nom_fichier(prenom_brut).capitalize()[:25]
    classe_propre = nettoyer_nom_fichier(classe_brut).upper()[:20] if classe_brut else ""
    devoir_propre = nettoyer_nom_fichier(devoir_brut)[:40] if devoir_brut else ""
    horodatage = datetime.now().strftime("%Y%m%d_%H%M")

    elements_nom = ["DoliClasse", nom_propre, prenom_propre]
    if classe_propre:
        elements_nom.append(classe_propre)
    if devoir_propre:
        elements_nom.append(devoir_propre)
    elements_nom.append(horodatage)
    nom_archive = "_".join(elements_nom) + ".zip"

    exports_usb_dir.mkdir(parents=True, exist_ok=True)
    archive_usb = exports_usb_dir / nom_archive
    archive_tmp = exports_usb_dir / f"{nom_archive}.tmp"
    debut_zip = datetime.now()

    nb_pdf = 0
    nb_fichiers_docs = 0
    liste_pdf = []
    nb_emails = 0
    liste_emails = []
    manifeste_sha256 = []
    dump_inclus = False

    _notifier(3, 45, "Compression de la base de données, des PDF et des e-mails...")

    try:
        with zipfile.ZipFile(archive_tmp, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=1) as zf:
            # 1. Dump SQL portable (si genere avant l'arret de MariaDB)
            if dump_sql_path is not None:
                p_dump = Path(dump_sql_path)
                if p_dump.exists() and p_dump.stat().st_size > 0:
                    zf.write(p_dump, "export_base_dolibarr.sql")
                    manifeste_sha256.append(f"{_calculer_sha256(p_dump)}  export_base_dolibarr.sql")
                    dump_inclus = True

            # 2. Copie a froid integrale de la base Dolibarr
            if data_sql_dir.exists():
                for fichier in data_sql_dir.rglob("*"):
                    if fichier.is_file():
                        rel_sql = fichier.relative_to(data_sql_dir)
                        zf.write(fichier, f"base_donnees_doliclasse/{rel_sql.as_posix()}")

            _notifier(3, 60, "Ajout des pièces PDF, e-mails simulés et empreintes SHA-256...")

            # 3. Pieces justificatives et documents produits par l'eleve
            if documents_dir.exists():
                for fichier in documents_dir.rglob("*"):
                    if fichier.is_file():
                        rel = fichier.relative_to(documents_dir)
                        if fichier.name in (".htaccess", "install.lock"):
                            continue
                        arc_doc = f"documents/{rel.as_posix()}"
                        zf.write(fichier, arc_doc)
                        nb_fichiers_docs += 1
                        if fichier.suffix.lower() == ".pdf":
                            nb_pdf += 1
                            liste_pdf.append(rel.as_posix())
                            manifeste_sha256.append(f"{_calculer_sha256(fichier)}  {arc_doc}")

            # 4. Boite d'envoi simulee (e-mails HTML + pieces jointes PDF)
            if emails_dir is not None:
                emails_path = Path(emails_dir)
                if emails_path.exists():
                    dossiers_mails = sorted(p.parent.name for p in emails_path.glob("*/Email.html"))
                    nb_emails = len(dossiers_mails)
                    liste_emails = dossiers_mails
                    if nb_emails > 0:
                        for fichier in emails_path.rglob("*"):
                            if fichier.is_file():
                                rel_mail = fichier.relative_to(emails_path)
                                arc_mail = f"emails_envoyes/{rel_mail.as_posix()}"
                                zf.write(fichier, arc_mail)
                                manifeste_sha256.append(f"{_calculer_sha256(fichier)}  {arc_mail}")

            resume = (
                "DOLICLASSE PORTABLE - EXPORT DE TRAVAIL ELEVE\n"
                "=============================================\n"
                f"Eleve  : {prenom_brut} {nom_brut}\n"
                f"Classe : {classe_brut or 'Non precisee'}\n"
                f"Devoir : {devoir_brut or 'Non precise'}\n"
                f"Date   : {datetime.now().strftime('%d/%m/%Y a %Hh%M')}\n"
                f"Dump SQL portable inclus        : {'Oui (export_base_dolibarr.sql)' if dump_inclus else 'Non'}\n"
                f"Nombre de pieces PDF incluses   : {nb_pdf}\n"
                f"Nombre total de documents       : {nb_fichiers_docs}\n"
                f"Nombre d'e-mails simules inclus : {nb_emails}\n\n"
                "Contenu de l'archive :\n"
                " - export_base_dolibarr.sql : dump SQL lisible et independant de la version\n"
                " - documents/               : pieces PDF et documents generes dans Dolibarr\n"
                " - emails_envoyes/          : boite d'envoi simulee (ouvrir Ouvrir_Boite_Envoi.html)\n"
                " - base_donnees_doliclasse/ : copie integrale a froid de la base MariaDB\n\n"
                "Pieces PDF trouvees :\n"
            )
            if liste_pdf:
                resume += "\n".join(f" - {p}" for p in sorted(liste_pdf))
            else:
                resume += " (Aucun PDF genere dans Dolibarr pour le moment)"

            resume += "\n\nE-mails simules envoyes :\n"
            if liste_emails:
                resume += "\n".join(f" - {m}" for m in liste_emails)
            else:
                resume += " (Aucun e-mail envoye depuis DoliClasse pour le moment)"

            resume += "\n\nMANIFESTE D'INTEGRITE (SHA-256) :\n"
            if manifeste_sha256:
                resume += "\n".join(sorted(manifeste_sha256))
            else:
                resume += " (Aucun fichier de livrable a empreinter)"

            zf.writestr("LISEZMOI_EXPORT.txt", resume.encode("utf-8"))

        _notifier(3, 74, "Vérification de l'intégrité du fichier ZIP sur la clé USB...")
        _finaliser_zip_atomique(archive_tmp, archive_usb)
    except Exception:
        if archive_tmp.exists():
            try:
                archive_tmp.unlink()
            except OSError:
                pass
        raise

    duree_zip = int((datetime.now() - debut_zip).total_seconds())
    print(f"[EXPORT] Archive verifiee creee en {duree_zip}s : {archive_usb}")

    # 5. Seconde copie automatique sur le Bureau Windows
    _notifier(4, 82, "Copie automatique de l'archive sur le Bureau Windows...")
    chemin_bureau_str = ""
    bureau = obtenir_bureau_windows()
    if bureau:
        try:
            dest_bureau = bureau / nom_archive
            shutil.copy2(archive_usb, dest_bureau)
            chemin_bureau_str = str(dest_bureau)
        except Exception as exc:
            print(f"[INFO] Copie sur le Bureau impossible ({exc}), archive conservee sur la cle USB.")

    return {
        "ok": True,
        "nom_fichier": nom_archive,
        "chemin_usb": str(archive_usb),
        "chemin_bureau": chemin_bureau_str,
        "nb_pdf": nb_pdf,
        "nb_emails": nb_emails,
    }

def construire_snapshot_maitre(data_sql_dir, documents_dir, snapshot_zip):
    """Enregistre a froid data_sql et documents comme Instantane Maitre avec verification ZIP."""
    snapshot_zip.parent.mkdir(parents=True, exist_ok=True)
    archive_tmp = snapshot_zip.with_suffix(".zip.tmp")

    try:
        with zipfile.ZipFile(archive_tmp, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=1) as zf:
            if data_sql_dir.exists():
                for fichier in data_sql_dir.rglob("*"):
                    if fichier.is_file():
                        zf.write(fichier, f"data_sql/{fichier.relative_to(data_sql_dir).as_posix()}")

            if documents_dir.exists():
                for fichier in documents_dir.rglob("*"):
                    if fichier.is_file():
                        zf.write(fichier, f"documents/{fichier.relative_to(documents_dir).as_posix()}")

        _finaliser_zip_atomique(archive_tmp, snapshot_zip)
    except Exception:
        if archive_tmp.exists():
            try:
                archive_tmp.unlink()
            except OSError:
                pass
        raise


def appliquer_snapshot_maitre(snapshot_zip, data_sql_dir, documents_dir, sys_dir):
    """Remplace data_sql et documents par l'Instantane Maitre avec mecanisme de retour arriere."""
    if not snapshot_zip.exists():
        raise FileNotFoundError("Aucun Instantane Maitre trouve dans _systeme/_snapshot_modele.")

    extract_tmp = sys_dir / "_extract_snapshot_tmp"
    secours_sql = sys_dir / "data_sql_avant_reset"
    secours_docs = sys_dir / "documents_avant_reset"

    for dossier in (extract_tmp, secours_sql, secours_docs):
        if dossier.exists():
            shutil.rmtree(dossier, ignore_errors=True)

    extract_tmp.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(snapshot_zip, "r") as zf:
        zf.extractall(extract_tmp)

    nouveau_sql = extract_tmp / "data_sql"
    nouveau_docs = extract_tmp / "documents"
    if not (nouveau_sql / "mysql").exists():
        shutil.rmtree(extract_tmp, ignore_errors=True)
        raise RuntimeError("L'archive Instantane Maitre semble incomplete (dossier data_sql invalide).")

    try:
        if data_sql_dir.exists():
            data_sql_dir.rename(secours_sql)
        if documents_dir.exists():
            documents_dir.rename(secours_docs)

        shutil.move(str(nouveau_sql), str(data_sql_dir))
        if nouveau_docs.exists():
            shutil.move(str(nouveau_docs), str(documents_dir))
        else:
            documents_dir.mkdir(parents=True, exist_ok=True)
    except Exception:
        # Restauration de secours en cas de souci d'ecriture USB
        if data_sql_dir.exists():
            shutil.rmtree(data_sql_dir, ignore_errors=True)
        if documents_dir.exists():
            shutil.rmtree(documents_dir, ignore_errors=True)
        if secours_sql.exists():
            secours_sql.rename(data_sql_dir)
        if secours_docs.exists():
            secours_docs.rename(documents_dir)
        raise
    finally:
        shutil.rmtree(extract_tmp, ignore_errors=True)

    shutil.rmtree(secours_sql, ignore_errors=True)
    shutil.rmtree(secours_docs, ignore_errors=True)

def generer_ecran_export():
    """Page HTML autonome permettant a l'eleve de preparer son dossier de rendu avec suivi en direct."""
    return """<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
  * { box-sizing: border-box; }
  body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f5f7fa;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1f2937;
    padding: 20px;
  }
  .carte {
    background: #ffffff;
    padding: 32px 38px;
    border-radius: 10px;
    border: 1px solid #dce2ea;
    box-shadow: 0 6px 20px rgba(38, 60, 92, 0.08);
    width: 100%;
    max-width: 580px;
    border-top: 5px solid #263c5c;
  }
  h1 { margin: 0 0 8px 0; font-size: 21px; color: #263c5c; }
  .sous-titre { margin: 0 0 20px 0; font-size: 14px; color: #5b6b7f; line-height: 1.5; }
  .grille-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .champ { margin-bottom: 14px; text-align: left; }
  label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; color: #334155; }
  input {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 14px;
    font-family: inherit;
  }
  input:focus { outline: none; border-color: #263c5c; }
  input:disabled { background: #f8fafc; color: #64748b; }
  .actions { display: flex; gap: 10px; margin-top: 18px; flex-wrap: wrap; }
  button {
    border: none;
    border-radius: 6px;
    padding: 11px 18px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
  }
  .btn-primaire { background: #263c5c; color: #ffffff; flex: 1; }
  .btn-primaire:hover { background: #1c2e47; }
  .btn-secondaire { background: #edf1f7; color: #263c5c; }
  .btn-secondaire:hover { background: #dce3ee; }
  button:disabled { opacity: 0.6; cursor: wait; }

  .zone-progression {
    display: none;
    margin-top: 20px;
    padding: 16px 18px;
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
  }
  .chrono-ligne {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    font-size: 12.5px;
    color: #334155;
    margin-bottom: 8px;
  }
  .chrono-badge {
    background: #e2e8f0;
    color: #1e293b;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
    white-space: nowrap;
  }
  .barre-fond {
    width: 100%;
    height: 10px;
    background: #e2e8f0;
    border-radius: 999px;
    overflow: hidden;
    margin-bottom: 12px;
  }
  .barre-remplie {
    width: 8%;
    height: 100%;
    background: linear-gradient(90deg, #263c5c, #3282c8);
    border-radius: 999px;
    transition: width 0.35s ease;
  }
  .etapes {
    list-style: none;
    padding: 0;
    margin: 0 0 12px 0;
  }
  .etape {
    display: flex;
    align-items: center;
    gap: 9px;
    font-size: 13px;
    color: #64748b;
    padding: 4px 0;
  }
  .etape .puce {
    width: 11px;
    height: 11px;
    border-radius: 50%;
    background: #cbd5e1;
    flex-shrink: 0;
  }
  .etape.en-cours { color: #1e293b; font-weight: 600; }
  .etape.en-cours .puce { background: #3282c8; box-shadow: 0 0 0 3px rgba(50, 130, 200, 0.22); }
  .etape.terminee { color: #065f46; }
  .etape.terminee .puce { background: #10b981; }
  .alerte-usb {
    font-size: 12.5px;
    color: #92400e;
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 6px;
    padding: 9px 11px;
    line-height: 1.45;
  }

  .zone-resultat {
    display: none;
    margin-top: 18px;
    padding: 15px;
    border-radius: 8px;
    font-size: 13.5px;
    line-height: 1.55;
  }
  .succes { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
  .erreur { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
  code { background: rgba(0,0,0,0.06); padding: 2px 5px; border-radius: 4px; word-break: break-all; }
</style>
<script>
  let timerChrono = null;
  let debutExport = 0;

  function echapperHtml(txt) {
    return String(txt || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function demarrerChrono() {
    arreterChrono();
    debutExport = Date.now();
    const chronoEl = document.getElementById("exp-chrono");
    if (chronoEl) chronoEl.textContent = "Temps écoulé : 0 s";
    timerChrono = setInterval(function () {
      const sec = Math.floor((Date.now() - debutExport) / 1000);
      if (chronoEl) chronoEl.textContent = "Temps écoulé : " + sec + " s";
    }, 1000);
  }

  function arreterChrono() {
    if (timerChrono) {
      clearInterval(timerChrono);
      timerChrono = null;
    }
  }

  window.dcMajExport = function (numEtape, pourcent, message) {
    const barre = document.getElementById("exp-barre");
    const statut = document.getElementById("exp-statut");
    if (barre && typeof pourcent === "number") {
      barre.style.width = Math.max(5, Math.min(100, pourcent)) + "%";
    }
    if (statut && message) {
      statut.textContent = message;
    }
    for (let i = 1; i <= 4; i++) {
      const el = document.getElementById("exp-step-" + i);
      if (!el) continue;
      el.classList.remove("en-cours", "terminee");
      if (i < numEtape) {
        el.classList.add("terminee");
      } else if (i === numEtape) {
        el.classList.add("en-cours");
      }
    }
  };

  function appelerApi(methode, args, onOk, essai = 0) {
    if (window.pywebview && window.pywebview.api && window.pywebview.api[methode]) {
      window.pywebview.api[methode](...args).then(onOk).catch(err => {
        arreterChrono();
        afficherMessage(false, "Erreur de communication : " + echapperHtml(err));
        setControlesActifs(true);
      });
    } else if (essai < 15) {
      setTimeout(() => appelerApi(methode, args, onOk, essai + 1), 200);
    } else {
      arreterChrono();
      afficherMessage(false, "Impossible de joindre l'application.");
      setControlesActifs(true);
    }
  }

  function setControlesActifs(actifs) {
    document.querySelectorAll("button, input").forEach(el => el.disabled = !actifs);
  }

  function afficherMessage(estSucces, html) {
    const zone = document.getElementById("resultat");
    zone.className = "zone-resultat " + (estSucces ? "succes" : "erreur");
    zone.innerHTML = html;
    zone.style.display = "block";
  }

  function lancerExport() {
    const nom = document.getElementById("nom").value.trim();
    const prenom = document.getElementById("prenom").value.trim();
    const classe = document.getElementById("classe").value.trim();
    const devoir = document.getElementById("devoir").value.trim();

    if (!nom || !prenom || !devoir) {
      afficherMessage(
        false,
        "Merci de renseigner votre <strong>Nom</strong>, votre <strong>Prénom</strong> et le <strong>Nom du devoir</strong>."
      );
      return;
    }

    document.getElementById("resultat").style.display = "none";
    document.getElementById("zone-progression").style.display = "block";
    setControlesActifs(false);
    demarrerChrono();
    window.dcMajExport(1, 8, "Initialisation de la préparation du dossier de rendu...");

    appelerApi("exporter_travail", [nom, prenom, classe, devoir], function(res) {
      arreterChrono();
      setControlesActifs(true);
      if (res && res.ok) {
        window.dcMajExport(5, 100, "Dossier de rendu prêt !");
        let details = "<strong>Votre travail est prêt à être remis !</strong><br>" +
          "Fichier créé : <code>" + echapperHtml(res.nom_fichier) + "</code> (" +
          Number(res.nb_pdf || 0) + " PDF, " + Number(res.nb_emails || 0) + " e-mail(s) simulé(s))<br><br>" +
          "<strong>1. Enregistré sur votre clé USB :</strong><br><code>" + echapperHtml(res.chemin_usb) + "</code>";
        if (res.chemin_bureau) {
          details += "<br><br><strong>2. Copié sur le Bureau de l'ordinateur (prêt à déposer sur Pronote ou Google Drive) :</strong><br><code>" +
            echapperHtml(res.chemin_bureau) + "</code>";
        }
        afficherMessage(true, details);
      } else {
        document.getElementById("zone-progression").style.display = "none";
        afficherMessage(
          false,
          echapperHtml((res && res.erreur) ? res.erreur : "Erreur inconnue pendant la préparation du rendu.")
        );
      }
    });
  }

  function retourDolibarr() {
    setControlesActifs(false);
    appelerApi("retour_dolibarr", [], function() {});
  }
</script>
</head>
<body>
  <div class="carte">
    <h1>Rendre mon travail au professeur</h1>
    <p class="sous-titre">
      Rassemble automatiquement votre base de données, vos documents PDF et vos e-mails simulés dans un seul fichier prêt à déposer sur Pronote ou Google Drive.
    </p>

    <div class="grille-2">
      <div class="champ">
        <label for="nom">Nom de famille *</label>
        <input id="nom" type="text" maxlength="40" placeholder="Ex : DUPONT">
      </div>
      <div class="champ">
        <label for="prenom">Prénom *</label>
        <input id="prenom" type="text" maxlength="40" placeholder="Ex : Camille">
      </div>
    </div>

    <div class="grille-2">
      <div class="champ">
        <label for="classe">Classe (facultatif)</label>
        <input id="classe" type="text" maxlength="30" placeholder="Ex : T AGOrA, 2GATL">
      </div>
      <div class="champ">
        <label for="devoir">Nom du devoir / dossier *</label>
        <input id="devoir" type="text" maxlength="60" placeholder="Ex : Cas_Duval, CCF_E31" onkeydown="if(event.key==='Enter') lancerExport();">
      </div>
    </div>

    <div class="actions">
      <button class="btn-primaire" onclick="lancerExport()">Préparer mon fichier de rendu</button>
      <button class="btn-secondaire" onclick="retourDolibarr()">Retourner sur le PGI</button>
    </div>

    <div id="zone-progression" class="zone-progression">
      <div class="chrono-ligne">
        <span id="exp-statut">Préparation en cours...</span>
        <span class="chrono-badge" id="exp-chrono">Temps écoulé : 0 s</span>
      </div>
      <div class="barre-fond">
        <div class="barre-remplie" id="exp-barre"></div>
      </div>
      <ul class="etapes">
        <li class="etape en-cours" id="exp-step-1"><span class="puce"></span><span>1. Export SQL de la base de données</span></li>
        <li class="etape" id="exp-step-2"><span class="puce"></span><span>2. Mise en pause sécurisée du PGI</span></li>
        <li class="etape" id="exp-step-3"><span class="puce"></span><span>3. Création et vérification de l'archive ZIP</span></li>
        <li class="etape" id="exp-step-4"><span class="puce"></span><span>4. Copie sur le Bureau et redémarrage du PGI</span></li>
      </ul>
      <div class="alerte-usb">
        <strong>Merci de patienter :</strong> ne fermez pas la fenêtre et ne débranchez pas la clé USB (durée habituelle : 20 à 90 secondes selon la clé).
      </div>
    </div>

    <div id="resultat" class="zone-resultat"></div>
  </div>
</body>
</html>"""

def generer_ecran_enseignant(infos_snap, etat_config=None):
    """Page HTML autonome de l'Espace Enseignant (activation RSA 1re fois ou deverrouillage PBKDF2)."""
    etat = etat_config or {"active": False, "email": "", "date_emission": ""}
    est_active = bool(etat.get("active"))
    email_licence = html_lib.escape(str(etat.get("email") or ""))

    if infos_snap["existe"]:
        bloc_info = (
            f"<strong>Situation de départ enregistrée :</strong> le {infos_snap['date']} "
            f"({infos_snap['taille_mo']})"
        )
        btn_reset_attr = ""
    else:
        bloc_info = (
            "<strong>Aucune situation de départ n'est encore enregistrée.</strong><br>"
            "Préparez votre entreprise fictive dans le PGI, puis cliquez sur le bouton bleu ci-dessous."
        )
        btn_reset_attr = "disabled"

    style_activation = "block" if not est_active else "none"
    style_connexion = "block" if est_active else "none"

    html = """<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
  body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f5f7fa;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1f2937;
    padding: 20px;
    box-sizing: border-box;
  }
  .carte {
    background: #ffffff;
    padding: 34px 40px;
    border-radius: 10px;
    border: 1px solid #dce2ea;
    box-shadow: 0 6px 20px rgba(38, 60, 92, 0.08);
    width: 100%;
    max-width: 600px;
    border-top: 5px solid #263c5c;
  }
  h1 { margin: 0 0 8px 0; font-size: 21px; color: #263c5c; }
  .sous-titre { margin: 0 0 20px 0; font-size: 14px; color: #5b6b7f; line-height: 1.5; }
  label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #334155; }
  input, textarea {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 14px;
    font-family: inherit;
    box-sizing: border-box;
    margin-bottom: 14px;
  }
  textarea { resize: vertical; min-height: 82px; font-family: Consolas, monospace; font-size: 12.5px; }
  .badge-licence {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #065f46;
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 13px;
    margin-bottom: 16px;
  }
  .info-snap {
    background: #f8fafc;
    border: 1px solid #dce2ea;
    border-radius: 8px;
    padding: 13px 16px;
    margin-bottom: 18px;
    font-size: 13.5px;
    line-height: 1.5;
  }
  .bloc-action {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 16px;
    margin-bottom: 14px;
  }
  .bloc-action h2 { margin: 0 0 6px 0; font-size: 15.5px; color: #1e293b; }
  .bloc-action p { margin: 0 0 12px 0; font-size: 13.5px; color: #5b6b7f; line-height: 1.45; }
  .actions { display: flex; gap: 10px; flex-wrap: wrap; }
  button {
    border: none;
    border-radius: 6px;
    padding: 10px 16px;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
  }
  .btn-bleu { background: #263c5c; color: #ffffff; }
  .btn-bleu:hover { background: #1c2e47; }
  .btn-danger { background: #dc2626; color: #ffffff; }
  .btn-danger:hover { background: #b91c1c; }
  .btn-gris { background: #edf1f7; color: #263c5c; }
  .btn-gris:hover { background: #dce3ee; }
  button:disabled { opacity: 0.45; cursor: not-allowed; }
  .erreur { color: #b91c1c; font-size: 13.5px; margin-top: 10px; font-weight: 600; }
  .zone-confirm {
    display: none;
    margin-top: 12px;
    padding: 12px;
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 6px;
    font-size: 13px;
  }
</style>
<script>
  let motDePasseValide = "";

  function appelerApi(methode, args, onOk, essai = 0) {
    if (window.pywebview && window.pywebview.api && window.pywebview.api[methode]) {
      window.pywebview.api[methode](...args).then(onOk).catch(err => {
        document.getElementById("msg-erreur").textContent = "Erreur : " + err;
      });
    } else if (essai < 15) {
      setTimeout(() => appelerApi(methode, args, onOk, essai + 1), 200);
    }
  }

  function activerLicence() {
    const cle = document.getElementById("cle-licence").value;
    const mdp1 = document.getElementById("mdp-init-1").value;
    const mdp2 = document.getElementById("mdp-init-2").value;
    const errEl = document.getElementById("msg-erreur-init");
    errEl.textContent = "";
    appelerApi("activer_enseignant", [cle, mdp1, mdp2], function(res) {
      if (res && res.ok) {
        motDePasseValide = mdp1;
        document.getElementById("etape-activation").style.display = "none";
        document.getElementById("etape-outils").style.display = "block";
        const b = document.getElementById("licence-active-txt");
        if (b && res.email) b.textContent = "Mode Enseignant activé pour : " + res.email;
      } else {
        errEl.textContent = (res && res.erreur) || "Activation impossible.";
      }
    });
  }

  function verifierCode() {
    const mdp = document.getElementById("mdp").value;
    document.getElementById("msg-erreur").textContent = "";
    appelerApi("authentifier_prof", [mdp], function(ok) {
      if (ok) {
        motDePasseValide = mdp;
        document.getElementById("etape-connexion").style.display = "none";
        document.getElementById("etape-outils").style.display = "block";
      } else {
        document.getElementById("msg-erreur").textContent = "Mot de passe enseignant incorrect.";
      }
    });
  }

  function afficherConfirm(idZone) {
    document.getElementById("confirm-snap").style.display = "none";
    document.getElementById("confirm-reset").style.display = "none";
    document.getElementById(idZone).style.display = "block";
  }

  function executerSnapshot() {
    document.querySelectorAll("button").forEach(b => b.disabled = true);
    appelerApi("lancer_creation_snapshot", [motDePasseValide], function() {});
  }

  function executerReset() {
    document.querySelectorAll("button").forEach(b => b.disabled = true);
    appelerApi("lancer_reinitialisation", [motDePasseValide], function() {});
  }

  function retourDolibarr() {
    document.querySelectorAll("button").forEach(b => b.disabled = true);
    appelerApi("retour_dolibarr", [], function() {});
  }
</script>
</head>
<body>
  <div class="carte">
    <h1>Espace Enseignant</h1>
    <p class="sous-titre">Déverrouillez les outils pédagogiques sur votre clé USB (situation de départ, remise à zéro, import Excel de remplacement).</p>

    <div id="etape-activation" style="display:__STYLE_ACTIVATION__;">
      <label for="cle-licence">Clé d'activation Enseignant (commence par DC1.)</label>
      <textarea id="cle-licence" placeholder="Collez ici l'intégralité de la clé reçue sur votre adresse professionnelle..."></textarea>

      <label for="mdp-init-1">Créez votre mot de passe personnel (8 caractères minimum)</label>
      <input id="mdp-init-1" type="password" placeholder="Votre mot de passe personnel">

      <label for="mdp-init-2">Confirmez votre mot de passe</label>
      <input id="mdp-init-2" type="password" placeholder="Confirmez le mot de passe" onkeydown="if(event.key==='Enter') activerLicence();">

      <div class="actions">
        <button class="btn-bleu" onclick="activerLicence()">Activer le Mode Enseignant</button>
        <button class="btn-gris" onclick="retourDolibarr()">Retourner sur le PGI</button>
      </div>
      <div id="msg-erreur-init" class="erreur"></div>
    </div>

    <div id="etape-connexion" style="display:__STYLE_CONNEXION__;">
      <div class="badge-licence">Licence activée : <strong>__EMAIL_LICENCE__</strong></div>
      <label for="mdp">Mot de passe Enseignant personnel</label>
      <input id="mdp" type="password" placeholder="Saisissez votre mot de passe personnel" onkeydown="if(event.key==='Enter') verifierCode();">
      <div class="actions">
        <button class="btn-bleu" onclick="verifierCode()">Déverrouiller</button>
        <button class="btn-gris" onclick="retourDolibarr()">Retourner sur le PGI</button>
      </div>
      <div id="msg-erreur" class="erreur"></div>
    </div>

    <div id="etape-outils" style="display:none;">
      <div class="badge-licence" id="licence-active-txt">Mode Enseignant activé : <strong>__EMAIL_LICENCE__</strong></div>
      <div class="info-snap">__BLOC_INFO__</div>

      <div class="bloc-action">
        <h2>1. Enregistrer la situation de départ (sujet vierge)</h2>
        <p>Mémorise l'état actuel de votre entreprise fictive (clients, produits, documents) comme point de départ propre pour vos classes.</p>
        <button class="btn-bleu" onclick="afficherConfirm('confirm-snap')">Enregistrer cet état comme sujet vierge</button>
        <div id="confirm-snap" class="zone-confirm">
          <strong>Confirmer l'enregistrement ?</strong> Cela remplacera la situation de départ précédente (durée : quelques secondes).<br><br>
          <button class="btn-bleu" onclick="executerSnapshot()">Oui, enregistrer</button>
          <button class="btn-gris" onclick="document.getElementById('confirm-snap').style.display='none'">Annuler</button>
        </div>
      </div>

      <div class="bloc-action">
        <h2>2. Remettre la clé à zéro pour un contrôle</h2>
        <p>Efface le travail de l'élève précédent et recharge votre situation de départ vierge (une sauvegarde de secours est conservée automatiquement).</p>
        <button class="btn-danger" __BTN_RESET_ATTR__ onclick="afficherConfirm('confirm-reset')">Remettre la clé à zéro</button>
        <div id="confirm-reset" class="zone-confirm">
          <strong>Attention :</strong> les saisies et PDF actuels de cette clé seront remplacés par le sujet vierge.<br><br>
          <button class="btn-danger" onclick="executerReset()">Oui, remettre à zéro</button>
          <button class="btn-gris" onclick="document.getElementById('confirm-reset').style.display='none'">Annuler</button>
        </div>
      </div>

      <div class="actions" style="margin-top:18px;">
        <button class="btn-gris" onclick="retourDolibarr()">Retourner sur le PGI</button>
      </div>
    </div>
  </div>
</body>
</html>"""

    return (
        html.replace("__BLOC_INFO__", bloc_info)
        .replace("__BTN_RESET_ATTR__", btn_reset_attr)
        .replace("__STYLE_ACTIVATION__", style_activation)
        .replace("__STYLE_CONNEXION__", style_connexion)
        .replace("__EMAIL_LICENCE__", email_licence)
    )

def generer_ecran_retour(titre, message, couleur="#047857"):
    """Ecran de confirmation avec bouton de retour vers le PGI."""
    html = """<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
  body {
    margin: 0;
    height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f5f7fa;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1f2937;
  }
  .carte {
    background: #ffffff;
    padding: 36px 44px;
    border-radius: 10px;
    border: 1px solid #dce2ea;
    box-shadow: 0 6px 20px rgba(38, 60, 92, 0.08);
    text-align: center;
    max-width: 520px;
    border-top: 5px solid __COULEUR__;
  }
  h1 { margin: 0 0 12px 0; font-size: 21px; color: __COULEUR__; }
  p { margin: 0 0 24px 0; font-size: 14.5px; line-height: 1.55; color: #4b5563; }
  button {
    border: none;
    border-radius: 6px;
    padding: 11px 22px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    background: #263c5c;
    color: #ffffff;
  }
  button:hover { background: #1c2e47; }
</style>
<script>
  function retour(essai = 0) {
    if (window.pywebview && window.pywebview.api) {
      window.pywebview.api.retour_dolibarr();
    } else if (essai < 15) {
      setTimeout(() => retour(essai + 1), 200);
    }
  }
</script>
</head>
<body>
  <div class="carte">
    <h1>__TITRE__</h1>
    <p>__MESSAGE__</p>
    <button onclick="retour()">Retourner sur le PGI</button>
  </div>
</body>
</html>"""

    return (
        html.replace("__TITRE__", titre)
        .replace("__MESSAGE__", message)
        .replace("__COULEUR__", couleur)
    )