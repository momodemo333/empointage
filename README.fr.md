# empointage — Pointage (enregistrement du temps de travail) pour Dolibarr

[![Licence : GPL v3](https://img.shields.io/badge/licence-GPL%20v3-blue.svg)](LICENSE)
[![Dolibarr](https://img.shields.io/badge/Dolibarr-%E2%89%A5%2021-263c5c.svg)](https://www.dolibarr.org)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.1-777bb4.svg)](https://www.php.net)
[![Dernière version](https://img.shields.io/github/v/release/momodemo333/empointage)](https://github.com/momodemo333/empointage/releases/latest)

**empointage** permet à chaque travailleur de pointer **son arrivée, ses
pauses et son départ** dans Dolibarr ERP/CRM, à l'**heure du serveur**. Le
travailleur voit ses pointages et ses totaux ; le responsable **corrige avec un
motif obligatoire** et l'original reste visible ; un **PDF et un CSV mensuels**
par travailleur sont prêts pour un contrôle. Pensé pour la future
**obligation belge d'enregistrement du temps de travail**, utile partout.

Libre et gratuit (GPL v3). Volontairement simple. 🇬🇧 [Read in English](README.md)

> **Avertissement.** empointage aide à enregistrer le temps de travail.
> L'employeur reste responsable du respect du droit du travail, de
> l'information des travailleurs et du RGPD. Ce projet n'est ni affilié ni
> approuvé par le SPF Emploi, Travail et Concertation sociale.

**Nederlands.** empointage is een gratis tijdsregistratiemodule (prikklok)
voor Dolibarr: elke werknemer registreert aankomst, pauzes en vertrek op het
uur van de server en ziet zijn registraties en totalen per dag, week en maand.
De verantwoordelijke corrigeert met een verplichte reden; de oorspronkelijke
registratie blijft zichtbaar. Maandelijkse PDF- en CSV-export per werknemer,
bewaring van minstens 5 jaar, volledig in het Nederlands, Frans en Engels.

## Captures

| Mon pointage | Mois d'un travailleur (vue du responsable) |
|---|---|
| ![Mon pointage](docs/screenshots/punch.png) | ![Mois](docs/screenshots/month.png) |
| **Équipe** | **Widget de l'accueil** |
| ![Équipe](docs/screenshots/team.png) | ![Widget](docs/screenshots/widget.png) |

## Fonctionnalités

- **Pointer en un clic** : Arrivée, Début de pause, Fin de pause, Départ, sur
  la page « Mon pointage » ou depuis le widget de l'accueil. Seuls les boutons
  permis dans l'état courant sont affichés (pas de départ sans arrivée…).
  L'heure est fixée par le serveur et ne peut pas être saisie. Note
  facultative.
- **Journal en ajout seul** : une ligne par pointage (travailleur, type,
  date-heure UTC, entité, origine, adresse IP facultative). Une correction ne
  modifie ni ne supprime jamais un pointage.
- **Le travailleur voit tout ce qui le concerne** : tous ses pointages, y
  compris les corrections (qui, quand, pourquoi), avec les totaux par jour,
  semaine ISO et mois.
- **Corrections tracées** par le responsable (hiérarchie Dolibarr, champ
  « Responsable » de la fiche utilisateur) ou par un utilisateur ayant le
  droit « tous les travailleurs » : ajouter un pointage oublié, annuler ou
  remplacer un pointage, **motif obligatoire**. L'original reste visible
  (annulé ou remplacé). Personne ne corrige ses propres pointages.
- **Vue Équipe** par mois, avec **alertes** : pas de départ, pause non
  terminée, plus de 11 h dans la journée, moins de 11 h de repos entre deux
  journées, séquence incohérente. Ce sont de simples signaux, pas un calcul
  légal.
- **Exports** : **PDF** mensuel par travailleur (jours et totaux, journal
  complet avec les pointages annulés et remplacés, corrections) et **CSV**
  (journal ou jours). Générés à la volée, rien n'est stocké sur le serveur.
- **Conservation** : au moins **5 ans** (réglage, minimum 5) ; une purge
  facultative ne supprime que ce qui est plus ancien. Supprimer un utilisateur
  Dolibarr conserve ses pointages.
- **Heure belge** : journées à l'heure de Bruxelles, changements d'heure et
  journées qui passent minuit calculés correctement (une nuit compte pour le
  jour de l'arrivée).
- **Droits** : pointer / voir son équipe / corriger / tous les travailleurs /
  exporter / configurer. Multi-société. Français, néerlandais, anglais.
  **Aucune dépendance** aux modules Projets, Feuilles de temps ou Notes de
  frais.

## Cadre légal (Belgique, état au 8 décembre 2026)

- Une obligation générale d'enregistrer le temps de travail est **en
  préparation** en Belgique : un avant-projet de loi du ministre de l'Emploi
  insérerait un article 38quinquies dans la loi sur le travail du 16 mars 1971
  (avis du Conseil national du Travail n° 2.499 du 30 septembre 2026). **Elle
  n'est pas votée.** La date du 1er janvier 2027 a été abandonnée le
  17 novembre 2026 ; aucune nouvelle date n'est connue.
- Elle découle des arrêts de la Cour de justice de l'UE **C-55/18** (CCOO,
  2019) et **C-531/23** (Loredas, 2024) : l'employeur doit disposer d'un
  système **objectif, fiable et accessible** qui enregistre le temps de
  travail journalier. L'avant-projet laisse le libre choix du système, prévoit
  une conservation de **5 ans**, et un enregistrement automatique sur la seule
  base de l'horaire ne suffirait pas.
- Déjà obligatoire aujourd'hui (inchangé) : le suivi du temps de travail en
  **horaires flottants** et l'enregistrement des dérogations à l'horaire des
  **travailleurs à temps partiel**.

Ce que couvre empointage dès maintenant : arrivée, pauses et départ de chaque
journée, enregistrés par le travailleur à l'heure du serveur, accessibles au
travailleur, corrections tracées (auteur, date, motif), export mensuel,
conservation d'au moins 5 ans. Hors périmètre de la 1.0 : calcul des heures
supplémentaires et de la paie, horaires théoriques et enregistrement des
seuls écarts, badges/NFC/QR, géolocalisation. **Le module sera mis à jour
quand les règles belges définitives seront connues.**

L'information des travailleurs (règlement de travail, notice RGPD) revient à
l'employeur. La conservation de l'adresse IP est désactivée par défaut.

## Installation

Prérequis : Dolibarr **21 ou plus récent**, PHP **8.1 ou plus récent**, MySQL
ou MariaDB (pas PostgreSQL).

1. Téléchargez `module_empointage-x.y.z.zip` dans la
   [dernière version](https://github.com/momodemo333/empointage/releases/latest)
   (gardez le nom du fichier : Dolibarr n'accepte que
   `module_<nom>-<version>.zip`).
2. Dans Dolibarr : **Configuration → Modules → Déployer/installer un module
   externe**, envoyez le zip. Ou décompressez-le dans `htdocs/custom/`
   (dossier `htdocs/custom/empointage`).
3. Activez **Pointage (temps de travail)** dans Configuration → Modules
   (famille RH).
4. Donnez les droits (Utilisateurs & groupes → Permissions) : « Pointer » aux
   travailleurs (droit par défaut des nouveaux utilisateurs), « Voir son
   équipe », « Corriger son équipe » et « Exporter » aux responsables, « Tous
   les travailleurs » aux RH si besoin.
5. Renseignez le « Responsable » de chaque travailleur sur sa fiche
   utilisateur : c'est l'équipe du responsable.

Depuis Git : `git clone https://github.com/momodemo333/empointage.git
htdocs/custom/empointage` (le zip est préférable en production).

Mise à jour : déployez le nouveau zip par-dessus l'ancien ; la base est mise à
jour automatiquement au chargement de page suivant. Désactiver le module ne
supprime jamais aucun pointage.

## Utilisation

- **Travailleur** : menu du haut *Pointage* → *Mon pointage*, ou le widget de
  l'accueil. *Mes pointages* affiche le mois avec les totaux et les
  corrections.
- **Responsable** : *Équipe* liste les travailleurs du mois avec total et
  alertes ; ouvrez un travailleur pour corriger (crayon = remplacer, croix =
  annuler, *Ajouter un pointage oublié*) et pour exporter le PDF ou le CSV.
- **Administrateur** : *Configuration* (adresse IP, conservation, purge).

Guide complet : [docs/USER-GUIDE.md](docs/USER-GUIDE.md) ·
[docs/USER-GUIDE-EN.md](docs/USER-GUIDE-EN.md) (EN).

## Limites connues

- Le fuseau des journées est Europe/Brussels (constante `EMPOINTAGE_TIMEZONE`
  pour le changer).
- Oubli de départ : dès le lendemain, le travailleur peut pointer une
  nouvelle arrivée (la journée ouverte est alors close à son dernier
  pointage) ; une journée restée ouverte plus de 16 heures affiche l'alerte
  « Pas de départ » au responsable.
- Une journée encore ouverte compte jusqu'à son dernier pointage (la page
  « Mon pointage » affiche un compteur en direct) : les chiffres d'une
  journée ne dépendent pas du moment où on les imprime.
- Au passage à l'heure d'hiver, une correction saisie entre 02:00 et 02:59
  est prise comme la seconde occurrence (heure d'hiver).
- L'équipe d'un responsable est la hiérarchie Dolibarr (champ
  « Responsable ») : si vos utilisateurs peuvent modifier leur propre fiche,
  ils peuvent changer de responsable ; retirez ce droit au besoin. Le droit
  « Pointer » est donné par défaut aux nouveaux utilisateurs.
- MySQL et MariaDB uniquement (PostgreSQL est refusé à l'activation).
- Un pointage se corrige une fois ; pour changer un remplacement, corrigez le
  nouveau pointage.
- Les alertes (11 h, repos) sont des signaux, pas un contrôle des limites
  légales de votre commission paritaire.
- L'heure vient du serveur Dolibarr : gardez son horloge synchronisée (NTP).

## Développement

```bash
composer install
make lint
make test                 # tests unitaires (règles pures, DST, minuit, séquences)
php tests/Integration/run_integration.php   # sur une instance de test, annulé
make build-release        # dist/module_empointage-x.y.z.zip + .sha256
```

Voir [CONTRIBUTING.md](CONTRIBUTING.md). Failles de sécurité :
[SECURITY.md](SECURITY.md).

## Licence et auteur

GPL v3 ou ultérieure — voir [LICENSE](LICENSE).

Réalisé par **Morgan Demoulin — [E-dem](https://www.e-dem.com/fr/produits/empointage)**,
intégrateur Dolibarr en Belgique. Issues et pull requests bienvenues ; support
commercial et développements sur mesure possibles via E-dem.
