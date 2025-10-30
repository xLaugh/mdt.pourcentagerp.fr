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

// Initialiser les variables
$plaque = $modele = $couleur = $proprietaire_id = "";
$vehicule_vole = 0;
$plaque_err = $modele_err = "";
$success_message = "";
$error_message = "";

// Récupérer la liste des citoyens pour le sélecteur
$all_citoyens = [];
$sql = "SELECT id, prenom, nom FROM citoyens ORDER BY nom, prenom";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $all_citoyens[] = $row;
    }
    $result->free();
}

// Récupérer l'ID du citoyen si fourni dans l'URL
if(isset($_GET["citoyen_id"]) && !empty(trim($_GET["citoyen_id"]))) {
    $proprietaire_id = trim($_GET["citoyen_id"]);
    
    // Vérifier que le citoyen existe
    $sql = "SELECT id, prenom, nom FROM citoyens WHERE id = ?";
    if($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $proprietaire_id);
        
        if($stmt->execute()) {
            $result = $stmt->get_result();
            
            if($result->num_rows != 1) {
                // Si le citoyen n'existe pas, réinitialiser l'ID
                $proprietaire_id = "";
            }
        }
        
        $stmt->close();
    }
}

// Traitement du formulaire lors de la soumission
if($_SERVER["REQUEST_METHOD"] == "POST") {
    // Valider la plaque d'immatriculation
    if(empty(trim($_POST["plaque"]))) {
        $plaque_err = "Veuillez entrer une plaque d'immatriculation.";
    } else {
        $plaque = trim($_POST["plaque"]);
        
        // Vérifier si la plaque existe déjà
        $sql = "SELECT id FROM vehicules WHERE plaque = ?";
        if($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("s", $plaque);
            
            if($stmt->execute()) {
                $stmt->store_result();
                
                if($stmt->num_rows > 0) {
                    $plaque_err = "Cette plaque d'immatriculation est déjà enregistrée.";
                }
            } else {
                $error_message = "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
            }
            
            $stmt->close();
        }
    }
    
    // Valider le modèle
    if(empty(trim($_POST["modele"]))) {
        $modele_err = "Veuillez entrer le modèle du véhicule.";
    } else {
        $modele = trim($_POST["modele"]);
    }
    
    // Récupérer les autres champs
    $couleur = !empty($_POST["couleur"]) ? trim($_POST["couleur"]) : "";
    $proprietaire_id = !empty($_POST["proprietaire_id"]) ? trim($_POST["proprietaire_id"]) : null;
    $vehicule_vole = isset($_POST["vehicule_vole"]) ? 1 : 0;
    
    // Vérifier les erreurs avant d'insérer dans la base de données
    if(empty($plaque_err) && empty($modele_err)) {
        // Préparer la requête d'insertion
        $sql = "INSERT INTO vehicules (plaque, modele, couleur, proprietaire_id, vehicule_vole, date_enregistrement) VALUES (?, ?, ?, ?, ?, NOW())";
        
        if($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("sssii", $plaque, $modele, $couleur, $proprietaire_id, $vehicule_vole);
            
            if($stmt->execute()) {
                $vehicule_id = $mysqli->insert_id;
                
                // Enregistrer l'action dans les logs
                $agent_id = $_SESSION["id"];
                $action = "Ajout véhicule";
                $description = "Ajout du véhicule " . $modele . " (Plaque: " . $plaque . ")";
                
                $sql_log = "INSERT INTO logs (agent_id, action, description, date_action) VALUES (?, ?, ?, NOW())";
                if($stmt_log = $mysqli->prepare($sql_log)) {
                    $stmt_log->bind_param("iss", $agent_id, $action, $description);
                    $stmt_log->execute();
                    $stmt_log->close();
                }
                
                // Rediriger vers la page de détails du véhicule
                header("location: details.php?id=" . $vehicule_id);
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
    <title>Ajouter un véhicule - MDT</title>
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
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #1f2937;
            border-radius: 0.75rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        
        .form-input {
            width: 100%;
            padding: 0.5rem 0.75rem;
            background-color: #374151;
            border: 1px solid #4b5563;
            border-radius: 0.375rem;
            color: #f3f4f6;
            font-size: 0.875rem;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-input.error {
            border-color: #f87171;
        }
        
        .error-message {
            color: #f87171;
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
            transition: all 0.2s ease;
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
            <div>
                <a href="index.php" class="text-gray-400 hover:text-gray-300 flex items-center">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                    Retour à la liste
                </a>
                <h1 class="text-2xl font-bold text-white mt-2">Ajouter un véhicule</h1>
            </div>
        </div>
        
        <?php if(!empty($error_message)): ?>
        <div class="bg-red-900 text-white p-4 rounded-md mb-6">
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
        
        <div class="card p-6">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="plaque" class="block text-sm font-medium text-gray-400 mb-1">Plaque d'immatriculation *</label>
                        <input type="text" id="plaque" name="plaque" value="<?php echo htmlspecialchars($plaque); ?>" class="form-input <?php echo (!empty($plaque_err)) ? 'error' : ''; ?>" placeholder="Ex: ABC123" required>
                        <?php if(!empty($plaque_err)): ?>
                        <p class="error-message"><?php echo $plaque_err; ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div>
                        <label for="modele" class="block text-sm font-medium text-gray-400 mb-1">Modèle *</label>
                        <input type="text" id="modele" name="modele" value="<?php echo htmlspecialchars($modele); ?>" class="form-input <?php echo (!empty($modele_err)) ? 'error' : ''; ?>" placeholder="Ex: Toyota Corolla" required>
                        <?php if(!empty($modele_err)): ?>
                        <p class="error-message"><?php echo $modele_err; ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div>
                        <label for="couleur" class="block text-sm font-medium text-gray-400 mb-1">Couleur</label>
                        <input type="text" id="couleur" name="couleur" value="<?php echo htmlspecialchars($couleur); ?>" class="form-input" placeholder="Ex: Rouge">
                    </div>
                    
                    <div>
                        <div class="flex items-center h-full">
                            <input type="checkbox" id="vehicule_vole" name="vehicule_vole" value="1" <?php echo $vehicule_vole ? 'checked' : ''; ?> class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-600 rounded">
                            <label for="vehicule_vole" class="ml-2 block text-sm text-gray-300">Véhicule volé</label>
                        </div>
                    </div>
                </div>
                
                <div>
                    <label for="proprietaire_id" class="block text-sm font-medium text-gray-400 mb-1">Propriétaire</label>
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
                    <a href="index.php" class="btn btn-secondary">Annuler</a>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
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