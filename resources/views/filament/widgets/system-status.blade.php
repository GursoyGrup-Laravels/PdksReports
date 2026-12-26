<x-filament-widgets::widget>
    <section class="pdks-kutu" wire:poll.60s>
        <h2 class="pdks-cevrimici-baslik">
            <i @class(['pdks-nokta', 'pdks-nokta-acik' => $broken === 0 && $statuses->isNotEmpty(), 'pdks-nokta-sorun' => $broken > 0]) aria-hidden="true"></i>
            {{ __('ui.system_status') }}
            @if ($statuses->isNotEmpty())
                <span class="pdks-not">{{ $broken ? __('ui.system_status_broken', ['count' => $broken]) : __('ui.system_status_ok') }}</span>
            @endif
        </h2>

        @if ($statuses->isEmpty())
            <p class="pdks-not">{{ __('ui.system_status_unknown') }}</p>
        @else
            <ul class="pdks-cevrimici">
                @foreach ($statuses->sortByDesc('broken') as $status)
                    <li wire:key="sistem-{{ $status['check']->value }}" @class(['pdks-sorun' => $status['broken']])>
                        <span>
                            <b>{{ $status['broken'] ? $status['check']->problem() : $status['check']->label() }}</b>
                            <span class="pdks-not">
                                @if ($status['broken'])
                                    {{ $status['reason'] }} {{ $status['advice'] }}
                                    @if ($status['last_success_at'])
                                        {{ __('ui.system_status_last', ['time' => $status['last_success_at']->format('d.m.Y H:i')]) }}
                                    @endif
                                @elseif ($status['check'] === \App\Enums\SystemCheckEnum::ExportQueue)
                                    {{ __('ui.system_status_queue_ok') }}
                                @elseif ($status['last_success_at'])
                                    {{ __('ui.system_status_last', ['time' => $status['last_success_at']->format($status['last_success_at']->isToday() ? 'H:i' : 'd.m.Y H:i')]) }}
                                @else
                                    {{ __('ui.system_status_no_record') }}
                                @endif
                            </span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-filament-widgets::widget>
