<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Zxing\QrReader;

class PdfProcessingService
{
    /**
     * Convert PDF to image and save it temporarily
     */
    public function convertPdfToImage(string $pdfPath, int $page = 1, int $resolution = 300): string
    {
        try {
            // 1. Definimos la ruta de salida (igual que antes)
            $imagePath = Storage::disk('temp')->path('temp.png');

            // 2. Definimos el comando para Windows
            $binary = 'gswin64c'; 
            
            // 3. Construimos la instrucción para la terminal
            $command = sprintf(
                '%s -dSAFER -dBATCH -dNOPAUSE -sDEVICE=pnggray -r300 -dTextAlphaBits=4 -dGraphicsAlphaBits=4 -dFirstPage=%d -dLastPage=%d -sOutputFile="%s" "%s"',
                $binary,
                // $resolution, (Lo quitamos del sprintf anterior para simplificar, si lo tienes, ajústalo)
                $page,      // <--- Este valor irá a FirstPage
                $page,      // <--- Este valor irá a LastPage
                $imagePath,
                $pdfPath
            );

            exec($command . " 2>&1", $output, $returnVar);

            // 5. Verificamos si funcionó
            if (!file_exists($imagePath)) {
                // Si el archivo no está, lanzamos error mostrando lo que dijo Ghostscript
                Log::error("Ghostscript output: " . implode("\n", $output));
                throw new \Exception('No se generó la imagen. Revisa si gswin64c funciona en tu terminal.');
            }

            return $imagePath;

        } catch (\Exception $e) {
            Log::error('Error al convertir PDF: ' . $e->getMessage());
            throw new \Exception('Error conversión: ' . $e->getMessage());
        }
    }

    /**
     * Extract QR code from PDF image
     */
    public function extractQrCodeFromPdf(string $pdfPath, int $page = 1): ?string
    {
        $imagePath = null;
        $cropPath = null;

        try {
            $this->setMemoryLimit();
            
            // 1. Asegurar archivo físico
            if (!file_exists($pdfPath)) {
                 throw new \Exception("El PDF no existe en: $pdfPath");
            }

            // AHORA PASAMOS LA PÁGINA
            $imagePath = $this->convertPdfToImage($pdfPath, $page);
            
            // --- ESTRATEGIA 1: ESCANEO COMPLETO ---
            $url = $this->scanQrCodeInImage($imagePath);
            
            if ($url) {
                // ¡Éxito a la primera!
                $this->cleanup([$imagePath]);
                return $url;
            }

            // --- ESTRATEGIA 2: RECORTE ESQUINA INFERIOR DERECHA (Manual con GD) ---
            // Si falló el completo, cortamos donde suelen estar los QR en certificados
            
            // Cargamos la imagen en memoria usando PHP nativo (GD)
            $source = @imagecreatefrompng($imagePath);
            if ($source) {
                $width = imagesx($source);
                $height = imagesy($source);

                $cropX = 0; // Empezamos desde la orilla izquierda
                $cropY = (int) ($height * 0.60); // Empezamos al 70% de la altura (bajando)
                $cropW = $width; // Tomamos todo el ancho
                $cropH = $height - $cropY; // Lo que sobra hasta el final

                // Hacemos el recorte
                $cropped = imagecrop($source, ['x' => $cropX, 'y' => $cropY, 'width' => $cropW, 'height' => $cropH]);
                
                if ($cropped !== false) {
                    // Guardamos el recorte en disco
                    $cropPath = Storage::disk('temp')->path('temp_crop.png');
                    imagepng($cropped, $cropPath);
                    imagedestroy($cropped); // Liberar memoria
                }
                imagedestroy($source); // Liberar memoria original

                // Intentamos leer el QR en el recorte
                if ($cropPath && file_exists($cropPath)) {
                    $url = $this->scanQrCodeInImage($cropPath);
                }
            }

            // Limpieza final
            $this->cleanup([$imagePath, $cropPath]);

            return $url; // Devuelve URL o null si fallaron ambos intentos

        } catch (\Exception $e) {
            Log::warning('Error extrayendo QR: ' . $e->getMessage());
            $this->cleanup([$imagePath ?? null, $cropPath ?? null]);
            return null;
        }
    }

    /**
     * Helper simple para borrar archivos
     */
    private function cleanup(array $paths): void
    {
        foreach ($paths as $path) {
            if ($path && file_exists($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Scan QR code in a complete image
     */
    private function scanQrCodeInImage(string $imagePath): ?string
    {
        try {
            $qrCode = new QrReader($imagePath);
            $url = $qrCode->text();
            unset($qrCode);
            
            return $url ?: null;
        } catch (\Exception $e) {
            Log::error('Error al leer QR: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Scan QR code in a specific zone of the image
     */
    private function scanQrCodeInZone($image, array $zone, int $width, int $height): ?string
    {
        try {
            // Calcular dimensiones absolutas de la zona
            $zoneW = (int)($width * $zone['w']);
            $zoneH = (int)($height * $zone['h']);
            
            // Extraer la zona
            $zoneImage = clone $image;
            $zoneImage->crop($zoneW, $zoneH, 0, 0, 'bottom-left');
            
            // Guardar la zona temporalmente
            $zonePath = Storage::disk('temp')->path('zone.png');
            $zoneImage->toPng()->save($zonePath);
            unset($zoneImage);
            
            // Intentar decodificar el QR en esta zona
            $url = $this->scanQrCodeInImage($zonePath);
            
            return $url;
        } catch (\Exception $e) {
            Log::error('Error al escanear zona: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get zones to scan for QR codes
     */
    private function getQrScanZones(): array
    {
        return [
            // Esquina superior derecha
            ['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 0.5],
            // Esquina superior izquierda
            ['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5],
            // Esquina inferior derecha
            ['x' => 0.5, 'y' => 0.5, 'w' => 0.5, 'h' => 0.5],
            // Esquina inferior izquierda
            ['x' => 0, 'y' => 0.5, 'w' => 0.5, 'h' => 0.5],
            // Centro del documento
            ['x' => 0.25, 'y' => 0.25, 'w' => 0.5, 'h' => 0.5]
        ];
    }

    /**
     * Clean up temporary files
     */
    private function cleanupTempFiles(array $files): void
    {
        try {
            Storage::disk('temp')->delete($files);
        } catch (\Exception $e) {
            Log::warning('Error al limpiar archivos temporales: ' . $e->getMessage());
        }
    }

    /**
     * Set memory limit for processing
     */
    private function setMemoryLimit(int $limitMb = 1024): void
    {
        ini_set('memory_limit', $limitMb . 'M');
    }
}