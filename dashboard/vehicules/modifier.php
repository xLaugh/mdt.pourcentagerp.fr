<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Définir le fuseau horaire sur Europe/Paris
date_default_timezone_set('Europe/Paris');

session_start();

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../../index.php");
    exit;
}

require_once "../../config/db.php";

// Vérifier si l'ID du véhicule est fourni
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php");
    exit;
}

$id = trim($_GET["id"]);

// Récupérer les informations sur l'agent connecté
$agent_id = $_SESSION["id"];
$agent_grade = $_SESSION["grade"];

// Tous les agents peuvent modifier les véhicules
$can_edit = true;

// Initialiser les variables
$plaque = $modele = $couleur = $proprietaire_id = "";
$vehicule_vole = 0;
$plaque_err = $modele_err = "";
$success_message = "";
$error_message = "";

// Récupérer les données actuelles du véhicule
$sql = "SELECT * FROM vehicules WHERE id = ?";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $vehicule = $result->fetch_assoc();
            $plaque = $vehicule['plaque'];
            $modele = $vehicule['modele'];
            $couleur = $vehicule['couleur'];
            $proprietaire_id = $vehicule['proprietaire_id'];
            $vehicule_vole = $vehicule['vehicule_vole'];
        } else {
            // Véhicule non trouvé
            header("location: index.php");
            exit;
        }
    } else {
        $error_message = "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
    }
    
    $stmt->close();
}

// Récupérer les informations du propriétaire si défini
$proprietaire = null;
$all_citoyens = [];
$sql = "SELECT id, prenom, nom FROM citoyens ORDER BY nom, prenom";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $all_citoyens[] = $row;
    }
    $result->free();
}

