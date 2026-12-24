@php($itemErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'items'))->flatten())
@if ($itemErrors->isNotEmpty() || $errors->has('form'))
    <div class="alert alert-danger">
        <ul class="mb-0 small">
            @foreach ($errors->get('form') as $message)<li>{{ $message }}</li>@endforeach
            @foreach ($itemErrors as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif
