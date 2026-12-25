<div>
    @if ($isVisible)
        <dialog
            wire:ignore.self
            x-data="{
                close() {
                    $wire.dismiss()
                    $el.closest('dialog').close()
                },
            }"
            x-init="$el.showModal()"
            x-on:cancel.prevent="close()"
            class="pdks-duyuru"
            aria-labelledby="pdks-duyuru-baslik"
        >
            <div class="pdks-duyuru-ust">
                <img src="{{ asset('pdks-logo-white.svg') }}" alt="Gürsoy Grup PDKS Rapor" width="245" height="56">
            </div>

            <div class="pdks-duyuru-govde">
                <h2 id="pdks-duyuru-baslik">{{ __('ui.announcement_title') }}</h2>
                <p>{{ __('ui.announcement_intro') }}</p>

                <ul>
                    @foreach ([
                        'heroicon-o-shield-check' => 'ui.announcement_same',
                        'heroicon-o-clock' => 'ui.announcement_menu',
                        'heroicon-o-calendar-days' => 'ui.announcement_filter',
                    ] as $icon => $key)
                        <li>
                            <x-filament::icon :icon="$icon" class="pdks-duyuru-ikon" />
                            <span>{!! __($key) !!}</span>
                        </li>
                    @endforeach
                </ul>

                <button type="button" x-on:click="close()" autofocus>{{ __('ui.announcement_button') }}</button>
            </div>
        </dialog>
    @endif
</div>
