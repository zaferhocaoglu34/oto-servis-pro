{{-- Ürün öneri listesi: tarayıcının kendi önerisi kullanılır; barkod okutulursa sunucu barkoddan çözer. --}}
<datalist id="product-options">
    @foreach ($products as $option)
        <option value="{{ $option->sku }} · {{ $option->name }}">{{ $option->barcode }}</option>
    @endforeach
</datalist>
