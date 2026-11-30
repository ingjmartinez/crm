<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveZonaRequest;
use App\Models\Zona;
use Illuminate\Http\RedirectResponse;

class ZonaController extends Controller
{
    public function store(SaveZonaRequest $request): RedirectResponse
    {
        Zona::query()->create([
            'nombre' => $request->validated('zona_nombre'),
            'zona_encargado_id' => $request->validated('zona_encargado_id'),
        ]);

        return redirect()->route('zona-encargados.index')->with('success', 'Zona creada correctamente.');
    }

    public function update(SaveZonaRequest $request, Zona $zona): RedirectResponse
    {
        $zona->update([
            'nombre' => $request->validated('zona_nombre'),
            'zona_encargado_id' => $request->validated('zona_encargado_id'),
        ]);

        return redirect()->route('zona-encargados.index')->with('success', 'Zona actualizada correctamente.');
    }

    public function destroy(Zona $zona): RedirectResponse
    {
        $zona->delete();

        return redirect()->route('zona-encargados.index')->with('success', 'Zona eliminada correctamente.');
    }
}