// Traitement du formulaire lors de la soumission
if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Valider la plaque d'immatriculation
    if(empty(trim($_POST["plaque"]))){
        $plaque_err = "Veuillez entrer une plaque d'immatriculation.";
    } else {
        $new_plaque = trim($_POST["plaque"]);
        
        // Vérifier si la plaque existe déjà (sauf si c'est la même)
        if($new_plaque != $plaque){
            $sql = "SELECT id FROM vehicules WHERE plaque = ? AND id != ?";
            if($stmt = $mysqli->prepare($sql)){
                $stmt->bind_param("si", $new_plaque, $id);
                
                if($stmt->execute()){
                    $stmt->store_result();
                    
                    if($stmt->num_rows > 0){
                        $plaque_err = "Cette plaque d'immatriculation est déjà enregistrée.";
                    } else {
                        $plaque = $new_plaque;
                    }
                } else {
                    $error_message = "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
                }
                
                $stmt->close();
            }
        } else {
            $plaque = $new_plaque;
        }
    }
    
    // Valider le modèle
    if(empty(trim($_POST["modele"]))){
        $modele_err = "Veuillez entrer le modèle du véhicule.";
    } else {
        $modele = trim($_POST["modele"]);
    }
    
    // Récupérer les autres champs
    $couleur = !empty($_POST["couleur"]) ? trim($_POST["couleur"]) : "";
    $proprietaire_id = !empty($_POST["proprietaire_id"]) ? trim($_POST["proprietaire_id"]) : null;
    $vehicule_vole = isset($_POST["vehicule_vole"]) ? 1 : 0;
    
    // Vérifier les erreurs avant de mettre à jour la base de données
    if(empty($plaque_err) && empty($modele_err)){
        // Préparer la requête de mise à jour
        $sql = "UPDATE vehicules SET plaque = ?, modele = ?, couleur = ?, proprietaire_id = ?, vehicule_vole = ? WHERE id = ?";
        
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("sssiii", $plaque, $modele, $couleur, $proprietaire_id, $vehicule_vole, $id);
            
            if($stmt->execute()){
                // Enregistrer l'action dans les logs
                $agent_id = $_SESSION["id"];
                $action = "Modification véhicule";
                $description = "Modification du véhicule " . $modele . " (Plaque: " . $plaque . ")";
                
                $sql_log = "INSERT INTO logs (agent_id, action, description, date_action) VALUES (?, ?, ?, NOW())";
                if($stmt_log = $mysqli->prepare($sql_log)){
                    $stmt_log->bind_param("iss", $agent_id, $action, $description);
                    $stmt_log->execute();
                    $stmt_log->close();
                }
                
                // Rediriger vers la page de détails du véhicule
                header("location: details.php?id=" . $id);
                exit();
            } else {
                $error_message = "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
            }
            
            $stmt->close();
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
    <title>Modifier un véhicule - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #111827;
            color: #f3f4f6;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .card {
            background-color: #1f2937;
            border-radius: 0.75rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            color: #9ca3af;
            margin-bottom: 0.5rem;
        }
        
        .form-input {
            width: 100%;
            padding: 0.625rem 0.75rem;
            background-color: #374151;
            border: 1px solid #4b5563;
            border-radius: 0.375rem;
            color: #f3f4f6;
            font-size: 0.875rem;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-input.error {
            border-color: #ef4444;
        }
        
        .error-message {
            color: #ef4444;
            font-size: 0.75rem;
            margin-top: 0.25rem;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            font-weight: 500;
            transition: background-color 0.2s;
        }
        
        .btn-primary {
            background-color: #3b82f6;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #2563eb;
        }
        
        .btn-secondary {
            background-color: #4b5563;
            color: white;
        }
        
        .btn-secondary:hover {
            background-color: #374151;
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            font-size: 0.875rem;
        }
        
        .checkbox-container {
            display: flex;
            align-items: center;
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
<body class="bg-gray-900 text-white">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="container mx-auto px-4 py-8 ml-64">
        <div class="page-header">
            <a href="details.php?id=<?php echo $id; ?>" class="back-link text-gray-400 hover:text-gray-300 mb-4 inline-block">
                <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
                Retour aux détails
            </a>
            
            <h1 class="text-3xl font-bold text-white mt-4">Modifier le véhicule</h1>
            <p class="text-gray-400 mt-1">Modifiez les informations du véhicule <?php echo htmlspecialchars($modele); ?> (<?php echo htmlspecialchars($plaque); ?>)</p>
        </div>
        
        <?php if(!empty($error_message)): ?>
        <div class="bg-red-900 text-white p-4 rounded-lg mb-6">
            <div class="flex items-start">
                <svg class="w-6 h-6 mr-2 mt-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <div>
                    <p class="font-medium"><?php echo $error_message; ?></p>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="card p-6 hover:shadow-xl transition-all duration-300">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?id=' . $id; ?>" method="post" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="form-group">
                        <label for="plaque" class="form-label">Plaque d'immatriculation <span class="text-red-500">*</span></label>
                        <input type="text" id="plaque" name="plaque" value="<?php echo htmlspecialchars($plaque); ?>" class="form-input <?php echo (!empty($plaque_err)) ? 'error' : ''; ?>" placeholder="Ex: ABC123" required>
                        <?php if(!empty($plaque_err)): ?>
                        <p class="error-message"><?php echo $plaque_err; ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="modele" class="form-label">Modèle <span class="text-red-500">*</span></label>
                        <input type="text" id="modele" name="modele" value="<?php echo htmlspecialchars($modele); ?>" class="form-input <?php echo (!empty($modele_err)) ? 'error' : ''; ?>" placeholder="Ex: Toyota Corolla" required>
                        <?php if(!empty($modele_err)): ?>
                        <p class="error-message"><?php echo $modele_err; ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="couleur" class="form-label">Couleur</label>
                        <input type="text" id="couleur" name="couleur" value="<?php echo htmlspecialchars($couleur); ?>" class="form-input" placeholder="Ex: Rouge">
                    </div>
                    
                    <div class="form-group">
                        <div class="checkbox-container h-full items-end pb-2">
                            <input type="checkbox" id="vehicule_vole" name="vehicule_vole" value="1" <?php echo $vehicule_vole ? 'checked' : ''; ?> class="h-5 w-5 text-blue-600 focus:ring-blue-500 border-gray-600 rounded">
                            <label for="vehicule_vole" class="ml-2 block text-sm text-gray-300">Véhicule volé</label>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="proprietaire_id" class="form-label">Propriétaire</label>
                    <select id="proprietaire_id" name="proprietaire_id" class="form-input">
                        <option value="">Sélectionnez un propriétaire (optionnel)</option>
                        <?php foreach($all_citoyens as $citoyen): ?>
                        <option value="<?php echo $citoyen['id']; ?>" <?php echo ($proprietaire_id == $citoyen['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="flex justify-end space-x-3 pt-4 border-t border-gray-700">
                    <a href="details.php?id=<?php echo $id; ?>" class="btn btn-secondary">Annuler</a>
                    <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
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