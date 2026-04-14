<?php
$tolerancia_minutos = 5;
$reporte = [];
$procesado = false;

if (isset($_FILES['archivo_csv']) && $_FILES['archivo_csv']['error'] == 0) {
    $archivo = $_FILES['archivo_csv']['tmp_name'];
    $contenido = file_get_contents($archivo);
    
    $contenido = str_replace(["\r\n", "\r"], "\n", $contenido);
    $filas = explode("\n", $contenido);

    foreach ($filas as $fila) {
        if (trim($fila) == '') continue;

        $separador = "\t"; 
        if (strpos($fila, ";") !== false) $separador = ";";
        elseif (strpos($fila, ",") !== false) $separador = ",";

        $fila = str_replace('"', '', $fila);
        $cols = explode($separador, $fila);

        if (count($cols) < 11 || trim($cols[0]) === 'Emp No.' || trim($cols[0]) === 'ID') {
            continue;
        }

        $nombre = strtoupper(trim($cols[3]));
        $fecha = trim($cols[5]);
        $hora_oficial_in = trim($cols[7]); 
        $hora_oficial_out = trim($cols[8]);
        $hora_in = trim($cols[9]);  
        $hora_out = trim($cols[10]); 

        if (empty($nombre) || empty($fecha)) continue;

        if (!isset($reporte[$nombre])) {
            $reporte[$nombre] = [];
        }

        $reporte[$nombre][] = [
            'fecha' => $fecha,
            'ingreso_oficial' => $hora_oficial_in,
            'salida_oficial' => $hora_oficial_out,
            'ingreso_real' => $hora_in,
            'salida_real' => $hora_out
        ];
    }
    
    $procesado = true;
}

