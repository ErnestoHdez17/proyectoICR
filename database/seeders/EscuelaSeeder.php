<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Escuela;

class EscuelaSeeder extends Seeder
{
    public function run()
    {
        // Borramos datos previos para no duplicar al probar
        Escuela::truncate();

        $escuelas = [
            [
                'cct' => '05DCT0081D',
                'nombre' => 'CENTRO DE BACHILLERATO TECNOLOGICO INDUSTRIAL Y DE SERVICIOS NO. 20',
                'entidad' => 'COAHUILA DE ZARAGOZA'
            ],
            [
                'cct' => '14UBH0195J',
                'nombre' => 'ESCUELA PREPARATORIA NO. 18 DE LA U.D.G.',
                'entidad' => 'JALISCO'
            ],
            [
                'cct' => '11ESO0001A',
                'nombre' => 'UNIVERSIDAD VIRTUAL DEL ESTADO DE GUANAJUATO',
                'entidad' => 'GUANAJUATO'
            ]
        ];

        foreach ($escuelas as $escuela) {
            Escuela::create($escuela);
        }
    }
}