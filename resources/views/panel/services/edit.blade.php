@extends('layouts.panel')

@section('title', 'Servis '.$order->tracking_no.' · düzenle')

@section('content')
    @php($tz = 'Europe/Istanbul')
    <form method="POST" action="{{ route('panel.services.update', $order) }}" class="card" style="max-width: 860px" novalidate>
        @csrf @method('PUT')
        <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label for="priority" class="form-label">Öncelik</label>
                <select id="priority" name="priority" class="form-select">
                    @foreach ($priorities as $priority)
                        <option value="{{ $priority->value }}" @selected(old('priority', $order->priority->value) === $priority->value)>{{ $priority->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="advisor_id" class="form-label">Servis danışmanı</label>
                <select id="advisor_id" name="advisor_id" class="form-select">
                    <option value="">—</option>
                    @foreach ($advisors as $advisor)
                        <option value="{{ $advisor->id }}" @selected((int) old('advisor_id', $order->advisor_id) === $advisor->id)>{{ $advisor->fullName() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="promised_at" class="form-label">Tahmini teslim</label>
                <input id="promised_at" name="promised_at" type="datetime-local" value="{{ old('promised_at', $order->promised_at?->timezone($tz)->format('Y-m-d\TH:i')) }}" class="form-control @error('promised_at') is-invalid @enderror">
                @error('promised_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label for="complaint" class="form-label">Müşteri şikayeti / istenen işler</label>
                <textarea id="complaint" name="complaint" rows="3" class="form-control @error('complaint') is-invalid @enderror" maxlength="5000">{{ old('complaint', $order->complaint) }}</textarea>
                @error('complaint')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label for="diagnosis" class="form-label">Arıza tespiti</label>
                <textarea id="diagnosis" name="diagnosis" rows="3" class="form-control" maxlength="5000">{{ old('diagnosis', $order->diagnosis) }}</textarea>
            </div>
            <div class="col-12">
                <label for="internal_note" class="form-label">İç not <span class="text-secondary small">(müşteriye gösterilmez)</span></label>
                <textarea id="internal_note" name="internal_note" rows="2" class="form-control" maxlength="5000">{{ old('internal_note', $order->internal_note) }}</textarea>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('panel.services.show', $order) }}" class="btn btn-outline-secondary">Vazgeç</a>
            <button type="submit" class="btn btn-primary">Kaydet</button>
        </div>
    </form>
@endsection
