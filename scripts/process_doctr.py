import sys
import json
import os
import traceback
import re
from doctr.io import DocumentFile
from doctr.models import ocr_predictor

# Configurar salida UTF-8
sys.stdout.reconfigure(encoding='utf-8')

def extract_data(text):
    # Inicializamos el diccionario con las llaves que tú quieres
    data = {
        "nombre": None,
        "institucion": None,
        "cct": None
    }

    # 1. BUSCAR CCT (El patrón es muy estricto: 2 dígitos + 3 letras + 4 dígitos + 1 letra)
    # Ejemplo real: 11PPR0045X
    cct_match = re.search(r'\b\d{2}[A-Z]{3}\d{4}[A-Z]\b', text)
    if cct_match:
        data['cct'] = cct_match.group(0)

    # 2. BUSCAR INSTITUCIÓN
    # Buscamos palabras clave comunes en escuelas y tomamos esa línea completa
    palabras_clave_escuela = ["ESCUELA", "INSTITUTO", "COLEGIO", "UNIVERSIDAD", "BACHILLERATO", "PRIMARIA", "SECUNDARIA"]
    
    lines = text.split('\n')
    for line in lines:
        # Convertimos a mayúsculas para comparar sin miedo
        line_upper = line.upper()
        # Si alguna palabra clave está en la línea, asumimos que esa es la institución
        if any(keyword in line_upper for keyword in palabras_clave_escuela):
            # Limpieza básica para quitar basura alrededor
            data['institucion'] = line.strip()
            break # Nos quedamos con la primera que encontremos

    # 3. BUSCAR NOMBRE (Basado en la etiqueta "Nombre:")
    # Buscamos la línea que tenga "Nombre" y tratamos de limpiar la etiqueta
    for i, line in enumerate(lines):
        if "NOMBRE" in line.upper():
            # A veces el nombre está en la misma línea: "Nombre: Juan Perez"
            clean_line = re.sub(r'Nombre\(?s?\)?[:\.]?', '', line, flags=re.IGNORECASE).strip()
            if len(clean_line) > 3: # Si quedó algo después de borrar "Nombre:", ese es el nombre
                data['nombre'] = clean_line
            # A veces está en la línea de abajo
            elif i + 1 < len(lines):
                data['nombre'] = lines[i+1].strip()
            break

    return data

def main():
    try:
        if len(sys.argv) < 2:
            raise ValueError("Faltan argumentos")
        
        raw_path = sys.argv[1]
        # 1. RECIBIR EL ÍNDICE DE PÁGINA (si no llega, es None)
        target_page_index = int(sys.argv[2]) if len(sys.argv) > 2 else None

        file_path = raw_path.replace('\\', '/')

        if not os.path.exists(file_path):
            raise FileNotFoundError(f"Archivo no encontrado: {file_path}")

        # Cargar documento
        file_ext = os.path.splitext(file_path)[1].lower()
        if file_ext == '.pdf':
            doc = DocumentFile.from_pdf(file_path)
        else:
            doc = DocumentFile.from_images(file_path)

        # --- MAGIA DE PAGINACIÓN ---
        # Si es PDF y nos pidieron una página específica, filtramos ANTES de procesar
        # Esto hace que sea MUCHO más rápido porque no lee todo el libro.
        if target_page_index is not None and file_ext == '.pdf':
            # Validar que la página exista
            if target_page_index >= len(doc):
                print(json.dumps({"error": f"La página {target_page_index + 1} no existe. El PDF solo tiene {len(doc)} páginas."}))
                sys.exit(1)
            
            # docTR permite pasar una lista de páginas a procesar, pero lo más fácil
            # es pasarle solo la página que queremos al modelo.
            # Sin embargo, la estructura 'doc' es una lista de arrays numpy.
            # Podemos simplemente recortar la lista:
            doc = [doc[target_page_index]] 

        # Procesar
        #model = ocr_predictor(det_arch='db_resnet50', reco_arch='crnn_vgg16_bn', pretrained=True)
        model = ocr_predictor(det_arch='db_mobilenet_v3_large', reco_arch='crnn_mobilenet_v3_large', pretrained=True)
        result = model(doc)

        cleaned_text = ""
        for page in result.pages:
            for block in page.blocks:
                for line in block.lines:
                    line_text = " ".join([word.value for word in line.words])
                    cleaned_text += line_text + "\n"
        
        extracted_info = extract_data(cleaned_text)

        response = {
            "status": "success",
            "extracted_data": extracted_info,
            "full_text": cleaned_text
        }
        
        print(json.dumps(response, ensure_ascii=False))

    except Exception:
        error_msg = traceback.format_exc()
        print(json.dumps({"status": "error", "message": "Error Python", "traceback": error_msg}, ensure_ascii=False))

if __name__ == "__main__":
    main()