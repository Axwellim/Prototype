<?php
namespace App\Http\Controllers;

use App\Services\ArchivoDocumental;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogoInstitucionalController extends Controller
{
    public function index()
    {
        $catalogos=DB::table('catalogos_institucionales')->orderBy('tipo')->orderBy('nombre')->get();
        return response()->view('administracion.catalogos',compact('catalogos'))->header('Cache-Control','private, no-store');
    }
    public function crear(Request $request)
    {
        if($request->input('tipo')==='tipo_documental')return app(TiposDocumentalesController::class)->store($request);
        $datos=$request->validate(['tipo'=>['required',Rule::in(['comision','comunidad'])],'nombre'=>'required|string|max:150',
            'codigo'=>['required','string','regex:/\A[A-Z][A-Z0-9]{1,9}\z/'],'descripcion'=>'nullable|string|max:3000'],
            ['required'=>'Completa el campo :attribute.','codigo.regex'=>'Usa un código de 2 a 10 letras mayúsculas o números, empezando con una letra.',
            'tipo.in'=>'Selecciona Comisión o Comunidad.','max.string'=>'El campo :attribute admite hasta :max caracteres.']);
        $datos['nombre']=preg_replace('/\s+/u',' ',trim($datos['nombre']));
        if($datos['nombre']==='')throw ValidationException::withMessages(['nombre'=>'Introduce un nombre.']);
        if(($datos['tipo']==='comunidad' && Str::lower(Str::ascii($datos['nombre']))==='imantag') || $datos['nombre']==='__sin__')
            throw ValidationException::withMessages(['nombre'=>'Ese nombre está reservado por el sistema. Usa el nombre específico de la comunidad o comisión.']);
        // Estos códigos tienen significado reservado en los identificadores documentales.
        if(in_array($datos['codigo'],['INV','SCO'],true))throw ValidationException::withMessages(['codigo'=>'Ese código está reservado por el sistema.']);
        DB::transaction(function()use($datos,$request){
            DB::table('control_catalogos')->where('id',1)->lockForUpdate()->first();
            $normalizar=fn($s)=>Str::lower(Str::ascii($s));
            $existentes=DB::table('catalogos_institucionales')->where('tipo',$datos['tipo'])->get();
            foreach($existentes as $fila){
                if($normalizar($fila->nombre)===$normalizar($datos['nombre']))throw ValidationException::withMessages(['nombre'=>'Ese nombre ya existe en el catálogo.']);
                if($fila->codigo===$datos['codigo'])throw ValidationException::withMessages(['codigo'=>'Ese código ya existe en el catálogo.']);
            }
            $id=DB::table('catalogos_institucionales')->insertGetId($datos+['version'=>1,'created_at'=>now(),'updated_at'=>now()]);
            app(ArchivoDocumental::class)->registrar('catalogo_creado',null,$request->user()->id,null,$datos+['catalogo_id'=>$id]);
        });
        return to_route('configuracion.catalogos')->with('status','Entrada agregada al catálogo. Los documentos existentes conservan sus datos y códigos.');
    }
    public function editar(int $catalogo)
    {
        $entrada=DB::table('catalogos_institucionales')->find($catalogo);abort_unless($entrada,404);
        $ultima=DB::table('versiones_competencias')->where('catalogo_id',$catalogo)->latest('version')->first();
        $versiones=DB::table('versiones_competencias as v')->join('users as u','u.id','=','v.usuario_id')->where('catalogo_id',$catalogo)
            ->select('v.*','u.name as autor')->orderByDesc('v.version')->paginate(5);
        return response()->view('administracion.catalogo',compact('entrada','ultima','versiones'))->header('Cache-Control','private, no-store');
    }
    public function guardar(Request $request,int $catalogo)
    {
        $datos=$request->validate(['descripcion'=>'nullable|string|max:3000','version'=>'required|integer|min:1']);
        DB::transaction(function()use($request,$catalogo,$datos){
            DB::table('control_catalogos')->where('id',1)->lockForUpdate()->first();
            $fila=DB::table('catalogos_institucionales')->where('id',$catalogo)->lockForUpdate()->first();abort_unless($fila,404);
            if($fila->version!==(int)$datos['version'])throw ValidationException::withMessages(['version'=>'La entrada cambió. Vuelve a abrirla antes de guardar.']);
            DB::table('catalogos_institucionales')->where('id',$catalogo)->update(['descripcion'=>$datos['descripcion']??null,'version'=>$fila->version+1,'updated_at'=>now()]);
            app(ArchivoDocumental::class)->registrar('catalogo_actualizado',null,$request->user()->id,(array)$fila,
                ['catalogo_id'=>$catalogo,'descripcion'=>$datos['descripcion']??null,'version'=>$fila->version+1]);
        });
        return to_route('configuracion.catalogos.editar',$catalogo)->with('status','Descripción actualizada.');
    }
    public function competencia(Request $request,int $catalogo)
    {
        $datos=$request->validate(['version_competencia'=>'required|integer|min:0','estado'=>'required|in:publicada,retirada',
            'texto'=>'required|string|max:30000','fuente'=>'required|string|max:3000','ubicacion'=>'required|string|max:1000',
            'url'=>['nullable','string','max:2000','url:http,https'],'vigente_desde'=>'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:9999-12-31',
            'vigente_hasta'=>'nullable|date_format:Y-m-d|after_or_equal:vigente_desde|before_or_equal:9999-12-31','confirmacion'=>'required|accepted'],
            ['required'=>'Completa el campo :attribute.','accepted'=>'Confirma que cotejaste el contenido y su fuente.',
            'url.url'=>'Introduce una dirección HTTP o HTTPS válida.','vigente_hasta.after_or_equal'=>'La fecha final debe ser igual o posterior a la fecha inicial.',
            'max.string'=>'El campo :attribute admite hasta :max caracteres.'],
            ['texto'=>'texto de competencias','fuente'=>'fuente oficial','ubicacion'=>'página o sección','vigente_desde'=>'inicio de vigencia','confirmacion'=>'confirmación']);
        DB::transaction(function()use($request,$catalogo,$datos){
            DB::table('control_catalogos')->where('id',1)->lockForUpdate()->first();
            $fila=DB::table('catalogos_institucionales')->find($catalogo);abort_unless($fila && $fila->tipo==='comision',404);
            $ultima=DB::table('versiones_competencias')->where('catalogo_id',$catalogo)->latest('version')->first();
            if((int)($ultima?->version??0)!==(int)$datos['version_competencia'])throw ValidationException::withMessages(['version_competencia'=>'Las competencias cambiaron. Vuelve a abrir la entrada.']);
            if(!$ultima && $datos['estado']==='retirada')throw ValidationException::withMessages(['estado'=>'Primero registra una versión publicada.']);
            unset($datos['version_competencia'],$datos['confirmacion']);
            DB::table('versiones_competencias')->insert($datos+['catalogo_id'=>$catalogo,'version'=>($ultima?->version??0)+1,'usuario_id'=>$request->user()->id,'created_at'=>now()]);
            app(ArchivoDocumental::class)->registrar('competencias_versionadas',null,$request->user()->id,
                $ultima?['catalogo_id'=>$catalogo,'version'=>$ultima->version,'estado'=>$ultima->estado]:null,
                ['catalogo_id'=>$catalogo,'version'=>($ultima?->version??0)+1,'estado'=>$datos['estado'],'fuente'=>$datos['fuente']]);
        });
        return to_route('configuracion.catalogos.editar',$catalogo)->with('status','Nueva versión de competencias guardada. Las versiones anteriores se conservan.');
    }
}
