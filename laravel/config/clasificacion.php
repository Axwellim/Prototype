<?php

return [
    'queue' => env('CLASIFICACION_QUEUE', 'clasificacion'),
    'url' => env('CLASIFICACION_URL', 'http://127.0.0.1:11434'),
    'modelo' => env('CLASIFICACION_MODELO', 'qwen2.5:1.5b'),
    'modelo_decision' => env('CLASIFICACION_MODELO_DECISION', 'qwen3.5:4b'),
    'timeout' => (int) env('CLASIFICACION_TIMEOUT', 540),
    'max_chars' => 14000,
    // Perfil adoptado tras el benchmark del 18-10-2026: GPU automática,
    // dos hilos CPU y contexto 8192. Véase docs/PRUEBAS-MODOS-IA-2026-10-18.md.
    'options' => ['temperature' => 0, 'seed' => 42, 'num_ctx' => 8192, 'num_predict' => 1200, 'num_thread' => 2,
        'num_gpu' => (int) env('CLASIFICACION_NUM_GPU', -1)],
    'comisiones' => ['Político Institucional' => 'PIN', 'Vialidad' => 'VIA', 'Sociocultura' => 'SOC', 'Ambiente' => 'AMB', 'Económico-Productiva' => 'EPR', 'Bienes' => 'BIE'],
    'comunidades' => ['Piñán' => 'PIN', 'Guananí' => 'GUA', 'Pucalpa' => 'PUC', 'Peribuela' => 'PEB', 'Quitumba' => 'QUI', 'San Luis de la Carbonería' => 'SLC', 'Morlán' => 'MOR', 'Ambi Grande' => 'AGR', 'Colimbuela' => 'COL', 'Perafán' => 'PER', 'Casco Parroquial' => 'CAS'],
    // Lugares confirmados como referencia territorial; la IA verifica su relación con la actividad.
    'lugares_comunidades' => [
        'Centro Cívico de la parroquia de Imantag' => 'Casco Parroquial',
        'Centro Cívico de Imantag' => 'Casco Parroquial',
        'instalaciones del GAD Parroquial de Imantag' => 'Casco Parroquial',
        'instalaciones del GAD Parroquial Rural de Imantag' => 'Casco Parroquial',
    ],
    // Criterio de registro confirmado: gestiones entre autoridades/áreas del GAD Imantag.
    'comunidad_gestion_interna' => 'Casco Parroquial',
    'campos' => ['comision' => 'Comisión', 'tipo_movimiento' => 'Tipo de movimiento', 'fecha_documento' => 'Fecha del documento', 'comunidad' => 'Comunidad', 'tipo_documental' => 'Tipo documental', 'numero_documento' => 'Número de documento', 'asunto' => 'Asunto', 'resumen' => 'Resumen del contenido', 'remitente' => 'Remitente', 'destinatario' => 'Destinatario'],
];
