# Evidencia del tipo fijo de registro — v58

La carga 117 falló en revisión documental tras 244605 ms porque devolvió tipo Oficio y evidencia_tipo_documental_id null. La respuesta sí tenía evidencia válida de actores, roles externo → GAD y número documental null. El límite de reserva para reparación conservó el error original, pero el origen era exigir evidencia textual para un valor fijado por política institucional.

Se retira evidencia_tipo_documental_id del esquema de revisión, de sus instrucciones y de la validación. Oficio sigue siendo obligatorio por el esquema global. No se ignoran errores de remitente, destinatario, número ni roles; esos controles permanecen. Se elimina también la instrucción antigua que pedía distinguir tipos físicos como invitación de oficio, incompatible con el registro fijo acordado.

Pruebas: 127 pruebas, 869 aserciones. La nueva regresión acepta el tipo fijo con evidencia antigua null o sin ese campo y sigue rechazando evidencia nula para actores identificados. El documento fue reencolado con v58, sin repetir OCR ni modificar campos manualmente.

La respuesta original que causó el error superó la validación corregida sin modificar sus valores (comprobación local sin llamadas al modelo). El reintento real terminó completado, sin error, en 268420 ms: revisión 137935 ms, contenido 94518 ms y comisión 35923 ms. Se reutilizó únicamente la extracción previa compatible. Resultado: Vialidad, Recibido, Oficio, fecha 2026-06-01 y número null. Trabajador activo con v58.
