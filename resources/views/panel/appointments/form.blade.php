@extends('layouts.panel')

@section('title', $appointment ? 'Randevuyu düzenle' : 'Yeni randevu')

@section('content')
    @php
        $tz = 'Europe/Istanbul';
        $start = old('starts_at', $appointment?->starts_at->timezone($tz)->format('Y-m-d\TH:i') ?? now($tz)->addHour()->startOfHour()->format('Y-m-d\TH:i'));
        $duration = old('duration_minutes', $appointment ? (int) $appointment->starts_at->diffInMinutes($appointment->ends_at) : 60);
    @endphp
    <form method="POST" action="{{ $appointment ? route('panel.appointments.update', $appointment) : route('panel.appointments.store') }}" class="card" style="max-width: 760px" novalidate>
        @csrf
        @if ($appointment) @method('PUT') @endif
        <div class="card-body row g-3">
            <div class="col-md-5">
                <label for="plate" class="form-label">Plaka <span class="text-secondary small">(kayıtlı araç)</span></label>
                <input id="plate" name="plate" value="{{ old('plate', $vehicle?->plateForDisplay()) }}" class="form-control text-uppercase @error('plate') is-invalid @enderror" maxlength="20" autocomplete="off">
                @error('plate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @if ($vehicle?->customer)<div class="form-text">{{ $vehicle->customer->display_name }}</div>@endif
            </div>
            <div class="col-md-4">
                <label for="contact_name" class="form-label">İletişim adı</label>
                <input id="contact_name" name="contact_name" value="{{ old('contact_name', $appointment?->contact_name) }}" class="form-control @error('contact_name') is-invalid @enderror" maxlength="150">
                @error('contact_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label for="contact_phone" class="form-label">Telefon</label>
                <input id="contact_phone" name="contact_phone" value="{{ old('contact_phone', $appointment?->contact_phone) }}" class="form-control @error('contact_phone') is-invalid @enderror" maxlength="25" inputmode="tel">
                @error('contact_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 form-text mt-0">Kayıtlı araç için plakayı, kayıtsız araç için iletişim adı ve telefonu yazın.</div>
            <div class="col-md-5">
                <label for="starts_at" class="form-label">Tarih ve saat</label>
                <input id="starts_at" name="starts_at" type="datetime-local" value="{{ $start }}" class="form-control @error('starts_at') is-invalid @enderror" required>
                @error('starts_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label for="duration_minutes" class="form-label">Süre (dk)</label>
                <input id="duration_minutes" name="duration_minutes" type="number" min="15" max="600" step="15" value="{{ $duration }}" class="form-control @error('duration_minutes') is-invalid @enderror">
                @error('duration_minutes')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
                <label for="assigned_employee_id" class="form-label">Karşılayacak personel</label>
                <select id="assigned_employee_id" name="assigned_employee_id" class="form-select">
                    <option value="">—</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((int) old('assigned_employee_id', $appointment?->assigned_employee_id) === $employee->id)>{{ $employee->fullName() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label for="requested_work" class="form-label">İstenen işler</label>
                <textarea id="requested_work" name="requested_work" rows="3" class="form-control" maxlength="2000">{{ old('requested_work', $appointment?->requested_work) }}</textarea>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('panel.appointments.index') }}" class="btn btn-outline-secondary">Vazgeç</a>
            <button type="submit" class="btn btn-primary">Kaydet</button>
        </div>
    </form>
@endsection
