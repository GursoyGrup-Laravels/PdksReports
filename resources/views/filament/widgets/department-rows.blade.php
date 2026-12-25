<ul class="pdks-bolumler">
    @foreach ($rows as $row)
        <li>
            <span>{{ $row->name ?: __('ui.dashboard_no_department') }}</span>
            <div class="pdks-cubuk" aria-hidden="true"><i style="width: {{ round($row->checked * 100 / $row->expected, 1) }}%"></i></div>
            <span class="pdks-not">{{ $row->checked }} / {{ $row->expected }}</span>
        </li>
    @endforeach
</ul>
