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
$titre = $description = "";
$citoyen_id = $officier_id = 0;
$status = "En cours";
$titre_err = $description_err = $citoyen_err = "";

// Liste des citoyens pour le formulaire
$citoyens = [];
$sql = "SELECT id, prenom, nom, date_naissance, telephone FROM citoyens ORDER BY prenom, nom LIMIT 100";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $citoyens[] = $row;
    }
    $result->free();
}

// Traitement du formulaire lors de la soumission
if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Validation du titre
    if(empty(trim($_POST["titre"]))){
        $titre_err = "Veuillez entrer un titre pour la plainte.";
    } elseif(strlen(trim($_POST["titre"])) > 100){
        $titre_err = "Le titre ne peut pas dépasser 100 caractères.";
    } else{
        $titre = trim($_POST["titre"]);
    }
    
    // Validation de la description
    if(empty(trim($_POST["description"]))){
        $description_err = "Veuillez entrer une description pour la plainte.";
    } else{
        $description = trim($_POST["description"]);
    }
    
    // Validation du citoyen
    if(empty($_POST["citoyen_id"])){
        $citoyen_err = "Veuillez sélectionner un citoyen.";
    } else{
        $citoyen_id = $_POST["citoyen_id"];
    }
    
    // Récupération de l'officier (agent connecté)
    $officier_id = $_SESSION["id"];
    
    // Si pas d'erreurs, insertion dans la base de données
    if(empty($titre_err) && empty($description_err) && empty($citoyen_err)){
        $sql = "INSERT INTO plaintes (titre, description, citoyen_id, officier_id, status) VALUES (?, ?, ?, ?, ?)";
        
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("ssiis", $titre, $description, $citoyen_id, $officier_id, $status);
            
            if($stmt->execute()){
                // Enregistrement de l'action dans les logs
                $plainte_id = $mysqli->insert_id;
                $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, 'Ajout plainte', ?, ?)";
                if($log_stmt = $mysqli->prepare($log_sql)){
                    $log_description = "Ajout d'une nouvelle plainte (ID: " . $plainte_id . ")";
                    $log_stmt->bind_param("iss", $_SESSION["id"], $log_description, $_SERVER['REMOTE_ADDR']);
                    $log_stmt->execute();
                    $log_stmt->close();
                }
                
                // Redirection vers la page d'index avec un message de succès
                header("location: index.php?success=1");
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
    <title>Ajouter une plainte - MDT</title>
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
        
        .form-input {
            width: 100%;
            padding: 0.75rem;
            background-color: #374151;
            border: 1px solid #4b5563;
            border-radius: 0.375rem;
            color: #f3f4f6;
            transition: border-color 0.2s;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-input.error {
            border-color: #ef4444;
        }
        
        .form-select {
            width: 100%;
            padding: 0.75rem;
            background-color: #374151;
            border: 1px solid #4b5563;
            border-radius: 0.375rem;
            color: #f3f4f6;
            transition: border-color 0.2s;
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%239ca3af' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.5rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
        }
        
        .form-select:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-select.error {
            border-color: #ef4444;
        }
        
        .form-textarea {
            width: 100%;
            padding: 0.75rem;
            background-color: #374151;
            border: 1px solid #4b5563;
            border-radius: 0.375rem;
            color: #f3f4f6;
            transition: border-color 0.2s;
            min-height: 10rem;
            resize: vertical;
        }
        
        .form-textarea:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-textarea.error {
            border-color: #ef4444;
        }
        
        .search-results {
            position: absolute;
            width: 100%;
            max-height: 300px;
            overflow-y: auto;
            background-color: #374151;
            border: 1px solid #4b5563;
            border-radius: 0.375rem;
            z-index: 10;
            margin-top: 2px;
            display: block;
        }
        
        .search-result-item {
            padding: 0.75rem;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        
        .search-result-item:hover {
            background-color: #4b5563;
        }
        
        .search-result-item:not(:last-child) {
            border-bottom: 1px solid #4b5563;
        }
        
        .selected-citoyen {
            display: flex;
            align-items: center;
            padding: 0.5rem 0.75rem;
            background-color: rgba(59, 130, 246, 0.1);
            border: 1px solid rgba(59, 130, 246, 0.2);
            border-radius: 0.375rem;
            margin-top: 0.5rem;
        }
        
        .selected-citoyen-info {
            flex-grow: 1;
        }
        
        .selected-citoyen-remove {
            color: #ef4444;
            cursor: pointer;
            padding: 0.25rem;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Ajouter une plainte</h1>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md">Retour à la liste</a>
        </div>
        
        <div class="bg-gray-800 rounded-md overflow-hidden mb-6">
            <div class="p-6">
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" class="space-y-6" id="plainte-form">
                    <div>
                        <label for="titre" class="block text-sm font-medium text-gray-300 mb-1">Titre de la plainte <span class="text-red-500">*</span></label>
                        <input type="text" name="titre" id="titre" class="form-input <?php echo (!empty($titre_err)) ? 'error' : ''; ?>" value="<?php echo htmlspecialchars($titre); ?>" maxlength="100" required>
                        <?php if(!empty($titre_err)): ?>
                        <p class="mt-1 text-sm text-red-500"><?php echo $titre_err; ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div>
                        <label for="citoyen_search" class="block text-sm font-medium text-gray-300 mb-1">Rechercher un citoyen <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <input type="text" id="citoyen_search" class="form-input <?php echo (!empty($citoyen_err)) ? 'error' : ''; ?>" placeholder="Rechercher par nom ou prénom..." autocomplete="off">
                            <div id="search_results" class="search-results">
                                <?php 
                                // Afficher tous les citoyens
                                foreach($citoyens as $citoyen): 
                                ?>
                                <div class="search-result-item" data-id="<?php echo $citoyen['id']; ?>" data-nom="<?php echo htmlspecialchars($citoyen['nom']); ?>" data-prenom="<?php echo htmlspecialchars($citoyen['prenom']); ?>" data-naissance="<?php echo htmlspecialchars($citoyen['date_naissance']); ?>" data-tel="<?php echo htmlspecialchars($citoyen['telephone']); ?>">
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
                                <?php 
                                endforeach; 
                                ?>
                            </div>
                        </div>
                        
                        <div id="selected_citoyen_container" class="mt-2" style="display: none;">
                            <div class="selected-citoyen">
                                <div class="selected-citoyen-info">
                                    <span id="selected_citoyen_name" class="font-medium"></span>
                                    <span id="selected_citoyen_details" class="text-sm text-gray-400 block"></span>
                                </div>
                                <div class="selected-citoyen-remove" onclick="removeCitoyen()">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </div>
                            </div>
                        </div>
                        
                        <input type="hidden" name="citoyen_id" id="citoyen_id" value="<?php echo $citoyen_id; ?>">
                        
                        <?php if(!empty($citoyen_err)): ?>
                        <p class="mt-1 text-sm text-red-500"><?php echo $citoyen_err; ?></p>
                        <?php endif; ?>
                        <p class="mt-1 text-xs text-gray-400">Si le citoyen n'est pas trouvé, veuillez d'abord l'ajouter dans la section Citoyens.</p>
                    </div>
                    
                    <div>
                        <label for="description" class="block text-sm font-medium text-gray-300 mb-1">Description de la plainte <span class="text-red-500">*</span></label>
                        <textarea name="description" id="description" class="form-textarea <?php echo (!empty($description_err)) ? 'error' : ''; ?>" required><?php echo htmlspecialchars($description); ?></textarea>
                        <?php if(!empty($description_err)): ?>
                        <p class="mt-1 text-sm text-red-500"><?php echo $description_err; ?></p>
                        <?php endif; ?>
                        <p class="mt-1 text-xs text-gray-400">Décrivez en détail la plainte, incluant les faits, les dates et les lieux concernés.</p>
                    </div>
                    
                    <div class="pt-4 border-t border-gray-700">
                        <div class="flex justify-end space-x-4">
                            <a href="index.php" class="px-4 py-2 bg-gray-600 hover:bg-gray-700 text-white rounded-md">Annuler</a>
                            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-md">Enregistrer la plainte</button>
                        </div>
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
            
            // Système de recherche de citoyens
            const searchInput = document.getElementById('citoyen_search');
            const searchResults = document.getElementById('search_results');
            const selectedCitoyenContainer = document.getElementById('selected_citoyen_container');
            const selectedCitoyenName = document.getElementById('selected_citoyen_name');
            const selectedCitoyenDetails = document.getElementById('selected_citoyen_details');
            const citoyenIdInput = document.getElementById('citoyen_id');
            const form = document.getElementById('plainte-form');
            
            // Récupérer tous les citoyens disponibles
            const allCitoyens = [];
            document.querySelectorAll('.search-result-item').forEach(item => {
                allCitoyens.push({
                    element: item,
                    id: item.dataset.id,
                    nom: item.dataset.nom,
                    prenom: item.dataset.prenom,
                    date_naissance: item.dataset.naissance,
                    telephone: item.dataset.tel,
                    fullName: (item.dataset.prenom + ' ' + item.dataset.nom).toLowerCase()
                });
                
                // Ajouter l'événement de clic pour chaque élément
                item.addEventListener('click', function() {
                    const citoyen = {
                        id: this.dataset.id,
                        nom: this.dataset.nom,
                        prenom: this.dataset.prenom,
                        date_naissance: this.dataset.naissance,
                        telephone: this.dataset.tel
                    };
                    selectCitoyen(citoyen);
                    searchInput.value = '';
                    filterCitoyens(''); // Réinitialiser la liste
                });
            });
            
            // Vérifier si un citoyen est déjà sélectionné (en cas d'erreur de formulaire)
            if (citoyenIdInput.value && citoyenIdInput.value !== '0') {
                const selectedCitoyen = allCitoyens.find(c => c.id === citoyenIdInput.value);
                if (selectedCitoyen) {
                    selectCitoyen({
                        id: selectedCitoyen.id,
                        nom: selectedCitoyen.nom,
                        prenom: selectedCitoyen.prenom,
                        date_naissance: selectedCitoyen.date_naissance,
                        telephone: selectedCitoyen.telephone
                    });
                }
            }
            
            // Gestionnaire d'événement pour la recherche
            searchInput.addEventListener('input', function() {
                const query = this.value.trim().toLowerCase();
                filterCitoyens(query);
            });
            
            // Fonction pour filtrer les citoyens
            function filterCitoyens(query) {
                let visibleCount = 0;
                
                allCitoyens.forEach(citoyen => {
                    if (query === '' || citoyen.fullName.includes(query)) {
                        citoyen.element.style.display = 'block';
                        visibleCount++;
                    } else {
                        citoyen.element.style.display = 'none';
                    }
                });
                
                // Afficher un message si aucun résultat
                if (visibleCount === 0 && query !== '') {
                    if (!document.getElementById('no-results')) {
                        const noResults = document.createElement('div');
                        noResults.id = 'no-results';
                        noResults.className = 'search-result-item text-gray-400';
                        noResults.textContent = 'Aucun citoyen trouvé';
                        searchResults.appendChild(noResults);
                    }
                } else {
                    const noResults = document.getElementById('no-results');
                    if (noResults) {
                        noResults.remove();
                    }
                }
            }
            
            // Fonction pour sélectionner un citoyen
            function selectCitoyen(citoyen) {
                citoyenIdInput.value = citoyen.id;
                selectedCitoyenName.textContent = `${citoyen.prenom} ${citoyen.nom}`;
                
                const details = [];
                if (citoyen.date_naissance) {
                    details.push(`Né le ${formatDate(citoyen.date_naissance)}`);
                }
                if (citoyen.telephone) {
                    details.push(`Tél: ${citoyen.telephone}`);
                }
                
                selectedCitoyenDetails.textContent = details.join(' • ');
                selectedCitoyenContainer.style.display = 'block';
                searchResults.style.display = 'none';
            }
            
            // Fonction pour formater une date
            function formatDate(dateString) {
                if (!dateString) return '';
                const date = new Date(dateString);
                return date.toLocaleDateString('fr-FR');
            }
            
            // Validation du formulaire avant soumission
            form.addEventListener('submit', function(e) {
                if (!citoyenIdInput.value || citoyenIdInput.value === '0') {
                    e.preventDefault();
                    alert('Veuillez sélectionner un citoyen pour la plainte.');
                    return false;
                }
            });
            
            // Afficher à nouveau les résultats quand on clique sur le champ de recherche
            searchInput.addEventListener('focus', function() {
                if (selectedCitoyenContainer.style.display !== 'block') {
                    searchResults.style.display = 'block';
                }
            });
            
            // Cacher les résultats quand on clique ailleurs
            document.addEventListener('click', function(e) {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                    searchResults.style.display = 'none';
                }
            });
        });
        
        // Fonction pour supprimer le citoyen sélectionné
        function removeCitoyen() {
            document.getElementById('citoyen_id').value = '';
            document.getElementById('selected_citoyen_container').style.display = 'none';
            document.getElementById('search_results').style.display = 'block';
        }
    </script>
</body>
</html> 