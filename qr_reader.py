import sys
import cv2
import numpy as np
import os
from pyzbar.pyzbar import decode, ZBarSymbol
from pdf2image import convert_from_path

# Configuración de salida segura para Windows
sys.stdout.reconfigure(encoding='utf-8')

def log_debug(msg):
    # print(f"DEBUG: {msg}")
    pass

def es_qr_premium(texto):
    """Retorna True si el texto parece ser una URL de validación gubernamental/académica."""
    keywords_premium = ["validacion", "consulta", "verifi", "auth", "sieg", "?id=", "token", "folio=", "cert"]
    return any(k in texto.lower() for k in keywords_premium)

def seleccionar_mejor_qr(lista_qrs):
    if not lista_qrs: return None
    
    lista_unica = list(set(lista_qrs))
    
    # 1. Buscar Ganadores "Premium" (Validación explícita)
    candidatos_premium = [qr for qr in lista_unica if es_qr_premium(qr)]
    if candidatos_premium:
        # Si hay varios premium, el más largo suele tener más parámetros
        return max(candidatos_premium, key=len)

    # 2. Si no hay premium, buscar al menos que sea un link HTTP (aunque sea genérico)
    candidatos_http = [qr for qr in lista_unica if "http" in qr.lower()]
    if candidatos_http:
        return max(candidatos_http, key=len)

    # 3. Si todo falla, devolver el más largo (mayor entropía)
    return max(lista_unica, key=len)

def escanear_imagen(imagen_cv2, etiqueta):
    encontrados = []
    try:
        # Solo buscamos QRCODE para evitar ruido de otros códigos de barras
        codigos = decode(imagen_cv2, symbols=[ZBarSymbol.QRCODE]) 
        for codigo in codigos:
            if codigo.data:
                texto = codigo.data.decode("utf-8")
                encontrados.append(texto)
    except Exception:
        pass
    return encontrados

# --- INICIO ---
if len(sys.argv) < 2:
    print("ERROR: Faltan argumentos.")
    sys.exit()

ruta_archivo = sys.argv[1]
imagenes_a_procesar = []

try:
    ext = os.path.splitext(ruta_archivo)[1].lower()
    
    if ext == '.pdf':
        try:
            # Mantenemos 200 DPI para leer el QR denso
            pil_images = convert_from_path(ruta_archivo, first_page=1, last_page=2, dpi=200)
        except Exception as e:
            print(f"ERROR_CRITICO: Fallo Poppler. {e}")
            sys.exit()

        if pil_images:
            for pil_img in pil_images:
                open_cv_image = np.array(pil_img) 
                imagenes_a_procesar.append(cv2.cvtColor(open_cv_image, cv2.COLOR_RGB2BGR))
    else:
        stream = open(ruta_archivo, "rb")
        bytes = bytearray(stream.read())
        numpyarray = np.asarray(bytes, dtype=np.uint8)
        img_bgr = cv2.imdecode(numpyarray, cv2.IMREAD_UNCHANGED)
        stream.close()
        if img_bgr is not None: imagenes_a_procesar.append(img_bgr)

    # --- BUCLE PRINCIPAL (Lógica "Insistente") ---
    qrs_recolectados = []
    
    for indice, img in enumerate(imagenes_a_procesar):
        
        # Bandera para saber si ya encontramos "El Bueno" en esta página
        tenemos_premium = False

        # 1. Estrategia NORMAL
        nuevos = escanear_imagen(img, "Normal")
        qrs_recolectados.extend(nuevos)
        
        # Verificamos si ya salió el QR bueno
        if any(es_qr_premium(x) for x in nuevos): 
            tenemos_premium = True

        # 2. Estrategia GRISES (Solo si no tenemos premium)
        if not tenemos_premium:
            gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
            nuevos = escanear_imagen(gray, "Grises")
            qrs_recolectados.extend(nuevos)
            if any(es_qr_premium(x) for x in nuevos): tenemos_premium = True
            
            # 3. Estrategia BINARIZADO (Solo si seguimos sin premium)
            # Esto es vital para el QR de Jalisco que es muy denso
            if not tenemos_premium:
                h, w = gray.shape
                # Zoom agresivo (mitad inferior)
                crop_img = gray[int(h*0.40):h, 0:w] 
                
                # Binarización agresiva para resaltar puntos negros
                _, thresh = cv2.threshold(crop_img, 85, 255, cv2.THRESH_BINARY)
                nuevos = escanear_imagen(thresh, "Binarizado")
                qrs_recolectados.extend(nuevos)
                if any(es_qr_premium(x) for x in nuevos): tenemos_premium = True

        # Si encontramos un Premium, podemos dejar de revisar PAGINAS (break del for principal)
        # Si no, seguimos a la siguiente página (si la hubiera)
        if tenemos_premium:
            break

    # --- SELECCIÓN FINAL ---
    ganador = seleccionar_mejor_qr(qrs_recolectados)

    if ganador:
        print(f"RESULTADO_FINAL:{ganador}")
    else:
        print("RESULTADO_FINAL:NULL")

except Exception as e:
    print(f"ERROR_CRITICO: {str(e)}")