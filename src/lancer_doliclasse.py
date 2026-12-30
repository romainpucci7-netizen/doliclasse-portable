# Copyright (C) 2026 Romain PUCCI
# SPDX-License-Identifier: GPL-3.0-or-later
import base64
import ctypes
from ctypes import wintypes
import json
import os
import re
import shutil
import socket
import subprocess
import sys
import threading
import time
import unicodedata
import urllib.parse
import urllib.request
import webbrowser
import winreg
import zipfile
from datetime import datetime
from pathlib import Path

import webview
from webview.menu import Menu, MenuAction

import outils_doliclasse as outils
import smtp_doliclasse

# ==============================================================================
# DOLICLASSE PORTABLE - APPLICATION DE BUREAU (PHASE 2 - SOUS-ETAPE 2.3)
# ==============================================================================

# 1. Calcul dynamique de la racine (compatible script Python et futur .exe PyInstaller)
if getattr(sys, "frozen", False):
    RACINE = Path(sys.executable).resolve().parent
else:
    RACINE = Path(__file__).resolve().parent

SYS = RACINE / "_systeme"
APACHE_DIR = SYS / "apache"
PHP_DIR = SYS / "php"
MARIADB_DIR = SYS / "mariadb"
DOLIBARR_HTDOCS = SYS / "dolibarr" / "htdocs"
DOCUMENTS_DIR = SYS / "documents"
DATA_SQL = SYS / "data_sql"
TEMP_DIR = SYS / "temp"
LOGS_DIR = SYS / "logs"
WEBVIEW_DIR = TEMP_DIR / "webview_cache"
SAUVEGARDES_DIR = SYS / "_sauvegardes_auto"
SNAPSHOT_DIR = SYS / "_snapshot_modele"
SNAPSHOT_ZIP = SNAPSHOT_DIR / "snapshot_maitre.zip"
EXPORTS_ELEVE_DIR = RACINE / "Exports_Eleve"
EMAILS_ENVOYES_DIR = RACINE / "Emails_Envoyes"
DOCUMENTS_TELECHARGES_DIR = RACINE / "Documents_Telecharges"
FLAG_SESSION = SAUVEGARDES_DIR / "session_active.flag"
MAX_SAUVEGARDES = 3

# Drapeau Windows pour masquer les fenetres noires des serveurs d'arriere-plan
CREATION_FLAGS = getattr(subprocess, "CREATE_NO_WINDOW", 0)

# Etat partage entre la fenetre graphique et les processus serveurs
ETAT = {
    "window": None,
    "proc_mariadb": None,
    "proc_apache": None,
    "serveur_smtp": None,
    "port_sql": None,
    "port_smtp": None,
    "url_dolibarr": None,
    "url_retour": None,
    "annule": False,
    "session_demarree": False,
    "dolibarr_pret": False,
    "operation_en_cours": False,
    "fermeture_en_cours": False,
    "fermeture_terminee": False,
    "fenetre_prete": threading.Event(),
    "demarrage_fini": threading.Event(),
    "decision_crash_event": threading.Event(),
    "choix_crash": None,
}


def generer_ecran_statut(titre, message, couleur="#1e3a5f", afficher_spinner=True):
    """Genere une page HTML autonome (hors-ligne) pour les ecrans de transition."""
    spinner_html = '<div class="spinner"></div>' if afficher_spinner else ""
    return f"""<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
  body {{
    margin: 0;
    height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f4f6f9;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1f2937;
  }}
  .carte {{
    background: #ffffff;
    padding: 42px 52px;
    border-radius: 14px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
    text-align: center;
    max-width: 520px;
    border-top: 6px solid {couleur};
  }}
  h1 {{
    margin: 0 0 12px 0;
    font-size: 22px;
    color: {couleur};
  }}
  p {{
    margin: 0;
    font-size: 15px;
    line-height: 1.5;
    color: #4b5563;
  }}
  .spinner {{
    width: 44px;
    height: 44px;
    margin: 0 auto 22px auto;
    border: 4px solid #e5e7eb;
    border-top-color: {couleur};
    border-radius: 50%;
    animation: tourner 0.9s linear infinite;
  }}
  @keyframes tourner {{
    to {{ transform: rotate(360deg); }}
  }}
</style>
</head>
<body>
  <div class="carte">
    {spinner_html}
    <h1>{titre}</h1>
    <p>{message}</p>
  </div>
</body>
</html>"""


HTML_CHARGEMENT = """<!DOCTYPE html>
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
    background: #f4f6f9;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1f2937;
    padding: 20px;
  }
  .carte {
    background: #ffffff;
    width: 100%;
    max-width: 580px;
    padding: 34px 40px;
    border-radius: 14px;
    box-shadow: 0 12px 32px rgba(38, 60, 92, 0.10);
    border-top: 6px solid #263c5c;
  }
  .entete {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 18px;
  }
  .embleme {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
  }
  h1 {
    margin: 0 0 3px 0;
    font-size: 21px;
    color: #263c5c;
  }
  .sous-titre {
    margin: 0;
    font-size: 13.5px;
    color: #5b6b7f;
  }
  .chrono-ligne {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12.5px;
    color: #475569;
    margin-bottom: 8px;
  }
  .chrono-badge {
    font-weight: 700;
    color: #263c5c;
    background: #edf1f7;
    padding: 3px 10px;
    border-radius: 999px;
  }
  .barre-fond {
    width: 100%;
    height: 10px;
    background: #e2e8f0;
    border-radius: 999px;
    overflow: hidden;
    margin-bottom: 20px;
  }
  .barre-remplie {
    height: 100%;
    width: 10%;
    background: linear-gradient(90deg, #263c5c, #3282c8);
    border-radius: 999px;
    transition: width 0.5s ease;
  }
  .etapes {
    list-style: none;
    margin: 0 0 20px 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 9px;
  }
  .etape {
    display: flex;
    align-items: center;
    gap: 11px;
    font-size: 13.5px;
    color: #64748b;
    padding: 8px 12px;
    border-radius: 8px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    transition: all 0.25s ease;
  }
  .etape.en-cours {
    color: #1e293b;
    font-weight: 600;
    background: #eff6ff;
    border-color: #93c5fd;
  }
  .etape.ok {
    color: #065f46;
    background: #ecfdf5;
    border-color: #a7f3d0;
  }
  .puce {
    width: 18px;
    height: 18px;
    border-radius: 50%;
    border: 2px solid #cbd5e1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 700;
    flex-shrink: 0;
  }
  .etape.en-cours .puce {
    border-color: #3282c8;
    border-top-color: transparent;
    animation: tourner 0.8s linear infinite;
  }
  .etape.ok .puce {
    border-color: #10b981;
    background: #10b981;
    color: #ffffff;
  }
  .astuce-box {
    background: #f8fafc;
    border-left: 4px solid #3282c8;
    border-radius: 6px;
    padding: 12px 14px;
    font-size: 12.8px;
    line-height: 1.5;
    color: #475569;
  }
  .astuce-titre {
    display: block;
    font-weight: 700;
    color: #263c5c;
    margin-bottom: 3px;
  }
  .watchdog-box {
    display: none;
    margin-top: 14px;
    background: #fffbeb;
    border: 1px solid #fcd34d;
    border-left: 4px solid #d97706;
    border-radius: 6px;
    padding: 11px 14px;
    font-size: 12.5px;
    line-height: 1.5;
    color: #92400e;
  }
  .watchdog-box.visible {
    display: block;
  }
  @keyframes tourner {
    to { transform: rotate(360deg); }
  }
</style>
</head>
<body>
  <div class="carte">
    <div class="entete">
      <svg class="embleme" viewBox="0 0 128 128" aria-hidden="true">
        <rect x="6" y="6" width="116" height="116" rx="28" fill="#263c5c"/>
        <rect x="26" y="28" width="33" height="33" rx="8" fill="#ffffff"/>
        <rect x="26" y="68" width="33" height="33" rx="8" fill="#dce8f5"/>
        <rect x="66" y="68" width="33" height="33" rx="8" fill="#ffffff"/>
        <rect x="69" y="25" width="33" height="33" rx="8" fill="#3282c8"/>
        <circle cx="85.5" cy="41.5" r="5.2" fill="#ffffff"/>
      </svg>
      <div>
        <h1>Démarrage de DoliClasse Portable</h1>
        <p class="sous-titre" id="dc-statut">Préparation de votre environnement PGI hors-ligne...</p>
      </div>
    </div>

    <div class="chrono-ligne">
      <span>Durée habituelle sur clé USB : 20 à 60 secondes</span>
      <span class="chrono-badge" id="dc-chrono">Temps écoulé : 0 s</span>
    </div>
    <div class="barre-fond">
      <div class="barre-remplie" id="dc-barre"></div>
    </div>

    <ul class="etapes">
      <li class="etape en-cours" id="dc-step-1"><span class="puce"></span><span>1. Vérification de la clé USB et préparation des ports locaux</span></li>
      <li class="etape" id="dc-step-2"><span class="puce"></span><span>2. Démarrage de la base de données d'entreprise (MariaDB)</span></li>
      <li class="etape" id="dc-step-3"><span class="puce"></span><span>3. Démarrage du serveur web local (Apache + PHP)</span></li>
      <li class="etape" id="dc-step-4"><span class="puce"></span><span>4. Pré-chauffe du PGI et ouverture de l'espace de travail</span></li>
    </ul>

    <div class="astuce-box">
      <span class="astuce-titre">Pourquoi ce temps de démarrage ?</span>
      <span id="dc-astuce">DoliClasse démarre un véritable serveur d'entreprise complet directement sur votre clé USB, 100 % hors-ligne et sans rien installer sur l'ordinateur.</span>
    </div>

    <div class="watchdog-box" id="dc-watchdog">
      <strong>Cette étape prend plus de temps que prévu :</strong> l'antivirus du poste ou une clé USB lente peuvent ralentir le premier lancement. Si l'étape reste figée plus de 2 minutes, fermez la fenêtre avec la croix <strong>[X]</strong> puis relancez DoliClasse (journal : <code>_systeme\\logs\\lanceur.log</code>).
    </div>
  </div>

  <script>
    (function () {
      var debut = Date.now();
      var dernierProgres = Date.now();
      var chronoEl = document.getElementById('dc-chrono');
      var astuceEl = document.getElementById('dc-astuce');
      var watchdogEl = document.getElementById('dc-watchdog');
      var astuces = [
        "Allumage de la machine à café du service comptable et ouverture des locaux...",
        "DoliClasse démarre un véritable serveur d'entreprise complet sur votre clé USB, 100 % hors-ligne et sans rien installer sur l'ordinateur.",
        "Vérification que personne n'a mélangé les devis brouillons avec les factures validées...",
        "Mise en place des dossiers clients, fournisseurs et du catalogue produits sur le Bureau 5S...",
        "Une fois le PGI ouvert, les fichiers principaux restent en mémoire vive : la navigation devient plus rapide après les premiers clics.",
        "Astuce matériel : une clé USB 3.0 / 3.1 de marque (32 Go) divise généralement le temps d'ouverture par 3 à 5 par rapport à une clé USB 2.0."
      ];
      var idxAstuce = 0;

      setInterval(function () {
        var maintenant = Date.now();
        var sec = Math.floor((maintenant - debut) / 1000);
        if (chronoEl) {
          chronoEl.textContent = "Temps écoulé : " + sec + " s";
        }
        if (watchdogEl && (maintenant - dernierProgres) >= 60000) {
          watchdogEl.classList.add('visible');
        }
      }, 1000);

      setInterval(function () {
        idxAstuce = (idxAstuce + 1) % astuces.length;
        if (astuceEl) {
          astuceEl.textContent = astuces[idxAstuce];
        }
      }, 6000);

      window.dcMajEtape = function (numEtape, pourcent, message) {
        dernierProgres = Date.now();
        if (watchdogEl) {
          watchdogEl.classList.remove('visible');
        }
        var barre = document.getElementById('dc-barre');
        var statut = document.getElementById('dc-statut');
        if (barre) {
          barre.style.width = Math.max(8, Math.min(100, pourcent)) + "%";
        }
        if (statut && message) {
          statut.textContent = message;
        }
        for (var i = 1; i <= 4; i++) {
          var el = document.getElementById('dc-step-' + i);
          if (!el) continue;
          var puce = el.querySelector('.puce');
          el.classList.remove('en-cours', 'ok');
          if (i < numEtape) {
            el.classList.add('ok');
            if (puce) puce.textContent = "✓";
          } else if (i === numEtape) {
            el.classList.add('en-cours');
            if (puce) puce.textContent = "";
          } else {
            if (puce) puce.textContent = "";
          }
        }
      };
    })();
  </script>
</body>
</html>"""

