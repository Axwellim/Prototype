<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class PreferenciasInterfazController extends Controller
{
    public function update(Request $request)
    {
        $datos = $request->validate([
            'prefiere_modo_oscuro' => 'sometimes|required|boolean',
            'prefiere_busqueda_inteligente' => 'sometimes|required|boolean',
        ]);
        $usuario = $request->user();
        foreach ($datos as $campo => $valor) {
            $usuario->$campo = (bool) $valor;
        }
        $usuario->save();

        return response()->noContent();
    }
}
