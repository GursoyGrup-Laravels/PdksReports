<x-filament-widgets::widget class="pdks-ozet">
    <section class="pdks-kutu">
        <div class="pdks-satir">
            <h2>{{ __('ui.today') }}</h2>
            <span class="pdks-not">
                {{ $updatedAt ? __('ui.dashboard_updated_at', ['time' => $updatedAt->format('H:i')]) : __('ui.dashboard_no_data_today') }}
            </span>
        </div>

        <div class="pdks-satir pdks-bugun">
            <p><strong>{{ $counts['checked'] }}</strong> {{ __('ui.dashboard_checked_of', ['count' => $counts['expected']]) }}</p>
            <b>%{{ $percent }}</b>
        </div>

        <div class="pdks-cubuk" aria-hidden="true"><i style="width: {{ $percent }}%"></i></div>

        <div class="pdks-satir">
            @if ($checkedUrl)
                <a href="{{ $checkedUrl }}">{{ __('ui.dashboard_show_checked') }}</a>
                <a href="{{ $notCheckedUrl }}">{{ __('ui.dashboard_not_read_count', ['count' => $counts['not_checked']]) }}</a>
            @else
                <span class="pdks-not">{{ __('ui.dashboard_not_read_count', ['count' => $counts['not_checked']]) }}</span>
            @endif
        </div>
    </section>

    <div class="pdks-ikili">
        <section class="pdks-kutu pdks-gunler-kutu">
            <h2>
                <span class="pdks-genis">{{ __('ui.dashboard_last_days', ['count' => 14]) }}</span>
                <span class="pdks-dar">{{ __('ui.dashboard_last_days', ['count' => 7]) }}</span>
            </h2>
            <p class="pdks-not">{{ __('ui.dashboard_last_days_hint') }}</p>

            <ol class="pdks-gunler">
                @foreach ($trend as $day)
                    <li @class(['pdks-hafta-sonu' => $day['date']->isWeekend()]) title="{{ $day['date']->translatedFormat('j F l') }}: {{ $day['total'] }}">
                        <span class="pdks-sutun"><b>{{ $day['total'] }}</b><i style="height: {{ $day['height'] }}%"></i></span>
                        <span>{{ $day['date']->day }}<br>{{ $day['date']->translatedFormat('D') }}</span>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="pdks-kutu">
            <div class="pdks-satir">
                <h2>{{ __('ui.dashboard_not_read_today') }}</h2>
                @if ($notCheckedUrl && $counts['not_checked'] > $notRead->count())
                    <a href="{{ $notCheckedUrl }}">{{ __('ui.dashboard_show_all') }}</a>
                @endif
            </div>
            <p class="pdks-not">{{ __('ui.not_checked_hint') }}</p>

            <ul class="pdks-kisiler">
                @forelse ($notRead as $report)
                    <li>
                        <b>{{ $report->full_name }}</b>
                        <span class="pdks-not">{{ implode(' · ', array_filter([$report->department_name, $report->position_name])) }}</span>
                    </li>
                @empty
                    <li class="pdks-not">{{ $counts['expected'] > 0 ? __('ui.dashboard_everyone_read') : __('ui.dashboard_no_data_today') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    @if ($departments->count() > 1)
        <section class="pdks-kutu">
            <h2>{{ __('ui.dashboard_departments') }}</h2>

            @foreach ($departments->chunk($this::DEPARTMENT_LIMIT)->take(1) as $rows)
                @include('filament.widgets.department-rows', ['rows' => $rows])
            @endforeach

            @if ($departments->count() > $this::DEPARTMENT_LIMIT)
                <details>
                    <summary>{{ __('ui.dashboard_other_departments', ['count' => $departments->count() - $this::DEPARTMENT_LIMIT]) }}</summary>
                    @include('filament.widgets.department-rows', ['rows' => $departments->skip($this::DEPARTMENT_LIMIT)])
                </details>
            @endif
        </section>
    @endif
</x-filament-widgets::widget>
