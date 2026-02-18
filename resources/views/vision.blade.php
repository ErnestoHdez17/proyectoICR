<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ICR - Visión Artificial</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        /* Estilos personalizados mínimos */
        body { background-color: #f8f9fa; }
        .preview-height { height: 600px; background-color: #e9ecef; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .json-container { scrollbar-width: thin; }
        /* Ajuste para el JSON estilo consola */
        pre.console { background-color: #212529; color: #198754; padding: 1rem; border-radius: 0.5rem; max-height: 250px; overflow-y: auto; font-size: 0.75rem; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top mb-4">
        <div class="container-fluid px-4 d-flex justify-content-center">
            <a class="navbar-brand fw-bold text-dark" href="#">
                <i class="fa-solid fa-eye text-primary me-2"></i>ICR DEMO
                <span class="badge bg-primary-subtle text-primary rounded-pill ms-2" style="font-size: 0.7em;">v0.2</span>
            </a>
        </div>
    </nav>

    <div class="container-fluid px-4 pb-5">
        <div class="row g-4">
            
            <div class="col-lg-6">
                <div class="card shadow border-0 mb-3 overflow-hidden">
                    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                            <h6 class="m-0 fw-bold text-primary"><i class="fa-solid fa-upload"></i> Carga de documento</h6>
                    </div>
                    <div class="card-body p-3">
                        <form id="panelDocumento">
                            @csrf
                            
                            <div id="seccionCarga" class="mb-3">
                                <div class="position-relative">
                                    <input class="form-control position-absolute top-0 start-0 opacity-0 h-100 w-100" style="cursor: pointer; z-index: 10;" type="file" name="file" id="inputCargarArchivo" accept=".pdf,.jpg,.jpeg,.png">
                                    
                                    <div id="seleccionArchivo" class="border-2 border-dashed border-primary border-opacity-25 rounded-3 p-4 text-center bg-light bg-opacity-50 transition-all hover-shadow">
                                        <i class="fa-solid fa-cloud-arrow-up fs-3 text-primary mb-2"></i>
                                        <div class="fw-bold text-dark small">Clic o arrastra archivo aquí</div>
                                        <small class="text-muted" style="font-size: 0.7em;">PDF (Max 20MB)</small>
                                    </div>
                                </div>
                            </div>

                            <div id="archivoActivo" class="mb-3 d-none">
                                <div class="p-3 bg-primary bg-opacity-10 border border-primary border-opacity-25 rounded-3 d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center overflow-hidden">
                                        <div class="bg-white p-2 rounded text-primary me-3 shadow-sm">
                                            <i class="fa-regular fa-file-lines fa-lg"></i>
                                        </div>
                                        <div class="text-truncate">
                                            <div class="fw-bold text-primary small text-truncate" id="archivoActivoNombre" style="max-width: 200px;">Archivo.pdf</div>
                                            <small class="text-muted" style="font-size: 0.7em;">Listo para procesar</small>
                                        </div>
                                    </div>
                                    <button type="button" id="btnElimnarArchivo" class="btn btn-outline-danger btn-sm border-0" title="Eliminar archivo">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white text-muted border-end-0"><i class="fa-regular fa-file-pdf"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" name="pages" id="paginas" placeholder="Páginas (Ej: 1, 3-4)">
                                <button type="submit" id="btnProcesar" class="btn btn-primary fw-bold px-4" disabled>
                                    <span id="btnTexto">Procesar</span>
                                    <span id="btnCargarndo" class="spinner-border spinner-border-sm ms-2 d-none" role="status"></span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card shadow-sm border-0">
                    <div class="card-body p-0">
                        <div class="preview-height rounded" id="contenerdorPDF">
                            <div id="vistaPDF" class="text-center text-muted">
                                <i class="fa-regular fa-file-pdf fa-4x mb-3 opacity-50"></i>
                                <p class="fw-bold mb-0">Visualización de Documento</p>
                                <small>Carga un archivo para verlo aquí</small>
                            </div>
                            <div id="contenedorVistaPDF" class="w-100 h-100 d-none bg-dark"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 d-flex flex-column">
                
                <div id="panelResultados" class="h-100 d-flex flex-column gap-3">
                    
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center">
    
                            <!-- Izquierda -->
                            <div class="flex-fill">
                                <h6 class="m-0 fw-bold text-primary">
                                    <i class="fa-solid fa-clipboard-check me-2"></i>Información Extraída
                                </h6>
                            </div>

                            <!-- Centro -->
                            <div class="flex-fill text-center">
                                <span id="cronometroEjecuccion" class="badge bg-light border me-2 d-none" style="color:#6f42c1">
                                    <i class="fa-solid fa-stopwatch me-1"></i>
                                    <span id="tiempo">0.00</span>s
                                </span>
                            </div>

                            <!-- Derecha -->
                            <div class="flex-fill text-end">
                                <span id="badgeEstatus" class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                    Pendiente
                                </span>
                            </div>

                        </div>

                        <div class="card-body p-4">
                            
                            <h6 class="text-uppercase fw-bold small border-bottom pb-2 mb-3 " style="color:#6f42c1">Datos del Alumno</h6>
                            <div class="row g-3 mb-4">
                                <div class="col-md-4">
                                    <div class="bg-light p-2 rounded border border-primary">
                                        <label class="d-block small text-primary fw-semibold">Nombre(s)</label>
                                        <strong class="text-dark field-value" id="r_nombre">---</strong>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="bg-light p-2 rounded border border-primary">
                                        <label class="d-block small text-primary fw-semibold">Primer Apellido</label>
                                        <strong class="text-dark field-value" id="r_paterno">---</strong>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="bg-light p-2 rounded border border-primary">
                                        <label class="d-block small text-primary fw-semibold">Segundo Apellido</label>
                                        <strong class="text-dark field-value" id="r_materno">---</strong>
                                    </div>
                                </div>
                            </div>

                            <h6 class="text-uppercase fw-bold small border-bottom pb-2 mb-3 mt-4" style="color:#6f42c1">Datos Escolares</h6>
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="bg-light p-2 rounded border border-primary">
                                        <label class="small text-primary fw-semibold">Institución</label>
                                        <div class="fs-6 fw-bold text-dark field-value" id="r_institucion">---</div>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <div class="bg-light p-2 rounded border border-primary">
                                        <label class="small text-primary fw-semibold">CCT</label>
                                        <div class="fs-6 fw-bold text-dark field-value" id="r_cct">---</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="bg-light p-2 rounded border border-primary">
                                        <label class="small text-primary fw-semibold">Fecha Emisión</label>
                                        <div class="fs-6 fw-bold text-dark field-value" id="r_fecha">---</div>
                                    </div>
                                </div>
                            </div>

                            <h6 class="text-uppercase fw-bold small border-bottom pb-2 mb-3 mt-4" style="color:#6f42c1">Validación Digital</h6>
                            
                            <div id="ContenedorQR" class="d-flex align-items-center p-3 rounded-3 border border-primary border-opacity-10 bg-primary bg-opacity-10">
                                <div id="iconoQR" class="flex-shrink-0 bg-white p-2 rounded shadow-sm text-primary">
                                    <i class="fa-solid fa-qrcode fa-2x"></i>
                                </div>
                                <div class="flex-grow-1 ms-3 overflow-hidden">
                                    <small id="tituloQR" class="text-uppercase text-primary fw-bold d-block" style="font-size: 0.7rem; letter-spacing: 1px;">Enlace Verificado</small>
                                    <div id="r_qr" class="text-truncate fw-medium text-dark field-value">
                                        ---
                                    </div>
                                </div>
                                <div id="estatusQR" class="ms-2 text-secondary opacity-50">
                                    <i class="fa-solid fa-circle-question fa-lg"></i>
                                </div>
                            </div>

                        </div>
                    </div>

                    <div class="card shadow-sm border-0 bg-dark text-white">
                        <div class="card-header bg-secondary bg-opacity-25 border-secondary border-opacity-25 py-2 d-flex justify-content-between align-items-center">
                            <small class="font-monospace text-info"><i class="fa-solid fa-code me-2"></i>Vista JSON</small>
                            <small class="text-muted" style="font-size: 0.7em;">Debug View</small>
                        </div>
                        <div class="card-body p-0">
                            <pre id="jsonCrudo" class="console mb-0 border-0 rounded-0 bg-transparent text-success">Esperando datos...</pre>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
    <script>
        // ELEMENTOS UI
        const inputCargarArchivo = document.getElementById('inputCargarArchivo');
        const seccionCarga = document.getElementById('seccionCarga');
        const archivoActivo = document.getElementById('archivoActivo');
        const archivoActivoNombre = document.getElementById('archivoActivoNombre');
        const btnElimnarArchivo = document.getElementById('btnElimnarArchivo');
        const btnProcesar = document.getElementById('btnProcesar');
        
        const contenedorVistaPDF = document.getElementById('contenedorVistaPDF');
        const vistaPDF = document.getElementById('vistaPDF');
        
        // 1. AL SELECCIONAR ARCHIVO
        inputCargarArchivo.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;

            // A) Cambio de UI: Ocultar carga, mostrar ficha
            seccionCarga.classList.add('d-none');
            archivoActivo.classList.remove('d-none');
            archivoActivoNombre.textContent = file.name;
            btnProcesar.disabled = false; // Habilitar botón procesar

            // B) Mostrar Preview
            contenedorVistaPDF.innerHTML = '';
            vistaPDF.classList.add('d-none');
            contenedorVistaPDF.classList.remove('d-none');

            const fileURL = URL.createObjectURL(file);
            if (file.type === 'application/pdf') {
                const embed = document.createElement('embed');
                embed.src = fileURL;
                embed.type = 'application/pdf';
                embed.className = 'w-100 h-100';
                contenedorVistaPDF.appendChild(embed);
            } else if (file.type.startsWith('image/')) {
                const img = document.createElement('img');
                img.src = fileURL;
                img.className = 'img-fluid w-100 h-100 object-fit-contain'; 
                contenedorVistaPDF.appendChild(img);
            }
        });

        // 2. AL ELIMINAR ARCHIVO (RESET TOTAL)
        btnElimnarArchivo.addEventListener('click', function() {
            // A) Limpiar Input
            inputCargarArchivo.value = ''; 

            // B) Restaurar UI de Carga
            archivoActivo.classList.add('d-none');
            seccionCarga.classList.remove('d-none');
            btnProcesar.disabled = true; // Deshabilitar botón procesar

            // C) Limpiar Preview
            contenedorVistaPDF.innerHTML = '';
            contenedorVistaPDF.classList.add('d-none');
            vistaPDF.classList.remove('d-none');

            // D) Resetear Campos de Resultados (A estado neutro)
            resetResults();
        });

        function resetResults() {
            // Textos a guiones
            document.querySelectorAll('.field-value').forEach(el => el.textContent = '---');
            const campos = ['r_nombre', 'r_paterno', 'r_materno', 'r_institucion', 'r_cct', 'r_fecha'];
            
            campos.forEach(id => {
                const elemento = document.getElementById(id);
                if (elemento && elemento.parentElement) {
                    // Quitamos los colores de alerta
                    elemento.parentElement.classList.remove('border-danger', 'border-warning', 'border-success');
                    // Aseguramos que vuelva a ser azul (primary)
                    elemento.parentElement.classList.add('border-primary');
                }
            });

            // Badges y Status
            const badgeEstatus = document.getElementById('badgeEstatus');
            if(badgeEstatus) {
                badgeEstatus.className = "badge bg-secondary-subtle text-secondary border border-secondary-subtle";
                badgeEstatus.textContent = 'Pendiente';
            }
            
            document.getElementById('cronometroEjecuccion').classList.add('d-none');
            document.getElementById('jsonCrudo').textContent = 'Esperando datos...';

            // Reset QR
            const qrEl = document.getElementById('r_qr');
            const qrIcon = document.getElementById('estatusQR');
            if(qrEl) qrEl.textContent = '---';
            if(qrIcon) qrIcon.innerHTML = '<i class="fa-solid fa-circle-question fa-lg"></i>';

            // Reset Container QR
            const ContenedorQR = document.getElementById('ContenedorQR');
            if(ContenedorQR) {
                ContenedorQR.classList.remove('border-danger', 'bg-danger');
                ContenedorQR.classList.add('border-primary', 'bg-primary'); // Vuelve a azul por defecto
            }
            // Resetear Icono y Título a Azul (Estado original)
            const iconoQR = document.getElementById('iconoQR');
            const tituloQR = document.getElementById('tituloQR');

            if(iconoQR) {
                iconoQR.classList.remove('text-danger');
                iconoQR.classList.add('text-primary');
            }
            if(tituloQR) {
                tituloQR.textContent = "Enlace Verificado";
                tituloQR.classList.remove('text-danger');
                tituloQR.classList.add('text-primary');
            }
        }

        //Funcion semaforo
        function setFieldState(elementId, value, origin = null) {
            const el = document.getElementById(elementId);
            if (!el) return;

            const parent = el.parentElement; // El recuadro gris

            // 1. Limpieza de colores previos (quitamos todo para empezar limpio)
            parent.classList.remove('border-primary', 'border-danger', 'border-warning', 'border-success');

            // 2. Lógica del Semáforo
            if (!value || value === '---' || value.trim() === '' || value === 'No detectado') {
                // ROJO: No hay dato
                parent.classList.add('border-danger');
            } 
            else if (elementId === 'r_institucion' && origin === 'OCR') {
                // NARANJA: Es la institución, pero NO viene de la BD (confianza media)
                parent.classList.add('border-warning');
            } 
            else {
                // AZUL: Todo correcto (o encontrado en BD)
                parent.classList.add('border-success');
            }
        }

        // --- 2. LÓGICA DE ENVÍO ---
        document.getElementById('panelDocumento').addEventListener('submit', async function(e) {
            e.preventDefault();

            // Validar archivo
            if (!inputCargarArchivo.files.length) {
                Swal.fire('Atención', 'Selecciona un archivo primero.', 'warning');
                return;
            }

            // --- UI: ESTADO 'CARGANDO' ---
            const btn = document.getElementById('btnProcesar');
            const btnCargarndo = document.getElementById('btnCargarndo');
            const badgeEstatus = document.getElementById('badgeEstatus');
            
            // Botón
            btn.disabled = true;
            btnCargarndo.classList.remove('d-none');
            
            // Campos Visuales (Feedback de "Trabajando")
            // Seleccionamos todos los elementos donde van los datos y ponemos "Analizando..."
            document.querySelectorAll('.field-value').forEach(el => {
                el.textContent = "..."; 
                el.classList.add('opacity-50'); // Efecto visual
            });
            document.getElementById('r_qr').textContent = "Escaneando código...";
            
            // Badge Estado
            badgeEstatus.className = "badge bg-warning-subtle text-warning border border-warning-subtle";
            badgeEstatus.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Procesando';

            // Ocultar tiempo anterior
            document.getElementById('cronometroEjecuccion').classList.add('d-none');

            // --- PROCESO ---
            const formData = new FormData(this);
            const startTime = performance.now(); // Inicio Cronómetro

            try {
                const response = await fetch('{{ route("vision.process") }}', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();
                
                // Fin Cronómetro
                const endTime = performance.now();
                const duration = ((endTime - startTime) / 1000).toFixed(2);

                if (result.success) {
                    const data = result.data;

                    // 1. Restaurar Opacidad
                    document.querySelectorAll('.field-value').forEach(el => el.classList.remove('opacity-50'));

                    // 2. Llenar Datos y Aplicar Semáforos
                    // Nombre
                    document.getElementById('r_nombre').textContent = data.alumno_nombre || 'No detectado';
                    setFieldState('r_nombre', data.alumno_nombre);

                    // Paterno
                    document.getElementById('r_paterno').textContent = data.alumno_paterno || 'No detectado';
                    setFieldState('r_paterno', data.alumno_paterno);

                    // Materno
                    document.getElementById('r_materno').textContent = data.alumno_materno || 'No detectado';
                    setFieldState('r_materno', data.alumno_materno);

                    // CCT
                    document.getElementById('r_cct').textContent = data.cct || 'No detectado';
                    setFieldState('r_cct', data.cct);

                    // Fecha
                    document.getElementById('r_fecha').textContent = data.fecha_emision || 'No detectado';
                    setFieldState('r_fecha', data.fecha_emision);

                    // Institución
                    const instName = data.institucion || 'No detectado';
                    document.getElementById('r_institucion').textContent = instName;
                    setFieldState('r_institucion', instName, data.institucion_origen);

                    // 3. QR
                    const qrEl = document.getElementById('r_qr');
                    const qrIcon = document.getElementById('estatusQR');
                    const ContenedorQR = document.getElementById('ContenedorQR');
                    
                    ContenedorQR.classList.remove('border-primary', 'bg-primary', 'border-danger', 'bg-danger');

                    const iconoQR = document.getElementById('iconoQR');
                    const tituloQR = document.getElementById('tituloQR');

                    if (data.qr && data.qr !== '...') {
                        // --- CASO ÉXITO (AZUL) ---
                        
                        // 1. Contenido
                        qrEl.innerHTML = `<a href="${data.qr}" target="_blank" class="text-primary fw-bold text-decoration-underline">${data.qr}</a>`;
                        qrIcon.innerHTML = '<i class="fa-solid fa-circle-check fa-lg text-success"></i>';
                        tituloQR.textContent = "Enlace Verificado";

                        // 2. Colores del Contenedor (Fondo y Borde)
                        ContenedorQR.classList.remove('border-danger', 'bg-danger');
                        ContenedorQR.classList.add('border-primary', 'bg-primary');

                        // 3. Colores de los Hijos (Icono y Título)
                        // Quitamos rojo, aseguramos azul
                        iconoQR.classList.remove('text-danger');
                        iconoQR.classList.add('text-primary');
                        
                        tituloQR.classList.remove('text-danger');
                        tituloQR.classList.add('text-primary');

                    } else {
                        // --- CASO FALLO (ROJO) ---

                        // 1. Contenido
                        qrEl.textContent = "No detectado / Ilegible";
                        qrIcon.innerHTML = '<i class="fa-solid fa-circle-xmark fa-lg text-danger"></i>';
                        tituloQR.textContent = "Sin Validación"; // Cambiamos el texto para que tenga sentido

                        // 2. Colores del Contenedor
                        ContenedorQR.classList.remove('border-primary', 'bg-primary');
                        ContenedorQR.classList.add('border-danger', 'bg-danger');

                        // 3. Colores de los Hijos
                        // Quitamos azul, aseguramos rojo
                        iconoQR.classList.remove('text-primary');
                        iconoQR.classList.add('text-danger');

                        tituloQR.classList.remove('text-primary');
                        tituloQR.classList.add('text-danger');
                    }

                    // 4. Actualizar Estado Global
                    badgeEstatus.className = "badge bg-success-subtle text-success border border-success-subtle";
                    badgeEstatus.innerHTML = 'Éxito';

                    // 5. Mostrar Tiempo
                    document.getElementById('tiempo').textContent = duration;
                    document.getElementById('cronometroEjecuccion').classList.remove('d-none');

                    // 6. JSON
                    document.getElementById('jsonCrudo').textContent = JSON.stringify(data, null, 2);

                } else {
                    throw new Error(result.message || 'Error en respuesta');
                }

            } catch (error) {
                console.error(error);
                Swal.fire('Error', 'No se pudo procesar el documento.', 'error');
                
                // Restaurar estado visual
                badgeEstatus.className = "badge bg-danger-subtle text-danger border border-danger-subtle";
                badgeEstatus.innerHTML = 'Error';
                document.querySelectorAll('.field-value').forEach(el => {
                    el.textContent = "Error"; 
                    el.classList.remove('opacity-50');
                });
            } finally {
                btn.disabled = false;
                btnCargarndo.classList.add('d-none');
            }
        });
    </script>
</body>
</html>