# empointage — Guide d'utilisation

## 1. Mise en place (administrateur)

1. Activez le module **Pointage (temps de travail)** (Configuration → Modules, famille RH).
2. Droits (Utilisateurs & groupes → fiche → Permissions) :
   | Droit | Pour qui |
   |---|---|
   | Pointer et voir ses propres pointages | chaque travailleur (droit par défaut des nouveaux utilisateurs) |
   | Voir les pointages de son équipe | responsables |
   | Corriger les pointages de son équipe | responsables |
   | Étendre la consultation et la correction à tous | RH, direction |
   | Exporter (CSV, PDF) | responsables, RH |
   | Configurer le pointage | administrateur |
3. Sur la fiche de chaque travailleur, champ **Responsable** : la personne qui
   voit et corrige ses pointages (toute la hiérarchie en dessous d'elle).
4. **Configuration** du module : conservation (5 ans minimum), adresse IP
   (désactivée par défaut ; donnée personnelle), purge.
5. Informez les travailleurs (règlement de travail, notice RGPD) : quelles
   données sont enregistrées, pourquoi, combien de temps, qui y accède.

## 2. Pointer (travailleur)

- Menu **Pointage → Mon pointage**, ou le widget **Pointage** de la page
  d'accueil (à ajouter via « Gérer les widgets » s'il n'apparaît pas).
- Boutons selon l'état : *Arrivée* → *Début de pause* / *Départ* → *Fin de
  pause* / *Départ*. Une pause se termine aussi par un départ.
- L'heure est celle du serveur au moment du clic, elle ne se saisit pas.
- Note facultative (« télétravail », « chantier X »…).
- Oubli : prévenez votre responsable, qui ajoute ou corrige le pointage avec
  un motif. Si vous avez oublié votre départ la veille, le bouton *Arrivée*
  est de nouveau proposé dès le lendemain : la journée oubliée apparaît avec
  l'alerte « Pas de départ » pour votre responsable.

## 3. Mes pointages

**Pointage → Mes pointages** : le mois jour par jour, avec les pauses, le
temps de travail, les totaux de semaine (lundi à dimanche) et du mois. Les
pointages annulés ou remplacés restent affichés barrés ; survolez-les pour
voir le motif, l'auteur et la date de la correction. Le tableau
**Corrections** les reprend toutes.

Une journée qui passe minuit (travail de nuit) compte pour le jour de
l'arrivée. Les changements d'heure sont pris en compte (une nuit d'octobre
peut durer une heure de plus).

## 4. Équipe et corrections (responsable)

- **Pointage → Équipe** : chaque travailleur du mois, son état actuel, ses
  jours prestés, son total et le nombre d'alertes.
- Ouvrez un travailleur :
  - **Ajouter un pointage oublié** : type, date, heure (heure de Bruxelles),
    motif ;
  - crayon : **remplacer** un pointage (nouvelle heure ou nouveau type) ;
  - croix : **annuler** un pointage.
  Le motif est obligatoire. L'original n'est jamais effacé. Vous ne pouvez pas
  corriger vos propres pointages.
- **Alertes** : *Pas de départ*, *Pause non terminée*, *Plus de 11 h*,
  *Repos < 11 h* (entre deux journées), *Séquence incohérente* (par exemple
  une fin de pause sans début). Ce sont des signaux pour vérifier, pas un
  calcul légal.

## 5. Exports

Sur la page d'un travailleur (droit Exporter) :
- **PDF du mois** : jours et totaux, journal complet (y compris annulés et
  remplacés, avec origine, date et auteur de l'enregistrement), corrections ;
- **CSV (journal)** : une ligne par pointage avec statut et correction ;
- **CSV (jours)** : une ligne par jour (temps de travail, pauses, minutes,
  alertes).
Les fichiers sont produits à la demande et ne sont pas stockés sur le serveur.

## 6. Conservation et purge

Les pointages sont conservés au moins 5 ans. Désactiver le module ou
supprimer un utilisateur ne supprime aucun pointage. Dans la configuration,
la purge supprime définitivement les pointages plus anciens que la durée de
conservation (après confirmation) ; les pointages visés par une correction
récente sont gardés.
