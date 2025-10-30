<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../../index.php");
    exit;
}

require_once "../../config/db.php";

// Vérifier si l'ID du rapport est spécifié
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php");
    exit;
}

$id = trim($_GET["id"]);
$rapport = null;
$citoyens_impliques = [];
$all_citoyens = [];
$error = "";
$success = "";

// Récupérer les informations du rapport
$sql = "SELECT r.*, a.prenom as agent_prenom, a.nom as agent_nom, a.grade as agent_grade 
        FROM rapports r 
        LEFT JOIN agents a ON r.officier_id = a.id 
        WHERE r.id = ?";

if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $rapport = $result->fetch_assoc();
        } else {
            // Rapport non trouvé
            header("location: index.php");
            exit;
        }
    } else {
        echo "Oops! Une erreur est survenue.";
    }
    
    $stmt->close();
}

// Récupérer les citoyens impliqués dans ce rapport
$sql = "SELECT c.id, c.prenom, c.nom 
        FROM citoyens c 
        JOIN rapport_citoyen rc ON c.id = rc.citoyen_id 
        WHERE rc.rapport_id = ?";

if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()){
            $citoyens_impliques[] = $row;
        }
    }
    
    $stmt->close();
}

// Récupérer tous les citoyens pour le formulaire de modification
$sql = "SELECT id, prenom, nom FROM citoyens ORDER BY nom, prenom";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $all_citoyens[] = $row;
    }
    $result->free();
}

// Traitement du formulaire de modification
if($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["action"]) && $_POST["action"] == "update"){
    // Vérifier les droits de l'utilisateur (minimum Deputy 1)
    $grades_autorises = ["Deputy 1", "Deputy 2", "Deputy 3", "Senior Deputy", "Sergent 1", "Sergent 2", "Lieutenant", "Shérif Adjoint", "Shérif"];
    
    if(!in_array($_SESSION["grade"], $grades_autorises)){
        $error = "Vous n'avez pas les droits nécessaires pour modifier un rapport.";
    } else {
        // Validation du titre
        if(empty(trim($_POST["titre"]))){
            $error = "Veuillez entrer un titre pour le rapport.";
        } else {
            $titre = trim($_POST["titre"]);
        }
        
        // Validation du contenu
        if(empty(trim($_POST["contenu"]))){
            $error = "Veuillez entrer le contenu du rapport.";
        } else {
            $contenu = trim($_POST["contenu"]);
        }
        
        // Récupération des citoyens impliqués
        $nouveaux_citoyens = [];
        if(isset($_POST["citoyens"]) && is_array($_POST["citoyens"])){
            $nouveaux_citoyens = array_map('intval', $_POST["citoyens"]);
        }
        
        // Si pas d'erreur, mettre à jour le rapport
        if(empty($error)){
            $sql = "UPDATE rapports SET titre = ?, contenu = ? WHERE id = ?";
            
            if($stmt = $mysqli->prepare($sql)){
                $stmt->bind_param("ssi", $titre, $contenu, $id);
                
                if($stmt->execute()){
                    // Mettre à jour les relations avec les citoyens impliqués
                    // D'abord supprimer toutes les relations existantes
                    $sql_delete = "DELETE FROM rapport_citoyen WHERE rapport_id = ?";
                    if($stmt_delete = $mysqli->prepare($sql_delete)){
                        $stmt_delete->bind_param("i", $id);
                        $stmt_delete->execute();
                        $stmt_delete->close();
                    }
                    
                    // Puis ajouter les nouvelles relations
                    if(!empty($nouveaux_citoyens)){
                        $sql_insert = "INSERT INTO rapport_citoyen (rapport_id, citoyen_id) VALUES (?, ?)";
                        if($stmt_insert = $mysqli->prepare($sql_insert)){
                            foreach($nouveaux_citoyens as $citoyen_id){
                                $stmt_insert->bind_param("ii", $id, $citoyen_id);
                                $stmt_insert->execute();
                            }
                            $stmt_insert->close();
                        }
                    }
                    
                    // Enregistrer l'action dans les logs
                    $log_description = "Modification du rapport #" . $id . ": " . $titre;
                    $sql_log = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, 'Modification de rapport', ?, ?)";
                    
                    if($stmt_log = $mysqli->prepare($sql_log)){
                        $ip_address = $_SERVER['REMOTE_ADDR'];
                        $stmt_log->bind_param("iss", $_SESSION["id"], $log_description, $ip_address);
                        $stmt_log->execute();
                        $stmt_log->close();
                    }
                    
                    // Rafraîchir les données du rapport
                    header("location: details.php?id=" . $id . "&success=2");
                    exit;
                } else {
                    $error = "Une erreur est survenue lors de la mise à jour du rapport.";
                }
                
                $stmt->close();
            }
        }
    }
}

