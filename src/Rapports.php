<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Droits\DroitsMagasin;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Rapports de salaire (tables `salary_report_rapports` et `salary_report_lignes`) : un rapport par magasin, mois et
 * employé, cycle `draft` -> `finalized`. Données sensibles : TOUT accès exige le droit du bundle ET `salaries.view` du
 * noyau sur le magasin, y compris pour lire un rapport finalisé (ses montants figés ne repassent plus par le calcul).
 * Refus : 404 identique pour un rapport inconnu ou hors périmètre (aucune fuite), 403 si lisible mais interdit,
 * 422 pour une règle d'état ou de saisie. Aucun journal, aucune notification : rien de sensible hors de la réponse.
 */
final class Rapports
{
    public const TABLE = 'salary_report_rapports';

    public const LIGNES = 'salary_report_lignes';

    public const BROUILLON = 'draft';

    public const FINALISE = 'finalized';

    public const STATUTS = [self::BROUILLON, self::FINALISE];

    private const SALAIRES = 'salaries.view';

    private const LIMITE_LISTE = 500;

    // ---------------------------------------------------------------- lecture

    /**
     * Rapport avec `magasin` (nom), `createur` et `finaliseur` (noms).
     *
     * @throws NotFoundHttpException
     */
    public static function ouvrir(int $acteurId, int $id): stdClass
    {
        $rapport = DB::table(self::TABLE.' as r')
            ->join('stores as s', 's.id', '=', 'r.store_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.created_by')
            ->leftJoin('users as v', 'v.id', '=', 'r.finalized_by')
            ->whereNull('s.deleted_at')
            ->where('r.id', $id)
            ->select('r.*', 's.nom as magasin', 'u.nom as createur', 'v.nom as finaliseur')
            ->first();

        if (! $rapport instanceof stdClass || ! self::peutToutes($acteurId, ['salary_report.view', self::SALAIRES], (int) $rapport->store_id)) {
            throw new NotFoundHttpException(__('salary_report.error_not_found'));
        }

        return $rapport;
    }

    /**
     * Lignes par employé d'un rapport déjà ouvert (donc autorisé).
     *
     * @return list<stdClass>
     */
    public static function lignes(int $id): array
    {
        /** @var list<stdClass> $lignes */
        $lignes = DB::table(self::LIGNES)->where('report_id', $id)->orderBy('employee_name')->orderBy('employee_id')->get()->all();

        return $lignes;
    }

    /**
     * Rapports des magasins lisibles ; filtres `store_id`, `month` (AAAA-MM), `status`.
     *
     * @param  array<string, mixed>  $filtres
     * @return list<stdClass>
     */
    public static function lister(int $acteurId, array $filtres = []): array
    {
        $visibles = array_keys(self::magasinsDe($acteurId, ['salary_report.view', self::SALAIRES]));

        $requete = DB::table(self::TABLE.' as r')->join('stores as s', 's.id', '=', 'r.store_id')->whereNull('s.deleted_at')->whereIn('r.store_id', $visibles);

        $magasin = isset($filtres['store_id']) && is_scalar($filtres['store_id']) ? (int) $filtres['store_id'] : 0;
        if ($magasin > 0) {
            $requete->where('r.store_id', $magasin);
        }

        $mois = $filtres['month'] ?? null;
        if (is_string($mois) && Calcul::moisValide($mois)) {
            $requete->where('r.target_month', $mois);
        }

        $statut = $filtres['status'] ?? null;
        if (is_string($statut) && in_array($statut, self::STATUTS, true)) {
            $requete->where('r.status', $statut);
        }

        /** @var list<stdClass> $lignes */
        $lignes = $requete->select('r.*', 's.nom as magasin')->orderByDesc('r.target_month')->orderBy('s.nom')->orderBy('r.employee_name')->orderByDesc('r.id')->limit(self::LIMITE_LISTE)->get()->all();

        return $lignes;
    }

    /**
     * Magasins où l'on peut lire des rapports (droit du bundle et `salaries.view`).
     *
     * @return array<int, string> identifiant => nom
     */
    public static function magasinsLisibles(int $acteurId): array
    {
        return self::magasinsDe($acteurId, ['salary_report.view', self::SALAIRES]);
    }

