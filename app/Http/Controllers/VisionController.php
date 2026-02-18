<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use App\Models\Escuela;
use setasign\Fpdi\Fpdi;


class VisionController extends Controller
{
    // DEFINICIÓN DEL MODELO
    private $model = 'gemini-2.5-flash-lite'; 

    public function procesarOCR(Request $request)
    {
        // ⏱️ INICIO RELOJ GLOBAL
        $t_inicio = microtime(true);
        $cronometro = []; // Guaradr tiempo de cada proceso

        // 1. VALIDACIÓN (Agregamos 'pages' como opcional)
        $validacion = Validator::make($request->all(), [
            'file' => 'required|file|mimes:pdf,jpg,png,jpeg,webp|max:20480',
            'pages' => 'nullable|string|regex:/^[0-9,\-]+$/' // Aceptamos formatos "1,3-5"
        ]);

        if ($validacion->fails()) {
            return response()->json(['success' => false, 'errors' => $validacion->errors()], 400);
        }

        // Definimos variables de limpieza al inicio
        $archivosTemporales = []; 

        try {
            $archivo = $request->file('file');
            $tipoArchivo = $archivo->getMimeType();
            $ruta = $archivo->getRealPath();
            $extension = $archivo->getClientOriginalExtension();

            // ⏱️ MEDIR CARGA DE ARCHIVO
            $cronometro['tiempo_subida_archivo'] = round(microtime(true) - $t_inicio, 4);

            // EL INTERCEPTOR DE PDF (Lógica de Recorte)
            $t_recorte_inicio = microtime(true); // Marca inicio recorte

            if ($request->filled('pages') && $extension === 'pdf') {
                try {
                    // Llamamos a la función auxiliar que hace la magia
                    $rutaCorte = $this->recortarPdf($ruta, $request->input('pages'));
                    
                    // Ahora $ruta apunta al archivo pequeño recortado.
                    $ruta = $rutaCorte;
                    
                    // Lo agregamos a la lista para borrarlo al final
                    $archivosTemporales[] = $rutaCorte;
                    
                    Log::info("PDF Recortado exitosamente. Nuevo path: $ruta");

                } catch (\Exception $e) {
                    Log::error("Fallo al recortar PDF, usaremos el original: " . $e->getMessage());
                    // Si falla el recorte, no hacemos nada y el código sigue usando el original
                }
            }

            // ⏱️ GUARDAR TIEMPO RECORTE
            $cronometro['tiempo_recorte '] = round(microtime(true) - $t_recorte_inicio, 4);

            // ==========================================================
            // 🚀 TAREA A: INICIAR PYTHON EN SEGUNDO PLANO (ASYNC)
            // ==========================================================
            $t_qr_inicio = microtime(true);
            $qrOficial = null;
            
            // Creamos ruta temporal con extensión
            $rutaPython = sys_get_temp_dir() . '/qr_proc_' . uniqid() . '.' . $extension;
            copy($ruta, $rutaPython); // Copiamos el archivo (sea el original o el recortado)
            $archivosTemporales[] = $rutaPython;
            
            $rutaScript = base_path('qr_reader.py'); 
            
            // 🔥 CAMBIO CLAVE: Usamos start() en vez de run(). Esto le dice a PHP: 
            // "Manda a llamar a Python y no lo esperes, sigue a la siguiente línea inmediatamente"
            $procesoPythonAsync = Process::start("python \"$rutaScript\" \"$rutaPython\"");

            // ==========================================================
            // 🧠 TAREA B: OCR GEMINI VISION (SIMULTÁNEO)
            // ==========================================================
            $t_gemini_inicio = microtime(true); // Marca inicio Gemini
            
            // Leemos el contenido del archivo (Original o Recortado)
            $contenidoArchivo = file_get_contents($ruta);
            $arhivoBase64 = base64_encode($contenidoArchivo);

            $prompt = "Eres un experto en extracción de datos (ICR). Analiza este documento (Certificado/Título).
            Extrae la información EXACTAMENTE con esta estructura JSON. No inventes datos.
            
            Reglas de Extracción:
            1. alumno_nombre: Solo el nombre o nombres de pila (Ej: 'Luis Ernesto').
            2. alumno_paterno: Primer apellido.
            3. alumno_materno: Segundo apellido.
            4. institucion: Nombre oficial de la escuela.
            5. cct: Clave de Centro de Trabajo (formato habitual 2 digitos, 3 letras...).
            6. fecha_emision: Busca la fecha de expedición/firma y conviértela a formato 'DD-MM-YYYY'.

            Responde SOLO con este JSON:
            {
                \"alumno_nombre\": \"...\",
                \"alumno_paterno\": \"...\",
                \"alumno_materno\": \"...\",
                \"institucion\": \"...\",
                \"cct\": \"...\",
                \"fecha_emision\": \"...\"
            }";

            // Petición a Google
            $payload = [
                'contents' => [[
                    'parts' => [
                        ['text' => $prompt],
                        ['inline_data' => ['mime_type' => $tipoArchivo, 'data' => $arhivoBase64]]
                    ]
                ]],
                'generationConfig' => ['responseMimeType' => 'application/json']
            ];

            // 1. Leemos la llave del archivo .env
            $apiKeySecreta = env('GEMINI_API_KEY');
            
            // 2. Si se nos olvidó ponerla, avisamos con un error claro
            if (empty($apiKeySecreta)) {
                throw new \Exception("Falta configurar GEMINI_API_KEY en el archivo .env");
            }

            // 3. Enviamos la petición usando la llave segura ($apiKeySecreta)
            $response = Http::retry(2, 1000)->withHeaders(['Content-Type' => 'application/json'])
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key={$apiKeySecreta}", $payload);

            if ($response->failed()) throw new \Exception("Error Google API: " . $response->body());

            $jsonCrudo = $response->json();
            $contenido = $jsonCrudo['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
            $datosEstraidos = json_decode($contenido, true);

            // Extraemos de que fuente se extrajo el dato para categorizar confinza
            $datosEstraidos['institucion_origen'] = 'OCR';

            // ⏱️ GUARDAR TIEMPO GEMINI
            $cronometro['tiempo_gemini_api'] = round(microtime(true) - $t_gemini_inicio, 4);

            // ==========================================================
            // 🏁 TAREA C: RECOGER RESULTADOS DE PYTHON
            // ==========================================================
            try {
                // PHP espera aquí a que el proceso en segundo plano termine.
                $resultadoPython = $procesoPythonAsync->wait();
                
                $respuestaResultado = $resultadoPython->output();

                if (preg_match('/RESULTADO_FINAL:(.*)/', $respuestaResultado, $matches)) {
                    $resultadoLimpio = trim($matches[1]);
                    if ($resultadoLimpio !== 'NULL' && !empty($resultadoLimpio)) {
                         $qrOficial = $resultadoLimpio;
                    }
                }
            } catch (\Exception $e) {
                Log::error("Error Python Async: " . $e->getMessage());
            }

            // ⏱️ GUARDAR TIEMPO QR (El tiempo real que tardó desde que arrancó hasta que hicimos wait)
            $cronometro['python_qr'] = round(microtime(true) - $t_qr_inicio, 4);

            // CONSOLIDACIÓN
            if (!empty($qrOficial)) {
                $datosEstraidos['qr'] = $qrOficial;
            }

            // Lógica BD Local (CCT)
            if (!empty($datosEstraidos['cct'])) {
                // 1. APLICAR LA MÁSCARA CORRECTIVA
                $cctCandidato = $this->normalizarCCT($datosEstraidos['cct']);
                
                if (preg_match('/^[0-9]{2}[a-zA-Z]{3}[0-9]{4}[a-zA-Z0-9]$/', $cctCandidato)) {
                    
                    // SI PASA, es un CCT válido
                    $datosEstraidos['cct'] = $cctCandidato;
                    
                    // Buscar en BD
                    $escuelaOficial = Escuela::where('cct', $cctCandidato)->first();
                    if ($escuelaOficial) {
                        $datosEstraidos['institucion'] = $escuelaOficial->nombre;
                        $datosEstraidos['institucion_origen'] = 'BD';
                    }

                } else {
                    // NO PASA: Era un Folio, una CURP o basura OCR
                    $datosEstraidos['cct'] = null;
                    Log::warning("CCT descartado por formato inválido: $cctCandidato");
                }
            }

            // ⏱️ CÁLCULO FINAL TOTAL
            $cronometro['total_server_time'] = round(microtime(true) - $t_inicio, 4);

            // ⏱️ LOGUEAR TIEMPOS
            Log::info("ICR cronometro Check:", $cronometro);

            return response()->json([
                'success' => true, 
                'message' => "Proceso exitoso", 
                'data' => $datosEstraidos
            ]);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        } finally {
            // LIMPIEZA FINAL Borramos todos los temporales creados
            foreach ($archivosTemporales as $temp) {
                if (file_exists($temp)) unlink($temp);
            }
        }
    }

    /**
     * Recorta un PDF usando Python (pypdf) para soportar compresión moderna.
     */
    private function recortarPdf($rutaFuente, $paginas)
    {
        // Ruta de salida temporal
        $rutaPdfTemp = sys_get_temp_dir() . '/pdf_crop_' . uniqid() . '.pdf';
        
        // Ruta del script
        $rutaScript = base_path('pdf_splitter.py');

        // Ejecutamos Python pasando: Input, String de Páginas, Output
        $process = Process::run(['python', $rutaScript, $rutaFuente, $paginas, $rutaPdfTemp]);

        if ($process->failed()) {
            // Si falla Python, lanzamos excepción para que el log lo registre
            Log::error("Error Python Splitter: " . $process->errorOutput());
            Log::error("Output Standard: " . $process->output());
            throw new \Exception("No se pudo recortar el PDF (versión comprimida o error de script).");
        }

        // Verificamos que el archivo se haya creado realmente
        if (!file_exists($rutaPdfTemp)) {
            throw new \Exception("El script de Python no generó el archivo de salida.");
        }

        return $rutaPdfTemp;
    }

    /**
     * Aplica corrección posicional estricta al CCT.
     * Estructura esperada: 10 chars -> NN LLL NNNN L
     */
    private function normalizarCCT($input)
    {
        // 1. Limpieza inicial: Mayúsculas y quitar basura (espacios, guiones, puntos)
        $cct = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $input));

