# kintai-bundle-salary-report

Bundle officiel **rapports de salaire** de Kintai (slug `salary-report`, contrat révision 6) : rapports mensuels par magasin ou par
employé, préremplis depuis les shifts et les rapports journaliers validés, cycle brouillon puis finalisé (montants figés), page
imprimable A4 (PDF par le navigateur).

## Fonctionnement

- **Coût : jamais recalculé ici.** Le coût (taux de l'employé historisés, taux par type de shift, majorations, ajustements) vient de
  `Kintai\Contract\Salaires\CalculCout::coutPeriode` (révision 5), toujours pour le magasin demandé. Les shifts sans taux sont comptés
  à part (« sans taux », affichés et figés), jamais comme un coût de 0. Les heures (heures-hommes, taux moyen) sont lues dans `shifts`
  pour l'affichage seulement : le contrat n'en rend pas.
- **Ventes** : somme des rapports journaliers **validés** du magasin pour le mois (table du bundle `daily-report`, lecture directe gardée
  par `Schema::hasTable` ; le contrat n'expose aucun lecteur de ventes), convertie des centimes en unité de la devise. Modifiable à la
  main (alors jamais écrasée par le recalcul). Pas de ventes pour un rapport d'employé.
- **Cycle** `draft` -> `finalized`. Brouillon : modifier (ventes, trois retenues saisies, responsable, remarques), « recalculer »
  (taux actuels), supprimer. **Finaliser** recalcule une dernière fois puis fige (montants, lignes par employé, noms, devise, auteur et
  date) : un rapport finalisé ne bouge plus quand un taux change. Rouvrir : non porté. L'ancien bundle n'avait aucun cycle : c'est une
  nouveauté.
- **Un rapport par magasin, mois et employé** (index unique ; `employee_id` 0 = rapport du magasin).
- **Page** `/extensions/salary-report` : liste filtrée, création (magasin, employé facultatif, mois), fiche, modification, version
  imprimable `…/{rapport}/imprimer` (HTML A4, `@page`, `<style nonce>`, aucun script, sans mise en page du noyau).
  Toutes les pages sont servies `Cache-Control: no-store, private`.
- **Aucun journal, aucune notification** : aucun montant ni nom ne sort de la réponse HTTP.

## Permissions

`salary_report.view` (lire), `create` (créer, modifier, recalculer, supprimer un brouillon), `finalize`, `delete` (supprimer, finalisé
compris), `export` (imprimer). Toutes par magasin (un rôle global vaut pour tous). **Chaque accès exige en plus `salaries.view` du
noyau sur le magasin** (liste, fiche, impression, rapport finalisé compris : le bundle revérifie à chaque lecture). Rapport hors
périmètre ou sans `salaries.view` : 404 identique à un rapport inexistant ; action interdite sur un rapport lisible : 403.

## Limites connues et non porté

- Droits par magasin calculés par le service `DroitsMagasin` du contrat (révision 6), sans lecture des tables de rôles du noyau.
- Lecture directe de `shifts` (heures) et de `daily_report_rapports` (ventes) : couplage au schéma du noyau et du daily-report.
- Non porté de l'ancien bundle : API REST, PDF serveur (aperçu, téléchargement, export groupé), export JSON, e-mail, retenues
  calculées (`member-deductions` et réglages de retenues du magasin : absents du noyau, saisie manuelle ici), salaire en main propre
  et virement, embauches et démissions du mois, détail jour par jour et fenêtre de recalcul AJAX, journal d'activité et webhooks,
  reprise des anciennes données, réouverture d'un rapport finalisé, notifications.
- Un brouillon peut être finalisé avec des shifts sans taux (avertissement affiché et imprimé, nombre figé).

## Tests

`../kintai-app/vendor/bin/phpunit` depuis ce dossier (`KINTAI_APP_PATH` pour un autre emplacement du noyau). Les tests utilisent un
faux `CalculCout` ; le vrai service est vérifié par un test d'activation dans l'application.

## Analyse statique

PHPStan niveau 6, sans baseline (`phpstan.neon`). Le bundle n'a pas de `vendor` : on utilise le binaire de l'application hôte (larastan inclus). Depuis la racine du bundle :

```
KINTAI_APP_PATH=D:/audri/Xamp/htdocs/kintai-app ../kintai-app/vendor/bin/phpstan analyse -c phpstan.neon --no-progress --memory-limit=1G
```
