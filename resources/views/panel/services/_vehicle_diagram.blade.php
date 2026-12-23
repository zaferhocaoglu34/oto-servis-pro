{{--
    Araç krokisi (üstten görünüm, 14 bölge). $marks: [bolge => [tur, ...]] işaretli hasarlar.
    $interactive: true ise bölgeye tıklamak seçili hasar türünü açar/kapatır (data-damage-zone).
--}}
@php
    $shapes = [
        'front_bumper' => ['x' => 70, 'y' => 6, 'w' => 100, 'h' => 22],
        'hood' => ['x' => 70, 'y' => 30, 'w' => 100, 'h' => 66],
        'windshield' => ['x' => 70, 'y' => 98, 'w' => 100, 'h' => 26],
        'roof' => ['x' => 70, 'y' => 126, 'w' => 100, 'h' => 118],
        'trunk' => ['x' => 70, 'y' => 246, 'w' => 100, 'h' => 62],
        'rear_bumper' => ['x' => 70, 'y' => 310, 'w' => 100, 'h' => 22],
        'left_front_fender' => ['x' => 20, 'y' => 30, 'w' => 48, 'h' => 66],
        'left_front_door' => ['x' => 20, 'y' => 98, 'w' => 48, 'h' => 76],
        'left_rear_door' => ['x' => 20, 'y' => 176, 'w' => 48, 'h' => 68],
        'left_rear_fender' => ['x' => 20, 'y' => 246, 'w' => 48, 'h' => 62],
        'right_front_fender' => ['x' => 172, 'y' => 30, 'w' => 48, 'h' => 66],
        'right_front_door' => ['x' => 172, 'y' => 98, 'w' => 48, 'h' => 76],
        'right_rear_door' => ['x' => 172, 'y' => 176, 'w' => 48, 'h' => 68],
        'right_rear_fender' => ['x' => 172, 'y' => 246, 'w' => 48, 'h' => 62],
    ];
    $initials = ['scratch' => 'Ç', 'dent' => 'G', 'broken' => 'K', 'paint' => 'B'];
    $interactive = $interactive ?? false;
@endphp
<svg viewBox="0 0 240 338" class="osp-car" role="img" aria-label="Araç hasar krokisi" @if ($interactive) data-damage-diagram @endif>
    <text x="120" y="4" font-size="6" text-anchor="middle" fill="#6c757d" dominant-baseline="hanging">ÖN</text>
    @foreach ($shapes as $zone => $r)
        @php($zoneMarks = $marks[$zone] ?? [])
        <g @if ($interactive) data-damage-zone="{{ $zone }}" tabindex="0" role="button" aria-label="{{ $damageZones[$zone] }}" @endif>
            <title>{{ $damageZones[$zone] }}</title>
            <rect x="{{ $r['x'] }}" y="{{ $r['y'] }}" width="{{ $r['w'] }}" height="{{ $r['h'] }}" rx="6"
                  class="osp-car-zone {{ $zoneMarks !== [] ? 'is-marked' : '' }}"></rect>
            <text x="{{ $r['x'] + $r['w'] / 2 }}" y="{{ $r['y'] + $r['h'] / 2 }}" text-anchor="middle" dominant-baseline="middle" class="osp-car-label" data-damage-label>{{ implode(' ', array_map(fn ($t) => $initials[$t] ?? '?', $zoneMarks)) }}</text>
        </g>
    @endforeach
</svg>
<div class="small text-secondary">Kısaltmalar: Ç çizik, G göçük, K kırık, B boya.</div>
