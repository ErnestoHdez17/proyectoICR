import sys
import os

# 1. OPTIMIZACIÓN: Forzar uso de múltiples núcleos del CPU
os.environ['OMP_NUM_THREADS'] = '4' 
os.environ['TF_CPP_MIN_LOG_LEVEL'] = '3' 
sys.stdout.reconfigure(encoding='utf-8')

try:
    import fitz  # PyMuPDF
    import numpy as np
    from PIL import Image
    import cv2   # OpenCV (Paddle lo instala automáticamente)
    from paddleocr import PaddleOCR
except ImportError:
    print("Error: Faltan librerías.")
    sys.exit(1)

# Inicialización
try:
    # cpu_threads=4: Intenta paralelizar
    ocr = PaddleOCR(lang='es', show_log=False)
except:
    ocr = PaddleOCR(lang='es')

def procesar_pdf(ruta_pdf):
    try:
        doc = fitz.open(ruta_pdf)
        
        for pagina in doc:
            # Zoom 1.0 (El más rápido)
            pix = pagina.get_pixmap(matrix=fitz.Matrix(1.0, 1.0))
            
            # Convertir a imagen PIL
            img_data = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
            img_arr = np.array(img_data)

            # --- OPTIMIZACIÓN: ESCALA DE GRISES ---
            # Convertimos de RGB (3 canales) a Gris (1 canal)
            # Esto elimina 2/3 de la información de color innecesaria
            img_gray = cv2.cvtColor(img_arr, cv2.COLOR_RGB2GRAY)

            # Ejecutar OCR sobre la imagen gris
            result = ocr.ocr(img_gray)

            if result:
                if isinstance(result, list) and len(result) > 0:
                    datos = result[0]
                    if isinstance(datos, list):
                        for linea in datos:
                            if len(linea) > 1 and isinstance(linea[1], tuple):
                                if linea[1][1] > 0.6:
                                    print(linea[1][0])
                    elif isinstance(datos, dict) and 'rec_texts' in datos:
                        for texto in datos['rec_texts']:
                            if texto: print(texto)
                        
        doc.close()

    except Exception as e:
        print(f"Error PDF: {str(e)}")

def procesar_imagen(ruta_imagen):
    try:
        # Para imágenes sueltas también aplicamos lectura simple
        result = ocr.ocr(ruta_imagen)
        # (Mismo bloque de extracción simplificado por brevedad...)
        if result and isinstance(result, list) and len(result) > 0:
             datos = result[0]
             if isinstance(datos, list):
                for linea in datos:
                    if len(linea) > 1 and isinstance(linea[1], tuple):
                        print(linea[1][0])
    except Exception as e:
        print(f"Error IMG: {str(e)}")

if __name__ == "__main__":
    if len(sys.argv) > 1:
        ruta = sys.argv[1]
        if os.path.exists(ruta):
            nombre, extension = os.path.splitext(ruta)
            if extension.lower() == '.pdf':
                procesar_pdf(ruta)
            else:
                procesar_imagen(ruta)
    else:
        print("Error: Sin ruta")