// Traitement de la suppression du rapport
if($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["action"]) && $_POST["action"] == "delete"){
    // Vérifier les droits de l'utilisateur (minimum Sergent 1)
    $grades_autorises = ["Sergent 1", "Sergent 2", "Lieutenant", "Shérif Adjoint", "Shérif"];
    
    if(!in_array($_SESSION["grade"], $grades_autorises)){
        $error = "Vous n'avez pas les droits nécessaires pour supprimer un rapport.";
    } else {
        // Supprimer d'abord les relations avec les citoyens
        $sql = "DELETE FROM rapport_citoyen WHERE rapport_id = ?";
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
        }
        
        // Puis supprimer le rapport
        $sql = "DELETE FROM rapports WHERE id = ?";
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("i", $id);
            
            if($stmt->execute()){
                // Enregistrer l'action dans les logs
                $log_description = "Suppression du rapport #" . $id . ": " . $rapport['titre'];
                $sql_log = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, 'Suppression de rapport', ?, ?)";
                
                if($stmt_log = $mysqli->prepare($sql_log)){
                    $ip_address = $_SERVER['REMOTE_ADDR'];
                    $stmt_log->bind_param("iss", $_SESSION["id"], $log_description, $ip_address);
                    $stmt_log->execute();
                    $stmt_log->close();
                }
                
                // Rediriger vers la liste des rapports
                header("location: index.php?success=3");
                exit;
            } else {
                $error = "Une erreur est survenue lors de la suppression du rapport.";
            }
            
            $stmt->close();
        }
    }
}

