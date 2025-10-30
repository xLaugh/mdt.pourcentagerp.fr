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

// Initialisation des variables
$titre = "";
$contenu = "";
$citoyens_impliques = [];
$error = "";
$success = "";

// Récupérer la liste des citoyens pour le sélecteur
$all_citoyens = [];
$sql = "SELECT id, prenom, nom FROM citoyens ORDER BY nom, prenom";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $all_citoyens[] = $row;
    }
    $result->free();
}

// Récupérer un citoyen spécifique si l'ID est passé en paramètre
$citoyen_preselectionne = null;
if(isset($_GET['citoyen_id']) && !empty($_GET['citoyen_id'])){
    $citoyen_id = (int)$_GET['citoyen_id'];
    $sql = "SELECT id, prenom, nom FROM citoyens WHERE id = ?";
    if($stmt = $mysqli->prepare($sql)){
        $stmt->bind_param("i", $citoyen_id);
        if($stmt->execute()){
            $result = $stmt->get_result();
            if($result->num_rows == 1){
                $citoyen_preselectionne = $result->fetch_assoc();
                $citoyens_impliques[] = $citoyen_preselectionne['id'];
            }
        }
        $stmt->close();
    }
}

// Traitement du formulaire
if($_SERVER["REQUEST_METHOD"] == "POST"){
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
    if(isset($_POST["citoyens"]) && is_array($_POST["citoyens"])){
        $citoyens_impliques = array_map('intval', $_POST["citoyens"]);
    }
    
    // Si pas d'erreur, insérer le rapport dans la base de données
    if(empty($error)){
        $sql = "INSERT INTO rapports (titre, contenu, officier_id) VALUES (?, ?, ?)";
        
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("ssi", $titre, $contenu, $_SESSION["id"]);
            
            if($stmt->execute()){
                $rapport_id = $stmt->insert_id;
                
                // Ajouter les relations avec les citoyens impliqués
                if(!empty($citoyens_impliques)){
                    $sql_relations = "INSERT INTO rapport_citoyen (rapport_id, citoyen_id) VALUES (?, ?)";
                    
                    if($stmt_relations = $mysqli->prepare($sql_relations)){
                        foreach($citoyens_impliques as $citoyen_id){
                            $stmt_relations->bind_param("ii", $rapport_id, $citoyen_id);
                            $stmt_relations->execute();
                        }
                        $stmt_relations->close();
                    }
                }
                
                // Enregistrer l'action dans les logs
                $log_description = "Création du rapport: " . $titre;
                $sql_log = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, 'Création de rapport', ?, ?)";
                
                if($stmt_log = $mysqli->prepare($sql_log)){
                    $ip_address = $_SERVER['REMOTE_ADDR'];
                    $stmt_log->bind_param("iss", $_SESSION["id"], $log_description, $ip_address);
                    $stmt_log->execute();
                    $stmt_log->close();
                }
                
                // Redirection vers la page de détails du rapport avec un message de succès
                header("location: details.php?id=" . $rapport_id . "&success=1");
                exit;
            } else {
                $error = "Une erreur est survenue lors de l'enregistrement du rapport.";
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
    <title>Ajouter un rapport - MDT</title>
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
            <h1 class="text-2xl font-bold">Ajouter un rapport</h1>
            <a href="index.php" class="bg-gray-700 hover:bg-gray-600 text-white px-4 py-2 rounded-md">Retour à la liste</a>
        </div>
        
        <?php if(!empty($error)): ?>
        <div class="bg-red-500 text-white p-4 rounded-md mb-6">
            <?php echo $error; ?>
        </div>
        <?php endif; ?>
        
        <div class="bg-gray-800 rounded-md p-6">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                <div class="mb-4">
                    <label for="titre" class="block text-sm font-medium mb-1">Titre du rapport <span class="text-red-500">*</span></label>
                    <input type="text" id="titre" name="titre" value="<?php echo htmlspecialchars($titre); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white" required>
                </div>
                
                <div class="mb-4">
                    <label for="citoyens" class="block text-sm font-medium mb-1">Citoyens impliqués</label>
                    <select id="citoyens" name="citoyens[]" multiple class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                        <?php foreach($all_citoyens as $citoyen): ?>
                        <option value="<?php echo $citoyen['id']; ?>" <?php echo in_array($citoyen['id'], $citoyens_impliques) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-6">
                    <label for="contenu" class="block text-sm font-medium mb-1">Contenu du rapport <span class="text-red-500">*</span></label>
                    <textarea id="contenu" name="contenu" rows="12" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white" required><?php echo htmlspecialchars($contenu); ?></textarea>
                </div>
                
                <div class="flex justify-end">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Enregistrer le rapport</button>
                </div>
            </form>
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
        });
    </script>
</body>
</html> 