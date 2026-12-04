@component('layouts.app', ['titre' => __('salary_report.show_title', ['mois' => $rapport->target_month]), 'large' => true])
    <h1>{{ __('salary_report.show_title', ['mois' => $rapport->target_month]) }} : {{ $rapport->magasin }}</h1>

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

    @if ($rapport->status === 'draft')
        <p role="note">{{ __('salary_report.draft_banner', ['date' => $rapport->calculated_at]) }}</p>
    @endif

    @if ((int) $rapport->no_rate_count > 0)
        <p role="alert">{{ __('salary_report.no_rate_warning', ['nombre' => $rapport->no_rate_count]) }}</p>
    @endif

    <dl>
        <dt>{{ __('salary_report.col_status') }}</dt>
        <dd>{{ __('salary_report.status_'.$rapport->status) }}</dd>
        <dt>{{ __('salary_report.col_scope') }}</dt>
        <dd>{{ (int) $rapport->employee_id === 0 ? __('salary_report.whole_store') : ($rapport->employee_name ?? '#'.$rapport->employee_id) }}</dd>
        <dt>{{ __('salary_report.label_period') }}</dt>
        <dd>{{ $rapport->period_from }} / {{ $rapport->period_to }}</dd>
        @if ((int) $rapport->employee_id === 0)
            <dt>{{ __('salary_report.field_sales') }}</dt>
            <dd>{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->sales_amount) }} {{ $rapport->currency }}@if ($rapport->sales_manual) ({{ __('salary_report.sales_manual') }})@endif</dd>
        @endif
        <dt>{{ __('salary_report.col_cost') }}</dt>
        <dd>{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->staff_cost) }} {{ $rapport->currency }}</dd>
        <dt>{{ __('salary_report.label_hours') }}</dt>
        <dd>{{ \Kintai\Bundles\SalaryReport\Montants::heures((int) $rapport->man_minutes) }}</dd>
        <dt>{{ __('salary_report.label_average') }}</dt>
        <dd>{{ \Kintai\Bundles\SalaryReport\Montants::affichage($taux_moyen) }} {{ $rapport->currency }}</dd>
        <dt>{{ __('salary_report.label_employees') }}</dt>
        <dd>{{ $rapport->active_employees }}</dd>
        <dt>{{ __('salary_report.field_withholding') }}</dt>
        <dd>{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->withholding_tax) }} {{ $rapport->currency }}</dd>
        <dt>{{ __('salary_report.field_residence') }}</dt>
        <dd>{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->residence_tax) }} {{ $rapport->currency }}</dd>
        <dt>{{ __('salary_report.field_other') }}</dt>
        <dd>{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->other_deductions) }} {{ $rapport->currency }}</dd>
        <dt>{{ __('salary_report.col_net') }}</dt>
        <dd>{{ \Kintai\Bundles\SalaryReport\Montants::affichage($net) }} {{ $rapport->currency }}</dd>
        <dt>{{ __('salary_report.field_person') }}</dt>
        <dd>{{ $rapport->person_in_charge }}</dd>
        @if ($rapport->remarks)
            <dt>{{ __('salary_report.field_remarks') }}</dt>
            <dd>{!! nl2br(e($rapport->remarks)) !!}</dd>
        @endif
        @if ($rapport->finalized_at)
            <dt>{{ __('salary_report.label_finalized') }}</dt>
            <dd>{{ $rapport->finalized_at }} UTC : {{ $rapport->finaliseur ?? '#'.$rapport->finalized_by }}</dd>
        @endif
    </dl>

    @if (count($lignes) > 0)
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('salary_report.col_employee') }}</th>
                    <th scope="col">{{ __('salary_report.label_hours') }}</th>
                    <th scope="col">{{ __('salary_report.col_amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lignes as $ligne)
                    <tr>
                        <td>{{ $ligne->employee_name ?? '#'.$ligne->employee_id }}</td>
                        <td>{{ \Kintai\Bundles\SalaryReport\Montants::heures((int) $ligne->minutes) }}</td>
                        <td>{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $ligne->amount) }} {{ $rapport->currency }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p>
        @if ($actions['modifier'])
            <a class="button" href="{{ route('bundle.salary-report.edit', $rapport->id) }}">{{ __('salary_report.btn_edit') }}</a>
        @endif
        @if ($actions['imprimer'])
            <a class="button" href="{{ route('bundle.salary-report.print', $rapport->id) }}" target="_blank" rel="noopener">{{ __('salary_report.btn_print') }}</a>
        @endif
    </p>

    @if ($actions['modifier'])
        <form method="post" action="{{ route('bundle.salary-report.recalculate', $rapport->id) }}" data-confirm="{{ __('salary_report.confirm_recalculate') }}">
            @csrf
            <button class="button" type="submit">{{ __('salary_report.btn_recalculate') }}</button>
        </form>
    @endif

    @if ($actions['finaliser'])
        <form method="post" action="{{ route('bundle.salary-report.finalize', $rapport->id) }}" data-confirm="{{ __('salary_report.confirm_finalize') }}">
            @csrf
            <button class="button" type="submit">{{ __('salary_report.btn_finalize') }}</button>
        </form>
    @endif

    @if ($actions['supprimer'])
        <form method="post" action="{{ route('bundle.salary-report.destroy', $rapport->id) }}" data-confirm="{{ __('salary_report.confirm_delete') }}">
            @csrf
            <button class="button" type="submit">{{ __('salary_report.btn_delete') }}</button>
        </form>
    @endif

    <p><a href="{{ route('bundle.salary-report.index') }}">{{ __('salary_report.back') }}</a></p>

    <script nonce="{{ csp_nonce() }}">
        document.querySelectorAll('form[data-confirm]').forEach(function (formulaire) {
            formulaire.addEventListener('submit', function (evenement) {
                if (! window.confirm(formulaire.getAttribute('data-confirm'))) { evenement.preventDefault(); }
            });
        });
    </script>
@endcomponent
