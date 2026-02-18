<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class OcrMultiController extends Controller
{
    public function index()
    {
        return view('multi'); 
    }

    public function extraerTexto(Request $request)
    {
        set_time_limit(120);

        $request->validate([
            'imagen' => 'required|mimes:jpeg,png,jpg,pdf|max:40960',
            'pagina' => 'required|integer|min:1'
        ]);

        try {
            $archivo = $request->file('imagen');
            $pagina = $request->input('pagina');

            // Apuntamos al servidor (si usas server.py único es puerto 8001)
            $response = Http::attach(
                'imagen', file_get_contents($archivo), $archivo->getClientOriginalName()
            )->timeout(120)
             ->post('http://127.0.0.1:8001/ocr', [
                 'pagina' => $pagina
             ]);

            if ($response->failed()) return response()->json(['status' => 'error', 'message' => 'Error motor IA'], 500);
            
            $resultado = $response->json();
            
            if (($resultado['status'] ?? '') === 'error') {
                return response()->json(['status' => 'error', 'message' => $resultado['mensaje']], 500);
            }

            $textoCrudo = $resultado['texto'];
            $datos = $this->analizarDatos($textoCrudo);

            return response()->json([
                'status' => 'success',
                'data' => [
                    'texto_completo' => $textoCrudo,
                    'estructurados' => $datos
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    private function analizarDatos($texto)
    {
        $texto = mb_strtoupper($texto);
        $texto = preg_replace("/[\r\n]+/", "\n", $texto);

        $nombre = '';
        $institucion = '';
        $cct = '';

        // 1. CCT
        if (preg_match('/\b\d{2}[A-Z]{3}\d{4}[A-Z0-9]\b/', $texto, $matches)) {
            $cct = $matches[0];
        }

        // 2. NOMBRE
        $patronesNombre = [
            '/NOMBRE\s+(?:MATRICULA\s+)?(.*?)(?=\n|\d{8})/us',
            '/CERTIFICA QUE\s*EL ALUMNO:.*?(?:NOMBRE\s+MATRICULA|NOMBRE)\s+(.*?)(?=\n|\d)/us',
            '/CERTIFICA QUE\s+(.*?)(?=\n|CON CURP|HABER|CURSO)/u',
            '/OTORGA A\s+(.*?)(?=\n|EL T[IÍ]TULO|EL GRADO)/u',
            '/A FAVOR DE\s+(.*?)(?=\n|POR HABER)/u',
            '/ALUMNO:\s+(.*?)(?=\n)/u',
            '/SE EXPIDE A:\s+(?:PREPARATORIA ABIERTA\s+)?(.*?)(?=\n|\(S\)|CURP)/us',
        ];

        foreach ($patronesNombre as $patron) {
            if (empty($nombre) && preg_match($patron, $texto, $matches)) {
                $posible = trim($matches[1]);
                if (strlen($posible) > 5) {
                    $nombre = $posible;
                    break;
                }
            }
        }

        // 3. INSTITUCIÓN
        $patronesInst = [
            '/(?:EL\s+)?(COLEGIO\s+N[AÁ]G?CIONAL\s+DE\s+EDUCACI[OÓ]N\s+PROFESIONAL\s+T[EÉ]CNICA)(?=\s+CERTIFICA|\s+ACREDITA|\n)/iu',
            '/^(?:EL\s+)?COLEGIO\s+N[AÁ]G?CIONAL\s+DE\s+EDUCACI[OÓ]N\s+PROFESIONAL\s+T[EÉ]CNICA/m',
            '/^(COLEGIO DE BACH[IL]+ERES)/m',
            '/EL (COLEGIO DE BACH[IL]+ERES) CERTIFICA/u',
            '/(?:EN LA|EN EL)\s+(ESCUELA|INSTITUTO|COLEGIO|UNIVERSIDAD|FACULTAD|BACHILLERATO|CENTRO)\s+(.*?)(?=\n|CON CLAVE|C\.C\.T)/u',
            '/^(EL|LA)\s+(INSTITUTO|COLEGIO|UNIVERSIDAD|CENTRO DE ESTUDIOS)\s+(.*?)$/m',
            '/^(UNIVERSIDAD|INSTITUTO TECNOL[OÓ]GICO|COLEGIO DE|FACULTAD DE|ESCUELA)\s+(.*?)$/m',
            '/A TRAV[EÉ]S DE (?:LA|EL)\s+(.*?)(?=\s+CON CLAVE)/us',
            '/DATOS DEL PLANTEL.*?INFORMACI[OÓ]N\s+(.*?)(?=\n|TIPO)/us',
        ];

        $listaNegra = ['GOBIERNO', 'SISTEMA EDUCATIVO', 'ESTADOS UNIDOS'];

        foreach ($patronesInst as $patron) {
            if (empty($institucion) && preg_match($patron, $texto, $matches)) {
                $textoEncontrado = trim(end($matches)); 
                
                if(count($matches) > 2) {
                     $tipoPlantel = $matches[1]; 
                     if ($tipoPlantel !== 'ESCUELA' && strlen($tipoPlantel) > 3) { 
                        $textoEncontrado = $tipoPlantel . ' ' . end($matches);
                     }
                }

                $esValido = true;
                foreach ($listaNegra as $palabraMala) {
                    if (str_contains($textoEncontrado, $palabraMala)) $esValido = false;
                }

                if ($esValido && strlen($textoEncontrado) > 5) {
                    $institucion = $textoEncontrado;
                    break;
                }
            }
        }

        return ['nombre' => $nombre, 'institucion' => $institucion, 'cct' => $cct];
    }
}