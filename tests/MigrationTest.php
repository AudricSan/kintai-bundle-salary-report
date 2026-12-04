<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Les migrations créent les tables du bundle, préfixées par le slug, avec un seul rapport par magasin, mois et employé. */
final class MigrationTest extends TestCase
{
    public function test_les_tables_ont_les_colonnes_attendues(): void
    {
        $this->assertEqualsCanonicalizing(
            ['id', 'store_id', 'employee_id', 'employee_name', 'target_month', 'period_from', 'period_to', 'status', 'currency', 'sales_amount', 'sales_manual',
                'staff_cost', 'no_rate_count', 'man_minutes', 'active_employees', 'withholding_tax', 'residence_tax', 'other_deductions', 'person_in_charge',
                'remarks', 'calculated_at', 'created_by', 'finalized_by', 'finalized_at', 'created_at', 'updated_at'],
            Schema::getColumnListing('salary_report_rapports'),
        );
        $this->assertEqualsCanonicalizing(['id', 'report_id', 'employee_id', 'employee_name', 'minutes', 'amount'], Schema::getColumnListing('salary_report_lignes'));
    }

    public function test_les_fichiers_de_migration_sont_prefixes_par_le_slug(): void
    {
        $fichiers = glob(__DIR__.'/../database/migrations/*.php') ?: [];
        $this->assertNotEmpty($fichiers);

        foreach ($fichiers as $fichier) {
            $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_salary_report_/', basename($fichier));
        }
    }

    public function test_un_seul_rapport_par_magasin_mois_et_employe_y_compris_pour_le_magasin(): void
    {
        $this->rapport(['store_id' => 1, 'employee_id' => 0]);
        $this->rapport(['store_id' => 2, 'employee_id' => 0]);
        $this->rapport(['store_id' => 1, 'employee_id' => 3]);

        $this->expectException(QueryException::class);
        $this->rapport(['store_id' => 1, 'employee_id' => 0]);
    }

    public function test_valeurs_par_defaut(): void
    {
        $ligne = DB::table('salary_report_rapports')->where('id', $this->rapport())->first();

        $this->assertSame('draft', $ligne->status);
        $this->assertSame(0, (int) $ligne->employee_id);
        $this->assertSame(0, (int) $ligne->sales_manual);
        $this->assertSame('JPY', $ligne->currency);
    }

    public function test_le_retour_arriere_supprime_les_tables(): void
    {
        (require __DIR__.'/../database/migrations/2026_12_05_000500_salary_report_create_tables.php')->down();

        $this->assertFalse(Schema::hasTable('salary_report_rapports'));
        $this->assertFalse(Schema::hasTable('salary_report_lignes'));
    }

    /** @param  array<string, mixed>  $surcharge */
    private function rapport(array $surcharge = []): int
    {
        return (int) DB::table('salary_report_rapports')->insertGetId([
            'store_id' => 1, 'target_month' => '2026-11', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', ...$surcharge,
        ]);
    }
}