def notifier_etape_demarrage(num_etape, pourcent, message):
    """Met a jour en direct la barre et les etapes de l'ecran de demarrage si actif."""
    win = ETAT.get("window")
    if not win:
        return
    try:
        js_msg = json.dumps(message)
        win.evaluate_js(
            f"if (typeof window.dcMajEtape === 'function') {{ window.dcMajEtape({int(num_etape)}, {int(pourcent)}, {js_msg}); }}"
        )
    except Exception:
        pass


def notifier_etape_export(num_etape, pourcent, message):
    """Met a jour en direct la barre et les etapes de l'ecran d'export eleve si actif."""
    win = ETAT.get("window")
    if not win:
        return
    try:
        js_msg = json.dumps(message)
        win.evaluate_js(
            f"if (typeof window.dcMajExport === 'function') {{ window.dcMajExport({int(num_etape)}, {int(pourcent)}, {js_msg}); }}"
        )
    except Exception:
        pass

HTML_FERMETURE = """<!DOCTYPE html>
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
    background: #f4f6f9;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1f2937;
    padding: 20px;
  }
  .carte {
    background: #ffffff;
    width: 100%;
    max-width: 580px;
    padding: 34px 40px;
    border-radius: 14px;
    box-shadow: 0 12px 32px rgba(180, 83, 9, 0.12);
    border-top: 6px solid #b45309;
  }
  .entete {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 16px;
  }
  .embleme {
    width: 46px;
    height: 46px;
    flex-shrink: 0;
  }
  h1 {
    margin: 0 0 3px 0;
    font-size: 21px;
    color: #b45309;
  }
  .sous-titre {
    margin: 0;
    font-size: 13.5px;
    color: #5b6b7f;
  }
  .alerte-usb {
    background: #fef3c7;
    border: 1px solid #f59e0b;
    color: #92400e;
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 16px;
    text-align: center;
  }
  .chrono-ligne {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12.5px;
    color: #475569;
    margin-bottom: 8px;
  }
  .chrono-badge {
    font-weight: 700;
    color: #92400e;
    background: #fef3c7;
    padding: 3px 10px;
    border-radius: 999px;
  }
  .barre-fond {
    width: 100%;
    height: 10px;
    background: #e2e8f0;
    border-radius: 999px;
    overflow: hidden;
    margin-bottom: 18px;
  }
  .barre-remplie {
    height: 100%;
    width: 18%;
    background: linear-gradient(90deg, #b45309, #f59e0b);
    border-radius: 999px;
    transition: width 0.45s ease;
  }
  .etapes {
    list-style: none;
    margin: 0 0 18px 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 9px;
  }
  .etape {
    display: flex;
    align-items: center;
    gap: 11px;
    font-size: 13.5px;
    color: #64748b;
    padding: 8px 12px;
    border-radius: 8px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    transition: all 0.25s ease;
  }
  .etape.en-cours {
    color: #1e293b;
    font-weight: 600;
    background: #fffbeb;
    border-color: #fcd34d;
  }
  .etape.ok {
    color: #065f46;
    background: #ecfdf5;
    border-color: #a7f3d0;
  }
  .puce {
    width: 18px;
    height: 18px;
    border-radius: 50%;
    border: 2px solid #cbd5e1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 700;
    flex-shrink: 0;
  }
  .etape.en-cours .puce {
    border-color: #d97706;
    border-top-color: transparent;
    animation: tourner 0.8s linear infinite;
  }
  .etape.ok .puce {
    border-color: #10b981;
    background: #10b981;
    color: #ffffff;
  }
  .astuce-box {
    background: #f8fafc;
    border-left: 4px solid #d97706;
    border-radius: 6px;
    padding: 12px 14px;
    font-size: 13px;
    line-height: 1.5;
    color: #475569;
  }
  .astuce-titre {
    display: block;
    font-weight: 700;
    color: #92400e;
    margin-bottom: 3px;
  }
  @keyframes tourner {
    to { transform: rotate(360deg); }
  }
</style>
</head>
<body>
  <div class="carte">
    <div class="entete">
      <svg class="embleme" viewBox="0 0 128 128" aria-hidden="true">
        <rect x="6" y="6" width="116" height="116" rx="28" fill="#263c5c"/>
        <rect x="26" y="28" width="33" height="33" rx="8" fill="#ffffff"/>
        <rect x="26" y="68" width="33" height="33" rx="8" fill="#dce8f5"/>
        <rect x="66" y="68" width="33" height="33" rx="8" fill="#ffffff"/>
        <rect x="69" y="25" width="33" height="33" rx="8" fill="#f59e0b"/>
        <circle cx="85.5" cy="41.5" r="5.2" fill="#ffffff"/>
      </svg>
      <div>
        <h1>Fermeture sécurisée de DoliClasse</h1>
        <p class="sous-titre" id="dc-close-statut">Fermeture des bureaux et sauvegarde de votre travail...</p>
      </div>
    </div>

    <div class="alerte-usb">
      Ne retirez pas encore la clé USB : attendez la disparition complète de cette fenêtre.
    </div>

    <div class="chrono-ligne">
      <span>Fermeture propre et sauvegarde automatique</span>
      <span class="chrono-badge" id="dc-close-chrono">Temps écoulé : 0 s</span>
    </div>
    <div class="barre-fond">
      <div class="barre-remplie" id="dc-close-barre"></div>
    </div>

    <ul class="etapes">
      <li class="etape en-cours" id="dc-close-1"><span class="puce"></span><span>1. Fermeture du serveur web (Apache + PHP)</span></li>
      <li class="etape" id="dc-close-2"><span class="puce"></span><span>2. Rangement propre de la base de données (MariaDB)</span></li>
      <li class="etape" id="dc-close-3"><span class="puce"></span><span>3. Mise au coffre de la sauvegarde automatique sur la clé USB</span></li>
    </ul>

    <div class="astuce-box">
      <span class="astuce-titre">En coulisses pendant le rangement...</span>
      <span id="dc-close-astuce">On range les factures dans les classeurs et on referme l'armoire à archives...</span>
    </div>
  </div>

  <script>
    (function () {
      var debut = Date.now();
      var chronoEl = document.getElementById('dc-close-chrono');
      var astuceEl = document.getElementById('dc-close-astuce');
      var messages = [
        "On range les factures dans les classeurs et on referme l'armoire à archives...",
        "On vérifie que tous les bons de commande sont bien agrafés dans le bon dossier...",
        "On passe un dernier coup de balai 5S sur le bureau avant de quitter le poste...",
        "On met la caisse au coffre-fort et on crée votre copie de secours sur la clé USB...",
        "Dernière vérification avant d'éteindre la lumière du service gestion !"
      ];
      var idx = 0;

      setInterval(function () {
        var sec = Math.floor((Date.now() - debut) / 1000);
        if (chronoEl) {
          chronoEl.textContent = "Temps écoulé : " + sec + " s";
        }
      }, 1000);

      setInterval(function () {
        idx = (idx + 1) % messages.length;
        if (astuceEl) {
          astuceEl.textContent = messages[idx];
        }
      }, 4500);

      window.dcMajFermeture = function (numEtape, pourcent, message) {
        var barre = document.getElementById('dc-close-barre');
        var statut = document.getElementById('dc-close-statut');
        if (barre) {
          barre.style.width = Math.max(10, Math.min(100, pourcent)) + "%";
        }
        if (statut && message) {
          statut.textContent = message;
        }
        for (var i = 1; i <= 3; i++) {
          var el = document.getElementById('dc-close-' + i);
          if (!el) continue;
          var puce = el.querySelector('.puce');
          el.classList.remove('en-cours', 'ok');
          if (i < numEtape) {
            el.classList.add('ok');
            if (puce) puce.textContent = "✓";
          } else if (i === numEtape) {
            el.classList.add('en-cours');
            if (puce) puce.textContent = "";
          } else {
            if (puce) puce.textContent = "";
          }
        }
      };
    })();
  </script>
</body>
</html>"""


def notifier_etape_fermeture(num_etape, pourcent, message):
    """Met a jour en direct la barre et les etapes de l'ecran de fermeture si actif."""
    if not ETAT.get("fermeture_en_cours") or ETAT.get("fermeture_terminee"):
        return
    win = ETAT.get("window")
    if not win:
        return
    try:
        js_msg = json.dumps(message)
        win.evaluate_js(
            f"if (typeof window.dcMajFermeture === 'function') {{ window.dcMajFermeture({int(num_etape)}, {int(pourcent)}, {js_msg}); }}"
        )
    except Exception:
        pass


EXTENSIONS_TELECHARGEMENT_AUTORISEES = frozenset(
    {".pdf", ".xlsx", ".xls", ".csv", ".zip", ".ods", ".odt", ".docx"}
)
MAX_TAILLE_TELECHARGEMENT_OCTETS = 50 * 1024 * 1024  # 50 Mo
MAX_TAILLE_BASE64_CARACTERES = int(MAX_TAILLE_TELECHARGEMENT_OCTETS * 1.4) + 1024


def _url_actuelle_fenetre():
    """Retourne l'URL actuellement chargee dans la fenetre PyWebView (ou chaine vide)."""
    window = ETAT.get("window")
    if not window:
        return ""
    try:
        return (window.get_current_url() or "").strip()
    except Exception:
        return ""


