<?php
return [
    'engine_url' => env('VMS_ENGINE_URL', 'http://127.0.0.1:8765'),
    'engine_token' => env('VMS_ENGINE_TOKEN'),
    'roles' => ['admin'=>'VMS Yöneticisi','quality'=>'Kalite Sorumlusu','method'=>'Metot Sorumlusu','analyst'=>'Analist','calculator'=>'Hesaplama Yetkilisi','reviewer'=>'Teknik Kontrolör','approver'=>'Onay Yetkilisi','auditor'=>'Denetçi'],
];
