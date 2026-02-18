<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Escuela;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ImportarEscuelas extends Command
{
    // El nombre del comando que escribirás en la terminal
    protected $signature = 'import:escuelas {file : La ruta del archivo CSV}';

    // Descripción del comando
    protected $description = 'Importa el catálogo de escuelas desde un CSV de la SEP';

    public function handle()
    {
        $filePath = $this->argument('file');

        if (!file_exists($filePath)) {
            $this->error("¡El archivo no existe en la ruta especificada!");
            return 1;
        }

        $this->info("Iniciando importación desde: $filePath");

        // --- CORRECCIÓN DE MEMORIA ---
        // En lugar de cargar todo el archivo con file(), usamos un contador ligero.
        $this->info("Calculando tamaño del archivo...");
        
        // Opción A: Contar línea por línea (Tarda unos segundos pero es exacto)
        $lineas = 0;
        $handleCount = fopen($filePath, "r");
        while(!feof($handleCount)){
            $line = fgets($handleCount);
            $lineas++;
        }
        fclose($handleCount);
        
        // Opción B (Si quieres velocidad inmediata): Comenta lo de arriba y pon:
        // $lineas = 350000; // Un estimado, el catálogo SEP ronda los 300k registros.
        
        $this->info("Total de registros a procesar: $lineas");
        // ------------------------------

        $bar = $this->output->createProgressBar($lineas);
        $bar->start();

        // Abrimos el archivo REAL para procesar
        $handle = fopen($filePath, 'r');
        
        // Saltamos encabezados
        fgetcsv($handle);

        DB::beginTransaction();
        
        try {
            $batch = [];
            $count = 0;

            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                
                // VALIDACIÓN: Si la fila no tiene al menos 24 columnas o el CCT está vacío, la saltamos.
                if (count($data) < 24 || empty($data[0])) continue;

                // --- MAPEO EXACTO SEGÚN TU CSV ---
                // Col 0: cv_cct
                // Col 1: c_nombre
                // Col 23: inmueble_c_nom_ent (Estado)
                
                // Limpieza de datos
                $cct = trim($data[0]);
                
                // UTF-8 Seguro: A veces vienen caracteres raros invisibles, esto ayuda a limpiarlos.
                $nombre = mb_convert_encoding(trim($data[1]), 'UTF-8', 'UTF-8');
                $entidad = mb_convert_encoding(trim($data[23]), 'UTF-8', 'UTF-8');

                // Opcional: Si quieres guardar el "Control" (Público/Privado), está en el índice 39 (sostenimiento_c_control)
                // $subsistema = isset($data[39]) ? trim($data[39]) : null;

                Escuela::updateOrCreate(
                    ['cct' => $cct], 
                    [
                        'nombre' => $nombre,
                        'entidad' => $entidad,
                        // 'subsistema' => $subsistema // Descomenta si agregaste esa columna en la BD
                    ]
                );

                $bar->advance();
                
                if (++$count % 1000 == 0) {
                    DB::commit();
                    DB::beginTransaction();
                }
            }
            
            DB::commit(); // Commit final
            fclose($handle);
            $bar->finish();
            $this->newLine();
            $this->info("¡Importación completada con éxito!");

        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("Ocurrió un error: " . $e->getMessage());
            Log::error($e);
        }
    }
}