def _url_est_doliclasse_locale(url):
    """Verifie strictement que l'URL appartient au serveur local Dolibarr (127.0.0.1:port_web)."""
    if not url:
        return False
    try:
        parsed = urllib.parse.urlparse(url)
    except Exception:
        return False
    port_web = ETAT.get("port_web")
    if parsed.scheme != "http" or parsed.hostname != "127.0.0.1":
        return False
    if port_web and parsed.port != int(port_web):
        return False
    return True


def _est_ecran_interne(nom_ecran=None):
    """Verifie que la fenetre affiche bien un ecran HTML interne Python (jamais une page http/https)."""
    url = _url_actuelle_fenetre().lower()
    if url.startswith(("http://", "https://")):
        return False
    if nom_ecran is not None:
        return ETAT.get("ecran_interne") == nom_ecran
    return True


def _verifier_webview2_installe():
    """Verifie la presence du runtime Microsoft Edge WebView2 dans le registre Windows."""
    guid = "{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}"
    cles = (
        (winreg.HKEY_LOCAL_MACHINE, rf"SOFTWARE\WOW6432Node\Microsoft\EdgeUpdate\Clients\{guid}"),
        (winreg.HKEY_LOCAL_MACHINE, rf"SOFTWARE\Microsoft\EdgeUpdate\Clients\{guid}"),
        (winreg.HKEY_CURRENT_USER, rf"Software\Microsoft\EdgeUpdate\Clients\{guid}"),
    )
    for ruche, sous_cle in cles:
        try:
            with winreg.OpenKey(ruche, sous_cle) as cle:
                version, _ = winreg.QueryValueEx(cle, "pv")
                if version and str(version).strip() not in ("", "0.0.0.0"):
                    return True
        except OSError:
            continue
    return False


class ApiFenetre:
    """Pont securise permettant aux ecrans internes et au PGI local de piloter Python."""

    def choisir_reprise(self, action):
        if ETAT.get("dolibarr_pret") or not _est_ecran_interne():
            print("[SECURITE] Appel choisir_reprise refuse hors ecran de reprise.")
            return False
        if not isinstance(action, str):
            return False
        print(f"[INFO] Choix recu depuis la fenetre : {action}")
        ETAT["choix_crash"] = action
        ETAT["decision_crash_event"].set()
        return True

    def retour_dolibarr(self):
        url = _url_actuelle_fenetre()
        if url.lower().startswith(("http://", "https://")) and not _url_est_doliclasse_locale(url):
            print("[SECURITE] Appel retour_dolibarr refuse depuis une origine externe.")
            return False
        cible = ETAT["url_retour"] or ETAT["url_dolibarr"]
        if ETAT["window"] and cible:
            ETAT["ecran_interne"] = None
            threading.Timer(0.15, lambda: ETAT["window"].load_url(cible)).start()
        return True

    def exporter_travail(self, nom, prenom, classe, devoir=""):
        if not _est_ecran_interne("export"):
            print("[SECURITE] Appel exporter_travail refuse hors ecran d'export.")
            return {"ok": False, "erreur": "Action non autorisée depuis cette page."}
        if ETAT["operation_en_cours"]:
            return {"ok": False, "erreur": "Une operation technique est deja en cours."}

        if not (nom or "").strip() or not (prenom or "").strip() or not (devoir or "").strip():
            return {
                "ok": False,
                "erreur": "Merci de renseigner votre nom, votre prénom et le nom du devoir.",
            }

        ETAT["operation_en_cours"] = True
        dump_tmp = TEMP_DIR / f"export_dolibarr_{int(time.time())}.sql"
        try:
            notifier_etape_export(1, 12, "Export SQL portable de la base Dolibarr...")
            print("[EXPORT] Generation du dump SQL portable (mariadb-dump)...")
            dump_ok = outils.generer_dump_sql(
                mariadb_bin_dir=MARIADB_DIR / "bin",
                port_sql=ETAT.get("port_sql"),
                conf_php_path=SYS / "dolibarr" / "htdocs" / "conf" / "conf.php",
                fichier_sortie=dump_tmp,
            )

            notifier_etape_export(2, 28, "Mise en pause sécurisée de MariaDB et Apache...")
            print("[EXPORT] Pause rapide des serveurs pour copie a froid de la base...")
            ok_arret = arreter_services(faire_sauvegarde=False)
            if not ok_arret:
                demarrer_serveurs_seuls()
                return {
                    "ok": False,
                    "erreur": "Impossible de mettre la base en pause proprement. Reessayez dans quelques secondes.",
                }

            time.sleep(0.5)
            resultat = outils.executer_export_eleve(
                nom=nom,
                prenom=prenom,
                classe=classe,
                data_sql_dir=DATA_SQL,
                documents_dir=DOCUMENTS_DIR,
                exports_usb_dir=EXPORTS_ELEVE_DIR,
                emails_dir=EMAILS_ENVOYES_DIR,
                dump_sql_path=dump_tmp if dump_ok else None,
                devoir=devoir,
                notifier_cb=notifier_etape_export,
            )

            notifier_etape_export(4, 90, "Redémarrage du PGI (MariaDB + Apache)...")
            print("[EXPORT] Redemarrage des serveurs apres export...")
            url = demarrer_serveurs_seuls()
            if url:
                ETAT["url_retour"] = url
            notifier_etape_export(5, 100, "Dossier de rendu prêt !")
            return resultat
        except Exception as exc:
            print(f"[ERREUR EXPORT] {exc}")
            try:
                if ETAT["proc_mariadb"] is None or ETAT["proc_apache"] is None:
                    url = demarrer_serveurs_seuls()
                    if url:
                        ETAT["url_retour"] = url
            except Exception:
                pass
            return {"ok": False, "erreur": f"Erreur technique pendant l'export : {exc}"}
        finally:
            try:
                dump_tmp.unlink(missing_ok=True)
            except OSError:
                pass
            ETAT["operation_en_cours"] = False

    def activer_enseignant(self, cle_licence, mdp, confirmation):
        if not _est_ecran_interne("prof"):
            print("[SECURITE] Appel activer_enseignant refuse hors Espace Enseignant.")
            return {"ok": False, "erreur": "Action non autorisée depuis cette page."}
        return outils.activer_config_enseignant(
            SYS / "config_enseignant.json", cle_licence, mdp, confirmation
        )

    def authentifier_prof(self, mdp):
        if not _est_ecran_interne("prof"):
            print("[SECURITE] Appel authentifier_prof refuse hors Espace Enseignant.")
            return False
        return outils.verifier_mot_de_passe(mdp, SYS / "config_enseignant.json")

    def lancer_creation_snapshot(self, mdp):
        if not _est_ecran_interne("prof"):
            print("[SECURITE] Appel lancer_creation_snapshot refuse hors Espace Enseignant.")
            return False
        if not outils.verifier_mot_de_passe(mdp, SYS / "config_enseignant.json") or ETAT["operation_en_cours"]:
            return False
        threading.Thread(target=executer_creation_snapshot, daemon=True).start()
        return True

    def lancer_reinitialisation(self, mdp):
        if not _est_ecran_interne("prof"):
            print("[SECURITE] Appel lancer_reinitialisation refuse hors Espace Enseignant.")
            return False
        if not outils.verifier_mot_de_passe(mdp, SYS / "config_enseignant.json") or ETAT["operation_en_cours"]:
            return False
        threading.Thread(target=executer_reinitialisation_cle, daemon=True).start()
        return True

    def ouvrir_lien_externe(self, url):
        """Ouvre un lien http(s) externe dans le navigateur Windows par defaut."""
        if not _url_est_doliclasse_locale(_url_actuelle_fenetre()):
            print("[SECURITE] Appel ouvrir_lien_externe refuse hors PGI local.")
            return False
        if not isinstance(url, str):
            return False
        try:
            parsed = urllib.parse.urlparse(url.strip())
        except Exception:
            return False
        if parsed.scheme not in ("http", "https") or not parsed.netloc:
            print(f"[SECURITE] Schema de lien externe refuse : {url!r}")
            return False
        if parsed.hostname in ("127.0.0.1", "localhost"):
            return False
        try:
            webbrowser.open(url.strip())
            return True
        except Exception as exc:
            print(f"[INFO] Ouverture du navigateur externe impossible : {exc}")
            return False

    def enregistrer_et_ouvrir_document(self, nom_fichier, contenu_b64):
        """Enregistre un document autorise (PDF, Excel, etc.) dans Documents_Telecharges/ et l'ouvre."""
        if not _url_est_doliclasse_locale(_url_actuelle_fenetre()):
            print("[SECURITE] Appel enregistrer_et_ouvrir_document refuse hors PGI local.")
            return {"ok": False, "erreur": "Téléchargement refusé depuis cette origine."}
        try:
            if not isinstance(contenu_b64, str) or len(contenu_b64) > MAX_TAILLE_BASE64_CARACTERES:
                return {"ok": False, "erreur": "Document refusé : taille supérieure à la limite de 50 Mo."}

            DOCUMENTS_TELECHARGES_DIR.mkdir(parents=True, exist_ok=True)
            dossier_base = DOCUMENTS_TELECHARGES_DIR.resolve()

            nom_brut = Path(str(nom_fichier or "document.pdf")).name
            stem_brut = Path(nom_brut).stem
            ext_brut = Path(nom_brut).suffix.lower()

            stem = unicodedata.normalize("NFKD", stem_brut).encode("ascii", "ignore").decode("ascii")
            stem = re.sub(r'[<>:"/\\|?*\x00-\x1f]+', "_", stem).strip("._ ") or "document"
            stem = stem[:120]
            ext = re.sub(r"[^a-z0-9.]+", "", ext_brut)[:12]
            if ext and not ext.startswith("."):
                ext = "." + ext

            if ext not in EXTENSIONS_TELECHARGEMENT_AUTORISEES:
                print(f"[SECURITE] Extension de document bloquee : {ext!r}")
                return {
                    "ok": False,
                    "erreur": f"Type de fichier non autorisé ({ext or 'sans extension'}).",
                }

            donnees = base64.b64decode(contenu_b64, validate=True)
            if not donnees:
                return {"ok": False, "erreur": "Le document téléchargé est vide."}
            if len(donnees) > MAX_TAILLE_TELECHARGEMENT_OCTETS:
                return {"ok": False, "erreur": "Document refusé : taille supérieure à 50 Mo."}

            # Ecrase proprement si disponible ; si le fichier est verrouille (deja ouvert), cree _2, _3...
            chemin_final = (dossier_base / f"{stem}{ext}").resolve()
            compteur = 2
            while True:
                if not chemin_final.is_relative_to(dossier_base):
                    return {"ok": False, "erreur": "Chemin de destination non autorisé."}
                try:
                    chemin_final.write_bytes(donnees)
                    break
                except PermissionError:
                    chemin_final = (dossier_base / f"{stem}_{compteur}{ext}").resolve()
                    compteur += 1
                    if compteur > 50:
                        return {"ok": False, "erreur": "Fichier verrouillé par un autre programme."}

            print(f"[TELECHARGEMENT] Document enregistre : {chemin_final}")
            try:
                os.startfile(str(chemin_final))
            except Exception as exc_open:
                print(f"[INFO] Ouverture automatique impossible ({exc_open}), fichier disponible sur la cle.")

            return {"ok": True, "nom": chemin_final.name, "chemin": str(chemin_final)}
        except Exception as exc:
            print(f"[ERREUR TELECHARGEMENT] {exc}")
            return {"ok": False, "erreur": f"Impossible d'enregistrer le document : {exc}"}


