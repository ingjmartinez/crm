<?php

namespace App\Exports;

use App\Models\ZonaEncargado;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ZonaEncargadoExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles
{
    /**
     * @param  Collection<int, ZonaEncargado>  $encargados
     */
    public function __construct(private readonly Collection $encargados) {}

    /**
     * @return Collection<int, array<int, int|string|null>>
     */
    public function collection(): Collection
    {
        return $this->encargados
            ->flatMap(function (ZonaEncargado $encargado): Collection {
                if ($encargado->agencias->isEmpty()) {
                    return collect([$this->mapRow($encargado)]);
                }

                return $encargado->agencias->map(
                    fn ($agencia): array => $this->mapRow($encargado, $agencia)
                );
            })
            ->values();
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'ID Encargado',
            'ID Empleado',
            'Nombre',
            'Apellido',
            'Correo',
            'Cédula',
            'Teléfono',
            'Puesto',
            'Terminal',
            'Agencia',
            'Nombre Agencia',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
        $sheet->freezePane('A2');

        return [
            1 => ['font' => ['bold' => true]],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'F' => NumberFormat::FORMAT_TEXT,
            'G' => NumberFormat::FORMAT_TEXT,
            'I' => NumberFormat::FORMAT_TEXT,
        ];
    }

    /**
     * @return array<int, int|string|null>
     */
    private function mapRow(ZonaEncargado $encargado, mixed $agencia = null): array
    {
        return [
            $encargado->id,
            $encargado->empleado?->empleadoid,
            $encargado->nombre,
            $encargado->apellido,
            $encargado->correo,
            $encargado->cedula,
            $encargado->telefono,
            $encargado->puesto,
            $agencia?->terminal,
            $agencia?->agencia,
            $agencia?->nombre_agencia,
        ];
    }
}
