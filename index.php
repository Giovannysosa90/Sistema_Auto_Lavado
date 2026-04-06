<?php
$conexion = new mysqli("localhost", "root", "", "lavado_de_autos", 3307);
if ($conexion->connect_error) die("Error de conexión");

// Función para registrar auditoría
function registrarAuditoria($conexion, $accion) {
    $stmt = $conexion->prepare("INSERT INTO auditoria(fecha, accion) VALUES(NOW(), ?)");
    $stmt->bind_param("s", $accion);
    $stmt->execute();
    $stmt->close();
}

// GUARDAR VEHÍCULO
if(isset($_POST['guardar'])){
    $cliente = trim($_POST['cliente']);
    $modelo = trim($_POST['modelo']);
    $placas = strtoupper(trim($_POST['placas']));
    $tipo = $_POST['tipo_lavado'];

    // VALIDACIÓN DE FORMATO
    if(!preg_match("/^[A-Z]{3}-[0-9]{3}$/",$placas)) { 
        echo "<script>alert('Placas inválidas, formato ABC-123');</script>"; 
        exit; 
    }

    // Verificar si las placas ya existen
$existe = $conexion->query("SELECT modelo FROM vehiculos WHERE placas='$placas'")->fetch_assoc();
if($existe && $existe['modelo'] != $modelo){
    echo "<script>alert('Error: Las placas no coinciden con el modelo previamente registrado');</script>";
    exit;
}

    $precio = ($tipo == "Básico") ? 80 : (($tipo == "Premium") ? 120 : 180);

    $stmt = $conexion->prepare("INSERT INTO vehiculos(cliente, modelo, placas, tipo_lavado, precio, hora_registro) VALUES(?,?,?,?,?,NOW())");
    $stmt->bind_param("ssssi", $cliente, $modelo, $placas, $tipo, $precio);
    if($stmt->execute()) registrarAuditoria($conexion,"Registro de vehículo: Cliente $cliente, Placas $placas,  Modelo $modelo, Tipo $tipo, Precio $precio");
    $stmt->close();
}

// EDITAR VEHÍCULO
if(isset($_POST['editar'])){
    $id = $_POST['id'];
    $cliente = trim($_POST['cliente']);
    $modelo = trim($_POST['modelo']);
    $placas = strtoupper(trim($_POST['placas']));
    $tipo = $_POST['tipo_lavado'];

    // VALIDACIÓN DE FORMATO
    if(!preg_match("/^[A-Z]{3}-[0-9]{3}$/",$placas)) { 
        echo "<script>alert('Placas inválidas, formato ABC-123');</script>"; 
        exit; 
    }

    $estatusActual = $conexion->query("SELECT estatus, cliente, modelo, placas, tipo_lavado FROM vehiculos WHERE id='$id'")->fetch_assoc();
    if($estatusActual['estatus'] == 'Terminado' || $estatusActual['estatus'] == 'Cancelado'){
        echo "<script>alert('No se puede editar un registro terminado o cancelado');</script>";
        exit;
    }

    // Verificar si las placas ya existen
$existe = $conexion->query("SELECT modelo FROM vehiculos WHERE placas='$placas'")->fetch_assoc();
if($existe && $existe['modelo'] != $modelo){
    echo "<script>alert('Error: Las placas no coinciden con el modelo previamente registrado');</script>";
    exit;
}

    $precio = ($tipo == "Básico") ? 80 : (($tipo == "Premium") ? 120 : 180);
    $stmt = $conexion->prepare("UPDATE vehiculos SET cliente=?, modelo=?, placas=?, tipo_lavado=?, precio=? WHERE id=?");
    $stmt->bind_param("ssssii", $cliente, $modelo, $placas, $tipo, $precio, $id);
    if($stmt->execute()) {
        $accion = "Edición vehículo ID $id:";
        if($cliente != $estatusActual['cliente']) $accion .= " Cliente: {$estatusActual['cliente']}→$cliente;";
        if($modelo != $estatusActual['modelo']) $accion .= " Modelo: {$estatusActual['modelo']}→$modelo;";
        if($placas != $estatusActual['placas']) $accion .= " Placas: {$estatusActual['placas']}→$placas;";
        if($tipo != $estatusActual['tipo_lavado']) $accion .= " Tipo lavado: {$estatusActual['tipo_lavado']}→$tipo;";
        registrarAuditoria($conexion, $accion);
    }
    $stmt->close();
}

