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
                @if ($checkedAt)
                    <span>{{ __('ui.system_checked_at', ['time' => $checkedAt->diffForHumans()]) }}</span>
                @endif
            </div>
            <div class="pdks-sistem-kisiler">
                <p>{{ __('ui.system_recipients') }}</p>
                @if ($recipients->isEmpty())
                    <span>{{ __('ui.system_recipients_none') }}</span>
                @else
                    <ul>
                        @foreach ($recipients->take(4) as $user)
                            <li title="{{ $user->email }}"><i class="pdks-renk-{{ $user->id % 6 }}" aria-hidden="true">{{ $user->initials() }}</i>{{ $user->name }}</li>
                        @endforeach
                        @if ($recipients->count() > 4)
                            <li title="{{ $recipients->skip(4)->pluck('name')->implode(', ') }}">{{ __('ui.system_recipients_more', ['count' => $recipients->count() - 4]) }}</li>
                        @endif
                    </ul>
                @endif
            </div>
        </div>

        @foreach ($broken as $status)
            <div class="pdks-sistem-ayrinti" wire:key="sorun-{{ $status['check']->value }}">
                <b>{{ $status['check']->problem() }}</b>
                <span>{{ $status['reason'] }} {{ $status['advice'] }}</span>
            </div>
        @endforeach

        @if ($statuses->isNotEmpty())
            <ul class="pdks-sistem-isler">
                @foreach ($statuses as $status)
                    <li wire:key="sistem-{{ $status['check']->value }}" @class(['pdks-sistem-durdu' => $status['broken']])>
                        <x-filament::icon :icon="$status['check']->icon()" />
                        <b>{{ $status['check']->label() }}</b>
                        <span @if ($status['last_success_at']) title="{{ $status['last_success_at']->format('d.m.Y H:i') }}" @endif>
                            {{ $status['state'] }}
                        </span>
                        @if ($status['percent'] !== null)
                            <em aria-hidden="true"><i style="width: {{ $status['percent'] }}%"></i></em>
                        @else
                            <small>{{ $status['check']->schedule() }}</small>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-filament-widgets::widget>
