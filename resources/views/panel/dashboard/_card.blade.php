<div class="col-6 col-lg-3">
    <a href="{{ $url }}" class="card text-decoration-none h-100">
        <div class="card-body">
            <div class="small text-secondary">{{ $label }}</div>
            <div class="fs-4 fw-semibold osp-figure">{{ $value }}</div>
            @isset($hint)<div class="small {{ ($danger ?? false) ? 'text-danger' : 'text-secondary' }}">{{ $hint }}</div>@endisset
        </div>
    </a>
</div>
