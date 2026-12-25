@php($summary = $getState())
<div class="pdks-ozet">
    <div class="pdks-ikili pdks-kisi-ozet">
        <section class="pdks-kutu">
            <h2>{{ __('ui.card_summary') }}</h2>
            <dl class="pdks-olculer">
                <div>
                    <dt>{{ __('ui.today_reading') }}</dt>
                    <dd>{{ $summary['today'] ?? __('ui.not_read') }}</dd>
                </div>
                <div>
                    <dt>{{ __('ui.days_read', ['count' => \App\Services\EmployeeCardSummary::DAYS]) }}</dt>
                    <dd>{{ $summary['daysRead'] }}</dd>
                </div>
                <div>
                    <dt>{{ __('ui.average_working_time') }}</dt>
                    <dd>{{ $summary['average'] ?? '-' }}</dd>
                </div>
                <div>
                    <dt>{{ __('ui.last_card_reading') }}</dt>
                    <dd>{{ $summary['last']?->translatedFormat('j F Y, H:i') ?? __('ui.not_read') }}</dd>
                </div>
            </dl>
        </section>

        <section class="pdks-kutu pdks-gunler-kutu">
            <h2>{{ __('ui.daily_working_time') }}</h2>
            <p class="pdks-not">
                <span class="pdks-genis">{{ __('ui.dashboard_last_days', ['count' => 14]) }}</span><span class="pdks-dar">{{ __('ui.dashboard_last_days', ['count' => 7]) }}</span>
                · {{ __('ui.daily_working_time_hint') }}
            </p>
            <ol class="pdks-gunler">
                @foreach ($summary['chart'] as $day)
                    <li @class(['pdks-hafta-sonu' => $day['date']->isWeekend()]) title="{{ $day['date']->translatedFormat('j F l') }}: {{ $day['label'] }}">
                        <span class="pdks-sutun"><b>{{ $day['minutes'] ? sprintf('%d:%02d', intdiv($day['minutes'], 60), $day['minutes'] % 60) : '' }}</b><i style="height: {{ $day['height'] }}%"></i></span>
                        <span>{{ $day['date']->day }}<br>{{ $day['date']->translatedFormat('D') }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
</div>
