# DoliClasse Portable v1.1

**PGI pédagogique 100 % hors-ligne sur clé USB pour les classes d'Économie-Gestion** (2nde GATL, Bac Pro AGOrA, STMG, BTS).

- **Site vitrine & téléchargement :** [https://romainpucci7-netizen.github.io/doliclasse-portable/](https://romainpucci7-netizen.github.io/doliclasse-portable/)
- **Téléchargement direct (Releases) :** [https://github.com/romainpucci7-netizen/doliclasse-portable/releases](https://github.com/romainpucci7-netizen/doliclasse-portable/releases)
- **Portail Enseignant (clé de licence gratuite `DC1...`) :** [Activer le Mode Enseignant](https://script.google.com/macros/s/AKfycbzqb2PEi_YU0D37e57hmHI0yGJl_FiYr3oqUd01xLJcFbW6FQ92iuk1EbotEeyvXoMG/exec)
- **Auteur :** Romain PUCCI

---

## Présentation

**DoliClasse Portable** embarque une pile complète **Dolibarr 24.0.3 + Apache + PHP 8.4 + MariaDB 11.4 + lanceur autonome Windows (`pywebview`)** fonctionnant intégralement en local (`127.0.0.1`), sans installation sur le poste Windows et sans connexion Internet en salle de classe.

### Points clés de la version 1.1
- **Distribution unique prête à l'emploi (Mode Élève par défaut)** : une seule archive `DoliClasse_Portable_v1.1.zip` (**285,3 Mo** — `299 197 361 octets` — `18 793 fichiers`) hébergée sur [GitHub Releases](https://github.com/romainpucci7-netizen/doliclasse-portable/releases).
- **Activation locale du Mode Enseignant (gratuit)** : les enseignants souhaitant modifier la base pédagogique, importer une entreprise par Excel, gérer l'Instantané Maître ou accéder aux repères CCF peuvent demander gratuitement une clé RSA-2048 (`DC1...`) sur le [portail dédié](https://script.google.com/macros/s/AKfycbzqb2PEi_YU0D37e57hmHI0yGJl_FiYr3oqUd01xLJcFbW6FQ92iuk1EbotEeyvXoMG/exec) et l'activer directement dans le logiciel.
- **Copilote pédagogique EPSS v2.0 intégré** : 24 écrans métiers documentés, 58 étapes guidées interactives (Driver.js), dictionnaire des champs et recherche hors-ligne, avec Vue Enseignant réservée au profil Enseignant.
- **Export élève en temps réel** : génération en 1 clic d'une archive normée de rendu élève (`.zip` + dump SQL + PDF + e-mails + manifeste SHA-256).
- **Compatibilité Windows « Mark of the Web » (`Zone.Identifier`)** : prise en charge native sur clé USB NTFS grâce à `Lancer_DoliClasse.exe.config` (`<loadFromRemoteSources enabled="true" />`, aucune commande PowerShell requise).
- **Conformité juridique & paternité open-source** : inclusion de `NOTICE.txt`, d'en-têtes normalisés SPDX (`GPL-3.0-or-later`) sur tous les fichiers originaux et d'un encart « Licence & Conditions d'utilisation » dans le Bureau DoliClasse.
- **Conformité RGPD en classe** : fonctionnement 100 % hors-ligne, aucune donnée d'élève ne quitte la clé USB.

---

## Installation & Vérification d'intégrité

- **Temps de décompression initial :** l'archive `DoliClasse_Portable_v1.1.zip` pèse **285,3 Mo** (`299 197 361 octets`) mais contient **18 793 fichiers**. Sur une clé USB, comptez **environ 1 heure en général** pour une extraction complète (privilégiez une clé USB formatée en **NTFS**, ne fermez jamais la fenêtre d'extraction avant 100 %, et ne séparez jamais `Lancer_DoliClasse.exe` de son fichier voisin `Lancer_DoliClasse.exe.config`).
- **Séances suivantes :** plus rien à décompresser, DoliClasse démarre en **20 à 60 secondes**.
- **Empreinte SHA-256 officielle (`v1.1.0`) :**

```text
2f1d4f97b6f8a38de56d77dc2ccfcffee6351995ec3bb903f6a3e20072d8cf97  DoliClasse_Portable_v1.1.zip
```

```powershell
Get-FileHash .\DoliClasse_Portable_v1.1.zip -Algorithm SHA256
```

---

## Contenu de ce dépôt

Ce dépôt héberge le site GitHub Pages (`docs/`) ainsi que le code source open-source du lanceur Python et du module Dolibarr personnalisé (`src/`), conformément aux obligations de la licence **GNU GPL v3+**.

```text
.
├── docs/
│   ├── index.html                    # Page vitrine GitHub Pages
│   └── mentions-legales.html         # Mentions légales & politique RGPD
├── src/
│   ├── Lancer_DoliClasse.exe.config  # Configuration .NET (loadFromRemoteSources / Mark of the Web)
│   ├── lancer_doliclasse.py          # Lanceur de bureau autonome (pywebview)
│   ├── outils_doliclasse.py          # Exports, sauvegardes, vérification RSA-2048
│   ├── smtp_doliclasse.py            # Serveur SMTP local hors-ligne
│   └── custom/doliclasse/            # Module Dolibarr personnalisé + manuel EPSS v2.0
├── LICENSE                           # Licence GNU GPL v3
├── NOTICE.txt                        # Paternité, licences et clause de non-garantie
└── THIRD_PARTY_LICENSES.txt          # Licences des composants tiers embarqués
```

Les exécutables compilés et les binaires de la pile portable (`Lancer_DoliClasse.exe`, Apache, PHP, MariaDB, Dolibarr) ne sont pas versionnés dans Git : ils sont distribués dans l'archive officielle sur [GitHub Releases](https://github.com/romainpucci7-netizen/doliclasse-portable/releases).

---

## Licences et propriété intellectuelle

- **DoliClasse Portable** (lanceur Python et module `custom/doliclasse`) : © 2026 Romain PUCCI — Licence **GNU General Public License v3 ou ultérieure (GPL-3.0-or-later)** (voir [LICENSE](LICENSE) et [NOTICE.txt](NOTICE.txt)).
- **Dolibarr ERP/CRM** : Licence **GNU GPL v3+**.
- **Extraits documentaires issus de WikiDoli (manuel métier EPSS)** : Licence **Creative Commons Attribution - Partage dans les Mêmes Conditions 4.0 International (CC BY-SA 4.0)**.
- **Composants tiers embarqués** (MariaDB, Apache, PHP, Python, pywebview, Driver.js) : voir [THIRD_PARTY_LICENSES.txt](THIRD_PARTY_LICENSES.txt).

## Contact & RGPD

Pour toute demande relative à vos données personnelles (accès, rectification ou suppression d'adresse e-mail enseignant) : [romain.pucci@ac-versailles.fr](mailto:romain.pucci@ac-versailles.fr).
