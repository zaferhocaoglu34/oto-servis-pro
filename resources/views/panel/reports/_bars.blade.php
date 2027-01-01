{{-- Tek seri olduğu için gösterge yok; değerler ayrıca tabloda ve sütunun üzerine gelince görünür. --}}
@php($dense = ! $bars->showsValues())
<figure class="osp-bars-figure mb-2 mt-2">
    <figcaption class="small text-secondary">{{ $bars->title }}</figcaption>
    <div class="osp-bars {{ $dense ? 'is-dense' : (count($bars->bars) > 6 ? 'is-wide' : '') }}" role="img" aria-label="{{ $bars->title }}: {{ collect($bars->bars)->map(fn ($b) => $b['label'].' '.$b['value'])->implode(', ') }}">
        @foreach ($bars->bars as $bar)
            <div class="osp-bar" title="{{ $bar['label'] }}: {{ $bar['value'] }}">
                <div class="osp-bar-plot">
                    @unless ($dense)<span class="osp-bar-value">{{ preg_replace('/,\d\d TL$/', '', $bar['value']) }}</span>@endunless
                    <span class="osp-bar-fill" style="height: {{ $bar['height'] }}%"></span>
                </div>
                <span class="osp-bar-label">{{ $dense ? ($loop->first || $loop->iteration % 5 === 0 ? substr($bar['label'], 0, 5) : '') : (strlen($bar['label']) === 10 ? substr($bar['label'], 0, 5) : $bar['label']) }}</span>
            </div>
        @endforeach
    </div>
</figure>
