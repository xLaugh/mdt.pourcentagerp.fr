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
$sql = "SELECT * FROM rapports WHERE id = ?";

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
$sql = "SELECT citoyen_id FROM rapport_citoyen WHERE rapport_id = ?";

if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()){
            $citoyens_impliques[] = $row['citoyen_id'];
        }
    }
    
    $stmt->close();
}

// Récupérer tous les citoyens pour le formulaire
$sql = "SELECT id, prenom, nom FROM citoyens ORDER BY nom, prenom";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $all_citoyens[] = $row;
    }
    $result->free();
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
                
                $_SESSION["message"] = "Le rapport a été modifié avec succès.";
                $_SESSION["message_type"] = "success";
                header("location: details.php?id=" . $id);
                exit;
            } else {
                $error = "Une erreur est survenue lors de la modification du rapport.";
            }
            
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier un rapport - MDT LSPD</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <style>
        body {
            background-color: #1a202c;
            color: #e2e8f0;
        }
        
        .main-content {
            margin-left: 16rem;
            padding: 1.5rem;
        }
        
        /* Styles pour Tom Select en mode sombre */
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
            <h1 class="text-2xl font-bold">Modifier un rapport</h1>
            <a href="details.php?id=<?php echo $id; ?>" class="bg-gray-700 hover:bg-gray-600 text-white px-4 py-2 rounded-md">Retour aux détails</a>
        </div>
        
        <?php if(!empty($error)): ?>
        <div class="bg-red-500 text-white p-4 rounded-md mb-6">
            <?php echo $error; ?>
        </div>
        <?php endif; ?>
        
        <div class="bg-gray-800 rounded-md p-6">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"] . "?id=" . $id); ?>" method="post">
                <div class="mb-4">
                    <label for="titre" class="block text-sm font-medium mb-1">Titre du rapport <span class="text-red-500">*</span></label>
                    <input type="text" id="titre" name="titre" value="<?php echo htmlspecialchars($rapport['titre']); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white" required>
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
                    <textarea id="contenu" name="contenu" rows="12" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white" required><?php echo htmlspecialchars($rapport['contenu']); ?></textarea>
                </div>
                
                <div class="flex justify-end space-x-2">
                    <a href="details.php?id=<?php echo $id; ?>" class="bg-gray-700 hover:bg-gray-600 text-white px-4 py-2 rounded-md">Annuler</a>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Enregistrer les modifications</button>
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