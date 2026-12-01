<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ArchivoDocumental;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UsuarioController extends Controller
{
    public function index(Request $request)
    {
        $datos=$request->validate(['q'=>'nullable|string|max:150']);
        $consulta=User::query()->orderBy('name')->orderBy('id');
        if ($q=$datos['q']??null) $consulta->where(fn($b)=>$b->whereLike('name','%'.$q.'%')->orWhereLike('username','%'.$q.'%')->orWhereLike('email','%'.$q.'%'));
        return response()->view('administracion.usuarios', ['usuarios'=>$consulta->paginate(20)->withQueryString(),'q'=>$q??''])
            ->header('Cache-Control','private, no-store');
    }
    public function crear()
    {
        return response()->view('administracion.usuario', ['usuario'=>null])->header('Cache-Control','private, no-store');
    }
    public function editar(User $usuario)
    {
        abort_if($usuario->esSuperusuario() && !auth()->user()->esSuperusuario(),403,'Esta cuenta solo puede modificarla el superusuario.');
        return response()->view('administracion.usuario', compact('usuario'))->header('Cache-Control','private, no-store');
    }
    public function guardar(Request $request, ?User $usuario=null)
    {
        foreach (['email','username'] as $campo) {
            if (is_string($request->input($campo))) $request->merge([$campo=>strtolower(trim($request->input($campo)))]);
        }
        if ($request->input('email') === '') $request->merge(['email'=>null]);
        $datos=$request->validate([
            'name'=>'required|string|max:255',
            'username'=>['required','string','min:3','max:50','regex:/\A[a-z0-9][a-z0-9._-]*\z/',Rule::unique('users','username')->ignore($usuario?->id)],
            'email'=>['nullable','email','max:255',Rule::unique('users','email')->ignore($usuario?->id)],
            'rol'=>['required',Rule::in(['administrador','consulta'])],
            'acceso_comisiones'=>['sometimes',Rule::in(['todas','seleccionadas'])],
            'comisiones'=>['required_if:acceso_comisiones,seleccionadas','array','min:1'],
            'comisiones.*'=>['required','string','distinct',Rule::in(array_keys(config('clasificacion.comisiones')))],
            'activo'=>'required|boolean',
            'password'=>[$usuario?'nullable':'required','string','min:12','max:128','confirmed'],
            'version_cuenta'=>$usuario?'required|integer|min:1':'nullable',
        ],[
            'required'=>'Completa el campo :attribute.',
            'string'=>'El campo :attribute debe ser texto.',
            'email'=>'Introduce un correo electrónico válido.',
            'email.unique'=>'Ya existe una cuenta con ese correo.',
            'username.unique'=>'Ese usuario ya está en uso.',
            'username.min'=>'El usuario debe tener al menos 3 caracteres.',
            'username.regex'=>'Usa letras sin tildes, números, punto, guion o guion bajo; comienza con una letra o un número.',
            'max.string'=>'El campo :attribute admite hasta :max caracteres.',
            'password.min'=>'La contraseña debe tener al menos 12 caracteres.',
            'password.confirmed'=>'Las contraseñas no coinciden.',
            'rol.in'=>'Selecciona Administrador o Consulta.',
            'comisiones.required_if'=>'Selecciona al menos una comisión o permite todas las comisiones.',
            'comisiones.*.in'=>'Selecciona una comisión del catálogo.',
            'activo.boolean'=>'Selecciona un estado válido.',
            'version_cuenta.integer'=>'Vuelve a abrir la cuenta antes de guardar.',
            'version_cuenta.min'=>'Vuelve a abrir la cuenta antes de guardar.',
        ],['name'=>'nombre','username'=>'usuario','email'=>'correo','rol'=>'rol','activo'=>'estado','password'=>'contraseña','version_cuenta'=>'versión de la cuenta']);
        $datos['email'] = $datos['email'] ?? null;
        DB::transaction(function () use ($request,$usuario,$datos) {
            DB::table('control_usuarios')->where('id',1)->lockForUpdate()->first();
            $actor=User::findOrFail($request->user()->id);
            abort_unless($actor->activo && $actor->esAdministrador() && $actor->version_acceso===$request->user()->version_acceso,403);
            $actual=$usuario ? User::query()->lockForUpdate()->findOrFail($usuario->id) : new User;
            abort_if($actual->esSuperusuario() && !$actor->esSuperusuario(),403,'Esta cuenta solo puede modificarla el superusuario.');
            if($actual->esSuperusuario() && ($datos['rol']!=='administrador' || !(bool)$datos['activo'] || ($datos['acceso_comisiones']??'todas')!=='todas'))
                throw ValidationException::withMessages(['rol'=>'El superusuario debe permanecer activo, como administrador y con acceso a todas las comisiones.']);
            if (User::whereRaw('LOWER(username) = ?',[$datos['username']])->when($usuario,fn($q)=>$q->where('id','!=',$actual->id))->exists())
                throw ValidationException::withMessages(['username'=>'Ese usuario ya está en uso.']);
            if ($datos['email'] !== null && User::whereRaw('LOWER(email) = ?',[$datos['email']])->when($usuario,fn($q)=>$q->where('id','!=',$actual->id))->exists())
                throw ValidationException::withMessages(['email'=>'Ya existe una cuenta con ese correo.']);
            if ($usuario && (int)$datos['version_cuenta']!==(int)$actual->version_cuenta)
                throw ValidationException::withMessages(['version_cuenta'=>'La cuenta cambió mientras la editabas. Vuelve a abrirla.']);
            $activo=(bool)$datos['activo'];
            if ($usuario && $actual->id===$request->user()->id && (!$activo || $datos['rol']!=='administrador'))
                throw ValidationException::withMessages(['rol'=>'Conserva tu propio acceso de administrador. Otra persona administradora puede cambiarlo.']);
            if ($usuario && $actual->activo && $actual->esAdministrador() && (!$activo || $datos['rol']!=='administrador') &&
                !User::where('activo',true)->where('rol','administrador')->where('id','!=',$actual->id)->exists())
                throw ValidationException::withMessages(['rol'=>'Debe permanecer al menos un administrador activo.']);
            $antes=$usuario?$this->resumen($actual):null;
            $comisiones=$actual->esSuperusuario() ? null : (array_key_exists('acceso_comisiones',$datos)
                ? ($datos['acceso_comisiones']==='todas'?null:array_values($datos['comisiones'])) : $actual->comisiones_consulta);
            if(is_array($comisiones))sort($comisiones);
            $revocar=$usuario && ($actual->username!==$datos['username'] || $actual->rol!==$datos['rol'] || (bool)$actual->activo!==$activo || !empty($datos['password']) || $actual->comisiones_consulta!==$comisiones);
            if ($usuario && $actual->email!==$datos['email']) $actual->email_verified_at=null;
            $actual->fill(['name'=>$datos['name'],'username'=>$datos['username'],'email'=>$datos['email']]);
            $actual->rol=$datos['rol']; $actual->activo=$activo;
            $actual->comisiones_consulta=$comisiones;
            if (!empty($datos['password'])) $actual->password=$datos['password'];
            if ($revocar) {
                $actual->version_acceso++;
                $actual->remember_token=Str::random(60);
            }
            $actual->version_cuenta=$usuario?$actual->version_cuenta+1:1;
            $actual->save();
            app(ArchivoDocumental::class)->registrar($usuario?'usuario_actualizado':'usuario_creado',null,$request->user()->id,$antes,
                $this->resumen($actual)+['contrasena_actualizada'=>!empty($datos['password'])]);
            if ($actual->id===$request->user()->id) $request->session()->put('version_acceso',(int)$actual->version_acceso);
        });
        return to_route('configuracion.usuarios')->with('status',$usuario?'Cuenta actualizada.':'Cuenta creada.');
    }
    private function resumen(User $usuario): array
    {
        return ['usuario_id'=>$usuario->id,'nombre'=>$usuario->name,'usuario'=>$usuario->username,'correo'=>$usuario->email,'rol'=>$usuario->rol,'activo'=>(bool)$usuario->activo,'comisiones_consulta'=>$usuario->comisiones_consulta,'es_superusuario'=>$usuario->esSuperusuario()];
    }
}
