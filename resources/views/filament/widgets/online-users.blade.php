<x-filament-widgets::widget>
    <section class="pdks-kutu pdks-canli" wire:poll.5s="refreshOnline">
        <div class="pdks-canli-sayi">
            <i @class(['pdks-nokta', 'pdks-nokta-acik' => $total > 0]) aria-hidden="true"></i>
            <h2>{{ __('ui.online_now') }}</h2>
            <span class="pdks-not">{{ $total > 0 ? __('ui.online_count', ['count' => $total]) : __('ui.online_nobody') }}</span>
        </div>

        @if ($total > 0)
            <ul>
                @foreach ($users as $user)
                    <li wire:key="cevrimici-{{ $user->id }}" title="{{ $user->name }}">
                        <span class="pdks-bas-harf pdks-renk-{{ $user->id % 6 }}" aria-hidden="true">{{ $user->initials() }}</span>
                        <span>
                            <b>{{ $user->name }}</b>
                            <span class="pdks-not">{{ $user->roles->pluck('name')->map(\App\Filament\Resources\RoleResource::roleLabel(...))->implode(', ') ?: '-' }}</span>
                        </span>
                    </li>
                @endforeach
                @if ($total > $users->count() || $listUrl)
                    <li class="pdks-canli-tumu" wire:key="cevrimici-tumu">
                        @if ($listUrl)
                            <a href="{{ $listUrl }}">{{ $total > $users->count() ? __('ui.online_more_link', ['count' => $total - $users->count()]) : __('ui.dashboard_show_all') }}</a>
                        @else
                            <span class="pdks-not">{{ __('ui.online_more', ['count' => $total - $users->count()]) }}</span>
                        @endif
                    </li>
                @endif
            </ul>
        @endif
    </section>
</x-filament-widgets::widget>
