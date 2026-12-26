<div class="pdks-okuyanlar">
    <section>
        <h3>{{ __('ui.announcement_readers_heading', ['count' => $readers->count()]) }}</h3>
        @if ($readers->isEmpty())
            <p>{{ __('ui.announcement_no_readers') }}</p>
        @else
            <ul>
                @foreach ($readers as $user)
                    <li>
                        <span>{{ $user->name }}</span>
                        <time>{{ \Illuminate\Support\Carbon::parse($user->pivot->read_at)->translatedFormat('d F Y H:i') }}</time>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section>
        <h3>{{ __('ui.announcement_unread_heading', ['count' => $nonReaders->count()]) }}</h3>
        @if ($nonReaders->isEmpty())
            <p>{{ __('ui.announcement_everyone_read') }}</p>
        @else
            <ul>
                @foreach ($nonReaders as $user)
                    <li><span>{{ $user->name }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
