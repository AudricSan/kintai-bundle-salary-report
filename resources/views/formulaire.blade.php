@php($creation = $mode === 'create')
@php($titre = $creation ? __('salary_report.new_title') : __('salary_report.edit_title', ['mois' => $rapport->target_month]))
@component('layouts.app', ['titre' => $titre])
    <h1>{{ $titre }}</h1>

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    @endif

    @if ($creation && $magasins === [])
        <p>{{ __('salary_report.no_store') }}</p>
    @elseif ($creation)
        <form method="post" action="{{ route('bundle.salary-report.store') }}">
            @csrf
            <label for="sr-magasin">{{ __('salary_report.field_store') }}</label>
            <select id="sr-magasin" name="store_id" required>
                @foreach ($magasins as $id => $nom)
                    <option value="{{ $id }}" @selected((string) old('store_id') === (string) $id)>{{ $nom }}</option>
                @endforeach
            </select>

            <label for="sr-employe">{{ __('salary_report.field_employee') }}</label>
            <select id="sr-employe" name="employee_id">
                <option value="0">{{ __('salary_report.whole_store') }}</option>
                @foreach ($employes as $magasin => $liste)
                    <optgroup label="{{ $magasins[$magasin] ?? '' }}">
                        @foreach ($liste as $id => $nom)
                            <option value="{{ $id }}" @selected((string) old('employee_id') === (string) $id)>{{ $nom }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <small>{{ __('salary_report.field_employee_hint') }}</small>

            <label for="sr-mois">{{ __('salary_report.field_month') }}</label>
            <input id="sr-mois" type="month" name="target_month" value="{{ old('target_month', $mois) }}" required>

            <button class="button" type="submit">{{ __('salary_report.btn_create') }}</button>
        </form>
        <p><a href="{{ route('bundle.salary-report.index') }}">{{ __('salary_report.back') }}</a></p>
    @else
        <p><strong>{{ $rapport->magasin }}</strong> : {{ (int) $rapport->employee_id === 0 ? __('salary_report.whole_store') : $rapport->employee_name }}</p>

        <form method="post" action="{{ route('bundle.salary-report.update', $rapport->id) }}">
            @csrf
            @if ((int) $rapport->employee_id === 0)
                <label for="sr-ventes">{{ __('salary_report.field_sales') }} ({{ $rapport->currency }})</label>
                <input id="sr-ventes" type="text" inputmode="numeric" name="sales_amount" value="{{ old('sales_amount', $rapport->sales_amount) }}">
                <small>{{ __('salary_report.field_sales_hint') }}</small>
            @endif

            <label for="sr-impot">{{ __('salary_report.field_withholding') }} ({{ $rapport->currency }})</label>
            <input id="sr-impot" type="text" inputmode="numeric" name="withholding_tax" value="{{ old('withholding_tax', $rapport->withholding_tax) }}">

            <label for="sr-residence">{{ __('salary_report.field_residence') }} ({{ $rapport->currency }})</label>
            <input id="sr-residence" type="text" inputmode="numeric" name="residence_tax" value="{{ old('residence_tax', $rapport->residence_tax) }}">

            <label for="sr-autres">{{ __('salary_report.field_other') }} ({{ $rapport->currency }})</label>
            <input id="sr-autres" type="text" inputmode="numeric" name="other_deductions" value="{{ old('other_deductions', $rapport->other_deductions) }}">
            <small>{{ __('salary_report.field_amount_hint') }}</small>

            <label for="sr-responsable">{{ __('salary_report.field_person') }}</label>
            <input id="sr-responsable" type="text" name="person_in_charge" maxlength="100" value="{{ old('person_in_charge', $rapport->person_in_charge) }}">

            <label for="sr-remarques">{{ __('salary_report.field_remarks') }}</label>
            <textarea id="sr-remarques" name="remarks" rows="4" maxlength="2000">{{ old('remarks', $rapport->remarks) }}</textarea>

            <button class="button" type="submit">{{ __('salary_report.btn_save') }}</button>
        </form>
        <p><a href="{{ route('bundle.salary-report.show', $rapport->id) }}">{{ __('salary_report.back') }}</a></p>
    @endif
@endcomponent