def generer_ecran_crash(date_lisible):
    """Genere l'ecran interactif affiche apres une coupure brutale ou un arrachage USB."""
    return f"""<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
  body {{
    margin: 0;
    height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f4f6f9;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #1f2937;
  }}
  .carte {{
    background: #ffffff;
    padding: 38px 46px;
    border-radius: 14px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    text-align: center;
    max-width: 560px;
    border-top: 6px solid #dc2626;
  }}
  h1 {{
    margin: 0 0 14px 0;
    font-size: 22px;
    color: #b91c1c;
  }}
  p {{
    margin: 0 0 16px 0;
    font-size: 15px;
    line-height: 1.55;
    color: #4b5563;
  }}
  .info-box {{
    background: #fef2f2;
    border: 1px solid #fecaca;
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 24px;
    font-size: 14px;
    color: #7f1d1d;
  }}
  .actions {{
    display: flex;
    gap: 12px;
    justify-content: center;
    flex-wrap: wrap;
  }}
  button {{
    border: none;
    border-radius: 8px;
    padding: 12px 20px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
  }}
  .btn-restaurer {{
    background: #047857;
    color: #ffffff;
  }}
  .btn-restaurer:hover {{
    background: #065f46;
  }}
  .btn-continuer {{
    background: #e5e7eb;
    color: #1f2937;
  }}
  .btn-continuer:hover {{
    background: #d1d5db;
  }}
  button:disabled {{
    opacity: 0.6;
    cursor: wait;
  }}
</style>
<script>
  function envoyerChoix(action, essai = 0) {{
    const statut = document.getElementById('statut-clic');
    if (window.pywebview && window.pywebview.api) {{
      document.querySelectorAll('button').forEach(b => b.disabled = true);
      statut.textContent = "Traitement en cours...";
      window.pywebview.api.choisir_reprise(action).catch(err => {{
        statut.textContent = "Erreur de communication : " + err;
        document.querySelectorAll('button').forEach(b => b.disabled = false);
      }});
    }} else if (essai < 15) {{
      statut.textContent = "Initialisation en cours...";
      setTimeout(() => envoyerChoix(action, essai + 1), 200);
    }} else {{
      statut.textContent = "Impossible de joindre le programme Python.";
    }}
  }}
</script>
</head>
<body>
  <div class="carte">
    <h1>Arret anormal detecte</h1>
    <p>Lors de la derniere utilisation, DoliClasse n'a pas ete ferme correctement (coupure du PC ou cle USB retiree trop tot).</p>
    <div class="info-box">
      Derniere sauvegarde automatique saine disponible :<br>
      <strong>{date_lisible}</strong>
    </div>
    <div class="actions">
      <button class="btn-restaurer" onclick="envoyerChoix('restaurer')">Restaurer la sauvegarde saine (recommande)</button>
      <button class="btn-continuer" onclick="envoyerChoix('continuer')">Continuer sans restaurer</button>
    </div>
    <p id="statut-clic" style="margin-top:16px;font-size:13px;color:#6b7280;"></p>
  </div>
</body>
</html>"""


def lister_sauvegardes():
    """Retourne les archives auto_*.zip valides (et purge automatiquement tout .tmp ou .zip corrompu)."""
    if not SAUVEGARDES_DIR.exists():
        return []

    # 1. Purge des archives temporaires laissees par une sauvegarde interrompue
    for tmp in SAUVEGARDES_DIR.glob("auto_*.zip.tmp"):
        try:
            tmp.unlink()
            print(f"[INFO] Sauvegarde temporaire incomplete purgee : {tmp.name}")
        except OSError:
            pass

    # 2. Controle d'integrite rapide des archives .zip existantes
    valides = []
    for archive in sorted(SAUVEGARDES_DIR.glob("auto_*.zip"), key=lambda p: p.name, reverse=True):
        est_valide = False
        try:
            if archive.stat().st_size > 0 and zipfile.is_zipfile(archive):
                with zipfile.ZipFile(archive, "r") as zf:
                    est_valide = len(zf.namelist()) > 0
        except Exception:
            est_valide = False

        if est_valide:
            valides.append(archive)
        else:
            try:
                archive.unlink()
                print(f"[INFO] Archive de sauvegarde corrompue purgee : {archive.name}")
            except OSError:
                pass

    return valides


def formater_date_sauvegarde(archive_path):
    """Transforme auto_20261128_123045.zip en date lisible 28/11/2026 a 12h30."""
    try:
        brut = archive_path.stem.replace("auto_", "")
        dt = datetime.strptime(brut, "%Y%m%d_%H%M%S")
        return dt.strftime("%d/%m/%Y a %Hh%M")
    except ValueError:
        return archive_path.name


def creer_sauvegarde_auto():
    """Compresse data_sql a froid de facon atomique (.tmp puis .zip) et conserve les 3 dernieres archives."""
    if not (DATA_SQL / "mysql").exists():
        return

    SAUVEGARDES_DIR.mkdir(parents=True, exist_ok=True)
    horodatage = datetime.now().strftime("%Y%m%d_%H%M%S")
    archive_path = SAUVEGARDES_DIR / f"auto_{horodatage}.zip"
    archive_tmp = SAUVEGARDES_DIR / f"auto_{horodatage}.zip.tmp"

    print(f"[SAUVEGARDE] Creation de l'archive automatique {archive_path.name}...")
    debut_zip = time.time()
    try:
        with zipfile.ZipFile(archive_tmp, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=1) as zf:
            for fichier in DATA_SQL.rglob("*"):
                if fichier.is_file():
                    zf.write(fichier, fichier.relative_to(DATA_SQL))
        outils._finaliser_zip_atomique(archive_tmp, archive_path)
    except Exception:
        if archive_tmp.exists():
            try:
                archive_tmp.unlink()
            except OSError:
                pass
        raise

    duree_zip = int(time.time() - debut_zip)
    print(f"[OK] Sauvegarde enregistree : {archive_path.name} (en {duree_zip}s)")

    # Rotation : suppression des archives au-dela de MAX_SAUVEGARDES
    archives = lister_sauvegardes()
    for ancienne in archives[MAX_SAUVEGARDES:]:
        try:
            ancienne.unlink()
            print(f"[INFO] Ancienne sauvegarde purgee : {ancienne.name}")
        except OSError:
            pass


def restaurer_sauvegarde(archive_path):
    """Restaure data_sql depuis une archive ZIP de facon securisee."""
    dossier_secours = SYS / "data_sql_avant_restauration"
    if dossier_secours.exists():
        shutil.rmtree(dossier_secours)

    if DATA_SQL.exists():
        DATA_SQL.rename(dossier_secours)

    try:
        DATA_SQL.mkdir(parents=True, exist_ok=True)
        with zipfile.ZipFile(archive_path, "r") as zf:
            zf.extractall(DATA_SQL)
    except Exception:
        if DATA_SQL.exists():
            shutil.rmtree(DATA_SQL, ignore_errors=True)
        if dossier_secours.exists():
            dossier_secours.rename(DATA_SQL)
        raise
    else:
        if dossier_secours.exists():
            shutil.rmtree(dossier_secours, ignore_errors=True)


def verifier_environnement():
    """Verifie que tous les moteurs indispensables sont bien presents."""
    fichiers_requis = [
        APACHE_DIR / "bin" / "httpd.exe",
        APACHE_DIR / "conf" / "mime.types",
        PHP_DIR / "php.exe",
        PHP_DIR / "php8apache2_4.dll",
        MARIADB_DIR / "bin" / "mariadbd.exe",
        MARIADB_DIR / "bin" / "mariadb-install-db.exe",
        MARIADB_DIR / "bin" / "mariadb-admin.exe",
        DOLIBARR_HTDOCS / "index.php",
    ]
    manquants = [str(f) for f in fichiers_requis if not f.exists()]
    if manquants:
        raise FileNotFoundError("Fichiers manquants sur la cle USB : " + ", ".join(manquants))

    for dossier in (DATA_SQL, TEMP_DIR, LOGS_DIR, WEBVIEW_DIR, SAUVEGARDES_DIR):
        dossier.mkdir(parents=True, exist_ok=True)


def trouver_port_libre(debut, fin):
    """Trouve le premier port disponible sur la boucle locale 127.0.0.1."""
    for port in range(debut, fin + 1):
        with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
            try:
                s.bind(("127.0.0.1", port))
                return port
            except OSError:
                continue
    raise RuntimeError(f"Aucun port libre trouve entre {debut} et {fin}.")


def attendre_port_ouvert(port, processus, timeout=60):
    """Attend qu'un serveur reponde sur 127.0.0.1 ou s'interrompt en cas d'annulation."""
    debut = time.time()
    while time.time() - debut < timeout:
        if ETAT["annule"]:
            return False
        if processus.poll() is not None:
            return False
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=0.5):
                return True
        except OSError:
            time.sleep(0.5)
    return False


def initialiser_mariadb_si_vide():
    """Initialise les tables systeme MariaDB si la base est vide."""
    if (DATA_SQL / "mysql").exists():
        return

    cmd = [
        str(MARIADB_DIR / "bin" / "mariadb-install-db.exe"),
        f"--datadir={DATA_SQL}",
    ]
    resultat = subprocess.run(
        cmd,
        capture_output=True,
        text=True,
        creationflags=CREATION_FLAGS,
    )
    if resultat.returncode != 0:
        raise RuntimeError(f"Echec initialisation MariaDB : {resultat.stderr}")

    my_ini_genere = DATA_SQL / "my.ini"
    if my_ini_genere.exists():
        my_ini_genere.unlink()


def generer_php_ini(port_smtp=2525):
    """Genere un fichier php.ini dynamique adapte a la lettre actuelle de la cle et au port SMTP local."""
    contenu = f"""[PHP]
engine = On
short_open_tag = Off
max_execution_time = 120
max_input_time = 120
memory_limit = 256M
realpath_cache_size = 8192K
realpath_cache_ttl = 3600
error_reporting = E_ALL & ~E_DEPRECATED
display_errors = Off
log_errors = On
error_log = "{LOGS_DIR.as_posix()}/php_errors.log"
post_max_size = 32M
upload_max_filesize = 32M
upload_tmp_dir = "{TEMP_DIR.as_posix()}"
sys_temp_dir = "{TEMP_DIR.as_posix()}"
extension_dir = "{(PHP_DIR / 'ext').as_posix()}"

extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=mysqli
extension=openssl
extension=pdo_mysql
extension=zip
zend_extension="{(PHP_DIR / 'ext' / 'php_opcache.dll').as_posix()}"

[opcache]
opcache.enable = 1
opcache.memory_consumption = 128
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 10000
opcache.revalidate_freq = 120
opcache.save_comments = 1

[Date]
date.timezone = "Europe/Paris"

[Session]
session.save_handler = files
session.save_path = "{TEMP_DIR.as_posix()}"

[mail function]
SMTP = 127.0.0.1
smtp_port = {int(port_smtp)}
sendmail_from = ne-pas-repondre@doliclasse.local
"""
    (PHP_DIR / "php.ini").write_text(contenu, encoding="utf-8")


