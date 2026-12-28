# DoliClasse Portable v1.1

PGI pédagogique **100 % hors-ligne sur clé USB** pour les classes d'Économie-Gestion (2nde GATL, Bac Pro AGOrA, STMG, BTS), basé sur **Dolibarr 24.0.3**, **PHP 8.4**, **Apache**, **MariaDB 11.4** et un lanceur autonome Windows (`Lancer_DoliClasse.exe`).

## Nouveautés de la version 1.1.0

- **Manuel métier EPSS v2.0 intégré** : 24 écrans métiers documentés, 58 étapes guidées interactives (Driver.js), dictionnaire des champs (`guide_metier.min.json`) et verrouillage de la bascule Vue Enseignant / repères CCF aux comptes Enseignant et Admin (`RESTREINDRE_BASCULE_PROFIL = true`, cache-busting `?v=2.3`).
- **Export élève en temps réel** : génération en 1 clic d'une archive complète de rendu élève (`.zip` + dump SQL + PDF + e-mails + manifeste d'intégrité SHA-256).
- **Archive unique — Mode Élève par défaut** : démarrage direct en Mode Élève prêt pour la classe. Les enseignants peuvent activer gratuitement le **Mode Enseignant** localement à l'aide d'une clé RSA-2048 (`DC1...`) obtenue sur le [portail dédié](https://script.google.com/macros/s/AKfycbzqb2PEi_YU0D37e57hmHI0yGJl_FiYr3oqUd01xLJcFbW6FQ92iuk1EbotEeyvXoMG/exec).
- **Base MariaDB purgée proprement** : arrêt InnoDB complet (`--innodb-fast-shutdown=0`), dossiers temporaires et journaux vidés.
- **Compatibilité Windows « Mark of the Web » (`Zone.Identifier`)** : inclusion de `Lancer_DoliClasse.exe.config` (`<loadFromRemoteSources enabled="true" />`) afin d'éviter le blocage `.NET Framework` de `Python.Runtime.dll` après extraction sur clé USB NTFS (aucune commande PowerShell requise).

## Fichiers de cette release

- `DoliClasse_Portable_v1.1.zip` (**285,4 Mo** — `299 213 061 octets` — `18 792 fichiers`)
- `DoliClasse_Portable_v1.1.zip.sha256`

### Empreinte SHA-256 officielle

```text
b744ead91e276dce69894dc68faedb4a3e4d66daad9500b30b50607733b3df7a  DoliClasse_Portable_v1.1.zip
```

Vérification sous Windows PowerShell :

```powershell
Get-FileHash .\DoliClasse_Portable_v1.1.zip -Algorithm SHA256
```

## Démarrage rapide (à savoir avant la 1re installation)

1. **Téléchargez et extrayez obligatoirement toute l'archive** `DoliClasse_Portable_v1.1.zip` sur une clé USB formatée en **NTFS** de préférence (ou un dossier local). **Compter environ 1 heure en général pour décompresser sur clé USB** (plus de 18 700 petits fichiers) : lancez l'extraction au calme et **n'interrompez jamais la fenêtre avant 100 %**. Ne séparez jamais `Lancer_DoliClasse.exe` de son fichier voisin `Lancer_DoliClasse.exe.config`.
2. **Lancez `Lancer_DoliClasse.exe`** dans le dossier extrait `DoliClasse_Portable` et patientez **20 à 60 secondes** (aucune nouvelle extraction lors des séances suivantes).
3. **Au tout premier lancement**, si Windows SmartScreen s'affiche : cliquez sur **Informations complémentaires** puis **Exécuter quand même**.
4. **En fin de séance**, fermez par la croix **[X]**, patientez **15 à 40 secondes** jusqu'à la disparition complète de l'écran de sauvegarde, puis éjectez la clé USB dans Windows avant de la débrancher.

---
Auteur : **Romain PUCCI** • Licences **GNU GPL v3+** & **CC BY-SA 4.0** • Site vitrine : [https://romainpucci7-netizen.github.io/doliclasse-portable/](https://romainpucci7-netizen.github.io/doliclasse-portable/)
