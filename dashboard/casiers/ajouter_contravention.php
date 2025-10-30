<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: /login.php');
    exit;
}

// Inclusion du fichier de connexion à la base de données
require_once '../../config/db.php';

// Vérifier si un ID de casier est fourni
if (!isset($_GET['casier_id']) || empty($_GET['casier_id'])) {
    header('Location: index.php');
    exit;
}

$casier_id = intval($_GET['casier_id']);
$message = '';
$error = '';

// Récupérer les informations du casier et du citoyen
$stmt = $mysqli->prepare("
    SELECT c.*, ci.prenom, ci.nom, ci.date_naissance, ci.telephone, ci.photo_identite
    FROM casiers c
    JOIN citoyens ci ON c.citoyen_id = ci.id
    WHERE c.id = ?
");
$stmt->bind_param("i", $casier_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: index.php');
    exit;
}

$casier = $result->fetch_assoc();

// Récupérer la liste des agents pour l'association
$agents = [];
$stmt = $mysqli->prepare("SELECT id, prenom, nom, matricule, grade FROM agents WHERE status = 1 ORDER BY nom, prenom");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $agents[] = $row;
}

// Récupérer la liste des rapports pour l'association
$rapports = [];
$stmt = $mysqli->prepare("
    SELECT r.id, r.titre, r.date_creation, a.prenom, a.nom
    FROM rapports r
    LEFT JOIN agents a ON r.officier_id = a.id
    ORDER BY r.date_creation DESC
    LIMIT 50
");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $rapports[] = $row;
}

// Récupérer la liste des véhicules pour l'association
$vehicules = [];
$stmt = $mysqli->prepare("
    SELECT v.id, v.plaque, v.modele, v.couleur, c.prenom, c.nom
    FROM vehicules v
    LEFT JOIN citoyens c ON v.proprietaire_id = c.id
    ORDER BY v.plaque
    LIMIT 50
");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $vehicules[] = $row;
}

// Récupérer la liste des armes pour l'association
$armes = [];
$stmt = $mysqli->prepare("
    SELECT a.id, a.arme, a.immatriculation, c.prenom, c.nom
    FROM armes a
    LEFT JOIN citoyens c ON a.proprietaire_id = c.id
    ORDER BY a.immatriculation
    LIMIT 50
");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $armes[] = $row;
}

