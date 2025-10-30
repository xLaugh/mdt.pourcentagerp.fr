<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: /login.php');
    exit;
}

// Vérifier les droits (minimum Sergent 1)
$grades_autorises = ["Sergent 1", "Sergent 2", "Lieutenant", "Shérif Adjoint", "Shérif"];
if (!in_array($_SESSION["grade"], $grades_autorises)) {
    header('Location: index.php');
    exit;
}

// Inclusion du fichier de connexion à la base de données
require_once '../../config/db.php';

// Vérifier si un ID de contravention est fourni
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$contravention_id = intval($_GET['id']);
$message = '';
$error = '';

// Récupérer les informations de la contravention
$stmt = $mysqli->prepare("
    SELECT co.*, ca.citoyen_id, ca.id AS casier_id, ci.prenom, ci.nom
    FROM contraventions co
    JOIN casiers ca ON co.casier_id = ca.id
    JOIN citoyens ci ON ca.citoyen_id = ci.id
    WHERE co.id = ?
");
$stmt->bind_param("i", $contravention_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: index.php');
    exit;
}

$contravention = $result->fetch_assoc();
$casier_id = $contravention['casier_id'];

// Récupérer les agents déjà associés
$agents_associes = [];
$stmt = $mysqli->prepare("SELECT agent_id FROM contravention_agents WHERE contravention_id = ?");
$stmt->bind_param("i", $contravention_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $agents_associes[] = $row['agent_id'];
}

// Récupérer la liste des agents actifs
$agents = [];
$stmt = $mysqli->prepare("SELECT id, prenom, nom, matricule, grade FROM agents WHERE status = 1 ORDER BY nom, prenom");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $agents[] = $row;
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $infractions = trim($_POST['infractions']);
    $montant_amende = floatval($_POST['montant_amende']);
    $duree_gav = intval($_POST['duree_gav']);
    $demande_avocat = isset($_POST['demande_avocat']) ? 1 : 0;
    $statut_paiement = intval($_POST['statut_paiement']);
    $notes = trim($_POST['notes']);
    $agents_selectionnes = isset($_POST['agents']) ? $_POST['agents'] : [];

    // Validation
    if (empty($infractions)) {
        $error = "Les infractions sont obligatoires.";
    } else {
        // Mettre à jour la contravention
        $stmt = $mysqli->prepare("
            UPDATE contraventions 
            SET infractions = ?, montant_amende = ?, duree_gav = ?, demande_avocat = ?, statut_paiement = ?, notes = ?
            WHERE id = ?
        ");
        $stmt->bind_param("sdiiiis", $infractions, $montant_amende, $duree_gav, $demande_avocat, $statut_paiement, $notes, $contravention_id);
        
        if ($stmt->execute()) {
            // Supprimer les anciennes associations d'agents
            $stmt = $mysqli->prepare("DELETE FROM contravention_agents WHERE contravention_id = ?");
            $stmt->bind_param("i", $contravention_id);
            $stmt->execute();
            
            // Ajouter les nouvelles associations d'agents
            if (!empty($agents_selectionnes)) {
                $stmt = $mysqli->prepare("INSERT INTO contravention_agents (contravention_id, agent_id) VALUES (?, ?)");
                foreach ($agents_selectionnes as $agent_id) {
                    $stmt->bind_param("ii", $contravention_id, $agent_id);
                    $stmt->execute();
                }
            }
            
            // Journaliser l'action
            if (isset($_SESSION['id'])) {
                $stmt = $mysqli->prepare("INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
                $action = "Modification de contravention";
                $description = "Modification de la contravention #" . $contravention_id;
                $ip = $_SERVER['REMOTE_ADDR'];
                $stmt->bind_param("isss", $_SESSION['id'], $action, $description, $ip);
                $stmt->execute();
            }
            
            $message = "La contravention a été modifiée avec succès.";
            
            // Recharger les données mises à jour
            $stmt = $mysqli->prepare("
                SELECT co.*, ca.citoyen_id, ca.id AS casier_id, ci.prenom, ci.nom
                FROM contraventions co
                JOIN casiers ca ON co.casier_id = ca.id
                JOIN citoyens ci ON ca.citoyen_id = ci.id
                WHERE co.id = ?
            ");
            $stmt->bind_param("i", $contravention_id);
            $stmt->execute();
            $contravention = $stmt->get_result()->fetch_assoc();
            
            // Recharger les agents associés
            $agents_associes = [];
            $stmt = $mysqli->prepare("SELECT agent_id FROM contravention_agents WHERE contravention_id = ?");
            $stmt->bind_param("i", $contravention_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $agents_associes[] = $row['agent_id'];
            }
            
        } else {
            $error = "Une erreur est survenue lors de la modification de la contravention.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier la Contravention - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
    <?php include '../../includes/navbar.php'; ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Modifier la Contravention</h1>
            <div class="flex space-x-2">
                <a href="contravention_details.php?id=<?php echo $contravention_id; ?>" class="px-4 py-2 bg-gray-700 text-white rounded-md hover:bg-gray-600">
                    <i class="fas fa-arrow-left mr-2"></i>Retour aux détails
                </a>
            </div>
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
            <h2 class="text-xl font-semibold text-white mb-4">Citoyen concerné</h2>
            <p class="text-gray-300">
                <i class="fas fa-user mr-2"></i>
                <?php echo htmlspecialchars($contravention['prenom'] . ' ' . $contravention['nom']); ?>
            </p>
        </div>

        <!-- Formulaire de modification -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6">
            <h2 class="text-xl font-semibold text-white mb-6">Modifier la contravention</h2>
            
            <form method="post" action="">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Infractions -->
                    <div class="md:col-span-2">
                        <label for="infractions" class="block text-sm font-medium text-gray-300 mb-1">
                            Infractions <span class="text-red-400">*</span>
                        </label>
                        <textarea id="infractions" name="infractions" rows="4" required
                                class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                                placeholder="Décrivez les infractions commises..."><?php echo htmlspecialchars($contravention['infractions']); ?></textarea>
                    </div>

                    <!-- Montant de l'amende -->
                    <div>
                        <label for="montant_amende" class="block text-sm font-medium text-gray-300 mb-1">
                            Montant de l'amende ($)
                        </label>
                        <input type="number" id="montant_amende" name="montant_amende" min="0" step="0.01"
                               value="<?php echo $contravention['montant_amende']; ?>"
                               class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>

                    <!-- Durée de garde à vue -->
                    <div>
                        <label for="duree_gav" class="block text-sm font-medium text-gray-300 mb-1">
                            Durée de garde à vue (minutes)
                        </label>
                        <input type="number" id="duree_gav" name="duree_gav" min="0"
                               value="<?php echo $contravention['duree_gav']; ?>"
                               class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>

                    <!-- Statut de paiement -->
                    <div>
                        <label for="statut_paiement" class="block text-sm font-medium text-gray-300 mb-1">
                            Statut de paiement
                        </label>
                        <select id="statut_paiement" name="statut_paiement"
                                class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="0" <?php echo $contravention['statut_paiement'] == 0 ? 'selected' : ''; ?>>Non distribué</option>
                            <option value="1" <?php echo $contravention['statut_paiement'] == 1 ? 'selected' : ''; ?>>En attente</option>
                            <option value="2" <?php echo $contravention['statut_paiement'] == 2 ? 'selected' : ''; ?>>Payé</option>
                        </select>
                    </div>

                    <!-- Demande d'avocat -->
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-1">
                            Demande d'avocat
                        </label>
                        <div class="flex items-center">
                            <input type="checkbox" id="demande_avocat" name="demande_avocat" value="1"
                                   <?php echo $contravention['demande_avocat'] ? 'checked' : ''; ?>
                                   class="w-4 h-4 text-blue-600 bg-gray-700 border-gray-600 rounded focus:ring-blue-500">
                            <label for="demande_avocat" class="ml-2 text-sm text-gray-300">
                                Le citoyen a demandé un avocat
                            </label>
                        </div>
                    </div>

                    <!-- Agents impliqués -->
                    <div class="md:col-span-2">
                        <label for="agents" class="block text-sm font-medium text-gray-300 mb-1">
                            Agents impliqués
                        </label>
                        <select id="agents" name="agents[]" multiple
                                class="w-full bg-gray-700 border border-gray-600 rounded-md text-white">
                            <?php foreach ($agents as $agent): ?>
                                <option value="<?php echo $agent['id']; ?>" 
                                        <?php echo in_array($agent['id'], $agents_associes) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($agent['grade'] . ' ' . $agent['prenom'] . ' ' . $agent['nom'] . ' (' . $agent['matricule'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Notes -->
                    <div class="md:col-span-2">
                        <label for="notes" class="block text-sm font-medium text-gray-300 mb-1">
                            Notes
                        </label>
                        <textarea id="notes" name="notes" rows="3"
                                class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                                placeholder="Notes supplémentaires..."><?php echo htmlspecialchars($contravention['notes']); ?></textarea>
                    </div>
                </div>

                <div class="flex justify-end space-x-4 mt-6">
                    <a href="contravention_details.php?id=<?php echo $contravention_id; ?>" 
                       class="px-6 py-2 bg-gray-600 text-white rounded-md hover:bg-gray-700">
                        Annuler
                    </a>
                    <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                        <i class="fas fa-save mr-2"></i>Enregistrer les modifications
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialiser Tom Select pour les agents
            new TomSelect('#agents', {
                plugins: ['remove_button'],
                placeholder: 'Sélectionner les agents impliqués...',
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
        });
    </script>
</body>
</html> 