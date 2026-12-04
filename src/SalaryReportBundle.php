<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport;

use Kintai\Contract\Bundle;
use Kintai\Contract\Navigation;

/**
 * Bundle officiel « rapports de salaire » : rapports mensuels par magasin ou par employé, préremplis depuis les shifts
 * (coût calculé par le service `CalculCout` du noyau, contrat révision 5, droits par magasin par `DroitsMagasin`, révision 6) et les rapports journaliers validés (ventes),
 * cycle brouillon -> finalisé avec montants figés, et page imprimable A4. Données sensibles : chaque accès exige aussi
 * `salaries.view` du noyau sur le magasin.
 */
final class SalaryReportBundle extends Bundle
{
    public function routes(): string
    {
        return 'routes.php';
    }

    public function vues(): string
    {
        return 'resources/views';
    }

    public function langues(): string
    {
        return 'lang';
    }

    public function migrations(): string
    {
        return 'database/migrations';
    }

    /**
     * Toutes évaluées par magasin, et toujours avec `salaries.view` du noyau. `view` : lire les rapports ; `create` : créer,
     * modifier, recalculer et supprimer un brouillon ; `finalize` : figer un rapport ; `delete` : supprimer un rapport
     * (finalisé compris) ; `export` : page imprimable.
     *
     * @return array<string, list<string>>
     */
    public function permissions(): array
    {
        return ['salary_report' => ['view', 'create', 'finalize', 'delete', 'export']];
    }

    /** @return list<Navigation> */
    public function navigation(): array
    {
        return [new Navigation('salary_report.nav', 'index', 'salary_report.view', 74)];
    }
}