// Traitement du formulaire d'ajout de contravention
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $infractions = trim($_POST['infractions']);
    $montant_amende = !empty($_POST['montant_amende']) ? intval($_POST['montant_amende']) : 0;
    $duree_gav = !empty($_POST['duree_gav']) ? intval($_POST['duree_gav']) : 0;
    $demande_avocat = isset($_POST['demande_avocat']) ? 1 : 0;
    $statut_paiement = intval($_POST['statut_paiement']);
    $notes = trim($_POST['notes']);
    
    // Validation des données
    if (empty($infractions)) {
        $error = "Veuillez spécifier les infractions.";
    } else {
        // Insérer la contravention
        $stmt = $mysqli->prepare("
            INSERT INTO contraventions (
                casier_id, infractions, montant_amende, duree_gav, 
                demande_avocat, statut_paiement, notes, date_enregistrement
            ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param(
            "isiiiss", 
            $casier_id, $infractions, $montant_amende, $duree_gav, 
            $demande_avocat, $statut_paiement, $notes
        );
        
        if ($stmt->execute()) {
            $contravention_id = $mysqli->insert_id;
            
            // Associer les agents
            if (isset($_POST['agents']) && is_array($_POST['agents'])) {
                $stmt = $mysqli->prepare("INSERT INTO contravention_agents (contravention_id, agent_id) VALUES (?, ?)");
                foreach ($_POST['agents'] as $agent_id) {
                    $stmt->bind_param("ii", $contravention_id, $agent_id);
                    $stmt->execute();
                }
            }
            
            // Associer les rapports
            if (isset($_POST['rapports']) && is_array($_POST['rapports'])) {
                $stmt = $mysqli->prepare("INSERT INTO contravention_rapports (contravention_id, rapport_id) VALUES (?, ?)");
                foreach ($_POST['rapports'] as $rapport_id) {
                    $stmt->bind_param("ii", $contravention_id, $rapport_id);
                    $stmt->execute();
                }
            }
            
            // Associer les véhicules
            if (isset($_POST['vehicules']) && is_array($_POST['vehicules'])) {
                $stmt = $mysqli->prepare("INSERT INTO contravention_vehicules (contravention_id, vehicule_id) VALUES (?, ?)");
                foreach ($_POST['vehicules'] as $vehicule_id) {
                    $stmt->bind_param("ii", $contravention_id, $vehicule_id);
                    $stmt->execute();
                }
            }
            
            // Associer les armes
            if (isset($_POST['armes']) && is_array($_POST['armes'])) {
                $stmt = $mysqli->prepare("INSERT INTO contravention_armes (contravention_id, arme_id) VALUES (?, ?)");
                foreach ($_POST['armes'] as $arme_id) {
                    $stmt->bind_param("ii", $contravention_id, $arme_id);
                    $stmt->execute();
                }
            }
            
            // Traitement des photos
            if (isset($_FILES['photos']) && is_array($_FILES['photos']['name'])) {
                $upload_dir = '../../uploads/contraventions/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $stmt = $mysqli->prepare("INSERT INTO contravention_photos (contravention_id, chemin_photo, date_ajout) VALUES (?, ?, NOW())");
                
                for ($i = 0; $i < count($_FILES['photos']['name']); $i++) {
                    if ($_FILES['photos']['error'][$i] === UPLOAD_ERR_OK) {
                        $tmp_name = $_FILES['photos']['tmp_name'][$i];
                        $name = basename($_FILES['photos']['name'][$i]);
                        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                        
                        // Vérifier l'extension
                        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                        if (in_array($extension, $allowed_extensions)) {
                            // Générer un nom unique
                            $new_name = uniqid() . '.' . $extension;
                            $destination = $upload_dir . $new_name;
                            
                            if (move_uploaded_file($tmp_name, $destination)) {
                                $chemin_photo = 'uploads/contraventions/' . $new_name;
                                $stmt->bind_param("is", $contravention_id, $chemin_photo);
                                $stmt->execute();
                            }
                        }
                    }
                }
            }
            
            // Journaliser l'action
            if (isset($_SESSION['agent_id'])) {
                $stmt = $mysqli->prepare("INSERT INTO logs (agent_id, action, description, date_creation) VALUES (?, ?, ?, NOW())");
                $action = "Ajout";
                $description = "Ajout d'une contravention au casier de " . $casier['prenom'] . ' ' . $casier['nom'];
                $stmt->bind_param("iss", $_SESSION['agent_id'], $action, $description);
                $stmt->execute();
            }
            
            // Rediriger vers la page de détails de la contravention
            header('Location: contravention_details.php?id=' . $contravention_id);
            exit;
        } else {
            $error = "Erreur lors de l'ajout de la contravention : " . $mysqli->error;
        }
    }
}

// Fonction pour formater la date de naissance
function formatDateNaissance($date) {
    if (empty($date)) return "Non renseignée";
    return date('d/m/Y', strtotime($date));
}

// Fonction pour obtenir l'âge à partir de la date de naissance
function getAge($date_naissance) {
    if (empty($date_naissance)) return "?";
    $date = new DateTime($date_naissance);
    $now = new DateTime();
    $interval = $now->diff($date);
    return $interval->y;
}

// Fonction pour obtenir les initiales d'une personne
function getInitiales($prenom, $nom) {
    $initiales = "";
    if (!empty($prenom)) $initiales .= strtoupper(substr($prenom, 0, 1));
    if (!empty($nom)) $initiales .= strtoupper(substr($nom, 0, 1));
    return $initiales;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter une Contravention - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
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
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        /* Style pour Select2 */
        .select2-container--default .select2-selection--multiple {
            background-color: #374151;
            border: 1px solid #4b5563;
            color: #f3f4f6;
        }
        
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #4b5563;
            border: 1px solid #6b7280;
            color: #f3f4f6;
        }
        
        .select2-dropdown {
            background-color: #374151;
            border: 1px solid #4b5563;
        }
        
        .select2-container--default .select2-results__option {
            color: #f3f4f6;
        }
        
        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background-color: #2563eb;
            color: #f3f4f6;
        }
        
        .select2-container--default .select2-results__option[aria-selected=true] {
            background-color: #4b5563;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include '../../includes/navbar.php'; ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Ajouter une Contravention</h1>
            <a href="details.php?id=<?php echo $casier_id; ?>" class="px-4 py-2 bg-gray-700 text-white rounded-md hover:bg-gray-600">
                <i class="fas fa-arrow-left mr-2"></i>Retour au casier
            </a>
        </div>

        <?php if (!empty($message)): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 alert" role="alert">
                <p><?php echo $message; ?></p>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 alert" role="alert">
                <p><?php echo $error; ?></p>
            </div>
        <?php endif; ?>

        <!-- Informations du citoyen -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold text-white mb-4">Informations du citoyen</h2>
            
            <div class="flex items-start">
                <?php if (!empty($casier['photo_identite'])): ?>
                    <img src="/<?php echo htmlspecialchars($casier['photo_identite']); ?>" alt="Photo d'identité" class="w-24 h-24 rounded-full object-cover mr-6">
                <?php else: ?>
                    <div class="w-24 h-24 rounded-full bg-gray-600 flex items-center justify-center mr-6">
                        <span class="text-2xl font-semibold text-gray-300">
                            <?php echo getInitiales($casier['prenom'], $casier['nom']); ?>
                        </span>
                    </div>
                <?php endif; ?>
                
                <div>
                    <h3 class="text-lg font-semibold text-white">
                        <?php echo htmlspecialchars($casier['prenom'] . ' ' . $casier['nom']); ?>
                    </h3>
                    <p class="text-sm text-gray-300 mt-1">
                        <i class="fas fa-birthday-cake mr-1"></i> 
                        <?php echo formatDateNaissance($casier['date_naissance']); ?> 
                        (<?php echo getAge($casier['date_naissance']); ?> ans)
                    </p>
                    <?php if (!empty($casier['telephone'])): ?>
                        <p class="text-sm text-gray-300 mt-1">
                            <i class="fas fa-phone mr-1"></i> 
                            <?php echo htmlspecialchars($casier['telephone']); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Formulaire d'ajout de contravention -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6">
            <h2 class="text-xl font-semibold text-white mb-4">Nouvelle contravention</h2>
            
            <form action="ajouter_contravention.php?casier_id=<?php echo $casier_id; ?>" method="POST" enctype="multipart/form-data">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Infractions -->
                    <div class="md:col-span-2">
                        <label for="infractions" class="block text-sm font-medium text-gray-300 mb-1">Infractions*</label>
                        <textarea id="infractions" name="infractions" rows="3" required
                                  class="w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white"
                                  placeholder="Décrivez les infractions commises..."><?php echo isset($_POST['infractions']) ? htmlspecialchars($_POST['infractions']) : ''; ?></textarea>
                    </div>
                    
                    <!-- Montant de l'amende -->
                    <div>
                        <label for="montant_amende" class="block text-sm font-medium text-gray-300 mb-1">Montant de l'amende ($)</label>
                        <input type="number" id="montant_amende" name="montant_amende" min="0" step="1" 
                               value="<?php echo isset($_POST['montant_amende']) ? intval($_POST['montant_amende']) : '0'; ?>"
                               class="w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white">
                    </div>
                    
                    <!-- Durée de GAV -->
                    <div>
                        <label for="duree_gav" class="block text-sm font-medium text-gray-300 mb-1">Durée de garde à vue (minutes)</label>
                        <input type="number" id="duree_gav" name="duree_gav" min="0" step="1" 
                               value="<?php echo isset($_POST['duree_gav']) ? intval($_POST['duree_gav']) : '0'; ?>"
                               class="w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white">
                    </div>
                    
                    <!-- Statut de paiement -->
                    <div>
                        <label for="statut_paiement" class="block text-sm font-medium text-gray-300 mb-1">Statut de paiement</label>
                        <select id="statut_paiement" name="statut_paiement" 
                                class="w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white">
                            <option value="0" <?php echo (isset($_POST['statut_paiement']) && $_POST['statut_paiement'] == '0') ? 'selected' : ''; ?>>Non distribué</option>
                            <option value="1" <?php echo (isset($_POST['statut_paiement']) && $_POST['statut_paiement'] == '1') ? 'selected' : ''; ?>>En attente</option>
                            <option value="2" <?php echo (isset($_POST['statut_paiement']) && $_POST['statut_paiement'] == '2') ? 'selected' : ''; ?>>Payé</option>
                        </select>
                    </div>
                    
                    <!-- Demande d'avocat -->
                    <div class="flex items-center">
                        <input type="checkbox" id="demande_avocat" name="demande_avocat" value="1" 
                               <?php echo (isset($_POST['demande_avocat']) && $_POST['demande_avocat'] == '1') ? 'checked' : ''; ?>
                               class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-600 rounded">
                        <label for="demande_avocat" class="ml-2 block text-sm text-gray-300">
                            Demande d'avocat
                        </label>
                    </div>
                    
                    <!-- Agents impliqués -->
                    <div class="md:col-span-2">
                        <label for="agents" class="block text-sm font-medium text-gray-300 mb-1">Agents impliqués</label>
                        <select id="agents" name="agents[]" multiple 
                                class="select2 w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white">
                            <?php foreach ($agents as $agent): ?>
                                <option value="<?php echo $agent['id']; ?>">
                                    <?php echo htmlspecialchars($agent['grade'] . ' ' . $agent['prenom'] . ' ' . $agent['nom'] . ' (' . $agent['matricule'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Rapports associés -->
                    <div class="md:col-span-2">
                        <label for="rapports" class="block text-sm font-medium text-gray-300 mb-1">Rapports associés</label>
                        <select id="rapports" name="rapports[]" multiple 
                                class="select2 w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white">
                            <?php foreach ($rapports as $rapport): ?>
                                <option value="<?php echo $rapport['id']; ?>">
                                    <?php echo htmlspecialchars($rapport['titre'] . ' - ' . date('d/m/Y', strtotime($rapport['date_creation'])) . ' - ' . $rapport['prenom'] . ' ' . $rapport['nom']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Véhicules impliqués -->
                    <div class="md:col-span-2">
                        <label for="vehicules" class="block text-sm font-medium text-gray-300 mb-1">Véhicules impliqués</label>
                        <select id="vehicules" name="vehicules[]" multiple 
                                class="select2 w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white">
                            <?php foreach ($vehicules as $vehicule): ?>
                                <option value="<?php echo $vehicule['id']; ?>">
                                    <?php echo htmlspecialchars($vehicule['plaque'] . ' - ' . $vehicule['modele'] . ' ' . $vehicule['couleur'] . 
                                        (!empty($vehicule['prenom']) ? ' - ' . $vehicule['prenom'] . ' ' . $vehicule['nom'] : '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Armes impliquées -->
                    <div class="md:col-span-2">
                        <label for="armes" class="block text-sm font-medium text-gray-300 mb-1">Armes impliquées</label>
                        <select id="armes" name="armes[]" multiple 
                                class="select2 w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white">
                            <?php foreach ($armes as $arme): ?>
                                <option value="<?php echo $arme['id']; ?>">
                                    <?php echo htmlspecialchars($arme['arme'] . ' - ' . $arme['immatriculation'] . 
                                        (!empty($arme['prenom']) ? ' - ' . $arme['prenom'] . ' ' . $arme['nom'] : '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Photos -->
                    <div class="md:col-span-2">
                        <label for="photos" class="block text-sm font-medium text-gray-300 mb-1">Photos (JPG, PNG, GIF)</label>
                        <input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/gif" 
                               class="w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white">
                    </div>
                    
                    <!-- Notes -->
                    <div class="md:col-span-2">
                        <label for="notes" class="block text-sm font-medium text-gray-300 mb-1">Notes</label>
                        <textarea id="notes" name="notes" rows="4"
                                  class="w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white"
                                  placeholder="Notes supplémentaires..."><?php echo isset($_POST['notes']) ? htmlspecialchars($_POST['notes']) : ''; ?></textarea>
                    </div>
                </div>
                
                <div class="flex justify-end mt-6">
                    <a href="details.php?id=<?php echo $casier_id; ?>" class="px-4 py-2 bg-gray-700 text-white rounded-md hover:bg-gray-600 mr-2">
                        Annuler
                    </a>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                        <i class="fas fa-plus-circle mr-2"></i>Ajouter la contravention
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(document).ready(function() {
            // Initialisation de Select2
            $('.select2').select2({
                placeholder: "Sélectionnez...",
                allowClear: true,
                width: '100%'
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
        });
    </script>
</body>
</html> 