    /**
     * Magasins où l'on peut créer un rapport (`create` et `salaries.view`).
     *
     * @return array<int, string> identifiant => nom
     */
    public static function magasinsDeCreation(int $acteurId): array
    {
        return self::magasinsDe($acteurId, ['salary_report.create', self::SALAIRES]);
    }

    /**
     * Employés de chaque magasin proposé (appartenance `store_user`).
     *
     * @param  list<int>  $magasins
     * @return array<int, array<int, string>> magasin => (employé => nom)
     */
    public static function employes(array $magasins): array
    {
        $resultat = [];

        if ($magasins === []) {
            return $resultat;
        }

        $lignes = DB::table('store_user as su')->join('users as u', 'u.id', '=', 'su.user_id')->whereIn('su.store_id', $magasins)->orderBy('u.nom')->select('su.store_id', 'u.id', 'u.nom')->get();

        foreach ($lignes as $ligne) {
            $resultat[(int) $ligne->store_id][(int) $ligne->id] = (string) $ligne->nom;
        }

        return $resultat;
    }

    /**
     * Ce que l'acteur peut faire sur ce rapport (déjà lisible) maintenant.
     *
     * @return array{modifier: bool, finaliser: bool, supprimer: bool, imprimer: bool}
     */
    public static function actions(int $acteurId, object $rapport): array
    {
        $magasin = (int) $rapport->store_id;
        $brouillon = $rapport->status === self::BROUILLON;
        $lisible = self::droits()->peut($acteurId, self::SALAIRES, $magasin);

        return [
            'modifier' => $lisible && $brouillon && self::droits()->peut($acteurId, 'salary_report.create', $magasin),
            'finaliser' => $lisible && $brouillon && self::droits()->peut($acteurId, 'salary_report.finalize', $magasin),
            'supprimer' => $lisible && (self::droits()->peut($acteurId, 'salary_report.delete', $magasin) || ($brouillon && self::droits()->peut($acteurId, 'salary_report.create', $magasin))),
            'imprimer' => $lisible && self::droits()->peut($acteurId, 'salary_report.export', $magasin),
        ];
    }

    /** Net à payer : coût du personnel moins les retenues saisies (dérivé des valeurs figées). */
    public static function net(object $rapport): int
    {
        return (int) $rapport->staff_cost - self::retenues($rapport);
    }

    public static function retenues(object $rapport): int
    {
        return (int) $rapport->withholding_tax + (int) $rapport->residence_tax + (int) $rapport->other_deductions;
    }

    /** Taux horaire moyen (coût / heures-hommes), 0 sans heures. */
    public static function tauxMoyen(object $rapport): int
    {
        return (int) $rapport->man_minutes > 0 ? (int) round((int) $rapport->staff_cost * 60 / (int) $rapport->man_minutes) : 0;
    }

    // ---------------------------------------------------------------- écriture