def generer_httpd_conf(port_web, port_sql):
    """Genere le fichier de configuration Apache dynamique sur 127.0.0.1 (optimise USB + anti-pages blanches)."""
    conf_path = APACHE_DIR / "conf" / "httpd_doliclasse.conf"
    contenu = f"""ServerRoot "{APACHE_DIR.as_posix()}"
Listen 127.0.0.1:{port_web}
ServerName 127.0.0.1:{port_web}

# Reglages Windows (mpm_winnt) : pile 8 Mo anti-pages blanches Dolibarr/PHP 8.2 et 16 threads adaptes USB
<IfModule mpm_winnt.c>
    ThreadsPerChild 16
    ThreadStackSize 8388608
    MaxConnectionsPerChild 0
</IfModule>

KeepAlive On
MaxKeepAliveRequests 100
KeepAliveTimeout 5
HostnameLookups Off

LoadModule access_compat_module modules/mod_access_compat.so
LoadModule alias_module modules/mod_alias.so
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule dir_module modules/mod_dir.so
LoadModule env_module modules/mod_env.so
LoadModule headers_module modules/mod_headers.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule mime_module modules/mod_mime.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule setenvif_module modules/mod_setenvif.so

SetEnv DOLICLASSE_DB_PORT {port_sql}

LoadModule php_module "{(PHP_DIR / 'php8apache2_4.dll').as_posix()}"
PHPIniDir "{PHP_DIR.as_posix()}"

<IfModule mime_module>
    TypesConfig conf/mime.types
    AddType application/x-httpd-php .php
</IfModule>

<IfModule dir_module>
    DirectoryIndex index.php index.html
</IfModule>

EnableSendfile Off
EnableMMAP Off

DocumentRoot "{DOLIBARR_HTDOCS.as_posix()}"
<Directory "{DOLIBARR_HTDOCS.as_posix()}">
    Options Indexes FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>

PidFile "{LOGS_DIR.as_posix()}/httpd.pid"
ErrorLog "{LOGS_DIR.as_posix()}/apache_error.log"
LogLevel warn
"""
    conf_path.write_text(contenu, encoding="utf-8")
    return conf_path


def arreter_services(faire_sauvegarde=True):
    """Arrete proprement le serveur SMTP simule, Apache puis MariaDB."""
    print("[ARRET] Fermeture des services en cours...")
    arret_propre_global = True

    serveur_smtp = ETAT.get("serveur_smtp")
    if serveur_smtp:
        try:
            serveur_smtp.arreter()
            print("[OK] Serveur SMTP de simulation arrete.")
        except Exception:
            pass
    ETAT["serveur_smtp"] = None
    ETAT["port_smtp"] = None

    notifier_etape_fermeture(1, 20, "Fermeture du serveur web local...")
    proc_apache = ETAT["proc_apache"]
    if proc_apache and proc_apache.poll() is None:
        subprocess.run(
            ["taskkill", "/F", "/T", "/PID", str(proc_apache.pid)],
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            creationflags=CREATION_FLAGS,
        )
        print("[OK] Serveur Web Apache arrete.")
    ETAT["proc_apache"] = None

    notifier_etape_fermeture(2, 48, "Enregistrement sécurisé de la base de données MariaDB...")
    proc_mariadb = ETAT["proc_mariadb"]
    port_sql = ETAT["port_sql"]
    if proc_mariadb and proc_mariadb.poll() is None:
        print("[ARRET] Fermeture gracieuse de MariaDB...")
        ordre_envoye = False
        if port_sql:
            try:
                res = subprocess.run(
                    [
                        str(MARIADB_DIR / "bin" / "mariadb-admin.exe"),
                        "--host=127.0.0.1",
                        f"--port={port_sql}",
                        "-u",
                        "root",
                        "shutdown",
                    ],
                    capture_output=True,
                    text=True,
                    timeout=20,
                    creationflags=CREATION_FLAGS,
                )
                if res.returncode == 0:
                    ordre_envoye = True
            except subprocess.TimeoutExpired:
                pass

        if not ordre_envoye:
            proc_mariadb.terminate()
            try:
                proc_mariadb.wait(timeout=10)
            except subprocess.TimeoutExpired:
                proc_mariadb.kill()
            arret_propre_global = False
            print("[INFO] MariaDB ferme directement.")
        else:
            debut_arret = time.time()
            arret_propre = False
            while time.time() - debut_arret < 180:
                if proc_mariadb.poll() is not None:
                    arret_propre = True
                    break
                time.sleep(0.5)
            duree = int(time.time() - debut_arret)
            if arret_propre:
                print(f"[OK] Base de donnees MariaDB arretee proprement en {duree}s.")
                # Regle 2 : MariaDB est sain, on efface le drapeau AVANT le .zip (zero faux positif)
                if FLAG_SESSION.exists():
                    try:
                        FLAG_SESSION.unlink()
                        print("[OK] Drapeau de session efface (fermeture saine).")
                    except OSError:
                        pass
                # Regle 1 : On ne compresse la base que si Dolibarr s'est reellement ouvert
                if faire_sauvegarde and ETAT["session_demarree"] and ETAT["dolibarr_pret"]:
                    notifier_etape_fermeture(3, 76, "Création de la copie de secours sur la clé USB...")
                    time.sleep(0.3)
                    try:
                        creer_sauvegarde_auto()
                    except Exception as exc:
                        print(f"[ATTENTION] Echec de la sauvegarde automatique : {exc}")
                elif faire_sauvegarde and ETAT["session_demarree"] and not ETAT["dolibarr_pret"]:
                    print("[INFO] Sauvegarde automatique ignoree (Dolibarr n'avait pas encore demarre).")
                notifier_etape_fermeture(4, 100, "Tout est rangé ! Fermeture de la fenêtre...")
                ETAT["session_demarree"] = False
                ETAT["dolibarr_pret"] = False
            else:
                proc_mariadb.terminate()
                arret_propre_global = False
                print("[ATTENTION] Arret force de MariaDB apres 180s (drapeau conserve).")

    ETAT["proc_mariadb"] = None
    ETAT["dolibarr_pret"] = False
    print("[FIN] Tous les services sont arretes.")
    return arret_propre_global


class _JOBOBJECT_BASIC_LIMIT_INFORMATION(ctypes.Structure):
    _fields_ = [
        ("PerProcessUserTimeLimit", ctypes.c_int64),
        ("PerJobUserTimeLimit", ctypes.c_int64),
        ("LimitFlags", wintypes.DWORD),
        ("MinimumWorkingSetSize", ctypes.c_size_t),
        ("MaximumWorkingSetSize", ctypes.c_size_t),
        ("ActiveProcessLimit", wintypes.DWORD),
        ("Affinity", ctypes.c_size_t),
        ("PriorityClass", wintypes.DWORD),
        ("SchedulingClass", wintypes.DWORD),
    ]


class _IO_COUNTERS(ctypes.Structure):
    _fields_ = [
        ("ReadOperationCount", ctypes.c_uint64),
        ("WriteOperationCount", ctypes.c_uint64),
        ("OtherOperationCount", ctypes.c_uint64),
        ("ReadTransferCount", ctypes.c_uint64),
        ("WriteTransferCount", ctypes.c_uint64),
        ("OtherTransferCount", ctypes.c_uint64),
    ]


class _JOBOBJECT_EXTENDED_LIMIT_INFORMATION(ctypes.Structure):
    _fields_ = [
        ("BasicLimitInformation", _JOBOBJECT_BASIC_LIMIT_INFORMATION),
        ("IoInfo", _IO_COUNTERS),
        ("ProcessMemoryLimit", ctypes.c_size_t),
        ("JobMemoryLimit", ctypes.c_size_t),
        ("PeakProcessMemoryUsed", ctypes.c_size_t),
        ("PeakJobMemoryUsed", ctypes.c_size_t),
    ]


def _obtenir_job_object_windows():
    """Cree (une seule fois) un Job Object Windows KILL_ON_JOB_CLOSE pour tuer les enfants si le lanceur crashe."""
    if ETAT.get("job_handle"):
        return ETAT["job_handle"]
    try:
        kernel32 = ctypes.WinDLL("kernel32", use_last_error=True)
        kernel32.CreateJobObjectW.argtypes = [wintypes.LPVOID, wintypes.LPCWSTR]
        kernel32.CreateJobObjectW.restype = wintypes.HANDLE
        kernel32.SetInformationJobObject.argtypes = [
            wintypes.HANDLE,
            ctypes.c_int,
            wintypes.LPVOID,
            wintypes.DWORD,
        ]
        kernel32.SetInformationJobObject.restype = wintypes.BOOL
        kernel32.CloseHandle.argtypes = [wintypes.HANDLE]
        kernel32.CloseHandle.restype = wintypes.BOOL

        h_job = kernel32.CreateJobObjectW(None, None)
        if not h_job:
            return None

        info = _JOBOBJECT_EXTENDED_LIMIT_INFORMATION()
        info.BasicLimitInformation.LimitFlags = 0x2000  # JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE
        ok = kernel32.SetInformationJobObject(h_job, 9, ctypes.byref(info), ctypes.sizeof(info))
        if not ok:
            kernel32.CloseHandle(h_job)
            return None

        ETAT["job_handle"] = h_job
        print("[OK] Job Object Windows actif (KILL_ON_JOB_CLOSE).")
        return h_job
    except Exception as exc:
        print(f"[INFO] Job Object Windows indisponible ({exc}).")
        return None


def _attacher_au_job_object(proc):
    """Rattache un processus enfant (mariadbd / httpd) au Job Object Windows."""
    if not proc or proc.poll() is not None:
        return
    h_job = _obtenir_job_object_windows()
    if not h_job:
        return
    try:
        kernel32 = ctypes.WinDLL("kernel32", use_last_error=True)
        kernel32.OpenProcess.argtypes = [wintypes.DWORD, wintypes.BOOL, wintypes.DWORD]
        kernel32.OpenProcess.restype = wintypes.HANDLE
        kernel32.AssignProcessToJobObject.argtypes = [wintypes.HANDLE, wintypes.HANDLE]
        kernel32.AssignProcessToJobObject.restype = wintypes.BOOL
        kernel32.CloseHandle.argtypes = [wintypes.HANDLE]
        kernel32.CloseHandle.restype = wintypes.BOOL

        # PROCESS_SET_QUOTA (0x0100) | PROCESS_TERMINATE (0x0001)
        h_proc = kernel32.OpenProcess(0x0101, False, int(proc.pid))
        if not h_proc:
            return
        try:
            if not kernel32.AssignProcessToJobObject(h_job, h_proc):
                err = ctypes.get_last_error()
                print(f"[INFO] Rattachement Job Object ignore pour PID {proc.pid} (code {err}).")
        finally:
            kernel32.CloseHandle(h_proc)
    except Exception as exc:
        print(f"[INFO] Rattachement Job Object impossible ({exc}).")