// PROCESOS
if(isset($_POST['proceso_check'])){
    $id = $_POST['id'];
    $campo = $_POST['campo'];

    $veh = $conexion->query("SELECT estatus, hora_espera, hora_proceso FROM vehiculos WHERE id='$id'")->fetch_assoc();

    if($veh['estatus']=='Cancelado') {
        echo "<script>alert('Registro cancelado. No se puede modificar procesos');</script>";
    } else {
        // Validaciones de secuencia
        if($campo=='hora_proceso' && !$veh['hora_espera']){
            echo "<script>alert('No se puede pasar a Proceso sin estar en Espera');</script>";
        } elseif($campo=='hora_terminado' && (!$veh['hora_espera'] || !$veh['hora_proceso'])){
            echo "<script>alert('No se puede marcar Terminado sin pasar por Espera y Proceso');</script>";
        } else {
            $stmt = $conexion->prepare("UPDATE vehiculos SET $campo=NOW() WHERE id=?");
            $stmt->bind_param("i",$id);
            if($stmt->execute()) {
                if($campo=='hora_espera') $conexion->query("UPDATE vehiculos SET estatus='En espera' WHERE id='$id'");
                if($campo=='hora_proceso') $conexion->query("UPDATE vehiculos SET estatus='En proceso' WHERE id='$id'");
                if($campo=='hora_terminado') $conexion->query("UPDATE vehiculos SET estatus='Terminado' WHERE id='$id'");
                if($campo=='cancelado') $conexion->query("UPDATE vehiculos SET estatus='Cancelado' WHERE id='$id'");
                registrarAuditoria($conexion,"Proceso $campo en vehículo ID: $id");
            }
            $stmt->close();
        }
    }
}

// TRAE LOS VEHÍCULOS ORDENADOS POR MÁS RECIENTE
$vehiculos = $conexion->query("SELECT * FROM vehiculos ORDER BY id DESC");

// TRAE AUDITORÍA ORDENADA POR FECHA DESC
$auditoria = $conexion->query("SELECT * FROM auditoria ORDER BY fecha DESC");

