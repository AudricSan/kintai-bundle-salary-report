<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Kintai\Bundles\SalaryReport\Droits;

/** Périmètre des permissions : rôle global ou limité à un magasin ; plusieurs permissions exigées ensemble. */
final class DroitsTest extends TestCase
{
    public function test_role_global_et_role_de_magasin(): void
    {
        $this->donner(1, 'salary_report.view', null);
        $this->donner(2, 'salary_report.view', 1);

        $this->assertTrue(Droits::global(1, 'salary_report.view'));
        $this->assertTrue(Droits::peut(1, 'salary_report.view', 2));
        $this->assertFalse(Droits::global(2, 'salary_report.view'));
        $this->assertSame([1], Droits::magasins(2, 'salary_report.view'));
        $this->assertTrue(Droits::peut(2, 'salary_report.view', 1));
        $this->assertFalse(Droits::peut(2, 'salary_report.view', 2));
        $this->assertFalse(Droits::peut(3, 'salary_report.view', 1));
    }

    public function test_toutes_les_permissions_sont_exigees_dans_le_meme_magasin(): void
    {
        $this->donner(1, 'salary_report.view', 1);
        $this->donner(1, 'salaries.view', 2); // l'autre droit n'est pas sur le même magasin

        $this->assertFalse(Droits::peutToutes(1, ['salary_report.view', 'salaries.view'], 1));
        $this->assertFalse(Droits::peutToutes(1, ['salary_report.view', 'salaries.view'], 2));

        $this->donner(1, 'salaries.view', null);
        $this->assertTrue(Droits::peutToutes(1, ['salary_report.view', 'salaries.view'], 1));
    }
}
