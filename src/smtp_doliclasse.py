# Copyright (C) 2026 Romain PUCCI
# SPDX-License-Identifier: GPL-3.0-or-later
"""
DoliClasse Portable - Serveur SMTP local de simulation (Mail Catcher hors-ligne)
Intercepte les e-mails envoyes par Dolibarr (PHP mail) et les enregistre dans Emails_Envoyes/
au format HTML lisible en 1 clic, avec extraction des pieces jointes (PDF, etc.).
Licence : GNU GPL v3+
"""

import html
import json
import re
import socket
import threading
import unicodedata
from datetime import datetime
from email import policy
from email.parser import BytesParser
from pathlib import Path
from urllib.parse import quote


def _nettoyer_nom_fichier(nom, defaut="fichier", max_len=60):
    """Rend un nom de fichier ou de dossier compatible Windows sans accents ni caracteres interdits."""
    texte = str(nom or "").strip()
    if not texte:
        return defaut
    texte = unicodedata.normalize("NFKD", texte).encode("ascii", "ignore").decode("ascii")
    texte = re.sub(r'[<>:"/\\|?*\x00-\x1f]+', "_", texte)
    texte = re.sub(r"\s+", "_", texte)
    texte = re.sub(r"_+", "_", texte).strip("._ ")
    if not texte:
        return defaut
    return texte[:max_len]


def _extraire_adresse(ligne):
    """Extrait l'adresse e-mail d'une commande SMTP MAIL FROM:<...> ou RCPT TO:<...>."""
    m = re.search(r"<([^>]*)>", ligne)
    if m:
        return m.group(1).strip()
    if ":" in ligne:
        return ligne.split(":", 1)[1].strip()
    return ""


def _decoder_part(part):
    """Decode proprement le contenu texte ou HTML d'une partie MIME sans jamais lever d'erreur."""
    payload = part.get_payload(decode=True)
    if payload is None:
        brut = part.get_payload()
        return str(brut) if brut is not None else ""
    charset = part.get_content_charset() or "utf-8"
    try:
        return payload.decode(charset, errors="replace")
    except LookupError:
        return payload.decode("utf-8", errors="replace")


def _extraire_corps_html(html_brut):
    """Extrait le contenu interne de <body>...</body> si l'e-mail est une page HTML complete."""
    m = re.search(r"<body[^>]*>(.*?)</body>", html_brut, flags=re.IGNORECASE | re.DOTALL)
    if m:
        return m.group(1).strip()
    return html_brut.strip()