function calcularAtraso($hora_real, $hora_oficial, $tolerancia) {
    if (empty($hora_real) || empty($hora_oficial)) return ['neto' => ''];
    $ts_real = strtotime($hora_real);
    $ts_oficial = strtotime($hora_oficial);

    if ($ts_real > $ts_oficial) {
        $dif_mins = floor(($ts_real - $ts_oficial) / 60);
        $atraso_neto = "";
        if ($dif_mins > $tolerancia) {
            $neto_mins = $dif_mins - $tolerancia;
            $atraso_neto = str_pad(floor($neto_mins / 60), 2, "0", STR_PAD_LEFT) . ":" . str_pad($neto_mins % 60, 2, "0", STR_PAD_LEFT);
        }
        return ['neto' => $atraso_neto];
    }
    return ['neto' => ''];
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Control de Asistencia RRHH</title>
    <style>
        /* --- ESTILOS GLOBALES --- */
        :root {
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --bg-body: #f1f5f9;
            --bg-card: #ffffff;
            --text-main: #1e293b;
            --border-color: #cbd5e1;
        }

        body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; padding: 20px; background-color: var(--bg-body); color: var(--text-main); margin: 0; }
        .contenedor { max-width: 1100px; margin: 0 auto; background: var(--bg-card); padding: 30px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); border-radius: 12px; }
        
        h1, h2, h3 { color: #0f172a; margin-top: 0; }
        .titulo-principal { text-align: center; border-bottom: 2px solid var(--primary); padding-bottom: 10px; margin-bottom: 20px; color: var(--primary); }
        
        /* Formulario Inicial */
        .formulario { margin-bottom: 20px; padding: 20px; background: #e0e7ff; border: 1px dashed #818cf8; border-radius: 8px; text-align: center; }
        .formulario input[type="file"] { margin: 15px 0; padding: 10px; }
        
        /* Botones */
        .btn { padding: 10px 20px; border: none; cursor: pointer; font-size: 13px; font-weight: 600; border-radius: 6px; transition: all 0.2s; display: inline-flex; align-items: center; gap: 5px; text-decoration: none; }
        .btn-primario { background-color: var(--primary); color: white; }
        .btn-primario:hover { background-color: var(--primary-hover); box-shadow: 0 4px 6px rgba(37, 99, 235, 0.2); }
        .btn-secundario { background-color: #e2e8f0; color: #475569; }
        .btn-secundario:hover { background-color: #cbd5e1; }

        /* Cuadrícula de Empleados */
        .header-lista { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .grid-empleados { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 15px; margin-top: 20px; }
        .tarjeta-empleado { 
            background: #fff; border: 1px solid var(--border-color); border-radius: 8px; padding: 15px; 
            font-size: 14px; font-weight: bold; color: var(--text-main); cursor: pointer; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.02); transition: all 0.2s; display: flex; align-items: center; gap: 10px;
        }
        .tarjeta-empleado:hover { border-color: var(--primary); transform: translateY(-3px); box-shadow: 0 6px 12px rgba(37, 99, 235, 0.1); color: var(--primary); }
        
        /* Barra de herramientas */
        .toolbar { display: flex; justify-content: space-between; align-items: center; background: #f8fafc; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid var(--border-color); }
        .acciones-right { display: flex; gap: 10px; align-items: center; }

        /* Tablas */
        table { border-collapse: collapse; width: 100%; margin-bottom: 40px; font-size: 10px; }
        th, td { border: 1px solid #94a3b8; padding: 6px 4px; text-align: center; vertical-align: middle; }
        th { background-color: #f1f5f9; text-transform: uppercase; letter-spacing: 0.5px; }
        tr:hover { background-color: #f8fafc; }
        .nombre-empleado { text-align: left; background-color: #e2e8f0; font-weight: bold; padding: 8px; font-size: 12px; }
        
        /* Controles de Boletas */
        .boleta-container { display: flex; flex-direction: column; gap: 4px; align-items: center; }
        .sel-tipo { width: 100%; font-size: 9px; padding: 3px; border: 1px solid #cbd5e1; border-radius: 3px; }
        .flex-fila { display: flex; gap: 4px; width: 100%; }
        .txt-boleta { 
            flex: 1; min-width: 60px; font-size: 9px; padding: 4px; border: 1px solid #cbd5e1; 
            background-color: #fef9c3; border-radius: 3px; outline: none; text-align: left; word-wrap: break-word; min-height: 12px; line-height: 1.2;
        }
        .txt-boleta:focus { border-color: var(--primary); background-color: #fff; }
        .txt-boleta:empty:before { content: attr(data-placeholder); color: #94a3b8; pointer-events: none; display: block; }
        .num-mins { width: 40px; font-size: 9px; padding: 3px; border: 1px solid #cbd5e1; background-color: #fef9c3; border-radius: 3px; text-align: center; }

        .footer-firma { margin-top: 60px; text-align: center; page-break-inside: avoid; }
        .footer-firma hr { width: 250px; border: 1px solid #000; margin-bottom: 8px; }
        .footer-firma p { margin: 3px 0; font-size: 11px; }

        .creditos { text-align: center; margin-top: 40px; font-size: 11px; color: #94a3b8; font-weight: bold; letter-spacing: 1px; }

        @media print {
            body { background-color: #fff; padding: 0; }
            .contenedor { box-shadow: none; max-width: 100%; padding: 0; border: none; }
            .no-print { display: none !important; }
            .boleta-container { display: block; }
            .txt-boleta { border: none !important; background: transparent !important; padding: 0 !important; font-size: 10px; font-weight: bold; width: 100%; text-align: center; display: block !important; }
            .txt-boleta:empty { display: none !important; }
            @page { margin: 1.5cm; }
        }
    </style>
</head>
<body>

<div class="contenedor">

    <?php if (!$procesado): ?>
    <div class="formulario no-print">
        <h2 class="titulo-principal">Control de Asistencia RRHH</h2>
        <p style="color: #64748b; font-size: 12px; margin-bottom: 20px;">Sube el archivo CSV o TXT para procesar los reportes del mes.</p>
        <form action="" method="post" enctype="multipart/form-data">
            <input type="file" name="archivo_csv" accept=".csv, .txt" required><br>
            <button type="submit" class="btn btn-primario">Procesar Datos</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($procesado && !empty($reporte)): ?>
        
        <div id="pantalla-lista" class="no-print">
            <h2 class="titulo-principal">Control de Asistencia RRHH</h2>
            <div class="header-lista">
                <div>
                    <h3>Personal Procesado (<?php echo count($reporte); ?>)</h3>
                    <p style="color: #64748b; margin-top: -10px;">Selecciona un empleado para revisar sus permisos y generar su PDF.</p>
                </div>
                <a href="?" class="btn btn-secundario">🔄 Cargar Nuevo Archivo</a>
            </div>
            
            <div class="grid-empleados">
                <?php foreach ($reporte as $nombre => $dias): 
                    $id_html = md5($nombre);
                ?>
                    <button class="tarjeta-empleado" onclick="mostrarEmpleado('<?php echo $id_html; ?>')">
                        <span class="icono">👤</span>
                        <?php echo htmlspecialchars($nombre); ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <div id="pantalla-tablas">
            <?php foreach ($reporte as $nombre => $dias): 
                $id_html = md5($nombre);
            ?>
                <div id="emp-<?php echo $id_html; ?>" class="vista-empleado" style="display: none;">
                    
                    <div class="toolbar no-print">
                        <div>
                            <button class="btn btn-secundario" onclick="volverLista()">⬅ Volver a la Lista</button>
                        </div>
                        <div class="acciones-right">
                            <span style="font-size: 11px; color: #64748b;">Aplica Permisos o Vacaciones:</span>
                            <button class="btn btn-primario" onclick="window.print()">🖨️ Imprimir PDF</button>
                        </div>
                    </div>

                    <table class="tabla-empleado" id="tabla-<?php echo $id_html; ?>">
                        <tr>
                            <td colspan="9" class="nombre-empleado">EMPLEADO: <?php echo htmlspecialchars($nombre); ?></td>
                        </tr>
                        <tr>
                            <th>FECHA</th>
                            <th>MODALIDAD</th>
                            <th>INGRESO</th>
                            <th>SALIDA</th>
                            <th>MARC. INGRESO</th>
                            <th>MARC. SALIDA</th>
                            <th style="width: 20%;">BOLETA INGRESO</th>
                            <th style="width: 20%;">BOLETA SALIDA</th>
                            <th>RETRASO</th>
                        </tr>

                        <?php 
                        $total_retraso_mes = 0;
                        foreach ($dias as $dia): 
                            $atraso = calcularAtraso($dia['ingreso_real'], $dia['ingreso_oficial'], $tolerancia_minutos);
                            
                            $neto_mins = 0;
                            if (!empty($atraso['neto'])) {
                                $partes = explode(':', $atraso['neto']);
                                $neto_mins = ($partes[0] * 60) + $partes[1];
                                $total_retraso_mes += $neto_mins;
                            }

                            $fecha_formato = $dia['fecha'];
                            if(strpos($fecha_formato, '/') !== false) {
                                $pf = explode('/', $fecha_formato);
                                if(count($pf) == 3) $fecha_formato = str_pad($pf[0], 2, "0", STR_PAD_LEFT) . '/' . str_pad($pf[1], 2, "0", STR_PAD_LEFT) . '/' . $pf[2];
                            }
                        ?>
                        <tr class="fila-registro" data-retraso-original="<?php echo $neto_mins; ?>" data-retraso-actual="<?php echo $neto_mins; ?>">
                            <td><?php echo htmlspecialchars($fecha_formato); ?></td>
                            <td>Continuo</td>
                            <td><?php echo htmlspecialchars($dia['ingreso_oficial']); ?></td>
                            <td><?php echo htmlspecialchars($dia['salida_oficial']); ?></td>
                            <td><?php echo htmlspecialchars($dia['ingreso_real']); ?></td>
                            <td><?php echo htmlspecialchars($dia['salida_real']); ?></td>
                            
                            <td>
                                <div class="boleta-container">
                                    <select class="sel-tipo no-print">
                                        <option value="">- Normal -</option>
                                        <option value="Permiso">Permiso</option>
                                        <option value="Vacacion">Vacación</option>
                                    </select>
                                    <div class="flex-fila">
                                        <div class="txt-boleta" contenteditable="true" data-placeholder="..." style="display:none;"></div>
                                        <input type="number" class="num-mins no-print" placeholder="Min" min="30" style="display:none;">
                                    </div>
                                </div>
                            </td>
                            
                            <td>
                                <div class="boleta-container">
                                    <select class="sel-tipo no-print">
                                        <option value="">- Normal -</option>
                                        <option value="Permiso">Permiso</option>
                                        <option value="Vacacion">Vacación</option>
                                    </select>
                                    <div class="flex-fila">
                                        <div class="txt-boleta" contenteditable="true" data-placeholder="..." style="display:none;"></div>
                                        <input type="number" class="num-mins no-print" placeholder="Min" min="30" style="display:none;">
                                    </div>
                                </div>
                            </td>
                            
                            <td class="celda-retraso"><?php echo $atraso['neto'] ? $atraso['neto'] . ":00" : ""; ?></td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <tr>
                            <td colspan="8" style="text-align: right; font-weight: bold; padding: 10px; color: #1e293b;">TOTAL MINUTOS RETRASO MES:</td>
                            <td class="total-retraso-mes" style="font-weight: bold; background-color: #fef08a; font-size: 11px;">
                                <?php 
                                    $th = str_pad(floor($total_retraso_mes / 60), 2, "0", STR_PAD_LEFT);
                                    $tm = str_pad($total_retraso_mes % 60, 2, "0", STR_PAD_LEFT);
                                    echo $total_retraso_mes > 0 ? "$th:$tm:00" : "00:00:00";
                                ?>
                            </td>
                        </tr>
                    </table>

                    <div class="footer-firma">
                        <hr>
                        <p><strong>Livia Teran Claro</strong></p>
                        <p>Profesional Administrativo Financiero</p>
                        <p style="color: #64748b;">RECURSOS HUMANOS</p>
                    </div>

                    <div class="creditos no-print">
                        DESARROLLADO POR LOCOSNET-2026
                    </div>

                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>

<script>
function mostrarEmpleado(id) {
    document.getElementById('pantalla-lista').style.display = 'none';
    let vistas = document.querySelectorAll('.vista-empleado');
    vistas.forEach(v => v.style.display = 'none');
    document.getElementById('emp-' + id).style.display = 'block';
}

function volverLista() {
    let vistas = document.querySelectorAll('.vista-empleado');
    vistas.forEach(v => v.style.display = 'none');
    document.getElementById('pantalla-lista').style.display = 'block';
}

// Lógica de cálculo en vivo
document.addEventListener('input', function(e) {
    if (e.target.classList.contains('sel-tipo') || e.target.classList.contains('num-mins')) {
        let container = e.target.closest('.boleta-container');
        let sel = container.querySelector('.sel-tipo');
        let txt = container.querySelector('.txt-boleta');
        let num = container.querySelector('.num-mins');

        if (e.target.classList.contains('sel-tipo')) {
            if (sel.value === 'Vacacion') {
                txt.style.display = 'block';
                txt.textContent = 'VACACIÓN';
                num.style.display = 'none';
                num.value = '';
            } else if (sel.value === 'Permiso') {
                txt.style.display = 'block';
                if(txt.textContent === 'VACACIÓN') txt.textContent = ''; 
                num.style.display = 'block';
            } else {
                txt.style.display = 'none';
                txt.textContent = '';
                num.style.display = 'none';
                num.value = '';
            }
        }

        let row = container.closest('.fila-registro');
        let table = row.closest('.tabla-empleado');
        let originalMins = parseInt(row.getAttribute('data-retraso-original')) || 0;

        let totalDescuentoFila = 0;
        let inputsMins = row.querySelectorAll('.num-mins');
        inputsMins.forEach(inp => {
            let val = parseInt(inp.value);
            if (!isNaN(val) && val > 0) totalDescuentoFila += val;
        });

        let nuevoRetrasoMins = originalMins - totalDescuentoFila;
        let celdaRetraso = row.querySelector('.celda-retraso');

        if (nuevoRetrasoMins <= 0) {
            celdaRetraso.textContent = '';
            row.setAttribute('data-retraso-actual', 0);
        } else {
            let h = String(Math.floor(nuevoRetrasoMins / 60)).padStart(2, '0');
            let m = String(nuevoRetrasoMins % 60).padStart(2, '0');
            celdaRetraso.textContent = h + ':' + m + ':00';
            row.setAttribute('data-retraso-actual', nuevoRetrasoMins);
        }

        let sumaTotalMes = 0;
        let filasTabla = table.querySelectorAll('.fila-registro');
        filasTabla.forEach(tr => {
            sumaTotalMes += parseInt(tr.getAttribute('data-retraso-actual')) || 0;
        });

        let celdaTotal = table.querySelector('.total-retraso-mes');
        if (sumaTotalMes > 0) {
            let th = String(Math.floor(sumaTotalMes / 60)).padStart(2, '0');
            let tm = String(sumaTotalMes % 60).padStart(2, '0');
            celdaTotal.textContent = th + ':' + tm + ':00';
        } else {
            celdaTotal.textContent = '00:00:00';
        }
    }
});
</script>

</body>
</html>