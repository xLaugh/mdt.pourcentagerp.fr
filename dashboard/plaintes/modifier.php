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

// Vérifier si l'ID de la plainte est fourni
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php");
    exit;
}

$id = trim($_GET["id"]);
$plainte = null;

// Récupérer les détails de la plainte
$sql = "SELECT * FROM plaintes WHERE id = ?";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $plainte = $result->fetch_assoc();
        } else{
            // Plainte non trouvée
            header("location: index.php");
            exit;
        }
    } else{
        echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
    }
    
    $stmt->close();
} else{
    echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
}

// Définir les variables et initialiser avec des valeurs vides
$titre = $plainte["titre"];
$description = $plainte["description"];
$status = $plainte["status"];
$citoyen_id = $plainte["citoyen_id"];
$officier_id = $plainte["officier_id"];

$titre_err = $description_err = $status_err = "";
$citoyen_info = null;
$officier_info = null;

// Récupérer les informations du citoyen si défini
if($citoyen_id) {
    $sql = "SELECT id, prenom, nom, date_naissance, telephone FROM citoyens WHERE id = ?";
    if($stmt = $mysqli->prepare($sql)){
        $stmt->bind_param("i", $citoyen_id);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            
            if($result->num_rows == 1){
                $citoyen = $result->fetch_assoc();
                $citoyen_info = [
                    'id' => $citoyen['id'],
                    'prenom' => $citoyen['prenom'],
                    'nom' => $citoyen['nom'],
                    'date_naissance' => $citoyen['date_naissance'],
                    'telephone' => $citoyen['telephone']
                ];
            }
        }
        
        $stmt->close();
    }
}

// Récupérer les informations de l'officier si défini
if($officier_id) {
    $sql = "SELECT id, prenom, nom, grade FROM agents WHERE id = ?";
    if($stmt = $mysqli->prepare($sql)){
        $stmt->bind_param("i", $officier_id);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            
            if($result->num_rows == 1){
                $officier = $result->fetch_assoc();
                $officier_info = [
                    'id' => $officier['id'],
                    'prenom' => $officier['prenom'],
                    'nom' => $officier['nom'],
                    'grade' => $officier['grade']
                ];
            }
        }
        
        $stmt->close();
    }
}

// Récupérer la liste des citoyens pour la recherche
$citoyens = [];
$sql = "SELECT id, prenom, nom, date_naissance, telephone FROM citoyens ORDER BY prenom, nom LIMIT 100";
if($stmt = $mysqli->prepare($sql)){
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()){
            $citoyens[] = $row;
        }
    }
    
    $stmt->close();
}

// Récupérer la liste des agents pour la sélection
$agents = [];
$sql = "SELECT id, prenom, nom, grade FROM agents ORDER BY grade, nom";
if($stmt = $mysqli->prepare($sql)){
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()){
            $agents[] = $row;
        }
    }
    
    $stmt->close();
}

