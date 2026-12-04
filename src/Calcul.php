<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Salaires\CalculCout;
use Kintai\Contract\Salaires\CalculRefuse;

/**
 * Données d'un rapport pour un magasin (ou un employé) et un mois. Le COÛT vient uniquement du contrat du noyau
 * (`CalculCout::coutPeriode`, toujours pour le magasin demandé) : le bundle ne recalcule ni taux ni majoration.
 * Heures : `CalculCout` n'en rend aucune ; elles sont lues dans `shifts` (affichage seulement, jamais dans le coût).
 * Ventes : rapports journaliers validés du daily-report, lus directement (le contrat n'expose pas de lecteur de ventes).
 */
final class Calcul
{
    public static function moisValide(string $mois): bool
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois) === 1;
    }

    /**
     * @return array{period_from: string, period_to: string, currency: string, staff_cost: int, no_rate_count: int, man_minutes: int, active_employees: int, sales: int, lignes: list<array{employee_id: int, employee_name: ?string, minutes: int, amount: int}>}
     *
     * @throws AuthorizationException refus `salaries.view` du noyau
     * @throws ValidationException autre refus du calcul
     */
    public static function preparer(int $acteurId, int $storeId, int $employeId, string $mois): array
    {
        $du = $mois.'-01';
        $au = date('Y-m-t', (int) strtotime($du));

        try {
            $cout = app(CalculCout::class)->coutPeriode($acteurId, $du, $au, $employeId > 0 ? $employeId : null, $storeId);
        } catch (CalculRefuse $e) {
            throw $e->nonAutorise ? new AuthorizationException(__('salary_report.error_forbidden')) : ValidationException::withMessages(['target_month' => __('salary_report.error_calc')]);
        }

        $requete = DB::table('shifts')->where('store_id', $storeId)->whereBetween('date_locale', [$du, $au])->whereNull('deleted_at');

        if ($employeId > 0) {
            $requete->where('user_id', $employeId);
        }

        $minutes = [];
        foreach ($requete->selectRaw('user_id, SUM(duree_minutes) as minutes')->groupBy('user_id')->get() as $ligne) {
            $minutes[(int) $ligne->user_id] = (int) $ligne->minutes;
        }

        $ids = array_values(array_unique([...array_keys($minutes), ...array_keys($cout['par_employe'])]));
        $noms = $ids === [] ? [] : DB::table('users')->whereIn('id', $ids)->pluck('nom', 'id')->all();

        $lignes = [];
        foreach ($ids as $id) {
            $lignes[] = ['employee_id' => $id, 'employee_name' => isset($noms[$id]) ? (string) $noms[$id] : null, 'minutes' => $minutes[$id] ?? 0, 'amount' => $cout['par_employe'][$id] ?? 0];
        }

        usort($lignes, fn (array $a, array $b): int => [(string) $a['employee_name'], $a['employee_id']] <=> [(string) $b['employee_name'], $b['employee_id']]);

        return [
            'period_from' => $du,
            'period_to' => $au,
            'currency' => $cout['devise'],
            'staff_cost' => $cout['par_magasin'][$storeId] ?? 0,
            'no_rate_count' => $cout['sans_taux'],
            'man_minutes' => array_sum($minutes),
            'active_employees' => count($ids),
            'sales' => $employeId > 0 ? 0 : self::ventes($storeId, $du, $au),
            'lignes' => $lignes,
        ];
    }

    /** Ventes des rapports journaliers validés du magasin sur la période, en unité de la devise (0 sans daily-report). */
    public static function ventes(int $storeId, string $du, string $au): int
    {
        if (! Schema::hasTable('daily_report_rapports')) {
            return 0;
        }

        $centimes = (int) DB::table('daily_report_rapports')
            ->where('store_id', $storeId)->where('status', 'validated')->whereBetween('report_date', [$du, $au])->sum('sales_cents');

        return Montants::depuisCentimes($centimes);
    }
}
