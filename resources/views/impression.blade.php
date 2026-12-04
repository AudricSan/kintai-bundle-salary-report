<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('salary_report.print_title', ['magasin' => $rapport->magasin, 'mois' => $rapport->target_month]) }}</title>
        {{-- Feuille servie avec le nonce CSP de la requête : aucun attribut de style en ligne, aucun script. --}}
        <style nonce="{{ csp_nonce() }}">
            @page { size: A4; margin: 15mm; }
            body { font-family: sans-serif; font-size: 11pt; color: #000; background: #fff; margin: 1.5rem; }
            h1 { font-size: 16pt; margin: 0 0 .25rem; }
            p { margin: .25rem 0; }
            table { border-collapse: collapse; width: 100%; margin-top: 1rem; }
            th, td { border: 1px solid #444; padding: .3rem .5rem; text-align: left; }
            th { background: #eee; }
            td.montant, th.montant { text-align: right; }
            .avertissement { border: 2px solid #000; padding: .4rem .6rem; margin-top: .75rem; font-weight: bold; }
            .total td { font-weight: bold; }
            .aide { margin-top: 1rem; color: #555; }
            @media print { .aide { display: none; } body { margin: 0; } }
        </style>
    </head>
    <body>
        <h1>{{ __('salary_report.print_heading', ['magasin' => $rapport->magasin, 'mois' => $rapport->target_month]) }}</h1>
        <p>{{ (int) $rapport->employee_id === 0 ? __('salary_report.whole_store') : ($rapport->employee_name ?? '#'.$rapport->employee_id) }} ({{ $rapport->period_from }} / {{ $rapport->period_to }})</p>

        @if ($rapport->status === 'draft')
            <p class="avertissement">{{ __('salary_report.print_draft') }}</p>
        @else
            <p>{{ __('salary_report.print_finalized', ['date' => $rapport->finalized_at]) }}</p>
        @endif

        @if ((int) $rapport->no_rate_count > 0)
            <p class="avertissement">{{ __('salary_report.no_rate_warning', ['nombre' => $rapport->no_rate_count]) }}</p>
        @endif

        <table>
            <tbody>
                @if ((int) $rapport->employee_id === 0)
                    <tr><th scope="row">{{ __('salary_report.field_sales') }}</th><td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->sales_amount) }} {{ $rapport->currency }}</td></tr>
                @endif
                <tr><th scope="row">{{ __('salary_report.col_cost') }}</th><td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->staff_cost) }} {{ $rapport->currency }}</td></tr>
                <tr><th scope="row">{{ __('salary_report.label_hours') }}</th><td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::heures((int) $rapport->man_minutes) }}</td></tr>
                <tr><th scope="row">{{ __('salary_report.label_average') }}</th><td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::affichage($taux_moyen) }} {{ $rapport->currency }}</td></tr>
                <tr><th scope="row">{{ __('salary_report.label_employees') }}</th><td class="montant">{{ $rapport->active_employees }}</td></tr>
                <tr><th scope="row">{{ __('salary_report.field_withholding') }}</th><td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->withholding_tax) }} {{ $rapport->currency }}</td></tr>
                <tr><th scope="row">{{ __('salary_report.field_residence') }}</th><td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->residence_tax) }} {{ $rapport->currency }}</td></tr>
                <tr><th scope="row">{{ __('salary_report.field_other') }}</th><td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $rapport->other_deductions) }} {{ $rapport->currency }}</td></tr>
                <tr class="total"><th scope="row">{{ __('salary_report.col_net') }}</th><td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::affichage($net) }} {{ $rapport->currency }}</td></tr>
            </tbody>
        </table>

        @if (count($lignes) > 0)
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ __('salary_report.col_employee') }}</th>
                        <th scope="col" class="montant">{{ __('salary_report.label_hours') }}</th>
                        <th scope="col" class="montant">{{ __('salary_report.col_amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lignes as $ligne)
                        <tr>
                            <td>{{ $ligne->employee_name ?? '#'.$ligne->employee_id }}</td>
                            <td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::heures((int) $ligne->minutes) }}</td>
                            <td class="montant">{{ \Kintai\Bundles\SalaryReport\Montants::affichage((int) $ligne->amount) }} {{ $rapport->currency }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($rapport->person_in_charge)
            <p>{{ __('salary_report.field_person') }} : {{ $rapport->person_in_charge }}</p>
        @endif
        @if ($rapport->remarks)
            <p>{{ __('salary_report.field_remarks') }} : {!! nl2br(e($rapport->remarks)) !!}</p>
        @endif

        <p class="aide">{{ __('salary_report.print_help') }}</p>
    </body>
</html>
