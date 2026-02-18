<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use App\Models\Escuela;

class DoctrController extends Controller
{

    public function apidoctr (Request $request)
    {

        $request->merge(['pagina' => -1]);
        return $this->procesarLogicaOCR($request, 'file');
    }

    public function processImage(Request $request)
    {

        return $this->procesarLogicaOCR($request, 'image');
    }

    private function procesarLogicaOCR(Request $request, $campoArchivo)
    {
        // Aumentamos tiempo de espera para archivos pesados
        set_time_limit(600); 

        // 1. VALIDACIÓN DINÁMICA
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            $campoArchivo => 'required|file|mimes:pdf,jpg,png,jpeg|max:51200', // 50MB
            'pagina'      => 'nullable|integer'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Archivo inválido',
                'errors' => $validator->errors()
            ], 400);
        }

        $path = null;

        try {
            // 2. PREPARACIÓN DEL ARCHIVO
            $file = $request->file($campoArchivo);
            $originalName = $file->getClientOriginalName();
            
            // Guardamos temporalmente para que PHP pueda leerlo bien
            $path = $file->store('temp_doctr'); 
            $fullPath = Storage::path($path);
            $fileContent = file_get_contents($fullPath);

            // Obtenemos la página (si no viene, asumimos la 1)
            $page = $request->input('pagina', 1);

            // 3. CONEXIÓN CON PYTHON
            $response = Http::timeout(600)->attach(
                'image', $fileContent, $originalName
            )->post('http://127.0.0.1:8000/ocr', [ 
                'page' => (string)$page
            ]);

            if ($response->failed()) {
                throw new \Exception("Error al conectar con el motor de IA: " . $response->body());
            }

            $jsonResponse = $response->json();
            $textoCompleto = $jsonResponse['full_text'] ?? '';

            // 4. PROCESAMIENTO DE DATOS
            
            // A) Datos de la IA (Gemini) - Pueden venir vacíos si falló la cuota
            $iaData = $jsonResponse['gemini_data'] ?? [];
            $nombreIARaw      = $iaData['nombre'] ?? null;
            $institucionIARaw = $iaData['institucion'] ?? null;
            $cctIARaw         = $iaData['cct'] ?? null;

            // B) Datos del Regex (Respaldo Local)
            $regexData = $this->extractDataRegex($textoCompleto);

            // C) Limpieza y Selección del Mejor Dato
            
            // -- NOMBRE --
            $nombreLimpio = $nombreIARaw ? $this->limpiarNombreFinal($nombreIARaw) : null;
            // Prioridad: 1. IA Limpia, 2. IA Cruda, 3. Regex
            $nombreFinal = !empty($nombreLimpio) 
                ? $nombreLimpio 
                : ($nombreIARaw ? mb_strtoupper(trim($nombreIARaw), 'UTF-8') : $regexData['nombre']);

            // -- CCT --
            $cctIA = $cctIARaw ? $this->limpiarCCT($cctIARaw) : null;
            // Prioridad: IA > Regex
            $cctRegex = $regexData['cct'] ? $this->limpiarCCT($regexData['cct']) : null;

            // Prioridad: 1. IA Limpia, 2. Regex Limpio
            $cctFinal = $cctIA ?: $cctRegex;

            // -- INSTITUCIÓN (Candidata) --
            $instLimpia = $institucionIARaw ? $this->limpiarInstitucion($institucionIARaw, false) : null;
            $institucionIA = !empty($instLimpia) 
                ? $instLimpia 
                : ($institucionIARaw ? mb_strtoupper(trim($institucionIARaw), 'UTF-8') : null);
            
            $instCandidata = !empty($institucionIA) ? $institucionIA : $regexData['institucion'];

            // 5. VALIDACIÓN CON BASE DE DATOS
            // Si tenemos un CCT, buscamos el nombre oficial en SQLite
            $institucionFinal = $this->resolverNombreInstitucion($cctFinal, $instCandidata);

            // 6. RESPUESTA FINAL
            $datos = [
                'nombre'      => $nombreFinal,
                'institucion' => $institucionFinal, // Dato oficial de BD (si existe)
                'cct'         => $cctFinal,
                'qr_raw'      => $jsonResponse['qr_data'] ?? null
            ];

            // Borramos el archivo temporal
            if ($path && Storage::exists($path)) {
                Storage::delete($path);
            }

            return response()->json([
                'status' => 'success',
                'filename' => $originalName,
                'data' => [
                    'extracted_data' => $datos,
                    'full_text' => $textoCompleto
                ]
            ]);

        } catch (\Exception $e) {
            // Si algo falla, borramos el temporal y avisamos
            if ($path && Storage::exists($path)) Storage::delete($path);
            
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    // Funcion para procesar el texto con Regex
    private function extractDataRegex($text)
    {
        $data = [
            'nombre' => null,
            'institucion' => null,
            'cct' => null
        ];

        // BUSCAR CCT (2 digitos + 3 letras + 4 digitos + 1 letra)
        if (preg_match('/\b([A-Z0-9]{2}[A-Z0]{3}[0-9O]{4}[A-Z0-9])(?![A-Z]{7,8})/i', $text, $matches)) {
            
            $cctRaw = strtoupper($matches[1]);

            // 1. Separamos las piezas
            $parteEstado = substr($cctRaw, 0, 2);   // "11"
            $parteNivel  = substr($cctRaw, 2, 3);   // "ES0"
            $parteZona   = substr($cctRaw, 5, 4);   // "0002"
            $parteFinal  = substr($cctRaw, 9);      // "Z"

            // 2. CORRECCIÓN DE NIVEL (Letras): 
            // Si hay un '0' en las letras (pos 3,4,5), lo volvemos 'O'
            $parteNivel = str_replace('0', 'O', $parteNivel);

            // 3. CORRECCIÓN DE ZONA (Números):
            // Si hay una 'O' en los números (pos 6,7,8,9), la volvemos '0'
            $parteZona = str_replace('O', '0', $parteZona);

            // 4. Reconstruimos
            $data['cct'] = $parteEstado . $parteNivel . $parteZona . $parteFinal;
        }

        // Dividimos el texto en líneas para buscar nombre e institución
        $lines = explode("\n", $text);
        $linesRaw = explode("\n", $text);

        // BUSCAR INSTITUCIÓN
        $orgEncontrada = '';
        $plantelEncontrado = '';

        // Palabras clave para Organización Principal
        $keywordsOrg = ["UNIVERSIDAD", "COLEGIO", "INSTITUTO", "ESCUELA", "BACHILLERATO", "DIRECCION GENERAL"];
        // Palabras clave para Unidad Específica
        $keywordsPlantel = ["PLANTEL", "CENTRO DE", "UNIDAD", "FACULTAD", "CAMPUS", "PREPARATORIA", "ESCUELA"];

        // Solo buscamos en las primeras 50 líneas (encanezado + cuerpo inicial)
        $lines = [];
        foreach ($linesRaw as $line) {
            // Solo guardamos la línea si tiene al menos 4 caracteres (o es un CCT corto)
            if (strlen(trim($line)) > 3) {
                $lines[] = $line;
            }
        }
        $limitLines = array_slice($lines, 0, 50);

        foreach ($limitLines as $i => $line) {
            $lineUpper = mb_strtoupper($line, 'UTF-8');
            
            // A) Buscar Organización
            if (empty($orgEncontrada)) {
                foreach ($keywordsOrg as $key) {
                    if (str_contains($lineUpper, $key) && strlen($line) > 10 && !str_contains($lineUpper, 'DIRECTOR')) {
                    
                    $tempOrg = $this->limpiarInstitucion($line);

                    // LOGICA DE REPARACION DE LINEAS ROTAS
                    if (in_array($tempOrg, ['DIRECCION GENERAL', 'COLEGIO DE', 'CENTRO DE ESTUDIOS', 'CENTRO DE BACHILLERATO'])) {
                        
                        // Miramos hasta 3 líneas adelante buscando el complemento
                        for ($offset = 1; $offset <= 3; $offset++) {
                            // Verificamos que exista la línea siguiente
                            if (!isset($limitLines[$i + $offset])) break;
                            
                            $nextLine = $limitLines[$i + $offset];
                            $nextLineUpper = mb_strtoupper($nextLine, 'UTF-8');

                            // 1. Ignorar basura (líneas de menos de 4 letras, ej: "a", "d un")
                            if (strlen(trim($nextLine)) < 4) continue;

                            // 2. Si la línea siguiente parece continuar el nombre...
                            // (Contiene BACHILLERATO, ESTUDIOS, EDUCACION, TECNOLOGICA, etc.)
                            $palabrasConectoras = ['BACHILLERATO', 'ESTUDIOS', 'EDUCACION', 'SUPERIOR', 'TECNOLOGICA', 'CIENTIFICOS'];
                            
                            $esContinuacion = false;
                            foreach($palabrasConectoras as $conector) {
                                if (str_contains($nextLineUpper, $conector)) {
                                    $esContinuacion = true;
                                    break;
                                }
                            }

                            if ($esContinuacion) {
                                // ¡Encontramos la segunda parte! La pegamos.
                                // Usamos limpiarInstitucion para quitar residuos si los hubiera
                                $segundaParte = $this->limpiarInstitucion($nextLine);
                                $tempOrg .= ' ' . $segundaParte;
                                break; // Ya unimos, dejamos de buscar
                            }
                        }
                    }

                    $orgEncontrada = $tempOrg;
                    break;
                }
                }
            }

            // B) Buscar Plantel
            if (empty($plantelEncontrado)) {
                foreach ($keywordsPlantel as $key) {
                    if (str_contains($lineUpper, $key)) {
                        
                        // CORRECCIÓN: ETIQUETAS DE FORMULARIO
                        if (str_contains($lineUpper, 'DATOS DEL') || str_contains($lineUpper, 'SERVICIO EDUCATIVO')) {
                            
                            for ($k = 1; $k <= 4; $k++) {
                                if (!isset($lines[$i + $k])) break;
                                
                                $candidateLine = $limitLines[$i + $k] ?? ''; 
                                $candidateUpper = mb_strtoupper($candidateLine, 'UTF-8');

                                // Ignoramos basura (líneas con menos de 4 letras)
                                if (strlen(trim($candidateLine)) < 4) continue;

                                // Ignoramos si la siguiente línea es un CCT
                                if (preg_match('/[0-9]{2}[A-Z]{3}[0-9]/', $candidateUpper)) continue;

                                $plantelEncontrado = $this->limpiarInstitucion($candidateLine, true);
                                break;
                            }

                            // Si encontramos el nombre real abajo, rompemos el foreach de keywords
                            if (!empty($plantelEncontrado)) break;
                            
                            // Si no encontramos nada abajo, hacemos continue para IGNORAR esta línea
                            continue; 
                        }

                        // Si NO es una etiqueta guardamos la línea tal cual
                        $plantelEncontrado = $this->limpiarInstitucion($line, true); 
                        break;
                    }
                }
            }
        }

        // C) Lógica de Fusión Inteligente
        if (!empty($plantelEncontrado)) {
            // Si el plantel ya incluye el nombre de la organización entonces solo usamos el plantel para no repetir
            if (!empty($orgEncontrada) && str_contains($plantelEncontrado, $orgEncontrada)) {
                $data['institucion'] = $plantelEncontrado;
            } 
            // Si son diferentes (ej: Org="UNIVERSIDAD...", Plantel="PLANTEL CUAUHTEMOC") -> Unimos
            elseif (!empty($orgEncontrada)) {
                 // Un pequeño check para no pegar cosas muy redundantes
                 $data['institucion'] = $orgEncontrada . ' ' . $plantelEncontrado;
            } 
            // Si solo encontramos plantel
            else {
                $data['institucion'] = $plantelEncontrado;
            }
        } 
        // Si no encontramos plantel, nos quedamos con la organización
        elseif (!empty($orgEncontrada)) {
            $data['institucion'] = $orgEncontrada;
        }

        // BUSCAR NOMBRE
        $data['nombre'] = $this->encontrarNombrePorContexto($lines);

        return $data;
    }


    private function limpiarCCT($cctRaw)
    {
        if (empty($cctRaw)) return null;

        // Limpieza básica
        $cctRaw = strtoupper(trim($cctRaw));

        if (strlen($cctRaw) > 12) return null;

        // Corrección de prefijos comunes mal leídos (Ej: TI -> 11)
        $prefijosBasura = [
            '/^TI/' => '11',
            '/^II/' => '11',
            '/^I1/' => '11',
            '/^1I/' => '11',
            '/^O1/' => '01',
        ];
        $cctRaw = preg_replace(array_keys($prefijosBasura), array_values($prefijosBasura), $cctRaw);

        // ASEGURAR QUE LOS PRIMEROS 2 SEAN NÚMEROS
        // Si después de los prefijos siguen siendo letras (como la T de TI), las forzamos
        for ($i = 0; $i <= 1; $i++) {
            if (isset($cctRaw[$i]) && !is_numeric($cctRaw[$i])) {
                $mapaErrores = [
                    'T' => '1', 'I' => '1', 'L' => '1', 
                    'O' => '0', 'S' => '5', 'G' => '6', 'B' => '8'
                ];
                $charActual = $cctRaw[$i];
                if (isset($mapaErrores[$charActual])) {
                    $cctRaw[$i] = $mapaErrores[$charActual];
                }
            }
        }
        // 1. REGLA: Posición 5 (Índice 4) debe ser Letra
        if (isset($cctRaw[4]) && $cctRaw[4] === '0') {
            $cctRaw[4] = 'O';
        }

        // 2. REGLA: Posiciones Numéricas deben ser Dígitos
        $indicesNumericos = [0, 1, 5, 6, 7, 8];
        foreach ($indicesNumericos as $idx) {
            if (isset($cctRaw[$idx]) && $cctRaw[$idx] === 'O') {
                $cctRaw[$idx] = '0';
            }
        }

        // 3. REGLA: Correcciones del último carácter
        $ultimoIndice = strlen($cctRaw) - 1;
        if ($ultimoIndice > 0) {
            $ultimoCaracter = $cctRaw[$ultimoIndice];
            $correccionesFinales = [
                '8' => 'S', '5' => 'S', '0' => 'O', 
                '1' => 'I', '2' => 'Z', '6' => 'G'
            ];
            if (isset($correccionesFinales[$ultimoCaracter])) {
                $cctRaw[$ultimoIndice] = $correccionesFinales[$ultimoCaracter];
            }
        }

        return $cctRaw;
    }

    // Limpiador especializado para Instituciones
    private function limpiarInstitucion($text, $isSpecific = false)
    {
        $limpia = mb_strtoupper(trim($text), 'UTF-8');

        if ($isSpecific) {
            $anchors = ['PLANTEL', 'CENTRO DE', 'UNIDAD', 'FACULTAD', 'ESCUELA'];
            $firstPos = mb_strlen($limpia);
            $found = false;
            foreach ($anchors as $anchor) {
                $pos = mb_stripos($limpia, $anchor);
                if ($pos !== false && $pos < $firstPos) {
                    $firstPos = $pos;
                    $found = true;
                }
            }
            if ($found) $limpia = mb_substr($limpia, $firstPos);
        }

        // LIMPIEZA INICIO
        $limpia = preg_replace([
            '/^(?:ACREDIT[OÓ]|CURS[OÓ](?:\s+Y\s+APROB[OÓ])?|APROB[OÓ]|ADSCRITO)\s+(?:EN\s+EL|EN\s+LA|AL|A\s+LA)\s+(?:ESCUELA\s+)?/u',            
            '/^(?:LA\s+)?SECRETARIA\s+DE\s+EDUCACION\s+PUBLICA[,\.]?\s+(?:A\s+TRAV[ÉE]S\s+DE\s+LA\s+)?/u',
            '/^EN\s+(?:EL|LA)\s+(?:ESCUELA\s+)?/u',
            '/^LA\s+/u',
            '/ORGANISMO\s+(?:P[ÚU]BLICO\s+)?DESCENTRALIZADO\s*(?:DELE?\s+ESTADO)?/iu',
            '/SECTOR\s+EDUCATIVO/iu',
            '/ADMINISTRACI[ÓO]N\s+P[ÚU]BLICA\s+FEDERAL/iu',
            '/DEPENDIENTE\s+DE(\s+LA)?/iu'
        ], '', $limpia);

        // CORTE FINAL (STOP WORDS)
        $stopPattern = '/[\s\.,-]*(?:CENTRO\s+DE\s+TRABAJO|CON\s+CLAVE|ADSCRITO|DE\s+LA\s+ESCUELA|CON\s+CCT|CLAVE:|CON\s+RECONOCIMIENTO).*$/iu';
        
        $limpia = preg_replace($stopPattern, '', $limpia);

        // Limpieza final de caracteres
        $limpia = str_replace([',', '"', "'"], ' ', $limpia);
        
        $anchors = ['DIRECCION', 'CENTRO', 'INSTITUTO', 'COLEGIO', 'ESCUELA', 'UNIVERSIDAD', 'SECRETARIA', 'PREPARATORIA', 'BACHILLERATO'];
        
        $firstPos = mb_strlen($limpia);
        $found = false;

        foreach ($anchors as $anchor) {
            // Buscamos la palabra clave con límite de palabra (\b)
            $pos = strpos($limpia, $anchor);
            
            if ($pos !== false) {
                // Nos quedamos con la posición más pequeña
                if ($pos < $firstPos) {
                    $firstPos = $pos;
                    $found = true;
                }
            }
        }

        // Agregamos iniciales comunes a la lista blanca para que no las borre
        $conectoresValidos = 'DE|DEL|EL|LA|LAS|LOS|AL|EN|Y|NO|II|III|IV|VI|XI|V|J|MA|L|C|K|B';
        
        // Borramos palabras cortas (1-2 letras) QUE NO ESTÉN EN LA LISTA ANTERIOR
        $limpia = preg_replace('/\b(?!(?:' . $conectoresValidos . ')\b)[A-ZÑ]{1,2}\b/u', '', $limpia);

        // Buscamos "PLANTEL REGISTRADO" y borramos todo lo que siga
        $limpia = preg_replace('/PLANTEL\s+REGISTRADO.*$/iu', '', $limpia);
        
        // Buscamos "SEGUN PRONUNCIAMIENTO"
        $limpia = preg_replace('/SEG[UÚ]N\s+PRONUNCIAMIENTO.*$/iu', '', $limpia);
        
        // También quitamos los dos puntos al final si quedaron
        $limpia = rtrim($limpia, ': ');

        $typos = [
            '/AUT[ÔO0]NOMA/u' => 'AUTONOMA', 
            '/M[EÊ3]XICO/u'   => 'MEXICO', 
            '/LEON U$/u'      => 'LEON II',
            '/CLAUHTEMDC/u'   => 'CUAUHTEMOC',
            '/TECNI[C]A/u'    => 'TECNICA',
            '/ENLINEA/u'      => 'EN LINEA',
            '/YDE\s/u'        => 'Y DE ',
            '/YDE$/u'         => 'Y DE',
            '/TERNICA/u'      => 'TECNICA',
            '/CONALE\b/u'     => 'CONALEP',
            '/PREPARATORIAL/u'   => 'PREPARATORIA',  
        ];
        $limpia = preg_replace(array_keys($typos), array_values($typos), $limpia);
        $limpia = preg_replace('/\s+[0-9]{2}[A-Z]{3}[A-Z0-9]{4,5}[A-Z0-9]?$/', '', $limpia);
        
        return trim(preg_replace('/\s+/', ' ', $limpia));
    }


    /**
     * Busca el CCT en la BD. Si existe, devuelve el nombre oficial.
     * Si no, devuelve el nombre extraído por OCR (limpio).
     */
    private function resolverNombreInstitucion($cctLimpio, $nombreOcrLimpio)
    {
        if ($cctLimpio) {
            // Buscamos en base de datos local
            $escuelaOficial = Escuela::where('cct', $cctLimpio)->first();

            if ($escuelaOficial) {
                // Devolvemos el nombre oficial y logueamos el éxito.
                Log::info("CCT Encontrado en BD: $cctLimpio -> {$escuelaOficial->nombre}");
                return $escuelaOficial->nombre;
            }
        }

        // Si no hay CCT o no está en la BD, nos quedamos con el OCR limpio
        return $nombreOcrLimpio;
    }

    private function encontrarNombrePorContexto($lines)
    {
        // 1. INTENTO DE REGEX LEGAL (Mantenemos esto por si acaso el OCR sale limpio)
        $regexLegales = [
            '/CONFIERE\s+EL\s+GRADO\s+ACAD[ÉE]MICO\s+DE\s+(?:MAESTRO|DOCTOR|LICENCIADO)\s+A\s+(?!LA|EL)(.{5,60})/iu',
            '/CERTIFICA\s+QUE[:\.]?\s+(?!LA|EL)(.{5,60}?)(?=\s+(?:CON|CURS[OÓ]|HA|ACREDIT[OÓ]))/iu',
            '/OTORGA\s+A\s+(?!LA|EL)(.{5,60}?)(?=\s+(?:EL|LA|POR))/iu',
            '/HACE\s+CONSTAR\s+QUE[:\.]?\s+(?!LA|EL)(.{5,60}?)(?=\s+(?:CON|CURS[OÓ]|HA|ACREDIT[OÓ]))/iu',
            '/CONSTA\s+QUE\s+(?:EL|LA)?\s*(?:[\*\s]*C\.?)?\s*(.{5,60}?)(?=\s+(?:[\*]{2,}|CUYA|QUIEN|APROB[OÓ]))/iu',
        ];

        $fullText = implode(" ", $lines);
        foreach ($regexLegales as $regex) {
            if (preg_match_all($regex, $fullText, $matches)) {
                foreach ($matches[1] as $candidatoRaw) {
                    $candidatoLimpio = $this->limpiarNombreFinal($candidatoRaw);
                    if (!$this->esBasura($candidatoLimpio)) {
                        return $candidatoLimpio; 
                    }
                }
            }
        }

        // 2. BÚSQUEDA POR ZONA (LA ESTRATEGIA FUERTE PARA "DINORA")
        // Tratamos ciertas frases como "Señales de Tráfico" para buscar debajo de ellas.
        $indicesEncabezado = [];
        
        foreach ($lines as $index => $line) {
            $lineUpper = mb_strtoupper($line, 'UTF-8');
            
            // LISTA DE ENCABEZADOS ACTIVADORES
            if (
                (str_contains($lineUpper, 'DATOS') && (str_contains($lineUpper, 'ALUMNO') || str_contains($lineUpper, 'ESTUDIANTE'))) ||
                str_contains($lineUpper, 'SE EXPIDE A') || 
                str_contains($lineUpper, 'A FAVOR DE') ||
                str_contains($lineUpper, 'EL ALUMNO') ||
                str_contains($lineUpper, 'CONFIERE A') || // Títulos
                str_contains($lineUpper, 'CERTIFICA QUE') || // <--- AGREGADO: Ahora es un ancla vertical
                str_contains($lineUpper, 'HACE CONSTAR QUE')
            ) {
                $indicesEncabezado[] = $index;
            }
        }

        
        // Analizamos las líneas DEBAJO de los encabezados
        foreach ($indicesEncabezado as $idx) {
            // AUMENTO DE RANGO: Buscamos hasta 10 líneas abajo (Vital para saltar basura OCR)
            for ($offset = 1; $offset <= 10; $offset++) {
                if (!isset($lines[$idx + $offset])) continue;

                $lineaActual = $lines[$idx + $offset];
                
                if ($offset === 0) {
                    $lineaActual = preg_replace('/^.*(ALUMNO|NOMBRE|ESTUDIANTE)[:\s]*/iu', '', $lineaActual);
                }
                // Si la línea NO es basura, ¡es el nombre!
                // La función esBasura se encargará de ignorar "V - n E", "Cd", etc.
                if (!$this->esBasura($lineaActual)) {
                    // Limpieza final y retorno
                    return $this->limpiarNombreFinal($lineaActual);
                }
            }
        }

        return null; // No se encontró nada
    }

    // Detecta si una línea es basura administrativa y NO un nombre
    private function esBasura($texto) {
        $t = mb_strtoupper(trim($texto), 'UTF-8');
        
        // 1. Si es muy corto, basura.
        if (mb_strlen($t) < 5) return true;

        // 2. CHEQUEO DE FRAGMENTACIÓN (Ajustado)
        // Limpiamos espacios múltiples para contar bien
        $palabras = explode(' ', preg_replace('/\s+/', ' ', $t));
        $cortas = 0;
        $total = count($palabras);
        
        foreach($palabras as $p) {
            // Consideramos "corta" cualquier cosa de 1 o 2 letras
            if (mb_strlen($p) < 3) $cortas++;
        }
        
        // CAMBIO: Si el 50% o más son letras sueltas, es basura. (Antes era > 0.5, ahora >= 0.5)
        // Esto elimina líneas como "au Sistom" (1 de 2 = 50% basura)
        if ($total > 0 && ($cortas / $total) >= 0.5) return true;

        // 3. Lista Negra Ampliada
        $palabrasProhibidas = [
            // Materias y Áreas que actúan como barrera
            'MATEMATICAS', 'FISICO', 'QUIMICO', 'BIOLOGICAS', 'CIENCIAS', 
            'SOCIALES', 'HUMANIDADES', 'TECNOLOGICO', 'ASIGNATURAS', 
            'PLAN', 'ESTUDIOS', 'AREA', 'MODULO', 'COMPETENCIA',

            'BOLETA', 'MODALIDAD', 'ESCOLARIZADA', 'ESCOLAR', 'CARRERA', 
            'ESPECIALIDAD', 'PASANTE', 'PROMEDIO', 'LETRAS', 'NUMERO',
            'CRÉDITOS', 'TOTAL', 'REVALIDACIÓN', 'EQUIVALENCIA', 'ACREDITACIÓN',
            'FÍSICO', 'MATEMÁTICAS', 'INGENIERÍA', 'TECNICÓ',

            // Palabras específicas de este caso (SLP)
            'ISECUR', 'PAPER', 'CENTRALIZADA', 'EVALUACIONES', 'PARCIALES', 
            'ORDINARIO', 'EXTRAORDINARIO', 'EXAMEN', 'ACTA',

            // Términos administrativos genéricos
            'DATOS', 'ALUMNA', 'ALUMNO', 'ESTUDIANTE', 'NOMBRE', 
            'APELLIDO', 'MATERNO', 'PATERNO', 'CURP', 'MATRICULA', 
            'CLAVE', 'DOMICILIO', 'FECHA', 'EXPEDICION', 'LUGAR', 
            'INSTITUCION', 'ESCUELA', 'EDUCACION', 'SECRETARIA', 
            'DIRECCION', 'GENERAL', 'CERTIFICADO', 'FOLIO', 'SEXO',
            'PRIMER', 'SEGUNDO', 'EDAD', 'PROMEDIO', 'CREDITOS',
            'BACHILLERATO', 'TERMINACION', 'ESTUDIOS', 'VIGENCIA',
            
            // Variantes de SISTEMA / ESTADO (Errores comunes OCR)
            'SISTEMA', 'SISTOM', 'SISTUM', 'ALSIST', 'SIST', 
            'ESTADO', 'GOBIERNO', 'MEXICO', 'EXICO', 'GUBERNATIVO',
            
            // Variantes de EDUCATIVO / NACIONAL (Errores comunes OCR)
            'NACIONAL', 'UCAT', 'EDUCAT', 'RIVON', 'REMATE', 'COUGA',
            'SUPERIOR', 'MEDIA', 'BASICA', 'PUBLICA', 'PRIVADA'
        ];

        foreach ($palabrasProhibidas as $basura) {
            // Usamos str_contains para encontrar "SISTOM" aunque esté pegado a algo más
            if (str_contains($t, $basura)) return true;
        }
        
        // 4. Números: Si tiene 3 o más dígitos seguidos, es un folio o fecha, no un nombre.
        if (preg_match('/\d{3,}/', $t)) return true;

        return false;
    }

    // Limpiador final
    private function limpiarNombreFinal($nombre) 
    {
        // 0. CIRUGÍA RECONSTRUCTIVA
        $nombre = preg_replace('/\s*-\s*/u', ' ', $nombre);

        // 1. ISLAS DE MAYÚSCULAS
        if (preg_match_all('/\b[A-ZÑÁÉÍÓÚ]{3,}(?:\s+(?:[A-ZÑÁÉÍÓÚ]{2,}|DE|LA|DEL|LOS|LAS|Y|MA|J|MC))*\b/u', $nombre, $matches)) {
            $mejorCandidato = '';
            foreach ($matches[0] as $match) {
                if (mb_strlen($match) > mb_strlen($mejorCandidato)) {
                    $mejorCandidato = $match;
                }
            }
            if (!empty($mejorCandidato)) $nombre = $mejorCandidato;
        }

        // 2. Estandarizar
        $nombre = mb_strtoupper($nombre, 'UTF-8');
        
        // 2.5 DICCIONARIO
        $correcciones = [
            'HCRIBERTO' => 'HERIBERTO',
            'HCRI'      => 'HERI',
            'MA. '      => 'MA ',
            'J. '       => 'J ',
            'U. '       => 'U ', 
        ];
        $nombre = str_replace(array_keys($correcciones), array_values($correcciones), $nombre);

        // 3. Limpieza caracteres
        $nombre = str_replace(['_', '.', ',', ':', '"', '(', ')', '*', '|', '/', '\\'], ' ', $nombre);
        $nombre = preg_replace('/[0-9]/', '', $nombre);

        // 4. PODA INTELIGENTE
        $palabras = explode(' ', trim(preg_replace('/\s+/', ' ', $nombre)));
        $resultado = [];
        $inicioEncontrado = false;
        
        $conectoresValidos = ['DE', 'LA', 'EL', 'LOS', 'LAS', 'DEL', 'MA', 'MC'];
        $inicialesValidas  = ['Y', 'J'];

        foreach ($palabras as $palabra) {
            $len = mb_strlen($palabra);

            // --- FASE 1: ¿ES BASURA? ---
            if (!$inicioEncontrado) {
                // Basura de inicio (Cabeza)
                if ($len < 3 && !in_array($palabra, $conectoresValidos)) continue; 
                
                // Filtro SLP y palabras prohibidas
                if (in_array($palabra, ['TIAT', 'NIFUX', 'DATOS', 'NOMBRE', 'MATRICULA', 'ALUMNO', 'PAPER', 'EC', 'SEC'])) {
                    continue;
                }
                
                $inicioEncontrado = true;
            } else {
                // Basura interna (letras sueltas en medio del nombre)
                if ($len === 1 && !in_array($palabra, $inicialesValidas)) continue;
            }

            // --- FASE 2: CORRECCIONES UNIVERSALES (DINORAI) ---
            // Aplicamos esto a TODAS las palabras que sobrevivieron la fase 1
            
            // Corrección DINORAI -> DINORA
            if ($len > 4 && str_ends_with($palabra, 'AI')) {
                $excepciones = ['SARAI', 'CITLALI', 'XITLALI', 'MAGALI', 'YULIDIA']; 
                if (!in_array($palabra, $excepciones)) {
                    $palabra = mb_substr($palabra, 0, -1);
                }
            }

            // Si la palabra es 'IY' o 'YI' (error común de 'Y'), la corregimos a 'Y'
            if ($palabra === 'IY' || $palabra === 'YI') {
                $palabra = 'Y';
            }

            // Si es una sola letra suelta que no es 'Y' ni 'J' ni 'A', y estamos al inicio, la saltamos
            if (mb_strlen($palabra) === 1 && !in_array($palabra, ['Y', 'J', 'A'])) {
                if (!$inicioEncontrado) continue; 
            }

            // --- FASE 3: GUARDAR ---
            $resultado[] = $palabra;
        }

        // 5. PODA DE COLA (Tail)
        if (!empty($resultado)) {
            $ultima = end($resultado);
            if (mb_strlen($ultima) === 1 && !in_array($ultima, $inicialesValidas)) {
                array_pop($resultado);
            }
        }

        $nombre = implode(' ', $resultado);
        $nombre = preg_replace('/^(NOMBRE|ALUMNO|EL ALUMNO|ESTUDIANTE|EL|LA|C\.|[:\.])+\s*/u', '', $nombre);

        return (mb_strlen($nombre) > 3) ? trim($nombre) : '';
    }
}