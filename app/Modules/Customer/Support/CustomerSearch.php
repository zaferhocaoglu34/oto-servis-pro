<?php

namespace App\Modules\Customer\Support;

use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Müşteri araması. Her ölçüt indeksli bir sorguya dönüşür:
 * müşteri no ve TCKN tam eşleşme, telefon tam numara veya son haneler (ters çevrilmiş sütunda önek),
 * ad / soyad / ünvan önek araması (Türkçe sıralama, büyük-küçük harf duyarsız).
 */
class CustomerSearch
{
    /** @return Builder<Customer> */
    public function query(string $term): Builder
    {
        $term = trim(preg_replace('/\s+/u', ' ', $term) ?? '');
        $query = Customer::query();

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term): void {
            $upper = mb_strtoupper($term, 'UTF-8');

            if (preg_match('/^M-?\d{1,10}$/u', $upper)) {
                $number = (int) preg_replace('/\D/', '', $upper);
                // "M123", "m-123" ve "M-000123" aynı müşteriyi bulur (tam eşleşme, indeksli).
                $q->orWhereIn('customer_no', [$upper, 'M-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT)]);
            }

            $digits = PhoneNumber::digits($term);
            $onlyPhoneChars = (bool) preg_match('/^[\d\s+()\-.]+$/', $term);

            if ($onlyPhoneChars && strlen($digits) === 11 && NationalId::isValidTckn($digits)) {
                $q->orWhere('national_id_hash', NationalId::hash($digits));
            }

            if ($onlyPhoneChars && strlen($digits) >= 4) {
                $full = PhoneNumber::normalize($term);

                if ($full !== null) {
                    $q->orWhere('phone', $full)->orWhere('phone_secondary', $full);
                } else {
                    // Son haneler: "4567" → ters sütunda "7654%" önek araması.
                    $q->orWhere('phone_reversed', 'like', $this->escape(strrev($digits)).'%');
                }
            }

            if (mb_strlen($term) >= 2 && ! $onlyPhoneChars) {
                $words = array_slice(explode(' ', $term), 0, 3);

                $q->orWhere(function (Builder $names) use ($words, $term): void {
                    $names->where('display_name', 'like', $this->escape($term).'%')
                        ->orWhere('company_name', 'like', $this->escape($term).'%');

                    // "ahmet yıl" → ad "ahmet%" ve soyad "yıl%"; tek kelime → ad veya soyad.
                    $names->orWhere(function (Builder $parts) use ($words): void {
                        foreach ($words as $word) {
                            $parts->where(fn (Builder $w) => $w->where('first_name', 'like', $this->escape($word).'%')
                                ->orWhere('last_name', 'like', $this->escape($word).'%'));
                        }
                    });
                });
            }
        });
    }

    private function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
