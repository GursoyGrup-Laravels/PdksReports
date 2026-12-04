<span x-data="{ shown: false }" class="inline-flex items-center gap-1.5" style="font-variant-numeric: tabular-nums;">
    <span x-show="! shown" style="letter-spacing: .06em;">{{ $masked }}</span>
    <span x-show="shown" x-cloak>{{ $tcNo }}</span>
    <button type="button" x-on:click.prevent.stop="shown = ! shown" class="text-gray-400 hover:text-primary-500 dark:text-gray-500 dark:hover:text-primary-400" x-bind:aria-pressed="shown">
        <span x-show="! shown" title="{{ __('ui.show_tc_no') }}"><x-filament::icon icon="heroicon-m-eye" class="h-4 w-4" /></span>
        <span x-show="shown" x-cloak title="{{ __('ui.hide_tc_no') }}"><x-filament::icon icon="heroicon-m-eye-slash" class="h-4 w-4" /></span>
        <span class="sr-only">{{ __('ui.show_tc_no') }}</span>
    </button>
</span>
