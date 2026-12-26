<div>
    @if ($announcement)
        <dialog
            wire:key="announcement-{{ $announcement->id }}"
            wire:ignore.self
            x-data="{
                close() {
                    $root.close()
                    $wire.dismiss({{ $announcement->id }})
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
                <span class="pdks-duyuru-simge" aria-hidden="true">
                    @if ($symbol = $announcement->symbol())
                        {{ $symbol }}
                    @else
                        <x-filament::icon icon="heroicon-o-megaphone" />
                    @endif
                </span>
                <h2 id="pdks-duyuru-baslik">{{ $announcement->titleWithoutSymbol() }}</h2>
                <div class="pdks-duyuru-metin">{{ str($announcement->body)->sanitizeHtml()->toHtmlString() }}</div>
                <button type="button" x-on:click="close()" autofocus>{{ __('ui.announcement_button') }}</button>
            </div>
        </dialog>
    @endif
</div>