// Vérifier s'il y a un message de succès
if(isset($_GET["success"])){
    switch($_GET["success"]){
        case 1:
            $success = "Le rapport a été créé avec succès.";
            break;
        case 2:
            $success = "Le rapport a été mis à jour avec succès.";
            break;
    }
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails du rapport - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #1f2937;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .ts-control {
            background-color: #374151 !important;
            border-color: #4b5563 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown {
            background-color: #374151 !important;
            border-color: #4b5563 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown .active {
            background-color: #4b5563 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown .option:hover {
            background-color: #6b7280 !important;
        }
        
        .ts-control input {
            color: #f3f4f6 !important;
        }
        
        .ts-control .item {
            background-color: #3b82f6 !important;
            color: #f3f4f6 !important;
            border-radius: 0.25rem !important;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold">Détails du rapport</h1>
            <div class="flex space-x-2">
                <a href="index.php" class="bg-gray-700 hover:bg-gray-600 text-white px-4 py-2 rounded-md">Retour à la liste</a>
                
                <?php
                // Afficher le bouton de modification si l'utilisateur a les droits
                $grades_modification = ["Deputy 1", "Deputy 2", "Deputy 3", "Senior Deputy", "Sergent 1", "Sergent 2", "Lieutenant", "Shérif Adjoint", "Shérif"];
                if(in_array($_SESSION["grade"], $grades_modification)):
                ?>
                <button id="btnEdit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Modifier</button>
                <?php endif; ?>
                
                <?php
                // Afficher le bouton de suppression si l'utilisateur a les droits
                $grades_suppression = ["Sergent 1", "Sergent 2", "Lieutenant", "Shérif Adjoint", "Shérif"];
                if(in_array($_SESSION["grade"], $grades_suppression)):
                ?>
                <button id="btnDelete" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-md">Supprimer</button>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if(!empty($error)): ?>
        <div class="bg-red-500 text-white p-4 rounded-md mb-6">
            <?php echo $error; ?>
        </div>
        <?php endif; ?>
        
        <?php if(!empty($success)): ?>
        <div class="bg-green-500 text-white p-4 rounded-md mb-6 alert">
            <?php echo $success; ?>
        </div>
        <?php endif; ?>
        
        <!-- Affichage des détails du rapport -->
        <div id="viewMode" class="bg-gray-800 rounded-md p-6 mb-6">
            <div class="mb-6">
                <h2 class="text-xl font-semibold mb-2"><?php echo htmlspecialchars($rapport['titre']); ?></h2>
                <div class="flex items-center text-gray-400 text-sm mb-4">
                    <span>Rédigé par <?php echo htmlspecialchars($rapport['agent_prenom'] . ' ' . $rapport['agent_nom'] . ' (' . $rapport['agent_grade'] . ')'); ?></span>
                    <span class="mx-2">•</span>
                    <span><?php echo date("d/m/Y H:i", strtotime($rapport['date_creation'])); ?></span>
                </div>
                
                <?php if(!empty($citoyens_impliques)): ?>
                <div class="mb-4">
                    <h3 class="text-sm font-medium text-gray-400 mb-2">Citoyens impliqués:</h3>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach($citoyens_impliques as $citoyen): ?>
                        <a href="../citoyens/details.php?id=<?php echo $citoyen['id']; ?>" class="inline-flex items-center px-3 py-1 rounded-full text-sm bg-blue-900 text-blue-200 hover:bg-blue-800">
                            <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="bg-gray-700 rounded-md p-4">
                    <?php echo nl2br(htmlspecialchars($rapport['contenu'])); ?>
                </div>
            </div>
        </div>
        
        <!-- Formulaire de modification du rapport (caché par défaut) -->
        <div id="editMode" class="bg-gray-800 rounded-md p-6 mb-6 hidden">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"] . "?id=" . $id); ?>" method="post">
                <input type="hidden" name="action" value="update">
                
                <div class="mb-4">
                    <label for="titre" class="block text-sm font-medium mb-1">Titre du rapport <span class="text-red-500">*</span></label>
                    <input type="text" id="titre" name="titre" value="<?php echo htmlspecialchars($rapport['titre']); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white" required>
                </div>
                
                <div class="mb-4">
                    <label for="citoyens" class="block text-sm font-medium mb-1">Citoyens impliqués</label>
                    <select id="citoyens" name="citoyens[]" multiple class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                        <?php foreach($all_citoyens as $citoyen): ?>
                        <option value="<?php echo $citoyen['id']; ?>" <?php 
                            foreach($citoyens_impliques as $implique) {
                                if($implique['id'] == $citoyen['id']) {
                                    echo 'selected';
                                    break;
                                }
                            }
                        ?>>
                            <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-6">
                    <label for="contenu" class="block text-sm font-medium mb-1">Contenu du rapport <span class="text-red-500">*</span></label>
                    <textarea id="contenu" name="contenu" rows="12" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white" required><?php echo htmlspecialchars($rapport['contenu']); ?></textarea>
                </div>
                
                <div class="flex justify-end space-x-2">
                    <button type="button" id="btnCancelEdit" class="bg-gray-700 hover:bg-gray-600 text-white px-4 py-2 rounded-md">Annuler</button>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Enregistrer les modifications</button>
                </div>
            </form>
        </div>
        
        <!-- Formulaire de confirmation de suppression (caché par défaut) -->
        <div id="deleteConfirmation" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
            <div class="bg-gray-800 rounded-md p-6 max-w-md w-full">
                <h3 class="text-xl font-semibold mb-4">Confirmer la suppression</h3>
                <p class="mb-6 text-gray-300">Êtes-vous sûr de vouloir supprimer ce rapport ? Cette action est irréversible.</p>
                <div class="flex justify-end space-x-2">
                    <button id="btnCancelDelete" class="bg-gray-700 hover:bg-gray-600 text-white px-4 py-2 rounded-md">Annuler</button>
                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"] . "?id=" . $id); ?>" method="post">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-md">Supprimer</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialiser Tom Select pour le sélecteur de citoyens
            new TomSelect('#citoyens', {
                plugins: ['remove_button'],
                placeholder: 'Sélectionnez les citoyens impliqués...',
                allowEmptyOption: true,
                create: false
            });
            
            // Gestion des alertes
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 1s ease-out';
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 1000);
                }, 5000);
            });
            
            // Gestion du mode d'édition
            const viewMode = document.getElementById('viewMode');
            const editMode = document.getElementById('editMode');
            const btnEdit = document.getElementById('btnEdit');
            const btnCancelEdit = document.getElementById('btnCancelEdit');
            
            if(btnEdit) {
                btnEdit.addEventListener('click', function() {
                    viewMode.classList.add('hidden');
                    editMode.classList.remove('hidden');
                });
            }
            
            if(btnCancelEdit) {
                btnCancelEdit.addEventListener('click', function() {
                    editMode.classList.add('hidden');
                    viewMode.classList.remove('hidden');
                });
            }
            
            // Gestion de la confirmation de suppression
            const deleteConfirmation = document.getElementById('deleteConfirmation');
            const btnDelete = document.getElementById('btnDelete');
            const btnCancelDelete = document.getElementById('btnCancelDelete');
            
            if(btnDelete) {
                btnDelete.addEventListener('click', function() {
                    deleteConfirmation.classList.remove('hidden');
                });
            }
            
            if(btnCancelDelete) {
                btnCancelDelete.addEventListener('click', function() {
                    deleteConfirmation.classList.add('hidden');
                });
            }
        });
    </script>
</body>
</html> 