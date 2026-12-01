<?php

namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/** Detecta documentos independientes y sus continuaciones dentro de una carga. */
class ComposicionDocumental
{
    public const VERSION = 'composicion_v2';

    public const ETIQUETAS = ['oficio' => 'Oficio', 'invitacion' => 'Invitación'];

    public function encolarSeparacion(DocumentoPrueba $documento): bool
    {
        if(!$this->pendiente($documento))return false;
        if(($documento->composicion['separacion_estado']??null)!=='en_cola') {
            $documento->forceFill(['composicion'=>array_merge($documento->composicion,['separacion_estado'=>'en_cola'])])->save();
            \App\Jobs\SepararDocumentoCompuesto::dispatch($documento->id);
        }
        return true;
    }

    /** Una instancia por documento, aunque varias compartan el mismo tipo. */
    public function separarAutomaticamente(DocumentoPrueba $documento): array
    {
        $disk=Storage::disk('documentos');$creadas=[];
        try {
            return DB::transaction(function()use($documento,$disk,&$creadas){
                $doc=DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
                if(!empty($doc->composicion['instancias']))return $this->instancias($doc)->all();
                abort_unless($this->pendiente($doc),409,'La carga no tiene documentos pendientes de separar.');
                abort_if(DB::table('archivos_documentales')->where('documento_id',$doc->id)->exists(),409,'El documento ya está archivado.');
                $meta=DB::table('metadatos_documentales')->where('documento_id',$doc->id)->where('componente','documento')->first();
                abort_if($meta && DB::table('revisiones_metadatos')->where('metadato_id',$meta->id)->exists(),409,'Los datos ya fueron confirmados.');
                abort_if(DB::table('lecturas_nube')->where('documento_id',$doc->id)->whereIn('estado',['en_cola','procesando'])->exists(),409,'Espera a que termine la lectura.');
                abort_unless($doc->ruta_pdf && $disk->exists($doc->ruta_pdf),409,'Falta el PDF para separar las páginas.');
                $grupos=$doc->composicion['segmentos'];
                abort_if(count($grupos)>50,409,'La carga contiene más de 50 documentos. Divide la carga para organizarlos.');
                $asignadas=[];
                foreach($grupos as $grupo){
                    abort_unless(isset(self::ETIQUETAS[$grupo['tipo']])&&!empty($grupo['paginas']),409,'La distribución de páginas no es válida.');
                    array_push($asignadas,...$grupo['paginas']);
                }
                sort($asignadas);
                abort_unless($asignadas===range(1,(int)$doc->numero_paginas),409,'Cada página debe pertenecer exactamente a un documento.');
                $extracciones=$doc->extracciones()->orderBy('numero_pagina')->get()->keyBy('numero_pagina');
                $textos=collect(app(TranscripcionDocumento::class)->paginas($doc))->keyBy('numero');
                $original=$doc->getAttributes();$base=pathinfo($doc->nombre_original,PATHINFO_FILENAME);
                $evaluaciones=$doc->evaluaciones()->get();
                $respaldo='compuestos/'.$doc->uuid.'/original-'.Str::uuid().'.json';
                abort_unless($disk->put($respaldo,json_encode(['documento'=>$original,'extracciones'=>$extracciones->values(),
                    'textos'=>$textos->values(),'evaluaciones'=>$evaluaciones,'metadatos'=>$meta,
                    'lecturas'=>DB::table('lecturas_nube')->where('documento_id',$doc->id)->get()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)),500);
                $creadas[]=$respaldo;
                $doc->evaluaciones()->delete();
                DB::table('ejecuciones_clasificacion')->where('documento_id',$doc->id)->whereIn('estado',['en_cola','procesando'])->update(['estado'=>'error','error'=>'La carga se separó en documentos independientes.','updated_at'=>now()]);
                DB::table('lecturas_nube')->where('documento_id',$doc->id)->where('estado','!=','sustituido')->update(['estado'=>'sustituido','updated_at'=>now()]);
                $instancias=[];
                foreach($grupos as $indice=>$segmento) {
                    $tipo=$segmento['tipo'];$paginas=$segmento['paginas'];
                    sort($paginas);
                    $pdf=$this->extraerPaginas($disk->path($original['ruta_pdf']),$paginas,(int)$original['numero_paginas']);
                    $fuente=(string)Str::uuid();$ruta='originales/'.$fuente.'.pdf';
                    if(!$disk->put($ruta,$pdf))throw new RuntimeException('No se pudo guardar una instancia.');
                    $creadas[]=$ruta;
                    $parte=$indice===0?$doc:new DocumentoPrueba;
                    $uuid=$indice===0?$doc->uuid:(string)Str::uuid();
                    $normalizado='normalizados/'.$uuid.'/'.Str::uuid().'.pdf';
                    if(!$disk->put($normalizado,$pdf))throw new RuntimeException('No se pudo guardar la vista previa de una instancia.');
                    $creadas[]=$normalizado;
                    $parte->forceFill(['uuid'=>$uuid,'fuente_uuid'=>$fuente,
                        'creado_por'=>$original['creado_por']??null,
                        'nombre_original'=>mb_substr($base.' - '.self::ETIQUETAS[$tipo].'.pdf',0,255),
                        'tipo_archivo'=>'pdf','ruta_privada'=>$ruta,'ruta_pdf'=>$normalizado,'hash_sha256'=>hash('sha256',$pdf),
                        'hash_pdf'=>hash('sha256',$pdf),'tamano_bytes'=>strlen($pdf),'tamano_pdf'=>strlen($pdf),
                        'numero_paginas'=>count($paginas),'estado_procesamiento'=>'completado','tipo_registro'=>'documento',
                        'fecha_carga'=>$doc->fecha_carga,'modo_ocr'=>$doc->modo_ocr,'ocr_habilitado'=>$doc->ocr_habilitado??true,
                        'componentes'=>null,'solicitud_uuid'=>null,'invitacion_nombre'=>null,'ruta_invitacion'=>null,
                        'politica_digitalizacion'=>'compuesto-documentos-v2','procesamiento_fin'=>now(),'error_procesamiento'=>null,
                        'metodos_extraccion'=>$extracciones->only($paginas)->pluck('metodo_extraccion')->unique()->implode(' + '),
                        'duracion_total_ms'=>$extracciones->only($paginas)->sum('duracion_ms'),
                        'transcripcion_confirmada_at'=>null,'transcripcion_confirmada_por'=>null,'transcripcion_confirmada_hash'=>null,
                        'composicion'=>['version'=>self::VERSION,'tipo_forzado'=>$tipo,'grupo_uuid'=>$doc->uuid,
                            'paginas_origen'=>$paginas,'respaldo'=>$respaldo,'movimiento'=>$this->movimientoDetectado($doc)],
                    ])->save();
                    $parte->extracciones()->delete();
                    foreach($paginas as $i=>$n) {
                        $e=$extracciones->get($n);abort_unless($e && $textos->has($n),409,'Falta la lectura de una página.');
                        $parte->extracciones()->create(['numero_pagina'=>$i+1,'texto_extraido'=>$textos[$n]['texto'],
                            'metodo_extraccion'=>$e->metodo_extraccion,'duracion_ms'=>$e->duracion_ms,
                            'texto_digital'=>$e->texto_digital,'observaciones'=>$e->observaciones,'variantes_ocr'=>$e->variantes_ocr]);
                        foreach($evaluaciones->where('numero_pagina',$n) as $evaluacion) {
                            $valores=$evaluacion->getAttributes();unset($valores['id']);
                            $valores['documento_id']=$parte->id;$valores['numero_pagina']=$i+1;
                            DB::table('evaluaciones_ocr')->insert($valores);
                        }
                    }
                    if($indice!==0)app(MetadatosDocumentales::class)->inicializar($parte,null);
                    if($tipo==='invitacion') {
                        abort_unless(app(DeteccionInvitacion::class)->convertir($parte,$parte->composicion['movimiento'],'separacion_automatica'),409);
                    }
                    $instancias[]=$parte;
                }
                $uuids=array_map(fn($p)=>$p->uuid,$instancias);
                foreach($instancias as $parte) {
                    $parte->forceFill(['composicion'=>array_merge($parte->composicion,['instancias'=>$uuids])])->save();
                    if($parte->tipo_registro==='invitacion')app(AnalisisInvitacionGemini::class)->encolar($parte);
                    else {
                        DB::table('metadatos_documentales')->where('documento_id',$parte->id)->where('componente','documento')->update(['automaticos'=>null,'diagnostico'=>null,'estado'=>'pendiente_modelo','updated_at'=>now()]);
                        if(!app(RevisionAutomaticaTranscripcion::class)->procesar($parte))app(ColaClasificacion::class)->encolar($parte);
                    }
                    app(ArchivoDocumental::class)->registrar('instancia_compuesta_creada',$parte->id,null,null,['grupo_uuid'=>$doc->uuid,'tipo'=>$parte->composicion['tipo_forzado'],'paginas'=>$parte->composicion['paginas_origen'],'respaldo'=>$respaldo]);
                }
                return $instancias;
            });
        }catch(Throwable $e){foreach($creadas as $ruta){try{$disk->delete($ruta);}catch(Throwable $limpieza){report($limpieza);}}throw $e;}
    }

    public function instancias(DocumentoPrueba $documento)
    {
        $ids=$documento->composicion['instancias']??[];
        $grupo=$documento->composicion['grupo_uuid']??null;
        if(!$ids || !$grupo)return collect();
        $items=DocumentoPrueba::whereIn('uuid',$ids)->get()->keyBy('uuid');
        return collect($ids)->map(fn($id)=>$items->get($id))->filter(fn($d)=>$d && ($d->composicion['grupo_uuid']??null)===$grupo)->values();
    }

    /** @param  array<int, string>  $paginas  número de página => texto */
    public function analizar(array $paginas): array
    {
        ksort($paginas);
        $deteccion = app(DeteccionInvitacion::class);
        $limites = app(LimitesDocumentales::class);
        $resultado = [];
        foreach ($paginas as $numero => $texto) {
            $resultado[] = ['numero' => (int) $numero, 'tipo' => $deteccion->tipoPagina((string) $texto), 'origen' => 'detectado'];
        }
        // Las páginas sin señales propias continúan el tipo de la página anterior
        // (o el de la siguiente, si están al inicio).
        $anterior = null;
        foreach ($resultado as &$pagina) {
            if ($anterior !== null && $pagina['tipo'] !== null && $pagina['tipo'] !== $anterior
                && !$limites->senales((string)$paginas[$pagina['numero']])['inicio']) $pagina['tipo']=null;
            if ($pagina['tipo'] === null) {
                $pagina['origen'] = 'continuacion';
                $pagina['tipo'] = $anterior;
            }
            $anterior = $pagina['tipo'] ?? $anterior;
        }
        unset($pagina);
        $primero = collect($resultado)->pluck('tipo')->filter()->first() ?? 'oficio';
        foreach ($resultado as &$pagina) {
            if ($pagina['tipo'] === null) {
                $pagina['tipo'] = $primero;
                $pagina['origen'] = $primero === 'oficio' && collect($resultado)->pluck('tipo')->filter()->isEmpty() ? 'sin_senales' : 'continuacion';
            }
        }
        unset($pagina);
        $segmentos = [];
        $inicioTexto = '';$numeroActual = null;
        foreach ($resultado as $pagina) {
            $ultimo = array_key_last($segmentos);
            $texto = (string)$paginas[$pagina['numero']];
            $senales = $limites->senales($texto);
            $nuevo = $ultimo === null || $segmentos[$ultimo]['tipo'] !== $pagina['tipo'];
            if (!$nuevo && $senales['inicio']) {
                if ($pagina['tipo']==='oficio') {
                    $nuevo = $senales['numero'] !== null
                        ? $senales['numero'] !== $numeroActual
                        : true;
                } else {
                    // La tarjeta y la carta del mismo evento permanecen juntas. Dos
                    // cartas con números distintos sí son comunicaciones independientes.
                    $nuevo = ($senales['numero'] !== null && $numeroActual !== null && $senales['numero'] !== $numeroActual)
                        || !$limites->mismoEvento($inicioTexto,$texto);
                }
            }
            if (!$nuevo) {
                $segmentos[$ultimo]['paginas'][] = $pagina['numero'];
                $numeroActual ??= $senales['numero'];
            } else {
                $segmentos[] = ['tipo' => $pagina['tipo'], 'paginas' => [$pagina['numero']]];
                $inicioTexto = $texto;$numeroActual = $senales['numero'];
            }
        }

        return ['version' => self::VERSION, 'paginas' => $resultado, 'segmentos' => $segmentos,
            'mixto' => count(array_unique(array_column($segmentos, 'tipo'))) > 1,
            'documentos_multiples' => count($segmentos)>1];
    }

    /** @return array<int, string> */
    public function textosPaginas(DocumentoPrueba $documento): array
    {
        return $documento->extracciones()->orderBy('numero_pagina')->pluck('texto_extraido', 'numero_pagina')->map(fn ($t) => (string) $t)->all();
    }

    /**
     * Recalcula la composición con la transcripción disponible y la guarda. No cambia nada
     * en las cargas ya resueltas ni en las instancias creadas al separar.
     */
    public function actualizar(DocumentoPrueba $documento, ?array $paginas = null): array
    {
        $actual = $documento->composicion ?? [];
        if (! empty($actual['decision']) || ! empty($actual['tipo_forzado'])) return $actual;
        $paginas ??= $this->textosPaginas($documento);
        if (! $paginas) return $actual;
        $nueva = array_merge($actual, $this->analizar($paginas));
        $documento->forceFill(['composicion' => $nueva])->save();

        return $nueva;
    }

    /** La carga mezcla tipos y aún falta separar sus instancias. */
    public function pendiente(DocumentoPrueba $documento): bool
    {
        $c = $documento->composicion ?? [];

        return (($c['documentos_multiples'] ?? false) || ($c['mixto'] ?? false)) && empty($c['decision']) && empty($c['tipo_forzado'])
            && $documento->tipo_registro === 'documento' && $documento->estado_procesamiento === 'completado';
    }

    public function tipoForzado(DocumentoPrueba $documento): ?string
    {
        return $documento->composicion['tipo_forzado'] ?? null;
    }

    /** Grupos de páginas legibles para avisos: «Páginas 1–2 · Oficio». */
    public function grupos(array $composicion): array
    {
        return collect($composicion['segmentos'] ?? [])->map(fn ($s) => [
            'tipo' => $s['tipo'], 'tipo_etiqueta' => self::ETIQUETAS[$s['tipo']] ?? $s['tipo'],
            'paginas' => $s['paginas'], 'paginas_etiqueta' => $this->rango($s['paginas']),
        ])->all();
    }

    public function rango(array $paginas): string
    {
        $paginas=array_values(array_unique($paginas));sort($paginas);
        $rangos=[];$inicio=$fin=array_shift($paginas);
        foreach($paginas as $n){if($n===$fin+1){$fin=$n;continue;}$rangos[]=$inicio===$fin?(string)$inicio:$inicio.'–'.$fin;$inicio=$fin=$n;}
        $rangos[]=$inicio===$fin?(string)$inicio:$inicio.'–'.$fin;
        return (count($rangos)===1 && $inicio===$fin?'Página ':'Páginas ').implode(', ',$rangos);
    }

    /** Recibido o Enviado según la clasificación ya realizada del documento completo. */
    private function movimientoDetectado(DocumentoPrueba $documento): ?string
    {
        $automaticos = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'documento')->value('automaticos');
        $movimiento = json_decode($automaticos ?? '{}', true)['tipo_movimiento'] ?? null;

        return in_array($movimiento, ['Recibido', 'Enviado'], true) ? $movimiento : null;
    }

    protected function extraerPaginas(string $archivo, array $paginas, int $total): string
    {
        $proceso = new Process([config('documentos.python'), base_path('../procesamiento/seleccionar_paginas.py')]);
        $proceso->setInput(json_encode(['source' => $archivo, 'pages' => array_values($paginas), 'expected' => $total,
            'max_bytes' => config('documentos.max_upload_kb') * 1024], JSON_THROW_ON_ERROR));
        $proceso->setTimeout(60);
        $proceso->run();
        $pdf = $proceso->getOutput();
        if (! $proceso->isSuccessful() || ! str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('No se pudieron separar las páginas del PDF.');
        }

        return $pdf;
    }
}
