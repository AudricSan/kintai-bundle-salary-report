<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Illuminate\Container\Container;
use Illuminate\Contracts\Routing\ResponseFactory as ContratReponses;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\ResponseFactory;
use Illuminate\View\Factory;
use Kintai\Bundles\SalaryReport\Http\RapportsController;
use Kintai\Bundles\SalaryReport\Rapports;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Le contrôleur ne décide rien, mais toute page de salaire part sans cache et la vue ne reçoit que ce que l'acteur peut voir. */
final class ControleurTest extends TestCase
{
    /** @var list<array{string, array<string, mixed>}> */
    private array $rendus = [];

    /** @return list<array{string, array<string, mixed>}> */
    private function rendus(): array
    {
        return $this->rendus;
    }

    private function vider(): void
    {
        $this->rendus = [];
    }

    private function controleur(): RapportsController
    {
        $vue = $this->createStub(View::class);
        $vue->method('render')->willReturn('<html>ok</html>');

        $fabrique = $this->createStub(Factory::class);
        $fabrique->method('first')->willReturnCallback(function (array $noms, array $donnees = []) use ($vue): View {
            $this->rendus[] = [$noms[0], $donnees];

            return $vue;
        });

        // Le helper `response()` du contrôleur résout la fabrique de réponses.
        Container::getInstance()->instance(ContratReponses::class, new ResponseFactory($fabrique, $this->createStub(Redirector::class)));

        return new RapportsController($fabrique);
    }

    private function requete(int $acteur, int $rapport = 0): Request
    {
        $requete = Request::create('/extensions/salary-report', 'GET');
        $requete->setUserResolver(fn () => (object) ['id' => $acteur]);
        $requete->setRouteResolver(fn () => new class($rapport)
        {
            public function __construct(private readonly int $rapport) {}

            public function parameter(string $cle): int
            {
                return $this->rapport;
            }
        });

        return $requete;
    }

    public function test_toutes_les_pages_sont_servies_sans_cache(): void
    {
        $this->gerant(1, 1);
        $this->membre(2, 1);
        $this->calcul->taux = [2 => 1000];
        $this->shift(1, 2, '2026-11-03');
        $id = Rapports::creer(1, 1, 0, '2026-11');
        $c = $this->controleur();

        foreach ([$c->index($this->requete(1)), $c->create($this->requete(1)), $c->show($this->requete(1, $id)), $c->edit($this->requete(1, $id)), $c->imprimer($this->requete(1, $id))] as $reponse) {
            $this->assertSame('no-store, private', $reponse->headers->get('Cache-Control'));
            $this->assertSame(200, $reponse->getStatusCode());
        }

        $this->assertSame(['salary-report::index', 'salary-report::formulaire', 'salary-report::fiche', 'salary-report::formulaire', 'salary-report::impression'], array_column($this->rendus(), 0));
    }

    public function test_sans_salaries_view_show_et_impression_sont_introuvables_et_rien_n_est_rendu(): void
    {
        $this->gerant(1, 1);
        $id = Rapports::creer(1, 1, 0, '2026-11');
        $this->donner(2, ['salary_report.view', 'salary_report.export', 'salary_report.create'], 1);
        $this->vider();
        $c = $this->controleur();

        foreach (['show', 'edit', 'imprimer'] as $action) {
            try {
                $c->$action($this->requete(2, $id));
                $this->fail("{$action} rendu sans salaries.view");
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, count($this->rendus()));
        // La liste, elle, ne montre rien à qui n'a pas `salaries.view`.
        $c->index($this->requete(2));
        $this->assertSame([], $this->rendus()[0][1]['rapports']);
        $this->assertSame([], $this->rendus()[0][1]['magasins']);
    }

    public function test_l_impression_exige_le_droit_export(): void
    {
        $this->gerant(1, 1);
        $id = Rapports::creer(1, 1, 0, '2026-11');
        $this->donner(2, ['salary_report.view', 'salaries.view'], 1);

        $this->expectException(NotFoundHttpException::class);
        $this->controleur()->imprimer($this->requete(2, $id));
    }
}
