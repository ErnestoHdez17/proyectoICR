from fastapi import FastAPI, UploadFile, File, Form
import fitz  # PyMuPDF
import numpy as np
from PIL import Image
from paddleocr import PaddleOCR
import io
import os

# 1. INICIALIZACIÓN
print("--- CARGANDO MOTOR HÍBRIDO ---")
os.environ['TF_CPP_MIN_LOG_LEVEL'] = '3'

try:
    ocr = PaddleOCR(lang='es', enable_mkldnn=True, show_log=False)
except:
    ocr = PaddleOCR(lang='es')

print("--- ¡IA LISTA! ---")

app = FastAPI()

def extraer_texto_seguro(result):
    texto_encontrado = []
    if result:
        if isinstance(result, list) and len(result) > 0:
            datos = result[0]
            if isinstance(datos, list):
                for linea in datos:
                    if len(linea) > 1 and isinstance(linea[1], tuple):
                        if linea[1][1] > 0.6: texto_encontrado.append(linea[1][0])
            elif isinstance(datos, dict) and 'rec_texts' in datos:
                for texto in datos['rec_texts']:
                    if texto: texto_encontrado.append(texto)
    return texto_encontrado

@app.post("/ocr")
# CAMBIO CLAVE: Recibimos pagina como str (texto) con valor por defecto "1"
# Esto es mucho más robusto para evitar errores de validación 422
async def leer_documento(imagen: UploadFile = File(...), pagina: str = Form("1")):
    texto_total = []
    
    try:
        # Convertimos manualmente a entero
        try:
            num_pagina = int(pagina)
        except:
            num_pagina = 1

        contenido = await imagen.read()
        nombre_archivo = imagen.filename.lower()
        
        if nombre_archivo.endswith(".pdf"):
            with fitz.open(stream=contenido, filetype="pdf") as doc:
                idx = num_pagina - 1
                
                if 0 <= idx < len(doc):
                    paginas_a_procesar = [doc[idx]]
                else:
                    print(f"Aviso: Pág {num_pagina} no existe. Usando 1.")
                    paginas_a_procesar = [doc[0]]

                for pagina_doc in paginas_a_procesar:
                    # Zoom 1.0
                    pix = pagina_doc.get_pixmap(matrix=fitz.Matrix(1.6, 1.6))
                    img_data = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
                    img_arr = np.array(img_data)
                    
                    result = ocr.ocr(img_arr)
                    texto_total.extend(extraer_texto_seguro(result))
        
        else:
            image = Image.open(io.BytesIO(contenido)).convert("RGB")
            img_arr = np.array(image)
            result = ocr.ocr(img_arr)
            texto_total.extend(extraer_texto_seguro(result))

        return {"status": "success", "texto": "\n".join(texto_total)}

    except Exception as e:
        # Imprimimos el error en la terminal negra para que lo veas
        print(f"ERROR INTERNO: {str(e)}")
        return {"status": "error", "mensaje": str(e)}