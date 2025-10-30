<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Définir le fuseau horaire sur Europe/Paris
date_default_timezone_set('Europe/Paris');

session_start();

// Vérifier si l'utilisateur est connecté
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../../index.php");
    exit;
}

require_once "../../config/db.php";

// Traitement de la recherche AJAX pour les citoyens
if(isset($_GET['search_citoyen']) && !empty($_GET['search_citoyen'])) {
    $search = '%' . $_GET['search_citoyen'] . '%';
    $sql = "SELECT id, prenom, nom FROM citoyens WHERE prenom LIKE ? OR nom LIKE ? ORDER BY nom, prenom LIMIT 10";
    
    if($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("ss", $search, $search);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $citoyens_search = [];
        while($row = $result->fetch_assoc()) {
            $citoyens_search[] = [
                'id' => $row['id'],
                'nom_complet' => $row['prenom'] . ' ' . $row['nom']
            ];
        }
        
        header('Content-Type: application/json');
        echo json_encode($citoyens_search);
        $stmt->close();
        $mysqli->close();
        exit;
    }
}

// Récupérer les informations d'un citoyen par son ID
if(isset($_GET['get_citoyen']) && !empty($_GET['get_citoyen'])) {
    $citoyen_id = (int)$_GET['get_citoyen'];
    $sql = "SELECT id, prenom, nom FROM citoyens WHERE id = ?";
    
    if($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $citoyen_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if($result->num_rows == 1) {
            $citoyen = $result->fetch_assoc();
            header('Content-Type: application/json');
            echo json_encode($citoyen);
        } else {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Citoyen non trouvé']);
        }
        
        $stmt->close();
        $mysqli->close();
        exit;
    }
}

// Vérifier si l'ID est spécifié
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php");
    exit;
}

$id = trim($_GET["id"]);

// Initialiser les variables
$arme = "";
$immatriculation = "";
$proprietaire_id = "";
$arme_volee = 0;
$date_enregistrement = "";
$proprietaire_nom = "";

// Variables pour les messages d'erreur et de succès
$errors = [];
$success_message = "";

// Récupérer les informations de l'arme
$sql = "SELECT a.*, c.prenom, c.nom FROM armes a 
        LEFT JOIN citoyens c ON a.proprietaire_id = c.id 
        WHERE a.id = ?";

// Récupérer la liste des citoyens pour le menu déroulant
$all_citoyens = [];
$sql_citoyens = "SELECT id, prenom, nom FROM citoyens ORDER BY nom, prenom";
if($result = $mysqli->query($sql_citoyens)) {
    while($row = $result->fetch_assoc()) {
        $all_citoyens[] = $row;
    }
    $result->free();
}

if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $row = $result->fetch_assoc();
            
            $arme = $row["arme"];
            $immatriculation = $row["immatriculation"];
            $proprietaire_id = $row["proprietaire_id"];
            $arme_volee = $row["arme_volee"];
            $date_enregistrement = $row["date_enregistrement"];
            
            if($proprietaire_id) {
                $proprietaire_nom = $row["prenom"] . " " . $row["nom"];
            }
        } else {
            // L'arme n'existe pas
            header("location: index.php");
            exit;
        }
    } else {
        echo "Une erreur s'est produite. Veuillez réessayer plus tard.";
    }
    
    $stmt->close();
}

