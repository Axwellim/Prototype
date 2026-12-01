@props(['nombre'])
@php
    $trazos = [
        'apariencia' => '<path d="M20.5 13.4A9 9 0 0 1 10.6 3.5a9 9 0 1 0 9.9 9.9Z"/>',
        'panel' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'registrar' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9Z"/><path d="M14 3v6h6M12 12v6m-3-3h6"/>',
        'carpeta' => '<path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/><path d="M3 11h18"/>',
        'referencia' => '<path d="M5 3h12a2 2 0 0 1 2 2v16l-7-4-7 4Z"/><path d="m9 9 2 2 4-4"/>',
        'estadisticas' => '<path d="M4 3v17h17M9 16v-5m5 5V6m5 10v-7"/>',
        'configuracion' => '<path d="m9 3-.6 2.4-2 .9-2.2-.7-2 3.4 1.6 1.8v2.4L2.2 15l2 3.4 2.2-.7 2 .9L9 21h4l.6-2.4 2-.9 2.2.7 2-3.4-1.6-1.8v-2.4l1.6-1.8-2-3.4-2.2.7-2-.9L13 3Z"/><circle cx="11" cy="12" r="3"/>',
        'historial' => '<path d="M3 11a9 9 0 1 1 2 7M3 4v7h7m2-4v6l4 2"/>',
        'papelera' => '<path d="M3 6h18M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M5 6l1 14a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1l1-14M10 10v7m4-7v7"/>',
        'usuario' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'editar' => '<path d="m16 3 5 5M4 20l5-1L21 7a2.1 2.1 0 0 0-5-3L4 16Z"/>',
        'subir' => '<path d="M12 16V3m-5 5 5-5 5 5M4 15v5a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-5"/>',
        'salir' => '<path d="M9 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4m6-13 5 5-5 5m-7-5h12"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'cerrar' => '<path d="m6 6 12 12M6 18 18 6"/>',
        'flecha' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
    ];
@endphp
<svg {{ $attributes->class(['app-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $trazos[$nombre] ?? '' !!}</svg>