def _pid_correspond_a_exe(pid, nom_exe):
    """Verifie via tasklist qu'un PID appartient bien au binaire attendu (evite les PID recycles)."""
    try:
        res = subprocess.run(
            ["tasklist", "/FI", f"PID eq {int(pid)}", "/FO", "CSV", "/NH"],
            capture_output=True,
            text=True,
            timeout=5,
            creationflags=CREATION_FLAGS,
        )
        return nom_exe.lower() in (res.stdout or "").lower()
    except Exception:
        return False


def _nettoyer_orphelins_pid():
    """Termine proprement d'eventuels processus mariadbd/httpd orphelins d'une session interrompue."""
    pid_file = TEMP_DIR / "doliclasse_pids.json"
    if not pid_file.exists():
        return
    try:
        donnees = json.loads(pid_file.read_text(encoding="utf-8"))
    except Exception:
        donnees = {}

    pid_apache = donnees.get("apache")
    if isinstance(pid_apache, int) and pid_apache > 0 and _pid_correspond_a_exe(pid_apache, "httpd.exe"):
        print(f"[NETTOYAGE] Arret d'un processus Apache orphelin (PID {pid_apache})...")
        subprocess.run(
            ["taskkill", "/F", "/T", "/PID", str(pid_apache)],
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            creationflags=CREATION_FLAGS,
        )

    pid_mariadb = donnees.get("mariadb")
    port_sql_prec = donnees.get("port_sql")
    if isinstance(pid_mariadb, int) and pid_mariadb > 0 and _pid_correspond_a_exe(pid_mariadb, "mariadbd.exe"):
        print(f"[NETTOYAGE] Arret d'un processus MariaDB orphelin (PID {pid_mariadb})...")
        if isinstance(port_sql_prec, int) and 3300 <= port_sql_prec <= 3399:
            try:
                subprocess.run(
                    [
                        str(MARIADB_DIR / "bin" / "mariadb-admin.exe"),
                        "--host=127.0.0.1",
                        f"--port={port_sql_prec}",
                        "-u",
                        "root",
                        "shutdown",
                    ],
                    stdout=subprocess.DEVNULL,
                    stderr=subprocess.DEVNULL,
                    timeout=8,
                    creationflags=CREATION_FLAGS,
                )
                time.sleep(1.5)
            except Exception:
                pass
        if _pid_correspond_a_exe(pid_mariadb, "mariadbd.exe"):
            subprocess.run(
                ["taskkill", "/F", "/T", "/PID", str(pid_mariadb)],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                creationflags=CREATION_FLAGS,
            )

    try:
        pid_file.unlink()
    except OSError:
        pass


def _enregistrer_pids_services(pid_mariadb=None, pid_apache=None, port_sql=None):
    """Enregistre les PID actifs dans _systeme/temp/doliclasse_pids.json."""
    pid_file = TEMP_DIR / "doliclasse_pids.json"
    try:
        contenu = {
            "mariadb": int(pid_mariadb) if pid_mariadb else None,
            "apache": int(pid_apache) if pid_apache else None,
            "port_sql": int(port_sql) if port_sql else None,
        }
        pid_file.write_text(json.dumps(contenu), encoding="utf-8")
    except OSError:
        pass


def demarrer_serveurs_seuls():
    """Reserve les ports locaux et lance le faux SMTP, MariaDB puis Apache + PHP."""
    notifier_etape_demarrage(1, 18, "Préparation des ports locaux et de la configuration...")
    _nettoyer_orphelins_pid()

    port_sql = trouver_port_libre(3307, 3315)
    port_web = trouver_port_libre(8088, 8095)
    port_smtp = trouver_port_libre(2525, 2535)
    ETAT["port_sql"] = port_sql
    ETAT["port_web"] = port_web
    ETAT["port_smtp"] = port_smtp
    print(f"[INFO] Ports reserves sur 127.0.0.1 -> SQL: {port_sql} | WEB: {port_web} | SMTP: {port_smtp}")

    # Demarrage du faux serveur SMTP local (capture les e-mails dans Emails_Envoyes/)
    if ETAT.get("serveur_smtp"):
        try:
            ETAT["serveur_smtp"].arreter()
        except Exception:
            pass
    serveur_smtp = smtp_doliclasse.ServeurSMTPLocal(port_smtp, EMAILS_ENVOYES_DIR)
    serveur_smtp.demarrer()
    ETAT["serveur_smtp"] = serveur_smtp
    print(f"[OK] Serveur SMTP simule pret sur 127.0.0.1:{port_smtp}")

    generer_php_ini(port_smtp)
    httpd_conf = generer_httpd_conf(port_web, port_sql)

    # Purge preventive de l'ancien httpd.pid pour eviter l'avertissement AH00098
    pid_apache = LOGS_DIR / "httpd.pid"
    if pid_apache.exists():
        try:
            pid_apache.unlink()
        except OSError:
            pass

    env_serveur = os.environ.copy()
    env_serveur["PATH"] = f"{APACHE_DIR / 'bin'};{PHP_DIR};{env_serveur.get('PATH', '')}"
    env_serveur["TEMP"] = str(TEMP_DIR)
    env_serveur["TMP"] = str(TEMP_DIR)

    if ETAT["annule"]:
        return None

    # Pose du drapeau temoin juste avant le lancement de MariaDB
    FLAG_SESSION.write_text(
        f"Session ouverte le {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}\n",
        encoding="utf-8",
    )
    ETAT["session_demarree"] = True

    # 1. Demarrage de MariaDB
    notifier_etape_demarrage(2, 42, "Démarrage de la base de données d'entreprise (MariaDB)...")
    print("[DEMARRAGE] Lancement de MariaDB...")
    cmd_mariadb = [
        str(MARIADB_DIR / "bin" / "mariadbd.exe"),
        "--no-defaults",
        f"--basedir={MARIADB_DIR}",
        f"--datadir={DATA_SQL}",
        f"--tmpdir={TEMP_DIR}",
        "--bind-address=127.0.0.1",
        f"--port={port_sql}",
        "--skip-name-resolve",
        "--innodb-buffer-pool-size=64M",
        "--innodb-log-file-size=16M",
        "--innodb-flush-log-at-trx-commit=0",
        "--innodb-doublewrite=0",
        "--innodb-stats-persistent=0",
        f"--log-error={LOGS_DIR / 'mariadb_error.log'}",
    ]
    ETAT["proc_mariadb"] = subprocess.Popen(
        cmd_mariadb,
        env=env_serveur,
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
        creationflags=CREATION_FLAGS,
    )
    _attacher_au_job_object(ETAT["proc_mariadb"])
    _enregistrer_pids_services(pid_mariadb=ETAT["proc_mariadb"].pid, port_sql=port_sql)

    if not attendre_port_ouvert(port_sql, ETAT["proc_mariadb"], timeout=180):
        raise RuntimeError(f"MariaDB n'a pas repondu. Consultez : {LOGS_DIR / 'mariadb_error.log'}")
    print(f"[OK] MariaDB pret sur 127.0.0.1:{port_sql}")

    if ETAT["annule"]:
        return None

    # 2. Demarrage d'Apache + PHP (avec capture stderr pour diagnostiquer tout crash immediat)
    notifier_etape_demarrage(3, 72, "Démarrage du serveur web local (Apache + PHP)...")
    print("[DEMARRAGE] Lancement d'Apache + PHP...")
    apache_stderr_path = LOGS_DIR / "apache_startup_stderr.log"
    apache_stderr_file = open(apache_stderr_path, "w", encoding="utf-8")
    cmd_apache = [
        str(APACHE_DIR / "bin" / "httpd.exe"),
        "-f",
        str(httpd_conf),
    ]
    try:
        ETAT["proc_apache"] = subprocess.Popen(
            cmd_apache,
            env=env_serveur,
            stdout=subprocess.DEVNULL,
            stderr=apache_stderr_file,
            creationflags=CREATION_FLAGS,
        )
        _attacher_au_job_object(ETAT["proc_apache"])
        _enregistrer_pids_services(
            pid_mariadb=ETAT["proc_mariadb"].pid,
            pid_apache=ETAT["proc_apache"].pid,
            port_sql=port_sql,
        )
    finally:
        apache_stderr_file.close()

    if not attendre_port_ouvert(port_web, ETAT["proc_apache"], timeout=60):
        detail = ""
        try:
            code_retour = ETAT["proc_apache"].poll()
            texte_err = apache_stderr_path.read_text(encoding="utf-8", errors="ignore").strip()
            if texte_err:
                detail = f" Detail : {texte_err[:280]}"
            elif code_retour is not None:
                detail = f" Code systeme : {hex(code_retour & 0xFFFFFFFF)} (verifiez les DLL Visual C++ dans _systeme/apache/bin)."
        except Exception:
            pass
        raise RuntimeError(f"Apache n'a pas repondu.{detail} Consultez : {LOGS_DIR / 'apache_error.log'}")

    autologin_path = SYS / "dolibarr" / "htdocs" / "custom" / "doliclasse" / "autologin.php"
    if autologin_path.exists():
        url = f"http://127.0.0.1:{port_web}/custom/doliclasse/autologin.php"
        url_prechauffe = f"{url}?choix=1"
    else:
        url = f"http://127.0.0.1:{port_web}"
        url_prechauffe = url

    # 3. Pre-chauffe silencieuse PHP / OPcache (charge le coeur Dolibarr en RAM pendant l'ecran anime)
    notifier_etape_demarrage(4, 90, "Pré-chauffe du PGI en mémoire et ouverture de votre espace...")
    try:
        with urllib.request.urlopen(url_prechauffe, timeout=20) as resp:
            resp.read(2048)
    except Exception as exc:
        print(f"[INFO] Pre-chauffe ignoree : {exc}")

    notifier_etape_demarrage(4, 100, "Ouverture de DoliClasse Portable...")
    ETAT["url_dolibarr"] = url
    ETAT["dolibarr_pret"] = True
    print(f"[OK] Dolibarr pret : {url}")
    return url


def executer_creation_snapshot():
    """Arrete la base a froid, enregistre la situation de depart puis redemarre Dolibarr."""
    time.sleep(0.15)
    window = ETAT["window"]
    ETAT["operation_en_cours"] = True
    try:
        window.load_html(
            generer_ecran_statut(
                "Enregistrement de la situation de départ...",
                "Mise en mémoire de l'état actuel de l'entreprise pour vos prochains contrôles.<br><strong>Ne retirez pas la clé USB.</strong>",
                couleur="#263c5c",
                afficher_spinner=True,
            )
        )
        ok_arret = arreter_services(faire_sauvegarde=False)
        if not ok_arret:
            raise RuntimeError("Impossible de suspendre la base proprement : enregistrement annulé par sécurité.")

        time.sleep(0.5)
        outils.construire_snapshot_maitre(DATA_SQL, DOCUMENTS_DIR, SNAPSHOT_ZIP)
        print(f"[SNAPSHOT] Situation de depart enregistree : {SNAPSHOT_ZIP}")

        url = demarrer_serveurs_seuls()
        ETAT["url_retour"] = url
        infos = outils.infos_snapshot(SNAPSHOT_ZIP)
        window.load_html(
            outils.generer_ecran_retour(
                "Situation de départ enregistrée",
                f"Votre sujet vierge a bien été sauvegardé le <strong>{infos['date']}</strong>.<br>Vous pourrez remettre la clé dans cet état avant chaque évaluation.",
                couleur="#047857",
            )
        )
    except Exception as exc:
        print(f"[ERREUR SNAPSHOT] {exc}")
        window.load_html(
            outils.generer_ecran_retour(
                "Impossible d'enregistrer la situation de départ",
                f"Détail technique : {exc}",
                couleur="#b91c1c",
            )
        )
    finally:
        ETAT["operation_en_cours"] = False


