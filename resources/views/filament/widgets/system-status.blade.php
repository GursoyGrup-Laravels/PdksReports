<x-filament-widgets::widget>
    <section @class(['pdks-sistem', 'pdks-sistem-sorunlu' => $broken->isNotEmpty()]) wire:poll.60s>
        <div class="pdks-sistem-ust">
            <span class="pdks-sistem-isaret" aria-hidden="true">
                <x-filament::icon :icon="$broken->isEmpty() && $statuses->isNotEmpty() ? 'heroicon-o-shield-check' : 'heroicon-o-exclamation-triangle'" />
            </span>
            <div>
                <p>{{ __('ui.system_status') }}</p>
                <h2>
                    @if ($statuses->isEmpty())
                        {{ __('ui.system_status_unknown') }}
                    @else
                        {{ $broken->isEmpty() ? __('ui.system_status_ok') : __('ui.system_status_broken', ['count' => $broken->count()]) }}
                    @endif
                </h2>
            </div>
        </div>

        @foreach ($broken as $status)
            <div class="pdks-sistem-ayrinti" wire:key="sorun-{{ $status['check']->value }}">
                <b>{{ $status['check']->problem() }}</b>
                <span>{{ $status['reason'] }} {{ $status['advice'] }}</span>
            </div>
        @endforeach

        @if ($statuses->isNotEmpty())
            <ul>
                @foreach ($statuses as $status)
                    <li wire:key="sistem-{{ $status['check']->value }}" @class(['pdks-sistem-durdu' => $status['broken']])>
                        <x-filament::icon :icon="$status['check']->icon()" />
                        <b>{{ $status['check']->label() }}</b>
                        <span @if ($status['last_success_at']) title="{{ $status['last_success_at']->format('d.m.Y H:i') }}" @endif>
                            @if ($status['check'] === \App\Enums\SystemCheckEnum::ExportQueue)
                                {{ $status['broken'] ? __('ui.system_status_queue_stuck') : __('ui.system_status_queue_ok') }}
                            @else
                                {{ $status['last_success_at']?->diffForHumans() ?? __('ui.system_status_no_record') }}
                            @endif
                        </span>
                        <small>{{ $status['check']->schedule() }}</small>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-filament-widgets::widget>
