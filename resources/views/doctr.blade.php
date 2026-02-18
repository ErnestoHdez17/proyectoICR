<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demo ICR - Laravel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    
    <style>
        body {
            background-color: #0d1117;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .upload-area {
            border: 2px dashed #495057;
            border-radius: 10px;
            padding: 3rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background-color: #161b22;
        }
        .upload-area:hover {
            border-color: #0d6efd;
            background-color: #1c2128;
        }
        .upload-icon {
            font-size: 3rem;
            color: #6c757d;
            margin-bottom: 1rem;
        }
        .card-custom {
            background-color: #161b22;
            border: 1px solid #30363d;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }
        .result-box {
            background-color: #0d1117; 
            border: 1px solid #30363d;
            color: #e6edf3;            
            min-height: 300px;         
            max-height: 500px;         
            overflow-y: auto;          
            white-space: pre-wrap;    
            font-size: 0.9rem;
        }
        .tab-content {
            height: 100%;
        }
        .tab-pane {
            height: 100%;
        }
        .hover-danger:hover {
            color: #dc3545 !important;
            transform: scale(1.1);
            transition: all 0.2s;
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg border-bottom border-secondary bg-body-tertiary">
        <div class="container justify-content-center">
            <a class="navbar-brand fw-bold" href="#">
                <i class="bi bi-cpu-fill text-primary me-2"></i>
                Laravel ICR <span class="badge bg-primary ms-2">Demo</span>
            </a>
        </div>
    </nav>

    <div class="container mt-5 flex-grow-1">
        <!-- AQUÍ EMPIEZA LA FILA PRINCIPAL -->
        <div class="row g-4 justify-content-center">
            
            <!-- COLUMNA 1: CARGA DE IMAGEN -->
            <div class="col-md-6">
                <div class="card card-custom rounded-4 h-100">
                    <div class="card-body p-4 d-flex flex-column">
                        <h4 class="card-title text-center mb-4 fw-light">Documento Fuente</h4>
                        
                        <form id="ocrForm" class="flex-grow-1 d-flex flex-column">
                
                            <div class="mb-3">
                                
                                <div id="fileInfo" class="alert alert-dark d-none justify-content-between align-items-center border-secondary py-2 mb-2" role="alert">
                                    
                                    <div class="d-flex align-items-center text-truncate pe-2">
                                        <i class="bi bi-file-pdf-fill text-danger me-2"></i>
                                        <div class="text-truncate font-monospace small" id="fileName">...</div>
                                    </div>

                                    <button type="button" class="btn btn-sm btn-link text-secondary p-0 border-0" id="btnEliminar" title="Quitar archivo">
                                        <i class="bi bi-trash3-fill fs-6 hover-danger"></i>
                                    </button>
                                </div>

                                <div class="row g-2">
                                    <div class="col-4">
                                        <div class="input-group">
                                            <span class="input-group-text bg-dark border-secondary text-secondary small">Pág.</span>
                                            <input type="number" class="form-control bg-dark text-light border-secondary text-center fw-bold" id="pageInput" value="1" min="1">
                                        </div>
                                    </div>
                                    
                                    <div class="col-8">
                                        <button type="button" class="btn btn-danger w-100 h-100 disabled" id="btnProcesar">
                                            <i class="bi bi-cpu me-2"></i>
                                            Procesar
                                        </button>
                                    </div>
                                </div>

                            </div>

                            <div id="uploadSection" class="upload-area flex-grow-1 d-flex flex-column justify-content-center" onclick="document.getElementById('fileInput').click()">
                                <i class="bi bi-file-earmark-pdf upload-icon text-danger"></i>
                                <h5 class="mb-2">Carga tu PDF</h5>
                                <p class="text-secondary small mb-0">Haz clic para buscar el archivo</p>
                                <input type="file" id="fileInput" class="d-none" accept="application/pdf">
                            </div>

                            <div id="previewSection" class="d-none flex-grow-1 border border-secondary rounded overflow-hidden" style="min-height: 400px;">
                                <embed id="pdfViewer" src="" type="application/pdf" width="100%" height="100%">
                            </div>

                        </form>
                    </div>
                </div>
            </div>

            <!-- COLUMNA 2: RESULTADOS -->
            <div class="col-md-6">
                <div class="card card-custom rounded-4 h-100">
                    <div class="card-header bg-transparent border-bottom border-secondary">
                        <ul class="nav nav-tabs card-header-tabs" id="resultTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active text-light" id="data-tab" data-bs-toggle="tab" data-bs-target="#datos" type="button" role="tab">
                                    <i class="bi bi-table me-2"></i>Datos Estructurados
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link text-secondary" id="raw-tab" data-bs-toggle="tab" data-bs-target="#raw" type="button" role="tab">
                                    <i class="bi bi-file-text me-2"></i>Texto Completo
                                </button>
                            </li>
                        </ul>
                    </div>

                    <div class="card-body p-4 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4 class="card-title fw-light m-0">Resultado</h4>
                            <span id="timerLabel" class="text-secondary font-monospace small me-2 d-none">
                                <i class="bi bi-stopwatch"></i> 
                                <span id="timeValue">0.00</span>
                                s</span>
                            <span class="badge bg-secondary" id="statusBadge">Esperando...</span>
                        </div>

                        <div class="tab-content flex-grow-1" id="resultTabsContent">
                            
                            <div class="tab-pane fade show active" id="datos" role="tabpanel">
                                <form class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label text-primary small">Nombre Completo</label>
                                        <input type="text" class="form-control bg-dark text-light border-secondary fw-bold" id="inputNombre" readonly placeholder="...">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label text-primary small">Institución</label>
                                        <input type="text" class="form-control bg-dark text-light border-secondary fw-bold" id="inputInstitucion" readonly placeholder="...">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label text-primary small">CCT</label>
                                        <input type="text" class="form-control bg-dark text-light border-secondary fw-bold" id="inputCct" readonly placeholder="...">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label text-warning small"><i class="bi bi-qr-code"></i> Datos QR</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control bg-dark text-warning border-secondary font-monospace" id="inputQr" readonly placeholder="...">
                                            <a href="#" target="_blank" id="btnIrQr" class="btn btn-outline-secondary disabled">
                                                <i class="bi bi-box-arrow-up-right"></i>
                                            </a>
                                        </div>
                                    </div>
                                    
                                </form>
                                
                                <div class="mt-4 text-center opacity-50">
                                    <i class="bi bi-arrow-left-circle"></i>
                                    <small>Procesa una imagen para llenar estos datos</small>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="raw" role="tabpanel" style="height: 100%;">
                                <div class="result-box p-3 rounded font-monospace h-100" id="resultText">
                                    <span class="opacity-50">
                                        Aquí aparecerá todo el texto extraido por OCR
                                    </span>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>

        </div> <!-- FIN DEL ROW -->
        
        <!-- Pie de página -->
        <div class="text-center mt-4 text-secondary small">
            <p>Motorizado por <span class="text-light">Doctr</span> & <span class="text-light">Pyzbar</span></p>
        </div>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Elementos del DOM
        const fileInput = document.getElementById('fileInput');
        const uploadSection = document.getElementById('uploadSection');
        const previewSection = document.getElementById('previewSection');
        const pdfViewer = document.getElementById('pdfViewer');
        const fileInfo = document.getElementById('fileInfo');
        const fileName = document.getElementById('fileName');
        const btnProcesar = document.getElementById('btnProcesar');
        const btnEliminar = document.getElementById('btnEliminar');

        // Cuando el usuario selecciona un archivo
        fileInput.addEventListener('change', function(e) {
            if (this.files && this.files[0]) {
                const file = this.files[0];
                
                // Validar que sea PDF
                if(file.type !== 'application/pdf'){
                    alert('Por favor selecciona un archivo PDF válido.');
                    return;
                }

                // Mostrar nombre
                fileName.textContent = file.name;
                fileInfo.classList.remove('d-none');
                fileInfo.classList.add('d-flex');
                
                // Creamos una URL temporal para el archivo seleccionado
                const fileUrl = URL.createObjectURL(file);
                pdfViewer.src = fileUrl;

                // Intercambiamos las vistas
                uploadSection.classList.add('d-none');     // Ocultar carga
                previewSection.classList.remove('d-none'); // Mostrar PDF
                
                // Habilitar botón de proceso
                btnProcesar.classList.remove('disabled');
            }
        });

        // Funcionalidad del nuevo de basura
        btnEliminar.addEventListener('click', function() {
            // LIMPIEZA COLUMNA DOCUMENTO
            fileInput.value = '';
            pdfViewer.src = '';
            
            // Restaurar Vistas
            previewSection.classList.add('d-none');
            uploadSection.classList.remove('d-none');
            
            // Ocultar barra info
            fileInfo.classList.add('d-none');
            fileInfo.classList.remove('d-flex');
            
            // Deshabilitar botón procesar
            btnProcesar.classList.add('disabled');


            // LIMPIEZA COLUMNA RESULTADOS
            
            // Resetear el Badge de estado
            const badge = document.getElementById('statusBadge');
            badge.textContent = "Esperando...";
            badge.className = "badge bg-secondary";

            // Ocultar el Cronómetro
            document.getElementById('timerLabel').classList.add('d-none');
            document.getElementById('timeValue').textContent = "0.00";

            // Limpiar Inputs de Datos Estructurados
            document.getElementById('inputNombre').value = '';
            document.getElementById('inputInstitucion').value = '';
            document.getElementById('inputCct').value = '';
            document.getElementById('inputQr').value = '';
            
            // Desactivar el botón QR
            const btnQr = document.getElementById('btnIrQr');
            btnQr.classList.add('disabled');
            btnQr.classList.remove('btn-warning');
            btnQr.classList.add('btn-outline-secondary');

            // Limpiar Caja de Texto Crudo (Restaurar mensaje original)
            document.getElementById('resultText').innerHTML = `
                <span class="text-secondary opacity-50">
                    // El resultado aparecerá aquí...
                </span>
            `;

            // Regresar a la primera pestaña Datos Estructurados
            const dataTabElement = document.getElementById('data-tab');
            const dataTab = new bootstrap.Tab(dataTabElement);
            dataTab.show();
        });

        // LÓGICA DE PROCESAMIENTO (AJAX)
        btnProcesar.addEventListener('click', async function() {
            const file = fileInput.files[0];
            if (!file) return;

            // NICIO DEL CRONÓMETRO
            const startTime = performance.now();

            // Preparar Interfaz
            const originalText = this.innerHTML;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Procesando...';
            this.classList.add('disabled');
            
            // Resetear estados
            document.getElementById('statusBadge').textContent = "Analizando...";
            document.getElementById('statusBadge').className = "badge bg-warning text-dark animate-pulse";
            document.getElementById('timerLabel').classList.add('d-none'); // Ocultar tiempo anterior

            const formData = new FormData();
            formData.append('image', file);

            // Agregamos la página
            const pageNum = document.getElementById('pageInput').value || 1;
            formData.append('pagina', pageNum);

            try {
                const response = await fetch('/api/ocr-doctr', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData,
                });

                const result = await response.json();

                if (!response.ok) throw new Error(result.message || "Error en el servidor");

                // FIN DEL CRONÓMETRO
                const endTime = performance.now();
                const duration = ((endTime - startTime) / 1000).toFixed(2); // Segundos con 2 decimales

                // Caso de exito 
                document.getElementById('statusBadge').textContent = "Completado";
                document.getElementById('statusBadge').className = "badge bg-success";

                // MOSTRAR TIEMPO
                document.getElementById('timeValue').textContent = duration;
                document.getElementById('timerLabel').classList.remove('d-none');

                // Llenar la caja de texto completo
               const resultBox = document.getElementById('resultText');
                resultBox.textContent = result.data.full_text || "No se extrajo texto";

                const datos = result.data.extracted_data || {};

                // Mapeo directo JSON Python -> ID HTML
                document.getElementById('inputNombre').value      = datos.nombre || "No detectado";
                document.getElementById('inputInstitucion').value = datos.institucion || "No detectada";
                document.getElementById('inputCct').value         = datos.cct || "No detectado";

                // --- INTEGRACIÓN QR ---
                const qrContenido = datos.qr_raw || ""; 

                const inputQr = document.getElementById('inputQr');
                const btnQr = document.getElementById('btnIrQr');

                // A. Llenar el texto visualmente
                inputQr.value = qrContenido ? qrContenido : "Sin código QR detectado";

                // B. Lógica del Botón (Validar si es URL)
                if (qrContenido && qrContenido.startsWith('http')) {
                    // Si es un link, activamos el botón y lo ponemos amarillo (warning)
                    btnQr.href = qrContenido;
                    btnQr.classList.remove('disabled');
                    btnQr.classList.remove('btn-outline-secondary');
                    btnQr.classList.add('btn-warning');
                } else {
                    // Si es texto plano o vacío, desactivamos el botón
                    btnQr.href = "#";
                    btnQr.classList.add('disabled');
                    btnQr.classList.add('btn-outline-secondary');
                    btnQr.classList.remove('btn-warning');
                }

                const dataTabElement = document.getElementById('data-tab');
                const dataTab = new bootstrap.Tab(dataTabElement);
                dataTab.show();

            } catch (error) {
                console.error(error);
                document.getElementById('statusBadge').textContent = "Error";
                document.getElementById('statusBadge').className = "badge bg-danger";
                alert('Ocurrió un error: ' + error.message);
            } finally {
                this.innerHTML = originalText;
                if (fileInput.value) this.classList.remove('disabled');
            }
        });
    </script>
</body>
</html>