// Traitement du formulaire lors de la soumission
if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Valider le titre
    if(empty(trim($_POST["titre"]))){
        $titre_err = "Veuillez entrer un titre.";
    } elseif(strlen(trim($_POST["titre"])) > 100){
        $titre_err = "Le titre ne peut pas dépasser 100 caractères.";
    } else{
        $titre = trim($_POST["titre"]);
    }
    
    // Valider la description
    if(empty(trim($_POST["description"]))){
        $description_err = "Veuillez entrer une description.";
    } else{
        $description = trim($_POST["description"]);
    }
    
    // Valider le statut
    if(empty(trim($_POST["status"]))){
        $status_err = "Veuillez sélectionner un statut.";
    } else{
        $status = trim($_POST["status"]);
    }
    
    // Récupérer l'ID du citoyen (peut être null)
    $citoyen_id = !empty($_POST["citoyen_id"]) ? $_POST["citoyen_id"] : null;
    
    // Récupérer l'ID de l'officier (peut être null)
    $officier_id = !empty($_POST["officier_id"]) ? $_POST["officier_id"] : null;
    
    // Vérifier les erreurs avant d'insérer dans la base de données
    if(empty($titre_err) && empty($description_err) && empty($status_err)){
        // Préparer une déclaration de mise à jour
        $sql = "UPDATE plaintes SET titre = ?, description = ?, status = ?, citoyen_id = ?, officier_id = ? WHERE id = ?";
        
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("sssiii", $titre, $description, $status, $citoyen_id, $officier_id, $id);
            
            if($stmt->execute()){
                // Enregistrer l'action dans les logs
                $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, 'Modification plainte', ?, ?)";
                if($log_stmt = $mysqli->prepare($log_sql)){
                    $log_description = "Modification de la plainte #" . $id . " - " . $titre;
                    $log_stmt->bind_param("iss", $_SESSION["id"], $log_description, $_SERVER['REMOTE_ADDR']);
                    $log_stmt->execute();
                    $log_stmt->close();
                }
                
                // Rediriger vers la page de détails
                header("location: details.php?id=" . $id);
                exit();
            } else{
                echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
            }
            
            $stmt->close();
        }
    }
    
    $mysqli->close();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier une plainte - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #1f2937;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #374151;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        
        .form-input {
            background-color: #4b5563;
            border: 1px solid #6b7280;
            color: #f3f4f6;
            border-radius: 0.375rem;
            padding: 0.5rem 0.75rem;
            width: 100%;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-select {
            background-color: #4b5563;
            border: 1px solid #6b7280;
            color: #f3f4f6;
            border-radius: 0.375rem;
            padding: 0.5rem 2.5rem 0.5rem 0.75rem;
            width: 100%;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%239ca3af' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.5rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
        }
        
        .form-select:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .search-results {
            max-height: 300px;
            overflow-y: auto;
            background-color: #4b5563;
            border: 1px solid #6b7280;
            border-radius: 0.375rem;
        }
        
        .search-item {
            padding: 0.75rem;
            border-bottom: 1px solid #6b7280;
            cursor: pointer;
        }
        
        .search-item:hover {
            background-color: #374151;
        }
        
        .search-item:last-child {
            border-bottom: none;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <div>
                <a href="details.php?id=<?php echo $id; ?>" class="text-gray-400 hover:text-gray-300 flex items-center">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                    Retour aux détails
                </a>
                <h1 class="text-2xl font-bold text-white mt-2">Modifier une plainte</h1>
            </div>
        </div>
        
        <div class="bg-gray-800 rounded-md overflow-hidden mb-6">
            <div class="p-6">
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?id=' . $id; ?>" method="post" id="plainte-form">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="md:col-span-2">
                            <label for="titre" class="block text-sm font-medium text-gray-400 mb-1">Titre de la plainte</label>
                            <input type="text" name="titre" id="titre" class="form-input <?php echo (!empty($titre_err)) ? 'border-red-500' : ''; ?>" value="<?php echo htmlspecialchars($titre); ?>" required>
                            <span class="text-red-500 text-xs mt-1"><?php echo $titre_err; ?></span>
                        </div>
                        
                        <div class="md:col-span-2">
                            <label for="description" class="block text-sm font-medium text-gray-400 mb-1">Description</label>
                            <textarea name="description" id="description" rows="6" class="form-input <?php echo (!empty($description_err)) ? 'border-red-500' : ''; ?>" required><?php echo htmlspecialchars($description); ?></textarea>
                            <span class="text-red-500 text-xs mt-1"><?php echo $description_err; ?></span>
                        </div>
                        
                        <div>
                            <label for="status" class="block text-sm font-medium text-gray-400 mb-1">Statut</label>
                            <select name="status" id="status" class="form-select <?php echo (!empty($status_err)) ? 'border-red-500' : ''; ?>" required>
                                <option value="En cours" <?php echo ($status == "En cours") ? 'selected' : ''; ?>>En cours</option>
                                <option value="Traitée" <?php echo ($status == "Traitée") ? 'selected' : ''; ?>>Traitée</option>
                                <option value="Classée sans suite" <?php echo ($status == "Classée sans suite") ? 'selected' : ''; ?>>Classée sans suite</option>
                            </select>
                            <span class="text-red-500 text-xs mt-1"><?php echo $status_err; ?></span>
                        </div>
                        
                        <div>
                            <label for="officier_id" class="block text-sm font-medium text-gray-400 mb-1">Agent responsable</label>
                            <select name="officier_id" id="officier_id" class="form-select">
                                <option value="">-- Sélectionner un agent --</option>
                                <?php foreach($agents as $agent): ?>
                                <option value="<?php echo $agent['id']; ?>" <?php echo ($officier_id == $agent['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($agent['grade'] . ' ' . $agent['prenom'] . ' ' . $agent['nom']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-400 mb-1">Citoyen concerné</label>
                            
                            <div id="citoyen-search-container" class="mb-4">
                                <div class="relative">
                                    <input type="text" id="citoyen-search" class="form-input" placeholder="Rechercher un citoyen..." autocomplete="off">
                                    <input type="hidden" name="citoyen_id" id="citoyen_id" value="<?php echo $citoyen_id; ?>">
                                    
                                    <div id="selected-citoyen" class="mt-2 <?php echo ($citoyen_info) ? '' : 'hidden'; ?> bg-gray-700 p-3 rounded-md">
                                        <div class="flex justify-between items-center">
                                            <div>
                                                <div id="selected-citoyen-name" class="font-medium">
                                                    <?php echo ($citoyen_info) ? htmlspecialchars($citoyen_info['prenom'] . ' ' . $citoyen_info['nom']) : ''; ?>
                                                </div>
                                                <div id="selected-citoyen-info" class="text-sm text-gray-400">
                                                    <?php 
                                                    if($citoyen_info) {
                                                        $details = [];
                                                        if(!empty($citoyen_info['date_naissance'])) {
                                                            $date = new DateTime($citoyen_info['date_naissance']);
                                                            $details[] = 'Né le ' . $date->format('d/m/Y');
                                                        }
                                                        if(!empty($citoyen_info['telephone'])) {
                                                            $details[] = 'Tél: ' . $citoyen_info['telephone'];
                                                        }
                                                        echo implode(' • ', $details);
                                                    }
                                                    ?>
                                                </div>
                                            </div>
                                            <button type="button" id="remove-citoyen" class="text-gray-400 hover:text-gray-300">
                                                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div id="citoyen-results" class="search-results mt-1 hidden">
                                    <?php foreach($citoyens as $citoyen): ?>
                                    <div class="search-item" 
                                         data-id="<?php echo $citoyen['id']; ?>"
                                         data-prenom="<?php echo htmlspecialchars($citoyen['prenom']); ?>"
                                         data-nom="<?php echo htmlspecialchars($citoyen['nom']); ?>"
                                         data-date-naissance="<?php echo htmlspecialchars($citoyen['date_naissance']); ?>"
                                         data-telephone="<?php echo htmlspecialchars($citoyen['telephone']); ?>">
                                        <div class="font-medium"><?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?></div>
                                        <div class="text-sm text-gray-400">
                                            <?php 
                                            $details = [];
                                            if(!empty($citoyen['date_naissance'])) {
                                                $date = new DateTime($citoyen['date_naissance']);
                                                $details[] = 'Né le ' . $date->format('d/m/Y');
                                            }
                                            if(!empty($citoyen['telephone'])) {
                                                $details[] = 'Tél: ' . $citoyen['telephone'];
                                            }
                                            echo implode(' • ', $details);
                                            ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    <div id="no-results" class="p-4 text-center text-gray-400 hidden">Aucun résultat trouvé</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-8 flex justify-end space-x-3">
                        <a href="details.php?id=<?php echo $id; ?>" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md">Annuler</a>
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Enregistrer les modifications</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter une classe active au lien de navigation correspondant
            const currentPage = 'plaintes';
            const navLinks = document.querySelectorAll('.nav-link');
            
            navLinks.forEach(link => {
                if (link.dataset.page === currentPage) {
                    link.classList.add('active');
                }
            });
            
            // Gestion de la recherche de citoyens
            const citoyenSearch = document.getElementById('citoyen-search');
            const citoyenResults = document.getElementById('citoyen-results');
            const citoyenIdInput = document.getElementById('citoyen_id');
            const selectedCitoyen = document.getElementById('selected-citoyen');
            const selectedCitoyenName = document.getElementById('selected-citoyen-name');
            const selectedCitoyenInfo = document.getElementById('selected-citoyen-info');
            const removeCitoyen = document.getElementById('remove-citoyen');
            const noResults = document.getElementById('no-results');
            const searchItems = document.querySelectorAll('.search-item');
            
            // Fonction pour filtrer les citoyens
            function filterCitoyens() {
                const query = citoyenSearch.value.toLowerCase();
                let hasResults = false;
                
                searchItems.forEach(item => {
                    const fullName = (item.dataset.prenom + ' ' + item.dataset.nom).toLowerCase();
                    
                    if (fullName.includes(query)) {
                        item.classList.remove('hidden');
                        hasResults = true;
                    } else {
                        item.classList.add('hidden');
                    }
                });
                
                if (hasResults) {
                    noResults.classList.add('hidden');
                } else {
                    noResults.classList.remove('hidden');
                }
                
                return hasResults;
            }
            
            // Afficher les résultats lors de la saisie
            citoyenSearch.addEventListener('input', function() {
                if (this.value.length > 0) {
                    citoyenResults.classList.remove('hidden');
                    filterCitoyens();
                } else {
                    citoyenResults.classList.add('hidden');
                }
            });
            
            // Afficher les résultats lors du focus
            citoyenSearch.addEventListener('focus', function() {
                if (this.value.length > 0) {
                    citoyenResults.classList.remove('hidden');
                    filterCitoyens();
                }
            });
            
            // Masquer les résultats lors de la perte de focus (avec délai pour permettre la sélection)
            citoyenSearch.addEventListener('blur', function() {
                setTimeout(() => {
                    citoyenResults.classList.add('hidden');
                }, 200);
            });
            
            // Sélectionner un citoyen
            searchItems.forEach(item => {
                item.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const prenom = this.dataset.prenom;
                    const nom = this.dataset.nom;
                    const dateNaissance = this.dataset.dateNaissance;
                    const telephone = this.dataset.telephone;
                    
                    citoyenIdInput.value = id;
                    selectedCitoyenName.textContent = `${prenom} ${nom}`;
                    
                    // Construire les informations supplémentaires
                    const details = [];
                    if (dateNaissance) {
                        const date = new Date(dateNaissance);
                        const formattedDate = date.toLocaleDateString('fr-FR');
                        details.push(`Né le ${formattedDate}`);
                    }
                    if (telephone) {
                        details.push(`Tél: ${telephone}`);
                    }
                    selectedCitoyenInfo.textContent = details.join(' • ');
                    
                    selectedCitoyen.classList.remove('hidden');
                    citoyenResults.classList.add('hidden');
                    citoyenSearch.value = '';
                });
            });
            
            // Supprimer le citoyen sélectionné
            removeCitoyen.addEventListener('click', function() {
                citoyenIdInput.value = '';
                selectedCitoyen.classList.add('hidden');
                selectedCitoyenName.textContent = '';
                selectedCitoyenInfo.textContent = '';
            });
        });
    </script>
</body>
</html> 