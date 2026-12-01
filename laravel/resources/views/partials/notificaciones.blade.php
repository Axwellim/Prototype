<details class="notification-center" data-notifications data-url="{{ route('notificaciones') }}" data-read-url="{{ route('notificaciones.leidas') }}">
    <summary class="notification-bell" aria-label="Notificaciones">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
        <span class="notification-badge" hidden></span>
    </summary>
    <section class="notification-panel" aria-label="Centro de notificaciones">
        <div class="notification-heading"><strong>Notificaciones</strong><button type="button" data-read-all hidden>Marcar como leídas</button></div>
        <p class="notification-description">Disponibilidad para la búsqueda inteligente</p>
        <p data-notification-status role="status">Cargando avisos…</p>
        <ul class="notification-list"></ul>
    </section>
</details>
<link rel="stylesheet" href="{{ asset('notificaciones.css').'?v='.filemtime(public_path('notificaciones.css')) }}">
