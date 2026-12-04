@component('layouts.app', ['titre' => __('salary_report.page_title'), 'large' => true])
    <h1>{{ __('salary_report.page_title') }}</h1>
    <p>{{ __('salary_report.page_hint') }}</p>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    @endif

    @if ($peut_creer)
        <p><a class="button" href="{{ route('bundle.salary-report.create') }}">{{ __('salary_report.new_report') }}</a></p>
    @endif

    {{-- Filtres appliqués dès qu'on change un champ (script ci-dessous) ; sans script, le bouton reste disponible. --}}
    <form method="get" action="{{ route('bundle.salary-report.index') }}" data-filtre-auto>
        <label for="sr-magasin">{{ __('salary_report.filter_store') }}</label>
        <select id="sr-magasin" name="store_id">
            <option value="">{{ __('salary_report.filter_all') }}</option>
            @foreach ($magasins as $id => $nom)
                <option value="{{ $id }}" @selected((string) $filtres['store_id'] === (string) $id)>{{ $nom }}</option>
            @endforeach
        </select>

        <label for="sr-mois">{{ __('salary_report.filter_month') }}</label>
        <input id="sr-mois" type="month" name="month" value="{{ $filtres['month'] }}">

        <label for="sr-statut">{{ __('salary_report.filter_status') }}</label>
        <select id="sr-statut" name="status">
            <option value="">{{ __('salary_report.filter_all') }}</option>
            @foreach (['draft', 'finalized'] as $statut)
                <option value="{{ $statut }}" @selected($filtres['status'] === $statut)>{{ __('salary_report.status_'.$statut) }}</option>
            @endforeach
        </select>

        <noscript><button class="button" type="submit">{{ __('salary_report.filter_apply') }}</button></noscript>
        <a href="{{ route('bundle.salary-report.index') }}">{{ __('salary_report.filter_reset') }}</a>
    </form>

    @if (count($rapports) > 0)
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('salary_report.col_month') }}</th>
                    <th scope="col">{{ __('salary_report.col_store') }}</th>
                    <th scope="col">{{ __('salary_report.col_scope') }}</th>
                    <th scope="col">{{ __('salary_report.col_cost') }}</th>
                    <th scope="col">{{ __('salary_report.col_net') }}</th>
                    <th scope="col">{{ __('salary_report.col_status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rapports as $rapport)
                    <tr>
                        <td><a href="{{ route('bundle.salary-report.show', ['rapport' => $rapport->id]) }}">{{ $rapport->target_month }}</a></td>
                        <td>{{ $rapport->magasin }}</td>
                        <td>{{ (int) $rapport->employee_id === 0 ? __('salary_report.whole_store') : ($rapport->employee_name ?? '#'.$rapport->employee_id) }}</td>
                        <td>{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->staff_cost) }} {{ $rapport->currency }}</td>
                        <td>{{ \Kintai\Bundles\SalaryReport\Montants::affichage(\Kintai\Bundles\SalaryReport\Rapports::net($rapport)) }} {{ $rapport->currency }}</td>
                        <td>{{ __('salary_report.status_'.$rapport->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p>{{ __('salary_report.none') }}</p>
    @endif

    <script nonce="{{ csp_nonce() }}">
        document.querySelectorAll('form[data-filtre-auto]').forEach(function (formulaire) {
            formulaire.addEventListener('change', function () { formulaire.submit(); });
        });
    </script>
@endcomponent
