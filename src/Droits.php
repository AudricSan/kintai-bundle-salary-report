<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Périmètre des permissions d'un utilisateur, lu dans les rôles du noyau (`role_assignments` + `role_permissions`).
 * Le middleware `permission:` du noyau ne dit que « détenue quelque part » : chaque action sur un rapport doit savoir où.
 * Même sémantique que le noyau : `store_id` nul = rôle global, sinon rôle limité à ce magasin.
 * Couplage au schéma des rôles du noyau, assumé (le contrat n'expose pas de permission par magasin).
 */
final class Droits
{
    /** Permission détenue sur toute l'organisation (rôle global). */
    public static function global(int $userId, string $cle): bool
    {
        return self::requete($userId, $cle)->whereNull('ra.store_id')->exists();
    }

    /**
     * Magasins où la permission est détenue par un rôle limité à ce magasin (hors rôle global).
     *
     * @return list<int>
     */
    public static function magasins(int $userId, string $cle): array
    {
        $ids = self::requete($userId, $cle)->whereNotNull('ra.store_id')->distinct()->orderBy('ra.store_id')->pluck('ra.store_id');

        return array_values(array_map(intval(...), $ids->all()));
    }

    /** Permission détenue pour ce magasin (global ou propre à ce magasin). */
    public static function peut(int $userId, string $cle, int $magasinId): bool
    {
        return self::global($userId, $cle) || in_array($magasinId, self::magasins($userId, $cle), true);
    }

    /**
     * Toutes les permissions sont détenues pour ce magasin. Les rapports de salaire exigent le droit du bundle ET
     * `salaries.view` du noyau : un montant figé ne repasse plus par le calcul, le droit est donc revérifié à chaque lecture.
     *
     * @param  list<string>  $cles
     */
    public static function peutToutes(int $userId, array $cles, int $magasinId): bool
    {
        foreach ($cles as $cle) {
            if (! self::peut($userId, $cle, $magasinId)) {
                return false;
            }
        }

        return true;
    }

    private static function requete(int $userId, string $cle): Builder
    {
        return DB::table('role_assignments as ra')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ra.role_id')
            ->where('ra.user_id', $userId)
            ->where('rp.cle', $cle);
    }
}