def executer_reinitialisation_cle():
    """Sauvegarde l'etat actuel, recharge la situation de depart puis redemarre Dolibarr."""
    time.sleep(0.15)
    window = ETAT["window"]
    ETAT["operation_en_cours"] = True
    try:
        window.load_html(
            generer_ecran_statut(
                "Remise à zéro de la clé en cours...",
                "Sauvegarde de sécurité puis rechargement de votre situation de départ.<br><strong>Ne retirez pas la clé USB.</strong>",
                couleur="#b45309",
                afficher_spinner=True,
            )
        )
        ok_arret = arreter_services(faire_sauvegarde=True)
        if not ok_arret:
            raise RuntimeError("Impossible de suspendre la base proprement : remise à zéro annulée par sécurité.")

        time.sleep(0.5)
        outils.appliquer_snapshot_maitre(SNAPSHOT_ZIP, DATA_SQL, DOCUMENTS_DIR, SYS)

        # Remise a zero propre de la boite d'envoi simulee et des documents telecharges
        for dossier_a_vider in (EMAILS_ENVOYES_DIR, DOCUMENTS_TELECHARGES_DIR):
            if dossier_a_vider.exists():
                for element in dossier_a_vider.iterdir():
                    try:
                        if element.is_dir():
                            shutil.rmtree(element, ignore_errors=True)
                        else:
                            element.unlink()
                    except OSError:
                        pass
        smtp_doliclasse.generer_index_boite_envoi(EMAILS_ENVOYES_DIR)
        print("[SNAPSHOT] Cle, Emails_Envoyes et Documents_Telecharges remis a zero.")

        url = demarrer_serveurs_seuls()
        ETAT["url_retour"] = url
        window.load_html(
            outils.generer_ecran_retour(
                "Clé remise à zéro avec succès",
                "L'entreprise fictive et la boîte d'envoi simulée sont de nouveau prêtes dans leur état vierge de départ.",
                couleur="#047857",
            )
        )
    except Exception as exc:
        print(f"[ERREUR RESET] {exc}")
        window.load_html(
            outils.generer_ecran_retour(
                "Échec de la remise à zéro",
                f"Détail technique : {exc}",
                couleur="#b91c1c",
            )
        )
    finally:
        ETAT["operation_en_cours"] = False


def demarrer_moteurs(window):
    """Demarre MariaDB et Apache en arriere-plan puis charge Dolibarr dans la fenetre."""
    try:
        print(f"[INFO] Racine detectee : {RACINE}")
        ETAT["fenetre_prete"].wait(timeout=5)
        time.sleep(0.3)
        verifier_environnement()
        for dossier in (DOCUMENTS_DIR, SNAPSHOT_DIR, EXPORTS_ELEVE_DIR, EMAILS_ENVOYES_DIR, DOCUMENTS_TELECHARGES_DIR):
            dossier.mkdir(parents=True, exist_ok=True)

        # Purge des anciennes sessions PHP afin d'arriver systematiquement sur le tunnel de choix de profil
        if TEMP_DIR.exists():
            nb_sess = 0
            for fic_sess in TEMP_DIR.glob("sess_*"):
                try:
                    fic_sess.unlink()
                    nb_sess += 1
                except OSError:
                    pass
            if nb_sess:
                print(f"[INFO] {nb_sess} ancienne(s) session(s) PHP purgee(s) au demarrage.")

        # Verification du drapeau de crash avant de toucher a la base de donnees (Option A : dialogue Windows natif)
        if FLAG_SESSION.exists():
            sauvegardes = lister_sauvegardes()
            if sauvegardes:
                derniere = sauvegardes[0]
                date_lisible = formater_date_sauvegarde(derniere)
                print(f"[ALERTE] Arret anormal detecte. Sauvegarde saine disponible : {derniere.name}")
                msg_crash = (
                    "Lors de la dernière utilisation, DoliClasse n'a pas été fermé proprement "
                    "(coupure du PC ou clé USB retirée trop tôt).\n\n"
                    f"Une sauvegarde saine du {date_lisible} est disponible.\n\n"
                    "• Cliquez sur OUI pour restaurer cette sauvegarde (recommandé).\n"
                    "• Cliquez sur NON pour continuer directement avec la base actuelle."
                )
                # 0x50034 = MB_YESNO (0x04) | MB_ICONWARNING (0x30) | MB_SETFOREGROUND (0x10000) | MB_TOPMOST (0x40000)
                reponse = ctypes.windll.user32.MessageBoxW(
                    0,
                    msg_crash,
                    "DoliClasse Portable — Récupération après arrêt brutal",
                    0x50034,
                )
                if reponse == 6:  # IDYES = Restaurer
                    notifier_etape_demarrage(1, 10, f"Restauration de la sauvegarde saine du {date_lisible}...")
                    restaurer_sauvegarde(derniere)
                    print(f"[OK] Base restauree depuis {derniere.name}")
                else:
                    print("[INFO] L'utilisateur a choisi de continuer sans restaurer.")
            else:
                print("[ATTENTION] Arret anormal detecte mais aucune sauvegarde valide disponible.")

            # Nettoie l'ancien drapeau une fois la decision prise (evite toute boucle en cas d'abandon)
            try:
                FLAG_SESSION.unlink()
            except OSError:
                pass

        initialiser_mariadb_si_vide()
        url = demarrer_serveurs_seuls()
        if url and not ETAT["annule"]:
            ETAT["url_retour"] = url
            window.load_url(url)

    except Exception as exc:
        print(f"[ERREUR] {exc}")
        if not ETAT["annule"]:
            window.load_html(
                generer_ecran_statut(
                    "Impossible de demarrer DoliClasse",
                    f"Detail technique : {exc}",
                    couleur="#b91c1c",
                    afficher_spinner=False,
                )
            )
    finally:
        ETAT["demarrage_fini"].set()


def verifier_environnement_extrait():
    """Verifie que DoliClasse n'est pas lance depuis un .zip non extrait et que _systeme est present."""
    chemin_bas = str(RACINE).lower()
    dans_temp_zip = (
        ".zip" in chemin_bas
        or "\\appdata\\local\\temp\\" in chemin_bas
        or "\\temp\\rar$" in chemin_bas
        or "\\temp\\7zo" in chemin_bas
    )
    dossiers_requis = [SYS, APACHE_DIR, MARIADB_DIR, DOLIBARR_HTDOCS]
    fichiers_manquants = not all(d.is_dir() for d in dossiers_requis)

    if dans_temp_zip or fichiers_manquants:
        if dans_temp_zip:
            raison = (
                "Vous avez lancé DoliClasse directement depuis le fichier compressé (.zip) "
                "sans l'avoir extrait au préalable."
            )
        else:
            raison = (
                "Le dossier technique « _systeme » est introuvable à côté de Lancer_DoliClasse.exe.\n"
                "Assurez-vous d'avoir extrait toute l'archive et de ne pas avoir déplacé uniquement le fichier .exe."
            )

        message = (
            f"{raison}\n\n"
            "Procédure à suivre :\n"
            "1. Fermez ce message.\n"
            "2. Faites un clic droit sur DoliClasse_Portable.zip puis cliquez sur « Extraire tout... ».\n"
            "3. Choisissez votre clé USB (ou un dossier de votre ordinateur).\n"
            "4. Ouvrez le dossier extrait puis double-cliquez sur Lancer_DoliClasse.exe."
        )
        try:
            # 0x30 = bouton OK + icone Avertissement native Windows
            ctypes.windll.user32.MessageBoxW(
                0,
                message,
                "DoliClasse Portable — Extraction requise",
                0x30,
            )
        except Exception:
            print(f"[ERREUR] {message}")
        sys.exit(1)


def verrouiller_instance_unique():
    """Empeche le lancement simultane de plusieurs fenetres DoliClasse (anti double-clic impatient)."""
    try:
        kernel32 = ctypes.WinDLL("kernel32", use_last_error=True)
        handle = kernel32.CreateMutexW(None, False, "Local\\DoliClassePortable_SingleInstance")
        dernier_code = ctypes.get_last_error()
        if handle and dernier_code == 183:  # ERROR_ALREADY_EXISTS
            kernel32.CloseHandle(handle)
            ctypes.windll.user32.MessageBoxW(
                0,
                "DoliClasse Portable est déjà en cours de démarrage ou d'exécution.\n\n"
                "Patientez quelques secondes (la fenêtre est en train de s'ouvrir) ou vérifiez votre barre des tâches Windows.",
                "DoliClasse Portable — Déjà ouvert",
                0x40,
            )
            sys.exit(0)
        ETAT["mutex_handle"] = handle
    except Exception:
        pass


