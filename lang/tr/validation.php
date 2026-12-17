<?php

/*
 * Türkçe doğrulama mesajları. Yeni kurallar kullanıldıkça bu dosyaya eklenir.
 */
return [
    'required' => ':attribute alanı zorunludur.',
    'required_without' => ':values girilmediğinde :attribute zorunludur.',
    'email' => ':attribute geçerli bir e-posta adresi olmalıdır.',
    'string' => ':attribute metin olmalıdır.',
    'max' => [
        'string' => ':attribute en fazla :max karakter olabilir.',
        'numeric' => ':attribute en fazla :max olabilir.',
    ],
    'min' => [
        'string' => ':attribute en az :min karakter olmalıdır.',
        'numeric' => ':attribute en az :min olmalıdır.',
    ],
    'unique' => 'Bu :attribute zaten kullanılıyor.',
    'password' => [
        'letters' => ':attribute en az bir harf içermelidir.',
        'mixed' => ':attribute en az bir büyük ve bir küçük harf içermelidir.',
        'numbers' => ':attribute en az bir rakam içermelidir.',
        'symbols' => ':attribute en az bir sembol içermelidir.',
        'uncompromised' => 'Bu :attribute bir veri sızıntısında görülmüş, lütfen başka bir şifre seçin.',
    ],

    'attributes' => [
        'email' => 'E-posta',
        'password' => 'Şifre',
        'name' => 'Ad soyad',
        'code' => 'Doğrulama kodu',
        'recovery_code' => 'Kurtarma kodu',
    ],
];