def _sauvegarder_email(brut_bytes, mail_from, rcpt_to, dossier_emails):
    """Analyse le message MIME, extrait les pieces jointes et genere Email.html + l'index."""
    dossier_emails.mkdir(parents=True, exist_ok=True)
    msg = BytesParser(policy=policy.default).parsebytes(brut_bytes)

    def _entete(cle, secours=""):
        try:
            val = msg.get(cle)
            return str(val).strip() if val is not None else secours
        except Exception:
            return secours

    maintenant = datetime.now()
    date_iso = maintenant.strftime("%Y-%m-%d_%Hh%Mm%S")
    date_lisible = maintenant.strftime("%d/%m/%Y à %H:%M:%S")

    expediteur = _entete("From", mail_from or "expediteur@doliclasse.local")
    destinataires = _entete("To", ", ".join(rcpt_to) if rcpt_to else "(non renseigné)")
    copie_cc = _entete("Cc", "")
    objet = _entete("Subject", "(Sans objet)")

    # Creation d'un sous-dossier horodate unique pour l'e-mail et ses pieces jointes
    slug_objet = _nettoyer_nom_fichier(objet, defaut="message", max_len=42)
    nom_dossier = f"{date_iso}_{slug_objet}"
    dossier_msg = dossier_emails / nom_dossier
    suffixe = 2
    while dossier_msg.exists():
        dossier_msg = dossier_emails / f"{nom_dossier}_{suffixe}"
        suffixe += 1
    dossier_msg.mkdir(parents=True, exist_ok=True)

    corps_html = ""
    corps_texte = ""
    pieces_jointes = []

    if msg.is_multipart():
        for part in msg.walk():
            if part.get_content_maintype() == "multipart":
                continue
            disposition = (part.get_content_disposition() or "").lower()
            nom_pj = part.get_filename()
            type_mime = (part.get_content_type() or "").lower()

            if disposition == "attachment" or nom_pj:
                donnees = part.get_payload(decode=True) or b""
                nom_brut = nom_pj or f"piece_jointe_{len(pieces_jointes) + 1}.bin"
                stem = _nettoyer_nom_fichier(Path(nom_brut).stem, defaut="piece_jointe", max_len=60)
                ext = _nettoyer_nom_fichier(Path(nom_brut).suffix.lstrip("."), defaut="bin", max_len=10)
                nom_propre = f"{stem}.{ext}" if ext else stem
                chemin_pj = dossier_msg / nom_propre
                compteur_pj = 2
                while chemin_pj.exists():
                    chemin_pj = dossier_msg / f"{stem}_{compteur_pj}.{ext}"
                    compteur_pj += 1
                chemin_pj.write_bytes(donnees)
                pieces_jointes.append(
                    {
                        "nom": chemin_pj.name,
                        "taille_ko": round(len(donnees) / 1024, 1),
                    }
                )
            elif type_mime == "text/html" and not corps_html:
                corps_html = _decoder_part(part)
            elif type_mime == "text/plain" and not corps_texte:
                corps_texte = _decoder_part(part)
    else:
        type_mime = (msg.get_content_type() or "").lower()
        if type_mime == "text/html":
            corps_html = _decoder_part(msg)
        else:
            corps_texte = _decoder_part(msg)

    if corps_html:
        corps_isole = (
            '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">'
            '<style>body{margin:0;padding:18px 24px;font-family:"Segoe UI",Arial,sans-serif;'
            'font-size:14px;line-height:1.55;color:#1e293b;word-wrap:break-word;}'
            'img{max-width:100%;height:auto;}table{max-width:100%;}</style>'
            f'</head><body>{_extraire_corps_html(corps_html)}</body></html>'
        )
        bloc_corps = (
            '<div class="mail-body-html">'
            '<iframe class="mail-iframe" sandbox="" referrerpolicy="no-referrer" '
            f'srcdoc="{html.escape(corps_isole, quote=True)}" '
            'title="Contenu HTML isolé de l\'e-mail"></iframe>'
            "</div>"
        )
    else:
        texte_propre = html.escape(corps_texte.strip() or "(Message vide)")
        bloc_corps = f'<pre class="mail-body-text">{texte_propre}</pre>'

    # Bloc pieces jointes cliquables (chemins relatifs 100 % portables)
    if pieces_jointes:
        items_pj = []
        for pj in pieces_jointes:
            href_pj = quote(pj["nom"])
            items_pj.append(
                f'<a class="pj-chip" href="./{href_pj}" target="_blank">'
                f'📎 {html.escape(pj["nom"])} <span class="pj-size">({pj["taille_ko"]} Ko)</span></a>'
            )
        bloc_pj = (
            '<div class="pj-section">'
            '<div class="pj-titre">Pièces jointes extraites (cliquez pour ouvrir) :</div>'
            f'<div class="pj-list">{"".join(items_pj)}</div>'
            "</div>"
        )
    else:
        bloc_pj = ""

    ligne_cc = (
        f'<tr><th>Copie (Cc)</th><td>{html.escape(copie_cc)}</td></tr>'
        if copie_cc
        else ""
    )

    page_html = f"""<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data: file:; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none';">
<title>{html.escape(objet)} — Boîte d'envoi DoliClasse</title>
<style>
  body {{
    margin: 0;
    padding: 28px 18px;
    background: #f4f6f9;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1e293b;
  }}
  .mail-iframe {{
    width: 100%;
    min-height: 420px;
    border: 0;
    display: block;
    background: #ffffff;
  }}
  .wrap {{
    max-width: 860px;
    margin: 0 auto;
  }}
  .top-nav {{
    margin-bottom: 14px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
  }}
  .back-link {{
    color: #263c5c;
    font-weight: 600;
    text-decoration: none;
    font-size: 14px;
  }}
  .back-link:hover {{ text-decoration: underline; }}
  .badge {{
    background: #dbeafe;
    color: #1e40af;
    font-size: 12px;
    font-weight: 700;
    padding: 4px 11px;
    border-radius: 999px;
  }}
  .card {{
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 8px 24px rgba(38, 60, 92, 0.08);
    border-top: 5px solid #263c5c;
    overflow: hidden;
  }}
  .header {{
    padding: 22px 28px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
  }}
  .header h1 {{
    margin: 0 0 14px 0;
    font-size: 20px;
    color: #263c5c;
  }}
  table.meta {{
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
  }}
  table.meta th {{
    text-align: left;
    width: 130px;
    padding: 4px 10px 4px 0;
    color: #64748b;
    font-weight: 600;
    vertical-align: top;
  }}
  table.meta td {{
    padding: 4px 0;
    color: #0f172a;
    word-break: break-word;
  }}
  .pj-section {{
    padding: 16px 28px;
    background: #eff6ff;
    border-bottom: 1px solid #bfdbfe;
  }}
  .pj-titre {{
    font-size: 12.5px;
    font-weight: 700;
    color: #1e3a8a;
    margin-bottom: 8px;
  }}
  .pj-list {{
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }}
  .pj-chip {{
    display: inline-block;
    background: #ffffff;
    border: 1px solid #93c5fd;
    color: #1d4ed8;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
  }}
  .pj-chip:hover {{ background: #dbeafe; }}
  .pj-size {{
    color: #64748b;
    font-weight: 400;
    font-size: 12px;
  }}
  .content {{
    padding: 26px 28px;
    line-height: 1.6;
    font-size: 14.5px;
  }}
  .mail-body-text {{
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    white-space: pre-wrap;
    word-wrap: break-word;
    font-size: 14.5px;
    line-height: 1.6;
  }}
  .footer-note {{
    padding: 12px 28px;
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
    font-size: 12px;
    color: #64748b;
  }}
</style>
</head>
<body>
  <div class="wrap">
    <div class="top-nav">
      <a class="back-link" href="../Ouvrir_Boite_Envoi.html">&larr; Retour à la boîte d'envoi DoliClasse</a>
      <span class="badge">Simulation pédagogique · E-mail enregistré hors-ligne</span>
    </div>
    <div class="card">
      <div class="header">
        <h1>{html.escape(objet)}</h1>
        <table class="meta">
          <tr><th>Date d'envoi</th><td>{html.escape(date_lisible)}</td></tr>
          <tr><th>De</th><td>{html.escape(expediteur)}</td></tr>
          <tr><th>À</th><td>{html.escape(destinataires)}</td></tr>
          {ligne_cc}
        </table>
      </div>
      {bloc_pj}
      <div class="content">
        {bloc_corps}
      </div>
      <div class="footer-note">
        E-mail capturé localement par DoliClasse Portable (aucun message n'a été transmis sur Internet).
      </div>
    </div>
  </div>
</body>
</html>
"""
    (dossier_msg / "Email.html").write_text(page_html, encoding="utf-8")

    # Metadonnees pour reconstruire proprement l'index de la boite d'envoi
    meta = {
        "dossier": dossier_msg.name,
        "date_tri": date_iso,
        "date_lisible": date_lisible,
        "expediteur": expediteur,
        "destinataires": destinataires,
        "objet": objet,
        "pieces_jointes": [pj["nom"] for pj in pieces_jointes],
    }
    (dossier_msg / "meta.json").write_text(
        json.dumps(meta, ensure_ascii=False, indent=2),
        encoding="utf-8",
    )

    generer_index_boite_envoi(dossier_emails)
    print(f"[SMTP] E-mail capture dans Emails_Envoyes/{dossier_msg.name}/Email.html ({len(pieces_jointes)} PJ)")


