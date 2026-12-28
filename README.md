# DoliClasse Portable v1.1

**PGI pédagogique 100 % hors-ligne sur clé USB pour le lycée professionnel** (Bac Pro AGOrA, Seconde GATL, Économie-Gestion).

- **Site vitrine & téléchargement :** [https://romainpucci7-netizen.github.io/doliclasse-portable/](https://romainpucci7-netizen.github.io/doliclasse-portable/)
- **Téléchargement direct (Releases) :** [https://github.com/romainpucci7-netizen/doliclasse-portable/releases](https://github.com/romainpucci7-netizen/doliclasse-portable/releases)
- **Portail Enseignant (clé de licence gratuite `DC1...`) :** [Activer le Mode Enseignant](https://script.google.com/macros/s/AKfycbzqb2PEi_YU0D37e57hmHI0yGJl_FiYr3oqUd01xLJcFbW6FQ92iuk1EbotEeyvXoMG/exec)
- **Auteur :** Romain PUCCI

---

## Présentation

**DoliClasse Portable** embarque une pile complète **Dolibarr 24.0.3 + Apache + PHP 8.4 + MariaDB 11.4 + lanceur autonome Windows (`pywebview`)** fonctionnant intégralement en local, sans installation sur le poste Windows et sans connexion Internet en salle de classe.

### Points clés de la version 1.1
- **Distribution unique prêts-à-l'emploi (Mode Élève par défaut)** : une seule archive `DoliClasse_Portable_v1.1.zip` hébergée sur [GitHub Releases](https://github.com/romainpucci7-netizen/doliclasse-portable/releases).
- **Activation locale du Mode Enseignant (gratuit)** : les enseignants souhaitant modifier la base pédagogique, préparer des scénarios ou accéder aux repères CCF peuvent demander gratuitement une clé RSA-2048 (`DC1...`) sur le [portail dédié](https://script.google.com/macros/s/AKfycbzqb2PEi_YU0D37e57hmHI0yGJl_FiYr3oqUd01xLJcFbW6FQ92iuk1EbotEeyvXoMG/exec) et l'activer directement dans le logiciel.
- **Manuel métier EPSS v2.0 intégré** : aide contextuelle hors-ligne et tutoriels interactifs pas à pas (Driver.js) adaptés aux profils Élève et Enseignant.
- **Export élève en temps réel** : génération d'une archive de travail élève incluant le dump SQL complet et un manifeste d'intégrité SHA-256.
- **Simulation SMTP hors-ligne** : capture locale des e-mails envoyés depuis Dolibarr dans `Emails_Envoyes/` avec pièces jointes PDF.
- **Conformité RGPD en classe** : fonctionnement 100 % hors-ligne, aucune donnée d'élève ne quitte la clé USB.

---

## Contenu de ce dépôt

Ce dépôt héberge le site GitHub Pages (`docs/`) ainsi que le code source open-source du lanceur Python et du module Dolibarr personnalisé (`src/`), conformément aux obligations de la licence **GNU GPL v3+**.

```text
.
├── docs/
│   ├── index.html               # Page vitrine GitHub Pages
│   └── mentions-legales.html    # Mentions légales & politique RGPD
├── src/
│   ├── Lancer_DoliClasse.exe.config  # Configuration .NET (loadFromRemoteSources / Mark of the Web)
│   ├── lancer_doliclasse.py          # Lanceur de bureau autonome (pywebview)
│   ├── outils_doliclasse.py     # Exports, sauvegardes, vérification RSA-2048
│   ├── smtp_doliclasse.py       # Serveur SMTP local hors-ligne
│   └── custom/doliclasse/       # Module Dolibarr personnalisé + manuel EPSS v2.0
├── LICENSE                      # Licence GNU GPL v3
└── THIRD_PARTY_LICENSES.txt     # Licences des composants tiers embarqués
```

Les exécutables compilés et les binaires de la pile portable (`Lancer_DoliClasse.exe`, Apache, PHP, MariaDB, Dolibarr) ne sont pas versionnés dans Git : ils sont distribués dans l'archive officielle sur [GitHub Releases](https://github.com/romainpucci7-netizen/doliclasse-portable/releases).

---

## Licences et propriété intellectuelle

- **DoliClasse Portable** (lanceur Python et module `custom/doliclasse`) : © Romain PUCCI — Licence **GNU General Public License v3 ou ultérieure (GPL-3.0-or-later)** (voir [LICENSE](LICENSE)).
- **Dolibarr ERP/CRM** : Licence **GNU GPL v3+**.
- **Extraits documentaires issus de WikiDoli (manuel métier EPSS)** : Licence **Creative Commons Attribution - Partage dans les Mêmes Conditions 4.0 International (CC BY-SA 4.0)**.
- **Composants tiers embarqués** (MariaDB, Apache, PHP, Python, pywebview, Driver.js) : voir [THIRD_PARTY_LICENSES.txt](THIRD_PARTY_LICENSES.txt).

## Contact & RGPD

Pour toute demande relative à vos données personnelles (accès, rectification ou suppression d'adresse e-mail enseignant) : [romain.pucci@ac-versailles.fr](mailto:romain.pucci@ac-versailles.fr).
