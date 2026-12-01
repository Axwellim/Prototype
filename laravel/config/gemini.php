<?php

return [
    // Modelos con cuota gratuita publicada; el nivel de facturación lo determina Google.
    'modelos' => ['gemini-3.8-flash' => 'Gemini 3.8 Flash', 'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite',
        'gemini-2.5-flash' => 'Gemini 2.5 Flash · Acceso previo', 'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash-Lite · Acceso previo'],
    'modelo' => 'gemini-3.8-flash',
    'timeout' => 90,
    'max_chars' => 60000,
    'max_output_tokens' => 4096,
    'lectura_max_paginas' => 20,
    'lectura_max_bytes' => 12 * 1024 * 1024,
    'lectura_max_intentos' => 5,
    'lectura_max_chars' => 200000,
    // Esperas entre reintentos ante errores temporales de Gemini (500, 502, 503, 504).
    'reintentos_ms' => [3000, 10000],
];