def generer_index_boite_envoi(dossier_emails):
    """Genere ou met a jour Emails_Envoyes/Ouvrir_Boite_Envoi.html listant tous les envois."""
    dossier_emails.mkdir(parents=True, exist_ok=True)
    messages = []
    for meta_path in dossier_emails.glob("*/meta.json"):
        try:
            data = json.loads(meta_path.read_text(encoding="utf-8"))
            if (meta_path.parent / "Email.html").exists():
                messages.append(data)
        except Exception:
            continue

    messages.sort(key=lambda m: m.get("date_tri", ""), reverse=True)

    if messages:
        lignes_html = []
        for m in messages:
            href_mail = f"./{quote(m['dossier'])}/Email.html"
            pjs = m.get("pieces_jointes") or []
            if pjs:
                liens_pj = " ".join(
                    f'<a class="pj-mini" href="./{quote(m["dossier"])}/{quote(nom)}" target="_blank">📎 {html.escape(nom)}</a>'
                    for nom in pjs
                )
            else:
                liens_pj = '<span class="muted">Aucune</span>'

            lignes_html.append(
                "<tr>"
                f'<td class="col-date">{html.escape(m.get("date_lisible", ""))}</td>'
                f'<td>{html.escape(m.get("destinataires", ""))}</td>'
                f'<td><strong><a class="mail-link" href="{href_mail}">{html.escape(m.get("objet", "(Sans objet)"))}</a></strong></td>'
                f"<td>{liens_pj}</td>"
                f'<td class="col-act"><a class="btn-open" href="{href_mail}">Ouvrir</a></td>'
                "</tr>"
            )
        tableau = (
            "<table><thead><tr>"
            "<th>Date</th><th>Destinataire</th><th>Objet</th><th>Pièces jointes</th><th></th>"
            f"</tr></thead><tbody>{''.join(lignes_html)}</tbody></table>"
        )
    else:
        tableau = (
            '<div class="empty">Aucun e-mail envoyé pour le moment. '
            "Envoyez un devis, une commande ou une facture depuis DoliClasse pour le voir apparaître ici.</div>"
        )

    index_html = f"""<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Boîte d'envoi simulée — DoliClasse Portable</title>
<style>
  body {{
    margin: 0;
    padding: 28px 18px;
    background: #f4f6f9;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1e293b;
  }}
  .wrap {{
    max-width: 1080px;
    margin: 0 auto;
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 8px 24px rgba(38, 60, 92, 0.08);
    border-top: 6px solid #263c5c;
    padding: 26px 30px;
  }}
  .top {{
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
  }}
  h1 {{
    margin: 0 0 4px 0;
    font-size: 22px;
    color: #263c5c;
  }}
  .sub {{
    margin: 0;
    font-size: 13.5px;
    color: #64748b;
  }}
  .count {{
    background: #edf1f7;
    color: #263c5c;
    font-weight: 700;
    font-size: 13px;
    padding: 6px 14px;
    border-radius: 999px;
  }}
  table {{
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
  }}
  th {{
    text-align: left;
    padding: 10px 12px;
    background: #f8fafc;
    color: #475569;
    border-bottom: 2px solid #e2e8f0;
  }}
  td {{
    padding: 12px;
    border-bottom: 1px solid #e2e8f0;
    vertical-align: middle;
  }}
  tr:hover td {{ background: #f8fafc; }}
  .col-date {{ white-space: nowrap; color: #475569; }}
  .col-act {{ text-align: right; white-space: nowrap; }}
  .mail-link {{ color: #263c5c; text-decoration: none; }}
  .mail-link:hover {{ color: #3282c8; text-decoration: underline; }}
  .pj-mini {{
    display: inline-block;
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
    border-radius: 6px;
    padding: 2px 8px;
    font-size: 12px;
    text-decoration: none;
    margin: 2px 4px 2px 0;
  }}
  .btn-open {{
    display: inline-block;
    background: #263c5c;
    color: #ffffff;
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 12.5px;
    font-weight: 600;
    text-decoration: none;
  }}
  .btn-open:hover {{ background: #3282c8; }}
  .muted {{ color: #94a3b8; font-size: 12.5px; }}
  .empty {{
    padding: 28px;
    text-align: center;
    color: #64748b;
    background: #f8fafc;
    border-radius: 8px;
    border: 1px dashed #cbd5e1;
  }}
</style>
</head>
<body>
  <div class="wrap">
    <div class="top">
      <div>
        <h1>Boîte d'envoi simulée — DoliClasse Portable</h1>
        <p class="sub">Tous les e-mails envoyés depuis le PGI sont enregistrés ici en local (100 % hors-ligne).</p>
      </div>
      <span class="count">{len(messages)} e-mail(s) enregistré(s)</span>
    </div>
    {tableau}
  </div>
</body>
</html>
"""
    (dossier_emails / "Ouvrir_Boite_Envoi.html").write_text(index_html, encoding="utf-8")