def main():
    # Garde-fou anti-lancement dans un .zip ou dossier incomplet avant toute ecriture disque
    verifier_environnement_extrait()

    # Garde-fou anti-lancement multiple (evite les conflits de ports SQL/Web)
    verrouiller_instance_unique()

    # En mode compile (.exe sans console), on redirige les messages vers _systeme/logs/lanceur.log
    LOGS_DIR.mkdir(parents=True, exist_ok=True)
    if getattr(sys, "frozen", False):
        log_file = open(LOGS_DIR / "lanceur.log", "a", encoding="utf-8", buffering=1)
        sys.stdout = log_file
        sys.stderr = log_file
        print(f"\n=== DEMARRAGE DOLICLASSE ({datetime.now().strftime('%d/%m/%Y %H:%M:%S')}) ===")

    if not _verifier_webview2_installe():
        ctypes.windll.user32.MessageBoxW(
            0,
            "Le composant Microsoft Edge WebView2 Runtime est absent sur cet ordinateur.\n\n"
            "DoliClasse Portable en a besoin pour afficher son interface sans installer de logiciel.\n"
            "Demandez au responsable informatique d'installer « Microsoft Edge WebView2 Runtime » "
            "(composant standard Windows 10/11) ou testez sur un poste à jour.",
            "DoliClasse Portable — Composant Windows requis",
            0x10,  # MB_ICONERROR
        )
        return

    window = webview.create_window(
        title="DoliClasse Portable",
        html=HTML_CHARGEMENT,
        width=1280,
        height=800,
        min_size=(1024, 650),
        js_api=ApiFenetre(),
    )
    ETAT["window"] = window
    ETAT["ecran_interne"] = None

    def memoriser_page_dolibarr():
        try:
            url_actuelle = window.get_current_url() or ""
            if _url_est_doliclasse_locale(url_actuelle):
                ETAT["url_retour"] = url_actuelle
        except Exception:
            pass

    def menu_ouvrir_export():
        if ETAT["operation_en_cours"] or ETAT["fermeture_en_cours"] or not ETAT["url_dolibarr"]:
            return
        memoriser_page_dolibarr()
        ETAT["ecran_interne"] = "export"
        window.load_html(outils.generer_ecran_export())

    def menu_retour_dolibarr():
        if ETAT["operation_en_cours"] or ETAT["fermeture_en_cours"]:
            return
        cible = ETAT["url_retour"] or ETAT["url_dolibarr"]
        if cible:
            ETAT["ecran_interne"] = None
            window.load_url(cible)

    def menu_ouvrir_prof():
        if ETAT["operation_en_cours"] or ETAT["fermeture_en_cours"] or not ETAT["url_dolibarr"]:
            return
        memoriser_page_dolibarr()
        ETAT["ecran_interne"] = "prof"
        infos = outils.infos_snapshot(SNAPSHOT_ZIP)
        etat_config = outils.lire_config_enseignant(SYS / "config_enseignant.json")
        window.load_html(outils.generer_ecran_enseignant(infos, etat_config))

    def menu_actualiser():
        if ETAT["operation_en_cours"] or ETAT["fermeture_en_cours"]:
            return
        try:
            url_actuelle = window.get_current_url() or ""
        except Exception:
            url_actuelle = ""
        if _url_est_doliclasse_locale(url_actuelle):
            window.load_url(url_actuelle)
        else:
            cible = ETAT["url_retour"] or ETAT["url_dolibarr"]
            if cible:
                ETAT["ecran_interne"] = None
                window.load_url(cible)

    def menu_ouvrir_telechargements():
        DOCUMENTS_TELECHARGES_DIR.mkdir(parents=True, exist_ok=True)
        try:
            os.startfile(str(DOCUMENTS_TELECHARGES_DIR))
        except Exception as exc:
            print(f"[INFO] Ouverture du dossier Documents_Telecharges impossible : {exc}")

    menus = [
        Menu(
            "Mon Travail",
            [
                MenuAction("Rendre mon travail au professeur", menu_ouvrir_export),
                MenuAction("Ouvrir mes documents téléchargés", menu_ouvrir_telechargements),
                MenuAction("Retourner sur le PGI", menu_retour_dolibarr),
            ],
        ),
        Menu(
            "Espace Enseignant",
            [
                MenuAction("Gérer la situation de départ (Contrôles)", menu_ouvrir_prof),
            ],
        ),
        Menu(
            "Navigation",
            [
                MenuAction("↻ Actualiser la page", menu_actualiser),
            ],
        ),
    ]

    JS_INTERCEPTEUR_TELECHARGEMENT = r"""
    (function () {
      if (window.__dcDownloadHookInstalled) return;
      window.__dcDownloadHookInstalled = true;

      var MAX_OCTETS = 50 * 1024 * 1024;

      function afficherToast(texte, estErreur) {
        var el = document.getElementById('dc-dl-toast');
        if (!el) {
          el = document.createElement('div');
          el.id = 'dc-dl-toast';
          el.style.position = 'fixed';
          el.style.right = '20px';
          el.style.bottom = '20px';
          el.style.zIndex = '999999';
          el.style.maxWidth = '420px';
          el.style.padding = '12px 16px';
          el.style.borderRadius = '8px';
          el.style.fontFamily = '"Segoe UI", Arial, sans-serif';
          el.style.fontSize = '13.5px';
          el.style.fontWeight = '600';
          el.style.boxShadow = '0 8px 24px rgba(15, 23, 42, 0.22)';
          el.style.transition = 'opacity 0.25s ease';
          document.body.appendChild(el);
        }
        el.style.background = estErreur ? '#991b1b' : '#065f46';
        el.style.color = '#ffffff';
        el.style.opacity = '1';
        el.textContent = texte;
        clearTimeout(window.__dcToastTimer);
        window.__dcToastTimer = setTimeout(function () {
          if (el) el.style.opacity = '0';
        }, 5000);
      }

      function extraireNomFichier(disposition, urlObj, contentType) {
        if (disposition) {
          var mUtf8 = /filename\*\s*=\s*UTF-8''([^;]+)/i.exec(disposition);
          if (mUtf8 && mUtf8[1]) {
            try { return decodeURIComponent(mUtf8[1].trim()); } catch (e) {}
          }
          var mStd = /filename\s*=\s*"?([^";]+)"?/i.exec(disposition);
          if (mStd && mStd[1]) {
            return mStd[1].trim();
          }
        }
        var paramFile = urlObj.searchParams.get('file');
        if (paramFile) {
          var morceaux = paramFile.replace(/\\/g, '/').split('/');
          var dernier = morceaux[morceaux.length - 1];
          if (dernier) return dernier;
        }
        var segs = urlObj.pathname.split('/');
        var base = segs[segs.length - 1];
        if (base && /\.[a-z0-9]{2,6}$/i.test(base) && !/\.php$/i.test(base)) {
          try { return decodeURIComponent(base); } catch (e) { return base; }
        }
        if (contentType && contentType.indexOf('pdf') !== -1) {
          return 'document.pdf';
        }
        return 'document_doliclasse.bin';
      }

      document.addEventListener('click', function (e) {
        if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!link) return;

        // Preserve la loupe d'apercu interne Dolibarr (.documentpreview)
        if (link.classList.contains('documentpreview') || link.closest('.documentpreview')) return;

        var hrefBrut = link.getAttribute('href') || '';
        if (!hrefBrut || hrefBrut.indexOf('#') === 0 || hrefBrut.toLowerCase().indexOf('javascript:') === 0) return;

        var urlObj;
        try {
          urlObj = new URL(link.href, window.location.href);
        } catch (err) {
          return;
        }

        // Liens externes (ex. site web d'un tiers) : redirection vers le navigateur Windows
        if (urlObj.protocol === 'http:' || urlObj.protocol === 'https:') {
          if (urlObj.hostname !== '127.0.0.1' && urlObj.hostname !== 'localhost') {
            e.preventDefault();
            e.stopPropagation();
            if (window.pywebview && window.pywebview.api && window.pywebview.api.ouvrir_lien_externe) {
              window.pywebview.api.ouvrir_lien_externe(urlObj.href);
              afficherToast('Lien externe ouvert dans votre navigateur Windows.', false);
            }
            return;
          }
        } else {
          return;
        }

        var pathLower = urlObj.pathname.toLowerCase();
        var isDocPhp = pathLower.endsWith('/document.php') || pathLower === '/document.php';
        var isDocClass = link.classList.contains('documentdownload');
        var isDownloadAttr = link.hasAttribute('download');
        var isFileExt = /\.(pdf|xlsx|xls|csv|zip|ods|odt|docx)$/i.test(pathLower);
        var isDownloadAction = /(?:^|[?&])action=(?:telecharger|download)/i.test(urlObj.search);

        if (!isDocPhp && !isDocClass && !isDownloadAttr && !isFileExt && !isDownloadAction) return;
        if (!(window.pywebview && window.pywebview.api && window.pywebview.api.enregistrer_et_ouvrir_document)) return;

        e.preventDefault();
        e.stopPropagation();
        afficherToast('Téléchargement du document sur la clé USB...', false);

        fetch(urlObj.href, { credentials: 'include' })
          .then(function (resp) {
            if (!resp.ok) {
              throw new Error('HTTP ' + resp.status);
            }
            var clen = parseInt(resp.headers.get('Content-Length') || '0', 10);
            if (clen > MAX_OCTETS) {
              throw new Error('Fichier supérieur à la limite de 50 Mo.');
            }
            var ctype = (resp.headers.get('Content-Type') || '').toLowerCase();
            if (ctype.indexOf('text/html') !== -1) {
              window.location.href = urlObj.href;
              return null;
            }
            var disp = resp.headers.get('Content-Disposition') || '';
            var nomFichier = extraireNomFichier(disp, urlObj, ctype);
            return resp.blob().then(function (blob) {
              if (blob.size > MAX_OCTETS) {
                throw new Error('Fichier supérieur à la limite de 50 Mo.');
              }
              return { nom: nomFichier, blob: blob };
            });
          })
          .then(function (data) {
            if (!data) return;
            var reader = new FileReader();
            reader.onloadend = function () {
              var res = typeof reader.result === 'string' ? reader.result : '';
              var virgule = res.indexOf(',');
              var b64 = virgule >= 0 ? res.slice(virgule + 1) : '';
              window.pywebview.api.enregistrer_et_ouvrir_document(data.nom, b64)
                .then(function (r) {
                  if (r && r.ok) {
                    afficherToast('Enregistré dans Documents_Telecharges/' + r.nom + ' et ouvert.', false);
                  } else {
                    afficherToast((r && r.erreur) || "Erreur lors de l'enregistrement du fichier.", true);
                  }
                })
                .catch(function (err) {
                  afficherToast("Erreur lors de l'ouverture : " + err, true);
                });
            };
            reader.readAsDataURL(data.blob);
          })
          .catch(function (err) {
            afficherToast('Téléchargement impossible : ' + err.message, true);
          });
      }, true);
    })();
    """

    def sur_fermeture(*args):
        if ETAT["fermeture_terminee"]:
            return True
        if ETAT["fermeture_en_cours"] or ETAT["operation_en_cours"]:
            return False

        ETAT["annule"] = True
        ETAT["decision_crash_event"].set()
        ETAT["fermeture_en_cours"] = True
        ETAT["ecran_interne"] = None
        try:
            window.load_html(HTML_FERMETURE)
        except Exception:
            pass

        def sequence_arret():
            ETAT["demarrage_fini"].wait(timeout=10)
            arreter_services(faire_sauvegarde=True)
            ETAT["fermeture_terminee"] = True
            window.destroy()

        threading.Thread(target=sequence_arret, daemon=True).start()
        return False

    def sur_chargement(*args):
        ETAT["fenetre_prete"].set()
        try:
            url_actuelle = window.get_current_url() or ""
            if _url_est_doliclasse_locale(url_actuelle):
                ETAT["ecran_interne"] = None
                window.evaluate_js(JS_INTERCEPTEUR_TELECHARGEMENT)
            elif url_actuelle.lower().startswith(("http://", "https://")):
                ETAT["ecran_interne"] = None
                print(f"[SECURITE] Navigation externe bloquee dans la fenetre : {url_actuelle}")
                try:
                    webbrowser.open(url_actuelle)
                except Exception:
                    pass
                cible = ETAT["url_retour"] or ETAT["url_dolibarr"]
                if cible:
                    window.load_url(cible)
        except Exception:
            pass

    window.events.loaded += sur_chargement
    window.events.closing += sur_fermeture

    if hasattr(webview, "settings") and isinstance(webview.settings, dict):
        webview.settings["ALLOW_DOWNLOADS"] = True

    try:
        webview.start(
            demarrer_moteurs,
            window,
            menu=menus,
            gui="edgechromium",
            private_mode=True,
        )
    finally:
        if not ETAT["fermeture_terminee"]:
            ETAT["annule"] = True
            arreter_services(faire_sauvegarde=True)


if __name__ == "__main__":
    main()