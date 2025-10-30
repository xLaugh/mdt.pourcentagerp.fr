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

// Vérifier si un ID de citoyen est fourni
if (!isset($_GET['citoyen_id']) || empty($_GET['citoyen_id'])) {
    header('Location: index.php');
    exit;
}

$citoyen_id = intval($_GET['citoyen_id']);
$message = '';
$error = '';

// Récupérer les informations du citoyen
$stmt = $mysqli->prepare("SELECT id, prenom, nom, date_naissance, telephone, photo_identite FROM citoyens WHERE id = ?");
$stmt->bind_param("i", $citoyen_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: index.php');
    exit;
}

$citoyen = $result->fetch_assoc();

// Vérifier si le citoyen a déjà un casier
$stmt = $mysqli->prepare("SELECT id FROM casiers WHERE citoyen_id = ?");
$stmt->bind_param("i", $citoyen_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $casier = $result->fetch_assoc();
    header('Location: details.php?id=' . $casier['id']);
    exit;
}

// Traitement du formulaire de création de casier
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Créer le casier
    $stmt = $mysqli->prepare("INSERT INTO casiers (citoyen_id, date_creation) VALUES (?, NOW())");
    $stmt->bind_param("i", $citoyen_id);
    
    if ($stmt->execute()) {
        $casier_id = $mysqli->insert_id;
        
        // Journaliser l'action
        if (isset($_SESSION['agent_id'])) {
            $stmt = $mysqli->prepare("INSERT INTO logs (agent_id, action, description, date_creation) VALUES (?, ?, ?, NOW())");
            $action = "Création";
            $description = "Création d'un casier judiciaire pour " . $citoyen['prenom'] . ' ' . $citoyen['nom'];
            $stmt->bind_param("iss", $_SESSION['agent_id'], $action, $description);
            $stmt->execute();
        }
        
        // Rediriger vers la page de détails du casier ou vers la page d'ajout de contravention
        if (isset($_POST['ajouter_contravention']) && $_POST['ajouter_contravention'] == '1') {
            header('Location: ajouter_contravention.php?casier_id=' . $casier_id);
        } else {
            header('Location: details.php?id=' . $casier_id);
        }
        exit;
    } else {
        $error = "Erreur lors de la création du casier : " . $mysqli->error;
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
    <title>Créer un Casier Judiciaire - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include '../../includes/navbar.php'; ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Créer un Casier Judiciaire</h1>
            <a href="index.php" class="px-4 py-2 bg-gray-700 text-white rounded-md hover:bg-gray-600">
                <i class="fas fa-arrow-left mr-2"></i>Retour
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
                <?php if (!empty($citoyen['photo_identite'])): ?>
                    <img src="/<?php echo htmlspecialchars($citoyen['photo_identite']); ?>" alt="Photo d'identité" class="w-24 h-24 rounded-full object-cover mr-6">
                <?php else: ?>
                    <div class="w-24 h-24 rounded-full bg-gray-600 flex items-center justify-center mr-6">
                        <span class="text-2xl font-semibold text-gray-300">
                            <?php echo getInitiales($citoyen['prenom'], $citoyen['nom']); ?>
                        </span>
                    </div>
                <?php endif; ?>
                
                <div>
                    <h3 class="text-lg font-semibold text-white">
                        <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                    </h3>
                    <p class="text-sm text-gray-300 mt-1">
                        <i class="fas fa-birthday-cake mr-1"></i> 
                        <?php echo formatDateNaissance($citoyen['date_naissance']); ?> 
                        (<?php echo getAge($citoyen['date_naissance']); ?> ans)
                    </p>
                    <?php if (!empty($citoyen['telephone'])): ?>
                        <p class="text-sm text-gray-300 mt-1">
                            <i class="fas fa-phone mr-1"></i> 
                            <?php echo htmlspecialchars($citoyen['telephone']); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Formulaire de création de casier -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6">
            <h2 class="text-xl font-semibold text-white mb-4">Création du casier judiciaire</h2>
            
            <p class="text-gray-300 mb-6">
                Vous êtes sur le point de créer un casier judiciaire pour <strong><?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?></strong>. 
                Une fois le casier créé, vous pourrez y ajouter des contraventions.
            </p>
            
            <form action="creer_casier.php?citoyen_id=<?php echo $citoyen_id; ?>" method="POST">
                <div class="flex items-center mb-4">
                    <input type="checkbox" id="ajouter_contravention" name="ajouter_contravention" value="1" class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-600 rounded">
                    <label for="ajouter_contravention" class="ml-2 block text-sm text-gray-300">
                        Ajouter une contravention immédiatement après la création du casier
                    </label>
                </div>
                
                <div class="flex justify-end mt-6">
                    <a href="index.php" class="px-4 py-2 bg-gray-700 text-white rounded-md hover:bg-gray-600 mr-2">
                        Annuler
                    </a>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                        <i class="fas fa-plus-circle mr-2"></i>Créer le casier
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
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