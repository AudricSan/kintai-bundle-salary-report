<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Http;

use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Kintai\Bundles\SalaryReport\Rapports;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Pages et actions des rapports de salaire. Le contrôleur ne décide rien : droits par magasin (bundle et `salaries.view`),
 * 404 hors périmètre, règles d'état et validation sont dans `Rapports` (qui lève 403/404/422, rendus par le noyau).
 * Données sensibles : aucune page n'est mise en cache (`Cache-Control: no-store, private`).
 */
final class RapportsController
{
    public function __construct(private readonly Factory $vues) {}

    public function index(Request $request): Response
    {
        $acteur = $this->acteur($request);
        $filtres = [];

        foreach (['store_id', 'month', 'status'] as $cle) {
            $valeur = $request->query($cle);
            $filtres[$cle] = is_scalar($valeur) ? trim((string) $valeur) : '';
        }

        return $this->page('index', [
            'rapports' => Rapports::lister($acteur, $filtres),
            'magasins' => Rapports::magasinsLisibles($acteur),
            'filtres' => $filtres,
            'peut_creer' => Rapports::magasinsDeCreation($acteur) !== [],
        ]);
    }

    public function create(Request $request): Response
    {
        $magasins = Rapports::magasinsDeCreation($this->acteur($request));

        return $this->page('formulaire', [
            'mode' => 'create', 'magasins' => $magasins, 'employes' => Rapports::employes(array_keys($magasins)), 'rapport' => null,
            'mois' => gmdate('Y-m', strtotime('first day of last month')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = Rapports::creer($this->acteur($request), (int) $request->input('store_id'), (int) $request->input('employee_id'), is_string($request->input('target_month')) ? $request->input('target_month') : '');

        return redirect(route('bundle.salary-report.show', ['rapport' => $id], false))->with('statut', __('salary_report.created'));
    }

    public function show(Request $request): Response
    {
        $acteur = $this->acteur($request);
        $rapport = Rapports::ouvrir($acteur, (int) $request->route('rapport'));

        return $this->page('fiche', $this->donneesFiche($acteur, $rapport));
    }

    public function edit(Request $request): Response
    {
        $acteur = $this->acteur($request);
        $rapport = Rapports::ouvrir($acteur, (int) $request->route('rapport'));

        // Seul l'écran est protégé ici : l'enregistrement revérifie tout dans `Rapports::modifier`.
        if (! Rapports::actions($acteur, $rapport)['modifier']) {
            throw new NotFoundHttpException(__('salary_report.error_not_found'));
        }

        return $this->page('formulaire', ['mode' => 'edit', 'magasins' => [], 'employes' => [], 'rapport' => $rapport, 'mois' => (string) $rapport->target_month]);
    }

    public function update(Request $request): RedirectResponse
    {
        $id = (int) $request->route('rapport');
        Rapports::modifier($this->acteur($request), $id, $request->only(['sales_amount', 'withholding_tax', 'residence_tax', 'other_deductions', 'person_in_charge', 'remarks']));

        return $this->vers($id)->with('statut', __('salary_report.updated'));
    }

    public function recalculer(Request $request): RedirectResponse
    {
        $id = (int) $request->route('rapport');
        Rapports::recalculer($this->acteur($request), $id);

        return $this->vers($id)->with('statut', __('salary_report.recalculated'));
    }

    public function finaliser(Request $request): RedirectResponse
    {
        $id = (int) $request->route('rapport');
        Rapports::finaliser($this->acteur($request), $id);

        return $this->vers($id)->with('statut', __('salary_report.finalized'));
    }

    public function supprimer(Request $request): RedirectResponse
    {
        Rapports::supprimer($this->acteur($request), (int) $request->route('rapport'));

        return redirect(route('bundle.salary-report.index', [], false))->with('statut', __('salary_report.deleted'));
    }

    /** Page A4 imprimable (à enregistrer en PDF depuis le navigateur) : sans mise en page du noyau, sans script. */
    public function imprimer(Request $request): Response
    {
        $acteur = $this->acteur($request);
        $rapport = Rapports::ouvrir($acteur, (int) $request->route('rapport'));

        if (! Rapports::actions($acteur, $rapport)['imprimer']) {
            throw new NotFoundHttpException(__('salary_report.error_not_found'));
        }

        return $this->page('impression', $this->donneesFiche($acteur, $rapport));
    }

    /**
     * @return array<string, mixed>
     */
    private function donneesFiche(int $acteur, object $rapport): array
    {
        return [
            'rapport' => $rapport, 'lignes' => Rapports::lignes((int) $rapport->id), 'actions' => Rapports::actions($acteur, $rapport),
            'net' => Rapports::net($rapport), 'retenues' => Rapports::retenues($rapport), 'taux_moyen' => Rapports::tauxMoyen($rapport),
        ];
    }

    private function vers(int $id): RedirectResponse
    {
        return redirect(route('bundle.salary-report.show', ['rapport' => $id], false));
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function page(string $vue, array $donnees): Response
    {
        return response($this->vues->first(['salary-report::'.$vue], $donnees)->render())
            ->header('Cache-Control', 'no-store, private');
    }

    private function acteur(Request $request): int
    {
        return (int) $request->user()?->id;
    }
}
