<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\SalaryReport\Rapports;
use Kintai\Contract\Salaires\CalculRefuse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Règles métier des rapports de salaire : calcul par le contrat, cycle, montants figés, droits stricts par magasin. */
final class RapportsTest extends TestCase
{
    private const MOIS = '2026-11';

    protected function setUp(): void
    {
        parent::setUp();

        // Alice (1) gère la paie du magasin 1 ; Bob (2) et Carl (3) y travaillent ; Dora (4) travaille au magasin 2.
        $this->gerant(1, 1);
        $this->membre(2, 1);
        $this->membre(3, 1);
        $this->membre(4, 2);
        $this->calcul->taux = [2 => 1000, 3 => 1500, 4 => 2000];

        $this->shift(1, 2, '2026-11-03', 480);
        $this->shift(1, 2, '2026-11-10', 240);
        $this->shift(1, 3, '2026-11-04', 600);
        $this->shift(2, 4, '2026-11-04', 480);
        $this->shift(1, 2, '2026-10-31', 480); // hors mois
        $this->shift(1, 2, '2026-12-01', 480); // hors mois
    }

    private function brouillon(int $employe = 0): int
    {
        return Rapports::creer(1, 1, $employe, self::MOIS);
    }

    private function ventes(string $jour, int $centimes, string $statut, int $store = 1): void
    {
        if (! Schema::hasTable('daily_report_rapports')) {
            Schema::create('daily_report_rapports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->date('report_date');
                $table->unsignedBigInteger('sales_cents')->default(0);
                $table->string('status', 10);
            });
        }