// Traitement du formulaire lors de la soumission
if($_SERVER["REQUEST_METHOD"] == "POST") {
    // Valider le type d'arme
    if(empty(trim($_POST["arme"]))) {
        $errors[] = "Veuillez entrer le type d'arme.";
    } else {
        $arme = trim($_POST["arme"]);
    }
    
    // Valider l'immatriculation
    if(empty(trim($_POST["immatriculation"]))) {
        $errors[] = "Veuillez entrer l'immatriculation de l'arme.";
    } else {
        // Vérifier si l'immatriculation existe déjà (sauf pour cette arme)
        $sql_check = "SELECT id FROM armes WHERE immatriculation = ? AND id != ?";
        if($stmt_check = $mysqli->prepare($sql_check)) {
            $stmt_check->bind_param("si", $param_immatriculation, $id);
            $param_immatriculation = trim($_POST["immatriculation"]);
            $stmt_check->execute();
            $stmt_check->store_result();
            
            if($stmt_check->num_rows > 0) {
                $errors[] = "Cette immatriculation est déjà enregistrée pour une autre arme.";
            } else {
                $immatriculation = trim($_POST["immatriculation"]);
            }
            
            $stmt_check->close();
        }
    }
    
    // Récupérer le propriétaire (peut être vide)
    $proprietaire_id = !empty($_POST["proprietaire_id"]) ? $_POST["proprietaire_id"] : null;
    
    // Récupérer le statut de vol
    $arme_volee = isset($_POST["arme_volee"]) ? 1 : 0;
    
    // Si aucune erreur, mettre à jour l'arme dans la base de données
    if(empty($errors)) {
        $sql_update = "UPDATE armes SET arme = ?, immatriculation = ?, proprietaire_id = ?, arme_volee = ? WHERE id = ?";
        
        if($stmt_update = $mysqli->prepare($sql_update)) {
            $stmt_update->bind_param("ssiii", $arme, $immatriculation, $proprietaire_id, $arme_volee, $id);
            
            if($stmt_update->execute()) {
                // Enregistrer l'action dans les logs
                $agent_id = $_SESSION["id"];
                $action = "Modification arme";
                $description = "Modification de l'arme #" . $id . " - " . $arme . " (Immatriculation: " . $immatriculation . ")";
                
                $log_sql = "INSERT INTO logs (agent_id, action, description, date_action) VALUES (?, ?, ?, NOW())";
                if($log_stmt = $mysqli->prepare($log_sql)) {
                    $log_stmt->bind_param("iss", $agent_id, $action, $description);
                    $log_stmt->execute();
                    $log_stmt->close();
                }
                
                // Rediriger vers la page d'index avec un message de succès
                header("location: index.php?success=1");
                exit();
            } else {
                $errors[] = "Une erreur est survenue lors de la modification de l'arme.";
            }
            
            $stmt_update->close();
        }
    }
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier une arme - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0f172a;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #1e293b;
            border-radius: 1rem;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #e2e8f0;
        }
        
        .form-input {
            width: 100%;
            padding: 0.75rem 1rem;
            background-color: #334155;
            border: 1px solid #475569;
            border-radius: 0.5rem;
            color: #f3f4f6;
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-select {
            width: 100%;
            padding: 0.75rem 1rem;
            background-color: #334155;
            border: 1px solid #475569;
            border-radius: 0.5rem;
            color: #f3f4f6;
            font-size: 0.875rem;
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.5rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
        }
        
        .form-select:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-checkbox {
            width: 1rem;
            height: 1rem;
            margin-right: 0.5rem;
            border-radius: 0.25rem;
            border: 1px solid #475569;
            background-color: #334155;
            transition: all 0.2s ease;
        }
        
        .form-checkbox:checked {
            background-color: #3b82f6;
            border-color: #3b82f6;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.75rem 1.5rem;
            border-radius: 0.5rem;
            font-weight: 500;
            transition: all 0.2s ease;
            font-size: 0.875rem;
            cursor: pointer;
        }
        
        .btn-primary {
            background-color: #3b82f6;
            color: white;
            border: none;
        }
        
        .btn-primary:hover {
            background-color: #2563eb;
        }
        
        .btn-secondary {
            background-color: #6b7280;
            color: white;
            border: none;
        }
        
        .btn-secondary:hover {
            background-color: #4b5563;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 0.5rem;
            margin-bottom: 1.5rem;
        }
        
        .alert-danger {
            background-color: rgba(239, 68, 68, 0.2);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        
        .alert-success {
            background-color: rgba(16, 185, 129, 0.2);
            color: #10b981;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .required {
            color: #ef4444;
            margin-left: 0.25rem;
        }
        
        .ts-control {
            background-color: #334155 !important;
            border-color: #475569 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown {
            background-color: #334155 !important;
            border-color: #475569 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown .active {
            background-color: #475569 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown .option:hover {
            background-color: #4b5563 !important;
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
            <div>
                <a href="index.php" class="inline-flex items-center text-gray-400 hover:text-gray-300 mb-2">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    Retour à la liste
                </a>
                <h1 class="text-3xl font-bold text-white">Modifier une arme</h1>
                <p class="text-gray-400 mt-1">Modifier les informations de l'arme <?php echo htmlspecialchars($arme); ?> (<?php echo htmlspecialchars($immatriculation); ?>)</p>
            </div>
        </div>
        
        <?php if(!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="list-disc list-inside">
                <?php foreach($errors as $error): ?>
                <li><?php echo $error; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        
        <div class="card p-6">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?id=' . $id; ?>" method="POST">
                <div class="form-group">
                    <label for="arme" class="form-label">Type d'arme <span class="required">*</span></label>
                    <input type="text" id="arme" name="arme" class="form-input" value="<?php echo htmlspecialchars($arme); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="immatriculation" class="form-label">Immatriculation <span class="required">*</span></label>
                    <input type="text" id="immatriculation" name="immatriculation" class="form-input" value="<?php echo htmlspecialchars($immatriculation); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="proprietaire_id" class="form-label">Propriétaire</label>
                    <select id="proprietaire_id" name="proprietaire_id" class="form-select">
                        <option value="">Sélectionnez un propriétaire (optionnel)</option>
                        <?php foreach($all_citoyens as $citoyen): ?>
                        <option value="<?php echo $citoyen['id']; ?>" <?php echo ($proprietaire_id == $citoyen['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <div class="flex items-center">
                        <input type="checkbox" id="arme_volee" name="arme_volee" class="form-checkbox" <?php echo $arme_volee ? 'checked' : ''; ?>>
                        <label for="arme_volee" class="ml-2">Arme volée</label>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-4">
                    <a href="index.php" class="btn btn-secondary">Annuler</a>
                    <button type="submit" class="btn btn-primary">
                        <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        Enregistrer les modifications
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialiser Tom Select pour le sélecteur de propriétaire
            new TomSelect('#proprietaire_id', {
                plugins: ['clear_button'],
                placeholder: 'Rechercher un propriétaire...',
                allowEmptyOption: true,
                create: false
            });
        });
    </script>
</body>
</html> 