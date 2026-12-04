<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Illuminate\Support\Facades\DB;
use Kintai\Contract\Droits\DroitsMagasin;
use Kintai\Contract\Salaires\CalculCout;
use Kintai\Contract\Salaires\CalculRefuse;

/**
 * Remplaçant du service du noyau pour les tests du bundle (le vrai dépend de `tenant()` et d'Eloquent). Il lit la table
 * `shifts` du test, applique un taux horaire par employé (`$taux`, absent = sans taux) et refuse comme le noyau sans
 * `salaries.view` sur le magasin. Les appels sont enregistrés.
 */
final class FauxCalculCout implements CalculCout
{
    /** @var array<int, int> taux horaire entier par employé */
    public array $taux = [];

    /** Refus à lever à la place du calcul (cas non lié aux droits). */
    public ?CalculRefuse $refus = null;

    /** @var list<array{int, string, string, ?int, ?int}> */
    public array $appels = [];

    public function devise(): string
    {
        return 'JPY';
    }

    public function coutShift(int $acteurId, int $shiftId): ?int
    {
        throw new CalculRefuse('non utilisé par le bundle');
    }

    public function coutPeriode(int $acteurId, string $du, string $au, ?int $employeId = null, ?int $magasinId = null): array
    {
        $this->appels[] = [$acteurId, $du, $au, $employeId, $magasinId];

        if ($this->refus !== null) {
            throw $this->refus;
        }

        if ($magasinId !== null && ! app(DroitsMagasin::class)->peut($acteurId, 'salaries.view', $magasinId)) {
            throw new CalculRefuse('Coût non autorisé.', true);
        }

        $requete = DB::table('shifts')->whereBetween('date_locale', [$du, $au])->whereNull('deleted_at');

        if ($magasinId !== null) {
            $requete->where('store_id', $magasinId);
        }

        if ($employeId !== null) {
            $requete->where('user_id', $employeId);
        }

        $resultat = ['devise' => 'JPY', 'total' => 0, 'par_employe' => [], 'par_magasin' => [], 'sans_taux' => 0];

        foreach ($requete->get() as $shift) {
            $employe = (int) $shift->user_id;

            if (! isset($this->taux[$employe])) {
                $resultat['sans_taux']++;

                continue;
            }

            $montant = (int) round((int) $shift->duree_minutes * $this->taux[$employe] / 60);
            $resultat['total'] += $montant;
            $resultat['par_employe'][$employe] = ($resultat['par_employe'][$employe] ?? 0) + $montant;
            $resultat['par_magasin'][(int) $shift->store_id] = ($resultat['par_magasin'][(int) $shift->store_id] ?? 0) + $montant;
        }

        // Le faux n'a qu'une devise : `par_devise` reprend les totaux, comme le contrat l'exige.
        $resultat['par_devise'] = ['JPY' => [
            'total' => $resultat['total'],
            'par_employe' => $resultat['par_employe'],
            'par_magasin' => $resultat['par_magasin'],
        ]];

        return $resultat;
    }
}
