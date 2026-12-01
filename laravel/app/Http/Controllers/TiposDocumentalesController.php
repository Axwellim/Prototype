<?php
namespace App\Http\Controllers;
use App\Services\ArchivoDocumental;
use App\Services\TiposDocumentales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class TiposDocumentalesController extends Controller
{
    public function index(TiposDocumentales $tipos) {
        return to_route('configuracion.catalogos',[])->withFragment('tipos-documentales');
    }
    public function store(Request $request) {
        if(is_string($request->input('nombre')))$request->merge(['nombre'=>preg_replace('/\s+/u',' ',trim($request->input('nombre')))]);
        $datos=$request->validate(['nombre'=>'required|string|max:100']);
        $clave=Str::lower(Str::ascii($datos['nombre']));
        if(!preg_match('/[\p{L}\p{N}]/u',$datos['nombre']))throw \Illuminate\Validation\ValidationException::withMessages(['nombre'=>'Introduce un nombre válido.']);
        DB::transaction(function()use($datos,$clave,$request){
            // La clave única protege también frente a envíos simultáneos.
            $creado=DB::table('tipos_documentales')->insertOrIgnore($datos+['clave'=>$clave,'created_at'=>now(),'updated_at'=>now()]);
            if(!$creado)throw \Illuminate\Validation\ValidationException::withMessages(['nombre'=>'Ese tipo documental ya existe.']);
            app(ArchivoDocumental::class)->registrar('tipo_documental_creado',null,$request->user()->id,null,$datos);
        });
        return to_route('configuracion.catalogos')->with('status','Tipo documental agregado. Ya puedes seleccionarlo al revisar o editar documentos.');
    }
}
