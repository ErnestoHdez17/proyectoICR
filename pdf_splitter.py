import sys
import os
from pypdf import PdfReader, PdfWriter

# Configurar salida
sys.stdout.reconfigure(encoding='utf-8')

def parse_pages(page_str, max_pages):
    """ Convierte '1,3-5' en una lista de índices [0, 2, 3, 4] """
    page_indices = set()
    parts = page_str.split(',')
    
    for part in parts:
        part = part.strip()
        if '-' in part:
            start, end = map(int, part.split('-'))
            # Ajustamos a índice 0 y validamos límites
            start = max(1, start)
            end = min(max_pages, end)
            if start <= end:
                for i in range(start, end + 1):
                    page_indices.add(i - 1)
        else:
            if part.isdigit():
                p = int(part)
                if 1 <= p <= max_pages:
                    page_indices.add(p - 1)
    
    return sorted(list(page_indices))

if len(sys.argv) < 4:
    print("ERROR: Faltan argumentos: input_pdf pages output_pdf")
    sys.exit(1)

input_path = sys.argv[1]
pages_arg = sys.argv[2]
output_path = sys.argv[3]

try:
    reader = PdfReader(input_path)
    writer = PdfWriter()
    total_pages = len(reader.pages)
    
    # Obtener qué páginas queremos (Indices base 0)
    indices_a_guardar = parse_pages(pages_arg, total_pages)
    
    if not indices_a_guardar:
        print("ERROR: Ninguna página válida seleccionada.")
        sys.exit(1)

    for idx in indices_a_guardar:
        writer.add_page(reader.pages[idx])

    # Guardar
    with open(output_path, "wb") as f:
        writer.write(f)

    print(f"SUCCESS: {output_path}")

except Exception as e:
    print(f"ERROR: {str(e)}")
    sys.exit(1)