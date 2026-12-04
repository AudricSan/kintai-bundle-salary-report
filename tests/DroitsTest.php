<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Kintai\Bundles\SalaryReport\Rapports;
use Kintai\Contract\Droits\DroitsMagasin;

/**
 * Le bundle lit ses droits dans le service `DroitsMagasin` du contrat (faux ici, même sémantique que le noyau) : rôle
 * global ou limité à un magasin ; les magasins proposés exigent toutes les permissions ensemble.
 */
final class DroitsTest extends TestCase
{
    public function test_role_global_et_role_de_magasin(): void
    {
        $droits = app(DroitsMagasin::class);
        $this->donner(1, 'salary_report.view', null);
        $this->donner(2, 'salary_report.view', 1);

        $this->assertNull($droits->magasinsPour(1, 'salary_report.view'));
        $this->assertTrue($droits->peut(1, 'salary_report.view', 2));
        $this->assertNotNull($droits->magasinsPour(2, 'salary_report.view'));
        $this->assertSame([1], $droits->magasinsPour(2, 'salary_report.view'));
        $this->assertTrue($droits->peut(2, 'salary_report.view', 1));
        $this->assertFalse($droits->peut(2, 'salary_report.view', 2));
        $this->assertFalse($droits->peut(3, 'salary_report.view', 1));
        $this->assertSame([], $droits->magasinsPour(3, 'salary_report.view'));
    }

    public function test_toutes_les_permissions_sont_exigees_dans_le_meme_magasin(): void
    {
        $this->donner(1, 'salary_report.view', 1);
        $this->donner(1, 'salaries.view', 2); // l'autre droit n'est pas sur le même magasin

        $this->assertFalse($this->lecture(1, 1));
        $this->assertFalse($this->lecture(1, 2));

        $this->donner(1, 'salaries.view', null);
        $this->assertTrue($this->lecture(1, 1));
    }

    /** Lecture d'un rapport de ce magasin par cet acteur (droit du bundle ET `salaries.view`). */
    private function lecture(int $acteurId, int $magasinId): bool
    {
        $peutToutes = new \ReflectionMethod(Rapports::class, 'peutToutes');

        return $peutToutes->invoke(null, $acteurId, ['salary_report.view', 'salaries.view'], $magasinId);
    }
}