    /**
     * Crée un brouillon préparé (coût, heures, ventes) pour un magasin et un mois, ou pour un employé du magasin
     * (`$employeId` > 0). Le responsable est l'acteur.
     *
     * @return int identifiant du rapport
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function creer(int $acteurId, int $storeId, int $employeId, string $mois, ?CarbonImmutable $maintenant = null): int
    {
        if (! self::peutToutes($acteurId, ['salary_report.create', self::SALAIRES], $storeId)) {
            throw new AuthorizationException(__('salary_report.error_forbidden'));
        }

        $fuseau = DB::table('stores')->where('id', $storeId)->whereNull('deleted_at')->value('fuseau');

        if (! is_string($fuseau)) {
            throw new AuthorizationException(__('salary_report.error_forbidden'));
        }

        // Pas de mois futur, jugé au jour local du magasin (et non en UTC : le 1er du mois à Tokyo tombe encore la veille en UTC).
        if (! Calcul::moisValide($mois) || $mois > ($maintenant ?? CarbonImmutable::now('UTC'))->setTimezone(new DateTimeZone($fuseau))->format('Y-m')) {
            throw ValidationException::withMessages(['target_month' => __('salary_report.error_month')]);
        }

        $nom = null;
        if ($employeId > 0) {
            if (! DB::table('store_user')->where('store_id', $storeId)->where('user_id', $employeId)->exists()) {
                throw ValidationException::withMessages(['employee_id' => __('salary_report.error_employee')]);
            }

            $nom = DB::table('users')->where('id', $employeId)->value('nom');
        }

        $existe = ValidationException::withMessages(['target_month' => __('salary_report.error_exists', ['mois' => $mois])]);

        if (DB::table(self::TABLE)->where('store_id', $storeId)->where('target_month', $mois)->where('employee_id', $employeId)->exists()) {
            throw $existe;
        }

        $calcul = Calcul::preparer($acteurId, $storeId, $employeId, $mois);

        try {
            return DB::transaction(function () use ($acteurId, $storeId, $employeId, $mois, $nom, $calcul): int {
                $id = (int) DB::table(self::TABLE)->insertGetId([
                    'store_id' => $storeId,
                    'employee_id' => $employeId,
                    'employee_name' => is_string($nom) ? $nom : null,
                    'target_month' => $mois,
                    ...self::colonnesCalculees($calcul),
                    'sales_amount' => $calcul['sales'],
                    'person_in_charge' => mb_substr((string) DB::table('users')->where('id', $acteurId)->value('nom'), 0, 100),
                    'status' => self::BROUILLON,
                    'created_by' => $acteurId,
                    'created_at' => self::maintenant(),
                    'updated_at' => self::maintenant(),
                ]);
                self::ecrireLignes($id, $calcul['lignes']);

                return $id;
            });
        } catch (QueryException $e) {
            // Deux créations simultanées : la seconde échoue sur l'index unique.
            if (str_starts_with((string) $e->getCode(), '23')) {
                throw $existe;
            }

            throw $e;
        }
    }

    /**
     * Modifie un brouillon : ventes (rapport de magasin ; une valeur différente du calcul devient « saisie à la main »),
     * trois retenues, responsable, remarques.
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function modifier(int $acteurId, int $id, array $donnees): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::actions($acteurId, $rapport)['modifier']) {
            throw new AuthorizationException(__('salary_report.error_forbidden'));
        }

        $erreurs = [];
        $valeurs = [];

        $champs = ['withholding_tax', 'residence_tax', 'other_deductions'];
        if ((int) $rapport->employee_id === 0) {
            $champs[] = 'sales_amount';
        }

        foreach ($champs as $champ) {
            $saisie = $donnees[$champ] ?? '';
            $montant = is_string($saisie) || is_int($saisie) ? Montants::entier((string) $saisie) : null;

            if ($montant === null) {
                $erreurs[$champ] = __('salary_report.error_amount');

                continue;
            }

            $valeurs[$champ] = $montant;
        }

        $responsable = trim(is_string($donnees['person_in_charge'] ?? null) ? $donnees['person_in_charge'] : '');
        $remarques = trim(is_string($donnees['remarks'] ?? null) ? $donnees['remarks'] : '');

        if (mb_strlen($responsable) > 100) {
            $erreurs['person_in_charge'] = __('salary_report.error_long');
        }

        if (mb_strlen($remarques) > 2000) {
            $erreurs['remarks'] = __('salary_report.error_long');
        }

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        if (isset($valeurs['sales_amount']) && $valeurs['sales_amount'] !== (int) $rapport->sales_amount) {
            $valeurs['sales_manual'] = true;
        }

        $touchees = DB::table(self::TABLE)->where('id', $id)->where('status', self::BROUILLON)->update([
            ...$valeurs,
            'person_in_charge' => $responsable === '' ? null : $responsable,
            'remarks' => $remarques === '' ? null : $remarques,
            'updated_at' => self::maintenant(),
        ]);

        if ($touchees !== 1) {
            throw ValidationException::withMessages(['statut' => __('salary_report.error_state')]);
        }
    }

    /**
     * Recalcule un brouillon avec les taux actuels (coût, heures, lignes, ventes non saisies à la main).
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function recalculer(int $acteurId, int $id): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::actions($acteurId, $rapport)['modifier']) {
            throw new AuthorizationException(__('salary_report.error_forbidden'));
        }

        self::rafraichir($acteurId, $rapport, []);
    }

    /**
     * Brouillon -> finalisé (droit `salary_report.finalize` et `salaries.view`). Dernier calcul, puis les montants sont
     * figés : plus aucune écriture, un changement de taux ne les touche plus.
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function finaliser(int $acteurId, int $id): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::actions($acteurId, $rapport)['finaliser']) {
            throw new AuthorizationException(__('salary_report.error_forbidden'));
        }

        self::rafraichir($acteurId, $rapport, ['status' => self::FINALISE, 'finalized_by' => $acteurId, 'finalized_at' => self::maintenant()]);
    }

    /**
     * Supprime un rapport (lignes comprises) : un brouillon par `create` ou `delete`, un finalisé par `delete` seul.
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     */
    public static function supprimer(int $acteurId, int $id): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::actions($acteurId, $rapport)['supprimer']) {
            throw new AuthorizationException(__('salary_report.error_forbidden'));
        }

        DB::transaction(function () use ($id): void {
            DB::table(self::LIGNES)->where('report_id', $id)->delete();
            DB::table(self::TABLE)->where('id', $id)->delete();
        });
    }

    // ---------------------------------------------------------------- interne

    /**
     * Recalcule puis écrit, dans une transaction conditionnée à l'état brouillon (un rapport finalisé entre-temps n'est
     * jamais écrasé).
     *
     * @param  array<string, mixed>  $en_plus
     */
    private static function rafraichir(int $acteurId, stdClass $rapport, array $en_plus): void
    {
        $calcul = Calcul::preparer($acteurId, (int) $rapport->store_id, (int) $rapport->employee_id, (string) $rapport->target_month);

        DB::transaction(function () use ($rapport, $calcul, $en_plus): void {
            $valeurs = [...self::colonnesCalculees($calcul), ...$en_plus, 'updated_at' => self::maintenant()];

            if (! $rapport->sales_manual && (int) $rapport->employee_id === 0) {
                $valeurs['sales_amount'] = $calcul['sales'];
            }

            $touchees = DB::table(self::TABLE)->where('id', $rapport->id)->where('status', self::BROUILLON)->update($valeurs);

            if ($touchees !== 1) {
                throw ValidationException::withMessages(['statut' => __('salary_report.error_state')]);
            }

            self::ecrireLignes((int) $rapport->id, $calcul['lignes']);
        });
    }

    /**
     * @param  array<string, mixed>  $calcul
     * @return array<string, mixed>
     */
    private static function colonnesCalculees(array $calcul): array
    {
        return [
            'period_from' => $calcul['period_from'],
            'period_to' => $calcul['period_to'],
            'currency' => $calcul['currency'],
            'staff_cost' => $calcul['staff_cost'],
            'no_rate_count' => $calcul['no_rate_count'],
            'man_minutes' => $calcul['man_minutes'],
            'active_employees' => $calcul['active_employees'],
            'calculated_at' => self::maintenant(),
        ];
    }

    /** @param  list<array{employee_id: int, employee_name: ?string, minutes: int, amount: int}>  $lignes */
    private static function ecrireLignes(int $id, array $lignes): void
    {
        DB::table(self::LIGNES)->where('report_id', $id)->delete();

        foreach ($lignes as $ligne) {
            DB::table(self::LIGNES)->insert(['report_id' => $id, ...$ligne]);
        }
    }

    /** Droits par magasin calculés par le noyau (contrat, révision 6). */
    private static function droits(): DroitsMagasin
    {
        return app(DroitsMagasin::class);
    }

    /**
     * Toutes les permissions sont détenues pour ce magasin. Les rapports de salaire exigent le droit du bundle ET
     * `salaries.view` du noyau : un montant figé ne repasse plus par le calcul, le droit est donc revérifié à chaque lecture.
     *
     * @param  list<string>  $cles
     */
    private static function peutToutes(int $acteurId, array $cles, int $magasinId): bool
    {
        foreach ($cles as $cle) {
            if (! self::droits()->peut($acteurId, $cle, $magasinId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Magasins (non supprimés) où toutes les permissions sont détenues : intersection des périmètres de chaque permission.
     *
     * @param  list<string>  $cles
     * @return array<int, string>
     */
    private static function magasinsDe(int $acteurId, array $cles): array
    {
        $ids = null;

        foreach ($cles as $cle) {
            $propres = self::droits()->magasinsPour($acteurId, $cle);

            if ($propres === null) {
                continue;
            }

            $ids = $ids === null ? $propres : array_values(array_intersect($ids, $propres));
        }

        if ($ids === []) {
            return [];
        }

        $requete = DB::table('stores')->whereNull('deleted_at')->orderBy('nom');

        if ($ids !== null) {
            $requete->whereIn('id', $ids);
        }

        $magasins = [];
        foreach ($requete->get(['id', 'nom']) as $ligne) {
            $magasins[(int) $ligne->id] = (string) $ligne->nom;
        }

        return $magasins;
    }

    private static function maintenant(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
