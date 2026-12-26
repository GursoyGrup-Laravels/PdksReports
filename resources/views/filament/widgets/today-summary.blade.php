<x-filament-widgets::widget>
    <section class="pdks-gun">
        <div class="pdks-gun-halka" style="--oran: {{ $percent }}">
            <b>%{{ $percent }}</b>
        </div>

        <div class="pdks-gun-sayi">
            <h2>{{ __('ui.today') }}</h2>
            <p><strong>{{ $counts['checked'] }}</strong> {{ __('ui.dashboard_checked_of', ['count' => $counts['expected']]) }}</p>
            <span>{{ $updatedAt ? __('ui.dashboard_updated_at', ['time' => $updatedAt->format('H:i')]) : __('ui.dashboard_no_data_today') }}</span>
        </div>

        <div class="pdks-gun-secim">
            @foreach ([['ui.dashboard_checked', $counts['checked'], $checkedUrl], ['ui.dashboard_not_checked', $counts['not_checked'], $notCheckedUrl]] as [$label, $count, $url])
                <{{ $url ? 'a' : 'div' }} @if ($url) href="{{ $url }}" @endif>
                    <span>{{ __($label) }}</span>
                    <b>{{ $count }}</b>
                    @if ($url)
                        <small>{{ __('ui.dashboard_show_list') }}</small>
                    @endif
                </{{ $url ? 'a' : 'div' }}>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
