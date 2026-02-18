from fastapi import FastAPI, UploadFile, File, Form
from doctr.io import DocumentFile
from doctr.models import ocr_predictor
import cv2
import numpy as np
from pyzbar.pyzbar import decode, ZBarSymbol
import google.generativeai as genai
import json
import time

# --- 1. CONFIGURACIÓN ---

# A) MOTOR IA (Gemini)
API_KEY = "Prueba"

genai.configure(api_key=API_KEY)
model_gemini = genai.GenerativeModel('gemini-2.5-flash-lite')

# B) MOTOR OCR (DocTR)
print("--- CARGANDO MOTOR DOCTR (Texto) ---")
model_ocr = ocr_predictor(
    det_arch='db_mobilenet_v3_large', 
    reco_arch='crnn_mobilenet_v3_small', 
    pretrained=True,
    detect_orientation=False, 
    detect_language=False
)
print("--- ¡SERVIDOR LISTO! (Modo Pyzbar + Doctr + Gemini) ---")

app = FastAPI()

@app.post("/ocr")
async def process_document(
    image: UploadFile = File(...), 
    page: str = Form("1")
):
    try:
        start_total = time.time()
        content = await image.read()
        filename = image.filename.lower()
        
        # Cargar documento
        if filename.endswith(".pdf"):
            doc = DocumentFile.from_pdf(content)
        else:
            doc = DocumentFile.from_images(content)

        # --- SELECCIÓN DE PÁGINAS ---
        doc_filtrado = []
        if page == "-1":
            doc_filtrado = doc
        else:
            try:
                page_idx = int(page) - 1
            except:
                page_idx = 0     
            if 0 <= page_idx < len(doc):
                doc_filtrado = [doc[page_idx]]
            else:
                return {"status": "error", "message": "Página fuera de rango"}
        
        # TAREA A: EXTRAER TEXTO (OCR - DocTR)
        print("--- 📖 LEYENDO DOCUMENTO (OCR)... ---")
        result = model_ocr(doc_filtrado)
        full_text = ""
        lines_data = []

        for page_ocr in result.pages:
            for block in page_ocr.blocks:
                for line in block.lines:
                    words = [w.value for w in line.words]
                    line_text = " ".join(words)
                    
                    # Guardamos geometría y texto
                    lines_data.append({
                        "text": line_text,
                        "geometry": line.geometry
                    })
                    
                    full_text += line_text + "\n"

        # TAREA A.2: ESTRUCTURAR DATOS (IA - Gemini)
        gemini_data = {} # Usamos este nombre para compatibilidad con Laravel
        
        if full_text.strip(): # Solo preguntamos si hay texto
            print("--- ☁️ CONSULTANDO A GOOGLE GEMINI... ---")
            start_gemini = time.time()
            try:
                prompt = f"""
                Actúa como experto en OCR. Extrae los siguientes datos en JSON puro:
                
                Texto extraído:
                {full_text}
                
                Requisitos:
                1. "nombre": Nombre del alumno (Limpio, sin "C." ni cargos, busca quien aprobó el curso).
                - IMPORTANTE: Si ves errores de OCR como "HCRI", "HCRl" o "l-l", suelen ser la letra "H" o "HE".
                - Ejemplo: "HCRI - BERTO" -> CORRIGE A "HERIBERTO".
                - Ejemplo: "DINORAI" -> CORRIGE A "DINORA".
                2. "institucion": Nombre completo de la escuela (Organización + Plantel unidos).
                - Ejemplo: COLEGIO NACIONAL DE EDUCACION PROFESIONAL TÉCNICA Plantel CANCUN
                3. "cct": Clave de Centro de Trabajo (Ej: 14UBH0195J).

                Responde SOLO con el JSON:
                {{ "nombre": "...", "institucion": "...", "cct": "..." }}
                """

                response = model_gemini.generate_content(prompt)

                # --- NUEVO DEBUG: IMPRIMIR LO QUE DIJO LA IA ---
                print(f"\nRESPUESTA CRUDA DE GEMINI:\n{response.text}\n")
                # -----------------------------------------------
                
                # Limpieza del JSON
                texto_limpio = response.text.replace("```json", "").replace("```", "").strip()
                
                inicio = texto_limpio.find('{')
                fin = texto_limpio.rfind('}') + 1
                if inicio != -1 and fin != -1:
                    gemini_data = json.loads(texto_limpio[inicio:fin])
                
                end_gemini = time.time()
                print(f"--- TIEMPO GEMINI: {end_gemini - start_gemini:.2f} segundos ---")
                
            except Exception as e_gemini:
                print(f"FALLÓ GEMINI (Usando Fallback Local): {e_gemini}")
                gemini_data = None
        else:
            print("--- NO SE DETECTÓ TEXTO EN EL OCR ---")

        # TAREA B: EXTRAER QR
        qr_gold = None
        qr_silver = None
        qr_bronze = None
        
        # Palabras clave
        keywords_validacion = ["validacion", "verificar", "certificados", "cotejo"]

        # Contador para nombrar las imágenes de debug
        debug_counter = 0 

        for img_raw in doc_filtrado:
            if qr_gold: break 

            try:
                # 1. Preparación 
                img_cv = img_raw
                if img_raw.dtype != np.uint8:
                    if img_raw.max() <= 1.5: 
                        img_cv = (img_raw * 255).astype(np.uint8)
                    else:
                        img_cv = img_raw.astype(np.uint8)

                if len(img_cv.shape) == 3 and img_cv.shape[2] == 3:
                     gray = cv2.cvtColor(img_cv, cv2.COLOR_RGB2GRAY)
                else:
                     gray = img_cv

                # 2. Estrategias
                versiones_a_probar = []
                
                # A) Normal
                versiones_a_probar.append(("normal", gray))
                
                # B) Binarizada (Alto contraste)
                _, binary = cv2.threshold(gray, 128, 255, cv2.THRESH_BINARY | cv2.THRESH_OTSU)
                versiones_a_probar.append(("binary", binary))

                # C) Zoom 2x (Mejorado con INTER_CUBIC)
                zoomed = cv2.resize(gray, None, fx=2.0, fy=2.0, interpolation=cv2.INTER_CUBIC)
                versiones_a_probar.append(("zoom", zoomed))

                # D) Zoom Binarizado (Nueva estrategia agresiva para QRs densos)
                _, binary_zoom = cv2.threshold(zoomed, 128, 255, cv2.THRESH_BINARY | cv2.THRESH_OTSU)
                versiones_a_probar.append(("zoom_binary", binary_zoom))


                # 3. Análisis
                for nombre_tipo, imagen_prueba in versiones_a_probar:
                    
                    # --- DEBUG VISUAL: GUARDAR LO QUE VE PYTHON ---
                    # Esto guardará las imágenes en la carpeta del proyecto.
                    # Bórralo o coméntalo cuando ya funcione perfecto.
                    # debug_filename = f"debug_p{page}_{debug_counter}_{nombre_tipo}.jpg"
                    # cv2.imwrite(debug_filename, imagen_prueba) # <--- DESCOMENTAR SI FALLA PARA VER LAS IMAGENES
                    # debug_counter += 1
                    # -----------------------------------------------

                    codigos = decode(imagen_prueba, symbols=[ZBarSymbol.QRCODE]) 
                    
                    for obj in codigos:
                        texto = obj.data.decode('utf-8')
                        texto_lower = texto.lower()

                        es_url = "http://" in texto or "https://" in texto
                        tiene_keyword = any(k in texto_lower for k in keywords_validacion)

                        if es_url and tiene_keyword:
                            qr_gold = texto
                            print(f"¡ORO ENCONTRADO ({nombre_tipo})!: {qr_gold}")
                            break 
                        
                        elif es_url:
                            if qr_silver is None: 
                                qr_silver = texto
                                print(f"Plata ({nombre_tipo}): {qr_silver}")

                        else:
                            if qr_bronze is None:
                                qr_bronze = texto
                                print(f"Bronce ({nombre_tipo}): {qr_bronze}")

                    if qr_gold: break 
            
            except Exception as e_qr:
                print(f"Error QR: {e_qr}")
                continue 

        # Selección final
        qr_final = qr_gold if qr_gold else (qr_silver if qr_silver else qr_bronze)

        print(f"--- PROCESO TERMINADO EN {time.time() - start_total:.2f}s ---")
        
        # DEBUG EXTRA: Ver qué estamos enviando realmente
        print(f"--- ENVIANDO A LARAVEL: {list(gemini_data.keys()) if gemini_data else 'VACÍO'} ---")

        return {
            "status": "success",
            "full_text": full_text,
            "gemini_data": gemini_data,
            "qr_data": qr_final
        }

    except Exception as e:
        print(f"ERROR CRÍTICO: {e}")
        return {"status": "error", "message": str(e)}