        // Si la longitud no es al menos 10, no podemos aplicar la máscara segura.
        // Retornamos lo que hay (mejor eso a nada).
        if (strlen($cct) < 10) {
            return $cct; 
        }

        // Convertimos a array para manipular por índice
        $cctEstructura = str_split(substr($cct, 0, 10)); // Tomamos solo los primeros 10

        // --- DICCIONARIOS DE CORRECCIÓN ---
        
        // De Letra a Número (Para zonas numéricas)
        $coreccionANumero = [
            'O' => '0', 'D' => '0', 'Q' => '0', 'C' => '0',
            'I' => '1', 'L' => '1', '|' => '1', '/' => '1',
            'Z' => '2',
            'E' => '3',
            'A' => '4',
            'S' => '5',
            'G' => '6', 'b' => '6',
            'T' => '7', 'Y' => '7',
            'B' => '8',
            'g' => '9', 'q' => '9'
        ];

        // De Número a Letra (Para zonas de texto)
        $coreccionALetra = [
            '0' => 'O',
            '1' => 'I',
            '2' => 'Z',
            '3' => 'E',
            '4' => 'A',
            '5' => 'S',
            '6' => 'G',
            '7' => 'T',
            '8' => 'B',
            '9' => 'G'
        ];

        // APLICACIÓN DE REGLAS POR POSICIÓN