        DB::table('daily_report_rapports')->insert(['store_id' => $store, 'report_date' => $jour, 'sales_cents' => $centimes, 'status' => $statut]);
    }

    public function test_un_rapport_de_magasin_est_prepare_avec_le_cout_du_contrat(): void
    {
        $id = $this->brouillon();
        $rapport = Rapports::ouvrir(1, $id);

        // Bob : (480 + 240) / 60 x 1000 = 12 000 ; Carl : 600 / 60 x 1500 = 15 000 ; rien du magasin 2 ni des autres mois.
        $this->assertSame(27000, (int) $rapport->staff_cost);
        $this->assertSame(1320, (int) $rapport->man_minutes);
        $this->assertSame(2, (int) $rapport->active_employees);
        $this->assertSame(0, (int) $rapport->no_rate_count);
        $this->assertSame('JPY', $rapport->currency);
        $this->assertSame('draft', $rapport->status);
        $this->assertSame('2026-11-01', $rapport->period_from);
        $this->assertSame('2026-11-30', $rapport->period_to);
        $this->assertSame('Alice', $rapport->person_in_charge);
        $this->assertSame(0, (int) $rapport->employee_id);

        $lignes = Rapports::lignes($id);
        $this->assertSame(['Bob', 'Carl'], array_map(fn ($l) => $l->employee_name, $lignes));
        $this->assertSame([12000, 15000], array_map(fn ($l) => (int) $l->amount, $lignes));
        $this->assertSame([720, 600], array_map(fn ($l) => (int) $l->minutes, $lignes));

        // Le contrat est toujours interrogé pour le magasin demandé, par l'acteur.
        $this->assertSame([[1, '2026-11-01', '2026-11-30', null, 1]], $this->calcul->appels);
    }

    public function test_un_shift_sans_taux_est_compte_a_part_et_pas_comme_zero(): void
    {
        unset($this->calcul->taux[3]);

        $rapport = Rapports::ouvrir(1, $this->brouillon());

        $this->assertSame(12000, (int) $rapport->staff_cost);
        $this->assertSame(1, (int) $rapport->no_rate_count);
    }

    public function test_un_rapport_d_employe_ne_porte_que_ses_shifts_et_pas_de_ventes(): void
    {
        $this->ventes('2026-11-05', 500000, 'validated');
        $id = $this->brouillon(2);
        $rapport = Rapports::ouvrir(1, $id);

        $this->assertSame(12000, (int) $rapport->staff_cost);
        $this->assertSame('Bob', $rapport->employee_name);
        $this->assertSame(0, (int) $rapport->sales_amount);
        $this->assertSame(1, (int) $rapport->active_employees);
        $this->assertSame([[1, '2026-11-01', '2026-11-30', 2, 1]], $this->calcul->appels);
    }

    public function test_les_ventes_viennent_des_seuls_rapports_journaliers_valides_du_magasin_et_du_mois(): void
    {
        $this->ventes('2026-11-05', 123456, 'validated');
        $this->ventes('2026-11-06', 100050, 'validated');
        $this->ventes('2026-11-07', 999999, 'draft');
        $this->ventes('2026-11-08', 999999, 'submitted');
        $this->ventes('2026-11-09', 999999, 'validated', 2);
        $this->ventes('2026-10-31', 999999, 'validated');

        // (123456 + 100050) centimes = 2235,06 -> 2235 ; conversion unique en unité de la devise.
        $this->assertSame(2235, (int) Rapports::ouvrir(1, $this->brouillon())->sales_amount);
    }

    public function test_sans_daily_report_les_ventes_restent_a_zero(): void
    {
        $this->assertSame(0, (int) Rapports::ouvrir(1, $this->brouillon())->sales_amount);
    }

    public function test_net_et_taux_moyen_sont_derives(): void
    {
        $id = $this->brouillon();
        Rapports::modifier(1, $id, ['sales_amount' => '', 'withholding_tax' => '1 000', 'residence_tax' => '500', 'other_deductions' => '250']);
        $rapport = Rapports::ouvrir(1, $id);

        $this->assertSame(1750, Rapports::retenues($rapport));
        $this->assertSame(25250, Rapports::net($rapport));
        $this->assertSame(1227, Rapports::tauxMoyen($rapport)); // 27000 x 60 / 1320
    }

    public function test_creation_refusee_sans_droit_du_bundle_ou_sans_salaries_view_ou_hors_magasin(): void
    {
        $this->donner(2, ['salary_report.create'], 1); // pas de salaries.view
        $this->donner(3, ['salaries.view'], 1); // pas de droit du bundle
        $this->donner(5, ['salary_report.create', 'salaries.view'], 2); // autre magasin

        foreach ([2, 3, 5] as $acteur) {
            try {
                Rapports::creer($acteur, 1, 0, self::MOIS);
                $this->fail("l'acteur {$acteur} ne devrait pas pouvoir créer");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, DB::table('salary_report_rapports')->count());
        $this->assertSame([], $this->calcul->appels, 'aucun calcul avant le contrôle des droits');
    }

    public function test_un_seul_rapport_par_magasin_mois_et_employe(): void
    {
        $this->brouillon();
        $this->brouillon(2);
        $this->assertSame(2, DB::table('salary_report_rapports')->count());

        foreach ([0, 2] as $employe) {
            try {
                $this->brouillon($employe);
                $this->fail('doublon accepté');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('target_month', $e->errors());
            }
        }

        $this->assertSame(2, DB::table('salary_report_rapports')->count());
    }

    public function test_employe_hors_magasin_et_mois_invalides_refuses(): void
    {
        foreach ([[4, self::MOIS, 'employee_id'], [2, '2099-01', 'target_month'], [2, '2026-13', 'target_month'], [2, 'abc', 'target_month']] as [$employe, $mois, $champ]) {
            try {
                Rapports::creer(1, 1, $employe, $mois);
                $this->fail('accepté');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($champ, $e->errors());
            }
        }
    }

    public function test_le_mois_en_cours_est_juge_au_fuseau_du_magasin(): void
    {
        // 1er décembre 00:30 à Tokyo = 30 novembre 15:30 UTC.
        $maintenant = CarbonImmutable::parse('2026-11-30 15:30:00', 'UTC');
        $this->fuseau(1, 'Asia/Tokyo');

        $this->assertGreaterThan(0, Rapports::creer(1, 1, 0, '2026-12', $maintenant));

        // Même instant pour un magasin en UTC : décembre est encore dans le futur.
        $this->fuseau(1, 'UTC');
        $this->expectException(ValidationException::class);
        Rapports::creer(1, 1, 2, '2026-12', $maintenant);
    }

    public function test_un_refus_du_calcul_est_traduit(): void
    {
        $this->calcul->refus = new CalculRefuse('droit manquant', true);
        try {
            $this->brouillon();
            $this->fail();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        $this->calcul->refus = new CalculRefuse('période invalide');
        $this->expectException(ValidationException::class);
        $this->brouillon();
    }

    public function test_modification_du_brouillon(): void
    {
        $id = $this->brouillon();
        Rapports::modifier(1, $id, ['sales_amount' => '1 234 567', 'withholding_tax' => '10', 'residence_tax' => '20', 'other_deductions' => '30', 'person_in_charge' => ' Dupont ', 'remarks' => 'RAS']);
        $rapport = Rapports::ouvrir(1, $id);

        $this->assertSame(1234567, (int) $rapport->sales_amount);
        $this->assertSame(1, (int) $rapport->sales_manual);
        $this->assertSame('Dupont', $rapport->person_in_charge);
        $this->assertSame('RAS', $rapport->remarks);
        $this->assertSame(60, Rapports::retenues($rapport));
    }

    public function test_montants_invalides_refuses(): void
    {
        $id = $this->brouillon();

        foreach (['-5', '12,5', '1.5', 'abc', '9999999999999'] as $saisie) {
            try {
                Rapports::modifier(1, $id, ['sales_amount' => '0', 'withholding_tax' => $saisie]);
                $this->fail("{$saisie} accepté");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('withholding_tax', $e->errors());
            }
        }
    }

    public function test_une_vente_inchangee_n_est_pas_saisie_a_la_main_et_suit_le_recalcul(): void
    {
        $this->ventes('2026-11-05', 100000, 'validated');
        $id = $this->brouillon();
        Rapports::modifier(1, $id, ['sales_amount' => '1000', 'withholding_tax' => '0']);
        $this->assertSame(0, (int) Rapports::ouvrir(1, $id)->sales_manual);

        $this->ventes('2026-11-06', 50000, 'validated');
        Rapports::recalculer(1, $id);
        $this->assertSame(1500, (int) Rapports::ouvrir(1, $id)->sales_amount);

        // Saisie à la main : plus jamais écrasée.
        Rapports::modifier(1, $id, ['sales_amount' => '42']);
        $this->ventes('2026-11-07', 50000, 'validated');
        Rapports::recalculer(1, $id);
        $this->assertSame(42, (int) Rapports::ouvrir(1, $id)->sales_amount);
    }

    public function test_le_recalcul_d_un_brouillon_prend_le_nouveau_taux_et_conserve_les_saisies(): void
    {
        $id = $this->brouillon();
        Rapports::modifier(1, $id, ['withholding_tax' => '700', 'remarks' => 'note']);

        $this->calcul->taux[2] = 2000;
        Rapports::recalculer(1, $id);
        $rapport = Rapports::ouvrir(1, $id);

        $this->assertSame(24000 + 15000, (int) $rapport->staff_cost);
        $this->assertSame([24000, 15000], array_map(fn ($l) => (int) $l->amount, Rapports::lignes($id)));
        $this->assertSame(700, (int) $rapport->withholding_tax);
        $this->assertSame('note', $rapport->remarks);
    }

    public function test_un_rapport_finalise_ne_bouge_plus_quand_le_taux_change(): void
    {
        $id = $this->brouillon();
        Rapports::modifier(1, $id, ['withholding_tax' => '1000']);
        Rapports::finaliser(1, $id);

        $fige = Rapports::ouvrir(1, $id);
        $this->assertSame('finalized', $fige->status);
        $this->assertSame(1, (int) $fige->finalized_by);
        $this->assertNotNull($fige->finalized_at);
        $this->assertSame(27000, (int) $fige->staff_cost);

        // Le taux change : le contrat rend maintenant autre chose, le rapport finalisé garde l'ancien montant.
        $this->calcul->taux[2] = 5000;
        $this->calcul->taux[3] = 5000;
        $this->assertNotSame(27000, $this->calcul->coutPeriode(1, '2026-11-01', '2026-11-30', null, 1)['total']);

        $apres = Rapports::ouvrir(1, $id);
        $this->assertSame(27000, (int) $apres->staff_cost);
        $this->assertSame(26000, Rapports::net($apres));
        $this->assertSame([12000, 15000], array_map(fn ($l) => (int) $l->amount, Rapports::lignes($id)));
        $this->assertSame((string) $fige->calculated_at, (string) $apres->calculated_at);

        // Aucune écriture possible sur un rapport finalisé.
        foreach ([
            fn () => Rapports::modifier(1, $id, ['withholding_tax' => '1']),
            fn () => Rapports::recalculer(1, $id),
            fn () => Rapports::finaliser(1, $id),
        ] as $ecriture) {
            try {
                $ecriture();
                $this->fail('écriture acceptée sur un rapport finalisé');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(27000, (int) Rapports::ouvrir(1, $id)->staff_cost);
    }

    public function test_la_finalisation_recalcule_une_derniere_fois(): void
    {
        $id = $this->brouillon();
        $this->calcul->taux[2] = 2000; // brouillon périmé

        Rapports::finaliser(1, $id);

        $this->assertSame(39000, (int) Rapports::ouvrir(1, $id)->staff_cost);
    }

    public function test_la_finalisation_exige_son_droit(): void
    {
        $this->donner(2, ['salary_report.view', 'salary_report.create', 'salaries.view'], 1);
        $id = $this->brouillon();

        $this->expectException(AuthorizationException::class);
        Rapports::finaliser(2, $id);
    }

    public function test_suppression_d_un_brouillon_et_d_un_finalise(): void
    {
        // Brouillon : `create` suffit ; finalisé : `delete` seulement.
        $this->donner(2, ['salary_report.view', 'salary_report.create', 'salaries.view'], 1);
        $brouillon = $this->brouillon();
        Rapports::supprimer(2, $brouillon);
        $this->assertSame(0, DB::table('salary_report_rapports')->count());
        $this->assertSame(0, DB::table('salary_report_lignes')->count());

        $final = $this->brouillon();
        Rapports::finaliser(1, $final);

        try {
            Rapports::supprimer(2, $final);
            $this->fail('suppression sans delete');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        Rapports::supprimer(1, $final);
        $this->assertSame(0, DB::table('salary_report_rapports')->count());
        $this->assertSame(0, DB::table('salary_report_lignes')->count());

        // Le mois peut être recréé.
        $this->assertGreaterThan(0, $this->brouillon());
    }

    public function test_sans_salaries_view_le_rapport_est_introuvable_meme_finalise(): void
    {
        $brouillon = $this->brouillon();
        $final = $this->brouillon(2);
        Rapports::finaliser(1, $final);

        // Droits complets du bundle, mais pas `salaries.view`.
        $this->donner(2, ['salary_report.view', 'salary_report.create', 'salary_report.finalize', 'salary_report.delete', 'salary_report.export'], 1);

        foreach ([$brouillon, $final] as $id) {
            try {
                Rapports::ouvrir(2, $id);
                $this->fail('rapport lisible sans salaries.view');
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame([], Rapports::lister(2));
        $this->assertSame([], Rapports::magasinsLisibles(2));
        $this->assertSame([], Rapports::magasinsDeCreation(2));

        // L'inverse aussi : `salaries.view` seul ne suffit pas.
        $this->donner(3, ['salaries.view'], 1);
        $this->expectException(NotFoundHttpException::class);
        Rapports::ouvrir(3, $final);
    }

    public function test_un_droit_sur_le_magasin_1_ne_donne_rien_sur_le_magasin_2(): void
    {
        $this->gerant(5, 2);
        $autre = Rapports::creer(5, 2, 0, self::MOIS);
        $mien = $this->brouillon();

        $this->assertSame(2000 * 8, (int) Rapports::ouvrir(5, $autre)->staff_cost);

        foreach ([[1, $autre], [5, $mien]] as [$acteur, $id]) {
            foreach ([Rapports::ouvrir(...), Rapports::recalculer(...), Rapports::finaliser(...), Rapports::supprimer(...)] as $action) {
                try {
                    $action($acteur, $id);
                    $this->fail('action acceptée hors périmètre');
                } catch (NotFoundHttpException) {
                    $this->addToAssertionCount(1);
                }
            }
        }

        $this->assertSame([$mien], array_map(fn ($r) => (int) $r->id, Rapports::lister(1)));
        $this->assertSame([$autre], array_map(fn ($r) => (int) $r->id, Rapports::lister(5)));
        $this->assertSame([1 => 'Magasin 1'], Rapports::magasinsLisibles(1));
    }

    public function test_un_inconnu_et_un_hors_perimetre_donnent_la_meme_reponse(): void
    {
        $this->gerant(5, 2);
        $autre = Rapports::creer(5, 2, 0, self::MOIS);
        $messages = [];

        foreach ([$autre, 9999] as $id) {
            try {
                Rapports::ouvrir(1, $id);
            } catch (NotFoundHttpException $e) {
                $messages[] = $e->getMessage();
            }
        }

        $this->assertCount(2, $messages);
        $this->assertSame($messages[0], $messages[1]);
    }

    public function test_droit_global_du_bundle_mais_salaries_view_d_un_seul_magasin(): void
    {
        $this->donner(5, ['salary_report.view', 'salary_report.create'], null);
        $this->donner(5, ['salaries.view'], 1);
        $mien = $this->brouillon();
        $this->gerant(4, 2);
        $autre = Rapports::creer(4, 2, 0, self::MOIS);

        $this->assertSame([1 => 'Magasin 1'], Rapports::magasinsLisibles(5));
        $this->assertSame($mien, (int) Rapports::ouvrir(5, $mien)->id);
        $this->expectException(NotFoundHttpException::class);
        Rapports::ouvrir(5, $autre);
    }

    public function test_filtres_de_la_liste(): void
    {
        $this->brouillon();
        $final = $this->brouillon(2);
        Rapports::finaliser(1, $final);
        Rapports::creer(1, 1, 0, '2026-10');

        $this->assertCount(3, Rapports::lister(1));
        $this->assertCount(1, Rapports::lister(1, ['status' => 'finalized']));
        $this->assertCount(2, Rapports::lister(1, ['month' => self::MOIS]));
        $this->assertCount(3, Rapports::lister(1, ['store_id' => '1', 'month' => 'mauvais']));
        $this->assertCount(0, Rapports::lister(1, ['store_id' => '2']));
    }

    public function test_les_employes_proposes_sont_ceux_du_magasin(): void
    {
        $this->assertSame([1 => [2 => 'Bob', 3 => 'Carl']], Rapports::employes([1]));
        $this->assertSame([], Rapports::employes([]));
    }
}