// DESCARGAR PDF
if(isset($_GET['descargar_pdf'])){
    $auditoriaPdf = $conexion->query("SELECT * FROM auditoria ORDER BY fecha DESC");

    header("Content-Type: application/pdf");
    header("Content-Disposition: attachment; filename=auditoria.pdf");

    $lineas = [];
    $lineas[] = "BT";

    // TÍTULO DEL PDF JEJEJE
    $lineas[] = "/F1 16 Tf";
    $lineas[] = "220 770 Td";
    $lineas[] = "(Auditoria de acciones) Tj";

    // REGISTROS POOSICION
    $lineas[] = "-170 -40 Td";
    $lineas[] = "/F1 9 Tf";
    $lineas[] = "14 TL";

    while($row = $auditoriaPdf->fetch_assoc()){
        $texto = $row['fecha'] . " - " . $row['accion'];

        $texto = str_replace(["\\", "(", ")"], ["\\\\", "\\(", "\\)"], $texto);

        $lineas[] = "($texto) Tj";
        $lineas[] = "T*";
    }

    $lineas[] = "ET";

    $textoPdf = implode("\n", $lineas);
    $len = strlen($textoPdf);

    echo "%PDF-1.4\n";
    echo "1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n";
    echo "2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n";
    echo "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n";
    echo "4 0 obj<</Length $len>>stream\n";
    echo $textoPdf;
    echo "\nendstream\nendobj\n";
    echo "5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\n";
    echo "xref\n0 6\n0000000000 65535 f \n";
    echo "trailer<</Root 1 0 R/Size 6>>\nstartxref\n0\n%%EOF";
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Lavado de Autos</title>
<style>
body{
    font-family:Arial;
    background:#f4f6f8;
    padding:20px;
}


.encabezado{
    display:flex;
    align-items:center;
    margin-bottom:20px;
}

.logo-titulo{
    position:relative;
    font-size:28px;
    font-weight:bold;
    color:#1e2a38;
    letter-spacing:2px;
    text-transform:uppercase;
    border-left:5px solid #9de2f569;
    padding:12px 18px;
    padding-left:14px;
    background:white;
    border-radius:12px;
    box-shadow:0 4px 10px rgba(0,0,0,0.08);
    overflow:hidden;
}

/* BURBUJAS */
.logo-titulo::before,
.logo-titulo::after{
    content:"";
    position:absolute;
    border-radius:50%;
    background:rgba(10, 153, 248, 0.18);
}

.logo-titulo::before{
    width:18px;
    height:18px;
    top:8px;
    right:18px;
}

.logo-titulo::after{
    width:10px;
    height:10px;
    top:24px;
    right:42px;
}

.contenedor{
    background:#fff;
    padding:20px;
    border-radius:12px;
    box-shadow:0 4px 12px rgba(5, 164, 250, 0.08);
    min-width:1200px;
}


.tabs button{
    padding:10px;
    margin-right:10px;
}

.tab{display:none}


.active{display:block}

table{
    width:100%;
    border-collapse:collapse;
    margin-top:20px;
}

th,td{
    border:1px solid #ccc;
    padding:10px;
    text-align:center;
}
</style>
<script>
function mostrarTab(id){
    document.querySelectorAll('.tab').forEach(tab=>tab.style.display='none');
    document.getElementById(id).style.display='block';
}
function buscarPlaca(){
    let filtro=document.getElementById("buscar").value.toLowerCase();
    let filas=document.querySelectorAll("tbody tr");
    filas.forEach(f=>{
        f.style.display=f.children[2].textContent.toLowerCase().includes(filtro) ? "" : "none";
    });
}
</script>
</head>
<body>

<body>

<div class="encabezado">
    <div class="logo-titulo">AUTO LAVADO</div>
</div>

<div class="contenedor">
    
    <div class="tabs">
        <button onclick="mostrarTab('registro')">Registro</button>
        <button onclick="mostrarTab('lista')">Vehículos Registrados</button>
        <button onclick="mostrarTab('bitacora')">Bitacora de Vehículos</button>
        <button onclick="mostrarTab('auditoria')">Auditoría</button>
    </div>

    <div id="registro" class="tab active">
        <h2>Registrar Vehículo</h2>
        <form method="POST">
            <input type="text" name="cliente" placeholder="Cliente" required>
            <input type="text" name="modelo" placeholder="Modelo" required>
            <input type="text" name="placas" placeholder="Placas" required>
            <select name="tipo_lavado" required>
                <option value="Básico">Básico - $80</option>
                <option value="Premium">Premium - $120</option>
                <option value="Encerado">Encerado - $180</option>
            </select>
            <button type="submit" name="guardar">Guardar</button>
        </form>
    </div>

    <div id="lista" class="tab">
        <h2>Vehículos</h2>
        <input type="text" id="buscar" onkeyup="buscarPlaca()" placeholder="Buscar placas">
        <table>
            <thead>
                <tr>
                    <th>Cliente</th>
                    <th>Modelo</th>
                    <th>Placas</th>
                    <th>Precio</th>
                    <th>Tipo Lavado</th>
                    <th>Estatus</th>
                    <th>Procesos</th>
                    <th>Editar</th>
                </tr>
            </thead>
            <tbody>
            <?php while($row = $vehiculos->fetch_assoc()): ?>
                <tr>
                    <td><?= $row['cliente'] ?></td>
                    <td><?= $row['modelo'] ?></td>
                    <td><?= $row['placas'] ?></td>
                    <td>$<?= $row['precio'] ?></td>
                    <td><?= $row['tipo_lavado'] ?></td>
                    <td style="background:
                       <?= $row['estatus']=='' ? 'white' :
                       ($row['estatus']=='En espera' ? 'yellow' :
                       ($row['estatus']=='En proceso' ? 'lightblue' :
                       ($row['estatus']=='Cancelado' ? 'red' : 'lightgreen'))) ?>">
                        <?= $row['estatus'] ?>
                    </td>

                 <td style="min-width:320px;">
        <form method="POST" style="display:grid; grid-template-columns:repeat(2,1fr); gap:8px;">
            <input type="hidden" name="id" value="<?= $row['id'] ?>">
            <input type="hidden" name="campo">
            <?php $cancelado = $row['cancelado'] || $row['estatus']=='Cancelado'; ?>

            <button type="submit" name="proceso_check" value="1" onclick="this.form.campo.value='hora_espera'"
                <?= ($row['hora_espera'] || $cancelado) ? 'disabled style="background:#555;color:white;padding:8px;border:none;border-radius:6px;"' : 'style="padding:8px;border:none;border-radius:6px;"' ?>>
                Espera
            </button>
            <button type="submit" name="proceso_check" value="1" onclick="this.form.campo.value='hora_proceso'"
                <?= ($row['hora_proceso'] || $cancelado) ? 'disabled style="background:#555;color:white;padding:8px;border:none;border-radius:6px;"' : 'style="padding:8px;border:none;border-radius:6px;"' ?>>
                Proceso
            </button>
            <button type="submit" name="proceso_check" value="1" onclick="this.form.campo.value='hora_terminado'"
                <?= ($row['hora_terminado'] || $cancelado) ? 'disabled style="background:#555;color:white;padding:8px;border:none;border-radius:6px;"' : 'style="padding:8px;border:none;border-radius:6px;"' ?>>
                Terminado
            </button>
            <button type="submit" name="proceso_check" value="1" onclick="this.form.campo.value='cancelado'"
                <?= ($row['hora_proceso'] || $row['cancelado']) ? 'disabled style="background:#8b0000;color:white;padding:8px;border:none;border-radius:6px;"' : 'style="background:red;color:white;padding:8px;border:none;border-radius:6px;"' ?>>
                Cancelar
            </button>
        </form>
    </td>

                  <td style="min-width:380px;">
        <form method="POST" style="display:grid; grid-template-columns:1fr 1fr; gap:8px;"
              <?= ($row['estatus']=='Terminado' || $row['estatus']=='Cancelado') ? 'onsubmit="return false;"' : '' ?>>
            <input type="hidden" name="id" value="<?= $row['id'] ?>">
            <div><label>Cliente</label>
                <input type="text" name="cliente" value="<?= $row['cliente'] ?>" <?= ($row['estatus']=='Terminado' || $row['estatus']=='Cancelado') ? 'disabled' : '' ?>>
            </div>
            <div><label>Modelo</label>
                <input type="text" name="modelo" value="<?= $row['modelo'] ?>" <?= ($row['estatus']=='Terminado' || $row['estatus']=='Cancelado') ? 'disabled' : '' ?>>
            </div>
            <div><label>Placas</label>
                <input type="text" name="placas" value="<?= $row['placas'] ?>" <?= ($row['estatus']=='Terminado' || $row['estatus']=='Cancelado') ? 'disabled' : '' ?>>
            </div>
            <div><label>Tipo Lavado</label>
                <select name="tipo_lavado" <?= ($row['estatus']=='Terminado' || $row['estatus']=='Cancelado') ? 'disabled' : '' ?>>
                    <option value="Básico" <?= $row['tipo_lavado']=='Básico' ? 'selected' : '' ?>>Básico - $80</option>
                    <option value="Premium" <?= $row['tipo_lavado']=='Premium' ? 'selected' : '' ?>>Premium - $120</option>
                    <option value="Encerado" <?= $row['tipo_lavado']=='Encerado' ? 'selected' : '' ?>>Encerado - $180</option>
                </select>
            </div>
            <button type="submit" name="editar" style="grid-column:span 2;padding:8px;"
                    <?= ($row['estatus']=='Terminado' || $row['estatus']=='Cancelado') ? 'disabled' : '' ?>>Editar</button>
        </form>
    </td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <div id="bitacora" class="tab">
        <h2>Bitacora de Vehículos</h2>
        <table>
            <thead>
                <tr>
                    <th>Cliente</th>
                    <th>Modelo</th>
                    <th>Placas</th>
                    <th>Tipo Lavado</th>
                    <th>Precio</th>
                    <th>Hora Registro</th>
                    <th>Hora Espera</th>
                    <th>Hora Proceso</th>
                    <th>Hora Terminado</th>
                    <th>Cancelado</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $bitacora = $conexion->query("SELECT * FROM vehiculos ORDER BY id DESC");
            while($row = $bitacora->fetch_assoc()):
            ?>
                <tr>
                    <td><?= $row['cliente'] ?></td>
                    <td><?= $row['modelo'] ?></td>
                    <td><?= $row['placas'] ?></td>
                    <td><?= $row['tipo_lavado'] ?></td>
                    <td>$<?= $row['precio'] ?></td>
                    <td><?= $row['hora_registro'] ?></td>
                    <td><?= $row['hora_espera'] ?></td>
                    <td><?= $row['hora_proceso'] ?></td>
                    <td><?= $row['hora_terminado'] ?></td>
                    <td><?= $row['cancelado'] ?></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>

  
        <div id="auditoria" class="tab">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
        <h2 style="margin:0;">Auditoría de Acciones</h2>

        <a href="?descargar_pdf=1"
           style="padding:10px 18px;
                  background:red;
                  color:white;
                  text-decoration:none;
                  border-radius:8px;
                  font-weight:bold;
                  <?= ($auditoria->num_rows == 0) ? 'pointer-events:none; opacity:0.5;' : '' ?>">
            Descargar PDF
        </a>
    </div>
        <table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
            <?php while($row = $auditoria->fetch_assoc()): ?>
                <tr>
                    <td><?= $row['fecha'] ?></td>
                    <td><?= $row['accion'] ?></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>

</div>

<script>
mostrarTab(localStorage.getItem('tabActiva') || 'registro');
document.querySelectorAll('.tabs button').forEach(btn=>{
    btn.addEventListener('click', function(){
        localStorage.setItem('tabActiva', this.getAttribute('onclick').match(/'(.*?)'/)[1]);
    });
});
</script>
</body>
</html>