        // GRUPO 1: Posiciones 0 y 1 (Deben ser NÚMEROS - Código de Estado)
        for ($i = 0; $i <= 1; $i++) {
            if (isset($coreccionANumero[$cctEstructura[$i]])) {
                $cctEstructura[$i] = $coreccionANumero[$cctEstructura[$i]]; // Corregir error visual (ej: O -> 0)
            } elseif (!is_numeric($cctEstructura[$i])) {
                // Si es una letra rara que no está en el mapa, forzamos '0' por seguridad
                $cctEstructura[$i] = '0'; 
            }
        }

        // GRUPO 2: Posiciones 2, 3 y 4 (Deben ser LETRAS - Tipo de Centro)
        for ($i = 2; $i <= 4; $i++) {
            if (isset($coreccionALetra[$cctEstructura[$i]])) {
                $cctEstructura[$i] = $coreccionALetra[$cctEstructura[$i]]; // Corregir error visual (ej: 0 -> O)
            }
        }

        // GRUPO 3: Posiciones 5, 6, 7 y 8 (Deben ser NÚMEROS - Consecutivo)
        for ($i = 5; $i <= 8; $i++) {
            if (isset($coreccionANumero[$cctEstructura[$i]])) {
                $cctEstructura[$i] = $coreccionANumero[$cctEstructura[$i]]; // Corregir error visual (ej: B -> 8)
            }
        }

        // GRUPO 4: Posición 9 (Debe ser LETRA - Dígito Verificador)
        if (isset($coreccionALetra[$cctEstructura[9]])) {
            $cctEstructura[9] = $coreccionALetra[$cctEstructura[9]];
        }

        return implode('', $cctEstructura);
    }
    
}