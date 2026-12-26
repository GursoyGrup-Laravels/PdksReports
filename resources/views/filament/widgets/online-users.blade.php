<x-filament-widgets::widget>
    <section class="pdks-kutu" wire:poll.5s="refreshOnline">
        <div class="pdks-satir">
            <h2 class="pdks-cevrimici-baslik">
                <i @class(['pdks-nokta', 'pdks-nokta-acik' => $total > 0]) aria-hidden="true"></i>
                {{ __('ui.online_now') }}
                @if ($total > 0)
                    <span class="pdks-not">{{ __('ui.online_count', ['count' => $total]) }}</span>
                @endif
            </h2>
            @if ($listUrl && $total > 0)
                <a href="{{ $listUrl }}">{{ __('ui.dashboard_show_all') }}</a>
            @endif
        </div>

        @if ($total > 0)
            <ul class="pdks-cevrimici">
                @foreach ($users as $user)
                    <li wire:key="cevrimici-{{ $user->id }}">
                        <span class="pdks-bas-harf" aria-hidden="true">{{ $user->initials() }}</span>
                        <span>
                            <b>{{ $user->name }}</b>
                            <span class="pdks-not">{{ $user->roles->pluck('name')->map(fn (string $name): string => $name === 'super_admin' ? __('ui.super_admin') : $name)->implode(', ') ?: '-' }}</span>
                        </span>
                    </li>
                @endforeach
                @if ($total > $users->count())
                    <li class="pdks-not">{{ __('ui.online_more', ['count' => $total - $users->count()]) }}</li>
                @endif
            </ul>
        @else
            <p class="pdks-not">{{ __('ui.online_nobody') }}</p>
        @endif
    </section>
</x-filament-widgets::widget>
