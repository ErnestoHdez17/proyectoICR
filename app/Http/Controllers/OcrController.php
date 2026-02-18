<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class OcrController extends Controller
{
    public function extraerTexto(Request $request)
    {
        // Aumentamos tiempo de espera para PHP (por si el PDF es pesado)
        set_time_limit(120);

        $request->validate([
            'imagen' => 'required|mimes:jpeg,png,jpg,pdf|max:10240',
        ]);

        try {
            $archivo = $request->file('imagen');
            
            // 1. Conexión con FastAPI (Motor OCR)
            $response = Http::attach(
                'imagen', file_get_contents($archivo), $archivo->getClientOriginalName()
            )->timeout(120)->post('http://127.0.0.1:8001/ocr');

            if ($response->failed()) {
                return response()->json(['status' => 'error', 'message' => 'Error de conexión con Motor IA'], 500);
            }

            $resultado = $response->json();

            if (($resultado['status'] ?? '') === 'error') {
                return response()->json(['status' => 'error', 'message' => $resultado['mensaje']], 500);
            }

            // 2. Obtenemos el texto crudo
            $textoCrudo = $resultado['texto'];
            
            // 3. ✨ MAGIA: Extraer datos estructurados
            $datos = $this->analizarDatos($textoCrudo);

            return response()->json([
                'status' => 'success',
                'data' => [
                    'texto_completo' => $textoCrudo,
                    'estructurados' => $datos // <--- Esto es lo nuevo que usará tu JS
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Función privada para aplicar lógica de negocio y Regex
     */
    private function analizarDatos($texto)
    {
        $texto = mb_strtoupper($texto);
        // Normalizamos espacios y saltos
        $texto = preg_replace("/[\r\n]+/", "\n", $texto);
        $lineas = explode("\n", $texto);

        $nombre = '';
        $institucion = '';
        $cct = '';

        // --- 1. CCT ---
        // Busca 11PPR..., 11DES..., o formatos a veces separados por guiones
        if (preg_match('/\b\d{2}[A-Z]{3}\d{4}[A-Z0-9]\b/', $texto, $matches)) {
            $cct = $matches[0];
        }

        // --- 2. NOMBRE DEL ALUMNO ---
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
                $posibleNombre = trim($matches[1]);
                // Validación simple: Un nombre debe tener al menos 5 letras
                if (strlen($posibleNombre) > 5) {
                    $nombre = $posibleNombre;
                    break; // ¡Lo encontramos! Dejamos de buscar
                }
            }
        }

        // --- 3. INSTITUCIÓN ---
        
        // Lista Negra: Palabras que parecen escuelas pero NO lo son
        $listaNegra = ['GOBIERNO', 'SISTEMA EDUCATIVO', 'ESTADOS UNIDOS'];

        $patronesInst = [
            '/^(COLEGIO DE BACH[IL]+ERES)/m',
            '/EL (COLEGIO DE BACH[IL]+ERES) CERTIFICA/u',
            '/(?:EN LA|EN EL)\s+(ESCUELA|INSTITUTO|COLEGIO|UNIVERSIDAD|FACULTAD|BACHILLERATO|CENTRO)\s+(.*?)(?=\n|CON CLAVE|C\.C\.T)/u',
            '/^(EL|LA)\s+(INSTITUTO|COLEGIO|UNIVERSIDAD|CENTRO DE ESTUDIOS)\s+(.*?)$/m',
            '/^(UNIVERSIDAD|INSTITUTO TECNOL[OÓ]GICO|COLEGIO DE|FACULTAD DE|ESCUELA)\s+(.*?)$/m',
            '/A TRAV[EÉ]S DE (?:LA|EL)\s+(.*?)(?=\s+CON CLAVE)/us',
            '/DATOS DEL PLANTEL.*?INFORMACI[OÓ]N\s+(.*?)(?=\n|TIPO)/us',
        ];

        foreach ($patronesInst as $patron) {
            if (empty($institucion) && preg_match($patron, $texto, $matches)) {
                
                // Por defecto tomamos la última parte capturada (el nombre real)
                $textoEncontrado = trim(end($matches)); 
                
                // Lógica de Reconstrucción Inteligente:
                // Si el regex capturó el tipo (ej: UNIVERSIDAD) en el grupo 1, decidimos si unirlo.
                if(count($matches) > 2) {
                     $tipoPlantel = $matches[1]; // Aquí dice ESCUELA, UNIVERSIDAD, etc.
                     
                     // EXCEPCIÓN: Si dice "ESCUELA", la ignoramos (queremos solo "PROFR. J. JESUS...")
                     // Si dice cualquier otra cosa (UNIVERSIDAD, INSTITUTO), la unimos.
                     if ($tipoPlantel !== 'ESCUELA' && strlen($tipoPlantel) > 3) { 
                        $textoEncontrado = $tipoPlantel . ' ' . end($matches);
                     }
                }

                // --- FILTRO DE SEGURIDAD ---
                $esValido = true;
                foreach ($listaNegra as $palabraMala) {
                    if (str_contains($textoEncontrado, $palabraMala)) {
                        $esValido = false;
                        break;
                    }
                }

                if ($esValido && strlen($textoEncontrado) > 5) {
                    $institucion = $textoEncontrado;
                    break;
                }
            }
        }

        return [
            'nombre' => $nombre,
            'institucion' => $institucion,
            'cct' => $cct
        ];
    }
}