class ServeurSMTPLocal:
    """Mini-serveur SMTP ecouteur sur 127.0.0.1 pour capturer les e-mails de PHP mail()."""

    def __init__(self, port, dossier_emails):
        self.port = int(port)
        self.dossier_emails = Path(dossier_emails)
        self._stop_event = threading.Event()
        self._sock = None
        self._thread = None

    def demarrer(self):
        self.dossier_emails.mkdir(parents=True, exist_ok=True)
        self._sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        self._sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        self._sock.bind(("127.0.0.1", self.port))
        self._sock.listen(5)
        self._sock.settimeout(0.5)
        self._thread = threading.Thread(target=self._boucle_accept, daemon=True)
        self._thread.start()

    def arreter(self):
        self._stop_event.set()
        if self._sock:
            try:
                self._sock.close()
            except OSError:
                pass
            self._sock = None
        if self._thread and self._thread.is_alive():
            self._thread.join(timeout=2)
        self._thread = None

    def _boucle_accept(self):
        while not self._stop_event.is_set():
            try:
                conn, _ = self._sock.accept()
            except socket.timeout:
                continue
            except OSError:
                break
            t = threading.Thread(target=self._gerer_client, args=(conn,), daemon=True)
            t.start()

    def _gerer_client(self, conn):
        conn.settimeout(30)
        mail_from = ""
        rcpt_to = []
        try:
            rfile = conn.makefile("rb")
            conn.sendall(b"220 doliclasse.local ESMTP DoliClasse Simulation\r\n")
            while not self._stop_event.is_set():
                ligne_b = rfile.readline()
                if not ligne_b:
                    break
                ligne = ligne_b.decode("utf-8", errors="replace").strip()
                cmd = ligne.upper()

                if cmd.startswith("EHLO"):
                    conn.sendall(
                        b"250-doliclasse.local\r\n"
                        b"250-SIZE 33554432\r\n"
                        b"250 8BITMIME\r\n"
                    )
                elif cmd.startswith("HELO"):
                    conn.sendall(b"250 doliclasse.local\r\n")
                elif cmd.startswith("MAIL FROM:"):
                    mail_from = _extraire_adresse(ligne)
                    rcpt_to = []
                    conn.sendall(b"250 OK\r\n")
                elif cmd.startswith("RCPT TO:"):
                    dest = _extraire_adresse(ligne)
                    if dest:
                        rcpt_to.append(dest)
                    conn.sendall(b"250 OK\r\n")
                elif cmd == "DATA":
                    conn.sendall(b"354 End data with <CR><LF>.<CR><LF>\r\n")
                    lignes_data = []
                    while True:
                        bloc = rfile.readline()
                        if not bloc:
                            break
                        if bloc in (b".\r\n", b".\n"):
                            break
                        if bloc.startswith(b".."):
                            bloc = bloc[1:]
                        lignes_data.append(bloc)
                    brut = b"".join(lignes_data)
                    try:
                        _sauvegarder_email(brut, mail_from, rcpt_to, self.dossier_emails)
                        conn.sendall(b"250 OK Message enregistre dans Emails_Envoyes\r\n")
                    except Exception as exc:
                        print(f"[ATTENTION] Erreur sauvegarde e-mail SMTP : {exc}")
                        conn.sendall(b"451 Erreur locale d'enregistrement\r\n")
                elif cmd.startswith("RSET"):
                    mail_from = ""
                    rcpt_to = []
                    conn.sendall(b"250 OK\r\n")
                elif cmd.startswith("NOOP"):
                    conn.sendall(b"250 OK\r\n")
                elif cmd.startswith("QUIT"):
                    conn.sendall(b"221 Bye\r\n")
                    break
                else:
                    conn.sendall(b"250 OK\r\n")
        except Exception as exc:
            print(f"[INFO] Connexion SMTP fermee : {exc}")
        finally:
            try:
                conn.close()
            except OSError:
                pass