<?php

/*
 * Servis fişi PDF'i (Aşama 9). Belge yalnız kendi şablonumuzdan üretilir: uzak kaynak, betik ve PHP çalıştırma kapalı.
 * Yazı tipi DejaVu Sans, dompdf paketinin içinden gelir ve Türkçe karakterleri destekler.
 */
return [
    'show_warnings' => false,
    'public_path' => null,
    'convert_entities' => false,

    'options' => [
        'font_dir' => storage_path('fonts'),
        'font_cache' => storage_path('fonts'),
        'temp_dir' => sys_get_temp_dir(),
        'chroot' => storage_path('fonts'),
        'allowed_protocols' => ['data://' => ['rules' => []]],
        'log_output_file' => null,
        'enable_font_subsetting' => true,
        'pdf_backend' => 'CPDF',
        'default_media_type' => 'print',
        'default_paper_size' => 'a4',
        'default_paper_orientation' => 'portrait',
        'default_font' => 'DejaVu Sans',
        'dpi' => 96,
        'enable_php' => false,
        'enable_javascript' => false,
        'enable_remote' => false,
        'allowed_remote_hosts' => [],
        'font_height_ratio' => 1.1,
        'enable_html5_parser' => true,
    ],
];
